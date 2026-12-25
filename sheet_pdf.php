<?php
/**
 * A4 页面以毫米定位，两列五行。只接收服务端已保存的图像。
 * 重复名片复用同一个 PDF XObject，优先保留原 PNG 的无损像素。
 */
function sheet_point($mm)
{
    return sprintf('%.4F', $mm * 72 / 25.4);
}

function sheet_stream($body, $info = '')
{
    return '<< ' . $info . ' /Length ' . strlen($body) . " >>\nstream\n" . $body . "\nendstream";
}

function sheet_image_object($png)
{
    if (!is_string($png) || substr($png, 0, 8) !== "\x89PNG\r\n\x1a\n" || strlen($png) < 33) {
        throw new RuntimeException('Invalid image');
    }
    $header = unpack('Nwidth/Nheight/Cbits/Ctype/Ccompression/Cfilter/Cinterlace', substr($png, 16, 13));
    $width = $header['width'];
    $height = $header['height'];
    $dict = "/Type /XObject /Subtype /Image /Width $width /Height $height /BitsPerComponent 8 /ColorSpace /DeviceRGB ";
    if ($header['type'] === 2 && $header['bits'] === 8 && $header['interlace'] === 0) {
        $pixels = '';
        $end = strlen($png);
        for ($pos = 8; $pos + 12 <= $end; $pos += 12 + $length) {
            $length = unpack('Nlength', substr($png, $pos, 4))['length'];
            if ($length > $end - $pos - 12) {
                throw new RuntimeException('Incomplete PNG');
            }
            $type = substr($png, $pos + 4, 4);
            if ($type === 'IDAT') {
                $pixels .= substr($png, $pos + 8, $length);
            } elseif ($type === 'IEND') {
                break;
            }
        }
        if ($pixels !== '') {
            return sheet_stream($pixels, $dict . '/Filter /FlateDecode /DecodeParms ' .
                "<< /Predictor 15 /Colors 3 /BitsPerComponent 8 /Columns $width >>");
        }
    }

    // 兼容早期带透明通道或调色板的文件，转成白底 RGB 后无损写入。
    $source = @imagecreatefromstring($png);
    if (!$source) {
        throw new RuntimeException('Unreadable image');
    }
    $flat = imagecreatetruecolor($width, $height);
    imagefill($flat, 0, 0, 0xffffff);
    imagecopy($flat, $source, 0, 0, 0, 0, $width, $height);
    imagedestroy($source);
    imageinterlace($flat, false);
    ob_start();
    imagepng($flat, null, 5);
    $rgb = ob_get_clean();
    imagedestroy($flat);
    if (!is_string($rgb) || !isset($rgb[25]) || ord($rgb[25]) !== 2) {
        throw new RuntimeException('Unsupported image');
    }
    return sheet_image_object($rgb);
}

function sheet_trim_lines($rows)
{
    $commands = "q 0.42 G 0.38 w\n";
    $line = function ($x1, $y1, $x2, $y2) {
        return sheet_point($x1) . ' ' . sheet_point(297 - $y1) . ' m ' .
               sheet_point($x2) . ' ' . sheet_point(297 - $y2) . " l S\n";
    };
    foreach (array(15, 105, 195) as $x) {
        $commands .= $line($x, 8, $x, 12.5);
        $bottom = 13.5 + $rows * 54;
        $commands .= $line($x, $bottom + 1, $x, $bottom + 5.5);
    }
    for ($row = 0; $row <= $rows; $row++) {
        $y = 13.5 + $row * 54;
        $commands .= $line(9.5, $y, 14, $y) . $line(196, $y, 200.5, $y);
    }
    return $commands . "Q\n";
}

function sheet_pdf($cards, $sets, $duplex, $marks)
{
    $total = count($cards) * $sets;
    if ($total < 1 || $total > 10) {
        throw new InvalidArgumentException('Invalid sheet size');
    }
    $objects = array(1 => '<< /Type /Catalog /Pages 2 0 R /ViewerPreferences << /PrintScaling /None ' .
        ($duplex ? '/Duplex /DuplexFlipLongEdge' : '/Duplex /Simplex') . ' >> >>', 2 => '');
    $children = array();
    foreach ($duplex ? array('front','back') : array('front') as $side) {
        $refs = '';
        $content = '';
        foreach ($cards as $index => $card) {
            $bytes = card_with_lock($card['id'], LOCK_SH, function () use ($card, $side) {
                $current = card_find($card['id']);
                if (!card_is_owned($current) || $card['revision'] !== $current['revision']) {
                    throw new RuntimeException('Card updated');
                }
                return card_read_asset($current, $side);
            });
            $objects[] = sheet_image_object($bytes);
            $refs .= '/Img' . $index . ' ' . count($objects) . ' 0 R ';
        }
        for ($slot = 0; $slot < $total; $slot++) {
            $column = $side === 'back' ? 1 - $slot % 2 : $slot % 2;
            $x = 15 + 90 * $column;
            $y = 297 - 13.5 - 54 * (intdiv($slot, 2) + 1);
            $content .= 'q ' . sheet_point(90) . ' 0 0 ' . sheet_point(54) . ' ' .
                sheet_point($x) . ' ' . sheet_point($y) . ' cm /Img' . ($slot % count($cards)) . " Do Q\n";
        }
        if ($marks) {
            $content .= sheet_trim_lines((int) ceil($total / 2));
        }
        $objects[] = sheet_stream($content);
        $contentsId = count($objects);
        $objects[] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . sheet_point(210) . ' ' . sheet_point(297) .
            '] /Resources << /XObject << ' . $refs . '>> >> /Contents ' . $contentsId . ' 0 R >>';
        $children[] = count($objects) . ' 0 R';
    }
    $objects[2] = '<< /Type /Pages /Count ' . count($children) . ' /Kids [' . implode(' ', $children) . '] >>';
    $pdf = "%PDF-1.5\n%\xE2\xE3\xCF\xD3\n";
    $count = count($objects) + 1;
    $table = "xref\n0 $count\n0000000000 65535 f \n";
    foreach ($objects as $number => $object) {
        $table .= sprintf("%010d 00000 n \n", strlen($pdf));
        $pdf .= "$number 0 obj\n" . $object . "\nendobj\n";
    }
    $offset = strlen($pdf);
    return $pdf . $table . "trailer\n<< /Size $count /Root 1 0 R >>\nstartxref\n$offset\n%%EOF\n";
}

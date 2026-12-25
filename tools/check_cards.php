<?php
/** 可选命令行自测。只使用虚构资料，不落库或扣减额度。 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__) . '/store.php';
require_once dirname(__DIR__) . '/card_storage.php';
require_once dirname(__DIR__) . '/sheet_pdf.php';
require_once dirname(__DIR__) . '/motion_gif.php';
$max = in_array('--full', $argv, true);
$avatar = dirname(__DIR__) . '/assets/design-hills.jpg';
$tiles = null;
$target = null;
if ($max && isset($argv[2]) && is_dir($argv[2])) {
    $target = $argv[2];
    $tiles = imagecreatetruecolor(4 * 414, count(CARD_DESIGNS) * 254);
    imagefill($tiles, 0, 0, 0xe3eae8);
}
set_error_handler(function ($level, $message, $file, $line) {
    if ((error_reporting() & $level) && $level !== E_DEPRECATED) {
        throw new ErrorException($message, 0, $level, $file, $line);
    }
    return true;
});
function check_card_assert($ok, $message)
{
    if (!$ok) throw new RuntimeException($message);
}
// 固定向量便于发现音阶、音色索引或 CRC 在日后版本中发生不兼容变化。
foreach (array(
    array(array('name'=>'林知远'),'36742546.piano.96',0xb1c6),
    array(array('name'=>'沈一川','music'=>'auto.pluck.76'),'34542121.pluck.76',0xb855),
    array(array('name'=>'乐','music'=>'58174236.chime.120'),'58174236.chime.120',0xb6bb)
) as list($source,$notes,$word)) {
    check_card_assert(km_score_text($source) === $notes, 'melody generation or voice mismatch');
    check_card_assert(km_print_word(km_score($source)) === $word, 'paper code version or checksum');
}
foreach (array('12345670.piano.96','auto.piano.97','auto.unknown.96',"auto.chime.76\n",array()) as $invalid) {
    check_card_assert(km_music($invalid) === KM_DEFAULT_MUSIC, 'score validation');
}
// 从最终出图反读定位环、音高和校验信息，覆盖低分辨率缩放及水印。
function check_score_pixels($img, $data)
{
    $parts = km_score($data);
    $scale = imagesx($img) / 1500;
    $rgb = static function ($x,$y) use ($img,$scale) {
        $pixel = imagecolorat($img,(int)round($x * $scale),(int)round($y * $scale));
        return array(($pixel >> 16) & 255, ($pixel >> 8) & 255, $pixel & 255);
    };
    foreach (array(105,585) as $x) foreach (array(618,786) as $y) {
        list($r,$g,$b) = $rgb($x+7,$y);
        check_card_assert($g > 165 && $b > 120 && $r < 135, 'score registration ring missing');
        check_card_assert($rgb($x,$y)[1] < 110, 'score registration center missing');
    }
    $word = 0;
    for ($i=0; $i<16; $i++) {
        $word = ($word << 1) | (int)($rgb(135+28*$i,618)[0] > 155);
    }
    check_card_assert($word === km_print_word($parts), 'score header pixels');
    for ($i=0; $i<8; $i++) for ($pitch=1; $pitch<=8; $pitch++) {
        $lit = $rgb(135+60*$i,758-($pitch-1)*16)[0] > 155;
        check_card_assert($lit === ((int)$parts['notes'][$i] === $pitch), 'score pitch pixels');
    }
}
$long = array('name'=>str_repeat('林晓星',4),'major'=>str_repeat('数字媒体',5),
    'class_name'=>str_repeat('设计一班',4),'student_no'=>'AZ20261214XYZ789','motto'=>str_repeat('行到水穷处坐看云',3) . '远方。');
$count = 0;
$digests = array();
foreach (array_keys(CARD_DESIGNS) as $row => $design) {
    $keys = $max ? array_keys(themes()) : array('teal');
    foreach ($keys as $key) {
        foreach (array(false, true) as $vip) {
            $data = $max ? $long : CARD_SAMPLE;
            $front = render_card_front($data, get_theme($key), $design, $vip, $avatar);
            $back = render_card_back($data, get_theme($key), $design, $vip, true);
            if ($design === 'sound') check_score_pixels($back, $data);
            foreach (array($front, $back) as $side=>$image) {
                check_card_assert(imagesx($image) === ($vip ? 1500 : 900) &&
                    imagesy($image) === ($vip ? 900 : 540), 'image dimensions');
                if ($key === 'teal' && $tiles) {
                    $x = (($vip ? 2 : 0) + $side) * 414;
                    imagecopyresampled($tiles,$image,$x+6,$row*254+6,0,0,400,240,imagesx($image),imagesy($image));
                }
                $bytes = card_png_bytes($image);
                $hash = hash('sha256',$bytes);
                check_card_assert(!isset($digests[$hash]), 'duplicate image ' . $design . ' ' . $key);
                $digests[$hash] = true;
                check_card_assert(strpos(sheet_image_object($bytes), '/FlateDecode') !== false, 'PNG to PDF');
                imagedestroy($image);
                $count++;
            }
        }
    }
}
if ($tiles) imagepng($tiles, $target . '/limits.png');
check_card_assert(count(available_theme_keys(false,false)) === 2, 'guest');
check_card_assert(count(available_theme_keys(true,false)) === 8, 'basic');
check_card_assert(count(available_theme_keys(true,true)) === 11, 'member');
check_card_assert(in_array('barcode',card_public_hidden_fields(array('student_no')),true),'privacy');
echo 'PASS  ' . $count . " card images, paper scores, 3 permission levels, privacy and lossless PDF image embedding.\n";

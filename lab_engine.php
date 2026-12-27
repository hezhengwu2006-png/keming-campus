<?php
declare(strict_types=1);
require_once __DIR__ . '/designs.php';

/** 只传给页面本次绘制用到的固定片段。文件、函数和起始点均由服务器选定。 */
function lab_excerpt(string $function, string $start, int $length): array
{
    $ref = new ReflectionFunction($function);
    $path = $ref->getFileName();
    $lines = file($path, FILE_IGNORE_NEW_LINES);
    for ($n = $ref->getStartLine() - 1; $n < $ref->getEndLine(); $n++) {
        if (str_contains($lines[$n], $start)) {
            $code = array_slice($lines, $n, min($length, $ref->getEndLine() - $n));
            $indent = min(array_map(static fn($s) => trim($s) === '' ? PHP_INT_MAX : strspn($s, ' '), $code));
            return ['file' => basename($path), 'line' => $n + 1, 'function' => $function,
                    'code' => implode("\n", array_map(static fn($s) => substr($s, $indent), $code))];
        }
    }
    throw new RuntimeException('未找到实验代码 ' . $function);
}

function lab_sources(bool $hills, bool $portrait, bool $barcode): array
{
    return [
        lab_excerpt('scenery_plate', '$image = imagecreatetruecolor', 2),
        lab_excerpt('v_gradient', 'for ($y =', 10),
        $hills ? lab_excerpt('mountain_profile', '$mid =', 6) : lab_excerpt('draw_orbit_sky', '$angle =', 8),
        $portrait ? lab_excerpt('circle_avatar', '$dx =', 5) : lab_excerpt('draw_scenic_details', '$x = 105', 10),
        lab_excerpt('fit_size', 'while ($size', 8),
        lab_excerpt('draw_scenic_details', '$split =', 7),
        $barcode ? lab_excerpt('barcode_png', '$w = ($pat', 5) : lab_excerpt('draw_scenic_details', '$reduced =', 6),
        lab_excerpt('lab_encode', 'ob_start()', 7),
    ];
}

/** 中间步骤用 JPEG 快照，最后一步保留真实 PNG 字节。 */
function lab_encode($image, bool $final = false): string
{
    ob_start();
    try {
        $ok = $final ? imagepng($image, null, 5) : imagejpeg($image, null, 93);
        if (!$ok) throw new RuntimeException('编码失败');
        return ob_get_contents();
    } finally {
        ob_end_clean();
    }
}

/**
 * 所有计时使用同一单调时钟。每步计时在截取教学快照前停止，
 * 最后一步包括两张 PNG 的编码时间，不包含网页传输、源码提取。
 */
function lab_render(string $name, string $design, string $portrait, float $zoom, bool $barcode): array
{
    $hills = $design === 'hills';
    $design = $hills ? 'hills' : 'orbit';
    $theme = get_theme($hills ? 'teal' : 'blue');
    $data = CARD_SAMPLE;
    $data['name'] = $name;
    if (!$hills) $data['motto'] = '沿着星光，去见更远的自己。';
    $zoom = max(1, min(3, $zoom));
    $frames = $times = $layout = [];
    $base = null;
    $start = hrtime(true);
    $record = static function ($n, $image, $measure = null) use (&$start, &$frames, &$times, &$base, &$layout) {
        $times[] = (hrtime(true) - $start) / 1e6;
        if ($n === 3) {
            $base = imagecreatetruecolor(1500, 900);
            imagecopy($base, $image, 0, 0, 0, 0, 1500, 900);
            imageantialias($base, true);
        }
        if ($n === 5) $layout = $measure;
        $snapshot = imagecreatetruecolor(750, 450);
        imagecopyresampled($snapshot, $image, 0, 0, 0, 0, 750, 450, imagesx($image), imagesy($image));
        $frames[] = 'data:image/jpeg;base64,' . base64_encode(lab_encode($snapshot));
        $start = hrtime(true);
    };
    $front = draw_scenic_card($data, $theme, $design, false, false, $portrait, true, $record, $zoom);
    $back = draw_scenic_details($base, $data, $theme, $design, false, true, '', $barcode);
    $record(7, $back);
    $frontPng = lab_encode($front, true);
    $backPng = lab_encode($back, true);
    $times[] = (hrtime(true) - $start) / 1e6;
    $peak = memory_get_peak_usage(false);
    $frames[] = 'data:image/png;base64,' . base64_encode($frontPng);
    return [
        'frames' => $frames, 'back' => 'data:image/png;base64,' . base64_encode($backPng),
        'layout' => $layout, 'ms' => $times, 'peak' => $peak,
        'bytes' => strlen($frontPng) + strlen($backPng),
        'sources' => lab_sources($hills, $portrait !== '', $barcode),
    ];
}

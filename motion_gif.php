<?php
/** 从制卡原图生成可循环的透视翻面 GIF。仅在请求期间保留帧数据。 */
function motion_scaled_face($bytes)
{
    $source = @imagecreatefromstring($bytes);
    if (!$source) {
        throw new RuntimeException('Unable to read face');
    }
    $face = imagecreatetruecolor(600, 360);
    imagecopyresampled($face, $source, 0, 0, 0, 0, 600, 360, imagesx($source), imagesy($source));
    imagedestroy($source);
    return $face;
}

function motion_frame($front, $back, $progress)
{
    $frame = imagecreatetruecolor(660, 420);
    imageantialias($frame, false);
    imagefill($frame, 0, 0, 0xeaf0ef);
    $angle = M_PI * (.5 - .5 * cos(M_PI * $progress));
    $face = $angle < M_PI_2 ? $front : $back;
    $angle = $angle < M_PI_2 ? $angle : $angle - M_PI;
    $cos = cos($angle);
    $sin = sin($angle);
    $scale = 1 - .115 * abs($sin);
    $half = 300 * $scale;
    $perspective = $half / 1490 * $sin;
    $shadow = (int) round(570 * $cos + 30);
    for ($i = 8; $i >= 1; $i--) {
        imagefilledellipse($frame, 330, 391, $shadow + $i * 3, 2 * $i, imagecolorallocatealpha($frame, 29, 66, 71, 124));
    }
    if ($cos < .01) {
        imagefilledrectangle($frame, 328, 23, 331, 397, 0x628180);
    } elseif (abs($sin) < .00001) {
        imagecopy($frame, $face, 30, 30, 0, 0, 600, 360);
    } else {
        // 对屏幕上的每一列作逆透视投影，避免前向投影留下间隙。
        $left = (int) ceil(330 - $half * $cos / (1 + $perspective));
        $right = (int) floor(330 + $half * $cos / (1 - $perspective));
        for ($column = $left; $column < $right; $column++) {
            $dx = $column - 330 + .5;
            $unit = $dx / ($half * $cos + $dx * $perspective);
            $scaleY = $scale / (1 - $unit * $perspective);
            $height = (int) round(360 * $scaleY);
            $top = (int) round((420 - $height) / 2);
            $xs = max(0, min(599, (int) floor(($unit + 1) * 300)));
            $sw = min(600 - $xs, max(1, (int) round(1 / ($cos * $scaleY))));
            imagecopyresampled($frame, $face, $column, $top, $xs, 0, 1, $height, $sw, 360);
            $light = (int) round(47 * abs($sin) * (.67 - $unit * $sin * .33));
            $tone = imagecolorallocatealpha($frame, 7, 23, 34, 127 - $light);
            imageline($frame, $column, $top, $column, $top + $height - 1, $tone);
        }
    }
    ob_start();
    imagegif($frame);
    $gif = ob_get_clean();
    imagedestroy($frame);
    if (substr($gif, 0, 3) !== 'GIF' || strlen($gif) < 25) {
        throw new RuntimeException('GIF encoder unavailable');
    }
    $size = ord($gif[10]) & 7;
    $length = 3 * (2 << $size);
    $table = substr($gif, 13, $length);
    $pos = 13 + $length;
    // 当前 GD 输出不透明单帧。跳过编码器可能附加的扩展块。
    while (isset($gif[$pos]) && $gif[$pos] === "\x21") {
        $pos += 2;
        while (isset($gif[$pos]) && ord($gif[$pos]) > 0) {
            $pos += ord($gif[$pos]) + 1;
        }
        $pos++;
    }
    if (!isset($gif[$pos + 9]) || $gif[$pos] !== "\x2c" || (ord($gif[10]) & 128) === 0) {
        throw new RuntimeException('Unexpected GIF format');
    }
    return substr($gif, $pos, 9) . chr(128 | $size | (ord($gif[$pos + 9]) & 64)) .
           $table . substr($gif, $pos + 10, -1);
}

function motion_gif($frontBytes, $backBytes)
{
    $front = motion_scaled_face($frontBytes);
    $back = motion_scaled_face($backBytes);
    $gif = "GIF89a" . pack('vvCCC', 660, 420, 112, 0, 0) . "\x21\xff\x0bNETSCAPE2.0\x03\x01\x00\x00\x00";
    $frames = array();
    $steps = 16;
    for ($i = 0; $i <= $steps; $i++) {
        $frames[$i] = motion_frame($front, $back, $i / $steps);
    }
    imagedestroy($front);
    imagedestroy($back);
    foreach (array_merge(range(0, $steps), range($steps - 1, 1)) as $index) {
        $pause = ($index === 0 || $index === $steps) ? 225 : 5;
        $gif .= "\x21\xf9\x04\x04" . pack('v', $pause) . "\x00\x00" . $frames[$index];
    }
    return $gif . "\x3b";
}

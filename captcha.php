<?php
/** 刻名 · 图形验证码。 */
session_start();
require_once __DIR__ . '/lib.php';

$alphabet = '2346789ACDEFHJKMNPQRTUVWXY';
$code = '';
for ($i = 0; $i < CAPTCHA_LENGTH; $i++) {
    $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
}
$_SESSION['captcha'] = $code;

$fonts = array();
if (function_exists('imagettfbbox')) {
    foreach (array('bold', 'mono') as $kind) {
        $font = font_path($kind);
        if (font_loadable($font)) {
            $fonts[] = $font;
        }
    }
}

$scale = $fonts ? 2 : 1;
$width = 148 * $scale;
$height = 44 * $scale;
$image = imagecreatetruecolor($width, $height);
v_gradient($image, 0, 0, $width - 1, $height - 1, array(250, 246, 232), array(221, 237, 226));

/** 绘制与字符独立的干扰曲线。 */
function captcha_curve($image, $middle, $amplitude, $period, $color)
{
    $phase = mt_rand(0, 628) / 100;
    $previous = (int) round($middle + sin($phase) * $amplitude);
    for ($x = 1; $x < imagesx($image); $x++) {
        $y = (int) round($middle + sin($x / $period * 2 * M_PI + $phase) * $amplitude);
        imageline($image, $x - 1, $previous, $x, $y, $color);
        $previous = $y;
    }
}

$threads = imagecolorallocatealpha($image, 124, 153, 139, 106);
for ($x = -$height; $x < $width; $x += 11 * $scale) {
    imageline($image, $x, $height - 1, $x + $height, 0, $threads);
}
$jade = imagecolorallocatealpha($image, 69, 129, 113, 76);
$ochre = imagecolorallocatealpha($image, 151, 113, 70, 74);
captcha_curve($image, 11 * $scale, 4 * $scale, 66 * $scale, $jade);
captcha_curve($image, 33 * $scale, 5 * $scale, 91 * $scale, $ochre);

$grain = imagecolorallocatealpha($image, 96, 127, 112, 80);
for ($i = 0; $i < 74; $i++) {
    imagefilledellipse($image, mt_rand(0, $width - 1), mt_rand(0, $height - 1), $scale, $scale, $grain);
}

$glyphs = imagecreatetruecolor($width, $height);
imagealphablending($glyphs, false);
$transparent = imagecolorallocatealpha($glyphs, 0, 0, 0, 127);
imagefill($glyphs, 0, 0, $transparent);
imagealphablending($glyphs, true);

$ink = array(
    imagecolorallocate($glyphs, 24, 64, 56),
    imagecolorallocate($glyphs, 37, 73, 83),
    imagecolorallocate($glyphs, 74, 57, 39),
);
$slot = ($width - 18 * $scale) / CAPTCHA_LENGTH;
$turn = mt_rand(0, 1);
for ($i = 0; $i < CAPTCHA_LENGTH; $i++) {
    $letter = $code[$i];
    $color = $ink[array_rand($ink)];
    $centerX = 9 * $scale + ($i + .5) * $slot + mt_rand(-1, 1) * $scale;
    $centerY = (23 + mt_rand(-3, 3)) * $scale;

    if ($fonts) {
        $font = $fonts[array_rand($fonts)];
        $size = mt_rand(31, 39);
        $angle = mt_rand(12, 23) * (($turn + $i) % 2 === 0 ? 1 : -1);
        $box = imagettfbbox($size, $angle, $font, $letter);
        if ($box !== false) {
            $left = min($box[0], $box[2], $box[4], $box[6]);
            $right = max($box[0], $box[2], $box[4], $box[6]);
            $top = min($box[1], $box[3], $box[5], $box[7]);
            $bottom = max($box[1], $box[3], $box[5], $box[7]);
            imagettftext($glyphs, $size, $angle, (int) round($centerX - ($left + $right) / 2),
                (int) round($centerY - ($top + $bottom) / 2), $color, $font, $letter);
            continue;
        }
    }

    imagestring($glyphs, 5, (int) round($centerX - imagefontwidth(5) / 2),
        (int) round($centerY - imagefontheight(5) / 2), $letter, $color);
}

$phase = mt_rand(0, 628) / 100;
$period = mt_rand(39, 55) * $scale;
for ($x = 0; $x < $width; $x++) {
    $offset = (int) round(sin($x / $period * 2 * M_PI + $phase) * $scale * 1.5);
    imagecopy($image, $glyphs, $x, $offset, $x, 0, 1, $height);
}
imagedestroy($glyphs);

$veil = imagecolorallocatealpha($image, 80, 121, 105, 64);
captcha_curve($image, mt_rand(19, 25) * $scale, 4 * $scale, 77 * $scale, $veil);

header('Content-Type: image/png');
header('Cache-Control: no-store, no-cache, must-revalidate');
imagepng($image);
imagedestroy($image);

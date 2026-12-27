<?php
/** 旧作品沿用「印记」。音潮、云山、星轨和霓城共用双面排版。 */
require_once __DIR__ . '/member_card.php';
require_once __DIR__ . '/scenery.php';

require_once __DIR__ . '/sound_art.php';

const CARD_DESIGNS = array('sound' => '音潮', 'hills' => '云山', 'orbit' => '星轨', 'city' => '霓城', 'classic' => '印记');
const CARD_DEFAULT_MOTTO = '以匠心守初心，用代码绘青春。';
const CARD_SAMPLE = array(
    'name' => '林知远',
    'student_no' => '2026031802',
    'major' => '数字媒体艺术',
    'class_name' => '设计 2401 班',
    'motto' => '山有回音，路有远方。',
);

function card_design($value, $fallback = 'classic')
{
    return is_string($value) && isset(CARD_DESIGNS[$value]) ? $value : $fallback;
}

function draw_fitted_line($img, $text, $font, $size, $x, $y, $width, $color, &$usedSize = null)
{
    if ($text === '') {
        return 0;
    }
    $size = fit_size($text, $font, $size, $width, 8);
    $usedSize = $size;
    $box = imagettftext($img, $size, 0, $x, $y, $color, $font, $text);
    return $box ? $box[2] - $x : 0;
}

function draw_scenic_card($data, $theme, $design, $vip, $back, $avatarFile = '', $showBarcode = true, $observe = null, $portraitZoom = 1)
{
    $plate = $design === 'sound' && $back ? 'sound_back' : $design;
    $image = scenery_plate($plate, $theme, $vip, $observe);
    return draw_scenic_details($image, $data, $theme, $design, $vip, $back, $avatarFile, $showBarcode, $observe, $portraitZoom);
}

/** 在底图上叠放名片内容。实验室让正背面共用同一次绘制的空底图。 */
function draw_scenic_details($image, $data, $theme, $design, $vip, $back, $avatarFile, $showBarcode, $observe = null, $portraitZoom = 1)
{
    if ($design === 'sound') km_draw_sound($image, $data, $theme, $back, $vip);
    $hills = $design === 'hills';
    $dark = card_mix_color($theme['dark'], $theme['main'], .24);
    $ink = card_color($image, $hills ? $dark : array(250, 253, 255));
    $muted = card_color($image, $hills ? card_mix_color($dark, $theme['main'], .29) : array(204, 226, 241));
    $accent = $hills ? array(188, 65, 39) : card_mix_color($theme['accent'], array(255, 245, 218), .32);
    $spot = card_color($image, $accent);
    $regular = font_path('regular');
    $type = $hills ? font_path('display') : font_path('bold');
    $mono = font_path('mono');
    $x = 105;
    $top = $back ? 201 : 234;

    if (!$back && $avatarFile !== '') {
        $portrait = circle_avatar($avatarFile, 140, $portraitZoom);
        if ($portrait) {
            imagefilledellipse($image, 175, 183, 157, 157, card_color($image, array(255, 252, 243), 24));
            imagecopy($image, $portrait, 105, 113, 0, 0, 140, 140);
            imagedestroy($portrait);
            $x = 282;
        } elseif ($observe) {
            throw new DomainException('无法读取这张图片，换一张试试。');
        }
    }
    if ($observe) $observe(4, $image);
    $name = $data['name'];
    $nameWidth = draw_fitted_line($image, $name, $type, $back ? 63 : ($hills ? 85 : 71), $x - 6, $top, 693 - $x, $ink, $nameSize);
    if ($hills) {
        $stampX = $x + $nameWidth + 22;
        $stampY = $top - ($back ? 65 : 79);
        round_fill($image, $stampX, $stampY, $stampX + 40, $stampY + 68, 5, $spot);
        $cream = card_color($image, array(255, 241, 219));
        round_stroke($image, $stampX + 3, $stampY + 3, $stampX + 37, $stampY + 65, 4, $cream);
        $seal = mb_substr($name, 0, 1, 'UTF-8');
        imagettftext($image, 19, 0, $stampX + 7, $stampY + 29, $cream, font_path('kai'), $seal);
        imagettftext($image, 18, 0, $stampX + 8, $stampY + 57, $cream, font_path('kai'), '印');
    } else {
        imagefilledrectangle($image, 105, $top + 40, 166, $top + 45, $spot);
        imagefilledellipse($image, 186, $top + 42, 7, 7, $spot);
    }

    if ($observe) {
        // 与 fit_size 的度量保持一致，不把字形左侧留白算入文字宽度。
        $bounds = imagettfbbox($nameSize, 0, $type, $name);
        $observe(5, $image, array('size'=>$nameSize, 'width'=>$bounds[2] - $bounds[0], 'limit'=>693 - $x));
    }
    if ($back) {
        $fields = array('专业' => $data['major'], '班级' => $data['class_name'], '学号' => $data['student_no']);
        $y = 298;
        foreach ($fields as $label => $value) {
            if ($value === '') {
                continue;
            }
            imagettftext($image, 19, 0, 105, $y, $muted, $regular, $label);
            draw_fitted_line($image, $value, $label === '学号' ? $mono : $regular, 26, 191, $y, 525, $ink);
            $y += 66;
        }
        if ($y === 364) {
            draw_fitted_line($image, $data['motto'], $regular, 23, 105, 407, 568, $muted);
        }
    } else {
        $line = $data['major'] . ($data['class_name'] === '' ? '' : '   /   ' . $data['class_name']);
        $split = $data['class_name'] !== '' && fit_size($line, $regular, 25, 635, 18) < 19;
        if ($split) {
            draw_fitted_line($image, $data['major'], $regular, 24, 105, 323, 635, $ink);
            draw_fitted_line($image, $data['class_name'], $regular, 23, 105, 370, 635, $ink);
        } else {
            draw_fitted_line($image, $line, $regular, 25, 105, 332, 635, $ink);
        }
        if ($data['student_no'] !== '') {
            draw_fitted_line($image, $data['student_no'], $mono, 22, 105, $split ? 416 : 386, 550, $muted);
        }
        if ($hills) {
            $ruleY = $split ? 453 : 432;
            imagefilledrectangle($image, 105, $ruleY, 151, $ruleY + 2, $spot);
        }
        draw_fitted_line($image, $data['motto'], $hills ? font_path('calligraphy') : $regular, $hills ? 30 : 23, 103, 510, 615, $ink);
    }
    if ($observe) $observe(6, $image);
    if ($vip) {
        $metal = card_color($image, $hills ? array(186, 144, 84) : array(214, 237, 246), 38);
        imagerectangle($image, 32, 32, 1467, 867, $metal);
        foreach (array(32, 1467) as $left) {
            foreach (array(32, 867) as $edge) {
                imagefilledellipse($image, $left, $edge, 7, 7, $metal);
            }
        }
    } else {
        $reduced = imagecreatetruecolor(900, 540);
        imagecopyresampled($reduced, $image, 0, 0, 0, 0, 900, 540, 1500, 900);
        imagedestroy($image);
        $image = $reduced;
        $mark = card_color($image, $hills ? $dark : array(246, 251, 255), 87);
        imagettftext($image, 18, -13, 756, 48, $mark, font_path('kai'), '试用版');
    }
    if ($back && $showBarcode && $data['student_no'] !== '') {
        $frame = $vip ? array(690, 642, 1389, 806) : array(414, 385, 833, 484);
        draw_card_barcode($image, $data['student_no'], $frame, $vip ? 104 : 55, $vip ? 3 : 2, card_color($image, $dark, 68));
    }
    return $image;
}

function render_card_front($data, $theme, $design, $vip, $avatar = '')
{
    if ($design === 'classic') {
        return $vip ? draw_member_card($data, $theme, $avatar) : draw_card($data, $theme, $avatar, true, '试用版');
    }
    return draw_scenic_card($data, $theme, $design, $vip, false, $avatar);
}

function render_card_back($data, $theme, $design, $vip, $showBarcode = true)
{
    if ($design === 'classic') {
        return $vip ? draw_member_card_back($data, $theme, $showBarcode) : draw_card_back($data, $theme, $showBarcode);
    }
    return draw_scenic_card($data, $theme, $design, $vip, true, '', $showBarcode);
}

/** 合并为一张低分辨率的双面预览，避免一次更新产生两个互相争用的请求。 */
function send_card_preview($front, $back)
{
    $width = min(imagesx($front), 1100);
    $height = (int) ($width * 3 / 5);
    $combined = imagecreatetruecolor($width, $height * 2);
    foreach (array($front, $back) as $side => $face) {
        imagecopyresampled($combined, $face, 0, $side * $height, 0, 0, $width, $height, imagesx($face), imagesy($face));
        imagedestroy($face);
    }
    header('Content-Type: image/jpeg');
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    imagejpeg($combined, null, 94);
    imagedestroy($combined);
}

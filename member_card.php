<?php
require_once __DIR__ . '/lib.php';

const MEMBER_CARD_WIDTH = 1500;
const MEMBER_CARD_HEIGHT = 900;

function member_card_surface($theme, $back = false)
{
    $img = imagecreatetruecolor(MEMBER_CARD_WIDTH, MEMBER_CARD_HEIGHT);
    $light = $back || !empty($theme['light']);
    $dark = $theme['dark'];
    $main = $theme['main'];
    $accent = $theme['accent'];
    $ivory = array(252, 249, 241);
    $metal = card_mix_color($accent, array(246, 218, 173), .65);

    $top = $light ? $ivory : card_mix_color($dark, array(7, 13, 24), .27);
    $bottom = $light ? card_mix_color($ivory, $main, .10) : card_mix_color($dark, $main, .17);
    if (!$back && isset($theme['gradient'])) {
        draw_card_gradient($img, $theme['gradient']);
        $top = $theme['gradient'][0];
    } else {
        v_gradient($img, 0, 0, MEMBER_CARD_WIDTH - 1, MEMBER_CARD_HEIGHT - 1, $top, $bottom);
    }

    $reflection = $light ? card_mix_color($ivory, $main, .17) : $main;
    glow($img, 1370, 240, 680, $reflection, 125, 56);
    $edgeLight = $light ? card_mix_color($ivory, $accent, .20) : card_mix_color($main, $metal, .45);
    glow($img, 1510, -56, 530, $edgeLight, 125, 42);

    imageantialias($img, true);
    // 细纹从暗处浮现，在内边框前收住。
    $strandColor = $light ? card_mix_color($main, $dark, .20) : $metal;
    $lift = $back ? 120 : 0;
    for ($strand = 0; $strand < 31; $strand++) {
        $strength = $light ? .22 : .45;
        if ($strand % 5 === 0) {
            $strength += .13;
        }
        $startX = 739 + 5 * $strand;
        $previousX = $startX;
        $previousY = 664 + 2 * $strand - $lift;
        for ($step = 1; $step <= 56; $step++) {
            $t = $step / 56;
            $wave = sin(M_PI * $t);
            $x = (int) round($startX + (1445 - $startX) * $t);
            $y = (int) round(664 - 536 * $t + 157 * $wave - 85 * sin(2 * M_PI * $t)
                             + $strand * (2 + 3.7 * $wave) - $lift);
            $base = imagecolorat($img, $x, $y);
            $background = array(($base >> 16) & 255, ($base >> 8) & 255, $base & 255);
            $fade = max(0, min(1, $t * 5, (1449 - $x) / 75, ($y - 51) / 65));
            $ink = imagecolorallocate($img, ...card_mix_color($background, $strandColor, $strength * $fade));
            imageline($img, $previousX, $previousY, $x, $y, $ink);
            $previousX = $x;
            $previousY = $y;
        }
    }

    $outer = imagecolorallocate($img, ...card_mix_color($top, $metal, $light ? .85 : .60));
    $inner = imagecolorallocate($img, ...card_mix_color($top, $light ? $main : $metal, .23));
    round_stroke($img, 36, 36, 1463, 863, 26, $outer);
    round_stroke($img, 50, 50, 1449, 849, 20, $inner);
    $glint = imagecolorallocate($img, ...card_mix_color($top, $metal, .90));
    imageline($img, 64, 36, 160, 36, $glint);
    imageline($img, 1340, 863, 1435, 863, $glint);

    return $img;
}

/** 常见字段占一行，超长时分两行。 */
function draw_member_card_field($img, $text, $font, $x, $y, $maxWidth, $color)
{
    $size = fit_size($text, $font, 27, $maxWidth, 22);
    $bounds = imagettfbbox($size, 0, $font, $text);
    if ($bounds[2] - $bounds[0] <= $maxWidth) {
        imagettftext($img, $size, 0, $x, $y, $color, $font, $text);
        return;
    }

    $length = mb_strlen($text, 'UTF-8');
    $middle = intdiv($length + 1, 2);
    $splitAt = mb_strrpos(mb_substr($text, 0, $middle + 2, 'UTF-8'), ' ', 0, 'UTF-8');
    if ($splitAt !== false && $splitAt > $middle - 3) {
        $middle = $splitAt;
    }
    $first = rtrim(mb_substr($text, 0, $middle, 'UTF-8'));
    $second = ltrim(mb_substr($text, $middle, $length - $middle, 'UTF-8'));
    $size = min(fit_size($first, $font, 26, $maxWidth), fit_size($second, $font, 26, $maxWidth));
    imagettftext($img, $size, 0, $x, $y, $color, $font, $first);
    imagettftext($img, $size, 0, $x, $y + 43, $color, $font, $second);
}

/** 会员正面，包含原始分辨率的个人资料和头像。 */
function draw_member_card($data, $theme, $avatarFile = '')
{
    $img = member_card_surface($theme);
    $bold = font_path('bold');
    $regular = font_path('regular');
    $kai = font_path('kai');
    $mono = font_path('mono');

    $light = !empty($theme['light']);
    $cream = array(254, 250, 240);
    $dark = $theme['dark'];
    $main = $theme['main'];
    $metal = $light ? card_mix_color($theme['accent'], $dark, .25)
                    : card_mix_color($theme['accent'], array(246, 218, 173), .65);
    $ink = card_color($img, $light ? $dark : $cream);
    $label = card_color($img, $metal);
    $soft = card_color($img, $light ? card_mix_color($dark, $main, .25) : array(224, 224, 214));
    $rule = card_color($img, card_mix_color($light ? $cream : $dark, $metal, .38));

    imagefilledrectangle($img, 117, 158, 186, 161, $label);
    imagefilledellipse($img, 203, 159, 6, 6, $label);
    $nameSize = fit_size($data['name'], $bold, 73, 795, 20);
    imagettftext($img, $nameSize, 0, 111, 305, $ink, $bold, $data['name']);
    imageline($img, 117, 351, 865, 351, $rule);

    imagettftext($img, 18, 0, 117, 408, $label, $regular, '专业');
    $majorWidth = $data['class_name'] === '' ? 790 : 397;
    draw_member_card_field($img, $data['major'], $regular, 117, 460, $majorWidth, $ink);

    if ($data['class_name'] !== '') {
        imagettftext($img, 18, 0, 551, 408, $label, $regular, '班级');
        draw_member_card_field($img, $data['class_name'], $regular, 551, 460, 352, $ink);
    }

    if ($data['student_no'] !== '') {
        imagettftext($img, 18, 0, 117, 560, $label, $regular, '学号');
        imagettftext($img, 26, 0, 213, 560, $soft, $mono, $data['student_no']);
    }

    $centerX = 1159;
    $centerY = 372;
    $diameter = 268;
    $radius = intdiv($diameter, 2);
    $portraitRim = card_color($img, card_mix_color($main, $light ? $cream : $metal, .34));
    $portraitBase = card_color($img, card_mix_color($light ? $cream : $dark, $main, .22));
    imagefilledellipse($img, $centerX, $centerY, 297, 297, $portraitRim);
    imagefilledellipse($img, $centerX, $centerY, 286, 286, $portraitBase);
    $avatar = circle_avatar($avatarFile, $diameter);
    if ($avatar) {
        imagecopy($img, $avatar, $centerX - $radius, $centerY - $radius, 0, 0, $diameter, $diameter);
        imagedestroy($avatar);
    } else {
        $first = mb_substr($data['name'], 0, 1, 'UTF-8');
        $bounds = imagettfbbox(83, 0, $bold, $first);
        $letterX = $centerX - (int) round(($bounds[0] + $bounds[2]) / 2);
        $letterY = $centerY - (int) round(($bounds[1] + $bounds[7]) / 2);
        imagettftext($img, 83, 0, $letterX, $letterY, $ink, $bold, $first);
    }
    imageellipse($img, $centerX, $centerY, 288, 288, $label);
    imageellipse($img, $centerX, $centerY, 329, 329, $portraitRim);
    imagearc($img, $centerX, $centerY, 329, 329, 216, 283, $label);
    imagearc($img, $centerX, $centerY, 329, 329, 36, 103, $label);

    $panel = card_color($img, card_mix_color($light ? $cream : $dark, $main, .12));
    round_fill($img, 103, 665, 1397, 791, 16, $panel);
    round_stroke($img, 103, 665, 1397, 791, 16, $rule);
    imagettftext($img, 44, 0, 129, 746, $label, $kai, '“');
    $motto = preg_replace('/[\r\n\t]+/', ' ', $data['motto']);
    $mottoSize = fit_size($motto, $kai, 29, 1150, 15);
    imagettftext($img, $mottoSize, 0, 199, 746, $ink, $kai, $motto);

    return $img;
}

/** 会员背面，学号条形码保持原像素宽度和留白。 */
function draw_member_card_back($data, $theme, $showBarcode = true)
{
    $img = member_card_surface($theme, true);
    $bold = font_path('bold');
    $regular = font_path('regular');
    $mono = font_path('mono');

    $ink = imagecolorallocate($img, ...$theme['dark']);
    $label = imagecolorallocate($img, ...card_mix_color($theme['dark'], $theme['main'], .48));
    $rule = imagecolorallocate($img, ...card_mix_color(array(252, 249, 241), $theme['main'], .35));

    imagefilledrectangle($img, 117, 158, 186, 161, $label);
    imagefilledellipse($img, 203, 159, 6, 6, $label);
    $nameSize = fit_size($data['name'], $bold, 65, 817, 20);
    imagettftext($img, $nameSize, 0, 111, 300, $ink, $bold, $data['name']);
    imageline($img, 117, 351, 767, 351, $rule);

    imagettftext($img, 18, 0, 117, 425, $label, $regular, '专业');
    $majorSize = fit_size($data['major'], $regular, 27, 550, 14);
    imagettftext($img, $majorSize, 0, 221, 425, $ink, $regular, $data['major']);
    if ($data['class_name'] !== '') {
        imagettftext($img, 18, 0, 117, 492, $label, $regular, '班级');
        $classSize = fit_size($data['class_name'], $regular, 27, 550, 14);
        imagettftext($img, $classSize, 0, 221, 492, $ink, $regular, $data['class_name']);
    }

    imageline($img, 117, 614, 1388, 614, $rule);
    if ($data['student_no'] !== '') {
        imagettftext($img, 18, 0, 117, 692, $label, $regular, '学号');
        imagettftext($img, 35, 0, 116, 755, $ink, $mono, $data['student_no']);
    }

    if ($showBarcode && $data['student_no'] !== '') {
        draw_card_barcode($img, $data['student_no'], array(690, 642, 1388, 806), 87, 4, $rule);
    }

    return $img;
}


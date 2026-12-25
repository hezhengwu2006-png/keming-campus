<?php
/** 「霓城」的楼群、灯窗和倒影均由 GD 在本地绘制。 */
function draw_city_dusk($img, $theme, $premium)
{
    // GD 的抗锯齿直线会忽略透明度，渐变遮罩和水纹需要逐像素混合。
    imageantialias($img, false);
    $rnd = scenery_random(7311);
    $navy = card_mix_color(array(6, 11, 35), $theme['dark'], .41);
    $dusk = card_mix_color(array(60, 43, 143), $theme['main'], .50);
    $amber = card_mix_color(array(252, 111, 95), $theme['accent'], .44);
    $light = card_mix_color(array(255, 232, 175), $theme['accent'], .18);
    $blue = card_mix_color(array(83, 200, 255), $theme['main'], .34);
    $edge = card_mix_color(array(240, 108, 178), $theme['accent'], .52);
    $night = array(9, 16, 42);
    v_gradient($img, 0, 0, 1499, 392, $navy, $dusk);
    v_gradient($img, 0, 393, 1499, 626, $dusk, $amber);
    glow($img, 1120, 450, 525, $edge, 124, 42);

    for ($i = 0; $i < ($premium ? 465 : 234); $i++) {
        $x = $rnd(0, 1499);
        $y = $rnd(0, 413);
        $star = card_color($img, $light, $rnd(16, 113));
        if ($rnd(1, 18) === 3) {
            imageline($img, $x - 2, $y, $x + 2, $y, $star);
            imageline($img, $x, $y - 2, $x, $y + 2, $star);
        } else {
            imagefilledellipse($img, $x, $y, 2, 2, $star);
        }
    }
    $sx = 1090;
    $sy = 413;
    $r = 210;
    for ($row = -$r; $row <= $r; $row++) {
        if ($row > 0 && $row % 21 < 1 + intdiv($row, 14)) continue;
        $half = (int) round(sqrt($r * $r - $row * $row));
        $rgb = card_mix_color($light, $amber, ($row + $r) / (2 * $r));
        imageline($img, $sx - $half, $sy + $row, $sx + $half, $sy + $row, card_color($img, $rgb));
    }
    for ($i = 0; $i < 46; $i++) {
        $x = $rnd(260, 1460);
        $y = $rnd(280, 563);
        imagefilledellipse($img, $x, $y, $rnd(60, 560), $rnd(1, 5), card_color($img, $i % 2 ? $amber : $light, $rnd(84, 120)));
    }

    // 远景随山脊变化，主塔避开姓名和寄语。
    for ($layer = 0; $layer < 3; $layer++) {
        $base = 555 + $layer * 27;
        $wall = card_mix_color($dusk, $navy, .18 + .31 * $layer);
        for ($x = 0; $x < 1500; ) {
            $w = $rnd(16, 55);
            $height = (int) ($rnd(44, 175) * (.8 + sin($x / 139.0 + $layer) * .3));
            $top = $base - $height;
            $rgb = card_mix_color($wall, $amber, $rnd(0, 22) / 100);
            $col = card_color($img, $rgb);
            imagefilledrectangle($img, $x, $top, $x + $w + 2, 626, $col);
            imagefilledrectangle($img, $x + 7, $top - $rnd(0, 22), $x + $w - 5, $top, $col);
            imageline($img, $x + 13, $top - $rnd(1, 40), $x + 13, $top, $col);
            if ($layer !== 0) {
                for ($wy = $top + 5; $wy < $base; $wy += 10) {
                    if ($rnd(0, 3)) {
                        imageline($img, $x + 3, $wy, $x + $rnd(5, $w - 2), $wy, card_color($img, $light, $rnd(66, 120)));
                    }
                }
            }
            $x += $w;
        }
    }
    $towers = array(
        array(744, 422, 61), array(791, 341, 82), array(870, 260, 93),
        array(961, 391, 71), array(1017, 493, 64), array(1103, 445, 63),
        array(1177, 307, 79), array(1250, 224, 96), array(1349, 349, 88), array(1422, 245, 94),
    );
    foreach ($towers as $n => list($x, $y, $width)) {
        $mid = $x + intdiv($width, 2);
        $rgb = card_mix_color($night, $dusk, $rnd(5, 27) / 100);
        $face = card_color($img, $rgb);
        $hot = $n % 2 === 0 ? $blue : $edge;
        $hotColor = card_color($img, $hot);
        $shadow = card_color($img, $night, 28);
        if ($n === 2 || $n === 7) {
            $spire = $y - ($n === 7 ? 120 : 84);
            imagefilledrectangle($img, $mid - 1, $spire, $mid + 1, $y, $face);
            imagefilledellipse($img, $mid, $spire, 6, 6, card_color($img, $light));
            for ($step = 1; $step <= 4; $step++) {
                $h = $y - 16 * (5 - $step);
                $half = $step * 9;
                imagefilledrectangle($img, $mid - $half, $h, $mid + $half, $y, $face);
                imageline($img, $mid - $half, $h, $mid + $half, $h, $hotColor);
            }
        }
        imagefilledrectangle($img, $x, $y, $x + $width, 627, $face);
        imagefilledrectangle($img, $x, $y, $x + intdiv($width, 3), 627, $shadow);
        imageline($img, $x, $y, $x + $width, $y, $hotColor);
        if ($n % 3 === 1 || $premium) {
            imagefilledrectangle($img, $x + 3, $y + 7, $x + 4, $y + 87, $hotColor);
        }
        for ($u = $x + 9; $u < $x + $width - 6; $u += 9) {
            for ($v = $y + 11; $v < 622; $v += 10) {
                if ($rnd(0, 4) < 2) continue;
                $color = card_color($img, $rnd(0, 6) ? $hot : $light, $rnd(6, 108));
                imagefilledrectangle($img, $u, $v, $u + 4, $v + $rnd(1,4), $color);
            }
        }
        if ($n % 3 === 0) {
            for ($v = $y + 15; $v < 604; $v += 38) {
                imagefilledrectangle($img,$x,$v,$x + $width,$v + 3,$shadow);
            }
        }
    }
    for ($x = 0; $x < 1500; $x += $w) {
        $w = $rnd(15, 90);
        $height = $rnd(5, 62);
        $wall = card_color($img, card_mix_color($night, $navy, $rnd(10,98) / 100));
        imagefilledrectangle($img, $x, 627 - $height, $x + $w, 627, $wall);
        for ($i = $x + 1; $i < $x + $w; $i += 10) {
            if ($rnd(0,2)) imagefilledellipse($img, $i, 631 - $height, 4, 4, card_color($img, $light, $rnd(8, 102)));
        }
    }
    // 左边的夜色渐深，文字在所有主题下保持清晰。
    for ($x = 0; $x < 1005; $x++) {
        $t = min(1, max(0, ($x - 508) / 497));
        $alpha = (int) (11 + 116 * $t * $t * (3 - 2 * $t));
        imageline($img, $x, 0, $x, 627, card_color($img, $navy, $alpha));
    }

    v_gradient($img, 0, 628, 1499, 899, $dusk, $night);
    for ($row = 0; $row < 272; $row++) {
        $shift = 2 + intdiv($row, 15);
        for ($x = 0; $x < 1500; $x += $span) {
            $span = $rnd(12, 110);
            $ox = min(1499, max(0, $x + $rnd(-$shift, $shift)));
            imagecopy($img, $img, $x, 628 + $row, $ox, 626 - $row, $span, 1);
        }
        imageline($img, 0, 628 + $row, 1499, 628 + $row, card_color($img, $navy, max(22, 95 - intdiv($row, 4))));
    }
    for ($i = 0; $i < 1380; $i++) {
        $x = $rnd(0,1499);
        $y = $rnd(630,898);
        imageline($img, $x, $y, $x + $rnd(4, 49), $y, card_color($img, $i % 2 ? $blue : $edge, $rnd($x < 680 ? 114 : 80, 126)));
    }

    // 斜拉桥索与灯带。
    $tower = 557;
    $steel = card_color($img, array(6, 10, 25));
    $lit = card_color($img, $blue, 45);
    for ($i = 0; $i < ($premium ? 23 : 14); $i++) {
        $x = $tower - 19 - 16 * $i;
        $y = 550 + 3 * $i;
        imageline($img, $tower, $y, $x, 680, $lit);
        imageline($img, $tower, $y, 2 * $tower - $x, 680, $lit);
    }
    imagefilledrectangle($img, $tower - 6, 543, $tower + 6, 740, $steel);
    imageline($img, $tower + 6, 544, $tower + 6, 740, $lit);
    imagefilledrectangle($img, 0, 680, 930, 694, $steel);
    imagefilledellipse($img, $tower, 543, 6, 6, card_color($img, $light));
    for ($x = 18; $x < 910; $x += 40) {
        imagefilledellipse($img,$x,678,5,5,card_color($img,$light));
    }
    foreach (array(48, 183, 365, 746, 910) as $x) imagefilledrectangle($img,$x,685,$x+11,737,$steel);
    if ($premium) {
        for ($i = 0; $i < 3; $i++) {
            $x = $rnd(628, 922);
            $y = $rnd(110, 214);
            for ($f = 0; $f < 110; $f++) {
                $pixel = card_color($img, $light, (int)(9 + $f * 1.05));
                imagesetpixel($img,$x+$f,$y-(int)($f*.38),$pixel);
                imagesetpixel($img,$x+$f,$y-(int)($f*.38)+1,$pixel);
            }
            imagefilledellipse($img,$x,$y,5,5,card_color($img,$light));
        }
    }
}

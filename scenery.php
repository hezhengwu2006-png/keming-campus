<?php
/** 只缓存空白风景，所有个人信息在渲染时叠加。 */
require_once __DIR__ . '/lib.php';

function scenery_plate($style, $theme, $premium, $observe = null)
{
    $variant = array($style, $theme, $premium, filemtime(__FILE__), $style === 'city' ? filemtime(__DIR__ . '/skyline.php') : 0);
    if ($style === 'sound' || $style === 'sound_back') $variant[] = filemtime(__DIR__ . '/sound_art.php');
    $file = sys_get_temp_dir() . '/keming-' . hash('sha256', serialize($variant)) . '.png';
    // 实验室要看见每一层的绘制过程，跳过空底图缓存。
    if (!$observe && is_file($file)) {
        $cached = @imagecreatefrompng($file);
        if ($cached && imagesx($cached) === 1500 && imagesy($cached) === 900) {
            return $cached;
        }
    }
    $image = imagecreatetruecolor(1500, 900);
    imageantialias($image, true);
    if ($observe) $observe(1, $image);
    if ($style === 'sound' || $style === 'sound_back') {
        require_once __DIR__ . '/sound_art.php';
        km_sound_plate($image, $theme, $premium, $style === 'sound_back');
    } elseif ($style === 'city') {
        require_once __DIR__ . '/skyline.php';
        draw_city_dusk($image, $theme, $premium);
    } elseif ($style === 'orbit') {
        draw_orbit_sky($image, $theme, $premium, $observe);
    } else {
        draw_mountain_lake($image, $theme, $premium, $observe);
    }
    if ($observe) {
        $observe(3, $image);
        return $image;
    }
    $temp = $file . '.' . bin2hex(random_bytes(5));
    if (@imagepng($image, $temp, 2)) {
        @rename($temp, $file);
    }
    if (is_file($temp)) {
        @unlink($temp);
    }
    return $image;
}

/** 单独的伪随机序列保证每次预览和下载的山形、星空一致。 */
function scenery_random($seed)
{
    return static function ($from, $to) use (&$seed) {
        $seed = ($seed * 48271) % 2147483647;
        return $from + (int) floor(($to - $from + 1) * $seed / 2147483647);
    };
}

/** 分形折线。多层粗糙度生成山脊的远近和轮廓。 */
function mountain_profile($points, $roughness, $random)
{
    $profile = array_fill(0, 1501, 0);
    foreach ($points as $x => $y) {
        $profile[$x] = $y;
    }
    $xs = array_keys($points);
    $segments = array();
    for ($i = 1; $i < count($xs); $i++) {
        $segments[] = array($xs[$i - 1], $xs[$i]);
    }
    while ($segments) {
        list($a, $b) = array_pop($segments);
        if ($b - $a <= 1) {
            continue;
        }
        $mid = intdiv($a + $b, 2);
        $spread = (int) round($roughness * pow($b - $a, .68));
        $profile[$mid] = (int) round(($profile[$a] + $profile[$b]) / 2) + $random(-$spread, $spread);
        $segments[] = array($a, $mid);
        $segments[] = array($mid, $b);
    }
    return $profile;
}

function mountain_pine($img, $x, $base, $height, $color, $random)
{
    $tip = $base - $height;
    $lean = $random(-2, 2);
    imageline($img, $x, $base, $x + $lean, $tip, $color);
    for ($i = 1; $i <= 14; $i++) {
        $y = $tip + (int) round($height * $i / 17);
        $reach = max(1, (int) ($height * .17 * ($i + 1) / 15));
        foreach (array(-1, 1) as $direction) {
            $side = $x + $direction * $random((int) ($reach / 2), $reach + 1);
            $end = $y + (int) ($height * .085);
            imageline($img, $x + $lean, $y, $side, $end, $color);
            imageline($img, $x, $end, $side, $end - 1, $color);
        }
    }
}

function mountain_band($img, $points, $base, $rgb, $mist, $depth, $random, $trees = 0)
{
    $profile = mountain_profile($points, .85 + $trees * .01, $random);
    $ramp = array();
    for ($i = 0; $i <= 40; $i++) {
        $ramp[] = card_color($img, card_mix_color($rgb, $mist, $depth * pow($i / 40, 1.35)));
    }
    for ($x = 0; $x < 1500; $x++) {
        $ridge = $profile[$x];
        if ($ridge >= $base) {
            continue;
        }
        $bottom = min(900, $base);
        $h = $bottom - $ridge;
        $wash = (int) (3 * sin($x * .006) + 2 * sin($x * .023));
        for ($step = 0; $step < 40; $step++) {
            $top = $ridge + (int) ($h * $step / 40);
            $end = $ridge + (int) ($h * ($step + 1) / 40) - 1;
            if ($end >= $top) {
                $tone = max(0, min(40, $step + $wash + $random(-1, 1)));
                imageline($img, $x, $top, $x, $end, $ramp[$tone]);
            }
        }
        if ($trees > 0 && $x % 3 === 0 && $h > 10 && $random(1, 5) > 1) {
            mountain_pine($img, $x, $ridge + 4, $random(4, $trees), $ramp[0], $random);
        }
    }
}

function scenery_polygon($image, $points, $color)
{
    if (PHP_VERSION_ID >= 80100) {
        imagefilledpolygon($image, $points, $color);
    } else {
        imagefilledpolygon($image, $points, intdiv(count($points), 2), $color);
    }
}

function draw_mountain_lake($img, $theme, $premium, $observe = null)
{
    $random = scenery_random(37102);
    $main = $theme['main'];
    $ink = card_mix_color($theme['dark'], $main, .36);
    $paper = array(253, 249, 235);
    $mist = card_mix_color($paper, $main, .12);
    $sun = card_mix_color($theme['accent'], array(247, 118, 62), .62);
    $water = card_mix_color($paper, $main, .29);
    v_gradient($img, 0, 0, 1499, 631, card_mix_color($paper, $main, .08), $paper);
    v_gradient($img, 0, 632, 1499, 899, $mist, $water);
    if ($observe) $observe(2, $img);
    glow($img, 1105, 276, 460, array(255, 223, 172), 125, 42);
    imagefilledellipse($img, 1118, 237, 180, 180, card_color($img, $sun));
    for ($i = 0; $i < 55; $i++) {
        $y = $random(220, 336);
        $x = $random(922, 1210);
        imageline($img, $x, $y, $x + $random(10, 200), $y, card_color($img, $paper, $random(105, 126)));
    }

    imageantialias($img, false);
    $bands = array(
        array(array(0=>615, 227=>649, 579=>604, 720=>510, 882=>342, 947=>377, 1023=>291, 1090=>349, 1176=>272, 1240=>309, 1358=>209, 1500=>175), .20, 0),
        array(array(0=>650, 190=>600, 520=>633, 690=>571, 937=>460, 1060=>404, 1224=>356, 1350=>323, 1500=>237), .30, 0),
        array(array(0=>538, 118=>590, 440=>617, 644=>657, 864=>520, 970=>463, 1050=>508, 1195=>390, 1310=>469, 1500=>301), .42, 7),
        array(array(0=>610, 196=>629, 483=>700, 730=>663, 928=>568, 1009=>551, 1111=>496, 1176=>531, 1330=>387, 1500=>328), .58, 10),
    );
    foreach ($bands as $layer) {
        list($points, $strength, $trees) = $layer;
        mountain_band($img, $points, 638, card_mix_color($paper, $ink, $strength), $mist, .96, $random, $trees);
    }
    // 平行的水波与日光倒影。
    for ($i = 0; $i < 1550; $i++) {
        $x = $random(0, 1500);
        $y = $random(634, 899);
        $length = $random(3, 80);
        $tone = $i % 2 ? $main : $paper;
        if (abs($x - 1064) < $random(5, 120)) {
            $tone = $i % 3 ? $paper : $sun;
        }
        imageline($img, $x, $y, $x + $length, $y, card_color($img, $tone, $random(105, 125)));
    }
    mountain_band($img, array(0=>553, 128=>564, 289=>619, 504=>656, 628=>704, 810=>717, 1500=>835),
        707, card_mix_color($mist, $ink, .53), $mist, .97, $random, 15);
    mountain_band($img, array(0=>850, 780=>740, 930=>702, 1027=>638, 1180=>600, 1360=>479, 1500=>406),
        702, card_mix_color($main, $ink, .62), $mist, .91, $random, 18);
    mountain_band($img, array(0=>645, 80=>662, 148=>691, 219=>707, 355=>748, 523=>751, 714=>840, 1500=>990),
        782, card_mix_color($main, $ink, .81), $mist, .65, $random, 21);
    mountain_band($img, array(0=>1038, 696=>928, 913=>831, 1116=>717, 1248=>694, 1330=>620, 1410=>613, 1500=>553),
        900, card_mix_color($main, $ink, .77), $main, .64, $random, 32);
    mountain_band($img, array(0=>704, 120=>746, 243=>793, 341=>800, 535=>906, 1046=>945, 1253=>834, 1389=>747, 1500=>714),
        900, $ink, $theme['dark'], .27, $random, 50);

    imageantialias($img, true);
    $detail = card_color($img, $ink);
    foreach (array(array(922,174,15), array(873,154,23), array(850,201,12), array(964,158,9), array(809,189,9)) as $bird) {
        list($x, $y, $r) = $bird;
        $wing = (int) ($r * .33);
        for ($t = 0; $t <= 1; $t++) {
            imageline($img, $x - $r, $y - $wing, $x - (int) ($r * .4), $y - $wing + $t, $detail);
            imageline($img, $x - (int) ($r * .4), $y - $wing + $t, $x, $y + $t, $detail);
            imageline($img, $x, $y + $t, $x + (int) ($r * .45), $y - $wing + $t, $detail);
            imageline($img, $x + (int) ($r * .45), $y - $wing + $t, $x + $r, $y - $wing - 1, $detail);
        }
    }
    // 远处的一叶扁舟。
    scenery_polygon($img, array(784,741, 856,741, 843,748, 794,748), $detail);
    imageline($img, 819, 686, 819, 741, $detail);
    scenery_polygon($img, array(815,693, 785,731, 815,731), card_color($img, $ink, 18));
    scenery_polygon($img, array(823,701, 843,733, 823,733), card_color($img, $sun));
    for ($k = 0; $k < 9; $k++) {
        $y = 750 + 3 * $k;
        $x = $random(770, 820);
        imageline($img, $x, $y, $x + $random(4, 52), $y, card_color($img, $ink, 90 + 4 * $k));
    }
    if ($premium) {
        $gold = card_color($img, array(255, 221, 153), 29);
        imageellipse($img, 1118, 237, 223, 223, $gold);
        imagearc($img, 1118, 237, 240, 240, 185, 356, $gold);
        for ($i = 0; $i < 320; $i++) {
            $x = $random(1030, 1498);
            $y = $random(660, 895);
            imagefilledellipse($img, $x, $y, $i % 4 + 1, $i % 4 + 1, card_color($img, array(245, 210, 142), $random(53, 113)));
        }
    }
    for ($i = 0; $i < 67000; $i++) {
        $c = $i % 2 ? $ink : $paper;
        imagesetpixel($img, $random(0, 1499), $random(0, 899), card_color($img, $c, $random(117, 126)));
    }
}

function draw_orbit_sky($img, $theme, $premium, $observe = null)
{
    $random = scenery_random(455);
    $main = $theme['main'];
    $accent = $theme['accent'];
    $dark = card_mix_color($theme['dark'], array(8, 15, 44), .47);
    $light = card_mix_color($main, array(201, 252, 255), .66);
    v_gradient($img, 0, 0, 1499, 899, $dark, card_mix_color($dark, $main, .32));
    if ($observe) $observe(2, $img);
    glow($img, 1194, 430, 810, $main, 125, 54);
    glow($img, 1194, 487, 481, $light, 124, 46);
    glow($img, 348, 985, 485, $accent, 125, 19);
    for ($i = 0; $i < 1950; $i++) {
        $x = $random(1, 1499);
        $y = $random(1, 899);
        $size = $i % 23 ? 1 : $random(2, 4);
        $star = card_color($img, $light, $random(31, 120));
        imagefilledellipse($img, $x, $y, $size, $size, $star);
        if ($i % 89 === 0) {
            imageline($img, $x - 5, $y, $x + 5, $y, $star);
            imageline($img, $x, $y - 5, $x, $y + 5, $star);
        }
    }
    $cx = 1160;
    $cy = 413;
    $radius = 252;
    $tilt = -.43;
    // 行星背后的轨道先画，前景半环稍后叠加。
    for ($pass = 0; $pass < 2; $pass++) {
        $nrings = $premium ? 30 : 14;
        for ($ring = 0; $ring < $nrings; $ring++) {
            $rx = 328 + $ring * 6;
            $ry = 75 + $ring * 2;
            $tint = card_mix_color($light, $accent, $ring / $nrings);
            $color = card_color($img, $tint, $ring % 6 === 0 ? 18 : $random(50, 99));
            for ($i = 0; $i <= 180; $i++) {
                $angle = deg2rad($i + ($pass ? 0 : 180));
                $u = $rx * cos($angle);
                $v = $ry * sin($angle);
                $x = (int) round($cx + $u * cos($tilt) - $v * sin($tilt));
                $y = (int) round($cy + $u * sin($tilt) + $v * cos($tilt));
                if ($i > 0) {
                    imageline($img, $prevX, $prevY, $x, $y, $color);
                }
                $prevX = $x;
                $prevY = $y;
            }
        }
        if (!$pass) {
            $rim = card_color($img, $light);
            imagefilledellipse($img, $cx, $cy, $radius * 2 + 4, $radius * 2 + 4, $rim);
            for ($dy = -$radius; $dy <= $radius; $dy++) {
                $span = (int) sqrt($radius * $radius - $dy * $dy);
                $k = ($dy + $radius) / ($radius * 2);
                $band = sin($dy * .037) * .035 + sin($dy * .17) * .016;
                $rgb = card_mix_color($dark, $main, min(1, max(.015, pow(1 - $k, 1.9) + $band)));
                $rgb = card_mix_color($rgb, $light, pow(1 - $k, 9));
                imageline($img, $cx - $span, $cy + $dy, $cx + $span, $cy + $dy, card_color($img, $rgb));
            }
        }
    }
    $spark = card_color($img, $accent);
    imagefilledellipse($img, 890, 172, 44, 44, $spark);
    imagefilledellipse($img, 881, 164, 10, 10, card_color($img, $light, 52));
    if ($premium) {
        imagearc($img, 1160, 413, 796, 796, 92, 276, card_color($img, $light, 64));
        imagearc($img, 1160, 413, 812, 812, 130, 287, card_color($img, $light, 91));
        imagefilledellipse($img, 762, 413, 12, 12, $spark);
    }
}

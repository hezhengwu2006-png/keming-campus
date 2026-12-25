<?php
/** 音潮：固定唱片底图及每张名片独有的珠光音轨。仅由 GD 绘制。 */
require_once __DIR__ . '/melody.php';

function km_sound_palette($theme)
{
    $a = card_mix_color($theme['main'], array(97, 237, 255), .53);
    $b = card_mix_color($theme['accent'], array(255, 204, 187), .38);
    $c = card_mix_color($theme['main'], array(150, 107, 255), .68);
    return array($a, $b, $c);
}

function km_ink($rgb)
{
    return (min(255, max(0, (int) $rgb[0])) << 16) |
        (min(255, max(0, (int) $rgb[1])) << 8) | min(255, max(0, (int) $rgb[2]));
}

/** 同心细纹、照明角度、薄膜彩色反射和纸质中心标签。 */
function km_record($img, $cx, $cy, $r, $theme, $premium)
{
    list($a, $b, $c) = km_sound_palette($theme);
    $base = card_mix_color(array(6, 10, 24), $theme['dark'], .44);
    $label = card_mix_color($a, $theme['main'], .62);
    $random = scenery_random(17829);
    $radius = $r + 2;
    glow($img, $cx, $cy, (int)($r * 1.26), $c, 119, 17);
    imagefilledellipse($img, $cx + 10, $cy + 14, 2 * $r + 10, 2 * $r + 10, card_color($img, array(1,6,16), 42));
    for ($y = max(0, $cy-$radius); $y <= min(899, $cy+$radius); $y++) {
        $dy = $y - $cy;
        $w = (int) sqrt($radius * $radius - $dy * $dy);
        for ($x = max(0, $cx-$w); $x <= min(1499, $cx+$w); $x++) {
            $dx = $x - $cx;
            $rho = sqrt($dx * $dx + $dy * $dy);
            $t = $rho / $r;
            $angle = atan2($dy, $dx) + .67;
            $u = sin($angle);
            $v = cos($angle);
            $inner = $t < .31;
            if ($inner) {
                $k = .5 + ($dx + $dy) / ($r * 1.25);
                $noise = $random(-8, 8);
                $rgb = array();
                for ($j=0; $j<3; $j++) $rgb[] = $label[$j] * (1-$k) + $b[$j] * $k + $noise;
            } else {
                $reflection = pow(abs($v), 17) * .47 + pow(abs($u), 28) * .22;
                $reflection += .65 * pow(abs(cos($angle+.15)), 185) + .19 * pow(abs(sin($angle-.59)), 52);
                $groove = sin($rho * 2.51) * 7 + sin($rho * 1.72 + .9) * 3 + sin($rho * .22) * 4;
                if ($t < .375 || $t > .978) $groove = -6;
                $shine = .08 + $reflection * .87;
                if ($t > .995) $shine = .74;
                $mix = .5 + .5 * cos($angle * 3 + 2.7 * $t);
                $shift = ($premium ? .25 : .13) * (1 + sin(8 * $angle + $t * 2));
                $rgb = array();
                for ($j = 0; $j<3; $j++) {
                    $metal = ($a[$j] * $mix + $b[$j] * (1 - $mix)) * (1 - $shift) + $c[$j] * $shift;
                    $rgb[] = $base[$j] + $shine * $metal + $groove * (1 + $reflection) + ($t > 1 ? 45 : 0);
                }
            }
            imagesetpixel($img, $x, $y, km_ink($rgb));
        }
    }
    foreach (array(.149,.286,.306,.352,.381,.502,.707,.86,.963,.99) as $k) {
        $s = (int) round(2 * $k * $r);
        imageellipse($img, $cx, $cy, $s, $s, card_color($img,array(248,241,211), $k < .32 ? 59 : 76));
    }
    imagefilledellipse($img, $cx, $cy, 24, 24, card_color($img, array(255,245,212)));
    imagefilledellipse($img, $cx, $cy, 18, 18, card_color($img, $base));
}

function km_sound_plate($img, $theme, $vip, $flip)
{
    list($a,$b,$c) = km_sound_palette($theme);
    $dark = card_mix_color($theme['dark'], array(5, 8, 29), .6);
    $tint = card_mix_color($theme['main'], array(56, 52, 116), .49);
    $start = card_mix_color($dark, $tint, .14);
    $end = card_mix_color($dark, $tint, .48);
    v_gradient($img,0,0,1499,899,$start,$end);
    glow($img, 1250, 158, 762, $theme['main'], 121, 22);
    glow($img, 560, 926, 567, $c, 123, 15);
    glow($img, 1500, 690, 479, $b, 123, 18);
    $random = scenery_random(25189);
    for ($k=0; $k<($vip ? 2450 : 1320); $k++) {
        $x=$random(0,1499);
        $y=$random(0,899);
        if ($x < 760 && $y < 525 && $random(0,10) < 10) continue;
        $rgb = $k % 2 ? $a : array(250,241,222);
        $size = $k % 57 === 1 ? 3 : 1;
        imagefilledellipse($img,$x,$y,$size,$size,card_color($img,$rgb,$random(42,110)));
        if ($k%149 === 0) {
            $color=card_color($img, $rgb, 50);
            imageline($img,$x-6,$y,$x+6,$y,$color);
            imageline($img,$x,$y-8,$x,$y+8,$color);
        }
    }
    $cx = $flip ? 1170 : 1100;
    $cy = $flip ? 279 : 357;
    $r = $flip ? 206 : 264;
    foreach (array(40, 54, 110, 211) as $dist) {
        $s = 2 * ($r + $dist);
        imageellipse($img, $cx,$cy,$s,$s,card_color($img, $a, 94 + (int)($dist/10)));
    }
    if ($vip) {
        for ($j=0; $j<144; $j++) {
            $rad = $j * M_PI / 72;
            $x=cos($rad); $y=sin($rad);
            $t = $r+55; $l=$j%6 === 0 ? 20 : 7;
            imageline($img,(int)($cx+$x*$t),(int)($cy+$y*$t),(int)($cx+$x*($t+$l)),(int)($cy+$y*($t+$l)),card_color($img,$a,55));
        }
    }
    km_record($img,$cx,$cy,$r,$theme,$vip);
}

/**
 * 纸带以八列的亮点表示音高。上沿 16 位记录标识、音色、速度与校验值。
 * 几何布局和 CRC-8 与 assets/reader.js 成对维护，点阵内没有身份字段。
 */
function km_print_word($score)
{
    $voice = array_search($score['voice'],array_keys(KM_VOICES),true);
    $speed = array_search($score['tempo'],array(76,96,120),true);
    $tag = 0xb0 | ($voice << 2) | $speed;
    $crc = 0;
    foreach (array_merge(array($tag),array_map('intval',str_split($score['notes']))) as $v) {
        $crc ^= $v;
        for ($i=0;$i<8;$i++) {
            $crc = (($crc << 1) ^ (($crc & 128) ? 7 : 0)) & 255;
        }
    }
    return ($tag << 8) | $crc;
}

function km_draw_score_strip($img, $score, $digits)
{
    $word = km_print_word($score);
    $paper=card_color($img,array(9,26,48));
    $white=card_color($img,array(255,245,203));
    $cyan=card_color($img,array(57,249,207));
    $dim=card_color($img,array(59,83,103));
    round_fill($img,85,598,605,806,20,$paper);
    round_stroke($img,85,598,605,806,19,card_color($img,array(147,218,232),74));
    foreach(array(105,585) as $x)foreach(array(618,786) as $y) {
        imagefilledellipse($img,$x,$y,21,21,$cyan);
        imagefilledellipse($img,$x,$y,7,7,$paper);
    }
    for($i=0;$i<16;$i++) {
        $lit=($word>>(15-$i))&1;
        $s=$lit?11:6;
        imagefilledellipse($img,135+$i*28,618,$s,$s,$lit?$white:$dim);
    }
    foreach ($digits as $j=>$digit) {
        $x=135+60*$j;
        for ($q=1;$q<=8;$q++) {
            $y=758-($q-1)*16;
            $s=$digit===$q?13:5;
            imagefilledellipse($img,$x,$y,$s,$s,$digit===$q?$white:$dim);
        }
    }
}

/** 与前端播放灯点共用坐标。八个节点的高度就是八个音。 */
function km_draw_sound($img, $data, $theme, $flip, $vip)
{
    $score = km_score($data);
    $digits = array_map('intval', str_split($score['notes']));
    list($a,$b,$c) = km_sound_palette($theme);
    $nodes=array();
    foreach ($digits as $i=>$n) $nodes[] = 777 - ($n - 1) * 23;
    $rgb = array(array(173,226,255), $a, $c, $b, array(255,232,188), $a);
    $random = scenery_random(8561);
    $steps = $vip ? 102 : 72;
    $strip=array();
    $last=array();
    for ($x=0; $x<1500; $x++) {
        $t = max(0, min(7, ($x-120) / 180));
        $i = min(6, (int)$t);
        $p = $t-$i;
        $mid = $nodes[$i] + ($nodes[$i+1] - $nodes[$i]) * (.5-.5*cos(M_PI*$p));
        $mid += ($x < 120 ? -.36 * (120-$x) : ($x > 1380 ? .36*($x-1380) : 0));
        $mid += 15*sin(($x-120)*M_PI/180);
        $scale = 70 + 53 * sin($x * .008 + 1) + 37*cos($x*.004);
        $f = $x / 300; $pos=(int)$f;
        $col=card_mix_color($rgb[$pos],$rgb[$pos+1],$f-$pos);
        $strip[]=array($mid,$scale,$col);
    }
    if ($flip) {
        $line=card_color($img,array(193,224,232),66);
        imageline($img,105,586,1395,586,$line);
        km_draw_score_strip($img, $score, $digits);
        $caption = implode(' ', $digits) . '   /   ' . KM_VOICES[$score['voice']] . '   ' . $score['tempo'] . ' BPM';
        draw_fitted_line($img,$caption,font_path('regular'),19,107,835,520,card_color($img,array(229,244,255)));
        return;
    }
    // 色带在节点之间平滑过渡，乐谱改变时波峰会同步移动。
    for ($x=0;$x<1500;$x++) {
        list($mid,$scale,$color)=$strip[$x];
        for ($k=0;$k<$steps;$k++) {
            $p=$k / ($steps-1);
            $offset=($p-.52)*$scale + sin($x*.010 + $p*8.7)*41 + sin(.005*$x - $p*3.1)*22;
            $y=(int)($mid+$offset);
            $ink=card_color($img, $color, (int)(65+47*abs($p-.55)));
            if($x) imageline($img,$x-1,$last[$k],$x,$y,$ink);
            $last[$k]=$y;
        }
        if ($x % 3 === 0) {
            $dy=$random(-120,119);
            $sz = $random(0,10)===2 ? 3 : 1;
            imagefilledellipse($img,$x,(int)($mid+$dy),$sz,$sz,card_color($img,$color,$random(5,76)));
        }
        if ($x%2===0) {
            $y=(int)$mid;
            if ($x) imageline($img, $x-2, $before, $x, $y, card_color($img, array(250,250,235),13));
            $before=$y;
        }
    }
    foreach ($nodes as $i=>$y) {
        $x=120+180*$i;
        $tone=$strip[$x][2];
        glow($img,$x,$y,42,$tone,106,18);
        imageellipse($img,$x,$y,37,37,card_color($img,array(255,252,226),32));
        imagefilledellipse($img,$x,$y,17,17,card_color($img,array(255,255,249)));
    }
}

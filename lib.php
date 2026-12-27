<?php
/**
 * 刻名 · 渲染核心库（v2 重设计）
 *
 * 设计思路：不套模板、不做「左边色块右边文字」的老版式，
 * 改成深色极光底 + 玻璃面板 + 巨型姓名 + 篆刻印章的编辑感版式。
 * 全部纯 GD，无外部库、无图片素材。
 *
 * 用到的技巧：
 *   · 逐行插值渐变      —— 背景底色
 *   · 同心圆叠色发光    —— 极光光晕
 *   · 逐像素圆形遮罩    —— 圆形头像
 *   · 圆角矩形（矩形+四角圆弧）
 *   · Code 39 条形码    —— 名片背面
 */

const CAPTCHA_LENGTH = 6;

/* ---------------- 字体 ---------------- */

/** FreeType 在部分 Windows 环境中使用系统代码页读取含中文的路径。 */
function font_loadable($file)
{
    static $known = array();
    if (!$file) {
        return false;
    }
    if (!isset($known[$file])) {
        $known[$file] = @imagettfbbox(12, 0, $file, '名A') !== false;
    }
    return $known[$file];
}

function font_path($kind = 'regular')
{
    static $cache = array();
    if (isset($cache[$kind])) {
        return $cache[$kind];
    }
    $local = __DIR__ . '/fonts/NotoSansSC-Regular.ttf';
    $brush = __DIR__ . '/fonts/MaShanZheng-Regular.ttf';
    $map = array(
        'display' => array($brush, 'C:/Windows/Fonts/STXINGKA.TTF', 'C:/Windows/Fonts/simkai.ttf', 'C:/Windows/Fonts/msyhbd.ttc', $local),
        'calligraphy' => array('C:/Windows/Fonts/simkai.ttf', $brush, 'C:/Windows/Fonts/STKAITI.TTF', 'C:/Windows/Fonts/simsun.ttc', $local),
        'bold'    => array('C:/Windows/Fonts/msyhbd.ttc', 'C:/Windows/Fonts/simhei.ttf', 'C:/Windows/Fonts/simsun.ttc', $local),
        'regular' => array('C:/Windows/Fonts/msyh.ttc',   'C:/Windows/Fonts/simhei.ttf', 'C:/Windows/Fonts/simsun.ttc', $local),
        'kai'     => array('C:/Windows/Fonts/simsun.ttc', 'C:/Windows/Fonts/simhei.ttf', 'C:/Windows/Fonts/msyh.ttc', $local),
        'mono'    => array('C:/Windows/Fonts/consola.ttf', 'C:/Windows/Fonts/cour.ttf', $local),
    );
    $list = isset($map[$kind]) ? $map[$kind] : $map['regular'];
    foreach ($list as $path) {
        if (!is_file($path)) {
            continue;
        }
        if (font_loadable($path)) {
            return $cache[$kind] = $path;
        }
        if (function_exists('sapi_windows_cp_conv')) {
            $ansi = sapi_windows_cp_conv(65001, sapi_windows_cp_get('ansi'), $path);
            if (font_loadable($ansi)) {
                return $cache[$kind] = $ansi;
            }
        }
    }
    return $cache[$kind] = '';
}

/** 兼容旧调用（验证码、条形码用） */
function get_font_path()
{
    return font_path('kai');
}

/* ---------------- 配色 ---------------- */

/**
 * 名片配色。gradient 供渐变主题使用，light 标记浅色正面。
 */
function themes()
{
    return array(
        'teal'   => array('name' => '墨青', 'dark' => array(7, 18, 21),  'main' => array(37, 143, 148), 'accent' => array(232, 138, 74)),
        'celadon' => array(
            'name' => '海盐青瓷', 'dark' => array(14, 54, 59), 'main' => array(52, 139, 130),
            'accent' => array(29, 104, 111), 'light' => true,
            'gradient' => array(array(248, 252, 236), array(177, 227, 207), array(96, 181, 183)),
        ),
        'aurora' => array(
            'name' => '极光青紫', 'dark' => array(13, 18, 47), 'main' => array(110, 78, 189),
            'accent' => array(107, 231, 204),
            'gradient' => array(array(16, 21, 52), array(65, 47, 126), array(23, 119, 128)),
        ),
        'coral' => array(
            'name' => '珊瑚落日', 'dark' => array(44, 24, 53), 'main' => array(186, 75, 110),
            'accent' => array(255, 173, 120),
            'gradient' => array(array(42, 23, 56), array(118, 47, 93), array(193, 82, 68)),
        ),
        'orange' => array('name' => '琥珀', 'dark' => array(22, 13, 9),  'main' => array(206, 106, 44), 'accent' => array(64, 158, 148)),
        'green'  => array('name' => '松墨', 'dark' => array(9, 17, 12),  'main' => array(66, 138, 92),  'accent' => array(222, 168, 78)),
        'blue'   => array('name' => '夜蓝', 'dark' => array(8, 13, 24),  'main' => array(58, 110, 176), 'accent' => array(232, 138, 74)),
        'plum'   => array('name' => '绛紫', 'dark' => array(18, 10, 20), 'main' => array(132, 72, 138), 'accent' => array(236, 170, 96)),
        'ink'    => array('name' => '玄石', 'dark' => array(13, 14, 16), 'main' => array(96, 106, 112), 'accent' => array(198, 158, 74)),
        'sakura' => array('name' => '樱粉', 'dark' => array(24, 11, 18), 'main' => array(206, 96, 122), 'accent' => array(238, 186, 128)),
        'gold'   => array('name' => '鎏金', 'dark' => array(20, 16, 9),  'main' => array(172, 136, 64), 'accent' => array(216, 108, 82)),
    );
}

function get_theme($key)
{
    $all = themes();
    return isset($all[$key]) ? $all[$key] : $all['teal'];
}

/** 给配色选项和画廊筛选生成同一套色样。 */
function theme_swatch($theme)
{
    if (isset($theme['gradient'])) {
        $stops = array_map(function ($rgb) {
            return 'rgb(' . implode(',', $rgb) . ')';
        }, $theme['gradient']);
        return 'linear-gradient(135deg,' . implode(',', $stops) . ')';
    }
    return 'linear-gradient(135deg,rgb(' . implode(',', $theme['main']) . ') 55%,rgb(' .
           implode(',', $theme['accent']) . ') 55%)';
}

function e($s)
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

/* ---------------- 品牌 ---------------- */

/**
 * 产品名。集中在 pay_config.php 的 brand 配置，全站标题/导航/页脚统一读它，
 * 将来换名字只改配置不动代码。配置缺失时回退「刻名」。
 */
function brand()
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $name = '刻名';
    $file = __DIR__ . '/pay_config.php';
    if (is_file($file)) {
        $cfg = require $file;
        if (is_array($cfg) && !empty($cfg['brand'])) {
            $name = (string)$cfg['brand'];
        }
    }
    $cache = $name;
    return $cache;
}

/** 品牌口号（副标题） */
function brand_slogan()
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $slogan = '青春留影 · 电子名片';
    $file = __DIR__ . '/pay_config.php';
    if (is_file($file)) {
        $cfg = require $file;
        if (is_array($cfg) && !empty($cfg['brand_slogan'])) {
            $slogan = (string)$cfg['brand_slogan'];
        }
    }
    $cache = $slogan;
    return $cache;
}

/* ---------------- 绘图小工具 ---------------- */

function card_mix_color($from, $to, $fraction)
{
    return array_map(function ($start, $end) use ($fraction) {
        return (int) round($start + ($end - $start) * $fraction);
    }, $from, $to);
}

function card_color($img, $rgb, $alpha = 0)
{
    return imagecolorallocatealpha($img, $rgb[0], $rgb[1], $rgb[2], $alpha);
}

/** 沿左上到右下混合多段色彩。 */
function draw_card_gradient($img, $stops)
{
    $right = imagesx($img) - 1;
    $bottom = imagesy($img) - 1;
    $span = $right + $bottom;
    $segments = count($stops) - 1;

    for ($offset = 0; $offset <= $span; $offset++) {
        $progress = $offset * $segments / $span;
        $segment = min($segments - 1, (int) $progress);
        $rgb = card_mix_color($stops[$segment], $stops[$segment + 1], $progress - $segment);
        $x1 = max(0, $offset - $bottom);
        $x2 = min($right, $offset);
        imageline($img, $x1, $offset - $x1, $x2, $offset - $x2, card_color($img, $rgb));
    }
}

/** 竖向渐变填充 */
function v_gradient($img, $x1, $y1, $x2, $y2, $from, $to)
{
    $h = max(1, $y2 - $y1);
    for ($y = $y1; $y <= $y2; $y++) {
        $k = ($y - $y1) / $h;
        $c = imagecolorallocate(
            $img,
            (int)($from[0] + ($to[0] - $from[0]) * $k),
            (int)($from[1] + ($to[1] - $from[1]) * $k),
            (int)($from[2] + ($to[2] - $from[2]) * $k)
        );
        imagefilledrectangle($img, $x1, $y, $x2, $y, $c);
    }
}

/** 光晕：由外向内一圈圈叠半透明色，中心自然更亮 */
function glow($img, $cx, $cy, $r, $rgb, $alpha = 118, $steps = 44)
{
    for ($i = $steps; $i > 0; $i--) {
        $rr = (int)($r * $i / $steps);
        $c = imagecolorallocatealpha($img, $rgb[0], $rgb[1], $rgb[2], $alpha);
        imagefilledellipse($img, $cx, $cy, $rr * 2, $rr * 2, $c);
    }
}

/** 圆角矩形填充 */
function round_fill($img, $x1, $y1, $x2, $y2, $r, $color)
{
    imagefilledrectangle($img, $x1 + $r, $y1, $x2 - $r, $y2, $color);
    imagefilledrectangle($img, $x1, $y1 + $r, $x2, $y2 - $r, $color);
    imagefilledellipse($img, $x1 + $r, $y1 + $r, $r * 2, $r * 2, $color);
    imagefilledellipse($img, $x2 - $r, $y1 + $r, $r * 2, $r * 2, $color);
    imagefilledellipse($img, $x1 + $r, $y2 - $r, $r * 2, $r * 2, $color);
    imagefilledellipse($img, $x2 - $r, $y2 - $r, $r * 2, $r * 2, $color);
}

/** 圆角矩形描边 */
function round_stroke($img, $x1, $y1, $x2, $y2, $r, $color)
{
    imageline($img, $x1 + $r, $y1, $x2 - $r, $y1, $color);
    imageline($img, $x1 + $r, $y2, $x2 - $r, $y2, $color);
    imageline($img, $x1, $y1 + $r, $x1, $y2 - $r, $color);
    imageline($img, $x2, $y1 + $r, $x2, $y2 - $r, $color);
    imagearc($img, $x1 + $r, $y1 + $r, $r * 2, $r * 2, 180, 270, $color);
    imagearc($img, $x2 - $r, $y1 + $r, $r * 2, $r * 2, 270, 360, $color);
    imagearc($img, $x2 - $r, $y2 - $r, $r * 2, $r * 2, 0, 90, $color);
    imagearc($img, $x1 + $r, $y2 - $r, $r * 2, $r * 2, 90, 180, $color);
}

/** 按边长居中裁成正方形 */
function square_avatar($tmpFile, $size, $zoom = 1)
{
    if (!$tmpFile || !file_exists($tmpFile)) {
        return null;
    }
    $info = @getimagesize($tmpFile);
    if (!$info) {
        return null;
    }
    switch ($info[2]) {
        case IMAGETYPE_JPEG: $src = @imagecreatefromjpeg($tmpFile); break;
        case IMAGETYPE_PNG:  $src = @imagecreatefrompng($tmpFile);  break;
        case IMAGETYPE_GIF:  $src = @imagecreatefromgif($tmpFile);  break;
        default: return null;
    }
    if (!$src) {
        return null;
    }
    $sw = imagesx($src);
    $sh = imagesy($src);
    $side = max(1, (int) (min($sw, $sh) / max(1, $zoom)));
    $sx = (int)(($sw - $side) / 2);
    $sy = (int)(($sh - $side) / 2);

    $dst = imagecreatetruecolor($size, $size);
    imagecopyresampled($dst, $src, 0, 0, $sx, $sy, $size, $size, $side, $side);
    imagedestroy($src);
    return $dst;
}

/** 把方形头像裁成圆形（逐像素遮罩），返回带透明通道的图 */
function circle_avatar($file, $diameter, $zoom = 1)
{
    $sq = square_avatar($file, $diameter, $zoom);
    if (!$sq) {
        return null;
    }
    $out = imagecreatetruecolor($diameter, $diameter);
    imagealphablending($out, false);
    imagesavealpha($out, true);
    $trans = imagecolorallocatealpha($out, 0, 0, 0, 127);
    imagefill($out, 0, 0, $trans);

    $r = $diameter / 2;
    $r2 = $r * $r;
    for ($y = 0; $y < $diameter; $y++) {
        for ($x = 0; $x < $diameter; $x++) {
            $dx = $x - $r + 0.5;
            $dy = $y - $r + 0.5;
            if ($dx * $dx + $dy * $dy <= $r2) {
                imagesetpixel($out, $x, $y, imagecolorat($sq, $x, $y));
            }
        }
    }
    imagedestroy($sq);
    return $out;
}

/** 让文字宽度不超过 $maxW，返回合适的字号 */
function fit_size($text, $font, $size, $maxW, $min = 10)
{
    if (!font_loadable($font)) {
        return $size;   // 没有可用字体时原样返回，交给调用方降级
    }
    while ($size > $min) {
        $bb = imagettfbbox($size, 0, $font, $text);
        if (($bb[2] - $bb[0]) <= $maxW) {
            break;
        }
        $size -= 1;
    }
    return $size;
}

/* ---------------- 名片主体 ---------------- */

/**
 * 画一张深色设计款名片（900×540）
 * @param array  $data  name/student_no/major/class_name/motto
 * @param array  $theme 配色
 * @param string $avatarFile 头像文件，可空
 * @param bool   $showSeal 是否画右下角印章
 */
function draw_card($data, $theme, $avatarFile = '', $showSeal = true, $watermark = '')
{
    $W = 900;
    $H = 540;
    $img = imagecreatetruecolor($W, $H);

    $dark   = $theme['dark'];
    $main   = $theme['main'];
    $accent = $theme['accent'];

    $fontB = font_path('bold');
    $fontR = font_path('regular');
    $fontK = font_path('kai');
    $fontM = font_path('mono');

    $light = !empty($theme['light']);
    if (isset($theme['gradient'])) {
        draw_card_gradient($img, $theme['gradient']);
    } else {
        $dark2 = array(min(255, $dark[0] + 9), min(255, $dark[1] + 11), min(255, $dark[2] + 12));
        v_gradient($img, 0, 0, $W, $H, $dark, $dark2);
    }

    if ($light) {
        glow($img, -35, 60, 420, array(255, 255, 242), 126, 32);
    } else {
        glow($img, 770, -80, 390, $accent, 125);
        glow($img, 0, 570, 360, $main, 125);
        glow($img, 790, 470, 230, $main, 127);
    }
    $ink = $light ? $dark : array(255, 255, 255);

    // 3. 细网格（很淡，只看得出层次）
    $grid = card_color($img, $ink, $light ? 118 : 124);
    for ($x = 56; $x <= 844; $x += 88) {
        imageline($img, $x, 0, $x, $H, $grid);
    }

    // 4. 右上一个大圆环，做几何切分
    $ring = card_color($img, $ink, 106);
    imageellipse($img, 812, 132, 460, 460, $ring);
    $ring2 = card_color($img, $ink, 118);
    imageellipse($img, 812, 132, 520, 520, $ring2);

    $text    = card_color($img, $ink);
    $soft    = card_color($img, $ink, $light ? 18 : 40);   // 次级文字
    $faint   = card_color($img, $ink, $light ? 42 : 78);   // 更淡
    $hair    = card_color($img, $ink, 104);  // 分隔线
    $acc     = imagecolorallocate($img, $accent[0], $accent[1], $accent[2]);

    // 6. 头像（圆形裁切 + 双环）
    $ax = 138; $ay = 236; $ar = 70;
    if ($avatarFile) {
        $cir = circle_avatar($avatarFile, $ar * 2);
        if ($cir) {
            imagecopy($img, $cir, $ax - $ar, $ay - $ar, 0, 0, $ar * 2, $ar * 2);
            imagedestroy($cir);
        }
    } else {
        // 没有头像：深色圆 + 姓氏
        $fc = imagecolorallocatealpha($img, 255, 255, 255, $light ? 45 : 118);
        imagefilledellipse($img, $ax, $ay, $ar * 2, $ar * 2, $fc);
        $first = function_exists('mb_substr') ? mb_substr($data['name'], 0, 1, 'UTF-8') : substr($data['name'], 0, 1);
        $s = fit_size($first, $fontB, 56, $ar * 1.2);
        $bb = imagettfbbox($s, 0, $fontB, $first);
        imagettftext($img, $s, 0, $ax - (int)(($bb[2] - $bb[0]) / 2), $ay + (int)($s * 0.36), $text, $fontB, $first);
    }
    imagesetthickness($img, 2);
    imageellipse($img, $ax, $ay, ($ar + 8) * 2, ($ar + 8) * 2, $acc);
    imagesetthickness($img, 1);
    imageellipse($img, $ax, $ay, ($ar + 18) * 2, ($ar + 18) * 2, $hair);

    // 7. 姓名（巨型，超长自动缩号）
    $nameSize = 62;
    while ($nameSize > 26) {
        $bb = imagettfbbox($nameSize, 0, $fontB, $data['name']);
        if (($bb[2] - $bb[0]) <= 400) break;
        $nameSize -= 2;
    }
    imagettftext($img, $nameSize, 0, 246, 244, $text, $fontB, $data['name']);

    // 8. 姓名下的专业 · 班级
    $sub = $data['major'] . ($data['class_name'] === '' ? '' : '  ·  ' . $data['class_name']);
    $subSize = fit_size($sub, $fontR, 15, 430);
    imagettftext($img, $subSize, 0, 248, 282, $soft, $fontR, $sub);

    // 9. 玻璃面板 + 寄语
    $px1 = 56; $py1 = 352; $px2 = 596; $py2 = 452;
    round_fill($img, $px1, $py1, $px2, $py2, 16, imagecolorallocatealpha($img, 255, 255, 255, $light ? 52 : 116));
    round_stroke($img, $px1, $py1, $px2, $py2, 16, card_color($img, $ink, 108));
    imagesetthickness($img, 3);
    imageline($img, $px1 + 22, $py1 + 22, $px1 + 22, $py2 - 22, $acc);
    imagesetthickness($img, 1);

    $mottoSize = fit_size($data['motto'], $fontK, 19, $px2 - $px1 - 70);
    imagettftext($img, $mottoSize, 0, $px1 + 44, (int)(($py1 + $py2) / 2 + $mottoSize * 0.36), $text, $fontK, $data['motto']);

    // 10. 右下角印章（竖排姓名，暗红/点缀色）
    if ($showSeal) {
        $sealText = imagecolorallocate($img, 255, 255, 255);
        $sx1 = 686; $sy1 = 350; $sx2 = 800; $sy2 = 464;
        round_fill($img, $sx1, $sy1, $sx2, $sy2, 10, imagecolorallocatealpha($img, 154, 42, 36, 22));
        imagesetthickness($img, 2);
        round_stroke($img, $sx1, $sy1, $sx2, $sy2, 10, imagecolorallocatealpha($img, 255, 236, 230, 60));
        imagesetthickness($img, 1);
        round_stroke($img, $sx1 + 7, $sy1 + 7, $sx2 - 7, $sy2 - 7, 6, imagecolorallocatealpha($img, 255, 236, 230, 86));

        $sealChars = array();
        $n = function_exists('mb_strlen') ? mb_strlen($data['name'], 'UTF-8') : strlen($data['name']);
        for ($i = 0; $i < min(3, $n); $i++) {
            $sealChars[] = mb_substr($data['name'], $i, 1, 'UTF-8');
        }
        $sealSize = count($sealChars) >= 3 ? 22 : 28;
        $gap = $sealSize + 6;
        $totalH = $gap * count($sealChars);
        $startY = (int)(($sy1 + $sy2 - $totalH) / 2 + $sealSize);
        foreach ($sealChars as $k => $ch) {
            $bb = imagettfbbox($sealSize, 0, $fontK, $ch);
            $w = $bb[2] - $bb[0];
            imagettftext($img, $sealSize, 0, (int)(($sx1 + $sx2 - $w) / 2), $startY + $k * $gap, $sealText, $fontK, $ch);
        }
    }

    // 10.5 细颗粒：像纸张/胶片那种细微噪点，屏幕上看不出，但整体不"塑料"
    for ($i = 0; $i < 26000; $i++) {
        $gx = mt_rand(0, $W - 1);
        $gy = mt_rand(0, $H - 1);
        $gv = mt_rand(0, 1) ? 255 : 0;
        imagesetpixel($img, $gx, $gy, imagecolorallocatealpha($img, $gv, $gv, $gv, mt_rand(120, 126)));
    }

    // 底部学号
    if ($data['student_no'] !== '') {
        imagettftext($img, 10, 0, 56, 496, $faint, $fontR, '学 号');
        $noSize = fit_size($data['student_no'], $fontM, 15, 240);
        imagettftext($img, $noSize, 0, 100, 497, $soft, $fontM, $data['student_no']);
    }

    // 12. 免费版水印：小字斜铺三处，像纸张暗纹，不压信息
    if ($watermark !== '') {
        $wmColor = card_color($img, $ink, $light ? 103 : 116);
        $spots = array(
            array(120, 300), array(430, 470), array(700, 250),
        );
        foreach ($spots as $sp) {
            imagettftext($img, 22, -20, $sp[0], $sp[1], $wmColor, $fontK, $watermark);
        }
    }

    return $img;
}


function card_png_bytes($image)
{
    ob_start();
    $saved = @imagepng($image);
    $bytes = ob_get_clean();
    return $saved && $bytes !== '' ? $bytes : null;
}

/** 左侧正面、右侧背面，保留两张图的原始像素。 */
function draw_card_spread($frontBytes, $backBytes)
{
    $front = $frontBytes !== null ? @imagecreatefromstring($frontBytes) : false;
    $back = $backBytes !== null ? @imagecreatefromstring($backBytes) : false;
    if (!$front || !$back) {
        if ($front) {
            imagedestroy($front);
        }
        if ($back) {
            imagedestroy($back);
        }
        return null;
    }

    $padding = 36;
    $gap = 24;
    $top = 74;
    $frontWidth = imagesx($front);
    $width = $padding * 2 + $frontWidth + $gap + imagesx($back);
    $height = $top + max(imagesy($front), imagesy($back)) + $padding;
    $sheet = imagecreatetruecolor($width, $height);
    $background = imagecolorallocate($sheet, 241, 245, 243);
    $ink = imagecolorallocate($sheet, 29, 58, 51);
    imagefill($sheet, 0, 0, $background);

    $backLeft = $padding + $frontWidth + $gap;
    imagecopy($sheet, $front, $padding, $top, 0, 0, $frontWidth, imagesy($front));
    imagecopy($sheet, $back, $backLeft, $top, 0, 0, imagesx($back), imagesy($back));

    $font = font_path('bold');
    if (font_loadable($font)) {
        imagettftext($sheet, 18, 0, $padding, 50, $ink, $font, '正面');
        imagettftext($sheet, 18, 0, $backLeft, 50, $ink, $font, '背面');
    }
    imagedestroy($front);
    imagedestroy($back);
    return $sheet;
}


/** 普通版背面。和正面配色配套，保留独立的条形码区域。 */
function draw_card_back($data, $theme, $showBarcode = true)
{
    $img = imagecreatetruecolor(900, 540);
    $dark = $theme['dark'];
    $main = $theme['main'];
    $accent = $theme['accent'];

    if (isset($theme['gradient'])) {
        $stops = $theme['gradient'];
        if (!empty($theme['light'])) {
            $stops = array_map(function ($rgb) use ($dark) {
                return card_mix_color($dark, $rgb, .24);
            }, $stops);
        }
        draw_card_gradient($img, $stops);
    } else {
        v_gradient($img, 0, 0, 899, 539, $dark, card_mix_color($dark, $main, .19));
        glow($img, 900, 95, 530, $main, 125);
        glow($img, 125, 633, 440, $accent, 126);
    }

    imageantialias($img, true);
    $grid = card_color($img, card_mix_color($dark, $main, .32));
    for ($x = 506; $x < 900; $x += 36) {
        imageline($img, $x, 0, $x, 342, $grid);
    }
    $arc = card_color($img, card_mix_color($main, $accent, .36));
    imageellipse($img, 813, 67, 480, 480, $arc);
    imageellipse($img, 813, 67, 514, 514, $grid);

    $bold = font_path('bold');
    $regular = font_path('regular');
    $mono = font_path('mono');
    $white = imagecolorallocate($img, 249, 251, 247);
    $label = card_color($img, card_mix_color($accent, array(245, 247, 236), .66));
    $rule = card_color($img, card_mix_color($dark, array(230, 239, 229), .40));
    $nameSize = fit_size($data['name'], $bold, 44, 784, 18);

    imagettftext($img, $nameSize, 0, 51, 174, $white, $bold, $data['name']);
    imagettftext($img, 12, 0, 53, 225, $label, $regular, '专业');
    $majorWidth = $data['class_name'] === '' ? 686 : 363;
    $majorSize = fit_size($data['major'], $regular, 17, $majorWidth);
    imagettftext($img, $majorSize, 0, 52, 262, $white, $regular, $data['major']);
    if ($data['class_name'] !== '') {
        imagettftext($img, 12, 0, 453, 225, $label, $regular, '班级');
        $classSize = fit_size($data['class_name'], $regular, 17, 352);
        imagettftext($img, $classSize, 0, 452, 262, $white, $regular, $data['class_name']);
    }

    imageline($img, 52, 355, 833, 355, $rule);
    if ($data['student_no'] !== '') {
        imagettftext($img, 12, 0, 52, 429, $label, $regular, '学号');
        imagettftext($img, 23, 0, 51, 468, $white, $mono, $data['student_no']);
    }

    if ($showBarcode && $data['student_no'] !== '') {
        draw_card_barcode($img, $data['student_no'], array(414, 385, 833, 484), 55, 2, $rule);
    }
    draw_trial_back_watermark($img);
    return $img;
}

function draw_trial_back_watermark($img)
{
    $color = card_color($img, array(249, 251, 247), 80);
    imagettftext($img, 19, -15, 754, 55, $color, font_path('kai'), '试用版');
}

/** 条形码按原像素合成，保留两侧留白。 */
function draw_card_barcode($img, $studentNo, $frame, $barHeight, $maxNarrow, $border)
{
    list($left, $top, $right, $bottom) = $frame;
    $white = imagecolorallocate($img, 255, 255, 255);
    round_fill($img, $left, $top, $right, $bottom, 10, $white);
    round_stroke($img, $left, $top, $right, $bottom, 10, $border);

    $modules = (strlen($studentNo) + 2) * 17;
    $narrow = min($maxNarrow, max(1, intdiv($right - $left - 74, $modules)));
    $barcode = barcode_png($studentNo, $barHeight, $narrow);
    $width = imagesx($barcode);
    $height = imagesy($barcode);
    imagecopy($img, $barcode, intdiv($left + $right - $width, 2),
              intdiv($top + $bottom - $height, 2), 0, 0, $width, $height);
    imagedestroy($barcode);
}

/* ============================================================
 * Code 39 条形码（背面用）
 * 每个字符 9 个元素（5 条 4 空），其中 3 个宽元素；宽窄比 3:1
 * ============================================================ */

function code39_map()
{
    return array(
        '0' => 'nnnwwnwnn', '1' => 'wnnwnnnnw', '2' => 'nnwwnnnnw', '3' => 'wnwwnnnnn',
        '4' => 'nnnwwnnnw', '5' => 'wnnwwnnnn', '6' => 'nnwwwnnnn', '7' => 'nnnwnnwnw',
        '8' => 'wnnwnnwnn', '9' => 'nnwwnnwnn',
        'A' => 'wnnnnwnnw', 'B' => 'nnwnnwnnw', 'C' => 'wnwnnwnnn', 'D' => 'nnnnwwnnw',
        'E' => 'wnnnwwnnn', 'F' => 'nnwnwwnnn', 'G' => 'nnnnnwwnw', 'H' => 'wnnnnwwnn',
        'I' => 'nnwnnwwnn', 'J' => 'nnnnwwwnn', 'K' => 'wnnnnnnww', 'L' => 'nnwnnnnww',
        'M' => 'wnwnnnnwn', 'N' => 'nnnnwnnww', 'O' => 'wnnnwnnwn', 'P' => 'nnwnwnnwn',
        'Q' => 'nnnnnnwww', 'R' => 'wnnnnnwwn', 'S' => 'nnwnnnwwn', 'T' => 'nnnnwnwwn',
        'U' => 'wwnnnnnnw', 'V' => 'nwwnnnnnw', 'W' => 'wwwnnnnnn', 'X' => 'nwnnwnnnw',
        'Y' => 'wwnnwnnnn', 'Z' => 'nwwnwnnnn',
        '-' => 'nwnnnnwnw', '.' => 'wwnnnnwnn', ' ' => 'nwwnnnwnn',
        '$' => 'nwnwnwnnn', '/' => 'nwnwnnnwn', '+' => 'nwnnnwnwn', '%' => 'nnnwnwnwn',
        '*' => 'nwnnwnwnn',
    );
}

function barcode_png($text, $barH = 90, $narrow = 3)
{
    $map = code39_map();
    $text = strtoupper((string)$text);
    $chars = array('*');
    $len = strlen($text);
    for ($i = 0; $i < $len; $i++) {
        $ch = $text[$i];
        if (isset($map[$ch])) {
            $chars[] = $ch;
        }
    }
    $chars[] = '*';

    $wide = $narrow * 3;
    $gap  = $narrow * 2;

    $totalW = 24;
    foreach ($chars as $ch) {
        $pat = $map[$ch];
        for ($k = 0; $k < 9; $k++) {
            $totalW += ($pat[$k] === 'w') ? $wide : $narrow;
        }
        $totalW += $gap;
    }
    $totalW += 24;

    $img = imagecreatetruecolor($totalW, $barH + 34);
    $white = imagecolorallocate($img, 255, 255, 255);
    $black = imagecolorallocate($img, 18, 20, 22);
    imagefill($img, 0, 0, $white);

    $x = 24;
    foreach ($chars as $ch) {
        $pat = $map[$ch];
        for ($k = 0; $k < 9; $k++) {
            $w = ($pat[$k] === 'w') ? $wide : $narrow;
            if ($k % 2 === 0) {
                imagefilledrectangle($img, $x, 8, $x + $w - 1, $barH + 8, $black);
            }
            $x += $w;
        }
        $x += $gap;
    }

    $font = font_path('mono');
    $label = trim($text);
    if (font_loadable($font)) {
        $bb = imagettfbbox(13, 0, $font, $label);
        $tw = $bb[2] - $bb[0];
        imagettftext($img, 13, 0, (int)(($totalW - $tw) / 2), $barH + 28, $black, $font, $label);
    } else {
        // 字体不可用时用内置字体画标签，保证条形码依然完整可读
        $tw = imagefontwidth(3) * strlen($label);
        imagestring($img, 3, (int)(($totalW - $tw) / 2), $barH + 16, $label, $black);
    }

    return $img;
}

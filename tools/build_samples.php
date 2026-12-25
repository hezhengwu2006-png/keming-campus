<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__) . '/designs.php';
require_once dirname(__DIR__) . '/samples.php';
$index = 1;
foreach (SHOWCASE_CARDS as $key => list($style, $tone, $vip, $name, $major, $class, $motto)) {
    $theme = get_theme($tone);
    $data = array('name'=>$name, 'student_no'=>'DEMO' . sprintf('%04d',$index++),
        'class_name'=>$class, 'major'=>$major, 'motto'=>$motto);
    $faces = array('front'=>render_card_front($data, $theme, $style, $vip),
                   'back'=>render_card_back($data, $theme, $style, $vip));
    foreach ($faces as $side => $img) {
        $out = imagecreatetruecolor(900, 540);
        imagecopyresampled($out, $img, 0, 0, 0, 0, 900, 540, imagesx($img), imagesy($img));
        $path = dirname(__DIR__) . "/assets/sample-$key-$side.jpg";
        if (!imagejpeg($out, $path, 94)) {
            throw new RuntimeException('Cannot save ' . $key);
        }
        imagedestroy($out);
        imagedestroy($img);
    }
}
$scene = render_card_front(CARD_SAMPLE, get_theme('teal'), 'sound', true);
$cover = imagecreatetruecolor(366, 207);
imagecopyresampled($cover, $scene, 0,0,745,105,366,207,752,420);
imagejpeg($cover,dirname(__DIR__).'/assets/design-sound.jpg',96);
imagedestroy($cover);
imagedestroy($scene);
if (in_array('--gif', $argv, true)) {
    require_once dirname(__DIR__) . '/motion_gif.php';
    $dir = dirname(__DIR__) . '/演示素材';
    if (!is_dir($dir) && !mkdir($dir)) {
        throw new RuntimeException('Cannot create demo folder');
    }
    $prefix = dirname(__DIR__) . '/assets/sample-sunset-';
    $gif = motion_gif(file_get_contents($prefix . 'front.jpg'), file_get_contents($prefix . 'back.jpg'));
    file_put_contents($dir . '/霓城-翻面名片.gif', $gif);
}

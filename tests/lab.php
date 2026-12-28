<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../lab_engine.php';

function lab_check(bool $ok, string $message): void
{
    if (!$ok) { fwrite(STDERR, 'FAIL  ' . $message . PHP_EOL); exit(1); }
}
function lab_image(string $uri, int $width, int $height): string
{
    $bytes = base64_decode(explode(',', $uri)[1], true);
    $info = getimagesizefromstring($bytes);
    lab_check($info && $info[0] === $width && $info[1] === $height, '快照尺寸');
    lab_check($info[2] === ($width === 900 ? IMAGETYPE_PNG : IMAGETYPE_JPEG), '图像格式');
    return $bytes;
}

$photo = __DIR__ . '/../assets/sky.jpg';
$short = lab_render('林知远', 'orbit', $photo, 1, true);
$long = lab_render('欧阳星河与月光', 'orbit', $photo, 2, true);
$hidden = lab_render('林知远', 'hills', '', 1, false);
foreach ([$short, $long, $hidden] as $result) {
    foreach (['frames','ms','sources'] as $key) lab_check(count($result[$key]) === 8, '八步 ' . $key);
    lab_check(min($result['ms']) >= 0 && array_sum($result['ms']) > 0 && $result['peak'] > 0, '性能采样');
    lab_check($result['layout']['width'] <= $result['layout']['limit'], '姓名排版');
    foreach ($result['sources'] as $source) {
        lab_check($source['line'] > 0 && strlen($source['code']) > 20 && function_exists($source['function']), '源码提取');
    }
    foreach (array_slice($result['frames'], 0, 7) as $uri) lab_image($uri, 750, 450);
    $front = lab_image($result['frames'][7], 900, 540);
    $back = lab_image($result['back'], 900, 540);
    lab_check(strlen($front) + strlen($back) === $result['bytes'], '编码大小');
    $pixel = imagecolorat(imagecreatefromstring($back), 430, 400);
    lab_check(($pixel === 0xffffff) === ($result !== $hidden), '条码背景开关');
}
lab_check($short['layout']['size'] > $long['layout']['size'], '长姓名自动缩放');
lab_check($short['frames'][2] === $long['frames'][2] && $short['frames'][3] !== $long['frames'][3], '居中裁图倍率');
lab_check($hidden['frames'][2] === $hidden['frames'][3] && $hidden['layout']['limit'] > $short['layout']['limit'], '移除头像');
echo "  PASS  名片实验室 / 双场景 / 8 步 GD 快照与源码 / 头像裁切 / 可变字号 / 条码 / 双面 PNG\n";

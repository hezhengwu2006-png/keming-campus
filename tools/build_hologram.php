<?php
declare(strict_types=1);
// 从同一套手机模板构建单文件。只允许收录随包图片与前端代码，不读取会场或名片数据。
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$base = __DIR__ . '/../lan/guest/';
$read = static function (string $name) use ($base): string {
    $text = file_get_contents($base . $name);
    if ($text === false || $text === '') throw new RuntimeException('缺少文件 ' . $name);
    return str_replace("\r\n", "\n", $text);
};
$info = json_decode($read('plates.json'), true, 64, JSON_THROW_ON_ERROR);
$json = static fn ($v) => json_encode($v, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
$settings = str_replace(['__PALETTES__','__BARCODE__'], [$json($info['palettes']),$json($info['map'])], $read('settings-src.js'));
$list = ['night'];
foreach (['orbit','hills','city','sound','sound_back','classic'] as $style) {
    foreach (array_keys($info['palettes']) as $color) {
        if (!preg_match('/^[a-z]+$/D', $color)) throw new RuntimeException('配色代号异常');
        $list[] = "$style-$color";
    }
}
$images = [];
foreach ($list as $id) {
    $key = '/plates/' . $id . '.webp';
    $bytes = file_get_contents($base . ltrim($key, '/'));
    if (!$bytes || substr($bytes,8,4)!=='WEBP') throw new RuntimeException('无效素材 ' . $key);
    $images[$key] = 'data:image/webp;base64,' . base64_encode($bytes);
}
$icon = 'data:image/png;base64,' . base64_encode(file_get_contents($base . '../shared/icon.png'));
$html = preg_replace('~<a id="takeHome"[^>]*>[^<]*</a>|<link rel="stylesheet"[^>]+>|<script src="[^"]+" defer></script>~', '', $read('index.html'));
$html = str_replace(['"/icon.png"', '制作现场名片 · 刻名', '<section id="gate">', '<span id="status" role="status">连接中'],
    ['"'.$icon.'"', '全息名片 · 刻名离线版','<section id="gate" hidden>', '<span id="status" role="status">离线制卡'], $html);
$css = $read('studio.css')."\n".$read('activities.css')."\n".$read('holo.css')."\n".
    '#buddy,#feedback,#takeHome,.share{display:none!important}#events{grid-template-columns:1fr}'.
    '#events #holo{background:linear-gradient(116deg,#125674,#3b3c70);border-color:#b6eeff73;padding:13px}'.
    '#events #holo:after{content:"滑动追光与翻面";font-size:12px;color:#e1e2ff;font-weight:400;margin-left:7px}';
$policy = '<meta http-equiv="Content-Security-Policy" content="default-src '."'none'".'; img-src data: blob:; media-src blob:; script-src '."'unsafe-inline'".'; style-src '."'unsafe-inline'".'; form-action '."'none'".'; base-uri '."'none'".'">';
$html = str_replace('<meta charset="utf-8">','<meta charset="utf-8">'.$policy,$html);
$html = str_replace('</head>',"<style>\n".$css."\n</style></head>",$html);
$scripts = ['window.KM_PLATES='.$json($images).';',$settings,$read('paint.js'),$read('studio.js'),$read('holo.js')];
$body = '';
foreach ($scripts as $script) {
    if (stripos($script, '</script')!==false) throw new RuntimeException('代码包含内联结束标签');
    $body .= "<script>\n".$script."\n</script>\n";
}
$html = str_replace('</body>', $body.'</body>', $html);
$path=__DIR__.'/../全息名片-离线版.html';
if (in_array('--check', $argv, true)) {
    if (!is_file($path) || str_replace("\r\n","\n",file_get_contents($path))!==$html) {
        fwrite(STDERR,"离线版与当前手机页面不一致，请运行 tools/build_hologram.php 更新。\n");
        exit(1);
    }
} elseif (file_put_contents($path,$html)!==strlen($html)) {
    throw new RuntimeException('写入离线版失败');
}
echo '  PASS  离线全息名片 / '.count($images).' 张本地素材 / '.strlen($html)." 字节\n";

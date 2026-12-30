<?php
/** 本机演示服务器的显式入口。私有记录、脚本和运行目录均不作为静态资源。 */
if (PHP_SAPI !== 'cli-server') {
    http_response_code(404);
    exit;
}
// 在 PHP 内构造路径，避免 Windows 命令行引号或中文路径被 INI 参数截断。
if (getenv('KEMING_INSTANCE_ID') === substr(hash('sha256', __DIR__), 0, 16)) {
    $runtimeDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'keming-v3-' . getenv('KEMING_INSTANCE_ID');
    ini_set('error_log', $runtimeDir . '/php.log');
    session_save_path($runtimeDir);
}
$path = rawurldecode(explode('?', $_SERVER['REQUEST_URI'], 2)[0]);
if ($path === '/') {
    $path = '/index.php';
}
$routes = array(
    '/home.php','/index.php','/stage.php','/preview.php','/barcode.php','/captcha.php','/make.php','/card.php','/motion.php','/print.php','/gallery.php',
    '/my_cards.php','/material.php','/card_image.php','/account.php','/member_card.php','/vip.php','/student.php',
    '/admin_orders.php','/admin_students.php','/pay.php','/pay_submit.php','/order_create.php',
    '/delete.php','/notify.php','/concert.php','/exchange.php','/paper.php','/lab.php','/batch.php',
);
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('X-Frame-Options: SAMEORIGIN');
header('X-Keming-Edition: 4');
header('X-Keming-Instance: ' . substr(hash('sha256', __DIR__), 0, 16));
if (in_array($path, $routes, true) && is_file(__DIR__ . $path)) {
    $_SERVER['SCRIPT_NAME'] = $path;
    $_SERVER['PHP_SELF'] = $path;
    require __DIR__ . $path;
    return true;
}
$static = preg_match('~^/assets/[a-zA-Z0-9_-]+\.(css|js|jpg|png|svg|webp)$~D', $path) ||
          preg_match('~^/uploads/(?:back_|grid_)?[0-9]{8}_[0-9]{6}_[a-z]+_[a-f0-9]{6}\.png$~D', $path);
if ($path === '/assets/pay_qr.png') {
    $cfg = require __DIR__ . '/pay_config.php';
    $static = $cfg['mode'] !== 'demo';
}
if ($static && is_file(__DIR__ . $path)) {
    $types = array('css'=>'text/css; charset=utf-8', 'js'=>'application/javascript; charset=utf-8',
        'svg'=>'image/svg+xml', 'jpg'=>'image/jpeg', 'jpeg'=>'image/jpeg', 'gif'=>'image/gif', 'png'=>'image/png', 'webp'=>'image/webp');
    $fullPath = __DIR__ . $path;
    header('Content-Type: ' . $types[strtolower(pathinfo($path, PATHINFO_EXTENSION))]);
    header('Content-Length: ' . filesize($fullPath));
    readfile($fullPath);
    return true;
}
http_response_code(404);
header('Content-Type: text/plain; charset=utf-8');
echo '页面不存在。';
return true;

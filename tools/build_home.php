<?php
/** 从与 PHP 首页相同的模板生成完全离线的入口，使用 --check 验证发布包。 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
define('KM_BUILD_HOME', true);
$root = dirname(__DIR__);
$target = $root . '/刻名首页.html';
ob_start();
require $root . '/home.php';
$output = str_replace("\r\n", "\n", ob_get_clean());
if (strpos($output, '.php') !== false || strpos($output, 'id="homeShow"') === false) {
    fwrite(STDERR, "请检查离线首页的本地入口。\n");
    exit(1);
}
if (in_array('--check', $argv, true)) {
    if (!is_file($target) || file_get_contents($target) !== $output) {
        fwrite(STDERR, "请运行 tools/build_home.php 更新离线首页。\n");
        exit(1);
    }
    echo "OK  离线首页与当前模板一致。\n";
    exit(0);
}
if (file_put_contents($target, $output, LOCK_EX) !== strlen($output)) {
    fwrite(STDERR, "无法写入刻名首页.html。\n");
    exit(1);
}
echo "OK  刻名首页.html\n";

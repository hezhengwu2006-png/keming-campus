<?php
/**
 * 刻名 · 删除一张名片
 * 只接受 POST，文件名做白名单校验，防止路径穿越
 * 带 CSRF token：表单必须带上本会话的 token，外部网站伪造的删除请求一律拒绝
 */
session_start();
// 旧版上传文件没有作者字段，只允许已登录的后台管理员管理。
if (empty($_SESSION['admin']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(403);
    exit;
}

$file = is_string($_POST['file'] ?? null) ? $_POST['file'] : '';
$back = is_string($_POST['back'] ?? null) ? trim($_POST['back']) : 'gallery.php';

// CSRF 校验：token 缺失或不匹配都按非法文件名处理，不暴露具体原因
if (empty($_SESSION['del_token']) || !is_string($_POST['token'] ?? null)
    || !hash_equals($_SESSION['del_token'], (string)$_POST['token'])) {
    header('Location: gallery.php?err=bad_name');
    exit;
}

// 只允许 gallery 里出现的那种文件名
if (!preg_match('/^\d{8}_\d{6}_[a-z]{2,8}_[0-9a-f]{6}\.png$/', $file)) {
    header('Location: gallery.php?err=bad_name');
    exit;
}

foreach (array('', 'back_', 'grid_') as $prefix) {
    $path = __DIR__ . '/uploads/' . $prefix . $file;
    if (is_file($path)) {
        @unlink($path);
    }
}

// 只允许跳回本站的画廊页面（防开放重定向），并带上删除成功提示
if (!preg_match('#^/?gallery\.php(\?[A-Za-z0-9_\-=&%.]*)?$#D', $back)) {
    $back = 'gallery.php';
}
$back .= (strpos($back, '?') === false ? '?' : '&') . 'ok=1';
header('Location: ' . $back);

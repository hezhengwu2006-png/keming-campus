<?php
/** 学生认证材料仅提供给登录中的审核员。 */
session_start();
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
$filename = $_GET['file'] ?? '';
if (empty($_SESSION['admin']) || !is_string($filename) ||
    !preg_match('/^v_\d{8}_\d{6}_[0-9a-f]{8}\.(png|jpe?g|gif)$/iD', $filename)) {
    http_response_code(404);
    exit;
}
session_write_close();
$path = __DIR__ . '/uploads/verify/' . $filename;
$info = is_file($path) ? @getimagesize($path) : false;
if (!$info || !in_array($info[2], array(IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF), true)) {
    http_response_code(404);
    exit;
}
header('Content-Type: ' . $info['mime']);
readfile($path);

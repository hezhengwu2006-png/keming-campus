<?php
/**
 * 刻名 · 学号条形码
 * 把学号用 Code 39 编码画成 PNG，供名片背面使用
 */
require_once __DIR__ . '/lib.php';

$no = is_string($_GET['no'] ?? null) ? substr(trim($_GET['no']), 0, 16) : '';
$no = preg_replace('/[^0-9A-Za-z\-\. ]/', '', $no);   // 只留编码表里支持的字符
if ($no === '') {
    $no = '000000';
}

$img = barcode_png($no, 84, 2);

header('Content-Type: image/png');
header('Cache-Control: private, no-store');
imagepng($img);
imagedestroy($img);

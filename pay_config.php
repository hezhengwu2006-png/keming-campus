<?php
/**
 * 第三版本机演示配置。桌面工作副本沿用原管理口令。
 * 比赛包不携带原口令，一键启动时生成只在本次运行有效的管理口令。
 */
$localAdminPath = __DIR__ . '/data/local_admin.php';
$adminPassword = is_file($localAdminPath) ? (require $localAdminPath) : getenv('KEMING_ADMIN_PASSWORD');
return array(
    'mode' => 'demo',
    'brand' => '刻名',
    'brand_slogan' => '名片工作台',
    'shop_name' => '刻名',
    'admin_pass' => is_string($adminPassword) ? $adminPassword : '',
    'pay_link' => '',
    'qr_image' => is_file(__DIR__ . '/assets/pay_qr.png') ? 'assets/pay_qr.png' : '',
    'native' => array(
        'appid' => '', 'mchid' => '', 'serial_no' => '', 'api_v3_key' => '',
        'key_path' => '', 'notify_url' => '',
    ),
);

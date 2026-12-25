<?php
/**
 * 刻名 · 创建订单
 * 只接受 POST，校验套餐 → 生成订单 → 跳付款页
 */
session_start();
require_once __DIR__ . '/store.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: vip.php');
    exit;
}

if (!demo_account_current()) {
    header('Location: account.php', true, 303);
    exit;
}

if (empty($_SESSION['order_token']) || !is_string($_POST['token'] ?? null) ||
    !hash_equals($_SESSION['order_token'], $_POST['token'])) {
    http_response_code(403);
    exit('订单页已过期，请返回会员中心刷新后重试。');
}
$cfg = require __DIR__ . '/pay_config.php';
$demo = $cfg['mode'] === 'demo';
if ($demo && !local_demo_checkout($cfg)) {
    header('Location: vip.php#plans');
    exit;
}

$planKey = isset($_POST['plan']) ? $_POST['plan'] : '';
$plans = plans();
if (!is_string($planKey) || !isset($plans[$planKey]) || $planKey === 'free') {
    header('Location: vip.php');
    exit;
}

$me = current_member();

// 60 秒内不重复下单，避免连点生成一堆订单
$last = null;
foreach (order_all() as $o) {
    if ($o['uid'] === $me['uid'] && $o['status'] === 'pending' && $o['plan'] === $planKey && !empty($o['demo']) === $demo) {
        $last = $o;
        break;
    }
}
if ($last && time() - $last['created'] < 60) {
    header('Location: pay.php?no=' . urlencode($last['no']));
    exit;
}

$order = order_create($me['uid'], $planKey, is_student($me['uid']), $demo);
if (!$order) {
    header('Location: vip.php');
    exit;
}
header('Location: pay.php?no=' . urlencode($order['no']));

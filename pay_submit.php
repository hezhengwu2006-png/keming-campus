<?php
/**
 * 刻名 · 提交付款凭证
 * 把订单标成「已提交待审」，等管理员确认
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

$cfg = require __DIR__ . '/pay_config.php';
$no = isset($_POST['no']) ? $_POST['no'] : '';
$note = isset($_POST['note']) && is_string($_POST['note']) ? trim($_POST['note']) : '';
$me = current_member();
$order = order_find($no);

if (!$order || $order['uid'] !== $me['uid']) {
    header('Location: vip.php');
    exit;
}
if ($order['status'] === 'paid') {
    header('Location: pay.php?no=' . urlencode($no));
    exit;
}
if ($order['status'] === 'expired') {
    header('Location: pay.php?no=' . urlencode($no) . '&err=' . urlencode('订单已作废，请返回会员中心重新选择套餐。'));
    exit;
}
if (!empty($order['demo']) || $cfg['mode'] === 'demo') {
    $token = $_POST['token'] ?? '';
    $expected = $_SESSION['demo_payment_token'] ?? '';
    if (!empty($order['demo']) && $order['status'] === 'pending' && local_demo_checkout($cfg)
        && $expected !== '' && is_string($token) && hash_equals($expected, $token)
        && order_activate($order)) {
        header('Location: pay.php?no=' . urlencode($no), true, 303);
    } else {
        header('Location: pay.php?no=' . urlencode($no) . '&err=' . urlencode('当前无法完成模拟付款，请返回会员中心后重试。'), true, 303);
    }
    exit;
}
if ($note === '') {
    header('Location: pay.php?no=' . urlencode($no) . '&err=' . urlencode('凭证不能为空：填微信支付单号后 6 位或你的微信昵称，方便管理员对账。'));
    exit;
}

$note = function_exists('mb_substr') ? mb_substr($note, 0, 40, 'UTF-8') : substr($note, 0, 40);

order_update($no, array(
    'status' => 'submitted',
    'submitted_at' => time(),
    'note' => $note,
));

header('Location: pay.php?no=' . urlencode($no) . '&just=1');

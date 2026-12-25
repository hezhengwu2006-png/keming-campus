<?php
/**
 * 刻名 · 微信支付回调（Native 扫码模式用，需要商户号）
 *
 * 没有商户号时这个文件不会被调用：pay_config.php 的 mode 保持 manual 即可。
 * 配好商户号后，把 notify_url 指向本文件，微信付款成功会 POST 过来。
 *
 * 处理流程（微信支付 APIv3）：
 *   1. 取 header：Wechatpay-Timestamp / Nonce / Signature / Serial
 *   2. 用「平台证书公钥」验证签名：SHA256withRSA(时间戳\n随机串\n报文\n)
 *   3. 用 APIv3 密钥做 AES-256-GCM 解密 resource
 *   4. 拿到 out_trade_no 与 trade_state，SUCCESS 就给订单开通会员
 *   5. 返回 {"code":"SUCCESS"}，否则微信会重试
 *
 * 平台证书获取：GET https://api.mch.weixin.qq.com/v3/certificates（需商户私钥签名）
 * 把下载到的证书存成 cert/wechatpay_platform.pem，路径填到 pay_config 里。
 */

require_once __DIR__ . '/store.php';
$cfg = require __DIR__ . '/pay_config.php';

function reply($code, $msg)
{
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode(array('code' => $msg === 'OK' ? 'SUCCESS' : 'FAIL', 'message' => $msg), JSON_UNESCAPED_UNICODE);
    exit;
}

if ($cfg['mode'] !== 'native') {
    reply(501, '当前是人工审核模式，未启用微信支付回调');
}

$n = $cfg['native'];
if ($n['mchid'] === '' || $n['api_v3_key'] === '') {
    reply(501, '商户号 / APIv3 密钥未配置');
}

$body = file_get_contents('php://input');
$ts   = isset($_SERVER['HTTP_WECHATPAY_TIMESTAMP']) ? $_SERVER['HTTP_WECHATPAY_TIMESTAMP'] : '';
$non  = isset($_SERVER['HTTP_WECHATPAY_NONCE']) ? $_SERVER['HTTP_WECHATPAY_NONCE'] : '';
$sign = isset($_SERVER['HTTP_WECHATPAY_SIGNATURE']) ? $_SERVER['HTTP_WECHATPAY_SIGNATURE'] : '';

if ($body === '' || $ts === '' || $non === '' || $sign === '') {
    reply(400, '缺少签名头或报文');
}

// ---- 1. 验签 ----
$certFile = isset($n['platform_cert']) ? $n['platform_cert'] : '';
if ($certFile === '' || !is_file($certFile)) {
    reply(501, '平台证书未配置，无法验签');
}
$pubKey = openssl_pkey_get_public(file_get_contents($certFile));
if (!$pubKey) {
    reply(500, '平台证书无法解析');
}
$message = $ts . "\n" . $non . "\n" . $body . "\n";
$ok = openssl_verify($message, base64_decode($sign), $pubKey, OPENSSL_ALGO_SHA256);
if ($ok !== 1) {
    reply(401, '签名验证失败');
}

// ---- 2. 解密 resource ----
// 微信 APIv3 的 resource.ciphertext = base64(密文 || 16字节GCM认证标签)，
// associated_data 是附加验证数据（AAD），不是标签，两者别搞混。
$data = json_decode($body, true);
if (!isset($data['resource']['ciphertext'])) {
    reply(400, '报文结构不对');
}
$r = $data['resource'];
$cipher = base64_decode($r['ciphertext']);
$key = $n['api_v3_key'];
$iv  = isset($r['nonce']) ? $r['nonce'] : '';
$aad = isset($r['associated_data']) ? $r['associated_data'] : '';

if (strlen($cipher) <= 16) {
    reply(400, '报文结构不对');
}
// 末尾 16 字节是认证标签，前面才是密文；AAD 走 openssl 的第 7 个参数
$gcmTag   = substr($cipher, -16);
$gcmData  = substr($cipher, 0, -16);
$plain = openssl_decrypt($gcmData, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $gcmTag, $aad);

if ($plain === false) {
    reply(500, '解密失败');
}
$pay = json_decode($plain, true);

// ---- 3. 判断支付结果 ----
$outTradeNo = isset($pay['out_trade_no']) ? $pay['out_trade_no'] : '';
$state = isset($pay['trade_state']) ? $pay['trade_state'] : '';

if ($outTradeNo === '') {
    reply(400, '缺少商户订单号');
}

$order = order_find($outTradeNo);
if (!$order) {
    reply(404, '订单不存在');
}

if ($state === 'SUCCESS') {
    if ($order['status'] !== 'paid') {
        order_activate($order);
    }
    // 记一笔回调日志，方便排查
    @file_put_contents(__DIR__ . '/data/notify.log', date('c') . ' ' . $outTradeNo . ' SUCCESS' . PHP_EOL, FILE_APPEND);
    reply(200, 'OK');
}

reply(200, 'OK');   // 非成功状态也回 200，避免微信无限重试

<?php
declare(strict_types=1);
// 显式启动才开放局域网。工作台链接只检查同一目录启动的本机投影页。
if(PHP_SAPI!=='cli-server'||($_SERVER['REMOTE_ADDR']??'')!=='127.0.0.1'||getenv('KEMING_INSTANCE_ID')!==substr(hash('sha256',__DIR__),0,16)){
    http_response_code(404);exit;
}
require_once __DIR__.'/lan/system/core.php';
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
$dir=kmStorage();
$port=(int)@file_get_contents($dir.'/port.txt');
if(($port===8932||($port>=8960&&$port<=8980))&&(int)@filemtime($dir.'/running')>time()-12){
    $url='http://127.0.0.1:'.$port.'/';
    $body=@file_get_contents($url.'health',false,stream_context_create(['http'=>['timeout'=>1,'follow_location'=>0]]));
    $test=json_decode((string)$body,true);
    if(($test['mode']??'')==='host'&&($test['instance']??'')===getenv('KEMING_INSTANCE_ID')&&($test['service']??'')==='keming-stage'){
        header('Location: '.$url, true, 302);exit;
    }
}
?><!doctype html>
<html lang="zh-CN"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>开启现场扫码 · 刻名</title><link rel="icon" href="assets/keming-tech-icon.png">
<style>*{box-sizing:border-box}body{font:16px/1.8 "Microsoft YaHei","PingFang SC",sans-serif;margin:0;min-height:100vh;padding:24px;display:grid;place-items:center;background:#06152b;color:#fff}main{max-width:580px;border:1px solid #304461;border-radius:28px;background:#0b203b;padding:clamp(20px,5vw,50px)}strong{color:#98e4d9}h1{margin:8px 0;font-size:clamp(28px,4vw,40px)}ol{padding-left:22px;margin:20px 0 30px;color:#d4e0ed}li{margin-top:12px}a{color:#ceebff;display:inline-block;text-decoration:none;font-size:15px}a:first-of-type{color:#16344a;background:#adf7e8;border-radius:12px;padding:10px 19px;margin-right:20px;font-weight:700}</style>
<main><strong>刻名　/　现场星图</strong><h1>启动局域网展示</h1>
<ol><li>让电脑和手机连到同一个可信热点或 Wi-Fi。</li>
<li>打开参赛包，双击 <strong>开启局域网展示.bat</strong>，保留启动窗口。大屏会自动打开。</li>
<li>用手机相机扫描大屏上的二维码。没有可用网络时，选「本机彩排」。</li></ol>
<a href="stage.php">已启动，打开大屏</a><a href="index.php">返回工作台</a></main></html>

<?php
declare(strict_types=1);
// 只在演示电脑显示源码与实验数据，不对局域网开放。
if (PHP_SAPI !== 'cli-server' || ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1' ||
    ($_SERVER['HTTP_HOST'] ?? '') !== '127.0.0.1:' . ($_SERVER['SERVER_PORT'] ?? '')) {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/card_input.php';
require_once __DIR__ . '/lab_engine.php';
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data: blob:; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
session_start();
$_SESSION['lab_token'] ??= bin2hex(random_bytes(24));
$token = $_SESSION['lab_token'];
session_write_close();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    if (!hash_equals($token, posted_card_text('token'))) {
        http_response_code(403);
        echo json_encode(['error'=>'实验页面已过期，请刷新后重试。']);
        exit;
    }
    try {
        $name = submitted_card_data()['name'];
        $avatar = posted_card_text('portrait');
        $image = __DIR__ . '/assets/sky.jpg';
        if ($avatar === 'none') $image = '';
        if ($avatar === 'custom') {
            [$image] = submitted_avatar(null, false);
            if (!$image) throw new DomainException('请选择头像后再试。');
        }
        echo json_encode(lab_render($name === '' ? CARD_SAMPLE['name'] : $name, posted_card_text('design'),
            $image, (float)posted_card_text('zoom'), posted_card_text('barcode') === '1'),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    } catch (DomainException $e) {
        http_response_code(422);
        echo json_encode(['error' => $e->getMessage()]);
    } catch (Throwable $e) {
        error_log('lab ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['error'=>'绘图暂时失败，请确认已完整解压并使用内置 PHP 启动。']);
    }
    exit;
}
?><!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#081322">
<title>名片解剖实验室 · 刻名</title>
<link rel="icon" href="assets/keming-tech-icon.png">
<link rel="stylesheet" href="assets/font.css">
<link rel="stylesheet" href="assets/lab.css">
<script defer src="assets/lab.js"></script>
</head>
<body>
<main>
  <header>
    <a href="index.php"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 12H4m7-7-7 7 7 7"/></svg>工作台</a>
    <h1>名片解剖实验室</h1>
    <span class="php"><i></i>PHP <?= e(PHP_VERSION) ?>　/　GD</span>
    <button type="button" id="screen" aria-label="切换全屏" title="切换全屏"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 9V4h5m6 0h5v5m0 6v5h-5m-6 0H4v-5"/></svg></button>
  </header>
  <form id="settings" method="post" autocomplete="off" enctype="multipart/form-data">
    <input type="hidden" name="token" value="<?= e($token) ?>">
    <input type="hidden" name="portrait" id="portrait" value="sky">
    <div class="bench">
      <section class="monitor" aria-label="名片图像">
        <div class="toolbar">
          <div class="tabs" role="group" aria-label="更换风景">
            <label><input type="radio" name="design" value="orbit" checked><span>星轨</span></label>
            <label><input type="radio" name="design" value="hills"><span>云山</span></label>
          </div>
          <span id="resolution"></span>
          <button id="flip" type="button"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16l-4-4m4 14H4l4 4"/></svg><span>看背面</span></button>
        </div>
        <div class="viewport">
          <div class="frame">
            <img id="picture" alt="名片绘制结果" hidden>
            <span id="loading" role="status">正在绘制双面名片…</span>
            <div id="guides" hidden></div>
          </div>
        </div>
        <div class="timeline">
          <button type="button" id="play" aria-label="从头播放" title="从头播放" disabled>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 4 20 12 6 20Z"/></svg>
          </button>
          <div class="track">
            <input aria-label="绘制进度" id="seek" type="range" min="1" max="8" value="8" disabled>
            <div id="steps">
              <?php foreach (['画布','渐变','风景','头像','姓名','排版','背面','输出'] as $n => $item): ?>
              <button type="button" disabled data-n="<?= $n + 1 ?>"><?= $item ?></button>
              <?php endforeach; ?>
            </div>
          </div>
        </div>
      </section>
      <section class="inspector" aria-label="代码与性能">
        <div class="step-row"><strong id="stepNo">第 8 步，共 8 步</strong><span id="time"></span></div>
        <h2 id="title" aria-live="polite">编码双面名片</h2>
        <p id="note">拖动进度条，查看 PHP 如何绘制每一层。</p>
        <div class="source">
          <div><span id="file">PHP</span><span id="func"></span></div>
          <pre tabindex="0" aria-label="当前步骤的 PHP 源码"><code id="code"></code></pre>
        </div>
        <div class="metrics">
          <div><small>双面绘制与编码</small><b id="total">—</b> ms</div>
          <div><small>PHP 峰值内存</small><b id="memory">—</b> MiB</div>
          <div><small>姓名字号</small><b id="size">—</b> pt</div>
        </div>
        <div class="actions">
          <button id="guide" type="button" aria-pressed="false">显示辅助线</button>
          <a id="save" aria-disabled="true" download="实验名片-正面.png">保存正面 PNG</a>
        </div>
      </section>
    </div>
    <section class="params" aria-label="调整参数">
      <div class="name">
        <label for="name">姓名</label>
        <input type="text" id="name" name="name" maxlength="12" value="<?= e(CARD_SAMPLE['name']) ?>" placeholder="<?= e(CARD_SAMPLE['name']) ?>">
        <button type="button" id="long">试试长姓名</button>
      </div>
      <div class="crop">
        <label class="avatar" title="更换头像">
          <img src="assets/sky.jpg" alt="" width="32" height="32" id="thumb">
          <span>更换头像</span>
          <input type="file" name="avatar" id="avatar" accept="image/png,image/jpeg,image/gif" aria-label="更换头像，支持 2 MB 以内的 JPG、PNG 和 GIF">
        </label>
        <input type="range" aria-label="头像放大比例" min="1" max="3" step=".1" name="zoom" id="zoom" value="1">
        <output id="scale" for="zoom">1.0×</output>
      </div>
      <div class="layers">
        <label><input type="checkbox" checked id="showPortrait">头像</label>
        <label><input type="checkbox" checked id="barcode" name="barcode" value="1">条形码</label>
        <button type="reset" id="reset">重置</button>
      </div>
    </section>
    <div class="help">
      <span id="status" role="status">在本机实时绘制，不保存输入信息，不扣制卡额度。</span>
      <span>计时不含教学快照与传输，峰值内存取自编码结束时的 PHP 统计。</span>
    </div>
  </form>
  <noscript>请开启浏览器的 JavaScript 后再进行实验。</noscript>
</main>
</body>
</html>

<?php
/** 交换页永远按最少信息重新渲染。可选联系方式只在本机浏览器内使用。 */
session_start();
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/card_storage.php';
require_once __DIR__ . '/portable.php';
header('Cache-Control: private, no-store');
$id = $_GET['id'] ?? '';
$demo = $id === '';
if ($demo) {
    $card = array('data'=>CARD_SAMPLE,'theme'=>'teal','design'=>'sound','edition'=>'guest','assets'=>array());
} else {
    $card = card_find($id);
    if (!card_is_owned($card)) {
        http_response_code(404);
        site_header('无法交换名片','exchange');
        echo '<main class="wrap page"><section class="empty"><h1>这张名片暂不可用</h1><a href="index.php">返回工作台</a></section></main>';
        site_footer(); echo '</body></html>'; exit;
    }
}
$back = $demo ? 'index.php' : 'card.php?id=' . rawurlencode($id);
$faces = card_render_public_images($card,array_keys(CARD_PUBLIC_FIELDS));
$payload = array(
    'name'=>$card['data']['name'], 'major'=>$card['data']['major'],
    'music'=>km_score_text($card['data']), 'sound'=>($card['design'] ?? '') === 'sound',
    'front'=>'data:image/png;base64,'.base64_encode($faces['front']),
    'back'=>'data:image/png;base64,'.base64_encode($faces['back']),
);
site_header('交换名片','exchange');
?>
<main class="wrap page exchange-page">
  <header class="exchange-head">
    <h1>交换名片</h1>
    <a href="<?php echo e($back); ?>"><?php echo ui_icon('prev',15); ?><?php echo $demo?'制作我的名片':'返回名片'; ?></a>
  </header>
  <div class="exchange-layout">
    <div id="portableHost"></div>
    <section class="card exchange-options">
      <h2>分享设置</h2>
      <?php if ($demo): ?><p class="exchange-demo">正在体验虚构样片。生成自己的名片后，即可交换。</p><?php endif; ?>
      <p class="exchange-info">分享版保留姓名、专业和寄语，已隐藏学号、条形码、班级和头像。</p>
      <div class="contact-settings">
        <label class="contact-check"><input id="addContact" type="checkbox" autocomplete="off">加入我的联系方式</label>
        <div id="contactFields" hidden>
          <label>手机号码<input id="shareTel" type="tel" inputmode="tel" maxlength="24" placeholder="选填" autocomplete="off"></label>
          <label>电子邮箱<input id="shareMail" type="email" maxlength="100" placeholder="选填" autocomplete="off"></label>
          <p>仅在此页处理。勾选时，联系方式会写入二维码以及所有分享文件。</p>
        </div>
        <span class="exchange-error" role="alert" id="exchangeProblem" hidden></span>
      </div>
      <button class="btn" type="button" id="getPocket"><?php echo ui_icon('download',17); ?>下载互动名片</button>
      <p class="exchange-info">把 HTML 文件发给朋友，用浏览器打开即可翻面、听旋律、存入通讯录。无需连接这台电脑。</p>
      <button class="btn ghost" type="button" id="getPoster"><?php echo ui_icon('photo',17); ?>保存扫码海报</button>
      <button type="button" class="btn ghost" id="getVCF"><?php echo ui_icon('user',17); ?>下载联系人 VCF</button>
      <p class="exchange-info">将 VCF 导入<a href="concert.php">班级星图</a>，一起合奏。</p>
      <p role="status" id="exchangeStatus"></p>
    </section>
  </div>
  <noscript>请开启 JavaScript 使用本地交换功能。</noscript>
</main>
<?php site_footer(); ?>
<template id="portableTemplate">
  <section class="kp" aria-label="音乐名片">
    <div class="kp-deck">
      <div class="kp-header">
        <span class="kp-now">姓名旋律</span>
        <button class="kp-flip" type="button">查看背面</button>
      </div>
      <button class="kp-faces" type="button" aria-label="翻转名片" aria-pressed="false">
        <span class="kp-turn">
          <span class="kp-front"><img alt="名片正面"><span class="kp-notes" aria-hidden="true"></span></span>
          <span class="kp-back"><img alt="名片背面"></span>
        </span>
      </button>
      <div class="kp-player">
        <button class="kp-play" type="button" aria-label="播放姓名旋律" aria-pressed="false"><svg viewBox="0 0 24 24" width="21" height="21" aria-hidden="true"><path d="M7 4v16l13-8Z" fill="currentColor"/></svg></button>
        <div class="kp-song"><b></b><span></span></div>
        <div class="kp-levels" aria-hidden="true"></div>
        <button class="kp-wav" type="button">存为 WAV</button>
      </div>
      <div class="kp-card">
        <button type="button" class="kp-scan" aria-label="放大联系人二维码"><img alt="联系人二维码"></button>
        <div class="kp-text"><b>扫码存入通讯录</b><span class="kp-fields"></span><button type="button" class="kp-vcf">保存联系人</button></div>
      </div>
      <span class="kp-message" role="status"></span>
    </div>
    <dialog class="kp-dialog" aria-label="联系人二维码">
      <strong></strong><img alt="联系人二维码"><p>用支持 vCard 的相机或扫码工具扫描</p>
      <button type="button" class="kp-close">关闭</button>
    </dialog>
  </section>
</template>
<script type="application/json" id="exchangeData"><?php echo km_js_data($payload); ?></script>
<script src="assets/qrcode.js"></script>
<?php portable_assets('pocket'); ?>
<script src="assets/exchange.js"></script>
</body></html>

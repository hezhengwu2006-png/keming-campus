<?php
/** 班级星图。服务端只提供样例和当前用户的可选旋律，编辑的名单不发回服务器。 */
session_start();
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/card_storage.php';
require_once __DIR__ . '/portable.php';
header('Cache-Control: private, no-store');
$names=array('林知远','苏望舒','顾星野','唐安','陈竹青','沈一川','周雨桐','程予墨','贺青禾','江予安','陆明月','叶初音','许嘉木','温如初','李晨');
$sample=array();
foreach($names as $i=>$name){
    $voice=array('piano','pluck','chime')[$i%3];
    $sample[]=array('name'=>$name,'music'=>km_notes($name).'.'.$voice.'.96');
}
$mine = array();
if (current_card_owner()!=='') {
    foreach (card_list(current_card_owner()) as $saved) {
        $mine[]=array('name'=>$saved['data']['name'],'music'=>km_score_text($saved['data']));
        if (count($mine)>=60) break;
    }
}
site_header('班级星图','concert');
?>
<main class="wrap page concert">
  <div class="concert-head">
    <h1>班级星图</h1>
    <div class="concert-tools">
      <button type="button" id="openTicket" class="btn ghost">手绘乐票</button>
      <button type="button" id="editPeople" class="btn ghost"><?php echo ui_icon('tune',17); ?>编辑名单</button>
      <button type="button" id="exportScene" class="btn"><?php echo ui_icon('download',17); ?>保存作品</button>
    </div>
  </div>
  <div id="portableHost"></div>
  <p class="concert-tip"><span id="classState">当前是虚构示例。编辑名单后，每个人都会成为一颗星。</span>
    <a href="exchange.php">体验名片交换 <?php echo ui_icon('arrow',14); ?></a></p>
  <noscript>班级星图需要启用 JavaScript。</noscript>
</main>
<?php site_footer(); ?>
<template id="portableTemplate">
  <section class="ks" aria-label="互动班级星图">
    <div class="ks-sky">
      <canvas class="ks-view" aria-hidden="true"></canvas>
      <div class="ks-stars" aria-label="点星星听独奏"></div>
      <button type="button" class="ks-full" aria-label="全屏展示" title="全屏展示"><?php echo ui_icon('expand',19); ?></button>
    </div>
    <div class="ks-desk">
      <div class="ks-track">
        <div class="ks-eq" aria-hidden="true"></div>
        <div class="ks-info">
          <b class="ks-current" aria-live="polite">点一颗星，听见一个名字</b>
          <span class="ks-sub"></span>
        </div>
      </div>
      <div class="ks-actions">
        <button type="button" class="ks-draw">随机点名</button>
        <button type="button" class="ks-play"><?php echo ui_icon('play',15); ?><span>全班合奏</span></button>
      </div>
      <div class="ks-mark" hidden>
        <span class="ks-number"></span>
        <button type="button" class="ks-reset">重置点名</button>
      </div>
    </div>
  </section>
</template>
<dialog class="sky-dialog" id="peopleDialog" aria-labelledby="peopleTitle">
  <div class="dialog-title"><h2 id="peopleTitle">编辑名单</h2><button type="button" class="icon-button" data-close aria-label="关闭"><?php echo ui_icon('close'); ?></button></div>
  <label class="ks-input">星图标题<input id="className" type="text" maxlength="24" autocomplete="off" placeholder="例如，数字媒体艺术 2401 班"></label>
  <div class="ks-label">
    <label for="classNames">姓名 <span id="peopleCount"></span></label>
    <button id="clearNames" type="button" class="link-button">清空名单</button>
  </div>
  <textarea id="classNames" rows="8" maxlength="2500" placeholder="每行一个名字，最多 60 人" spellcheck="false" autocomplete="off"></textarea>
  <p class="ks-hint">每行一个名字，最多 60 人。重名请加昵称。可在姓名后加空格和八位乐谱。</p>
  <div class="ks-import">
    <button type="button" class="btn ghost" id="pickVCF"><?php echo ui_icon('photo',16); ?>导入 VCF</button>
    <button type="button" id="launchReader" class="read-paper">纸卡听谱</button>
    <input type="file" id="vcfFiles" accept=".vcf,text/vcard" multiple hidden>
    <?php if ($mine): ?>
      <select id="fromLibrary" aria-label="从我的名片添加"><option value="">从我的名片添加</option>
        <?php foreach($mine as $index=>$item): ?>
          <option value="<?php echo e(km_js_data($item)); ?>"><?php echo e($item['name'].' · '.substr($item['music'],0,8)); ?></option>
        <?php endforeach; ?>
      </select>
    <?php endif; ?>
  </div>
  <p class="ks-hint">导入时只用姓名和旋律。名单只在本页处理，刷新前请保存离线星图。</p>
  <p class="ks-status" id="peopleMessage" role="status"></p>
  <div class="ks-final">
    <button type="button" class="link-button" id="restoreSample">填入示例</button>
    <button type="button" class="btn" id="applyPeople">生成星图</button>
  </div>
</dialog>
<dialog class="sky-dialog" id="exportDialog" aria-labelledby="exportTitle">
  <div class="dialog-title"><h2 id="exportTitle">保存作品</h2>
    <button type="button" class="icon-button" id="closeExport" aria-label="关闭"><?php echo ui_icon('close'); ?></button>
  </div>
  <div class="ks-exports">
    <button type="button" id="skyVideo"><b>合奏短片</b><span>带声音和星光的动画，录制期间请停留在本页</span></button>
    <button type="button" id="skyOffline"><b>离线星图 · HTML</b><span>双击打开，可独奏、合奏和随机点名</span></button>
    <button type="button" id="skyPoster"><b>星图合影 · PNG</b><span>3000 × 1800 像素，适合投屏或打印</span></button>
    <button type="button" id="skyWav"><b>班级合奏 · WAV</b><span>只导出音乐，不含名单</span></button>
  </div>
  <div id="skyRecording" hidden>
    <canvas id="skyMovieScreen" width="1280" height="720"></canvas>
    <progress id="recordProgress" value="0" max="100" aria-label="短片录制进度"></progress>
    <button type="button" class="btn ghost" id="stopVideo">取消录制</button>
  </div>
  <p role="status" id="exportMessage" class="ks-status">星图和短片会显示姓名，分享前请确认大家同意。</p>
</dialog>
<script id="skyData" type="application/json"><?php echo km_js_data(array('title'=>'数字媒体艺术 · 2401 班','people'=>$sample,'background'=>'data:image/jpeg;base64,'.base64_encode(file_get_contents(__DIR__.'/assets/sky.jpg')))); ?></script>
<?php portable_assets('sky'); ?>
<script src="assets/sky_movie.js"></script>
<script src="assets/concert.js"></script>
<?php require_once __DIR__ . '/paper.php'; km_reader_dialog('album'); ?>
<?php require_once __DIR__ . '/ticket_ui.php'; km_ticket_view(true); ?>
</body></html>

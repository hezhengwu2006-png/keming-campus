<?php
/** 手绘乐票的独立视图。生成和导出都在当前设备完成。 */
function km_ticket_view($dialog = false) {
    if ($dialog): ?>
<dialog id="ticketDialog" aria-labelledby="ticketTitle">
    <?php endif; ?>
<section class="kt" id="ticketStudio" aria-labelledby="ticketTitle">
  <div class="kt-top">
    <h2 id="ticketTitle">手绘乐票</h2>
    <div class="kt-toptools">
      <button type="button" id="ktUndo" disabled>撤销</button>
      <button type="button" id="ktAuto">按名字作曲</button>
      <?php if ($dialog): ?><button type="button" id="ktClose" aria-label="关闭乐票">关闭</button><?php endif; ?>
    </div>
  </div>
  <p class="kt-hint" id="ktGuide">沿着星空画一条线，或上下拖动星星改变音高。</p>
  <div class="kt-art">
    <canvas id="ktImage" width="1500" height="900" aria-label="星空列车与八拍乐谱"></canvas>
    <div id="ktPath" role="group" aria-label="八拍旋律，用方向键调整音高" aria-describedby="ktGuide"></div>
  </div>
  <div class="kt-rail">
    <div class="kt-palette" role="group" aria-label="选择天空">
      <button type="button" class="kt-night" data-scene="midnight" aria-pressed="true">夜蓝</button>
      <button type="button" class="kt-teal" data-scene="jade" aria-pressed="false">墨青</button>
    </div>
    <span id="ktNotes" aria-label="当前乐谱"></span>
  </div>
  <div class="kt-fields">
    <label for="ktName">昵称<input type="text" id="ktName" placeholder="输入昵称" maxlength="12" autocomplete="off"></label>
    <label for="ktVoice">音色<select id="ktVoice"><option value="piano">钢琴</option><option value="chime">风铃</option><option value="pluck">拨弦</option></select></label>
    <label for="ktTempo">速度<select id="ktTempo"><option value="76">76 BPM</option><option value="96" selected>96 BPM</option><option value="120">120 BPM</option></select></label>
  </div>
  <div class="kt-actions">
    <button type="button" id="ktPlay" aria-pressed="false">发车试听</button>
    <button type="button" id="ktSave">保存乐票</button>
    <button type="button" id="ktMovie" hidden>有声短片</button>
    <button type="button" id="ktJoin">加入合奏</button>
  </div>
  <p id="ktStatus" class="kt-hint" role="status">保存的 PNG 可以用「纸卡听谱」读回。昵称只在本机处理。</p>
</section>
<dialog class="kt-film" id="ktReel" aria-labelledby="ktReelTitle">
  <div class="kt-film-head">
    <h2 id="ktReelTitle">乐票短片</h2>
    <button type="button" id="ktCancel">取消录制</button>
  </div>
  <div class="kt-screen">
    <canvas id="ktScreen" width="720" height="1280" aria-label="乐票录制画面"></canvas>
    <video id="ktPreview" playsinline controls hidden aria-label="有声乐票短片"></video>
  </div>
  <progress id="ktProgress" max="100" value="0" aria-label="录制进度"></progress>
  <p id="ktReport" role="status"></p>
  <a id="ktGetMovie" hidden>下载短片</a>
</dialog>
    <?php if ($dialog): ?>
</dialog>
<script src="assets/ticket_art.js" defer></script>
<script src="assets/ticket.js" defer></script>
    <?php endif;
}

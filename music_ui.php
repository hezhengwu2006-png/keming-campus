<?php
/** 工作台与成品页的旋律播放条。 */
function km_music_strip($card = null)
{
    $editing = !$card;
    $data = $editing ? CARD_SAMPLE : $card['data'];
    $style = $editing ? 'sound' : card_design($card['design'] ?? null);
    ?>
    <div class="km-strip" id="musicStrip" data-mode="<?php echo $editing?'create':'saved'; ?>"
         data-music="<?php echo e(km_score_text($data)); ?>" data-art="<?php echo e($style); ?>" hidden>
      <button type="button" id="listenMusic" aria-label="试听姓名旋律" aria-pressed="false">
        <?php echo ui_icon('play',18); ?><span class="km-pause" aria-hidden="true"></span>
      </button>
      <div class="km-track-name">
        <strong id="musicLabel">听见你的名字</strong>
        <span id="musicStatus" role="status"></span>
      </div>
      <div class="km-bars" id="musicBars" aria-hidden="true"></div>
      <?php if ($editing): ?>
        <button class="km-strip-action" type="button" id="openComposer"><?php echo ui_icon('tune',16); ?>改编旋律</button>
      <?php else: ?>
        <button class="km-strip-action" type="button" id="saveTune"><?php echo ui_icon('download',15); ?>保存 WAV</button>
      <?php endif; ?>
    </div>
    <?php
}
function km_composer()
{
    ?>
    <dialog id="composer" class="utility-dialog" aria-labelledby="composerTitle">
      <div class="dialog-title">
        <h2 id="composerTitle">改编姓名旋律</h2>
        <button type="button" data-close class="icon-button" aria-label="取消改编"><?php echo ui_icon('close'); ?></button>
      </div>
      <div class="score-head">
        <div><b id="authorName"></b><span id="scoreSource"></span></div>
        <button type="button" class="link-button" id="autoMusic"><?php echo ui_icon('refresh',15); ?>按姓名生成</button>
      </div>
      <div class="roll" id="pianoRoll" aria-label="八拍乐谱，用方向键调整音高和拍位"></div>
      <div class="paper-import-line"><div class="music-hint">点格子或划一条曲线作曲。也可以从「音潮」名片背面读取乐谱。</div>
        <button type="button" class="read-paper" id="launchReader">纸卡听谱</button></div>
      <div class="score-settings">
        <label>八位乐谱<input id="sheetCode" inputmode="numeric" type="text" maxlength="8" placeholder="每位填 1–8" autocomplete="off"></label>
        <label>音色<select id="voiceChoice"><?php foreach (KM_VOICES as $k=>$v): ?><option value="<?php echo $k; ?>"><?php echo $v; ?></option><?php endforeach; ?></select></label>
        <label>速度<select id="tempoChoice"><option value="76">76 BPM</option><option value="96">96 BPM</option><option value="120">120 BPM</option></select></label>
      </div>
      <p id="musicProblem" class="music-problem" role="alert" hidden></p>
      <div class="score-actions">
        <button type="button" id="testTune" class="btn ghost">试听</button>
        <button type="button" id="saveDraftTune" class="btn ghost">下载 WAV</button>
        <button type="button" id="applyMusic" class="btn">使用旋律</button>
      </div>
    </dialog>
    <?php
}

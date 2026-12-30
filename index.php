<?php
/**
 * 刻名 · 填写页
 * 表单 → 校验 → 交 make.php 合成
 */
// 目录首页用于展示。旧书签中的制卡和编辑参数仍交给工作台处理。
$entryPath = explode('?', $_SERVER['REQUEST_URI'] ?? '', 2)[0];
$studioArgs = array('name', 'no', 'cls', 'major', 'motto', 'design', 'theme', 'edit', 'err');
if (substr($entryPath, -1) === '/' && !array_intersect($studioArgs, array_keys($_GET))) {
    require __DIR__ . '/home.php';
    return;
}
session_start();
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/store.php';
require_once __DIR__ . '/card_storage.php';

$all = themes();
$account = demo_account_current();
$editId = $_GET['edit'] ?? '';
$editing = card_find($editId);
if (!card_is_owned($editing)) {
    $editing = null;
}
$editUnavailable = $editId !== '' && !$editing;
if ($editUnavailable) {
    http_response_code(404);
}
$feedback = $_SESSION['card_form_feedback'] ?? null;
unset($_SESSION['card_form_feedback']);
if ($feedback && $feedback['edit'] !== $editId) {
    $feedback = null;
}
$prefill = $feedback['data'] ?? $editing['data'] ?? array(
    'name' => $_GET['name'] ?? '',
    'student_no' => $_GET['no'] ?? '',
    'class_name' => $_GET['cls'] ?? '',
    'major' => $_GET['major'] ?? '',
    'motto' => $_GET['motto'] ?? '',
);
$draftKey = $editUnavailable ? '' : card_draft_key($editing ? $editing['id'] : '');
$explicitFields = array_intersect_key($_GET, array_flip(array('name', 'no', 'cls', 'major', 'motto')));
$formError = $feedback['message'] ?? $_GET['err'] ?? '';
$formError = $editUnavailable ? '这张名片暂时无法编辑。' : (is_string($formError) ? $formError : '');
$hasAvatar = $editing && in_array('avatar', $editing['assets'], true);
$pageTitle = $editing ? '编辑名片' : '名片工作台';
$themeGroups = theme_access_groups();
$tierLabels = array('guest' => '游客', 'basic' => '基础版', 'vip' => '会员版');
$me   = current_member();
$vip  = is_vip($me);
$availableThemes = available_theme_keys((bool) $account, $vip);
$themeHints = array(
    'guest' => '游客可直接使用',
    'basic' => $account ? '基础版配色已解锁' : '免费注册，登录后可用',
    'vip' => $vip ? '会员专属配色已解锁' : '开通会员后可用',
);
$left = max(0, free_quota() - today_used());
$requestedTheme = $feedback['theme'] ?? $editing['theme'] ?? $_GET['theme'] ?? '';
$requestedTheme = is_string($requestedTheme) ? $requestedTheme : '';
$picked = isset($all[$requestedTheme]) ? $requestedTheme : 'teal';
$lockedTheme = !in_array($picked, $availableThemes, true) ? $all[$picked]['name'] : '';
$needsVip = in_array($picked, $themeGroups['vip'], true);
if ($lockedTheme !== '') {
    $picked = 'teal';
}
$defaultDesign = $editing ? card_design($editing['design'] ?? null) : 'sound';
$design = card_design($feedback['design'] ?? $_GET['design'] ?? null, $defaultDesign);
$avatarRemoved = !empty($feedback['remove_avatar']);
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/music_ui.php';
$sample = CARD_SAMPLE;
$previous = null;
if (current_card_owner() !== '') {
    foreach (card_list(current_card_owner()) as $saved) {
        if ($previous === null || $saved['updated_at'] > $previous['updated_at']) {
            $previous = $saved;
        }
    }
}
$myFields = $previous['data'] ?? null;
site_header($pageTitle, 'index');
?>
<main class="wrap page studio">
  <div class="studio-top">
    <div class="studio-heading">
      <h1 class="ts-title"><?php echo e($pageTitle); ?></h1>
      <div class="draft-feedback" id="draftFeedback" hidden>
        <span id="draftStatus" role="status"></span>
        <button type="button" id="discardDraft" hidden>清除草稿</button>
      </div>
    </div>
      <?php if (PHP_SAPI === 'cli-server' && getenv('KEMING_INSTANCE_ID') === substr(hash('sha256', __DIR__), 0, 16)): ?>
        <div class="campus-tools" role="group" aria-label="校园工具">
        <a href="lab.php"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 3h8m-6 0v7l-6 9q-1 2 2 2h12q3 0 2-2l-6-9V3M8 14h8"/></svg>名片实验室</a>
        <a href="batch.php"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3h18v13H3zM6 20h12M6 7h4v5H6zM14 8h4m-4 4h3"/></svg>全班制卡</a>
        <a class="stage-entry" href="stage.php" target="_blank" rel="noopener"><svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9V5a2 2 0 0 1 2-2h4m6 0h4a2 2 0 0 1 2 2v4M3 15v4a2 2 0 0 0 2 2h4m6 0h4a2 2 0 0 0 2-2v-4M2 12h20M7 7h4m2 10h4"/></svg>现场扫码</a>
        </div>
      <?php endif; ?>
  </div>

  <form id="makeForm" class="studio-grid ts-worktop" action="make.php" method="post" enctype="multipart/form-data"
        aria-label="设计名片" data-sample="<?php echo e(json_encode($sample, JSON_UNESCAPED_UNICODE)); ?>"
        <?php if ($myFields): ?>data-profile="<?php echo e(json_encode($myFields, JSON_UNESCAPED_UNICODE)); ?>"<?php endif; ?>
        <?php if ($draftKey !== ''): ?>data-draft-key="<?php echo e($draftKey); ?>"
        data-restore-draft="<?php echo $feedback || $explicitFields ? 'no' : 'yes'; ?>"
        data-use-page-theme="<?php echo isset($_GET['theme']) ? 'yes' : 'no'; ?>"
        data-use-page-design="<?php echo isset($_GET['design']) ? 'yes' : 'no'; ?>"<?php endif; ?>>
    <input type="hidden" name="music" value="<?php echo e(km_music($prefill['music'] ?? '')); ?>">
    <input type="hidden" name="draft_token" value="">
    <input type="hidden" name="preview_token" value="<?php echo e(preview_token()); ?>">
    <?php if ($editing): ?>
      <input type="hidden" name="edit_id" value="<?php echo e($editing['id']); ?>">
      <input type="hidden" name="revision" value="<?php echo e($editing['revision']); ?>">
    <?php endif; ?>

    <section class="card create-form tools" aria-labelledby="cardFieldsTitle">
      <div class="editor-section">
        <div class="card-head">
          <h2 id="cardFieldsTitle">名片信息</h2>
          <div class="inline-tools">
            <?php if ($myFields): ?><button class="link-button" id="fillProfile" type="button">填入我的信息</button><?php endif; ?>
            <button class="link-button" id="fillSample" type="button"><?php echo ui_icon('magic', 16); ?>填入示例</button>
          </div>
        </div>

        <?php if ($formError !== ''): ?>
          <div class="alert" id="formError" role="alert"><?php echo e($formError); ?></div>
        <?php endif; ?>
        <?php if ($editing && $editing['published_at'] !== null): ?>
          <p class="hint-text">编辑后会先转为私密，可在详情页重新发布。</p>
        <?php endif; ?>
        <?php if (!$vip && $left === 0): ?>
          <div class="alert warn">今日免费额度已用完，仍可预览和保存草稿。<a href="vip.php#plans">查看会员</a></div>
        <?php endif; ?>

        <div class="row2 identity-fields">
          <?php
          $fields = array(
              'name' => array('姓名', 'cardName', 12),
              'student_no' => array('学号', 'studentNo', 16),
              'class_name' => array('班级', 'className', 16),
              'major' => array('专业', 'major', 20),
          );
          foreach ($fields as $key => list($label, $id, $length)): ?>
            <div class="field">
              <label for="<?php echo $id; ?>"><?php echo $label; ?> <em aria-hidden="true">*</em></label>
              <input type="text" id="<?php echo $id; ?>" name="<?php echo $key; ?>" maxlength="<?php echo $length; ?>" required
                     <?php if ($key === 'student_no'): ?>pattern="[A-Za-z0-9]{6,16}" placeholder="6–16 位字母或数字" title="6–16 位字母或数字"<?php endif; ?>
                     value="<?php echo is_string($prefill[$key] ?? null) ? e($prefill[$key]) : ''; ?>">
            </div>
          <?php endforeach; ?>
        </div>
        <div class="field motto-field">
          <div class="motto-label">
            <label for="motto">个性寄语 <span class="optional">选填</span></label>
            <button type="button" class="link-button" id="inspire"><?php echo ui_icon('refresh', 14); ?>换一句</button>
          </div>
          <div class="motto-input">
            <textarea name="motto" id="motto" maxlength="28" rows="2" aria-describedby="mottoCount"><?php echo is_string($prefill['motto']) ? e($prefill['motto']) : ''; ?></textarea>
            <span class="motto-count" id="mottoCount">0 / 28</span>
          </div>
        </div>

        <div class="portrait-line">
          <label class="portrait-picker" for="avatar">
            <?php echo ui_icon('photo', 22); ?>
            <input type="file" class="visually-hidden" id="avatar" name="avatar" accept="image/jpeg,image/png,image/gif" aria-describedby="avatarHint" aria-label="选择头像">
            <img id="portraitThumb" alt="" hidden>
          </label>
          <div class="portrait-copy">
            <div class="inline-tools">
              <button type="button" class="link-button" id="avatarPick"><?php echo $hasAvatar ? '更换头像' : '上传头像'; ?></button>
              <button type="button" class="link-button" id="recrop" hidden>调整裁剪</button>
              <button type="button" class="link-button subtle" id="removePhoto" hidden>移除</button>
            </div>
            <span id="avatarHint" class="hint-text">选填 · JPG、PNG、GIF，最大 2 MB</span>
            <?php if ($hasAvatar): ?>
              <label class="saved-avatar-choice"><input type="checkbox" id="removeSaved" name="remove_avatar" value="1"<?php echo $avatarRemoved ? ' checked' : ''; ?>>移除原头像</label>
            <?php endif; ?>
          </div>
        </div>
        <p class="photo-message" id="photoMessage" role="status" hidden></p>
      </div>

      <fieldset class="editor-section theme-field">
        <legend class="visually-hidden">配色主题</legend>
        <div class="card-head">
          <h2>配色主题</h2>
          <span class="current-theme" id="colorName"><?php echo e($all[$picked]['name']); ?></span>
        </div>
        <?php if ($lockedTheme !== '' && $formError === ''): ?>
          <p class="hint-text">「<?php echo e($lockedTheme); ?>」<?php echo $needsVip ? '开通会员后可用' : '登录后可用'; ?>。</p>
        <?php endif; ?>
        <div class="color-tiers">
        <?php foreach ($themeGroups as $tier => $keys): ?>
          <div class="theme-group" role="group" aria-labelledby="theme-<?php echo e($tier); ?>">
            <div class="theme-group-head">
              <h3 id="theme-<?php echo e($tier); ?>"><?php echo e($tierLabels[$tier]); ?></h3>
              <?php if ($tier === 'basic' && !$account): ?>
                <a href="account.php?next=index">登录后可用</a>
              <?php elseif ($tier === 'vip' && !$vip): ?>
                <a href="vip.php#plans">开通后可用</a>
              <?php endif; ?>
            </div>
            <div class="themes">
              <?php foreach ($keys as $key): ?>
                <?php $t = $all[$key]; $locked = !in_array($key, $availableThemes, true); ?>
                <label class="theme-opt<?php echo $locked ? ' locked' : ''; ?>"<?php if ($locked): ?> tabindex="0"<?php endif; ?>>
                  <input type="radio" name="theme" value="<?php echo e($key); ?>" data-name="<?php echo e($t['name']); ?>"
                         aria-label="<?php echo e($t['name']); ?>" aria-describedby="theme-hint-<?php echo e($key); ?>"
                         <?php echo $key === $picked ? 'checked' : ''; ?> <?php echo $locked ? 'disabled' : ''; ?>>
                  <span class="swatch" aria-hidden="true" style="--swatch:<?php echo e(theme_swatch($t)); ?>">
                    <?php echo $locked ? ui_icon('lock', 13) : ui_icon('done', 18); ?>
                  </span>
                  <span class="theme-tooltip" role="tooltip" id="theme-hint-<?php echo e($key); ?>">
                    <strong><?php echo e($t['name']); ?></strong>
                    <span><?php echo e($themeHints[$tier]); ?></span>
                  </span>
                </label>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endforeach; ?>
        </div>
      </fieldset>

      <div class="editor-section finish-panel actions">
        <div class="captcha-row">
          <label for="captcha">验证码 <em aria-hidden="true">*</em></label>
          <input type="text" id="captcha" name="captcha" minlength="<?php echo CAPTCHA_LENGTH; ?>" maxlength="<?php echo CAPTCHA_LENGTH; ?>"
            placeholder="<?php echo CAPTCHA_LENGTH; ?> 位字符" required autocomplete="off" autocapitalize="characters" spellcheck="false">
          <button type="button" class="captcha-refresh" id="captchaRefresh" aria-label="换一张验证码" title="换一张验证码">
            <img id="captchaImage" src="captcha.php?t=<?php echo time(); ?>" width="148" height="44" alt="图形验证码">
            <?php echo ui_icon('refresh', 16); ?>
          </button>
        </div>
        <p id="saveProblem" class="photo-message" role="alert" hidden></p>
        <button class="btn submit-design ts-button" type="submit" id="submitBtn"<?php echo (!$vip && $left === 0) || $editUnavailable ? ' disabled' : ''; ?>>
          <?php echo ui_icon($editing ? 'save' : 'id-card', 19); ?><?php echo $editing ? '保存修改' : '生成名片'; ?>
        </button>
    <div class="quota-inline">
      <?php if ($vip): ?>
        <span class="member-link"><?php echo ui_icon('crown'); ?>会员版 · 不限张数</span>
      <?php else: ?>
        <span><?php echo $account ? '基础版' : '游客'; ?> · 今日剩余 <b><?php echo $left; ?></b> 张</span>
        <a class="member-link" href="vip.php#plans"><?php echo ui_icon('crown', 16); ?>开通会员</a>
      <?php endif; ?>
    </div>
        <?php if ($editing): ?><a class="return-card" href="card.php?id=<?php echo e($editing['id']); ?>">取消编辑</a><?php endif; ?>
      </div>
    </section>

    <section class="canvas-column work" aria-label="名片预览与设计">
      <div class="artboard" id="artboard" data-design="<?php echo e($design); ?>">
        <div class="board-toolbar">
          <div class="board-info">
            <h2>实时预览</h2>
            <span class="board-meta" id="sampleLabel">示例数据</span>
          </div>
          <?php preview_switch(); ?>
          <div class="board-actions">
            <div class="undo-tools" role="group" aria-label="编辑历史" hidden>
              <button type="button" class="icon-button" id="undoEdit" title="撤销上一步 (Ctrl + Z)" aria-label="撤销上一步" aria-keyshortcuts="Control+Z Meta+Z" disabled><?php echo ui_icon('undo'); ?></button>
              <button type="button" class="icon-button" id="redoEdit" title="重做 (Ctrl + Shift + Z)" aria-label="重做" aria-keyshortcuts="Control+Shift+Z Meta+Shift+Z" disabled><?php echo ui_icon('redo'); ?></button>
            </div>
            <button type="button" class="icon-button" id="expandDesign" title="放大预览" aria-label="放大预览"><?php echo ui_icon('expand'); ?></button>
          </div>
        </div>
        <?php preview_faces('liveCard'); ?>
        <div class="board-bottom">
          <span class="render-note"><span id="renderStatus" role="status">绘制中…</span><span class="flip-hint"><?php echo ui_icon('flip', 16); ?>点击名片翻面</span></span>
          <span class="board-size"><?php echo $vip ? '1500 × 900' : '900 × 540'; ?></span>
        </div>
        <div class="preview-error" id="previewWarning" role="alert" hidden>
          <span></span><button class="link-button" type="button" id="retryPreview">重试</button>
        </div>
      </div>
      <?php km_music_strip(); ?>
      <fieldset class="design-picker">
        <legend class="visually-hidden">名片样式</legend>
        <div class="style-heading">
          <h2>名片样式</h2>
          <button type="button" class="link-button" id="openCompare" aria-haspopup="dialog" hidden><?php echo ui_icon('compare', 18); ?>对比样式</button>
        </div>
        <?php design_choices($design); ?>
      </fieldset>
      <div class="workspace-foot">
        <span id="historyNotice" role="status">预览不占制卡额度</span>
        <div class="inline-tools">
          <button class="link-button subtle" type="button" id="permissionButton">素材授权</button>
          <?php if (!$vip): ?><a href="student.php">学生专享</a><?php endif; ?>
        </div>
      </div>
    </section>
  </form>
  <noscript><p class="alert warn">开启 JavaScript 后可使用实时预览和头像裁剪。你也可以直接填写并生成名片。</p></noscript>
</main>
<button class="quick-preview" id="quickPreview" type="button" hidden><?php echo ui_icon('expand', 16); ?>查看预览</button>
<?php site_footer(); ?>
<?php preview_dialog('previewDialog', '名片预览'); km_composer(); ?>

<dialog id="compareDialog" class="preview-dialog compare-dialog" aria-labelledby="compareTitle">
  <div class="dialog-interior">
    <div class="dialog-title">
      <h2 id="compareTitle">对比样式</h2>
      <?php preview_switch(); ?>
      <button type="button" class="icon-button" data-close aria-label="关闭对比" autofocus><?php echo ui_icon('close', 21); ?></button>
    </div>
    <div class="compare-cards">
      <figure>
        <figcaption>当前样式 <strong id="referenceName"></strong></figcaption>
        <?php preview_faces('referenceCard'); ?>
      </figure>
      <figure>
        <figcaption>备选样式 <strong id="candidateName"></strong></figcaption>
        <?php preview_faces('candidateCard'); ?>
      </figure>
    </div>
    <fieldset class="compare-options">
      <legend class="visually-hidden">选择备选样式</legend>
      <?php design_choices($design, 'candidate'); ?>
    </fieldset>
    <div class="compare-result">
      <span id="compareStatus" role="status"></span>
      <button type="button" class="link-button" id="retryCompare" hidden>重试</button>
      <button type="button" class="btn" id="useDesign" disabled>采用备选样式</button>
    </div>
  </div>
</dialog>

<dialog id="homeTransfer" class="utility-dialog" aria-labelledby="transferTitle">
  <div class="dialog-title"><h2 id="transferTitle">带入试听的名字？</h2></div>
  <p>将草稿改为「<strong id="transferName"></strong>」的音潮名片。班级、学号、专业和寄语都会保留。</p>
  <form method="dialog" class="transfer-choice">
    <button class="btn ghost" value="keep" autofocus>保留原草稿</button>
    <button class="btn" value="use">带入姓名和旋律</button>
  </form>
</dialog>
<dialog id="permissionDialog" class="utility-dialog" aria-labelledby="permissionTitle">
  <div class="dialog-title"><h2 id="permissionTitle">素材授权</h2>
    <button type="button" class="icon-button" data-close aria-label="关闭"><?php echo ui_icon('close'); ?></button>
  </div>
  <p>请使用本人照片或已获得授权的图片，确认素材允许用于制作和分享名片。</p>
</dialog>
<dialog id="cropDialog" class="utility-dialog" aria-labelledby="cropTitle">
  <div class="dialog-title">
    <h2 id="cropTitle">裁剪头像</h2>
    <button type="button" class="icon-button" data-close aria-label="取消裁剪"><?php echo ui_icon('close'); ?></button>
  </div>
  <div class="crop-window"><canvas id="cropCanvas" width="640" height="640" tabindex="0" aria-label="拖动照片或按方向键调整位置"></canvas></div>
  <label class="zoom-row">缩放<input id="photoZoom" type="range" min="1" max="4" value="1" step="0.01"></label>
  <div class="crop-actions">
    <button class="btn ghost" id="rotatePhoto" type="button">旋转 90°</button>
    <button class="btn" id="acceptPhoto" type="button">使用头像</button>
  </div>
</dialog>
<div class="loading-mask" id="loadingMask" role="status">
  <div class="spin" aria-hidden="true"></div>
  <div class="txt">正在生成名片…</div>
</div>
<script src="assets/card-draft.js" defer></script>
<script src="assets/preview.js" defer></script>
<script src="assets/studio.js" defer></script>
<script src="assets/portrait.js" defer></script>
<script src="assets/worktop.js" defer></script>
<script src="assets/melody.js" defer></script>
<script src="assets/composer.js" defer></script>
<?php require_once __DIR__ . '/paper.php'; km_reader_dialog('composer'); ?>
</body>
</html>

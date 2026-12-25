<?php
/** 刻名 · 已保存的名片 */
session_start();
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/store.php';
require_once __DIR__ . '/card_storage.php';
require_once __DIR__ . '/music_ui.php';

$card = card_find($_GET['id'] ?? '');
header('Cache-Control: private, no-store');
if (!card_is_owned($card)) {
    http_response_code(404);
    site_header('名片无法查看', 'make');
    ?>
    <main class="wrap page">
      <section class="empty">
        <h1>名片无法查看</h1>
        <p><a href="index.php">返回制作名片</a></p>
      </section>
    </main>
    <?php site_footer(); ?>
    </body>
    </html>
    <?php
    exit;
}

$account = demo_account_current();
$id = $card['id'];
$savedDraft = $_SESSION['card_draft_saved'][$id] ?? null;
unset($_SESSION['card_draft_saved'][$id]);
$url = 'card.php?id=' . rawurlencode($id);
$notices = array('edited' => '修改已保存。', 'published' => '已发布到作品画廊。', 'unpublished' => '已从画廊撤下。');
$notice = $_GET['notice'] ?? '';
$notice = is_string($notice) ? $notice : '';
$error = '';
$hidden = $card['public_hidden'] ?? array_keys(CARD_PUBLIC_FIELDS);
if (!isset($card['design']) && $card['published_at'] === null && !in_array('avatar',$hidden,true)) {
    $hidden[] = 'avatar';
}
if ($account && empty($_SESSION['card_publication_token'])) {
    $_SESSION['card_publication_token'] = bin2hex(random_bytes(32));
}
$token = $_SESSION['card_publication_token'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['publication'] ?? '';
    $submittedToken = $_POST['token'] ?? '';
    if (!$account || !is_string($submittedToken) || !hash_equals($token, $submittedToken) ||
        !in_array($action, array('publish', 'unpublish'), true)) {
        http_response_code(403);
        $error = '操作未完成，请刷新页面后重试。';
    } elseif (($_POST['revision'] ?? '') !== $card['revision']) {
        $error = '名片已更新，请确认当前内容后再操作。';
    } else {
        try {
            $publish = $action === 'publish';
            if ($publish) {
                $selection = $_POST['hide_fields'] ?? array();
                $hidden = card_public_hidden_fields(is_array($selection) ? $selection : array_keys(CARD_PUBLIC_FIELDS));
            }
            card_set_publication($card, $publish, $hidden);
            header('Location: ' . $url . '&notice=' . ($publish ? 'published' : 'unpublished') . '#publication', true, 303);
            exit;
        } catch (DomainException $exception) {
            $error = $exception->getMessage();
        } catch (Exception $exception) {
            $error = '画廊状态暂时无法更新，请稍后重试。';
        }
    }
}

$theme = get_theme($card['theme']);
$designName = CARD_DESIGNS[card_design($card['design'] ?? null)];
$hasAvatar = in_array('avatar', $card['assets'], true);
$editions = array('vip' => '会员版', 'basic' => '基础版', 'guest' => '游客');
$vipCard = $card['edition'] === 'vip';
$published = $card['published_at'] !== null;
$backDownload = $vipCard || ($card['design'] ?? '') === 'sound';
$hasGrid = in_array('grid', $card['assets'], true);
$title = $notice === 'created' ? '名片已生成' : '名片详情';
site_header($title, 'make');
?>
<main class="wrap page">
  <div class="hero">
    <h1><?php echo e($title); ?></h1>
    <p><?php echo e($editions[$card['edition']] . ' · ' . $designName . ' · ' . $theme['name']); ?></p>
  </div>

  <?php if ($error !== ''): ?>
    <div class="alert" role="alert"><?php echo e($error); ?></div>
  <?php elseif (isset($notices[$notice])): ?>
    <div class="alert ok" role="status"><?php echo e($notices[$notice]); ?></div>
  <?php endif; ?>

  <div class="result-layout">
    <section class="card result-preview">
      <div class="card-head">
        <h2>双面预览</h2>
        <button type="button" class="btn ghost small" id="flipButton"
                aria-pressed="false" aria-controls="resultCard">翻转名片</button>
      </div>
      <div class="flip-stage">
        <div class="flip" id="resultCard">
          <div class="face front">
            <img src="<?php echo e(card_image_url($id, 'front')); ?>" alt="名片正面">
          </div>
          <div class="face back" aria-hidden="true">
            <img src="<?php echo e(card_image_url($id, 'back')); ?>" alt="名片背面">
            <a class="card-barcode-link" href="<?php echo e(card_image_url($id, 'barcode')); ?>" target="_blank" rel="noopener"
               aria-label="查看原尺寸学号条形码" title="查看原尺寸条形码" tabindex="-1"></a>
          </div>
        </div>
      </div>
      <?php km_music_strip($card); ?>
      <div class="motion-tools">
        <?php if (($card['design'] ?? '') === 'sound'): ?><a class="btn ghost" href="paper.php?download=1" download>下载离线听谱器</a><?php endif; ?>
        <a id="motionDownload" class="btn ghost" href="motion.php?id=<?php echo e($id); ?>" download>
          <?php echo ui_icon('play', 16); ?>下载翻面 GIF
        </a>
        <?php if ($published && !empty($card['public_revision'])): ?>
          <a class="btn ghost" href="motion.php?id=<?php echo e($id); ?>&amp;scope=public" download>下载公开版 GIF</a>
        <?php else: ?>
          <span class="hint-text">动图含学号和条形码，仅供本人保存。</span>
        <?php endif; ?>
      </div>
    </section>

    <aside class="card result-options" aria-label="名片操作">
      <h2>下载与编辑</h2>
      <div class="result-actions">
        <a class="btn" id="openExchange" href="exchange.php?id=<?php echo e($id); ?>"><?php echo ui_icon('qr',17); ?>交换名片 · 扫码与分享</a>
        <a class="btn ghost full-action" href="<?php echo e(card_image_url($id, 'spread', true)); ?>" download><?php echo ui_icon('download', 16); ?>下载正反面合图</a>
        <a class="btn ghost print-action" href="print.php?id=<?php echo e($id); ?>"><?php echo ui_icon('print', 17); ?>A4 排版打印</a>
        <a class="btn ghost<?php echo $backDownload ? '' : ' full-action'; ?>" href="<?php echo e(card_image_url($id, 'front', true)); ?>" download>下载正面</a>
        <?php if ($backDownload): ?>
          <a class="btn ghost" href="<?php echo e(card_image_url($id, 'back', true)); ?>" download><?php echo ($card['design'] ?? '') === 'sound' ? '下载乐谱背面' : '下载背面'; ?></a>
        <?php endif; ?>
        <?php if ($hasGrid): ?>
          <a class="btn ghost full-action" href="<?php echo e(card_image_url($id, 'grid', true)); ?>" download>下载配色对比图</a>
        <?php endif; ?>
        <a class="btn ghost" href="index.php?edit=<?php echo e($id); ?>">编辑信息</a>
        <?php if ($account): ?>
          <a class="btn ghost" href="my_cards.php">我的名片</a>
        <?php else: ?>
          <a class="btn ghost" href="gallery.php">浏览画廊</a>
        <?php endif; ?>
      </div>
      <?php if ($account): ?>
        <form class="card-publication" id="publication" method="post" action="<?php echo e($url); ?>">
          <input type="hidden" name="token" value="<?php echo e($token); ?>">
          <input type="hidden" name="preview_token" value="<?php echo e(preview_token()); ?>">
          <input type="hidden" name="edit_id" value="<?php echo e($id); ?>">
          <input type="hidden" name="revision" value="<?php echo e($card['revision']); ?>">
          <p class="card-visibility"><?php echo $published ? '已发布到画廊' : '仅自己可见'; ?></p>
          <fieldset class="public-card-fields">
            <legend>公开展示版</legend>
            <p class="hint-text">姓名、专业、寄语会公开。勾选其他要隐藏的内容。</p>
            <div class="privacy-options">
            <?php foreach (CARD_PUBLIC_FIELDS as $field => $label): ?>
              <?php if ($field === 'avatar' && !$hasAvatar) continue; ?>
              <label><input type="checkbox" name="hide_fields[]" value="<?php echo e($field); ?>"<?php if (in_array($field, $hidden, true)): ?> checked<?php endif; ?>>隐藏<?php echo e($label); ?></label>
            <?php endforeach; ?>
            </div>
            <p class="hint-text" id="publicBarcodeHint">隐藏学号时，条形码也会隐藏。</p>
          </fieldset>
          <button class="btn ghost" type="button" id="reviewPublication"><?php echo ui_icon('expand', 16); ?>预览公开版</button>
          <button class="btn" type="submit" name="publication" value="publish"><?php echo $published ? '更新画廊展示' : '发布到画廊'; ?></button>
          <?php if ($published): ?>
            <button class="btn ghost unpublish-card" type="submit" name="publication" value="unpublish">从画廊撤下</button>
          <?php endif; ?>
        </form>
      <?php endif; ?>
      <?php if (!$vipCard && ($notice === 'created' || $notice === 'edited')): ?>
        <div class="result-quota">
          <p>今日还可生成 <?php echo max(0, free_quota() - today_used()); ?> 张</p>
          <a href="vip.php">开通会员，生成无水印名片 <span aria-hidden="true">→</span></a>
        </div>
      <?php endif; ?>
    </aside>
  </div>

  <?php if ($hasGrid): ?>
    <section class="fourgrid">
      <h2 class="sec">四套配色对比</h2>
      <img src="<?php echo e(card_image_url($id, 'grid')); ?>" alt="四套配色对比" loading="lazy">
    </section>
  <?php endif; ?>
</main>
<?php site_footer(); ?>
<?php if ($account): ?>
  <?php preview_dialog('publicPreview', '画廊公开版预览'); ?>
  <script src="assets/preview.js" defer></script>
  <script src="assets/publication.js" defer></script>
<?php endif; ?>
<?php if ($savedDraft): ?>
  <span hidden data-saved-draft-key="<?php echo e($savedDraft['key']); ?>" data-saved-draft-token="<?php echo e($savedDraft['token']); ?>"></span>
  <script src="assets/card-draft.js" defer></script>
<?php endif; ?>
<script>
  const publication = document.getElementById('publication');
  if (publication) {
    const hideNumber = publication.querySelector('[value="student_no"]');
    const hideBarcode = publication.querySelector('[value="barcode"]');
    hideBarcode.setAttribute('aria-describedby', 'publicBarcodeHint');

    function syncBarcode() {
      if (hideNumber.checked) hideBarcode.checked = true;
      hideBarcode.disabled = hideNumber.checked;
    }

    hideNumber.addEventListener('change', syncBarcode);
    syncBarcode();
  }

  const resultCard = document.getElementById('resultCard');
  const flipButton = document.getElementById('flipButton');
  const front = resultCard.querySelector('.front');
  const back = resultCard.querySelector('.back');
  const barcodeLink = back.querySelector('.card-barcode-link');

  function flipCard() {
    const flipped = resultCard.classList.toggle('flipped');
    flipButton.setAttribute('aria-pressed', String(flipped));
    front.setAttribute('aria-hidden', String(flipped));
    back.setAttribute('aria-hidden', String(!flipped));
    barcodeLink.tabIndex = flipped ? 0 : -1;
  }

  flipButton.addEventListener('click', flipCard);
  resultCard.addEventListener('click', (event) => {
    if (!barcodeLink.contains(event.target)) flipCard();
  });
</script>
<script src="assets/melody.js" defer></script>
<script src="assets/composer.js" defer></script>
</body>
</html>

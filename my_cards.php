<?php
/** 刻名 · 当前账号保存的名片 */
session_start();
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/card_storage.php';

$account = demo_account_current();
header('Cache-Control: private, no-store');
if (!$account) {
    header('Location: account.php');
    exit;
}

$cards = card_list($account['uid']);
usort($cards, function ($first, $second) {
    return $second['updated_at'] <=> $first['updated_at'];
});
site_header('我的名片', 'my_cards');
?>
<main class="wrap page">
  <div class="hero hero-with-action">
    <div>
      <h1>我的名片</h1>
      <p><?php echo count($cards); ?> 张名片</p>
    </div>
    <a class="btn" href="index.php">制作名片</a>
  </div>

  <?php if (!$cards): ?>
    <section class="empty">
      <p>还没有名片。生成后，你可以在这里编辑或下载。</p>
    </section>
  <?php else: ?>
    <form id="printSelection" action="print.php" method="get">
      <div class="library-tools">
        <input type="search" id="librarySearch" placeholder="搜索姓名、学号、样式或配色" aria-label="搜索我的名片">
        <div class="inline-tools">
          <button type="button" class="link-button" id="clearSelection" hidden>清除选择</button>
          <button type="submit" class="btn" id="printSelected" disabled><?php echo ui_icon('print', 17); ?><span>批量打印</span></button>
        </div>
      </div>
      <div class="library-state" id="libraryState" role="status"></div>
    <div class="gallery personal-cards">
      <?php foreach ($cards as $card): ?>
        <?php
        $id = e($card['id']);
        $theme = get_theme($card['theme']);
        $published = $card['published_at'] !== null;
        $layout = CARD_DESIGNS[card_design($card['design'] ?? null)];
        $search = implode(' ', array($card['data']['name'], $card['data']['student_no'], $theme['name'], $layout));
        ?>
        <article class="shot" data-search="<?php echo e($search); ?>">
          <label class="sheet-tick"><input type="checkbox" name="cards[]" value="<?php echo $id; ?>" aria-label="选择<?php echo e($card['data']['name']); ?>的名片">选取</label>
          <a class="pic" href="card.php?id=<?php echo $id; ?>" aria-label="<?php echo e('预览' . $card['data']['name'] . '的名片'); ?>">
            <img src="<?php echo e(card_image_url($card['id'], 'front')); ?>" alt="名片正面" loading="lazy">
          </a>
          <div class="personal-card-body">
            <h2><a href="card.php?id=<?php echo $id; ?>"><?php echo e($card['data']['name']); ?></a></h2>
            <p class="personal-card-meta">
              <span><?php echo e($layout . ' · ' . $theme['name']); ?></span>
              <span class="card-visibility<?php echo $published ? ' is-published' : ''; ?>"><?php echo $published ? '已发布' : '仅自己可见'; ?></span>
            </p>
            <div class="personal-card-actions">
              <a href="index.php?edit=<?php echo $id; ?>">编辑</a>
              <a href="print.php?id=<?php echo $id; ?>">打印</a>
              <a href="<?php echo e(card_image_url($card['id'], 'spread', true)); ?>" download>下载合图</a>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
    </form>
    <p id="noMatch" class="empty" hidden>没有找到匹配的名片。</p>
    <script src="assets/library.js" defer></script>
  <?php endif; ?>
</main>
<?php site_footer(); ?>
</body>
</html>

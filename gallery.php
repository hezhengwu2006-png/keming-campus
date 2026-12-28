<?php
/** 公开名片、样式展厅与有权限管理的早期作品。 */
session_start();
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/card_storage.php';
require_once __DIR__ . '/samples.php';
header('Cache-Control: private, no-store');
$admin = !empty($_SESSION['admin']);
if ($admin && empty($_SESSION['del_token'])) {
    $_SESSION['del_token'] = bin2hex(random_bytes(16));
}
$all = themes();
$requested = $_GET['theme'] ?? '';
$filter = is_string($requested) && isset($all[$requested]) ? $requested : 'all';
$createUrl = 'index.php' . ($filter === 'all' ? '' : '?theme=' . rawurlencode($filter));
$view = in_array($_GET['view'] ?? '', array('works','samples','saved'), true) ? $_GET['view'] : 'all';
$folder = __DIR__ . '/uploads';
$legacy = array();
if (is_dir($folder)) {
    foreach (scandir($folder) as $name) {
        if (!preg_match('/^(\d{8})_(\d{6})_([a-z]+)_[0-9a-f]{6}\.png$/D', $name, $match) || !is_file($folder . '/' . $name)) {
            continue;
        }
        $theme = isset($all[$match[3]]) ? $match[3] : 'teal';
        $day = $match[1];
        $clock = $match[2];
        $time = substr($day,0,4) . '-' . substr($day,4,2) . '-' . substr($day,6,2)
              . ' ' . substr($clock,0,2) . ':' . substr($clock,2,2);
        $back = 'back_' . $name;
        $legacy[] = array(
            'name'=>$name, 'key'=>'legacy-' . sha1($name), 'theme'=>$theme, 'design'=>'classic',
            'front'=>'uploads/' . rawurlencode($name),
            'back'=>is_file($folder . '/' . $back) ? 'uploads/' . rawurlencode($back) : '',
            'type'=>'works', 'info'=>$time,
        );
    }
}
$published = array();
foreach (card_list() as $card) {
    $published[] = array(
        'key'=>'public-' . $card['id'], 'theme'=>$card['theme'], 'design'=>card_design($card['design'] ?? null),
        'front'=>card_image_url($card['id'], 'public_front'),
        'back'=>card_image_url($card['id'], 'public_back'),
        'type'=>'works', 'info'=>date('Y-m-d H:i', $card['published_at']),
        'music'=>km_score_text($card['data']),
    );
}
$examples = array();
foreach (SHOWCASE_CARDS as $key => list($style, $theme, $premium, $artist)) {
    $prefix = 'assets/sample-' . $key;
    if (!is_file(__DIR__ . '/' . $prefix . '-front.jpg')) continue;
    $examples[] = array(
        'key'=>'sample-' . $key, 'theme'=>$theme, 'design'=>$style, 'front'=>$prefix . '-front.jpg',
        'music'=>km_score_text(array('name'=>$artist)),
        'back'=>$prefix . '-back.jpg', 'type'=>'samples', 'info'=>$premium ? '会员样片' : '样式示例',
    );
}
$works = array_merge($published,$legacy);
usort($works, function ($a, $b) { return strcmp($b['info'], $a['info']); });
$files = array_merge($works, $examples);
$favKey = 'keming:gallery:' . substr(hash('sha256', current_card_owner() ?: 'guest'), 0, 24);
site_header('作品画廊', 'gallery');
?>
<main class="wrap page exhibition">
  <div class="hero hero-with-action">
    <div>
      <h1>作品画廊</h1>
      <p id="galleryCount" role="status"><?php echo count($works); ?> 件公开作品 · <?php echo count($examples); ?> 张样片</p>
    </div>
    <div class="inline-tools">
      <button class="btn ghost" type="button" id="startShow"><?php echo ui_icon('play',16); ?>放映</button>
      <a class="btn" id="galleryCreate" href="<?php echo e($createUrl); ?>">制作名片</a>
    </div>
  </div>
  <?php if ($admin && isset($_GET['ok'])): ?>
    <div class="alert ok">作品已删除。</div>
  <?php elseif ($admin && isset($_GET['err'])): ?>
    <div class="alert">删除失败，请刷新后重试。</div>
  <?php endif; ?>
  <div class="collection-tools">
    <div class="gallery-tabs" role="group" aria-label="作品范围">
      <?php foreach (array('all'=>'全部','works'=>'公开作品','samples'=>'精选样片','saved'=>'本机收藏') as $key=>$name): ?>
        <button type="button" data-view="<?php echo $key; ?>" aria-pressed="<?php echo $view === $key ? 'true' : 'false'; ?>"><?php echo $name; ?></button>
      <?php endforeach; ?>
    </div>
    <div class="gallery-view">
      <div class="side-toggle" id="galleryFaces" role="group" aria-label="切换画廊正反面" hidden>
        <button type="button" data-face="front" aria-pressed="true">正面</button>
        <button type="button" data-face="back" aria-pressed="false">背面</button>
      </div>
      <select id="styleFilter" aria-label="筛选名片样式">
      <option value="all">全部样式</option>
      <?php foreach (CARD_DESIGNS as $key => $label): ?>
        <option value="<?php echo e($key); ?>"><?php echo e($label); ?></option>
      <?php endforeach; ?>
      </select>
    </div>
  </div>
  <nav class="filters gallery-filters" aria-label="按配色筛选">
    <a class="chip <?php echo $filter === 'all' ? 'on' : ''; ?>" href="gallery.php" data-tone="all"<?php echo $filter === 'all' ? ' aria-current="page"' : ''; ?>>全部配色</a>
    <?php foreach ($all as $key=>$theme): ?>
      <a class="chip <?php echo $filter === $key ? 'on' : ''; ?>" href="gallery.php?theme=<?php echo e($key); ?>" data-tone="<?php echo e($key); ?>"<?php echo $filter === $key ? ' aria-current="page"' : ''; ?>>
        <span class="chip-swatch" aria-hidden="true" style="background:<?php echo e(theme_swatch($theme)); ?>"></span><?php echo e($theme['name']); ?>
      </a>
    <?php endforeach; ?>
  </nav>
  <p class="hint-text" id="galleryMessage" role="status" hidden></p>
  <div class="gallery" id="cardGallery" data-fav-key="<?php echo e($favKey); ?>">
    <?php foreach ($files as $file): ?>
      <?php
      $key = $file['theme'];
      $style = $file['design'];
      $title = CARD_DESIGNS[$style] . ' · ' . $all[$key]['name'];
      $visible = ($filter === 'all' || $filter === $key) && ($view === 'all' || $view === $file['type']);
      $apply = 'index.php?design=' . rawurlencode($style) . '&theme=' . rawurlencode($key);
      ?>
      <article class="shot" data-key="<?php echo e($file['key']); ?>" data-kind="<?php echo e($file['type']); ?>"
               data-style="<?php echo e($style); ?>" data-color="<?php echo e($key); ?>"<?php if (!$visible) echo ' hidden'; ?>>
        <a class="pic" data-tune="<?php echo e($file['music'] ?? ''); ?>" data-style="<?php echo e($style); ?>" href="<?php echo e($file['front']); ?>" target="_blank" rel="noopener" aria-haspopup="dialog"
           aria-label="预览<?php echo e($title); ?>" data-card-label="<?php echo e($title); ?>" data-card-info="<?php echo e($file['info']); ?>"
           data-card-back="<?php echo e($file['back']); ?>" data-apply="<?php echo e($apply); ?>">
          <img src="<?php echo e($file['front']); ?>" alt="<?php echo e($title); ?>名片正面" loading="lazy" width="900" height="540">
          <span class="front-only" hidden>仅有正面</span>
        </a>
        <?php if ($admin && isset($file['name'])): ?>
          <form class="del-form" method="post" action="delete.php" onsubmit="return confirm('确定永久删除这件旧版作品吗？');">
            <input type="hidden" name="token" value="<?php echo e($_SESSION['del_token']); ?>">
            <input type="hidden" name="file" value="<?php echo e($file['name']); ?>">
            <input type="hidden" name="back" value="gallery.php">
            <button class="del" type="submit" title="删除" aria-label="删除旧作品">×</button>
          </form>
        <?php endif; ?>
        <div class="bar">
          <div><h2><?php echo e($title); ?></h2><span><?php echo e($file['info']); ?></span></div>
          <div class="work-actions">
            <button type="button" class="icon-button save-work" aria-pressed="false" title="收藏到本机" aria-label="收藏这张名片"><?php echo ui_icon('star'); ?></button>
            <a class="icon-button" href="<?php echo e($file['front']); ?>" title="下载正面" aria-label="下载正面" download><?php echo ui_icon('download'); ?></a>
          </div>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
  <div id="galleryEmpty" class="empty" hidden>
    <p id="galleryEmptyText">暂时找不到符合条件的作品。</p>
    <button id="resetGallery" class="btn ghost small" type="button">查看全部</button>
  </div>
</main>

<dialog class="gallery-dialog" id="galleryPreview" aria-labelledby="galleryPreviewTitle">
  <section class="gallery-preview-panel">
    <header class="gallery-preview-header">
      <div>
        <h2 id="galleryPreviewTitle">名片预览</h2>
        <p id="galleryPreviewLabel"></p>
      </div>
      <div class="work-actions">
        <button class="btn ghost small" type="button" id="listenWork" hidden>听旋律</button>
        <button class="btn ghost small" id="toggleShow" type="button">放映</button>
        <button class="icon-button" id="closeGalleryPreview" aria-label="关闭" title="关闭" type="button" autofocus><?php echo ui_icon('close',21); ?></button>
      </div>
    </header>
    <div class="flip-stage">
      <div class="flip" id="galleryPreviewCard" role="button" tabindex="0" aria-pressed="false" aria-label="翻转名片">
        <div class="face front"><img alt="名片正面" draggable="false"></div>
        <div class="face back" aria-hidden="true"><img alt="名片背面" draggable="false"></div>
      </div>
    </div>
    <div class="gallery-preview-controls">
      <button class="icon-button" id="prevWork" type="button" aria-label="上一张" title="上一张"><?php echo ui_icon('prev',20); ?></button>
      <div class="side-toggle" role="group" aria-label="切换名片正反面">
        <button type="button" id="galleryShowFront" aria-pressed="true" aria-controls="galleryPreviewCard">正面</button>
        <button type="button" id="galleryShowBack" aria-pressed="false" aria-controls="galleryPreviewCard">背面</button>
      </div>
      <button class="icon-button" id="nextWork" type="button" aria-label="下一张" title="下一张"><?php echo ui_icon('next',20); ?></button>
    </div>
    <p id="galleryBackUnavailable" class="hint-text" hidden>这张作品只提供正面。</p>
    <div class="gallery-operations">
      <span id="showIndex" aria-live="polite"></span>
      <a class="btn ghost small" id="downloadWork" download><?php echo ui_icon('download',15); ?>下载正面</a>
      <a class="btn small" id="applyWork">用同款</a>
    </div>
  </section>
</dialog>
<?php site_footer(); ?>
<script src="assets/melody.js" defer></script>
<script src="assets/gallery.js" defer></script>
</body></html>

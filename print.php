<?php
/** 原版名片排版仅限持有该名片的账号或游客会话。 */
session_start();
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/card_storage.php';
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
$ids = $_GET['cards'] ?? array($_GET['id'] ?? '');
$cards = array();
$versions = $_GET['v'] ?? array();
if (is_array($ids) && count($ids) >= 1 && count($ids) <= 10) {
    foreach (array_values($ids) as $k => $id) {
        $card = card_find($id);
        if (!card_is_owned($card) || (isset($versions[$k]) && $versions[$k] !== $card['revision'])) {
            $cards = array();
            break;
        }
        $cards[$id] = $card;
    }
}
$cards = array_values($cards);
if (!$cards) {
    http_response_code(404);
    site_header('无法打印', 'my_cards');
    ?>
    <main class="wrap page"><section class="empty">
      <h1>无法打印所选名片</h1>
      <p>名片已更新或当前账号无权访问。请重新选择 1 至 10 张自己的名片。</p>
      <a class="btn ghost" href="index.php">返回工作台</a>
    </section></main>
    <?php site_footer(); ?>
    </body></html>
    <?php
    exit;
}
$count = count($cards);
$limit = intdiv(10, $count);
$sets = isset($_GET['sets']) && is_string($_GET['sets']) ? min($limit, max(1, (int) $_GET['sets'])) : ($count === 1 ? 10 : 1);
$duplex = ($_GET['sides'] ?? '') !== 'front';
$marks = !isset($_GET['sets']) || ($_GET['marks'] ?? '') === '1';
$backUrl = $count === 1 ? 'card.php?id=' . $cards[0]['id'] : 'my_cards.php';
if (($_GET['pdf'] ?? '') === '1') {
    session_write_close();
    try {
        require_once __DIR__ . '/sheet_pdf.php';
        $bytes = sheet_pdf($cards, $sets, $duplex, $marks);
        $name = rawurlencode('名片-A4-' . ($duplex ? '双面' : '单面') . '.pdf');
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="cards-a4.pdf"; filename*=UTF-8' . "''" . $name);
        header('Content-Length: ' . strlen($bytes));
        echo $bytes;
    } catch (Throwable $exception) {
        error_log($exception->getMessage());
        http_response_code(409);
        header('Content-Type: text/plain; charset=UTF-8');
        echo '无法生成打印文件，请返回名片页刷新后再试。';
    }
    exit;
}
site_header('A4 排版打印', 'print');
?>
<main class="wrap page print-page">
  <div class="hero hero-with-action">
    <h1>A4 排版打印</h1>
    <a class="btn ghost small" href="<?php echo e($backUrl); ?>">返回名片</a>
  </div>
  <div class="print-layout">
    <form id="printSettings" class="card print-settings" action="print.php" method="get">
      <h2>打印设置</h2>
      <input type="hidden" name="pdf" value="1">
      <?php foreach ($cards as $item): ?>
        <input type="hidden" name="cards[]" value="<?php echo e($item['id']); ?>"
               data-front="<?php echo e(card_image_url($item['id'], 'front')); ?>"
               data-back="<?php echo e(card_image_url($item['id'], 'back')); ?>">
        <input type="hidden" name="v[]" value="<?php echo e($item['revision']); ?>">
      <?php endforeach; ?>
      <div class="field">
        <label for="sets">每张名片的份数</label>
        <select id="sets" name="sets">
          <?php for ($i = 1; $i <= $limit; $i++): ?>
            <option value="<?php echo $i; ?>"<?php echo $sets === $i ? ' selected' : ''; ?>><?php echo $i; ?> 份 · 共 <?php echo $i * $count; ?> 张</option>
          <?php endfor; ?>
        </select>
      </div>
      <div class="field">
        <label for="sides">打印面</label>
        <select id="sides" name="sides">
          <option value="both"<?php echo $duplex ? ' selected' : ''; ?>>正反双面</option>
          <option value="front"<?php echo $duplex ? '' : ' selected'; ?>>仅正面</option>
        </select>
      </div>
      <label class="print-marks"><input type="checkbox" id="marks" name="marks" value="1"<?php echo $marks ? ' checked' : ''; ?>>添加裁切标记</label>
      <p class="print-note">A4 纵向，每张 90 × 54 毫米。打印时选择实际大小或 100% 缩放。<span id="duplexNote">双面打印请选择长边翻页，背面已按列对调。</span></p>
      <button class="btn" type="submit" id="exportSheet"><?php echo ui_icon('download', 17); ?>下载 PDF</button>
      <button class="btn ghost" type="button" id="printSheet" disabled><?php echo ui_icon('print', 17); ?>直接打印</button>
      <p class="hint-text" id="printState" role="status"></p>
    </form>
    <div class="paper-preview">
      <div class="paper-nav">
        <h2>纸张预览</h2>
        <?php preview_switch(); ?>
      </div>
      <section class="paper" id="paperFront" aria-label="第一面"></section>
      <section class="paper offscreen" id="paperBack" aria-label="第二面"></section>
    </div>
  </div>
</main>
<?php site_footer(); ?>
<script src="assets/print.js" defer></script>
</body></html>

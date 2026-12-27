<?php
declare(strict_types=1);
/** 离线班级制卡。清单、导出文件只在浏览器组织，本机 PHP 每次只画一位同学。 */
if (PHP_SAPI !== 'cli-server' || ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1' ||
    ($_SERVER['HTTP_HOST'] ?? '') !== '127.0.0.1:' . ($_SERVER['SERVER_PORT'] ?? '')) {
    http_response_code(404);
    exit;
}
header('Cache-Control: private, no-store');
header("Content-Security-Policy: default-src 'self'; img-src 'self' blob:; frame-ancestors 'none'; base-uri 'none'; form-action 'none'");
session_start();
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/store.php';
require_once __DIR__ . '/card_input.php';

$vip = is_vip(current_member());
$colors = available_theme_keys((bool)demo_account_current(), $vip);
$labels = ['name'=>'姓名', 'student_no'=>'学号', 'class_name'=>'班级', 'major'=>'专业', 'motto'=>'寄语'];
$limits = ['name'=>12, 'student_no'=>16, 'class_name'=>16, 'major'=>20, 'motto'=>28];

function batch_error(int $status, string $message): never
{
    http_response_code($status);
    header('Content-Type: text/plain; charset=UTF-8');
    exit($message);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_SERVER['HTTP_ORIGIN'] ?? '') !== 'http://' . $_SERVER['HTTP_HOST'] ||
        !isset($_SESSION['batch_token']) || !hash_equals($_SESSION['batch_token'], $_SERVER['HTTP_X_KM_BATCH'] ?? '')) {
        batch_error(403, '页面已过期，请先保存名册，再刷新页面。');
    }
    session_write_close();
    $design = posted_card_text('design');
    $themeKey = posted_card_text('theme');
    if (!isset(CARD_DESIGNS[$design]) || !in_array($themeKey, $colors, true)) {
        batch_error(422, '请检查版式或重新选择当前账号可用的配色。');
    }
    $data = [];
    foreach ($labels as $key => $label) {
        $text = posted_card_text($key);
        if (($key !== 'motto' && $text === '') || !mb_check_encoding($text, 'UTF-8') ||
            mb_strlen($text, 'UTF-8') > $limits[$key] || preg_match('/[\x00-\x1f\x7f]/', $text)) {
            batch_error(422, '请检查' . $label . '。');
        }
        $data[$key] = $text;
    }
    if (!preg_match('/^[A-Za-z0-9]{6,16}$/D', $data['student_no'])) {
        batch_error(422, '学号需为 6–16 位字母或数字。');
    }
    if ($data['motto'] === '') $data['motto'] = CARD_DEFAULT_MOTTO;
    $withId = posted_card_text('with_id') === '1';
    if (!$withId) $data['student_no'] = '';
    $theme = get_theme($themeKey);
    $png = posted_card_text('format') === 'png';
    try {
        [$avatar] = submitted_avatar(null, false);
        $front = render_card_front($data, $theme, $design, $vip, $avatar);
        $back = render_card_back($data, $theme, $design, $vip, $withId);
        // 两幅图连续传输，浏览器按字节边界拆分，避免 base64 膨胀。
        $encode = static function ($im) use ($png) {
            ob_start();
            try {
                $ok = $png ? imagepng($im, null, 3) : imagejpeg($im, null, 95);
                if (!$ok) throw new RuntimeException('encode');
                return ob_get_contents();
            } finally {
                ob_end_clean();
            }
        };
        $a = $encode($front);
        $b = $encode($back);
        header('Content-Type: application/octet-stream');
        header('X-KM-Front: ' . strlen($a));
        header('X-KM-Size: ' . imagesx($front) . 'x' . imagesy($front));
        echo $a, $b;
    } catch (DomainException $error) {
        batch_error(422, $error->getMessage());
    } catch (Throwable $error) {
        batch_error(500, '绘制失败，请检查照片和字体后重试。');
    }
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'GET') batch_error(405, '不支持此请求。');
$_SESSION['batch_token'] ??= bin2hex(random_bytes(24));
$token = $_SESSION['batch_token'];
session_write_close();
site_header('全班制卡', 'batch');
?>
<main class="wrap page batch" id="batchStudio" data-token="<?= e($token) ?>">
  <div class="bt-head">
    <div>
      <a href="index.php"><?= ui_icon('prev', 15) ?> 返回名片工作台</a>
      <h1>全班制卡</h1>
    </div>
    <div class="bt-privacy"><?= ui_icon('lock', 15) ?> 仅本机处理 · 不进入画廊</div>
  </div>
  <noscript>请在浏览器启用 JavaScript 后重新打开。</noscript>
  <div class="bt-grid">
    <section class="card bt-roster">
      <div class="bt-bar">
        <h2>班级名册 <span id="btBadge">示例</span></h2>
        <button id="btTemplate" class="bt-link"><?= ui_icon('download', 16) ?> Excel 模板</button>
      </div>
      <div class="bt-import">
        <button id="btOpen"><?= ui_icon('layout', 21) ?><span>导入名册<small>XLSX / CSV · 100 人内</small></span></button>
        <button id="btPictures"><?= ui_icon('photo', 21) ?><span>匹配照片<small>多选以学号命名的图片</small></span></button>
      </div>
      <input hidden type="file" id="btList" accept=".xlsx,.csv">
      <input hidden type="file" id="btFiles" accept=".jpg,.jpeg,.png,.gif" multiple>
      <div class="bt-bar bt-summary">
        <span id="btCounts"></span>
        <button class="bt-link" id="btAdd">＋ 新增</button>
      </div>
      <div class="bt-scroll">
        <table aria-label="选择一行，编辑资料并预览名片">
          <thead><tr><th>姓名</th><th>学号</th><th>照片</th><th>校验</th></tr></thead>
          <tbody id="btRows"></tbody>
        </table>
      </div>
      <div class="bt-bar bt-tools">
        <button id="btRoster" class="bt-link"><?= ui_icon('download', 16) ?> 保存名册</button>
        <button id="btForget" class="bt-link" hidden>清除照片</button>
        <button id="btClear" class="bt-link">清空名册</button>
      </div>
      <div id="btEditor">
        <div class="bt-bar"><h3 id="btEditing"></h3><button class="bt-link" id="btRemove">移除此人</button></div>
        <div class="bt-fields">
          <?php foreach ($labels as $name => $label): ?>
          <label><?= $label ?><?= $name==='motto' ? '（选填）' : '' ?>
            <input type="text" autocomplete="off" spellcheck="false" data-field="<?= $name ?>" placeholder="<?= $name === 'student_no' ? '6–16 位字母或数字' : '最多 ' . $limits[$name] . ' 字' ?>">
          </label>
          <?php endforeach; ?>
        </div>
        <details class="bt-contacts" id="btOptional"><summary>通讯录资料（选填）</summary>
          <div class="bt-fields">
            <label>手机<input type="text" autocomplete="off" data-field="tel" inputmode="tel" maxlength="28"></label>
            <label>邮箱<input type="text" autocomplete="off" data-field="email" inputmode="email" maxlength="120"></label>
          </div>
          <p class="bt-hint">只填写已获同意的信息。手机和邮箱保留在浏览器中，不传给绘图服务，也不印在名片上。</p>
        </details>
        <div id="btProblem" class="bt-warn" role="status"></div>
      </div>
      <div class="bt-hint">仅导入首张工作表。照片支持 JPG、PNG 和 GIF，每张最多 2 MB，请确认使用授权。刷新会清空名单，保存的 Excel 名册含完整学号和已填写的联系方式，不含照片。</div>
    </section>
    <section class="card bt-output">
      <div class="bt-bar">
        <h2>双面预览</h2>
        <?php preview_switch(); ?>
      </div>
      <div class="bt-stage">
        <?php preview_faces('btPreview'); ?>
        <span id="btEmpty" hidden></span>
      </div>
      <div class="bt-picks">
        <label>版式<select id="btDesign">
          <?php foreach (CARD_DESIGNS as $key => $name): ?>
          <option value="<?= e($key) ?>" <?= $key==='hills' ? 'selected' : '' ?>><?= e($name) ?></option>
          <?php endforeach; ?>
        </select></label>
        <label>配色<select id="btTheme">
          <?php foreach ($colors as $key): ?>
          <option value="<?= e($key) ?>"><?= e(themes()[$key]['name']) ?></option>
          <?php endforeach; ?>
        </select></label>
      </div>
      <label class="bt-check"><input type="checkbox" id="btWithId"> 在名片上印出学号和条形码</label>
      <div class="bt-export">
        <button id="btZip" class="btn"><?= ui_icon('layers') ?> 全班图片 ZIP</button>
        <button id="btPdf" class="btn ghost"><?= ui_icon('print') ?> 双面 A4 PDF</button>
      </div>
      <div class="bt-directory">
        <button id="btContacts" class="bt-link"><?= ui_icon('download', 16) ?> 班级通讯录 VCF</button>
        <label class="bt-check"><input id="btContactDetails" type="checkbox"> 附带手机和邮箱</label>
      </div>
      <div class="bt-hint">通讯录默认只含姓名、班级、专业，不含学号和照片。</div>
      <div id="btWork" hidden>
        <progress id="btProgress" value="0" max="1" aria-label="生成进度"></progress>
        <button class="bt-link" id="btCancel">停止</button>
      </div>
      <div id="btStatus" role="status"></div>
      <div class="bt-hint"><?= $vip ? '会员高清' : '双面带试用水印' ?> · 每人两张 PNG。打印时选 A4、实际大小、双面长边翻转，每张纸最多 10 人。</div>
    </section>
  </div>
</main>
<script src="assets/batch-files.js"></script>
<script src="assets/batch.js"></script>
<?php site_footer('batch'); ?>
</body>
</html>

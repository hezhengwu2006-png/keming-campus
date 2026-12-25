<?php
/**
 * 刻名 · 学生认证审核后台
 * 和订单后台共用一套口令和会话（pay_config.php 的 admin_pass）
 * 流程：看材料截图 → 上学信网输入在线验证码核对 → 通过/驳回（驳回要写原因）
 */
session_start();
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/store.php';

$cfg = require __DIR__ . '/pay_config.php';
$err = '';
$okMsg = '';

// 防跨站提交：和订单后台共用同一个 token
if (empty($_SESSION['admin_token'])) {
    $_SESSION['admin_token'] = bin2hex(random_bytes(16));
}
$tokenOk = isset($_POST['token']) && hash_equals($_SESSION['admin_token'], (string)$_POST['token']);

// 登录（和订单后台同一会话，登录一次两边都能进）
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pass'])) {
    if (!$tokenOk) {
        $err = '页面过期了，刷新一下再试';
    } elseif ($cfg['admin_pass'] !== '' && is_string($_POST['pass']) && hash_equals($cfg['admin_pass'], $_POST['pass'])) {
        session_regenerate_id(true);   // 登录成功后换会话 ID，防会话固定
        $_SESSION['admin'] = true;
    } else {
        $err = '口令不对';
    }
}
if (isset($_GET['logout'])) {
    unset($_SESSION['admin']);
    header('Location: admin_students.php');
    exit;
}

$isAdmin = !empty($_SESSION['admin']);

// 审核操作
if ($isAdmin && $tokenOk && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $uid = isset($_POST['uid']) ? preg_replace('/[^a-f0-9]/', '', (string)$_POST['uid']) : '';
    $note = trim(isset($_POST['note']) ? (string)$_POST['note'] : '');
    if ($uid === '') {
        $err = '参数不对';
    } elseif (isset($_POST['approve'])) {
        $r = student_review($uid, true);
        $okMsg = $r ? '已通过该学生的认证，学生价已生效' : '记录不存在';
    } elseif (isset($_POST['reject'])) {
        if ($note === '') {
            $err = '驳回要填原因，用户端要看得到';
        } else {
            $r = student_review($uid, false, $note);
            $okMsg = $r ? '已驳回，原因已同步给用户' : '记录不存在';
        }
    }
}

// 筛选：默认只看待审核
$allowedFilters = array('pending', 'approved', 'rejected', 'all');
$filter = isset($_GET['st']) && in_array($_GET['st'], $allowedFilters, true) ? $_GET['st'] : 'pending';
$all = student_all();
$list = array();
foreach ($all as $s) {
    if ($filter === 'all' || (isset($s['status']) && $s['status'] === $filter)) {
        $list[] = $s;
    }
}
// 新的申请排前面
usort($list, function ($a, $b) {
    return (isset($b['applied_at']) ? $b['applied_at'] : 0) - (isset($a['applied_at']) ? $a['applied_at'] : 0);
});

$statusMap = array('pending' => '待审核', 'approved' => '已通过', 'rejected' => '已驳回');
$counts = array('all' => count($all), 'pending' => 0, 'approved' => 0, 'rejected' => 0);
foreach ($all as $s) {
    $st = isset($s['status']) ? $s['status'] : '';
    if (isset($counts[$st])) {
        $counts[$st]++;
    }
}
?>
<?php require_once __DIR__ . '/layout.php'; site_header('学生认证审核', 'admin_students', $isAdmin); ?>
<main class="wrap page">

  <?php if (!$isAdmin): ?>

    <?php site_admin_login($_SESSION['admin_token'], $err); ?>

  <?php else: ?>

    <div class="hero">
      <h1>学生认证审核</h1>
    </div>

    <?php if ($okMsg): ?><div class="alert ok" style="margin-bottom:18px"><?php echo e($okMsg); ?></div><?php endif; ?>
    <?php if ($err): ?><div class="alert" style="margin-bottom:18px"><?php echo e($err); ?></div><?php endif; ?>

    <details class="review-guide">
      <summary>审核指引</summary>
      <ol>
        <li>核对申请人的姓名和学校。</li>
        <li>学信网渠道核对在线验证码，支付宝渠道核对认证截图。</li>
        <li>通过或驳回申请。驳回时填写审核意见。</li>
      </ol>
    </details>

    <nav class="filters" aria-label="按状态筛选">
      <?php foreach (array('pending' => '待审核', 'approved' => '已通过', 'rejected' => '已驳回', 'all' => '全部') as $k => $label): ?>
        <a class="chip <?php echo $filter === $k ? 'on' : ''; ?>" href="admin_students.php?st=<?php echo $k; ?>">
          <?php echo $label; ?> <b class="chip-count"><?php echo $counts[$k]; ?></b>
        </a>
      <?php endforeach; ?>
    </nav>

    <?php if (!$list): ?>
      <div class="empty"><p style="margin:0">这个分类下没有认证申请</p></div>
    <?php else: ?>
      <div class="stu-cards">
        <?php foreach ($list as $s): ?>
          <div class="card stu-review">
            <div class="stu-review-head">
              <div>
                <b><?php echo e($s['name']); ?></b>
                <span class="ts-sub"><?php echo e($s['school']); ?></span>
              </div>
              <span class="tag-s tag-<?php echo $s['status'] === 'approved' ? 'paid' : ($s['status'] === 'rejected' ? 'expired' : 'submitted'); ?>">
                <?php echo isset($statusMap[$s['status']]) ? $statusMap[$s['status']] : '未知'; ?>
              </span>
            </div>
            <ul class="pay-meta">
              <li><span>认证渠道</span><b><?php echo $s['channel'] === 'demo' ? '本机模拟' : ($s['channel'] === 'alipay' ? '支付宝大学生认证' : '学信网验证报告'); ?></b></li>
              <li><span>在线验证码</span><b><?php echo $s['verify_code'] !== '' ? e($s['verify_code']) : '—'; ?></b></li>
              <li><span>提交时间</span><b><?php echo date('Y-m-d H:i', $s['applied_at']); ?></b></li>
              <li><span>用户标识</span><b style="font-size:11px"><?php echo e(substr($s['uid'], 0, 8)); ?>…</b></li>
            </ul>
            <?php if ($s['channel'] === 'demo'): ?>
              <div class="hint-text">模拟申请使用虚构资料，无需核验截图。</div>
            <?php elseif ($s['material'] !== '' && is_file(__DIR__ . '/uploads/verify/' . $s['material'])): ?>
              <a class="stu-shot" href="material.php?file=<?php echo rawurlencode($s['material']); ?>" target="_blank" rel="noopener">
                <img src="material.php?file=<?php echo rawurlencode($s['material']); ?>" alt="认证材料截图" loading="lazy">
                <span>点开看大图</span>
              </a>
            <?php else: ?>
              <div class="hint-text">材料截图缺失（可能上传时丢了）</div>
            <?php endif; ?>

            <?php if ($s['status'] !== 'approved'): ?>
              <form method="post" class="stu-review-act">
                <input type="hidden" name="token" value="<?php echo $_SESSION['admin_token']; ?>">
                <input type="hidden" name="uid" value="<?php echo e($s['uid']); ?>">
                <button class="btn small" type="submit" name="approve"
                        onclick="return confirm('确认材料无误，通过该学生认证？')">通过</button>
                <input type="text" name="note" maxlength="60" placeholder="驳回原因（通过可不填）">
                <button class="btn small ghost" type="submit" name="reject"
                        onclick="return confirm('驳回这份申请？用户会看到你填的原因')">驳回</button>
              </form>
            <?php else: ?>
              <div class="hint-text">已于 <?php echo date('m-d H:i', $s['reviewed_at']); ?> 通过审核</div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

  <?php endif; ?>

</main>
<?php site_footer('admin_students'); ?>
</body>
</html>

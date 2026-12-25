<?php
/**
 * 刻名 · 学生专享（学生身份认证）
 *
 * 现实说明：学信网不向个人/第三方开放 API，正规产品通行的做法就是
 * 「上传学籍在线验证报告 + 人工审核」，和本项目「付款凭证人工确认」一脉相承。
 * 材料二选一：chsi=学信网《教育部学籍在线验证报告》截图；alipay=支付宝大学生认证截图。
 */
session_start();
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/store.php';

$cfg = require __DIR__ . '/pay_config.php';
$demo = $cfg['mode'] === 'demo';
$account = demo_account_current();
if (empty($_SESSION['student_token'])) {
    $_SESSION['student_token'] = bin2hex(random_bytes(24));
}
$token = $_SESSION['student_token'];
$me = current_member();
$uid = $me['uid'];
$rec = student_get($uid);
$status = $rec && isset($rec['status']) ? $rec['status'] : '';
$err = '';

/* ---------- 提交申请（PRG：处理后跳转，刷新不会重复提交） ---------- */
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($post) {
    if (!$account) {
        $err = '请先登录，再提交申请。';
    } elseif (!is_string($_POST['token'] ?? null) || !hash_equals($token, $_POST['token'])) {
        $err = '本页已过期，请刷新后重试。';
    } elseif (in_array($status, array('pending','approved'), true)) {
        $err = '已有申请，请查看当前审核进度。';
    } elseif ($demo && ($_POST['sample'] ?? '') === '1') {
        student_apply($uid, array('name'=>'林知远', 'school'=>'示例学院（虚构）', 'verify_code'=>'',
            'channel'=>'demo', 'material'=>''));
        header('Location: student.php?ok=applied', true, 303);
        exit;
    }
}
if ($post && $err === '') {
    $name   = is_string($_POST['name'] ?? null) ? mb_substr(trim($_POST['name']), 0, 12, 'UTF-8') : '';
    $school = is_string($_POST['school'] ?? null) ? mb_substr(trim($_POST['school']), 0, 30, 'UTF-8') : '';
    $code   = is_string($_POST['verify_code'] ?? null) ? mb_substr(trim($_POST['verify_code']), 0, 24, 'UTF-8') : '';
    $channel = isset($_POST['channel']) && $_POST['channel'] === 'alipay' ? 'alipay' : 'chsi';

    if ($name === '' || $school === '') {
        $err = '姓名和学校都要填。';
    } elseif ($channel === 'chsi' && $code === '') {
        $err = '填一下学信网验证报告上的在线验证码，管理员要靠它核对。';
    } elseif ($status === 'approved') {
        $err = '你已经通过认证了，不用重复提交。';
    }

    // 上传材料：和头像同款校验（类型/大小），随机文件名，落到 uploads/verify/
    $material = '';
    if ($err === '' && isset($_FILES['material']) && $_FILES['material']['error'] === UPLOAD_ERR_OK) {
        if ($_FILES['material']['size'] > 2 * 1024 * 1024) {
            $err = '截图超过 2MB 了，压缩一下再传。';
        } else {
            $info = @getimagesize($_FILES['material']['tmp_name']);
            $extMap = array(IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif');
            if (!$info || !isset($extMap[$info[2]])) {
                $err = '材料只支持 JPG / PNG / GIF 截图。';
            } else {
                $dir = __DIR__ . '/uploads/verify';
                if (!is_dir($dir)) {
                    @mkdir($dir, 0755, true);
                }
                $material = 'v_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $extMap[$info[2]];
                if (!@move_uploaded_file($_FILES['material']['tmp_name'], $dir . '/' . $material)) {
                    $material = '';
                    $err = '截图保存失败，请重试（检查 uploads/verify 目录权限）。';
                }
            }
        }
    } elseif ($err === '' && !(isset($_FILES['material']) && $_FILES['material']['error'] === UPLOAD_ERR_OK)) {
        $err = '要上传一张认证材料截图。';
    }

    if ($err === '') {
        student_apply($uid, array(
            'name' => $name, 'school' => $school, 'verify_code' => $code,
            'channel' => $channel, 'material' => $material,
        ));
        header('Location: student.php?ok=applied');
        exit;
    }
}
?>
<?php require_once __DIR__ . '/layout.php'; site_header('学生专享', 'student'); ?>
<main class="wrap page">
  <div class="hero">
    <h1>学生专享</h1>
    <p><?php echo $demo ? '本机模拟认证，使用虚构资料即可体验审核流程。' : '通过认证后，可按学生价开通会员。'; ?></p>
  </div>

  <?php if (isset($_GET['ok'])): ?>
    <div class="alert ok" role="status">申请已提交。可在此页查看审核进度。</div>
  <?php endif; ?>
  <?php if ($err !== ''): ?>
    <div class="alert" role="alert"><?php echo e($err); ?></div>
  <?php endif; ?>

  <div class="layout">
    <section class="card">
      <?php if ($status === 'approved'): ?>
        <div class="stu-state ok">
          <span class="stu-ic" aria-hidden="true">✓</span>
          <div>
            <b>学生认证已通过</b>
            <p><?php echo $demo ? '模拟认证已完成。演示套餐仍为 0 元。' : '开通会员时将使用学生价。'; ?></p>
            <a class="btn small" href="vip.php#plans"><?php echo $demo ? '查看演示套餐' : '查看学生价套餐'; ?></a>
          </div>
        </div>
      <?php elseif ($status === 'pending'): ?>
        <div class="stu-state wait">
          <span class="stu-ic" aria-hidden="true">…</span>
          <div>
            <b>认证审核中</b>
            <p>提交时间 <?php echo date('Y-m-d H:i', $rec['applied_at']); ?></p>
            <a class="btn ghost small" href="student.php">刷新状态</a>
          </div>
        </div>
      <?php elseif ($status === 'rejected'): ?>
        <div class="stu-state bad">
          <span class="stu-ic" aria-hidden="true">×</span>
          <div>
            <b>认证未通过</b>
            <p><?php echo e($rec['review_note'] !== '' ? $rec['review_note'] : '材料不清晰或信息不一致'); ?></p>
            <p>请根据审核意见重新提交。</p>
          </div>
        </div>
      <?php endif; ?>

      <?php if ($status !== 'approved' && $status !== 'pending'): ?>
        <?php if (!$account): ?>
          <h2>登录后申请学生认证</h2>
          <p class="hint-text">申请记录会保存在你的账号下。</p>
          <div class="actions"><a class="btn" href="account.php?next=student">登录 / 注册</a></div>
        <?php else: ?>
        <?php if ($demo): ?>
          <h2>模拟学生申请</h2>
          <p>林知远 · 示例学院（虚构）</p>
          <form class="actions" method="post" action="student.php">
            <input type="hidden" name="token" value="<?php echo e($token); ?>">
            <button class="btn" type="submit" name="sample" value="1">提交模拟申请</button>
          </form>
          <details class="test-material">
            <summary>手动测试材料上传</summary>
            <p class="hint-text">请只使用虚构信息和测试图片，勿提交真实学籍材料。</p>
        <?php else: ?>
          <h2>提交认证材料</h2>
        <?php endif; ?>
        <form method="post" action="student.php" enctype="multipart/form-data">
          <input type="hidden" name="token" value="<?php echo e($token); ?>">
          <fieldset class="field choice-field">
            <legend>认证渠道</legend>
            <div class="stu-channels">
              <label class="theme-opt">
                <input type="radio" name="channel" value="chsi" checked>
                <span class="swatch">学信网验证报告</span>
              </label>
              <label class="theme-opt">
                <input type="radio" name="channel" value="alipay">
                <span class="swatch">支付宝大学生认证</span>
              </label>
            </div>
          </fieldset>
          <div class="row2">
            <div class="field">
              <label for="studentName">姓名 <em aria-hidden="true">*</em></label>
              <input type="text" id="studentName" name="name" maxlength="12" required
                     value="<?php echo $rec ? e($rec['name']) : ''; ?>">
            </div>
            <div class="field">
              <label for="schoolName">学校名称 <em aria-hidden="true">*</em></label>
              <input type="text" id="schoolName" name="school" maxlength="30" required
                     value="<?php echo $rec ? e($rec['school']) : ''; ?>">
            </div>
          </div>
          <div class="field" id="codeField">
            <label for="verifyCode">学信网在线验证码 <em aria-hidden="true">*</em></label>
            <input type="text" id="verifyCode" name="verify_code" maxlength="24" aria-describedby="codeHint">
            <div class="hint-text" id="codeHint">填写《教育部学籍在线验证报告》上的在线验证码。</div>
          </div>
          <div class="field">
            <label for="studentMaterial">材料截图 <em aria-hidden="true">*</em></label>
            <input type="file" id="studentMaterial" class="file-control" name="material"
                   accept="image/jpeg,image/png,image/gif" aria-describedby="materialHint" required>
            <div class="hint-text" id="materialHint">JPG、PNG、GIF，最大 2 MB。请保留姓名、学校和在线验证码。</div>
          </div>
          <div class="actions">
            <button class="btn" type="submit">提交认证</button>
            <a class="btn ghost" href="vip.php#plans">查看套餐</a>
          </div>
        </form>
        <?php if ($demo): ?></details><?php endif; ?>
        <?php endif; ?>
      <?php endif; ?>
    </section>

    <aside class="student-sidebar" aria-label="学生价与认证说明">
      <section class="card student-prices">
        <h2><?php echo $demo ? '学生优惠示例' : '学生优惠价'; ?></h2>
        <?php $studentPlans = plans(); ?>
        <dl>
          <?php foreach (array('month', 'forever') as $key): ?>
            <div>
              <dt><?php echo e($studentPlans[$key]['name']); ?></dt>
              <dd><s>¥<?php echo number_format($studentPlans[$key]['price'], 2); ?></s> <strong>¥<?php echo number_format(plan_price($key, true), 2); ?></strong></dd>
            </div>
          <?php endforeach; ?>
        </dl>
      </section>
      <section class="card student-help">
        <?php if ($demo): ?>
        <h2>审核流程</h2>
        <ul><li>登录后提交模拟申请。</li><li>在<a href="admin_students.php">学生认证后台</a>通过或驳回。</li><li>回到本页刷新审核进度。</li></ul>
        <p>演示期间不连接第三方认证服务。</p>
        <?php else: ?>
        <h2>准备认证材料</h2>
        <ul>
          <li>学信网：在「学信档案 → 在线验证报告」申请《教育部学籍在线验证报告》，截图时保留在线验证码。</li>
          <li>支付宝：截取大学生认证页面，保留学校和在读状态。</li>
        </ul>
        <p>材料仅用于学生认证审核。</p>
        <?php endif; ?>
      </section>
    </aside>
  </div>
</main>
<?php site_footer(); ?>
<script>
  var channels = document.querySelectorAll('input[name="channel"]');
  if (channels.length) {
    var codeField = document.getElementById('codeField');
    var codeInput = document.getElementById('verifyCode');
    var materialHint = document.getElementById('materialHint');
    function toggleChannel() {
      var isChsi = document.querySelector('input[name="channel"]:checked').value === 'chsi';
      codeField.hidden = !isChsi;
      codeInput.required = isChsi;
      materialHint.textContent = isChsi
        ? 'JPG、PNG、GIF，最大 2 MB。请保留姓名、学校和在线验证码。'
        : 'JPG、PNG、GIF，最大 2 MB。请保留学校和大学生认证状态。';
    }
    channels.forEach(function (input) { input.addEventListener('change', toggleChannel); });
    toggleChannel();
  }
</script>
</body>
</html>

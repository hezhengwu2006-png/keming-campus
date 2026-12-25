<?php
/**
 * 刻名 · 付款页
 * 展示订单 + 收款方式（链接 / 二维码）+ 回填付款凭证
 */
session_start();
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/store.php';

$cfg = require __DIR__ . '/pay_config.php';
if (!demo_account_current()) {
    header('Location: account.php', true, 303);
    exit;
}

$me = current_member();

$no = isset($_GET['no']) ? $_GET['no'] : '';
$order = $no !== '' ? order_find($no) : null;

if (!$order || $order['uid'] !== $me['uid']) {
    header('Location: vip.php');
    exit;
}

$demo = !empty($order['demo']);
$canSimulate = $demo && local_demo_checkout($cfg);
if ($canSimulate && empty($_SESSION['demo_payment_token'])) {
    $_SESSION['demo_payment_token'] = bin2hex(random_bytes(32));
}
$paid      = $order['status'] === 'paid';
$submitted = $order['status'] === 'submitted';
$expired   = $order['status'] === 'expired';
$qrFile = __DIR__ . '/' . $cfg['qr_image'];
$hasQr = $cfg['qr_image'] && is_file($qrFile);
$hasLink = trim($cfg['pay_link']) !== '';
$plans = plans();
$planDays = isset($plans[$order['plan']]) ? $plans[$order['plan']]['days'] : 30;
?>
<?php require_once __DIR__ . '/layout.php'; site_header($demo ? '模拟付款' : '订单付款', 'pay'); ?>
<main class="wrap page">
  <?php if ($paid): ?>
    <section class="card pay-done">
      <span class="ok" aria-hidden="true">✓</span>
      <h1>会员已开通</h1>
      <p>订单 <?php echo e($order['no']); ?> 已完成。</p>
      <div class="actions">
        <a class="btn" href="index.php">制作名片</a>
        <a class="btn ghost" href="vip.php">返回会员中心</a>
      </div>
    </section>
  <?php else: ?>
    <div class="hero">
      <h1><?php echo $demo ? '模拟付款' : '订单付款'; ?></h1>
    </div>

    <?php if (isset($_GET['err'])): ?>
      <div class="alert" role="alert"><?php echo e($_GET['err']); ?></div>
    <?php endif; ?>

    <div class="pay-wrap">
      <section class="card pay-card">
        <h2>订单摘要</h2>
        <p class="pay-plan">
          <?php echo e($order['plan_name']); ?><?php if (!empty($order['is_student'])): ?><span class="stu-tag">学生价</span><?php endif; ?>
        </p>
        <p class="pay-amount"><i>¥</i><?php echo number_format($order['amount'], 2); ?></p>
        <ul class="pay-meta">
          <li><span>订单号</span><b><?php echo e($order['no']); ?></b></li>
          <li><span>下单时间</span><b><?php echo date('Y-m-d H:i:s', $order['created']); ?></b></li>
          <li><span>有效期</span><b><?php echo $planDays === -1 ? '永久' : $planDays . ' 天'; ?></b></li>
          <li><span>状态</span><b class="st-<?php echo e($order['status']); ?>">
            <?php echo $submitted ? '待确认' : ($expired ? '已作废' : ($demo ? '待模拟付款' : '待付款')); ?></b></li>
        </ul>
      </section>

      <section class="card pay-method">
        <?php if ($expired): ?>
          <h2>订单已作废</h2>
          <p>请重新选择套餐并创建订单。</p>
          <a class="btn" href="vip.php#plans">重新选择套餐</a>
        <?php elseif ($canSimulate && !$submitted): ?>
          <h2>开通会员版</h2>
          <p>本机模拟付款，实付 ¥0.00。开通后会员权益绑定当前账号。</p>
          <form method="post" action="pay_submit.php">
            <input type="hidden" name="no" value="<?php echo e($order['no']); ?>">
            <input type="hidden" name="token" value="<?php echo e($_SESSION['demo_payment_token']); ?>">
            <button class="btn" type="submit">模拟付款并开通</button>
          </form>
        <?php elseif (($demo || $cfg['mode'] === 'demo') && !$submitted): ?>
          <h2>当前订单无法模拟付款</h2>
          <a class="btn ghost" href="vip.php#plans">返回会员中心</a>
        <?php elseif ($submitted): ?>
          <h2>付款凭证已提交</h2>
          <p>管理员确认到账后，会员会自动开通。</p>
          <a class="btn ghost" href="pay.php?no=<?php echo e($order['no']); ?>">刷新订单状态</a>
        <?php else: ?>
          <h2>付款与凭证</h2>
          <?php $shortNo = substr($order['no'], -6); ?>
          <div class="pay-ask">
            <div class="ask-row"><span>付款金额</span><b class="ask-amt">¥<?php echo number_format($order['amount'], 2); ?></b></div>
            <div class="ask-row">
              <span>付款备注</span>
              <button class="ask-no" id="orderno" type="button" title="复制付款备注"
                      aria-label="复制付款备注 <?php echo e($shortNo); ?>"><?php echo e($shortNo); ?></button>
            </div>
            <p class="ask-tip" id="copyStatus" role="status">使用收款二维码时，请手动填写付款金额和备注。</p>
          </div>

          <?php if ($hasLink): ?>
            <a class="btn ghost pay-link" href="<?php echo e($cfg['pay_link']); ?>" target="_blank" rel="noopener">打开微信付款</a>
          <?php endif; ?>
          <?php if ($hasQr): ?>
            <div class="qr-box">
              <img src="<?php echo e($cfg['qr_image']); ?>?v=<?php echo filemtime($qrFile); ?>" alt="微信收款二维码">
              <span>微信扫一扫付款</span>
            </div>
          <?php endif; ?>
          <?php if (!$hasLink && !$hasQr): ?>
            <div class="alert warn">当前暂未配置收款方式。</div>
          <?php endif; ?>

          <form class="pay-form" method="post" action="pay_submit.php">
            <input type="hidden" name="no" value="<?php echo e($order['no']); ?>">
            <div class="field">
              <label for="paymentNote">付款凭证 <em aria-hidden="true">*</em></label>
              <input type="text" id="paymentNote" name="note" maxlength="40" aria-describedby="paymentHint" required>
              <div class="hint-text" id="paymentHint">填写微信支付单号后 6 位，或付款时使用的微信昵称。</div>
            </div>
            <button class="btn" type="submit">我已付款，提交凭证</button>
          </form>
        <?php endif; ?>
      </section>
    </div>
  <?php endif; ?>
</main>
<?php site_footer(); ?>
<script>
  var copyButton = document.getElementById('orderno');
  if (copyButton) {
    var orderRemark = copyButton.textContent.trim();
    var copyStatus = document.getElementById('copyStatus');

    function copyFallback() {
      var input = document.createElement('textarea');
      input.value = orderRemark;
      input.style.position = 'fixed';
      input.style.opacity = '0';
      document.body.appendChild(input);
      input.select();
      var copied = false;
      try { copied = document.execCommand('copy'); } catch (error) { copied = false; }
      input.remove();
      copyButton.focus();
      copyStatus.textContent = copied ? '付款备注已复制。' : '复制失败，请手动记下付款备注。';
    }

    copyButton.addEventListener('click', function () {
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(orderRemark).then(function () {
          copyStatus.textContent = '付款备注已复制。';
        }, copyFallback);
      } else {
        copyFallback();
      }
    });
  }
</script>
</body>
</html>

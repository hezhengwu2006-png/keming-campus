<?php
/**
 * 刻名 · 会员中心
 */
session_start();
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/store.php';

$cfg = require __DIR__ . '/pay_config.php';
$all = themes();          // 权益对比表要用（配色清单）
$plans = plans();
$account = demo_account_current();
if ($account && empty($_SESSION['order_token'])) $_SESSION['order_token'] = bin2hex(random_bytes(24));
$demo = $cfg['mode'] === 'demo';
$me = current_member();
$vip = is_vip($me);
$days = vip_days_left($me);
$used = today_used();
$quota = free_quota();
$stu = is_student($me['uid']);   // 是否通过学生认证
$stuRec = student_get($me['uid']);
$adminSource = isset($_GET['from_admin']) ? $_GET['from_admin'] : '';
$returnToAdmin = in_array($adminSource, array('admin_orders', 'admin_students'), true);
$adminUrl = $returnToAdmin ? $adminSource . '.php' : 'admin_orders.php';
$orders = array();
foreach (order_all() as $o) {
    if ($account && $o['uid'] === $me['uid']) {
        $orders[] = $o;
    }
}
$statusMap = array(
    'pending'   => '待付款',
    'submitted' => '待审核',
    'paid'      => '已开通',
    'expired'   => '已作废',
);
$orderStatus = function ($o) use ($statusMap) {
    return isset($statusMap[$o['status']]) ? $statusMap[$o['status']] : '未知';
};
?>
<?php require_once __DIR__ . '/layout.php'; site_header('会员中心', 'vip'); ?>
<main class="wrap page">

  <div class="hero hero-with-action">
    <h1>会员中心</h1>
    <a class="btn ghost small" href="<?php echo e($adminUrl); ?>"><?php echo $returnToAdmin ? '返回后台' : '后台入口'; ?></a>
  </div>

  <!-- 当前状态 -->
  <div class="vip-status <?php echo $vip ? 'on' : ''; ?>">
    <div class="vs-left">
      <div class="vs-badge"><?php echo $vip ? ($days === -1 ? '永久会员' : '会员') : ($account ? '基础版' : '游客'); ?></div>
      <div class="vs-title"><?php echo $vip
          ? ($days === -1 ? '永久会员已开通' : '会员有效期还剩 ' . $days . ' 天')
          : '今日还可生成 ' . max(0, $quota - $used) . ' 张'; ?></div>
      <div class="vs-sub">
        今日已生成 <?php echo $used; ?> 张<?php echo $vip ? '（会员不限张数）' : '，每日上限 ' . $quota . ' 张'; ?>
        <?php if ($vip && $days !== -1): ?>
          · 到期时间 <?php echo date('Y-m-d', $me['vip_until']); ?>
        <?php endif; ?>
        <?php if ($stu): ?>
          · <span class="stu-tag">学生已认证</span>
        <?php elseif ($stuRec && $stuRec['status'] === 'pending'): ?>
          · 学生认证审核中
        <?php endif; ?>
      </div>
    </div>
    <div class="vs-right">
      <?php if (!$account): ?>
        <a class="btn warm" href="account.php?next=vip">登录后开通会员</a>
      <?php elseif (!$vip): ?>
        <a class="btn warm" href="#plans"><?php echo $demo ? '模拟开通会员' : '开通会员'; ?></a>
      <?php else: ?>
        <a class="btn ghost" href="index.php">去做名片</a>
      <?php endif; ?>
    </div>
  </div>

  <h2 class="sec" id="plans"><?php echo $demo ? '本机演示套餐' : '选择套餐'; ?></h2>
  <?php if (!$stu && !$demo): ?>
    <div class="student-promo">
      <span>学生优惠价 · 月度 ¥<?php echo number_format(plan_price('month', true), 2); ?> · 永久 ¥<?php echo number_format(plan_price('forever', true), 2); ?></span>
      <a href="student.php">学生认证 <span aria-hidden="true">→</span></a>
    </div>
  <?php endif; ?>
  <div class="plans">
    <?php foreach ($plans as $key => $p): ?>
      <?php if ($key === 'free') continue; ?>
      <?php $finalPrice = plan_price($key, $stu); ?>
      <article class="plan <?php echo $key === 'forever' ? 'best' : ''; ?>">
        <h3 class="p-name"><?php echo e($p['name']); ?></h3>
        <div class="p-price">
          <i>¥</i><?php echo number_format($demo ? 0 : $finalPrice, 2); ?><span>/ <?php echo $p['days'] === -1 ? '永久' : $p['days'] . ' 天'; ?></span>
          <?php if (!$demo && $stu && $finalPrice != $p['price']): ?><em class="p-was">学生价 · 原价 ¥<?php echo number_format($p['price'], 2); ?></em><?php endif; ?>
        </div>
        <ul class="p-list">
          <li>不限生成张数</li>
          <li>解锁全部 <?php echo count($all); ?> 套配色</li>
          <li>会员专属排版，正反面高清无水印</li>
          <li>可下载四套配色对比图</li>
          <?php if ($p['days'] === -1): ?><li>后续新配色免费</li><?php endif; ?>
        </ul>
        <?php if (!$account): ?>
          <a class="btn ghost" href="account.php?next=vip">登录后选择</a>
        <?php elseif ($demo && !local_demo_checkout($cfg)): ?>
          <p class="hint-text">请用本机预览操作。</p>
        <?php else: ?>
          <form method="post" action="order_create.php">
            <input type="hidden" name="token" value="<?php echo e($_SESSION['order_token']); ?>">
            <input type="hidden" name="plan" value="<?php echo e($key); ?>">
            <button class="btn <?php echo $key === 'forever' ? '' : 'ghost'; ?>" type="submit">选择<?php echo e($p['name']); ?></button>
          </form>
        <?php endif; ?>
      </article>
    <?php endforeach; ?>
  </div>

  <!-- 对比 -->
  <h2 class="sec">权益对比</h2>
  <div class="card tight table-scroll comparison-table">
    <table class="cmp">
      <thead><tr><th>权益</th><th>游客</th><th>基础版</th><th>会员版</th></tr></thead>
      <tbody>
      <tr><td>每天可生成</td><td><?php echo $quota; ?> 张</td><td><?php echo $quota; ?> 张</td><td><b>不限</b></td></tr>
      <tr><td>可用配色</td><td><?php echo count(available_theme_keys(false, false)); ?> 套</td><td><?php echo count(available_theme_keys(true, false)); ?> 套</td><td><b><?php echo count($all); ?> 套</b></td></tr>
      <tr><td>名片样式</td><td>4 款</td><td>4 款</td><td><b>4 款精细版</b></td></tr>
      <tr><td>图片尺寸</td><td>900 × 540</td><td>900 × 540</td><td><b>1500 × 900</b></td></tr>
      <tr><td>正反面水印</td><td>试用版</td><td>试用版</td><td><b>无水印</b></td></tr>
      <tr><td>翻面 GIF</td><td>支持</td><td>支持</td><td>支持</td></tr>
      <tr><td>A4 打印</td><td>单款</td><td>支持混排</td><td>支持混排</td></tr>
      <tr><td>我的名片与发布</td><td>需登录</td><td>支持</td><td>支持</td></tr>
      <tr><td>配色对比图</td><td>—</td><td>—</td><td><b>四套配色</b></td></tr>
      </tbody>
    </table>
  </div>

  <!-- 我的订单 -->
  <h2 class="sec">我的订单</h2>
  <?php if (!$account): ?>
    <div class="empty"><p><a href="account.php?next=vip">登录查看账号订单</a></p></div>
  <?php elseif (!$orders): ?>
    <div class="empty"><p style="margin:0">暂无订单</p></div>
  <?php else: ?>
    <div class="card tight table-scroll">
      <table class="cmp">
        <tr><th>订单号</th><th>套餐</th><th>金额</th><th>状态</th><th>时间</th><th></th></tr>
        <?php foreach ($orders as $o): ?>
          <tr>
            <td style="font-family:Consolas,monospace"><?php echo e($o['no']); ?></td>
            <td><?php echo e(isset($o['plan_name']) ? $o['plan_name'] : $o['plan']); ?><?php if (!empty($o['is_student'])): ?> <span class="stu-tag">学生价</span><?php endif; ?></td>
            <td>¥<?php echo number_format(isset($o['amount']) ? $o['amount'] : 0, 2); ?></td>
            <td><span class="tag-s tag-<?php echo e($o['status']); ?>"><?php echo $orderStatus($o); ?></span></td>
            <td><?php echo date('m-d H:i', isset($o['created']) ? $o['created'] : time()); ?></td>
            <td><a href="pay.php?no=<?php echo e($o['no']); ?>"><?php echo $o['status'] === 'pending' ? '去付款' : '查看订单'; ?></a></td>
          </tr>
        <?php endforeach; ?>
      </table>
    </div>
  <?php endif; ?>

</main>
<?php site_footer(); ?>
</body>
</html>

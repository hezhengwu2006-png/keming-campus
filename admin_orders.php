<?php
/**
 * 刻名 · 订单审核后台
 * 使用本机管理口令，未设置口令时不可登录。
 */
session_start();
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/store.php';

$cfg = require __DIR__ . '/pay_config.php';
$err = '';
$okMsg = '';

// 防跨站提交：每个管理会话一个随机 token，所有表单都要带上
if (empty($_SESSION['admin_token'])) {
    $_SESSION['admin_token'] = bin2hex(random_bytes(16));
}
$tokenOk = isset($_POST['token']) && hash_equals($_SESSION['admin_token'], (string)$_POST['token']);

// 登录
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
    header('Location: admin_orders.php');
    exit;
}

$isAdmin = !empty($_SESSION['admin']);

// 确认到账
if ($isAdmin && $tokenOk && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['activate'])) {
    $no = preg_replace('/[^0-9]/', '', (string)$_POST['activate']);
    $o = $no !== '' ? order_find($no) : null;
    if ($o && $o['status'] !== 'paid') {
        $r = order_activate($o);
        if ($r) {
            $okMsg = '订单 ' . $o['no'] . ' 已开通会员，用户端立即生效';
        } else {
            $err = '订单 ' . $o['no'] . ' 的套餐数据异常，开通失败';
        }
    } elseif ($o && $o['status'] === 'paid') {
        $err = '订单 ' . $o['no'] . ' 之前已经开通过了';
    }
}
// 作废
if ($isAdmin && $tokenOk && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['expire'])) {
    $no = preg_replace('/[^0-9]/', '', (string)$_POST['expire']);
    $o = $no !== '' ? order_find($no) : null;
    if ($o && $o['status'] !== 'paid') {
        order_update($o['no'], array('status' => 'expired'));
        $okMsg = '订单 ' . $o['no'] . ' 已作废';
    }
}

// 筛选条件做白名单，乱填的参数按默认「待审核」处理
$allowedFilters = array('submitted', 'paid', 'pending', 'expired', 'all');
$filter = isset($_GET['st']) && in_array($_GET['st'], $allowedFilters, true) ? $_GET['st'] : 'submitted';
$all = order_all();
$list = array();
foreach ($all as $o) {
    if ($filter === 'all' || (isset($o['status']) && $o['status'] === $filter)) {
        $list[] = $o;
    }
}
$statusMap = array(
    'pending'   => '待付款',
    'submitted' => '待审核',
    'paid'      => '已开通',
    'expired'   => '已作废',
);
$counts = array('all' => count($all), 'pending' => 0, 'submitted' => 0, 'paid' => 0, 'expired' => 0);
foreach ($all as $o) {
    $st = isset($o['status']) ? $o['status'] : '';
    if (isset($counts[$st])) {
        $counts[$st]++;
    }
}
?>
<?php require_once __DIR__ . '/layout.php'; site_header('订单审核', 'admin_orders', $isAdmin); ?>
<main class="wrap page">

  <?php if (!$isAdmin): ?>

    <?php site_admin_login($_SESSION['admin_token'], $err); ?>

  <?php else: ?>

    <div class="hero">
      <h1>订单审核</h1>
    </div>

    <?php if ($okMsg): ?><div class="alert ok" style="margin-bottom:18px"><?php echo e($okMsg); ?></div><?php endif; ?>
    <?php if ($err): ?><div class="alert" style="margin-bottom:18px"><?php echo e($err); ?></div><?php endif; ?>

    <details class="review-guide">
      <summary>审核指引</summary>
      <ol>
        <li>查看「待审核」订单的付款凭证。</li>
        <li>核对收款记录中的金额和备注。</li>
        <li>核对无误后确认到账。</li>
      </ol>
    </details>

    <nav class="filters" aria-label="按状态筛选">
      <?php foreach (array('submitted' => '待审核', 'paid' => '已开通', 'pending' => '待付款', 'expired' => '已作废', 'all' => '全部') as $k => $label): ?>
        <a class="chip <?php echo $filter === $k ? 'on' : ''; ?>" href="admin_orders.php?st=<?php echo $k; ?>">
          <?php echo $label; ?> <b class="chip-count"><?php echo $counts[$k]; ?></b>
        </a>
      <?php endforeach; ?>
    </nav>

    <?php if (!$list): ?>
      <div class="empty"><p style="margin:0">这个分类下没有订单</p></div>
    <?php else: ?>
      <div class="card tight table-scroll">
        <table class="cmp">
          <tr><th>订单号</th><th>套餐</th><th>金额</th><th>凭证</th><th>提交时间</th><th>状态</th><th>操作</th></tr>
          <?php foreach ($list as $o): ?>
            <tr>
              <td style="font-family:Consolas,monospace;font-size:12px"><?php echo e($o['no']); ?></td>
              <td><?php echo e(isset($o['plan_name']) ? $o['plan_name'] : $o['plan']); ?><?php if (!empty($o['is_student'])): ?> <span class="stu-tag">学生价</span><?php endif; ?></td>
              <td>¥<?php echo number_format(isset($o['amount']) ? $o['amount'] : 0, 2); ?></td>
              <td><?php echo isset($o['note']) && $o['note'] !== '' ? e($o['note']) : '<span style="color:#b9c8cc">—</span>'; ?></td>
              <td><?php echo !empty($o['submitted_at']) ? date('m-d H:i', $o['submitted_at']) : '—'; ?></td>
              <td><span class="tag-s tag-<?php echo e(isset($o['status']) ? $o['status'] : ''); ?>"><?php echo isset($statusMap[$o['status']]) ? $statusMap[$o['status']] : '未知'; ?></span></td>
              <td>
                <?php if ($o['status'] !== 'paid'): ?>
                  <form method="post" style="display:inline">
                    <input type="hidden" name="token" value="<?php echo $_SESSION['admin_token']; ?>">
                    <input type="hidden" name="activate" value="<?php echo e($o['no']); ?>">
                    <button class="btn small" type="submit" onclick="return confirm('确认已收到 <?php echo number_format($o['amount'], 2); ?> 元？')">确认到账</button>
                  </form>
                  <?php if ($o['status'] === 'pending' || $o['status'] === 'submitted'): ?>
                    <form method="post" style="display:inline">
                      <input type="hidden" name="token" value="<?php echo $_SESSION['admin_token']; ?>">
                      <input type="hidden" name="expire" value="<?php echo e($o['no']); ?>">
                      <button class="btn small ghost" type="submit" onclick="return confirm('作废这个订单？')">作废</button>
                    </form>
                  <?php endif; ?>
                <?php else: ?>
                  <span style="color:#59a06f;font-size:12px">已开通</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </table>
      </div>
    <?php endif; ?>

  <?php endif; ?>

</main>
<?php site_footer('admin_orders'); ?>
</body>
</html>

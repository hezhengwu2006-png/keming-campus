<?php
/** 全站共用的页头与页脚。 */
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/demo_accounts.php';
require_once __DIR__ . '/studio_ui.php';

const SITE_ICON = 'assets/keming-tech-icon.png';
const SITE_PUBLIC_NAV = array('index' => '制作名片', 'gallery' => '作品画廊', 'concert' => '班级星图', 'student' => '学生专享', 'vip' => '会员中心');
const SITE_ADMIN_PAGES = array('admin_orders', 'admin_students');

function site_nav_url($key, $page)
{
    $url = $key . '.php';
    if ($key === 'vip' && in_array($page, SITE_ADMIN_PAGES, true)) {
        $url .= '?from_admin=' . $page;
    }
    return $url;
}

function site_header($title, $page, $showLogout = false)
{
    $isAdminPage = in_array($page, SITE_ADMIN_PAGES, true);
    $adminNav = array('vip' => '会员中心', 'admin_orders' => '订单审核', 'admin_students' => '学生认证');
    $nav = $isAdminPage ? $adminNav : SITE_PUBLIC_NAV;
    $sections = array('make' => 'index', 'exchange'=>'index', 'pay' => 'vip');
    $active = isset($sections[$page]) ? $sections[$page] : $page;
    $brandLink = $isAdminPage ? 'admin_orders.php' : 'home.php';
    $account = $isAdminPage ? null : demo_account_current();
    ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<title><?php echo e($title . ' · ' . brand() . ' 4.2 星际校园'); ?></title>
<link rel="icon" type="image/png" sizes="180x180" href="<?php echo e(SITE_ICON); ?>">
<link rel="apple-touch-icon" sizes="180x180" href="<?php echo e(SITE_ICON); ?>">
<link rel="stylesheet" href="assets/font.css">
<link rel="stylesheet" href="assets/style.css">
<link rel="stylesheet" href="assets/edition.css">
<link rel="stylesheet" href="assets/resonance.css">
<?php if ($page==='index'||$page==='concert'): ?><link rel="stylesheet" href="assets/paper.css"><?php endif; ?>
<?php if ($page==='concert'): ?><link rel="stylesheet" href="assets/ticket.css"><?php endif; ?>
<link rel="stylesheet" href="assets/campus.css">
<meta name="theme-color" content="#102338">
<?php if ($page === 'index'): ?>
<link rel="stylesheet" href="assets/create.css">
<?php elseif (in_array($page,['concert','exchange','batch'],true)): ?>
<link rel="stylesheet" href="assets/<?php echo $page; ?>.css">
<?php elseif ($page === 'gallery'): ?>
<link rel="stylesheet" href="assets/gallery.css">
<?php elseif ($page === 'print'): ?>
<link rel="stylesheet" href="assets/print.css">
<?php elseif ($page === 'account'): ?>
<link rel="stylesheet" href="assets/account.css">
<?php endif; ?>
</head>
<body data-page="<?php echo e($page); ?>" class="site-page<?php echo $isAdminPage ? '' : ' site-public'; ?>">
<header class="site-header" id="top">
  <div class="wrap topbar">
    <a class="brand" href="<?php echo e($brandLink); ?>" title="<?php echo $isAdminPage ? '管理后台' : '返回首页'; ?>">
      <img class="brand-icon" src="<?php echo e(SITE_ICON); ?>" alt="" width="34" height="34">
      <?php echo e(brand()); ?>
      <?php if ($isAdminPage): ?><span class="brand-section">后台</span><?php endif; ?>
    </a>
    <nav aria-label="<?php echo $isAdminPage ? '后台导航' : '主导航'; ?>">
      <?php foreach ($nav as $key => $label): ?>
        <a href="<?php echo e(site_nav_url($key, $page)); ?>"<?php echo $active === $key ? ' class="on" aria-current="page"' : ''; ?>>
          <?php if (!$isAdminPage): ?><span class="nav-symbol nav-symbol-<?php echo e($key); ?>" aria-hidden="true"><?php if ($key==='concert') echo ui_icon('stars',20); ?></span><?php endif; ?>
          <span class="nav-long"><?php echo e($label); ?></span>
          <?php if (!$isAdminPage): ?><span class="nav-short"><?php echo e(array('index'=>'制卡','gallery'=>'画廊','concert'=>'星图','student'=>'学生','vip'=>'会员')[$key]); ?></span><?php endif; ?>
        </a>
      <?php endforeach; ?>
      <?php if ($isAdminPage && $showLogout): ?>
        <a href="<?php echo e($page); ?>.php?logout=1">退出</a>
      <?php endif; ?>
    </nav>
    <?php if (!$isAdminPage): ?>
      <a class="account-entry" href="account.php"<?php if ($page === 'account'): ?> aria-current="page"<?php endif; ?>><?php echo ui_icon('user', 16); ?><?php echo $account ? '我的账号' : '登录'; ?></a>
    <?php endif; ?>
  </div>
</header>
    <?php
}

function site_footer($page = '')
{
    ?>
<footer class="site-footer" id="site-footer">
  <div class="wrap">
    <div class="footer-main">
      <a class="footer-brand" href="home.php" title="返回首页">
        <img class="brand-icon" src="<?php echo e(SITE_ICON); ?>" alt="" width="34" height="34">
        <span><?php echo e(brand()); ?></span>
      </a>
      <nav class="footer-nav" aria-label="页脚导航">
        <?php foreach (SITE_PUBLIC_NAV as $key => $label): ?>
          <a href="<?php echo e(site_nav_url($key, $page)); ?>"><?php echo e($label); ?></a>
        <?php endforeach; ?>
      </nav>
    </div>
    <div class="footer-bottom">
      <p>© <?php echo date('Y'); ?> <?php echo e(brand()); ?></p>
      <a href="#top">返回顶部 <span aria-hidden="true">↑</span></a>
    </div>
  </div>
</footer>
    <?php
}

function site_admin_login($token, $error)
{
    ?>
<section class="card login-box">
  <h1>后台登录</h1>
  <?php if (getenv('KEMING_ADMIN_PASSWORD') && !is_file(__DIR__ . '/data/local_admin.php')): ?>
    <p class="hint-text">本次管理口令在电脑的启动窗口中。</p>
  <?php endif; ?>
  <?php if ($error): ?><div class="alert" role="alert"><?php echo e($error); ?></div><?php endif; ?>
  <form method="post">
    <input type="hidden" name="token" value="<?php echo e($token); ?>">
    <div class="field">
      <label for="adminPassword">管理口令</label>
      <input type="password" name="pass" id="adminPassword" autocomplete="current-password" required>
    </div>
    <button class="btn" type="submit">登录</button>
  </form>
</section>
    <?php
}

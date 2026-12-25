<?php
/** 刻名 · 公开端账号演示 */
session_start(array('use_strict_mode' => true, 'cookie_httponly' => true, 'cookie_samesite' => 'Lax'));
require_once __DIR__ . '/layout.php';

$account = demo_account_current();
$mode = isset($_GET['mode']) && $_GET['mode'] === 'register' ? 'register' : 'login';
$next = in_array($_GET['next'] ?? '', array('student','index','vip','my_cards'), true) ? $_GET['next'] : '';
$destination = $next !== '' ? $next . '.php' : 'account.php';
$loginUrl = 'account.php' . ($next === '' ? '' : '?next=' . $next);
$registerUrl = 'account.php?mode=register' . ($next === '' ? '' : '&next=' . $next);
$error = '';
$username = '';
if (empty($_SESSION['demo_account_token'])) {
    $_SESSION['demo_account_token'] = bin2hex(random_bytes(32));
}
$token = $_SESSION['demo_account_token'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $mode = $action === 'register' ? 'register' : 'login';
    $postedToken = $_POST['token'] ?? '';
    $username = isset($_POST['username']) && is_string($_POST['username']) ? trim($_POST['username']) : '';
    $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
    $validUsername = preg_match('/^' . DEMO_USERNAME_PATTERN . '$/D', $username);
    $validPassword = $password !== '' && strlen($password) <= 72 && strpos($password, "\0") === false;

    if (!is_string($postedToken) || !hash_equals($token, $postedToken)) {
        $error = '页面已更新，请刷新后再试。';
    } elseif ($action === 'logout' && $account) {
        try {
            demo_account_set_session(null);
            header('Location: account.php', true, 303);
            exit;
        } catch (RuntimeException $exception) {
            $error = '暂时无法退出，请稍后重试。';
        }
    } elseif (!$account && $action === 'register') {
        $confirmation = $_POST['confirm_password'] ?? '';
        $length = $validPassword && mb_check_encoding($password, 'UTF-8') ? mb_strlen($password, 'UTF-8') : 0;
        if (!$validUsername) {
            $error = '账号须为 3–20 位字母、数字或下划线。';
        } elseif ($length < 8 || $length > 18) {
            $error = '密码须为 8–18 个字符。';
        } elseif ($password !== $confirmation) {
            $error = '两次输入的密码不一致。';
        } else {
            try {
                $created = demo_account_create($username, $password);
                if ($created) {
                    demo_account_set_session($created);
                    header('Location: ' . $destination, true, 303);
                    exit;
                }
                $error = '这个账号已注册，可以直接登录。';
            } catch (RuntimeException $exception) {
                $error = '暂时无法完成注册，请稍后重试。';
            }
        }
    } elseif (!$account && $action === 'login') {
        try {
            $match = $validUsername && $validPassword ? demo_account_authenticate($username, $password) : null;
            if ($match) {
                demo_account_set_session($match);
                header('Location: ' . $destination, true, 303);
                exit;
            }
            $error = '账号或密码不正确。';
        } catch (RuntimeException $exception) {
            $error = '暂时无法登录，请稍后重试。';
        }
    } else {
        header('Location: account.php', true, 303);
        exit;
    }
}

$register = $mode === 'register';
$title = $account ? '我的账号' : ($register ? '注册账号' : '账号登录');
site_header($title, 'account');
?>
<main class="wrap page account-page">
  <div class="account-shell">
    <div class="account-visual" aria-hidden="true">
      <img class="account-example example-city" src="assets/sample-sunset-front.jpg" alt="">
      <img class="account-example example-hills" src="assets/sample-lake-front.jpg" alt="">
    </div>

    <section class="account-panel" aria-labelledby="accountTitle">
      <p class="account-mode"><?php echo $account ? '已登录' : '本地演示'; ?></p>
      <h1 id="accountTitle"><?php echo e($title); ?></h1>

      <?php if ($error !== ''): ?>
        <p class="alert" role="alert"><?php echo e($error); ?></p>
      <?php endif; ?>

      <?php if ($account): ?>
        <dl class="account-detail">
          <dt>当前账号</dt>
          <dd><?php echo e($account['username']); ?></dd>
        </dl>
        <div class="account-actions">
          <a class="btn account-library" href="my_cards.php">我的名片</a>
          <a class="btn ghost" href="index.php">制作名片</a>
          <a class="btn ghost" href="vip.php">会员中心</a>
        </div>
        <form method="post" action="account.php" class="account-logout">
          <input type="hidden" name="action" value="logout">
          <input type="hidden" name="token" value="<?php echo e($token); ?>">
          <button type="submit" class="btn ghost">退出登录</button>
        </form>
      <?php else: ?>
        <nav class="account-tabs" aria-label="登录与注册">
          <a href="<?php echo e($loginUrl); ?>"<?php if (!$register): ?> aria-current="page"<?php endif; ?>>登录</a>
          <a href="<?php echo e($registerUrl); ?>"<?php if ($register): ?> aria-current="page"<?php endif; ?>>注册</a>
        </nav>

        <form method="post" action="<?php echo e($register ? $registerUrl : $loginUrl); ?>">
          <input type="hidden" name="action" value="<?php echo e($mode); ?>">
          <input type="hidden" name="token" value="<?php echo e($token); ?>">

          <div class="field">
            <label for="accountUsername">账号</label>
            <input id="accountUsername" type="text" name="username" maxlength="20" required
                   pattern="<?php echo e(DEMO_USERNAME_PATTERN); ?>" autocomplete="username"
                   autocapitalize="none" spellcheck="false" value="<?php echo e($username); ?>"
                   <?php if ($register): ?>aria-describedby="accountUsernameHint"<?php endif; ?>>
            <?php if ($register): ?>
              <p class="hint-text account-hint" id="accountUsernameHint">3–20 位字母、数字或下划线</p>
            <?php endif; ?>
          </div>

          <div class="field">
            <label for="accountPassword">密码</label>
            <div class="password-field">
              <input id="accountPassword" type="password" name="password" required
                     autocomplete="<?php echo $register ? 'new-password' : 'current-password'; ?>"
                     <?php if ($register): ?>minlength="8" aria-describedby="accountPasswordHint"<?php endif; ?>>
              <button class="password-toggle" type="button" aria-controls="accountPassword"
                      aria-pressed="false" aria-label="显示密码" hidden>显示</button>
            </div>
            <?php if ($register): ?>
              <p class="hint-text account-hint" id="accountPasswordHint">8–18 个字符</p>
            <?php endif; ?>
          </div>

          <?php if ($register): ?>
            <div class="field">
              <label for="confirmPassword">确认密码</label>
              <input id="confirmPassword" type="password" name="confirm_password" required
                     minlength="8" autocomplete="new-password">
            </div>
          <?php endif; ?>

          <button type="submit" class="btn account-submit"><?php echo $register ? '注册并登录' : '登录'; ?></button>
        </form>
        <a class="account-guest" href="index.php">以游客身份继续 <span aria-hidden="true">→</span></a>
      <?php endif; ?>
    </section>
  </div>
</main>
<?php site_footer(); ?>
<script>
  const passwordToggle = document.querySelector('.password-toggle');
  if (passwordToggle) {
    const input = document.getElementById(passwordToggle.getAttribute('aria-controls'));
    passwordToggle.hidden = false;
    passwordToggle.addEventListener('click', () => {
      const visible = input.type === 'password';
      input.type = visible ? 'text' : 'password';
      passwordToggle.setAttribute('aria-pressed', String(visible));
      passwordToggle.setAttribute('aria-label', visible ? '隐藏密码' : '显示密码');
      passwordToggle.textContent = visible ? '隐藏' : '显示';
    });
  }
</script>
</body>
</html>

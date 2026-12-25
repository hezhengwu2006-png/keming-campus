<?php
/** 本地演示账号。账号凭证由 PHP 保存，登录身份由会话维护。 */
const DEMO_ACCOUNT_FILE = __DIR__ . '/data/demo_accounts.php';
const DEMO_ACCOUNT_PREFIX = "<?php http_response_code(404); exit; __halt_compiler();\n";
const DEMO_USERNAME_PATTERN = '[A-Za-z0-9_]{3,20}';

function demo_account_current()
{
    return $_SESSION['demo_account'] ?? null;
}

function demo_account_set_session($account)
{
    if (!session_regenerate_id(true)) {
        throw new RuntimeException('Could not start account session');
    }

    unset($_SESSION['demo_account'], $_SESSION['demo_account_token'], $_SESSION['captcha'], $_SESSION['del_token'],
          $_SESSION['card_form_feedback'], $_SESSION['card_publication_token'], $_SESSION['card_draft_saved'],
        $_SESSION['student_token'], $_SESSION['demo_payment_token'], $_SESSION['preview_token'], $_SESSION['order_token']);
    if ($account !== null) {
        $_SESSION['demo_account'] = array('uid' => $account['uid'], 'username' => $account['username']);
    }
}

function demo_account_records()
{
    if (!is_file(DEMO_ACCOUNT_FILE)) {
        return array();
    }

    $contents = @file_get_contents(DEMO_ACCOUNT_FILE);
    if ($contents === false || strncmp($contents, DEMO_ACCOUNT_PREFIX, strlen(DEMO_ACCOUNT_PREFIX)) !== 0) {
        throw new RuntimeException('Could not read demo accounts');
    }

    $accounts = json_decode(substr($contents, strlen(DEMO_ACCOUNT_PREFIX)), true);
    if (!is_array($accounts)) {
        throw new RuntimeException('Invalid demo account file');
    }
    return $accounts;
}

/** 用文件锁处理重复注册，完整写入后再替换账号文件。 */
function demo_account_create($username, $password)
{
    $dir = dirname(DEMO_ACCOUNT_FILE);
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new RuntimeException('Could not create the account directory');
    }

    $lock = @fopen(DEMO_ACCOUNT_FILE . '.lock', 'c');
    if (!$lock) {
        throw new RuntimeException('Could not open the account lock');
    }

    try {
        if (!flock($lock, LOCK_EX)) {
            throw new RuntimeException('Could not lock demo accounts');
        }

        $accounts = demo_account_records();
        $key = strtolower($username);
        if (isset($accounts[$key])) {
            return null;
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        if (!$hash) {
            throw new RuntimeException('Could not hash the demo account password');
        }

        // 账号 ID 和旧的 16 位游客 ID 分开，账号身份只能从登录会话取得。
        $account = array(
            'uid' => bin2hex(random_bytes(16)),
            'username' => $username,
            'password_hash' => $hash,
        );
        $accounts[$key] = $account;
        $temporary = $dir . '/.demo-accounts-' . bin2hex(random_bytes(8)) . '.php';
        $contents = DEMO_ACCOUNT_PREFIX . json_encode($accounts, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);

        try {
            if (@file_put_contents($temporary, $contents) !== strlen($contents)
                || !@rename($temporary, DEMO_ACCOUNT_FILE)) {
                throw new RuntimeException('Could not save demo accounts');
            }
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }

        return $account;
    } finally {
        fclose($lock);
    }
}

function demo_account_authenticate($username, $password)
{
    $accounts = demo_account_records();
    $account = $accounts[strtolower($username)] ?? null;
    return $account && password_verify($password, $account['password_hash']) ? $account : null;
}

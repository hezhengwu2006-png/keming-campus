<?php
/**
 * 刻名 · 会员与订单数据层
 *
 * 存储：JSON 文件（data/ 目录），带文件锁。课程作品够用，不用上数据库。
 * 会员判定：vip_until = null 未开通 / -1 永久 / 时间戳 到期时间
 */

require_once __DIR__ . '/demo_accounts.php';

define('DATA_DIR', __DIR__ . '/data');

/** 读 JSON 文件，不存在就返回默认值 */
function store_load($name, $default)
{
    $file = DATA_DIR . '/' . $name;
    if (!is_file($file)) {
        return $default;
    }
    $raw = @file_get_contents($file);
    if ($raw === false || $raw === '') {
        return $default;
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : $default;
}

/** 写 JSON 文件（先锁后写，避免并发写坏） */
function store_save($name, $data)
{
    if (!is_dir(DATA_DIR)) {
        @mkdir(DATA_DIR, 0755, true);
    }
    $file = DATA_DIR . '/' . $name;
    $fp = @fopen($file, 'c+');
    if (!$fp) {
        return false;
    }
    flock($fp, LOCK_EX);
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    return true;
}

/* ---------------- 会员套餐 ---------------- */

function plans()
{
    return array(
        'free' => array(
            'name' => '基础版', 'price' => 0, 'student_price' => 0, 'days' => 0,
            'desc' => '每天 3 张，登录后可选 8 套配色，名片带试用水印',
        ),
        'month' => array(
            'name' => '月度会员', 'price' => 4.90, 'student_price' => 2.90, 'days' => 30,
            'desc' => '30 天内不限张数，全部配色解锁，去水印，可下四宫格',
        ),
        'forever' => array(
            'name' => '永久会员', 'price' => 19.90, 'student_price' => 9.90, 'days' => -1,
            'desc' => '一次买断，永久不限张数，后续新配色免费',
        ),
    );
}

/** 取套餐价格：通过学生认证的走学生价（约为标准价 5~6 折） */
function plan_price($planKey, $isStudent = false)
{
    $plans = plans();
    if (!isset($plans[$planKey])) {
        return 0;
    }
    $p = $plans[$planKey];
    if ($isStudent && isset($p['student_price']) && (float)$p['student_price'] > 0) {
        return (float)$p['student_price'];
    }
    return (float)$p['price'];
}

/** 每组仅列出该档解锁的配色，登录与会员权益逐级叠加。 */
function theme_access_groups()
{
    return array(
        'guest' => array('teal', 'blue'),
        'basic' => array('celadon', 'orange', 'green', 'ink', 'plum', 'sakura'),
        'vip' => array('aurora', 'coral', 'gold'),
    );
}

function available_theme_keys($signedIn, $vip)
{
    $groups = array_values(theme_access_groups());
    $count = $vip ? 3 : ($signedIn ? 2 : 1);
    return array_merge(...array_slice($groups, 0, $count));
}

/** 免费用户每天能生成几张 */
function free_quota()
{
    return 3;
}

/* ---------------- 当前访客 ---------------- */

/** 登录后使用账号 ID，游客沿用原有的 cookie ID。 */
function current_uid()
{
    $account = demo_account_current();
    if ($account) {
        return $account['uid'];
    }
    if (isset($_COOKIE['cw_uid']) && is_string($_COOKIE['cw_uid'])) {
        $uid = preg_replace('/[^a-f0-9]/', '', $_COOKIE['cw_uid']);
        if (strlen($uid) === 16) {
            return $uid;
        }
    }
    $uid = bin2hex(random_bytes(8));
    setcookie('cw_uid', $uid, time() + 86400 * 365, '/');
    $_COOKIE['cw_uid'] = $uid;
    return $uid;
}

/** 游客使用基础权益，账号按自己的会员记录使用。 */
function current_member()
{
    $uid = current_uid();
    if (!demo_account_current()) {
        return array('uid' => $uid, 'vip_until' => null, 'created' => time(), 'orders' => 0);
    }
    return current_member_of($uid);
}

/** 改会员记录 */
function save_member($member)
{
    $all = store_load('members.json', array());
    $all[$member['uid']] = $member;
    store_save('members.json', $all);
}

/** 是否会员 */
function is_vip($member)
{
    if (empty($member['vip_until'])) {
        return false;
    }
    if ($member['vip_until'] === -1) {
        return true;   // 永久
    }
    return $member['vip_until'] > time();
}

/** 会员剩余天数（永久返回 -1，未开通返回 0） */
function vip_days_left($member)
{
    if (!is_vip($member)) {
        return 0;
    }
    if ($member['vip_until'] === -1) {
        return -1;
    }
    return (int)ceil(($member['vip_until'] - time()) / 86400);
}

/* ---------------- 当日用量 ---------------- */

function today_key()
{
    return date('Y-m-d');
}

/** 今天已生成几张 */
function today_used()
{
    $uid = current_uid();
    $all = store_load('usage.json', array());
    if (!isset($all[$uid]) || $all[$uid]['date'] !== today_key()) {
        return 0;
    }
    return (int)$all[$uid]['count'];
}

/** 用量 +1 */
function today_add()
{
    $uid = current_uid();
    $all = store_load('usage.json', array());
    if (!isset($all[$uid]) || $all[$uid]['date'] !== today_key()) {
        $all[$uid] = array('date' => today_key(), 'count' => 0);
    }
    $all[$uid]['count'] = (int)$all[$uid]['count'] + 1;
    store_save('usage.json', $all);
    return $all[$uid]['count'];
}

/* ---------------- 学生认证 ----------------
 * 学信网不向个人开放 API，正规做法都是「上传学籍在线验证报告 + 人工审核」。
 * 材料二选一：chsi=学信网《教育部学籍在线验证报告》截图；alipay=支付宝大学生认证截图。
 * 数据：data/students.json，字段 status: pending 待审核 / approved 已通过 / rejected 已驳回
 */

function student_all()
{
    return store_load('students.json', array());
}

function student_get($uid)
{
    $all = student_all();
    return isset($all[$uid]) ? $all[$uid] : null;
}

/** 是否已通过学生认证 */
function is_student($uid)
{
    $s = student_get($uid);
    return $s && isset($s['status']) && $s['status'] === 'approved';
}

/**
 * 提交学生认证申请（已通过的重复提交直接返回原记录）
 * @param array $d name/school/verify_code/channel/material
 */
function student_apply($uid, $d)
{
    $all = student_all();
    if (isset($all[$uid]) && $all[$uid]['status'] === 'approved') {
        return $all[$uid];
    }
    $rec = array(
        'uid'         => $uid,
        'name'        => isset($d['name']) ? (string)$d['name'] : '',
        'school'      => isset($d['school']) ? (string)$d['school'] : '',
        'verify_code' => isset($d['verify_code']) ? (string)$d['verify_code'] : '',
        'channel'     => in_array($d['channel'] ?? '', array('demo','alipay'), true) ? $d['channel'] : 'chsi',
        'material'    => isset($d['material']) ? (string)$d['material'] : '',
        'status'      => 'pending',
        'applied_at'  => time(),
        'reviewed_at' => null,
        'review_note' => '',
    );
    $all[$uid] = $rec;
    store_save('students.json', $all);
    return $rec;
}

/** 审核：$approve=true 通过 / false 驳回，$note 驳回原因 */
function student_review($uid, $approve, $note = '')
{
    $all = student_all();
    if (!isset($all[$uid])) {
        return null;
    }
    $all[$uid]['status'] = $approve ? 'approved' : 'rejected';
    $all[$uid]['reviewed_at'] = time();
    $all[$uid]['review_note'] = (string)$note;
    store_save('students.json', $all);
    return $all[$uid];
}

/** 本机 PHP 预览才允许完成模拟付款。 */
function local_demo_checkout($cfg)
{
    return $cfg['mode'] === 'demo' && PHP_SAPI === 'cli-server'
        && in_array($_SERVER['REMOTE_ADDR'] ?? '', array('127.0.0.1', '::1'), true)
        && preg_match('/^(?:127\.0\.0\.1|localhost|\[::1\])(?::[0-9]+)?$/iD', $_SERVER['HTTP_HOST'] ?? '');
}

/* ---------------- 订单 ---------------- */

function order_all()
{
    return store_load('orders.json', array());
}

function order_find($no)
{
    foreach (order_all() as $o) {
        if ($o['no'] === $no) {
            return $o;
        }
    }
    return null;
}

function order_update($no, $patch)
{
    $all = order_all();
    foreach ($all as $i => $o) {
        if ($o['no'] === $no) {
            $all[$i] = array_merge($o, $patch);
            store_save('orders.json', $all);
            return $all[$i];
        }
    }
    return null;
}

/**
 * 创建订单。$isStudent 为真且该 uid 已通过学生认证时按学生价计额。
 * 旧订单没有 is_student/price_kind 字段，读取端都做了 isset 兼容。
 */
function order_create($uid, $planKey, $isStudent = false, $demo = false)
{
    $plans = plans();
    if (!isset($plans[$planKey]) || $planKey === 'free') {
        return null;   // 脏数据防御：不认识的套餐直接拒绝
    }
    $isStudent = $isStudent && is_student($uid);
    $no = date('YmdHis') . mt_rand(100, 999);
    $order = array(
        'no' => $no,
        'uid' => $uid,
        'plan' => $planKey,
        'plan_name' => $plans[$planKey]['name'] . ($demo ? '（模拟）' : ''),
        'amount' => $demo ? 0.0 : plan_price($planKey, $isStudent),
        'demo' => $demo,
        'is_student' => $isStudent,
        'price_kind' => $isStudent ? 'student' : 'standard',
        'status' => 'pending',        // pending 待付款 / submitted 已提交待审 / paid 已开通 / expired 作废
        'created' => time(),
        'submitted_at' => null,
        'paid_at' => null,
        'note' => '',
    );
    $all = order_all();
    array_unshift($all, $order);
    store_save('orders.json', $all);
    return $order;
}

/** 开通会员（幂等：已开通过就顺延） */
function order_activate($order)
{
    $lock = @fopen(DATA_DIR . '/order-activation.lock', 'c');
    if (!$lock) {
        return null;
    }
    try {
        if (!flock($lock, LOCK_EX)) {
            return null;
        }
        $order = order_find($order['no']);
        if (!$order || (!empty($order['demo']) && $order['status'] === 'expired')) {
            return null;
        }
        if ($order['status'] === 'paid') {
            return current_member_of($order['uid']);
        }
        $plans = plans();
        if (!isset($plans[$order['plan']])) {
            return null;   // 脏数据防御
        }
        $member = current_member_of($order['uid']);
        $plan = $plans[$order['plan']];

        if ($plan['days'] === -1) {
            $member['vip_until'] = -1;
        } else {
            $base = is_vip($member) && $member['vip_until'] !== -1 ? $member['vip_until'] : time();
            $member['vip_until'] = $base + $plan['days'] * 86400;
        }
        $member['orders'] = (int)$member['orders'] + 1;
        save_member($member);

        order_update($order['no'], array('status' => 'paid', 'paid_at' => time()));
        return $member;
    } finally {
        fclose($lock);
    }
}

/** 按 uid 取会员记录（后台审核时用，不是当前访客） */
function current_member_of($uid)
{
    $all = store_load('members.json', array());
    if (!isset($all[$uid])) {
        $all[$uid] = array('uid' => $uid, 'vip_until' => null, 'created' => time(), 'orders' => 0);
        store_save('members.json', $all);
    }
    return $all[$uid];
}

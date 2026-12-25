<?php
/** 刻名 · 生成与保存名片 */
session_start();
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/store.php';
require_once __DIR__ . '/card_input.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$account = demo_account_current();
$editId = posted_card_text('edit_id');
$previousRevision = posted_card_text('revision');
$existing = $editId === '' ? null : card_find($editId);
if (!card_is_owned($existing)) {
    $existing = null;
}

$data = submitted_card_data();
$data['music'] = km_music($_POST['music'] ?? $existing['data']['music'] ?? '');
$design = card_design(posted_card_text('design'), $existing['design'] ?? 'classic');
$themeKey = posted_card_text('theme');
$removeAvatar = posted_card_text('remove_avatar') === '1';
$asJson = ($_SERVER['HTTP_X_KEMING_STUDIO'] ?? '') === '1';
if ($asJson) {
    header('Cache-Control: private, no-store');
    header('Content-Type: application/json; charset=UTF-8');
}
$reject = function ($message, $field = '') use ($data, $themeKey, $design, $existing, $removeAvatar, $asJson) {
    if ($asJson) {
        http_response_code(422);
        echo json_encode(array('ok'=>false, 'message'=>$message, 'field'=>$field), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $edit = $existing ? $existing['id'] : '';
    $_SESSION['card_form_feedback'] = array(
        'edit' => $edit,
        'data' => array_replace($data, array('student_no' => mb_substr($data['student_no'], 0, 16, 'UTF-8'))),
        'theme' => substr($themeKey, 0, 32),
        'design' => $design,
        'message' => $message,
        'remove_avatar' => $removeAvatar,
    );
    header('Location: index.php' . ($edit === '' ? '' : '?edit=' . rawurlencode($edit)), true, 303);
    exit;
};

if (empty($_SESSION['preview_token']) || !hash_equals($_SESSION['preview_token'], posted_card_text('preview_token'))) {
    $reject('登录状态已变化，请刷新工作台后重新提交。');
}
if ($editId !== '' && !$existing) {
    $reject('这张名片暂时无法编辑。');
}
if ($existing && $existing['revision'] !== $previousRevision) {
    $reject('名片已更新，请核对资料后再保存。');
}

// 验证码只使用一次。
$savedCaptcha = $_SESSION['captcha'] ?? '';
unset($_SESSION['captcha']);
if ($savedCaptcha === '' || strcasecmp(posted_card_text('captcha'), $savedCaptcha) !== 0) {
    $reject('验证码不正确，已为你换了一张。', 'captcha');
}

if ($data['name'] === '' || $data['student_no'] === '' || $data['major'] === '' || $data['class_name'] === '') {
    $reject('姓名、学号、专业、班级都要填。');
}
if (!preg_match('/^[A-Za-z0-9]{6,16}$/D', $data['student_no'])) {
    $reject('学号要 6–16 位字母或数字。', 'student_no');
}
if ($data['motto'] === '') {
    $data['motto'] = CARD_DEFAULT_MOTTO;
}

$vip = is_vip(current_member());
if (!$vip && today_used() >= free_quota()) {
    $reject('今天的 ' . free_quota() . ' 张免费用完了，开通会员可以不限张数。');
}
$allThemes = themes();
if (!isset($allThemes[$themeKey])) {
    $themeKey = 'teal';
}
if (!in_array($themeKey, available_theme_keys((bool) $account, $vip), true)) {
    $groups = theme_access_groups();
    $unlock = in_array($themeKey, $groups['vip'], true) ? '开通会员' : '登录';
    $reject('「' . $allThemes[$themeKey]['name'] . '」配色需要' . $unlock . '后使用。');
}

try {
    list($avatarTmp, $avatarBytes, $avatarFile) = submitted_avatar($existing, $removeAvatar);
} catch (DomainException $error) {
    $reject($error->getMessage());
}

$theme = $allThemes[$themeKey];
$card = render_card_front($data, $theme, $design, $vip, $avatarTmp);
$back = render_card_back($data, $theme, $design, $vip);
$assets = array('front' => card_png_bytes($card), 'back' => card_png_bytes($back));
imagedestroy($back);
if ($assets['front'] === null || $assets['back'] === null) {
    $reject('名片图片暂时无法生成，请重试。');
}
if ($avatarBytes !== null) {
    $assets['avatar'] = $avatarBytes;
}

/* 会员四套配色对比图。 */
if ($vip) {
    $order = array_slice(array_merge(array($themeKey), array_diff(array_keys($allThemes), array($themeKey))), 0, 4);
    $tileW = 440;
    $tileH = 264;
    $gap = 16;
    $pad = 16;
    $capH = 24;
    $gridW = $pad * 2 + $tileW * 2 + $gap;
    $gridH = $pad * 2 + ($tileH + $capH) * 2 + $gap;
    $grid = imagecreatetruecolor($gridW, $gridH);
    $gWhite = imagecolorallocate($grid, 255, 255, 255);
    $gLine  = imagecolorallocate($grid, 232, 238, 239);
    $gText  = imagecolorallocate($grid, 90, 118, 124);
    imagefill($grid, 0, 0, $gWhite);
    $font = get_font_path();
    $hasFont = font_loadable($font);

    foreach ($order as $i => $key) {
        $one = $i === 0 ? $card : render_card_front($data, $allThemes[$key], $design, true, $avatarTmp);
        $x = $pad + ($i % 2) * ($tileW + $gap);
        $y = $pad + intdiv($i, 2) * ($tileH + $capH + $gap);

        imagerectangle($grid, $x - 1, $y - 1, $x + $tileW, $y + $tileH, $gLine);
        imagecopyresampled($grid, $one, $x, $y, 0, 0, $tileW, $tileH, imagesx($one), imagesy($one));
        if ($i !== 0) {
            imagedestroy($one);
        }

        $cap = $allThemes[$key]['name'];
        if ($hasFont) {
            imagettftext($grid, 13, 0, $x + 2, $y + $tileH + 18, $gText, $font, $cap);
        } else {
            imagestring($grid, 3, $x + 2, $y + $tileH + 10, $cap, $gText);
        }
    }

    $gridBytes = card_png_bytes($grid);
    if ($gridBytes !== null) {
        $assets['grid'] = $gridBytes;
    }
    imagedestroy($grid);
}
imagedestroy($card);


if ($avatarFile) {
    fclose($avatarFile);
}
if (!$account && current_card_owner() === '') {
    $_SESSION['guest_card_owner'] = 'guest-' . bin2hex(random_bytes(16));
}
$id = $existing ? $existing['id'] : bin2hex(random_bytes(16));
$record = array(
    'id' => $id,
    'owner' => current_card_owner(),
    'data' => $data,
    'theme' => $themeKey,
    'design' => $design,
    'edition' => $vip ? 'vip' : ($account ? 'basic' : 'guest'),
);
try {
    card_save($record, $assets, $existing ? $previousRevision : '');
} catch (DomainException $error) {
    $reject($error->getMessage());
} catch (Exception $error) {
    $reject('名片暂时无法保存，请稍后重试。');
}

today_add();
$draftToken = posted_card_text('draft_token');
if (preg_match('/^[a-z0-9]{8,40}$/D', $draftToken)) {
    $_SESSION['card_draft_saved'][$id] = array(
        'key' => card_draft_key($existing ? $existing['id'] : ''),
        'token' => $draftToken,
    );
}
$notice = $existing ? 'edited' : 'created';
$url = 'card.php?id=' . rawurlencode($id) . '&notice=' . $notice;
if ($asJson) {
    echo json_encode(array('ok'=>true, 'url'=>$url), JSON_UNESCAPED_UNICODE);
    exit;
}
header('Location: ' . $url, true, 303);

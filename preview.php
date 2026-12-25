<?php
/** 仅返回预览图。生成、扣额度、保存及发布分别由其他入口处理。 */
session_start();
require_once __DIR__ . '/store.php';
require_once __DIR__ . '/card_input.php';

function preview_fail($status, $message)
{
    http_response_code($status);
    header('Content-Type: text/plain; charset=UTF-8');
    echo $message;
    exit;
}

header('Cache-Control: private, no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_SESSION['preview_token']) ||
    !hash_equals($_SESSION['preview_token'], posted_card_text('preview_token'))) {
    preview_fail(403, '预览已过期，请刷新页面。');
}

$recordId = posted_card_text('edit_id');
$existing = $recordId !== '' ? card_find($recordId) : null;
if ($recordId !== '' && (!card_is_owned($existing) || $existing['revision'] !== posted_card_text('revision'))) {
    preview_fail(409, '这张名片已更新，请重新打开。');
}
$vip = is_vip(current_member());
$available = available_theme_keys((bool) demo_account_current(), $vip);
session_write_close();

try {
    if (posted_card_text('mode') === 'publication') {
        if (!$existing) {
            preview_fail(404, '找不到这张名片。');
        }
        $requested = $_POST['hide_fields'] ?? array();
        $fields = card_public_hidden_fields(is_array($requested) ? $requested : array_keys(CARD_PUBLIC_FIELDS));
        card_render_public_images($existing, $fields, true);
        exit;
    }

    $themeKey = posted_card_text('theme');
    if (!in_array($themeKey, $available, true)) {
        preview_fail(403, '当前账号暂时无法使用这套配色。');
    }
    $theme = get_theme($themeKey);
    $design = card_design(posted_card_text('design'), 'hills');
    $data = submitted_card_data();
    $empty = implode('', $data) === '';
    foreach (array('name', 'major', 'class_name') as $key) {
        if ($data[$key] === '') {
            $data[$key] = $empty ? CARD_SAMPLE[$key] : array('name'=>'姓名', 'major'=>'专业', 'class_name'=>'班级')[$key];
        }
    }
    if ($empty) {
        $data = CARD_SAMPLE;
    } else {
        if (!preg_match('/^[a-z0-9]{1,16}$/iD', $data['student_no'])) {
            $data['student_no'] = '';
        }
        if ($data['motto'] === '') {
            $data['motto'] = CARD_DEFAULT_MOTTO;
        }
    }
    $data['music'] = km_music(posted_card_text('music'));
    list($avatar, $bytes, $temp) = submitted_avatar($existing, posted_card_text('remove_avatar') === '1');
    $front = render_card_front($data, $theme, $design, $vip, $avatar);
    $back = render_card_back($data, $theme, $design, $vip);
    send_card_preview($front, $back);
} catch (DomainException $exception) {
    preview_fail(422, $exception->getMessage());
} catch (Throwable $exception) {
    error_log($exception->getMessage());
    preview_fail(500, '预览暂时不可用，请重试。');
}

<?php
/** 预览与生成采用同一套表单规范和头像读取方式。 */
require_once __DIR__ . '/card_storage.php';

function posted_card_text($key)
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

function submitted_card_data()
{
    $data = array();
    foreach (array('name' => 12, 'major' => 20, 'class_name' => 16, 'motto' => 28) as $key => $limit) {
        $text = preg_replace('/[\x00-\x1f\x7f]+/u', ' ', posted_card_text($key));
        $data[$key] = mb_substr(trim((string) $text), 0, $limit, 'UTF-8');
    }
    $data['student_no'] = posted_card_text('student_no');
    return $data;
}

function submitted_avatar($existing, $remove)
{
    $file = $_FILES['avatar'] ?? null;
    if ($file && $file['error'] !== UPLOAD_ERR_NO_FILE) {
        if (in_array($file['error'], array(UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE), true) ||
            $file['size'] > 2 * 1024 * 1024) {
            throw new DomainException('头像超过 2 MB，请裁剪或选择更小的图片。');
        }
        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            throw new DomainException('头像上传失败，请重新选择。');
        }
        $path = $file['tmp_name'];
        $info = @getimagesize($path);
        if (!$info || !in_array($info[2], array(IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF), true)) {
            throw new DomainException('头像只支持 JPG、PNG 和 GIF。');
        }
        if ($info[0] * $info[1] > 16000000) {
            throw new DomainException('图片尺寸过大，请先裁剪头像。');
        }
        $bytes = @file_get_contents($path);
        if (!$bytes) {
            throw new DomainException('读不到这张图片，请重新选择。');
        }
        return array($path, $bytes, null);
    }
    if (!$existing || $remove || !in_array('avatar', $existing['assets'], true)) {
        return array('', null, null);
    }
    $bytes = card_read_asset($existing, 'avatar');
    $temp = $bytes === null ? null : card_avatar_temp_file($bytes);
    if (!$temp) {
        throw new DomainException('原头像暂时无法读取，请重新打开名片或上传新头像。');
    }
    return array(stream_get_meta_data($temp)['uri'], $bytes, $temp);
}

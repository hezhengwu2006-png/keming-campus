<?php
/** 每张名片保存一份记录和图片，图片通过 card_image.php 按权限读取。 */
require_once __DIR__ . '/demo_accounts.php';
require_once __DIR__ . '/designs.php';

const CARD_STORAGE_DIR = __DIR__ . '/data/cards';
const CARD_PUBLIC_FIELDS = array('student_no' => '学号', 'class_name' => '班级', 'barcode' => '条形码', 'avatar' => '头像');
const CARD_FILE_PREFIX = "<?php http_response_code(404); exit; __halt_compiler();\n";

function card_valid_id($id)
{
    return is_string($id) && preg_match('/^[0-9a-f]{32}$/D', $id) === 1;
}

function current_card_owner()
{
    $account = demo_account_current();
    return $account ? $account['uid'] : ($_SESSION['guest_card_owner'] ?? '');
}

function card_read_data($path)
{
    $handle = @fopen($path, 'rb');
    if (!$handle) {
        return null;
    }
    try {
        if (fread($handle, strlen(CARD_FILE_PREFIX)) !== CARD_FILE_PREFIX) {
            return null;
        }
        $data = stream_get_contents($handle);
        return $data === false ? null : $data;
    } finally {
        fclose($handle);
    }
}

function card_write_data($path, $data)
{
    $temporary = $path . '.' . bin2hex(random_bytes(6)) . '.php';
    $bytes = CARD_FILE_PREFIX . $data;
    try {
        return @file_put_contents($temporary, $bytes) === strlen($bytes) && @rename($temporary, $path);
    } finally {
        if (is_file($temporary)) {
            @unlink($temporary);
        }
    }
}

function card_find($id)
{
    if (!card_valid_id($id)) {
        return null;
    }
    $data = card_read_data(CARD_STORAGE_DIR . '/' . $id . '/record.php');
    $card = $data === null ? null : json_decode($data, true);
    return is_array($card) && ($card['id'] ?? '') === $id ? $card : null;
}

function card_is_owned($card)
{
    return $card !== null && $card['owner'] === current_card_owner();
}

function card_list($owner = null)
{
    $cards = array();
    foreach (glob(CARD_STORAGE_DIR . '/*/record.php') ?: array() as $path) {
        $card = card_find(basename(dirname($path)));
        if ($card && ($owner === null ? $card['published_at'] !== null : $card['owner'] === $owner)) {
            $cards[] = $card;
        }
    }
    return $cards;
}

function card_draft_key($editId)
{
    $account = demo_account_current();
    $scope = $account ? hash('sha256', $account['uid']) : 'guest';
    return 'keming:card:draft:' . $scope . ':' . ($editId === '' ? 'new' : $editId);
}

function card_image_url($id, $side, $download = false)
{
    $url = 'card_image.php?id=' . rawurlencode($id) . '&side=' . rawurlencode($side);
    return $download ? $url . '&download=1' : $url;
}

function card_asset_path($card, $side, $public = false)
{
    $version = $public ? 'public_' . $card['public_revision'] : $card['revision'];
    return CARD_STORAGE_DIR . '/' . $card['id'] . '/' . $version . '_' . $side . '.php';
}

function card_read_asset($card, $side)
{
    return in_array($side, $card['assets'], true) ? card_read_data(card_asset_path($card, $side)) : null;
}

function card_with_lock($id, $operation, $work)
{
    $handle = @fopen(CARD_STORAGE_DIR . '/' . $id . '/.lock', 'c');
    if (!$handle) {
        throw new RuntimeException('Unable to open card lock');
    }
    try {
        if (!flock($handle, $operation)) {
            throw new RuntimeException('Unable to lock card');
        }
        return $work();
    } finally {
        fclose($handle);
    }
}

function card_write_record($card)
{
    $data = json_encode($card, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    if (!card_write_data(CARD_STORAGE_DIR . '/' . $card['id'] . '/record.php', $data)) {
        throw new RuntimeException('Unable to write card record');
    }
}

function card_avatar_temp_file($bytes)
{
    $file = tmpfile();
    if ($file && fwrite($file, $bytes) === strlen($bytes) && fflush($file)) {
        return $file;
    }
    if ($file) {
        fclose($file);
    }
    return null;
}

function card_write_snapshot($card, $assets, $public = false)
{
    $saved = array();
    try {
        foreach ($assets as $side => $data) {
            $path = card_asset_path($card, $side, $public);
            if ($data === null || !card_write_data($path, $data)) {
                throw new RuntimeException('Unable to write card image');
            }
            $saved[] = $path;
        }
        card_write_record($card);
    } catch (Exception $error) {
        foreach ($saved as $path) {
            @unlink($path);
        }
        throw $error;
    }
}

function card_remove_public_images($card)
{
    if (!empty($card['public_revision'])) {
        foreach (array('front', 'back') as $side) {
            @unlink(card_asset_path($card, $side, true));
        }
    }
}

/** 先存全套新图片，再一次替换记录。修改后的名片须重新发布。 */
function card_save($card, $assets, $previousRevision)
{
    $id = $card['id'];
    $directory = CARD_STORAGE_DIR . '/' . $id;
    if ($previousRevision === '' && !@mkdir($directory, 0755, true)) {
        throw new RuntimeException('Unable to create card directory');
    }

    card_with_lock($id, LOCK_EX, function () use ($card, $assets, $previousRevision) {
        $current = card_find($card['id']);
        if ($previousRevision !== '' &&
            (!$current || $current['owner'] !== $card['owner'] || $current['revision'] !== $previousRevision)) {
            throw new DomainException('名片已更新，请重新打开后再保存。');
        }

        $card['revision'] = bin2hex(random_bytes(8));
        $card['assets'] = array_keys($assets);
        $card['created_at'] = $current ? $current['created_at'] : time();
        $card['updated_at'] = time();
        $card['published_at'] = null;
        $card['public_revision'] = null;
        $card['public_hidden'] = $current['public_hidden'] ?? array_keys(CARD_PUBLIC_FIELDS);
        if (isset($assets['avatar']) && !in_array('avatar',$card['public_hidden'],true) &&
            (empty($current['design']) || !in_array('avatar',$current['assets'] ?? array(),true))) {
            $card['public_hidden'][] = 'avatar';
        }

        card_write_snapshot($card, $assets);

        if ($current) {
            card_remove_public_images($current);
            foreach ($current['assets'] as $side) {
                @unlink(card_asset_path($current, $side));
            }
        }
    });
}

function card_public_hidden_fields($requested)
{
    $hidden = array();
    foreach (array_keys(CARD_PUBLIC_FIELDS) as $field) {
        if (in_array($field, $requested, true) ||
            ($field === 'barcode' && in_array('student_no', $hidden, true))) {
            $hidden[] = $field;
        }
    }
    return $hidden;
}

function card_render_public_images($card, $hidden, $preview = false)
{
    $data = $card['data'];
    foreach (array('student_no', 'class_name') as $field) {
        if (in_array($field, $hidden, true)) {
            $data[$field] = '';
        }
    }
    $showBarcode = !in_array('barcode', $hidden, true);
    $theme = get_theme($card['theme']);
    $avatar = null;
    if (!in_array('avatar', $hidden, true) && in_array('avatar', $card['assets'], true)) {
        $bytes = card_read_asset($card, 'avatar');
        $avatar = $bytes === null ? null : card_avatar_temp_file($bytes);
        if (!$avatar) {
            throw new RuntimeException('Unable to prepare card avatar');
        }
    }
    try {
        $path = $avatar ? stream_get_meta_data($avatar)['uri'] : '';
        $vip = $card['edition'] === 'vip';
        $design = card_design($card['design'] ?? null);
        $front = render_card_front($data, $theme, $design, $vip, $path);
        $back = render_card_back($data, $theme, $design, $vip, $showBarcode);
        if ($preview) {
            send_card_preview($front, $back);
            return;
        }
        $images = array('front' => card_png_bytes($front), 'back' => card_png_bytes($back));
        imagedestroy($front);
        imagedestroy($back);
        return $images;
    } finally {
        if ($avatar) {
            fclose($avatar);
        }
    }
}

function card_set_publication($card, $publish, $hidden)
{
    card_with_lock($card['id'], LOCK_EX, function () use ($card, $publish, $hidden) {
        $current = card_find($card['id']);
        if (!card_is_owned($current) || $current['revision'] !== $card['revision']) {
            throw new DomainException('名片已更新，请确认当前内容后再操作。');
        }

        $previous = $current;
        if ($publish) {
            if (!empty($current['public_revision']) && $current['published_at'] !== null && $current['public_hidden'] === $hidden) {
                return;
            }
            $current['public_hidden'] = $hidden;
            $current['public_revision'] = bin2hex(random_bytes(8));
            $current['published_at'] = $current['published_at'] ?? time();
            card_write_snapshot($current, card_render_public_images($current, $hidden), true);
        } elseif ($current['published_at'] !== null) {
            $current['published_at'] = null;
            $current['public_revision'] = null;
            card_write_record($current);
        }
        card_remove_public_images($previous);
    });
}

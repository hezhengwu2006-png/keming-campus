<?php
/** 动图从已保存的成品读取。公开动图必须使用当前发布的两张展示图。 */
session_start();
require_once __DIR__ . '/card_storage.php';
require_once __DIR__ . '/motion_gif.php';
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
$id = $_GET['id'] ?? '';
$public = ($_GET['scope'] ?? '') === 'public';
$card = card_find($id);
if (!card_is_owned($card)) {
    http_response_code(404);
    exit;
}
session_write_close();
try {
    $sides = card_with_lock($id, LOCK_SH, function () use ($id, $public, $card) {
        $saved = card_find($id);
        if (!card_is_owned($saved) || $saved['revision'] !== $card['revision'] ||
            ($public && ($saved['published_at'] === null || empty($saved['public_revision'])))) {
            throw new DomainException('Card is not available');
        }
        $parts = array();
        foreach (array('front','back') as $side) {
            $png = card_read_data(card_asset_path($saved, $side, $public));
            if (!$png) {
                throw new DomainException('Missing face');
            }
            $parts[] = $png;
        }
        return $parts;
    });
    $bytes = motion_gif($sides[0], $sides[1]);
    $filename = rawurlencode($public ? '名片-公开版.gif' : '名片-双面.gif');
    header('Content-Type: image/gif');
    header('Content-Length: ' . strlen($bytes));
    header('Content-Disposition: attachment; filename="card.gif"; filename*=UTF-8' . "''" . $filename);
    echo $bytes;
} catch (DomainException $e) {
    http_response_code(404);
} catch (Throwable $e) {
    error_log($e->getMessage());
    http_response_code(503);
}

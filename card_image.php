<?php
/** 提供保存的名片图片和下载。 */
session_start();
require_once __DIR__ . '/card_storage.php';
require_once __DIR__ . '/lib.php';

$id = $_GET['id'] ?? '';
$side = $_GET['side'] ?? '';
$parts = array('front' => '正面', 'back' => '背面', 'spread' => '正反面合图',
               'grid' => '配色对比图', 'barcode' => '学号条形码',
               'public_front' => '展示版正面', 'public_back' => '展示版背面');
$owner = current_card_owner();
session_write_close();

header('Cache-Control: private, no-store');
if (!is_string($side) || !isset($parts[$side]) || !card_find($id)) {
    http_response_code(404);
    exit;
}

try {
    $source = card_with_lock($id, LOCK_SH, function () use ($id, $side, $owner) {
        $card = card_find($id);
        if (!$card) {
            return null;
        }
        $published = $card['published_at'] !== null;
        $legacy = $published && !array_key_exists('public_revision', $card);
        if ($side === 'public_front' || $side === 'public_back') {
            if (!$published) {
                return null;
            }
            $face = substr($side, strlen('public_'));
            if ($legacy) {
                return card_read_asset($card, $face);
            }
            return $card['public_revision'] === null ? null : card_read_data(card_asset_path($card, $face, true));
        }
        if ($card['owner'] !== $owner && !($legacy && ($side === 'front' || $side === 'back'))) {
            return null;
        }

        if ($side === 'spread') {
            return array(card_read_asset($card, 'front'), card_read_asset($card, 'back'));
        }
        if ($side === 'barcode') {
            return $card['data']['student_no'];
        }
        return card_read_asset($card, $side);
    });
} catch (RuntimeException $error) {
    http_response_code(503);
    exit;
}

if ($source === null) {
    http_response_code(404);
    exit;
}

$image = null;
if ($side === 'spread') {
    $image = draw_card_spread($source[0], $source[1]);
} elseif ($side === 'barcode') {
    $image = barcode_png($source, 84, 2);
}
if ($side === 'spread' && !$image) {
    http_response_code(404);
    exit;
}

header('Content-Type: image/png');
header('X-Content-Type-Options: nosniff');
if (($_GET['download'] ?? '') === '1') {
    $name = rawurlencode('名片' . $parts[$side] . '.png');
    header('Content-Disposition: attachment; filename="card-' . $side . '.png"; filename*=UTF-8' . "''" . $name);
}
if ($image) {
    imagepng($image);
    imagedestroy($image);
} else {
    echo $source;
}


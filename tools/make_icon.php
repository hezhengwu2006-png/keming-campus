<?php
/**
 * 刻名 · 应用图标生成器（纯 GD，一次性的小工具）
 *
 * 用法：php tools/make_icon.php
 * 产出：assets/icon.png（512×512），和 assets/icon.svg 是同一套设计。
 * 设计语言和名片一致：深色墨青渐变底 + 玻璃名片面板 + 圆形头像 +
 * 朱红印章。图标也是 GD 现画的，算是给 GD 实训加个小彩蛋。
 */

require_once __DIR__ . '/../lib.php';

$S = 512;
$img = imagecreatetruecolor($S, $S);

// 1. 深色墨青渐变底（和名片背景同思路：上深下略亮）
v_gradient($img, 0, 0, $S, $S, array(18, 56, 64), array(7, 18, 21));

// 2. 右上双圆环（名片右上大圆环的缩影）
$ring1 = imagecolorallocatealpha($img, 255, 255, 255, 115);
$ring2 = imagecolorallocatealpha($img, 255, 255, 255, 121);
imagesetthickness($img, 2);
imageellipse($img, 408, 104, 300, 300, $ring1);
imageellipse($img, 408, 104, 352, 352, $ring2);
imagesetthickness($img, 1);

// 3. 玻璃名片面板（圆角填充 + 描边）
round_fill($img, 130, 168, 382, 332, 20, imagecolorallocatealpha($img, 255, 255, 255, 140));
round_stroke($img, 130, 168, 382, 332, 20, imagecolorallocatealpha($img, 255, 255, 255, 100));

// 4. 圆形头像 + 双环（暖橙，名片头像位）
$acc = imagecolorallocate($img, 232, 138, 74);
imagefilledellipse($img, 186, 226, 52, 52, $acc);
imagesetthickness($img, 2);
imageellipse($img, 186, 226, 66, 66, $acc);
imagesetthickness($img, 1);
$hair = imagecolorallocatealpha($img, 255, 255, 255, 104);
imageellipse($img, 186, 226, 84, 84, $hair);

// 5. 姓名条 / 专业条 / 寄语条（用圆角矩形模拟文字排版）
round_fill($img, 228, 208, 346, 224, 8, imagecolorallocatealpha($img, 255, 255, 255, 20));
round_fill($img, 228, 234, 314, 244, 5, imagecolorallocatealpha($img, 255, 255, 255, 60));
round_fill($img, 156, 272, 328, 280, 4, imagecolorallocatealpha($img, 255, 255, 255, 80));

// 6. 朱红印章（名片右下角印章的缩影，压在名片角上）
round_fill($img, 326, 286, 382, 342, 10, imagecolorallocatealpha($img, 154, 42, 36, 90));
imagesetthickness($img, 2);
round_stroke($img, 326, 286, 382, 342, 10, imagecolorallocatealpha($img, 255, 236, 230, 60));
imagesetthickness($img, 1);
round_stroke($img, 333, 293, 375, 335, 6, imagecolorallocatealpha($img, 255, 236, 230, 86));

// 7. 出图
$out = __DIR__ . '/../assets/icon.png';
if (@imagepng($img, $out) !== true) {
    fwrite(STDERR, "icon.png 保存失败，检查 assets 目录权限\n");
    exit(1);
}
imagedestroy($img);
echo "OK -> assets/icon.png ({$S}x{$S})\n";

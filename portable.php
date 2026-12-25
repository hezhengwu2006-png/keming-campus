<?php
/** 下载时只取白名单内的播放器、样式和可分享数据。不会复制账号、页面表单、认证令牌等内容。 */
function portable_assets($kind)
{
    if (!in_array($kind,array('pocket','sky'),true)) return;
    $base=__DIR__.'/assets/';
    ?>
    <style id="portableStyle"><?php readfile($base.$kind.'.css'); ?></style>
    <script id="portableEngine"><?php readfile($base.'melody.js'); ?></script>
    <script id="portableApp"><?php readfile($base.$kind.'.js'); ?></script>
    <script src="assets/portable.js"></script>
    <?php
}

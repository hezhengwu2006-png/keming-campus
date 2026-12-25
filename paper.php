<?php
/** 网页和离线听谱器共用，不含用户资料。 */
function km_reader_ui($mode='paper')
{
    $personal=$mode==='album'||$mode==='travel';
    $standalone=$mode==='paper'||$mode==='travel';
    $accept=$personal?'加入名单':'带入乐谱';
    $sample=$standalone?'data:image/jpeg;base64,'.base64_encode(file_get_contents(__DIR__.'/assets/sample-echo-back.jpg')):'assets/sample-echo-back.jpg';
    ?>
    <section class="paper-core" id="kmPaper" aria-labelledby="paperTitle" data-mode="<?php echo $mode; ?>">
      <div class="paper-header">
        <h2 id="paperTitle">纸卡听谱</h2>
        <?php if (!$standalone): ?><button type="button" data-dismiss>关闭</button><?php endif; ?>
      </div>
      <p class="paper-description">选一张「音潮」名片背面、手绘乐票或乐票短片，保留点阵四角的青色圆环。</p>
      <div class="paper-pad">
        <img id="paperSample" src="<?php echo $sample; ?>" alt="音潮样片背面，左下角是乐谱" width="900" height="540">
        <canvas id="paperView" hidden aria-label="识别的名片和光点"></canvas>
      </div>
      <div class="paper-upload">
        <button type="button" id="paperLoad">选择图片或短片</button>
        <input type="file" id="paperPhoto" accept="image/jpeg,image/png,image/webp,image/bmp,image/gif,video/mp4,video/webm,.mp4,.webm" hidden>
        <button type="button" id="paperTry">试读样片</button>
      </div>
      <div class="paper-response" id="paperResponse" role="status">本机识别，不上传。图片限 16 MB，MP4 或 WebM 短片限 32 MB。</div>
      <div class="paper-result" id="paperResult" hidden>
        <div class="paper-tone">
          <div class="paper-pitch"><b id="readDigits"></b><span id="readSetting"></span></div>
          <button type="button" id="paperSound">播放旋律</button>
        </div>
        <?php if ($personal): ?>
          <label class="paper-nickname">给这颗星取个名字<input type="text" id="paperName" maxlength="12" autocomplete="off" placeholder="请输入姓名或昵称"></label>
        <?php endif; ?>
        <div class="paper-footer">
          <button type="button" id="paperSave">下载 WAV</button>
          <?php if (!$standalone||$personal): ?><button type="button" id="paperAccept"><?php echo $accept; ?></button><?php endif; ?>
        </div>
      </div>
    </section>
    <?php
}
function km_reader_dialog($mode)
{
    ?>
    <dialog class="paper-dialog" id="paperDialog" aria-labelledby="paperTitle"><?php km_reader_ui($mode); ?></dialog>
    <script src="assets/reader.js" defer></script>
    <script src="assets/paper.js" defer></script>
    <?php
}

function km_reader_file()
{
    ob_start();
    ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta http-equiv="Content-Security-Policy" content="default-src 'none'; style-src 'unsafe-inline'; script-src 'unsafe-inline'; img-src data: blob:; media-src blob:; form-action 'none'; base-uri 'none';">
<title>纸卡听谱</title>
<style><?php readfile(__DIR__.'/assets/paper.css'); ?></style>
</head>
<body class="paper-file">
<main><?php km_reader_ui('paper'); ?></main>
<noscript>请使用启用了 JavaScript 的浏览器打开。</noscript>
<script>
<?php foreach (array('melody','reader','paper') as $script) { readfile(__DIR__.'/assets/'.$script.'.js'); echo "\n"; } ?>
</script>
</body>
</html>
    <?php
    return ob_get_clean();
}
if (PHP_SAPI!=='cli' && basename($_SERVER['SCRIPT_NAME']??'') === 'paper.php') {
    if (isset($_GET['download'])) {
        header("Content-Disposition: attachment; filename=\"Paper-Music.html\"; filename*=UTF-8''".rawurlencode('纸卡听谱.html'));
    }
    header('Content-Type: text/html; charset=UTF-8');
    echo km_reader_file();
    exit;
}

<?php
/** 刻名首页。网页版和本地直接打开的 HTML 共享排版，入口按运行环境选择。 */
$offline = PHP_SAPI === 'cli' && defined('KM_BUILD_HOME');
if (!$offline) {
    session_start();
    header('Cache-Control: private, no-store');
}
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/samples.php';
require_once __DIR__ . '/store.php';
require_once __DIR__ . '/designs.php';
$brandName = $offline ? '刻名' : brand();
$account = $offline ? null : demo_account_current();
$host = PHP_SAPI === 'cli-server'
    && ($_SERVER['REMOTE_ADDR'] ?? '') === '127.0.0.1'
    && ($_SERVER['HTTP_HOST'] ?? '') === '127.0.0.1:' . ($_SERVER['SERVER_PORT'] ?? '');
$stage = $host && getenv('KEMING_INSTANCE_ID') === substr(hash('sha256', __DIR__), 0, 16);
$maker = $offline ? 'offline/index.html#p=make' : 'index.php';
$gallery = $offline ? 'offline/index.html#p=gallery' : 'gallery.php';
$concert = $offline ? 'offline/experience.html#concert' : 'concert.php';
$cards = $offline ? 'offline/index.html#p=cards' : 'my_cards.php';
$ticket = $offline ? 'offline/experience.html#ticket' : 'concert.php#ticket';
$paper = $offline ? 'offline/experience.html#read' : 'paper.php';
$designLink = static function ($design) use ($offline) {
    return ($offline ? 'offline/index.html#p=make&template=' : 'index.php?design=') . $design;
};
$galleryName = $offline ? '模板画廊' : '作品画廊';
$myLink = $offline ? $cards : 'account.php';
$myLabel = $offline ? '我的名片' : ($account ? '我的账号' : '登录 / 注册');
$navigation = array(
    '#home' => '首页', $maker => '制作名片', $gallery => $galleryName,
    $concert => '班级星图', '#campus' => '校园工具', '#collection' => '名片样式'
);
$features = array(
    'hand' => array('制作双面名片', $maker, '填写姓名和寄语，预览名片正反面'),
    'record' => array('纸卡听谱', $paper, '从名片背面读出旋律'),
    'train' => array('手绘乐票', $ticket, '用指尖为八颗星谱曲'),
    'class' => array('班级星图', $concert, '点亮一颗星，听一位同学的名字'),
);
if ($host || $offline) {
    $features['batch'] = array($offline ? '全班制卡预览' : '全班制卡',
        $offline ? 'docs/六项功能预览.html#batch' : 'batch.php',
        $offline ? '查看名册导入和打印效果' : '导入名册，排版打印全班名片');
    $features['layers'] = array($offline ? '实验室预览' : '名片实验室',
        $offline ? 'docs/六项功能预览.html#lab' : 'lab.php',
        $offline ? '查看图层拆解效果' : '逐层查看名片的绘制过程');
} else {
    $features['batch'] = array('交换名片', 'exchange.php', '选择分享给同学的信息');
    $features['layers'] = array('作品画廊', $gallery, '浏览作品与精选样片');
}
$slides = array(
    'echo' => array('音潮', '你的名字', '自带旋律', '输入姓名，做一张会唱歌的校园名片。', '制作名片',
        $designLink('sound'), '黑胶唱片与彩色声波构成的音潮名片'),
    'lake' => array('云山', '方寸之间', '自有山海', '把名字和一句寄语，写进云山深处。', '制作云山名片',
        $designLink('hills'), '印有落日和青山的云山名片悬于湖面'),
    'class' => array('班级星图', '全班同学', '共一片星空', '每个名字亮起一颗星，连成全班的合奏。', '点亮班级星图',
        $concert, '同学们在校园天台上仰望连成星座的光点')
);
$footer = array(
    '我的名片' => array('制作名片'=>$maker, '已存名片'=>$cards, $galleryName=>$gallery, '名片样式'=>'#collection'),
    '音乐与星图' => array('听听名字'=>'#listen', '手绘乐票'=>$ticket, '纸卡听谱'=>$paper, '班级星图'=>$concert),
    '校园工具' => array(),
);
if ($stage) $footer['校园工具']['现场扫码'] = 'stage.php';
foreach (array('batch','layers') as $slot) $footer['校园工具'][$features[$slot][0]] = $features[$slot][1];
if (!$offline) {
    if ($host) $footer['校园工具']['交换名片'] = 'exchange.php';
    $footer['账号服务'] = array($myLabel=>$myLink, '学生专享'=>'student.php', '会员中心'=>'vip.php');
} else {
    $footer['校园工具']['全息名片'] = '全息名片-离线版.html';
    $footer['演示指南'] = array('决赛上手'=>'00-决赛上手.html', '六项功能预览'=>'docs/六项功能预览.html', '随身体验馆'=>'随身体验馆.html');
}
$searchWords = array(
    '制作名片'=>'工作台 设计 姓名 新建 制卡', '已存名片'=>'我的名片 编辑 修改 下载 我的作品',
    $galleryName=>'画廊 作品 展示 示例 收藏', '名片样式'=>'精选 模板 样片 双面 翻面 配色',
    '听听名字'=>'试听 姓名 旋律 音乐', '手绘乐票'=>'手绘 旋律 短片 列车 乐谱', '纸卡听谱'=>'识别 图片 乐谱 音乐 扫描',
    '班级星图'=>'合奏 随机点名 上课 星星', '现场扫码'=>'二维码 现场互动 手机 局域网 投影',
    '全班制卡'=>'班级 名册 导入 批量 打印 表格', '全班制卡预览'=>'班级 名册 导入 批量 打印 表格',
    '名片实验室'=>'解剖 图层 GD', '实验室预览'=>'解剖 图层 GD',
    '会员中心'=>'订单 会员 权益', '学生专享'=>'学生 认证 优惠', '登录 / 注册'=>'账号 账户', '我的账号'=>'账户 登录'
);
$showcase = array('echo','lake','saturn','sky','porcelain');
$tones = themes();
$unlocked = $offline ? array_keys($tones) : available_theme_keys((bool)$account, $account && is_vip(current_member()));
function home_wordmark($name) {
    ?><a class="wordmark" href="#home" rel="home" aria-label="<?php echo e($name); ?>首页"><?php echo e($name); ?></a><?php
}
function home_step($key, $label, $icon) {
    ?><button type="button" class="<?php echo $key; ?>" aria-label="<?php echo e($label); ?>"><?php echo ui_icon($icon,22); ?></button><?php
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#710809">
<title><?php echo e($brandName); ?> · 校园音乐名片<?php echo $offline ? '（离线版）' : ''; ?></title>
<meta name="description" content="制作自己的双面校园名片，听听姓名的八拍旋律，和同学一起点亮班级星图。">
<link rel="icon" type="image/png" href="<?php echo e(SITE_ICON); ?>">
<link rel="apple-touch-icon" href="<?php echo e(SITE_ICON); ?>">
<link rel="preload" as="image" href="assets/home-echo.webp">
<link rel="stylesheet" href="assets/home-font.css">
<link rel="stylesheet" href="assets/home.css">
<script src="assets/melody.js" defer></script>
<script src="assets/reader.js" defer></script>
<script src="assets/ticket_art.js" defer></script>
<script src="assets/home.js" defer></script>
</head>
<body id="home"<?php if ($offline) echo ' data-offline'; ?>>
<a href="#campus" class="skip">跳至校园工具</a>
<header id="mast">
  <div class="mast-inner">
    <?php home_wordmark($brandName); ?>
    <nav class="menu" id="mainNav" aria-label="主导航">
      <?php foreach ($navigation as $url=>$title): ?>
      <a href="<?php echo e($url); ?>"<?php if ($url==='#home') echo ' aria-current="location"'; ?>><?php echo e($title); ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="mast-actions">
      <a class="account" href="<?php echo e($myLink); ?>"><?php echo ui_icon($offline ? 'id-card' : 'user',19); ?><span><?php echo e($myLabel); ?></span></a>
      <button type="button" id="openSearch" aria-label="站内搜索" aria-controls="searchBox" aria-haspopup="dialog"><?php echo ui_icon('search',21); ?></button>
      <button type="button" id="navToggle" aria-label="展开导航" aria-controls="mainNav" aria-expanded="false"><?php echo ui_icon('menu',24),ui_icon('close',24); ?></button>
    </div>
  </div>
</header>
<main>
  <h1 class="sr"><?php echo e($brandName); ?>校园音乐名片</h1>
  <section id="homeShow" class="ts-library" aria-label="特色体验" aria-roledescription="轮播" tabindex="-1">
    <?php $first=true; foreach ($slides as $id=>[$label,$upper,$lower,$lead,$cta,$url,$alt]): ?>
    <article class="slide slide-<?php echo $id; if ($first) echo ' is-active'; ?>" aria-label="<?php echo e($label); ?>"<?php if (!$first) echo ' inert aria-hidden="true"'; ?>>
      <div class="work"><img src="assets/home-<?php echo $id; ?>.webp" alt="<?php echo e($alt); ?>" width="1774" height="887" draggable="false" fetchpriority="<?php echo $first ? 'high' : 'low'; ?>"></div>
      <div class="copy">
        <h2 class="title"><span><?php echo e($upper); ?></span><span><?php echo e($lower); ?></span></h2>
        <p class="context"><?php echo e($lead); ?></p>
        <div class="actions">
          <a class="ts-button" href="<?php echo e($url); ?>"><?php echo e($cta); echo ui_icon('arrow',20); ?></a>
          <?php if ($id === 'echo'): ?>
            <a class="secondary" href="#listen" aria-haspopup="dialog"><i><?php echo ui_icon('play',15); ?></i>听听名字</a>
          <?php else: ?>
            <a class="secondary" href="<?php echo $id === 'lake' ? '#collection' : e($ticket); ?>"><?php echo $id === 'lake' ? '更多样式' : '手绘乐票'; echo ui_icon('next',15); ?></a>
          <?php endif; ?>
        </div>
      </div>
    </article>
    <?php $first=false; endforeach; ?>
    <div class="show-controls" role="group" aria-label="切换主题">
      <?php foreach ($slides as $id=>$info): ?>
        <button type="button" class="show-dot" aria-label="显示<?php echo e($info[0]); ?>" aria-pressed="<?php echo $id==='echo' ? 'true' : 'false'; ?>"></button>
      <?php endforeach; ?>
      <button type="button" id="cycle" aria-label="暂停轮播"><?php echo ui_icon('pause',14),ui_icon('play',14); ?></button>
    </div>
    <div class="show-step"><?php home_step('prev','上一张主题','prev'); home_step('next','下一张主题','next'); ?></div>
    <a class="down" href="#campus" aria-label="向下浏览校园工具"><?php echo ui_icon('next',23); ?></a>
  </section>

  <div id="campus" class="campaigns" role="group" aria-label="校园工具" tabindex="-1">
    <?php foreach ($features as $id=>[$title,$url,$hint]): ?>
    <section class="feature feature-<?php echo $id; ?>" aria-labelledby="feature-<?php echo $id; ?>">
      <a href="<?php echo e($url); ?>">
        <?php if ($id==='train'): ?>
          <div class="art track-art"><canvas id="train" width="1500" height="900" aria-hidden="true"></canvas></div>
        <?php elseif ($id==='layers'): ?>
          <div class="art stack" aria-hidden="true"><div><i></i><i></i><img src="assets/sample-sky-front.jpg" loading="lazy" alt="" width="900" height="540"></div></div>
        <?php else: ?>
          <img class="art" src="assets/home-<?php echo $id; ?>.webp" loading="lazy" alt="">
        <?php endif; ?>
        <div class="caption"><h2 id="feature-<?php echo $id; ?>"><?php echo e($title); ?></h2><p><?php echo e($hint); ?></p></div>
      </a>
    </section>
    <?php endforeach; ?>
  </div>

  <section id="collection" aria-labelledby="styleTitle" tabindex="-1">
    <div class="shelf-head">
      <h2 id="styleTitle">名片样式</h2>
      <a href="<?php echo e($gallery); ?>"><?php echo e($galleryName); echo ui_icon('arrow',18); ?></a>
    </div>
    <div class="shelf">
      <ul id="sampleList" aria-label="双面样片">
      <?php foreach ($showcase as $key):
          [$design, $tone, $pro, $person] = SHOWCASE_CARDS[$key];
          $name = CARD_DESIGNS[$design];
          $caption = $name . ' · ' . $tones[$tone]['name'];
          $canMatch = in_array($tone, $unlocked, true);
          $color = $canMatch ? $tone : 'teal';
          $apply = $designLink($design) . '&theme=' . $color;
          $use = $canMatch ? '使用此样式' : '用墨青配色制作'; ?>
        <li data-style="<?php echo e($name); ?>">
          <button type="button" class="sample" aria-label="翻转<?php echo e($caption); ?>样片" aria-pressed="false">
            <span>
              <?php foreach (array('front'=>'正面','back'=>'背面') as $face=>$side): ?>
                <img src="assets/sample-<?php echo $key; ?>-<?php echo $face; ?>.jpg" alt="<?php echo e($person.$name.'名片'.$side); ?>" loading="lazy" width="900" height="540">
              <?php endforeach; ?>
            </span>
          </button>
          <div class="sample-label">
            <h3><?php echo e($caption); ?></h3>
            <button type="button" class="switch-side" aria-label="查看<?php echo e($name); ?>背面"><?php echo ui_icon('flip',16); ?><span>背面</span></button>
          </div>
          <a class="adopt" href="<?php echo e($apply); ?>" aria-label="<?php echo e($name . '，' . $use); ?>"><?php echo $use; echo ui_icon('arrow',16); ?></a>
        </li>
      <?php endforeach; ?>
      </ul>
      <div class="shelf-step"><?php home_step('prev','上一款样式','prev');home_step('next','下一款样式','next'); ?></div>
    </div>
    <div class="style-dots" role="group" aria-label="选择样片位置"></div>
  </section>
</main>
<aside class="fixed-tools" aria-label="快捷工具">
  <?php if ($stage): ?><a class="quick" href="stage.php" target="_blank" rel="noopener"><?php echo ui_icon('qr',21); ?><span>现场扫码</span></a>
  <?php elseif ($offline): ?><a class="quick" href="全息名片-离线版.html"><?php echo ui_icon('layers',21); ?><span>全息名片</span></a>
  <?php else: ?><a class="quick" href="<?php echo e($maker); ?>"><?php echo ui_icon('id-card',21); ?><span>制作名片</span></a><?php endif; ?>
  <a id="goUp" href="#home" aria-label="返回顶部"><?php echo ui_icon('arrow',22); ?></a>
</aside>
<footer class="site-end">
  <div class="end-inner">
    <?php home_wordmark($brandName); ?>
    <nav aria-label="页脚导航">
      <?php foreach ($footer as $title=>$links): ?>
      <div class="end-group">
        <h2><?php echo e($title); ?></h2>
        <?php foreach ($links as $label=>$url): ?>
          <a href="<?php echo e($url); ?>"><?php echo e($label); ?></a>
        <?php endforeach; ?>
      </div>
      <?php endforeach; ?>
    </nav>
    <div class="legal"><span>© <?php echo ($offline ? '2026' : date('Y')).' '.e($brandName); ?></span><span>星际校园 4.2<?php echo $offline ? ' · 离线版' : ''; ?></span></div>
  </div>
</footer>

<dialog id="searchBox" aria-labelledby="searchTitle">
  <form method="dialog">
    <h2 id="searchTitle">站内搜索</h2>
    <button aria-label="关闭搜索"><?php echo ui_icon('close',24); ?></button>
  </form>
  <label class="query"><?php echo ui_icon('search',22); ?><input type="search" id="query" autofocus placeholder="搜索功能或样式" aria-label="搜索功能或样式" autocomplete="off" maxlength="40"></label>
  <p id="searchState" role="status"></p>
  <div class="search-results">
    <?php foreach ($footer as $links): foreach ($links as $label=>$url): ?>
      <a href="<?php echo e($url); ?>" data-terms="<?php echo e($searchWords[$label] ?? ''); ?>"><?php echo e($label); echo ui_icon('next',15); ?></a>
    <?php endforeach; endforeach; ?>
    <?php foreach (CARD_DESIGNS as $key=>$label): ?>
      <a href="<?php echo e($designLink($key)); ?>" data-terms="模板 制作"><?php echo e($label); ?>名片<?php echo ui_icon('next',15); ?></a>
    <?php endforeach; ?>
  </div>
</dialog>

<dialog id="listen" aria-labelledby="listenTitle">
  <form method="dialog"><button aria-label="关闭试听"><?php echo ui_icon('close',24); ?></button></form>
  <div class="sleeve"><img src="assets/home-record.webp" alt="" loading="lazy"></div>
  <div class="player">
    <h2 id="listenTitle">听听你的名字</h2>
    <label for="musicName">输入姓名或昵称</label>
    <div class="play-row">
      <input id="musicName" maxlength="12" autocomplete="off" placeholder="林知远" autofocus>
      <button type="button" id="playerToggle"><?php echo ui_icon('play',17),ui_icon('stop',17); ?><span>试听</span></button>
    </div>
    <div class="notes" aria-hidden="true"></div>
    <p id="playState" role="status">当前使用示例姓名「林知远」。</p>
    <a id="carry" href="<?php echo e($designLink('sound')); ?>">用这个名字制卡<?php echo ui_icon('arrow',18); ?></a>
  </div>
</dialog>
<noscript><p>轮播、试听、搜索和翻面需要启用浏览器的 JavaScript。你仍可通过页面链接进入工作台。</p></noscript>
</body>
</html>

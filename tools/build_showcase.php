<?php
/** 把由本站导出的两份虚构样例及离线听谱模块合为可随身携带的单文件。 */
if (PHP_SAPI !== 'cli') {http_response_code(404);exit;}
$root=dirname(__DIR__);
require_once $root.'/melody.php';
require_once $root.'/paper.php';
require_once $root.'/ticket_ui.php';
function km_between($html,$start,$end){
    $left=strpos($html,$start);
    if ($left===false) throw new RuntimeException('Missing beginning of demo section');
    $left+=strlen($start);
    $right=strpos($html,$end,$left);
    if ($right===false) throw new RuntimeException('Missing end of demo section');
    return substr($html,$left,$right-$left);
}
function km_example($file,$expected){
    $html=file_get_contents($file);
    $markup=km_between($html,'<body class="km-offline">','<noscript>');
    $json=km_between($html,'<script type="application/json" id="portableData">','</script>');
    $payload=json_decode($json,true,64,JSON_THROW_ON_ERROR);
    if(strpos($markup,'<section class="'.$expected.'"')===false || preg_match('~<(script|object|embed|iframe)|\son[a-z]+=~i',$markup)){
        throw new RuntimeException('Unexpected content');
    }
    return array($markup,$payload);
}
list($musicView,$music)=km_example($root.'/演示素材/音乐名片.html','kp');
list($skyView,$sky)=km_example($root.'/演示素材/班级星图.html','ks');
if ($music['name']!=='林知远'||preg_match('/^(TEL|EMAIL)[;:]/mi',$music['contact']['vcf'])||
    $sky['title']!=='数字媒体艺术 · 2401 班'||count($sky['people'])!==15){
    throw new RuntimeException('Please use the original fictional examples.');
}
$assets=$root.'/assets/';
ob_start();
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="referrer" content="no-referrer">
<meta http-equiv="Content-Security-Policy" content="default-src 'none'; style-src 'unsafe-inline'; script-src 'unsafe-inline'; img-src data: blob:; media-src blob:; form-action 'none'; base-uri 'none'">
<title>刻名 · 随身体验馆</title>
<style>
<?php foreach (array('pocket','paper','sky','ticket') as $file) {readfile($assets.$file.'.css'); echo "\n";} ?>
body{margin:0;color:#eefaf7;background:radial-gradient(ellipse at 62% 0%,#183a52,#081625 55%,#050d19);min-height:100svh;font:15px/1.6 "Segoe UI","PingFang SC","Microsoft YaHei",sans-serif}
[hidden]{display:none!important}
.tr-nav,.tr-head,.tr-form,.tr-form>div,.tr-nav>div{display:flex;align-items:center}
.tr-head,.tr-body{width:min(calc(100% - 48px),1192px);margin:0 auto}
.tr-head{justify-content:space-between;gap:12px;border-bottom:1px solid #87abc83b;padding:20px 0}
.tr-head b{display:flex;align-items:center;gap:10px;font-size:18px}
.tr-head b span{font-size:12px;color:#a4becb;font-weight:400}
.tr-head img{border-radius:8px}
.tr-nav {gap:4px;padding:4px;border-radius:12px;background:#03111c7d}
.tr-head button,.tr-form button{font:inherit;font-size:14px;font-weight:600;color:#c2d5e4;background:none;border:0;cursor:pointer;white-space:nowrap;border-radius:9px;padding:8px 16px}
.tr-head button[aria-pressed=true],.tr-form button[type=submit]{background:#93edd8;color:#082b39}
.tr-nav button:not([aria-pressed=true]):hover{background:#223d52}
.tr-body{padding:24px 0 38px}
#demoCard{margin:auto;max-width:650px}
.tr-form{gap:12px;margin:15px auto 0;flex-wrap:wrap;justify-content:center}
.tr-form>div{gap:7px}
.tr-form input{border-radius:9px;padding:9px 12px;color:white;background:#102438;border:1px solid #446374;font-size:14px;width:185px;line-height:1.6;min-width:0}
.tr-form input::placeholder{color:#abc4d4}
.tr-form button{font-size:13px;padding:10px 13px}
.tr-form label{font-size:14px;color:#cfe1ee}
.tr-feedback{margin:9px 0 0;font-size:13px;text-align:center;color:#add3df}
.tr-form button:focus-visible,.tr-head button:focus-visible{outline:2px solid white;outline-offset:2px}
@media(max-width:755px){
  .tr-head,.tr-body{width:calc(100% - 24px)}
  .tr-head{flex-direction:column;align-items:flex-start;padding:12px 0;gap:11px}
  .tr-head b{font-size:17px}.tr-head b span{font-size:12px;margin-left:3px}
  .tr-nav{width:100%;box-sizing:border-box}
  .tr-nav button{font-size:13px;padding:8px 4px;flex:1}
  .tr-body{padding:12px 0 32px}
  .tr-form{gap:7px;justify-content:center}
  .tr-form label{flex-basis:100%;text-align:center;font-size:13px}
  .tr-form>div{flex:1;min-width:0}
  .tr-form input{flex:1;min-width:0;width:90px;font-size:16px}
  .tr-form button{padding:10px}
}
</style>
</head>
<body>
<header class="tr-head">
  <b><img src="data:image/png;base64,<?php echo base64_encode(file_get_contents($assets.'keming-tech-icon.png')); ?>" alt="" width="28" height="28">刻名<span>3.1 共鸣版 · 离线体验</span></b>
  <nav class="tr-nav" aria-label="切换体验">
    <button type="button" aria-pressed="true" data-panel="demoCard">音乐名片</button>
    <button type="button" aria-pressed="false" data-panel="demoTicket">手绘乐票</button>
    <button type="button" aria-pressed="false" data-panel="demoPaper">纸卡听谱</button>
    <button type="button" aria-pressed="false" data-panel="demoConcert">班级星图</button>
  </nav>
</header>
<main class="tr-body">
  <section id="demoCard"><?php echo $musicView; ?></section>
  <section id="demoTicket" hidden><?php km_ticket_view(); ?></section>
  <section id="demoPaper" hidden><?php km_reader_ui('travel'); ?></section>
  <section id="demoConcert" hidden>
    <div id="demoStage"></div>
    <form class="tr-form" id="demoForm">
      <label for="extraName">把自己的名字加入合奏</label>
      <div>
        <input id="extraName" type="text" maxlength="12" required autocomplete="off" placeholder="姓名或昵称">
        <button type="submit">加入</button>
      </div>
      <button id="homeReset" type="button">恢复示例</button>
    </form>
    <p class="tr-feedback" id="extraStatus" role="status">仅本次打开有效，关闭后不会保存。</p>
  </section>
  <noscript>请使用启用了 JavaScript 的浏览器打开。</noscript>
</main>
<template id="skyTemplate"><?php echo $skyView; ?></template>
<script id="musicFixture" type="application/json"><?php echo km_js_data($music); ?></script>
<script id="skyFixture" type="application/json"><?php echo km_js_data($sky); ?></script>
<script>
<?php foreach(array('melody','reader','paper','sky_movie','ticket_art','ticket','pocket') as $name){readfile($assets.$name.'.js');echo "\n";} ?>
window.KMScene(JSON.parse(document.getElementById('musicFixture').textContent),false);
<?php readfile($assets.'sky.js'); ?>
(() => {
  'use strict';
  const $=id=>document.getElementById(id);
  const tabs=Array.from(document.querySelectorAll('[data-panel]'));
  const initial=JSON.parse($('skyFixture').textContent), status=$('extraStatus');
  let people=initial.people.slice(), display='demoCard',stage=null;
  function mount(){
    stage?.dispose();
    $('demoStage').replaceChildren($('skyTemplate').content.cloneNode(true));
    stage=window.KMScene({...initial,people,title:people.length===initial.people.length?initial.title:'我们的合奏'},false);
  }
  function navigate(id){
    if(display===id)return;
    KMNotes.stop();
    if(display==='demoTicket')document.dispatchEvent(new Event('tickethide'));
    if(display==='demoPaper')document.dispatchEvent(new Event('clearphoto'));
    if(stage){stage.dispose();stage=null}
    for(const tab of tabs){
      const active=tab.dataset.panel===id;
      $(tab.dataset.panel).hidden=!active;
      tab.setAttribute('aria-pressed',String(active));
    }
    display=id;
    if(id==='demoConcert')mount();
    if(id==='demoTicket')document.dispatchEvent(new Event('ticketshow'));
    window.scrollTo(0,0);
  }
  tabs.forEach(btn=>btn.addEventListener('click',()=>navigate(btn.dataset.panel)));
  function add(name,music){
    if(!name||name.length>12||/[<>@\u0000-\u001f]|[0-9]{5,}/.test(name)){
      status.textContent='请输入昵称，避免填写联系方式或学号。';return;
    }
    if(people.length>=60){status.textContent='已达 60 人，请先恢复示例。';return}
    let label=name,n=1;
    while(people.some(p=>p.name===label))label=Array.from(name).slice(0,10).join('')+(++n);
    people.push({name:label,music:KMNotes.read(music||'',name).raw});
    if(display!=='demoConcert')navigate('demoConcert');else mount();
    $('extraName').value='';
    status.textContent=label+' 已加入。关闭文件后恢复示例。';
    const newest=$('demoStage').querySelector('.ks-star:last-child');
    newest?.click();
  }
  $('demoForm').addEventListener('submit',e=>{e.preventDefault();add($('extraName').value.trim(),'')});
  $('homeReset').addEventListener('click',()=>{
    people=initial.people.slice();mount();$('extraName').value='';
    status.textContent='已恢复示例。已从星图中移除后来加入的名字和旋律。';
  });
  document.addEventListener('scoreimport',e=>{
    if(people.length>=60){
      $('paperResponse').textContent='星图已满 60 人，请先在班级星图恢复示例。';return;
    }
    add(e.detail.name,e.detail.music);
  });
  document.addEventListener('ticketjoin',e=>{
    if(people.length>=60){e.preventDefault();return}
    add(e.detail.name,e.detail.music);
  });
})();
</script>
</body>
</html>
<?php
$body=ob_get_clean();
if(file_put_contents($root.'/随身体验馆.html',$body)===false) throw new RuntimeException('Unable to write exhibit');
echo 'OK  Offline exhibit'.PHP_EOL;

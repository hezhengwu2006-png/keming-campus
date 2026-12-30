<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../lan/system/core.php';
chdir(KM_ROOT);
function kmCheck(bool $value,string $message):void{
    if(!$value){fwrite(STDERR,"  FAIL  ".$message."\n");exit(1);}
}
$count=0;
foreach(['host/index.html','host/stage.js','host/stars.js','host/stage.css','host/qrcode.js','host/qrcode-LICENSE.txt','host/sky.png',
 'shared/icon.png','guest/index.html','guest/paint.js','guest/plates.json','guest/settings-src.js','guest/studio.js','guest/studio.css',
 'guest/activities.js','guest/activities.css','guest/holo.js','guest/holo.css',
 'host/classroom.js','host/classroom.css','host/mosaic.js','host/mosaic.css','system/campus.php']as $file){
    kmCheck(is_file(KM_DIR.'/'.$file)&&filesize(KM_DIR.'/'.$file)>90,'缺少文件 lan/'.$file);
}
foreach(['lab.php','lab_engine.php','batch.php','assets/lab.css','assets/lab.js','assets/batch.css','assets/batch.js','assets/batch-files.js'] as $file)
    kmCheck(is_file($file)&&filesize($file)>90,'实验室或全班制卡文件缺失 '.$file);
foreach(['assets/worktop.js','assets/campus.css','assets/font.css','assets/OFL.txt','assets/create.css','assets/gallery.js'] as $file)
    kmCheck(is_file($file)&&filesize($file)>90,'工作台或画廊文件缺失 '.$file);
foreach(['home.php','刻名首页.html','assets/home.css','assets/home.js','assets/home-font.css','assets/home-OFL.txt',
         'assets/melody.js','assets/reader.js','assets/ticket_art.js'] as $file)
    kmCheck(is_file($file)&&filesize($file)>128, '首页资源缺失 '.$file);
foreach(['echo','lake','class','hand','record','batch'] as $id)
    kmCheck((bool)@getimagesize('assets/home-'.$id.'.webp'), '首页宣传图缺失 '.$id);
foreach(['echo','lake','saturn','sky','porcelain'] as $id) {
    foreach(['front','back'] as $side)
        kmCheck((bool)@getimagesize('assets/sample-'.$id.'-'.$side.'.jpg'), '样片缺失 '.$id.' '.$side);
}
$homeHtml=file_get_contents('刻名首页.html');
kmCheck(str_contains($homeHtml,'id="homeShow"') && !str_contains($homeHtml,'.php'), '离线首页入口异常');
foreach(['docs/首页.jpg','docs/首页手机版.jpg','docs/4.2更新说明.txt','docs/工作台.png','docs/样式对比.png','docs/手机版.png','docs/4.1更新说明.txt',
         'docs/六项功能预览.html','docs/一页彩排卡.pdf','docs/全息名片-演示.mp4','docs/星绘汇聚-演示.mp4',
         'docs/预览/全息封面.png','docs/预览/星绘封面.png','docs/预览/星光搭子.png','docs/预览/实验室.png',
         'docs/预览/课堂星云.png','docs/预览/全班制卡.png'] as $file){
    if(!is_file($file)||filesize($file)<900)echo "  提示  备用演示素材不完整，请检查 $file\n";
}
$table=json_decode(file_get_contents(KM_DIR.'/guest/plates.json'),true);
kmCheck(isset($table['map']['*'])&&array_keys($table['palettes'])===array_keys(KM_COLORS),'配色或条形码表损坏');
foreach(['sound','sound_back','orbit','hills','city','classic'] as $name)foreach(KM_COLORS as $key=>$v){
    $f='lan/guest/plates/'.$name.'-'.$key.'.webp';
    $img=@getimagesize($f);
    kmCheck($img&&$img[0]===900&&$img[1]===540&&$img[2]===IMAGETYPE_WEBP,'模板素材异常 '.$f);$count++;
}
foreach(['lan/guest/plates/night.webp','lan/host/sky.png','lan/shared/icon.png']as $f)kmCheck((bool)@getimagesize($f),'星野素材异常 '.$f);
foreach(['offline/index.html','offline/experience.html','随身体验馆.html'] as $file)
    kmCheck(is_file($file)&&filesize($file)>900000&&str_contains(file_get_contents($file),'</html>'),'离线文件异常 '.$file);
kmCheck(kmNetwork('192.168.137.1','255.255.255.0')===24,'热点');
kmCheck(kmNetwork('172.20.10.2','255.255.255.240')===28,'移动热点');
kmCheck(kmNetwork('192.168.10.1','255.0.255.0')===null,'不连续的掩码');
kmCheck(kmAllowed('10.0.1.2','10.0.1.8',24)&&!kmAllowed('10.0.2.2','10.0.1.8',24),'网络范围');
kmCheck(!kmAllowed('127.0.0.1','192.168.1.2',24)&&!kmAllowed('192.168.1.2','127.0.0.1',32),'本机隔离');
kmCheck(!kmLanIPv4('169.254.1.1')&&!kmLanIPv4('192.0.2.1')&&!kmLanIPv4('0.0.0.0'),'网卡过滤');
$s=kmInit(kmLocal(),8932,'test');$s['active']=true;
foreach(range(1,40) as $n){
    [$status,$a]=kmGuestEntry($s,'192.168.137.'.($n+1),['pin'=>$s['pin']]);
    kmCheck($status===200,'模拟入场');
    $v=['style'=>array_keys(KM_STYLES)[$n%6],'color'=>array_keys(KM_COLORS)[$n%8],'event'=>bin2hex(random_bytes(12)),'round'=>$a['round']];
    [$status,$evt]=kmSignal($s,'star',$a['token'],$v);
    kmCheck($status===200&&$evt['id']===$n,'模拟点亮');
    kmCheck(kmSignal($s,'star',$a['token'],$v)[1]===$evt,'重复提交处理');
}
$ss=kmSnapshot($s);
kmCheck($ss['total']===40&&$ss['online']===40&&$ss['makers']===40,'模拟统计');
$s=kmInit(['ip'=>'192.168.137.1','prefix'=>24,'kind'=>'电脑热点','name'=>'测试'],8932,'test2');
$s['active']=true;
kmGuestEntry($s,'192.168.137.1',['pin'=>$s['pin']]);
kmCheck(!kmSnapshot($s)['peer'],'同机测试不可代替异机验证');
kmGuestEntry($s,'192.168.137.2',['pin'=>'000000']);
kmCheck(!kmSnapshot($s)['peer'],'未入场的设备不计作连通');
kmGuestEntry($s,'192.168.137.2',['pin'=>$s['pin']]);
kmCheck(kmSnapshot($s)['peer'],'模拟局域网设备入场');
echo "  PASS  $count 张模板底图 / 星野 / 8 套配色 / 离线文件 / 网段 / 40 个模拟会话\n";

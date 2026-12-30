<?php
declare(strict_types=1);
/* 局域网星图控制进程，Windows 便携 PHP 8.4。 */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/system/core.php';
// 子进程沿用启动器已经加载成功的扩展目录，源码与便携 PHP 可以分开放。
$extensions=(string)ini_get('extension_dir');
chdir(KM_ROOT);
if(!extension_loaded('mbstring')||!function_exists('net_get_interfaces')||!function_exists('proc_open')){
    fwrite(STDERR,"请使用包内 PHP 运行，缺少 mbstring 或网络组件。\n");
    exit(1);
}
$check=in_array('--check',$argv,true);
$rehearse=in_array('--rehearse',$argv,true);
$local=$check||$rehearse||in_array('--local',$argv,true);
$browse=!$check&&!in_array('--no-browser',$argv,true);
$forced='';
foreach($argv as $v)if(str_starts_with($v,'--ip='))$forced=substr($v,5);
if($check)putenv('KEMING_LAN_TEST=1');
$dir=kmStorage();$run=bin2hex(random_bytes(24));
$instance=substr(hash('sha256',realpath(KM_ROOT)),0,16);
function kmOpen(int $port):void{
    if(PHP_OS_FAMILY!=='Windows')return;
    global $rehearse;
    $handle=@popen('start "" "http://127.0.0.1:'.$port.'/'.($rehearse?'?rehearse=1':'').'"','r');
    if(is_resource($handle))pclose($handle);
}
function kmHttp(string $addr,string $path,?array $body=null,string $headers='',float $timeout=2.5):array{
    $http=['ignore_errors'=>true,'follow_location'=>0,'timeout'=>$timeout];
    if($body!==null){
        $http+=['method'=>'POST','content'=>json_encode($body,JSON_THROW_ON_ERROR),
                'header'=>"Content-Type: application/json\r\nOrigin: http://$addr\r\nX-KM-Stage: 1\r\n".$headers];
    }
    $response=@file_get_contents('http://'.$addr.$path,false,stream_context_create(['http'=>$http]));
    $message=function_exists('http_get_last_response_headers')?http_get_last_response_headers():($http_response_header??[]);
    $code=(int)substr($message[0]??'',9,3);
    return [$code,$response?:''];
}
function kmHealth(string $address,string $mode):bool{
    global $instance;
    [$code,$s]=kmHttp($address,'/health',null,'',0.55);
    $item=json_decode($s,true);
    return $code===200&&($item['mode']??'')===$mode&&($item['instance']??'')===$instance;
}
function kmPort(string $ip,bool $host):int{
    $ports=$host?array_merge([8932],range(8960,8980)):range(8933,8958);
    foreach($ports as $port){
        $socket=@stream_socket_server("tcp://$ip:$port",$errno,$err);
        if($socket){fclose($socket);return $port;}
    }
    throw new RuntimeException('此地址无法监听，请切换网络或关闭占用端口的程序。');
}
function kmStart(array $adapter,int $port,string $mode):array{
    global $dir,$run,$extensions;
    $addr=$adapter['ip'].':'.$port;
    $args=[PHP_BINARY,'-n','-d','extension_dir='.$extensions,'-d','extension=mbstring','-d','display_errors=0','-d','log_errors=0','-d','expose_php=0',
       '-d','max_execution_time=6','-d','memory_limit=48M','-d','enable_post_data_reading=0',
       '-d','file_uploads=0','-d','post_max_size=1K','-d','default_socket_timeout=5',
       '-S',$addr,'-t','lan/empty','lan/system/router.php'];
    putenv("KEMING_LAN_BIND=$addr");putenv("KEMING_LAN_MODE=$mode");
    putenv('KEMING_LAN_PREFIX='.$adapter['prefix']);putenv("KEMING_LAN_RUN=$run");
    $null=PHP_OS_FAMILY==='Windows'?'NUL':'/dev/null';
    $proc=proc_open($args,[0=>['pipe','r'],1=>['file',$null,'w'],2=>['file',$null,'w']],$pipes,
      realpath(KM_ROOT),null,['bypass_shell'=>true]);
    if(!is_resource($proc))throw new RuntimeException('未能启动 PHP。');
    $srv=['process'=>$proc,'input'=>$pipes[0],'addr'=>$addr];
    for($i=0;$i<27;$i++){
        if(!proc_get_status($proc)['running'])break;
        usleep(65000);touch($dir.'/running');
        if(kmHealth($addr,$mode))return $srv;
    }
    kmHalt($srv);
    throw new RuntimeException('本机无法连接到 '.$addr.'。请检查解压目录和网络。');
}
function kmRunning(?array $job):bool{
    return $job&&is_resource($job['process'])&&proc_get_status($job['process'])['running'];
}
function kmHalt(?array &$srv):void{
    if(!$srv)return;
    if(kmRunning($srv))@proc_terminate($srv['process']);
    if(is_resource($srv['input']))fclose($srv['input']);
    if(is_resource($srv['process']))proc_close($srv['process']);
    $srv=null;
}
function kmBind(array $adapter,string $msg=''):void{
    global $guest;
    kmHalt($guest);
    try {
        $port=kmPort($adapter['ip'],false);
        $guest=kmStart($adapter,$port,'guest');
    }catch(Throwable $e){
        if($adapter['ip']==='127.0.0.1')throw $e;
        kmBind(kmLocal(),'局域网暂不可用，已切到本机彩排。检查网络后重新选择。');
        return;
    }
    kmTx(function(&$s)use($adapter,$port,$msg){
        $s['device']=$adapter;$s['guestPort']=$port;$s['peer']=false;
        $s['active']=true;$s['action']=null;$s['failure']=$msg;
        kmRotate($s);
    });
    echo $adapter['ip']==='127.0.0.1'?"  本机彩排  仅此电脑可用\n":"  手机入口  http://".$guest['addr']."/   入场码见大屏\n";
    if($msg)echo "  $msg\n";
}
function kmTestHttp(string $addr,string $path,int $expect,?array $body=null,string $headers=''):string{
    [$code,$out]=kmHttp($addr,$path,$body,$headers);
    if($code!==$expect)throw new RuntimeException("自检异常 $path ($code / $expect)");
    return $out;
}
function kmSelfTest(string $host,string $phone):void{
    $get=function($addr,$path,$post=null,$headers=''){return json_decode(kmTestHttp($addr,$path,200,$post,$headers),true,32,JSON_THROW_ON_ERROR);};
    foreach([[$host,'/','id="qr"'],[$host,'/try','id="studio"'],[$phone,'/','id="studio"'],[$phone,'/settings.js','basePalette'],[$phone,'/plates/orbit-blue.webp','WEBP'],[$host,'/sky.png','PNG']] as [$addr,$uri,$key]){
        if(!str_contains(kmTestHttp($addr,$uri,200),$key))throw new RuntimeException('文件不完整 '.$uri);
    }
    foreach(['/classroom.js','/mosaic.js','/tables.js','/lab.php','/batch.php','/api/status','/api/networks','/try','/stage.js','/admin_orders.php','/runtime/php.exe','/index.php','/data/show.json']as $uri)
        kmTestHttp($phone,$uri,404);
    foreach(['classroom.css','classroom.js','mosaic.css','mosaic.js','tables.js']as $uri)
        kmTestHttp($host,'/'.$uri,200);
    foreach(['activities.css','activities.js','holo.js','holo.css']as $uri)
        kmTestHttp($phone,'/'.$uri,200);
    $nets=$get($host,'/api/networks');
    if(!in_array('127.0.0.1',array_column($nets['items'],'ip'),true))throw new RuntimeException('本机网卡选择异常。');
    $state=$get($host,'/api/status');$ctrl='X-KM-Host: '.$state['csrf'];
    kmTestHttp($phone,'/api/control',404,['command'=>'pause'],$ctrl);
    kmTestHttp($host,'/api/control',403,['command'=>'pause']);
    kmTestHttp($phone,'/api/join',403,['pin'=>'000000']);
    $a=$get($phone,'/api/join',['pin'=>$state['pin']]);
    $header='X-KM-Session: '.$a['token'];
    $sample=['style'=>'orbit','color'=>'teal','round'=>$a['round'],'event'=>bin2hex(random_bytes(12))];
    kmTestHttp($phone,'/api/star',400,$sample+['name'=>'test'],$header);
    $first=$get($phone,'/api/star',$sample,$header);
    $retry=$get($phone,'/api/star',$sample,$header);
    $trial=$get($host,'/api/join',[]);
    $get($host,'/api/star',$sample,'X-KM-Session: '.$trial['token']);
    $verify=$get($host,'/api/status');
    if($first!=$retry||$verify['total']!==1||$verify['online']!==1||$verify['makers']!==1||!$verify['demo'])
        throw new RuntimeException('匿名统计或彩排检查未通过。');
    $round=['round'=>$a['round']];
    $poll=$get($host,'/api/control',$round+['command'=>'poll','id'=>'','topic'=>'绘图步骤'],$ctrl);
    $vote=$round+['id'=>$poll['classroom']['poll']['id']];
    $get($phone,'/api/extra',$vote+['kind'=>'level','value'=>2],$header);
    $get($phone,'/api/extra',$vote+['kind'=>'question','value'=>'缩放头像时如何保持比例？'],$header);
    $inspect=$vote+['scope'=>'live','revision'=>1];
    kmTestHttp($phone,'/api/questions',404,$inspect,$ctrl);
    kmTestHttp($host,'/api/questions',403,$inspect);
    $questions=$get($host,'/api/questions',$inspect,$ctrl);
    if($questions!==['questions'=>['缩放头像时如何保持比例？']])
        throw new RuntimeException('教师查看提问检查未通过。');
    $get($phone,'/api/vote',$vote+['choice'=>2],$header);
    $get($phone,'/api/vote',$vote+['choice'=>0],$header);
    $get($host,'/api/vote',$vote+['choice'=>1],'X-KM-Session: '.$trial['token']);
    $get($host,'/api/control',$vote+['command'=>'closePoll'],$ctrl);
    $after=$get($host,'/api/control',$vote+['command'=>'again'],$ctrl)['classroom']['poll'];
    kmTestHttp($host,'/api/questions',409,$inspect,$ctrl);
    if($after['logs'][0]['extra']['levels']!==[0,0,1] || $after['logs'][0]['extra']['asked']!==1)
        throw new RuntimeException('匿名反馈汇总检查未通过。');
    if($after['before']['counts']!==[1,0,0,0]||$after['before']['demo']!==[0,1,0,0]||array_sum($after['counts']))
        throw new RuntimeException('两轮课堂反馈检查未通过。');
    $other='X-KM-Session: '.$get($phone,'/api/join',['pin'=>$state['pin']])['token'];
    $get($phone,'/api/pair',$round+['act'=>'seek','give'=>1,'want'=>0],$header);
    $invite=$get($phone,'/api/pair',$round+['act'=>'seek','give'=>0,'want'=>1],$other)['campus']['team'];
    $accept=$round+['act'=>'accept','id'=>$invite['id']];
    $before=$get($phone,'/api/pair',$accept,$header)['campus']['team'];
    $done=$get($phone,'/api/pair',$accept,$other)['campus']['team'];
    if($before['code']!==''||$done['code']===''||$done['code']!==$get($phone,'/api/pulse',[],$header)['campus']['team']['code'])
        throw new RuntimeException('星光搭子双方确认检查未通过。');
    kmTestHttp($host,'/api/control',400,['command'=>'switch','ip'=>'0.0.0.0'],$ctrl);
    $get($host,'/api/control',['command'=>'pause'],$ctrl);
    kmTestHttp($phone,'/api/join',423,['pin'=>$state['pin']]);
    $get($host,'/api/control',['command'=>'resume'],$ctrl);
    $get($host,'/api/control',['command'=>'rotate'],$ctrl);
    kmTestHttp($phone,'/api/pulse',401,[],$header);
    kmTestHttp($phone,'/api/join',403,['pin'=>$state['pin']]);
    $cleared=$get($host,'/api/control',['command'=>'reset'],$ctrl);
    if($cleared['total']||$cleared['users']||$cleared['demo'])throw new RuntimeException('重开会场失败。');
    echo "  PASS  双端页面 / 权限隔离 / 点亮 / 组队 / 两轮反馈 / 彩排 / 暂停 / 换码 / 重开\n";
}

$host=$guest=null;
try{
    if(!is_dir($dir)&&!@mkdir($dir,0700,true))throw new RuntimeException('无法创建临时目录。');
    $lock=fopen($dir.'/launch.lock','c+');
    if(!$lock)throw new RuntimeException('无法打开启动锁。');
    if(!flock($lock,LOCK_EX|LOCK_NB)){
        if(!$check)for($i=0;$i<24;$i++){
            $port=(int)@file_get_contents($dir.'/port.txt');
            if($port>=8932&&$port<=8980&&kmHealth('127.0.0.1:'.$port,'host')){
                echo "会场已在运行  http://127.0.0.1:$port/\n";
                if($browse)kmOpen($port);
                exit(0);
            }
            usleep(100000);
        }
        throw new RuntimeException('同目录的展示已启动。');
    }
    register_shutdown_function(function()use(&$host,&$guest,$dir,$lock){
        kmHalt($guest);kmHalt($host);
        foreach(['running','show.json','show.json.new','port.txt','state.lock'] as $name)
            if(is_file($dir.'/'.$name))@unlink($dir.'/'.$name);
        flock($lock,LOCK_UN);fclose($lock);
    });
    foreach(['host/qrcode.js','host/sky.png','host/index.html','host/stage.js','host/stars.js','host/stage.css','guest/index.html',
        'guest/studio.css','guest/studio.js','guest/plates.json','guest/paint.js','guest/settings-src.js','empty/index.html','system/router.php',
        'guest/activities.js','guest/activities.css','guest/holo.js','guest/holo.css','host/classroom.js','host/classroom.css',
        'host/mosaic.js','host/mosaic.css','system/campus.php']as $file)
        if(!is_file(KM_DIR.'/'.$file))throw new RuntimeException('请完整解压，缺少 lan/'.$file);
    $adapters=$local?[]:kmAdapters();
    if(!$local&&$forced!==''&&!isset($adapters[$forced]))throw new RuntimeException('指定网卡不可用。');
    $device=$adapters[$forced]??(reset($adapters)?:kmLocal());
    $port=kmPort('127.0.0.1',true);
    kmWrite(kmInit($device,$port,$run));touch($dir.'/running');
    $host=kmStart(kmLocal(),$port,'host');
    kmBind($device,(!$local&&!$adapters)?'未发现可用的局域网。连接热点后从会场设置选择网络。':'');
    file_put_contents($dir.'/port.txt',(string)$port);
    if($check){kmSelfTest($host['addr'],$guest['addr']);exit(0);}
    echo "\n  刻名   现场星图  4.2\n  投影大屏  http://127.0.0.1:$port/\n\n";
    echo "  请保留此窗口。仅在可信局域网使用，不要将端口映射到公网。\n";
    echo "  在会场设置中可切换网络、暂停、换码或结束。默认时长 2 小时。\n\n";
    if($browse)kmOpen($port);
    $lastNet=time();$lastTouch=time();$errors=0;
    while(true){
        usleep(260000);
        if($lastTouch!==time()){touch($dir.'/running');$lastTouch=time();}
        $s=kmTx(fn($state)=>$state,null,true);
        if($s['stopping']||time()>=$s['expires'])break;
        if(!kmRunning($host))throw new RuntimeException('大屏窗口连接中断。请重启展示。');
        if($s['action']){kmBind($s['action']);$errors=0;continue;}
        if(!kmRunning($guest)){kmBind(kmLocal(),'手机连接中断，请在会场设置重新选择网络。');continue;}
        if(time()-$lastNet>=6&&$s['device']['ip']!=='127.0.0.1'){
            $lastNet=time();
            $adapter=kmAdapters()[$s['device']['ip']]??null;
            if(!$adapter||$adapter['prefix']!==$s['device']['prefix']){
                if(++$errors>=2){kmBind(kmLocal(),'电脑网络发生变化，请在会场设置选择新网络。');$errors=0;}
            }else $errors=0;
        }
    }
    echo "  本场已结束。手机入口已关闭。\n";
}catch(Throwable $e){fwrite(STDERR,"\n  启动或运行失败  ".$e->getMessage()."\n");exit(1);}

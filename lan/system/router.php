<?php
declare(strict_types=1);
// 两个监听器共用路由，但权限由启动时的环境决定。不会回退到 PHP 静态文件服务。
if(PHP_SAPI!=='cli-server'){http_response_code(404);exit;}
require_once __DIR__.'/core.php';
$bind=(string)getenv('KEMING_LAN_BIND');
$host=getenv('KEMING_LAN_MODE')==='host';
$source=$_SERVER['REMOTE_ADDR']??'';
$ip=explode(':',$bind,2)[0];
$method=$_SERVER['REQUEST_METHOD']??'';
$path=explode('?',$_SERVER['REQUEST_URI']??'',2)[0];
header_remove('X-Powered-By');
header('X-Content-Type-Options: nosniff');
$frame=$host&&$path==='/try'?"'self'":"'none'";
header('X-Frame-Options: '.($frame==="'self'"?'SAMEORIGIN':'DENY'));
header('Referrer-Policy: no-referrer');
header('Cross-Origin-Resource-Policy: same-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
header("Content-Security-Policy: default-src 'self'; connect-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline'; script-src 'self'; frame-ancestors $frame; form-action 'none'; base-uri 'none'; object-src 'none'");
header('Cache-Control: no-store');
function kmReply(int $code,array $body):never{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
function kmGone():never{kmReply(404,['error'=>'没有这个页面。']);}
function kmAsset(string $relative,string $mime,bool $cache=true):never {
    $file=KM_DIR.'/'.$relative;
    if(!is_file($file))kmGone();
    header('Content-Type: '.$mime);
    if($cache)header('Cache-Control: private, max-age=1800');
    header('Content-Length: '.filesize($file));
    if($_SERVER['REQUEST_METHOD']!=='HEAD')readfile($file);
    exit;
}
function kmInput():array{
    if(($_SERVER['HTTP_ORIGIN']??'')!=='http://'.getenv('KEMING_LAN_BIND') ||
        strtolower(trim(explode(';',$_SERVER['CONTENT_TYPE']??'')[0]))!=='application/json'||
        ($_SERVER['HTTP_X_KM_STAGE']??'')!=='1')kmReply(403,['error'=>'请从会场页面操作。']);
    if(!isset($_SERVER['CONTENT_LENGTH'])||(int)$_SERVER['CONTENT_LENGTH']>640||isset($_SERVER['HTTP_TRANSFER_ENCODING']))
        kmReply(413,['error'=>'请求过长。']);
    $post=json_decode(file_get_contents('php://input',false,null,0,641),true,5);
    if(!is_array($post))kmReply(400,['error'=>'请重新提交。']);
    return $post;
}
if(!$bind||($_SERVER['HTTP_HOST']??'')!==$bind||($host&&$ip!=='127.0.0.1')||
    !kmAllowed($source,$ip,(int)getenv('KEMING_LAN_PREFIX')))kmGone();
if(!in_array($method,['GET','HEAD','POST'],true))kmGone();
clearstatcache();
if((int)@filemtime(kmStorage().'/running')<time()-12)kmReply(410,['error'=>'本次展示已结束。']);
$dir=$host?'host':'guest';
try{
    if($method!=='POST'){
        if($path==='/health'){
            $ok=kmTx(fn($s)=>!$s['stopping']&&$s['expires']>time(),null,true);
            if(!$ok)kmGone();
            kmReply(200,['service'=>'keming-stage','mode'=>$dir,'instance'=>substr(hash('sha256',realpath(KM_ROOT)),0,16)]);
        }
        if($path==='/')kmAsset($dir.'/index.html','text/html; charset=utf-8',false);
        if($path==='/hologram.html'){
            header('Content-Disposition: attachment; filename="Keming-Hologram.html"');
            kmAsset('../全息名片-离线版.html','application/octet-stream');
        }
        if($path==='/icon.png'||$path==='/favicon.ico')kmAsset('shared/icon.png','image/png');
        if($host){
            if($path==='/try')kmAsset('guest/index.html','text/html; charset=utf-8',false);
            if($path==='/api/status')kmReply(200,kmTx(fn($s)=>kmSnapshot($s)+['csrf'=>$s['csrf'],'stopping'=>$s['stopping']],null,true));
            if($path==='/api/keepsake')kmReply(200,kmTx(fn($s)=>['stars'=>$s['room']['stars']]+kmSnapshot($s),null,true));
            if($path==='/api/networks')kmReply(200,['items'=>array_values(kmAdapters()+['127.0.0.1'=>kmLocal()])]);
            if($path==='/sky.png')kmAsset('host/sky.png','image/png');
            if($path==='/tables.js')kmAsset('../assets/batch-files.js','text/javascript; charset=utf-8',false);
            if(in_array($path,['/stage.css','/mosaic.css','/classroom.css'],true))kmAsset('host'.$path,'text/css; charset=utf-8',false);
            if(in_array($path,['/stage.js','/stars.js','/qrcode.js','/mosaic.js','/classroom.js'],true))kmAsset('host'.$path,'text/javascript; charset=utf-8',$path==='/qrcode.js');
        }
        if($path==='/settings.js'){
            $table=json_decode(file_get_contents(KM_DIR.'/guest/plates.json'),true,64,JSON_THROW_ON_ERROR);
            header('Content-Type: text/javascript; charset=utf-8');
            echo str_replace(['__PALETTES__','__BARCODE__'],[json_encode($table['palettes']),json_encode($table['map'])],file_get_contents(KM_DIR.'/guest/settings-src.js'));
            exit;
        }
        if(in_array($path,['/studio.css','/activities.css','/holo.css'],true))kmAsset('guest'.$path,'text/css; charset=utf-8',false);
        if(in_array($path,['/studio.js','/paint.js','/activities.js','/holo.js'],true))
            kmAsset('guest'.$path,'text/javascript; charset=utf-8',false);
        if($path==='/plates/night.webp')kmAsset('guest/plates/night.webp','image/webp');
        if(preg_match('~^/plates/(orbit|sound|sound_back|hills|city|classic)-(teal|blue|celadon|orange|green|ink|plum|sakura)\.webp$~D',$path))
            kmAsset('guest'.$path,'image/webp');
        kmGone();
    }
    if($host&&$path==='/api/questions'){
        $input=kmInput();
        kmReply(...kmTx(function($s)use($input){
            if(!hash_equals($s['csrf'],$_SERVER['HTTP_X_KM_HOST']??''))return [403,['error'=>'请刷新大屏。']];
            if($s['stopping'])return [410,['error'=>'展示已结束。']];
            return kmQuestions($s['room'],$input);
        },null,true));
    }
    if($host&&$path==='/api/control'){
        $post=kmInput();
        $command=$post['command']??null;
        if(!is_string($command))kmReply(400,['error'=>'操作无效。']);
        $network=null;
        if($command==='switch'){
            $pick=$post['ip']??'';
            $items=kmAdapters()+['127.0.0.1'=>kmLocal()];
            if(!is_string($pick)||!isset($items[$pick]))kmReply(400,['error'=>'网络已变化，请重新选择。']);
            $network=$items[$pick];
        }
        $result=kmTx(function(&$s)use($command,$network,$post){
            $csrf=$_SERVER['HTTP_X_KM_HOST']??'';
            if(!hash_equals($s['csrf'],$csrf))return [403,['error'=>'请刷新大屏。']];
            if($s['stopping'])return [410,['error'=>'展示已结束。']];
            switch($command){
                case 'teamMode':
                    if(($post['round']??null)!==$s['room']['round'])return [409,['error'=>'新的一场已开始。']];
                    $error=kmTeamMode($s['room'],$post);
                    if($error!==null)return [409,['error'=>$error]];
                    break;
                case 'poll':case 'again':case 'closePoll':
                    if(($post['round']??null)!==$s['room']['round'])return [409,['error'=>'新的一场已开始。']];
                    $error=kmPollControl($s['room'],$post);
                    if($error!==null)return [409,['error'=>$error]];
                    break;
                case 'stop': $s['stopping']=true;return [200,['stopping'=>true]];
                case 'pause': $s['open']=false;break;
                case 'resume': $s['open']=true;break;
                case 'rotate': kmRotate($s);break;
                case 'reset':
                    $s['room']=kmBlankRoom();
                    foreach($s['devices'] as &$d){$d['last']=0;$d['lastId']='';$d['result']=null;}
                    unset($d);
                    break;
                case 'extend':$s['expires']=min(time()+4*3600,$s['expires']+3600);break;
                case 'switch':$s['action']=$network;$s['active']=false;break;
                default:return [400,['error'=>'操作无效。']];
            }
            return [200,kmSnapshot($s)+['csrf'=>$s['csrf']]];
        });
        kmReply(...$result);
    }
    if($path==='/api/join'){
        $post=kmInput();
        if(array_diff(array_keys($post),['token','pin']))kmReply(400,['error'=>'请重新扫码。']);
        kmReply(...kmTx(fn(&$s)=>kmGuestEntry($s,$source,$post,$host)));
    }
    if(in_array($path,['/api/pulse','/api/star','/api/bye','/api/vote','/api/pair','/api/extra'],true)){
        $post=kmInput();
        $session=$_SERVER['HTTP_X_KM_SESSION']??'';
        $verb=substr($path,5);
        kmReply(...kmTx(fn(&$s)=>kmSignal($s,$verb,$session,$post,$host)));
    }
    kmGone();
}catch(Throwable $e){
    kmReply(503,['error'=>'当前无法连接会场，请稍后再试。']);
}

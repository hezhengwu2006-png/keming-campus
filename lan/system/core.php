<?php
declare(strict_types=1);
/* 现场独立运行。只允许演示主机和选中网段通信。 */
const KM_STYLES = ['night'=>'星野','orbit'=>'星轨','hills'=>'云山','city'=>'霓城','sound'=>'音潮','classic'=>'印记'];
const KM_COLORS = [
    'teal'=>['墨青','#66e1d2'],'blue'=>['夜蓝','#79a9ff'],'celadon'=>['海盐青瓷','#b1f5d1'],
    'orange'=>['琥珀','#ffb775'],'green'=>['松墨','#90dca8'],'ink'=>['玄石','#b5c5e0'],
    'plum'=>['绛紫','#c8a2ff'],'sakura'=>['樱粉','#fc9bb8']
];
const KM_LIFETIME=7200;
const KM_ALIVE=32;
const KM_MAX_GUESTS=160;
const KM_MAX_STARS=1000;
const KM_DIR=__DIR__.'/..';
const KM_ROOT=__DIR__.'/../..';
require_once __DIR__.'/campus.php';
function kmLanIPv4(string $ip): bool {
    return (bool)filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4) &&
       preg_match('~^(?:10\.|192\.168\.|172\.(?:1[6-9]|2\d|3[01])\.)~D',$ip)===1;
}
function kmNetwork(string $ip,string $mask): ?int {
    $bits = @inet_pton($mask);
    if (!kmLanIPv4($ip)||$bits===false||strlen($bits)!==4) return null;
    $bin=sprintf('%032b',ip2long($mask));
    if (!preg_match('/^1+0*$/D',$bin))return null;
    $prefix=strlen(rtrim($bin,'0'));
    return $prefix>=8&&$prefix<=30?$prefix:null;
}
function kmAllowed(string $source,string $ip,int $bits): bool {
    if($ip==='127.0.0.1')return $source==='127.0.0.1'&&$bits===32;
    if($bits<8||$bits>30||!kmLanIPv4($ip)||!kmLanIPv4($source))return false;
    return (ip2long($source)>>(32-$bits))===(ip2long($ip)>>(32-$bits));
}
function kmAdapters(): array {
    $items=[];
    foreach(@net_get_interfaces()?:[] as $name=>$net) {
        if(empty($net['up']))continue;
        $description=(string)($net['description']??$name);
        $name=mb_scrub($description,'UTF-8');
        $key=strtolower($description);
        $hot=preg_match('/wi-?fi direct|sharedaccess|mobile hotspot/',$key);
        if(!$hot&&preg_match('/virtual|vethernet|vbox|vmware|virtualbox|hyper-v|vpn|tun[0-9 ]|tunnel|tap-|tailscale|wireguard|openvpn|wintun|zerotier|bridge|host.only|bluetooth|clash|utun|docker|wsl|loopback|^(lo|br-|virbr|veth)/',$key))continue;
        foreach(($net['unicast']??[]) as $u){
            $ip=$u['address']??'';
            $prefix=kmNetwork($ip,$u['netmask']??'');
            if(!$prefix)continue;
            $kind=$hot||$ip==='192.168.137.1'?'电脑热点':(preg_match('/wi-?fi|wireless|802\.11|wlan|^wl/',$key)?'无线网络':'本地网络');
            $items[$ip]=compact('ip','prefix','kind','name')+['priority'=>['电脑热点'=>0,'无线网络'=>1,'本地网络'=>2][$kind]];
        }
    }
    uasort($items,fn($a,$b)=>[$a['priority'],$a['ip']]<=>[$b['priority'],$b['ip']]);
    return $items;
}
function kmLocal(): array {
    return ['ip'=>'127.0.0.1','prefix'=>32,'kind'=>'本机彩排','name'=>'仅此电脑','priority'=>3];
}
function kmStorage(): string {
    return sys_get_temp_dir().DIRECTORY_SEPARATOR.'km-stage-'.substr(hash('sha256',realpath(KM_ROOT)),0,20).(getenv('KEMING_LAN_TEST')==='1'?'-check':'');
}
function kmNewCode(string $old=''): string {
    do {$pin=(string)random_int(100000,999999);}while($pin===$old);
    return $pin;
}
function kmBlankRoom():array {
    return ['round'=>bin2hex(random_bytes(5)),'since'=>time(),'stars'=>[],'seen'=>[],'played'=>0,'lastDemo'=>null,
        'feedback'=>kmNewPoll(),'pairs'=>[],'nextPair'=>0,'teamSize'=>2];
}
function kmInit(array $adapter,int $hostPort,string $identity): array {
    return [
        'run'=>$identity,'csrf'=>bin2hex(random_bytes(24)),'pin'=>kmNewCode(),'salt'=>bin2hex(random_bytes(18)),
        'device'=>$adapter,'hostPort'=>$hostPort,'guestPort'=>0,'active'=>false,'open'=>true,
        'devices'=>[],'tries'=>[],'room'=>kmBlankRoom(),'action'=>null,'failure'=>'',
        'peer'=>false,'start'=>time(),'expires'=>time()+KM_LIFETIME,'stopping'=>false,'generation'=>0
    ];
}
function kmWrite(array $state): void {
    $json=json_encode($state,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
    $path=kmStorage().'/show.json';
    $tmp=$path.'.new';
    if(file_put_contents($tmp,$json)!==strlen($json)||!rename($tmp,$path))throw new RuntimeException('写入本场数据失败，请检查临时文件夹。');
}
function kmTx(callable $fn,?string $run=null,bool $readOnly=false): mixed {
    $path=kmStorage();
    if(!is_dir($path))throw new RuntimeException('展示未启动');
    $lock=fopen($path.'/state.lock','c+');
    if(!$lock||!flock($lock,$readOnly?LOCK_SH:LOCK_EX))throw new RuntimeException('会场忙');
    try{
        $state=json_decode(file_get_contents($path.'/show.json'),true,32,JSON_THROW_ON_ERROR);
        $run=$run??getenv('KEMING_LAN_RUN');
        if(!$run||!hash_equals($state['run'],$run))throw new RuntimeException('展示已结束');
        $out=$fn($state);
        if(!$readOnly)kmWrite($state);
        return $out;
    }finally{flock($lock,LOCK_UN);fclose($lock);}
}
function kmCull(array &$s):void {
    $now=time();
    foreach($s['devices'] as $key=>$d){
        if($d['at']<$now-90)kmLeavePair($s['room'],substr(hash('sha256',$key),0,18));
        if($d['at']<$now-1200)unset($s['devices'][$key]);
    }
    foreach($s['tries'] as $key=>$d){if($d['start']<$now-60)unset($s['tries'][$key]);}
}
function kmSnapshot(array $s):array {
    kmCull($s);
    $room=$s['room'];
    $online=0;
    foreach($s['devices'] as $d)if(!$d['demo']&&$d['at']>=time()-KM_ALIVE)$online++;
    $url=$s['guestPort']?'http://'.$s['device']['ip'].':'.$s['guestPort'].'/':'';
    return ['ready'=>$s['active'],'pending'=>!!$s['action'],'error'=>$s['failure'],'open'=>$s['open'],
        'address'=>$url,'pin'=>$s['pin'],'device'=>$s['device'],'generation'=>$s['generation'],
        'round'=>$room['round'],'since'=>$room['since'],'now'=>time(),'expires'=>$s['expires'],
        'peer'=>(bool)$s['peer'],'online'=>$online,'users'=>count($room['seen']),'makers'=>$room['played'],
        'total'=>count($room['stars']),'stars'=>array_slice($room['stars'],-100),'demo'=>$room['lastDemo'],
        'artStars'=>$room['stars']?:($room['lastDemo']?[$room['lastDemo']]:[]),
        'classroom'=>kmClassroom($s)];
}
function kmRotate(array &$s):void {
    $s['pin']=kmNewCode($s['pin']);$s['devices']=[];$s['room']['pairs']=[];$s['tries']=[];$s['generation']++;
}
function kmGuestEntry(array &$s,string $address,array $data,bool $demo=false):array {
    kmCull($s);
    if(!$s['active']||$s['action']||$s['stopping'])return [503,['error'=>'本场暂不可用，请稍后重新扫码。']];
    if(!$s['open']&&!$demo)return [423,['error'=>'主持人暂停了入场，请稍候再试。']];
    $bucket=hash_hmac('sha256',$address,$s['salt']);
    $tries=$s['tries'][$bucket]['n']??0;
    if(!$demo&&$tries>=10)return [429,['error'=>'请稍后再输入，或扫描大屏上的二维码。']];
    if(!$demo&&(!is_string($data['pin']??null)||!hash_equals($s['pin'],$data['pin']))){
        $s['tries'][$bucket]=['start'=>$s['tries'][$bucket]['start']??time(),'n'=>$tries+1];
        if(count($s['tries'])>400)array_shift($s['tries']);
        return [403,['error'=>'入场码已更新或输入有误，请重新扫码。']];
    }
    // 只留一个异机入场标记。未记录来宾 IP、姓名和设备标识。
    if(!$demo&&$s['device']['ip']!=='127.0.0.1'&&$address!==$s['device']['ip']&&kmAllowed($address,$s['device']['ip'],$s['device']['prefix']))$s['peer']=true;
    $token=$data['token']??'';
    $existing=is_string($token)&&preg_match('/^[a-f0-9]{48}$/D',$token)&&isset($s['devices'][$token])&&$s['devices'][$token]['demo']===$demo;
    if(!$existing){
        if(count($s['devices'])>=KM_MAX_GUESTS){
            foreach($s['devices'] as $prev=>$client){if($client['at']<time()-KM_ALIVE){
                kmLeavePair($s['room'],substr(hash('sha256',$prev),0,18));unset($s['devices'][$prev]);break;}}
            if(count($s['devices'])>=KM_MAX_GUESTS)return [429,['error'=>'本场人数已满，请稍后再试。']];
        }
        $token=bin2hex(random_bytes(24));
        $s['devices'][$token]=['at'=>time(),'demo'=>$demo,'last'=>0,'lastId'=>'','result'=>null];
    }
    $s['devices'][$token]['at']=time();
    $tag=substr(hash('sha256',$token),0,18);
    if(!$demo&&count($s['room']['seen'])<5000)$s['room']['seen'][$tag]??=false;
    return [200,['token'=>$token,'demo'=>$demo,'round'=>$s['room']['round'],'total'=>count($s['room']['stars']),
        'campus'=>kmForPhone($s,$token)]];
}
function kmSignal(array &$s,string $verb,string $token,array $input,bool $demo=false):array {
    if(!$s['active']||$s['action']||$s['stopping'])return [503,['error'=>'会场暂停连接，名片仍可在本机保存。']];
    kmCull($s);
    $now=time();
    if(!preg_match('/^[a-f0-9]{48}$/D',$token)||!isset($s['devices'][$token])||$s['devices'][$token]['demo']!==$demo||$s['devices'][$token]['at']<$now-1200)
        return [401,['error'=>'连接已失效，请使用大屏上的新入场码。']];
    $d=&$s['devices'][$token];$room=&$s['room'];
    if($verb==='bye'){$d['at']=min($d['at'],$now-KM_ALIVE-1);return [200,['ok'=>true]];}
    $d['at']=$now;$tag=substr(hash('sha256',$token),0,18);
    if(!$demo&&count($room['seen'])<5000)$room['seen'][$tag]??=false;
    $status=['round'=>$room['round'],'total'=>count($room['stars']),'open'=>$s['open']];
    if($verb==='pulse')return [200,$status+['campus'=>kmForPhone($s,$token)]];
    if($verb==='pair'&&($input['act']??'')==='leave'&&($input['round']??'')===$room['round']){
        if(array_diff(array_keys($input),['act','round','id']))return [400,['error'=>'请求有误。']];
        if(!isset($room['pairs'][$tag])||($input['id']??null)!==$room['pairs'][$tag]['id'])
            return [409,['error'=>'组队状态已更新，请重试。']];
        kmLeavePair($room,$tag);
        return [200,$status+['campus'=>kmForPhone($s,$token)]];
    }
    if(!$s['open']&&!$demo)return [423,['error'=>'会场暂停互动，你仍可保存自己的名片。']];
    if($verb==='vote'||$verb==='pair'||$verb==='extra'){
        if(($input['round']??'')!==$room['round'])return [409,['error'=>'场次已变化，请更新后重试。']];
        return kmActivity($s,$token,$verb,$input);
    }
    $style=$input['style']??null;$color=$input['color']??null;$nonce=$input['event']??null;
    if(!is_string($style)||!isset(KM_STYLES[$style])||!is_string($color)||!isset(KM_COLORS[$color])||
        !is_string($nonce)||!preg_match('/^[a-f0-9]{24}$/D',$nonce)||array_diff(array_keys($input),['event','style','color','round']))
        return [400,['error'=>'请重新选择模板和配色。']];
    if(($input['round']??'')!==$room['round'])return [409,['error'=>'新的一场已开始，请重新点亮。']+$status];
    if($d['lastId']===$nonce&&$d['result']&&$d['result']['round']===$room['round'])return [200,$d['result']];
    if($now-$d['last']<3)return [429,['error'=>'星光正在抵达，请稍等三秒。']];
    if(count($room['stars'])>=KM_MAX_STARS&&!$demo)return [429,['error'=>'本场星图已满，请主持人开启新一场。']];
    $item=['id'=>$demo?0:count($room['stars'])+1,'style'=>$style,'color'=>$color,'time'=>$now];
    if($demo){$room['lastDemo']=$item+['key'=>bin2hex(random_bytes(4))];}
    else{
        $room['stars'][]=$item;
        if(empty($room['seen'][$tag])){$room['seen'][$tag]=true;$room['played']++;}
    }
    $d['lastId']=$nonce;$d['last']=$now;
    $d['result']=$item+['round'=>$room['round'],'demo'=>$demo,'total'=>count($room['stars'])];
    return [200,$d['result']];
}

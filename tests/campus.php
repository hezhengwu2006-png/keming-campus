<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../lan/system/core.php';

// 只操作内存中的独立会场，不碰正在演示的临时目录、房间或网络。
function campusCheck(bool $ok, string $label): void {
    if (!$ok) { fwrite(STDERR, "  FAIL  $label\n"); exit(1); }
}
function campusJoin(array &$state, bool $practice=false): string {
    [$status, $result] = kmGuestEntry($state, '127.0.0.1', ['pin'=>$state['pin']], $practice);
    campusCheck($status===200 && $result['demo']===$practice, '入场与彩排身份');
    return $result['token'];
}
function campusSend(array &$state, string $user, string $verb, array $fields=[], int $expect=200, bool $demo=false): array {
    [$status, $result]=kmSignal($state, $verb, $user, $fields+['round'=>$state['room']['round']], $demo);
    $description=$fields['act']??$verb;
    campusCheck($status===$expect, "$description 预期 {$expect}，收到 $status");
    return $result['campus']??[];
}
function campusSeek(array &$state, string $user, int $give, int $want, bool $demo=false): array {
    return campusSend($state, $user, 'pair', ['act'=>'seek','give'=>$give,'want'=>$want], 200, $demo)['team'];
}
function campusControl(array &$state, string $cmd, bool $ok=true, array $attrs=[]): void {
    $message=kmPollControl($state['room'], $attrs+[
        'command'=>$cmd,'id'=>$state['room']['feedback']['id'],'topic'=>'头像裁切',
    ]);
    campusCheck(($message===null)===$ok, "反馈控制 $cmd");
}
$s=kmInit(kmLocal(), 8932, 'campus-test');
$s['active']=true;
$a=campusJoin($s);
$b=campusJoin($s);
$c=campusJoin($s);
$d=campusJoin($s,true);
$oldRound=$s['room']['round'];
campusCheck(kmSnapshot($s)['online']===3 && kmSnapshot($s)['users']===3, '彩排不增加来宾人数');
campusSend($s, $d, 'pulse', [], 401);
campusSend($s, $a, 'pulse', [], 401, true);
campusSend($s, 'unknown', 'vote', [], 401);
campusSend($s, $a, 'vote', ['choice'=>1,'id'=>''], 409);
campusControl($s,'again',false);
foreach (['', '  ', "课堂\n反馈", str_repeat('字',37), []] as $invalid) campusControl($s,'poll',false,['topic'=>$invalid]);
campusControl($s,'poll');
$id=$s['room']['feedback']['id'];
campusControl($s,'poll',false);
campusControl($s,'closePoll',false,['id'=>'stale']);
campusSend($s, $a, 'vote', ['id'=>$id,'choice'=>3,'round'=>'stale'], 409);
campusSend($s, $a, 'vote', ['id'=>$id,'choice'=>3,'name'=>'示例'], 400);
foreach ([-1, 4, 0.5, '1', true, null, []] as $invalid) {
    campusSend($s, $a, 'vote', ['id'=>$id,'choice'=>$invalid], 400);
}
foreach ([3,3,0] as $n) {
    $result=campusSend($s, $a, 'vote', ['id'=>$id,'choice'=>$n]);
    campusCheck($result['poll']['choice']===$n, '修改反馈或重复提交');
}
campusCheck(campusSend($s, $b, 'pulse')['poll']['choice']===null, '看不到别人的选择');
campusSend($s, $b, 'vote', ['id'=>$id,'choice'=>2]);
campusSend($s, $d, 'vote', ['id'=>$id,'choice'=>1], 200, true);
// 难度和提问都可独立提交或撤回。只允许查看自己的值。
$ask=['id'=>$id,'kind'=>'question'];
$level=['id'=>$id,'kind'=>'level'];
$inspect=['round'=>$oldRound,'id'=>$id,'scope'=>'live','revision'=>1];
foreach ([-1,3,1.2,'0',true,[]] as $invalid) campusSend($s,$a,'extra',$level+['value'=>$invalid],400);
foreach (['   ',"\t","换\n行","换\u{2028}行",str_repeat('字',81),1,true,[],null] as $invalid) {
    campusSend($s,$a,'extra',$ask+['value'=>$invalid],400);
}
campusSend($s,$a,'extra',$ask,400);
campusSend($s,$a,'extra',$ask+['value'=>'题目','name'=>'隐藏'],400);
campusSend($s,$a,'extra',$ask+['value'=>'题目','round'=>'stale'],409);
campusSend($s,$a,'extra',['kind'=>'unknown','value'=>0,'id'=>$id],400);
foreach ([0,null,2] as $value) {
    $choice=campusSend($s,$a,'extra',$level+['value'=>$value])['poll'];
    campusCheck($choice['level']===$value && $choice['choice']===0,'难度不更改投票');
}
campusSend($s,$b,'extra',$level+['value'=>1]);
campusSend($s,$d,'extra',$level+['value'=>0],200,true);
$q=str_repeat('字',80);
foreach ([$q,$q] as $input) campusSend($s,$a,'extra',$ask+['value'=>$input]);
campusCheck(kmQuestions($s['room'],$inspect)===[200,['questions'=>[$q]]],'重复提交只计一次');
campusCheck(campusSend($s,$b,'pulse')['poll']['question']==='' && !str_contains(json_encode(kmSnapshot($s),JSON_UNESCAPED_UNICODE),$q),'提问不进入投影数据和他人手机');
campusSend($s,$a,'extra',$ask+['value'=>'']);
campusCheck(kmQuestions($s['room'],$inspect)[0]===409 && kmSnapshot($s)['classroom']['poll']['extra']['asked']===0,'撤回后原提问作废');
campusSend($s,$a,'extra',$ask+['value'=>'  Z-字体裁剪  ']);
campusSend($s,$b,'extra',$ask+['value'=>'A-图片缩放']);
campusSend($s,$d,'extra',$ask+['value'=>'只在彩排'],200,true);
$inspect['revision']=4;
campusCheck(kmQuestions($s['room'],$inspect)===[200,['questions'=>['A-图片缩放','Z-字体裁剪']]],'不暴露提交顺序及彩排记录');
campusCheck(kmQuestions($s['room'],['scope'=>'demo','revision'=>1]+$inspect)===[200,['questions'=>['只在彩排']]],'彩排提问独立');
campusCheck(kmQuestions($s['room'],['scope'=>'invalid']+$inspect)[0]===400,'查看范围校验');
$summary=kmSnapshot($s)['classroom']['poll'];
campusCheck($summary['extra']===['levels'=>[0,1,1],'asked'=>2,'revision'=>4] && $summary['demoExtra']['levels']===[1,0,0], '难度与提问分开统计');
$s['open']=false;
campusSend($s,$a,'extra',$ask+['value'=>''],423);
campusSend($s, $a, 'vote', ['id'=>$id,'choice'=>3], 423);
campusSend($s, $a, 'pair', ['act'=>'seek','give'=>1,'want'=>2], 423);
campusSend($s, $a, 'pulse');
$s['open']=true;
$first=kmSnapshot($s)['classroom']['poll'];
campusCheck($first['counts']===[1,0,1,0] && $first['demo']===[0,1,0,0], '一会话一票，彩排单独统计');
campusControl($s,'closePoll');
campusSend($s, $a, 'vote', ['id'=>$id,'choice'=>1], 409);
campusSend($s,$a,'extra',$ask+['value'=>''],409);
campusControl($s,'again');
campusCheck(kmQuestions($s['room'],$inspect)[0]===409,'换题后旧提问不可再读取');
campusCheck(!str_contains(json_encode($s['room']['feedback'],JSON_UNESCAPED_UNICODE),'Z-字体裁剪'),'历史记录删除提问内容');
campusCheck(campusSend($s,$a,'pulse')['poll']['level']===null && campusSend($s,$a,'pulse')['poll']['question']==='', '复测不带入原文和难度');
campusSend($s,$a,'extra',$ask+['value'=>'跨轮'],409);
$newId=$s['room']['feedback']['id'];
campusCheck($newId!==$id && campusSend($s, $a, 'pulse')['poll']['choice']===null, '第二轮清空选择');
campusSend($s, $b, 'vote', ['id'=>$id,'choice'=>1], 409);
campusSend($s, $b, 'vote', ['id'=>$newId,'choice'=>0]);
$second=kmSnapshot($s)['classroom']['poll'];
campusCheck($second['logs'][0]['extra']['asked']===2 && !isset($second['logs'][0]['demoExtra']),'汇总只保留正式提问数');
campusCheck($second['phase']===2 && $second['topic']===$first['topic'] && $second['counts']===[1,0,0,0], '两轮独立汇总');
campusCheck($second['before']['counts']===$first['counts'] && $second['before']['demo']===$first['demo'], '保留首轮对照');
campusCheck($second['logs'][0]['counts']===$first['counts'] && !isset($second['logs'][0]['demo']), '正式历史排除彩排');
campusControl($s,'closePoll');
campusControl($s,'again',false);
campusControl($s,'poll',true,['topic'=>'自动字号']);
campusCheck(kmSnapshot($s)['classroom']['poll']['before']===null, '新题不继承对照');

echo "  PASS  匿名提问和难度 / 修改和撤回 / 轮次隔离 / 汇总不含原文\n";

// 先入场者与第三人仅单向互补，后入场者双向互补，后者应优先。
foreach ([[1,1],[8,1],[-1,1],['1',2],[true,3],[1,[]]] as [$give,$want]) {
    campusSend($s, $a, 'pair', ['act'=>'seek','give'=>$give,'want'=>$want], 409);
}
campusSend($s, $a, 'pair', ['act'=>'seek','give'=>1,'want'=>2,'phone'=>'x'], 400);
$practice=campusSeek($s,$d,2,1,true);
campusCheck($practice['other']===[1,2], '彩排模拟技能互补');
campusSend($s,$d,'pair',['act'=>'accept','id'=>$practice['id']],200,true);
$wait=campusSeek($s,$a,1,2);
campusCheck($wait['other']===null, '正式用户不与模拟搭子配对');
campusSend($s,$a,'pair',['act'=>'seek','give'=>1,'want'=>2],409);
campusSend($s,$a,'pair',['act'=>'accept','id'=>$wait['id']],409);
$earlier=campusSeek($s,$b,1,3);
$match=campusSeek($s,$c,3,1);
campusCheck($match['other']===[1,3] && $match['code']==='', '双向互补优先');
campusSend($s,$b,'pair',['act'=>'accept','id'=>$earlier['id']],409);
campusSend($s,$b,'pair',['act'=>'leave','id'=>$earlier['id']],409);
campusSend($s,$b,'pair',['act'=>'leave','id'=>$match['id'],'note'=>'x'],400);
$confirm=['act'=>'accept','id'=>$match['id']];
$half=campusSend($s,$b,'pair',$confirm)['team'];
campusCheck($half['ok'] && $half['code']==='' && kmSnapshot($s)['classroom']['teams']['live']['links']===[], '单方同意不发码');
campusCheck(kmSnapshot($s)['classroom']['teams']['live']['waiting']===3, '双方确认前仍计入等待人数');
$done=campusSend($s,$c,'pair',$confirm)['team'];
campusCheck($done['code']!=='' && $done['code']===campusSend($s,$b,'pulse')['team']['code'], '双方同意后会合码一致');
campusCheck(campusSend($s,$c,'pair',$confirm)['team']['code']===$done['code'] && $s['room']['nextPair']===1, '确认重试不重复组队');
$host=kmSnapshot($s)['classroom'];
campusCheck(count($host['teams']['live']['links'])===1 && $host['teams']['live']['waiting']===1 &&
    count($host['teams']['demo']['links'])===1, '正式和彩排队伍分开汇总');
$public=json_encode($host,JSON_THROW_ON_ERROR);
foreach ([$a,$b,$c,$d] as $token) {
    campusCheck(!str_contains($public,$token) && !str_contains($public,substr(hash('sha256',$token),0,18)), '投影数据不含个人令牌或标签');
}
foreach (['"code":','"votes":','"practice":','"choice":','"mate":'] as $field) campusCheck(!str_contains($public,$field), '投影未携带单人记录或会合码');
$s['open']=false;
campusSend($s,$b,'pair',['act'=>'leave','id'=>$match['id']]);
campusCheck(campusSend($s,$c,'pulse')['team']===null, '暂停中仍可解除配对，另一方同步离开');
$s['open']=true;
campusSend($s,$c,'pair',$confirm,409);
campusSeek($s,$b,1,3);
$tie=campusSeek($s,$c,4,1);
campusCheck($tie['other']===[1,2], '同分先到先配');
$s['devices'][$c]['at']=time()-91;
campusCheck(kmSnapshot($s)['classroom']['teams']['live']['waiting']===1, '仅投影轮询时仍会过滤过期配对');
kmCull($s);
campusCheck(campusSend($s,$a,'pulse')['team']===null && campusSend($s,$c,'pulse')['team']===null, '掉线后配对过期');
$s['devices'][$b]['at']=time()-1201;
campusCheck(kmSnapshot($s)['classroom']['teams']['live']['waiting']===0, '无人发消息时大屏过滤过期等待者');
campusSend($s,$b,'pulse',[],401);
campusCheck(kmSnapshot($s)['classroom']['teams']['live']['waiting']===0, '会话过期退出匹配');
$pin=$s['pin'];
kmRotate($s);
campusCheck($pin!==$s['pin'] && $s['room']['pairs']===[], '更换入场码清理队伍');
campusSend($s,$a,'pulse',[],401);
$a=campusJoin($s);
campusSeek($s,$a,0,1);
$s['room']=kmBlankRoom();
campusSend($s,$a,'pair',['round'=>$oldRound,'act'=>'seek','give'=>0,'want'=>1],409);
$summary=kmSnapshot($s)['classroom'];
campusCheck($s['room']['round']!==$oldRound && $summary['poll']['id']==='' && $summary['poll']['logs']===[] &&
    $s['room']['pairs']===[] && $s['room']['nextPair']===0, '新场清理投票、历史和配对');
// 四人组的邀请不能复用旧模式，也不能由少数人确认、提前暴露会合码。
$people=[$a,campusJoin($s),campusJoin($s),campusJoin($s)];
$demo=campusJoin($s,true);
campusCheck(kmTeamMode($s['room'],['from'=>2,'size'=>3])!==null,'只允许双人、四人');
campusCheck(kmTeamMode($s['room'],['from'=>2,'size'=>4])===null,'切换四人实训');
campusSend($s,$a,'pair',['act'=>'seek','give'=>1,'want'=>3,'size'=>2],409);
$mock=campusSend($s,$demo,'pair',['act'=>'seek','give'=>0,'want'=>2,'size'=>4],200,true)['team'];
campusCheck(count($mock['members'])===4 && $mock['confirmed']===3,'模拟三位组员');
campusSend($s,$demo,'pair',['act'=>'accept','id'=>$mock['id']],200,true);
foreach($people as $i=>$who){
    $member=campusSend($s,$who,'pair',['act'=>'seek','give'=>$i,'want'=>($i+1)%4,'size'=>4])['team'];
    if($i<3)campusCheck(!$member['members']&&!$member['other'],'未满四人');
}
campusCheck(count($member['members'])===4 && $member['confirmed']===0,'四人邀请');
$invite=['act'=>'accept','id'=>$member['id']];
foreach($people as $i=>$who){
    $m=campusSend($s,$who,'pair',$invite)['team'];
    campusCheck($m['confirmed']===$i+1 && (($m['code']==='')===($i<3)),'四人依次同意');
}
$group=kmSnapshot($s)['classroom']['teams'];
campusCheck(count($group['live']['links'])===1 && count($group['live']['links'][0])===4 &&
    count($group['demo']['links'])===1 && $group['live']['waiting']===0,'四人组只产生一组连线，彩排隔离');
foreach($people as $who)campusCheck(campusSend($s,$who,'pulse')['team']['code']===$m['code'],'四人码一致');
campusSend($s,$a,'pair',['act'=>'leave','id'=>$m['id']]);
foreach($people as $who)campusCheck(campusSend($s,$who,'pulse')['team']===null,'退出同步解除队伍');
campusCheck(kmTeamMode($s['room'],['from'=>4,'size'=>2])===null && !$s['room']['pairs'],'换回双人互助');
campusSend($s,$a,'pair',$invite,409);
echo "  PASS  四人实训 / 等待 / 全员同意 / 切换模式\n";
echo "  PASS  两轮匿名反馈 / 彩排分离 / 互补优先 / 双方确认 / 暂停、过期与重置\n";

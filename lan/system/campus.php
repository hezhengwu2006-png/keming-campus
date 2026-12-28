<?php
declare(strict_types=1);
/** 互动数据只属于本场。投影页只接收汇总，不传设备标识和两人会合码。 */
const KM_SKILLS=['PHP','前端','设计','数据库','测试','演讲','摄影','剪辑'];
function kmNewPoll():array{
    return ['id'=>'','topic'=>'','phase'=>0,'live'=>false,'votes'=>[],'practice'=>[],'extras'=>kmEmptyExtras(),'before'=>null,'logs'=>[]];
}
// 匿名表单和投票分别保存，问题正文不进入大屏轮询及报表。
function kmEmptyExtras():array{
    $e=['levels'=>[],'questions'=>[],'revision'=>0];
    return ['live'=>$e,'demo'=>$e];
}
function kmExtraSummary(array $extras):array{
    $counts=[0,0,0];
    foreach($extras['levels'] as $level)$counts[$level]++;
    return ['levels'=>$counts,'asked'=>count($extras['questions']),'revision'=>$extras['revision']];
}
function kmQuestions(array $room,array $input):array{
    $p=$room['feedback'];
    if(($input['round']??null)!==$room['round'] || !$p['id'] || ($input['id']??null)!==$p['id'])
        return [409,['error'=>'反馈轮次已变化，请重新打开。']];
    $scope=$input['scope']??'';
    if(!in_array($scope,['live','demo'],true))return [400,['error'=>'请选择查看范围。']];
    $extras=$p['extras'][$scope];
    if(($input['revision']??null)!==$extras['revision'])return [409,['error'=>'提问已更新，请重试。']];
    // 只返回文本。使用字典序，避免在列表里暴露提交顺序和会话标记。
    $questions=array_values($extras['questions']);
    sort($questions,SORT_STRING);
    return [200,['questions'=>$questions]];
}
function kmTally(array $votes):array{
    $counts=[0,0,0,0];
    foreach($votes as $v)$counts[$v]++;
    return $counts;
}
function kmPollSummary(array $p):array{
    return ['id'=>$p['id'],'topic'=>$p['topic'],'phase'=>$p['phase'],'live'=>$p['live'],
        'counts'=>kmTally($p['votes']),'demo'=>kmTally($p['practice']),'before'=>$p['before'],
        'extra'=>kmExtraSummary($p['extras']['live']),'demoExtra'=>kmExtraSummary($p['extras']['demo'])];
}
function kmPollControl(array &$room,array $post):?string{
    $p=&$room['feedback'];
    if(($post['id']??null)!==$p['id'])return '反馈轮次已变化，请稍后重试。';
    if($post['command']==='closePoll'){
        $p['live']=false;
        return null;
    }
    if($p['live'])return '请先结束当前反馈。';
    $after=$post['command']==='again';
    if($after&&$p['phase']!==1)return '请先发起第一轮。';
    $topic=$after?$p['topic']:($post['topic']??'');
    if(!is_string($topic)||trim($topic)===''||mb_strlen($topic)>36||preg_match('/[\p{C}]/u',$topic))return '请输入 1 至 36 字的主题。';
    $logs=$p['logs'];
    if($p['id']!==''){
        $logs[]=array_diff_key(kmPollSummary($p),['demo'=>1,'demoExtra'=>1,'before'=>1]);
        $logs=array_slice($logs,-19);
    }
    $p=['id'=>bin2hex(random_bytes(6)),'topic'=>trim($topic),'phase'=>$after?2:1,'live'=>true,
        'votes'=>[],'practice'=>[],'extras'=>kmEmptyExtras(),'before'=>$after?['counts'=>kmTally($p['votes']),'demo'=>kmTally($p['practice'])]:null,'logs'=>$logs];
    return null;
}
// 服务端只将技能组合发给队友。队员临时标识不出现在投影、名片和手机响应里。
function kmTeamSkills(array $room,array $a):array{
    if($a['demo']){
        $members=[[$a['give'],$a['want']],[$a['want'],$a['give']]];
        if($room['teamSize']===4){
            $extra=array_values(array_diff(array_keys(KM_SKILLS),[$a['give'],$a['want']]));
            $members[]=[$extra[0],$extra[1]];$members[]=[$extra[1],$extra[0]];
        }
        return $members;
    }
    $members=[];
    foreach($a['members'] as $key){
        $b=$room['pairs'][$key];$members[]=[$b['give'],$b['want']];
    }
    return $members;
}
function kmClassroom(array $s):array{
    $room=$s['room'];$p=$room['feedback'];
    $panels=['live'=>['waiting'=>0,'links'=>[]],'demo'=>['waiting'=>0,'links'=>[]]];
    foreach($room['pairs'] as $tag=>$a){
        $key=$a['demo']?'demo':'live';
        if($a['code']===''){$panels[$key]['waiting']++;continue;}
        // 以队列中第一位成员计数，避免四人组被重复统计。
        if((string)$tag===(string)$a['members'][0]){
            $panels[$key]['links'][]=array_column(kmTeamSkills($room,$a),0);
        }
    }
    return ['poll'=>kmPollSummary($p)+['logs'=>$p['logs']],'teams'=>$panels,'skills'=>KM_SKILLS,'teamSize'=>$room['teamSize']];
}
function kmTeamMode(array &$room,array $post):?string{
    $size=$post['size']??0;
    if(!in_array($size,[2,4],true))return '只支持两人或四人组。';
    if(($post['from']??null)!==$room['teamSize'])return '组队方式已更新，请重试。';
    if($size!==$room['teamSize']){
        $room['pairs']=[];$room['teamSize']=$size;
    }
    return null;
}
function kmLeavePair(array &$room,string $tag):void{
    $queue=&$room['pairs'];
    foreach($queue[$tag]['members']??[] as $key)unset($queue[$key]);
    unset($queue[$tag]);
}
function kmForPhone(array $s,string $token):array{
    $demo=$s['devices'][$token]['demo'];$tag=substr(hash('sha256',$token),0,18);
    $room=$s['room'];$p=$room['feedback'];
    $q=$room['pairs'];$me=$q[$tag]??null;$team=null;
    if($me){
        $members=kmTeamSkills($room,$me);
        $pos=$me['members']?array_search($tag,$me['members'],true):0;
        $ok=$demo?$room['teamSize']-1:0;
        foreach($me['members'] as $key)$ok+=(int)$q[$key]['ok'];
        $team=['give'=>$me['give'],'want'=>$me['want'],'id'=>$me['id'],'ok'=>$me['ok'],'code'=>$me['code'],
            'members'=>$members,'position'=>$pos,'confirmed'=>$ok,'other'=>$members[($pos+1)%$room['teamSize']]??null];
    }
    $extras=$p['extras'][$demo?'demo':'live'];
    return ['poll'=>['id'=>$p['id'],'topic'=>$p['topic'],'phase'=>$p['phase'],'live'=>$p['live'],
        'level'=>$extras['levels'][$tag]??null,'question'=>$extras['questions'][$tag]??'',
        'choice'=>$p[$demo?'practice':'votes'][$tag]??null],'skills'=>KM_SKILLS,'teamSize'=>$room['teamSize'],'team'=>$team];
}
function kmPair(array &$room,string $tag,bool $demo,array $v):?string{
    $q=&$room['pairs'];$act=$v['act']??'';$size=$room['teamSize'];
    if($act==='seek'){
        if(($v['size']??2)!==$size)return '组队人数已更新，请确认后再匹配。';
        $give=$v['give']??null;$want=$v['want']??null;
        if(!is_int($give)||!is_int($want)||!isset(KM_SKILLS[$give],KM_SKILLS[$want])||$want===$give)
            return '请选两项不同的技能。';
        if(isset($q[$tag]))return '你已经在匹配中。';
        $q[$tag]=['id'=>bin2hex(random_bytes(6)),'give'=>$give,'want'=>$want,'members'=>[],
            'demo'=>$demo,'ok'=>false,'code'=>''];
        $members=[$tag];
        // 两人必须至少单向互补。四人优先互补和不同技能，同分优先先到者。
        while(!$demo && count($members)<$size){
            $winner='';$best=$size===2?0:-1;
            foreach($q as $key=>$b){
                $key=(string)$key;
                if($b['demo']||$b['members']||in_array($key,$members,true))continue;
                $score=0;$unique=true;
                foreach($members as $id){
                    $a=$q[$id];
                    $score+=2*((int)($a['give']===$b['want'])+(int)($a['want']===$b['give']));
                    if($a['give']===$b['give'])$unique=false;
                }
                if($size===4&&$unique)$score++;
                if($score>$best){$best=$score;$winner=$key;}
            }
            if($winner==='')return null;
            $members[]=$winner;
        }
        $id=bin2hex(random_bytes(6));
        foreach($members as $key){$q[$key]['members']=$members;$q[$key]['id']=$id;}
        return null;
    }
    if($act!=='accept'||empty($q[$tag]['members'])||($v['id']??null)!==$q[$tag]['id'])return '邀请已失效，请刷新。';
    $a=&$q[$tag];$a['ok']=true;
    if($a['code']!=='')return null;
    foreach($a['members'] as $key)if(!$q[$key]['ok'])return null;
    $code=$demo?'彩排 01':str_pad((string)++$room['nextPair'],3,'0',STR_PAD_LEFT);
    foreach($a['members'] as $key)$q[$key]['code']=$code;
    return null;
}
function kmActivity(array &$s,string $token,string $verb,array $v):array{
    $d=$s['devices'][$token];$tag=substr(hash('sha256',$token),0,18);
    $room=&$s['room'];$p=&$room['feedback'];
    $fields=match($verb){
        'vote'=>['round','choice','id'],
        'extra'=>['round','id','kind','value'],
        default=>['round','act','give','want','id','size'],
    };
    if(array_diff(array_keys($v),$fields))return [400,['error'=>'提交内容不符合要求。']];
    if(($verb==='vote'||$verb==='extra')&&(!$p['live']||$p['id']!==($v['id']??'')))
        return [409,['error'=>'本轮已结束，请查看最新主题。']];
    if($verb==='extra'){
        $extras=&$p['extras'][$d['demo']?'demo':'live'];
        if(!array_key_exists('value',$v))return [400,['error'=>'缺少反馈内容。']];
        $value=$v['value'];
        if(($v['kind']??null)==='level'){
            if($value===null)unset($extras['levels'][$tag]);
            elseif(!is_int($value)||$value<0||$value>2)return [400,['error'=>'请选择难度。']];
            elseif(count($extras['levels'])>=5000&&!isset($extras['levels'][$tag]))return [429,['error'=>'本轮已满。']];
            else $extras['levels'][$tag]=$value;
        }elseif(($v['kind']??null)==='question'){
            if(!is_string($value)||mb_strlen($value)>80||preg_match('/[\p{C}\p{Zl}\p{Zp}]/u',$value))
                return [400,['error'=>'请提交 80 字以内的单行问题。']];
            $text=preg_replace('/^\s+|\s+$/u','',$value);
            if($value!==''&&$text==='')return [400,['error'=>'先写下你的问题。']];
            if(($extras['questions'][$tag]??'')!==$text){
                if($text==='')unset($extras['questions'][$tag]);
                elseif(count($extras['questions'])>=500&&!isset($extras['questions'][$tag]))return [429,['error'=>'本轮提问已满，仍可投票。']];
                else $extras['questions'][$tag]=$text;
                $extras['revision']++;
            }
        }else return [400,['error'=>'请选择提问或难度。']];
    }elseif($verb==='vote'){
        $n=$v['choice']??null;
        if(!is_int($n)||$n<0||$n>3)return [400,['error'=>'请选择一个反馈。']];
        $key=$d['demo']?'practice':'votes';
        if(count($p[$key])>=5000&&!isset($p[$key][$tag]))return [429,['error'=>'本轮已满。']];
        $p[$key][$tag]=$n;
    }else{
        $error=kmPair($room,$tag,$d['demo'],$v);
        if($error!==null)return [409,['error'=>$error]];
    }
    return [200,['round'=>$room['round'],'open'=>$s['open'],'campus'=>kmForPhone($s,$token)]];
}

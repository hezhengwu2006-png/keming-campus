'use strict';
const Activities=(()=>{
  const $=id=>document.getElementById(id), labels=['掌握了','基本理解','希望再讲','没听懂'];
  let demo, request, refresh, tip, data, online=false, paused=false, working=false, last='';
  function init(rehearse,send,pulse,tell){
    demo=rehearse;request=send;refresh=pulse;tip=tell;
    $('buddy').onclick=()=>{$('friends').showModal();refresh()};
    $('feedback').onclick=()=>{$('opinions').showModal();refresh()};
    $('seek').onclick=()=>act('pair',{act:'seek',size:data.teamSize,give:+$('give').value,want:+$('want').value});
    $('accept').onclick=()=>act('pair',{act:'accept',id:data.team.id});
    $('leave').onclick=()=>act('pair',{act:'leave',id:data.team.id});
    $('savePair').onclick=save;
    $('give').onchange=()=>{if($('give').value===$('want').value)$('want').selectedIndex=(+$('give').value+1)%data.skills.length;fix()};
    $('want').onchange=fix;
    for(const [i,b] of Array.from($('chooseLevel').children).entries()){
      b.onclick=()=>act('extra',{kind:'level',id:data.poll.id,value:data.poll.level===i?null:i});
    }
    $('questionDraft').oninput=fix;
    $('sendQuestion').onclick=()=>act('extra',{kind:'question',id:data.poll.id,value:$('questionDraft').value.trim()});
    $('retractQuestion').onclick=()=>act('extra',{kind:'question',id:data.poll.id,value:''});
    for(const [choice,label] of labels.entries()){
      const b=document.createElement('button');b.textContent=label;
      b.onclick=()=>act('vote',{choice,id:data.poll.id});$('options').append(b);
    }
  }
  function fix(){
    for(const o of $('want').options)o.disabled=o.value===$('give').value;
    $('seek').disabled=working||!online||paused||$('give').value===$('want').value;
    $('accept').disabled=working||paused||!online;
    $('leave').disabled=working||!online;
    const locked=working||!online||paused||!data?.poll.live;
    for(const b of document.querySelectorAll('#options button,#chooseLevel button'))b.disabled=locked;
    const draft=$('questionDraft'),question=data?.poll.question||'',value=draft.value.trim();
    draft.readOnly=locked;
    $('sendQuestion').disabled=locked||!value||value===question;
    $('sendQuestion').textContent=question?'更新提问':'匿名提问';
    $('retractQuestion').disabled=locked;
    $('retractQuestion').hidden=!question||!data?.poll.live;
    const msg=question?value===question?'老师已收到你的提问。':'修改尚未提交，老师看到的是原问题。':'';
    if($('questionState').textContent!==msg)$('questionState').textContent=msg;
  }
  async function act(verb,params){
    if(working||!data)return;
    working=true;fix();
    try{await request(verb,params)}finally{working=false;fix()}
  }
  function network(ok,quiet){
    online=ok;paused=quiet;fix();
    for(const pane of [$('friends'),$('opinions')]){
      let notice=pane.querySelector('.networkHint');
      if(!notice){
        notice=document.createElement('p');notice.className='networkHint';notice.setAttribute('role','status');
        pane.firstElementChild.after(notice);
      }
      const text=!ok?'会场连接中断，请关闭窗口并重新入场。':quiet?'老师已暂停互动，恢复后可继续。':'';
      if(notice.textContent!==text)notice.textContent=text;
      notice.hidden=!text;
    }
  }
  function sync(next){
    if(!next)return;
    if(data&&next.teamSize!==data.teamSize)tip('老师已切换到'+(next.teamSize===4?'四人实训':'双人互助')+'，请重新匹配。');
    const previous=data?.poll;
    data=next;
    const {team:t,poll:p,skills:s}=data,quad=data.teamSize===4;
    $('partnerTitle').textContent=quad?'四人实训组':'星光搭子';
    $('buddy').lastChild.textContent=quad?'四人组队':'找搭子';
    $('seekHelp').textContent=demo?'本机彩排会模拟'+(quad?'三位组员':'一位互补的搭子')+'，结果单独显示。':
      '仅分享所选技能。'+(quad?'四人':'双方')+'确认后，用同一个会合码找到彼此。';
    if(!$('give').length){
      s.forEach((name,i)=>{for(const id of ['give','want'])$(id).add(new Option(name,i))});
      $('want').value='1';
    }
    $('skills').hidden=!!t;$('match').hidden=!t;
    $('buddy').classList.toggle('attention',!!t?.other&&!t.ok);
    if(t){
      const [g,w]=t.other||[], done=!!t.code;
      $('pairLabel').textContent=(demo?'模拟搭子 · ':'')+(done?'会合码':t.other?'匹配成功':'正在匹配');
      $('pairTitle').textContent=done?'✦  '+t.code:t.other?s[t.give]+'  ×  '+s[g]:'等待同学加入';
      $('pairNote').textContent=t.other?'对方擅长 '+s[g]+'，想学 '+s[w]:'我教 '+s[t.give]+'，想学 '+s[t.want];
      const why=[];
      if(g===t.want)why.push('对方可以教你'+s[g]);
      if(w===t.give)why.push('你可以教对方'+s[w]);
      $('reasons').textContent=done?(demo?'模拟配对成功，不计入正式统计。':'你们的会合码相同，见面时可以互相核对。'):
        t.ok?'已确认，等待对方同意。':t.other?why.join('，')+'。':'可以先关掉这个窗口，匹配成功后「找搭子」会亮起。';
      if(quad&&t.other){
        $('pairTitle').textContent=done?'✦  '+t.code:t.confirmed+' / 4 人已确认';
        $('pairNote').textContent=t.members.map(([a],i)=>s[a]+(i===t.position?'（我）':'')).join(' · ');
        if(!done)$('reasons').textContent=t.ok?'等待其他组员确认。':'四人都同意后生成会合码。';
      }else if(quad)$('reasons').textContent='可以先关掉窗口，组员到齐后「四人组队」会亮起。';
      $('savePair').textContent=quad?'保存小组纪念卡':'保存双人纪念卡';
      $('accept').hidden=!t.other||t.ok;$('savePair').hidden=!done;
      $('leave').textContent=done?'解除组队':t.other?'取消这次配对':'退出匹配';
      $('give').value=t.give;$('want').value=t.want;
    }
    $('feedback').classList.toggle('attention',p.live&&p.choice===null);
    $('questionText').textContent=p.id?'第 '+p.phase+' 轮 · '+p.topic:'等待老师发起反馈';
    $('options').hidden=!p.id;
    $('extraPoll').hidden=!p.id;
    // 轮询时保留正在编辑的文字，切换题目或服务端确认修改时再回填。
    if(previous?.id!==p.id||previous?.question!==p.question||!p.live)$('questionDraft').value=p.question;
    if(previous?.id!==p.id)$('extraPoll').open=false;
    Array.from($('chooseLevel').children).forEach((b,i)=>b.setAttribute('aria-pressed',i===p.level));
    $('sendQuestion').hidden=!p.live;
    $('questionHelp').textContent=p.live?'老师可查看原文，可能投影展示。请勿填写姓名和联系方式。本轮结束前可修改或撤回。':'本轮已结束，老师仍可在进入下一轮前查看提问。';
    Array.from($('options').children).forEach((b,i)=>b.setAttribute('aria-pressed',i===p.choice));
    $('received').textContent=(demo?'彩排反馈单独显示。':'')+(!p.id?'留在当前页面，收到主题后即可选择。':
      !p.live?'本轮已结束。':p.choice===null?'匿名提交，每个会话只计一票。':'已收到「'+labels[p.choice]+'」，结束前可改选。');
    const id=(t?.id||'')+(t?.code||'')+(t?.other?'paired':'');
    if(id!==last&&t?.other&&!$('friends').open)tip(t.code?'组队成功，请打开组队窗口查看会合码。':quad?'四位组员已到齐，点「四人组队」确认。':'有同学与你技能互补，请打开「找搭子」。');
    if(last&&!t&&$('friends').open&&!working)tip('配对已结束，可以重新选择技能。');
    last=id;fix();
  }
  function save(){
    const t=data?.team;if(!t?.code)return;
    const cv=document.createElement('canvas');cv.width=1500;cv.height=900;
    const g=cv.getContext('2d'),r=g.createLinearGradient(0,0,1500,900);
    r.addColorStop(0,'#15435a');r.addColorStop(.52,'#0a1a37');r.addColorStop(1,'#473352');
    g.fillStyle=r;g.fillRect(0,0,1500,900);
    for(let i=1;i<525;i++){
      g.fillStyle='rgba(205,234,255,'+(.35+.3*Math.sin(i))+')';
      g.beginPath();g.arc((Math.sin(i*1023)+1)*750,(Math.sin(i*37)+1)*450,i%3*.75,0,2*Math.PI);g.fill();
    }
    function text(str,x,y,n,color='#ffffff'){g.fillStyle=color;g.font='600 '+n+'px "Microsoft YaHei",sans-serif';g.textAlign='center';g.fillText(str,x,y)}
    const quad=t.members.length===4;
    text((quad?'四 人 实 训':'星 光 搭 子')+'     /     '+t.code,750,127,47);
    t.members.forEach(([give,want],i)=>{
      const color=['#87eee2','#ffcd9d','#c4b6ff','#8dcaff'][i];
      const x=quad?240+340*i:480+i*540;
      g.strokeStyle=color+'88';g.lineWidth=2;
      for(let k=0;k<4;k++){g.beginPath();g.ellipse(x,431,(quad?84:110)+(quad?17:38)*k,(quad?165:200)+(quad?26:31)*k,i%2?-.7:.7,0,Math.PI*2);g.stroke()}
      text(data.skills[give],x,459,quad?64:78,color);text('想学 '+data.skills[want],x,551,32);
    });
    text('✦',750,457,quad?48:71);text(quad?'四种视角，一起完成一次创作。':'你教我一招，我陪你多走一步。',750,792,39);
    artwork(cv,'星光搭子-'+t.code,'组队纪念卡');
  }
  function artwork(canvas,name,title){
    const a=$('link'),uri=canvas.toDataURL('image/png');a.download=name+'.png';a.href=uri;
    $('fullImage').src=uri;$('fullImage').alt=title;$('imageLabel').textContent=title;
    if(matchMedia('(pointer:coarse)').matches&&/iPhone|iPad|iPod|Android/i.test(navigator.userAgent))$('download').showModal();
    else a.click();
  }
  // 星号由主持端签发，昵称和寄语仅在本机写入纪念图。无需再上传或联网。
  function star(signal,model){
    const button=$('starCard');button.hidden=false;
    const id=signal.demo?'彩排星光':'第 '+signal.id+' 颗星';
    button.lastChild.textContent=signal.demo?'保存彩排纪念卡':'保存 '+signal.id+' 号星光纪念卡';
    button.onclick=()=>{
      const canvas=Paint.surface(1500),g=canvas.getContext('2d');
      const color=model.palette.main,accent=model.palette.accent;
      const bg=g.createLinearGradient(0,0,1500,900);
      bg.addColorStop(0,'#06172f');bg.addColorStop(1,'#132550');g.fillStyle=bg;g.fillRect(0,0,1500,900);
      const n=signal.id||1;
      let seed=n+913;
      const random=()=>((seed=Math.imul(48271,seed)>>>0)/4294967296);
      const halo=(x,y,size,c)=>{
        const spot=g.createRadialGradient(x,y,0,x,y,size);
        spot.addColorStop(0,c+'ca');spot.addColorStop(.3,c+'63');spot.addColorStop(1,c+'00');
        g.fillStyle=spot;g.fillRect(x-size,y-size,2*size,2*size);
      };
      halo(1210,240,675,color);halo(690,960,520,accent);
      for(let i=0;i<510;i++){
        const x=1500*random(),y=900*random(),r=.4+random()*1.7;
        disc(g,x,y,r,x<730?'#d2e4fa62':'#ecfbffb0');
      }
      g.save();g.translate(1080,399);g.rotate(-.42);g.strokeStyle='#ccfcff5e';g.lineWidth=1.45;
      for(let i=0;i<5;i++){
        g.beginPath();g.ellipse(0,0,169+i*59,67+i*48,i*.08,0,Math.PI*2);g.stroke();
        const t=random()*Math.PI*2;
        disc(g,(169+i*59)*Math.cos(t),(67+i*48)*Math.sin(t),5+i,'#efffff');
      }
      g.restore();halo(1080,399,157,'#d6f5ff');
      g.fillStyle='#ffefc8';g.shadowColor='#fffab6';g.shadowBlur=30;
      g.beginPath();for(let i=0;i<8;i++){
        const t=i*Math.PI/4,r=i%2===0?73:17;g.lineTo(1080+r*Math.sin(t),399+r*Math.cos(t))
      }g.closePath();g.fill();g.shadowBlur=0;
      const date=new Date(signal.time*1000);
      function text(value,x,y,size,fill='#ffffff',width=1150){
        g.fillStyle=fill;g.font='600 '+size+'px "Microsoft YaHei",sans-serif';g.fillText(value,x,y,width);
      }
      text('星  绘  共  创    /    '+id,100,133,35,'#adf3ec');
      text(model.name,96,355,105,'white',700);
      text('我也点亮了这片星空',100,455,56,'#d9efff');
      const motto=Array.from(model.motto);
      [motto.slice(0,16),motto.slice(16)].forEach((a,i)=>text(a.join(''),100,578+i*60,34,'#dcf3ff',665));
      g.fillStyle='#c7e9ff66';g.fillRect(100,724,1300,2);
      text(model.style.name+'    /    '+model.palette.name,100,811,31,'#a8f5e4');
      g.textAlign='right';text(date.getFullYear()+'  ·  '+(date.getMonth()+1)+'  ·  '+date.getDate(),1400,811,31);
      artwork(canvas,'星绘纪念卡-'+(signal.id||'彩排'),'我的星号纪念卡');
    };
  }
  return {init,network,sync,star,active:()=>!!(data?.team&&!data.team.code||$('opinions').open||$('friends').open)};
})();

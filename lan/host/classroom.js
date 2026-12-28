'use strict';
// 大屏默认只展示汇总和技能组合。提问只由教师主动查看，彩排不进报表。
const Classroom=(()=>{
  const $=id=>document.getElementById(id), show=(id,b)=>{$(id).hidden=!b};
  const options=['掌握了','基本理解','希望再讲','没听懂'];
  const colors=['#87f0ce','#88c7ff','#ffcc80','#ff959f'];
  const total=a=>a.reduce((x,y)=>x+y,0);
  const percentage=(v,n)=>n?Math.round(v*100/n)+'%':'—';
  const modes=['stars','pairs','poll'];
  let mode='stars',s,prev='',edit=false,send,busy=false,tip;
  let loadQuestions,current=null,version=0;
  function init(action,notice,ask,getQuestions){
    loadQuestions=getQuestions;
    $('morePoll').onclick=()=>{
      clearQuestions();
      $('pulseDetails').showModal();
    };
    $('pulseDetails').addEventListener('close',clearQuestions);
    $('readQuestions').onclick=readQuestions;
    document.addEventListener('visibilitychange',()=>{if(document.hidden)clearQuestions()});
    const change=size=>{
      if(!s||busy||size===s.classroom.teamSize)return;
      const from=s.classroom.teamSize, round=s.round;
      const apply=async()=>{
        if(busy)return;
        busy=true;
        try{await send({command:'teamMode',round,size,from})}finally{busy=false}
      };
      if(Object.values(s.classroom.teams).some(t=>t.links.length||t.waiting))
        ask('切换到'+(size===4?'四人实训':'双人互助')+'？','切换会结束现有组队并清空等待队列。请队员先保存纪念卡。投票和星绘保留。','切换组队方式',apply);
      else apply();
    };
    $('duos').onclick=()=>change(2);
    $('quads').onclick=()=>change(4);
    send=action;tip=notice;
    modes.forEach(name=>$(name+'View').onclick=()=>switchTo(name));
    $('artView').onclick=()=>{if(s)Mosaic.open()};
    $('startPoll').onclick=()=>control('poll');
    $('finishPoll').onclick=()=>control('closePoll');
    $('againPoll').onclick=()=>control('again');
    $('nextPoll').onclick=()=>{edit=true;paint();$('topic').focus();$('topic').select()};
    $('goBack').onclick=()=>{edit=false;paint()};
    $('topic').onkeydown=e=>{if(!e.isComposing&&e.key==='Enter')control('poll')};
    $('excelPoll').onclick=()=>report(false);
    $('printPoll').onclick=()=>report(true);
    addEventListener('afterprint',clearReport);
    addEventListener('beforeprint',clearQuestions);
    options.forEach((name,i)=>{
      const el=document.createElement('div');el.style.setProperty('--key',colors[i]);
      el.innerHTML='<span>'+name+'</span><b></b><small></small><i></i>';
      $('tally').append(el);
    });
  }
  function clearReport(){
    $('report').classList.remove('ready');
    $('report').replaceChildren();
  }
  function clearQuestions(){
    version++;
    $('questionList').replaceChildren();
    show('questionList',false);
    $('readQuestions').setAttribute('aria-expanded','false');
    $('readQuestions').disabled=false;
    $('readQuestions').textContent='查看本轮提问';
  }
  async function readQuestions(){
    if(!$('questionList').hidden)return clearQuestions();
    if(!current||!$('pulseDetails').open)return;
    const pending=++version;
    $('readQuestions').disabled=true;
    $('readQuestions').textContent='正在读取…';
    try{
      const {questions}=await loadQuestions(current);
      if(pending!==version||!$('pulseDetails').open)return;
      const entries=questions.map(text=>{
        const li=document.createElement('li');li.textContent=text;li.dir='auto';return li;
      });
      $('questionList').replaceChildren(...entries);
      show('questionList',true);
      $('readQuestions').setAttribute('aria-expanded','true');
      $('readQuestions').textContent='收起原文';
    }catch(error){
      if(pending!==version)return;
      clearQuestions();tip(error.message||'暂时无法查看提问，请重试。');
    }finally{if(pending===version)$('readQuestions').disabled=false}
  }
  function extras(p,demo){
    const e=demo?p.demoExtra:p.extra;
    const key={id:p.id,round:s.round,scope:demo?'demo':'live',revision:e.revision};
    if(!current||Object.keys(key).some(k=>current[k]!==key[k]))clearQuestions();
    current=key;
    $('morePoll').textContent='提问 '+e.asked+' · 难度 '+total(e.levels);
    $('morePoll').setAttribute('aria-label','匿名提问 '+e.asked+' 条，难度评价 '+total(e.levels)+' 份。查看汇总');
    $('pulseCaption').textContent=(demo?'彩排预览 · ':'')+'第 '+p.phase+' 轮 · '+p.topic;
    $('levels').querySelectorAll('strong').forEach((node,i)=>node.textContent=e.levels[i]);
    $('askCount').textContent='匿名提问 · '+e.asked+' 条';
    $('remindScreen').textContent=e.asked?'原文会显示在这块屏幕上，请先暂停投影。进入下一轮后只保留汇总。':
      p.live?'同学可在「课堂反馈」下方展开「难度与匿名提问」。':'本轮没有收到提问。';
    show('readQuestions',e.asked>0);
  }
  function switchTo(name){
    mode=name;
    modes.forEach(k=>$(k+'View').setAttribute('aria-pressed',k===name));
    document.querySelector('.show').hidden=name!=='stars';
    show('activity',name!=='stars');show('teamPanel',name==='pairs');show('pollPanel',name==='poll');
    paint();
  }
  async function control(command){
    if(!s||busy)return;
    const topic=$('topic').value.trim();
    if(command==='poll'&&!topic){$('topic').focus();return tip('先输入本次反馈的主题。')}
    busy=true;
    try{await send({command,round:s.round,id:s.classroom.poll.id,topic})}
    finally{busy=false}
  }
  function sync(next){
    const p=next.classroom.poll;
    if(next.round!==s?.round||s?.classroom.poll.id!==p.id){
      edit=false;current=null;clearReport();clearQuestions();$('pulseDetails').close();
    }
    s=next;
    $('pollView').classList.toggle('inSession',p.live);
    const sig=JSON.stringify([s.round,s.open,s.device.ip,s.classroom]);
    if(sig!==prev){prev=sig;paint()}
  }
  function paint(){
    if(!s||mode==='stars')return;
    const c=s.classroom,p=c.poll;
    // 彩排预览仅在没有正式数据时展示。
    const demo=mode==='pairs'?(!c.teams.live.links.length&&!c.teams.live.waiting&&!!(c.teams.demo.links.length||c.teams.demo.waiting)):
      !total(p.counts)&&!total(p.before?.counts||[])&&!p.extra.asked&&!total(p.extra.levels)&&
      !!(total(p.demo)||total(p.before?.demo||[])||p.demoExtra.asked||total(p.demoExtra.levels));
    $('connectionLabel').textContent=(demo?'彩排预览 · 不计入报表':s.device.ip==='127.0.0.1'?'本机彩排':s.open?'现场开放':'已暂停互动')+
      (mode==='poll'&&p.id&&!edit?'　/　第 '+p.phase+' 轮 · '+(p.live?'收集中':'已结束'):'');
    $('connectionLabel').classList.toggle('practice',demo||s.device.ip==='127.0.0.1'||!s.open);
    if(mode==='pairs'){
      const {links,waiting}=demo?c.teams.demo:c.teams.live;
      const quad=c.teamSize===4;
      $('duos').setAttribute('aria-pressed',!quad);
      document.querySelector('#teamPanel .lead').textContent='手机点「'+(quad?'四人组队':'找搭子')+'」，选一项会的，再选一项想学的。';
      $('quads').setAttribute('aria-pressed',quad);
      $('queue').textContent=waiting;$('mates').textContent=links.length;
      $('teamHelp').textContent=links.length?'光轨连接同组同学的技能。会合码只在组员设备上显示。':quad?'每四人组成一组，优先组合互补技能。四人全部确认后连线。':'优先匹配能互相教对方的同学，双方确认后连线。';
      drawPairs(links,c.skills);
      return;
    }
    const start=!p.id||edit;
    show('topicEdit',start);show('startPoll',start);show('goBack',edit);show('subject',!start);
    show('finishPoll',p.live);show('againPoll',!start&&!p.live&&p.phase===1);
    show('nextPoll',!start&&!p.live);
    show('excelPoll',!start);show('printPoll',!start);show('morePoll',!start);
    if(!start)extras(p,demo);
    $('subject').textContent=p.topic;
    const a=start?[0,0,0,0]:demo?p.demo:p.counts,n=total(a);
    const before=!start&&p.before?p.before[demo?'demo':'counts']:null;
    $('responses').firstElementChild.textContent=n;
    $('responses').lastElementChild.textContent=demo?'份彩排反馈':'份反馈';
    $('pollHint').textContent=start?'发起后，在手机或彩排页点「课堂反馈」匿名作答。':
      (before?'首轮 '+total(before)+' 份 · 本轮 '+n+' 份　':'')+(p.live?'每个会话计一票，可随时改选。':p.phase===1?'这一轮已结束。讲解后可以用相同主题再测一次。':'两轮反馈均已结束，可导出匿名汇总。');
    Array.from($('tally').children).forEach((el,i)=>{
      el.querySelector('b').textContent=a[i]+' 票';
      el.querySelector('small').textContent=(before?percentage(before[i],total(before))+' → ':'')+percentage(a[i],n);
      el.style.setProperty('--width',(n?100*a[i]/n:0)+'%');
    });
    drawCloud(a,n);
  }
  function drawCloud(a,n){
    const ctx=$('nebula').getContext('2d'),circle=Math.PI*2;
    ctx.clearRect(0,0,400,400);
    let angle=-Math.PI/2;
    ctx.lineWidth=9;ctx.strokeStyle='#9bd6ff35';ctx.beginPath();ctx.arc(200,200,145,0,circle);ctx.stroke();
    for(const [i,count] of a.entries()){
      if(!count)continue;
      const end=angle+circle*count/n,gap=Math.min(.012,(end-angle)*.1);
      // 不用人名和单票标签，用该选项的票数与占比着色。
      const aura=ctx.createRadialGradient(200,200,52,200,200,193);
      aura.addColorStop(0,colors[i]+'00');aura.addColorStop(.68,colors[i]+'39');aura.addColorStop(1,colors[i]+'00');
      ctx.fillStyle=aura;ctx.beginPath();ctx.moveTo(200,200);ctx.arc(200,200,193,angle,end);ctx.fill();
      ctx.strokeStyle=colors[i];ctx.shadowColor=colors[i];ctx.shadowBlur=18;
      ctx.beginPath();ctx.arc(200,200,145,angle+gap,end-gap);ctx.stroke();ctx.shadowBlur=0;
      for(let k=0;k<Math.min(count,200);k++){
        const t=angle+(k+.5)*(end-angle)/Math.min(count,200),r=165+28*((k*.618+i*.263)%1);
        const x=200+Math.cos(t)*r,y=200+Math.sin(t)*r,star=n<36?8:3;
        ctx.fillStyle=colors[i];ctx.beginPath();ctx.arc(x,y,2.3+k%3,0,circle);ctx.fill();
        ctx.fillRect(x-1,y-star,2,2*star);ctx.fillRect(x-star,y-1,2*star,2);
      }
      angle=end;
    }
    for(let i=0;i<60;i++){
      const t=i*circle/60;
      ctx.fillStyle='#ccf2ff99';ctx.fillRect(199+124*Math.cos(t),199+124*Math.sin(t),2.5,2.5);
    }
  }
  function drawPairs(links,skills){
    const g=$('constellation').getContext('2d'),pts=[[156,112],[358,61],[592,56],[799,118],[805,283],[594,343],[356,340],[142,275]];
    g.clearRect(0,0,960,405);g.lineCap='round';g.strokeStyle='#9ed3fc4a';g.lineWidth=1.6;
    for(const n of [1,.75,.5]){g.beginPath();g.ellipse(480,205,340*n,144*n,0,0,Math.PI*2);g.stroke()}
    const used=new Set();
    links.forEach((group,i)=>{
      const q=colors[i%4];g.strokeStyle=q;g.shadowColor=q;g.shadowBlur=12;g.lineWidth=3;
      const off=links.length===1?0:((i*37)%131-65);
      const cx=480+off,cy=205-off*.63;
      for(const skill of group){
        const [x,y]=pts[skill];used.add(skill);
        g.beginPath();g.moveTo(x,y);g.quadraticCurveTo((x+cx)*.5,(y+cy)*.5-17,cx,cy);g.stroke();
      }
      g.fillStyle=q;g.beginPath();g.arc(cx,cy,8,0,Math.PI*2);g.fill();
      g.fillStyle='white';g.beginPath();g.arc(cx,cy,4,0,Math.PI*2);g.fill();g.shadowBlur=0;
    });
    g.textAlign='center';g.textBaseline='middle';
    if(!links.length){
      g.fillStyle='#b6e6ff';g.font='500 25px "Microsoft YaHei",sans-serif';g.fillText('等待第一组搭子',480,205);
    }
    pts.forEach(([x,y],i)=>{
      const active=used.has(i);
      g.fillStyle=active?'#b9fff0':'#0a2343';g.strokeStyle=active?'#a8f9ea':'#91bfe387';g.lineWidth=2;
      g.beginPath();g.ellipse(x,y,83,39,0,0,Math.PI*2);g.fill();g.stroke();
      g.font='600 27px "Microsoft YaHei",sans-serif';g.fillStyle=active?'#09284a':'#edfaff';g.fillText(skills[i],x,y);
      if(active){
        g.fillStyle='#fff9d6';g.shadowColor='#ffe399';g.shadowBlur=14;
        g.beginPath();for(let j=0;j<8;j++){
          const t=Math.PI*j/4,r=j%2===0?17:5;g.lineTo(x+62+Math.cos(t)*r,y-25+Math.sin(t)*r)
        }g.closePath();g.fill();g.shadowBlur=0;
      }
    });
  }
  function report(print){
    const p=s.classroom.poll,rows=[...p.logs,p].map(v=>[v.topic,v.phase,...v.counts,total(v.counts),v.live?'收集中':'已结束',...v.extra.levels,v.extra.asked]);
    const header=['反馈主题','轮次',...options,'合计','状态','偏易','适中','偏难','提问数'];
    if(!print){
      const blob=KmBatchFiles.excel(rows,{...header},'课堂星云');
      const a=document.createElement('a');a.href=URL.createObjectURL(blob);a.download='课堂星云-匿名汇总.xlsx';a.click();setTimeout(()=>URL.revokeObjectURL(a.href),30000);
      return;
    }
    const node=(type,text)=>{const el=document.createElement(type);el.textContent=text;return el};
    const root=$('report'),table=document.createElement('table'),summary=document.createElement('div');
    summary.className='summary';
    const compare=p.before?.counts;
    const metrics=[
      ['本轮收到反馈',a=>total(a)+' 份'],
      ['掌握了',a=>percentage(a[0],total(a))],
      ['希望再讲或没听懂',a=>(a[2]+a[3])+' 票']
    ];
    for(const [title,fmt] of metrics){
      const item=node('div',title);
      item.append(node('strong',fmt(p.counts)),node('small',compare?'首轮　'+fmt(compare):'第 1 轮'));
      summary.append(item);
    }
    const head=table.createTHead().insertRow();
    header.forEach(value=>head.append(node('th',value)));
    const body=table.createTBody();
    rows.forEach(values=>{const row=body.insertRow();values.forEach(value=>{row.insertCell().textContent=value})});
    root.replaceChildren(node('h2','课堂星云 · 学习反馈'),
      node('p',new Date().toLocaleString('zh-CN')+'　按会话计票，保留最近 20 轮。难度与提问独立选填，汇总不含原文和彩排。'),
      node('h3',p.topic),summary,node('h3','各轮反馈明细'),table);
    root.classList.add('ready');
    window.print();
  }
  function stop(){current=null;clearReport();clearQuestions();$('pulseDetails').close();switchTo('stars');$('modes').querySelectorAll('button').forEach(el=>el.disabled=true)}
  return {init,sync,stop};
})();

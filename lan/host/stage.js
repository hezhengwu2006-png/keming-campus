'use strict';
(()=>{
 const $=id=>document.getElementById(id);
 const names={teal:'墨青',blue:'夜蓝',celadon:'海盐青瓷',orange:'琥珀',green:'松墨',ink:'玄石',plum:'绛紫',sakura:'樱粉'};
 const styles={night:'星野',orbit:'星轨',hills:'云山',city:'霓城',sound:'音潮',classic:'印记'};
 let firstDemo=location.search==='?rehearse=1';
 let snapshot=null,sequence=0,stopped=false,qrUrl='',notice,flash,confirmAction=null,attempt=0;
 function time(){
   const d=new Date(),two=v=>String(v).padStart(2,'0');
   $('clock').textContent=two(d.getHours())+':'+two(d.getMinutes())+':'+two(d.getSeconds());
 }
 time();setInterval(time,1000);
 const show=($el,b)=>{$el.hidden=!b};
 function tip(message){
   clearTimeout(notice);const top=document.querySelector('dialog[open]')||document.body;
   top.append($('toast'));$('toast').textContent=message;show($('toast'),true);
   notice=setTimeout(()=>show($('toast'),false),3400);
 }
 function drawQR(canvas,link){
   const code=qrcode(0,'Q');code.addData(link,'Byte');code.make();
   const n=code.getModuleCount(),u=24,size=(n+8)*u;
   canvas.width=canvas.height=size;
   const g=canvas.getContext('2d');g.fillStyle='white';g.fillRect(0,0,size,size);g.fillStyle='#031832';
   for(let y=0;y<n;y++)for(let x=0;x<n;x++)if(code.isDark(y,x))g.fillRect((x+4)*u,(y+4)*u,u,u);
 }
 function displayCode(s){
   const url=s.address+'#'+s.pin;
   if(url!==qrUrl){
     drawQR($('qr'),url);drawQR($('bigger'),url);qrUrl=url;
     const pin=s.pin.slice(0,3)+' '+s.pin.slice(3);
     $('pin').textContent=$('bigPin').textContent=pin;
     $('address').textContent=$('bigUrl').textContent=s.address.slice(0,-1);
   }
   $('netTitle').textContent=$('largeNet').textContent=s.device.kind==='电脑热点'?'先连电脑热点，再用系统相机扫码':'手机和电脑连接同一 Wi-Fi';
   show($('access'),true);show($('condition'),false);
 }
 function inactive(title,text,link,network){
   show($('access'),false);show($('condition'),true);$('large').close();
   $('conditionTitle').textContent=title;$('conditionText').textContent=text;
   show($('tryLocal'),link);show($('recover'),network);
 }
 function event(star,demo){
   clearTimeout(flash);
   $('arrival').style.setProperty('--tint',Sky.hues[star.color]);
   $('arrtext').textContent=(demo?'彩排星光':'第 '+star.id+' 颗星')+'  ·  '+styles[star.style]+'  /  '+names[star.color];
   show($('arrival'),true);flash=setTimeout(()=>show($('arrival'),false),5400);
 }
 function render(s){
   const prev=snapshot;
   if(s.stopping){end();return}
   const local=s.device.ip==='127.0.0.1',ok=s.ready&&!s.pending;
   $('live').textContent=!ok?'正在切换网络':local?'本机彩排':s.open?'现场开放':'已暂停互动';
   $('state').classList.toggle('standby',local||!ok||!s.open);
   $('connection').textContent=local?'仅限此电脑':s.device.kind+'  ·  '+s.device.ip+(s.peer?'  ·  已有其他设备接入':'');
   $('peerCheck').textContent=local?'本机彩排模式，手机暂不能扫码。':s.peer?'当前网络已通过跨设备入场验证。':'本机服务就绪，等待另一台设备扫码验证。';
   $('peerCheck').classList.toggle('confirmed',!!s.peer);
   if(!ok)inactive('正在切换网络','请稍候，新的二维码会自动出现。',false,false);
   else if(local)inactive('本机彩排',s.error||'在这台电脑体验完整流程。连接可用的局域网后，即可开放扫码。',true,true);
   else if(!s.open)inactive('互动暂停','已入场的手机仍可制作、保存自己的名片。',false,false);
   else displayCode(s);
   for(const key of ['online','makers','total'])$(key).textContent=s[key];
   $('pause').textContent=s.open?'暂停':'恢复';
   const minutes=Math.max(0,Math.ceil((s.expires-s.now)/60));
   $('remaining').textContent=minutes+' 分钟';
   $('extend').disabled=minutes>=240;
   if(minutes<=10&&prev&&Math.ceil((prev.expires-prev.now)/60)>10)tip('还剩 10 分钟，可以在会场设置中延长。');
   const same=prev&&prev.round===s.round;
   const rehearsal=same&&s.demo&&s.demo.key!==prev.demo?.key;
   if(!same)show($('arrival'),false);
   else if(rehearsal)event(s.demo,true);
   else if(s.total>prev.total)event(s.stars[s.stars.length-1],false);
   Sky.sync(s,rehearsal);
   snapshot=s;
   Classroom.sync(s);
   Mosaic.sync(s);
   if(firstDemo&&ok){
     firstDemo=false;history.replaceState(null,'','/');
     toggleDemo({preventDefault(){}});
     if(!local)tip('已打开本机彩排。原先运行的手机入口仍然开放。');
   }
 }
 async function api(path,data){
   const abort=new AbortController(),timer=setTimeout(()=>abort.abort(),3600);
   try{
     const opts={cache:'no-store',credentials:'omit',signal:abort.signal};
     if(data)Object.assign(opts,{method:'POST',body:JSON.stringify(data),
       headers:{'Content-Type':'application/json','X-KM-Stage':'1','X-KM-Host':snapshot?.csrf||''}});
     const res=await fetch('/api/'+path,opts),body=await res.json();
     if(!res.ok)throw Error(body.error||'操作未完成');
     return body;
   }finally{clearTimeout(timer)}
 }
 let waiting=null;
 function schedule(delay=1000){clearTimeout(waiting);if(!stopped)waiting=setTimeout(poll,delay)}
 async function poll(){
   if(stopped)return;
   const id=++sequence;
   try{
     const s=await api('status');if(id!==sequence)return;
     attempt=0;render(s);
   }catch(e){
     if(id!==sequence||stopped)return;
     if(snapshot&&Date.now()>=snapshot.expires*1000){end();return}
     if(++attempt>=2){
       $('live').textContent='连接已中断';$('state').classList.add('standby');
       inactive('重新连接中','请检查启动窗口是否仍在运行，或重新双击“开启局域网展示”。',false,false);
     }
   }finally{if(id===sequence)schedule(attempt?2400:document.hidden?2200:900)}
 }
 let rehearsalFrame=null;
 function closeDemo(){
   show($('demoView'),false);
   document.querySelector('.entry').classList.remove('demoOn');
   document.querySelector('main').classList.remove('showDemo');
   $('rehearse').setAttribute('aria-pressed','false');
 }
 function toggleDemo(e){
   if(e.ctrlKey||e.metaKey||e.shiftKey||e.altKey||!snapshot||stopped)return;
   e.preventDefault();if(!$('demoView').hidden){closeDemo();return}
   if(!rehearsalFrame){
     const frame=document.createElement('iframe');
     frame.src='/try';frame.title='手机端彩排，不计入正式统计';
     $('bezel').append(frame);rehearsalFrame=frame;
   }
   show($('demoView'),true);document.querySelector('.entry').classList.add('demoOn');
   document.querySelector('main').classList.add('showDemo');
   $('rehearse').setAttribute('aria-pressed','true');
   if(innerWidth<761)$('demoView').scrollIntoView({block:'nearest'});
 }
 $('rehearse').onclick=$('tryLocal').onclick=toggleDemo;
 $('closeDemo').onclick=closeDemo;
 document.addEventListener('keydown',e=>{if(!e.defaultPrevented&&e.key==='Escape'&&!document.querySelector('dialog[open]'))closeDemo()});
 function end(){
   if(!$('mosaic').hidden)Mosaic.close();
   Classroom.stop();
   closeDemo();if(rehearsalFrame)rehearsalFrame.remove();
   stopped=true;clearTimeout(waiting);sequence++;
   document.querySelectorAll('dialog[open]').forEach(el=>el.close());
   $('live').textContent='展示结束';$('state').classList.add('standby');
   $('connection').textContent='手机入口已关闭';
   inactive('感谢参与','再次展示时，请重新双击“开启局域网展示”。',false,false);
   $('manage').disabled=true;show($('rehearse'),false);show($('arrival'),false);$('online').textContent='0';
   Sky.stop();
 }
 async function control(command,more={}){
   clearTimeout(waiting);sequence++;
   try{
     const s=await api('control',{command,...more});
     if(s.stopping){end();return}
     if(command==='switch')closeDemo();
     render(s);$('settings').close();
     const label={switch:'已提交切换，原入场码将失效',pause:'互动已暂停',resume:'互动已恢复',reset:'新的一场已开始',extend:'已延长展示时间',rotate:'入场码已更换'};
     tip(label[command]);
   }catch(e){tip('操作未完成，请检查启动窗口后重试。')}
   finally{schedule(360)}
 }
 function ask(title,msg,label,fn){
   $('askTitle').textContent=title;$('askText').textContent=msg;$('apply').textContent=label;
   confirmAction=fn;$('ask').showModal();
 }
 $('apply').onclick=()=>{$('ask').close();if(confirmAction)confirmAction();confirmAction=null};
 function describe(){
   const item=$('adapter').selectedOptions[0];
   $('netDetail').textContent=item?.dataset.name||'';
   $('switch').disabled=!item||item.value===snapshot?.device.ip;
 }
 let netCall=0;
 async function networks(){
   const id=++netCall;
   $('adapter').replaceChildren();$('adapter').disabled=true;$('switch').disabled=true;
   $('netDetail').textContent='正在读取网络…';
   try{
     const list=await api('networks');if(id!==netCall)return;
     $('adapter').disabled=false;
     for(const n of list.items){
       const opt=new Option(n.kind+'  ·  '+n.ip,n.ip,false,n.ip===snapshot?.device.ip);
       opt.dataset.name=n.name;$('adapter').add(opt);
     }
     describe();
   }catch(e){$('netDetail').textContent='读取失败，请点击刷新。';tip('未能刷新网络，请重试。')}
 }
 function manage(){
   if(!snapshot)return tip('请等大屏连接完成。');
   $('settings').showModal();networks();
 }
 $('manage').onclick=$('recover').onclick=manage;
 $('adapter').onchange=describe;$('refresh').onclick=networks;
 $('switch').onclick=()=>{
   const ip=$('adapter').value;
   ask('切换展示网络？','新入口只在选中的网络开放。星图保留，已连接的手机需要重新扫码。','切换',()=>control('switch',{ip}));
 };
 $('rotate').onclick=()=>ask('更换本场入场码？','旧码和手机连接、组队将失效。保留星图和反馈，重新入场后按新会话计票。','更换',()=>control('rotate'));
 $('reset').onclick=()=>ask('开始新的一场？','星图、反馈与组队都将清空，无法恢复。请先保存星图、海报和反馈报表。','开始新一场',()=>control('reset'));
 $('pause').onclick=()=>control(snapshot.open?'pause':'resume');
 $('extend').onclick=()=>control('extend');
 $('stop').onclick=()=>ask('结束展示？','手机和大屏都将断开，本场数据会被清理。请先保存星图、海报和反馈报表。','结束展示',()=>control('stop'));
 document.querySelectorAll('[data-close]').forEach(btn=>btn.onclick=()=>btn.closest('dialog').close());
 $('enlarge').onclick=()=>$('large').showModal();
 $('bigger').onclick=()=>$('large').close();
 $('copy').onclick=async()=>{
   try{await navigator.clipboard.writeText(snapshot.address);tip('已复制手机访问地址，入场码见大屏。')}
   catch{const range=document.createRange();range.selectNodeContents($('address'));getSelection().removeAllRanges();getSelection().addRange(range);tip('地址已选中，按 Ctrl + C 复制。')}
 };
 $('full').onclick=async()=>{
   try{if(document.fullscreenElement)await document.exitFullscreen();else await document.documentElement.requestFullscreen()}
   catch{tip('可按 F11 进入全屏显示。')}
 };
 document.addEventListener('fullscreenchange',()=>{
   $('full').title=document.fullscreenElement?'退出全屏':'全屏显示';
   $('full').setAttribute('aria-label',$('full').title);
 });
 $('memento').onclick=async()=>{
   if(!snapshot)return;
   try{
     const saved=stopped||snapshot.total<=snapshot.stars.length?snapshot:await api('keepsake');
     Sky.save(saved);
   }catch{tip('请确认本场仍在运行后再保存。')}
 };
 document.addEventListener('visibilitychange',()=>{if(!document.hidden)schedule(60)});
 Classroom.init(async data=>{
   if(stopped||!snapshot)return;
   clearTimeout(waiting);sequence++;
   try{render(await api('control',data))}
   catch(e){tip(e.message||'未能连接到会场。')}
   finally{schedule(360)}
 },tip,ask,input=>api('questions',input));
 poll();
})();

'use strict';
(()=>{
 const $=id=>document.getElementById(id),show=(id,b)=>{$(id).hidden=!b};
 const standalone=!!window.KM_PLATES, demo=!standalone&&location.pathname==='/try',storage='keming-stage-shelf-v1',session='stage-key',idList=['name','motto','major','group','number'];
 const quotes=['愿你奔赴山海，始终眼里有光。','越过一座山，又见一片星海。','以热爱为帆，去看更远的世界。','此刻的我，正在成为想成为的人。','今天也有认真地向前一步。','山有回音，路有远方。'];
 const icons={night:'<svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M10 3c.8 5.1 2.8 7.1 8 8-5.2.8-7.2 2.8-8 8-.8-5.2-2.8-7.2-8-8 5.2-.9 7.2-2.9 8-8Z"/><path d="M19 2v5m-2.5-2.5h5M19 16v6m-3-3h6"/></svg>',orbit:'<svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>',hills:'<svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="16" rx="3"/><path d="m4 18 5-5 3 3 4-4 4 4"/><circle cx="9" cy="9" r="1.5"/></svg>',city:'<svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9V5a2 2 0 0 1 2-2h4m6 0h4a2 2 0 0 1 2 2v4M3 15v4a2 2 0 0 0 2 2h4m6 0h4a2 2 0 0 0 2-2v-4M2 12h20M7 7h4m2 10h4"/></svg>',sound:'<svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7 0l3-3a5 5 0 1 0-7-7l-2 2m3 6a5 5 0 0 0-7 0l-3 3a5 5 0 0 0 7 7l2-2"/></svg>',classic:'<svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M5 3h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Zm3 0v18M12 8h5m-5 4h3"/></svg>'};
 let token='',round='',connected=false,inStudio=false,paused=false,photo='',style='night',color='blue',side=0;
 let draftId='',output=null,blobUrl='',confirmFn=null,renderCount=0,working=false,lastAttempt=null,warnTimer,sessionSeq=0,joinBusy=false;
 if(demo&&self!==top)document.body.classList.add('embed');
 const entry=location.hash.slice(1);
 if(location.hash&&!standalone)history.replaceState(null,'',location.pathname);
 if(!standalone)try{token=sessionStorage.getItem(session)||''}catch{}
 function setToken(s){
   token=s;sessionSeq++;
   try{if(s)sessionStorage.setItem(session,s);else sessionStorage.removeItem(session)}catch{}
 }
 function random(){
   const bytes=crypto.getRandomValues(new Uint8Array(12));
   return Array.from(bytes,c=>c.toString(16).padStart(2,'0')).join('');
 }
 function tell(s){
   clearTimeout(warnTimer);
   (document.querySelector('dialog[open]')||document.body).append($('toast'));
   $('toast').textContent=s;show('toast',true);
   warnTimer=setTimeout(()=>show('toast',false),3000);
 }
 function ask(q,text,fn){
   $('question').textContent=q;$('answer').textContent=text;confirmFn=fn;$('ask').showModal();
 }
 $('confirm').onclick=()=>{$('ask').close();if(confirmFn)confirmFn();confirmFn=null};
 document.querySelectorAll('[data-close]').forEach(el=>el.onclick=()=>el.closest('dialog').close());
 $('home').onclick=e=>{e.preventDefault();window.scrollTo(0,0)};
 function status(text,warn=false){$('status').textContent=text;$('status').classList.toggle('warn',warn)}
 function updateAction(){
   const enable=$('broadcast').checked&&connected&&!paused;
   $('action').textContent=enable?(demo?'生成名片并彩排':'生成名片并点亮'):'生成名片';
   const line=$('make').querySelector('.privacy');
   line.lastChild.textContent=standalone?'在这台设备上制作和保存，无需连接会场。':enable?'点亮时只发送模板和配色，不上传名片内容。':'本次仅制作名片，不向大屏发送星光。';
 }
 $('broadcast').onchange=updateAction;
 function network(ok,message=''){
   Activities.network(ok,paused);
   connected=ok;show('offline',!ok||paused);
   status(!ok?'暂时离线':paused?'暂停互动':demo?'本机彩排':'现场已连接',!ok||paused);
   $('why').textContent=message||(paused?'现场暂停互动，可继续制作和保存。':'会场连接中断，仍可保存已载入的名片。');
   show('resume',!ok);updateAction();
 }
 async function api(path,data){
   const ctrl=new AbortController(),timer=setTimeout(()=>ctrl.abort(),5500);
   try{
     const opts={method:'POST',cache:'no-store',credentials:'omit',signal:ctrl.signal,
       headers:{'Content-Type':'application/json','X-KM-Stage':'1'},body:JSON.stringify(data)};
     if(token&&path!=='join')opts.headers['X-KM-Session']=token;
     const res=await fetch('/api/'+path,opts),body=await res.json();
     if(!res.ok)throw Object.assign(Error(body.error||'请稍后再试。'),{code:res.status,body});
     return body;
   }catch(e){
     if(e.code&&e.body)throw e;
     throw Error('暂时连不上大屏，请检查 Wi-Fi 后重试。');
   }finally{clearTimeout(timer)}
 }
 function failed(e){
   if(e.code===401)setToken('');
   if(e.code===423){paused=true;network(true);return}
   if(!e.code||[401,410,503].includes(e.code))network(false,e.message);
 }
 let polling=false;
 async function pulse(){
   if(!token||joinBusy||document.hidden||polling)return;
   polling=true;
   const seq=sessionSeq;
   try{
     const signal=await api('pulse',{});
     if(sessionSeq!==seq)return;
     if(round&&round!==signal.round)tell('新的一场已经开始');
     round=signal.round;paused=!signal.open&&!demo;network(true);Activities.sync(signal.campus);
   }catch(e){if(seq===sessionSeq)failed(e)}
   finally{polling=false}
 }
 function openEditor(){
   inStudio=true;show('gate',false);show('studio',true);show('backToCard',true);
   if(!standalone&&!connected)network(false,'尚未连接会场，可以继续制作和保存名片。');
   paint();window.scrollTo(0,0);
 }
 async function enter(pin){
   if(joinBusy)return;
   joinBusy=true;$('enter').disabled=true;$('joinError').textContent='';
   $('explain').textContent='正在加入会场…';
   try{
     const data=await api('join',{pin,token});
     setToken(data.token);round=data.round;paused=false;network(true);Activities.sync(data.campus);
     openEditor();$('pin').value='';
   }catch(e){
     $('joinError').textContent=e.message;$('explain').textContent='输入大屏上的六位入场码';
     if(!inStudio)status('等待入场',true);
   }finally{joinBusy=false;$('enter').disabled=false}
 }
 $('join').onsubmit=e=>{e.preventDefault();enter($('pin').value.trim())};
 $('pin').oninput=()=>{$('pin').value=$('pin').value.replace(/[^0-9]/g,'').slice(0,6)};
 $('backToCard').onclick=openEditor;
 $('resume').onclick=async()=>{
   if(demo){enter('');return}
   if(token){await pulse();if(connected)return}
   show('gate',true);show('studio',false);$('explain').textContent='请看大屏，输入当前的六位入场码。';
   $('joinError').textContent='';$('pin').value='';$('pin').focus();
 };
 if(!standalone){
   Activities.init(demo,async (verb,params)=>{
     const seq=++sessionSeq;
     try{
       const state=await api(verb,{round,...params});
       if(seq===sessionSeq)Activities.sync(state.campus);
     }catch(e){failed(e);tell(e.message);if(e.code===409)pulse()}
   },pulse,tell);
   (function heartbeat(){setTimeout(()=>{pulse();heartbeat()},Activities.active()?1650:5200)})();
   document.addEventListener('visibilitychange',()=>{if(!document.hidden)pulse()});
   addEventListener('online',pulse);
   addEventListener('pagehide',()=>{
     if(!token)return;
     fetch('/api/bye',{method:'POST',credentials:'omit',keepalive:true,headers:{'X-KM-Stage':'1','Content-Type':'application/json','X-KM-Session':token},body:'{}'}).catch(()=>{});
   });
   addEventListener('pageshow',e=>{if(e.persisted)pulse()});
 }
 function data(){
   const v={style,color,photo};
   idList.forEach(id=>v[id]=$(id).value.trim());v.number=v.number.toUpperCase();
   return v;
 }
 function card(v){
   return {...v,name:v.name||'你的名字',major:v.major||'追光的人',majorTitle:v.major?'专业':'身份',motto:v.motto||quotes[0],
     style:KM.styles.find(s=>s.id===v.style)||KM.styles[0],palette:KM.palettes.find(p=>p.id===v.color)||KM.palettes[0],shared:!v.number};
 }
 async function paint(){
   const count=++renderCount,v=card(data());
   $('chosen').textContent=v.style.name+'  /  '+v.palette.name;$('hue').textContent=v.palette.name;
   $('renderError').textContent='';
   try{
     const current=await Promise.all([Paint.draw($('front'),v,0),Paint.draw($('back'),v,1)]);
     return current.every(Boolean)&&count===renderCount;
   }catch(e){
     if(count===renderCount)$('renderError').textContent='此模板尚未载入，请检查连接或换回刚才的配色。';
     return false;
   }
 }
 function face(n){
   side=n;$('card').classList.toggle('reverse',!!side);
   $('turn').setAttribute('aria-pressed',!!side);
   $('faceA').setAttribute('aria-pressed',!side);$('faceB').setAttribute('aria-pressed',!!side);
   $('flip').lastChild.textContent=side?'翻到正面':'翻到背面';
 }
 $('faceA').onclick=()=>face(0);$('faceB').onclick=()=>face(1);
 $('turn').onclick=$('flip').onclick=()=>face(1-side);
 function choices(){
   for(const btn of $('styles').children)btn.setAttribute('aria-pressed',btn.dataset.id===style);
   for(const btn of $('colors').children){
     btn.setAttribute('aria-pressed',btn.dataset.id===color);
     btn.firstElementChild.style.visibility=btn.dataset.id===color?'visible':'hidden';
   }
 }
 for(const item of KM.styles){
   const b=document.createElement('button');b.type='button';b.dataset.id=item.id;
   b.innerHTML=icons[item.id];b.append(document.createTextNode(item.name));
   b.onclick=()=>{style=item.id;choices();face(0);paint()};$('styles').append(b);
 }
 for(const p of KM.palettes){
   const b=document.createElement('button');b.type='button';b.dataset.id=p.id;
   b.title=p.name;b.setAttribute('aria-label',p.name);b.style.setProperty('--a',p.main);b.style.setProperty('--b',p.accent);
   b.innerHTML='<svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="m4 12 5 5L20 6"/></svg>';
   b.onclick=()=>{color=p.id;choices();paint()};$('colors').append(b);
 }
 idList.forEach(id=>$(id).addEventListener('input',()=>{$('makeError').textContent='';paint()}));
 $('shuffle').onclick=()=>{
   const current=quotes.indexOf($('motto').value);
   $('motto').value=quotes[(current+1)%quotes.length];paint();
 };
 $('number').addEventListener('invalid',()=>{$('more').open=true});
 function avatar(url){
   photo=url;show('avatar',!!url);show('remove',!!url);
   if(url)$('avatar').src=url;else $('avatar').removeAttribute('src');
 }
 let photoJob=0;
 $('remove').onclick=()=>{photoJob++;avatar('');$('photo').value='';$('uploadError').textContent='';paint()};
 $('photo').onchange=async()=>{
   const file=$('photo').files[0];if(!file)return;
   const current=++photoJob;$('photo').value='';$('uploadError').textContent='';
   if(file.size>12*1024*1024||!/^image\/(png|jpeg|webp|gif)$/.test(file.type)){
     $('uploadError').textContent='请选择 12 MB 内的 JPG、PNG、GIF 或 WebP 图片。';return;
   }
   const src=URL.createObjectURL(file);
   try{
     const img=new Image();img.src=src;await img.decode();if(current!==photoJob)return;
     const n=Math.min(img.width,img.height);if(!n)throw Error();
     const c=document.createElement('canvas');c.width=c.height=360;
     const g=c.getContext('2d');g.fillStyle='white';g.fillRect(0,0,360,360);
     g.drawImage(img,(img.width-n)/2,(img.height-n)/2,n,n,0,0,360,360);
     avatar(c.toDataURL('image/jpeg',.87));face(0);paint();
   }catch{$('uploadError').textContent='图片暂时无法打开，请换一张再试。'}
   finally{URL.revokeObjectURL(src)}
 };
 function result(title,detail,retry=false){
   $('result').textContent=title;$('detail').textContent=detail;show('retry',retry);
   show('editor',false);show('finished',true);$('title').textContent='名片已生成';
   face(0);window.scrollTo({top:0,behavior:'auto'});
 }
 async function send(event){
   show('starCard',false);
   $('retry').disabled=true;
   try{
     const signal=await api('star',event);
     Activities.star(signal,card(output));
     round=signal.round;paused=false;network(true);lastAttempt=null;
     result(signal.demo?'彩排星光已点亮':'你点亮了第 '+signal.id+' 颗星',
       signal.demo?'大屏将短暂显示彩排星光，不计入现场统计。':'看看大屏上的新星光。名片内容只留在你的设备。');
   }catch(e){
     failed(e);
     if(e.code===409){round=e.body.round;lastAttempt=null}
     result('你的名片已生成',e.message+' 你可以先保存图片。',true);
   }finally{$('retry').disabled=false}
 }
 function light(){
   lastAttempt=lastAttempt||{round,event:random(),style:output.style,color:output.color};
   return send(lastAttempt);
 }
 $('make').onsubmit=async e=>{
   e.preventDefault();if(working)return;
   if(!$('name').value.trim()){$('makeError').textContent='请输入名字或昵称。';$('name').focus();return}
   working=true;$('generate').disabled=true;$('makeError').textContent='';
   try{
     if(!await paint())return;
     show('starCard',false);output=data();lastAttempt=null;$('store').lastChild.textContent=draftId?'更新这张名片':'存到这台设备的名片夹';
     if($('broadcast').checked&&connected&&!paused){
       result('正在点亮星图','名片已经生成，正在连接大屏。');
       $('finished').querySelectorAll('button').forEach(b=>b.disabled=true);
       await light();
     }else result('你的名片已生成',standalone?'可以保存图片，也可以在「全息名片」里玩转光影。':'名片保留在本机，本次没有发送星光。',$('broadcast').checked);
   }finally{
     working=false;$('generate').disabled=false;$('finished').querySelectorAll('button').forEach(b=>b.disabled=false);
   }
 };
 $('retry').onclick=async()=>{
   if(working||!output)return;
   if(!token){$('resume').click();return}
   working=true;
   try{
     if(!connected||paused)await pulse();
     if(connected&&!paused)await light();
     else tell(paused?'会场暂时暂停互动。':'请先恢复连接。');
   }finally{working=false}
 };
 async function save(n){
   if(!output)return;
   try{
     const image=await Paint.png(card(output),n);
     if(blobUrl)URL.revokeObjectURL(blobUrl);blobUrl=URL.createObjectURL(image);
     const faceName=['正面','背面','双面'][n];
     $('fullImage').src=blobUrl;$('fullImage').alt='名片图片';$('link').href=blobUrl;
     $('imageLabel').textContent='保存'+faceName+'图片';
     $('link').download='我的名片-'+faceName+'.png';$('download').showModal();
   }catch{tell('图片生成失败，请重试。')}
 }
 $('save').onclick=()=>save(2);$('saveFront').onclick=()=>save(0);$('saveBack').onclick=()=>save(1);
 $('download').addEventListener('close',()=>{
   if(blobUrl){const url=blobUrl;setTimeout(()=>URL.revokeObjectURL(url),60000);blobUrl=''}
   $('fullImage').removeAttribute('src');$('link').removeAttribute('href');
 });
 function edit(){
   output=null;lastAttempt=null;show('editor',true);show('finished',false);
   $('title').textContent='我的星光名片';face(0);openEditor();
 }
 function restore(v={}){
   draftId=v.id||'';photoJob++;avatar(v.photo||'');style=v.style||'night';color=v.color||'blue';
   idList.forEach(id=>$(id).value=v[id]||'');$('motto').value=v.motto||quotes[0];
   $('more').open=false;$('makeError').textContent='';$('uploadError').textContent='';choices();edit();
 }
 $('edit').onclick=()=>{if(!working)edit()};$('another').onclick=()=>{if(!working)restore()};
 function getShelf(){
   try{
     const list=JSON.parse(localStorage.getItem(storage)||'[]');
     return Array.isArray(list)?list.filter(v=>v&&typeof v.id==='string'&&/^[a-f0-9]{24}$/.test(v.id)&&
       idList.every(id=>typeof v[id]==='string'&&v[id].length<60)&&(!v.photo||typeof v.photo==='string'&&v.photo.startsWith('data:image/jpeg;base64,'))&&
       KM.styles.some(s=>s.id===v.style)&&KM.palettes.some(p=>p.id===v.color)).slice(0,12):[];
   }catch{return []}
 }
 function setShelf(list){
   try{localStorage.setItem(storage,JSON.stringify(list));return true}
   catch{tell('浏览器存储不可用，请直接保存图片。');return false}
 }
 $('store').onclick=()=>{
   if(!output)return;
   const list=getShelf().filter(v=>v.id!==draftId);
   if(list.length>=12){tell('名片夹已满，请先移除一张旧名片。');return}
   const id=draftId||random();list.unshift({...output,id});
   if(setShelf(list)){draftId=id;$('store').lastChild.textContent='已存到这台设备';tell('已保存，可在右上角名片夹里修改。')}
 };
 function fillShelf(){
   const list=getShelf(),root=$('myCards');root.replaceChildren();
   if(!list.length){
     const p=document.createElement('p');p.textContent='还没有保存的名片。生成后可选择存到这里。';root.append(p);
   }
   for(const item of list){
     const row=document.createElement('div'),select=document.createElement('button'),remove=document.createElement('button');
     row.className='saved';const pic=Paint.surface(300);
     Paint.draw(pic,card(item)).catch(()=>pic.remove());
     select.append(pic,document.createTextNode(item.name+' · 修改'));
     select.onclick=()=>{
       const load=()=>{$('shelf').close();restore(item)};
       if(inStudio&&$('name').value.trim()&&draftId!==item.id)ask('打开另一张名片？','当前未保存的修改将被替换。',load);else load();
     };
     remove.textContent='删除';remove.onclick=()=>ask('从名片夹删除？','只会删除这台设备上保存的这一张，已下载的图片不受影响。',()=>{
       if(setShelf(getShelf().filter(v=>v.id!==item.id))){if(draftId===item.id)draftId='';fillShelf()}
     });
     row.append(select,remove);root.append(row);
   }
 }
 $('collection').onclick=()=>{if(working)return;fillShelf();$('shelf').showModal()};
 async function init(){
   $('motto').value=quotes[0];choices();
   if(standalone){
     $('broadcast').checked=false;
     $('shelf').querySelector('p').textContent='最多保存 12 张，换设备或清理浏览器数据前请另存图片。';
     status('离线制卡');updateAction();openEditor();return;
   }
   if(demo||/^[0-9]{6}$/.test(entry)){await enter(entry);return}
   if(token){
     await pulse();if(connected){openEditor();return}
   }
   status('等待入场',true);
 }
 init();
})();

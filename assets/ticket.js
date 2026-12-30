/* 指尖作曲。图像、声音、乐谱共享同一组音符，昵称不写入本地存储。 */
(() => {
  'use strict';
  const $=id=>document.getElementById(id),N=window.KMNotes,R=window.KMTicketArt;
  const dialog=$('ticketDialog'), name=$('ktName'), voice=$('ktVoice'), tempo=$('ktTempo');
  const art=$('ktImage'), path=$('ktPath'), readout=$('ktNotes'), play=$('ktPlay');
  const message=$('ktStatus'), initial=message.textContent, undo=$('ktUndo');
  const scenes=Array.from(document.querySelectorAll('#ticketStudio [data-scene]'));
  const history=[],motion=window.matchMedia('(prefers-reduced-motion: reduce)');
  let mode='auto',theme='midnight',drag=null,playing=false,frame=0,light=-1,request=0,warm=false;
  const label=()=>name.value.trim().replace(/\s+/g,' ')||'星空旅人';
  const setting=()=>({name:label(),theme,score:N.read([mode,voice.value,tempo.value].join('.'),label())});
  const say=(text=initial,error=false)=>{message.textContent=text;message.classList.toggle('kt-error',error)};
  const clamp=(min,v,max)=>Math.max(min,Math.min(v,max));
  function valid(){
    if(/[\u0000-\u001f<>@]|[0-9]{5,}/.test(name.value)||Array.from(label()).length>12){
      say('请填写不超过 12 个字的昵称，避免填写学号或联系方式。',true);name.focus();return false;
    }
    return true;
  }
  function draw(active=-1,train=1010){
    const s=setting();
    R.render(art,s,active,train);warm=true;
  }
  function outline(active=-1){
    const notes=setting().score.notes;
    for(let i=0;i<8;i++){
      const n=notes[i],control=path.children[i],digit=readout.children[i];
      digit.textContent=n;digit.classList.toggle('on',active===i);
      control.setAttribute('aria-valuenow',n);control.setAttribute('aria-valuetext',N.labels[n-1]);
    }
    undo.disabled=history.length===0;
  }
  function refresh(active=-1){draw(active);outline(active)}
  function reset(){
    playing=false;cancelAnimationFrame(frame);light=-1;
    play.textContent='发车试听';play.setAttribute('aria-pressed','false');
    if(warm)refresh();
  }
  function stop(){
    request++;N.stop();if(playing)reset();
  }
  function push(){
    if(history[history.length-1]!==mode)history.push(mode);
    if(history.length>32)history.shift();
  }
  function sound(pitch){
    N.touch(pitch,voice.value).catch(()=>say('暂时无法发声，仍可保存乐票。',true));
  }
  function replace(start,a,end,b){
    const tones=Array.from(setting().score.notes),dist=Math.abs(end-start);
    for(let i=0;i<=dist;i++){
      const k=start+Math.sign(end-start)*i;
      tones[k]=String(dist?Math.round(a+(b-a)*i/dist):b);
    }
    mode=tones.join('');refresh(end);sound(b);
    say('已手绘旋律。可继续拖动星星，或点「发车试听」。');
  }
  function position(e){
    const box=art.getBoundingClientRect();
    const x=(e.clientX-box.left)*1500/box.width,y=(e.clientY-box.top)*900/box.height;
    return {i:clamp(0,Math.round((x-R.px(0))/(R.px(1)-R.px(0))),7),n:clamp(1,Math.round((R.py(1)-y)/48)+1,8)};
  }
  function pen(e){
    if(!drag||drag.id!==e.pointerId)return;
    const {i,n}=position(e);
    if(i===drag.i&&n===drag.n)return;
    replace(drag.i,drag.n,i,n);drag.i=i;drag.n=n;
  }
  path.addEventListener('pointerdown',e=>{
    if(drag||!e.isPrimary||e.button!==0)return;
    e.preventDefault();stop();push();
    const {i,n}=position(e);drag={id:e.pointerId,i,n};
    path.setPointerCapture(e.pointerId);replace(i,n,i,n);
  });
  // 明确接管画布内的划线，防止触摸浏览器把下一次快速轻点当作中止惯性滚动。
  path.addEventListener('touchmove',e=>{if(drag&&e.cancelable)e.preventDefault()},{passive:false});
  path.addEventListener('pointermove',pen);
  for(const end of ['pointerup','pointercancel','lostpointercapture'])path.addEventListener(end,e=>{
    if(drag?.id!==e.pointerId)return;
    if(end==='pointerup')pen(e);
    drag=null;refresh();
  });
  for(let i=0;i<8;i++){
    const handle=document.createElement('div');
    handle.tabIndex=0;handle.setAttribute('role','slider');
    handle.setAttribute('aria-label','第 '+(i+1)+' 拍音高');handle.setAttribute('aria-orientation','vertical');
    handle.setAttribute('aria-valuemin','1');handle.setAttribute('aria-valuemax','8');
    handle.addEventListener('keydown',e=>{
      if(!['ArrowUp','ArrowDown','ArrowLeft','ArrowRight','Home','End',' '].includes(e.key))return;
      e.preventDefault();
      if(e.key==='ArrowRight'||e.key==='ArrowLeft'){path.children[clamp(0,i+(e.key==='ArrowRight'?1:-1),7)].focus();return}
      stop();
      const n=Number(setting().score.notes[i]);
      if(e.key===' '){sound(n);return}
      push();replace(i,n,i,e.key==='Home'?1:e.key==='End'?8:clamp(1,n+(e.key==='ArrowUp'?1:-1),8));
    });
    handle.addEventListener('blur',()=>{if(!playing&&warm)refresh()});
    path.append(handle);readout.append(document.createElement('span'));
  }
  name.addEventListener('input',()=>{stop();refresh();say(mode==='auto'?'已按昵称作曲。也可以在星空上画出你的旋律。':'昵称已更新，手绘旋律保留。')});
  for(const item of [tempo,voice])item.addEventListener('change',()=>{stop();refresh();say()});
  $('ktAuto').addEventListener('click',()=>{stop();if(mode!=='auto')push();mode='auto';refresh();say('已根据当前昵称生成八个音。')});
  undo.addEventListener('click',()=>{stop();mode=history.pop()||'auto';refresh();say('已撤销上一次改动。')});
  for(const button of scenes)button.addEventListener('click',()=>{
    stop();theme=button.dataset.scene;
    scenes.forEach(b=>b.setAttribute('aria-pressed',String(button===b)));
    refresh();
  });
  play.addEventListener('click',async()=>{
    if(playing){stop();return}
    stop();const id=request,track=N.song([setting().score.raw]);
    playing=true;play.textContent='停止播放';play.setAttribute('aria-pressed','true');say();
    let origin=0,prev=0;
    function animate(t){
      if(!playing||id!==request)return;
      if(t-prev>=32){
        const ratio=clamp(0,(t-origin)/1000/(track.beat*7),1.3);
        draw(light,111+1278*ratio);prev=t;
      }
      frame=requestAnimationFrame(animate);
    }
    try{
      const started=await N.play(track,step=>{
        if(id!==request)return;
        light=step.k;outline(light);
        if(motion.matches){draw(light);return}
        if(!origin){origin=performance.now();frame=requestAnimationFrame(animate)}
      },reset);
      if(!started&&id===request)reset();
    }catch{reset();say('当前浏览器无法发声，请检查播放权限。',true)}
  });
  $('ktSave').addEventListener('click',()=>{
    if(!valid())return;
    stop();const item=setting();refresh();
    const check=KMReader.auto(art.getContext('2d').getImageData(0,0,art.width,art.height));
    if(check?.raw!==item.score.raw){say('乐谱校验失败，请重新绘制。',true);return}
    art.toBlob(blob=>{
      if(!blob){say('生成图片失败。请换用支持 PNG 导出的浏览器。',true);return}
      N.download(item.name+'-手绘乐票.png',blob);say('乐票已生成，点阵校验通过。在「纸卡听谱」中选择这张 PNG 即可重播。');
    },'image/png');
  });
  $('ktJoin').addEventListener('click',()=>{
    if(!valid())return;
    if(!name.value.trim()){say('先取一个昵称，再加入合奏。',true);name.focus();return}
    stop();
    const item=setting(), event=new CustomEvent('ticketjoin',{cancelable:true,detail:{name:item.name,music:item.score.raw}});
    if(!document.dispatchEvent(event)){
      say('已满 60 人，请先腾出一个位置。',true);return;
    }
    dialog?.close();say(item.name+' 已加入合奏。');
  });
  // 使用与合奏相同的本地合成器。导出完成后留在播放器，由本人决定是否下载。
  const reel=$('ktReel'), report=$('ktReport'), close=$('ktCancel'), filmBtn=$('ktMovie');
  const video=$('ktPreview'), screen=$('ktScreen'), save=$('ktGetMovie'), bar=$('ktProgress');
  let screenURL='', controller=null;
  function release(){
    if(controller)controller.abort();
    controller=null;video.pause();video.removeAttribute('src');video.load();
    if(screenURL)URL.revokeObjectURL(screenURL);
    screenURL='';save.removeAttribute('href');save.removeAttribute('download');
    save.hidden=true;video.hidden=true;screen.hidden=false;
  }
  if(window.KMMovie?.format()){
    filmBtn.hidden=false;filmBtn.parentElement.classList.add('kt-has-film');
    filmBtn.addEventListener('click',async()=>{
      if(!valid()||controller)return;
      stop();release();
      const job=new AbortController(), item=setting();
      controller=job;
      close.textContent='取消录制';bar.hidden=false;bar.value=0;
      report.textContent='正在合成乐票和音乐，请保持页面可见。';
      reel.showModal();
      try{
        const result=await KMMovie.capture(screen,R.film(item),job.signal,(progress,seconds)=>{
          if(controller!==job)return;
          bar.value=progress;
          const text='录制中，请保持页面可见。还需约 '+seconds+' 秒。';
          if(report.textContent!==text)report.textContent=text;
        });
        if(job!==controller||job.signal.aborted||!reel.open)return;
        screenURL=URL.createObjectURL(result.blob);
        screen.hidden=true;video.hidden=false;
        video.src=screenURL;
        save.href=screenURL;
        save.download=item.name.replace(/[<>:"/\\|?*\u0000-\u001f]/g,'_')+'-有声乐票.'+result.ext;
        save.textContent='下载 '+result.ext.toUpperCase()+' 短片';save.hidden=false;
        report.textContent='已合成竖屏短片。点击播放可试听，也可以直接下载。';
      }catch(e){
        if(job===controller&&!job.signal.aborted)report.textContent=e.message||'当前浏览器暂时无法录制。请先保存乐票图片。';
      }finally{
        if(job===controller){controller=null;bar.hidden=true;close.textContent='关闭'}
      }
    });
    close.addEventListener('click',()=>reel.close());
    reel.addEventListener('close',release);
    addEventListener('pagehide',()=>{if(reel.open)reel.close();release()});
  }
  if(dialog){
    $('openTicket').addEventListener('click',()=>{stop();dialog.showModal();refresh();dialog.scrollTop=0});
    $('ktClose').addEventListener('click',()=>dialog.close());
    if (location.hash === '#ticket') {
      window.history.replaceState(window.history.state, '', location.pathname + location.search);
      $('openTicket').focus({preventScroll:true});
      $('openTicket').click();
    }
    dialog.addEventListener('close',()=>{if(playing)stop()});
  }else{
    document.addEventListener('ticketshow',()=>refresh());
  }
  document.addEventListener('tickethide',stop);
  window.addEventListener('pagehide',()=>{if(playing)stop()});
})();

'use strict';
// 全息预览只读编辑器画布。所有光泽、体感值和视频都在本机处理。
(() => {
  const opener=document.getElementById('holo');
  const faces=['front','back'].map(id=>document.getElementById(id));
  if(!opener || !faces.every(Boolean))return;
  const $=id=>document.getElementById('hl-'+id);
  const scene=document.createElement('dialog');
  scene.id='holoScene';scene.setAttribute('aria-labelledby','hl-title');
  const icon=d=>'<svg viewBox="0 0 24 24" aria-hidden="true" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" fill="none"><path d="'+d+'"/></svg>';
  scene.innerHTML=
    '<div class="hl-bar"><div class="hl-stamp"><h2 id="hl-title">全息名片</h2><span id="hl-name"></span></div>'+
      '<button id="hl-motion" aria-pressed="false" hidden>'+icon('M8 3h8a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2ZM2 8v8M22 8v8M11 17h2')+'体感</button>'+
      '<button id="hl-exit" aria-label="关闭全息名片">'+icon('M6 6l12 12M6 18 18 6')+'</button></div>'+
    '<div class="hl-theater"><span id="hl-side" aria-live="polite"></span>'+
      '<div id="hl-pad" role="button" tabindex="0" aria-label="翻转名片" aria-describedby="hl-guide">'+
        '<i class="hl-orbit" aria-hidden="true"></i><i class="hl-orbit" aria-hidden="true"></i>'+
        '<div id="hl-plane"><canvas id="hl-a" class="hl-side"></canvas><canvas id="hl-b" class="hl-side"></canvas></div>'+
      '</div><canvas id="hl-movie" hidden aria-label="正在制作正反面短片"></canvas></div>'+
    '<div class="hl-tools"><div class="hl-tip">'+icon('M3 8h18m-5-4 5 4-5 4M21 16H3m5 4-5-4 5-4')+'<span id="hl-guide"></span></div>'+
      '<div class="hl-films" role="group" aria-label="选择光泽">'+
        '<button data-foil="aurora"><i></i>极光</button><button data-foil="gold"><i></i>鎏金</button><button data-foil="ice"><i></i>冰晶</button></div>'+
      '<div class="hl-ops"><button id="hl-flip">'+icon('M12 2v5m0 10v5M4 8l3-3M4 8l3 3M20 16l-3 3m3-3-3-3M4 8h11a5 5 0 0 1 5 5m0 3H9a5 5 0 0 1-5-5')+'<span id="hl-label">翻到背面</span></button>'+
        '<button id="hl-video">'+icon('M4 5h10a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2Zm12 5 6-4v12l-6-4')+'<span id="hl-action">生成短片</span></button>'+
        '<a id="hl-save" hidden download>'+icon('M4 16v4h16v-4M12 3v12m-5-5 5 5 5-5')+'保存短片</a></div>'+
      '<p id="hl-info" role="status"></p></div>';
  document.body.append(scene);
  const foils = {
    aurora:['#72ffde','#78caff','#bea0ff','#ffafed','#ffdc8d'],
    gold:['#ffd391','#fff3b7','#ffbf69','#ff937e','#ffeba2'],
    ice:['#bafffb','#eafaff','#7fd2ff','#a3b0ff','#c3f1ff']
  };
  const reduced=matchMedia('(prefers-reduced-motion: reduce)');
  const buttons=[...scene.querySelectorAll('[data-foil]')];
  const output=[$('a'),$('b')],depth=[null,null];
  const pad=$('pad'),plane=$('plane'),movie=$('movie');
  const motion=window.DeviceOrientationEvent;
  const supportsGyro=!!motion && window.isSecureContext && matchMedia('(pointer:coarse)').matches;
  const video=window.MediaRecorder?.isTypeSupported&&movie.captureStream&&
    ['video/mp4;codecs=avc1.42001f','video/webm;codecs=vp8','video/webm'].find(v=>MediaRecorder.isTypeSupported(v));
  const clamp=(v,a=-1,b=1)=>Math.max(a,Math.min(b,v));
  const smooth=t=>t*t*(3-2*t);
  const PI=Math.PI;
  const random=i=>{const n=Math.sin(i*14.351)*20473.54;return n-Math.floor(n)};
  const glitter=Array.from({length:132},(_,i)=>({x:random(i+20),y:random(i+280),r:.65+random(i+690)*1.65}));
  let film='aurora',side=0,turn=0,from=0,started=0,frame=0,last=0;
  let x=0,y=0,targetX=0,targetY=0,active=false,drag=null,base=null,sensor=false,deadline;
  let movieUrl='',recording=null,ticket=0;
  const info=message=>$('info').textContent=message;
  function explain() {
    $('guide').textContent=sensor?'轻轻倾斜设备，点按翻面':'滑动追光，点按翻面';
    if(movieUrl)info('短片已生成，关闭预览或更换光泽前请保存。');
    else info(video ? '短片包含名片双面，分享前请检查个人信息。' : '当前浏览器支持互动预览，可返回保存双面图片。');
  }
  function forgetVideo() {
    if(movieUrl)URL.revokeObjectURL(movieUrl);
    movieUrl='';$('save').removeAttribute('href');$('save').hidden=true;
    $('video').hidden=!video;
  }
  function tint(kind) {
    film=kind;
    for(const btn of buttons)btn.setAttribute('aria-pressed',String(btn.dataset.foil===kind));
    scene.style.setProperty('--mist',foils[kind][0]);
    scene.style.setProperty('--tint',foils[kind][3]);
    forgetVideo();explain();draw(performance.now(),true);
    checkTemplate();
  }
  function checkTemplate() {
    if(!scene.open || recording || !document.getElementById('renderError').textContent)return;
    $('video').hidden=true;info('当前模板未能载入，返回换一个模板再试。');
  }
  function edge(ctx,w,h,r) {
    ctx.beginPath();
    ctx.moveTo(r,1);ctx.arcTo(w-1,1,w-1,h-1,r);ctx.arcTo(w-1,h-1,1,h-1,r);
    ctx.arcTo(1,h-1,1,1,r);ctx.arcTo(1,1,w-1,1,r);ctx.closePath();
  }
  // 角度控制折射带的位置、柔光反射中心和微小的箔片高光。
  function light(ctx,img,hx,hy,travel) {
    const w=ctx.canvas.width,h=ctx.canvas.height;
    const colors=foils[film];
    const index=img===faces[0]?0:1;
    const layers=depth[index]=Paint.depth(img,depth[index]);
    ctx.save();
    if(layers){
      // 远处景物逆向移动，文字和头像以两种速度向前。背景留足余量，四角不会露白。
      const dx=reduced.matches?0:hx*w,dy=reduced.matches?0:hy*h;
      ctx.drawImage(layers.bg,-w*.013-dx*.011,-h*.014-dy*.012,w*1.026,h*1.028);
      ctx.drawImage(layers.text.canvas,dx*.004,dy*.004,w,h);
      if(index===0)ctx.drawImage(layers.portrait.canvas,dx*.013,dy*.016,w,h);
    }else ctx.drawImage(img,0,0,w,h);
    const center=w*(.5+hx*.52+travel*.35),slant=.25+hy*.14;
    const rad=w*.29;
    const glow=ctx.createLinearGradient(center-rad,h*.5-slant*rad,center+rad,h*.5+slant*rad);
    const band=['#00000000',colors[0]+'35',colors[1]+'59',colors[2]+'40',
      '#ffffff58',colors[3]+'40',colors[4]+'2c','#00000000'];
    band.forEach((color,i)=>glow.addColorStop([0,.18,.31,.44,.50,.55,.73,1][i],color));
    ctx.globalCompositeOperation='screen';ctx.fillStyle=glow;ctx.fillRect(0,0,w,h);
    const flash=ctx.createRadialGradient(w*(.48+hx*.58),h*(.45+hy*.56),0,w*(.48+hx*.58),h*(.45+hy*.56),w*.36);
    flash.addColorStop(0,'#eafcff35');flash.addColorStop(.53,colors[0]+'13');flash.addColorStop(1,'#00000000');
    ctx.fillStyle=flash;ctx.fillRect(0,0,w,h);
    ctx.globalCompositeOperation='source-over';
    const rainbow=ctx.createLinearGradient(w*hx*.22,0,w*(1+hy*.22),h);
    for(let i=0;i<colors.length;i++)rainbow.addColorStop(i/4,colors[i]);
    ctx.strokeStyle=rainbow;ctx.globalAlpha=.62;ctx.lineWidth=w*.003;
    edge(ctx,w,h,w*.036);ctx.stroke();
    for(const p of glitter) {
      const px=p.x*w,py=p.y*h;
      const strength=1-Math.abs(px+(py-h*.5)*slant-center)/(w*.28);
      if(strength<=0)continue;
      const size=p.r*w/850;
      ctx.globalAlpha=strength*.86;
      ctx.fillStyle=p.r>1.85?'white':colors[Math.floor(p.x*5)];
      ctx.fillRect(px-size*.5,py-size*.5,size,size);
      if(p.r>2 && strength>.6) {
        ctx.fillRect(px-size*2,py-.6,size*4,1.2);ctx.fillRect(px-.6,py-size*2,1.2,size*4);
      }
    }
    ctx.restore();
  }
  function draw(t,both=false) {
    if(!scene.open||recording)return;
    const dt=clamp((t-last)/64,.05,1);last=t;
    const free=!active&&!sensor&&!reduced.matches;
    const progress=clamp((t-started)/640,0,1);
    turn=reduced.matches?side:from+(side-from)*smooth(progress);
    const lag=reduced.matches?1:dt*.65;
    x+=((free ? .26*Math.sin(t*.00095) : targetX)-x)*lag;
    y+=((free ? .2*Math.cos(t*.0013) : targetY)-y)*lag;
    const yaw=turn*180+(reduced.matches?0:x*17);
    const pitch=reduced.matches?0:-y*13;
    plane.style.transform='rotateX('+pitch+'deg) rotateY('+yaw+'deg)';
    const sweep=reduced.matches?0:Math.sin(t*.00135)*(free?1:.28);
    const visible=Math.cos(yaw*PI/180)<0?1:0;
    for(const index of both?[0,1]:[visible]) {
      light(output[index].getContext('2d'),faces[index],x,y,sweep);
    }
  }
  function refresh() {
    cancelAnimationFrame(frame);
    if(!scene.open||document.hidden||recording)return;
    draw(performance.now(),true);
    if(reduced.matches)return;
    function loop(now) {
      if(!scene.open||recording||document.hidden||reduced.matches)return;
      if(now-last>(active||sensor||now-started<710 ? 29:47))draw(now);
      frame=requestAnimationFrame(loop);
    }
    frame=requestAnimationFrame(loop);
  }
  function orient() {
    $('side').textContent=side?'背面':'正面';
    $('label').textContent=side?'翻到正面':'翻到背面';
    pad.setAttribute('aria-pressed',String(!!side));
  }
  function flip() {
    if(recording)return;
    from=turn;side=1-side;started=performance.now();orient();refresh();
  }
  function steer(e) {
    const b=pad.getBoundingClientRect();
    targetX=clamp(2*(e.clientX-b.left)/b.width-1);
    targetY=clamp(2*(e.clientY-b.top)/b.height-1);
    active=true;if(reduced.matches)draw(performance.now());
  }
  pad.onpointerdown=e=>{
    if(recording||!e.isPrimary||e.button!==0)return;
    pad.setPointerCapture(e.pointerId);
    drag={x:e.clientX,y:e.clientY,moved:false,id:e.pointerId};steer(e);
  };
  pad.onpointermove=e=>{
    if(!e.isPrimary||!drag&&e.pointerType!=='mouse')return;
    if(drag&&Math.hypot(e.clientX-drag.x,e.clientY-drag.y)>8)drag.moved=true;
    steer(e);
  };
  function release() {
    drag=null;active=false;
    if(!sensor)targetX=targetY=0;
    if(reduced.matches)draw(performance.now());
  }
  pad.onpointerup=e=>{
    if(!drag||drag.id!==e.pointerId)return;
    if(!drag.moved)flip();
    release();
  };
  pad.onpointerleave=()=>{if(!drag)release()};
  pad.onpointercancel=release;
  pad.onclick=e=>{if(e.detail===0)flip()};
  pad.onkeydown=e=>{if(e.key==='Enter'||e.key===' '){e.preventDefault();flip()}};
  $('flip').onclick=flip;
  for(const btn of buttons)btn.onclick=()=>tint(btn.dataset.foil);
  function sensorData(e) {
    if(!sensor||!Number.isFinite(e.gamma)||!Number.isFinite(e.beta))return;
    clearTimeout(deadline);
    if(active)return;
    const angle=screen.orientation?.angle??window.orientation??0;
    if(!base||base.angle!==angle)base={angle,x:e.gamma,y:e.beta};
    const rad=angle*PI/180,dx=(e.gamma-base.x)/24,dy=(e.beta-base.y)/24;
    targetX=clamp(dx*Math.cos(rad)+dy*Math.sin(rad));
    targetY=clamp(dy*Math.cos(rad)-dx*Math.sin(rad));
  }
  function off() {
    ticket++;sensor=false;base=null;clearTimeout(deadline);
    removeEventListener('deviceorientation',sensorData);
    $('motion').setAttribute('aria-pressed','false');
    targetX=targetY=0;
  }
  $('motion').onclick=async()=>{
    if(sensor){off();explain();return}
    const attempt=++ticket;
    try {
      const allowed=!motion.requestPermission||await motion.requestPermission()==='granted';
      if(!scene.open||recording||attempt!==ticket)return;
      if(!allowed)throw Error();
      sensor=true;addEventListener('deviceorientation',sensorData,{passive:true});
      $('motion').setAttribute('aria-pressed','true');explain();
      deadline=setTimeout(()=>{off();explain();info('未接收到体感信号，可以滑动名片追光。')},2700);
    } catch {if(scene.open&&attempt===ticket)info('体感未开启，仍可滑动名片追光。')}
  };
  function setup() {
    if(!scene.open)return;
    if(reduced.matches&&sensor){off();explain()}
    $('motion').hidden=!supportsGyro||reduced.matches;
    pad.style.perspective=Math.max(650,pad.clientWidth*1.76)+'px';
    const w=Math.min(1080,Math.max(560,Math.round(pad.clientWidth*(window.devicePixelRatio||1))));
    for(const el of output) {
      el.width=w;el.height=Math.round(w*.6);
    }
    refresh();
  }
  function open() {
    if(scene.open)return;
    side=turn=from=document.getElementById('turn').getAttribute('aria-pressed')==='true'?1:0;
    started=performance.now()-650;
    x=y=targetX=targetY=0;drag=null;active=false;
    $('name').textContent=document.getElementById('chosen').textContent;
    scene.showModal();orient();setup();tint(film);
  }
  function cleanup() {
    recording?.cancel();cancelAnimationFrame(frame);
    off();forgetVideo();depth.fill(null);
    for(const c of [...output,movie])c.width=c.height=1;
  }
  opener.addEventListener('click',open);
  new MutationObserver(checkTemplate).observe(document.getElementById('renderError'),{childList:true});
  $('exit').onclick=()=>scene.close();
  scene.addEventListener('close',cleanup);
  addEventListener('resize',setup);
  addEventListener('pagehide',()=>{if(scene.open)scene.close()});
  reduced.addEventListener?.('change',setup);
  document.addEventListener('visibilitychange',()=>{
    if(!scene.open)return;
    if(document.hidden){off();recording?.cancel()}
    else {explain();refresh()}
  });
  function layer(w,h) {
    const c=document.createElement('canvas');c.width=w;c.height=h;return c;
  }
  function backdrop(w,h) {
    const bg=layer(w,h),g=bg.getContext('2d');
    const fade=g.createRadialGradient(w*.4,h*.34,0,w*.4,h*.34,w*.72);
    fade.addColorStop(0,'#183e68');fade.addColorStop(.58,'#0a1c3b');fade.addColorStop(1,'#020a1b');
    g.fillStyle=fade;g.fillRect(0,0,w,h);
    for(let i=0;i<200;i++){
      g.fillStyle=foils[film][i%5]+'82';
      const size=random(i+132)*2+.4;
      g.fillRect(w*random(i),h*random(i+201),size,size);
    }
    return bg;
  }
  // 围绕名片竖轴旋转。按深度投影每条窄带，越靠近镜头的一侧越高。
  function movieFrame(ctx,bg,face,elapsed) {
    const {width:w,height:h}=bg;
    const wrap=(t,begin)=>smooth(clamp((t-begin)/940,0,1));
    const cycle=elapsed*2*PI/6400;
    const angle=PI*(wrap(elapsed,1780)+wrap(elapsed,4650))+.15*Math.sin(cycle*2);
    const cos=Math.cos(angle),sin=Math.sin(angle);
    const cx=w*.5,cy=h*.5+h*.02*Math.cos(cycle);
    const cardW=w*.767,cardH=cardW*.6;
    const g=face.getContext('2d');
    g.clearRect(0,0,face.width,face.height);g.save();edge(g,face.width,face.height,32);g.clip();
    light(g,faces[cos<0?1:0],.55*Math.sin(cycle*2),.46*Math.cos(cycle*2),Math.sin(cycle*2));g.restore();
    ctx.drawImage(bg,0,0);
    const accent=foils[film][1];
    const haze=ctx.createRadialGradient(cx,cy,0,cx,cy,w*.49);
    haze.addColorStop(0,accent+'58');haze.addColorStop(1,accent+'00');
    ctx.fillStyle=haze;ctx.fillRect(0,0,w,h);
    ctx.save();ctx.translate(cx,cy);ctx.rotate(.025*Math.sin(cycle*2));
    ctx.fillStyle=accent;
    const project=x=>{
      const world=(x/face.width-.5)*cardW;
      const scale=1/(1+world*sin*(cos<0?-1:1)/(w*1.25));
      return {x:world*Math.abs(cos)*scale,height:cardH*scale};
    };
    const a=project(0),b=project(face.width);
    if(Math.abs(cos)<.03)ctx.fillRect(-2,-cardH*.5,4,cardH);
    if(Math.abs(cos)>.005) {
      const step=Math.abs(cos)>.96?6:3;
      let left=a;
      for(let col=0;col<face.width;col+=step) {
        const right=project(col+step),height=left.height*.5+right.height*.5;
        ctx.drawImage(face,col,0,step,face.height,left.x,-height*.5,right.x-left.x+.6,height);
        left=right;
      }
      const p=sin*cos>0?b:a;
      ctx.fillRect(p.x-2*Math.abs(sin),-p.height*.456,4*Math.abs(sin),p.height*.912);
    }
    ctx.restore();
  }
  function record() {
    if(recording){recording.cancel();return}
    const buffers=[];
    let recorder,stream,loop,ended=false;
    const finish=state=>{
      if(ended)return;
      ended=true;clearInterval(loop);recording=null;
      stream?.getTracks().forEach(track=>track.stop());
      for(const el of [...buttons,$('motion'),$('flip')])el.disabled=false;
      movie.hidden=true;pad.hidden=false;
      $('side').hidden=false;$('action').textContent='生成短片';
      explain();
      if(state==='ok'&&buffers.length&&scene.open) {
        const file=new Blob(buffers,{type:video});
        movieUrl=URL.createObjectURL(file);
        $('save').href=movieUrl;
        $('save').download='我的全息名片.'+(video.includes('mp4')?'mp4':'webm');
        $('video').hidden=true;$('save').hidden=false;
        info('短片已生成，关闭预览或更换光泽前请保存。');
      } else if(state!=='cancel')info('当前浏览器未能生成短片，请返回保存双面图片。');
      refresh();
    };
    try {
      movie.width=1280;movie.height=720;
      const ctx=movie.getContext('2d'),bg=backdrop(movie.width,movie.height),face=layer(1080,648);
      off();cancelAnimationFrame(frame);
      stream=movie.captureStream(24);
      recorder=new MediaRecorder(stream,{mimeType:video,videoBitsPerSecond:5_000_000});
      recorder.ondataavailable=e=>{if(e.data?.size)buffers.push(e.data)};
      recorder.onstop=()=>finish('ok');recorder.onerror=()=>finish('error');
      recording={cancel(){
        if(recorder.state==='recording')recorder.stop();
        finish('cancel');
      }};
      for(const el of [...buttons,$('motion'),$('flip')])el.disabled=true;
      pad.hidden=true;movie.hidden=false;$('side').hidden=true;
      $('guide').textContent='正在生成双面短片';info('名片留在本机，请保持此页面打开。');
      recorder.start();
      const begin=performance.now();
      const tick=()=>{
        const elapsed=performance.now()-begin;
        $('action').textContent='取消 · '+Math.ceil(Math.max(0,6400-elapsed)/1000)+'s';
        movieFrame(ctx,bg,face,elapsed);
        if(elapsed>=6400) {
          clearInterval(loop);if(recorder.state==='recording')recorder.stop();
        }
      };
      tick();loop=setInterval(tick,1000/24);
    } catch {finish('error')}
  }
  $('video').onclick=record;
})();

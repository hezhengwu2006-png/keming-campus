/* 离线和网页端共用星图引擎。用姓名生成布局种子，最小生成树连接所有星点。 */
window.KMScene=function(data,offline){
  'use strict';
  const N=window.KMNotes, root=document.querySelector('.ks');
  const find=selector=>root.querySelector(selector);
  const canvas=find('.ks-view'), sky=find('.ks-sky'), labels=find('.ks-stars');
  const current=find('.ks-current'), sub=find('.ks-sub'), all=find('.ks-play');
  const picker=find('.ks-draw'), count=find('.ks-number'), eq=find('.ks-eq');
  const full=find('.ks-full'), mark=find('.ks-mark');
  const image=new Image();
  image.src=data.background;
  const ready=image.decode().catch(()=>{});
  const people=data.people;
  // 名单来自本地编辑器或已导出的独立文件。
  const song=()=>N.song(people.map(p=>p.music),true);
  const palette=['#78f4de','#fff1ac','#acbdff','#88ddff','#ffbdab'];
  const font='"Microsoft YaHei","PingFang SC","Segoe UI",sans-serif';
  let chosen=-1, playing=false, released=false, running=0, hovered=-1, layout=null;
  let called=new Set(), souls=new Map(), picking=false, pickTimer=0, last=0, frame=0;
  const reduce=window.matchMedia('(prefers-reduced-motion: reduce)');
  const buttons=[];
  function randFactory(input){
    let s=28111;
    for (const c of input)s=(s*131+c.codePointAt(0))%2147483647;
    return ()=>(s=(s*48271+1)%2147483647)/2147483647;
  }
  function prepare(w,h,pixel=1){
    const small=w<640, factor=Math.min(w/1150,h/560);
    const scale=Math.max(small ? .69 : .79,factor);
    const n=people.length;
    const buffer=document.createElement('canvas');
    buffer.width=Math.round(w*pixel);buffer.height=Math.round(h*pixel);
    const c=buffer.getContext('2d',{alpha:false});
    c.scale(pixel,pixel);
    const seed=data.title+people.map(p=>p.name).join('|');
    const rand=randFactory(seed), points=[],edges=[];
    const margin=Math.max(5,w*.035), head=small?92:Math.max(108*scale,h*.182);
    const space=h-head-h*.133;
    const rows=Math.min(n,Math.max(1,Math.round(Math.sqrt(n*space/(w-margin*2)*(small ? 1.43 : 1.64)))));
    const dy=space/rows;
    const cols=Math.ceil(n/rows), widest=(w-2*margin)/cols;
    const fontSize=Math.min(19*scale,Math.max(small?10:12,Math.min(widest*.19,dy*.19,16*scale)));
    const starRadius=Math.max(2.7,Math.min(5.6*scale,dy*.105));
    const padding=Math.min(widest*.24,32*scale);
    // 每个横带保留一条可用的姓名区域，密集名单也有稳定的位置。
    for (let row=0;row<rows;row++){
      const nrow=Math.round((row+1)*n/rows)-Math.round(row*n/rows);
      const dx=(w-2*margin)/nrow;
      for(let col=0;col<nrow;col++){
        const i=points.length;
        const width=dx*(n<32 ? .72 : .88);
        const jitter=(nrow===1?0:Math.min(dx-width,padding)*.78);
        const low=dy<65*scale;
        const x=margin+dx*(col+.5)+(rand()-.5)*jitter+(row%2?1:-1)*Math.min(13*scale,dx*.04);
        const y=head+dy*(row+.5)+(rand()-.5)*(low ? .21 : .56)*dy- Math.min(18*scale,dy*.17);
        const color=palette[(i+Number(people[i].music[1]))%palette.length];
        points.push({x,y,width,dx,dy,color,i,phase:rand()*6.28,r:starRadius*(.86+rand()*.37)});
      }
    }
    // 少于 27 颗星且间距足够时，从多组候选点中选择既疏朗又自然的分布。
    if(n>=3&&n<=26&&dy>52&&widest>75){
      const minX=Math.max(w*.07,Math.min(100,widest*.4));
      const minY=head+Math.max(16,dy*.08), maxY=h-Math.max(h*.14,42*scale);
      for(let i=0;i<n;i++){
        const item=points[i];
        let best=-1, bx=item.x, by=item.y;
        for(let j=0;j<90;j++) {
          const x=minX+(w-2*minX)*rand(), y=minY+(maxY-minY)*rand();
          let cost=1.14;
          for(let k=0;k<i;k++){
            const other=points[k];
            const ux=Math.abs(x-other.x)/widest,uy=Math.abs(y-other.y)/dy;
            cost=Math.min(cost,Math.hypot(ux,uy));
            if(ux<.76 && uy<.53)cost*=.08;
          }
          cost*=.93+rand()*.14;
          if(cost>best){best=cost;bx=x;by=y}
        }
        item.x=bx;item.y=by;item.width=widest*.72;
      }
    }
    function distance(a,b){return Math.hypot(a.x-b.x,a.y-b.y)}
    const linked=[points[0]], rest=points.slice(1);
    while(rest.length){
      let d=Infinity, ai=0, bi=0;
      linked.forEach((a,i)=>rest.forEach((b,j)=>{
        const next=distance(a,b);
        if(next<d){d=next;ai=i;bi=j}
      }));
      edges.push([linked[ai],rest[bi]]);linked.push(rest.splice(bi,1)[0]);
    }
    for(let i=0;i<n;i++){
      if(rand()>.47)continue;
      const a=points[i], near=points.filter(b=>b!==a).sort((b,c)=>distance(a,b)-distance(a,c));
      const b=near[1];
      if(b&&!edges.some(pair=>pair.includes(a)&&pair.includes(b)))edges.push([a,b]);
    }
    c.fillStyle='#081b36';c.fillRect(0,0,w,h);
    if(image.naturalWidth){
      const ratio=Math.max(w/image.naturalWidth,h/image.naturalHeight);
      const bw=image.naturalWidth*ratio,bh=image.naturalHeight*ratio;
      c.drawImage(image,(w-bw)/2,h-bh,bw,bh);
    }
    const shade=c.createLinearGradient(0,0,0,h);
    shade.addColorStop(0,'#03091c95');shade.addColorStop(.29,'#06112930');shade.addColorStop(.7,'#06112920');shade.addColorStop(1,'#03091974');
    c.fillStyle=shade;c.fillRect(0,0,w,h);
    c.textAlign='center';c.textBaseline='middle';
    const titleY=small?36:Math.max(36*scale,h*.075);
    c.fillStyle='#fff';
    c.font='600 '+Math.floor(small?19:28*scale)+'px '+font;
    c.shadowColor='#02061f';c.shadowBlur=9;
    c.fillText(data.title,w/2,titleY,w-(small?92:160*scale));
    c.fillStyle='#adcbe4';c.font='500 '+Math.max(10,Math.round(12*scale))+'px '+font;
    const subtitle=n+' 颗星   ·   '+n+' 段旋律';
    c.fillText(subtitle,w/2,titleY+29*scale+4);
    const offset=c.measureText(subtitle).width/2+13*scale;
    c.shadowBlur=0;
    c.strokeStyle='#c8dcf666';c.lineWidth=1;
    for(const d of [-1,1]) {
      c.beginPath();c.moveTo(w/2+d*offset,titleY+29*scale+4);c.lineTo(w/2+d*(offset+36*scale),titleY+29*scale+4);c.stroke();
    }
    c.lineWidth=Math.max(.75,scale);
    for(const [a,b] of edges){
      c.beginPath();c.moveTo(a.x,a.y);c.lineTo(b.x,b.y);
      c.strokeStyle=n>36?'#a0d6ff32':'#a0d6ff59';c.stroke();
      const f=rand()*.3+.26;
      c.beginPath();c.arc(a.x*(1-f)+b.x*f,a.y*(1-f)+b.y*f,Math.max(.8,1.5*scale),0,Math.PI*2);
      c.fillStyle='#bbdaef8e';c.fill();
    }
    for(const p of points){
      const {x,y,color,r,i}=p;
      const halo=c.createRadialGradient(x,y,0,x,y,r*6.8);
      halo.addColorStop(0,color+'ae');halo.addColorStop(.33,color+'34');halo.addColorStop(1,color+'00');
      c.fillStyle=halo;c.fillRect(x-7*r,y-7*r,r*14,r*14);
      c.fillStyle='#fbffff';c.beginPath();c.arc(x,y,r*.7,0,Math.PI*2);c.fill();
      const size=Math.round(fontSize);
      c.font='500 '+size+'px '+font;
      c.shadowColor='#010a1e';c.shadowBlur=5*pixel;c.shadowOffsetY=pixel;
      c.strokeStyle='#07182aa8';c.lineWidth=3*scale;c.lineJoin='round';c.fillStyle='#fff';
      const name=people[i].name;
      const rows=c.measureText(name).width>p.width*1.15 && dy>size*3.8?2:1;
      const chars=Array.from(name);
      const split=Math.ceil(chars.length/2);
      for(let line=0;line<rows;line++){
        const txt=rows===1?name:chars.slice(split*line,split*(line+1)).join('');
        const ty=y+Math.min(dy*.35,r*2+size*.89)+line*(size+1);
        c.strokeText(txt,x,ty,p.width);c.fillText(txt,x,ty,p.width);
      }
      c.shadowBlur=0;c.shadowOffsetY=0;
    }
    const flickers=Array.from({length:Math.floor(115*scale)},()=>({x:w*rand(),y:h*rand()*.89,seed:rand()*7,r:rand()+.44}));
    return {buffer,w,h,pixel,scale,edges,points,flickers};
  }
  function draw(surface,plan,t,live,selected=-1,roll=false,still=false) {
    const {buffer,w,h,pixel,scale,edges,points,flickers}=plan;
    const c=surface.getContext('2d',{alpha:false});
    c.setTransform(1,0,0,1,0,0);c.globalAlpha=1;c.drawImage(buffer,0,0);
    c.scale(pixel,pixel);
    c.fillStyle='#f4fbff';
    for(const p of flickers){
      c.globalAlpha=.15+.57*Math.pow(Math.sin(t*1.3+p.seed*3.5),4);
      const r=p.r*scale;c.fillRect(p.x,p.y,r,r);
    }
    c.globalAlpha=1;
    if(!still && t%9<1.35){
      const travel=t%9/1.35;
      const x=w*(.91-.37*travel),y=h*(.07+.28*travel);
      const trail=c.createLinearGradient(x,y,x+w*.16,y-h*.11);
      trail.addColorStop(0,'#f8ffff');trail.addColorStop(1,'#baf4ff00');
      c.globalAlpha=Math.sin(travel*Math.PI)*.74;
      c.beginPath();c.moveTo(x,y);c.lineTo(x+w*.16,y-h*.11);c.strokeStyle=trail;c.lineWidth=1.1*scale;c.stroke();
      c.globalAlpha=1;
    }
    for(const [a,b] of edges){
      if((!live.has(a.i)&&!live.has(b.i))||still)continue;
      const f=(t*1.13+a.phase)%1;
      const start=live.has(a.i)?a:b, end=start===a?b:a;
      const x=start.x+(end.x-start.x)*f,y=start.y+(end.y-start.y)*f;
      const g=c.createLinearGradient(start.x,start.y,end.x,end.y);
      g.addColorStop(0,start.color+'e8');g.addColorStop(1,start.color+'16');
      c.beginPath();c.moveTo(start.x,start.y);c.lineTo(end.x,end.y);c.strokeStyle=g;c.lineWidth=1.85*scale;c.stroke();
      c.beginPath();c.arc(x,y,2.7*scale,0,Math.PI*2);c.fillStyle='#fff';c.fill();
    }
    for(const p of points) {
      const pulse=live.get(p.i);
      const strong=pulse!=null||selected===p.i, tint=strong?'#fff4bd':p.color;
      const twinkle=still?1:.88+.14*Math.sin(t*2+p.phase);
      const r=p.r*(strong?(roll?1.8:1.53):1)*twinkle;
      c.save();c.translate(p.x,p.y);
      if(strong){
        const glow=c.createRadialGradient(0,0,1,0,0,r*6.8);
        glow.addColorStop(0,tint+'94');glow.addColorStop(.5,tint+'39');glow.addColorStop(1,tint+'00');
        c.fillStyle=glow;c.fillRect(-7*r,-7*r,14*r,14*r);
        c.beginPath();c.arc(0,0,r*2.2+scale*2,0,Math.PI*2);c.lineWidth=1.3*scale;c.strokeStyle=tint+'8f';c.stroke();
        if(pulse!=null){
          const step=(pulse.k+1)/8;
          c.beginPath();c.arc(0,0,r*2.8,-Math.PI/2,step*Math.PI*2-Math.PI/2);c.strokeStyle='#fff';c.lineWidth=1.9*scale;c.stroke();
        }
      }
      c.fillStyle=tint;c.shadowColor=tint;c.shadowBlur=9*pixel;c.beginPath();
      for(let j=0;j<8;j++){
        const angle=j*Math.PI/4;
        const size=r*(j%2 ? .61 : 2.03);
        c.lineTo(Math.cos(angle)*size,Math.sin(angle)*size*(j%2?1:1.16));
      }
      c.closePath();c.fill();c.shadowBlur=0;
      c.fillStyle='white';c.beginPath();c.arc(0,0,r*.56,0,Math.PI*2);c.fill();c.restore();
    }
  }
  function caption(surface,track,t,live) {
    const c=surface.getContext('2d'), w=surface.width,h=surface.height;
    const idx=Array.from(live.keys()).sort((a,b)=>a-b);
    const first=live.get(idx[0]);
    c.save(); c.setTransform(1,0,0,1,0,0);
    c.fillStyle='#35455b';c.fillRect(0,h-4,w,4);
    const f=Math.max(0,Math.min(1,t/track.seconds));
    c.fillStyle='#70efde';c.fillRect(0,h-4,w*f,4);
    if(idx.length && t>=0){
      const text=idx.map(id=>people[id].name).join('     ·     ');
      const alpha=Math.min(1,(t-(first.t-first.k*track.beat))/.18,(track.seconds-t-.57)/.26);
      c.globalAlpha=Math.max(0,alpha);
      c.fillStyle='#ecfbff';c.font='600 21px '+font;
      c.textAlign='center';c.textBaseline='middle';
      const width=Math.min(w*.66,c.measureText(text).width);
      c.shadowColor='#041127';c.shadowBlur=5;
      c.fillText(text,w*.5,h-40,width);
      for(const side of [-1,1])for(let j=0;j<8;j++){
        const height=6+Math.pow(Math.sin(t*9+j*.63),2)*20;
        c.fillStyle=j===first.k?'#ffdaa0':'#93f6e1';
        c.fillRect(w*.5+side*(width*.5+24+6*j)-1.5,h-40-height/2,3,height);
      }
    }
    c.restore();
  }
  function composeImage(w,h){return prepare(w,h,1)}
  function poster(){
    const screen=document.createElement('canvas');screen.width=3000;screen.height=1800;
    const scene=prepare(1500,900,2);
    draw(screen,scene,0,new Map(),-1,false,true);
    return new Promise((resolve,reject)=>screen.toBlob(b=>b?resolve(b):reject(Error('未能生成合影。')),'image/png'));
  }
  function resize() {
    if(released||sky.clientWidth<2||sky.clientHeight<2)return;
    const w=Math.max(1,Math.round(sky.clientWidth)), h=Math.max(1,Math.round(sky.clientHeight));
    const pixel=Math.min(2,devicePixelRatio||1);
    if(layout&&layout.w===w&&layout.h===h&&layout.pixel===pixel)return;
    layout=prepare(w,h,pixel);
    canvas.width=layout.buffer.width;canvas.height=layout.buffer.height;
    layout.points.forEach((p,i)=>{
      const s=buttons[i].style;
      s.left=p.x+'px';s.top=p.y+'px';s.width=Math.min(p.width,p.dy>85?115:89)+'px';s.height=Math.min(p.dy*.69,65)+'px';
    });
    draw(canvas,layout,0,souls,chosen);
  }
  function animate(now){
    if(released)return;
    if(layout&&!document.hidden && now-last>(playing||picking?31:(reduce.matches?180:65))){
      last=now;
      draw(canvas,layout,reduce.matches?3:now/1000,souls,hovered===-1?chosen:hovered,picking,reduce.matches);
    }
    frame=requestAnimationFrame(animate);
  }
  function indicate(header,desc){current.textContent=header;sub.textContent=desc}
  const playLabel=all.querySelector('span');
  function resetStatus(){
    playing=false;all.setAttribute('aria-pressed','false');playLabel.textContent='全班合奏';
    N.shine(eq,-1);souls.clear();
    if(chosen>=0){
      const s=N.read(people[chosen].music);
      indicate(people[chosen].name,N.voices[s.voice]+' · '+s.tempo+' BPM');
    }else indicate('点一颗星，听见一个名字','选择全班合奏，或随机点名');
  }
  function stop(){
    running++; clearTimeout(pickTimer);picking=false;picker.disabled=false;
    N.stop();resetStatus();
  }
  function makeTrack(i,duet){
    if(duet)return song();
    const solo=N.song([people[i].music]);
    solo.steps.forEach(step=>step.who=i);
    return solo;
  }
  async function play(i=-1){
    stop();
    chosen=i;hovered=-1;
    const id=running;
    playing=true;all.setAttribute('aria-pressed','true');playLabel.textContent='停止播放';
    const track=makeTrack(i,i<0);
    const chart=N.read(people[i<0?0:i].music);
    N.chart(eq,chart.notes);
    const done=finished=>{
      if(id!==running)return;
      resetStatus();
      if(i<0&&finished)indicate('合奏结束',people.length+' 颗星，留下了同一段回忆。');
    };
    try {
      await N.play(track,step=>{
        if(id!==running)return;
        if(step.k===0&&step.line===0){
          souls.clear();
          const cluster=people.slice(step.who,step.who+(i<0?3:1));
          indicate(cluster.map(p=>p.name).join('  ·  '),i<0?'全班合奏   '+(Math.floor(step.who/3)+1)+' / '+Math.ceil(people.length/3):'正在独奏   ·   '+N.voices[step.voice]);
          N.chart(eq,N.read(people[step.who].music).notes);
        }
        souls.set(step.who,step);
        if(step.line===0) N.shine(eq,step.k);
      },done);
    } catch(e) {resetStatus();indicate('声音暂时不可用','请使用支持音频的浏览器。')}
  }
  function showCount(){
    count.textContent='已点 '+called.size+' / '+people.length+' 人';
    mark.hidden=!called.size;
    picker.textContent=called.size===people.length?'新一轮点名':'随机点名';
  }
  function drawOne(){
    stop();
    if(called.size===people.length)called.clear();
    const pool=people.map((p,i)=>i).filter(i=>!called.has(i));
    const which=pool[Math.floor(Math.random()*pool.length)];
    const target=people[which];
    const times=reduce.matches||pool.length===1?0:10;
    picking=true;picker.disabled=true;
    // 在手势中解锁浏览器，抽取动画结束后，用同一音频设备播放独奏。
    N.unlock().catch(()=>{});
    let step=0;
    function roll(){
      if(step++<times){
        chosen=pool[Math.floor(Math.random()*pool.length)];hovered=-1;
        indicate('星光正在移动…','本轮不会重复点名');
        pickTimer=setTimeout(roll,55+step*9);return;
      }
      called.add(which); showCount();play(which);indicate(target.name,'本次点名');
    }
    roll();
  }
  people.forEach((person,i)=>{
    const button=document.createElement('button');
    button.type='button';button.className='ks-star';button.setAttribute('aria-label','听'+person.name+'的旋律');
    button.addEventListener('click',()=>play(i));
    button.addEventListener('pointerenter',e=>{if(e.pointerType==='mouse'&&!picking)hovered=i});
    button.addEventListener('pointerleave',()=>{hovered=-1});
    button.addEventListener('focus',()=>{hovered=i});
    button.addEventListener('blur',()=>{hovered=-1});
    labels.appendChild(button);buttons.push(button);
  });
  all.addEventListener('click',()=>playing||picking?stop():play());
  picker.addEventListener('click',drawOne);
  find('.ks-reset').addEventListener('click',()=>{called.clear();stop();chosen=-1;showCount();resetStatus()});
  function fullChange(){
    const on=!!document.fullscreenElement||root.classList.contains('ks-wide');
    full.setAttribute('aria-label',on?'退出全屏':'全屏展示');full.title=full.getAttribute('aria-label');
    full.setAttribute('aria-pressed',String(on));
    document.body.classList.toggle('sky-maximized',on);
  }
  full.addEventListener('click',async()=>{
    if(document.fullscreenElement){await document.exitFullscreen();return}
    if(root.classList.contains('ks-wide')){root.classList.remove('ks-wide');fullChange();return}
    try {await root.requestFullscreen()}catch(e){root.classList.add('ks-wide');fullChange()}
  });
  function onKey(e){
    if(e.key==='Escape'&&root.classList.contains('ks-wide')) {root.classList.remove('ks-wide');fullChange()}
  }
  document.addEventListener('fullscreenchange',fullChange);
  document.addEventListener('keydown',onKey);
  root.style.setProperty('--group',String(people.length));
  const observer=new ResizeObserver(resize);
  observer.observe(sky);
  ready.then(()=>{layout=null;resize()});
  const onHide=()=>stop();
  window.addEventListener('pagehide',onHide);
  N.chart(eq,N.read(people[0].music).notes);
  resetStatus();animate(0);
  if(offline)document.title=data.title+' · 班级星图';
  return {ready,poster,draw,caption,composeImage,stop,song,dispose(){
    stop();released=true;observer.disconnect();cancelAnimationFrame(frame);
    document.removeEventListener('fullscreenchange',fullChange);
    document.removeEventListener('keydown',onKey);window.removeEventListener('pagehide',onHide);
  }};
};

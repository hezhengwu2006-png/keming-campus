'use strict';
// 现场星绘。主星与服务器星号一一对应，细小的星尘只负责勾勒形状，不参与统计。
window.Mosaic = (() => {
  const root = document.getElementById('mosaic');
  const $ = id => document.getElementById('ma-' + id);
  const reduced = matchMedia('(prefers-reduced-motion: reduce)');
  const colors = Sky.hues;
  const names = {teal:'墨青',blue:'夜蓝',celadon:'海盐青瓷',orange:'琥珀',green:'松墨',ink:'玄石',plum:'绛紫',sakura:'樱粉'};
  const dustColors = ['#92f5ed', '#b5cfff', '#b9baff', '#ffe6bd'];
  const icons = {
    back: 'M20 12H4m7-7-7 7 7 7',
    heart: 'M12 21C-6 8 8 0 12 7 16 0 30 8 12 21Z',
    year: 'M5 5h14a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2Zm3-3v6m8-6v6M3 11h18m-13 5h3',
    text: 'M4 8V5h16v3M12 5v15m-4 0h8',
    php: 'm7 7-5 5 5 5M17 7l5 5-5 5M14 4l-4 16',
    image: 'M4 3h16a1 1 0 0 1 1 1v16a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1ZM3 18l6-6 4 4 3-3 5 5M16 8a1.5 1.5 0 1 1-3 0 1.5 1.5 0 1 1 3 0Z',
    replay: 'M4 10a8 8 0 1 1 1 7M4 4v6h6',
    video: 'M4 5h10a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2Zm12 5 6-4v12l-6-4',
    poster: 'M4 16v4h16v-4M12 3v12m-5-5 5 5 5-5',
    find: 'M19 12a7 7 0 1 1-14 0 7 7 0 1 1 14 0ZM12 2v6m0 8v6M2 12h6m8 0h6'
  };
  function button(id, title, iconOnly = false) {
    return '<button type="button" id="ma-' + id + '" aria-label="' + title + '" title="' + title +
      '"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="' +
      icons[id] + '"/></svg>' + (iconOnly ? '' : title) + '</button>';
  }
  const modes = ['heart','year','php','text','image'];
  const labels = ['心愿','年份','PHP','班名','校徽'];
  root.setAttribute('role','dialog');
  root.setAttribute('aria-modal','true');
  root.setAttribute('aria-labelledby','ma-title');
  root.innerHTML = '<canvas id="ma-art" aria-label="班级共创画布"></canvas>' +
    '<div class="ma-row ma-top"><div class="ma-row">' + button('back','返回大屏',true) +
      '<h2 class="ma-title" id="ma-title">万人星绘</h2><div id="ma-status" class="ma-status" aria-live="polite"></div></div>' +
      '<div class="ma-row">' + button('replay','重播') + button('video','录制短片') + button('poster','保存海报') + '</div></div>' +
    '<div class="ma-tools"><div class="ma-caption"><span id="ma-caption"></span><button id="ma-clear" hidden>取消定位</button></div>' +
      '<div class="ma-row ma-dock" role="group" aria-label="星绘图案">' +
      modes.map((m,i) => button(m,labels[i])).join('') + '<span></span>' + button('find','寻星') + '</div></div>' +
    '<input id="ma-file" hidden type="file" accept="image/png,image/jpeg,image/webp">' +
    '<div class="ma-pop" hidden id="ma-pop" role="dialog" aria-modal="true" aria-labelledby="ma-question">' +
      '<h3 id="ma-question"></h3><p id="ma-help"></p><input id="ma-input" aria-labelledby="ma-question" aria-describedby="ma-help" autocomplete="off">' +
      '<div class="ma-row"><button id="ma-cancel">取消</button><button id="ma-submit">确定</button></div></div>' +
    '<div id="ma-note" class="ma-note" hidden role="status"></div>';
  const canvas = $('art'), pen = canvas.getContext('2d', {alpha:false});
  const sky = document.getElementById('sky');
  const TAU = 2*Math.PI;
  const clamp = (x, lo=0, hi=1) => Math.max(lo,Math.min(hi,x));
  const hash = (i,n) => {
    const x = Math.sin(i*29.57 + n*1.176)*13254.753;
    return x - Math.floor(x);
  };
  function surface(w,h) {
    const el = document.createElement('canvas');
    el.width = w; el.height = h;
    return el;
  }
  let data = {}, room, mode = 'heart', text = '', customMask = null;
  let stars = [], chosen = null, draft = '', art = null, scene = null;
  let start = 0, frame = 0, last = 0, noteTimer, previous, job = null;
  let width = 0, height = 0, lastJoin = 0, newStar = 0, loadId = 0;
  const glowCache = new Map();
  function glow(color) {
    if (glowCache.has(color)) return glowCache.get(color);
    const el = surface(96,96), c = el.getContext('2d');
    const paint = c.createRadialGradient(48,48,0,48,48,48);
    paint.addColorStop(0,'#fff');paint.addColorStop(.08,color);paint.addColorStop(.2,color+'88');
    paint.addColorStop(.48,color+'37');paint.addColorStop(1,color+'00');
    c.fillStyle = paint;c.fillRect(0,0,96,96);
    glowCache.set(color,el);
    return el;
  }
  function notify(message) {
    clearTimeout(noteTimer);
    $('note').hidden = false;
    $('note').textContent = message;
    noteTimer = setTimeout(() => $('note').hidden = true, 3100);
  }
  function getDate() {
    return data.since ? new Date(data.since * 1000) : new Date();
  }
  function shapeName() {
    return mode === 'heart' ? '心愿' : mode === 'year' ? String(getDate().getFullYear()) :
      mode === 'php' ? 'PHP' : mode === 'image' ? '校徽' : text;
  }
  // 先栅格化轮廓，再按等距网格分区取样。主题切换和重播不依赖随机状态。
  function template() {
    if(mode === 'image') return customMask;
    const el = surface(1000,640), c = el.getContext('2d');
    c.fillStyle = '#fff';
    if(mode === 'heart'){
      c.beginPath();
      c.moveTo(500,606);
      c.bezierCurveTo(345,488,153,367,153,202);
      c.bezierCurveTo(153,13,394,-32,500,130);
      c.bezierCurveTo(606,-32,847,13,847,202);
      c.bezierCurveTo(847,367,655,488,500,606);
      c.fill();
    } else {
      const title = shapeName();
      c.font = '900 400px "Segoe UI", "Microsoft YaHei", "PingFang SC", sans-serif';
      const size = c.measureText(title);
      c.translate(500,320);
      const scale = Math.min(1,960/size.width);
      c.scale(scale,scale);
      c.textAlign = 'center';c.textBaseline = 'middle';c.fillText(title,0,0);
    }
    return sample(el,false);
  }
  function sample(el, picture) {
    const w = el.width, h = el.height;
    const pixels = el.getContext('2d').getImageData(0,0,w,h).data;
    const mask = new Uint8Array(w*h);
    // 以边角的背景色作对照，兼容透明底、白底和彩色底的标志。
    const corners = [0,4*w-4,4*w*(h-1),4*w*h-4];
    const bg = [0,1,2].map(ch => corners.reduce((v,i) => v+pixels[i+ch],0)/4);
    const opaque = picture && corners.every(i => pixels[i+3] > 210);
    let left=w, top=h, right=0, bottom=0, area=0;
    for(let p=0;p<mask.length;p++) {
      const i = p*4;
      if(pixels[i+3]<96) continue;
      if(opaque && Math.abs(pixels[i]-bg[0])+Math.abs(pixels[i+1]-bg[1])+Math.abs(pixels[i+2]-bg[2]) < 88) continue;
      const x=p%w, y=Math.floor(p/w);
      mask[p]=1;area++;
      left=Math.min(left,x);right=Math.max(right,x);top=Math.min(top,y);bottom=Math.max(bottom,y);
    }
    if(area < 65 || right-left < 4 || bottom-top < 4 || area>w*h*.96) return null;
    const bw=right-left+1, bh=bottom-top+1;
    // 带实心底板的校徽还需要提取内部图案，否则只剩一个圆或方块。
    if(picture && area>bw*bh*.6) {
      const detail=new Uint8Array(mask.length);
      const d=Math.max(1,Math.round(Math.min(bw,bh)*.009));
      const offsets=[-d,d,-d*w,d*w];
      let found=0,interior=0;
      for(let y=top;y<=bottom;y++) {
        for(let x=left;x<=right;x++) {
          const p=y*w+x;
          if(!mask[p])continue;
          const outline=x<left+d||x>right-d||y<top+d||y>bottom-d||offsets.some(k=>!mask[p+k]);
          const i=p*4;
          if(outline || offsets.some(k=>{
            const j=i+k*4;
            return Math.abs(pixels[i]-pixels[j])+Math.abs(pixels[i+1]-pixels[j+1])+Math.abs(pixels[i+2]-pixels[j+2])>112;
          })){
            detail[p]=1;found++;
            if(!outline)interior++;
          }
        }
      }
      if(interior>area*.02 && found<area*.68){mask.set(detail);area=found}
    }
    const points=[], border=[];
    const step = Math.max(1,Math.sqrt(area/2350));
    const put = (list,x,y) => list.push({x:(x-left)/bw-.5,y:(y-top)/bh-.5});
    for(let y=top;y<=bottom;y++){
      for(let x=left;x<=right;x++){
        const p=y*w+x;
        if(mask[p] && (x===left||y===top||x===right||y===bottom||
          !mask[p+1]||!mask[p-1]||!mask[p-w]||!mask[p+w])) put(border,x,y);
      }
    }
    let id=0;
    for(let y=top;y<=bottom;y+=step){
      for(let x=left;x<=right;x+=step){
        const tx=Math.round(x+step*hash(id,1)),ty=Math.round(y+step*hash(id++,2));
        if(tx<=right && ty<=bottom && mask[ty*w+tx]) put(points,tx,ty);
      }
    }
    if(!points.length || !border.length) return null;
    // 黄金比例步进，稀疏星光也可散布到图案各处。
    const spread = (a,i) => a[Math.floor(((i*.61803398875+.3825)%1)*a.length)];
    const edge = Array.from({length:Math.min(930,border.length)},(_,i)=>spread(border,i));
    const silhouette=surface(bw,bh), g=silhouette.getContext('2d'), pixelsOut=g.createImageData(bw,bh);
    for(let y=0;y<bh;y++){
      for(let x=0;x<bw;x++){
        if(!mask[(y+top)*w+x+left]) continue;
        const index=4*(y*bw+x);
        pixelsOut.data[index]=134;pixelsOut.data[index+1]=200;
        pixelsOut.data[index+2]=255;pixelsOut.data[index+3]=picture?44:57;
      }
    }
    g.putImageData(pixelsOut,0,0);
    return {ratio:bw/bh,points,edge,silhouette,anchor:i=>spread(points,i)};
  }
  function selectShape(next) {
    const prev = mode;
    mode = next;
    const result = template();
    if(!result){mode = prev;notify('轮廓太淡，请使用对比鲜明的图案。');return}
    art=result;
    for(const key of modes) $(key).setAttribute('aria-pressed',String(key===mode));
    replay();
  }
  function size(ctx,poster) {
    const w=ctx.canvas.width, h=ctx.canvas.height;
    const top=poster ? .18 : (root.querySelector('.ma-top').getBoundingClientRect().bottom+12)/height;
    const bottom=poster ? .79 : (root.querySelector('.ma-tools').getBoundingClientRect().top-18)/height;
    const u = Math.min(w/1250,h/700);
    const cy = h*(top+bottom)/2;
    const fit = Math.min(w*.77/art.ratio, Math.max(h*.12,h*(bottom-top)*.86));
    return {w,h,cy,u,ax:fit*art.ratio,ay:fit};
  }
  // 主星位置只取决于星号与当前图案。增加新同学时，已有星位不会移动。
  function layout(ctx,poster=false) {
    const dim=size(ctx,poster);
    const {w,h,u,cy,ax,ay}=dim;
    const scale = clamp(Math.sqrt(ax*ay/220000),u*.52,u*1.4);
    const bg = surface(w,h), c=bg.getContext('2d');
    c.fillStyle='#031432';c.fillRect(0,0,w,h);
    if(sky?.naturalWidth) {
      const fit=Math.max(w/sky.naturalWidth,h/sky.naturalHeight);
      c.drawImage(sky,(w-sky.naturalWidth*fit)/2,h-sky.naturalHeight*fit,sky.naturalWidth*fit,sky.naturalHeight*fit);
    }
    const veil=c.createLinearGradient(0,0,0,h);
    veil.addColorStop(0,'#020d25e6');veil.addColorStop(.25,'#02112c99');
    veil.addColorStop(.58,'#02112c7c');veil.addColorStop(.84,'#02112c8f');veil.addColorStop(1,'#010b21eb');
    c.fillStyle=veil;c.fillRect(0,0,w,h);
    const shade=c.createRadialGradient(w/2,cy,0,w/2,cy,Math.max(ax,ay)*.95);
    shade.addColorStop(0,'#071b3cd6');shade.addColorStop(.53,'#031432a8');shade.addColorStop(1,'#03143200');
    c.fillStyle=shade;c.fillRect(0,0,w,h);
    c.fillStyle='#e7f6ff';
    for(let i=0;i<340;i++) {
      c.globalAlpha=.12+hash(i,1)*.64;
      c.beginPath();c.arc(w*hash(i,2),h*hash(i,3),u*(.25+hash(i,4)),0,TAU);c.fill();
    }
    c.globalAlpha=1;
    const orbit=Math.max(ax*.65,ay*.93);
    const palette=stars.length ? [...new Set(stars.map(s=>colors[s.color]))] : dustColors;
    function create(q,i,kind) {
      const x=w/2+ax*q.x,y=cy+ay*q.y;
      const color=palette[Math.floor(palette.length*hash(i,19))];
      const angle=hash(i,5)*TAU;
      return {x,y,color,kind,angle,delay:hash(i,6)*.42+q.x*.12+.06,phase:hash(i,7)*TAU,
        radius:(.36+hash(i,8)*.51)*Math.max(orbit,w*.5),r:(.68+hash(i,9)*1.22)*scale};
    }
    const dust=art.points.map((q,i)=>create(q,i,0)).concat(art.edge.map((q,i)=>create(q,4000+i,1)));
    const focus=stars.map(s=>({...create(art.anchor(s.id),s.id+6000,2),id:s.id,color:colors[s.color]}));
    return {...dim,scale,bg,orbit,dust,focus,poster};
  }
  function orbitLines(ctx,sc,time) {
    const {w,cy,u,orbit,ay} = sc;
    const rx=Math.min(orbit,w*.452),ry=Math.min(ay*.33,rx*.36);
    ctx.save();ctx.translate(w/2,cy);ctx.rotate(-.27);
    ctx.lineWidth=.84*u;
    for(let i=0;i<2;i++) {
      ctx.strokeStyle=i?'#a2fced41':'#abbfff55';
      ctx.beginPath();ctx.ellipse(0,0,rx,ry,0,0,TAU);ctx.stroke();
      const t=time*.12+i*3.8+.54;
      const x=rx*Math.cos(t),y=ry*Math.sin(t);
      ctx.drawImage(glow(i?'#ffd4a5':'#abfff4'),x-20*u,y-20*u,u*40,u*40);
      ctx.rotate(.47);
    }
    ctx.restore();
  }
  function position(p,sc,phase) {
    const q=clamp((phase-p.delay)/.45),f=1-q*q*(3-2*q);
    const a=p.angle+f*1.26;
    const x=p.x+(sc.w/2+Math.cos(a)*p.radius-p.x)*f;
    const y=p.y+(sc.cy+Math.sin(a)*p.radius*.65-p.y)*f;
    return {x,y};
  }
  function sparkle(ctx,x,y,r,color) {
    ctx.drawImage(glow(color),x-r*6,y-r*6,r*12,r*12);
    ctx.fillStyle='#fff';ctx.beginPath();
    ctx.moveTo(x-r*1.12,y);ctx.quadraticCurveTo(x,y,x,y-r*1.75);
    ctx.quadraticCurveTo(x,y,x+r*1.12,y);ctx.quadraticCurveTo(x,y,x,y+r*1.75);
    ctx.quadraticCurveTo(x,y,x-r*1.12,y);ctx.fill();
  }
  function trace(ctx,sc,elapsed,time,arrival=1) {
    const {w,h,cy,u,scale,dust,focus} = sc;
    const phase=clamp(elapsed/2950);
    ctx.drawImage(sc.bg,0,0);
    orbitLines(ctx,sc,time);
    ctx.save();
    ctx.globalCompositeOperation='lighter';
    ctx.globalAlpha=clamp((phase-.52)*2.5)*(mode==='heart' ? .27 : 1);
    ctx.drawImage(art.silhouette,(w-sc.ax)*.5,cy-sc.ay*.5,sc.ax,sc.ay);
    const alpha = stars.length ? 1 : .65;
    for(let i=0;i<dust.length;i++) {
      const p=dust[i], {x,y}=phase<1?position(p,sc,phase):p;
      const wave=Math.sin(time*1.65+p.phase);
      const r=p.r*(1+wave*.22);
      ctx.globalAlpha=alpha*((p.kind ? .64 : .46)+wave*.19);
      if(i%4===0)ctx.drawImage(glow(p.color),x-5*r,y-5*r,10*r,10*r);
      ctx.fillStyle=p.color;
      ctx.beginPath();ctx.arc(x,y,r,0,TAU);ctx.fill();
      if(i%86===0) sparkle(ctx,x,y,r*1.65,p.color);
    }
    ctx.globalAlpha=1;
    const dense=clamp(Math.sqrt(9/Math.max(focus.length,1)),.15,1);
    for(const p of focus) {
      const justArrived = p.id >= newStar && arrival < 1;
      const pathPhase = justArrived ? arrival*.45 + p.delay : phase;
      const {x,y}=pathPhase>=1?p:position(p,sc,pathPhase);
      const r=8.4*scale*dense*(1+.13*Math.cos(time*1.58+p.phase));
      sparkle(ctx,x,y,chosen===p.id ? Math.max(r,8*u) : r,p.color);
      if(chosen===p.id || (justArrived&&arrival>.55)) {
        ctx.save();ctx.translate(x,y);ctx.rotate(time*.43);
        ctx.strokeStyle=chosen===p.id?'#fff':p.color;
        ctx.lineWidth=1.5*u;
        for(let j=0;j<4;j++) {
          ctx.beginPath();ctx.arc(0,0,(chosen===p.id?26:30*(1-arrival))*u,.14,1.22);ctx.stroke();
          ctx.rotate(TAU/4);
        }
        ctx.restore();
      }
    }
    ctx.restore();
    if(sc.poster) caption(ctx,sc);
  }
  function caption(ctx,sc) {
    const {w,h,u}=sc;
    const label=(str,x,y,scale,col='#fff',bold=600,align='left')=>{
      ctx.fillStyle=col;ctx.textAlign=align;ctx.textBaseline='middle';
      ctx.font=bold+' '+scale*u+'px "Microsoft YaHei","PingFang SC",sans-serif';
      ctx.fillText(str,x*w,y*h);
    };
    const date=getDate();
    label('万人星绘',.053,.092,34);
    label('共创纪念  /  '+shapeName(),.055,.152,16,'#b6fff5');
    label([date.getFullYear(),date.getMonth()+1,date.getDate()].join('  ·  '),.944,.105,20,'#daf4ff',500,'right');
    label(statsText(),.054,.904,22);
    label(chosen!=null ? '我的星光   /   '+details() : '此刻，我们在同一片星空。',.944,.904,19,'#cbfcf8',500,'right');
    ctx.strokeStyle='#d5f5ff73';ctx.lineWidth=u*.9;ctx.beginPath();ctx.moveTo(w*.054,h*.843);
    ctx.lineTo(w*.945,h*.843);ctx.stroke();
  }
  function statsText() {
    if(!stars.length) return '图案预览  ·  尚未点亮';
    if(stars[0].id===0) return '本机彩排  ·  1 颗演示星';
    return '星光  '+stars.length+'  颗     /     参与设备  '+data.makers+'  台';
  }
  function details() {
    const p = stars.find(item=>item.id===chosen);
    return p ? (p.id===0?'彩排星光':'第 '+p.id+' 颗星')+'  ·  '+names[p.color] : '';
  }
  function update() {
    const demo = stars[0]?.id===0;
    $('status').innerHTML = '<i></i>'+(demo ? '本机彩排' : !stars.length ? '图案预览' :
      '点亮 <strong>'+stars.length+'</strong> 颗星');
    $('caption').textContent = chosen!=null ? details() : !stars.length ? '在手机或本机彩排中点亮第一颗星，加入共创。' :
      demo ? '彩排星光不计入现场统计' : '按手机上的星号，找到你点亮的那颗星。';
    $('clear').hidden = chosen==null;
    $('find').disabled = !stars.length || !!job;
    $('art').setAttribute('aria-label',shapeName()+' · '+statsText()+' '+details());
  }
  function draw(now) {
    if(root.hidden || !scene) return;
    const elapsed=reduced.matches?4000:now-start;
    const arrival=reduced.matches?1:clamp((now-lastJoin)/1650);
    trace(pen,scene,elapsed,reduced.matches?0:elapsed/1000,arrival);
  }
  function animate() {
    cancelAnimationFrame(frame);
    draw(performance.now());
    if(root.hidden || document.hidden || reduced.matches) return;
    function tick(now) {
      if(root.hidden || document.hidden || reduced.matches)return;
      if(now-last > (now-start<3250 || now-lastJoin<1750 ? 30 : 66)){
        draw(now);last=now;
      }
      frame=requestAnimationFrame(tick);
    }
    frame=requestAnimationFrame(tick);
  }
  function resize() {
    if(root.hidden || !art) return;
    width = canvas.clientWidth; height = canvas.clientHeight;
    const dpr = Math.min(devicePixelRatio||1, 2, 2048/Math.max(width,height));
    canvas.width = Math.round(width*dpr);canvas.height = Math.round(height*dpr);
    scene=layout(pen);animate();
  }
  function replay() {
    start=performance.now();lastJoin=-2000;update();resize();
  }
  function sync(next) {
    if(job){job.next=next;return}
    const reset=room!==next.round;
    room=next.round;data=next;
    const all=next.artStars || next.stars || [];
    const real = all.filter(x=>x.id>0);
    const demo=all.find(x=>x.id===0)||next.demo;
    const list=real.length?real:demo?[demo]:[];
    const changed=reset || stars.length!==list.length || list.at(-1)?.id!==stars.at(-1)?.id ||
      (demo && !real.length && (demo.key!==stars[0]?.key || demo.color!==stars[0]?.color));
    if(!changed) return;
    if(reset) {
      $('pop').hidden=true;
      if(mode==='text'||mode==='image')mode='heart';
      customMask=null;text='';loadId++;
    }
    const prev = stars;
    stars=list;
    if(reset || !stars.some(p=>p.id===chosen)) chosen=null;
    if(root.hidden)return;
    if(reset || !prev.length || prev[0].id===0) return selectShape(mode);
    newStar=prev.at(-1).id+1;lastJoin=performance.now();update();
    scene=layout(pen);draw(lastJoin);
  }
  function open() {
    if(!root.hidden)return;
    previous=document.activeElement;
    root.hidden=false;
    $('back').focus();
    selectShape(mode);
  }
  function close() {
    if(root.hidden)return;
    if(job) job.cancel();
    loadId++;
    root.hidden=true;
    $('note').hidden=$('pop').hidden=true;
    cancelAnimationFrame(frame);clearTimeout(noteTimer);
    scene=null;
    previous?.focus();
  }
  function find(id) {
    chosen=id;
    update();resize();
  }
  function promptFor(key) {
    draft=key;
    const lookup=key==='find';
    if(lookup && stars[0]?.id===0)return find(0);
    $('question').textContent=lookup?'定位我的星光':'写下班名';
    $('help').textContent=lookup ? '输入手机点亮时的星号，保存带定位标记的海报。' : '最多 8 个字，短一些在投影上更清楚。';
    $('input').maxLength=lookup?4:8;
    $('input').inputMode=lookup?'numeric':'text';
    $('input').value=lookup?(chosen??stars.at(-1)?.id??''):text;
    $('input').placeholder=lookup?'输入星号':'例如 计应一班';
    $('submit').textContent=lookup?'定位':'生成星绘';
    $('pop').hidden=false;$('input').select();
  }
  function cancelPrompt() {
    $('pop').hidden=true;$(draft).focus();
  }
  function submit() {
    const value=$('input').value.trim();
    if(draft==='find'){
      const id=Number(value);
      if(!/^[0-9]+$/.test(value)||!stars.some(p=>p.id===id)) {
        $('help').textContent='本场还没有这个星号，当前为 1 至 '+stars.at(-1)?.id+'。';return;
      }
      find(id);
    } else {
      if(!value){$('help').textContent='请先输入班名。';return}
      text=value;selectShape('text');
    }
    cancelPrompt();
  }
  async function readPicture() {
    const [file]=$('file').files;
    $('file').value='';
    if(!file)return;
    if(!['image/jpeg','image/png','image/webp'].includes(file.type) || file.size>6*1024*1024)
      return notify('请选择 6 MB 以内的 PNG、JPG 或 WebP 图片。');
    const image=new Image(), url=URL.createObjectURL(file), id=++loadId;
    try {
      image.src=url;await image.decode();
      if(root.hidden || id!==loadId || job)return;
      const fit = Math.min(900/image.naturalWidth,720/image.naturalHeight);
      const el=surface(Math.max(1,image.naturalWidth*fit),Math.max(1,image.naturalHeight*fit));
      el.getContext('2d').drawImage(image,0,0,el.width,el.height);
      const shape=sample(el,true);
      if(!shape)return notify('未能提取轮廓，推荐透明背景或纯色背景的校徽。');
      customMask=shape;selectShape('image');
      notify('校徽已在本机转为星绘。');
    } catch {notify('图片未能打开，请换一张试试。')}
    finally {URL.revokeObjectURL(url)}
  }
  function download(blob,suffix) {
    if(!blob?.size)return notify('导出失败，请重试或换用其他浏览器。');
    const a=document.createElement('a'),url=URL.createObjectURL(blob);
    a.download='刻名-万人星绘-'+(data.since||Date.now())+(chosen==null?'':'-星号'+chosen)+'.'+suffix;
    a.href=url;a.click();
    setTimeout(()=>URL.revokeObjectURL(url),60000);
  }
  function poster() {
    const image=surface(1920,1080),ctx=image.getContext('2d');
    trace(ctx,layout(ctx,true),4000,3.5);
    image.toBlob(blob=>download(blob,'png'),'image/png');
  }
  const mime = window.MediaRecorder?.isTypeSupported && canvas.captureStream &&
    ['video/mp4;codecs=avc1.42001f','video/webm;codecs=vp8','video/webm'].find(m=>MediaRecorder.isTypeSupported(m));
  $('video').hidden=!mime;
  function record() {
    if(job) return job.cancel();
    // 输出固定 16:9 动画。录制时暂存快照，避免实时人数和画面中途变化。
    const clip=surface(1280,720),ctx=clip.getContext('2d'), view=layout(ctx,true);
    const chunks=[],label=$('video').innerHTML;
    let stream,recorder,interval,finished=false,cancelled=false;
    function finish(error=false) {
      if(finished)return;
      finished=true;clearInterval(interval);
      stream?.getTracks().forEach(t=>t.stop());
      for(const btn of root.querySelectorAll('button')) btn.disabled=false;
      $('video').innerHTML=label;$('video').setAttribute('aria-label','录制短片');$('video').title='录制短片';
      const next=job?.next;job=null;
      if(error)notify('当前浏览器无法录制，请先保存海报。');
      else if(!cancelled)download(new Blob(chunks,{type:mime}),mime.includes('mp4')?'mp4':'webm');
      if(next)sync(next);
      update();
    }
    function cancel() {
      cancelled=true;
      if(recorder?.state==='recording')recorder.stop();
      finish();
    }
    try {
      stream=clip.captureStream(24);
      recorder=new MediaRecorder(stream,{mimeType:mime,videoBitsPerSecond:5_000_000});
      recorder.ondataavailable=e=>{if(e.data?.size)chunks.push(e.data)};
      recorder.onerror=()=>finish(true);
      recorder.onstop=()=>finish();
      job={cancel};
      for(const btn of root.querySelectorAll('button')) btn.disabled=btn!==$('video') && btn!==$('back');
      $('video').setAttribute('aria-label','取消录制');$('video').title='取消录制';
      recorder.start();
      const begin=performance.now();
      replay();
      const tick=()=>{
        const elapsed=performance.now()-begin;
        $('video').textContent='取消录制 · '+Math.ceil(Math.max(0,6000-elapsed)/1000)+'s';
        trace(ctx,view,elapsed,elapsed/1000);
        if(elapsed>=6000){clearInterval(interval);if(recorder.state==='recording')recorder.stop()}
      };
      tick();interval=setInterval(tick,1000/24);
    } catch {finish(true)}
  }
  for(const key of ['heart','php','year']) $(key).onclick=()=>selectShape(key);
  $('back').onclick=close;
  $('find').onclick=()=>promptFor('find');
  $('text').onclick=()=>promptFor('text');
  $('clear').onclick=()=>find(null);
  $('cancel').onclick=cancelPrompt;
  $('submit').onclick=submit;
  $('image').onclick=()=>$('file').click();
  $('image').title='选用本机校徽，推荐透明背景的 PNG';
  $('file').onchange=readPicture;
  $('poster').onclick=poster;
  $('video').onclick=record;
  $('replay').onclick=()=>{
    if(reduced.matches)notify('已开启减少动态效果，当前展示静态星绘。');
    replay();
  };
  canvas.onclick=e=>{
    if(job||!$('pop').hidden||!scene||!stars.length)return;
    const box=canvas.getBoundingClientRect(),ratio=canvas.width/box.width;
    const x=(e.clientX-box.left)*ratio,y=(e.clientY-box.top)*ratio;
    let candidate,dist=25*ratio;
    for(const p of scene.focus){
      const d=Math.hypot(p.x-x,p.y-y);
      if(d<dist) {candidate=p.id;dist=d}
    }
    if(candidate!=null)find(candidate);
  };
  document.addEventListener('keydown',e=>{
    if(root.hidden||e.isComposing)return;
    if(e.key==='Escape'){
      e.preventDefault();e.stopImmediatePropagation();
      if(!$('pop').hidden)cancelPrompt();
      else if(job)job.cancel();
      else close();
    } else if(e.key==='Enter' && document.activeElement===$('input')) {
      e.preventDefault();submit();
    } else if(e.key==='Tab') {
      const container=$('pop').hidden?root:$('pop');
      const items=[...container.querySelectorAll('button:not(:disabled),input')].filter(el=>el.offsetWidth);
      const first=items[0],end=items.at(-1);
      if(e.shiftKey&&document.activeElement===first){e.preventDefault();end.focus()}
      else if(!e.shiftKey&&document.activeElement===end){e.preventDefault();first.focus()}
    }
  },true);
  window.addEventListener('resize',resize);
  sky?.addEventListener('load',resize);
  reduced.addEventListener?.('change',animate);
  document.addEventListener('visibilitychange',()=>{
    if(document.hidden&&job)job.cancel();
    if(!root.hidden)animate();
  });
  return {open,sync,close};
})();

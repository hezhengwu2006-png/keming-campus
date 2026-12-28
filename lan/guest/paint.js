'use strict';
function disc(g,x,y,r,color){g.beginPath();g.arc(x,y,r,0,Math.PI*2);g.fillStyle=color;g.fill()}
const Paint=(()=>{
 const W=900,H=540;
 const cache=new Map(),jobs=new WeakMap(),models=new WeakMap();
 const font={
   sans:'"PingFang SC","Microsoft YaHei",system-ui,sans-serif',
   serif:'"Songti SC","SimSun","Noto Serif CJK SC",serif',
   kai:'"Kaiti SC","KaiTi","STKaiti","STSong",serif',
   mono:'"SFMono-Regular",Consolas,monospace'
 };
 function picture(url){
   if(!url)return Promise.resolve(null);
   if(cache.has(url))return cache.get(url);
   const task=new Promise((resolve,reject)=>{
     const image=new Image();image.onload=()=>resolve(image);
     image.onerror=()=>{cache.delete(url);reject(Error('名片素材未能载入，请刷新重试。'))};
     image.src=window.KM_PLATES?.[url]||url;
   });
   if(cache.size>28)cache.delete(cache.keys().next().value);
   cache.set(url,task);return task;
 }
 function rect(g,x,y,w,h,r,c){
   g.beginPath();
   if(g.roundRect)g.roundRect(x,y,w,h,r);else g.rect(x,y,w,h);
   if(c){g.fillStyle=c;g.fill()}
 }
 function stroke(g,x1,y1,x2,y2,color,w=1){
   g.strokeStyle=color;g.lineWidth=w;g.beginPath();g.moveTo(x1,y1);g.lineTo(x2,y2);g.stroke();
 }
 function label(g,s,x,y,size,clr,width,type='sans',weight=400,align='left'){
   g.save();g.textBaseline='middle';g.fillStyle=clr;g.textAlign=align;
   g.font=weight+' '+size+'px '+font[type];
   const n=g.measureText(s).width;
   if(width&&n>width)g.font=weight+' '+Math.max(13,Math.floor(size*width/n))+'px '+font[type];
   g.fillText(s,x,y,width||W);g.restore()
 }
 function blend(c,to,n){
   return KM.hex(c.slice(1).match(/../g).map(v=>Math.round(parseInt(v,16)*(1-n)+to*n)));
 }
 function base(g,image,p,light){
   g.drawImage(image,0,0,W,H);
   const orig=KM.basePalette[p.id];
   if(KM.hex(orig.main)!==p.main||KM.hex(orig.accent)!==p.accent){
     const tone=g.createLinearGradient(0,0,850,385);
     tone.addColorStop(0,p.main);tone.addColorStop(.65,p.main);tone.addColorStop(1,p.accent);
     g.save();g.globalCompositeOperation='color';g.globalAlpha=.86;
     g.fillStyle=tone;g.fillRect(0,0,W,H);g.restore();
     g.fillStyle=p.main+(light?'12':'1a');g.fillRect(0,0,W,H);
   }
   const wash=g.createLinearGradient(0,0,530,0);
   wash.addColorStop(0,light?'#fffbef37':'#00071830');
   wash.addColorStop(1,light?'#fffbef00':'#00071800');
   g.fillStyle=wash;g.fillRect(0,0,W,360);
 }
 function portrait(g,v,photo,x,y,size,ink,tint,light){
   const radius=v.style.shape==='circle'?size/2:Math.round(size*.18);
   g.save();rect(g,x-5,y-5,size+10,size+10,radius+5);g.lineWidth=1.6;g.strokeStyle=tint+'b5';g.stroke();
   rect(g,x,y,size,size,radius,light?'#fffaf2c0':'#ffffff15');g.clip();
   if(photo)g.drawImage(photo,x,y,size,size);
   else{
     const grad=g.createLinearGradient(x,y,x+size,y+size);
     grad.addColorStop(0,v.palette.main+(light?'20':'99'));grad.addColorStop(1,v.palette.accent+(light?'1a':'3d'));
     g.fillStyle=grad;g.fillRect(x,y,size,size);
     label(g,Array.from(v.name)[0]||'名',x+size/2,y+size*.53,size*.55,ink,size*.8,v.style.font,650,'center');
   }
   g.restore()
 }
 function seal(g,v,x,y){
   const s=Array.from(v.name).slice(0,4),n=s.length;
   g.save();g.translate(x,y);g.rotate(-.035);
   rect(g,0,0,58,68,5,'#ad332eeb');
   rect(g,3,3,52,62,4);g.lineWidth=1;g.strokeStyle='#f7e7c9cc';g.stroke();
   for(let i=0;i<n;i++)label(g,s[i],n===4?41-24*Math.floor(i/2):29,n===4?21+28*(i%2):6+56*(i+.5)/n,Math.min(34,n===4?22:55/n),'#fff0d6',38,'kai',600,'center');
   g.restore()
 }
 function soundLine(g,v,p){
   const coords=Array.from({length:8},(_,i)=>[72+108*i,425+Math.sin(i*1.6+(v.name.codePointAt(i%v.name.length)||1)*.71)*42]);
   const color=g.createLinearGradient(20,0,865,0);
   color.addColorStop(0,blend(p.main,255,.6));color.addColorStop(.55,'#d9f3ff');color.addColorStop(1,blend(p.accent,255,.45));
   g.save();
   for(let i=0;i<5;i++)stroke(g,0,385+i*24,900,385+i*24,'#d3eeff14',1.3);
   function curve(offset){
     g.moveTo(-6,453+offset);g.bezierCurveTo(12,444+offset,36,coords[0][1]+offset,...coords[0]);
     for(let i=1;i<coords.length;i++){
       const [x,y]=coords[i],prev=coords[i-1];
       g.bezierCurveTo(x-57,prev[1]+offset,x-51,y-offset,x,y);
     }
     g.bezierCurveTo(872,coords[7][1]+offset,870,416,904,408-offset);
   }
   g.beginPath();curve(0);g.lineTo(905,540);g.lineTo(0,540);g.closePath();
   const reflection=g.createLinearGradient(0,384,0,540);reflection.addColorStop(0,blend(p.main,255,.63)+'54');reflection.addColorStop(1,p.main+'00');g.fillStyle=reflection;g.fill();
   for(let i=-3;i<=3;i++){
     g.beginPath();curve(i*12);g.lineWidth=i===0?2.8:1;
     g.strokeStyle=color;g.globalAlpha=i===0?1:.20;g.stroke();
   }
   g.globalAlpha=1;coords.forEach(([x,y],i)=>{
     const tint=i>4?blend(p.accent,255,.38):blend(p.main,255,.64);
     g.shadowBlur=19;g.shadowColor=tint;disc(g,x,y,9,tint);g.shadowBlur=0;
     disc(g,x,y,4,'#ffffff');disc(g,x,y,15,tint+'31');
     stroke(g,x,y+19,x,490,'#d3eeff35');
   });g.restore()
 }
 function code39(g,n){
   const s=n.toUpperCase().replace(/[^A-Z0-9]/g,'').slice(0,16);
   const bars=Array.from('*'+s+'*',c=>KM.patterns[c]+'n').join('');
   const length=Array.from(bars,ch=>ch==='w'?3:1).reduce((sum,v)=>sum+v,0)-1;
   const unit=Math.min(3,Math.max(1,Math.floor(415/(length+15))));
   const y=379,cx=633;
   rect(g,420,y,426,111,11,'#fff');
   let x=Math.round(cx-unit*length/2);
   g.fillStyle='#061018';
   for(const [i,ch] of Array.from(bars).entries()){
     const width=(ch==='w'?3:1)*unit;
     if(i%2===0)g.fillRect(x,y+13,width,60);
     x+=width;
   }
   label(g,s,cx,y+91,18,'#101d2a',363,'mono',500,'center');
 }
 function front(g,v,photo,score,c,planes){
   const {base:style,font:f,shape,size,line}=v.style;
   const {ink,second,tint,light}=c;
   const isClassic=style==='classic',sound=style==='sound';
   if(v.shared){
     if(line){stroke(g,54,53,129,53,tint,3);disc(g,143,53,3,tint)}
   }else if(line){
     stroke(g,54,52,85,52,tint,4);
     label(g,v.number,100,53,20,second,345,'mono',500);
   }else label(g,v.number,54,53,20,second,370,'mono',500);
   const x=55,y=108,w=99;
   portrait(planes?.portrait||g,v,photo,x,y,w,ink,tint,light);
   label(g,v.name,184,143,61*size/100,ink,style==='sound'?290:303,f,700);
   label(g,v.major,186,197,23,second,style==='sound'?282:300,f,500);
   label(g,v.group,55,264,24,ink,385,f,500);
   if(isClassic){
     rect(g,52,350,600,96,17,'#ffffff16');
     rect(g,52,350,600,96,17);g.lineWidth=1.2;g.strokeStyle='#ffffff44';g.stroke();
     if(line)stroke(g,73,377,73,419,tint,3);
     label(g,v.motto,92,398,25,ink,532,'serif',500);
     seal(g,v,755,363);
   }else{
     const y=light?318:326;
     if(line)stroke(g,56,y-11,56,y+10,tint,3);
     const chars=Array.from(v.motto);
     const lines=chars.length>19?[chars.slice(0,15).join(''),chars.slice(15).join('')]:[v.motto];
     lines.forEach((s,i)=>label(g,s,line?71:55,y+26*i,23,second,light?370:405,light?f:'serif',500));
     if(light)seal(g,v,522,103);
     if(sound)soundLine(g,score,v.palette);
   }
   if(style==='orbit'||style==='city'){
     const grad=g.createLinearGradient(0,0,535,0);
     grad.addColorStop(0,tint);grad.addColorStop(1,tint+'00');
     if(line)stroke(g,55,453,455,453,grad,1.3);
     for(let i=0;i<4;i++)disc(g,57+i*13,453,i?1.8:4,tint)
   }
 }
 function back(g,v,score,c){
   const {font:f,base:style,size,line}=v.style;
   const {ink,second,light,tint}=c;
   g.save();const grad=g.createLinearGradient(0,0,655,0);
   grad.addColorStop(0,light?'#fffdf0b0':'#03071680');
   grad.addColorStop(.74,light?'#fffdf092':'#02091b64');
   grad.addColorStop(1,light?'#fffdf000':'#02091b00');
   g.fillStyle=grad;g.fillRect(0,0,W,357);g.restore();
   if(light&&!v.shared){rect(g,37,364,350,136,13,'#fffcf2e0')}
   label(g,v.name,55,92,56*size/100,ink,498,f,700);
   label(g,v.majorTitle||'专业',56,175,18,second,95,'sans',500);label(g,v.major,135,176,26,ink,372,f,500);
   if(v.group){label(g,'班级',56,230,18,second,95,'sans',500);label(g,v.group,135,231,26,ink,372,f,500)}
   if(style==='sound'){
     if(!v.shared)label(g,'学号',56,285,18,second,95,'sans',500);if(!v.shared)label(g,v.number,135,286,26,ink,357,'mono',500);
     constellation(g,v,58,379,285,100,tint);
   }else if(!v.shared){
     label(g,'学号',56,407,19,second,96,'sans',500);
     label(g,v.number,56,452,30,ink,309,'mono',500);
   }
   if(line)stroke(g,55,344,846,344,tint+'a0',1.3);
   if(v.shared){
     const start=style==='sound'?400:54;
     if(light)rect(g,start-9,378,851-start,96,16,'#fffcf2d9');
     const lineWidth=style==='sound'?413:743;
     const chars=Array.from(v.motto);
     const parts=chars.length>18&&style==='sound'?[chars.slice(0,14).join(''),chars.slice(14).join('')]:[v.motto];
     parts.forEach((str,i)=>label(g,str,start+10,parts.length===1?429:412+i*36,26,ink,lineWidth,'serif',500));
   }else code39(g,v.number);
 }
 function constellation(g,v,x,y,w,h,c){
   let seed=8011;
   for(const a of v.name+'~'+v.palette.id)seed=(Math.imul(seed,31)+a.codePointAt(0))>>>0;
   const rand=()=>((seed=(Math.imul(seed,1664525)+1013904223)>>>0)/4294967296);
   const points=Array.from({length:7},(_,i)=>[x+(i+rand()*.48)*w/6.5,y+(.18+.65*rand())*h]);
   g.save();g.lineJoin='round';g.strokeStyle=c+'a8';g.lineWidth=1.5;g.beginPath();
   points.forEach(([a,b],i)=>i?g.lineTo(a,b):g.moveTo(a,b));g.stroke();
   points.forEach(([a,b],i)=>{
     const r=i===3?5.6:2.8+rand()*1.6;
     g.shadowColor=c;g.shadowBlur=16;disc(g,a,b,r*1.14,c);g.shadowBlur=0;disc(g,a,b,r*.55,'#fff');
     if(i===3||i===0||i===5){stroke(g,a-10,b,a+10,b,c,1.1);stroke(g,a,b-13,a,b+13,c,1.1)}
   });
   g.restore();
 }
 function night(g,v,photo,side,c,planes){
   const tint=blend(v.palette.main,255,.64),warm=blend(v.palette.accent,255,.55);
   const glow=g.createLinearGradient(0,0,888,500);
   glow.addColorStop(0,v.palette.main+'44');glow.addColorStop(.54,v.palette.main+'2b');glow.addColorStop(1,v.palette.accent+'70');
   g.save();g.globalCompositeOperation='color';g.fillStyle=glow;g.fillRect(0,0,W,H);g.restore();
   const shade=g.createLinearGradient(0,0,850,0);shade.addColorStop(0,'#020d25a8');shade.addColorStop(.74,'#03133130');shade.addColorStop(1,'#0413310d');
   g.fillStyle=shade;g.fillRect(0,0,W,H);
   const bottom=g.createLinearGradient(0,326,0,540);bottom.addColorStop(0,'#02071a00');bottom.addColorStop(1,'#010b1ce0');
   g.fillStyle=bottom;g.fillRect(0,326,W,220);
   if(planes)g=planes.text;
   if(side){
     g.fillStyle='#04152a45';g.fillRect(0,0,W,H);
     constellation(g,v,465,46,361,143,tint);
     label(g,v.name,55,105,54,'white',374,'sans',700);
     label(g,v.major,55,183,27,tint,390,'sans',550);
     if(v.group)label(g,v.group,55,234,25,'#f3f9ff',400,'sans',500);
     if(!v.shared){
       label(g,'学号',55,410,20,tint,130);label(g,v.number,55,455,29,'#fff',315,'mono',550);code39(g,v.number);
     }else{
       stroke(g,55,404,845,404,tint+'72',1.2);
       label(g,v.motto,55,463,29,'#f8feff',765,'serif',500);
     }
     return;
   }
   stroke(g,55,57,125,57,tint,2);disc(g,138,57,3.5,warm);
   if(!v.shared)label(g,v.number,164,57,20,'#deefff',312,'mono',500);
   const x=v.photo?176:52;
   if(v.photo)portrait(planes?.portrait||g,v,photo,57,114,94,'#fff',tint,false);
   label(g,v.name,x,143,73,'#fff',v.photo?316:415,'sans',700);
   label(g,[v.major,v.group].filter(Boolean).join('   ·   '),x+3,217,24,tint,385,'sans',500);
   constellation(g,v,555,155,281,133,warm);
   stroke(g,55,446,55,477,warm,3);
   label(g,v.motto,75,461,28,'#fff',700,'serif',500);
 }
 async function draw(canvas,v,side=0){
   const key={};jobs.set(canvas,key);
   const s=v.style,p=v.palette,b=side&&s.base==='sound'?'sound_back':s.base;
   const [image,photo]=await Promise.all([picture(b==='night'?'/plates/night.webp':'/plates/'+b+'-'+p.id+'.webp'),picture(side?'':v.photo)]);
   if(jobs.get(canvas)!==key)return false;
   const model={v,side,b,image,photo,p};
   models.set(canvas,model);
   render(canvas,model);return true;
 }
 function render(canvas,{v,side,b,image,photo,p},planes){
   const g=canvas.getContext('2d');
   const light=b==='hills'||b==='classic'&&p.id==='celadon';
   const c={light,ink:light?'#102f31':'#ffffff',second:light?'#31484a':'#dce8f4',tint:light?blend(p.main,0,.43):blend(p.accent,255,.34)};
   g.save();g.setTransform(canvas.width/W,0,0,canvas.height/H,0,0);
   g.imageSmoothingQuality='high';
   base(g,image,p,light);
   const text=planes?.text||g;
   if(b==='night')night(g,v,photo,side,c,planes);else if(side)back(text,v,v,c);else front(text,v,photo,v,c,planes);
   g.restore();
 }
 // 只在打开全息预览时按需拆层。原始图片和打印始终沿用普通渲染。
 function depth(canvas,previous){
   const model=models.get(canvas);if(!model)return null;
   if(previous?.model===model)return previous;
   const width=canvas.width;
   const layer=()=>{
     const c=surface(width),ctx=c.getContext('2d');
     ctx.scale(width/W,c.height/H);return ctx;
   };
   const planes={model,bg:surface(width),text:layer(),portrait:layer()};
   render(planes.bg,model,planes);
   return planes;
 }
 function surface(width=W){
   const canvas=document.createElement('canvas');canvas.width=width;canvas.height=Math.round(width*.6);return canvas;
 }
 async function png(v,side){
   const canvas=surface();
   if(side===3){
     canvas.width=1896;canvas.height=650;
     const g=canvas.getContext('2d'),half=surface();
     g.fillStyle='#edf3f2';g.fillRect(0,0,1896,650);
     for(const [i,x] of [[0,36],[1,960]]){await draw(half,v,i);g.drawImage(half,x,74);label(g,i?'背面':'正面',x,43,23,'#163737',180,'sans',600)}
   }else if(side===2){
     canvas.height=H*2;
     const g=canvas.getContext('2d'),half=surface();
     for(const i of [0,1]){await draw(half,v,i);g.drawImage(half,0,H*i)}
   }else await draw(canvas,v,side);
   return new Promise((resolve,reject)=>canvas.toBlob(b=>b?resolve(b):reject(Error('无法导出图片，请重试。')),'image/png'))
 }
 return {surface,draw,png,depth,clear:()=>cache.clear()};
})();

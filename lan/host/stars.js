'use strict';
// 装饰星空、彩排信号、真实星光分别绘制。所有星位仅由本场序号决定。
const Sky=(()=>{
 const hues={teal:'#66e1d2',blue:'#8fc7ff',celadon:'#b1f5d1',orange:'#ffbc7d',green:'#90e89e',ink:'#e0e7ff',plum:'#d7b0ff',sakura:'#ffaec6'};
 const canvas=document.getElementById('lights'),g=canvas.getContext('2d'),field=document.getElementById('field');
 const reduced=matchMedia('(prefers-reduced-motion: reduce)');
 let width=0,height=0,last=0,stars=[],trial=null,box={},points=[],room='',latest=0,fx=[],paused=false;
 const frac=x=>x-Math.floor(x),mix=(n,s)=>frac(Math.sin(n*144.73+s*41.04)*9146.314);
 const twinkle=Array.from({length:120},(_,i)=>({x:mix(i,9),y:mix(i,6)*.71,size:.35+1.05*mix(i,5),phase:i*1.19}));
 function position(id,b){
   const u=id===0?.38:frac((id-1)*.61803399+.36);
   const v=id===0?.29:frac((id-1)*.41421356+.36);
   return {x:b.x+b.w*(.055+.89*u),y:b.y+b.h*(.11+.78*v)};
 }
 function layout(items,b,scale){
   const list=[];
   items.forEach(star=>{
     const p={...position(star.id,b),id:star.id,color:hues[star.color],to:null};
     let closest=(Math.min(b.w*.48,b.h*1.2))**2;
     const end=Math.max(0,list.length-100);
     for(let k=list.length-1;k>=end;k--){
       const q=list[k],dist=(q.x-p.x)**2+(q.y-p.y)**2;
       if(dist<closest&&dist>(scale*12)**2){p.to=q;closest=dist}
     }
     list.push(p);
   });
   return list;
 }
 function measure(){
   const frame=canvas.getBoundingClientRect(),f=field.getBoundingClientRect();
   width=frame.width;height=frame.height;
   const dpr=Math.min(2,window.devicePixelRatio||1,2500/Math.max(width,1));
   canvas.width=Math.round(width*dpr);canvas.height=Math.round(height*dpr);g.setTransform(dpr,0,0,dpr,0,0);
   box={x:f.left-frame.left,y:f.top-frame.top,w:f.width,h:f.height};
   points=layout(stars,box,1);
   draw(performance.now());
 }
 function gem(ctx,x,y,s,c,p){
   ctx.save();ctx.translate(x,y);
   const grad=ctx.createRadialGradient(0,0,0,0,0,s*4.5);
   grad.addColorStop(0,c+'ee');grad.addColorStop(.22,c+'5c');grad.addColorStop(1,c+'00');
   ctx.fillStyle=grad;ctx.fillRect(-s*4.5,-s*4.5,s*9,s*9);
   ctx.fillStyle=c;ctx.beginPath();
   ctx.moveTo(0,-s*1.65);ctx.quadraticCurveTo(s*.11,-s*.15,s*1.18,0);
   ctx.quadraticCurveTo(s*.11,s*.15,0,s*1.65);ctx.quadraticCurveTo(-s*.11,s*.15,-s*1.18,0);
   ctx.quadraticCurveTo(-s*.11,-s*.15,0,-s*1.65);ctx.fill();
   ctx.beginPath();ctx.arc(0,0,s*.32,0,Math.PI*2);ctx.fillStyle='#fff';ctx.fill();
   if(p!=null&&p<1){
     ctx.globalAlpha=(1-p)*.75;ctx.strokeStyle=c;ctx.lineWidth=1.4;
     ctx.beginPath();ctx.arc(0,0,s*(1.8+6*p),0,Math.PI*2);ctx.stroke();
     for(let i=0;i<11;i++){
       const a=i*2.4,r=(2+6*p)*s*(.4+mix(i,2)*.8);
       ctx.fillStyle=c;ctx.beginPath();ctx.arc(r*Math.cos(a),r*Math.sin(a),s*.17,0,Math.PI*2);ctx.fill();
     }
   }
   ctx.restore();
 }
 function paint(ctx,list,t,unit,animated){
   const dense=Math.min(1,Math.sqrt(45/Math.max(1,list.length)));
   ctx.save();
   ctx.lineWidth=unit*1.18;ctx.lineCap='round';
   for(const a of list)if(a.to){
     const line=ctx.createLinearGradient(a.x,a.y,a.to.x,a.to.y);
     line.addColorStop(0,a.color+'a1');line.addColorStop(1,a.to.color+'a1');
     ctx.strokeStyle=line;ctx.beginPath();ctx.moveTo(a.x,a.y);ctx.lineTo(a.to.x,a.to.y);ctx.stroke();
   }
   list.forEach(a=>{
     const effect=animated?fx.find(f=>f.id===a.id):null;
     const p=effect?Math.max(0,Math.min(1,(t-effect.start-400)/1450)):1;
     const s=Math.max(1.9,7.3*dense)*unit*(1+.14*Math.cos(a.id+(animated?t/640:0))+(1-p)*1.26);
     gem(ctx,a.x,a.y,s,a.color,p);
   });
   ctx.restore();
 }
 function signal(a,c,t,start,unit,move){
   const age=Math.max(0,t-start);
   if(age>5300)return;
   const r=Math.min(box.h/4,unit*43);
   const p=move?Math.min(1,age/700):1;
   const alpha=move?Math.min(1,(5300-age)/870):1;
   g.save();g.translate(a.x,a.y);
   // 先沿弧线落到本次星位，再留下旋转的观测环。
   if(p<1){
     const point=k=>[Math.min(box.w*.31,220*unit)*(1-k),-Math.sin((1-k)*1.58)*Math.min(155*unit,box.h*.46)];
     for(let j=0;j<25;j++){
       const f=Math.max(0,p-j*.017),b=point(f),d=point(Math.max(0,f-.017));
       g.globalAlpha=(1-j/25)*.93;g.lineWidth=unit*(.3+(25-j)*.12);
       g.strokeStyle=c;g.beginPath();g.moveTo(...b);g.lineTo(...d);g.stroke();
     }
     const tip=point(p);g.globalAlpha=1;gem(g,tip[0],tip[1],5*unit,c,1);
   }
   g.globalAlpha=alpha*.94;g.strokeStyle=c;g.shadowColor='#011127';g.shadowBlur=5;g.lineWidth=Math.max(1,unit*1.6);
   g.rotate(move?age/2450:.3);
   for(let j=0;j<4;j++){
     const turn=0;
     g.beginPath();g.arc(0,0,r,turn+.08,turn+1.08);g.stroke();
     g.beginPath();g.moveTo(r-4,0);g.lineTo(r+5,0);g.stroke();
     g.rotate(Math.PI/2);
   }
   g.globalAlpha=alpha*.75;g.lineWidth=1;g.beginPath();g.arc(0,0,r*.73,0,2*Math.PI);g.stroke();
   g.restore();
 }
 function draw(t){
   if(width<1)return;
   g.clearRect(0,0,width,height);
   const s=Math.max(.75,Math.min(1.8,width/1250)),move=!reduced.matches&&!paused;
   g.save();g.fillStyle='#fbfdff';
   for(const a of twinkle){
     g.globalAlpha=.37+.28*Math.cos(a.phase+(move?t/1080:0));
     g.beginPath();g.arc(a.x*width,a.y*height,s*a.size,0,Math.PI*2);g.fill();
   }
   g.restore();
   fx=fx.filter(f=>t-f.start<5300);
   paint(g,points,t,s,move);
   const newest=fx[fx.length-1];
   if(newest){
     const newestPos=points.find(p=>p.id===newest.id);
     if(newestPos)signal(newestPos,newestPos.color,t,newest.start,s,move);
   }
   if(trial&&trial.until>t){
     const a=position(0,box);gem(g,a.x,a.y,s*13,hues[trial.color],move?Math.max(0,(t-trial.start-400)/1400):1);signal(a,hues[trial.color],t,trial.start,s,move);
   }
 }
 let ticking=0;
 function restart(){
   cancelAnimationFrame(ticking);
   draw(performance.now());
   if(!document.hidden&&!paused&&!reduced.matches){
     const tick=t=>{if(document.hidden||paused||reduced.matches)return;
       if(t-last>(fx.length||trial?.until>t?30:70)){draw(t);last=t}
       ticking=requestAnimationFrame(tick);
     };ticking=requestAnimationFrame(tick);
   }
 }
 function sync(s,newDemo){
   const changed=room!==s.round,t=performance.now();
   if(changed){room=s.round;latest=0;trial=null;fx=[]}
   if(changed||latest!==s.total){
     stars=s.stars;
     if(!changed)fx.push(...stars.filter(v=>v.id>latest).map(v=>({id:v.id,start:t})));
     latest=s.total;points=layout(stars,box,1);
   }
   if(fx.length>20)fx=fx.slice(-20);
   if(newDemo){trial={color:s.demo.color,start:t,until:t+5500};setTimeout(()=>draw(performance.now()),5600)}
   draw(t);
 }
 function save(s){
   const img=document.getElementById('sky');
   if(!img.naturalWidth)throw Error('星空素材尚未就绪，请稍后重试。');
   const c=document.createElement('canvas');c.width=1920;c.height=1080;
   const ctx=c.getContext('2d');ctx.drawImage(img,0,0,1920,1080);
   const fade=ctx.createLinearGradient(0,0,0,1080);
   fade.addColorStop(0,'#010b20a8');fade.addColorStop(.45,'#00163238');fade.addColorStop(.72,'#01112f10');fade.addColorStop(1,'#000a20ba');
   ctx.fillStyle=fade;ctx.fillRect(0,0,1920,1080);
   paint(ctx,layout(s.stars,{x:38,y:272,w:1820,h:421},1.28),0,1.6,false);
   ctx.textBaseline='middle';
   const label=(str,x,y,font,size,color,align='left')=>{
     ctx.font=font+' '+size+'px "Microsoft YaHei","PingFang SC",sans-serif';ctx.textAlign=align;ctx.fillStyle=color;ctx.fillText(str,x,y);
   };
   label('刻名   /   现场星图',106,108,600,33,'#adfff2');
   label('点亮你的名字',100,221,750,89,'#fff');
   const when=new Date(s.since*1000);
   label([when.getFullYear(),String(when.getMonth()+1).padStart(2,'0'),String(when.getDate()).padStart(2,'0')].join('  ·  '),1814,113,550,31,'#f4fbff','right');
   label('星光  '+s.total+'    /    参与设备  '+s.makers,104,978,600,39,'#fff');
   label('每一颗星，都来自一次相遇。',1814,976,500,31,'#f0f6ff','right');
   c.toBlob(blob=>{
     if(!blob)return;
     const url=URL.createObjectURL(blob),a=document.createElement('a');
     a.download='刻名-现场星图-'+s.since+'.png';a.href=url;a.click();
     setTimeout(()=>URL.revokeObjectURL(url),60000);
   },'image/png');
 }
 window.addEventListener('resize',measure);
 if(window.ResizeObserver)new ResizeObserver(measure).observe(field);
 document.addEventListener('visibilitychange',restart);
 if(reduced.addEventListener)reduced.addEventListener('change',restart);
 measure();restart();
 return {sync,save,hues,stop(){paused=true;restart()}};
})();

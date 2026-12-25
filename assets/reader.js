/* 本地识谱。四个青色定位环 → 单应映射 → 每列音高与头部校验。 */
(() => {
  'use strict';
  const distance=(a,b)=>Math.hypot(a.x-b.x,a.y-b.y);
  function map([p,q,r,s]){
    const dx=q.x-r.x, dy=q.y-r.y;
    const ex=s.x-r.x, ey=s.y-r.y;
    const ux=p.x-q.x+r.x-s.x, uy=p.y-q.y+r.y-s.y;
    const det=dx*ey-ex*dy;
    if(Math.abs(det)<1e-5)return null;
    const g=(ux*ey-ex*uy)/det, h=(dx*uy-ux*dy)/det;
    const a=q.x-p.x+g*q.x,b=s.x-p.x+h*s.x;
    const d=q.y-p.y+g*q.y,e=s.y-p.y+h*s.y;
    return (x,y)=>{
      const u=x/480,v=y/168,z=1+g*u+h*v;
      return [(a*u+b*v+p.x)/z,(d*u+e*v+p.y)/z];
    };
  }
  function crcCheck(tag,digits){
    let crc=0;
    for(const v of [tag,...digits]){
      crc^=v;
      for(let j=0;j<8;j++)crc=((crc<<1)^((crc&128)?7:0))&255;
    }
    return crc;
  }
  // 与 sound_art.php 的 km_print_word 共用相同编码。乐票在本机写入，纸卡和乐票一并读回。
  function encode(score){
    const voice=['piano','chime','pluck'].indexOf(score.voice);
    const speed=[76,96,120].indexOf(score.tempo);
    if(voice<0||speed<0||!/^[1-8]{8}$/.test(score.notes))throw Error('无效乐谱');
    const tag=0xb0|(voice<<2)|speed;
    return (tag<<8)|crcCheck(tag,Array.from(score.notes,Number));
  }
  function readArea(pixels,corners){
    const project=map(corners);
    if(!project)return null;
    const {width,height,data}=pixels;
    const centers=[[0,0],[2,0],[-2,0],[0,2],[0,-2]];
    function luma(x,y){
      let v=0;
      for(const [ox,oy] of centers){
        const [u,z]=project(x+ox,y+oy);
        const i=Math.floor(u),j=Math.floor(z);
        if(i<0||j<0||i>=width||j>=height)return NaN;
        const k=4*(i+j*width);
        v+=data[k]*.36+data[k+1]*.52+data[k+2]*.12;
      }
      return v/centers.length;
    }
    const meta=Array.from({length:16},(_,i)=>luma(30+28*i,0));
    const light=(meta[0]+meta[2]+meta[3])/3, dark=meta[1];
    if(!Number.isFinite(light-dark)||light-dark<38)return null;
    const threshold=(light+dark)/2;
    const word=meta.reduce((a,y)=>(a<<1)|(y>threshold?1:0),0);
    if((word&0xf000)!==0xb000)return null;
    const voice=['piano','chime','pluck'][(word>>10)&3];
    const tempo=[76,96,120][(word>>8)&3];
    if(!voice||!tempo)return null;
    const digits=[];
    for(let i=0;i<8;i++){
      const column=Array.from({length:8},(_,n)=>luma(30+i*60,140-n*16));
      const best=Math.max(...column);
      const index=column.indexOf(best);
      column[index]=0;
      if(index<0||best-Math.max(...column)<24)return null;
      digits.push(index+1);
    }
    if(crcCheck(word>>8,digits)!==(word&255))return null;
    return {notes:digits.join(''),voice,tempo,raw:digits.join('')+'.'+voice+'.'+tempo,corners};
  }
  function marks(pixels){
    const {width:w,height:h,data}=pixels;
    const mask=new Uint8Array(w*h);
    for(let j=0,k=0;j<mask.length;j++,k+=4){
      const r=data[k],g=data[k+1],b=data[k+2];
      if(g>108&&b>83&&g-r>43&&b-r>21&&g>=b-20)mask[j]=1;
    }
    const found=[],stack=new Uint32Array(mask.length);
    for(let i=0;i<mask.length;i++){
      if(!mask[i])continue;
      let sp=0,n=0,sx=0,sy=0,left=w,right=0,top=h,base=0;
      stack[sp++]=i;mask[i]=0;
      while(sp){
        const id=stack[--sp], y=Math.floor(id/w), x=id-y*w;
        n++;sx+=x;sy+=y;
        left=Math.min(x,left);right=Math.max(x,right);top=Math.min(y,top);base=Math.max(y,base);
        if(x>0&&mask[id-1]){mask[id-1]=0;stack[sp++]=id-1}
        if(x+1<w&&mask[id+1]){mask[id+1]=0;stack[sp++]=id+1}
        if(y>0&&mask[id-w]){mask[id-w]=0;stack[sp++]=id-w}
        if(y+1<h&&mask[id+w]){mask[id+w]=0;stack[sp++]=id+w}
      }
      const dx=right-left+1,dy=base-top+1,ratio=dx/dy,density=n/(dx*dy);
      if(n>=8&&density>.23&&density<.98&&ratio>.44&&ratio<2.3&&Math.max(dx,dy)<Math.max(w,h)/7) {
        found.push({x:sx/n+.5,y:sy/n+.5,r:Math.sqrt(dx*dy),n});
      }
    }
    return found.sort((a,b)=>b.n-a.n).slice(0,32);
  }
  function auto(pixels){
    const {width:w,height:h}=pixels;
    // 原图与双面图先按标准版式校验，不依赖颜色，因此黑白打印的等比例扫描件也可读。
    const official = [[105,618],[585,618],[585,786],[105,786]];
    for(const [cw,ch,x,y,s] of [[1500,900,0,0,1],[1500,900,815,44,1],[720,1280,15,428,1],[1896,650,960,74,.6],[3096,1010,1560,74,1]]){
      if(Math.abs(w/h-cw/ch)>.05)continue;
      const box=official.map(([a,b])=>({x:(x+(a+.5)*s)*w/cw,y:(y+(b+.5)*s)*h/ch}));
      const built=readArea(pixels,box);
      if(built)return built;
    }
    const found=marks(pixels);
    for(const a of found)for(const b of found) {
      if(a===b)continue;
      const longest=distance(a,b);
      const typical=(a.r+b.r)/2;
      if(longest<82||longest<typical*13||longest>typical*39)continue;
      const vx=b.x-a.x,vy=b.y-a.y;
      for(const d of found){
        if(d===a||d===b)continue;
        const ux=d.x-a.x,uy=d.y-a.y, side=distance(a,d);
        if(side<longest*.17||side>longest*.66||Math.abs(ux*vx+uy*vy)>side*longest*.58)continue;
        const approx={x:b.x+ux,y:b.y+uy};
        for(const c of found){
          if(c===a||c===b||c===d||distance(approx,c)>longest*.38||distance(b,c)<.13*longest)continue;
          if(Math.min(c.r,d.r)<.4*typical||Math.max(c.r,d.r)>2.3*typical)continue;
          const result=readArea(pixels,[a,b,c,d]);
          if(result)return result;
        }
      }
    }
    return null;
  }
  // 取乐票短片的可见点阵，不读麦克风，也不把视频上传。
  function film(file,signal){
    if(file.size>32*1024*1024)return Promise.reject(Error('请选择 32 MB 以内的乐票短片。'));
    return new Promise((resolve,reject)=>{
      const v=document.createElement('video'),url=URL.createObjectURL(file);
      const canvas=document.createElement('canvas'),g=canvas.getContext('2d',{willReadFrequently:true});
      let finished=false,attempt=0,last=null;
      const report=()=>finish(Error('无法解码这段视频，请改用乐票原图或完整的视频截图。'));
      const cancel=()=>finish(Error('已取消识别。'));
      const timer=setTimeout(report,10000);
      function finish(error,value){
        if(finished)return;
        finished=true;clearTimeout(timer);
        signal?.removeEventListener('abort',cancel);
        v.onloadeddata=v.onseeked=v.onerror=null;
        v.removeAttribute('src');v.load();URL.revokeObjectURL(url);
        if(error)reject(error);else resolve(value);
      }
      function sample(){
        if(finished)return;
        try{
          const w=v.videoWidth,h=v.videoHeight;
          if(!w||!h)return report();
          const k=Math.min(1,1800/Math.max(w,h));
          canvas.width=Math.round(w*k);canvas.height=Math.round(h*k);
          g.drawImage(v,0,0,canvas.width,canvas.height);
          const score=auto(g.getImageData(0,0,canvas.width,canvas.height));
          last={canvas,score,fromFilm:true};
          if(score||attempt>=2||!Number.isFinite(v.duration)||v.duration<.22){
            finish(null,last);return;
          }
          v.currentTime=v.duration*(++attempt===1 ? .32 : .68);
        }catch{report()}
      }
      if(signal?.aborted){cancel();return}
      signal?.addEventListener('abort',cancel,{once:true});
      v.muted=true;v.playsInline=true;v.preload='auto';
      v.onloadeddata=sample;v.onseeked=sample;v.onerror=report;
      v.src=url;
    });
  }
  async function pixels(file,signal) {
    if(file&&(/^video\/(mp4|webm)$/i.test(file.type)||(!file.type&&/\.(mp4|webm)$/i.test(file.name||'')))){
      return film(file,signal);
    }
    if(!file||file.size>16*1024*1024)throw Error('请使用 16 MB 以内的图片。');
    let img,url,source;
    try {
      if (!/^image\/(png|jpeg|webp|bmp|gif)$/i.test(file.type))throw Error('请选择图片或 MP4、WebM 乐票短片。');
      if(typeof createImageBitmap==='function'){
        try {source=await createImageBitmap(file)}catch{}
      }
      if(!source){
        img=new Image();url=URL.createObjectURL(file);img.src=url;await img.decode();source=img;
      }
      const sw=source.width,sh=source.height;
      const k=Math.min(1,2400/Math.max(sw,sh),Math.sqrt(4100000/sw/sh));
      if(sw*k<60||sh*k<60)throw Error('图片尺寸过小，请使用清晰的背面图片。');
      const canvas=document.createElement('canvas');canvas.width=Math.round(sw*k);canvas.height=Math.round(sh*k);
      const ctx=canvas.getContext('2d',{willReadFrequently:true});
      ctx.imageSmoothingQuality='high';
      ctx.drawImage(source,0,0,canvas.width,canvas.height);
      const bytes=ctx.getImageData(0,0,canvas.width,canvas.height);
      return {canvas,pixels:bytes,score:auto(bytes)};
    }finally{
      if(url)URL.revokeObjectURL(url);
      source?.close?.();
    }
  }
  window.KMReader=Object.freeze({auto,readArea,pixels,encode});
})();

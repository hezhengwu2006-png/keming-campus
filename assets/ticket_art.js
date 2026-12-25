/* 手绘乐票。风景只绘制一次，演奏时只刷新列车和八颗星。 */
(() => {
  'use strict';
  const W=1500,H=900, images=new Map(), TWO=Math.PI*2;
  const px=i=>111+i*1278/7, py=p=>427-(p-1)*48;
  const palettes={
    midnight:{sky:['#081330','#182553','#36458e','#885da0','#f5987c','#ffd595'],dust:'#c897ff',haze:'#ff985a',
      land:['#855581','#4d3d72','#292c57','#101c3d','#0b122b'],light:'#ffe4a6',ink:'#1a2941',paper:'#fff2d8',name:'星夜列车'},
    jade:{sky:['#021522','#042e46','#135570','#328c95','#90d2b3','#ffdf93'],dust:'#41d8bc',haze:'#83e9bf',
      land:['#407883','#22516a','#15384e','#0b253b','#081a2f'],light:'#e8ffcc',ink:'#13383f',paper:'#eff8ed',name:'萤火列车'}
  };
  function seeded(seed){
    return ()=>{seed=(Math.imul(seed,1664525)+1013904223)>>>0;return seed/4294967296};
  }
  function disc(g,x,y,r,c){
    g.beginPath();g.arc(x,y,r,0,TWO);g.fillStyle=c;g.fill();
  }
  function glow(g,x,y,r,c,opacity){
    const grad=g.createRadialGradient(x,y,0,x,y,r);
    grad.addColorStop(0,c);grad.addColorStop(.26,c+'8b');grad.addColorStop(1,c+'00');
    g.save();g.globalAlpha=opacity;g.fillStyle=grad;g.fillRect(x-r,y-r,r*2,r*2);g.restore();
  }
  function stroke(g,x,y,b,d,c,width=1){
    g.beginPath();g.lineWidth=width;g.moveTo(x,y);g.lineTo(b,d);g.strokeStyle=c;g.stroke();
  }
  function flare(g,x,y,r,c){
    g.fillStyle=c;g.beginPath();
    for(let i=0;i<8;i++){
      const a=i*Math.PI/4,k=(i%2===0?1:.145);
      g.lineTo(x+r*k*Math.cos(a),y+1.2*r*k*Math.sin(a));
    }
    g.closePath();g.fill();
  }
  function pine(g,x,y,h,c,rnd){
    g.beginPath();g.moveTo(x,y-h);
    for(const dir of [-1,1]) {
      for(let i=1;i<8;i++){
        const dx=h*(.045+i*.023)*dir;
        const yy=y-h+(i+1)*h/9;
        g.lineTo(x+dx*(.65+rnd()*.38),yy);
        g.lineTo(x+dx*.32,yy-h*.075);
      }
      g.lineTo(x+dir*h*.017,y);g.lineTo(x,y);
      g.fillStyle=c;g.fill();g.beginPath();g.moveTo(x,y-h);
    }
  }
  function landscape(key){
    if(images.has(key))return images.get(key);
    const layer=document.createElement('canvas');layer.width=W;layer.height=604;
    const g=layer.getContext('2d'),rnd=seeded(key==='jade'?80133:65519),p=palettes[key];
    const gradient=g.createLinearGradient(0,0,0,555);
    p.sky.forEach((color,k)=>gradient.addColorStop([0,.19,.46,.69,.85,1][k],color));
    g.fillStyle=gradient;g.fillRect(0,0,W,604);
    g.globalCompositeOperation='screen';
    glow(g,550,460,390,p.haze,.52);glow(g,1217,90,286,p.dust,.22);
    // 细碎星云与远处的流星。
    for(let i=0;i<140;i++){
      const x=rnd()*1670-100, y=400-x*.33+(rnd()+rnd()-1)*128;
      glow(g,x,y,30+rnd()*107,p.dust,.015+rnd()*.052);
    }
    for(let i=0;i<2020;i++){
      const x=rnd()*W,y=rnd()*470,m=1-y/500;
      g.globalAlpha=(.2+rnd()*.73)*m;
      disc(g,x,y,.25+rnd()*1.35,i%5===0?p.light:'#eff3ff');
      if(i%89===0){glow(g,x,y,10,'#c3e7ff',.65);flare(g,x,y,3+rnd()*4,'#fffded')}
    }
    g.globalAlpha=1;
    for(const [x,y,len] of [[303,135,200],[1010,205,105],[550,90,119],[1240,288,174]]){
      const tail=g.createLinearGradient(x,y,x+len,y-len*.49);
      tail.addColorStop(0,'#fffdeed9');tail.addColorStop(1,'#ffebce00');
      stroke(g,x,y,x+len,y-len*.49,tail,1.75);
      glow(g,x,y,10,p.light,.75);disc(g,x,y,1.7,'white');
    }
    // 月晕、月海和几层横穿山谷的薄云。
    const mx=1114,my=123,mr=54;
    glow(g,mx,my,212,p.light,.48);glow(g,mx,my,97,p.light,.72);
    g.globalCompositeOperation='source-over';
    disc(g,mx,my,mr,'#fff2d0');
    g.save();g.clip();
    for(let i=0;i<410;i++){
      const x=mx+(rnd()*2-1)*mr,y=my+(rnd()*2-1)*mr;
      disc(g,x,y,.5+Math.pow(rnd(),4)*9,'#ce96721a');
    }
    g.restore();
    for(let i=0;i<47;i++){
      const x=rnd()*W,y=300+rnd()*155;
      g.save();g.translate(x,y);g.scale(1,.02+rnd()*.045);
      glow(g,0,0,70+rnd()*186,p.light,rnd()*.25);g.restore();
    }
    // 程序山脉。山口留出光线，近景覆盖少量高架桥墩。
    for(let k=0;k<5;k++){
      const route=[];
      let wobble=0;
      for(let x=0;x<=W+2;x+=2){
        wobble=.92*wobble+(rnd()-.5)*(3+k*.4);
        let y=413+44*k+44*Math.sin(x*.004+5.5+k*.94)+25*Math.sin(x*.008+3+k*2)+12*Math.sin(x*.019+k)+wobble;
        y+=Math.sin(x*.0021)*40-20;
        route.push([x,y]);
      }
      g.beginPath();g.moveTo(0,620);
      route.forEach(([x,y])=>g.lineTo(x,y));
      g.lineTo(W,620);g.fillStyle=p.land[k];g.fill();
      if(k>1)route.forEach(([x,y])=>{
        if(rnd()<.51)pine(g,x,y+3,(5+rnd()*13)*(k-1),p.land[k],rnd);
      });
      if(k===1||k===2){
        for(let j=0;j<163;j++){
          const [x,y]=route[Math.floor(rnd()*route.length)];
          if(Math.cos(x/113)<.05)continue;
          const yy=y+7+rnd()*40;
          disc(g,x,yy,.7+2*rnd(),p.light);glow(g,x,yy,8,'#ffbd78',.58);
        }
      }
    }
    const rail=p.land[4];
    g.fillStyle=rail;g.fillRect(0,532,W,16);
    for(let x=0;x<W+110;x+=114){
      g.fillRect(x-5,543,10,62);
      g.beginPath();g.moveTo(x,543);g.lineTo(x+114,543);g.lineTo(x+114,590);
      g.bezierCurveTo(x+103,536,x+11,536,x,590);g.closePath();g.fill();
    }
    stroke(g,0,532,W,532,p.light+'99',2);
    for(let x=0;x<W;x+=13)stroke(g,x,532,x,542,'#504c62',1);
    // 微小颗粒，避免在低亮度屏幕上出现大片色带。
    const film=g.getImageData(0,0,W,604);
    for(let j=0;j<film.data.length;j+=4){
      const noise=(rnd()-.5)*6;
      for(let n=0;n<3;n++)film.data[j+n]+=noise;
    }
    g.putImageData(film,0,0);
    images.set(key,layer);return layer;
  }
  function cars(g,x,p){
    g.save();g.translate(x,0);
    g.fillStyle='#07172a';g.fillRect(-398,520,394,8);
    const cone=g.createLinearGradient(0,0,164,0);
    cone.addColorStop(0,'#ffedba84');cone.addColorStop(1,'#ffd5aa00');
    g.fillStyle=cone;g.beginPath();g.moveTo(-3,517);g.lineTo(169,501);g.lineTo(169,531);g.lineTo(-3,524);g.fill();
    for(let k=0;k<4;k++){
      const off=-100*k;
      g.save();g.translate(off,0);
      g.beginPath();g.moveTo(-97,526);g.lineTo(-97,493);g.lineTo(-24,493);
      if(!k){g.quadraticCurveTo(-9,494,0,519)}else{g.lineTo(-3,493);g.lineTo(-3,519)}
      g.lineTo(-3,526);g.closePath();g.fillStyle='#142443';g.fill();
      g.fillStyle='#e3a97c';g.fillRect(-97,493,77,2);
      g.fillStyle='#ee734f';g.fillRect(-97,517,90,4);
      for(let j=0;j<(k?7:6);j++){
        const u=-92+j*13;
        g.fillStyle=j%4===1?'#ffbe69':'#ffedbd';g.fillRect(u,501,9,10);
      }
      if(!k){glow(g,-2,519,45,'#ffb963',.9);disc(g,-2,519,4.5,'#fff9d4')}
      for(const dx of [-82,-21])disc(g,dx,527,5,'#0b142a');
      g.restore();
    }
    g.restore();
  }
  function stars(g,score,focus,p){
    const points=Array.from(score.notes,(n,i)=>[px(i),py(+n)]);
    g.save();g.beginPath();g.moveTo(...points[0]);
    for(let i=1;i<points.length;i++){
      const [x,y]=points[i], [u,v]=points[i-1], mid=(x+u)/2;
      g.bezierCurveTo(mid,v,mid,y,x,y);
    }
    g.shadowColor='#091a4b';g.shadowBlur=9;
    g.strokeStyle='#11194065';g.lineWidth=7;g.stroke();
    g.strokeStyle='#ffeacbce';g.lineWidth=3;g.stroke();
    g.shadowBlur=0;
    points.forEach(([x,y],i)=>{
      const lit=i===focus;
      glow(g,x,y,lit?104:62,p.light,lit?1:.67);
      disc(g,x,y,lit?29:22,'#13214959');
      g.strokeStyle=lit?'#fffbd1':'#ffffffb0';g.lineWidth=2;g.stroke();
      if(lit){disc(g,x,y,40,'#fff1a522');g.stroke()}
      flare(g,x,y,lit?52:34,'#fff5ba');disc(g,x,y,lit?11:8,'#fffefa');
    });
    g.restore();
  }
  function panel(g,score){
    const bits=KMReader.encode(score);
    g.save();g.translate(920,662);
    g.beginPath();
    if(g.roundRect)g.roundRect(-27,-26,534,220,19);
    else g.rect(-27,-26,534,220);
    g.fillStyle='#091a30';g.fill();
    for(const x of [0,480])for(const y of [0,168]){
      disc(g,x,y,10.5,'#39f9cf');disc(g,x,y,3.5,'#091a30');
    }
    const dot=(x,y,lit,r)=>disc(g,x,y,lit?r:2.8,lit?'#fff5cb':'#3b5367');
    for(let i=0;i<16;i++)dot(30+28*i,0,(bits>>(15-i))&1,5.5);
    Array.from(score.notes,(n,i)=>{
      for(let j=1;j<=8;j++)dot(30+60*i,140-16*(j-1),Number(n)===j,6.5);
    });
    g.restore();
  }
  function stub(g,name,score,p){
    g.fillStyle=p.paper;g.fillRect(0,600,W,300);
    g.save();
    g.fillStyle=p.ink;g.font='600 27px "Microsoft YaHei","PingFang SC",sans-serif';
    g.fillText(p.name,73,674);
    stroke(g,208,665,347,665,p.ink+'80',2);
    disc(g,208,665,4,p.ink);disc(g,347,665,4,p.ink);
    g.font='600 26px Consolas,monospace';g.fillText('No. '+score.notes,374,673);
    g.font='bold 80px "Microsoft YaHei","PingFang SC",sans-serif';
    const width=g.measureText(name).width;
    if(width>692)g.font='bold '+(Math.floor(80*692/width))+'px "Microsoft YaHei","PingFang SC",sans-serif';
    g.textBaseline='middle';g.fillText(name,68,745,698);g.textBaseline='alphabetic';
    g.font='500 30px "Microsoft YaHei","PingFang SC",sans-serif';
    g.fillText(KMNotes.voices[score.voice]+'   /   '+score.tempo+' BPM',73,847);
    Array.from(score.notes,(n,i)=>{
      const x=363+i*27,h=7+4*Number(n);
      g.fillRect(x,836-h/2,9,h);
    });
    g.restore();
    panel(g,score);
    g.save();
    g.setLineDash([12,11]);stroke(g,827,603,827,900,p.ink+'66',2.25);
    g.globalCompositeOperation='destination-out';
    for(const [x,y] of [[0,600],[1500,600],[827,900]])disc(g,x,y,22,'#fff');
    g.restore();
  }
  function render(canvas,{name,score,theme},focus=-1,train=1010){
    const g=canvas.getContext('2d'),p=palettes[theme];
    g.clearRect(0,0,W,H);
    g.drawImage(landscape(theme),0,0);
    stars(g,score,focus,p);
    cars(g,train,p);
    stub(g,name,score,p);
  }
  /**
   * 竖屏乐票重排文字、星空与乐谱。列车和指示星按同一声轨定位，
   * 结束后有短暂尾奏，方便截取乐谱。画面不读取相机或屏幕。
   */
  function film(item) {
    const {score,name,theme}=item, p=palettes[theme], track=KMNotes.song([score.raw]);
    const still=document.createElement('canvas');
    still.width=720;still.height=442;
    const paper=still.getContext('2d');
    paper.fillStyle=p.paper;paper.fillRect(0,0,720,442);
    paper.fillStyle=p.ink;
    const family='"Microsoft YaHei","PingFang SC",sans-serif';
    paper.font='bold 66px '+family;
    const fit=Math.min(66,Math.floor(66*378/Math.max(1,paper.measureText(name).width)));
    paper.font='bold '+fit+'px '+family;paper.textBaseline='middle';
    paper.fillText(name,48,83,378);
    paper.font='600 25px '+family;paper.textAlign='right';
    paper.fillText(KMNotes.voices[score.voice]+'  /  '+score.tempo+' BPM',672,83);
    paper.save();paper.setLineDash([9,7]);stroke(paper,48,141,672,141,p.ink+'6b',2);paper.restore();
    paper.save();paper.translate(-800,-454);panel(paper,score);paper.restore();
    for(const x of [48,672]){
      for(let i=0;i<8;i++){
        const y=215+i*22;
        stroke(paper,x-(x===48?0:12),y,x+(x===48?12:0),y,p.ink+'86',2);
      }
    }
    return {
      ready:Promise.resolve(),song:()=>track,composeImage:()=>landscape(theme),
      draw(canvas,scene,t,active){
        const g=canvas.getContext('2d');
        const length=track.beat*7;
        const ratio=Math.min(1,t/length);
        // 平移镜头，保持月亮在右上方，音高路径在中段。
        const offset=654+175*(1-Math.cos(Math.PI*Math.min(1,t/track.seconds)))/2;
        g.drawImage(scene,offset,0,720/1.4,600,0,0,720,840);
        const shade=g.createLinearGradient(0,0,0,352);
        shade.addColorStop(0,'#050d28cc');shade.addColorStop(1,'#06102e00');
        g.fillStyle=shade;g.fillRect(0,0,720,352);
        g.fillStyle='#fff6df';g.font='bold 52px '+family;
        g.fillText(p.name,49,114);
        stroke(g,54,147,106,147,'#ffdd9a',3);
        g.font='500 22px Consolas,monospace';g.fillStyle='#ffedbd';
        g.fillText('No. '+score.notes,128,155);
        const pulse=active.get(0)?.k??-1;
        const X=i=>57+606*i/7,Y=n=>546-(n-1)*39;
        const pts=Array.from(score.notes,(n,i)=>[X(i),Y(+n)]);
        g.save();g.beginPath();g.moveTo(...pts[0]);
        for(let i=1;i<8;i++){
          const [x,y]=pts[i],[u,v]=pts[i-1],mid=(x+u)/2;
          g.bezierCurveTo(mid,v,mid,y,x,y);
        }
        g.shadowColor='#14203b';g.shadowBlur=8;g.strokeStyle='#1c244462';g.lineWidth=6;g.stroke();
        g.strokeStyle='#fff2d1bf';g.lineWidth=2.5;g.stroke();g.restore();
        pts.forEach(([x,y],i)=>{
          const focus=i===pulse, past=i<=pulse;
          const phase=focus?Math.min(1,(t-active.get(0).t)/track.beat):0;
          if(focus){
            const ray=g.createLinearGradient(0,y,0,756);
            ray.addColorStop(0,p.light+'72');ray.addColorStop(1,p.light+'04');
            stroke(g,x,y,x,716,ray,2);
            g.save();g.globalAlpha=1-phase;disc(g,x,y,21+28*phase,p.light+'24');
            g.strokeStyle=p.light;g.lineWidth=1.5;g.stroke();g.restore();
          }
          glow(g,x,y,focus?75:43,p.light,focus ? .96 : .53);
          disc(g,x,y,focus?18:12,'#1223444d');
          g.lineWidth=1.5;g.strokeStyle=past?'#fff3be':'#fffae6a8';g.stroke();
          flare(g,x,y,focus?34:18,p.light);disc(g,x,y,focus?9:5,'#fff');
        });
        const train=57+606*ratio+Math.max(0,t-length)*248;
        g.save();g.translate(train,0);g.scale(1.4,1.4);cars(g,0,p);g.restore();
        g.drawImage(still,0,838);
        for(const x of [0,720])disc(g,x,838,20,'#08182a');
      },
      caption(){ /* 乐票信息已经绘制在票根上。 */ }
    };
  }
  window.KMTicketArt=Object.freeze({render,px,py,film});
})();

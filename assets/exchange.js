(() => {
  'use strict';
  const $=id=>document.getElementById(id);
  const app=window.KMPortable, N=window.KMNotes;
  const data=JSON.parse($('exchangeData').textContent);
  const player=app.mount(data);
  const add=$('addContact'), phone=$('shareTel'), mail=$('shareMail'), problem=$('exchangeProblem');
  const exportBtns=[$('getPocket'),$('getPoster'),$('getVCF')];
  let contact=null;
  const encoding=new TextEncoder();
  qrcode.stringToBytes=s=>Array.from(encoding.encode(s));
  function escape(text) {
    return text.replace(/\\/g,'\\\\').replace(/[\r\n]+/g,'\\n').replace(/[;,]/g,m=>'\\'+m);
  }
  function fold(s){
    const lines=[];
    let line='',bytes=0;
    for(const ch of s){
      const width=encoding.encode(ch).length;
      if(bytes+width>74){lines.push(line);line=' ';bytes=1}
      line+=ch;bytes+=width;
    }
    lines.push(line);return lines.join('\r\n');
  }
  function vcard(tel,email){
    const name=escape(data.name);
    const lines=['BEGIN:VCARD','VERSION:3.0','N:'+name+';;;;','FN:'+name,'TITLE:'+escape(data.major)];
    if (tel)lines.push('TEL;TYPE=CELL:'+tel);
    if (email)lines.push('EMAIL;TYPE=INTERNET:'+escape(email));
    lines.push('X-KM-MUSIC:'+data.music,'END:VCARD');
    return lines.map(fold).join('\r\n')+'\r\n';
  }
  function qrPNG(vcf) {
    const matrix=qrcode(0,'M');
    matrix.addData(vcf,'Byte');matrix.make();
    const count=matrix.getModuleCount(), pixel=Math.floor(820/(count+8));
    const canvas=document.createElement('canvas');
    canvas.width=canvas.height=(count+8)*pixel;
    const ctx=canvas.getContext('2d',{alpha:false});
    ctx.fillStyle='#fff';ctx.fillRect(0,0,canvas.width,canvas.height);
    ctx.fillStyle='#071d28';
    for(let y=0;y<count;y++)for(let x=0;x<count;x++)
      if(matrix.isDark(y,x))ctx.fillRect((x+4)*pixel,(y+4)*pixel,pixel,pixel);
    return canvas.toDataURL('image/png');
  }
  function update(){
    $('exchangeStatus').textContent='';
    let tel=add.checked?phone.value.trim():'',email=add.checked?mail.value.trim():'';
    $('contactFields').hidden=!add.checked;
    let error='';
    if(tel && (!/^\+?[0-9() -]+$/.test(tel)||!/^\d{5,17}$/.test(tel.replace(/\D/g,''))))error='请检查手机号码，或将这一项留空。';
    if(email && (mail.validity.typeMismatch || /[\s,;\\]/.test(email)))error='请检查电子邮箱，或将这一项留空。';
    if(tel)tel=tel.replace(/[() -]/g,'');
    contact=null;
    if(!error){
      const vcf=vcard(tel,email);
      const fields=['姓名','专业','乐谱'];
      if(tel)fields.push('手机');
      if(email)fields.push('邮箱');
      try {
        contact={vcf,qr:qrPNG(vcf),fields:fields.join(' · ')};
      } catch(e){error='未生成二维码，请检查本地二维码组件。'}
    }
    player.update(contact);
    problem.textContent=error;problem.hidden=!error;
    for(const button of exportBtns)button.disabled=!contact;
  }
  function clearContact(){
    add.checked=false;phone.value='';mail.value='';update();
  }
  add.addEventListener('change',()=>{
    if(!add.checked){clearContact();return}
    update();phone.focus({preventScroll:true});
  });
  let delay;
  for(const field of [phone,mail])field.addEventListener('input',()=>{
    clearTimeout(delay);contact=null;player.update(null);exportBtns.forEach(b=>b.disabled=true);
    delay=setTimeout(update,120);
  });
  function newImage(url){
    return new Promise((resolve,reject)=>{
      const image=new Image();image.onload=()=>resolve(image);image.onerror=reject;image.src=url;
    });
  }
  async function poster(){
    if(!contact)return;
    const current=contact;
    const [face,code]=await Promise.all([newImage(data.front),newImage(current.qr)]);
    if(contact!==current)return;
    const c=document.createElement('canvas'); c.width=1500;c.height=1640;
    const g=c.getContext('2d',{alpha:false});
    const bg=g.createLinearGradient(0,0,1500,1640);
    bg.addColorStop(0,'#091526');bg.addColorStop(.68,'#15394c');bg.addColorStop(1,'#0a514c');
    g.fillStyle=bg;g.fillRect(0,0,1500,1640);
    g.fillStyle='#f5f7f1';g.beginPath();g.roundRect(70,70,1360,1500,50);g.fill();
    g.save();g.beginPath();g.roundRect(108,108,1284,770,28);g.clip();g.drawImage(face,108,108,1284,770);g.restore();
    const text=(what,x,y,size,weight,color,max=615)=>{
      g.fillStyle=color;g.font=weight+' '+size+'px "Microsoft YaHei", "PingFang SC", sans-serif';
      g.fillText(what,x,y,max);
    };
    text('联系人',146,1031,32,550,'#186860');
    text(data.name,142,1150,82,700,'#142e37');
    text(data.major,146,1220,41,500,'#30585e');
    g.fillStyle='#aabdb9';g.fillRect(146,1280,580,2);
    text('扫码存入通讯录',146,1390,46,600,'#0b574e');
    const s=N.read(data.music);
    text(s.notes.split('').join(' ')+'    /    '+N.voices[s.voice]+'  '+s.tempo+' BPM',146,1468,29,500,'#375a61');
    g.imageSmoothingEnabled=false;
    g.drawImage(code,834,952,532,532);
    c.toBlob(blob=>{
      if(!blob||contact!==current)return;
      N.download(data.name+'-交换海报.png',blob);$('exchangeStatus').textContent='已生成扫码海报。';
    },'image/png');
  }
  $('getPoster').addEventListener('click',()=>poster().catch(()=>{$('exchangeStatus').textContent='无法生成海报，请尝试其他浏览器。'}));
  $('getVCF').addEventListener('click',()=>player.save());
  $('getPocket').addEventListener('click',()=>{
    if(!contact)return;
    app.download(data.name+'-音乐名片.html',{...data,contact},'音乐名片');
    $('exchangeStatus').textContent='已生成离线音乐名片。分享前请核对文件内容。';
  });
  addEventListener('pageshow',e=>{if(e.persisted)clearContact()});
  clearContact();
})();

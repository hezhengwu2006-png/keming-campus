/* 这个播放器由在线分享页和单文件互动名片共用。 */
window.KMScene=function(data,offline){
  'use strict';
  const N=window.KMNotes, root=document.querySelector('.kp');
  const get=selector=>root.querySelector(selector);
  const faces=get('.kp-faces'), flip=get('.kp-flip'), play=get('.kp-play');
  const bars=get('.kp-levels'),lights=get('.kp-notes'),meta=get('.kp-song span');
  const message=get('.kp-message'),dialog=get('.kp-dialog');
  const score=N.read(data.music);
  let information=null;
  get('.kp-front img').src=data.front;
  get('.kp-back img').src=data.back;
  get('.kp-song b').textContent=data.name;
  get('.kp-dialog strong').textContent=data.name;
  N.chart(bars,score.notes);
  if (data.sound)N.lights(lights,score.notes);
  function turn(back) {
    faces.setAttribute('aria-pressed',String(back));
    flip.textContent=back?'查看正面':'查看背面';
    get('.kp-front').setAttribute('aria-hidden',String(back));
    get('.kp-back').setAttribute('aria-hidden',String(!back));
  }
  function change(){turn(faces.getAttribute('aria-pressed')==='false')}
  flip.addEventListener('click',change);faces.addEventListener('click',change);
  let scrolling=false, start;
  faces.addEventListener('touchstart',e=>{start=e.touches[0].clientX;scrolling=false},{passive:true});
  faces.addEventListener('touchmove',e=>{
    if(!scrolling&&Math.abs(e.touches[0].clientX-start)>50){change();scrolling=true;}
  },{passive:true});
  function reset(){
    play.setAttribute('aria-pressed','false');play.setAttribute('aria-label','播放姓名旋律');
    get('.kp-play path').setAttribute('d','M7 4v16l13-8Z');
    meta.textContent=N.voices[score.voice]+' · '+score.tempo+' BPM';
    N.shine(bars,-1);N.shine(lights,-1);
  }
  play.addEventListener('click',async()=>{
    if(play.getAttribute('aria-pressed')==='true'){N.stop();reset();return;}
    turn(false);message.textContent='';
    play.setAttribute('aria-pressed','true');play.setAttribute('aria-label','停止播放');
    get('.kp-play path').setAttribute('d','M6 5h4v14H6ZM14 5h4v14h-4Z');
    try{
      await N.play(N.song([data.music]),step=>{
        N.shine(lights,step.k);N.shine(bars,step.k);
        meta.textContent=N.voices[score.voice]+' · '+(step.k+1)+' / 8';
      },reset);
    }catch(e){reset();message.textContent='请将旋律存为 WAV 后播放。'}
  });
  get('.kp-wav').addEventListener('click',()=>N.download(data.name+'-旋律.wav',N.wav(N.song([data.music]))));
  function save(){
    if(information)N.download(data.name+'.vcf',new Blob([information.vcf],{type:'text/vcard;charset=utf-8'}));
  }
  get('.kp-vcf').addEventListener('click',save);
  get('.kp-scan').addEventListener('click',()=>{if(information)dialog.showModal()});
  get('.kp-close').addEventListener('click',()=>dialog.close());
  dialog.addEventListener('click',e=>{if(e.target===dialog)dialog.close()});
  function update(c){
    information=c;
    for(const img of root.querySelectorAll('.kp-scan img,.kp-dialog img')){
      if(c)img.src=c.qr;else img.removeAttribute('src');
      img.hidden=!c;
    }
    get('.kp-scan').disabled=!c;
    get('.kp-vcf').disabled=!c;
    get('.kp-fields').textContent=c?c.fields:'请先检查联系方式';
    if(!c&&dialog.open)dialog.close();
  }
  turn(false);reset();update(data.contact||null);
  if(offline)document.title=data.name+' · 音乐名片';
  return {update,save};
};

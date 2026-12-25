/* 全部操作发生在浏览器内，源文件不会被放进制卡表单。 */
(() => {
  'use strict';
  const $=id=>document.getElementById(id),root=$('kmPaper'),dialog=$('paperDialog');
  const N=window.KMNotes, R=window.KMReader, view=$('paperView');
  const response=$('paperResponse'),file=$('paperPhoto'),sample=$('paperSample');
  const note=$('paperSound'),name=$('paperName');
  const hint=response.textContent;
  let result=null, gen=0,active=false,reading=null;
  function say(text,error=false){
    response.textContent=text;response.classList.toggle('paper-warn',error);
  }
  function stop(){
    active=false;note.textContent='播放旋律';note.setAttribute('aria-pressed','false');
    $('readDigits').querySelectorAll('i').forEach(n=>n.classList.remove('is-note'));
  }
  function reset(){
    gen++;reading?.abort();reading=null;N.stop();stop();
    say(hint);file.value='';
    $('paperResult').hidden=true;view.hidden=true;sample.hidden=false;
    view.width=1;view.height=1;result=null;
    if(name)name.value='';
  }
  function paint(canvas,score){
    const factor=Math.min(1,1200/Math.max(canvas.width,canvas.height));
    view.width=Math.round(canvas.width*factor);view.height=Math.round(canvas.height*factor);
    const ctx=view.getContext('2d');ctx.scale(factor,factor);ctx.drawImage(canvas,0,0);
    if(score){
      ctx.beginPath();
      for(const p of score.corners)ctx.lineTo(p.x,p.y);
      ctx.closePath();ctx.lineWidth=2.5/factor;ctx.strokeStyle='#81ffcd';ctx.stroke();
      ctx.fillStyle='#57ffcc18';ctx.fill();
    }
    view.hidden=false;sample.hidden=true;
  }
  function show(found){
    result=found;
    paint(found.canvas,found.score);
    if(!found.score) {
      say(found.fromFilm?'短片中没有读到完整乐谱。请使用未裁切的乐票短片或 PNG 原图。':'没读到完整的乐谱。请将四个圆环一同拍清楚，避开反光后重试。',true);
      result=null;return;
    }
    say(found.fromFilm?'已从短片中读出 8 个音符，校验通过。':'已读出 8 个音符，校验通过。');
    const s=found.score;
    $('readDigits').replaceChildren(...Array.from(s.notes,n=>{
      const i=document.createElement('i');i.textContent=n;return i;
    }));
    $('readSetting').textContent=N.voices[s.voice]+' · '+s.tempo+' BPM';
    $('paperResult').hidden=false;
    if(dialog?.open) setTimeout(()=>{dialog.scrollTop=dialog.scrollHeight},0);
  }
  async function load(blob){
    reset();
    const id=gen;say('正在辨认点阵…');
    try{
      let found;
      if(blob){
        reading=new AbortController();
        found=await R.pixels(blob,reading.signal);
      }else{
        await sample.decode();
        const c=document.createElement('canvas');
        c.width=sample.naturalWidth;c.height=sample.naturalHeight;
        const g=c.getContext('2d');g.drawImage(sample,0,0);
        found={canvas:c,score:R.auto(g.getImageData(0,0,c.width,c.height))};
      }
      if(id===gen)show(found);
    }catch(e){
      if(id===gen)say(e.name==='Error'?e.message:'无法读取这个文件，请重新选择。',true);
    }
  }
  $('paperLoad').addEventListener('click',()=>file.click());
  $('paperTry').addEventListener('click',()=>load(null));
  file.addEventListener('change',()=>{
    const item=file.files?.[0];
    if(item)load(item);
  });
  root.addEventListener('dragover',e=>{e.preventDefault()});
  root.addEventListener('drop',e=>{
    e.preventDefault();const item=e.dataTransfer.files[0];if(item)load(item);
  });
  note.addEventListener('click',async()=>{
    if(active){N.stop();stop();return}
    if(!result)return;
    active=true;note.textContent='停止播放';note.setAttribute('aria-pressed','true');
    const tones=$('readDigits').children;
    try{
      await N.play(N.song([result.score.raw]),step=>{
        for(let j=0;j<tones.length;j++)tones[j].classList.toggle('is-note',j===step.k);
      },stop);
    }catch(e){stop();say('无法播放，请下载 WAV 收听。',true)}
  });
  $('paperSave').addEventListener('click',()=>{
    if(result)N.download('纸卡旋律-'+result.score.notes+'.wav',N.wav(N.song([result.score.raw])));
  });
  if(dialog){
    $('launchReader').addEventListener('click',()=>{reset();dialog.showModal()});
    dialog.querySelector('[data-dismiss]').addEventListener('click',()=>dialog.close());
    dialog.addEventListener('close',reset);
  }
  document.addEventListener('clearphoto',reset);
  if(!$('paperAccept'))return;
  $('paperAccept').addEventListener('click',()=>{
    if(!result)return;
    const label=name?.value.trim()||'';
    if(name&&(!label||/[<>\u0000-\u001f@]|[0-9]{5,}/.test(label))){
      say('请填写昵称，避免填写学号或联系方式。',true);name.focus();return;
    }
    const event=new CustomEvent('scoreimport',{detail:{name:label,music:result.score.raw}});
    dialog?.close();document.dispatchEvent(event);
  });
})();

(() => {
  'use strict';
  const $=id=>document.getElementById(id);
  const strip=$('musicStrip');
  if(!strip || !window.KMNotes)return;
  const N=window.KMNotes, form=$('makeForm'), saved=!form;
  const bar=$('musicBars'), listen=$('listenMusic'), status=$('musicStatus');
  const field=key=>form?.elements.namedItem(key);
  const sample=saved?'':JSON.parse(form.dataset.sample).name;
  function name(){
    if(saved)return '';
    const value=field('name').value.trim();
    if(value)return value;
    return ['major','motto','class_name','student_no'].some(k=>field(k).value.trim())?'姓名':sample;
  }
  const score=()=>N.read(saved?strip.dataset.music:field('music').value,name());
  const lamps=document.createElement('div');
  lamps.className='km-lights'; lamps.setAttribute('aria-hidden','true');
  (saved?$('resultCard'):$('liveCard')).querySelector('.front').appendChild(lamps);
  const design=()=>saved?strip.dataset.art:field('design').value;
  const text=s=>N.voices[s.voice]+' · '+s.tempo+' BPM';
  let active=false;
  function refresh() {
    const current=score();
    lamps.hidden=design()!=='sound';
    N.lights(lamps,current.notes);
    N.chart(bar,current.notes);
    status.textContent=text(current);
    $('musicLabel').textContent= !saved && !current.auto?'我的改编':'听见你的名字';
  }
  function end(){
    active=false;
    listen.setAttribute('aria-pressed','false');
    listen.setAttribute('aria-label','试听姓名旋律');
    N.shine(bar,-1); N.shine(lamps,-1);
    status.textContent=text(score());
  }
  function cancel(){
    N.stop(); end();
  }
  listen.addEventListener('click',async()=>{
    if (active){ cancel();return; }
    if (!saved && !lamps.hidden) $('artboard').querySelector('[data-side="front"]').click();
    if (saved && !lamps.hidden && $('resultCard').classList.contains('flipped')) $('flipButton').click();
    const current=score();
    active=true;
    listen.setAttribute('aria-pressed','true');listen.setAttribute('aria-label','停止播放');
    try {
      await N.play(N.song([current.raw]),item=>{
        N.shine(bar,item.k); N.shine(lamps,item.k);
        status.textContent=N.voices[current.voice]+' · '+(item.k+1)+' / 8';
      },end);
    } catch(e){end();status.textContent='请下载 WAV 收听';}
  });
  strip.hidden=false;
  refresh();
  const download=s=>N.download('姓名旋律-'+s.notes+'.wav',N.wav(N.song([s.raw])));
  if(saved){
    $('saveTune').addEventListener('click',()=>download(score()));
    return;
  }
  form.addEventListener('input',e=>{
    if (['captcha','avatar','draft_token'].includes(e.target.name))return;
    cancel();refresh();
  });
  form.addEventListener('submit',cancel);
  const dialog=$('composer'), piano=$('pianoRoll'), voice=$('voiceChoice'), tempo=$('tempoChoice');
  const code=$('sheetCode'), problem=$('musicProblem'), preview=$('testTune');
  let notes, auto=true, now=-1, trying=false;
  const cells=[];
  const output=()=>N.read([notes.join(''),voice.value,tempo.value].join('.'));
  function clear(){
    now=-1;trying=false;preview.textContent='试听';
    piano.querySelectorAll('.beat-on').forEach(el=>el.classList.remove('beat-on'));
  }
  function paint(){
    cells.forEach((col,k)=>col.forEach((b,i)=>{
      const choice=Number(notes[k])===i+1;
      b.setAttribute('aria-pressed',String(choice));
      b.tabIndex=choice?0:-1;
    }));
    $('scoreSource').textContent=auto?'随姓名生成':'自定义乐谱';
  }
  function valid(){
    problem.hidden=/^[1-8]{8}$/.test(code.value.trim());
    if(!problem.hidden)problem.textContent='请填满八位乐谱，每一位都是 1 到 8 的数字。';
    code.setAttribute('aria-invalid',String(!problem.hidden));
    return problem.hidden;
  }
  function change(k,n,focus=false){
    if(!Number.isInteger(n)||k<0||k>7||n<1||n>8)return;
    auto=false;
    notes[k]=String(n);code.value=notes.join('');valid();paint();
    if(focus)cells[k][n-1].focus({preventScroll:true});
    N.touch(n,voice.value).catch(()=>{});
  }
  for(let k=0;k<8;k++){
    const col=document.createElement('div');col.className='beat';
    cells[k]=[];
    for(let n=8;n>=1;n--){
      const b=document.createElement('button');b.type='button';
      b.dataset.beat=k;b.dataset.note=n;
      b.setAttribute('aria-label','第 '+(k+1)+' 拍，音符 '+n+'，'+N.labels[n-1]);
      b.title=N.labels[n-1]; b.textContent=n;
      b.addEventListener('keydown',e=>{
        const key=e.key;
        if(!['ArrowUp','ArrowDown','ArrowLeft','ArrowRight'].includes(key))return;
        e.preventDefault();
        if(key==='ArrowUp'||key==='ArrowDown')change(k,Math.max(1,Math.min(8,n+(key==='ArrowUp'?1:-1))),true);
        else {
          const pos=Math.min(7,Math.max(0,k+(key==='ArrowRight'?1:-1)));
          cells[pos][Number(notes[pos])-1].focus({preventScroll:true});
        }
      });
      b.addEventListener('click',e=>{if(e.detail===0)change(k,n,true)});
      col.appendChild(b);cells[k][n-1]=b;
    }
    const i=document.createElement('span');i.textContent=k+1;col.appendChild(i);
    piano.appendChild(col);
  }
  let dragged=null, lastKey='';
  function draw(e){
    if(dragged!==e.pointerId)return;
    const btn=document.elementFromPoint(e.clientX,e.clientY)?.closest('[data-beat]');
    if(!btn||!piano.contains(btn))return;
    const key=btn.dataset.beat+'-'+btn.dataset.note;
    if(lastKey===key)return;
    lastKey=key;
    change(Number(btn.dataset.beat),Number(btn.dataset.note));
  }
  piano.addEventListener('pointerdown',e=>{
    if(!e.isPrimary||e.button!==0)return;
    dragged=e.pointerId;lastKey='';piano.setPointerCapture(e.pointerId);draw(e);
  });
  piano.addEventListener('pointermove',draw);
  piano.addEventListener('lostpointercapture',()=>{dragged=null;lastKey='';});
  code.addEventListener('input',()=>{
    N.stop(); auto=false;
    if(valid()){notes=code.value.split('');paint()}
  });
  document.addEventListener('scoreimport',e=>{
    if(!dialog.open)return;
    const imported=N.read(e.detail.music);
    auto=false;notes=imported.notes.split('');code.value=imported.notes;
    voice.value=imported.voice;tempo.value=String(imported.tempo);valid();paint();
  });
  const restore=()=>{N.stop();auto=true;code.value=N.fromName(name());notes=code.value.split('');valid();paint()};
  $('autoMusic').addEventListener('click',restore);
  voice.addEventListener('change',()=>{N.touch(Number(notes[0]),voice.value).catch(()=>{})});
  tempo.addEventListener('change',N.stop);
  $('openComposer').addEventListener('click',()=>{
    cancel();
    const current=score();
    notes=current.notes.split(''); auto=current.auto;code.value=current.notes;
    voice.value=current.voice;tempo.value=String(current.tempo);
    $('authorName').textContent=name();valid();paint();dialog.showModal();
  });
  dialog.addEventListener('close',()=>{N.stop();clear()});
  preview.addEventListener('click',async()=>{
    if(trying){N.stop();clear();return}
    if(!valid()){code.focus();return}
    trying=true;preview.textContent='停止';
    try{
      await N.play(N.song([output().raw]),step=>{
        if(now>=0)piano.children[now].classList.remove('beat-on');
        now=step.k;piano.children[now].classList.add('beat-on');
      },clear);
    }catch(e){clear();problem.hidden=false;problem.textContent='无法播放，可下载 WAV 收听。'}
  });
  $('saveDraftTune').addEventListener('click',()=>{if(valid())download(output());else code.focus()});
  $('applyMusic').addEventListener('click',()=>{
    if(!valid()){code.focus();return}
    const input=field('music');
    input.value=[auto?'auto':code.value,voice.value,tempo.value].join('.');
    dialog.close();
    input.dispatchEvent(new Event('input',{bubbles:true}));
  });
})();

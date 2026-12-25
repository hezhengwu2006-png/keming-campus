(() => {
  'use strict';
  const $=id=>document.getElementById(id), N=KMNotes;
  const demo=JSON.parse($('skyData').textContent);
  let data=demo, show=KMPortable.mount(data), tunes=new Map(), adding=false;
  const editor=$('peopleDialog'), exports=$('exportDialog'), text=$('classNames'), title=$('className');
  const action=$('applyPeople'), movie=$('skyVideo');
  let cancelMovie=null;
  const updateCount=()=>{$('peopleCount').textContent=text.value.split('\n').filter(s=>s.trim()).length+' / 60'};
  function message(content,bad=false,area='peopleMessage'){
    $(area).textContent=content;$(area).classList.toggle('error',bad);
  }
  function fill(info){
    title.value=info.title;
    tunes=new Map(info.people.map(p=>[p.name,p.music]));
    text.value=info.people.map(p=>p.name+(N.fromName(p.name)===p.music.slice(0,8)?'':' '+p.music.slice(0,8))).join('\n');
    updateCount();message('');
  }
  function names(){
    const entries=text.value.split('\n').map(n=>n.trim()).filter(Boolean);
    if(!entries.length || entries.length>60)throw Error('请填写 1 至 60 个姓名，每行一人。');
    const used=new Set();
    return entries.map((line,index)=>{
      const pair=/^(.+?)\s+([1-8]{8})$/.exec(line);
      const name=(pair?pair[1]:line).trim().replace(/\s+/g,' ');
      if(!name || Array.from(name).length>12 || /[\u0000-\u001f<>@]|[0-9]{5,}/.test(name)){
        throw Error('请检查第 '+(index+1)+' 行，只填写姓名或昵称，最多 12 个字。');
      }
      if(used.has(name))throw Error('第 '+(index+1)+' 行与前面重名，请加昵称区分。');
      used.add(name);
      const original=N.read(tunes.get(name)||'auto.'+['piano','chime','pluck'][index%3]+'.96',name);
      const note=pair?pair[2]:N.fromName(name);
      return {name,music:[note,original.voice,original.tempo].join('.')};
    });
  }
  $('editPeople').addEventListener('click',()=>{show.stop();fill(data);editor.showModal()});
  editor.querySelector('[data-close]').addEventListener('click',()=>editor.close());
  $('restoreSample').addEventListener('click',()=>fill(demo));
  $('clearNames').addEventListener('click',()=>{text.value='';tunes.clear();text.focus();updateCount();message('')});
  text.addEventListener('input',()=>{updateCount();message('')});
  function importRecords(records){
    const pristine=text.value.trim()===demo.people.map(p=>p.name).join('\n');
    const keep=pristine?'':text.value.trim();
    const list=keep?keep.split('\n').map(x=>x.trim()).filter(Boolean):[];
    let count=0,ignored=0;
    for(const item of records) {
      if(list.length>=60){ignored++;continue}
      const name=item.name.replace(/\s+/g,' ').trim();
      if(!name || Array.from(name).length>12|| /[\u0000-\u001f<>@]|[0-9]{5,}/.test(name)){ignored++;continue}
      const normalized=N.read(item.music||'',name).raw;
      let label=name;
      let n=1;
      while(list.some(line=>line.replace(/\s+[1-8]{8}$/,'')===label)){
        n++;
        label=Array.from(name).slice(0,12-String(n).length).join('')+n;
      }
      tunes.set(label,normalized);
      list.push(label+' '+normalized.slice(0,8));count++;
    }
    if(count){
      text.value=list.join('\n');updateCount();text.scrollTop=text.scrollHeight;
      if(title.value===demo.title&&pristine)title.value='我们的班级';
    }
    message(count?'已添加 '+count+' 人'+(ignored?'，有 '+ignored+' 条因姓名格式或人数上限跳过。':'。'):'没有可添加的姓名，请检查文件和人数。',!count);
  }
  document.addEventListener('scoreimport',e=>{if(editor.open)importRecords([e.detail])});
  $('fromLibrary')?.addEventListener('change',e=>{
    if(e.target.value)importRecords([JSON.parse(e.target.value)]);
    e.target.selectedIndex=0;
  });
  function readCard(body) {
    const lines=body.replace(/\r?\n[ \t]/g,'').split(/\r?\n/);
    const names=lines.find(line=>/^FN(?:;[^:]*)?:/i.test(line));
    if(!names)return null;
    const name=names.slice(names.indexOf(':')+1).replace(/\\([,;\\])/g,'$1').replace(/\\[nN]/g,' ').trim();
    const raw=(lines.find(line=>/^X-KM-MUSIC:/i.test(line))||'').slice(11).trim();
    return {name,music:N.pattern.test(raw)?raw:''};
  }
  $('pickVCF').addEventListener('click',()=>$('vcfFiles').click());
  $('vcfFiles').addEventListener('change',async e=>{
    const files=Array.from(e.target.files);if(!files.length||adding)return;
    e.target.value='';
    if(files.length>60||files.some(f=>f.size>1024*512)||files.reduce((a,f)=>a+f.size,0)>2097152){
      message('选择至多 60 个 VCF，单文件最多 512 KB，总大小不超过 2 MB。',true);return;
    }
    try {
      adding=true;action.disabled=true;
      const records=[];
      for(const file of files) {
        const content=await file.text();
        const groups=content.replace(/\r\n?/g,'\n').match(/^BEGIN:VCARD[ \t]*\n[\s\S]*?^END:VCARD[ \t]*$/gmi)||[];
        for(const group of groups) {
          const one=readCard(group);
          if(one)records.push(one);
        }
      }
      if(editor.open)importRecords(records);
    }catch{message('无法读取文件，请使用 UTF-8 编码的 VCF 联系人。',true)}
    finally{adding=false;action.disabled=false}
  });
  action.addEventListener('click',()=>{
    try{
      const label=title.value.trim();
      if(!label||Array.from(label).length>24)throw Error('请填写 1 至 24 个字的标题。');
      const people=names();
      const fresh={title:label,people,background:demo.background};
      show.dispose();data=fresh;show=KMPortable.mount(data);
      $('classState').textContent='已生成 '+people.length+' 人的星图。关闭前记得保存。';
      editor.close();
    } catch(error){message(error.message,true)}
  });
  // 乐票加入当前合奏时保留名单，重复的昵称自动加序号。
  document.addEventListener('ticketjoin',e=>{
    if(data.people.length>=60){e.preventDefault();return}
    const {name,music}=e.detail;
    let label=name,n=1;
    while(data.people.some(person=>person.name===label)){
      const suffix=String(++n);
      label=Array.from(name).slice(0,12-suffix.length).join('')+suffix;
    }
    const people=[...data.people,{name:label,music}];
    const title=data===demo?'我们的合奏':data.title;
    show.dispose();data={...data,title,people};show=KMPortable.mount(data);
    $('classState').textContent=label+' 已加入合奏，共 '+people.length+' 人。关闭前记得保存。';
    $('portableHost').querySelector('.ks-star:last-child')?.click();
  });
  const info=(note,bad=false)=>message(note,bad,'exportMessage');
  const format=window.KMMovie?.format();
  const options=exports.querySelector('.ks-exports');
  if(format){
    movie.querySelector('b').textContent='合奏短片 · '+format.ext.toUpperCase();
  }else{
    movie.disabled=true;
    movie.querySelector('span').textContent='当前浏览器不支持录制，可选择离线星图。';
  }
  $('exportScene').addEventListener('click',()=>{
    show.stop();info('星图和短片会显示姓名，分享前请确认大家同意。');exports.showModal();
  });
  $('closeExport').addEventListener('click',()=>{
    if(cancelMovie)cancelMovie();else exports.close();
  });
  exports.addEventListener('cancel',event=>{
    if(cancelMovie){event.preventDefault();cancelMovie()}
  });
  $('skyWav').addEventListener('click',()=>{
    N.download(data.title+'-合奏.wav',N.wav(show.song()));info('已生成班级合奏音频。');
  });
  $('skyOffline').addEventListener('click',()=>{
    KMPortable.download(data.title+'-班级星图.html',data,'班级星图');
    info('已生成离线星图。用浏览器打开，可直接全屏演示。');
  });
  $('skyPoster').addEventListener('click',async()=>{
    const button=$('skyPoster');button.disabled=true;
    const title=data.title, active=show;
    try {
      await active.ready; N.download(title+'-星图合影.png', await active.poster());
      info('已生成 3000 × 1800 的星图合影。');
    } catch(e){info('保存失败，请重试。',true)}
    finally{button.disabled=false}
  });
  const screen=$('skyMovieScreen'),progress=$('recordProgress');
  $('stopVideo').addEventListener('click',()=>cancelMovie?.());
  movie.addEventListener('click',async()=>{
    if(!format || cancelMovie)return;
    const abort=new AbortController();
    cancelMovie=()=>abort.abort();
    options.hidden=true;$('skyRecording').hidden=false;progress.value=0;
    info('正在准备合奏短片…');
    try {
      const recording=await KMMovie.capture(screen,show,abort.signal,(pct,remaining)=>{
        progress.value=pct;
        info('录制中，请保持页面可见。还需约 '+remaining+' 秒。');
      });
      if(!abort.signal.aborted){
        N.download(data.title+'-合奏短片.'+recording.ext,recording.blob);
        info('已生成合奏短片，画面和音乐已合成。');
      }else info('已取消录制。');
    } catch(e){
      if(abort.signal.aborted)info('已取消录制。');
      else info(e.message || '浏览器暂时无法录制。可以保存离线星图。',true);
    } finally{
      cancelMovie=null;options.hidden=false;$('skyRecording').hidden=true;
    }
  });
})();

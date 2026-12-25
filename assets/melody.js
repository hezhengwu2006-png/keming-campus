/* 共用声音引擎。输出和播放使用同一组 PCM 样本，离线打开也能发声。 */
(() => {
  'use strict';
  const rate = 24000;
  const voices = {piano:'钢琴',chime:'风铃',pluck:'拨弦'};
  const range = [0, 2, 4, 7, 9, 12, 14, 16];
  const labels = ['D4','E4','F♯4','A4','B4','D5','E5','F♯5'];
  const timbres = {
    piano: [[1,1,2.7],[2.001,.47,4.8],[3.006,.19,7.1],[4.012,.09,9.3],[6.01,.02,19]],
    chime: [[1,.86,1.95],[2,.22,3.5],[3.001,.16,2.5],[4.2,.2,5.4],[5.42,.13,6.2],[6.803,.075,8.5]],
    pluck: [[1,1,4.1],[2,.52,5.7],[3,.42,6.5],[4,.16,8],[5,.25,9.1],[7,.14,14],[9,.10,19]],
    bass: [[1,.86,2.4],[2.001,.28,2.5],[3.004,.075,4]]
  };
  function fromName(name) {
    let seed = 1729;
    for (const b of new TextEncoder().encode(name.trim())) seed = (seed*131+b)%2147483647;
    const next = n => (seed=(seed*48271+1)%2147483647)%n;
    const notes = [[1,3,4,6][next(4)]];
    for(let i=1;i<7;i++){
      const last = notes[i-1], jump = [-3,-2,-1,-1,1,1,2,3][next(8)];
      let value=last+jump;
      if(value<1 || value>8) value=last-jump;
      if(i===4) value=[2,4,5,7][next(4)];
      notes.push(value);
    }
    notes.push(notes[6]>=4?6:1);
    return notes.join('');
  }
  const pattern = /^(auto|[1-8]{8})\.(piano|pluck|chime)\.(76|96|120)$/;
  function read(value, name='') {
    const [,given,voice,tempo]=pattern.exec(value)||pattern.exec('auto.piano.96');
    const notes=given==='auto'?fromName(name):given;
    return {notes,voice,tempo:Number(tempo),auto:given==='auto',raw:[notes,voice,tempo].join('.')};
  }
  const samples=new Map();
  function sound(voice, digit, octaves=0) {
    const key=voice+digit+'/'+octaves;
    if(samples.has(key)) return samples.get(key);
    const freq=293.6647679*(2**(range[digit-1]/12+octaves));
    const result=new Float32Array(Math.floor(rate*(voice==='chime'?2.32:1.9)));
    for (const [ratio,gain,loss] of timbres[voice]) {
      if(freq*ratio>rate*.44)continue;
      const w=2*Math.PI*freq*ratio/rate, decay=Math.exp(-loss/rate);
      let volume=gain;
      for(let i=0; i<result.length;i++) {
        result[i]+=Math.sin(i*w)*volume;
        volume*=decay;
      }
    }
    const attack=rate*(voice==='pluck' ? .004 : voice==='bass' ? .018 : .008);
    for (let i=0;i<result.length;i++){
      const ramp=Math.min(1,i/attack,(result.length-i)/(rate*.08));
      result[i]*=ramp*(voice==='pluck' ? .52 : .65);
    }
    samples.set(key,result);
    return result;
  }
  function mix(output,where,source,gain) {
    let pos=Math.round(where*rate);
    const until=Math.min(source.length,output.length-pos);
    for(let j=0;j<until;j++)output[pos+j]+=source[j]*gain;
  }
  // 合奏按三人一组错开进入，同组使用统一的速度和不同音区。
  function song(values, ensemble=false) {
    if (!Array.isArray(values)||!values.length||values.length>60)throw Error('请提供 1 至 60 段旋律。');
    const scores=values.map(raw=>read(raw));
    // 独奏一列一拍，合奏以每分钟 84 拍的八分音符统一速度。
    const beat=ensemble ? 30/84 : 60/scores[0].tempo;
    const at=[], count=ensemble?3:1;
    let last=0;
    scores.forEach((s,who)=>{
      const line=who%count, start=Math.floor(who/count)*9;
      Array.from(s.notes).forEach((n,k)=>{
        const t=(start+k+line*.5+(k%2 ? .042 : 0))*beat;
        last=Math.max(last,t);
        at.push({t,who,k,line,voice:s.voice,digit:Number(n)});
      });
    });
    at.sort((a,b)=>a.t-b.t);
    const seconds=last+2.25;
    const pcm=new Float32Array(Math.ceil(rate*seconds));
    for (const item of at) {
      const {voice,digit,line,k,t}=item;
      const volume=[.94,.52,.35][line]*[1,.68,.85,.63,.92,.76,.73,1][k];
      const note=sound(voice,digit,[0,-1,1][line]);
      mix(pcm,t,note,volume);
      mix(pcm,t+beat*.75,note,volume*.115);
      mix(pcm,t+beat*1.5,note,volume*.062);
      if(line===0 && (k===0||k===4||k===7)) {
        mix(pcm,t,sound('bass',k===4?4:1,-1),.32);
        mix(pcm,t+.04,sound('bass',k===4?2:4,-1),.135);
      }
    }
    let peak=.01;
    for(let i=0;i<pcm.length;i++) {
      pcm[i]=Math.tanh(pcm[i]*.9)*Math.min(1,(pcm.length-i)/(rate*.15));
      peak=Math.max(peak,Math.abs(pcm[i]));
    }
    const factor=.78/peak;
    for(let i=0;i<pcm.length;i++)pcm[i]*=factor;
    return {pcm,steps:at,seconds,beat};
  }
  function wav(track) {
    const size=track.pcm.length*2, b=new ArrayBuffer(size+44), d=new DataView(b);
    const tag=(at,str)=>{for (let i=0;i<str.length;i++) d.setUint8(at+i,str.charCodeAt(i))};
    tag(0,'RIFF');d.setUint32(4,size+36,true);tag(8,'WAVE');tag(12,'fmt ');
    d.setUint32(16,16,true);d.setUint16(20,1,true);d.setUint16(22,1,true);
    d.setUint32(24,rate,true);d.setUint32(28,rate*2,true);
    d.setUint16(32,2,true);d.setUint16(34,16,true);
    tag(36,'data');d.setUint32(40,size,true);
    for (let i=0;i<track.pcm.length;i++)d.setInt16(44+i*2,Math.round(track.pcm[i]*32767),true);
    return new Blob([b],{type:'audio/wav'});
  }
  let audio,session=null,beep=null,serial=0;
  function startAudio(){
    const Audio=window.AudioContext||window.webkitAudioContext;
    if(!Audio) throw Error('当前浏览器不能播放，请下载 WAV 收听。');
    if(!audio || audio.state==='closed')audio=new Audio();
    return audio.state==='running'?Promise.resolve():audio.resume();
  }
  function makeSource(data){
    const buffer=audio.createBuffer(1,data.length,rate);
    buffer.getChannelData(0).set(data);
    const source=audio.createBufferSource();
    source.buffer=buffer;
    return source;
  }
  function stop(){
    serial++;
    if (beep) { try{beep.stop()}catch{} beep=null; }
    if(!session)return;
    const prev=session;
    session=null;
    cancelAnimationFrame(prev.frame);
    prev.source.onended=null;
    const time=audio.currentTime;
    prev.gain.gain.setTargetAtTime(0,time,.008);
    try{prev.source.stop(time+.045)}catch{}
    prev.end(false);
  }
  async function play(track, pulse=()=>{}, end=()=>{}) {
    stop();
    const request=serial;
    await startAudio();
    if(request!==serial)return false;
    const source=makeSource(track.pcm);
    const gain=audio.createGain();
    gain.gain.value=.77;
    source.connect(gain);gain.connect(audio.destination);
    const state={source,gain,end,frame:0};
    const start=audio.currentTime+.035;
    let i=0;
    session=state;
    source.onended=()=>{
      if(session!==state)return;
      cancelAnimationFrame(state.frame);
      session=null; end(true);
    };
    const animate=()=>{
      if(session!==state)return;
      const now=audio.currentTime-start;
      while(i<track.steps.length && track.steps[i].t<=now) pulse(track.steps[i++]);
      state.frame=requestAnimationFrame(animate);
    };
    source.start(start); animate();
    return true;
  }
  async function touch(digit,voice){
    stop();
    const request=serial;
    await startAudio();
    if(request!==serial)return;
    const node=makeSource(sound(voice,digit));
    const gain=audio.createGain();
    gain.gain.value=.45;
    node.connect(gain);gain.connect(audio.destination);
    beep=node; node.start();
  }
  function download(name,blob) {
    const url=URL.createObjectURL(blob);
    const a=document.createElement('a');
    a.href=url;
    a.download=name.replace(/[<>:"/\\|?*\u0000-\u001f]/g,'_');
    document.body.appendChild(a); a.click(); a.remove();
    setTimeout(()=>URL.revokeObjectURL(url),45000);
  }
  function chart(container,notes) {
    const bars=Array.from(notes,(digit,i)=>{
      const b=document.createElement('i');
      b.style.setProperty('--tone',digit);
      b.dataset.step=String(i);
      return b;
    });
    container.replaceChildren(...bars);
  }
  function shine(el,step) {
    Array.from(el.children).forEach((b,i)=>b.classList.toggle('sounding',i===step));
  }
  function lights(el,notes) {
    el.replaceChildren(...Array.from(notes,(digit,i)=>{
      const dot=document.createElement('i');
      dot.style.left=((120+180*i)/15)+'%';
      dot.style.top=((777-23*(digit-1))/9)+'%';
      return dot;
    }));
  }
  addEventListener('pagehide',stop);
  window.KMNotes=Object.freeze({unlock:startAudio,fromName,read,pattern,voices,labels,play,stop,touch,song,wav,download,chart,shine,lights});
})();

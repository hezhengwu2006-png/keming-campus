/* 只录制星图或乐票画布与程序合成的声轨。无需麦克风、摄像头或屏幕共享权限。 */
(() => {
  'use strict';
  const choices=[
    {mime:'video/mp4;codecs=avc1.42E01F,mp4a.40.2',ext:'mp4'},
    {mime:'video/webm;codecs=vp9,opus',ext:'webm'},
    {mime:'video/webm;codecs=vp8,opus',ext:'webm'}
  ];
  function formats(){
    if(!window.MediaRecorder || !window.AudioContext || !HTMLCanvasElement.prototype.captureStream)return [];
    return choices.filter(x=>MediaRecorder.isTypeSupported(x.mime));
  }
  async function capture(canvas,show,signal,progress){
    const context=new AudioContext();
    let out, stream, file, frame, source, handle, hidden, cancel;
    try {
      if(document.hidden)throw Error('请回到页面前台再开始录制。');
      await context.resume();await show.ready;
      if(signal.aborted||document.hidden)throw new Error('录制已取消。');
      const track=show.song(), scene=show.composeImage(canvas.width,canvas.height);
      const waves=context.createBuffer(1,track.pcm.length,24000);
      waves.getChannelData(0).set(track.pcm);
      source=context.createBufferSource();source.buffer=waves;
      out=context.createMediaStreamDestination();source.connect(out);
      const active=new Map();
      show.draw(canvas,scene,0,active);
      stream=canvas.captureStream(24);
      stream.addTrack(out.stream.getAudioTracks()[0]);
      let chosen;
      for(const choice of formats()){
        try {
          file=new MediaRecorder(stream,{mimeType:choice.mime,videoBitsPerSecond:4700000,audioBitsPerSecond:128000});
          chosen=choice;break;
        }catch{}
      }
      if(!file)throw Error('当前浏览器没有可用的视频编码器。');
      const chunks=[];
      await new Promise((resolve,reject)=>{
        let finished=false, last=-1, next=0;
        const end=err=>{
          if(finished)return;
          finished=true;cancelAnimationFrame(frame);
          if(err)reject(err);else resolve();
        };
        cancel=()=>end(Error('录制已取消。'));
        hidden=()=>{if(document.hidden)end(Error('页面离开前台，已停止录制。请返回本页重新录制。'))};
        file.ondataavailable=e=>{if(e.data.size>0)chunks.push(e.data)};
        file.onerror=()=>end(Error('视频编码失败，请换用支持录制的浏览器，或先保存图片。'));
        file.onstop=()=>end();
        signal.addEventListener('abort',cancel,{once:true});
        document.addEventListener('visibilitychange',hidden);
        handle=setTimeout(()=>end(Error('录制超时，请保持窗口在前台后重试。')),Math.ceil(track.seconds+10)*1000);
        file.start();
        const start=context.currentTime+.15;
        source.start(start);
        function redraw(){
          if(finished)return;
          const t=context.currentTime-start;
          while(next<track.steps.length && track.steps[next].t<=t) {
            const s=track.steps[next++];
            if(s.line===0&&s.k===0)active.clear();
            active.set(s.who,s);
          }
          if(t>track.seconds-.63)active.clear();
          if(t-last>=1/42){
            try {
              show.draw(canvas,scene,Math.max(0,t),active);
              show.caption(canvas,track,t,active);
              last=t;
              progress(Math.max(0,Math.min(100,t/track.seconds*100)),Math.max(1,Math.ceil(track.seconds-t)));
            }catch(e){end(Error('绘制短片失败，请重试。'));return}
          }
          if(t>=track.seconds+.12){file.stop();return}
          frame=requestAnimationFrame(redraw);
        }
        redraw();
      });
      const blob=new Blob(chunks,{type:'video/'+chosen.ext});
      if(blob.size<1000)throw Error('视频未写入，请换用其他浏览器。');
      return {blob,ext:chosen.ext};
    }finally{
      cancelAnimationFrame(frame);clearTimeout(handle);
      if(cancel)signal.removeEventListener('abort',cancel);
      if(hidden)document.removeEventListener('visibilitychange',hidden);
      if(file&&file.state!=='inactive')try{file.stop()}catch{}
      if(source)try{source.stop()}catch{}
      if(stream)stream.getTracks().forEach(t=>t.stop());
      if(out)out.stream.getTracks().forEach(t=>t.stop());
      await context.close().catch(()=>{});
    }
  }
  window.KMMovie=Object.freeze({format:()=>formats()[0],capture});
})();

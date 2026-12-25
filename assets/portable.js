/** 生成可直接从文件打开的互动作品。仅打包固定前端代码、干净模板与明确选择的数据。 */
(() => {
  'use strict';
  function compose(data,title) {
    const text=id=>document.getElementById(id).textContent;
    const json=JSON.stringify(data).replace(/</g,'\\u003c').replace(/>/g,'\\u003e').replace(/&/g,'\\u0026');
    const html='<!doctype html><html lang="zh-CN"><head><meta charset="utf-8">'+
      '<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">'+
      '<meta name="referrer" content="no-referrer">'+
      '<meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\'; script-src \'unsafe-inline\'; img-src data: blob:; media-src blob:; form-action \'none\'; base-uri \'none\'">'+
      '<title>'+title+'</title><style>'+text('portableStyle')+'</style></head>'+
      '<body class="km-offline">'+document.getElementById('portableTemplate').innerHTML+
      '<noscript>请在开启 JavaScript 的浏览器中打开这份作品。</noscript>'+
      '<script type="application/json" id="portableData">'+json+'</script>'+
      '<script>'+text('portableEngine')+'\n'+text('portableApp')+
      '\nwindow.KMScene(JSON.parse(document.getElementById("portableData").textContent),true);<\/script></body></html>';
    return new Blob([html],{type:'text/html;charset=utf-8'});
  }
  window.KMPortable={
    mount(data){
      const template=document.getElementById('portableTemplate');
      document.getElementById('portableHost').replaceChildren(template.content.cloneNode(true));
      return window.KMScene(data,false);
    },
    download(name,data,title){
      window.KMNotes.download(name,compose(data,title));
    }
  };
})();

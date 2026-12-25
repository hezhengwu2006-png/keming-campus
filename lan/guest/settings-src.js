'use strict';
const KM=(()=>{
 const basePalette=__PALETTES__,patterns=__BARCODE__;
 const hex=rgb=>'#'+rgb.map(n=>n.toString(16).padStart(2,'0')).join('');
 const names={night:'星野',orbit:'星轨',hills:'云山',city:'霓城',sound:'音潮',classic:'印记'};
 const styles=Object.entries(names).map(([id,name])=>({id,name,base:id,font:id==='hills'?'serif':'sans',size:100,shape:'circle',line:true}));
 const palettes=Object.entries(basePalette).map(([id,p])=>({id,name:p.name,main:hex(p.main),accent:hex(p.accent)}));
 return {basePalette,patterns,hex,styles,palettes};
})();

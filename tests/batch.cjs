// 开发自检。使用 Node 20+ 执行 node tests/batch.cjs，无需联网或安装依赖。
'use strict';
const assert = require('node:assert/strict');
global.window = {};
require('../assets/batch-files.js');
const {excel, roster, pdf, zip, contacts} = window.KmBatchFiles;

async function check() {
  const csv = text => roster(new File([text], 'test.csv'));
  const header = '姓名,班级,专业,学号,寄语\r\n';
  const [row] = await csv('\uFEFF' + header + '赵同学,创意班,设计,001234,"你好, ""世界"""\r\n');
  assert.equal(row.student_no, '001234');
  assert.equal(row.motto, '你好, "世界"');
  await assert.rejects(csv('姓名,专业\n李同学,设计'), /学号/);
  await assert.rejects(csv(header+'李同学,一班,设计,123456,"\n'), /引号/);
  await assert.rejects(csv(header+'李同学,一班,设计,123456,\n'.repeat(101)), /100/);
  assert.match(await excel([row]).text(), />001234</);
  const [person]=await csv('姓名,学号,班级,专业,电话,电子邮箱\n赵同学,001234,创新一班,数字媒体,13800000000,student@example.test');
  assert.equal(person.tel,'13800000000');
  assert.equal(person.email,'student@example.test');
  const safe=await contacts([person,row]).text();
  assert.equal(safe.match(/BEGIN:VCARD/g).length,2);
  assert.doesNotMatch(safe,/001234|13800000000|@|EMAIL|TEL;/);
  const all=await contacts([person],true).text();
  assert.match(all,/TEL;TYPE=CELL:13800000000\r\nEMAIL;TYPE=INTERNET:student@example.test/);
  assert.doesNotMatch(all,/001234/);
  const long=await contacts([{...person,email:'a'.repeat(72)+'@example.test',name:'示例,同;学'}],true).text();
  assert(long.split('\r\n').every(s=>Buffer.byteLength(s)<=75));assert(long.includes('FN:示例\\,同\\;学'));
  const titles = {a:'<题目>',b:'人数',c:'甲',d:'乙',e:'丙',f:'丁',g:'戊'};
  const xml = await excel([{a:'=1+1',b:0,g:10}],titles,'星云/反馈').text();
  assert.match(xml,/name="星云 反馈"/);
  assert.match(xml,/&lt;题目&gt;/);
  assert.match(xml,/r="A2" t="inlineStr".*>=1\+1</);
  assert.match(xml,/r="G2" t="n" s="0"><v>10</);
  const files = Buffer.from(await zip([['正面.png','123456789'],['背面.png','B']]).arrayBuffer());
  assert.equal(files.readUInt32LE(14),0xcbf43926);
  assert.equal(files.readUInt16LE(files.length-12),2);
  const image = {width:900,height:540,front:new Uint8Array([1]),back:new Uint8Array([2])};
  for (const count of [1,10,11,100]) {
    const body = Buffer.from(await pdf(Array(count).fill(image)).arrayBuffer());
    const text = body.toString('latin1');
    assert.equal(text.match(/\/Type \/Page /g).length,2*Math.ceil(count/10));
    assert.equal(text.match(/\/Subtype \/Image/g).length,count*2);
    assert.match(text,/\/DuplexFlipLongEdge/);
    const start = Number(text.match(/startxref\n(\d+)\n/)[1]);
    const lines = text.slice(start).split('\n');
    assert.equal(lines[0],'xref');
    for (let i=1; i<Number(lines[1].split(' ')[1]); i++) {
      const offset = Number(lines[2+i].slice(0,10));
      assert.ok(text.startsWith(i+' 0 obj\n',offset));
    }
  }
  console.log('PASS  全班制卡 / CSV / XLSX / VCF 隐私选项 / ZIP / 1、10、11、100 人双面 PDF');
}
check().catch(error=>{console.error(error);process.exitCode=1;});

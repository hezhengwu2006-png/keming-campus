/* 离线班级文件。只读取首个工作表的普通文本和数字，不求值公式或加载外链。 */
window.KmBatchFiles = (() => {
  'use strict';
  const enc = new TextEncoder(), dec = new TextDecoder('utf-8', {fatal:true});
  const names = {name:'姓名', student_no:'学号', class_name:'班级', major:'专业', motto:'寄语', tel:'手机', email:'邮箱'};
  const keys = Object.keys(names);
  const check = (ok, msg = '文件格式不正确，请使用下载的模板或另存为 CSV。') => {
    if (!ok) throw new Error(msg);
  };
  const bytes = x => typeof x === 'string' ? enc.encode(x) : x;
  const crcTable = Uint32Array.from({length:256}, (_, n) => {
    for (let i = 0; i < 8; i++) n = n & 1 ? 0xedb88320 ^ (n >>> 1) : n >>> 1;
    return n;
  });
  function crc32(data) {
    let n = 0xffffffff;
    for (let i = 0; i < data.length; i++) n = crcTable[(n ^ data[i]) & 255] ^ (n >>> 8);
    return (~n) >>> 0;
  }

  // 标准 ZIP 存储模式，PNG 本身已压缩。Blob 按段构建以避免重复拷贝整班图片。
  function zip(entries, type = 'application/zip') {
    const parts = [], directory = [];
    let size = 0, dirSize = 0;
    for (const [path, input] of entries) {
      const name = bytes(path), data = bytes(input);
      const local = new DataView(new ArrayBuffer(30));
      local.setUint32(0, 0x04034b50, true);
      local.setUint16(4, 20, true);
      local.setUint16(6, 0x800, true);
      local.setUint16(12, 33, true);
      local.setUint32(14, crc32(data), true);
      local.setUint32(18, data.length, true);
      local.setUint32(22, data.length, true);
      local.setUint16(26, name.length, true);
      const entry = new DataView(new ArrayBuffer(46));
      entry.setUint32(0, 0x02014b50, true);
      entry.setUint16(4, 20, true);
      new Uint8Array(entry.buffer, 6).set(new Uint8Array(local.buffer, 4));
      entry.setUint32(42, size, true);
      parts.push(local, name, data);
      directory.push(entry, name);
      size += 30 + name.length + data.length;
      dirSize += 46 + name.length;
    }
    const end = new DataView(new ArrayBuffer(22));
    end.setUint32(0, 0x06054b50, true);
    end.setUint16(8, entries.length, true);
    end.setUint16(10, entries.length, true);
    end.setUint32(12, dirSize, true);
    end.setUint32(16, size, true);
    return new Blob([...parts, ...directory, end], {type});
  }

  function excel(rows, titles = names, sheetName = '班级名册') {
    const ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    const rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    const xml = x => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' + x;
    const links = links => xml('<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' +
      links.map(([type, target], i) => '<Relationship Id="rId'+(i+1)+'" Type="'+rel+'/'+type+'" Target="'+target+'"/>').join('') + '</Relationships>');
    const escape = text => String(text ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/[\x00-\x08\x0B\x0C\x0E-\x1F]/g, ' ');
    const title = escape([...String(sheetName).replace(/[\x00-\x1f\\/?*:[\]]/g,' ').trim()].slice(0,31).join('').replace(/^'+|'+$/g,'') || 'Sheet1');
    const fields = Object.keys(titles);
    check(fields.length>0 && fields.length<=26, '请设置 1 到 26 个名册字段。');
    const widths = titles===names ? [18,26,26,30,55,22,38] : fields.map((_,i)=>i===0 ? 30 : 20);
    const columns = widths.map((width, i) =>
      '<col min="'+(i+1)+'" max="'+(i+1)+'" width="'+width+'" customWidth="1" style="1"/>').join('');
    // 仅对数值型统计字段写数字。名单里的字符串保留学号前导零，永不写公式。
    const data = [titles, ...rows].map((row, i) => '<row r="'+(i+1)+'" ht="22" customHeight="1">' +
      fields.map((key, col) => {
        const cell = '<c r="'+String.fromCharCode(65+col)+(i+1)+'"';
        if (i && Number.isFinite(row[key])) return cell+' t="n" s="0"><v>'+row[key]+'</v></c>';
        return cell+' t="inlineStr" s="'+(i ? 1 : 2)+'"><is><t xml:space="preserve">'+escape(row[key])+'</t></is></c>';
      }).join('')+'</row>').join('');
    const styles = '<styleSheet xmlns="'+ns+'"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font></fonts>' +
      '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF09665F"/><bgColor indexed="64"/></patternFill></fill></fills>' +
      '<borders count="1"><border/></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>' +
      '<cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="49" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/></cellXfs>' +
      '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    return zip([
      ['[Content_Types].xml', xml('<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>' +
        [['workbook','sheet.main'],['styles','styles'],['worksheets/sheet1','worksheet']].map(([file, type]) =>
        '<Override PartName="/xl/'+file+'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.'+type+'+xml"/>').join('')+'</Types>')],
      ['_rels/.rels', links([['officeDocument','xl/workbook.xml']])],
      ['xl/workbook.xml', xml('<workbook xmlns="'+ns+'" xmlns:r="'+rel+'"><sheets><sheet name="'+title+'" sheetId="1" r:id="rId1"/></sheets></workbook>')],
      ['xl/_rels/workbook.xml.rels', links([['worksheet','worksheets/sheet1.xml'],['styles','styles.xml']])],
      ['xl/styles.xml', xml(styles)],
      ['xl/worksheets/sheet1.xml', xml('<worksheet xmlns="'+ns+'"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>'+columns+'</cols><sheetData>'+data+'</sheetData></worksheet>')]
    ], 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
  }

  // 仅在内存按需读取 XML，限制总解压量和文档结构，损坏的文件不替换现有名册。
  function openBook(buffer) {
    const view = new DataView(buffer), u16 = i => view.getUint16(i, true), u32 = i => view.getUint32(i, true);
    let end = buffer.byteLength-22;
    while (end >= 0 && end >= buffer.byteLength-65557 && u32(end) !== 0x06054b50) end--;
    check(end >= 0 && u32(end) === 0x06054b50 && u16(end+10) <= 1024);
    const items = new Map();
    let at = u32(end+16), budget = 5*1024*1024;
    for (let i = 0; i < u16(end+10); i++) {
      check(u32(at) === 0x02014b50);
      const name = dec.decode(new Uint8Array(buffer, at+46, u16(at+28)));
      items.set(name, at);
      at += 46 + u16(at+28) + u16(at+30) + u16(at+32);
    }
    return async path => {
      const pos = items.get(path);
      if (pos == null) return null;
      const length = u32(pos+24), method = u16(pos+10), start = u32(pos+42);
      check(length <= budget, '表格太大，请仅保留名册数据后重试。');
      budget -= length;
      check(!(u16(pos+8) & 1) && u32(start) === 0x04034b50 && [0,8].includes(method));
      let data = new Uint8Array(buffer, start+30+u16(start+26)+u16(start+28), u32(pos+20));
      if (method === 8) {
        check(typeof DecompressionStream === 'function', '请用新版 Edge 打开，或将名册另存为 CSV。');
        const stream = new Blob([data]).stream().pipeThrough(new DecompressionStream('deflate-raw')).getReader();
        data = new Uint8Array(length);
        let filled = 0;
        try {
          while (true) {
            const {value, done} = await stream.read();
            if (done) break;
            check(filled + value.length <= length);
            data.set(value, filled);
            filled += value.length;
          }
          check(filled === length);
        } finally { await stream.cancel(); }
      }
      check(data.length === length && crc32(data) === u32(pos+16));
      const xml = dec.decode(data);
      check(!/<!DOCTYPE|<!ENTITY/i.test(xml));
      const doc = new DOMParser().parseFromString(xml,'application/xml');
      check(!doc.querySelector('parsererror'));
      return doc;
    };
  }
  const tags = (el, tag) => Array.from(el.getElementsByTagNameNS('*',tag));
  const richText = el => tags(el,'t').filter(x => x.parentElement.localName !== 'rPh').map(x=>x.textContent).join('');
  async function readExcel(buffer) {
    const read = openBook(buffer);
    const book = await read('xl/workbook.xml'), links = await read('xl/_rels/workbook.xml.rels');
    check(book && links);
    const first = tags(book, 'sheet')[0];
    check(first);
    const id = Array.from(first.attributes).find(attr => attr.localName === 'id')?.value;
    const path = tags(links,'Relationship').find(x=>x.getAttribute('Id') === id)?.getAttribute('Target') || '';
    check(/^(?:\/?xl\/)?worksheets\/[\w.-]+\.xml$/.test(path));
    const sheet = await read('xl/'+path.replace(/^\/?xl\//,'')), shared = await read('xl/sharedStrings.xml');
    check(sheet);
    const strings = shared ? tags(shared,'si').map(richText) : [];
    const result = [];
    for (const row of tags(sheet,'row')) {
      const values = [];
      for (const c of tags(row,'c')) {
        const ref = c.getAttribute('r') || '';
        const col = ref ? (/^[A-Z]\d+$/.test(ref) ? ref.charCodeAt(0)-65 : 26) : values.length;
        if (col >= 26) continue;
        check(!tags(c,'f').length, '名册含公式，请复制为纯文本后再导入。');
        const t = c.getAttribute('t'), v = tags(c,'v')[0]?.textContent || '';
        if ((!t || t === 'n') && v) check(!/[eE]/.test(v) && !/^\d{16,}/.test(v), '学号可能被 Excel 舍入，请在模板中以文本形式填写。');
        if (t === 's') check(typeof strings[Number(v)] === 'string');
        values[col] = t === 's' ? strings[Number(v)] : t === 'inlineStr' ? richText(c) : v;
      }
      result.push(values);
    }
    return result;
  }

  function readCSV(buffer) {
    let text;
    try { text = dec.decode(buffer); }
    catch { text = new TextDecoder('gb18030').decode(buffer); }
    const first = text.split(/\r?\n/, 1)[0];
    const separator = first.includes('\t') ? '\t' : first.includes(';') ? ';' : ',';
    const rows = [];
    let row = [], field = '', inQuotes = false;
    for (let i = 0; i < text.length; i++) {
      const c = text[i];
      if (c === '"') {
        if (inQuotes && text[i+1] === '"') { field += '"'; i++; }
        else if (inQuotes || !field) inQuotes = !inQuotes;
        else field += c;
      } else if (!inQuotes && (c === separator || c === '\n' || c === '\r')) {
        row.push(field);
        field = '';
        if (c !== separator) {
          rows.push(row);
          row = [];
          if (c === '\r' && text[i+1] === '\n') i++;
        }
        check(row.length <= 256 && rows.length <= 10000, '表格太大，请只保留必要的名册数据。');
      } else field += c;
    }
    check(!inQuotes, 'CSV 引号未闭合，请检查表格。');
    rows.push([...row,field]);
    return rows;
  }

  async function roster(file) {
    check(/\.(xlsx|csv)$/i.test(file.name), '请选择 .xlsx 或 .csv 文件。');
    check(file.size <= 2*1024*1024, '名册文件请控制在 2 MB 内。');
    const buffer = await file.arrayBuffer();
    let rows;
    try { rows = /\.csv$/i.test(file.name) ? readCSV(buffer) : await readExcel(buffer); }
    catch (error) {
      if (error.constructor === Error) throw error;
      throw new Error('无法读取此名册，请检查文件或另存为 CSV。');
    }
    rows = rows.filter(row => row.some(x=>x.trim()));
    check(rows.length > 1, '表格中没有同学资料，请先填写名册。');
    check(rows.length <= 101, '每批最多 100 人，请拆分名册后重试。');
    const headings = rows.shift().map(x=>x.trim().replace(/[（(]选填[）)]$/,'').replace(/^个性寄语$/,'寄语').replace(/^(手机号|电话|联系电话)$/,'手机').replace(/^电子邮箱$/,'邮箱'));
    const cols = keys.map(key => {
      const col = headings.indexOf(names[key]);
      check(col >= 0 || ['motto','tel','email'].includes(key),'首行缺少「'+names[key]+'」列，请参照 Excel 模板。');
      check(col === headings.lastIndexOf(names[key]),'标题「'+names[key]+'」重复。');
      return col;
    });
    return rows.map(row=>Object.fromEntries(keys.map((key,i)=> {
      const v = (row[cols[i]] || '').replace(/[\r\n\t]+/g,' ').trim();
      check(v.length <= 512, '单元格文字过长，请检查数据格式。');
      return [key,v];
    })));
  }

  // A4 纵向，背面左右交换以对应长边翻转，包含奇数末张及裁切标记。
  function pdf(pairs) {
    const pt = mm => (mm*72/25.4).toFixed(4);
    const parts = [], offsets = [0], pages = [];
    let size = 0;
    const write = x => { const b = bytes(x); size += b.length; parts.push(b); };
    const obj = (content, stream, n = offsets.length) => {
      offsets[n] = size;
      write(n+' 0 obj\n<< '+content);
      if (stream) {
        write(' /Length '+stream.length+' >>\nstream\n');
        write(stream);
        write('\nendstream');
      } else write(' >>');
      write('\nendobj\n');
      return n+' 0 R';
    };
    write('%PDF-1.5\n%âãÏÓ\n');
    obj('/Type /Catalog /Pages 2 0 R /ViewerPreferences << /PrintScaling /None /Duplex /DuplexFlipLongEdge >>');
    offsets.push(0); // 预留第 2 个对象，等图像和页面写完再填写页树。
    for (let i=0; i<pairs.length; i+=10) for (const side of ['front','back']) {
      let refs = '', content = '';
      const group = pairs.slice(i,i+10);
      group.forEach((pair,k) => {
        const ref = obj('/Type /XObject /Subtype /Image /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Width '+pair.width+' /Height '+pair.height, pair[side]);
        const x = 15+90*(side === 'back' ? 1-k%2 : k%2), y = 283.5-54*(Math.floor(k/2)+1);
        refs += '/I'+k+' '+ref+' ';
        content += 'q '+pt(90)+' 0 0 '+pt(54)+' '+pt(x)+' '+pt(y)+' cm /I'+k+' Do Q\n';
      });
      content += '0.4 G 0.38 w\n';
      const line = (x1,y1,x2,y2) => { content += pt(x1)+' '+pt(y1)+' m '+pt(x2)+' '+pt(y2)+' l S\n'; };
      const rows = Math.ceil(group.length/2);
      for (let k=0; k<=rows; k++) {
        const y = 283.5-k*54;
        line(10,y,14,y); line(196,y,200,y);
      }
      for (const x of [15,105,195]) { line(x,284.5,x,288.5); line(x,282.5-rows*54,x,278.5-rows*54); }
      const stream = obj('',bytes(content));
      pages.push(obj('/Type /Page /Parent 2 0 R /MediaBox [0 0 '+pt(210)+' '+pt(297)+'] /Resources << /XObject << '+refs+'>> >> /Contents '+stream));
    }
    obj('/Type /Pages /Count '+pages.length+' /Kids ['+pages.join(' ')+']', null, 2);
    const start = size;
    write('xref\n0 '+offsets.length+'\n0000000000 65535 f \n');
    for (const n of offsets.slice(1)) write(String(n).padStart(10,'0')+' 00000 n \n');
    write('trailer\n<< /Size '+offsets.length+' /Root 1 0 R >>\nstartxref\n'+start+'\n%%EOF\n');
    return new Blob(parts,{type:'application/pdf'});
  }
  function contacts(rows, includeContact=false) {
    const clean = s=>String(s||'').trim().replace(/\\/g,'\\\\').replace(/[\r\n]+/g,'\\n').replace(/[;,]/g,m=>'\\'+m);
    const fold = line=>{
      let out='',n=0;
      for(const c of line){
        const size=enc.encode(c).length;
        if(n+size>74){out+='\r\n ';n=1}
        out+=c;n+=size;
      }
      return out;
    };
    return new Blob(rows.map(r=>{
      const name=clean(r.name);
      const lines=['BEGIN:VCARD','VERSION:3.0','N:'+name+';;;;','FN:'+name,'ORG:'+clean(r.class_name),'TITLE:'+clean(r.major)];
      if(includeContact && r.tel?.trim())lines.push('TEL;TYPE=CELL:'+clean(r.tel).replace(/[ ()-]/g,''));
      if(includeContact && r.email?.trim())lines.push('EMAIL;TYPE=INTERNET:'+clean(r.email));
      return [...lines,'END:VCARD'].map(fold).join('\r\n')+'\r\n';
    }), {type:'text/vcard;charset=utf-8'});
  }
  return {excel, roster, zip, pdf, keys, contacts};
})();

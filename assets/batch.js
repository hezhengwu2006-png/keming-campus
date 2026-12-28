(() => {
  'use strict';
  const $ = id => document.getElementById(id);
  const file = window.KmBatchFiles;
  const blank = () => Object.fromEntries(file.keys.map(k=>[k,'']));
  const fields = document.querySelectorAll('#btEditor input');
  const sample = [
    ['林知远','20260101','山有回音，路有远方。'],
    ['许清和','20260102','用手中的画笔，接住每一束光。'],
    ['方明澈','20260103','好奇心是一颗种子。'],
    ['苏禾','20260104','从今天出发，去看更大的世界。']
  ].map(([name,student_no,motto])=>({name,student_no,motto,tel:'',email:'',class_name:'创意 2601 班',major:'数字媒体技术'}));
  let rows = sample.map(x=>({...x})), index = 0, isDemo = true, busy = false;
  let photos = new Map(), conflicts = new Set(), previewId = 0, timer, pending, job;
  const status = (text, fail=false) => {
    $('btStatus').textContent = text;
    $('btStatus').classList.toggle('bt-warn', fail);
  };
  const save = (blob, name) => {
    const link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = name;
    link.click();
    setTimeout(()=>URL.revokeObjectURL(link.href),60000);
  };
  const key = row => row.student_no.trim().toUpperCase();
  function problem(row) {
    if (!row.name.trim() || !row.class_name.trim() || !row.major.trim()) return '请填写姓名、班级和专业。';
    if (!/^[A-Za-z0-9]{6,16}$/.test(row.student_no.trim())) return '学号需为 6–16 位字母或数字。';
    if (rows.filter(r=>key(r)===key(row)).length>1) return '学号重复，请核对后修改。';
    if (conflicts.has(key(row))) return '照片重名，请重新选择一组学号唯一的照片。';
    const img = photos.get(key(row));
    if (img && img.size>2097152) return '照片过大，请重新匹配 2 MB 以内的 JPG、PNG 或 GIF。';
    if (row.tel.trim() && (!/^\+?[0-9() -]+$/.test(row.tel.trim()) || !/^\d{5,17}$/.test(row.tel.replace(/\D/g,'')))) return '请检查通讯录中的手机号码，或将这一项留空。';
    if (row.email.trim() && !/^[^\s@,;\\]+@[^\s@,;\\]+$/.test(row.email.trim())) return '请检查通讯录中的邮箱，或将这一项留空。';
    if (file.keys.some((k,i)=>[...row[k].trim()].length>[12,16,16,20,28,28,120][i])) return '内容过长，请参考输入框的字数限制。';
    if (file.keys.some(k=>/[\x00-\x1f\x7f]/.test(row[k]))) return '文字包含不可见字符，请修改。';
    return '';
  }

  function redraw() {
    const errors = rows.map(problem);
    const failed = errors.filter(Boolean).length;
    const matched = rows.filter(x=>photos.has(key(x))).length;
    $('btCounts').textContent = rows.length+' 人 · 已配 '+matched+' 张照片 · '+(failed ? failed+' 人待修正' : rows.length ? '全部通过' : '等待导入');
    $('btBadge').hidden = !isDemo;
    $('btForget').hidden = photos.size===0;
    $('btAdd').disabled = rows.length >= 100;
    $('btRoster').disabled = $('btClear').disabled = $('btPictures').disabled = !rows.length;
    $('btContacts').disabled = $('btZip').disabled = $('btPdf').disabled = !!failed || !rows.length || busy;
    $('btRows').replaceChildren();
    rows.forEach((row,i) => {
      const tr = document.createElement('tr');
      tr.classList.toggle('bt-on', i===index);
      const name = tr.insertCell(), button = document.createElement('button');
      button.textContent = row.name || '待填写';
      button.setAttribute('aria-label','编辑第 '+(i+1)+' 人 '+button.textContent);
      button.setAttribute('aria-pressed',String(i===index));
      name.append(button);
      tr.insertCell().textContent = row.student_no || '—';
      tr.insertCell().textContent = photos.has(key(row)) ? '已配' : '—';
      const result = tr.insertCell();
      result.textContent = errors[i] ? '待修改' : '通过';
      result.className = errors[i] ? 'bt-warn' : 'bt-ok';
      result.title = errors[i];
      tr.addEventListener('click', ()=>select(i));
      $('btRows').append(tr);
    });
    $('btEditor').hidden = !rows.length;
    $('btEditing').textContent = '编辑第 '+(index+1)+' 人';
    $('btProblem').textContent = errors[index] || '';
    if(errors[index] && (errors[index].includes('通讯录') || rows[index].tel.length>28 || rows[index].email.length>120)) $('btOptional').open=true;
    queuePreview();
  }
  function select(i, focus=false) {
    index = Math.max(0, Math.min(i, rows.length-1));
    for (const el of fields) el.value = rows[index]?.[el.dataset.field] || '';
    status('');
    redraw();
    const active = $('btRows').children[index];
    if (active) {
      const panel = $('btRows').closest('.bt-scroll');
      if (active.offsetTop < panel.scrollTop+38 || active.offsetTop+active.offsetHeight > panel.scrollTop+panel.clientHeight) {
        panel.scrollTop = active.offsetTop-38;
      }
      if (focus) fields[0].focus();
    }
  }
  for (const el of fields) el.oninput = () => {
    rows[index][el.dataset.field] = el.value;
    isDemo=false;status('');
    redraw();
  };
  function replace(next, demo=false) {
    isDemo = demo;
    $('btContactDetails').checked=false;
    $('btOptional').open=false;
    photos.clear();
    conflicts.clear();
    rows = next;
    select(0);
  }
  $('btRemove').onclick = () => {
    isDemo=false;rows.splice(index,1);
    if (!rows.length) replace([]);
    else select(index);
  };
  $('btAdd').onclick = () => {
    if (rows.length >= 100) return;
    const {class_name, major} = rows[index] || blank();
    isDemo=false;rows.push({...blank(),class_name,major});
    select(rows.length-1,true);
  };
  $('btClear').onclick = () => {
    if (confirm('清空当前名单和照片？已下载的文件会保留。')) replace([]);
  };
  $('btForget').onclick = () => {
    photos.clear();
    conflicts.clear();
    status('已清除照片，保留名册。');
    redraw();
  };
  $('btTemplate').onclick = () => save(file.excel([]),'全班制卡模板.xlsx');
  $('btRoster').onclick = () => save(file.excel(rows),'班级名册.xlsx');
  $('btContacts').onclick = () => {
    const details = $('btContactDetails').checked;
    if(details && rows.some(r=>r.tel.trim() || r.email.trim()) && !confirm('通讯录会包含已填写的手机和邮箱。请确认获得大家同意，并妥善保管下载的文件。')) return;
    save(file.contacts(rows,details),'班级通讯录.vcf');
    status('已导出 '+rows.length+' 位同学的通讯录，可导入联系人应用。');
  };
  $('btOpen').onclick = ()=>$('btList').click();
  $('btList').onchange = async event => {
    const source = event.target.files[0];
    if (!source) return;
    event.target.value = '';
    try {
      const next = await file.roster(source);
      if (rows.length && (!isDemo || JSON.stringify(rows)!==JSON.stringify(sample) || photos.size) &&
          !confirm('用新名册替换现有资料和照片？请先保存需要保留的名册。')) return;
      replace(next);
      const bad = rows.findIndex(problem);
      if (bad!==-1) select(bad);
      status('已导入 '+rows.length+' 人。'+(bad===-1 ? '可选配照片或直接导出。' : '请先修正标记的资料。'),bad!==-1);
    } catch(error) { status(error.message,true); }
  };
  $('btPictures').onclick = ()=>$('btFiles').click();
  $('btFiles').onchange = event => {
    const files = [...event.target.files];
    if (!files.length) return;
    event.target.value = '';
    const ids = new Set(rows.map(key));
    const next = new Map(), duplicate = new Set();
    let skip = 0;
    for (const image of files) {
      const match = image.name.match(/^([a-z0-9]{6,16})\.(?:jpe?g|gif|png)$/i);
      const id = match?.[1].toUpperCase();
      if (!id || !ids.has(id)) { skip++; continue; }
      if (next.has(id)) duplicate.add(id);
      next.set(id,image);
    }
    if (!next.size) return status('未匹配。请按学号命名，如 20260101.jpg。',true);
    photos = next;
    conflicts = duplicate;
    redraw();
    status('新一组照片已替换原匹配。'+(skip ? skip+' 张不匹配，已忽略。' : '')+
      (duplicate.size ? '学号重名，请重新选择照片。' : ''),!!duplicate.size);
  };

  async function render(row, format, signal) {
    const form = new FormData();
    for (const k of ['name','student_no','class_name','major','motto']) form.append(k,row[k].trim());
    if (photos.has(key(row))) form.append('avatar', photos.get(key(row)), 'avatar');
    form.append('with_id', $('btWithId').checked ? '1':'0');
    form.append('theme', $('btTheme').value);
    form.append('design', $('btDesign').value);
    form.append('format', format);
    const response = await fetch('batch.php', {method:'POST', headers:{'X-KM-Batch':$('batchStudio').dataset.token}, body:form, signal});
    if (!response.ok) throw new Error(await response.text() || '本机服务暂不可用。');
    const data = new Uint8Array(await response.arrayBuffer());
    const split = Number(response.headers.get('X-KM-Front'));
    const [width,height] = (response.headers.get('X-KM-Size') || '').split('x').map(Number);
    if (!(split > 0 && split < data.length && width && height)) throw new Error('未收到完整的双面图片，请重试。');
    return {width, height, front:data.subarray(0,split),back:data.subarray(split)};
  }
  const card = $('btPreview');
  function flip(showBack) {
    card.classList.toggle('flipped',showBack);
    card.setAttribute('aria-pressed',String(showBack));
    for (const el of document.querySelectorAll('#batchStudio [data-side]')) {
      el.setAttribute('aria-pressed',String((el.dataset.side==='back')===showBack));
    }
  }
  for (const el of document.querySelectorAll('#batchStudio [data-side]')) el.onclick=()=>flip(el.dataset.side==='back');
  card.onclick = ()=>flip(!card.classList.contains('flipped'));
  card.onkeydown = e=> {
    if (['Enter',' '].includes(e.key)) { e.preventDefault(); card.click(); }
  };
  function queuePreview() {
    const current = ++previewId;
    clearTimeout(timer);
    pending?.abort();
    card.classList.remove('has-art');
    for (const img of card.querySelectorAll('img')) {
      if (img.hasAttribute('src')) URL.revokeObjectURL(img.src);
      img.removeAttribute('src');
    }
    const row = rows[index];
    const message = !row ? '导入名册或新增一人' : problem(row) ? '请先修正当前资料' : '';
    $('btEmpty').hidden = !message;
    $('btEmpty').textContent = message;
    if (message) return;
    timer = setTimeout(async () => {
      pending = new AbortController();
      try {
        const result = await render(row,'jpg',pending.signal);
        if (current!==previewId) return;
        for (const side of ['front','back']) {
          card.querySelector('.'+side+' img').src = URL.createObjectURL(new Blob([result[side]],{type:'image/jpeg'}));
        }
        card.classList.add('has-art');
      } catch (e) {
        if (current===previewId) {
          $('btEmpty').textContent = '预览失败';
          $('btEmpty').hidden = false;
          status(e.message,true);
        }
      }
    },200);
  }
  for (const id of ['btDesign','btTheme','btWithId']) $(id).onchange = queuePreview;

  async function produce(kind) {
    if (busy || !rows.length || rows.some(problem)) return;
    busy = true;
    job = new AbortController();
    const controls = [...document.querySelectorAll('#batchStudio button,#batchStudio input,#batchStudio select')]
      .filter(el=>!el.disabled && el.id!=='btCancel');
    controls.forEach(el=>el.disabled=true);
    document.querySelector('.bt-roster').inert = true;
    $('btProgress').max = rows.length;
    $('btProgress').value = 0;
    $('btWork').hidden = false;
    let pos = 0;
    try {
      const images = [];
      for (const row of rows) {
        status('正在绘制第 '+(pos+1)+' 人，共 '+rows.length+' 人。');
        const pair = await render(row,kind==='zip'?'png':'jpg',job.signal);
        images.push(pair);
        $('btProgress').value = ++pos;
      }
      if (kind==='zip') {
        const entries = [];
        images.forEach((pair,i)=>{
          const name = rows[i].name.trim().replace(/[\\/:*?"<>|\x00-\x1f]/g,'_');
          const id = $('btWithId').checked ? '-'+key(rows[i]) : '';
          const base = String(i+1).padStart(3,'0')+'-'+name+id;
          entries.push([base+'-正面.png',pair.front],[base+'-背面.png',pair.back]);
        });
        save(file.zip(entries),'全班名片.zip');
      } else save(file.pdf(images),'全班双面名片-A4.pdf');
      status('已生成 '+pos+' 人'+(kind==='zip' ? '，共 '+(pos*2)+' 张图片。' : '，共 '+(2*Math.ceil(pos/10))+' 页。'));
    } catch (e) {
      if (e.name==='AbortError') status('已停止，本次未导出。');
      else {
        if (pos<rows.length) select(pos);
        status((pos<rows.length?'第 '+(pos+1)+' 人 · ':'')+e.message,true);
      }
    } finally {
      controls.forEach(el=>el.disabled=false);
      $('btWork').hidden = true;
      document.querySelector('.bt-roster').inert = false;
      busy = false;
      job = null;
    }
  }
  $('btZip').onclick = ()=>produce('zip');
  $('btPdf').onclick = ()=>produce('pdf');
  $('btCancel').onclick = ()=>job?.abort();
  replace(rows,true);
})();

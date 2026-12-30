/* 工作台的临时编辑记录和双面样式对比。页面关闭后释放全部预览及图片引用。 */
(() => {
  'use strict';
  const el = id => document.getElementById(id);
  const form = el('makeForm');
  if (!form || !form.previewData) return;
  const input = key => form.elements.namedItem(key);
  const textKeys = ['name', 'student_no', 'class_name', 'major', 'motto'];
  const keys = [...textKeys, 'theme', 'design', 'music'];
  const undo = el('undoEdit'), redo = el('redoEdit');
  const notice = el('historyNotice');
  const previous = [], upcoming = [];
  const originalNote = notice.textContent;
  let current = capture(), last = null, applying = false, noteTimer;
  function capture() {
    const values = {};
    for (const k of keys) values[k] = input(k).value;
    return {values, portrait:form.portraitHistory?.read(), remove:el('removeSaved')?.checked};
  }
  function syncButtons() {
    undo.disabled = previous.length === 0;
    redo.disabled = upcoming.length === 0;
  }
  function record(e) {
    if (applying || e.isComposing) return;
    const name = e.target.name;
    if (e.target !== form && !keys.includes(name) && name !== 'remove_avatar') return;
    const next = capture();
    const changed = keys.filter(k => current.values[k] !== next.values[k]);
    const photo = current.portrait?.file !== next.portrait?.file || current.remove !== next.remove;
    if (!photo && !changed.length) return;
    const now = performance.now();
    const typing = textKeys.includes(name) && e.isTrusted && !photo && changed.length === 1;
    if (!typing || last?.name !== name || now - last.time > 850) {
      previous.push(current);
      if (previous.length > 40) previous.shift();
    }
    last = typing ? {name, time: now} : null;
    current = next;
    upcoming.length = 0;
    syncButtons();
    notice.textContent = originalNote;
  }
  function restore(direction) {
    const back = direction === 'undo';
    const from = back ? previous : upcoming;
    if (!from.length || el('loadingMask').classList.contains('on')) return;
    const next = from.pop();
    (back ? upcoming : previous).push(current);
    applying = true;
    try {
      for (const k of keys) input(k).value = next.values[k];
      if (el('removeSaved')) el('removeSaved').checked = next.remove;
      if (current.portrait?.file !== next.portrait?.file) form.portraitHistory?.restore(next.portrait);
      current = next;
      last = null;
      form.dispatchEvent(new Event('input'));
    } finally {
      applying = false;
    }
    const focus = document.activeElement;
    syncButtons();
    if ((focus === undo || focus === redo) && focus.disabled) (back ? redo : undo).focus({preventScroll:true});
    notice.textContent = back ? '已撤销上一步' : '已重做';
    clearTimeout(noteTimer);
    noteTimer = setTimeout(() => { notice.textContent = originalNote; }, 2500);
  }
  form.addEventListener('input', record);
  form.addEventListener('compositionend', record);
  form.addEventListener('photochange', record);
  form.addEventListener('focusout', () => { last = null; });
  undo.addEventListener('click', () => restore('undo'));
  redo.addEventListener('click', () => restore('redo'));
  document.addEventListener('keydown', e => {
    if ((!e.ctrlKey && !e.metaKey) || e.altKey || e.isComposing || e.defaultPrevented ||
        document.querySelector('dialog[open]') || e.target === el('captcha') ||
        (e.target.matches('input,textarea,[contenteditable]') && e.target.form !== form)) return;
    const key = e.key.toLowerCase();
    if (key !== 'z' && key !== 'y') return;
    e.preventDefault();
    restore(key === 'y' || e.shiftKey ? 'redo' : 'undo');
  });
  undo.parentElement.hidden = false;

  const modal = el('compareDialog');
  if (!modal.showModal) return;
  const choose = el('useDesign'), open = el('openCompare'), retry = el('retryCompare');
  const status = el('compareStatus');
  const options = [...modal.querySelectorAll('input[name="candidate"]')];
  const frontBack = [...modal.querySelectorAll('[data-side]')];
  const getLabel = radio => radio.nextElementSibling.querySelector('span').textContent.trim();
  const reference = window.CardPreview.bind([el('referenceCard').parentElement], turnBoth);
  const candidate = window.CardPreview.bind([el('candidateCard').parentElement], turnBoth);
  let referenceKey, referenceState, candidateState, side, version = 0, lastCandidate;
  function turnBoth(next) {
    side = next;
    reference.turn(side);
    candidate.turn(side);
    for (const btn of frontBack) btn.setAttribute('aria-pressed', String(side === btn.dataset.side));
  }
  function updateState() {
    const error = referenceState?.error || candidateState?.error;
    const waiting = !referenceState || !candidateState;
    const same = lastCandidate === referenceKey;
    choose.disabled = !!error || waiting || same;
    retry.hidden = !error;
    status.classList.toggle('failed', !!error);
    status.textContent = error || (waiting ? '正在绘制双面名片…' :
      same ? '请选择另一款样式' : el('colorName').textContent + '配色 · 预览不占制卡额度');
  }
  async function paint(view, key) {
    const generation = version;
    const fixed = view === reference;
    view.cancel(true);
    turnBoth(side);
    if (fixed) referenceState = null;
    else {
      candidateState = null;
      lastCandidate = key;
      el('candidateName').textContent = getLabel(options.find(o => o.value === key));
      choose.textContent = '采用' + el('candidateName').textContent;
    }
    updateState();
    const data = form.previewData();
    data.set('design', key);
    const result = {};
    try {
      if (!await view.draw(data)) return;
    } catch (error) {
      result.error = error.message;
    }
    if (generation !== version || !modal.open) return;
    if (fixed) referenceState = result;
    else candidateState = result;
    updateState();
  }
  open.addEventListener('click', () => {
    const selected = form.querySelector('[name="design"]:checked');
    referenceKey = selected.value;
    el('referenceName').textContent = getLabel(selected);
    const next = options.find(o => o.value === lastCandidate && lastCandidate !== referenceKey) ||
      options[(options.findIndex(o => o.value === referenceKey) + 1) % options.length];
    next.checked = true;
    referenceState = candidateState = null;
    turnBoth(el('liveCard').classList.contains('flipped') ? 'back' : 'front');
    modal.showModal();
    // 已完成的画板就是当前基准，复用其双面图，省去一次 GD 重绘。
    const displayed = el('liveCard');
    if (displayed.classList.contains('has-art') && !el('renderStatus').textContent) {
      for (const img of el('referenceCard').querySelectorAll('img')) {
        img.src = displayed.querySelector('img').src;
        img.draggable = false;
      }
      el('referenceCard').classList.add('has-art');
      referenceState = {};
    } else {
      paint(reference, referenceKey);
    }
    paint(candidate, next.value);
  });
  for (const btn of frontBack) btn.addEventListener('click', () => turnBoth(btn.dataset.side));
  for (const option of options) option.addEventListener('change', () => paint(candidate, option.value));
  retry.addEventListener('click', () => {
    if (referenceState?.error) paint(reference, referenceKey);
    if (candidateState?.error) paint(candidate, lastCandidate);
  });
  choose.addEventListener('click', () => {
    if (choose.disabled) return;
    const selected = [...form.querySelectorAll('[name="design"]')].find(o => o.value === lastCandidate);
    if (!selected || selected.disabled) return;
    selected.checked = true;
    selected.dispatchEvent(new Event('input', {bubbles:true}));
    selected.dispatchEvent(new Event('change', {bubbles:true}));
    el('artboard').querySelector('[data-side="' + side + '"]').click();
    modal.close();
  });
  modal.addEventListener('close', () => {
    version++;
    reference.cancel(true);
    candidate.cancel(true);
    open.focus({preventScroll:true});
  });
  open.hidden = false;

  // 只有从首页点击“用这个名字制卡”才接收一次试听。编辑中的作品不参与。
  function applyListenName() {
    if (location.hash !== '#fromHome=1' || input('revision') || location.search) return;
    history.replaceState(history.state, '', location.pathname);
    const key = 'km.home.score', box = el('homeTransfer');
    let item;
    try {
      const raw = sessionStorage.getItem(key);
      sessionStorage.removeItem(key);
      item = JSON.parse(raw);
    } catch { return; }
    if (!item || typeof item.name !== 'string' || item.name.length > 12 ||
        !item.name.trim() || !Number.isFinite(item.at) || Math.abs(Date.now()-item.at)>90000) return;
    function useScore() {
      input('name').value = item.name;
      input('music').value = 'auto.piano.96';
      input('design').value = 'sound';
      form.dispatchEvent(new Event('input'));
      input('name').focus({preventScroll:true});
    }
    if (el('draftFeedback').hidden) {useScore();return;}
    el('transferName').textContent = item.name;
    box.addEventListener('close',() => {
      if (box.returnValue === 'use') useScore();
      else input('name').focus({preventScroll:true});
    },{once:true});
    box.showModal();
  }
  applyListenName();
})();

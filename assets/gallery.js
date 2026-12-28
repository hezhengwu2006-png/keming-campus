(() => {
  'use strict';
  const find = id => document.getElementById(id);
  const gallery = find('cardGallery');
  const works = Array.from(gallery.querySelectorAll('article'));
  const filters = document.querySelector('.gallery-filters');
  const chips = Array.from(filters.querySelectorAll('[data-tone]'));
  const tabs = Array.from(document.querySelectorAll('[data-view]'));
  const design = find('styleFilter');
  const url = new URL(window.location.href);
  const initialDesign = url.searchParams.get('design');
  if (Array.from(design.options).some(option => option.value === initialDesign)) design.value = initialDesign;
  let view = tabs.find(tab => tab.ariaPressed === 'true' || tab.getAttribute('aria-pressed') === 'true').dataset.view;
  let color = filters.querySelector('.on').dataset.tone;
  let visible = [];
  const faces = find('galleryFaces');
  const sideButtons = [...faces.querySelectorAll('button')];
  let showBack = url.searchParams.get('face') === 'back';
  const counter = find('galleryCount');
  faces.hidden = false;

  function setCover(link) {
    const thumb = link.querySelector('img');
    const toBack = showBack && !!link.dataset.cardBack;
    const side = toBack ? '背面' : '正面';
    const source = toBack ? link.dataset.cardBack : link.dataset.cardFront;
    link.setAttribute('href', source);
    const downloadLink = link.closest('article').querySelector('a[download]');
    downloadLink.href = source;
    downloadLink.title = '下载' + side;
    downloadLink.setAttribute('aria-label', downloadLink.title);
    link.querySelector('.front-only').hidden = !showBack || toBack;
    link.setAttribute('aria-label','预览' + link.dataset.cardLabel + side);
    thumb.alt = link.dataset.cardLabel + '名片' + side;
    if (thumb.getAttribute('src') !== source) {
      thumb.src = source;
      if (!matchMedia('(prefers-reduced-motion: reduce)').matches) {
        thumb.animate?.([{opacity:.35,transform:'translateY(3px)'},{opacity:1,transform:'none'}],{duration:200});
      }
    }
  }
  for (const link of gallery.querySelectorAll('a.pic')) {
    // 记住原始正面，右键或在新标签打开时也应指向当前选择的一面。
    link.dataset.cardFront = link.getAttribute('href');
    link.querySelector('img').addEventListener('error', () => {
      if (showBack && link.dataset.cardBack) {
        link.dataset.cardBack = '';
        setCover(link);
      }
    });
  }
  for (const btn of sideButtons) btn.addEventListener('click', () => {
    showBack = btn.dataset.face === 'back';
    apply();
  });
  const message = find('galleryMessage');
  const key = gallery.dataset.favKey;
  let saved = new Set();
  function ephemeral() {
    message.hidden = false;
    message.textContent = '此浏览器禁用了本机存储，收藏仅在当前页面有效。';
  }
  try {
    const values = JSON.parse(localStorage.getItem(key) || '[]');
    if (Array.isArray(values)) saved = new Set(values);
  } catch (error) { ephemeral(); }

  function apply() {
    visible = [];
    for (const work of works) {
      const item = work.dataset;
      const favorite = saved.has(item.key);
      const button = work.querySelector('.save-work');
      button.setAttribute('aria-pressed', String(favorite));
      button.title = favorite ? '取消收藏' : '收藏到本机';
      button.setAttribute('aria-label', button.title);
      work.hidden = !(view === 'all' || view === item.kind || (view === 'saved' && favorite)) ||
        (design.value !== 'all' && design.value !== item.style) || (color !== 'all' && color !== item.color);
      if (!work.hidden) visible.push(work.querySelector('a.pic'));
    }
    for (const link of visible) setCover(link);
    for (const btn of sideButtons) btn.setAttribute('aria-pressed', String((btn.dataset.face === 'back') === showBack));
    const publicCount = visible.filter(link => link.closest('article').dataset.kind === 'works').length;
    const sampleCount = visible.length - publicCount;
    counter.textContent = visible.length ? [
      publicCount && publicCount + ' 件公开作品',
      sampleCount && sampleCount + ' 张样片'
    ].filter(Boolean).join(' · ') : '没有符合条件的名片';
    for (const tab of tabs) tab.setAttribute('aria-pressed', String(view === tab.dataset.view));
    for (const chip of chips) {
      const selected = chip.dataset.tone === color;
      chip.classList.toggle('on', selected);
      if (selected) chip.setAttribute('aria-current','page');
      else chip.removeAttribute('aria-current');
    }
    find('galleryEmpty').hidden = !!visible.length;
    find('galleryEmptyText').textContent = view === 'saved' && saved.size === 0
      ? '点击作品下方的星标，就能在这台设备上收藏名片。' : '没有符合当前条件的作品。';
    find('startShow').disabled = visible.length === 0;
    const options = new URLSearchParams();
    if (color !== 'all') options.set('theme',color);
    if (design.value !== 'all') options.set('design',design.value);
    find('galleryCreate').href = 'index.php' + (options.toString() ? '?' + options : '');
    if (view !== 'all') options.set('view',view);
    if (showBack) options.set('face','back');
    const path = 'gallery.php' + (options.toString() ? '?' + options : '');
    if (location.pathname.endsWith('gallery.php')) history.replaceState(null,'',path);
    for (const chip of chips) {
      const target = new URL(path,location.href);
      if (chip.dataset.tone === 'all') target.searchParams.delete('theme');
      else target.searchParams.set('theme',chip.dataset.tone);
      chip.href = target.href;
    }
  }
  function panFilters() {
    const chip = filters.querySelector('.on');
    if (filters.scrollWidth > filters.clientWidth) {
      const rel = chip.getBoundingClientRect().left - filters.getBoundingClientRect().left;
      filters.scrollLeft += rel - (filters.clientWidth - chip.offsetWidth) / 2;
    }
  }
  for (const tab of tabs) tab.addEventListener('click', () => { view = tab.dataset.view; apply(); });
  for (const chip of chips) chip.addEventListener('click', event => {
    if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    color = chip.dataset.tone;
    apply();
    panFilters();
  });
  design.addEventListener('change', apply);
  find('resetGallery').addEventListener('click', () => {
    view = color = design.value = 'all';
    apply();
    panFilters();
    tabs[0].focus();
  });
  for (const work of works) work.querySelector('.save-work').addEventListener('click', () => {
    const id = work.dataset.key;
    if (saved.has(id)) saved.delete(id);
    else saved.add(id);
    try { localStorage.setItem(key,JSON.stringify(Array.from(saved))); } catch(error) { ephemeral(); }
    apply();
    if (view === 'saved' && work.hidden) {
      const next = visible.find(link => work.compareDocumentPosition(link) & Node.DOCUMENT_POSITION_FOLLOWING) || visible.at(-1);
      (next?.closest('article').querySelector('.save-work') || find('resetGallery')).focus();
    }
  });
  apply();
  panFilters();

  const dialog = find('galleryPreview');
  if (!dialog.showModal) { find('startShow').hidden = true; return; }
  const card = find('galleryPreviewCard');
  const front = card.querySelector('.front');
  const back = card.querySelector('.back');
  const img = front.querySelector('img');
  const reverse = back.querySelector('img');
  const frontButton = find('galleryShowFront');
  const backButton = find('galleryShowBack');
  const download = find('downloadWork');
  const toggle = find('toggleShow');
  let index = 0;
  const listen=find('listenWork'),notes=window.KMNotes;
  const light=document.createElement('div');
  light.className='km-lights';light.setAttribute('aria-hidden','true');front.appendChild(light);
  function resetMusic(){
    notes.shine(light,-1);listen.textContent='听旋律';listen.setAttribute('aria-pressed','false');
  }
  function endMusic(){notes.stop();resetMusic()}
  listen.addEventListener('click',async()=>{
    if(listen.getAttribute('aria-pressed')==='true'){endMusic();return}
    const target=visible[index];
    if(!target.dataset.tune)return;
    play(false);turn(false);listen.textContent='停止';listen.setAttribute('aria-pressed','true');
    try{await notes.play(notes.song([target.dataset.tune]),s=>notes.shine(light,s.k),resetMusic)}
    catch(e){resetMusic();listen.textContent='重试'}
  });
  let running = false;
  let timeout;
  let hasBack = false;
  let flipped = false;
  let opener = null;
  let swipe = null;
  let lastSwipe = 0;

  function schedule() {
    clearTimeout(timeout);
    if (running && !document.hidden && dialog.open) {
      timeout = setTimeout(() => {
        if (flipped === showBack && hasBack) turn(!showBack);
        else select(index + 1);
      }, 3200);
    }
  }
  function play(value) {
    if(value)endMusic();
    running = value;
    toggle.textContent = running ? '暂停' : '放映';
    toggle.setAttribute('aria-pressed',String(running));
    schedule();
  }
  function turn(showBack) {
    flipped = showBack && hasBack;
    card.classList.toggle('flipped', flipped);
    card.setAttribute('aria-pressed', String(flipped));
    frontButton.setAttribute('aria-pressed', String(!flipped));
    backButton.setAttribute('aria-pressed', String(flipped));
    front.setAttribute('aria-hidden', String(flipped));
    back.setAttribute('aria-hidden', String(!flipped));
    download.href = flipped ? reverse.src : img.src;
    download.lastChild.textContent = flipped ? '下载背面' : '下载正面';
    schedule();
  }
  function toggleBack(available) {
    hasBack = available;
    backButton.disabled = !available;
    find('galleryBackUnavailable').hidden = available;
    card.classList.toggle('is-static', !available);
    if (!hasBack) turn(false);
  }
  function select(number) {
    if (!visible.length) return;
    index = (number + visible.length) % visible.length;
    const active = visible[index];
    endMusic();
    listen.hidden=!active.dataset.tune;
    light.hidden=active.dataset.style!=='sound';
    if(!light.hidden)notes.lights(light,notes.read(active.dataset.tune).notes);
    card.classList.add('changing');
    find('galleryPreviewTitle').textContent = active.dataset.cardLabel;
    find('galleryPreviewLabel').textContent = active.dataset.cardInfo;
    find('showIndex').textContent = (index + 1) + ' / ' + visible.length;
    find('applyWork').href = active.dataset.apply;
    img.src = active.dataset.cardFront;
    if (active.dataset.cardBack) reverse.src = active.dataset.cardBack;
    else reverse.removeAttribute('src');
    toggleBack(!!active.dataset.cardBack);
    turn(showBack);
    find('prevWork').disabled = find('nextWork').disabled = visible.length === 1;
    void card.offsetWidth;
    card.classList.remove('changing');
  }
  function openFrom(link, auto = false) {
    opener = auto ? find('startShow') : link;
    select(visible.indexOf(link));
    dialog.showModal();
    play(auto);
  }
  for (const work of works) work.querySelector('.pic').addEventListener('click', event => {
    if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    openFrom(event.currentTarget);
  });
  find('startShow').addEventListener('click', () => { if(visible.length) openFrom(visible[0],true); });
  find('nextWork').addEventListener('click', () => { play(false); select(index + 1); });
  find('prevWork').addEventListener('click', () => { play(false); select(index - 1); });
  frontButton.addEventListener('click', () => { play(false); turn(false); });
  backButton.addEventListener('click', () => { play(false); turn(true); });
  toggle.addEventListener('click', () => play(!running));
  reverse.addEventListener('error', () => {
    if (!dialog.open || !reverse.getAttribute('src')) return;
    const active = visible[index];
    if (active && active.dataset.cardBack === reverse.getAttribute('src')) {
      active.dataset.cardBack = '';
      setCover(active);
      toggleBack(false);
    }
  });
  img.addEventListener('error', () => {
    if (!dialog.open || !img.getAttribute('src')) return;
    play(false);
    dialog.close();
    message.hidden = false;
    message.textContent = '这件作品已撤下或暂时无法打开，请刷新画廊。';
  });
  card.addEventListener('click', () => {
    if(Date.now()-lastSwipe>380) { play(false);turn(!flipped); }
  });
  card.addEventListener('pointerdown', e => { if (e.isPrimary) swipe = [e.clientX,e.clientY]; });
  card.addEventListener('pointercancel', () => { swipe = null; });
  card.addEventListener('pointerup', e => {
    if (!swipe) return;
    const dx = e.clientX - swipe[0];
    if (Math.abs(dx) > 46 && Math.abs(e.clientY-swipe[1]) < 45) {
      lastSwipe = Date.now();
      play(false);
      select(index + (dx < 0 ? 1 : -1));
    }
    swipe = null;
  });
  find('closeGalleryPreview').addEventListener('click', () => dialog.close());
  dialog.addEventListener('click', event => { if(event.target === dialog) dialog.close(); });
  dialog.addEventListener('keydown', event => {
    if (['ArrowLeft','ArrowRight'].includes(event.key)) {
      event.preventDefault();
      play(false);
      select(index + (event.key === 'ArrowRight' ? 1 : -1));
    } else if (event.key === ' ' || (event.key === 'Enter' && event.target === card)) {
      if (event.target.closest('button,a')) return;
      event.preventDefault();
      play(false);
      turn(!flipped);
    }
  });
  document.addEventListener('visibilitychange',schedule);
  dialog.addEventListener('close', () => {
    play(false);
    endMusic();
    img.removeAttribute('src');
    reverse.removeAttribute('src');
    opener?.focus({preventScroll:true});
  });
})();

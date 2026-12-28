(() => {
  'use strict';
  const find = id => document.getElementById(id);
  const form = find('makeForm');
  const board = find('artboard');
  const dialog = find('previewDialog');
  const live = window.CardPreview.bind([board, dialog]);
  const warning = find('previewWarning');
  const status = find('renderStatus');
  const fields = ['name', 'student_no', 'class_name', 'major', 'motto'];
  const elements = form.elements;
  const field = name => elements.namedItem(name);
  const captions = [
    '把热爱写进每一个明天。',
    '云向远山去，我向新程来。',
    '小小的灵感，也能点亮整片星空。',
    '穿过人海，相遇就是好风景。',
    '心里有光，脚下有路。',
    '山有回音，路有远方。'
  ];
  let quote = 0;
  let timer;
  let busy = false;
  const pendingDialogText = dialog.querySelector('.preview-error');
  const initiallyDisabled = find('submitBtn').disabled;

  function refreshLabels() {
    find('mottoCount').textContent = Array.from(field('motto').value).length + ' / 28';
    const swatch = form.querySelector('input[name="theme"]:checked');
    find('colorName').textContent = swatch.dataset.name;
    board.dataset.design = field('design').value;
  }

  // 两种预览都使用制作页的同一份字段，验证码和草稿令牌只在生成时提交。
  function previewData() {
    const data = new FormData(form);
    data.delete('captcha');
    data.delete('draft_token');
    return data;
  }
  form.previewData = previewData;
  async function render() {
    clearTimeout(timer);
    pendingDialogText.hidden = true;
    warning.hidden = true;
    const empty = fields.every(name => !field(name).value.trim());
    const data = previewData();
    board.setAttribute('aria-busy', 'true');
    status.textContent = '绘制中…';
    try {
      if (!await live.draw(data)) return;
      find('sampleLabel').textContent = empty ? '示例数据' : (form.querySelector('input[name="design"]:checked')
        .nextElementSibling.querySelector('span').textContent.trim() + ' · ' + find('colorName').textContent);
      status.textContent = '';
      board.setAttribute('aria-busy', 'false');
      find('expandDesign').disabled = false;
    } catch (error) {
      board.setAttribute('aria-busy', 'false');
      status.textContent = '更新失败';
      warning.querySelector('span').textContent = error.message;
      warning.hidden = false;
      pendingDialogText.textContent = error.message;
      pendingDialogText.hidden = false;
      find('expandDesign').disabled = true;
    }
  }
  function queue(delay) {
    live.cancel();
    clearTimeout(timer);
    refreshLabels();
    status.textContent = '绘制中…';
    timer = setTimeout(render, delay);
  }
  form.addEventListener('input', event => {
    if (event.isComposing || ['captcha', 'avatar', 'draft_token'].includes(event.target.name)) return;
    queue(fields.includes(event.target.name) ? 320 : 50);
  });
  form.addEventListener('compositionend', event => {
    if (fields.includes(event.target.name)) queue(200);
  });
  form.addEventListener('photochange', () => queue(0));
  function fill(source) {
    const data = JSON.parse(source);
    for (const key of fields) field(key).value = data[key] || '';
    form.dispatchEvent(new Event('input'));
    live.turn('front');
  }
  find('fillSample').addEventListener('click', () => fill(form.dataset.sample));
  find('fillProfile')?.addEventListener('click', () => fill(form.dataset.profile));
  find('inspire').addEventListener('click', () => {
    if (field('motto').value === captions[quote]) quote = (quote + 1) % captions.length;
    field('motto').value = captions[quote];
    quote = (quote + 1) % captions.length;
    field('motto').dispatchEvent(new Event('input', {bubbles: true}));
    live.turn('front');
  });
  find('retryPreview').addEventListener('click', render);
  find('permissionButton').addEventListener('click', () => find('permissionDialog').showModal());
  function enlarge() {
    if (!warning.hidden) { board.scrollIntoView({block:'center'}); return; }
    dialog.showModal();
  }
  find('expandDesign').addEventListener('click', enlarge);
  find('quickPreview').addEventListener('click', enlarge);
  const quick = find('quickPreview');
  const nav = document.querySelector('.site-header nav');
  const phone = matchMedia('(max-width:600px)');
  let scrolled = false;
  function placeShortcut() {
    if (phone.matches && nav) {
      if (!nav.contains(quick)) nav.firstElementChild.after(quick);
      quick.hidden = false;
    } else {
      if (nav?.contains(quick)) document.body.appendChild(quick);
      quick.hidden = !scrolled;
    }
  }
  placeShortcut();
  phone.addEventListener('change', placeShortcut);
  // 移动端切换输入框或唤起软键盘时，为底栏和屏幕键盘都留出空间。
  let focusFrame;
  function revealField() {
    if (!phone.matches) return;
    cancelAnimationFrame(focusFrame);
    focusFrame = requestAnimationFrame(() => {
      const active = document.activeElement;
      if (!form.contains(active) || !active.matches('input[type=text], textarea')) return;
      const view = window.visualViewport;
      const top = (view?.offsetTop || 0) + 16;
      const bottom = Math.min(nav?.getBoundingClientRect().top ?? innerHeight,
        (view?.offsetTop || 0) + (view?.height || innerHeight)) - 16;
      const rect = active.getBoundingClientRect();
      if (bottom - top < rect.height || (rect.top >= top && rect.bottom <= bottom)) return;
      window.scrollBy(0, rect.top + rect.height / 2 - (top + bottom) / 2);
    });
  }
  form.addEventListener('focusin', revealField);
  window.visualViewport?.addEventListener('resize', revealField);
  if ('IntersectionObserver' in window) {
    new IntersectionObserver(entries => {
      scrolled = entries[0].boundingClientRect.bottom <= 0;
      placeShortcut();
    }).observe(board);
  }

  // 只在真实色块内定位提示，右侧留白和行间距均不触发。
  for (const label of form.querySelectorAll('.theme-opt')) {
    function position() {
      const tip = label.querySelector('.theme-tooltip');
      const box = label.getBoundingClientRect();
      tip.style.display = 'flex';
      const width = tip.offsetWidth;
      tip.style.removeProperty('display');
      const center = box.left + box.width / 2;
      const clamp = Math.max(10 + width / 2, Math.min(innerWidth - width / 2 - 10, center));
      label.style.setProperty('--tip-shift', (clamp - center) + 'px');
    }
    label.addEventListener('pointerenter', position);
    label.addEventListener('focusin', position);
    if (label.classList.contains('locked')) label.addEventListener('click', () => label.focus({preventScroll: true}));
  }
  function refreshCode() {
    field('captcha').value = '';
    find('captchaImage').src = 'captcha.php?t=' + Date.now();
  }
  find('captchaRefresh').addEventListener('click', () => { refreshCode(); field('captcha').focus(); });
  form.addEventListener('submit', async event => {
    if (busy || initiallyDisabled) { event.preventDefault(); return; }
    if (!window.fetch || !window.FormData) return;
    event.preventDefault();
    busy = true;
    const problem = find('saveProblem');
    problem.hidden = true;
    live.cancel();
    clearTimeout(timer);
    find('submitBtn').disabled = true;
    find('loadingMask').classList.add('on');
    let focus = null;
    try {
      const response = await fetch(form.action, {
        method:'POST', body:new FormData(form), headers:{'X-Keming-Studio':'1'}, credentials:'same-origin'
      });
      if (!response.headers.get('Content-Type')?.includes('application/json')) throw new Error();
      const result = await response.json();
      if (response.ok && result.ok) {
        location.assign(result.url);
        return;
      }
      problem.textContent = result.message || '未能生成名片，请重试。';
      if (result.field) focus = field(result.field);
    } catch (error) {
      problem.textContent = '未能确认保存结果，请先检查网络和已保存的名片。';
    }
    busy = false;
    find('loadingMask').classList.remove('on');
    find('submitBtn').disabled = initiallyDisabled;
    problem.hidden = false;
    refreshCode();
    if (focus) focus.focus();
    else problem.scrollIntoView({block:'center'});
    queue(0);
  });
  window.addEventListener('pageshow', event => {
    if (event.persisted || busy) {
      busy = false;
      find('loadingMask').classList.remove('on');
      find('submitBtn').disabled = initiallyDisabled;
      refreshCode();
      queue(0);
    }
  });
  refreshLabels();
  render();
})();

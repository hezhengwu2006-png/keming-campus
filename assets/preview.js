/* 单次请求带回同一张名片的两面。多次输入时只展示最新的一帧。 */
(() => {
  'use strict';
  function bind(surfaces, onSwitch) {
    const cards = surfaces.map(node => node.querySelector('.preview-pair'));
    const buttons = surfaces.flatMap(node => Array.from(node.querySelectorAll('[data-side]')));
    const images = cards.flatMap(card => Array.from(card.querySelectorAll('img')));
    let shown = 'front';
    let currentUrl = '';
    let sequence = 0;
    let active = null;

    function turn(side) {
      shown = side;
      const back = shown === 'back';
      for (const card of cards) {
        card.classList.toggle('flipped', back);
        card.setAttribute('aria-pressed', String(back));
        card.querySelector('.front').setAttribute('aria-hidden', String(back));
        card.querySelector('.back').setAttribute('aria-hidden', String(!back));
      }
      for (const button of buttons) button.setAttribute('aria-pressed', String(shown === button.dataset.side));
    }
    function select(side) {
      turn(side);
      if (onSwitch) onSwitch(side);
    }
    function flip() { select(shown === 'front' ? 'back' : 'front'); }
    for (const card of cards) {
      let pointer = null;
      let lastSwipe = 0;
      card.addEventListener('pointerdown', event => {
        if (event.isPrimary) pointer = [event.clientX, event.clientY];
      });
      card.addEventListener('pointerup', event => {
        if (pointer && Math.abs(event.clientX - pointer[0]) > 45 &&
            Math.abs(event.clientY - pointer[1]) < 52) {
          flip();
          lastSwipe = Date.now();
        }
        pointer = null;
      });
      card.addEventListener('pointercancel', () => { pointer = null; });
      card.addEventListener('click', () => { if (Date.now() - lastSwipe > 350) flip(); });
      card.addEventListener('keydown', event => {
        if ([' ', 'Enter', 'ArrowLeft', 'ArrowRight'].includes(event.key)) {
          event.preventDefault();
          flip();
        }
      });
    }
    for (const button of buttons) button.addEventListener('click', () => select(button.dataset.side));

    function cancel(clear = false) {
      ++sequence;
      if (active) active.abort();
      active = null;
      if (clear) {
        if (currentUrl) URL.revokeObjectURL(currentUrl);
        currentUrl = '';
        for (const img of images) img.removeAttribute('src');
        for (const card of cards) card.classList.remove('has-art');
        turn('front');
      }
    }
    async function draw(data) {
      cancel();
      const request = ++sequence;
      const controller = new AbortController();
      active = controller;
      let url;
      let timedOut = false;
      const timer = window.setTimeout(() => { timedOut = true; controller.abort(); }, 16000);
      try {
        const response = await fetch('preview.php', {
          method: 'POST', body: data, signal: controller.signal, cache: 'no-store', credentials: 'same-origin'
        });
        const type = response.headers.get('Content-Type') || '';
        if (!response.ok || !type.startsWith('image/')) {
          const msg = type.startsWith('text/plain') ? (await response.text()).trim().slice(0, 100) : '';
          throw new Error(msg || '暂时无法预览，请稍后重试。');
        }
        const blob = await response.blob();
        if (request !== sequence) return false;
        url = URL.createObjectURL(blob);
        const rendered = new Image();
        rendered.src = url;
        await rendered.decode();
        if (request !== sequence) return false;
        const previous = currentUrl;
        for (const img of images) { img.src = url; img.draggable = false; }
        for (const card of cards) card.classList.add('has-art');
        currentUrl = url;
        url = null;
        if (previous) URL.revokeObjectURL(previous);
        return true;
      } catch (error) {
        if (request !== sequence) return false;
        if (timedOut || error instanceof TypeError) throw new Error('连接超时，请检查网络后重试。');
        if (error instanceof DOMException) throw new Error('无法显示预览图，请重试。');
        throw error;
      } finally {
        clearTimeout(timer);
        if (url) URL.revokeObjectURL(url);
        if (request === sequence) active = null;
      }
    }
    return {draw, turn, cancel};
  }

  for (const dialog of document.querySelectorAll('dialog')) {
    for (const button of dialog.querySelectorAll('[data-close]')) {
      button.addEventListener('click', () => dialog.close());
    }
    dialog.addEventListener('click', event => {
      if (event.target !== dialog) return;
      const box = dialog.getBoundingClientRect();
      if (event.clientX < box.left || event.clientX > box.right ||
          event.clientY < box.top || event.clientY > box.bottom) dialog.close();
    });
  }
  window.CardPreview = {bind};
})();

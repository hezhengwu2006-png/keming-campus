(() => {
  const form = document.getElementById('printSettings');
  const data = Array.from(form.querySelectorAll('[data-front]')).map(input => input.dataset);
  const front = document.getElementById('paperFront');
  const back = document.getElementById('paperBack');
  const button = document.getElementById('printSheet');
  const status = document.getElementById('printState');
  const toggle = document.querySelector('.paper-nav .side-toggle');
  const choices = toggle.querySelectorAll('button');
  let renderNumber = 0;
  function switchSide(side) {
    front.classList.toggle('offscreen', side === 'back');
    back.classList.toggle('offscreen', side === 'front');
    for (const choice of choices) choice.setAttribute('aria-pressed', String(choice.dataset.side === side));
  }
  function cutlines(total) {
    const ns = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(ns, 'svg');
    svg.setAttribute('viewBox','0 0 210 297');
    svg.setAttribute('aria-hidden','true');
    const path = document.createElementNS(ns, 'path');
    let d = '';
    const rows = Math.ceil(total / 2);
    for(const x of [15,105,195]) d += 'M'+x+' 8v4.5M'+x+' '+(14.5+54*rows)+'v4.5';
    for(let row=0; row<=rows; row++) {
      const y = 13.5 + row * 54;
      d += 'M9.5 '+y+'h4.5M196 '+y+'h4.5';
    }
    path.setAttribute('d', d);
    path.setAttribute('fill', 'none');
    path.setAttribute('stroke', '#676767');
    path.setAttribute('stroke-width', '.14');
    svg.appendChild(path);
    return svg;
  }
  async function layout() {
    const current = ++renderNumber;
    const total = Number(form.elements.sets.value) * data.length;
    const dual = form.elements.sides.value !== 'front';
    const jobs = [];
    button.disabled = true;
    status.textContent = '正在排版…';
    back.hidden = !dual;
    toggle.hidden = !dual;
    document.getElementById('duplexNote').hidden = !dual;
    if (!dual) switchSide('front');
    for (const page of [front, back]) {
      page.replaceChildren();
      if (page.hidden) continue;
      const grid = document.createElement('div');
      grid.className = 'sheet-grid';
      for (let i = 0; i < total; i++) {
        const card = data[i % data.length];
        const image = new Image();
        image.alt = '名片 ' + (i + 1) + (page === front ? ' 正面' : ' 背面');
        image.src = page === front ? card.front : card.back;
        image.style.gridColumn = String(page === front ? i % 2 + 1 : 2 - i % 2);
        image.style.gridRow = String(Math.floor(i / 2) + 1);
        grid.appendChild(image);
        jobs.push(image.decode());
      }
      page.appendChild(grid);
      if (form.elements.marks.checked) page.appendChild(cutlines(total));
    }
    try {
      await Promise.all(jobs);
      if (renderNumber !== current) return;
      button.disabled = false;
      status.textContent = data.length + ' 款 · 共 ' + total + ' 张 · ' + (dual ? 2 : 1) + ' 页';
    } catch (error) {
      if (renderNumber === current) status.textContent = '部分图片无法读取，请刷新重试。';
    }
  }
  for (const choice of choices) choice.addEventListener('click', () => switchSide(choice.dataset.side));
  form.addEventListener('change', layout);
  button.addEventListener('click', () => window.print());
  layout();
})();

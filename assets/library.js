(() => {
  const form = document.getElementById('printSelection');
  const search = document.getElementById('librarySearch');
  const status = document.getElementById('libraryState');
  const trigger = document.getElementById('printSelected');
  const cancel = document.getElementById('clearSelection');
  const cards = Array.from(form.querySelectorAll('[data-search]'));
  const boxes = cards.map(card => card.querySelector('input[type=checkbox]'));
  function filter() {
    const key = search.value.toLowerCase().trim();
    const count = boxes.filter(input => input.checked).length;
    let hidden = 0;
    for (const card of cards) {
      card.hidden = !card.dataset.search.toLowerCase().includes(key);
      const field = card.querySelector('input');
      if (card.hidden && field.checked) hidden++;
      field.disabled = count >= 10 && !field.checked;
      card.classList.toggle('selected', field.checked);
    }
    cancel.hidden = count === 0;
    trigger.disabled = count < 1 || count > 10;
    trigger.querySelector('span').textContent = count ? '排版打印 · ' + count + '/10' : '批量打印';
    status.textContent = hidden ? '已选择的名片中有 ' + hidden + ' 张不在当前搜索结果内。' : '';
    if (count >= 10) status.textContent += '一张 A4 纸最多容纳 10 张名片。';
    document.getElementById('noMatch').hidden = cards.some(card => !card.hidden);
  }
  form.addEventListener('change', filter);
  search.addEventListener('input', filter);
  search.addEventListener('keydown', event => { if (event.key === 'Enter') event.preventDefault(); });
  cancel.addEventListener('click', () => { for (const box of boxes) box.checked = false; filter(); });
  window.addEventListener('pageshow', filter);
  filter();
})();

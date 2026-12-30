/* 首页只操作内置样片及临时试听，所有入口由 home.php 根据运行环境生成。 */
(() => {
  'use strict';
  const $ = id => document.getElementById(id);
  const all = (selector, root = document) => Array.from(root.querySelectorAll(selector));
  const reduced = matchMedia('(prefers-reduced-motion: reduce)');
  const mobileNav = matchMedia('(max-width: 960px)');
  const compactEnd = matchMedia('(max-width: 700px)');
  const mast = $('mast'), nav = $('mainNav'), toggle = $('navToggle');
  const show = $('homeShow'), search = $('searchBox'), listen = $('listen');
  const slides = all('.slide',show), dots = all('.show-dot',show), cycle = $('cycle');
  const links = all('a[href^="#"]', nav);
  let queued = false;
  function updateScroll() {
    mast.classList.toggle('raised', window.scrollY > 18);
    $('goUp').classList.toggle('visible', window.scrollY > show.offsetHeight * .5);
    const line = mast.offsetHeight + Math.min(135,innerHeight*.22);
    const active = links.filter(a => $(a.hash.slice(1)).getBoundingClientRect().top <= line).pop() || links[0];
    links.forEach(a => {
      if (a === active) a.setAttribute('aria-current','location');
      else a.removeAttribute('aria-current');
    });
    queued = false;
  }
  function onScroll() {
    if (!queued) {queued = true; requestAnimationFrame(updateScroll);}
  }
  window.addEventListener('scroll',onScroll,{passive:true});
  window.addEventListener('resize',onScroll);
  window.addEventListener('pageshow',onScroll);
  updateScroll();

  // 主题轮播只在可见时计时，阅读、键盘操作和试听时保持画面不动。
  let index = 0, timer, visible = true, reading = false, paused = reduced.matches;
  function schedule() {
    clearTimeout(timer);
    cycle.classList.toggle('paused', paused);
    cycle.setAttribute('aria-label', paused ? '播放轮播' : '暂停轮播');
    if (paused || !visible || reading || document.hidden || search.open || listen.open ||
        mast.classList.contains('expanded') || show.querySelector('.copy:focus-within')) return;
    timer = setTimeout(() => change(index + 1), 7700);
  }
  function change(next,manual = false) {
    if (next !== index) reading = false;
    index = (next + slides.length) % slides.length;
    if (manual) paused = true;
    slides.forEach((slide, i) => {
      slide.classList.toggle('is-active',i === index);
      slide.toggleAttribute('inert', i !== index);
      slide.setAttribute('aria-hidden',String(i !== index));
      dots[i].setAttribute('aria-pressed',String(i === index));
    });
    schedule();
  }
  dots.forEach((dot,i) => dot.addEventListener('click',() => change(i,true)));
  show.querySelector('.prev').addEventListener('click',() => change(index-1,true));
  show.querySelector('.next').addEventListener('click',() => change(index+1,true));
  cycle.addEventListener('click',() => {paused = !paused; schedule();});
  show.addEventListener('keydown',e => {
    if (!['ArrowLeft','ArrowRight'].includes(e.key)) return;
    e.preventDefault();
    change(index + (e.key === 'ArrowLeft' ? -1 : 1),true);
    dots[index].focus({preventScroll:true});
  });
  let start;
  show.addEventListener('touchstart',e => {
    start = e.touches.length === 1 ? e.touches[0] : null;
    clearTimeout(timer);
  },{passive:true});
  // 横滑由轮播接管，避免触屏把下一次点击当作停止惯性滚动。竖向滚动与双指缩放仍交给浏览器。
  show.addEventListener('touchmove',e => {
    if (!start || e.touches.length !== 1 || !e.cancelable) return;
    const dx = Math.abs(e.touches[0].clientX-start.clientX);
    const dy = Math.abs(e.touches[0].clientY-start.clientY);
    if (dx > 10 && dx > dy*1.5) e.preventDefault();
  },{passive:false});
  show.addEventListener('touchend',e => {
    if (start && !e.touches.length) {
      const dx = e.changedTouches[0].clientX-start.clientX;
      const dy = e.changedTouches[0].clientY-start.clientY;
      if (Math.abs(dx) > 48 && Math.abs(dx)>Math.abs(dy)*1.5) change(index+(dx>0?-1:1),true);
    }
    start = null;
    schedule();
  },{passive:true});
  show.addEventListener('touchcancel',() => {start = null; schedule();});
  all('.copy',show).forEach(block => {
    block.addEventListener('pointerenter',e => {
      if (e.pointerType === 'mouse') {reading=true;schedule();}
    });
    block.addEventListener('pointerleave',() => {reading=false;schedule();});
  });
  show.addEventListener('focusin',schedule);
  show.addEventListener('focusout',() => setTimeout(schedule,0));
  reduced.addEventListener('change',() => {if (reduced.matches) paused = true; schedule();});
  if ('IntersectionObserver' in window) {
    new IntersectionObserver(entries => {
      visible=entries[0].intersectionRatio>.12;
      schedule();
    },{threshold:[0,.12]}).observe(show);
  }
  schedule();

  // 小屏导航，选中页内链接后将焦点送回目标。
  function menu(open) {
    mast.classList.toggle('expanded',open);
    toggle.setAttribute('aria-expanded',String(open));
    toggle.setAttribute('aria-label',open?'收起导航':'展开导航');
    schedule();
  }
  toggle.addEventListener('click',() => {
    const open = !mast.classList.contains('expanded');
    menu(open);
    if (open) nav.querySelector('a').focus({preventScroll:true});
  });
  document.addEventListener('keydown',e => {
    if (e.key === 'Escape' && mast.classList.contains('expanded')) {
      menu(false);
      toggle.focus();
    }
  });
  document.addEventListener('click',e => {
    if (mast.classList.contains('expanded') && !e.target.closest('#navToggle')) menu(false);
  });
  mast.addEventListener('focusout',() => setTimeout(() => {
    if (mast.classList.contains('expanded') && !mast.contains(document.activeElement)) menu(false);
  },0));
  mobileNav.addEventListener('change',() => menu(false));
  const groups = all('.end-group h2').map(h => {
    const button = document.createElement('button');
    button.type = 'button';
    button.textContent = h.textContent;
    button.setAttribute('aria-expanded','false');
    button.addEventListener('click',() => button.setAttribute('aria-expanded',String(button.getAttribute('aria-expanded') !== 'true')));
    return {h,button};
  });
  function updateEnd() {
    for (const {h,button} of groups) {
      h.replaceChildren(compactEnd.matches ? button : button.textContent);
    }
  }
  compactEnd.addEventListener('change',updateEnd);
  updateEnd();

  // 站内索引完全本地匹配，不读取作品列表、账号资料或网络搜索服务。
  const query = $('query'), choices = all('.search-results a');
  function filter() {
    const words = query.value.toLowerCase().trim().split(/\s+/);
    let count = 0;
    for (const a of choices) {
      const key = (a.textContent+' '+a.dataset.terms).toLowerCase();
      a.hidden = !words.every(word => key.includes(word));
      if (!a.hidden) count++;
    }
    $('searchState').textContent = !query.value.trim() ? '全部入口' :
      count ? '找到 '+count+' 个入口' : '没有匹配的入口，试试“星图”或“名片”。';
  }
  $('openSearch').addEventListener('click',() => {
    menu(false);
    query.value = '';
    filter();
    search.showModal();
    query.focus();
    schedule();
  });
  query.addEventListener('input',filter);
  query.addEventListener('keydown',e => {
    if (e.isComposing || !['Enter','ArrowDown'].includes(e.key)) return;
    e.preventDefault();
    const first = choices.find(a => !a.hidden);
    if (!first) return;
    if (e.key === 'Enter') first.click();
    else first.focus();
  });
  for (const box of [listen,search]) {
    box.addEventListener('close',schedule);
    box.addEventListener('click',e => {
      if (e.target !== box) return;
      const {top,bottom,left,right} = box.getBoundingClientRect();
      if (e.clientX<left || e.clientX>right || e.clientY<top || e.clientY>bottom) box.close();
    });
  }
  document.addEventListener('click',e => {
    const a = e.target.closest('a');
    if (!a || e.defaultPrevented || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
    if (a.closest('#searchBox')) search.close();
    if (a.hash === '#home' && a.getAttribute('href') === '#home') {
      e.preventDefault();
      if (location.hash) history.replaceState(history.state,'',location.href.split('#')[0]);
      show.focus({preventScroll:true});
      window.scrollTo({top:0,behavior:reduced.matches?'instant':'smooth'});
    }
    if (['#campus','#collection'].includes(a.getAttribute('href'))) {
      $(a.hash.slice(1)).focus({preventScroll:true});
    }
    if (a.getAttribute('href') === '#listen') {
      e.preventDefault();
      listen.showModal();
      musicName.focus();
      schedule();
    }
  });

  // 名字映射与工作台共用。取消或离开页面立即停止播放。
  const N = window.KMNotes, musicName = $('musicName'), player = $('playerToggle');
  const notes = listen.querySelector('.notes'), state = $('playState');
  const name = () => musicName.value.trim() || musicName.placeholder;
  const nameAllowed = () => !/[<>@\u0000-\u001f]|\d{5,}/.test(name());
  const score = () => N.read('auto.piano.96',name());
  let playing = false, generation = 0;
  function resetPlayer() {
    playing = false;
    player.classList.remove('playing');
    player.querySelector('span').textContent = '试听';
    N.shine(notes,-1);
    state.textContent = musicName.value.trim() ? '「'+name()+'」的八拍旋律' : '当前使用示例姓名「林知远」。';
  }
  function cancel() {
    generation++;
    if (playing) N.stop();
    resetPlayer();
  }
  function compose() {
    cancel();
    const valid = nameAllowed();
    $('carry').hidden = !valid;
    player.disabled = !valid;
    if (!valid) state.textContent = '请用姓名或昵称，避免填写学号、邮箱或联系方式。';
    N.chart(notes,score().notes);
  }
  musicName.addEventListener('input',compose);
  musicName.addEventListener('keydown',e => {
    if (e.key==='Enter' && !e.isComposing) {e.preventDefault();player.click();}
  });
  player.addEventListener('click',async() => {
    if (playing) {cancel();return;}
    const request = ++generation;
    playing = true;
    player.classList.add('playing');
    player.querySelector('span').textContent = '停止';
    state.textContent = '正在播放「'+name()+'」的旋律';
    try {
      const started = await N.play(N.song([score().raw]), item => {
        if (generation === request) N.shine(notes,item.k);
      },() => {if (generation === request) resetPlayer();});
      if (!started && request === generation) resetPlayer();
    } catch {
      if (generation !== request) return;
      resetPlayer();
      state.textContent = '浏览器未能播放，请允许此页面使用声音后重试。';
    }
  });
  listen.addEventListener('close',cancel);
  const carryKey = 'km.home.score';
  $('carry').addEventListener('click',e => {
    if (e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
    e.preventDefault();
    if (!nameAllowed()) return;
    cancel();
    // 只在主动选择制卡时传递一次，URL 中不含姓名。
    try {
      sessionStorage.setItem(carryKey,JSON.stringify({at:Date.now(),name:name()}));
      const target = new URL(e.currentTarget.href);
      // 让工作台先恢复原草稿，用户决定是否替换姓名与旋律。
      target.search = '';
      const fragment = new URLSearchParams(target.hash.slice(1));
      fragment.delete('template');
      fragment.set('fromHome','1');
      target.hash = fragment.toString();
      location.assign(target.href);
    } catch {
      state.textContent = '浏览器不允许暂存姓名。请关闭试听，点“制作名片”手动填写。';
    }
  });
  document.addEventListener('visibilitychange',() => {
    if (document.hidden) cancel();
    schedule();
  });
  window.addEventListener('pagehide',() => {clearTimeout(timer);cancel();});
  window.addEventListener('pageshow',schedule);
  compose();
  if (location.hash === '#listen') {
    listen.showModal();
    schedule();
  }

  // 实际乐票的风景和音符，复用已有绘制函数。
  if (window.KMTicketArt) {
    const draw = () => window.KMTicketArt.render($('train'),{name:'林知远',theme:'jade',score:N.read('auto.piano.96','林知远')},-1,870);
    if ('IntersectionObserver' in window) {
      const observer = new IntersectionObserver(([entry]) => {
        if (entry.isIntersecting) { observer.disconnect();draw(); }
      },{rootMargin:'280px'});
      observer.observe($('train'));
    } else draw();
  }

  // 样片原生横向滚动。翻面和当前视图与每张样片独立关联。
  const list = $('sampleList'), items = all('li',list);
  const pages = document.querySelector('.style-dots');
  let count, step, page = 0;
  for (const li of items) {
    const card = li.querySelector('.sample'), button = li.querySelector('.switch-side');
    function flip() {
      const back = card.getAttribute('aria-pressed') !== 'true';
      card.setAttribute('aria-pressed',String(back));
      const next = back ? '正面' : '背面';
      button.querySelector('span').textContent = next;
      button.setAttribute('aria-label','查看'+li.dataset.style+next);
    }
    card.addEventListener('click',flip);
    button.addEventListener('click',flip);
  }
  function updateShelf() {
    page = Math.max(0,Math.min(Math.round(list.scrollLeft/step),count-1));
    Array.from(pages.children).forEach((element,i) => element.setAttribute('aria-pressed',String(i===page)));
  }
  function scrollToSample(n) {
    list.scrollLeft = ((n+count)%count)*step;
  }
  function measure() {
    step = items[1].offsetLeft-items[0].offsetLeft;
    const next = items.length-Number(getComputedStyle(list).getPropertyValue('--per'))+1;
    if (count!==next) {
      count = next;
      pages.replaceChildren(...items.slice(0,count).map((item,i) => {
        const b = document.createElement('button');
        b.type = 'button';
        b.setAttribute('aria-label','从'+item.dataset.style+'开始查看样片');
        b.addEventListener('click',() => scrollToSample(i));
        return b;
      }));
    }
    updateShelf();
  }
  document.querySelector('.shelf-step .prev').addEventListener('click',() => scrollToSample(page-1));
  document.querySelector('.shelf-step .next').addEventListener('click',() => scrollToSample(page+1));
  list.addEventListener('scroll',updateShelf,{passive:true});
  window.addEventListener('resize',measure);
  measure();
})();

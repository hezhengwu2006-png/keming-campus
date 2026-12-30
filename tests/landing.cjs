// 本机干净的演示目录。仅使用虚构名字和预览，不提交名片、登录或发起局域网展示。
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {pathToFileURL, fileURLToPath} = require('node:url');
const {chromium} = require('playwright');
const origin = new URL(process.argv[2] || 'http://127.0.0.1:18442/');
assert.equal(origin.protocol, 'http:');
assert.equal(origin.hostname, '127.0.0.1');
const root = path.resolve(process.argv[3] || process.cwd());
const file = pathToFileURL(path.join(root, '刻名首页.html')).href;
const issues = [];

async function open(browser, offline, width = 1366, height = 768, touch = false) {
  const page = await browser.newPage({viewport:{width,height}, hasTouch:touch, isMobile:touch, locale:'zh-CN', reducedMotion:'reduce'});
  page.setDefaultTimeout(10000);
  if (offline) await page.context().setOffline(true);
  page.on('pageerror', e => issues.push(e.message));
  page.on('response', r => {if (r.status() >= 400) issues.push([new URL(r.url()).pathname,r.status()]);});
  page.on('request', r => {
    if (/^https?:/.test(r.url()) && (offline || new URL(r.url()).origin !== origin.origin)) issues.push('外部请求');
    if (r.method() === 'POST' && !/\/preview\.php$/.test(r.url())) issues.push('意外表单提交');
  });
  await page.goto(offline ? file : origin.href);
  await page.locator('.style-dots [aria-pressed=true]').waitFor({state:'attached'});
  return page;
}

async function checkRoutes(page, offline) {
  if (!offline) {
    for (const [url, marker] of [['/','homeShow'],['/?utm_source=stage','homeShow'],['/home.php','homeShow'],
        ['/index.php','makeForm'],['/?design=hills','makeForm'],['/?theme=teal','makeForm']]) {
      const result = await page.request.get(new URL(url,origin).href);
      assert.equal(result.status(),200,url);
      assert((await result.text()).includes('id="'+marker+'"'),url);
    }
  }
  const paths = await page.locator('a,link[href],img,script[src]').evaluateAll(elements =>
    [...new Set(elements.map(el => el.src || el.href))]);
  const visited = new Set();
  for (const href of paths) {
    const url = new URL(href);
    if (offline) {
      assert.equal(url.protocol,'file:');
      const target = fileURLToPath(url);
      assert(target.startsWith(root + path.sep) && fs.existsSync(target), '本地资源缺失 '+target);
      assert(!/\.php$/i.test(target));
    } else {
      assert.equal(url.origin,origin.origin);
      if (visited.has(url.pathname)) continue;
      visited.add(url.pathname);
      const r = await page.request.get(href);
      assert.equal(r.status(),200,url.pathname);
      if (url.pathname.endsWith('.webp')) assert.equal(r.headers()['content-type'],'image/webp');
    }
  }
  assert.equal(await page.locator('#sampleList li').count(),5);
  assert.equal(await page.locator('a.quick').getAttribute('href'),offline ? '全息名片-离线版.html' : 'stage.php');
  if (!offline) {
    for (const a of await page.locator('a.adopt').all()) {
      const url = new URL(await a.getAttribute('href'), origin);
      assert(['teal','blue'].includes(url.searchParams.get('theme')),url.search);
    }
  }
}

async function layout(page) {
  for (const [width,height] of [[320,568],[375,667],[390,844],[844,390],[768,1024],[1024,768],[1920,1080],[1366,768]]) {
    await page.setViewportSize({width,height});
    await page.evaluate(async () => {
      await document.fonts.ready;
      await new Promise(ok => requestAnimationFrame(() => requestAnimationFrame(ok)));
    });
    const problems = await page.evaluate(() => {
      const check = [];
      if (document.documentElement.scrollWidth > innerWidth) check.push('整页横向溢出');
      const boxes = [...document.querySelectorAll('#campus .feature a')].map(el => el.getBoundingClientRect());
      if (boxes.length !== 6) check.push('入口数异常');
      for (const [i,box] of boxes.entries()) {
        if (!box.width || !box.height || box.left < -1 || box.right > innerWidth+1) check.push('入口越界 '+i);
        for (const other of boxes.slice(i+1)) {
          if (Math.min(box.right,other.right)-Math.max(box.left,other.left)>1 &&
              Math.min(box.bottom,other.bottom)-Math.max(box.top,other.top)>1) check.push('入口相互遮挡 '+i);
        }
      }
      for (const el of document.querySelectorAll('.slide .actions a,.show-controls button,#openSearch')) {
        const r = el.getBoundingClientRect();
        if (r.x < -1 || r.right > innerWidth+1 || r.top<0 || r.bottom > innerHeight+1) check.push('按钮越界 '+el.textContent.trim());
      }
      return check;
    });
    assert.deepEqual(problems,[],width+'×'+height+': '+JSON.stringify(problems));
  }
}

async function interact(page, offline) {
  const active = () => page.locator('.slide.is-active').getAttribute('aria-label');
  assert.equal(await active(),'音潮');
  assert.equal(await page.locator('#cycle').getAttribute('aria-label'),'播放轮播');
  await page.click('#cycle');
  assert.equal(await page.locator('#cycle').getAttribute('aria-label'),'暂停轮播');
  await page.locator('.show-dot').nth(1).click();
  assert.equal(await active(),'云山');
  await page.keyboard.press('ArrowRight');
  assert.equal(await active(),'班级星图');
  await page.keyboard.press('ArrowRight');
  assert.equal(await active(),'音潮');
  assert.equal(await page.locator('#cycle').getAttribute('aria-label'),'播放轮播');
  await page.click('.down');
  await page.waitForSelector('#mast.raised');
  await page.waitForFunction(() => {
    const c=document.getElementById('train');
    return c.getContext('2d').getImageData(Math.floor(c.width/2),Math.floor(c.height/2),1,1).data[3]>0;
  });
  await page.click('#mainNav a[href="#collection"]');
  const card = page.locator('.sample').first();
  await card.click();
  assert.equal(await card.getAttribute('aria-pressed'),'true');
  await page.locator('.switch-side').first().click();
  assert.equal(await card.getAttribute('aria-pressed'),'false');
  await page.click('.shelf-step .next');
  await page.waitForSelector('.style-dots button:nth-child(2)[aria-pressed=true]');
  await page.click('.shelf-step .prev');
  await page.waitForSelector('.style-dots button:first-child[aria-pressed=true]');
  await page.evaluate(async () => {
    await Promise.all([...document.images].map(im => {im.loading='eager'; return im.decode();}));
  });
  await page.click('#goUp');
  await page.waitForFunction(() => window.scrollY<1);
  await page.click('#openSearch');
  await page.fill('#query','不存在的入口');
  assert.equal(await page.locator('#searchBox .search-results a:visible').count(),0);
  await page.fill('#query','云山');
  await page.keyboard.press('Enter');
  await page.waitForSelector(offline?'#templates [data-style="hills"][aria-pressed="true"]':'#makeForm [name="design"][value="hills"]:checked',{state:'attached'});
  await page.locator('a.brand').first().click();
  await page.waitForSelector('#homeShow');
  await page.click('.feature-train a');
  if (!offline) await page.waitForSelector('#ticketDialog[open]');
  else {
    await page.waitForSelector('#demoTicket:visible');
    for (const [anchor,view] of [['class','demoConcert'],['record','demoPaper'],['batch','batch'],['layers','lab']]) {
      await page.goto(file);
      await page.click('.feature-'+anchor+' a');
      await page.waitForSelector('#'+view+':visible');
    }
  }
}

async function transfer(page, offline) {
  const name = offline ? '#name' : '#cardName';
  const major = offline ? '#major' : '#makeForm [name="major"]';
  for (const mode of ['fresh','preserve','accept']) {
    await page.goto(offline ? file : origin.href);
    await page.click('.slide-echo .secondary');
    await page.waitForSelector('#listen[open]');
    await page.fill('#musicName','1234567');
    assert(await page.locator('#playerToggle').isDisabled());
    assert(await page.locator('#carry').isHidden());
    await page.fill('#musicName',mode === 'fresh'?'林思思':'陈晓');
    await page.click('#playerToggle');
    await page.waitForSelector('.notes .sounding');
    if (mode === 'fresh') {
      await page.keyboard.press('Escape');
      await page.waitForSelector('#listen:not([open]) #playerToggle:not(.playing)',{state:'attached'});
      await page.click('.slide-echo .secondary');
    }
    await page.click('#carry');
    if (mode !== 'fresh') {
      await page.waitForSelector(offline?'dialog[open] #yes':'#homeTransfer[open]');
      if (mode === 'preserve') await page.keyboard.press('Escape');
      else await page.click(offline?'#yes':'#homeTransfer [value="use"]');
      await page.waitForSelector('dialog[open]',{state:'detached'});
    }
    const who = mode === 'accept' ? '陈晓' : '林思思';
    await page.waitForFunction(([sel,want]) => document.querySelector(sel)?.value === want,[name,who]);
    await page.waitForFunction(() => !location.hash.includes('fromHome'));
    assert(!decodeURIComponent(page.url()).includes(who));
    assert.equal(await page.evaluate(() => sessionStorage.getItem('km.home.score')),null);
    await page.waitForSelector(offline?'#templates [data-style="sound"][aria-pressed="true"]':'#makeForm [name=design][value="sound"]:checked',{state:'attached'});
    if (mode === 'fresh') {
      await page.fill(major,'软件工程');
      // 等待工作台的草稿自动保存。
      await page.waitForTimeout(950);
    }
    assert.equal(await page.locator(major).inputValue(),'软件工程');
  }
}

async function phone(page) {
  await page.tap('#navToggle');
  await page.waitForSelector('#mast.expanded');
  await page.keyboard.press('Escape');
  assert.equal(await page.locator('#navToggle').getAttribute('aria-expanded'),'false');
  const cdp = await page.context().newCDPSession(page);
  for (const x of [322,270,209,120,42,null]) {
    await cdp.send('Input.dispatchTouchEvent',{type:x === 322 ? 'touchStart' : x ? 'touchMove' : 'touchEnd',
      touchPoints:x ? [{x,y:475}] : []});
  }
  await page.waitForSelector('.slide-lake.is-active');
  // 横滑后立即轻触菜单，只点一次即可展开。
  await page.tap('#navToggle');
  await page.tap('#mainNav [href="#collection"]');
  await page.waitForSelector('#mast:not(.expanded)');
  await page.locator('.style-dots button').last().tap();
  await page.waitForSelector('.style-dots button:last-child[aria-pressed=true]');
  await page.locator('.sample').last().tap();
  assert.equal(await page.locator('.sample').last().getAttribute('aria-pressed'),'true');
  const group = page.locator('.end-group').first();
  await group.locator('button').tap();
  assert(await group.locator('a').first().isVisible());
  await group.locator('button').tap();
  assert(await group.locator('a').first().isHidden());
  await page.tap('#goUp');
  await page.waitForFunction(() => window.scrollY < 1);
  for (const y of [588,540,461,384,334,null]) {
    await cdp.send('Input.dispatchTouchEvent',{type:y === 588 ? 'touchStart' : y ? 'touchMove' : 'touchEnd',
      touchPoints:y ? [{x:260,y}] : []});
  }
  await page.waitForFunction(() => scrollY > 60);
  assert.equal(await page.locator('.slide.is-active').getAttribute('aria-label'),'云山');
  await cdp.detach();
}

async function autoplay(browser) {
  const page = await open(browser,true);
  await page.clock.install();
  await page.emulateMedia({reducedMotion:'no-preference'});
  await page.click('#cycle');
  await page.clock.fastForward(8500);
  await page.waitForSelector('.slide-lake.is-active');
  await page.click('#openSearch');
  await page.clock.fastForward(8400);
  assert.equal(await page.locator('.slide.is-active').getAttribute('aria-label'),'云山');
  await page.keyboard.press('Escape');
  await page.waitForTimeout(120);
  await page.clock.fastForward(8500);
  await page.waitForSelector('.slide-class.is-active');
  await page.emulateMedia({reducedMotion:'reduce'});
  await page.waitForSelector('#cycle.paused');
  await page.clock.fastForward(9400);
  assert.equal(await page.locator('.slide.is-active').getAttribute('aria-label'),'班级星图');
  await page.close();
  console.log('PASS 自动切换、搜索暂停、关闭后恢复和减少动态效果');
}

(async () => {
  const browser = await chromium.launch({channel:process.env.KM_BROWSER || 'msedge',headless:true,args:['--no-proxy-server']});
  try {
    await autoplay(browser);
    for (const offline of [false,true]) {
      const label = offline ? '离线 HTML' : '本机 PHP';
      const page = await open(browser,offline);
      await checkRoutes(page,offline);
      await layout(page);
      await interact(page,offline);
      await page.close();
      console.log('PASS',label,'入口、资源、八档尺寸、双面样片、搜索与手绘乐票');
      const music = await open(browser,offline);
      await transfer(music,offline);
      await music.close();
      const mobile = await open(browser,offline,390,844,true);
      await phone(mobile);
      await mobile.close();
      assert.deepEqual(issues,[]);
      console.log('PASS',label,'姓名试听、带入制卡、草稿确认和触屏手势');
    }
  } finally {
    await browser.close();
  }
})().catch(e => {console.error(e,issues); process.exitCode=1;});

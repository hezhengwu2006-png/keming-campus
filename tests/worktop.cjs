// 用法详见 docs/源码维护.md。仅在本机空白演示站点运行，不发布或生成名片。
'use strict';
const assert = require('node:assert/strict');
const path = require('node:path');
const { chromium } = require('playwright');
const origin = new URL(process.argv[2] || 'http://127.0.0.1:8899/');
assert.equal(origin.protocol, 'http:');
assert.equal(origin.hostname, '127.0.0.1');
const issues = [];
const widthOK = page => page.evaluate(() => document.documentElement.scrollWidth <= innerWidth);
const selection = (page, key) => page.locator('#makeForm [name="' + key + '"]:checked').inputValue();
const waitBoard = page => page.waitForFunction(() => {
  const board = document.getElementById('artboard');
  const image = document.querySelector('#liveCard.has-art img');
  return board?.getAttribute('aria-busy') === 'false' && !document.getElementById('renderStatus').textContent &&
    image?.complete && image.naturalWidth > 0;
});
const dual = page => page.waitForFunction(() =>
  !document.getElementById('useDesign').disabled &&
  [...document.querySelectorAll('#compareDialog .has-art img')].filter(i => i.complete && i.naturalWidth > 0).length === 4
);
function testPage(page) {
  page.setDefaultTimeout(18000);
  page.on('pageerror', e => issues.push(e.message));
  page.on('request', req => {
    if (/^https?:/.test(req.url()) && new URL(req.url()).origin !== origin.origin) issues.push('Unexpected external request');
    if (req.method() === 'POST' && !/\/preview\.php$/.test(req.url())) issues.push('Unexpected form submission');
  });
}
async function studio(page) {
  testPage(page);
  const one = css => page.locator(css);
  await page.goto(new URL('index.php', origin).href);
  await waitBoard(page);
  assert(await widthOK(page));
  assert(await one('#undoEdit').isDisabled());
  assert.equal(await one('label.theme-opt').count(), 11);
  assert.equal(await one('label.theme-opt:not(.locked)').count(), 2);
  for (const group of await one('.theme-group').all()) {
    const swatch = group.locator('.theme-opt').first();
    await swatch.hover();
    await swatch.locator('.theme-tooltip').waitFor({state:'visible'});
    await group.locator('.theme-group-head').hover();
    await swatch.locator('.theme-tooltip').waitFor({state:'hidden'});
  }
  const box = await one('.theme-opt.locked').first().boundingBox();
  await page.mouse.click(box.x + box.width / 2,box.y + box.height / 2);
  assert.equal(await one('.theme-opt.locked input:checked').count(), 0);
  const before = await selection(page, 'theme');
  await one('.theme-opt:not(.locked)').nth(1).click();
  assert.notEqual(await selection(page, 'theme'), before);
  await one('#undoEdit').click();
  assert.equal(await selection(page, 'theme'), before);
  await one('#fillSample').click();
  const name = await one('#cardName').inputValue();
  assert(name);
  await one('#cardName').fill('方小舟');
  await page.keyboard.press('Control+z');
  assert.equal(await one('#cardName').inputValue(), name);
  await page.keyboard.press('Control+Shift+z');
  assert.equal(await one('#cardName').inputValue(), '方小舟');
  await one('#undoEdit').click();
  await one('#inspire').click();
  assert(await one('#redoEdit').isDisabled());
  const quote = await one('#motto').inputValue();
  await one('#captcha').fill('Ab1234');
  await one('#undoEdit').click();
  assert.notEqual(await one('#motto').inputValue(), quote);
  assert.equal(await one('#captcha').inputValue(), 'Ab1234');
  await one('#redoEdit').click();
  await waitBoard(page);
  const start = await selection(page, 'design');
  assert.equal(start, 'sound');
  const score = one('#makeForm [name="music"]');
  const oldMusic = await score.inputValue();
  await one('#openComposer').click();
  await one('#tempoChoice').selectOption('120');
  await one('#applyMusic').click();
  assert.notEqual(await score.inputValue(), oldMusic);
  await one('#undoEdit').click();
  assert.equal(await score.inputValue(), oldMusic);
  await one('#avatar').setInputFiles(path.join(__dirname, '../assets/design-hills.jpg'));
  await one('#rotatePhoto').click();
  await one('#acceptPhoto').click();
  await one('#portraitThumb').waitFor();
  await one('#removePhoto').click();
  assert(await one('#portraitThumb').isHidden());
  await one('#undoEdit').click();
  assert(await one('#portraitThumb').isVisible());
  await one('#recrop').click();
  assert.equal(await one('[id=photoZoom]').inputValue(),'1');
  await one('#acceptPhoto').click();
  await one('#cropDialog').waitFor({state:'hidden'});
  await one('#undoEdit').click();
  await one('#redoEdit').click();
  assert.equal(await one('[name=avatar]').evaluate(e => e.files.length),1);
  await waitBoard(page);
  console.log('PASS swatches, grouped history, draft fields, portrait crop, score settings');
  await one('#artboard [data-side=back]').click();
  await one('#openCompare').click();
  await dual(page);
  assert.equal(await one('#compareDialog .flipped').count(), 2);
  await one('#candidateCard').press('Enter');
  assert.equal(await one('#compareDialog .flipped').count(), 0);
  await one('#referenceCard').click();
  assert.equal(await one('#compareDialog .flipped').count(), 2);
  const other = key => one('#compareDialog .design-tile:has([value="'+key+'"])');
  await other(start).click();
  assert(await one('#useDesign').isDisabled());
  for (const key of ['city','classic','orbit']) await other(key).click();
  await dual(page);
  assert.equal(await one('#compareDialog input:checked').inputValue(),'orbit');
  await one('#useDesign').click();
  await waitBoard(page);
  assert.equal(await selection(page, 'design'),'orbit');
  assert.equal(await one('#liveCard').getAttribute('aria-pressed'),'true');
  await one('#undoEdit').click();
  assert.equal(await selection(page, 'design'),start);
  await one('#redoEdit').click();
  await waitBoard(page);
  await page.route('**/preview.php', r => r.fulfill({status:503,contentType:'text/plain',body:'临时连接失败'}),{times:1});
  await one('#openCompare').click();
  await one('#retryCompare').waitFor();
  assert(await one('#useDesign').isDisabled());
  await one('#retryCompare').click();
  await dual(page);
  await page.keyboard.press('Escape');
  await page.waitForFunction(() => document.activeElement?.id === 'openCompare');
  assert.equal(await selection(page, 'design'),'orbit');
  await one('#expandDesign').click();
  await one('#previewDialog [data-side=front]').click();
  await page.keyboard.press('Escape');
  assert.equal(await one('#liveCard').getAttribute('aria-pressed'),'false');
  await page.reload();
  await waitBoard(page);
  assert.equal(await selection(page, 'design'),'orbit');
  assert.equal(await one('#cardName').inputValue(), name);
  assert.equal(await one('#motto').inputValue(), quote);
  assert.equal(await one('#captcha').inputValue(),'');
  assert(await one('#portraitThumb').isHidden());
  assert(await one('#undoEdit').isDisabled());
  assert.match(await one('#draftStatus').innerText(),/恢复/);
  const reset = page.waitForEvent('load');
  await one('#discardDraft').click();
  await reset;
  await waitBoard(page);
  assert.equal(await one('#cardName').inputValue(),'');
  console.log('PASS double-sided comparisons, rapid switching, retry, apply, focus and draft restore');
}
async function gallery(page) {
  const one = css => page.locator(css);
  const thumb = one('#cardGallery article:visible .pic').first();
  await page.goto(new URL('gallery.php',origin).href);
  await one('#galleryFaces [data-face=back]').click();
  const front = await thumb.getAttribute('data-card-front');
  const reverse = await thumb.getAttribute('data-card-back');
  assert.equal(await thumb.getAttribute('href'),reverse);
  assert(reverse);
  assert.equal(await thumb.locator('img').getAttribute('src'),reverse);
  assert.equal(await one('#cardGallery article:visible a[download]').first().getAttribute('href'),reverse);
  await thumb.click();
  assert.equal(await one('#galleryShowBack').getAttribute('aria-pressed'),'true');
  assert.equal(await one('#downloadWork').evaluate(a=>a.href), new URL(reverse,origin).href);
  await one('#galleryShowFront').click();
  assert.equal(await one('#downloadWork').evaluate(a=>a.href), new URL(front,origin).href);
  await page.keyboard.press('ArrowRight');
  assert.match(await one('#showIndex').innerText(),/^2 /);
  assert.equal(await one('#galleryShowBack').getAttribute('aria-pressed'),'true');
  await page.keyboard.press('Escape');
  await one('#cardGallery article:visible .save-work').first().click();
  await one('[data-view=saved]').click();
  assert.equal(await one('#cardGallery article:visible').count(),1);
  await page.reload();
  assert.equal(await one('#cardGallery article:visible').count(),1);
  assert.equal(await thumb.locator('img').getAttribute('src'),reverse);
  await one('#cardGallery article:visible .save-work').click();
  assert(await one('#startShow').isDisabled());
  assert.match(await one('#galleryEmptyText').innerText(),/收藏/);
  await one('#resetGallery').click();
  const tone = await one('#cardGallery article:visible').first().getAttribute('data-color');
  const style = await one('#cardGallery article:visible').first().getAttribute('data-style');
  await one('[data-tone="'+tone+'"]').click();
  await one('#styleFilter').selectOption(style);
  const works = one('#cardGallery article:visible');
  assert((await works.count())>0);
  assert.equal(await works.count(), await one('article:visible[data-color="'+tone+'"][data-style="'+style+'"]').count());
  assert.match(await one('#galleryCount').innerText(),new RegExp('^'+await works.count()+' '));
  await one('#startShow').click();
  assert.equal(await one('#toggleShow').getAttribute('aria-pressed'),'true');
  await page.waitForFunction(()=>document.getElementById('galleryShowFront').getAttribute('aria-pressed')==='true');
  await one('#toggleShow').click();
  await one('#closeGalleryPreview').click();
  await one('#galleryFaces [data-face=front]').click();
  assert.equal(await thumb.locator('img').getAttribute('src'),front);
  assert.equal(await thumb.getAttribute('href'),front);
  await page.route(new URL(reverse,origin).href, r => r.fulfill({status:404,body:''}));
  await page.reload();
  await one('#galleryFaces [data-face=back]').click();
  await thumb.locator('.front-only').waitFor();
  assert.equal(await thumb.getAttribute('href'),front);
  await thumb.click();
  assert(await one('#galleryShowBack').isDisabled());
  assert.equal(await one('#downloadWork').evaluate(a=>a.href),new URL(front,origin).href);
  await one('#closeGalleryPreview').click();
  assert(await widthOK(page));
  console.log('PASS gallery face, matching downloads, shortcuts, filters, count, favorites and timed flips');
}
async function mobile(page) {
  testPage(page);
  await page.goto(new URL('index.php',origin).href);
  await waitBoard(page);
  for (const width of [320,375,430,768,840,1024,1280,1366,1920,390]) {
    await page.setViewportSize({width,height:width<600?844:768});
    assert(await widthOK(page),'overflow '+width);
  }
  await page.locator('#className').focus();
  const unobstructed = () => {
    const f = document.getElementById('className');
    const box = f.getBoundingClientRect();
    const nav = document.querySelector('.topbar nav').getBoundingClientRect();
    return box.top >= 0 && box.bottom <= nav.top && document.elementFromPoint(box.left+10,box.top+10)===f;
  };
  await page.waitForFunction(unobstructed);
  await page.setViewportSize({width:390,height:465});
  await page.waitForFunction(unobstructed);
  await page.setViewportSize({width:390,height:844});
  await page.locator('#fillSample').tap();
  await page.locator('#quickPreview').tap();
  await page.locator('#previewDialog [data-side=back]').tap();
  await page.locator('#previewDialog [data-close]').tap();
  await page.locator('#openCompare').tap();
  await dual(page);
  assert(await widthOK(page));
  await page.locator('#compareDialog [data-side=front]').tap();
  await page.locator('#useDesign').tap();
  await waitBoard(page);
  assert.equal(await selection(page,'design'),'hills');
  await page.locator('#undoEdit').tap();
  assert.equal(await selection(page,'design'),'sound');
  await page.goto(new URL('gallery.php?face=back',origin).href);
  for (const width of [320,350,375,390]) {
    await page.setViewportSize({width,height:750});
    assert(await widthOK(page),'gallery overflow '+width);
  }
  await page.locator('#cardGallery article:visible .pic').first().tap();
  assert.equal(await page.locator('#galleryShowBack').getAttribute('aria-pressed'),'true');
  await page.locator('#closeGalleryPreview').tap();
  console.log('PASS responsive layout, touch comparison, preview, undo, gallery');
}
(async () => {
  const browser = await chromium.launch({channel:process.env.KM_BROWSER || 'msedge',headless:true,args:['--no-proxy-server']});
  try {
    const page = await browser.newPage({locale:'zh-CN',viewport:{width:1366,height:768}});
    await studio(page);
    await gallery(page);
    await mobile(await browser.newPage({hasTouch:true,isMobile:true,locale:'zh-CN',reducedMotion:'reduce',viewport:{width:390,height:844}}));
    assert.deepEqual(issues,[]);
  } finally {
    await browser.close();
  }
})().catch(e => {console.error(e);process.exitCode=1});

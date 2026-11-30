// Test-only: end-to-end consent checks in headless Chrome.
const { chromium } = require('playwright');
const BASE = process.env.WP_BASE || 'http://127.0.0.1:8899/';
const path = require('path');
const SHOTS = process.env.SHOTS_DIR || path.join(__dirname, '..', 'screenshots');
require('fs').mkdirSync(SHOTS, { recursive: true });
const TRACKERS = /googletagmanager\.com|google-analytics\.com|facebook\.net|facebook\.com\/tr/;
let failures = 0;
const ok = (cond, msg) => { console.log((cond ? 'PASS ' : 'FAIL ') + msg); if (!cond) failures++; };

async function newPage(browser, viewport) {
  const ctx = await browser.newContext({ viewport: viewport || { width: 1280, height: 800 } });
  const hits = [];
  await ctx.route(TRACKERS, route => { hits.push(route.request().url()); route.fulfill({ status: 200, contentType: 'application/javascript', body: '/*stub*/' }); });
  const page = await ctx.newPage();
  const errors = [];
  page.on('pageerror', e => errors.push(e.message));
  return { ctx, page, hits, errors };
}
const consentCookie = async ctx => {
  const c = (await ctx.cookies()).find(c => c.name === 'acc_consent');
  return c ? JSON.parse(decodeURIComponent(c.value)) : null;
};

(async () => {
  const browser = await chromium.launch(process.env.CHROME_PATH ? { executablePath: process.env.CHROME_PATH, args: ['--no-sandbox'] } : {});

  // 1. First visit: nothing loads.
  let t = await newPage(browser);
  await t.page.goto(BASE, { waitUntil: 'networkidle' });
  ok(await t.page.isVisible('#acc-banner'), 'banner visible on first visit');
  ok(t.hits.length === 0, 'no tracker requests before a choice (' + t.hits.length + ')');
  ok(await t.page.evaluate(() => window.siteScriptRan === true), 'ordinary site scripts still run');
  ok(await t.page.evaluate(() => JSON.stringify(dataLayer[0]).includes('"analytics_storage":"denied"')), 'Consent Mode default is denied');
  ok(await t.page.evaluate(() => !window.fbq), 'Meta pixel not initialised');
  const btns = await t.page.$$eval('#acc-banner .acc__btn', bs => bs.map(b => { const s = getComputedStyle(b); return [b.textContent, s.backgroundColor, s.fontSize]; }));
  ok(btns[0][1] === btns[2][1] && btns[0][2] === btns[2][2], 'Reject and Accept look identical: ' + JSON.stringify(btns));
  await t.page.screenshot({ path: path.join(SHOTS, 'shot-desktop.png') });

  // 2. Reject all (also removes analytics cookies left over from a previous banner).
  await t.ctx.addCookies([{ name: '_ga', value: 'GA1.1.old', url: BASE }, { name: '_ga_OLD123', value: 'x', url: BASE }]);
  await t.page.click('[data-acc="reject"]');
  await t.page.waitForTimeout(800);
  ok(!(await t.page.isVisible('#acc-banner')), 'banner hides after reject');
  ok(await t.page.isVisible('#acc-fab'), 'floating settings button shows');
  ok(t.hits.length === 0, 'still no tracker requests after reject');
  let c = await consentCookie(t.ctx);
  ok(c && c.a === false && c.m === false && c.v === 1, 'reject stored: ' + JSON.stringify(c));
  ok(!(await t.ctx.cookies()).some(k => k.name.startsWith('_ga')), 'leftover _ga cookies from an old banner removed on "Reject all"');
  await t.page.reload({ waitUntil: 'networkidle' });
  ok(!(await t.page.isVisible('#acc-banner')) && t.hits.length === 0, 'reload after reject: no banner, no trackers');
  ok(t.errors.length === 0, 'no JS errors: ' + t.errors.join(' | '));
  await t.ctx.close();

  // 3. Accept all.
  t = await newPage(browser);
  await t.page.goto(BASE, { waitUntil: 'networkidle' });
  await t.page.click('[data-acc="accept"]');
  await t.page.waitForTimeout(1500);
  ok(t.hits.some(u => u.includes('gtag/js?id=G-TEST12345')), 'GA4 loads after accept');
  ok(t.hits.some(u => u.includes('gtm.js?id=GTM-TEST1')), 'GTM loads after accept');
  ok(t.hits.some(u => u.includes('fbevents.js')), 'Meta pixel loads after accept');
  ok(await t.page.evaluate(() => dataLayer.some(e => e && e[0] === 'consent' && e[1] === 'update' && e[2].analytics_storage === 'granted')), 'Consent Mode update granted');
  ok(await t.page.evaluate(() => dataLayer.some(e => e && e[0] === 'config' && e[1] === 'G-TEST12345')), 'existing GA4 config ran');
  const order = await t.page.evaluate(() => { const i = dataLayer.findIndex(e => e && e[1] === 'update'); const j = dataLayer.findIndex(e => e && e[0] === 'config'); return [i, j]; });
  ok(order[0] > -1 && order[0] < order[1], 'consent update is sent before GA4 config ' + JSON.stringify(order));
  t.hits.length = 0;
  await t.page.reload({ waitUntil: 'networkidle' });
  await t.page.waitForTimeout(800);
  ok(!(await t.page.isVisible('#acc-banner')) && t.hits.some(u => u.includes('gtag/js')), 'return visit: trackers load without banner');
  ok(await t.page.evaluate(() => dataLayer.filter(e => e && e[0] === 'consent')[1][2].analytics_storage === 'granted'), 'return visit: granted before tags run');
  const ev = await t.page.evaluate(() => { const i = dataLayer.findIndex(e => e && e.event === 'acc_consent_update' && e.acc_initial === true && e.acc_analytics === true); const g = dataLayer.findIndex(e => e && e.event === 'gtm.js'); return [i, g]; });
  ok(ev[0] > -1 && ev[0] < ev[1], 'return visit: acc_consent_update sent to GTM before the container starts ' + JSON.stringify(ev));

  // 4. Withdraw analytics via footer link.
  await t.ctx.addCookies([{ name: '_ga', value: 'GA1.1.123', url: BASE }, { name: '_fbp', value: 'fb.1.2', url: BASE }]);
  await t.page.click('#footer-cookie-link');
  ok(await t.page.isVisible('#acc-prefs'), 'footer link opens preferences');
  await t.page.keyboard.press('Escape');
  await t.page.click('#old-cn-link');
  ok(await t.page.isVisible('#acc-prefs') && !t.page.url().endsWith('#'), 'old Cookie Notice "Cookie settings" link opens preferences too');
  ok(await t.page.isChecked('#acc-cat-analytics') && await t.page.isChecked('#acc-cat-marketing'), 'toggles reflect current consent');
  await t.page.uncheck('#acc-cat-analytics', { force: true });
  await t.page.uncheck('#acc-cat-marketing', { force: true });
  await Promise.all([t.page.waitForEvent('load'), t.page.click('[data-acc="manage"]')]);
  const names = (await t.ctx.cookies()).map(c => c.name);
  ok(!names.includes('_ga') && !names.includes('_fbp'), 'withdrawal deletes _ga and _fbp: ' + names.join(','));
  c = await consentCookie(t.ctx);
  ok(c && !c.a && !c.m, 'withdrawal stored');
  ok(t.errors.length === 0, 'no JS errors: ' + t.errors.join(' | '));
  await t.ctx.close();

  // 5. Analytics only, mobile, keyboard.
  t = await newPage(browser, { width: 390, height: 844 });
  await t.page.goto(BASE, { waitUntil: 'networkidle' });
  await t.page.screenshot({ path: path.join(SHOTS, 'shot-mobile.png') });
  await t.page.focus('[data-acc="manage"]');
  await t.page.keyboard.press('Enter');
  ok(await t.page.evaluate(() => document.activeElement.id === 'acc-cat-analytics'), 'keyboard: focus moves to first toggle');
  await t.page.keyboard.press('Space');
  await t.page.screenshot({ path: path.join(SHOTS, 'shot-mobile-prefs.png') });
  await t.page.click('[data-acc="manage"]');
  await t.page.waitForTimeout(1500);
  ok(t.hits.some(u => u.includes('gtag/js')) && !t.hits.some(u => u.includes('facebook')), 'analytics only: GA4 yes, Meta no');
  c = await consentCookie(t.ctx);
  ok(c && c.a && !c.m, 'analytics-only stored');
  await t.ctx.close();

  await browser.close();
  console.log(failures ? failures + ' FAILURE(S)' : 'ALL PASSED');
  process.exit(failures ? 1 : 0);
  
})();

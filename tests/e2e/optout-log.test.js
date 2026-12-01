// Test-only: analytics opt-out mode, consent log, logging endpoint abuse protection, admin log screen.
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const path = require('path');
const login = require('./login');
const BASE = process.env.WP_BASE || 'http://127.0.0.1:8899/';
const AJAX = BASE + 'wp-admin/admin-ajax.php';
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };
const php = (...a) => execFileSync('php', a, { env: process.env }).toString().trim();
const reset = o => php(path.join(__dirname, '..', 'reset.php'), JSON.stringify(o || {}));
const helper = (...a) => php(path.join(__dirname, '..', 'log-helper.php'), ...a);
const rows = () => JSON.parse(helper('rows'));
const post = (fields, headers) => fetch(AJAX, { method: 'POST', body: new URLSearchParams(Object.assign({ action: 'acc_log' }, fields)), headers: Object.assign({ Origin: BASE.replace(/\/$/, '') }, headers || {}) });

(async () => {
  const browser = await chromium.launch(process.env.CHROME_PATH ? { executablePath: process.env.CHROME_PATH, args: ['--no-sandbox'] } : {});
  const fresh = async (opts) => {
    const ctx = await browser.newContext({ viewport: { width: 1280, height: 800 } });
    if (opts && opts.gpc) { await ctx.addInitScript(() => Object.defineProperty(Navigator.prototype, 'globalPrivacyControl', { get: () => true })); }
    const hits = [];
    await ctx.route(/googletagmanager\.com|facebook\.net/, r => { hits.push(r.request().url()); r.fulfill({ status: 200, contentType: 'application/javascript', body: '' }); });
    const page = await ctx.newPage();
    const errors = [];
    page.on('pageerror', e => errors.push(e.message));
    return { ctx, page, hits, errors };
  };
  const cookie = async ctx => { const c = (await ctx.cookies()).find(c => c.name === 'acc_consent'); return c ? JSON.parse(decodeURIComponent(c.value)) : null; };

  ok(helper('table-exists') === 'yes', 'consent log table created');

  /* ---------- Opt-out mode ---------- */
  reset({ analytics_mode: 'optout' });
  helper('clear');
  let t = await fresh();
  await t.page.goto(BASE, { waitUntil: 'networkidle' });
  await t.page.waitForTimeout(800);
  ok(t.hits.some(u => u.includes('gtag/js?id=G-TEST12345')), 'opt-out: GA4 loads before any click');
  ok(t.hits.some(u => u.includes('gtm.js')), 'opt-out: GTM (analytics) loads before any click');
  ok(!t.hits.some(u => u.includes('facebook')), 'opt-out: Meta pixel still waits for consent');
  const dl = await t.page.evaluate(() => dataLayer.map(e => Array.from(e || [])));
  ok(dl.some(e => e[0] === 'consent' && e[1] === 'default' && e[2].analytics_storage === 'granted' && e[2].ad_storage === 'denied'), 'opt-out: Consent Mode default analytics granted, ads denied');
  ok(dl.some(e => e[0] === 'set' && e[1] === 'allow_google_signals' && e[2] === false) && dl.some(e => e[0] === 'set' && e[1] === 'allow_ad_personalization_signals' && e[2] === false), 'opt-out: Google signals and ad personalisation switched off');
  ok(await t.page.isVisible('#acc-banner') && (await t.page.textContent('#acc-msg')).includes('switch analytics off'), 'opt-out: banner explains analytics is on and can be switched off');
  await t.page.click('[data-acc="manage"]');
  ok(await t.page.isChecked('#acc-cat-analytics') && !(await t.page.isChecked('#acc-cat-marketing')), 'opt-out: analytics toggle pre-on, marketing off');
  ok(!(await t.page.isVisible('.acc__id')), 'no consent ID shown before a choice');
  // Opt out via preferences.
  await t.page.uncheck('#acc-cat-analytics', { force: true });
  await t.ctx.addCookies([{ name: '_ga', value: 'GA1.1.1', url: BASE }]);
  await Promise.all([t.page.waitForEvent('load'), t.page.click('[data-acc="manage"]')]);
  await t.page.waitForTimeout(800);
  const c1 = await cookie(t.ctx);
  ok(c1 && c1.a === false, 'opt-out choice stored');
  ok(!(await t.ctx.cookies()).some(c => c.name === '_ga'), 'opting out deletes the _ga cookie and reloads');
  t.hits.length = 0;
  await t.page.reload({ waitUntil: 'networkidle' });
  ok(t.hits.length === 0, 'after opting out, GA4 no longer loads');
  let r = rows();
  ok(r.length === 1 && r[0].consent_id === c1.id && r[0].analytics == 0 && r[0].method === 'custom', 'opt-out recorded in the log with the same consent ID');
  await t.page.click('#acc-fab');
  ok((await t.page.textContent('.acc__id')).includes(c1.id), 'visitor can see their consent ID in preferences');
  ok(t.errors.length === 0, 'no JS errors ' + t.errors.join('|'));
  await t.ctx.close();

  // Global Privacy Control counts as opting out.
  t = await fresh({ gpc: true });
  await t.page.goto(BASE, { waitUntil: 'networkidle' });
  await t.page.waitForTimeout(800);
  ok(t.hits.length === 0, 'opt-out + Global Privacy Control: GA4 does not load');
  ok(await t.page.evaluate(() => dataLayer.some(e => e[0] === 'consent' && e[1] === 'default' && e[2].analytics_storage === 'denied')), 'GPC: Consent Mode default denied');
  await t.ctx.close();

  /* ---------- Consent log in opt-in mode ---------- */
  reset({});
  helper('clear');
  t = await fresh();
  await t.page.goto(BASE, { waitUntil: 'networkidle' });
  ok(t.hits.length === 0, 'opt-in mode unchanged: nothing loads before a choice');
  await t.page.click('[data-acc="accept"]');
  await t.page.waitForTimeout(1000);
  const c2 = await cookie(t.ctx);
  r = rows();
  const texts = JSON.parse(helper('texts'));
  ok(r.length === 1 && r[0].consent_id === c2.id && r[0].analytics == 1 && r[0].marketing == 1 && r[0].method === 'accept_all', 'accept recorded');
  ok(r[0].text_hash && texts[r[0].text_hash] && texts[r[0].text_hash].text.message.startsWith('We use essential cookies'), 'record links to the exact banner wording shown');
  ok(Object.keys(r[0]).join(',') === 'id,consent_id,created_at,analytics,marketing,version,method,text_hash', 'no IP address or other identifiers stored');
  await t.ctx.close();

  /* ---------- Endpoint abuse protection ---------- */
  helper('clear');
  const good = { id: '0123456789abcdef', a: '1', m: '0', v: '1', method: 'accept_all', h: 'zzzz' };
  let res = await post(good);
  ok(res.status === 204 && rows().length === 1, 'valid record accepted (204)');
  ok(rows()[0].text_hash.length === 12, 'unknown wording hash replaced by the real current one');
  for (const [bad, label] of [[{ id: "x' OR 1=1 --" }, 'SQL-style ID'], [{ id: 'ABC' }, 'short ID'], [{ a: '2' }, 'bad analytics value'], [{ method: '<script>' }, 'bad method'], [{ v: '0' }, 'bad version']]) {
    res = await post(Object.assign({}, good, bad));
    ok(res.status === 400, 'rejects ' + label + ' (400)');
  }
  res = await post(good, { Origin: 'https://evil.example' });
  ok(res.status === 403, 'rejects requests from another website (403)');
  ok(rows().length === 1, 'no bad records written');
  let limited = 0;
  for (let i = 0; i < 65; i++) { const x = await post(good); if (x.status === 429) { limited++; } }
  ok(limited >= 5 && rows().length <= 60, 'rate limit kicks in after 60 records from one visitor in 10 minutes (' + rows().length + ' stored, ' + limited + ' refused)');
  reset({ log_enabled: 0 });
  helper('clear');
  res = await post(good);
  ok(res.status === 404 && rows().length === 0, 'logging switched off: endpoint refuses');
  reset({});

  /* ---------- Retention ---------- */
  helper('clear');
  helper('insert-old', '400'); helper('insert-old', '10');
  ok(helper('prune') === '1', 'daily clean-up deletes records older than the retention period');

  /* ---------- Admin log screen + export ---------- */
  helper('clear');
  await post(Object.assign({}, good, { id: 'feedfacecafebeef' }));
  await post(Object.assign({}, good, { id: '1111222233334444', a: '0', method: 'reject_all' }));
  t = await fresh();
  const anon = await t.page.request.get(BASE + 'wp-admin/admin-post.php?action=acc_export');
  ok(!(await anon.text()).includes('consent_id'), 'export not available when logged out');
  await login(t.page, BASE);
  const noNonce = await t.page.request.get(BASE + 'wp-admin/admin-post.php?action=acc_export');
  ok(noNonce.status() === 403 || !(await noNonce.text()).includes('consent_id'), 'export refused without a valid nonce');
  await t.page.goto(BASE + 'wp-admin/options-general.php?page=agency-cookie-consent#log');
  ok(await t.page.isVisible('#acc-tab-log'), 'Consent log tab shows');
  const table = await t.page.textContent('.acc-log-table');
  ok(table.includes('feedfacecafebeef') && table.includes('1111222233334444'), 'recent records listed');
  ok((await t.page.textContent('.acc-log-stats')).includes('50%'), 'summary shows share who allowed analytics');
  await t.page.fill('#acc-log-search', 'feedfacecafebeef');
  await Promise.all([t.page.waitForNavigation(), t.page.click('#acc-log-search-go')]);
  const found = await t.page.textContent('.acc-log-table');
  ok(found.includes('feedfacecafebeef') && !found.includes('1111222233334444'), 'search by consent ID works');
  await t.page.screenshot({ path: path.join(process.env.SHOTS_DIR || path.join(__dirname, '..', 'screenshots'), 'shot-log.png'), fullPage: true });
  const href = await t.page.getAttribute('a[href*="action=acc_export&"]', 'href');
  const csv = await (await t.page.request.get(href)).text();
  ok(csv.startsWith('record_id,consent_id,created_at_utc') && csv.includes('feedfacecafebeef'), 'CSV export works for admins');
  await t.page.click('[data-acc-tab="tracking"]');
  await t.page.selectOption('#acc_analytics_mode', 'optout');
  await t.page.waitForTimeout(200);
  ok((await t.page.textContent('#acc-prev-message')).includes('switch analytics off'), 'admin preview switches to opt-out wording');
  await t.page.uncheck('#acc_show_marketing');
  await t.page.selectOption('#acc_optout_buttons', 'ok');
  await t.page.waitForTimeout(200);
  ok(!(await t.page.isVisible('#acc-prev-reject')) && (await t.page.textContent('#acc-prev-accept')) === 'OK', 'admin preview shows OK and Manage preferences');
  ok(t.errors.length === 0, 'no admin JS errors ' + t.errors.join('|'));

  /* ---------- Opt-out notice: OK + Manage preferences ---------- */
  reset({ analytics_mode: 'optout', show_marketing: 0, optout_buttons: 'ok', ok_label: 'Got it' });
  helper('clear');
  t = await fresh();
  await t.page.goto(BASE, { waitUntil: 'networkidle' });
  const btns = await t.page.$$eval('#acc-banner .acc__actions .acc__btn', bs => bs.filter(b => b.offsetParent !== null).map(b => b.getAttribute('data-acc') + ':' + b.textContent));
  ok(JSON.stringify(btns) === JSON.stringify(['manage:Manage preferences', 'ok:Got it']), 'notice: only Manage preferences and OK shown ' + JSON.stringify(btns));
  const look = await t.page.evaluate(() => ['ok', 'manage'].map(k => getComputedStyle(document.querySelector('#acc-banner [data-acc="' + k + '"]')).backgroundColor));
  ok(look[0] !== 'rgba(0, 0, 0, 0)' && look[1] === 'rgba(0, 0, 0, 0)', 'notice: OK is the only coloured button');
  ok(t.hits.some(u => u.includes('gtag/js')), 'notice: GA4 runs before any click');
  await t.page.click('[data-acc="manage"]');
  ok(await t.page.isChecked('#acc-cat-analytics'), 'notice: Analytics switched on by default in preferences (ICO example)');
  ok(!(await t.page.isVisible('[data-acc="ok"]')) && (await t.page.textContent('[data-acc="manage"]')) === 'Save preferences', 'notice: with preferences open, Save preferences is the only action');
  await t.ctx.close();
  // OK keeps analytics on, never marketing or embeds.
  t = await fresh();
  await t.page.goto(BASE, { waitUntil: 'networkidle' });
  await t.page.click('[data-acc="ok"]');
  await t.page.waitForTimeout(800);
  const cok = await cookie(t.ctx);
  ok(cok && cok.a === true && cok.m === false, 'notice: OK stores analytics on, marketing off');
  ok(!t.hits.some(u => u.includes('facebook')), 'notice: OK does not load the Meta pixel');
  ok(!(await t.page.getAttribute('#yt', 'src')), 'notice: OK does not load YouTube embeds');
  ok(!(await t.page.isVisible('#acc-banner')), 'notice: banner closes after OK');
  r = rows();
  ok(r.length === 1 && r[0].method === 'ok' && r[0].analytics == 1 && r[0].marketing == 0, 'notice: OK recorded in the log');
  await t.ctx.close();
  // Global Privacy Control still counts as an objection, even after OK.
  t = await fresh({ gpc: true });
  t.hits.length = 0;
  await t.page.goto(BASE, { waitUntil: 'networkidle' });
  await t.page.click('[data-acc="ok"]');
  await t.page.waitForTimeout(800);
  const cg = await cookie(t.ctx);
  ok(cg && cg.a === false && !t.hits.some(u => u.includes('gtag/js')), 'notice: GPC browsers stay opted out after OK');
  await t.ctx.close();
  // Falls back to three buttons when marketing is on, or in opt-in mode.
  for (const o of [{ analytics_mode: 'optout', show_marketing: 1, optout_buttons: 'ok' }, { analytics_mode: 'consent', show_marketing: 0, optout_buttons: 'ok' }]) {
    reset(o);
    t = await fresh();
    await t.page.goto(BASE, { waitUntil: 'networkidle' });
    const b3 = await t.page.$$eval('#acc-banner .acc__actions .acc__btn', bs => bs.map(b => b.getAttribute('data-acc')));
    ok(JSON.stringify(b3) === JSON.stringify(['reject', 'manage', 'accept']), 'notice ignored (' + o.analytics_mode + ', marketing ' + o.show_marketing + '): three buttons shown');
    await t.ctx.close();
  }
  // Forged "ok" log calls can't claim marketing consent beyond what the cookie says; method must be known.
  const bad = await post({ consent_id: 'abcdefabcdefabcd', analytics: '1', marketing: '0', version: '1', method: 'nonsense', text_hash: '' });
  ok(bad.status >= 400, 'log endpoint still rejects unknown methods');

  await browser.close();
  reset({});
  helper('clear');
  console.log(failures ? failures + ' FAILURE(S)' : 'ALL PASSED');
  process.exit(failures ? 1 : 0);
})();

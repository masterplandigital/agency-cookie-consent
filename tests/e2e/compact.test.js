// Test-only: compact phone layout.
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const path = require('path');
const BASE = process.env.WP_BASE || 'http://127.0.0.1:8899/';
const SHOTS = process.env.SHOTS_DIR || path.join(__dirname, '..', 'screenshots');
require('fs').mkdirSync(SHOTS, { recursive: true });
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };
const reset = o => execFileSync('php', [path.join(__dirname, '..', 'reset.php'), JSON.stringify(o || {})], { env: process.env });
const PHONE = { width: 390, height: 844 };

(async () => {
  const browser = await chromium.launch(process.env.CHROME_PATH ? { executablePath: process.env.CHROME_PATH, args: ['--no-sandbox'] } : {});
  const fresh = async vp => {
    const ctx = await browser.newContext({ viewport: vp || PHONE, isMobile: !!(vp ? false : true), hasTouch: !vp });
    await ctx.route(/googletagmanager\.com|facebook\.net|youtube|vimeo|google\.com\/maps|hs-scripts|booking\.example/, r => r.fulfill({ status: 200, contentType: 'application/javascript', body: '' }));
    const page = await ctx.newPage();
    const errors = [];
    page.on('pageerror', e => errors.push(e.message));
    return { ctx, page, errors };
  };
  const rect = (page, sel) => page.$eval(sel, e => { const r = e.getBoundingClientRect(); const s = getComputedStyle(e); return { top: Math.round(r.top), left: Math.round(r.left), w: Math.round(r.width), h: Math.round(r.height), bg: s.backgroundColor, fs: s.fontSize, deco: s.textDecorationLine, border: s.borderTopColor }; });

  const logo = BASE + 'wp-includes/images/w-logo-blue.png';

  // Full layout on a phone (compact off) for comparison.
  reset({ mobile_compact: 0, logo_url: logo });
  let t = await fresh();
  await t.page.goto(BASE, { waitUntil: 'networkidle' });
  const fullH = (await rect(t.page, '#acc-banner')).h;
  await t.page.screenshot({ path: path.join(SHOTS, 'shot-phone-before.png') });
  await t.ctx.close();

  // Compact layout (default).
  reset({ logo_url: logo, privacy_url: BASE + '?page_id=2' });
  t = await fresh();
  await t.page.goto(BASE, { waitUntil: 'networkidle' });
  ok(await t.page.$eval('#acc-banner', e => e.classList.contains('acc--is-compact')), 'phone: compact layout switched on');
  ok(await t.page.isVisible('.acc__msg-short') && !(await t.page.isVisible('.acc__msg-full')), 'phone: short message shown instead of the full one');
  ok(!(await t.page.isVisible('.acc__logo')), 'phone: logo hidden');
  ok(await t.page.isVisible('#acc-banner .acc__link'), 'phone: policy link still shown');
  const b = await rect(t.page, '#acc-banner');
  const rej = await rect(t.page, '[data-acc="reject"]');
  const acc = await rect(t.page, '[data-acc="accept"]');
  const man = await rect(t.page, '[data-acc="manage"]');
  ok(rej.top === acc.top && rej.w === acc.w && rej.h === acc.h && rej.bg === acc.bg && rej.fs === acc.fs, 'phone: Essentials only and Accept all side by side, identical size and colour');
  ok(man.top > acc.top && man.deco.includes('underline'), 'phone: Manage preferences is a text link underneath');
  ok(b.h <= PHONE.height * 0.3, 'phone: banner takes ' + Math.round(100 * b.h / PHONE.height) + '% of the screen (was ' + Math.round(100 * fullH / PHONE.height) + '%)');
  await t.page.screenshot({ path: path.join(SHOTS, 'shot-phone-after.png') });
  await t.page.tap('[data-acc="manage"]');
  ok(await t.page.isVisible('#acc-prefs'), 'phone: preferences open');
  const save = await rect(t.page, '[data-acc="manage"]');
  ok(!save.deco.includes('underline') && save.h >= 44, 'phone: "Save preferences" is a full button once preferences are open');
  await t.page.screenshot({ path: path.join(SHOTS, 'shot-phone-prefs.png') });
  await t.page.tap('[data-acc="accept"]');
  ok(!(await t.page.isVisible('#acc-banner')), 'phone: choosing still works');
  ok(t.errors.length === 0, 'no JS errors ' + t.errors.join('|'));
  await t.ctx.close();

  // Desktop is unchanged, and resizing switches live.
  t = await fresh({ width: 1280, height: 800 });
  await t.page.goto(BASE, { waitUntil: 'networkidle' });
  ok(await t.page.isVisible('.acc__msg-full') && !(await t.page.isVisible('.acc__msg-short')) && await t.page.isVisible('.acc__logo'), 'desktop: full message and logo as before');
  await t.page.setViewportSize(PHONE);
  await t.page.waitForTimeout(200);
  ok(await t.page.$eval('#acc-banner', e => e.classList.contains('acc--is-compact')), 'switches to compact when the window narrows');
  await t.ctx.close();

  // Opt-out mode uses its own short message.
  reset({ analytics_mode: 'optout' });
  t = await fresh();
  await t.page.goto(BASE, { waitUntil: 'networkidle' });
  ok((await t.page.textContent('.acc__msg-short')).includes('switch analytics off'), 'phone, opt-out mode: short opt-out message');
  await t.ctx.close();

  // Admin phone preview.
  reset({});
  t = await fresh({ width: 1500, height: 1000 });
  await t.page.goto(BASE + 'wp-login.php');
  await t.page.fill('#user_login', 'admin');
  await t.page.fill('#user_pass', 'adminpass');
  await Promise.all([t.page.waitForNavigation(), t.page.click('#wp-submit')]);
  await t.page.goto(BASE + 'wp-admin/options-general.php?page=agency-cookie-consent#behaviour');
  await t.page.click('[data-acc-device="phone"]');
  ok(await t.page.$eval('#acc-preview-stage', e => e.classList.contains('is-phone')) && await t.page.$eval('#acc-banner', e => e.classList.contains('acc--is-compact')), 'admin: Phone button shows the compact layout in the preview');
  await t.page.uncheck('#acc_mobile_compact');
  ok(!(await t.page.$eval('#acc-banner', e => e.classList.contains('acc--is-compact'))), 'admin: preview follows the compact setting');
  await t.page.check('#acc_mobile_compact');
  await t.page.locator('.acc-admin__preview').screenshot({ path: path.join(SHOTS, 'shot-admin-phone-preview.png') });
  ok(t.errors.length === 0, 'no admin JS errors ' + t.errors.join('|'));
  await t.ctx.close();

  await browser.close();
  reset({});
  console.log(failures ? failures + ' FAILURE(S)' : 'ALL PASSED');
  process.exit(failures ? 1 : 0);
})();

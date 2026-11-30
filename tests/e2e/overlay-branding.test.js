// Test-only: overlay / require-choice, modal layout, branding, essentials-only, admin live preview.
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const BASE = process.env.WP_BASE || 'http://127.0.0.1:8899/';
const path = require('path');
const login = require('./login');
const SHOTS = process.env.SHOTS_DIR || path.join(__dirname, '..', 'screenshots');
require('fs').mkdirSync(SHOTS, { recursive: true });
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };
const reset = o => execFileSync('php', [path.join(__dirname, '..', 'reset.php'), JSON.stringify(o || {})]);

(async () => {
  const browser = await chromium.launch(process.env.CHROME_PATH ? { executablePath: process.env.CHROME_PATH, args: ['--no-sandbox'] } : {});
  const fresh = async vp => {
    const ctx = await browser.newContext({ viewport: vp || { width: 1280, height: 800 } });
    const hits = [];
    await ctx.route(/googletagmanager\.com|facebook\.net/, r => { hits.push(r.request().url()); r.fulfill({ status: 200, contentType: 'application/javascript', body: '' }); });
    const page = await ctx.newPage();
    const errors = [];
    page.on('pageerror', e => errors.push(e.message));
    return { ctx, page, hits, errors };
  };

  // Brand settings + require choice + essentials only.
  reset({
    require_choice: 1, position: 'modal', reject_label: 'Essentials only',
    colour_primary: '#ffcc00', colour_bg: '#111827', colour_text: '#f9fafb', button_radius: 40, banner_radius: 0,
    font_mode: 'custom', font_custom: 'Georgia, serif', logo_url: BASE + 'wp-includes/images/w-logo-blue.png', logo_height: 40,
    custom_css: '#acc-banner .acc__title{text-transform:uppercase}</style><script>alert(1)</script>@import url(https://evil.example/x.css);',
    privacy_url: BASE + '?page_id=2', overlay_opacity: 60
  });
  let t = await fresh();
  await t.page.goto(BASE, { waitUntil: 'networkidle' });
  ok(await t.page.isVisible('#acc-overlay'), 'grey overlay shown on first visit');
  ok(await t.page.evaluate(() => getComputedStyle(document.getElementById('acc-overlay')).backgroundColor) === 'rgba(0, 0, 0, 0.6)', 'overlay strength applied');
  ok(await t.page.evaluate(() => document.documentElement.classList.contains('acc-locked') && getComputedStyle(document.body).overflow === 'hidden'), 'page scrolling locked');
  ok(await t.page.evaluate(() => document.activeElement.id === 'acc-banner'), 'focus moved into the dialog');
  ok(await t.page.getAttribute('#acc-banner', 'aria-modal') === 'true', 'aria-modal=true while blocking');
  // Try to use the site behind the overlay.
  let blocked = true;
  try { await t.page.click('#footer-cookie-link', { timeout: 1500, force: false }); blocked = false; } catch (e) { /* expected */ }
  ok(blocked, 'links behind the overlay cannot be clicked');
  for (let i = 0; i < 8; i++) { await t.page.keyboard.press('Tab'); }
  ok(await t.page.evaluate(() => !!document.activeElement.closest('#acc-banner') || document.activeElement === document.body), 'Tab key stays inside the banner');
  await t.page.keyboard.press('Escape');
  ok(await t.page.isVisible('#acc-banner'), 'Escape does not dismiss without a choice');
  ok(await t.page.textContent('[data-acc="reject"]') === 'Essentials only', '"Essentials only" button shown');
  const look = await t.page.evaluate(() => {
    const b = document.getElementById('acc-banner'), btn = b.querySelector('[data-acc="accept"]'), title = b.querySelector('.acc__title');
    const r = b.getBoundingClientRect();
    return { bg: getComputedStyle(b).backgroundColor, radius: getComputedStyle(b).borderRadius, btnBg: getComputedStyle(btn).backgroundColor,
      btnColor: getComputedStyle(btn).color, btnRadius: getComputedStyle(btn).borderTopLeftRadius, font: getComputedStyle(b).fontFamily,
      upper: getComputedStyle(title).textTransform, logo: !!b.querySelector('img.acc__logo'), centred: Math.abs((r.left + r.right) / 2 - innerWidth / 2) < 2 && Math.abs((r.top + r.bottom) / 2 - innerHeight / 2) < 2 };
  });
  ok(look.bg === 'rgb(17, 24, 39)' && look.btnBg === 'rgb(255, 204, 0)' && look.btnColor === 'rgb(0, 0, 0)', 'brand colours applied, button text auto-contrasted ' + JSON.stringify([look.bg, look.btnBg, look.btnColor]));
  ok(look.btnRadius === '40px' && look.radius === '0px', 'corner settings applied');
  ok(look.font.startsWith('Georgia'), 'custom font applied: ' + look.font);
  ok(look.upper === 'uppercase', 'custom CSS applied');
  ok(look.logo, 'logo shown');
  ok(look.centred, 'modal is centred');
  const inline = await t.page.$eval('#acc-inline-css', s => s.textContent);
  ok(!/<|@import|evil\.example/i.test(inline), 'custom CSS cannot inject HTML or @import');
  ok(t.hits.length === 0, 'no trackers while waiting');
  await t.page.screenshot({ path: path.join(SHOTS, 'shot-overlay.png') });
  await t.page.setViewportSize({ width: 390, height: 844 });
  await t.page.screenshot({ path: path.join(SHOTS, 'shot-overlay-mobile.png') });
  await t.page.setViewportSize({ width: 1280, height: 800 });

  await t.page.click('[data-acc="reject"]');
  await t.page.waitForTimeout(500);
  ok(!(await t.page.isVisible('#acc-overlay')) && !(await t.page.evaluate(() => document.documentElement.classList.contains('acc-locked'))), 'Essentials only removes overlay and unlocks page');
  ok(await t.page.evaluate(() => !document.querySelector('[inert]')), 'site is interactive again');
  ok(t.hits.length === 0, 'Essentials only loads no trackers');
  await t.page.click('#footer-cookie-link');
  ok(await t.page.isVisible('#acc-prefs') && await t.page.isVisible('#acc-overlay'), 're-opening the centred box shows the overlay again');
  await t.page.keyboard.press('Escape');
  ok(!(await t.page.isVisible('#acc-banner')) && !(await t.page.isVisible('#acc-overlay')), 'Escape closes once a choice exists');
  ok(t.errors.length === 0, 'no JS errors ' + t.errors.join('|'));
  await t.ctx.close();

  // Policy page is readable without the overlay.
  t = await fresh();
  await t.page.goto(BASE + '?page_id=2', { waitUntil: 'networkidle' });
  ok(await t.page.isVisible('#acc-banner') && !(await t.page.isVisible('#acc-overlay')), 'policy page: banner shown but page not blocked');
  await t.ctx.close();

  // Require choice with the bottom bar layout.
  reset({ require_choice: 1, position: 'bar' });
  t = await fresh();
  await t.page.goto(BASE, { waitUntil: 'networkidle' });
  ok(await t.page.isVisible('#acc-overlay'), 'bar layout + require choice also blocks');
  await t.page.click('[data-acc="accept"]');
  await t.page.waitForTimeout(1200);
  ok(t.hits.some(u => u.includes('gtag/js')), 'accept still loads GA4');
  await t.page.click('#acc-fab');
  ok(!(await t.page.isVisible('#acc-overlay')), 'reopening a bar after choosing does not block');
  await t.ctx.close();

  // Outline style keeps Accept and Reject identical.
  reset({ button_style: 'outline' });
  t = await fresh();
  await t.page.goto(BASE, { waitUntil: 'networkidle' });
  const st = await t.page.$$eval('#acc-banner [data-acc="accept"], #acc-banner [data-acc="reject"]', bs => bs.map(b => { const s = getComputedStyle(b); return s.backgroundColor + s.color + s.borderColor; }));
  ok(st[0] === st[1], 'outline style: Accept and Reject identical');
  await t.ctx.close();

  // "Only Accept coloured": honoured in opt-out mode, ignored in opt-in mode.
  const btnLook = async (page) => page.evaluate(() => ['accept', 'reject'].map(k => { const b = document.querySelector('#acc-banner [data-acc="' + k + '"]'); const s = getComputedStyle(b); return { bg: s.backgroundColor, w: Math.round(b.getBoundingClientRect().width), h: Math.round(b.getBoundingClientRect().height), border: s.borderTopWidth + s.borderTopStyle }; }));
  reset({ button_style: 'accept', analytics_mode: 'optout' });
  t = await fresh();
  await t.page.goto(BASE, { waitUntil: 'networkidle' });
  let bl = await btnLook(t.page);
  ok(bl[0].bg !== 'rgba(0, 0, 0, 0)' && bl[1].bg === 'rgba(0, 0, 0, 0)', 'opt-out + accept-only: only Accept is filled ' + JSON.stringify(bl));
  ok(bl[1].border === '2pxsolid' && bl[1].h === bl[0].h, 'opt-out + accept-only: Reject is a visible outlined button of the same height');
  await t.page.screenshot({ path: path.join(SHOTS, 'shot-accept-only.png') });
  await t.ctx.close();
  reset({ button_style: 'accept', analytics_mode: 'consent' });
  t = await fresh();
  await t.page.goto(BASE, { waitUntil: 'networkidle' });
  bl = await btnLook(t.page);
  ok(bl[0].bg === bl[1].bg && bl[0].bg !== 'rgba(0, 0, 0, 0)', 'opt-in mode ignores accept-only: both filled ' + JSON.stringify(bl));
  await t.ctx.close();

  // Admin live preview.
  reset({});
  t = await fresh({ width: 1500, height: 1000 });
  await login(t.page, BASE);
  await t.page.goto(BASE + 'wp-admin/options-general.php?page=agency-cookie-consent#design');
  ok(await t.page.isVisible('#acc-tab-design') && !(await t.page.isVisible('#acc-tab-tracking')), 'tabs work');
  await t.page.fill('#acc_button_radius', '30');
  await t.page.evaluate(() => jQuery('#acc_colour_primary').wpColorPicker('color', '#0a7d3b'));
  await t.page.click('[data-acc-tab="text"]');
  await t.page.click('#acc-essentials');
  await t.page.click('[data-acc-tab="behaviour"]');
  await t.page.selectOption('#acc_position', 'modal');
  await t.page.waitForTimeout(300);
  const prev = await t.page.evaluate(() => { const b = document.querySelector('#acc-prev-accept'); return [getComputedStyle(b).borderTopLeftRadius, getComputedStyle(b).backgroundColor, document.querySelector('#acc-prev-reject').textContent, !document.getElementById('acc-overlay').hidden]; });
  ok(prev[0] === '30px' && prev[1] === 'rgb(10, 125, 59)' && prev[2] === 'Essentials only' && prev[3], 'live preview updates instantly ' + JSON.stringify(prev));
  await t.page.click('[data-acc-tab="design"]');
  await t.page.screenshot({ path: path.join(SHOTS, 'shot-admin-design.png') });
  await Promise.all([t.page.waitForNavigation(), t.page.click('#submit')]);
  ok(t.page.url().endsWith('#design') && await t.page.isVisible('#acc-tab-design'), 'returns to the same tab after saving');
  ok(await t.page.inputValue('#acc_reject_label') === 'Essentials only' && await t.page.inputValue('#acc_position') === 'modal', 'settings saved');
  ok(t.errors.length === 0, 'no admin JS errors ' + t.errors.join('|'));

  await browser.close();
  reset({});
  console.log(failures ? failures + ' FAILURE(S)' : 'ALL PASSED');
  process.exit(failures ? 1 : 0);
})();

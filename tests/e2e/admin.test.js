// Test-only: admin save through the real form, optional GA4 tag, re-consent on version bump.
const { chromium } = require('playwright');
const BASE = process.env.WP_BASE || 'http://127.0.0.1:8899/';
const path = require('path');
const SHOTS = process.env.SHOTS_DIR || path.join(__dirname, '..', 'screenshots');
require('fs').mkdirSync(SHOTS, { recursive: true });
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

(async () => {
  const browser = await chromium.launch(process.env.CHROME_PATH ? { executablePath: process.env.CHROME_PATH, args: ['--no-sandbox'] } : {});
  const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
  const hits = [];
  await ctx.route(/googletagmanager\.com|facebook\.net/, r => { hits.push(r.request().url()); r.fulfill({ status: 200, contentType: 'application/javascript', body: '' }); });
  const page = await ctx.newPage();

  // Visitor accepts under version 1.
  await page.goto(BASE, { waitUntil: 'networkidle' });
  await page.click('[data-acc="accept"]');

  // Admin logs in and saves via the real settings form.
  await page.goto(BASE + 'wp-login.php');
  await page.fill('#user_login', 'admin');
  await page.fill('#user_pass', 'adminpass');
  await Promise.all([page.waitForNavigation(), page.click('#wp-submit')]);
  await page.goto(BASE + 'wp-admin/options-general.php?page=agency-cookie-consent');
  await page.fill('#acc_ga4_id', 'G-OPTIONAL1');
  await page.click('[data-acc-tab="text"]');
  await page.fill('#acc_title', 'Cookies on Test Site');
  await page.click('[data-acc-tab="behaviour"]');
  await page.check('input[name="acc_settings[bump_version]"]');
  await Promise.all([page.waitForNavigation(), page.click('#submit')]);
  ok(await page.isVisible('#setting-error-settings_updated, .notice-success, .updated'), 'settings saved through the form');
  ok(await page.inputValue('#acc_consent_version') === '2', 'version is now 2');
  await page.screenshot({ path: path.join(SHOTS, 'shot-admin.png'), fullPage: true });

  // Visitor with a version-1 consent is asked again.
  hits.length = 0;
  await page.goto(BASE, { waitUntil: 'networkidle' });
  ok(await page.isVisible('#acc-banner'), 're-asked after version bump');
  ok(await page.textContent('#acc-title') === 'Cookies on Test Site', 'new heading shown');
  ok(hits.length === 0, 'no trackers until re-consent');
  await page.click('[data-acc="accept"]');
  await page.waitForTimeout(1500);
  ok(hits.some(u => u.includes('id=G-OPTIONAL1')), 'optional GA4 ID tag loads after consent');

  await browser.close();
  console.log(failures ? failures + ' FAILURE(S)' : 'ALL PASSED');
  process.exit(failures ? 1 : 0);
})();

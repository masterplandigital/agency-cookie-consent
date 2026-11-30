// Test-only: embed placeholders, tracker scan, [cookie_list], conflict warning and emergency off switch.
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const path = require('path');
const BASE = process.env.WP_BASE || 'http://127.0.0.1:8899/';
const SHOTS = process.env.SHOTS_DIR || path.join(__dirname, '..', 'screenshots');
require('fs').mkdirSync(SHOTS, { recursive: true });
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };
const php = (...a) => execFileSync('php', a, { env: process.env }).toString().trim();
const reset = o => php(path.join(__dirname, '..', 'reset.php'), JSON.stringify(o || {}));
const helper = (...a) => php(path.join(__dirname, '..', 'log-helper.php'), ...a);

(async () => {
  const browser = await chromium.launch(process.env.CHROME_PATH ? { executablePath: process.env.CHROME_PATH, args: ['--no-sandbox'] } : {});
  const fresh = async () => {
    const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    const hits = [];
    await ctx.route(/youtube(-nocookie)?\.com|vimeo\.com|google\.com\/maps|googletagmanager\.com|facebook\.net|hs-scripts\.com|booking\.example\.org/, r => { hits.push(r.request().url()); r.fulfill({ status: 200, contentType: r.request().resourceType() === 'script' ? 'application/javascript' : 'text/html', body: r.request().resourceType() === 'script' ? '' : '<html><body>embed</body></html>' }); });
    const page = await ctx.newPage();
    const errors = [];
    page.on('pageerror', e => errors.push(e.message));
    return { ctx, page, hits, errors };
  };
  const embedHits = hits => hits.filter(u => /youtube|vimeo|google\.com\/maps/.test(u));

  /* ---------- Embeds ---------- */
  reset({});
  let t = await fresh();
  await t.page.goto(BASE, { waitUntil: 'networkidle' });
  const before = await t.page.$$eval('#yt, #map, #vimeo', fs => fs.map(f => f.getAttribute('src')));
  ok(embedHits(t.hits).length === 0 && before.every(x => !x), 'no YouTube, Vimeo or Maps requests before consent');
  const yt = t.page.frameLocator('#yt');
  ok((await yt.locator('p').textContent()).includes('hosted by YouTube'), 'YouTube placeholder explains who hosts the video');
  ok((await t.page.frameLocator('#map').locator('button').textContent()) === 'Load map', 'Maps placeholder offers "Load map"');
  ok((await t.page.frameLocator('#vimeo').locator('button').textContent()) === 'Load video', 'lazy-loaded Vimeo embed is caught too');
  const box = await t.page.locator('#yt').boundingBox();
  ok(t.hits.some(u => u.includes('booking.example.org')), 'unrelated iframes are left alone');
  await t.page.locator('#acc-banner [data-acc="reject"]').click();
  await t.page.screenshot({ path: path.join(SHOTS, 'shot-embed-placeholder.png') });
  await yt.locator('#acc-load').click();
  await t.page.waitForTimeout(600);
  const ytSrc = await t.page.getAttribute('#yt', 'src');
  ok(ytSrc && ytSrc.startsWith('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ'), 'clicking "Load video" loads that video in privacy-enhanced mode');
  const others = await t.page.$$eval('#map, #vimeo', fs => fs.map(f => [f.getAttribute('src'), f.hasAttribute('data-acc-src')]));
  ok(others.every(x => !x[0] && x[1]) && !t.hits.some(u => u.includes('vimeo') || u.includes('maps')), 'only the clicked embed loads');
  await t.page.frameLocator('#map').locator('#acc-settings').click();
  ok(await t.page.isVisible('#acc-prefs'), '"Cookie settings" inside a placeholder opens the preferences');
  await t.page.keyboard.press('Escape');
  ok(t.errors.length === 0, 'no JS errors ' + t.errors.join('|'));
  await t.ctx.close();

  t = await fresh();
  await t.page.goto(BASE, { waitUntil: 'networkidle' });
  await t.page.click('[data-acc="accept"]');
  await t.page.waitForTimeout(1000);
  // Check what the plugin controls (each iframe gets its real address back), not network timing:
  // browsers deliberately delay off-screen iframes marked loading="lazy".
  const srcs = () => t.page.$$eval('#yt, #map, #vimeo', fs => fs.map(f => [f.getAttribute('src') || '', f.hasAttribute('srcdoc'), f.hasAttribute('data-acc-src')]));
  let s1 = await srcs();
  ok(s1[0][0].startsWith('https://www.youtube.com/embed/') && s1[1][0].includes('google.com/maps') && s1[2][0].includes('player.vimeo.com') && s1.every(x => !x[1] && !x[2]), 'accepting marketing loads all embeds normally');
  await t.page.reload({ waitUntil: 'networkidle' });
  s1 = await srcs();
  ok(s1.every(x => x[0].startsWith('https://') && !x[1] && !x[2]), 'return visit with marketing consent: embeds load straight away');
  await t.ctx.close();

  reset({ block_embeds: 0 });
  t = await fresh();
  await t.page.goto(BASE, { waitUntil: 'networkidle' });
  ok(t.hits.some(u => u.includes('youtube.com/embed')), 'embed blocking can be switched off per site');
  const normalBox = await t.page.locator('#yt').boundingBox();
  ok(box && normalBox && Math.round(box.width) === Math.round(normalBox.width) && Math.round(box.height) === Math.round(normalBox.height), 'placeholder is exactly the size of the real embed, so the layout does not move (' + Math.round(box.width) + 'x' + Math.round(box.height) + ')');
  await t.ctx.close();
  reset({});

  /* ---------- Tracker scan ---------- */
  const scan = JSON.parse(helper('scan'));
  const items = Object.values(scan.items);
  const find = (kind, name) => items.find(i => i.kind === kind && i.name.includes(name));
  ok(scan.pages.length >= 1 && scan.errors.length === 0, 'scan loaded the site\'s own pages (' + scan.pages.length + ')');
  ok(scan.pages.every(u => u.startsWith(BASE)), 'scan only visits this site');
  ok(find('script', 'Google Analytics 4') && find('script', 'Google Analytics 4').status === 'blocked', 'scan: GA4 reported as held until consent');
  ok(find('script', 'Meta Pixel') && find('script', 'Meta Pixel').status === 'blocked', 'scan: Meta Pixel reported as held until consent');
  ok(find('script', 'HubSpot') && find('script', 'HubSpot').status === 'unblocked', 'scan: unblocked HubSpot tracking flagged as needing attention');
  ok(find('embed', 'YouTube embed') && find('embed', 'YouTube embed').status === 'blocked', 'scan: YouTube embed reported as held');
  ok(find('embed', 'booking.example.org') && find('embed', 'booking.example.org').status === 'check', 'scan: unknown iframe flagged to check');
  ok(find('embed', 'Elementor video') && find('embed', 'Elementor video').status === 'unblocked', 'scan: Elementor video widget without image overlay flagged');
  ok(find('cookie', 'fake_plugin_cookie') && find('cookie', 'fake_plugin_cookie').status === 'check', 'scan: cookie set by the server before consent flagged');
  ok(find('script', 'Google Tag Manager') && /acc_consent_update/.test(find('script', 'Google Tag Manager').advice), 'scan: GTM advice about tags inside the container');

  /* ---------- Cookie list ---------- */
  reset({ custom_cookies: "marketing | __tawkuuid | Tawk.to | Remembers live chat visitors | 6 months\nbogus line\nanalytics | <script>x</script> | Evil | x | y" });
  const policy = helper('policy-page');
  t = await fresh();
  await t.page.goto(policy, { waitUntil: 'networkidle' });
  const list = await t.page.textContent('.acc-cookie-list');
  ok(list.includes('acc_consent') && list.includes('180 days'), 'cookie list: plugin\'s own cookie with the real duration');
  ok(list.includes('_ga') && list.includes('Google Analytics'), 'cookie list: GA4 cookies from the scan');
  ok(list.includes('_fbp') && list.includes('YSC') && list.includes('NID') && list.includes('vuid'), 'cookie list: Meta, YouTube, Maps and Vimeo cookies');
  ok(list.includes('__hstc'), 'cookie list: HubSpot cookies detected by the scan');
  ok(list.includes('__tawkuuid') && list.includes('Tawk.to'), 'cookie list: custom cookie added by hand');
  ok(!(await t.page.content()).includes('<script>x</script>'), 'cookie list: HTML in custom lines cannot get through');
  ok((await t.page.locator('.acc-cookie-list a[href="#cookie-settings"]').count()) === 1, 'cookie list: includes a "Cookie settings" link');
  await t.page.locator('.acc-cookie-list').screenshot({ path: path.join(SHOTS, 'shot-cookie-list.png') });
  await t.ctx.close();
  reset({});

  /* ---------- Admin: scan tab + conflict warning ---------- */
  helper('stub-conflict', 'on');
  t = await fresh();
  await t.page.goto(BASE + 'wp-login.php');
  await t.page.fill('#user_login', 'admin');
  await t.page.fill('#user_pass', 'adminpass');
  await Promise.all([t.page.waitForNavigation(), t.page.click('#wp-submit')]);
  await t.page.goto(BASE + 'wp-admin/options-general.php?page=agency-cookie-consent#scan');
  ok((await t.page.textContent('.acc-conflict-notice')).includes('Cookie Notice'), 'warning shown while another cookie plugin is active');
  ok(await t.page.isVisible('#acc-tab-scan'), 'Scan & cookie list tab shows');
  await Promise.all([t.page.waitForURL(/#scan/, { timeout: 90000 }), t.page.click('#acc-run-scan')]);
  const scanText = await t.page.textContent('#acc-tab-scan');
  ok(/items? needs? attention/.test(scanText) && scanText.includes('HubSpot'), 'scan runs from the admin and lists problems first');
  await t.page.screenshot({ path: path.join(SHOTS, 'shot-scan.png'), fullPage: true });
  const noNonce = await t.page.request.get(BASE + 'wp-admin/admin-post.php?action=acc_scan');
  ok(noNonce.status() === 403 || !(await noNonce.text()).includes('Last scan'), 'scan refused without a valid nonce');
  helper('stub-conflict', 'off');
  await t.page.reload();
  ok((await t.page.locator('.acc-conflict-notice').count()) === 0, 'warning disappears once the other plugin is deactivated');
  ok(t.errors.length === 0, 'no admin JS errors ' + t.errors.join('|'));
  await t.ctx.close();

  /* ---------- Emergency off switch ---------- */
  helper('kill-switch', 'on');
  t = await fresh();
  await t.page.goto(BASE, { waitUntil: 'networkidle' });
  ok((await t.page.locator('#acc-banner').count()) === 0 && (await t.page.locator('script[data-acc-category]').count()) === 0, 'ACC_DISABLE switches the whole plugin off');
  helper('kill-switch', 'off');
  await t.page.reload({ waitUntil: 'networkidle' });
  ok(await t.page.isVisible('#acc-banner'), 'removing ACC_DISABLE switches it back on');
  await t.ctx.close();

  await browser.close();
  reset({});
  helper('clear-scan');
  console.log(failures ? failures + ' FAILURE(S)' : 'ALL PASSED');
  process.exit(failures ? 1 : 0);
})();

// Test-only: log in to wp-admin, retrying once if the test server stalls.
module.exports = async function login(page, base) {
  for (let attempt = 1; attempt <= 2; attempt++) {
    try {
      await page.goto(base + 'wp-login.php', { waitUntil: 'domcontentloaded' });
      await page.fill('#user_login', 'admin');
      await page.fill('#user_pass', 'adminpass');
      await Promise.all([page.waitForURL(/wp-admin/, { waitUntil: 'domcontentloaded', timeout: 30000 }), page.click('#wp-submit')]);
      return;
    } catch (e) {
      if (attempt === 2) { throw e; }
      console.log('(login slow, retrying)');
    }
  }
};

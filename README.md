# Agency Cookie Consent

Self-hosted UK GDPR / PECR cookie consent plugin for client WordPress sites. It blocks GA4, GTM and the Meta Pixel until consent and supports Google Consent Mode v2.

- `agency-cookie-consent/`: the plugin (this folder is what goes in the zip)
- `tests/`: unit, security and browser tests, plus a throwaway WordPress setup
- `.github/workflows/ci.yml`: automatic security scans and tests on every change
- `SECURITY.md`: security design, change checklist, release process
- `build.sh`: builds `dist/agency-cookie-consent-<version>.zip` and a checksum

## Put it on GitHub (one-off)

1. Create a **private** repository and push this folder to it.
2. The checks run automatically. Look at the **Actions** tab.
3. Before each release, check the latest run in the Actions tab is green. On GitHub Pro or Team you can also protect `main` (see `SECURITY.md`).

## Run the tests on your own machine

Needs PHP 8+ with `pdo_sqlite`, Node 20+ and `curl`.

```bash
npm install --no-save playwright@1 && npx playwright install chromium
bash tests/setup-wp.sh     # WordPress on http://127.0.0.1:8899 (admin / adminpass)
bash tests/run-all.sh      # unit + browser tests; screenshots go to tests/screenshots
```

## Build a release

```bash
bash build.sh
```

Upload the zip from `dist/` through WP Umbrella or **Plugins → Add New → Upload**.

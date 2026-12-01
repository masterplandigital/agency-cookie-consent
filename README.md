# Agency Cookie Consent

Self-hosted UK GDPR / PECR cookie consent plugin for client WordPress sites. It blocks GA4, GTM and the Meta Pixel until consent and supports Google Consent Mode v2.

- `agency-cookie-consent/`: the plugin (this folder is what goes in the zip)
- `tests/`: unit, security and browser tests, plus a throwaway WordPress setup
- `.github/workflows/ci.yml`: automatic security scans and tests on every change
- `SECURITY.md`: security design, change checklist, release process
- `build.sh`: builds a reproducible `dist/agency-cookie-consent-<version>.zip` and a checksum
- `tools/`: signed release scripts (manifest, signing, verification). See **Releasing** in `SECURITY.md`.
- `.github/workflows/release.yml`: Actions → Release → Run workflow; every check runs, you approve, then it signs and publishes
- `.github/workflows/release-check.yml`: rebuilds each published release from its tag and verifies it

Sites running 1.7.0 or later get signed updates from this repository's releases.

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

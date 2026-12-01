# Security

This plugin runs on every client site, so one weakness would affect all of them. This file explains how it is built to stay safe and how to keep it that way.

## Why the attack surface is small

| Common WordPress risk | This plugin |
|---|---|
| Endpoints that attackers can call | **One**, the consent log (`admin-ajax.php?action=acc_log`). It can only add a row of validated values (a 16-character hex ID, 0/1 flags, a version number, one of three method names). It rejects requests from other websites and is rate limited per visitor (60 per 10 minutes, keyed on a salted hash of the IP, which is never stored) and per site (3,000 per hour). The table is capped at 250,000 rows and pruned daily. The worst an attacker can do is add fake rows up to those limits. |
| Database queries (SQL injection) | Only on the plugin's own log table. Every query is prepared with placeholders (`%i`, `%s`, `%d`), and the insert goes through `$wpdb->insert`. Settings use the WordPress Settings API. |
| Personal data in the log | **None by design.** No IP address, user agent or name is stored, so a leak would expose only random IDs and yes/no choices. |
| File uploads or writes | **None.** The logo is picked from the Media Library and saved as a URL. |
| Third-party libraries (supply-chain attacks) | **None.** No Composer or npm packages ship in the plugin. |
| External calls / remote updates | **None to other servers.** The tracker scan only fetches this site's own pages (same host, checked before every request) and only when an administrator starts it with a valid nonce. The plugin never contacts any other server, and updates are uploaded by you. |
| Emergency stop | `define( 'ACC_DISABLE', true );` in `wp-config.php` switches the banner, blocking and logging off without logging in to the site. |
| Stored XSS via settings | Every field is validated on save (hex colours, integers, allow-listed options, plain text, http/https URLs, a restricted font list). The banner is built with `textContent`, never `innerHTML`. Custom CSS has HTML, `@import` and script-in-CSS tricks removed, and only users with `unfiltered_html` can change it. |
| Settings changed by the wrong person | Requires `manage_options`, and nonces are checked by `options.php`. |

## Automatic checks (GitHub Actions)

Every push, pull request and Monday morning, `.github/workflows/ci.yml` runs:

1. **PHP syntax** on PHP 7.4 to 8.4.
2. **PHPCS with WordPress Coding Standards**: escaping, sanitising, nonces, SQL and dangerous functions.
3. **WordPress.org Plugin Check**: the official tool the WordPress.org review team uses.
4. **Semgrep**: PHP, JavaScript and leaked-secret security rules.
5. **Browser tests** on a fresh WordPress install: no trackers before consent, correct loading after it, withdrawal, overlay focus trapping, the admin form and malicious input in settings.

The weekly run catches breakage caused by new WordPress releases even when the code hasn't changed.

Only release a version whose run shows green in the **Actions** tab.

- **Before every release:** check the Actions run for that commit is green before the new version reaches any client site.
- **Branch protection:** the `main` branch can't be force-pushed or deleted, so published history can't be rewritten.
- **Several people pushing changes:** upgrade to GitHub Pro or Team. Then go to **Settings → Branches → Add rule for `main`**, require pull requests and require the status checks to pass, so nobody can skip them.

## Rules for every change

- [ ] Everything printed is escaped (`esc_html`, `esc_attr`, `esc_url`, `wp_json_encode`).
- [ ] Every new setting is validated in `ACC_Settings::sanitize()`, using an allow-list or type, not a block-list.
- [ ] No new `$_GET` / `$_POST` / AJAX / REST handlers without a capability check **and** a nonce. The only exception is the public consent-log endpoint, which must keep strict validation and rate limits, and its tests.
- [ ] No new third-party libraries or external requests.
- [ ] Front-end JavaScript uses `textContent` / `setAttribute`, never `innerHTML` with settings.
- [ ] A test is added for any new setting that reaches the page.
- [ ] Bump the version in `agency-cookie-consent.php` and add a `readme.txt` changelog entry.

## Releasing (signed updates)

Sites with 1.7.0 or later find new versions themselves and show them on the Plugins screen and in WP Umbrella. Nothing installs on its own: an admin chooses when.

How a release is trusted:
- The plugin's `Update URI` header means WordPress only asks this repository for updates, never WordPress.org, so a same-named plugin elsewhere can't replace it.
- Each release has `update.json` (version, download address, SHA-256 of the zip) and `update.json.sig`, an Ed25519 signature. Sites only trust signatures from the public key built into the plugin.
- The private key is a GitHub secret in the **release** environment. Only the release workflow on `main` can use it, and only after Masterplan Digital approves that run. Nobody can read a GitHub secret back once saved; a backup copy is kept in a password manager.
- Before WordPress installs anything, the plugin downloads the zip itself and refuses it unless its SHA-256 matches the signed manifest. The download address must be this repository's own release for that exact version.
- Builds are reproducible. The **Release check** workflow rebuilds every published release from its tag and checks it is byte-identical to what sites download and that the signature verifies.

The weak point is the GitHub account: someone who took it over could approve a release. Keep two-factor authentication and the passkey on it.

Steps:
1. Bump the version in `agency-cookie-consent.php` (header and `ACC_VERSION`) and `readme.txt` (Stable tag and a changelog entry). Push to `main` and wait for a green run.
2. On GitHub: **Actions → Release → Run workflow** (branch `main`).
3. The workflow runs every check again, then waits. Approve it (the run → **Review deployments** → tick **release** → **Approve and deploy**). It then builds, signs and verifies the release, creates the `v` tag and publishes it, and finally downloads the published files and checks them again.
4. Update the Masterplan Digital site first, then roll out to client sites from WP Umbrella.

If the key is ever leaked: make a new one (`tools/keygen.sh`), replace the secret and the public key in `ACC_Updater::PUBLIC_KEYS`, and install that version on each site by zip upload, since sites only trust keys built into the version they're running.

## Things automation can't do

- **Vulnerability databases won't cover this plugin.** WP Umbrella, Patchstack and Wordfence only warn about publicly listed plugins. Your own checks above are the safety net.
- **An independent review is worth paying for once.** Before relying on this across dozens of client sites, consider a one-off code audit (for example from Patchstack or WPScan's auditing service), and another after any major change.
- **The repository is public.** It holds no secrets, client data or site settings, and the plugin's security doesn't depend on the code being hidden. Every WordPress.org plugin works the same way. GitHub secret scanning with push protection is on, so a credential can't be pushed by mistake.
- **Two-factor authentication** for everyone with write access. Whoever can push code can change what runs on every client site.

## If a problem is found

1. Fix it on a branch and add a test that reproduces it.
2. Release a patched version and roll it out to every site the same day using WP Umbrella's bulk upload.
3. If it could have exposed visitor data, check whether the clients need to be told.

## Reporting a vulnerability

Please report security problems privately through GitHub: the repository's **Security** tab → **Report a vulnerability**. Please don't open a public issue.

=== Agency Cookie Consent ===
Requires at least: 6.3
Requires PHP: 7.4
Stable tag: 1.7.0
Tested up to: 7.1.5
License: GPL-2.0-or-later

Developed by Masterplan Digital - https://www.masterplandigital.co.uk/

Self-hosted cookie consent for UK GDPR / PECR. Holds Google Analytics 4, Google Tag Manager and Meta Pixel back until the visitor opts in, with Google Consent Mode v2.

== What it does ==

* Shows a banner with equal-weight "Accept all" and "Reject all" (or "Essentials only") buttons and a "Manage preferences" panel (Necessary / Analytics / Marketing). Nothing is pre-ticked.
* Brand styling with a live preview: logo, colours, font, text size, button style, corner rounding, border, shadow, plus optional custom CSS.
* Four layouts (bottom bar, bottom-left box, bottom-right box, centred box) and an optional "Require a choice" mode that greys out the site until the visitor picks an option. The policy page always stays readable.
* Finds the tracking code already on the site (theme, Rank Math, header/footer plugins, PixelYourSite, Meta's plugin, GTM) and stops it running until that category is accepted. Your existing GA4 code stays where it is.
* Sends Google Consent Mode v2 signals: everything defaults to "denied", then an update is sent when the visitor chooses, before any Google tag runs.
* Removes <noscript> tracking pixels, because visitors without JavaScript cannot consent.
* Visitors can change their mind at any time with the floating cookie button, the [cookie_settings] shortcode or any link to #cookie-settings. If they withdraw consent, the _ga, _fbp and similar cookies are deleted.
* Remembers the choice in one first-party cookie (acc_consent) for 180 days by default. Raise the "Consent version" to ask everyone again.
* Google Analytics opt-in or opt-out mode, set per site (see below).
* Consent log: each choice is recorded in this site's own database as evidence, together with the exact banner wording shown. It can be searched by consent ID and exported to CSV.
* Safe with page caching: every visitor gets the same HTML, and the decision happens in the browser.
* Makes no external requests and sends no data anywhere. All settings are sanitised and the banner never renders HTML from settings.

== Rolling it out to a client site ==

1. Upload the zip (Plugins > Add New > Upload, or through WP Umbrella) and activate it.
2. Deactivate Cookie Notice, or any other consent plugin, so visitors don't see two banners.
3. Go to Settings > Cookie Consent:
   * Leave "Hold existing tracking until consent" ticked.
   * Leave the GA4 / Meta ID fields blank if that site already has GA4 / Meta installed. Fill them in only for a site with no tracking yet.
   * Design tab: add the client's logo and brand colours, then watch the live preview. "Use the website's own font" picks up the brand font automatically.
   * Text tab: click 'Use "Essentials only"' if you prefer that wording, and check that the policy link points to the right page.
   * Behaviour tab: choose the layout, and tick "Require a choice" for the grey-overlay style.
   * Tracking tab: choose the Google Analytics mode (opt-in is the safe default; see below before choosing opt-out).
   * Consent log tab: leave logging on. 365 days' retention is sensible.
   * Scan & cookie list tab: click "Scan this site now" and fix anything marked "Needs attention". Put [cookie_list] on the cookie policy page.
   * Add a "Cookie settings" link to the footer (see below).
   * To reuse your wording and design, copy the Export box from a finished site and paste it into Import. Site-specific IDs are never copied.
4. Purge the page cache (WP Rocket, LiteSpeed, host cache, Cloudflare).
5. Test in a private window with DevTools > Network filtered to "google|facebook":
   * Before choosing: no requests to googletagmanager.com or facebook.net.
   * After "Accept all": gtag/js, then collect requests.
   * In GA4 Realtime / DebugView: your visit appears only after accepting.

== Optimisation plugins ==

If a site uses "Delay JavaScript" or "Combine JS" (WP Rocket, LiteSpeed, Autoptimize, Perfmatters), exclude these:
  agency-cookie-consent/assets/acc.js
  acc-consent-defaults
  data-acc-category
Scripts marked type="text/plain" are normally ignored by these tools, but excluding them keeps the order guaranteed.

== Google Tag Manager ==

If a site loads GA4 through a GTM container, the whole container waits for Analytics consent. Ads tags inside GTM still follow Consent Mode, so they stay restricted unless Marketing is accepted.

GTM receives a dataLayer event, acc_consent_update, on every page once the visitor has chosen, and again whenever they change their choice. It carries acc_analytics and acc_marketing (true/false). Use it for triggers, for example "Custom Event = acc_consent_update, acc_marketing equals true" for a Meta or LinkedIn tag inside GTM.

Moving from another cookie plugin? Check the GTM container and the site's head code for anything tied to the old plugin:
* Triggers listening for the old plugin's event (for example cookie_consent_update): change them to acc_consent_update.
* Consent Mode code that reads the old plugin's cookie (for example cookie_notice_accepted): remove it. This plugin sets Consent Mode itself.

== Other trackers ==

Hotjar, Microsoft Clarity, LinkedIn, TikTok, Pinterest, Bing and Google Ads are blocked by default. Add anything else under "Extra scripts to block", one per line, for example:
  marketing: static.ads-twitter.com
  analytics: plausible.io

== Phones ==

On screens 640px wide or less, the banner switches to a compact layout (Behaviour tab → "Compact layout on phones", on by default): a one or two-line message, no logo, "Essentials only" and "Accept all" side by side at the same size, and "Manage preferences" as a text link underneath. It covers about a quarter of the screen instead of half. Edit the short wording on the Text tab, and use the Phone button above the live preview to check it.

== "Cookie settings" link in the footer ==

Any of these reopens the cookie preferences:
* WordPress menu: Appearance → Menus → Custom Links, URL #cookie-settings, text "Cookie settings".
* Elementor: any Button, Text or Icon List link set to #cookie-settings.
* Shortcode: [cookie_settings] or [cookie_settings label="Manage cookies"].
* The floating cookie button (Behaviour tab).
* Footer links left over from Cookie Notice (class cn-revoke-cookie), Complianz, CookieYes, Cookiebot, Borlabs or GDPR Cookie Compliance also work, with no changes needed.

== Videos and maps ==

YouTube, Vimeo and Google Maps iframes (including lazy-loaded ones) are held back until the visitor accepts marketing cookies. Until then each one shows a notice with "Load video" / "Load map". Clicking loads just that embed, using YouTube's privacy-enhanced mode and Vimeo's "do not track" option. The notice is shown inside the original iframe, so page layouts don't move.

Elementor's own video widget builds the player with JavaScript, so it can't be held back this way. The scan flags it. In each Elementor video widget turn on "Image overlay" and, for YouTube, "Privacy mode"; the video then only loads when the visitor clicks play.

== Tracker scan ==

Scan & cookie list tab → "Scan this site now". The plugin loads the home page and up to four linked pages as a new visitor and lists every third-party script, embed, tracking pixel and server cookie, problems first:
* Needs attention: a known tracker or embed loading before consent, another cookie banner, or an Elementor video widget without image overlay.
* Check: something the plugin doesn't recognise. Find out whether it sets cookies; block it under Extra scripts if it does.
* Held until consent / For information: nothing to do.
The scan only sees the HTML each page sends. Tags added later by JavaScript (for example inside Google Tag Manager) and cookies set by JavaScript won't appear. Run it after setting up each site and after adding new plugins or tracking.

== Cookie list ==

Put [cookie_list] on the cookie or privacy policy page. It lists the cookies the site uses, grouped as necessary, analytics and marketing, based on the last scan and the settings. Add anything it can't detect under "Extra cookies for the list". Cookie durations are the providers' usual settings and can change, so check them against the providers' documentation once a year.

== Another cookie plugin ==

If Cookie Notice, CookieYes, Complianz, Cookiebot or another consent plugin is still active, a warning appears on the Dashboard, Plugins screen and these settings until it's deactivated.

== Updates ==

From 1.7.0, new versions show on the Plugins screen and in WP Umbrella. Each release is signed by Masterplan Digital; the plugin checks the signature and the zip's checksum before WordPress installs anything, and ignores anything unsigned or altered. Nothing updates on its own unless the site adds define( 'ACC_ALLOW_AUTO_UPDATES', true ); to wp-config.php. The settings screen shows the installed version and the latest signed release.

== Emergency off switch ==

If an update ever causes a problem, add define( 'ACC_DISABLE', true ); to wp-config.php (or ask the host to). The banner, blocking and logging switch off straight away. Remove the line to switch them back on.

== For developers ==

window.accConsent.get()             // current choice or null
window.accConsent.has('analytics')  // true / false
window.accConsent.open()            // open preferences
document.addEventListener('acc:consent', e => console.log(e.detail));
Add data-acc-skip to a <script> tag to stop it being blocked.

== Compliance note ==

The plugin gives you the technical controls the ICO expects: prior consent, equal choice, granular categories, easy withdrawal and re-consent. Each client still needs an accurate cookie / privacy policy listing the cookies used. This is not legal advice.

== "Require a choice" and the law ==

A banner that blocks the page until the visitor chooses is fine, as long as rejecting is as easy as accepting, which this plugin enforces. What the ICO objects to is a "cookie wall", where visitors can only get in by accepting. Don't use custom CSS to hide or shrink the Reject / Essentials only button.

== Google Analytics opt-out mode ==

In opt-out mode, GA4 runs from the first page view. The banner says analytics is on and lets visitors switch it off at any time. If they do, GA4 stops, its cookies are deleted and it stays off. Marketing cookies always stay opt-in. Browsers that send Global Privacy Control are treated as opted out.

This relies on the UK "statistical purposes" exception added to PECR by the Data (Use and Access) Act 2025, explained in the ICO's storage and access technologies guidance of April 2026. Only use it on a site where:
1. GA4 Admin → Data collection: Google signals is OFF.
2. GA4 Admin → Data sharing settings: all Google sharing options are OFF.
3. GA4 has no Google Ads or other product links.
4. GA4 is used only to understand how the site is used, so it can be improved.
5. The cookie / privacy policy names Google Analytics, says why it is used and how to switch it off.
The plugin also switches off Google signals and ad personalisation in the tag itself. The ICO has not ruled on GA4 by name, so get legal sign-off before relying on this.

Opt-out banner buttons (Tracking tab): either Reject / Manage preferences / Accept, or just "OK" and "Manage preferences". The second follows the ICO's own example of a simple way to object: Analytics is switched on in the preferences, and visitors can switch it off there at any time (or later from the footer link or cookie button). OK only keeps analytics on: it never switches on marketing cookies, and videos and maps stay click-to-load. It is only used when Marketing is switched off; otherwise the banner shows all three buttons, because consent needs an equally easy way to say no. Say in the banner message where to switch analytics off, for example "You can switch it off at any time in Manage preferences".

== Consent log ==

* Stored in this site's own database (table wp_acc_consent_log). Nothing is sent anywhere else.
* Each record: random consent ID, analytics yes/no, marketing yes/no, how the choice was made, consent version, date/time (UTC) and a code linking to the exact banner wording shown.
* No IP addresses, browser details or names.
* Visitors can see their consent ID under "Manage preferences", so a query about their choice can be matched to a record.
* Records are deleted automatically after the retention period (365 days by default).
* Settings → Privacy offers suggested privacy policy wording that describes the log.
* If a site is behind Cloudflare without real visitor IPs restored, many visitors can share one IP. The per-visitor limit (60 per 10 minutes) could then drop some records on very busy sites. Most hosts restore real IPs, so check this if a busy site's log looks short.
* Uninstalling the plugin deletes the table and all records. Download the CSV first if you need to keep them.

== Changelog ==

= 1.7.0 =
* Updates from GitHub: new versions appear on the Plugins screen and in WP Umbrella like any other plugin. Every release is signed (only after Masterplan Digital approves it) and its zip is checked against the signed checksum before WordPress installs it; anything unsigned or altered is refused.
* Automatic background updates stay off for this plugin, so an admin chooses when to update (a site can opt in with define( 'ACC_ALLOW_AUTO_UPDATES', true ) in wp-config.php).
* The settings screen shows the installed version and the latest signed release.

= 1.6.0 =
* New "OK and Manage preferences" banner for opt-out mode (Tracking tab → Opt-out banner buttons), following the ICO's example of a simple way to object. OK keeps analytics on only; marketing and embeds still need consent. Visitors with Global Privacy Control stay opted out. The consent log records these choices as "OK (analytics on)".
* Plugin author is now Masterplan Digital.

= 1.4.2 =
* "Cookie settings" links left over from other consent plugins (Cookie Notice, Complianz, CookieYes, Cookiebot, Borlabs, GDPR Cookie Compliance) now open this plugin's preferences, so existing footer links keep working after switching.

= 1.4.1 =
* Sends the acc_consent_update event to Google Tag Manager on every page for visitors who have chosen (and in opt-out mode), so GTM triggers on it work for returning visitors.
* Removes analytics and ad cookies left over from a previous banner when a visitor chooses Essentials only.
* Clears WP Rocket, LiteSpeed, W3 Total Cache, WP Super Cache, SiteGround, WP Fastest Cache, Breeze and Hummingbird page caches automatically after saving settings.
* "Settings imported" message no longer shows twice.

= 1.4.0 =
* Compact layout on phones, with its own short message and a Phone view in the live preview.
* Automatic button text colour prefers white whenever it meets WCAG AA contrast.

= 1.3.0 =
* YouTube, Vimeo and Google Maps embeds held back until consent, with click-to-load notices that keep the page layout.
* Tracker scan of the site's own pages, listing anything loading before consent.
* [cookie_list] shortcode for the cookie policy, built from the scan, with extra cookies added by hand.
* Warning when another cookie consent plugin is active.
* Emergency off switch (ACC_DISABLE).
* Centred box: buttons size to their labels.

= 1.2.0 =
* Google Analytics opt-out mode (UK statistical-purposes exception), with Google signals and ad personalisation forced off. Global Privacy Control is respected.
* Consent log with banner wording history, search by consent ID, CSV export, automatic retention clean-up and abuse protection.
* Visitors can see their consent ID in preferences.
* Suggested privacy policy wording under Settings → Privacy.

= 1.1.0 =
* Brand styling: logo, colours, fonts, text size, button style, corners, border, shadow, custom CSS, with a live preview and tabbed settings.
* Centred box layout and "Require a choice" overlay with focus trapping and scroll lock. The policy page stays readable.
* "Essentials only" wording for the reject button.
* Fix: the policy link is hidden when no policy URL is set.

= 1.0.0 =
* First release.

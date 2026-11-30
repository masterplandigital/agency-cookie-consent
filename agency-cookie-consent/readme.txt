=== Agency Cookie Consent ===
Requires at least: 6.3
Requires PHP: 7.4
Stable tag: 1.2.0
License: GPL-2.0-or-later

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

If a site loads GA4 through a GTM container, the whole container waits for Analytics consent. Ads tags inside GTM still follow Consent Mode, so they stay restricted unless Marketing is accepted. GTM also receives a dataLayer event "acc_consent_update" with acc_analytics / acc_marketing values for triggers.

== Other trackers ==

Hotjar, Microsoft Clarity, LinkedIn, TikTok, Pinterest, Bing and Google Ads are blocked by default. Add anything else under "Extra scripts to block", one per line, for example:
  marketing: static.ads-twitter.com
  analytics: plausible.io

== Not covered automatically ==

Embedded iframes (YouTube, Google Maps, Vimeo) and Google reCAPTCHA can set their own cookies. Use privacy-enhanced embeds (youtube-nocookie.com) or list them in the site's cookie policy.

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

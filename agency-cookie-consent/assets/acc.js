/*! Agency Cookie Consent 1.4.2 | GPL-2.0-or-later */
(function () {
	'use strict';

	var C = window.accConfig;
	if (!C || !document.body) { return; }

	var COOKIE = 'acc_consent';
	var T = C.text || {};
	var root, prefs, fab, overlay, analyticsBox, marketingBox, lastFocus, idLine;
	var inerted = [];

	/* ---------------- consent storage ---------------- */

	function read() {
		try {
			var m = document.cookie.match(/(?:^|; )acc_consent=([^;]*)/);
			if (!m) { return null; }
			var c = JSON.parse(decodeURIComponent(m[1]));
			if (c && c.v === C.version) { return c; }
		} catch (e) { /* ignore malformed cookie */ }
		return null;
	}

	function write(a, m) {
		var prev = read();
		var c = {
			v: C.version,
			a: !!a,
			m: !!(m && C.showMarketing),
			t: new Date().toISOString(),
			id: prev && prev.id ? prev.id : randomId()
		};
		var exp = new Date(Date.now() + C.expiryDays * 864e5).toUTCString();
		document.cookie = COOKIE + '=' + encodeURIComponent(JSON.stringify(c)) +
			'; expires=' + exp + '; path=/; SameSite=Lax' +
			(location.protocol === 'https:' ? '; Secure' : '');
		return c;
	}

	// Browsers sending Global Privacy Control are treated as having opted out.
	function gpc() { return navigator.globalPrivacyControl === true; }

	// What applies before the visitor has chosen: nothing in opt-in mode;
	// analytics (unless GPC) in opt-out mode. Marketing is always off by default.
	function defaults() {
		return { v: C.version, a: !!C.optOut && !gpc(), m: false, implicit: true };
	}

	// The visitor's stored choice, or the defaults if they have not chosen yet.
	function current() { return read() || defaults(); }

	function randomId() {
		var b = new Uint8Array(8);
		(window.crypto || window.msCrypto).getRandomValues(b);
		return Array.prototype.map.call(b, function (x) { return ('0' + x.toString(16)).slice(-2); }).join('');
	}

	/* ---------------- Google Consent Mode + script activation ---------------- */

	function gtagUpdate(c) {
		if (typeof window.gtag !== 'function') { return; }
		var a = c.a ? 'granted' : 'denied';
		var k = c.m ? 'granted' : 'denied';
		window.gtag('consent', 'update', {
			analytics_storage: a, ad_storage: k, ad_user_data: k, ad_personalization: k
		});
	}

	function allowed(c, cat) {
		return (cat === 'analytics' && c.a) || (cat === 'marketing' && c.m);
	}

	// Re-create blocked scripts one at a time, in page order, so dependencies hold.
	function activate(c) {
		Array.prototype.forEach.call(document.querySelectorAll('iframe[data-acc-src]'), function (f) {
			if (allowed(c, f.getAttribute('data-acc-category'))) { loadEmbed(f, false); }
		});
		var list = Array.prototype.slice.call(
			document.querySelectorAll('script[type="text/plain"][data-acc-category]')
		).filter(function (el) { return allowed(c, el.getAttribute('data-acc-category')); });

		(function next(i) {
			if (i >= list.length) { return; }
			var old = list[i];
			var s = document.createElement('script');
			var src = old.getAttribute('data-acc-src');
			var type = old.getAttribute('data-acc-type');

			for (var j = 0; j < old.attributes.length; j++) {
				var n = old.attributes[j].name;
				if (n === 'type' || n.indexOf('data-acc-') === 0) { continue; }
				s.setAttribute(n, old.attributes[j].value);
			}
			if (type) { s.type = type; }
			s.setAttribute('data-acc-activated', old.getAttribute('data-acc-category'));

			if (src) {
				var done = false;
				var go = function () { if (!done) { done = true; next(i + 1); } };
				s.async = false;
				s.onload = go;
				s.onerror = go;
				setTimeout(go, 4000); // never let one slow script hold the rest
				s.src = src;
				old.parentNode.replaceChild(s, old);
			} else {
				s.text = old.text;
				old.parentNode.replaceChild(s, old);
				next(i + 1);
			}
		})(0);
	}

	/* ---------------- YouTube / Vimeo / Google Maps embeds ---------------- */

	// Privacy-enhanced address used when a visitor loads one embed by clicking it.
	function privacyEmbedUrl(url) {
		try {
			var u = new URL(url, location.href);
			if (/(^|\.)youtube\.com$/.test(u.hostname)) { u.hostname = 'www.youtube-nocookie.com'; }
			if (u.hostname === 'player.vimeo.com') { u.searchParams.set('dnt', '1'); }
			return u.href;
		} catch (e) { return url; }
	}

	function loadEmbed(f, privacy) {
		var url = f.getAttribute('data-acc-src');
		if (!url) { return; }
		var safe = safeUrl(privacy ? privacyEmbedUrl(url) : url);
		if (!safe) { return; }
		f.setAttribute('data-acc-activated', f.getAttribute('data-acc-category') || 'marketing');
		f.removeAttribute('data-acc-src');
		f.removeAttribute('srcdoc');
		f.src = safe;
	}

	// Wire up the "Load video" button and "Cookie settings" link inside each placeholder.
	function bindEmbeds() {
		Array.prototype.forEach.call(document.querySelectorAll('iframe[data-acc-src]'), function (f) {
			var bind = function () {
				try {
					var d = f.contentDocument;
					if (!d || !f.hasAttribute('data-acc-src')) { return; }
					var b = d.getElementById('acc-load');
					if (b && !b.accBound) {
						b.accBound = true;
						b.addEventListener('click', function () { loadEmbed(f, true); });
					}
					var a = d.getElementById('acc-settings');
					if (a && !a.accBound) {
						a.accBound = true;
						a.addEventListener('click', function (e) { e.preventDefault(); open(true); });
					}
				} catch (e) { /* placeholder not ready yet */ }
			};
			f.addEventListener('load', bind);
			bind();
		});
	}

	// Remove analytics / ad cookies when consent is withdrawn.
	function clearCookies(prefixes) {
		var host = location.hostname;
		var parts = host.split('.');
		var domains = [''];
		for (var i = 0; i < parts.length - 1; i++) {
			var d = parts.slice(i).join('.');
			domains.push('; domain=' + d, '; domain=.' + d);
		}
		document.cookie.split(';').forEach(function (pair) {
			var name = pair.split('=')[0].trim();
			if (!prefixes.some(function (p) { return name.indexOf(p) === 0; })) { return; }
			domains.forEach(function (d) {
				document.cookie = name + '=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/' + d;
			});
		});
	}

	// Tell Google Tag Manager the current consent state. Sent on every page (like most
	// consent tools do) so GTM triggers on this event work for returning visitors too.
	function pushConsentEvent(c, initial) {
		window.dataLayer = window.dataLayer || [];
		window.dataLayer.push({ event: 'acc_consent_update', acc_analytics: !!c.a, acc_marketing: !!c.m, acc_initial: !!initial });
	}

	var ANALYTICS_COOKIES = ['_ga', '_gid', '_gat', '_hj', '_clck', '_clsk'];
	var MARKETING_COOKIES = ['_fbp', '_fbc', '_gcl', '_uet', '_ttp', '_pin'];

	function hasCookie(prefixes) {
		return document.cookie.split(';').some(function (pair) {
			var name = pair.split('=')[0].trim();
			return prefixes.some(function (p) { return name.indexOf(p) === 0; });
		});
	}

	// Remove analytics / ad cookies left over from before (e.g. set under a previous banner).
	function tidyCookies(c) {
		if (!c.a && hasCookie(ANALYTICS_COOKIES)) { clearCookies(ANALYTICS_COOKIES); }
		if (!c.m && hasCookie(MARKETING_COOKIES)) { clearCookies(MARKETING_COOKIES); }
	}

	function apply(c, prev) {
		gtagUpdate(c);
		pushConsentEvent(c, false);
		try {
			document.dispatchEvent(new CustomEvent('acc:consent', { detail: c }));
		} catch (e) { /* old browsers */ }

		var withdrawn = prev && ((prev.a && !c.a) || (prev.m && !c.m));
		if (withdrawn) {
			if (prev.a && !c.a) { clearCookies(ANALYTICS_COOKIES); }
			if (prev.m && !c.m) { clearCookies(MARKETING_COOKIES); }
			// Scripts that already ran cannot be unloaded, so reload cleanly.
			location.reload();
			return;
		}
		tidyCookies(c);
		activate(c);
	}

	// Send the choice to this site's own consent log. sendBeacon survives the
	// page reload that follows a withdrawal, and sends no data to anyone else.
	function logChoice(c, method) {
		if (!C.logUrl) { return; }
		try {
			var fd = new FormData();
			fd.append('action', 'acc_log');
			fd.append('id', c.id);
			fd.append('a', c.a ? '1' : '0');
			fd.append('m', c.m ? '1' : '0');
			fd.append('v', String(c.v));
			fd.append('method', method);
			fd.append('h', C.textHash || '');
			if (navigator.sendBeacon && navigator.sendBeacon(C.logUrl, fd)) { return; }
			if (window.fetch) { fetch(C.logUrl, { method: 'POST', body: fd, keepalive: true, credentials: 'same-origin' }); }
		} catch (e) { /* logging must never break the banner */ }
	}

	function choose(a, m, method) {
		var prev = current();
		var c = write(a, m);
		logChoice(c, method);
		hide();
		apply(c, prev);
	}

	/* ---------------- UI ---------------- */

	function el(tag, attrs, text) {
		var e = document.createElement(tag);
		if (attrs) {
			for (var k in attrs) {
				if (Object.prototype.hasOwnProperty.call(attrs, k)) { e.setAttribute(k, attrs[k]); }
			}
		}
		if (text) { e.textContent = text; }
		return e;
	}

	function safeUrl(u) {
		if (!u || typeof u !== 'string') { return ''; }
		try {
			var p = new URL(u, location.href);
			return (p.protocol === 'https:' || p.protocol === 'http:') ? p.href : '';
		} catch (e) { return ''; }
	}

	function category(id, label, desc, locked) {
		var row = el('div', { 'class': 'acc__cat' });
		var head = el('div', { 'class': 'acc__cat-head' });
		var lab = el('label', { 'class': 'acc__switch', 'for': 'acc-cat-' + id });
		var box = el('input', { type: 'checkbox', id: 'acc-cat-' + id, 'aria-describedby': 'acc-desc-' + id });
		if (locked) { box.checked = true; box.disabled = true; }
		lab.appendChild(box);
		lab.appendChild(el('span', { 'class': 'acc__slider', 'aria-hidden': 'true' }));
		lab.appendChild(el('span', { 'class': 'acc__cat-name' }, label));
		head.appendChild(lab);
		if (locked) { head.appendChild(el('span', { 'class': 'acc__always' }, T.alwaysOn)); }
		row.appendChild(head);
		row.appendChild(el('p', { 'class': 'acc__cat-desc', id: 'acc-desc-' + id }, desc));
		return { row: row, box: box };
	}

	function build() {
		var layout = /^(bar|box-left|box-right|modal)$/.test(C.position) ? C.position : 'bar';
		if (layout === 'modal' && onPolicyPage()) { layout = 'bar'; } // don't cover the policy text
		root = el('div', {
			id: 'acc-banner',
			'class': 'acc acc--' + layout +
				' acc--btn-' + (C.buttonStyle === 'outline' ? 'outline' : 'filled'),
			role: 'dialog',
			'aria-modal': 'false',
			'aria-labelledby': 'acc-title',
			'aria-describedby': 'acc-msg',
			tabindex: '-1',
			hidden: ''
		});
		var inner = el('div', { 'class': 'acc__inner' });
		var logo = safeUrl(C.logoUrl);
		if (logo) { inner.appendChild(el('img', { 'class': 'acc__logo', src: logo, alt: C.siteName || '' })); }
		inner.appendChild(el('p', { 'class': 'acc__title', id: 'acc-title' }, T.title));

		var msg = el('p', { 'class': 'acc__msg', id: 'acc-msg' });
		msg.appendChild(el('span', { 'class': 'acc__msg-full' }, T.message));
		if (C.compact && T.messageShort) { msg.appendChild(el('span', { 'class': 'acc__msg-short' }, T.messageShort)); }
		msg.appendChild(document.createTextNode(' '));
		var url = safeUrl(C.privacyUrl);
		if (url) { msg.appendChild(el('a', { href: url, 'class': 'acc__link' }, T.privacy)); }
		inner.appendChild(msg);

		prefs = el('div', { 'class': 'acc__prefs', id: 'acc-prefs', hidden: '' });
		prefs.appendChild(category('necessary', T.necessary, T.necessaryDesc, true).row);
		var an = category('analytics', T.analytics, T.analyticsDesc, false);
		analyticsBox = an.box;
		prefs.appendChild(an.row);
		if (C.showMarketing) {
			var mk = category('marketing', T.marketing, T.marketingDesc, false);
			marketingBox = mk.box;
			prefs.appendChild(mk.row);
		}
		idLine = el('p', { 'class': 'acc__id', hidden: '' });
		prefs.appendChild(idLine);
		inner.appendChild(prefs);

		var actions = el('div', { 'class': 'acc__actions' });
		var manage = el('button', { type: 'button', 'class': 'acc__btn acc__btn--secondary', 'data-acc': 'manage', 'aria-expanded': 'false', 'aria-controls': 'acc-prefs' }, T.manage);
		if (C.notice) {
			// Opt-out notice: OK keeps analytics on (never marketing); objecting is in Manage preferences.
			root.classList.add('acc--notice');
			actions.appendChild(manage);
			actions.appendChild(el('button', { type: 'button', 'class': 'acc__btn acc__btn--primary', 'data-acc': 'ok' }, T.ok || 'OK'));
		} else {
			actions.appendChild(el('button', { type: 'button', 'class': 'acc__btn acc__btn--primary', 'data-acc': 'reject' }, T.reject));
			actions.appendChild(manage);
			actions.appendChild(el('button', { type: 'button', 'class': 'acc__btn acc__btn--primary', 'data-acc': 'accept' }, T.accept));
		}
		inner.appendChild(actions);
		root.appendChild(inner);

		root.addEventListener('click', function (e) {
			var b = e.target.closest ? e.target.closest('[data-acc]') : null;
			if (!b) { return; }
			var act = b.getAttribute('data-acc');
			if (act === 'accept' && !C.notice) { choose(true, true, 'accept_all'); }
			else if (act === 'ok') { choose(defaults().a, false, 'ok'); } // GPC still counts as an objection
			else if (act === 'reject' && !C.notice) { choose(false, false, 'reject_all'); }
			else if (act === 'manage') {
				if (prefs.hidden) {
					showPrefs(manage);
				} else {
					choose(analyticsBox.checked, marketingBox ? marketingBox.checked : false, 'custom');
				}
			}
		});

		root.addEventListener('keydown', function (e) {
			// Escape only closes when re-opened from "Cookie settings" (a choice already exists).
			if ((e.key === 'Escape' || e.key === 'Esc') && read()) { hide(); }
		});

		overlay = el('div', { id: 'acc-overlay', 'class': 'acc-overlay', hidden: '' });
		overlay.addEventListener('click', function () { if (read()) { hide(); } });

		document.body.insertBefore(root, document.body.firstChild);

		// Compact layout on phones: short message, no logo, main buttons side by side.
		if (C.compact && T.messageShort && window.matchMedia) {
			var mq = window.matchMedia('(max-width: 640px)');
			var setCompact = function () { root.classList.toggle('acc--is-compact', mq.matches); };
			setCompact();
			if (mq.addEventListener) { mq.addEventListener('change', setCompact); } else if (mq.addListener) { mq.addListener(setCompact); }
		}
		document.body.insertBefore(overlay, root);

		if (C.floating) {
			fab = el('button', { type: 'button', id: 'acc-fab', 'class': 'acc-fab acc-fab--' + (C.position === 'box-right' ? 'right' : 'left'), 'aria-label': T.settings, title: T.settings, hidden: '' });
			fab.innerHTML = '<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" focusable="false"><path fill="currentColor" d="M12 2a10 10 0 1 0 10 10 4 4 0 0 1-5-5 4 4 0 0 1-5-5zm-3.5 7a1.5 1.5 0 1 1 0 3 1.5 1.5 0 0 1 0-3zm2 6a1.5 1.5 0 1 1 0 3 1.5 1.5 0 0 1 0-3zm5-1a1 1 0 1 1 0 2 1 1 0 0 1 0-2z"/></svg>';
			fab.addEventListener('click', function () { open(true); });
			document.body.appendChild(fab);
		}
	}

	function showPrefs(manageBtn) {
		var c = current();
		analyticsBox.checked = !!c.a;
		if (marketingBox) { marketingBox.checked = !!c.m; }
		var saved = read();
		if (saved && saved.id) {
			idLine.textContent = T.consentId + ' ';
			idLine.appendChild(el('code', null, saved.id));
			idLine.hidden = false;
		} else {
			idLine.hidden = true;
		}
		prefs.hidden = false;
		root.classList.add('acc--prefs-open');
		manageBtn.textContent = T.save;
		manageBtn.setAttribute('aria-expanded', 'true');
		analyticsBox.focus();
	}

	function onPolicyPage() {
		var u = safeUrl(C.privacyUrl);
		if (!u) { return false; }
		var p = new URL(u);
		var strip = function (x) { return x.replace(/\/+$/, ''); };
		return p.host === location.host && strip(p.pathname) === strip(location.pathname) && p.search === location.search;
	}

	// Grey overlay + make the rest of the page unreachable until a choice is made.
	function lock() {
		overlay.hidden = false;
		root.setAttribute('aria-modal', 'true');
		document.documentElement.classList.add('acc-locked');
		Array.prototype.forEach.call(document.body.children, function (n) {
			if (n === root || n === overlay || n.tagName === 'SCRIPT' || n.hasAttribute('inert')) { return; }
			n.setAttribute('inert', '');
			n.setAttribute('aria-hidden', 'true');
			inerted.push(n);
		});
	}

	function unlock() {
		overlay.hidden = true;
		root.setAttribute('aria-modal', 'false');
		document.documentElement.classList.remove('acc-locked');
		inerted.forEach(function (n) { n.removeAttribute('inert'); n.removeAttribute('aria-hidden'); });
		inerted = [];
	}

	// The policy page must stay readable so visitors can make an informed choice.
	var policyPage = onPolicyPage();

	function needsOverlay() {
		if (policyPage) { return false; }
		if (C.position === 'modal') { return true; }
		return !!C.requireChoice && !read();
	}

	function open(withPrefs) {
		lastFocus = document.activeElement;
		root.hidden = false;
		if (fab) { fab.hidden = true; }
		if (needsOverlay()) { lock(); }
		var manage = root.querySelector('[data-acc="manage"]');
		if (withPrefs) {
			showPrefs(manage);
		} else {
			prefs.hidden = true;
			root.classList.remove('acc--prefs-open');
			manage.textContent = T.manage;
			manage.setAttribute('aria-expanded', 'false');
			if (!overlay.hidden) { root.focus(); }
		}
	}

	function hide() {
		unlock();
		root.hidden = true;
		if (fab) { fab.hidden = false; }
		if (lastFocus && lastFocus.focus && document.contains(lastFocus)) { lastFocus.focus(); }
		lastFocus = null;
	}

	/* ---------------- start ---------------- */

	build();

	// Links to #cookie-settings, or anything with class "acc-open-settings", reopen preferences.
	// Also the "cookie settings" link classes of other consent plugins, so footer links
	// left over from a previous banner (Cookie Notice, Complianz, CookieYes, Cookiebot…) keep working.
	var OPENERS = 'a[href$="#cookie-settings"], .acc-open-settings, .cn-revoke-cookie, .cn-revoke-inline, ' +
		'.cmplz-show-banner, .cmplz-manage-consent, .cky-banner-element, .cli_settings_button, ' +
		'a[href*="javascript:Cookiebot.renew"], .cookiebot-renew, .borlabs-cookie-preference, .moove-gdpr-infobar-settings-btn';
	document.addEventListener('click', function (e) {
		var a = e.target.closest ? e.target.closest(OPENERS) : null;
		if (!a) { return; }
		e.preventDefault();
		open(true);
	});

	var existing = read();
	if (existing) {
		if (fab) { fab.hidden = false; }
		pushConsentEvent(existing, true);
		tidyCookies(existing);
		activate(existing);
	} else {
		// Opt-out mode: analytics runs straight away; the banner explains it and offers the opt-out.
		if (C.optOut) { pushConsentEvent(defaults(), true); activate(defaults()); }
		open(false);
		lastFocus = null;
	}

	bindEmbeds();

	if (location.hash === '#cookie-settings') { open(true); }

	window.accConsent = {
		get: read,
		open: function () { open(true); },
		has: function (cat) { return allowed(current(), cat); }
	};
})();

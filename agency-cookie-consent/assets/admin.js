/* Agency Cookie Consent – settings screen: tabs, colour pickers, logo picker, live preview. */
(function ($) {
	'use strict';

	document.documentElement.classList.add('js');

	var HEX = /^#([0-9a-f]{3}|[0-9a-f]{6})$/i;

	function val(key) {
		var f = document.getElementById('acc_' + key);
		if (!f) { return ''; }
		if (f.type === 'checkbox') { return f.checked; }
		return f.value;
	}
	function hex(key, fallback) { var v = String(val(key)).trim(); return HEX.test(v) ? v : fallback; }
	function int(key, min, max, fallback) {
		var n = parseInt(val(key), 10);
		return isNaN(n) ? fallback : Math.max(min, Math.min(max, n));
	}
	function expand(h) { h = h.replace('#', ''); return h.length === 3 ? h.replace(/(.)/g, '$1$1') : h; }
	function contrast(h) {
		var c = expand(h).match(/../g).map(function (x) {
			x = parseInt(x, 16) / 255;
			return x <= 0.03928 ? x / 12.92 : Math.pow((x + 0.055) / 1.055, 2.4);
		});
		var l = 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2];
		return 1.05 / (l + 0.05) >= 4.5 ? '#ffffff' : '#000000'; // prefer white when it meets WCAG AA
	}
	function setText(id, text) { var e = document.getElementById(id); if (e) { e.textContent = text; } }

	function stageDevice() {
		var b = document.querySelector('.acc-device.is-active');
		return b ? b.getAttribute('data-acc-device') : 'desktop';
	}

	function update() {
		var banner = document.getElementById('acc-banner');
		if (!banner) { return; }
		var primary = hex('colour_primary', '#1f4fd1');
		var text = hex('colour_text', '#1d2327');
		var font = val('font_mode') === 'system' ? 'system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif'
			: (val('font_mode') === 'custom' && val('font_custom').trim()
				? val('font_custom').replace(/[^A-Za-z0-9 ,'"\-]/g, '') + ', system-ui, sans-serif'
				: 'inherit');
		var ov = expand(hex('overlay_colour', '#000000')).match(/../g).map(function (x) { return parseInt(x, 16); });
		var vars = {
			'--acc-primary': primary,
			'--acc-on-primary': hex('colour_button_text', contrast(primary)),
			'--acc-bg': hex('colour_bg', '#ffffff'),
			'--acc-text': text,
			'--acc-link': hex('colour_link', text),
			'--acc-border': hex('colour_border', 'transparent'),
			'--acc-font': font,
			'--acc-size': int('font_size', 12, 22, 15) + 'px',
			'--acc-radius': int('banner_radius', 0, 40, 10) + 'px',
			'--acc-btn-radius': int('button_radius', 0, 40, 6) + 'px',
			'--acc-shadow': val('shadow') ? '0 6px 32px rgba(0,0,0,.22)' : 'none',
			'--acc-logo-h': int('logo_height', 16, 120, 32) + 'px',
			'--acc-overlay': 'rgba(' + ov.join(',') + ',' + (int('overlay_opacity', 0, 95, 50) / 100) + ')'
		};
		var css = '';
		for (var k in vars) { if (Object.prototype.hasOwnProperty.call(vars, k)) { css += k + ':' + vars[k] + ';'; } }
		setText('acc-preview-vars', '#acc-banner,#acc-fab,#acc-overlay{' + css + '}');
		setText('acc-preview-custom', val('custom_css').replace(/</g, '').replace(/@import[^;]*;?/gi, ''));

		var pos = val('position') || 'bar';
		var phone = stageDevice() === 'phone';
		banner.className = 'acc acc--preview acc--' + pos + ' acc--btn-' + (val('button_style') || 'filled') +
			(phone && val('mobile_compact') ? ' acc--is-compact' : '');
		var stage = document.getElementById('acc-preview-stage');
		stage.classList.toggle('is-modal', pos === 'modal');
		stage.classList.toggle('is-phone', phone);
		document.getElementById('acc-overlay').hidden = !(pos === 'modal' || val('require_choice'));

		setText('acc-prev-title', val('title'));
		var optout = val('analytics_mode') === 'optout';
		setText('acc-prev-message', optout ? val('message_optout') : val('message'));
		setText('acc-prev-message-short', optout ? val('message_short_optout') : val('message_short'));
		var notice = optout && !val('show_marketing') && val('optout_buttons') === 'ok';
		setText('acc-prev-accept', notice ? val('ok_label') : val('accept_label'));
		setText('acc-prev-reject', val('reject_label'));
		var rej = document.getElementById('acc-prev-reject');
		if (rej) { rej.hidden = notice; }
		setText('acc-prev-manage', val('manage_label'));
		setText('acc-prev-privacy', val('privacy_label'));

		var logo = document.getElementById('acc-prev-logo');
		var src = String(val('logo_url')).trim();
		if (/^https?:\/\//i.test(src)) { logo.src = src; logo.hidden = false; } else { logo.hidden = true; logo.removeAttribute('src'); }

		setText('acc-opacity-out', int('overlay_opacity', 0, 95, 50) + '%');
	}

	$(function () {
		// Tabs.
		var tabs = $('.acc-tabs [data-acc-tab]');
		function show(id) {
			if (!document.getElementById('acc-tab-' + id)) { id = 'tracking'; }
			tabs.removeClass('nav-tab-active').filter('[data-acc-tab="' + id + '"]').addClass('nav-tab-active');
			$('.acc-tab-panel').removeClass('is-active');
			$('#acc-tab-' + id).addClass('is-active');
		}
		tabs.on('click', function (e) {
			e.preventDefault();
			var id = $(this).data('acc-tab');
			show(id);
			if (history.replaceState) { history.replaceState(null, '', '#' + id); }
		});
		show((location.hash || '#tracking').slice(1));
		// Return to the same tab after saving.
		$('.acc-admin__form').on('submit', function () {
			var ref = $(this).find('input[name="_wp_http_referer"]');
			ref.val(ref.val().split('#')[0] + '#' + ($('.nav-tab-active').data('acc-tab') || 'tracking'));
		});

		// Colour pickers.
		$('.acc-colour').wpColorPicker({
			change: function () { setTimeout(update, 0); },
			clear: function () { setTimeout(update, 0); }
		});

		// Logo picker from the Media Library.
		var frame;
		$('#acc-logo-pick').on('click', function (e) {
			e.preventDefault();
			if (!window.wp || !wp.media) { return; }
			if (!frame) {
				frame = wp.media({ title: 'Choose logo', library: { type: 'image' }, multiple: false });
				frame.on('select', function () {
					var a = frame.state().get('selection').first().toJSON();
					$('#acc_logo_url').val(a.url);
					update();
				});
			}
			frame.open();
		});
		$('#acc-logo-clear').on('click', function () { $('#acc_logo_url').val(''); update(); });

		$('#acc-essentials').on('click', function () { $('#acc_reject_label').val('Essentials only'); update(); });

		// Consent log search: a plain GET filter on this screen.
		function searchLog() {
			var id = String($('#acc-log-search').val()).trim().toLowerCase();
			if (!/^[0-9a-f]{16}$/.test(id)) { $('#acc-log-search').focus(); return; }
			var url = new URL(location.href);
			url.searchParams.set('acc_consent_id', id);
			url.hash = 'log';
			location.href = url.toString();
		}
		$('#acc-log-search-go').on('click', searchLog);
		$('#acc-log-search').on('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); searchLog(); } });

		$('.acc-device').on('click', function () {
			$('.acc-device').removeClass('is-active').attr('aria-pressed', 'false');
			$(this).addClass('is-active').attr('aria-pressed', 'true');
			update();
		});

		$(document).on('input change', '[data-acc-field]', update);
		update();
	});
})(jQuery);

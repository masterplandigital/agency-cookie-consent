<?php
/**
 * Settings: defaults, sanitisation and the admin screen.
 *
 * @package AgencyCookieConsent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ACC_Settings {

	const PAGE = 'agency-cookie-consent';

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_assets' ) );
		add_action( 'update_option_' . ACC_OPTION, array( __CLASS__, 'purge_page_caches' ) );
		add_action( 'add_option_' . ACC_OPTION, array( __CLASS__, 'purge_page_caches' ) );
	}

	/**
	 * Default values. Text is British English and written to meet ICO expectations:
	 * clear purpose, equal choice, nothing pre-ticked.
	 */
	public static function defaults() {
		return array(
			// Tracking.
			'enabled'               => 1,
			'auto_block'            => 1,
			'ga4_id'                => '',
			'meta_pixel_id'         => '',
			'custom_patterns'       => '',
			'show_marketing'        => 1,
			'analytics_mode'        => 'consent',
			'optout_buttons'        => 'three',
			'block_embeds'          => 1,
			'custom_cookies'        => '',
			// Consent log.
			'log_enabled'           => 1,
			'log_retention_days'    => 365,
			// Text.
			'title'                 => 'We value your privacy',
			'message'               => 'We use essential cookies to make this site work. With your permission, we would also like to use analytics cookies to understand how the site is used, and marketing cookies to measure our advertising. Nothing optional is set unless you choose to allow it.',
			'accept_label'          => 'Accept all',
			'ok_label'              => 'OK',
			'reject_label'          => 'Reject all',
			'manage_label'          => 'Manage preferences',
			'save_label'            => 'Save preferences',
			'necessary_desc'        => 'Needed for the site to work, such as remembering your cookie choices. These cannot be switched off.',
			'analytics_desc'        => 'Help us understand how visitors use the site (Google Analytics), so we can improve it.',
			'marketing_desc'        => 'Used to measure and improve our advertising (for example Meta / Facebook).',
			'message_optout'        => 'We use essential cookies to make this site work, and analytics cookies (Google Analytics) to count visits and see how the site is used so we can improve it. Analytics data is only used to improve this site, never for advertising. You can switch analytics off at any time.',
			'analytics_desc_optout' => 'Counts visits and shows how the site is used (Google Analytics), only so we can improve it. Switched on unless you turn it off.',
			'message_short'         => 'We use essential cookies, and with your permission analytics and marketing cookies to improve the site and measure our advertising.',
			'message_short_optout'  => 'We use essential cookies, and analytics cookies to improve the site. You can switch analytics off at any time.',
			'mobile_compact'        => 1,
			'privacy_url'           => '',
			'privacy_label'         => 'Cookie & privacy policy',
			// Design.
			'colour_primary'        => '#1f4fd1',
			'colour_button_text'    => '',
			'colour_bg'             => '#ffffff',
			'colour_text'           => '#1d2327',
			'colour_link'           => '',
			'colour_border'         => '',
			'font_mode'             => 'inherit',
			'font_custom'           => '',
			'font_size'             => 15,
			'button_style'          => 'filled',
			'button_radius'         => 6,
			'banner_radius'         => 10,
			'shadow'                => 1,
			'logo_url'              => '',
			'logo_height'           => 32,
			'custom_css'            => '',
			// Behaviour.
			'position'              => 'bar',
			'require_choice'        => 0,
			'overlay_colour'        => '#000000',
			'overlay_opacity'       => 50,
			'floating_button'       => 1,
			'consent_version'       => 1,
			'expiry_days'           => 180,
		);
	}

	/** Keys that belong to one site only and are never exported or imported. */
	private static function site_specific_keys() {
		return array( 'ga4_id', 'meta_pixel_id', 'analytics_mode' );
	}

	/**
	 * Current settings merged with defaults.
	 */
	public static function get() {
		$saved = get_option( ACC_OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		$settings = array_merge( self::defaults(), $saved );
		if ( '' === $settings['privacy_url'] && function_exists( 'get_privacy_policy_url' ) ) {
			$settings['privacy_url'] = get_privacy_policy_url();
		}
		return $settings;
	}

	public static function register() {
		register_setting(
			'acc_settings_group',
			ACC_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
				'show_in_rest'      => false,
			)
		);
	}

	public static function menu() {
		add_options_page(
			__( 'Cookie Consent', 'agency-cookie-consent' ),
			__( 'Cookie Consent', 'agency-cookie-consent' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	public static function admin_assets( $hook ) {
		if ( 'settings_page_' . self::PAGE !== $hook ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_style( 'acc', ACC_URL . 'assets/acc.css', array(), ACC_VERSION );
		wp_enqueue_style( 'acc-admin', ACC_URL . 'assets/admin.css', array( 'acc' ), ACC_VERSION );
		wp_enqueue_script( 'acc-admin', ACC_URL . 'assets/admin.js', array( 'jquery', 'wp-color-picker' ), ACC_VERSION, true );
	}

	/**
	 * Cached pages contain the banner settings, so clear common page caches after a save.
	 * Each call only runs if that caching plugin is installed.
	 */
	public static function purge_page_caches() {
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain(); // WP Rocket.
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all(); // W3 Total Cache.
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache(); // WP Super Cache.
		}
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache(); // SiteGround Optimizer.
		}
		if ( class_exists( 'WpFastestCache' ) && method_exists( 'WpFastestCache', 'deleteCache' ) ) {
			( new WpFastestCache() )->deleteCache( true ); // WP Fastest Cache.
		}
		do_action( 'litespeed_purge_all' ); // LiteSpeed Cache (no-op if not installed).
		do_action( 'breeze_clear_all_cache' ); // Breeze (Cloudways).
		do_action( 'wphb_clear_page_cache' ); // Hummingbird.
		do_action( 'acc_settings_saved' );
	}

	/* ------------------------------------------------------------------ */
	/* Sanitisation                                                        */
	/* ------------------------------------------------------------------ */

	private static function clamp_int( $value, $min, $max, $fallback ) {
		if ( ! is_numeric( $value ) ) {
			return $fallback;
		}
		return max( $min, min( $max, (int) $value ) );
	}

	/**
	 * Sanitise every field. Unknown keys are dropped.
	 *
	 * @param mixed $input Raw input (already unslashed by options.php).
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();

		// Optional JSON import from another site: imported values replace the form values.
		if ( ! empty( $input['import_json'] ) ) {
			$decoded = json_decode( (string) $input['import_json'], true );
			if ( is_array( $decoded ) ) {
				foreach ( self::site_specific_keys() as $key ) {
					unset( $decoded[ $key ] );
				}
				$input = array_merge( $input, $decoded );
				// WordPress can run this twice on a first save; only say it once.
				if ( ! did_action( 'acc_settings_imported' ) ) {
					add_settings_error( ACC_OPTION, 'acc_imported', __( 'Settings imported. Site-specific GA4 and Meta IDs were left unchanged.', 'agency-cookie-consent' ), 'updated' );
					do_action( 'acc_settings_imported' );
				}
			} else {
				add_settings_error( ACC_OPTION, 'acc_import_failed', __( 'Import failed: that is not valid JSON. No settings were imported.', 'agency-cookie-consent' ) );
			}
		}

		$d   = self::defaults();
		$old = self::get();
		$out = array();

		foreach ( array( 'enabled', 'show_marketing', 'floating_button', 'auto_block', 'shadow', 'require_choice', 'log_enabled', 'block_embeds', 'mobile_compact' ) as $key ) {
			$out[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
		}

		$out['analytics_mode'] = in_array( $input['analytics_mode'] ?? '', array( 'consent', 'optout' ), true ) ? $input['analytics_mode'] : $d['analytics_mode'];
		$out['optout_buttons'] = in_array( $input['optout_buttons'] ?? '', array( 'three', 'ok' ), true ) ? $input['optout_buttons'] : $d['optout_buttons'];
		$out['position']       = in_array( $input['position'] ?? '', array( 'bar', 'box-left', 'box-right', 'modal' ), true ) ? $input['position'] : $d['position'];
		$out['button_style']   = in_array( $input['button_style'] ?? '', array( 'filled', 'outline' ), true ) ? $input['button_style'] : $d['button_style'];
		$out['font_mode']      = in_array( $input['font_mode'] ?? '', array( 'inherit', 'system', 'custom' ), true ) ? $input['font_mode'] : $d['font_mode'];

		foreach ( array( 'title', 'accept_label', 'ok_label', 'reject_label', 'manage_label', 'save_label', 'privacy_label' ) as $key ) {
			$val         = isset( $input[ $key ] ) ? sanitize_text_field( $input[ $key ] ) : '';
			$out[ $key ] = '' !== $val ? mb_substr( $val, 0, 120 ) : $d[ $key ];
		}

		foreach ( array( 'message', 'necessary_desc', 'analytics_desc', 'marketing_desc', 'message_optout', 'analytics_desc_optout' ) as $key ) {
			$val         = isset( $input[ $key ] ) ? sanitize_textarea_field( $input[ $key ] ) : '';
			$out[ $key ] = '' !== $val ? mb_substr( $val, 0, 1000 ) : $d[ $key ];
		}

		$out['privacy_url'] = isset( $input['privacy_url'] ) ? esc_url_raw( trim( $input['privacy_url'] ), array( 'http', 'https' ) ) : '';
		$out['logo_url']    = isset( $input['logo_url'] ) ? esc_url_raw( trim( $input['logo_url'] ), array( 'http', 'https' ) ) : '';

		// Required colours fall back to the default; optional ones may be blank (= automatic).
		foreach ( array( 'colour_primary', 'colour_bg', 'colour_text', 'overlay_colour' ) as $key ) {
			$hex         = isset( $input[ $key ] ) ? sanitize_hex_color( trim( (string) $input[ $key ] ) ) : '';
			$out[ $key ] = $hex ? $hex : $d[ $key ];
		}
		foreach ( array( 'colour_button_text', 'colour_link', 'colour_border' ) as $key ) {
			$hex         = isset( $input[ $key ] ) ? sanitize_hex_color( trim( (string) $input[ $key ] ) ) : '';
			$out[ $key ] = $hex ? $hex : '';
		}

		$out['font_custom']     = self::sanitize_font( $input['font_custom'] ?? '' );
		$out['font_size']       = self::clamp_int( $input['font_size'] ?? null, 12, 22, $d['font_size'] );
		$out['button_radius']   = self::clamp_int( $input['button_radius'] ?? null, 0, 40, $d['button_radius'] );
		$out['banner_radius']   = self::clamp_int( $input['banner_radius'] ?? null, 0, 40, $d['banner_radius'] );
		$out['logo_height']     = self::clamp_int( $input['logo_height'] ?? null, 16, 120, $d['logo_height'] );
		$out['overlay_opacity'] = self::clamp_int( $input['overlay_opacity'] ?? null, 0, 95, $d['overlay_opacity'] );
		$out['expiry_days']     = self::clamp_int( $input['expiry_days'] ?? null, 1, 395, $d['expiry_days'] );

		$version = self::clamp_int( $input['consent_version'] ?? null, 1, 9999, 1 );
		if ( ! empty( $input['bump_version'] ) ) {
			$version = min( 9999, max( 1, (int) $old['consent_version'] ) + 1 );
		}
		$out['consent_version'] = $version;

		// Custom CSS can change how the page looks, so only users trusted with raw HTML may change it.
		if ( current_user_can( 'unfiltered_html' ) ) { // nosemgrep -- reviewed: correct capability for raw CSS.
			$out['custom_css'] = self::sanitize_css( $input['custom_css'] ?? '' );
		} else {
			$out['custom_css'] = $old['custom_css'];
		}

		$ga4 = isset( $input['ga4_id'] ) ? strtoupper( trim( (string) $input['ga4_id'] ) ) : '';
		if ( '' !== $ga4 && ! preg_match( '/^G-[A-Z0-9]{4,20}$/', $ga4 ) ) {
			add_settings_error( ACC_OPTION, 'acc_ga4', __( 'GA4 Measurement ID must look like G-XXXXXXXXXX. It was not saved.', 'agency-cookie-consent' ) );
			$ga4 = $old['ga4_id'];
		}
		$out['ga4_id'] = $ga4;

		$pixel = isset( $input['meta_pixel_id'] ) ? trim( (string) $input['meta_pixel_id'] ) : '';
		if ( '' !== $pixel && ! preg_match( '/^[0-9]{5,20}$/', $pixel ) ) {
			add_settings_error( ACC_OPTION, 'acc_pixel', __( 'Meta Pixel ID must be digits only. It was not saved.', 'agency-cookie-consent' ) );
			$pixel = $old['meta_pixel_id'];
		}
		$out['meta_pixel_id'] = $pixel;

		$out['custom_patterns'] = self::sanitize_patterns( $input['custom_patterns'] ?? '' );

		foreach ( array( 'message_short', 'message_short_optout' ) as $key ) {
			$val         = isset( $input[ $key ] ) ? sanitize_textarea_field( $input[ $key ] ) : '';
			$out[ $key ] = '' !== $val ? mb_substr( $val, 0, 300 ) : $d[ $key ];
		}

		$out['custom_cookies'] = ACC_Cookies::sanitize_custom( $input['custom_cookies'] ?? '' );

		$out['log_retention_days'] = self::clamp_int( $input['log_retention_days'] ?? null, 30, 1825, $d['log_retention_days'] );

		return $out;
	}

	/**
	 * Font family list: letters, digits, spaces, commas, quotes and hyphens only.
	 */
	public static function sanitize_font( $raw ) {
		$font = preg_replace( '/[^A-Za-z0-9 ,\'"\-]/', '', (string) $raw );
		return mb_substr( trim( $font ), 0, 200 );
	}

	/**
	 * Custom CSS: no HTML, no @import (which would load third-party files and leak
	 * visitor IP addresses), no legacy script-in-CSS tricks.
	 */
	public static function sanitize_css( $raw ) {
		$css = wp_strip_all_tags( (string) $raw );
		$css = str_replace( '<', '', $css );
		$css = preg_replace( '/@import\b[^;]*;?/i', '', $css );
		$css = preg_replace( '/expression\s*\(|javascript\s*:|vbscript\s*:|behavior\s*:|-moz-binding/i', '', $css );
		return mb_substr( trim( $css ), 0, 10000 );
	}

	/**
	 * Custom block rules: one per line, "analytics: text" or "marketing: text".
	 * Plain substrings only (never regex), so a typo cannot break or slow the site.
	 */
	public static function sanitize_patterns( $raw ) {
		$lines = preg_split( '/\r\n|\r|\n/', (string) $raw );
		$clean = array();
		foreach ( $lines as $line ) {
			$line = trim( sanitize_text_field( $line ) );
			if ( ! preg_match( '/^(analytics|marketing)\s*:\s*(.{3,200})$/i', $line, $m ) ) {
				continue;
			}
			$clean[] = strtolower( $m[1] ) . ': ' . trim( $m[2] );
			if ( count( $clean ) >= 50 ) {
				break;
			}
		}
		return implode( "\n", array_unique( $clean ) );
	}

	/**
	 * Parsed custom patterns as [ [category, needle], ... ].
	 */
	public static function custom_patterns( $settings ) {
		$rules = array();
		foreach ( preg_split( '/\n/', (string) $settings['custom_patterns'] ) as $line ) {
			if ( preg_match( '/^(analytics|marketing):\s*(.+)$/', trim( $line ), $m ) ) {
				$rules[] = array( $m[1], $m[2] );
			}
		}
		return $rules;
	}

	/**
	 * The wording a visitor actually sees, depending on the analytics mode.
	 * Also used to fingerprint the wording for the consent log.
	 */
	/**
	 * "OK + Manage preferences" banner. Only in opt-out mode with Marketing switched off:
	 * OK is not consent, so it can never switch on marketing cookies or embeds.
	 *
	 * @param array $s Settings.
	 * @return bool
	 */
	public static function notice_mode( $s ) {
		return 'optout' === ( $s['analytics_mode'] ?? '' ) && empty( $s['show_marketing'] ) && 'ok' === ( $s['optout_buttons'] ?? '' );
	}

	public static function banner_text( $s ) {
		$opt_out = 'optout' === $s['analytics_mode'];
		return array(
			'mode'          => $opt_out ? 'optout' : 'consent',
			'title'         => $s['title'],
			'message'       => $opt_out ? $s['message_optout'] : $s['message'],
			'messageShort'  => $s['mobile_compact'] ? ( $opt_out ? $s['message_short_optout'] : $s['message_short'] ) : '',
			'accept'        => $s['accept_label'],
			'ok'            => self::notice_mode( $s ) ? $s['ok_label'] : '',
			'reject'        => self::notice_mode( $s ) ? '' : $s['reject_label'],
			'manage'        => $s['manage_label'],
			'save'          => $s['save_label'],
			'privacy'       => $s['privacy_label'],
			'privacyUrl'    => $s['privacy_url'],
			'necessaryDesc' => $s['necessary_desc'],
			'analyticsDesc' => $opt_out ? $s['analytics_desc_optout'] : $s['analytics_desc'],
			'marketingDesc' => $s['show_marketing'] ? $s['marketing_desc'] : '',
		);
	}

	/* ------------------------------------------------------------------ */
	/* Styling helpers shared by the front end and the admin preview       */
	/* ------------------------------------------------------------------ */

	public static function contrast_text( $hex ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( ! preg_match( '/^[0-9a-f]{6}$/i', $hex ) ) {
			return '#ffffff';
		}
		$rgb = array_map( 'hexdec', str_split( $hex, 2 ) );
		$lum = array_map(
			static function ( $c ) {
				$c = $c / 255;
				return $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
			},
			$rgb
		);
		$l   = 0.2126 * $lum[0] + 0.7152 * $lum[1] + 0.0722 * $lum[2];
		// Prefer white (what most brands use on coloured buttons) whenever it meets WCAG AA (4.5:1).
		return ( 1.05 / ( $l + 0.05 ) ) >= 4.5 ? '#ffffff' : '#000000';
	}

	/**
	 * CSS custom properties for the banner. Every value here has been validated
	 * (hex colours, integers, a restricted font list), so the string is safe to print.
	 */
	public static function css_variables( $s ) {
		if ( 'system' === $s['font_mode'] ) {
			$font = 'system-ui, -apple-system, "Segoe UI", Roboto, Helvetica, Arial, sans-serif';
		} elseif ( 'custom' === $s['font_mode'] && '' !== $s['font_custom'] ) {
			$font = $s['font_custom'] . ', system-ui, sans-serif';
		} else {
			$font = 'inherit';
		}
		$hex = ltrim( sanitize_hex_color( $s['overlay_colour'] ) ? $s['overlay_colour'] : '#000000', '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		$rgb = array_map( 'hexdec', str_split( $hex, 2 ) );

		$vars = array(
			'--acc-primary'    => $s['colour_primary'],
			'--acc-on-primary' => $s['colour_button_text'] ? $s['colour_button_text'] : self::contrast_text( $s['colour_primary'] ),
			'--acc-bg'         => $s['colour_bg'],
			'--acc-text'       => $s['colour_text'],
			'--acc-link'       => $s['colour_link'] ? $s['colour_link'] : $s['colour_text'],
			'--acc-border'     => $s['colour_border'] ? $s['colour_border'] : 'transparent',
			'--acc-font'       => $font,
			'--acc-size'       => (int) $s['font_size'] . 'px',
			'--acc-radius'     => (int) $s['banner_radius'] . 'px',
			'--acc-btn-radius' => (int) $s['button_radius'] . 'px',
			'--acc-shadow'     => $s['shadow'] ? '0 6px 32px rgba(0,0,0,.22)' : 'none',
			'--acc-logo-h'     => (int) $s['logo_height'] . 'px',
			'--acc-overlay'    => sprintf( 'rgba(%d,%d,%d,%s)', (int) $rgb[0], (int) $rgb[1], (int) $rgb[2], number_format( (int) $s['overlay_opacity'] / 100, 2, '.', '' ) ),
		);
		$css  = '';
		foreach ( $vars as $k => $v ) {
			$css .= $k . ':' . $v . ';';
		}
		return '#acc-banner,#acc-fab,#acc-overlay{' . $css . '}';
	}

	/* ------------------------------------------------------------------ */
	/* Admin screen                                                        */
	/* ------------------------------------------------------------------ */

	private static function field_name( $key ) {
		return ACC_OPTION . '[' . $key . ']';
	}

	private static function text( $s, $key, $type = 'text', $css_class = 'regular-text', $extra = array() ) {
		printf(
			'<input type="%1$s" class="%2$s" id="acc_%3$s" name="%4$s" value="%5$s" data-acc-field="%3$s"',
			esc_attr( $type ),
			esc_attr( $css_class ),
			esc_attr( $key ),
			esc_attr( self::field_name( $key ) ),
			esc_attr( $s[ $key ] )
		);
		foreach ( $extra as $k => $v ) {
			echo ' ' . esc_attr( $k ) . '="' . esc_attr( $v ) . '"';
		}
		echo ' />';
	}

	private static function colour( $s, $key, $optional = false ) {
		self::text( $s, $key, 'text', 'acc-colour', $optional ? array( 'data-optional' => '1' ) : array( 'data-default-color' => self::defaults()[ $key ] ) );
	}

	private static function number( $s, $key, $min, $max, $unit = '' ) {
		self::text(
			$s,
			$key,
			'number',
			'small-text',
			array(
				'min' => $min,
				'max' => $max,
			)
		);
		if ( $unit ) {
			echo ' ' . esc_html( $unit );
		}
	}

	private static function textarea( $s, $key, $rows = 3, $css_class = 'large-text' ) {
		printf(
			'<textarea class="%5$s" rows="%1$d" id="acc_%2$s" name="%3$s" data-acc-field="%2$s">%4$s</textarea>',
			(int) $rows,
			esc_attr( $key ),
			esc_attr( self::field_name( $key ) ),
			esc_textarea( $s[ $key ] ),
			esc_attr( $css_class )
		);
	}

	private static function checkbox( $s, $key, $label ) {
		printf(
			'<label><input type="checkbox" id="acc_%4$s" name="%1$s" value="1" data-acc-field="%4$s" %2$s /> %3$s</label>',
			esc_attr( self::field_name( $key ) ),
			checked( 1, (int) $s[ $key ], false ),
			esc_html( $label ),
			esc_attr( $key )
		);
	}

	private static function select( $s, $key, $options ) {
		echo '<select id="acc_' . esc_attr( $key ) . '" name="' . esc_attr( self::field_name( $key ) ) . '" data-acc-field="' . esc_attr( $key ) . '">';
		foreach ( $options as $val => $label ) {
			echo '<option value="' . esc_attr( $val ) . '" ' . selected( $s[ $key ], $val, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
	}

	private static function row( $label, $key, $callback, $help = '' ) {
		echo '<tr><th scope="row"><label for="acc_' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td>';
		$callback(); // Always a closure defined in this file.
		if ( $help ) {
			echo '<p class="description">' . wp_kses(
				$help,
				array(
					'code'   => array(),
					'strong' => array(),
					'br'     => array(),
				)
			) . '</p>';
		}
		echo '</td></tr>';
	}

	private static function preview( $s ) {
		$url = $s['privacy_url'];
		?>
		<div class="acc-preview-stage" id="acc-preview-stage">
			<div class="acc-preview-page" aria-hidden="true"><span></span><span></span><span></span><span></span></div>
			<div id="acc-overlay" class="acc-overlay" <?php echo ( 'modal' === $s['position'] || $s['require_choice'] ) ? '' : 'hidden'; ?>></div>
			<div id="acc-banner" class="acc acc--preview acc--<?php echo esc_attr( $s['position'] ); ?> acc--btn-<?php echo esc_attr( $s['button_style'] ); ?>">
				<div class="acc__inner">
					<img class="acc__logo" id="acc-prev-logo" alt="" src="<?php echo esc_url( $s['logo_url'] ); ?>" <?php echo $s['logo_url'] ? '' : 'hidden'; ?> />
					<p class="acc__title" id="acc-prev-title"><?php echo esc_html( $s['title'] ); ?></p>
					<p class="acc__msg"><span class="acc__msg-full" id="acc-prev-message"><?php echo esc_html( $s['message'] ); ?></span><span class="acc__msg-short" id="acc-prev-message-short"><?php echo esc_html( $s['message_short'] ); ?></span> <a class="acc__link" id="acc-prev-privacy" href="#" <?php echo $url ? '' : 'hidden'; ?>><?php echo esc_html( $s['privacy_label'] ); ?></a></p>
					<div class="acc__actions">
						<button type="button" class="acc__btn acc__btn--primary" id="acc-prev-reject" <?php echo self::notice_mode( $s ) ? 'hidden' : ''; ?>><?php echo esc_html( $s['reject_label'] ); ?></button>
						<button type="button" class="acc__btn acc__btn--secondary" id="acc-prev-manage"><?php echo esc_html( $s['manage_label'] ); ?></button>
						<button type="button" class="acc__btn acc__btn--primary" id="acc-prev-accept"><?php echo esc_html( self::notice_mode( $s ) ? $s['ok_label'] : $s['accept_label'] ); ?></button>
					</div>
				</div>
			</div>
		</div>
		<style id="acc-preview-vars"><?php echo self::css_variables( $s ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- validated values only. ?></style>
		<style id="acc-preview-custom"></style><?php // Filled from the Custom CSS box by admin.js using textContent. ?>
		<?php
	}

	/**
	 * One line under the title: installed version and what the signed update check found.
	 */
	private static function update_status() {
		$st   = ACC_Updater::status();
		$line = sprintf(
			/* translators: %s: version number. */
			__( 'Version %s.', 'agency-cookie-consent' ),
			ACC_VERSION
		);
		if ( isset( $st['manifest']['version'] ) ) {
			$line .= ' ' . ( version_compare( $st['manifest']['version'], ACC_VERSION, '>' )
				/* translators: %s: version number. */
				? sprintf( __( 'Signed update %s is available on the Plugins screen.', 'agency-cookie-consent' ), $st['manifest']['version'] )
				: __( 'Up to date with the latest signed release.', 'agency-cookie-consent' ) );
		} elseif ( isset( $st['error'] ) ) {
			/* translators: %s: reason. */
			$line .= ' ' . sprintf( __( 'Update check: %s', 'agency-cookie-consent' ), $st['error'] );
		}
		if ( isset( $st['checked'] ) ) {
			/* translators: %s: time since the last check. */
			$line .= ' ' . sprintf( __( '(checked %s ago)', 'agency-cookie-consent' ), human_time_diff( (int) $st['checked'] ) );
		}
		echo '<p class="acc-version">' . esc_html( $line ) . '</p>';
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) { // nosemgrep -- reviewed: settings screen requires manage_options.
			return;
		}
		$s = self::get();

		$export = array_diff_key( $s, array_flip( self::site_specific_keys() ) );
		$tabs   = array(
			'tracking'  => __( 'Tracking', 'agency-cookie-consent' ),
			'design'    => __( 'Design', 'agency-cookie-consent' ),
			'text'      => __( 'Text', 'agency-cookie-consent' ),
			'behaviour' => __( 'Behaviour', 'agency-cookie-consent' ),
			'scan'      => __( 'Scan & cookie list', 'agency-cookie-consent' ),
			'log'       => __( 'Consent log', 'agency-cookie-consent' ),
			'copy'      => __( 'Copy to other sites', 'agency-cookie-consent' ),
		);
		?>
		<div class="wrap acc-admin-wrap">
			<h1><?php esc_html_e( 'Cookie Consent', 'agency-cookie-consent' ); ?></h1>
			<?php settings_errors( ACC_OPTION ); ?>
			<?php self::update_status(); ?>

			<nav class="nav-tab-wrapper acc-tabs" aria-label="<?php esc_attr_e( 'Settings sections', 'agency-cookie-consent' ); ?>">
				<?php foreach ( $tabs as $id => $label ) : ?>
					<a href="#acc-tab-<?php echo esc_attr( $id ); ?>" class="nav-tab" data-acc-tab="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>

			<div class="acc-admin">
			<form method="post" action="options.php" class="acc-admin__form">
				<?php settings_fields( 'acc_settings_group' ); ?>

				<section id="acc-tab-tracking" class="acc-tab-panel">
				<h2><?php esc_html_e( 'Tracking for this site', 'agency-cookie-consent' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					self::row(
						__( 'Banner enabled', 'agency-cookie-consent' ),
						'enabled',
						function () use ( $s ) {
							self::checkbox( $s, 'enabled', __( 'Show the banner and enforce consent on this site', 'agency-cookie-consent' ) );
						}
					);
					self::row(
						__( 'Hold existing tracking until consent', 'agency-cookie-consent' ),
						'auto_block',
						function () use ( $s ) {
							self::checkbox( $s, 'auto_block', __( 'Automatically block GA4, Google Tag Manager, Universal Analytics and Meta Pixel code already on the site', 'agency-cookie-consent' ) );
						},
						__( 'Keep this on. It finds tracking code added by your theme, Rank Math, header/footer plugins or pixel plugins and stops it running until the visitor opts in.', 'agency-cookie-consent' )
					);
					self::row(
						__( 'GA4 Measurement ID (optional)', 'agency-cookie-consent' ),
						'ga4_id',
						function () use ( $s ) {
							self::text( $s, 'ga4_id', 'text', 'regular-text code' );
						},
						__( 'Only fill this in if the site has <strong>no</strong> GA4 code yet. If GA4 is already installed, leave it blank to avoid counting visits twice.', 'agency-cookie-consent' )
					);
					self::row(
						__( 'Meta Pixel ID (optional)', 'agency-cookie-consent' ),
						'meta_pixel_id',
						function () use ( $s ) {
							self::text( $s, 'meta_pixel_id', 'text', 'regular-text code' );
						},
						__( 'Same rule: only if no Meta Pixel is installed already.', 'agency-cookie-consent' )
					);
					self::row(
						__( 'Extra scripts to block', 'agency-cookie-consent' ),
						'custom_patterns',
						function () use ( $s ) {
							self::textarea( $s, 'custom_patterns', 4 );
						},
						__( 'One per line, as <code>analytics: text</code> or <code>marketing: text</code>. Any script whose URL or code contains that text is held until that category is accepted. Example: <code>marketing: snap.licdn.com</code>', 'agency-cookie-consent' )
					);
					self::row(
						__( 'Marketing category', 'agency-cookie-consent' ),
						'show_marketing',
						function () use ( $s ) {
							self::checkbox( $s, 'show_marketing', __( 'Show a separate Marketing toggle', 'agency-cookie-consent' ) );
						},
						__( 'If switched off, marketing scripts stay blocked for everyone.', 'agency-cookie-consent' )
					);
					self::row(
						__( 'Videos and maps', 'agency-cookie-consent' ),
						'block_embeds',
						function () use ( $s ) {
							self::checkbox( $s, 'block_embeds', __( 'Hold back YouTube, Vimeo and Google Maps embeds until consent', 'agency-cookie-consent' ) );
						},
						__( 'Each embed shows a short notice with a "Load video" / "Load map" button. Clicking it loads just that embed (YouTube in privacy-enhanced mode). Embeds load automatically for visitors who accept marketing cookies.', 'agency-cookie-consent' )
					);
					self::row(
						__( 'Google Analytics mode', 'agency-cookie-consent' ),
						'analytics_mode',
						function () use ( $s ) {
							self::select(
								$s,
								'analytics_mode',
								array(
									'consent' => __( 'Opt-in: analytics only after the visitor accepts', 'agency-cookie-consent' ),
									'optout'  => __( 'Opt-out: analytics on by default, visitors can switch it off', 'agency-cookie-consent' ),
								)
							);
						},
						__( '<strong>Only choose opt-out if ALL of these are true for this site\'s GA4 property:</strong><br>1. Admin → Data collection: Google signals is OFF.<br>2. Admin → Data sharing settings: every Google sharing option is OFF.<br>3. No Google Ads, remarketing or other product links are connected.<br>4. GA4 is used only to see how the site is used, so it can be improved.<br>5. The cookie / privacy policy names Google Analytics, explains why it is used and how to opt out.<br>The plugin also switches off Google signals and ad personalisation in the tag itself. Marketing cookies always stay opt-in. Browsers that send Global Privacy Control are treated as opted out. This relies on the UK statistical-purposes exception (Data (Use and Access) Act 2025, ICO guidance April 2026). Get legal sign-off before relying on it.', 'agency-cookie-consent' )
					);
					self::row(
						__( 'Opt-out banner buttons', 'agency-cookie-consent' ),
						'optout_buttons',
						function () use ( $s ) {
							self::select(
								$s,
								'optout_buttons',
								array(
									'three' => __( 'Reject, Manage preferences and Accept', 'agency-cookie-consent' ),
									'ok'    => __( 'OK and Manage preferences', 'agency-cookie-consent' ),
								)
							);
						},
						__( '<strong>OK and Manage preferences</strong> follows the ICO\'s own example of a simple way to object: Analytics is switched on in the preferences and visitors can switch it off there at any time. OK switches on analytics only, never marketing cookies or videos and maps (they stay click-to-load).<br>Only used in opt-out mode with Marketing switched off. Otherwise the banner shows Reject, Manage preferences and Accept, because consent needs an equally easy way to say no.', 'agency-cookie-consent' )
					);
					?>
				</table>
				</section>

				<section id="acc-tab-design" class="acc-tab-panel">
				<h2><?php esc_html_e( 'Brand design', 'agency-cookie-consent' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Changes show in the preview straight away. Click Save Changes to publish them.', 'agency-cookie-consent' ); ?></p>
				<table class="form-table" role="presentation">
					<?php
					self::row(
						__( 'Logo', 'agency-cookie-consent' ),
						'logo_url',
						function () use ( $s ) {
							self::text( $s, 'logo_url', 'url', 'regular-text' );
							echo ' <button type="button" class="button" id="acc-logo-pick">' . esc_html__( 'Choose image', 'agency-cookie-consent' ) . '</button>';
							echo ' <button type="button" class="button-link" id="acc-logo-clear">' . esc_html__( 'Remove', 'agency-cookie-consent' ) . '</button>';
						},
						__( 'Optional. Shown above the heading.', 'agency-cookie-consent' )
					);
					self::row(
						__( 'Logo height', 'agency-cookie-consent' ),
						'logo_height',
						function () use ( $s ) {
							self::number( $s, 'logo_height', 16, 120, 'px' );
						}
					);
					self::row(
						__( 'Button colour', 'agency-cookie-consent' ),
						'colour_primary',
						function () use ( $s ) {
							self::colour( $s, 'colour_primary' );
						}
					);
					self::row(
						__( 'Button text colour', 'agency-cookie-consent' ),
						'colour_button_text',
						function () use ( $s ) {
							self::colour( $s, 'colour_button_text', true );
						},
						__( 'Leave blank to pick black or white automatically for readability.', 'agency-cookie-consent' )
					);
					self::row(
						__( 'Background colour', 'agency-cookie-consent' ),
						'colour_bg',
						function () use ( $s ) {
							self::colour( $s, 'colour_bg' );
						}
					);
					self::row(
						__( 'Text colour', 'agency-cookie-consent' ),
						'colour_text',
						function () use ( $s ) {
							self::colour( $s, 'colour_text' );
						}
					);
					self::row(
						__( 'Link colour', 'agency-cookie-consent' ),
						'colour_link',
						function () use ( $s ) {
							self::colour( $s, 'colour_link', true );
						},
						__( 'Blank = same as text.', 'agency-cookie-consent' )
					);
					self::row(
						__( 'Border colour', 'agency-cookie-consent' ),
						'colour_border',
						function () use ( $s ) {
							self::colour( $s, 'colour_border', true );
						},
						__( 'Blank = no border.', 'agency-cookie-consent' )
					);
					self::row(
						__( 'Font', 'agency-cookie-consent' ),
						'font_mode',
						function () use ( $s ) {
							self::select(
								$s,
								'font_mode',
								array(
									'inherit' => __( "Use the website's own font", 'agency-cookie-consent' ),
									'system'  => __( 'Standard system font', 'agency-cookie-consent' ),
									'custom'  => __( 'Named font (below)', 'agency-cookie-consent' ),
								)
							);
						},
						__( "\"Use the website's own font\" matches the brand with no extra downloads.", 'agency-cookie-consent' )
					);
					self::row(
						__( 'Named font', 'agency-cookie-consent' ),
						'font_custom',
						function () use ( $s ) {
							self::text( $s, 'font_custom', 'text', 'regular-text', array( 'placeholder' => '"Montserrat", Arial' ) );
						},
						__( 'Must already be loaded by the theme. Letters, spaces, commas and quotes only.', 'agency-cookie-consent' )
					);
					self::row(
						__( 'Text size', 'agency-cookie-consent' ),
						'font_size',
						function () use ( $s ) {
							self::number( $s, 'font_size', 12, 22, 'px' );
						}
					);
					self::row(
						__( 'Button style', 'agency-cookie-consent' ),
						'button_style',
						function () use ( $s ) {
							self::select(
								$s,
								'button_style',
								array(
									'filled'  => __( 'Filled', 'agency-cookie-consent' ),
									'outline' => __( 'Outline', 'agency-cookie-consent' ),
								)
							);
						},
						__( 'Accept and Reject always share the same style, so neither choice is pushed. Regulators look for this.', 'agency-cookie-consent' )
					);
					self::row(
						__( 'Button corners', 'agency-cookie-consent' ),
						'button_radius',
						function () use ( $s ) {
							self::number( $s, 'button_radius', 0, 40, 'px' );
						},
						__( '0 = square, 40 = pill.', 'agency-cookie-consent' )
					);
					self::row(
						__( 'Banner corners', 'agency-cookie-consent' ),
						'banner_radius',
						function () use ( $s ) {
							self::number( $s, 'banner_radius', 0, 40, 'px' );
						}
					);
					self::row(
						__( 'Shadow', 'agency-cookie-consent' ),
						'shadow',
						function () use ( $s ) {
							self::checkbox( $s, 'shadow', __( 'Drop shadow behind the banner', 'agency-cookie-consent' ) );
						}
					);
					self::row(
						__( 'Custom CSS', 'agency-cookie-consent' ),
						'custom_css',
						function () use ( $s ) {
							self::textarea( $s, 'custom_css', 6, 'large-text code' );
						},
						__( 'Optional, for anything not covered above. Target <code>#acc-banner</code>, e.g. <code>#acc-banner .acc__title { text-transform: uppercase; }</code>. @import is removed.', 'agency-cookie-consent' )
					);
					?>
				</table>
				</section>

				<section id="acc-tab-text" class="acc-tab-panel">
				<h2><?php esc_html_e( 'Banner text', 'agency-cookie-consent' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					self::row(
						__( 'Heading', 'agency-cookie-consent' ),
						'title',
						function () use ( $s ) {
							self::text( $s, 'title' );
						}
					);
					self::row(
						__( 'Message', 'agency-cookie-consent' ),
						'message',
						function () use ( $s ) {
							self::textarea( $s, 'message', 4 );
						},
						__( 'Used in opt-in mode.', 'agency-cookie-consent' )
					);
					self::row(
						__( 'Message (opt-out mode)', 'agency-cookie-consent' ),
						'message_optout',
						function () use ( $s ) {
							self::textarea( $s, 'message_optout', 4 );
						},
						__( 'Used when Google Analytics mode is opt-out. It must say analytics is on and that visitors can switch it off.', 'agency-cookie-consent' )
					);
					self::row(
						__( 'Short message for phones', 'agency-cookie-consent' ),
						'message_short',
						function () use ( $s ) {
							self::textarea( $s, 'message_short', 2 );
						},
						__( 'Shown on phones in the compact layout (opt-in mode). Keep it to one or two lines, and name what optional cookies are for. The full details are under "Manage preferences" and in the policy link.', 'agency-cookie-consent' )
					);
					self::row(
						__( 'Short message for phones (opt-out mode)', 'agency-cookie-consent' ),
						'message_short_optout',
						function () use ( $s ) {
							self::textarea( $s, 'message_short_optout', 2 );
						}
					);
					self::row(
						__( 'Accept button', 'agency-cookie-consent' ),
						'accept_label',
						function () use ( $s ) {
							self::text( $s, 'accept_label' );
						}
					);
					self::row(
						__( 'OK button', 'agency-cookie-consent' ),
						'ok_label',
						function () use ( $s ) {
							self::text( $s, 'ok_label' );
						},
						__( 'Used instead of Accept and Reject when "OK and Manage preferences" is chosen on the Tracking tab. Avoid "Accept": visitors are not being asked for consent.', 'agency-cookie-consent' )
					);
					self::row(
						__( 'Reject button', 'agency-cookie-consent' ),
						'reject_label',
						function () use ( $s ) {
							self::text( $s, 'reject_label', 'text', 'regular-text', array( 'list' => 'acc-reject-options' ) );
							echo '<datalist id="acc-reject-options"><option value="Reject all"><option value="Essentials only"><option value="Necessary cookies only"><option value="Decline optional cookies"></datalist>';
							echo ' <button type="button" class="button" id="acc-essentials">' . esc_html__( 'Use "Essentials only"', 'agency-cookie-consent' ) . '</button>';
						},
						__( 'This button keeps only essential cookies and blocks all analytics and marketing.', 'agency-cookie-consent' )
					);
					self::row(
						__( 'Preferences button', 'agency-cookie-consent' ),
						'manage_label',
						function () use ( $s ) {
							self::text( $s, 'manage_label' );
						}
					);
					self::row(
						__( 'Save button', 'agency-cookie-consent' ),
						'save_label',
						function () use ( $s ) {
							self::text( $s, 'save_label' );
						}
					);
					self::row(
						__( 'Necessary description', 'agency-cookie-consent' ),
						'necessary_desc',
						function () use ( $s ) {
							self::textarea( $s, 'necessary_desc', 2 );
						}
					);
					self::row(
						__( 'Analytics description', 'agency-cookie-consent' ),
						'analytics_desc',
						function () use ( $s ) {
							self::textarea( $s, 'analytics_desc', 2 );
						},
						__( 'Used in opt-in mode.', 'agency-cookie-consent' )
					);
					self::row(
						__( 'Analytics description (opt-out mode)', 'agency-cookie-consent' ),
						'analytics_desc_optout',
						function () use ( $s ) {
							self::textarea( $s, 'analytics_desc_optout', 2 );
						}
					);
					self::row(
						__( 'Marketing description', 'agency-cookie-consent' ),
						'marketing_desc',
						function () use ( $s ) {
							self::textarea( $s, 'marketing_desc', 2 );
						}
					);
					self::row(
						__( 'Policy link URL', 'agency-cookie-consent' ),
						'privacy_url',
						function () use ( $s ) {
							self::text( $s, 'privacy_url', 'url' );
						},
						__( 'Defaults to the WordPress privacy policy page if left blank.', 'agency-cookie-consent' )
					);
					self::row(
						__( 'Policy link text', 'agency-cookie-consent' ),
						'privacy_label',
						function () use ( $s ) {
							self::text( $s, 'privacy_label' );
						}
					);
					?>
				</table>
				</section>

				<section id="acc-tab-behaviour" class="acc-tab-panel">
				<h2><?php esc_html_e( 'Layout and behaviour', 'agency-cookie-consent' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					self::row(
						__( 'Layout', 'agency-cookie-consent' ),
						'position',
						function () use ( $s ) {
							self::select(
								$s,
								'position',
								array(
									'bar'       => __( 'Full-width bar at bottom', 'agency-cookie-consent' ),
									'box-left'  => __( 'Box, bottom left', 'agency-cookie-consent' ),
									'box-right' => __( 'Box, bottom right', 'agency-cookie-consent' ),
									'modal'     => __( 'Box in the centre of the screen', 'agency-cookie-consent' ),
								)
							);
						}
					);
					self::row(
						__( 'Require a choice', 'agency-cookie-consent' ),
						'require_choice',
						function () use ( $s ) {
							self::checkbox( $s, 'require_choice', __( 'Grey out the site until the visitor chooses', 'agency-cookie-consent' ) );
						},
						__( 'Visitors can still pick "Reject" / "Essentials only" and use the site normally. The policy page stays readable so they can make an informed choice.', 'agency-cookie-consent' )
					);
					self::row(
						__( 'Overlay colour', 'agency-cookie-consent' ),
						'overlay_colour',
						function () use ( $s ) {
							self::colour( $s, 'overlay_colour' );
						}
					);
					self::row(
						__( 'Overlay strength', 'agency-cookie-consent' ),
						'overlay_opacity',
						function () use ( $s ) {
							self::text(
								$s,
								'overlay_opacity',
								'range',
								'',
								array(
									'min'  => 0,
									'max'  => 95,
									'step' => 5,
								)
							);
							echo ' <output id="acc-opacity-out">' . esc_html( $s['overlay_opacity'] ) . '%</output>';
						}
					);
					self::row(
						__( 'Compact layout on phones', 'agency-cookie-consent' ),
						'mobile_compact',
						function () use ( $s ) {
							self::checkbox( $s, 'mobile_compact', __( 'Use the short message, hide the logo and put the two main buttons side by side on phones', 'agency-cookie-consent' ) );
						},
						__( 'Takes up about a quarter of a phone screen instead of half, so visitors still see the page. Use the Phone button above the live preview to check it.', 'agency-cookie-consent' )
					);
					self::row(
						__( 'Floating settings button', 'agency-cookie-consent' ),
						'floating_button',
						function () use ( $s ) {
							self::checkbox( $s, 'floating_button', __( 'Show a small cookie button so visitors can change their choice at any time', 'agency-cookie-consent' ) );
						},
						__( 'You can also add <code>[cookie_settings]</code> anywhere, or a menu link to <code>#cookie-settings</code>.', 'agency-cookie-consent' )
					);
					self::row(
						__( 'Remember choice for', 'agency-cookie-consent' ),
						'expiry_days',
						function () use ( $s ) {
							self::number( $s, 'expiry_days', 1, 395, __( 'days', 'agency-cookie-consent' ) );
						},
						__( '180 days (six months) is a common, defensible choice.', 'agency-cookie-consent' )
					);
					self::row(
						__( 'Consent version', 'agency-cookie-consent' ),
						'consent_version',
						function () use ( $s ) {
							self::number( $s, 'consent_version', 1, 9999 );
							echo ' <label><input type="checkbox" name="' . esc_attr( self::field_name( 'bump_version' ) ) . '" value="1" /> ' . esc_html__( 'Ask everyone again on save (increase version)', 'agency-cookie-consent' ) . '</label>';
						},
						__( 'Increase this when you add new trackers or change what cookies are used for.', 'agency-cookie-consent' )
					);
					?>
				</table>
				</section>

				<section id="acc-tab-scan" class="acc-tab-panel">
				<h2><?php esc_html_e( 'Tracker scan', 'agency-cookie-consent' ); ?></h2>
				<?php ACC_Scanner::render_admin(); ?>
				<?php ACC_Cookies::render_admin(); ?>
				<table class="form-table" role="presentation">
					<?php
					self::row(
						__( 'Extra cookies for the list', 'agency-cookie-consent' ),
						'custom_cookies',
						function () use ( $s ) {
							self::textarea( $s, 'custom_cookies', 4, 'large-text code' );
						},
						__( 'Anything the scan cannot detect, one per line: <code>category | cookie name | provider | purpose | duration</code>. Category is necessary, analytics or marketing. Example: <code>marketing | __tawkuuid | Tawk.to | Remembers live chat visitors | 6 months</code>', 'agency-cookie-consent' )
					);
					?>
				</table>
				</section>

				<section id="acc-tab-log" class="acc-tab-panel">
				<h2><?php esc_html_e( 'Consent log', 'agency-cookie-consent' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					self::row(
						__( 'Keep a consent log', 'agency-cookie-consent' ),
						'log_enabled',
						function () use ( $s ) {
							self::checkbox( $s, 'log_enabled', __( 'Record each visitor choice as evidence of consent', 'agency-cookie-consent' ) );
						},
						__( 'Stored only in this site\'s own database. Each record holds a random consent ID, the choice, the date and time, and which banner wording was shown. No IP addresses or names are stored.', 'agency-cookie-consent' )
					);
					self::row(
						__( 'Delete records after', 'agency-cookie-consent' ),
						'log_retention_days',
						function () use ( $s ) {
							self::number( $s, 'log_retention_days', 30, 1825, __( 'days', 'agency-cookie-consent' ) );
						},
						__( 'Older records are deleted automatically every day. 365 days covers the longest a choice is remembered, with time to spare.', 'agency-cookie-consent' )
					);
					?>
				</table>
				<?php ACC_Log::render_admin(); ?>
				</section>

				<section id="acc-tab-copy" class="acc-tab-panel">
				<h2><?php esc_html_e( 'Copy settings between sites', 'agency-cookie-consent' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr><th scope="row"><?php esc_html_e( 'Export', 'agency-cookie-consent' ); ?></th><td>
						<textarea class="large-text code" rows="5" readonly onclick="this.select()"><?php echo esc_textarea( wp_json_encode( $export ) ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Copy this to reuse the design and wording on another site. GA4 and Meta IDs are never included.', 'agency-cookie-consent' ); ?></p>
					</td></tr>
					<tr><th scope="row"><label for="acc_import_json"><?php esc_html_e( 'Import', 'agency-cookie-consent' ); ?></label></th><td>
						<textarea class="large-text code" rows="3" id="acc_import_json" name="<?php echo esc_attr( self::field_name( 'import_json' ) ); ?>"></textarea>
						<p class="description"><?php esc_html_e( 'Paste exported settings and click Save. Everything is re-checked before it is saved.', 'agency-cookie-consent' ); ?></p>
					</td></tr>
				</table>
				</section>

				<?php submit_button(); ?>
			</form>

			<aside class="acc-admin__preview" aria-label="<?php esc_attr_e( 'Live preview', 'agency-cookie-consent' ); ?>">
				<h2><?php esc_html_e( 'Live preview', 'agency-cookie-consent' ); ?></h2>
				<p class="acc-preview-devices" role="group" aria-label="<?php esc_attr_e( 'Preview size', 'agency-cookie-consent' ); ?>">
					<button type="button" class="button acc-device is-active" data-acc-device="desktop" aria-pressed="true"><?php esc_html_e( 'Desktop', 'agency-cookie-consent' ); ?></button>
					<button type="button" class="button acc-device" data-acc-device="phone" aria-pressed="false"><?php esc_html_e( 'Phone', 'agency-cookie-consent' ); ?></button>
				</p>
				<?php self::preview( $s ); ?>
			</aside>
			</div>
		</div>
		<?php
	}
}

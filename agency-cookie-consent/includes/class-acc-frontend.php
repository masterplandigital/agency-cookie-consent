<?php
/**
 * Front end: Consent Mode defaults, banner assets, optional tags and shortcode.
 *
 * @package AgencyCookieConsent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ACC_Frontend {

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_start_blocker' ), 1 );
		add_action( 'wp_head', array( __CLASS__, 'consent_defaults' ), -9999 );
		add_action( 'wp_head', array( __CLASS__, 'optional_tags' ), 5 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_shortcode( 'cookie_settings', array( __CLASS__, 'shortcode' ) );
	}

	private static function active() {
		// Context check only (not authorisation): the banner is for front-end pages.
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) { // nosemgrep -- reviewed: not used for access control.
			return false;
		}
		if ( ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return false;
		}
		// Emergency off switch: define( 'ACC_DISABLE', true ); in wp-config.php.
		if ( defined( 'ACC_DISABLE' ) && ACC_DISABLE ) {
			return false;
		}
		$s = ACC_Settings::get();
		return ! empty( $s['enabled'] );
	}

	public static function maybe_start_blocker() {
		if ( ! self::active() || is_feed() || is_robots() || is_trackback() ) {
			return;
		}
		$s = ACC_Settings::get();
		if ( ! empty( $s['auto_block'] ) || ! empty( $s['block_embeds'] ) ) {
			ACC_Blocker::start( $s );
		}
	}

	/**
	 * Google Consent Mode v2 defaults, printed first in <head> before any Google tag.
	 *
	 * Opt-in mode: everything optional is denied until the visitor chooses.
	 * Opt-out mode: analytics is granted unless the visitor has opted out or their
	 * browser sends Global Privacy Control. Advertising is always denied by default,
	 * and Google Signals / ad personalisation are switched off for GA4.
	 */
	public static function consent_defaults() {
		if ( ! self::active() ) {
			return;
		}
		$s       = ACC_Settings::get();
		$version = (int) $s['consent_version'];
		$opt_out = 'optout' === $s['analytics_mode'];
		$js      = "window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}\n"
			. ( $opt_out
				? "var accA=navigator.globalPrivacyControl===true?'denied':'granted';\n"
					. "gtag('set','allow_google_signals',false);gtag('set','allow_ad_personalization_signals',false);\n"
				: "var accA='denied';\n" )
			. "gtag('consent','default',{ad_storage:'denied',ad_user_data:'denied',ad_personalization:'denied',analytics_storage:accA,functionality_storage:'granted',security_storage:'granted',wait_for_update:500});\n"
			. "gtag('set','ads_data_redaction',true);gtag('set','url_passthrough',false);\n"
			. '(function(){try{var m=document.cookie.match(/(?:^|; )acc_consent=([^;]*)/);if(!m)return;var c=JSON.parse(decodeURIComponent(m[1]));if(!c||c.v!==' . $version . ')return;'
			. "var a=c.a?'granted':'denied',k=c.m?'granted':'denied';gtag('consent','update',{analytics_storage:a,ad_storage:k,ad_user_data:k,ad_personalization:k});}catch(e){}})();";

		// wp_print_inline_script_tag() adds a CSP nonce if the site uses one via the wp_inline_script_attributes filter.
		wp_print_inline_script_tag( $js, array( 'id' => 'acc-consent-defaults' ) );
	}

	/**
	 * Optional GA4 / Meta tags for sites that have none yet. They are printed
	 * already blocked and only run after consent.
	 */
	public static function optional_tags() {
		if ( ! self::active() ) {
			return;
		}
		$s = ACC_Settings::get();

		if ( '' !== $s['ga4_id'] ) {
			$id = $s['ga4_id']; // Validated as G-[A-Z0-9]+.
			// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- inert type="text/plain" placeholder, activated only after consent.
			echo '<script type="text/plain" data-acc-category="analytics" data-acc-src="' . esc_url( 'https://www.googletagmanager.com/gtag/js?id=' . rawurlencode( $id ) ) . '" async></script>' . "\n";
			echo '<script type="text/plain" data-acc-category="analytics">gtag(\'js\',new Date());gtag(\'config\',' . wp_json_encode( $id ) . ');</script>' . "\n";
		}

		if ( '' !== $s['meta_pixel_id'] ) {
			$pixel = $s['meta_pixel_id']; // Validated as digits.
			echo '<script type="text/plain" data-acc-category="marketing">'
				. "!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');"
				. 'fbq(\'init\',' . wp_json_encode( $pixel ) . ');fbq(\'track\',\'PageView\');</script>' . "\n";
		}
	}

	public static function enqueue() {
		if ( ! self::active() ) {
			return;
		}
		$s = ACC_Settings::get();

		wp_enqueue_style( 'acc', ACC_URL . 'assets/acc.css', array(), ACC_VERSION );
		$css = ACC_Settings::css_variables( $s );
		if ( '' !== $s['custom_css'] ) {
			$css .= "\n" . ACC_Settings::sanitize_css( $s['custom_css'] ); // Re-sanitised on output as a second layer.
		}
		wp_add_inline_style( 'acc', $css );

		wp_enqueue_script(
			'acc',
			ACC_URL . 'assets/acc.js',
			array(),
			ACC_VERSION,
			array(
				'in_footer' => false,
				'strategy'  => 'defer',
			)
		);

		$text   = ACC_Settings::banner_text( $s );
		$config = array(
			'version'       => (int) $s['consent_version'],
			'optOut'        => 'optout' === $s['analytics_mode'],
			'textHash'      => ACC_Log::text_hash( $text ),
			'logUrl'        => $s['log_enabled'] ? admin_url( 'admin-ajax.php' ) : '',
			'expiryDays'    => (int) $s['expiry_days'],
			'position'      => $s['position'],
			'showMarketing' => (bool) $s['show_marketing'],
			'floating'      => (bool) $s['floating_button'],
			'requireChoice' => (bool) $s['require_choice'],
			'compact'       => (bool) $s['mobile_compact'],
			'buttonStyle'   => self::button_style( $s ),
			'logoUrl'       => $s['logo_url'] ? esc_url_raw( $s['logo_url'] ) : '',
			'siteName'      => wp_strip_all_tags( get_bloginfo( 'name' ) ),
			'privacyUrl'    => $s['privacy_url'] ? esc_url_raw( $s['privacy_url'] ) : '',
			'text'          => array(
				'title'         => $text['title'],
				'message'       => $text['message'],
				'messageShort'  => $text['messageShort'],
				'accept'        => $text['accept'],
				'reject'        => $text['reject'],
				'manage'        => $text['manage'],
				'save'          => $text['save'],
				'privacy'       => $text['privacy'],
				'necessary'     => __( 'Necessary', 'agency-cookie-consent' ),
				'analytics'     => __( 'Analytics', 'agency-cookie-consent' ),
				'marketing'     => __( 'Marketing', 'agency-cookie-consent' ),
				'necessaryDesc' => $text['necessaryDesc'],
				'analyticsDesc' => $text['analyticsDesc'],
				'marketingDesc' => $text['marketingDesc'],
				'alwaysOn'      => __( 'Always on', 'agency-cookie-consent' ),
				'settings'      => __( 'Cookie settings', 'agency-cookie-consent' ),
				'region'        => __( 'Cookie consent', 'agency-cookie-consent' ),
				'consentId'     => __( 'Your consent ID (quote this if you contact us about your choice):', 'agency-cookie-consent' ),
			),
		);
		$json   = wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
		wp_add_inline_script( 'acc', 'window.accConfig=' . $json . ';', 'before' );
	}

	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'label' => __( 'Cookie settings', 'agency-cookie-consent' ) ), $atts, 'cookie_settings' );
		return '<a href="#cookie-settings" class="acc-open-settings">' . esc_html( $atts['label'] ) . '</a>';
	}

	/**
	 * Button style actually used. "Accept highlighted" is only allowed in opt-out mode;
	 * when asking for consent, Accept and Reject must look the same.
	 *
	 * @param array $s Settings.
	 * @return string filled|outline|accept
	 */
	public static function button_style( $s ) {
		$style = in_array( $s['button_style'], array( 'filled', 'outline', 'accept' ), true ) ? $s['button_style'] : 'filled';
		if ( 'accept' === $style && 'optout' !== $s['analytics_mode'] ) {
			return 'filled';
		}
		return $style;
	}
}

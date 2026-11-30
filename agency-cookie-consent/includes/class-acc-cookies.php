<?php
/**
 * [cookie_list] shortcode: a cookie table for the site's cookie policy, built from
 * what the site actually uses (settings + last tracker scan + any cookies added by hand).
 *
 * @package AgencyCookieConsent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ACC_Cookies {

	public static function init() {
		add_shortcode( 'cookie_list', array( __CLASS__, 'shortcode' ) );
	}

	/**
	 * Usual cookies per provider: [ provider name, category, [ [ name, purpose, duration ], … ] ].
	 * Durations are the providers' usual settings and can change; check provider documentation.
	 */
	public static function catalogue() {
		return array(
			'ga4'        => array( 'Google Analytics', 'analytics', array( array( '_ga', __( 'Tells visits from different browsers apart, to count visitors.', 'agency-cookie-consent' ), __( '2 years', 'agency-cookie-consent' ) ), array( '_ga_*', __( 'Keeps track of the current visit.', 'agency-cookie-consent' ), __( '2 years', 'agency-cookie-consent' ) ) ) ),
			'ua'         => array( 'Google Analytics', 'analytics', array( array( '_ga', __( 'Tells visits from different browsers apart.', 'agency-cookie-consent' ), __( '2 years', 'agency-cookie-consent' ) ), array( '_gid', __( 'Tells visits from different browsers apart.', 'agency-cookie-consent' ), __( '24 hours', 'agency-cookie-consent' ) ), array( '_gat', __( 'Limits the number of requests.', 'agency-cookie-consent' ), __( '1 minute', 'agency-cookie-consent' ) ) ) ),
			'google_ads' => array( 'Google Ads', 'marketing', array( array( '_gcl_au', __( 'Measures whether Google ads lead to enquiries or sales.', 'agency-cookie-consent' ), __( '90 days', 'agency-cookie-consent' ) ) ) ),
			'meta'       => array( 'Meta (Facebook / Instagram)', 'marketing', array( array( '_fbp', __( 'Measures and improves Meta advertising.', 'agency-cookie-consent' ), __( '90 days', 'agency-cookie-consent' ) ), array( '_fbc', __( 'Remembers that you arrived from a Meta ad.', 'agency-cookie-consent' ), __( '90 days', 'agency-cookie-consent' ) ) ) ),
			'hotjar'     => array( 'Hotjar', 'analytics', array( array( '_hjSessionUser_*', __( 'Recognises returning visitors for usage analysis.', 'agency-cookie-consent' ), __( '1 year', 'agency-cookie-consent' ) ), array( '_hjSession_*', __( 'Groups activity within one visit.', 'agency-cookie-consent' ), __( '30 minutes', 'agency-cookie-consent' ) ) ) ),
			'clarity'    => array( 'Microsoft Clarity', 'analytics', array( array( '_clck', __( 'Recognises returning visitors for usage analysis.', 'agency-cookie-consent' ), __( '1 year', 'agency-cookie-consent' ) ), array( '_clsk', __( 'Groups page views into one visit.', 'agency-cookie-consent' ), __( '1 day', 'agency-cookie-consent' ) ) ) ),
			'linkedin'   => array( 'LinkedIn', 'marketing', array( array( 'li_sugr, bcookie, lidc, UserMatchHistory', __( 'Measures LinkedIn advertising and recognises LinkedIn members.', 'agency-cookie-consent' ), __( 'Up to 1 year', 'agency-cookie-consent' ) ) ) ),
			'tiktok'     => array( 'TikTok', 'marketing', array( array( '_ttp', __( 'Measures TikTok advertising.', 'agency-cookie-consent' ), __( '13 months', 'agency-cookie-consent' ) ) ) ),
			'pinterest'  => array( 'Pinterest', 'marketing', array( array( '_pin_unauth, _pinterest_ct_ua', __( 'Measures Pinterest advertising.', 'agency-cookie-consent' ), __( '1 year', 'agency-cookie-consent' ) ) ) ),
			'bing'       => array( 'Microsoft Advertising', 'marketing', array( array( '_uetsid, _uetvid, MUID', __( 'Measures Microsoft (Bing) advertising.', 'agency-cookie-consent' ), __( 'Up to 13 months', 'agency-cookie-consent' ) ) ) ),
			'hubspot'    => array( 'HubSpot', 'marketing', array( array( '__hstc, hubspotutk, __hssc, __hssrc', __( 'Tracks visits for HubSpot marketing and enquiry records.', 'agency-cookie-consent' ), __( 'Up to 6 months', 'agency-cookie-consent' ) ) ) ),
			'youtube'    => array( 'YouTube', 'marketing', array( array( 'YSC, VISITOR_INFO1_LIVE', __( 'Set when you choose to play an embedded YouTube video.', 'agency-cookie-consent' ), __( 'Session to 6 months', 'agency-cookie-consent' ) ) ) ),
			'vimeo'      => array( 'Vimeo', 'marketing', array( array( 'vuid', __( 'Set when you choose to play an embedded Vimeo video.', 'agency-cookie-consent' ), __( '2 years', 'agency-cookie-consent' ) ) ) ),
			'maps'       => array( 'Google Maps', 'marketing', array( array( 'NID', __( 'Set when you choose to load an embedded Google map.', 'agency-cookie-consent' ), __( '6 months', 'agency-cookie-consent' ) ) ) ),
			'recaptcha'  => array( 'Google reCAPTCHA', 'necessary', array( array( '_GRECAPTCHA', __( 'Protects forms from spam and abuse.', 'agency-cookie-consent' ), __( '6 months', 'agency-cookie-consent' ) ) ) ),
		);
	}

	/**
	 * Custom cookies: one per line, "category | name | provider | purpose | duration".
	 */
	public static function sanitize_custom( $raw ) {
		$out = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $raw ) as $line ) {
			$parts = array_map( 'trim', explode( '|', sanitize_text_field( $line ) ) );
			if ( count( $parts ) < 5 || ! in_array( strtolower( $parts[0] ), array( 'necessary', 'analytics', 'marketing' ), true ) || '' === $parts[1] ) {
				continue;
			}
			$parts[0] = strtolower( $parts[0] );
			$out[]    = implode(
				' | ',
				array_map(
					static function ( $p ) {
						return mb_substr( $p, 0, 200 );
					},
					array_slice( $parts, 0, 5 )
				)
			);
			if ( count( $out ) >= 50 ) {
				break;
			}
		}
		return implode( "\n", array_unique( $out ) );
	}

	/** Rows grouped by category. */
	public static function rows( $s ) {
		$groups = array(
			'necessary' => array(),
			'analytics' => array(),
			'marketing' => array(),
		);

		/* translators: %d: number of days. */
		$groups['necessary'][] = array( 'acc_consent', get_bloginfo( 'name' ), __( 'Remembers your cookie choices.', 'agency-cookie-consent' ), sprintf( _n( '%d day', '%d days', (int) $s['expiry_days'], 'agency-cookie-consent' ), (int) $s['expiry_days'] ) );
		$groups['necessary'][] = array( 'wordpress_logged_in_*, wordpress_sec_*, wordpress_test_cookie', 'WordPress', __( 'Keep site editors signed in. Only set for people who log in to manage this website.', 'agency-cookie-consent' ), __( 'Session to 14 days', 'agency-cookie-consent' ) );

		$providers = ACC_Scanner::detected_providers();
		if ( '' !== $s['ga4_id'] ) {
			$providers[] = 'ga4';
		}
		if ( '' !== $s['meta_pixel_id'] ) {
			$providers[] = 'meta';
		}
		$cat = self::catalogue();
		foreach ( array_unique( $providers ) as $p ) {
			if ( ! isset( $cat[ $p ] ) ) {
				continue;
			}
			list( $name, $category, $cookies ) = $cat[ $p ];
			if ( 'marketing' === $category && empty( $s['show_marketing'] ) && ! in_array( $p, array( 'youtube', 'vimeo', 'maps' ), true ) ) {
				continue; // Marketing is switched off on this site, so these never run.
			}
			foreach ( $cookies as $c ) {
				$groups[ $category ][] = array( $c[0], $name, $c[1], $c[2] );
			}
		}

		foreach ( preg_split( '/\n/', (string) $s['custom_cookies'] ) as $line ) {
			$parts = array_map( 'trim', explode( '|', $line ) );
			if ( 5 === count( $parts ) && isset( $groups[ $parts[0] ] ) ) {
				$groups[ $parts[0] ][] = array( $parts[1], $parts[2], $parts[3], $parts[4] );
			}
		}
		return $groups;
	}

	public static function shortcode( $atts = array() ) {
		$atts   = shortcode_atts( array( 'settings_link' => 'yes' ), $atts, 'cookie_list' );
		$s      = ACC_Settings::get();
		$groups = self::rows( $s );
		$opt    = 'optout' === $s['analytics_mode'];
		$intro  = array(
			'necessary' => array( __( 'Necessary cookies', 'agency-cookie-consent' ), __( 'Needed for the website to work. These are always on.', 'agency-cookie-consent' ) ),
			'analytics' => array( __( 'Analytics cookies', 'agency-cookie-consent' ), $opt ? __( 'Help us see how the website is used so we can improve it. These are on unless you switch them off in your cookie settings.', 'agency-cookie-consent' ) : __( 'Help us see how the website is used so we can improve it. Only set if you allow them.', 'agency-cookie-consent' ) ),
			'marketing' => array( __( 'Marketing and embedded content', 'agency-cookie-consent' ), __( 'Used to measure advertising, and set by videos or maps from other websites. Only set if you allow them, or when you choose to load a video or map.', 'agency-cookie-consent' ) ),
		);

		$html = '<div class="acc-cookie-list">';
		foreach ( $groups as $cat => $rows ) {
			if ( ! $rows ) {
				continue;
			}
			$html .= '<h3>' . esc_html( $intro[ $cat ][0] ) . '</h3><p>' . esc_html( $intro[ $cat ][1] ) . '</p>';
			$html .= '<table class="acc-cookie-table"><thead><tr><th scope="col">' . esc_html__( 'Cookie', 'agency-cookie-consent' ) . '</th><th scope="col">' . esc_html__( 'Provider', 'agency-cookie-consent' ) . '</th><th scope="col">' . esc_html__( 'Purpose', 'agency-cookie-consent' ) . '</th><th scope="col">' . esc_html__( 'Duration', 'agency-cookie-consent' ) . '</th></tr></thead><tbody>';
			foreach ( $rows as $r ) {
				$html .= '<tr><td><code>' . esc_html( $r[0] ) . '</code></td><td>' . esc_html( $r[1] ) . '</td><td>' . esc_html( $r[2] ) . '</td><td>' . esc_html( $r[3] ) . '</td></tr>';
			}
			$html .= '</tbody></table>';
		}
		if ( 'yes' === $atts['settings_link'] ) {
			$html .= '<p>' . esc_html__( 'You can change your choices at any time:', 'agency-cookie-consent' ) . ' ' . ACC_Frontend::shortcode( array() ) . '</p>';
		}
		return $html . '</div>';
	}

	public static function render_admin() {
		?>
		<h3><?php esc_html_e( 'Cookie list for the cookie policy', 'agency-cookie-consent' ); ?></h3>
		<p><?php echo wp_kses( __( 'Put <code>[cookie_list]</code> on the cookie or privacy policy page. It lists the cookies this site uses, based on the last scan and the settings above, and updates itself after each scan.', 'agency-cookie-consent' ), array( 'code' => array() ) ); ?></p>
		<details class="acc-cookie-preview"><summary><?php esc_html_e( 'Preview the list', 'agency-cookie-consent' ); ?></summary><?php echo self::shortcode( array( 'settings_link' => 'no' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every value escaped in shortcode(). ?></details>
		<?php
	}
}

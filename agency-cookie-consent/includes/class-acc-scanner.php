<?php
/**
 * Tracker scan: loads a few of this site's own pages as an anonymous visitor and
 * lists every tracking script, embed, pixel and server cookie it finds, and whether
 * the plugin is holding it back until consent.
 *
 * Security: only URLs on this site's own host are ever fetched (never a URL taken
 * from input), the scan needs manage_options plus a nonce, and results are only
 * shown in the admin, escaped.
 *
 * Limits: it reads the HTML that pages send. Tags added later by JavaScript (for
 * example inside Google Tag Manager) and cookies set by JavaScript are not visible.
 *
 * @package AgencyCookieConsent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ACC_Scanner {

	const OPTION    = 'acc_scan_results';
	const MAX_PAGES = 5;

	public static function init() {
		add_action( 'admin_post_acc_scan', array( __CLASS__, 'run' ) );
	}

	/**
	 * Known third parties: needle => [ provider key, display name, category, advice ].
	 * Category is what the plugin treats it as; 'essential' and 'none' are informational.
	 */
	public static function known() {
		return array(
			'googletagmanager.com/gtag/js?id=aw-' => array( 'google_ads', 'Google Ads', 'marketing', '' ),
			'googletagmanager.com/gtag/js'        => array( 'ga4', 'Google Analytics 4', 'analytics', '' ),
			'googletagmanager.com/gtm.js'         => array( 'gtm', 'Google Tag Manager', 'analytics', 'Tags inside GTM cannot be seen by this scan. Make sure non-Google tags (Meta, LinkedIn, Hotjar…) in the container only fire on the acc_consent_update event when acc_marketing / acc_analytics is true.' ),
			'google-analytics.com'                => array( 'ua', 'Google Analytics (old)', 'analytics', '' ),
			'googleadservices.com'                => array( 'google_ads', 'Google Ads', 'marketing', '' ),
			'doubleclick.net'                     => array( 'google_ads', 'Google Ads', 'marketing', '' ),
			'connect.facebook.net'                => array( 'meta', 'Meta Pixel', 'marketing', '' ),
			'fbq('                                => array( 'meta', 'Meta Pixel', 'marketing', '' ),
			'facebook.com/tr'                     => array( 'meta', 'Meta Pixel', 'marketing', '' ),
			'pixelyoursite'                       => array( 'meta', 'Meta Pixel (PixelYourSite)', 'marketing', '' ),
			'static.hotjar.com'                   => array( 'hotjar', 'Hotjar', 'analytics', '' ),
			'clarity.ms'                          => array( 'clarity', 'Microsoft Clarity', 'analytics', '' ),
			'snap.licdn.com'                      => array( 'linkedin', 'LinkedIn Insight Tag', 'marketing', '' ),
			'px.ads.linkedin.com'                 => array( 'linkedin', 'LinkedIn Insight Tag', 'marketing', '' ),
			'analytics.tiktok.com'                => array( 'tiktok', 'TikTok Pixel', 'marketing', '' ),
			's.pinimg.com/ct'                     => array( 'pinterest', 'Pinterest Tag', 'marketing', '' ),
			'bat.bing.com'                        => array( 'bing', 'Microsoft Advertising (Bing)', 'marketing', '' ),
			'hs-scripts.com'                      => array( 'hubspot', 'HubSpot tracking', 'marketing', 'Not blocked by default. Add "marketing: hs-scripts.com" under Extra scripts to block, or use HubSpot\'s own consent settings.' ),
			'js.hs-analytics.net'                 => array( 'hubspot', 'HubSpot tracking', 'marketing', 'Not blocked by default. Add "marketing: hs-analytics.net" under Extra scripts to block.' ),
			'embed.tawk.to'                       => array( 'tawk', 'Tawk.to live chat', 'none', 'Live chat widgets usually set cookies. Check the provider\'s cookie list and block it under Extra scripts if needed.' ),
			'widget.intercom.io'                  => array( 'intercom', 'Intercom chat', 'none', 'Live chat widgets usually set cookies. Check the provider\'s cookie list and block it under Extra scripts if needed.' ),
			'client.crisp.chat'                   => array( 'crisp', 'Crisp chat', 'none', 'Live chat widgets usually set cookies. Check the provider\'s cookie list.' ),
			'google.com/recaptcha'                => array( 'recaptcha', 'Google reCAPTCHA', 'essential', 'Spam protection. Usually treated as essential for forms; list it in the cookie policy.' ),
			'gstatic.com/recaptcha'               => array( 'recaptcha', 'Google reCAPTCHA', 'essential', 'Spam protection. Usually treated as essential for forms; list it in the cookie policy.' ),
			'challenges.cloudflare.com'           => array( 'turnstile', 'Cloudflare Turnstile', 'essential', 'Spam protection; does not set tracking cookies.' ),
			'fonts.googleapis.com'                => array( 'gfonts', 'Google Fonts', 'none', 'No cookies, but visitors\' IP addresses go to Google. Hosting fonts locally avoids this.' ),
			'cdn.jsdelivr.net'                    => array( 'cdn', 'Public CDN (jsDelivr)', 'none', 'Code library; normally sets no cookies.' ),
			'cdnjs.cloudflare.com'                => array( 'cdn', 'Public CDN (cdnjs)', 'none', 'Code library; normally sets no cookies.' ),
			'ajax.googleapis.com'                 => array( 'cdn', 'Google Hosted Libraries', 'none', 'Code library; normally sets no cookies.' ),
			'unpkg.com'                           => array( 'cdn', 'Public CDN (unpkg)', 'none', 'Code library; normally sets no cookies.' ),
		);
	}

	public static function match_known( $haystack ) {
		$h = strtolower( (string) $haystack );
		foreach ( self::known() as $needle => $info ) {
			if ( false !== strpos( $h, $needle ) ) {
				return $info;
			}
		}
		return null;
	}

	/* ------------------------------------------------------------------ */
	/* Running a scan                                                      */
	/* ------------------------------------------------------------------ */

	public static function run() {
		if ( ! current_user_can( 'manage_options' ) ) { // nosemgrep -- reviewed: scan is admin-only.
			wp_die( esc_html__( 'You are not allowed to run a scan.', 'agency-cookie-consent' ), 403 );
		}
		check_admin_referer( 'acc_scan' );
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 120 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- a scan fetches several pages.
		}
		update_option( self::OPTION, self::scan(), false );
		wp_safe_redirect( admin_url( 'options-general.php?page=' . ACC_Settings::PAGE . '#scan' ) );
		exit;
	}

	private static function fetch( $url ) {
		return wp_remote_get(
			$url,
			array(
				'timeout'     => 15,
				'redirection' => 3,
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false ),
				'user-agent'  => 'AgencyCookieConsent-Scanner/' . ACC_VERSION . '; ' . home_url( '/' ),
				'headers'     => array( 'Cache-Control' => 'no-cache' ),
				'cookies'     => array(),
			)
		);
	}

	/** Only ever this site's own pages. */
	private static function same_site_url( $url ) {
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$p    = wp_parse_url( $url );
		if ( ! $p || empty( $p['host'] ) || strtolower( $p['host'] ) !== $host || ! in_array( $p['scheme'] ?? '', array( 'http', 'https' ), true ) ) {
			return false;
		}
		$path = strtolower( $p['path'] ?? '/' );
		if ( preg_match( '#/(wp-admin|wp-login\.php|wp-json|feed|xmlrpc\.php|wp-content|wp-includes)(/|$)#', $path ) || preg_match( '/\.(pdf|jpe?g|png|gif|webp|svg|zip|docx?|xlsx?|mp4|mp3|xml|txt)$/', $path ) ) {
			return false;
		}
		return true;
	}

	public static function scan() {
		$home    = home_url( '/' );
		$results = array(
			'time'   => time(),
			'pages'  => array(),
			'errors' => array(),
			'items'  => array(),
		);
		$queue   = array( $home );
		$seen    = array();

		while ( $queue ) {
			if ( count( $results['pages'] ) >= self::MAX_PAGES ) {
				break;
			}
			$url = array_shift( $queue );
			$key = untrailingslashit( strtok( $url, '#' ) );
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;

			$res = self::fetch( $url );
			if ( is_wp_error( $res ) ) {
				$results['errors'][] = $url . ': ' . $res->get_error_message();
				continue;
			}
			$code = (int) wp_remote_retrieve_response_code( $res );
			if ( $code >= 400 ) {
				$results['errors'][] = $url . ': HTTP ' . $code;
				continue;
			}
			$html               = (string) wp_remote_retrieve_body( $res );
			$results['pages'][] = $url;

			self::analyse_html( $html, $url, $results['items'] );
			self::analyse_cookies( $res, $url, $results['items'] );

			// Find more pages to check from links on the home page.
			if ( 1 === count( $results['pages'] ) && preg_match_all( '/<a\s[^>]*href=["\']([^"\'#]+)["\']/i', $html, $m ) ) {
				foreach ( $m[1] as $href ) {
					$abs = esc_url_raw( html_entity_decode( $href, ENT_QUOTES ) );
					if ( $abs && self::same_site_url( $abs ) ) {
						$queue[] = $abs;
					}
				}
				$queue = array_values( array_unique( $queue ) );
			}
		}
		return $results;
	}

	private static function add( &$items, $key, $data, $page ) {
		if ( ! isset( $items[ $key ] ) ) {
			$data['pages'] = array();
			$items[ $key ] = $data;
		}
		if ( ! in_array( $page, $items[ $key ]['pages'], true ) ) {
			$items[ $key ]['pages'][] = $page;
		}
	}

	private static function host_of( $url ) {
		$h = wp_parse_url( $url, PHP_URL_HOST );
		return $h ? strtolower( $h ) : '';
	}

	public static function analyse_html( $html, $page, &$items ) {
		$site = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );

		// Scripts.
		ACC_Blocker::walk_tags(
			$html,
			'script',
			static function ( $open, $content ) use ( &$items, $page, $site ) {
				$a    = ACC_Blocker::parse_attrs( $open );
				$type = strtolower( $a['type'] ?? '' );
				if ( isset( $a['id'] ) && 0 === strpos( $a['id'], 'acc-' ) ) {
					return '';
				}
				$blocked = isset( $a['data-acc-category'] );
				$src     = $blocked ? ( $a['data-acc-src'] ?? '' ) : ( $a['src'] ?? '' );
				if ( ! $blocked && '' !== $type && ! in_array( $type, array( 'text/javascript', 'application/javascript', 'module' ), true ) ) {
					return '';
				}
				$known = ACC_Scanner::match_known( $src . "\n" . $content );
				$host  = $src ? ACC_Scanner::host_of_public( $src ) : '';
				if ( ! $blocked && ! $known && ( '' === $host || ACC_Scanner::same_host( $host, $site ) ) ) {
					return ''; // The site's own code.
				}
				if ( $blocked && ! $known && '' === $host ) {
					$known = array( 'inline_' . $a['data-acc-category'], 'analytics' === $a['data-acc-category'] ? __( 'Inline analytics code', 'agency-cookie-consent' ) : __( 'Inline marketing code', 'agency-cookie-consent' ), $a['data-acc-category'], '' );
				}
				if ( ! $known && ACC_Scanner::same_host( $host, $site ) ) {
					return '';
				}
				$name = $known ? $known[1] : $host;
				$key  = 'script|' . ( $known ? $known[0] : $host );
				if ( $blocked ) {
					$status = 'blocked';
				} elseif ( $known && in_array( $known[2], array( 'analytics', 'marketing' ), true ) ) {
					$status = 'unblocked';
				} elseif ( $known ) {
					$status = 'info';
				} else {
					$status = 'check';
				}
				$key .= '|' . $status;
				ACC_Scanner::add_public(
					$items,
					$key,
					array(
						'kind'     => 'script',
						'name'     => $name,
						'provider' => $known ? $known[0] : '',
						'category' => $blocked ? $a['data-acc-category'] : ( $known ? $known[2] : '' ),
						'status'   => $status,
						'detail'   => $src ? $src : __( 'Inline code', 'agency-cookie-consent' ),
						'advice'   => $known ? $known[3] : __( 'Third-party script not recognised. Check whether it sets cookies; if it does, add it under Extra scripts to block.', 'agency-cookie-consent' ),
					),
					$page
				);
				return '';
			}
		);

		// Iframes (embeds).
		ACC_Blocker::walk_tags(
			$html,
			'iframe',
			static function ( $open ) use ( &$items, $page, $site ) {
				$a       = ACC_Blocker::parse_attrs( $open );
				$blocked = isset( $a['data-acc-embed'] );
				$src     = $blocked ? ( $a['data-acc-src'] ?? '' ) : ( $a['src'] ?? ( $a['data-src'] ?? ( $a['data-lazy-src'] ?? '' ) ) );
				$host    = ACC_Scanner::host_of_public( $src );
				if ( '' === $host || ACC_Scanner::same_host( $host, $site ) ) {
					return '';
				}
				$provider = ACC_Blocker::embed_provider( $src );
				$names    = array(
					'youtube' => 'YouTube embed',
					'vimeo'   => 'Vimeo embed',
					'maps'    => 'Google Maps embed',
				);
				$status   = $blocked ? 'blocked' : ( $provider ? 'unblocked' : 'check' );
				ACC_Scanner::add_public(
					$items,
					'iframe|' . ( $provider ? $provider : $host ) . '|' . $status,
					array(
						'kind'     => 'embed',
						'name'     => $provider ? $names[ $provider ] : $host,
						'provider' => $provider ? $provider : '',
						'category' => $provider ? 'marketing' : '',
						'status'   => $status,
						'detail'   => $src,
						'advice'   => $provider ? '' : __( 'Embedded content from another site. Check whether it sets cookies.', 'agency-cookie-consent' ),
					),
					$page
				);
				return '';
			}
		);

		// Elementor video widgets build the YouTube/Vimeo player with JavaScript, so the plugin cannot hold them back.
		if ( preg_match_all( '/class="[^"]*elementor-widget-video[^"]*"[^>]*data-settings="([^"]*)"/i', $html, $m ) ) {
			foreach ( $m[1] as $settings ) {
				$json = html_entity_decode( $settings, ENT_QUOTES );
				if ( ! preg_match( '/youtube|vimeo/i', $json ) ) {
					continue;
				}
				$safe = false !== strpos( $json, '"show_image_overlay":"yes"' ) && ( false === stripos( $json, 'youtube' ) || false !== strpos( $json, '"yt_privacy":"yes"' ) );
				self::add(
					$items,
					'elementor-video|' . ( $safe ? 'ok' : 'warn' ),
					array(
						'kind'     => 'embed',
						'name'     => __( 'Elementor video widget', 'agency-cookie-consent' ),
						'provider' => false !== stripos( $json, 'vimeo' ) ? 'vimeo' : 'youtube',
						'category' => 'marketing',
						'status'   => $safe ? 'info' : 'unblocked',
						'detail'   => __( 'Video player built by Elementor', 'agency-cookie-consent' ),
						'advice'   => $safe ? __( 'Image overlay (and Privacy mode for YouTube) are on, so the video only loads when the visitor clicks it.', 'agency-cookie-consent' ) : __( 'In this Elementor video widget turn on "Image overlay" and, for YouTube, "Privacy mode". The video then only loads when the visitor clicks play.', 'agency-cookie-consent' ),
					),
					$page
				);
			}
		}

		// Tracking pixels left in <noscript>.
		if ( preg_match_all( '#<noscript\b[^>]*>(.{0,4000}?)</noscript>#is', $html, $m ) ) {
			foreach ( $m[1] as $inner ) {
				$known = self::match_known( $inner );
				if ( $known && in_array( $known[2], array( 'analytics', 'marketing' ), true ) ) {
					self::add(
						$items,
						'pixel|' . $known[0],
						array(
							'kind'     => 'pixel',
							'name'     => $known[1] . ' ' . __( '(no-JavaScript pixel)', 'agency-cookie-consent' ),
							'provider' => $known[0],
							'category' => $known[2],
							'status'   => 'unblocked',
							'detail'   => '<noscript>',
							'advice'   => __( 'Fires for visitors without JavaScript, who cannot see the banner. Turn on "Hold existing tracking until consent".', 'agency-cookie-consent' ),
						),
						$page
					);
				}
			}
		}

		// Another consent banner on the page.
		foreach ( array(
			'cookie-notice-container'    => 'Cookie Notice',
			'cmplz-cookiebanner'         => 'Complianz',
			'cookie-law-info-bar'        => 'CookieYes',
			'cky-consent-container'      => 'CookieYes',
			'CybotCookiebot'             => 'Cookiebot',
			'BorlabsCookie'              => 'Borlabs Cookie',
			'moove_gdpr_cookie_info_bar' => 'GDPR Cookie Compliance',
			'real-cookie-banner'         => 'Real Cookie Banner',
		) as $needle => $label ) {
			if ( false !== strpos( $html, $needle ) ) {
				self::add(
					$items,
					'banner|' . $label,
					array(
						'kind'     => 'banner',
						'name'     => $label,
						'provider' => '',
						'category' => '',
						'status'   => 'unblocked',
						'detail'   => __( 'Another cookie banner is on the page', 'agency-cookie-consent' ),
						'advice'   => __( 'Deactivate the other cookie plugin so visitors see only one banner.', 'agency-cookie-consent' ),
					),
					$page
				);
			}
		}
	}

	/** Cookies the site's own server sets for an anonymous visitor. */
	public static function analyse_cookies( $res, $page, &$items ) {
		$essential = array( 'wordpress_test_cookie', 'phpsessid', 'wp_woocommerce_session_', 'woocommerce_', 'wp-wpml_current_language', 'pll_language', '__cf_bm', 'cf_clearance', '__cfruid', 'acc_consent' );
		foreach ( (array) wp_remote_retrieve_cookies( $res ) as $c ) {
			$name = is_object( $c ) ? (string) $c->name : '';
			if ( '' === $name ) {
				continue;
			}
			$is_known = false;
			foreach ( $essential as $e ) {
				if ( 0 === strpos( strtolower( $name ), $e ) ) {
					$is_known = true;
				}
			}
			self::add(
				$items,
				'cookie|' . $name,
				array(
					'kind'     => 'cookie',
					'name'     => $name,
					'provider' => '',
					'category' => $is_known ? 'essential' : '',
					'status'   => $is_known ? 'info' : 'check',
					'detail'   => __( 'Set by this website\'s server before any choice', 'agency-cookie-consent' ),
					'advice'   => $is_known ? __( 'Usually essential (session, security or language). List it in the cookie policy.', 'agency-cookie-consent' ) : __( 'Find out which plugin sets this. If it is not essential it should not be set before consent.', 'agency-cookie-consent' ),
				),
				$page
			);
		}
	}

	// Small public wrappers so the closures above can reach private helpers.
	public static function add_public( &$items, $key, $data, $page ) {
		self::add( $items, $key, $data, $page );
	}

	public static function host_of_public( $url ) {
		return self::host_of( $url );
	}

	/** example.com and www.example.com count as the same site. */
	public static function same_host( $a, $b ) {
		$strip = static function ( $h ) {
			return preg_replace( '/^www\./', '', strtolower( (string) $h ) );
		};
		return '' !== $a && $strip( $a ) === $strip( $b );
	}

	/** Provider keys found by the last scan (used by the cookie list). */
	public static function detected_providers() {
		$r   = get_option( self::OPTION, array() );
		$out = array();
		foreach ( (array) ( $r['items'] ?? array() ) as $item ) {
			if ( ! empty( $item['provider'] ) ) {
				$out[ $item['provider'] ] = true;
			}
		}
		return array_keys( $out );
	}

	/* ------------------------------------------------------------------ */
	/* Admin                                                               */
	/* ------------------------------------------------------------------ */

	public static function render_admin() {
		if ( ! current_user_can( 'manage_options' ) ) { // nosemgrep -- reviewed: admin-only screen.
			return;
		}
		$r      = get_option( self::OPTION, array() );
		$labels = array(
			'unblocked' => array( __( 'Needs attention', 'agency-cookie-consent' ), 'acc-st--bad' ),
			'check'     => array( __( 'Check', 'agency-cookie-consent' ), 'acc-st--check' ),
			'blocked'   => array( __( 'Held until consent', 'agency-cookie-consent' ), 'acc-st--ok' ),
			'info'      => array( __( 'For information', 'agency-cookie-consent' ), 'acc-st--info' ),
		);
		?>
		<p>
			<a class="button button-primary" id="acc-run-scan" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=acc_scan' ), 'acc_scan' ) ); ?>"><?php esc_html_e( 'Scan this site now', 'agency-cookie-consent' ); ?></a>
			<span class="description"><?php esc_html_e( 'Loads the home page and up to four linked pages as a new visitor would. Takes up to a minute.', 'agency-cookie-consent' ); ?></span>
		</p>
		<?php if ( empty( $r['time'] ) ) : ?>
			<p><?php esc_html_e( 'No scan yet.', 'agency-cookie-consent' ); ?></p>
			<?php
			return;
		endif;

		$items = (array) ( $r['items'] ?? array() );
		uasort(
			$items,
			static function ( $x, $y ) {
				$order = array(
					'unblocked' => 0,
					'check'     => 1,
					'blocked'   => 2,
					'info'      => 3,
				);
				return ( $order[ $x['status'] ] ?? 9 ) <=> ( $order[ $y['status'] ] ?? 9 );
			}
		);
		$bad = count(
			array_filter(
				$items,
				static function ( $i ) {
					return 'unblocked' === $i['status'];
				}
			)
		);
		?>
		<p>
			<?php
			/* translators: 1: date and time, 2: number of pages. */
			echo esc_html( sprintf( __( 'Last scan: %1$s, %2$d pages checked.', 'agency-cookie-consent' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $r['time'] ), count( (array) $r['pages'] ) ) );
			?>
			<?php if ( $bad ) : ?>
				<strong class="acc-st acc-st--bad">
				<?php
				/* translators: %d: number of items. */
				echo esc_html( sprintf( _n( '%d item needs attention', '%d items need attention', $bad, 'agency-cookie-consent' ), $bad ) );
				?>
				</strong>
			<?php else : ?>
				<strong class="acc-st acc-st--ok"><?php esc_html_e( 'Nothing found loading before consent', 'agency-cookie-consent' ); ?></strong>
			<?php endif; ?>
		</p>
		<?php foreach ( (array) $r['errors'] as $err ) : ?>
			<div class="notice notice-warning inline"><p><?php echo esc_html( $err ); ?></p></div>
		<?php endforeach; ?>
		<?php if ( ! $r['pages'] ) : ?>
			<div class="notice notice-error inline"><p><?php esc_html_e( 'The scan could not load any pages. Some hosts block a site from requesting its own pages; check the site in a private browser window instead.', 'agency-cookie-consent' ); ?></p></div>
		<?php endif; ?>

		<table class="widefat striped acc-scan-table">
			<thead><tr>
				<th><?php esc_html_e( 'Status', 'agency-cookie-consent' ); ?></th>
				<th><?php esc_html_e( 'What', 'agency-cookie-consent' ); ?></th>
				<th><?php esc_html_e( 'Type', 'agency-cookie-consent' ); ?></th>
				<th><?php esc_html_e( 'Details', 'agency-cookie-consent' ); ?></th>
			</tr></thead>
			<tbody>
			<?php if ( ! $items ) : ?>
				<tr><td colspan="4"><?php esc_html_e( 'No third-party scripts, embeds or cookies found.', 'agency-cookie-consent' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $items as $i ) : ?>
				<?php $st = $labels[ $i['status'] ] ?? array( $i['status'], '' ); ?>
				<tr>
					<td><span class="acc-st <?php echo esc_attr( $st[1] ); ?>"><?php echo esc_html( $st[0] ); ?></span></td>
					<td><strong><?php echo esc_html( $i['name'] ); ?></strong><?php echo $i['category'] ? '<br><span class="description">' . esc_html( ucfirst( $i['category'] ) ) . '</span>' : ''; ?></td>
					<td><?php echo esc_html( ucfirst( $i['kind'] ) ); ?></td>
					<td>
						<code class="acc-scan-detail"><?php echo esc_html( mb_strimwidth( (string) $i['detail'], 0, 110, '…' ) ); ?></code>
						<?php if ( ! empty( $i['advice'] ) ) : ?>
							<p class="description"><?php echo esc_html( $i['advice'] ); ?></p>
						<?php endif; ?>
						<p class="description">
						<?php
						/* translators: %d: number of pages. */
						echo esc_html( sprintf( _n( 'Found on %d page', 'Found on %d pages', count( $i['pages'] ), 'agency-cookie-consent' ), count( $i['pages'] ) ) );
						?>
						</p>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<p class="description"><?php esc_html_e( 'The scan reads the HTML of each page. Tags that load later through JavaScript (for example inside Google Tag Manager) and cookies set by JavaScript will not appear, so also check the site in a private window with your browser\'s developer tools.', 'agency-cookie-consent' ); ?></p>
		<?php
	}
}

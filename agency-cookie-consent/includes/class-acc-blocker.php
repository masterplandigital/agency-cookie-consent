<?php
/**
 * Holds back tracking scripts already on the page until consent is given.
 *
 * The page HTML is buffered and every <script> that matches a known tracker is
 * rewritten to type="text/plain" so the browser ignores it. acc.js re-activates
 * those scripts, in their original order, once the visitor allows that category.
 *
 * The rewrite never depends on the visitor's cookie, so page caches stay safe:
 * every visitor gets the same HTML and the decision is made in the browser.
 *
 * @package AgencyCookieConsent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ACC_Blocker {

	/**
	 * Built-in rules: [ category, needle ]. Plain, case-insensitive substrings.
	 */
	public static function builtin_rules() {
		return array(
			// Google Analytics 4 / gtag / GTM / Universal Analytics.
			array( 'marketing', 'googletagmanager.com/gtag/js?id=aw-' ),
			array( 'marketing', 'googletagmanager.com/gtag/js?id=dc-' ),
			array( 'analytics', 'googletagmanager.com/gtag/js' ),
			array( 'analytics', 'googletagmanager.com/gtm.js' ),
			array( 'analytics', 'google-analytics.com/analytics.js' ),
			array( 'analytics', 'google-analytics.com/ga.js' ),
			array( 'analytics', 'googleanalyticsobject' ),
			array( 'analytics', 'static.hotjar.com' ),
			array( 'analytics', 'clarity.ms/tag' ),
			// Meta / Facebook Pixel, including the PixelYourSite and official Meta plugins.
			array( 'marketing', 'connect.facebook.net' ),
			array( 'marketing', 'fbq(' ),
			array( 'marketing', '/plugins/pixelyoursite' ),
			array( 'marketing', 'pysoptions' ),
			array( 'marketing', '/plugins/official-facebook-pixel/' ),
			// Other common ad pixels.
			array( 'marketing', 'googleadservices.com' ),
			array( 'marketing', 'googleads.g.doubleclick.net' ),
			array( 'marketing', 'snap.licdn.com' ),
			array( 'marketing', 'analytics.tiktok.com' ),
			array( 'marketing', 's.pinimg.com/ct' ),
			array( 'marketing', 'bat.bing.com' ),
		);
	}

	/** @var array */
	private static $rules = array();

	/** @var array */
	private static $settings = array();

	public static function start( $settings ) {
		self::$rules    = array_merge( ACC_Settings::custom_patterns( $settings ), self::builtin_rules() );
		self::$settings = $settings;
		ob_start( array( __CLASS__, 'process' ) );
	}

	/**
	 * Output buffer callback.
	 *
	 * @param string $html Page HTML.
	 * @return string
	 */
	public static function process( $html ) {
		if ( ! is_string( $html ) || '' === $html || ( false === stripos( $html, '<script' ) && false === stripos( $html, '<iframe' ) ) ) {
			return $html;
		}
		if ( ! self::is_html_response() ) {
			return $html;
		}
		if ( empty( self::$rules ) ) {
			self::$rules = self::builtin_rules();
		}
		if ( ! isset( self::$settings['auto_block'] ) || ! empty( self::$settings['auto_block'] ) ) {
			$html = self::rewrite_scripts( $html );
		}
		if ( ! isset( self::$settings['block_embeds'] ) || ! empty( self::$settings['block_embeds'] ) ) {
			$html = self::rewrite_iframes( $html );
		}
		$html = self::strip_tracking_noscript( $html );
		return $html;
	}

	private static function is_html_response() {
		foreach ( headers_list() as $header ) {
			if ( 0 === stripos( $header, 'content-type:' ) ) {
				return false !== stripos( $header, 'text/html' );
			}
		}
		return true; // PHP defaults to text/html.
	}

	/**
	 * Walk every <$tag>…</$tag> element with a linear scan (no regex over the whole
	 * page, so very large pages cannot hit PCRE limits and silently skip blocking).
	 * The callback receives (open tag, content, close tag) and returns the replacement.
	 *
	 * @param string   $html Page HTML.
	 * @param string   $tag  Lower-case tag name, e.g. "script".
	 * @param callable $cb   Callback.
	 * @return string
	 */
	public static function walk_tags( $html, $tag, $cb ) {
		$out    = '';
		$offset = 0;
		$len    = strlen( $html );
		$tlen   = strlen( $tag ) + 1;

		while ( $offset < $len ) {
			$start = stripos( $html, '<' . $tag, $offset );
			if ( false === $start ) {
				break;
			}
			$next_char = substr( $html, $start + $tlen, 1 );
			if ( '>' !== $next_char && ! ctype_space( $next_char ) ) {
				// e.g. <scripts> or <script-foo>; not the tag we want.
				$out   .= substr( $html, $offset, $start + $tlen - $offset );
				$offset = $start + $tlen;
				continue;
			}
			$tag_end = self::find_tag_end( $html, $start + $tlen );
			if ( false === $tag_end ) {
				break;
			}
			$close = stripos( $html, '</' . $tag, $tag_end + 1 );
			if ( false === $close ) {
				break;
			}
			$close_end = strpos( $html, '>', $close );
			if ( false === $close_end ) {
				break;
			}

			$open_tag = substr( $html, $start, $tag_end - $start + 1 );
			$content  = substr( $html, $tag_end + 1, $close - $tag_end - 1 );

			$out .= substr( $html, $offset, $start - $offset );
			$out .= $cb( $open_tag, $content, substr( $html, $close, $close_end - $close + 1 ) );

			$offset = $close_end + 1;
		}

		return $out . substr( $html, $offset );
	}

	public static function rewrite_scripts( $html ) {
		return self::walk_tags( $html, 'script', array( __CLASS__, 'maybe_block' ) );
	}

	public static function rewrite_iframes( $html ) {
		return self::walk_tags( $html, 'iframe', array( __CLASS__, 'maybe_block_iframe' ) );
	}

	/**
	 * Find the ">" that ends an opening tag, ignoring ">" inside quoted attributes.
	 */
	private static function find_tag_end( $html, $pos ) {
		$len   = strlen( $html );
		$quote = '';
		for ( $i = $pos; $i < $len; $i++ ) {
			$c = $html[ $i ];
			if ( '' !== $quote ) {
				if ( $c === $quote ) {
					$quote = '';
				}
			} elseif ( '"' === $c || "'" === $c ) {
				$quote = $c;
			} elseif ( '>' === $c ) {
				return $i;
			}
		}
		return false;
	}

	/**
	 * Parse attributes of an opening tag into [ name => value ] (lowercase names).
	 */
	public static function parse_attrs( $open_tag ) {
		$attrs = array();
		$inner = preg_replace( '/^<[a-z][a-z0-9-]*\b|\/?>$/i', '', $open_tag );
		if ( preg_match_all( '/([^\s=\/>]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+)))?/', (string) $inner, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $a ) {
				$name = strtolower( $a[1] );
				if ( isset( $a[4] ) && '' !== $a[4] ) {
					$val = $a[4];
				} elseif ( isset( $a[3] ) && '' !== $a[3] ) {
					$val = $a[3];
				} elseif ( isset( $a[2] ) ) {
					$val = $a[2];
				} else {
					$val = '';
				}
				$attrs[ $name ] = html_entity_decode( $val, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			}
		}
		return $attrs;
	}

	public static function maybe_block( $open_tag, $content, $close_tag ) {
		$original = $open_tag . $content . $close_tag;
		$attrs    = self::parse_attrs( $open_tag );

		// Never touch our own scripts, or anything explicitly opted out.
		if ( isset( $attrs['data-acc-skip'] ) || isset( $attrs['data-acc-category'] ) ) {
			return $original;
		}
		if ( isset( $attrs['id'] ) && 0 === strpos( $attrs['id'], 'acc-' ) ) {
			return $original;
		}

		// Only executable JavaScript. JSON-LD, templates etc. are left alone.
		$type = isset( $attrs['type'] ) ? strtolower( trim( $attrs['type'] ) ) : '';
		if ( '' !== $type && ! in_array( $type, array( 'text/javascript', 'application/javascript', 'module', 'text/ecmascript', 'application/ecmascript' ), true ) ) {
			return $original;
		}

		$src      = isset( $attrs['src'] ) ? $attrs['src'] : '';
		$category = self::classify( $src, $content );
		if ( null === $category ) {
			return $original;
		}

		$new = '<script type="text/plain" data-acc-category="' . esc_attr( $category ) . '"';
		if ( '' !== $type ) {
			$new .= ' data-acc-type="' . esc_attr( $type ) . '"';
		}
		if ( '' !== $src ) {
			$new .= ' data-acc-src="' . esc_attr( $src ) . '"';
		}
		foreach ( $attrs as $name => $val ) {
			if ( in_array( $name, array( 'type', 'src' ), true ) || ! preg_match( '/^[a-z_:][a-z0-9_.:-]*$/', $name ) ) {
				continue;
			}
			$new .= ' ' . $name . ( '' === $val ? '' : '="' . esc_attr( $val ) . '"' );
		}
		$new .= '>';

		return $new . $content . $close_tag;
	}

	/**
	 * Which embed provider an iframe URL belongs to, or null.
	 */
	public static function embed_provider( $url ) {
		$u = strtolower( (string) $url );
		if ( preg_match( '#(^|//)(www\.)?(youtube\.com|youtube-nocookie\.com)/embed/#', $u ) ) {
			return 'youtube';
		}
		if ( false !== strpos( $u, 'player.vimeo.com/' ) ) {
			return 'vimeo';
		}
		if ( preg_match( '#(^|//)(www\.|maps\.)?google\.[a-z.]+/maps#', $u ) || false !== strpos( $u, 'maps.google.' ) ) {
			return 'maps';
		}
		return null;
	}

	/**
	 * YouTube, Vimeo and Google Maps iframes: keep the iframe where it is (so the
	 * page layout is unchanged) but replace what it loads with a small notice and a
	 * "Load video" button. The real address waits in data-acc-src.
	 */
	public static function maybe_block_iframe( $open_tag, $content, $close_tag ) {
		$original = $open_tag . $content . $close_tag;
		$attrs    = self::parse_attrs( $open_tag );
		if ( isset( $attrs['data-acc-skip'] ) || isset( $attrs['data-acc-category'] ) ) {
			return $original;
		}
		$url = '';
		foreach ( array( 'src', 'data-src', 'data-lazy-src' ) as $a ) {
			if ( ! empty( $attrs[ $a ] ) && self::embed_provider( $attrs[ $a ] ) ) {
				$url = $attrs[ $a ];
				break;
			}
		}
		$provider = $url ? self::embed_provider( $url ) : null;
		if ( ! $provider ) {
			return $original;
		}

		$new = '<iframe data-acc-category="marketing" data-acc-embed="' . esc_attr( $provider ) . '" data-acc-src="' . esc_attr( $url ) . '" srcdoc="' . esc_attr( self::placeholder_html( $provider ) ) . '"';
		foreach ( $attrs as $name => $val ) {
			if ( in_array( $name, array( 'src', 'data-src', 'data-lazy-src', 'srcdoc' ), true ) || ! preg_match( '/^[a-z_:][a-z0-9_.:-]*$/', $name ) ) {
				continue;
			}
			$new .= ' ' . $name . ( '' === $val ? '' : '="' . esc_attr( $val ) . '"' );
		}
		return $new . '>' . $content . $close_tag;
	}

	/**
	 * The notice shown inside a blocked embed. Text is escaped here; the whole
	 * document is escaped again as an attribute value.
	 */
	public static function placeholder_html( $provider ) {
		$s       = self::$settings ? self::$settings : ACC_Settings::get();
		$names   = array(
			'youtube' => array( __( 'video', 'agency-cookie-consent' ), 'YouTube', __( 'Load video', 'agency-cookie-consent' ) ),
			'vimeo'   => array( __( 'video', 'agency-cookie-consent' ), 'Vimeo', __( 'Load video', 'agency-cookie-consent' ) ),
			'maps'    => array( __( 'map', 'agency-cookie-consent' ), 'Google Maps', __( 'Load map', 'agency-cookie-consent' ) ),
		);
		$n       = $names[ $provider ];
		$primary = sanitize_hex_color( $s['colour_primary'] ) ? $s['colour_primary'] : '#1f4fd1';
		$on      = $s['colour_button_text'] ? $s['colour_button_text'] : ACC_Settings::contrast_text( $primary );
		$radius  = (int) $s['button_radius'];
		/* translators: 1: "video" or "map", 2: provider name such as YouTube. */
		$notice = sprintf( __( 'This %1$s is hosted by %2$s, which may set cookies on your device.', 'agency-cookie-consent' ), $n[0], $n[1] );

		return '<!doctype html><html><head><meta charset="utf-8"><style>'
			. 'html,body{margin:0;height:100%}body{display:flex;align-items:center;justify-content:center;background:#1d2327;color:#fff;'
			. 'font:15px/1.45 system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;text-align:center}'
			. 'div{padding:16px;max-width:460px}p{margin:0 0 12px}'
			. 'button{font:inherit;font-weight:600;padding:10px 20px;border:0;border-radius:' . $radius . 'px;background:' . $primary . ';color:' . $on . ';cursor:pointer}'
			. 'button:focus-visible,a:focus-visible{outline:3px solid #fff;outline-offset:2px}a{color:#fff;display:inline-block;margin-top:10px;font-size:13px}'
			. '</style></head><body><div><p>' . esc_html( $notice ) . '</p>'
			. '<button type="button" id="acc-load">' . esc_html( $n[2] ) . '</button><br>'
			. '<a href="#" id="acc-settings">' . esc_html__( 'Cookie settings', 'agency-cookie-consent' ) . '</a>'
			. '</div></body></html>';
	}

	/**
	 * Return 'analytics', 'marketing' or null.
	 */
	public static function classify( $src, $content ) {
		$haystack = strtolower( $src . "\n" . $content );

		foreach ( self::$rules ? self::$rules : self::builtin_rules() as $rule ) {
			if ( false !== strpos( $haystack, strtolower( $rule[1] ) ) ) {
				return $rule[0];
			}
		}

		// Inline gtag set-up that calls the "config" or "js" command with a GA4 or Ads ID.
		if ( '' === $src && preg_match( '/gtag\s*\(\s*[\'"](config|js)[\'"]/i', $content ) ) {
			return preg_match( '/gtag\s*\(\s*[\'"]config[\'"]\s*,\s*[\'"](AW|DC)-/i', $content ) && ! preg_match( '/[\'"]G-[A-Z0-9]+[\'"]/i', $content ) ? 'marketing' : 'analytics';
		}

		return null;
	}

	/**
	 * <noscript> tracking pixels fire for visitors who cannot see the banner, so remove them.
	 */
	public static function strip_tracking_noscript( $html ) {
		$result = preg_replace_callback(
			'#<noscript\b[^>]*>(.{0,4000}?)</noscript>#is',
			static function ( $m ) {
				$inner = strtolower( $m[1] );
				foreach ( array( 'facebook.com/tr', 'googletagmanager.com/ns.html', 'px.ads.linkedin.com', 'bat.bing.com', 'analytics.tiktok.com' ) as $needle ) {
					if ( false !== strpos( $inner, $needle ) ) {
						return '';
					}
				}
				return $m[0];
			},
			$html
		);
		return null === $result ? $html : $result;
	}
}

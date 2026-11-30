<?php
// Test-only: settings sanitisation, admin screen render and blocker unit checks.
$_SERVER['HTTP_HOST'] = '127.0.0.1:8899';
require ( getenv( 'WP_DIR' ) ? getenv( 'WP_DIR' ) : dirname( __DIR__ ) . '/wp' ) . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/template.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_set_current_user( 1 );
$fail = 0;
function check( $c, $m ) { global $fail; echo ( $c ? 'PASS ' : 'FAIL ' ) . $m . "\n"; if ( ! $c ) { $fail++; } }

$bad = array(
	'title'           => '<img src=x onerror=alert(1)>Hello</script><script>alert(2)</script>',
	'message'         => "Line\n<b>bold</b>",
	'privacy_url'     => 'javascript:alert(1)',
	'colour_primary'  => 'red;background:url(x)',
	'position'        => 'evil',
	'expiry_days'     => '99999',
	'ga4_id'          => 'G-ABC"><script>',
	'meta_pixel_id'   => '12ab',
	'custom_patterns' => "marketing: snap.licdn.com\nbogus line\nanalytics: <script>x",
	'enabled'         => '1',
);
$out = ACC_Settings::sanitize( $bad );
check( false === strpos( $out['title'], '<' ), 'HTML stripped from title: ' . $out['title'] );
check( '' === $out['privacy_url'], 'javascript: URL rejected' );
check( '#1f4fd1' === $out['colour_primary'], 'invalid colour falls back to default' );
check( 'bar' === $out['position'], 'invalid position falls back' );
check( 395 === $out['expiry_days'], 'expiry capped at 395' );
check( '' === $out['ga4_id'] && '' === $out['meta_pixel_id'], 'invalid GA4 / pixel IDs rejected' );
check( "marketing: snap.licdn.com" === $out['custom_patterns'], 'custom patterns cleaned: ' . json_encode( $out['custom_patterns'] ) );
check( 0 === $out['auto_block'], 'unchecked checkbox saved as 0' );

$good = ACC_Settings::sanitize( array( 'ga4_id' => ' g-abcd1234 ', 'meta_pixel_id' => '123456789', 'bump_version' => '1', 'consent_version' => '1', 'auto_block' => '1', 'enabled' => '1' ) );
check( 'G-ABCD1234' === $good['ga4_id'], 'GA4 ID normalised' );
check( 2 === $good['consent_version'], 'version bump works' );

update_option( ACC_OPTION, array( 'ga4_id' => 'G-KEEPME1', 'enabled' => 1, 'auto_block' => 1 ) );
$imp = ACC_Settings::sanitize( array( 'ga4_id' => 'G-KEEPME1', 'enabled' => '1', 'import_json' => json_encode( array( 'title' => 'Imported', 'ga4_id' => 'G-OTHER99', 'colour_primary' => '#ff0000' ) ) ) );
check( 'Imported' === $imp['title'] && '#ff0000' === $imp['colour_primary'], 'import applies design and wording' );
check( 'G-KEEPME1' === $imp['ga4_id'], 'import never overwrites this site\'s GA4 ID' );

ob_start();
ACC_Settings::render();
$page = ob_get_clean();
check( false !== strpos( $page, 'name="acc_settings[ga4_id]"' ) && false !== strpos( $page, '_wpnonce' ), 'admin page renders with nonce' );

// Blocker unit checks.
$html = '<html><head><script async src="https://www.googletagmanager.com/gtag/js?id=AW-1"></script>'
	. '<script data-x=\'a>b\' src="/plugins/pixelyoursite/dist/scripts/public.js"></script>'
	. '<script>gtag("config","AW-555");</script>'
	. '<script type="text/template"><div>gtag("config","G-1")</div></script>'
	. '<scripts>not a tag</scripts><script>var big="' . str_repeat( 'x', 3000000 ) . '";</script>'
	. '<script>/* gtag(\'config\', \'G-ZZ\') */</script></head></html>';
$r = ACC_Blocker::rewrite_scripts( $html );
check( false !== strpos( $r, 'data-acc-category="marketing" data-acc-src="https://www.googletagmanager.com/gtag/js?id=AW-1"' ), 'Google Ads gtag classed as marketing' );
check( false !== strpos( $r, 'data-acc-src="/plugins/pixelyoursite/dist/scripts/public.js" data-x="a&gt;b"' ), 'quoted > in attribute handled, PixelYourSite blocked' );
check( false !== strpos( $r, '<script type="text/plain" data-acc-category="marketing">gtag("config","AW-555")' ), 'inline Ads config is marketing' );
check( false !== strpos( $r, '<script type="text/template">' ), 'non-JS script types untouched' );
check( false !== strpos( $r, '<scripts>not a tag</scripts>' ) && strlen( $r ) > 3000000, '3MB inline script page processed without PCRE failure' );
check( false !== strpos( $r, 'data-acc-category="analytics">/* gtag' ), 'inline GA4 config is analytics' );


// Design sanitisers.
$css = ACC_Settings::sanitize_css( "#acc-banner{color:red}</style><script>alert(1)</script>\n@import url(//evil.example/x.css);\n.a{background:url(javascript:alert(1))}\n.b{width:expression(alert(1))}\n#acc-banner > p{margin:0}" );
check( false === strpos( $css, '<' ) && false === stripos( $css, '@import' ) && false === stripos( $css, 'javascript:' ) && false === stripos( $css, 'expression(' ), 'custom CSS stripped of HTML, @import and script tricks' );
check( false !== strpos( $css, '#acc-banner > p{margin:0}' ), 'legitimate CSS (child selector) kept' );
$f = ACC_Settings::sanitize_font( '"Montserrat";}body{display:none}, Arial' );
check( false === strpbrk( $f, ';{}:<>()' ), 'font field cannot break out of CSS: ' . $f );
$vars = ACC_Settings::css_variables( array_merge( ACC_Settings::defaults(), array( 'overlay_colour' => '#fff', 'overlay_opacity' => 40, 'colour_primary' => '#ffcc00' ) ) );
check( false !== strpos( $vars, 'rgba(255,255,255,0.40)' ) && false !== strpos( $vars, '--acc-on-primary:#000000' ), 'CSS variables: short hex overlay + auto contrast' );
$e = ACC_Settings::sanitize( array( 'position' => 'modal', 'require_choice' => '1', 'font_size' => '999', 'button_radius' => '-5', 'colour_link' => 'nope' ) );
check( 'modal' === $e['position'] && 1 === $e['require_choice'] && 22 === $e['font_size'] && 0 === $e['button_radius'] && '' === $e['colour_link'], 'layout and design values validated and clamped' );
// Users without unfiltered_html (e.g. on multisite) cannot change custom CSS.
update_option( ACC_OPTION, array( 'custom_css' => '.keep{}' ) );
$editor = wp_insert_user( array( 'user_login' => 'ed' . wp_rand(), 'user_pass' => wp_generate_password(), 'role' => 'author' ) );
wp_set_current_user( $editor );
$n = ACC_Settings::sanitize( array( 'custom_css' => '.changed{}' ) );
check( '.keep{}' === $n['custom_css'], 'custom CSS protected from users without unfiltered_html' );
wp_set_current_user( 1 );
wp_delete_user( $editor );
delete_option( ACC_OPTION );

// "Only Accept coloured" is allowed in opt-out mode only.
$d = ACC_Settings::defaults();
check( 'accept' === ACC_Settings::sanitize( array( 'button_style' => 'accept' ) )['button_style'], 'accept-only button style can be saved' );
check( 'filled' === ACC_Frontend::button_style( array_merge( $d, array( 'button_style' => 'accept', 'analytics_mode' => 'consent' ) ) ), 'accept-only style falls back to filled in opt-in mode' );
check( 'accept' === ACC_Frontend::button_style( array_merge( $d, array( 'button_style' => 'accept', 'analytics_mode' => 'optout' ) ) ), 'accept-only style used in opt-out mode' );
check( 'filled' === ACC_Frontend::button_style( array_merge( $d, array( 'button_style' => 'bogus' ) ) ), 'unknown button style falls back to filled' );

// Page caches are cleared after settings are saved.
if ( ! function_exists( 'rocket_clean_domain' ) ) {
	function rocket_clean_domain() { $GLOBALS['acc_test_rocket'] = ( $GLOBALS['acc_test_rocket'] ?? 0 ) + 1; }
}
$GLOBALS['acc_test_rocket'] = 0;
update_option( ACC_OPTION, array_merge( ACC_Settings::get(), array( 'title' => 'Cache test ' . wp_rand() ) ) );
check( $GLOBALS['acc_test_rocket'] >= 1, 'saving settings clears the WP Rocket cache' );
delete_option( ACC_OPTION );

echo $fail ? "$fail FAILURE(S)\n" : "ALL PASSED\n";
exit( $fail ? 1 : 0 );

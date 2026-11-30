<?php
/**
 * Warn when another cookie consent plugin is still active, so a site never shows two banners.
 *
 * @package AgencyCookieConsent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ACC_Conflicts {

	/** Plugin folder names of common consent / cookie banner plugins. */
	const SLUGS = array(
		'cookie-notice',
		'cookie-law-info',
		'complianz-gdpr',
		'complianz-gdpr-premium',
		'gdpr-cookie-compliance',
		'cookiebot',
		'borlabs-cookie',
		'real-cookie-banner',
		'real-cookie-banner-pro',
		'iubenda-cookie-law-solution',
		'uk-cookie-consent',
		'cookie-script-com',
		'gdpr-cookie-consent',
		'wp-gdpr-compliance',
		'beautiful-and-responsive-cookie-consent',
		'cookie-notice-and-consent-banner',
		'consent-magic-pro',
		'cookieyes',
	);

	public static function init() {
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
	}

	/** Active conflicting plugins as [ file => name ]. */
	public static function active_conflicts() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$all = get_plugins();
		$out = array();
		foreach ( (array) get_option( 'active_plugins', array() ) as $file ) {
			$slug = strtok( (string) $file, '/' );
			if ( in_array( $slug, self::SLUGS, true ) ) {
				$out[ $file ] = isset( $all[ $file ]['Name'] ) ? $all[ $file ]['Name'] : $slug;
			}
		}
		return $out;
	}

	public static function notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) { // nosemgrep -- reviewed: notice only for users who can fix it.
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && ! in_array( $screen->id, array( 'dashboard', 'plugins', 'settings_page_' . ACC_Settings::PAGE ), true ) ) {
			return;
		}
		$conflicts = self::active_conflicts();
		if ( ! $conflicts ) {
			return;
		}
		?>
		<div class="notice notice-warning acc-conflict-notice">
			<p><strong><?php esc_html_e( 'Agency Cookie Consent: another cookie plugin is active.', 'agency-cookie-consent' ); ?></strong></p>
			<p>
				<?php
				/* translators: %s: list of plugin names. */
				echo esc_html( sprintf( __( 'Deactivate %s so visitors see only one cookie banner and only one plugin controls tracking.', 'agency-cookie-consent' ), implode( ', ', $conflicts ) ) );
				?>
				<a href="<?php echo esc_url( admin_url( 'plugins.php?plugin_status=active' ) ); ?>"><?php esc_html_e( 'Go to Plugins', 'agency-cookie-consent' ); ?></a>
			</p>
		</div>
		<?php
	}
}

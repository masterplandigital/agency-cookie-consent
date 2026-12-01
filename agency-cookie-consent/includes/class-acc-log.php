<?php
/**
 * Consent log: evidence of each visitor's choice, kept in this site's own database.
 *
 * What is stored: a random consent ID (also held in the visitor's acc_consent cookie),
 * the choice, the time, the consent version and a fingerprint of the banner wording.
 * What is NOT stored: IP addresses, user agents, names or anything else that identifies a person.
 *
 * Abuse protection for the public logging endpoint: strict input validation, a same-site
 * check, a per-visitor rate limit (keyed on a salted hash of the IP that is never saved),
 * an hourly cap for the whole site, a hard cap on table size and daily clean-up.
 *
 * @package AgencyCookieConsent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ACC_Log {

	const DB_VERSION   = '1';
	const TABLE        = 'acc_consent_log';
	const TEXTS_OPTION = 'acc_banner_texts';
	const CRON         = 'acc_log_prune';
	const PER_IP_LIMIT = 60;      // Records per visitor IP per 10 minutes.
	const HOURLY_LIMIT = 3000;    // Records per hour for the whole site.
	const MAX_ROWS     = 250000;  // Hard ceiling; oldest records go first.
	const MAX_TEXTS    = 100;     // Banner wording versions kept.
	const EXPORT_BATCH = 5000;

	public static function init() {
		add_action( 'init', array( __CLASS__, 'maybe_install' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
		add_action( self::CRON, array( __CLASS__, 'prune' ) );
		// nosemgrep -- reviewed: deliberately public, anonymous endpoint; validated and rate limited in handle().
		add_action( 'wp_ajax_nopriv_acc_log', array( __CLASS__, 'handle' ) );
		// nosemgrep -- reviewed: deliberately public, anonymous endpoint; validated and rate limited in handle().
		add_action( 'wp_ajax_acc_log', array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_acc_export', array( __CLASS__, 'export_csv' ) );
		add_action( 'admin_post_acc_export_texts', array( __CLASS__, 'export_texts' ) );
		add_action( 'add_option_' . ACC_OPTION, array( __CLASS__, 'snapshot_current' ) );
		add_action( 'update_option_' . ACC_OPTION, array( __CLASS__, 'snapshot_current' ) );
		add_action( 'admin_init', array( __CLASS__, 'privacy_policy_text' ) );
	}

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . self::TABLE;
	}

	/* ------------------------------------------------------------------ */
	/* Install, schedule, uninstall                                        */
	/* ------------------------------------------------------------------ */

	public static function maybe_install() {
		if ( get_option( 'acc_log_db' ) === self::DB_VERSION ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			consent_id char(16) NOT NULL,
			created_at datetime NOT NULL,
			analytics tinyint(1) NOT NULL DEFAULT 0,
			marketing tinyint(1) NOT NULL DEFAULT 0,
			version smallint(5) unsigned NOT NULL DEFAULT 1,
			method varchar(16) NOT NULL DEFAULT '',
			text_hash char(12) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY consent_id (consent_id),
			KEY created_at (created_at)
			) {$charset};"
		);
		update_option( 'acc_log_db', self::DB_VERSION, true );
		self::snapshot_current();
	}

	public static function schedule() {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON );
	}


	/* ------------------------------------------------------------------ */
	/* Banner wording snapshots                                            */
	/* ------------------------------------------------------------------ */

	public static function text_hash( $text ) {
		return substr( hash( 'sha256', (string) wp_json_encode( $text ) ), 0, 12 );
	}

	/** Keep a copy of the wording visitors are shown, so each record proves what they saw. */
	public static function snapshot_current() {
		$s     = ACC_Settings::get();
		$text  = ACC_Settings::banner_text( $s );
		$hash  = self::text_hash( $text );
		$texts = get_option( self::TEXTS_OPTION, array() );
		if ( ! is_array( $texts ) ) {
			$texts = array();
		}
		if ( isset( $texts[ $hash ] ) ) {
			return $hash;
		}
		$texts[ $hash ] = array(
			'first_used' => gmdate( 'Y-m-d H:i:s' ),
			'version'    => (int) $s['consent_version'],
			'text'       => $text,
		);
		if ( count( $texts ) > self::MAX_TEXTS ) {
			$texts = array_slice( $texts, -self::MAX_TEXTS, null, true );
		}
		update_option( self::TEXTS_OPTION, $texts, false );
		return $hash;
	}

	/* ------------------------------------------------------------------ */
	/* Public logging endpoint                                             */
	/* ------------------------------------------------------------------ */

	private static function respond( $status ) {
		status_header( $status );
		exit;
	}

	/**
	 * Visitors' browsers report their choice here (navigator.sendBeacon).
	 * No nonce: pages are often cached, so a nonce would be stale; the endpoint only
	 * appends validated, anonymous rows and is rate limited instead.
	 */
	public static function handle() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- public, anonymous, rate-limited endpoint; see docblock.
		$s = ACC_Settings::get();
		if ( empty( $s['log_enabled'] ) || empty( $s['enabled'] ) || ( defined( 'ACC_DISABLE' ) && ACC_DISABLE ) ) {
			self::respond( 404 );
		}
		if ( ! self::same_site() ) {
			self::respond( 403 );
		}

		$id      = isset( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '';
		$a       = isset( $_POST['a'] ) ? sanitize_text_field( wp_unslash( $_POST['a'] ) ) : '';
		$m       = isset( $_POST['m'] ) ? sanitize_text_field( wp_unslash( $_POST['m'] ) ) : '';
		$version = isset( $_POST['v'] ) ? absint( $_POST['v'] ) : 0;
		$method  = isset( $_POST['method'] ) ? sanitize_key( wp_unslash( $_POST['method'] ) ) : '';
		$hash    = isset( $_POST['h'] ) ? sanitize_text_field( wp_unslash( $_POST['h'] ) ) : '';
		// phpcs:enable

		if ( ! preg_match( '/^[0-9a-f]{16}$/', $id )
			|| ! in_array( $a, array( '0', '1' ), true )
			|| ! in_array( $m, array( '0', '1' ), true )
			|| $version < 1 || $version > 9999
			|| ! in_array( $method, array( 'accept_all', 'reject_all', 'custom', 'ok' ), true ) ) {
			self::respond( 400 );
		}

		// Only accept a wording fingerprint we actually published; otherwise record the current one.
		$texts = get_option( self::TEXTS_OPTION, array() );
		if ( ! preg_match( '/^[0-9a-f]{12}$/', $hash ) || ! is_array( $texts ) || ! isset( $texts[ $hash ] ) ) {
			$hash = self::snapshot_current();
		}

		if ( ! self::within_limits() ) {
			self::respond( 429 );
		}

		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- plugin's own table; values escaped by $wpdb->insert.
			self::table(),
			array(
				'consent_id' => $id,
				'created_at' => gmdate( 'Y-m-d H:i:s' ),
				'analytics'  => (int) $a,
				'marketing'  => (int) $m,
				'version'    => $version,
				'method'     => $method,
				'text_hash'  => $hash,
			),
			array( '%s', '%s', '%d', '%d', '%d', '%s', '%s' )
		);
		self::respond( 204 );
	}

	/** Reject requests that clearly come from another website. */
	private static function same_site() {
		$home   = wp_parse_url( home_url(), PHP_URL_HOST );
		$origin = isset( $_SERVER['HTTP_ORIGIN'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_ORIGIN'] ) ) : '';
		if ( '' === $origin ) {
			$origin = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
		}
		if ( '' === $origin ) {
			return true; // Some privacy tools strip both headers; rate limits still apply.
		}
		return strtolower( (string) wp_parse_url( $origin, PHP_URL_HOST ) ) === strtolower( (string) $home );
	}

	private static function within_limits() {
		$hour_key = 'acc_rl_h_' . gmdate( 'YmdH' );
		$hour     = (int) get_transient( $hour_key );
		if ( $hour >= self::HOURLY_LIMIT ) {
			return false;
		}

		$ip     = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ip_key = 'acc_rl_' . substr( hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) ), 0, 24 ); // IP itself is never stored.
		$per_ip = (int) get_transient( $ip_key );
		if ( $per_ip >= self::PER_IP_LIMIT ) {
			return false;
		}

		set_transient( $ip_key, $per_ip + 1, 10 * MINUTE_IN_SECONDS );
		set_transient( $hour_key, $hour + 1, HOUR_IN_SECONDS + 60 );
		return true;
	}

	/* ------------------------------------------------------------------ */
	/* Retention                                                           */
	/* ------------------------------------------------------------------ */

	public static function prune() {
		global $wpdb;
		$s      = ACC_Settings::get();
		$days   = max( 30, (int) $s['log_retention_days'] );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$table  = self::table();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin's own table, prepared queries.
		// nosemgrep -- reviewed: prepared statement, all values passed as %i/%s/%d placeholders.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', $table, $cutoff ) );

		// nosemgrep -- reviewed: prepared statement, all values passed as %i/%s/%d placeholders.
		$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
		if ( $count > self::MAX_ROWS ) {
			// nosemgrep -- reviewed: prepared statement, all values passed as %i/%s/%d placeholders.
			$keep_from = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i ORDER BY id DESC LIMIT 1 OFFSET %d', $table, self::MAX_ROWS - 1 ) );
			if ( $keep_from > 0 ) {
				// nosemgrep -- reviewed: prepared statement, all values passed as %i/%s/%d placeholders.
				$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id < %d', $table, $keep_from ) );
			}
		}
		// phpcs:enable
	}

	/* ------------------------------------------------------------------ */
	/* Admin: summary, recent records, search, export                      */
	/* ------------------------------------------------------------------ */

	public static function render_admin() {
		if ( ! current_user_can( 'manage_options' ) ) { // nosemgrep -- reviewed: log is admin-only.
			return;
		}
		global $wpdb;
		$table = self::table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin's own table, prepared queries, admin screen only.
		$since = gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS );
		// nosemgrep -- reviewed: prepared statement, all values passed as %i/%s/%d placeholders.
		$stats = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) AS total, COALESCE(SUM(analytics),0) AS a, COALESCE(SUM(marketing),0) AS m FROM %i WHERE created_at >= %s', $table, $since ) );
		// nosemgrep -- reviewed: prepared statement, all values passed as %i/%s/%d placeholders.
		$all = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );

		// Search is a read-only GET filter on the admin's own screen.
		$search = isset( $_GET['acc_consent_id'] ) ? strtolower( sanitize_text_field( wp_unslash( $_GET['acc_consent_id'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' !== $search && preg_match( '/^[0-9a-f]{16}$/', $search ) ) {
			// nosemgrep -- reviewed: prepared statement, all values passed as %i/%s/%d placeholders.
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE consent_id = %s ORDER BY id DESC LIMIT 200', $table, $search ) );
		} else {
			$search = '';
			// nosemgrep -- reviewed: prepared statement, all values passed as %i/%s/%d placeholders.
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d', $table, 25 ) );
		}
		// phpcs:enable

		$total = $stats ? (int) $stats->total : 0;
		$pct   = static function ( $n ) use ( $total ) {
			return $total ? round( 100 * (int) $n / $total ) . '%' : '–';
		};
		$texts = get_option( self::TEXTS_OPTION, array() );
		?>
		<h3><?php esc_html_e( 'Last 30 days', 'agency-cookie-consent' ); ?></h3>
		<p class="acc-log-stats">
			<strong><?php echo esc_html( number_format_i18n( $total ) ); ?></strong> <?php esc_html_e( 'choices recorded', 'agency-cookie-consent' ); ?> ·
			<strong><?php echo esc_html( $pct( $stats ? $stats->a : 0 ) ); ?></strong> <?php esc_html_e( 'allowed analytics', 'agency-cookie-consent' ); ?> ·
			<strong><?php echo esc_html( $pct( $stats ? $stats->m : 0 ) ); ?></strong> <?php esc_html_e( 'allowed marketing', 'agency-cookie-consent' ); ?> ·
			<?php
			/* translators: %s: number of records. */
			echo esc_html( sprintf( __( '%s records stored in total', 'agency-cookie-consent' ), number_format_i18n( $all ) ) );
			?>
		</p>

		<p>
			<label for="acc-log-search"><?php esc_html_e( 'Find a visitor by consent ID', 'agency-cookie-consent' ); ?></label><br>
			<input type="search" id="acc-log-search" class="regular-text code" maxlength="16" pattern="[0-9a-fA-F]{16}" value="<?php echo esc_attr( $search ); ?>" placeholder="e.g. 3f9a0c12b4d5e6f7" />
			<button type="button" class="button" id="acc-log-search-go"><?php esc_html_e( 'Search', 'agency-cookie-consent' ); ?></button>
			<?php if ( $search ) : ?>
				<a class="button-link" href="<?php echo esc_url( admin_url( 'options-general.php?page=' . ACC_Settings::PAGE . '#log' ) ); ?>"><?php esc_html_e( 'Clear', 'agency-cookie-consent' ); ?></a>
			<?php endif; ?>
		</p>

		<table class="widefat striped acc-log-table">
			<thead><tr>
				<th><?php esc_html_e( 'Date (UTC)', 'agency-cookie-consent' ); ?></th>
				<th><?php esc_html_e( 'Consent ID', 'agency-cookie-consent' ); ?></th>
				<th><?php esc_html_e( 'Analytics', 'agency-cookie-consent' ); ?></th>
				<th><?php esc_html_e( 'Marketing', 'agency-cookie-consent' ); ?></th>
				<th><?php esc_html_e( 'How', 'agency-cookie-consent' ); ?></th>
				<th><?php esc_html_e( 'Version', 'agency-cookie-consent' ); ?></th>
				<th><?php esc_html_e( 'Wording', 'agency-cookie-consent' ); ?></th>
			</tr></thead>
			<tbody>
			<?php if ( ! $rows ) : ?>
				<tr><td colspan="7"><?php esc_html_e( 'No records yet.', 'agency-cookie-consent' ); ?></td></tr>
			<?php endif; ?>
			<?php
			$labels = array(
				'accept_all' => __( 'Accept all', 'agency-cookie-consent' ),
				'reject_all' => __( 'Reject all', 'agency-cookie-consent' ),
				'custom'     => __( 'Preferences', 'agency-cookie-consent' ),
				'ok'         => __( 'OK (analytics on)', 'agency-cookie-consent' ),
			);
			foreach ( (array) $rows as $r ) :
				?>
				<tr>
					<td><?php echo esc_html( $r->created_at ); ?></td>
					<td><code><?php echo esc_html( $r->consent_id ); ?></code></td>
					<td><?php echo $r->analytics ? esc_html__( 'Yes', 'agency-cookie-consent' ) : esc_html__( 'No', 'agency-cookie-consent' ); ?></td>
					<td><?php echo $r->marketing ? esc_html__( 'Yes', 'agency-cookie-consent' ) : esc_html__( 'No', 'agency-cookie-consent' ); ?></td>
					<td><?php echo esc_html( $labels[ $r->method ] ?? $r->method ); ?></td>
					<td><?php echo esc_html( $r->version ); ?></td>
					<td><code><?php echo esc_html( $r->text_hash ); ?></code></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>

		<p>
			<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=acc_export' ), 'acc_export' ) ); ?>"><?php esc_html_e( 'Download full log (CSV)', 'agency-cookie-consent' ); ?></a>
			<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=acc_export_texts' ), 'acc_export_texts' ) ); ?>"><?php esc_html_e( 'Download banner wording history (JSON)', 'agency-cookie-consent' ); ?></a>
		</p>

		<?php if ( is_array( $texts ) && $texts ) : ?>
			<h3><?php esc_html_e( 'Banner wording shown to visitors', 'agency-cookie-consent' ); ?></h3>
			<p class="description"><?php esc_html_e( 'The "Wording" code in each record matches one of these, so you can show exactly what a visitor was told.', 'agency-cookie-consent' ); ?></p>
			<?php foreach ( array_reverse( $texts, true ) as $hash => $snap ) : ?>
				<details class="acc-log-text">
					<summary><code><?php echo esc_html( $hash ); ?></code> — <?php echo esc_html( $snap['first_used'] ?? '' ); ?> UTC · <?php echo esc_html( 'optout' === ( $snap['text']['mode'] ?? '' ) ? __( 'opt-out mode', 'agency-cookie-consent' ) : __( 'opt-in mode', 'agency-cookie-consent' ) ); ?></summary>
					<dl>
						<?php foreach ( (array) ( $snap['text'] ?? array() ) as $k => $v ) : ?>
							<dt><?php echo esc_html( $k ); ?></dt><dd><?php echo esc_html( is_scalar( $v ) ? (string) $v : '' ); ?></dd>
						<?php endforeach; ?>
					</dl>
				</details>
			<?php endforeach; ?>
		<?php endif; ?>
		<?php
	}

	/** Neutralise spreadsheet formulas in exported cells. */
	private static function csv_cell( $v ) {
		$v = (string) $v;
		return preg_match( '/^[=+\-@\t\r]/', $v ) ? "'" . $v : $v;
	}

	public static function export_csv() {
		if ( ! current_user_can( 'manage_options' ) ) { // nosemgrep -- reviewed: export is admin-only.
			wp_die( esc_html__( 'You are not allowed to export the consent log.', 'agency-cookie-consent' ), 403 );
		}
		check_admin_referer( 'acc_export' );
		global $wpdb;
		$table = self::table();

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="consent-log-' . sanitize_file_name( wp_parse_url( home_url(), PHP_URL_HOST ) ) . '-' . gmdate( 'Y-m-d' ) . '.csv"' );
		header( 'X-Content-Type-Options: nosniff' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming to the browser.
		fputcsv( $out, array( 'record_id', 'consent_id', 'created_at_utc', 'analytics', 'marketing', 'method', 'consent_version', 'wording_hash' ) );
		$last = 0;
		do {
			// nosemgrep -- reviewed: prepared statement, all values passed as %i/%s/%d placeholders.
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE id > %d ORDER BY id ASC LIMIT %d', $table, $last, self::EXPORT_BATCH ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin's own table.
			foreach ( $rows as $r ) {
				fputcsv( $out, array_map( array( __CLASS__, 'csv_cell' ), array( $r['id'], $r['consent_id'], $r['created_at'], $r['analytics'], $r['marketing'], $r['method'], $r['version'], $r['text_hash'] ) ) );
				$last = (int) $r['id'];
			}
			$fetched = count( $rows );
		} while ( self::EXPORT_BATCH === $fetched );
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	public static function export_texts() {
		if ( ! current_user_can( 'manage_options' ) ) { // nosemgrep -- reviewed: export is admin-only.
			wp_die( esc_html__( 'You are not allowed to export this.', 'agency-cookie-consent' ), 403 );
		}
		check_admin_referer( 'acc_export_texts' );
		nocache_headers();
		header( 'Content-Disposition: attachment; filename="banner-wording-' . sanitize_file_name( wp_parse_url( home_url(), PHP_URL_HOST ) ) . '-' . gmdate( 'Y-m-d' ) . '.json"' );
		wp_send_json( get_option( self::TEXTS_OPTION, array() ) );
	}

	/* ------------------------------------------------------------------ */
	/* Suggested privacy policy wording (Settings → Privacy)               */
	/* ------------------------------------------------------------------ */

	public static function privacy_policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$content = '<p>' . esc_html__( 'We use a cookie called acc_consent to remember your cookie choices. It contains your choices, the date and a random ID, and lasts up to the period shown in our cookie banner settings.', 'agency-cookie-consent' ) . '</p>'
			. '<p>' . esc_html__( 'To show that we respect your choices, we keep a record of each choice on our own website: the random ID, what you chose, when, and the wording of the banner you saw. We do not record your IP address or name in this log. Records are deleted automatically after the retention period we have set.', 'agency-cookie-consent' ) . '</p>'
			. '<p>' . esc_html__( 'If we use Google Analytics in opt-out mode, it is used only to produce statistics that help us improve this website, with Google signals and advertising features switched off. You can switch it off at any time using the cookie settings link.', 'agency-cookie-consent' ) . '</p>';
		wp_add_privacy_policy_content( 'Agency Cookie Consent', wp_kses_post( $content ) );
	}
}

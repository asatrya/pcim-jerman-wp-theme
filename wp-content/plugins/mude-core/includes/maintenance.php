<?php
/**
 * Maintenance mode, switched in Settings > Mode pemeliharaan.
 *
 * While it is on, visitors are sent to a notice and only Administrators use the site and wp-admin.
 * The sign-in screen stays open. For the cutover, when this plugin may not be active yet, there is
 * wp-content/mu-plugins/maintenance.php.
 *
 * A page cache in front of WordPress keeps serving its copies, so each change of the switch empties it.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_init', 'mude_core_register_maintenance' );
add_action( 'admin_menu', 'mude_core_maintenance_menu' );
add_action( 'admin_notices', 'mude_core_maintenance_warning' );
// Before Polylang, the sitemaps and the canonical redirect of WordPress.
add_action( 'template_redirect', 'mude_core_guard_site', 0 );
add_action( 'admin_init', 'mude_core_guard_wp_admin', 0 );
// After rest_cookie_check_errors (100): a cookie without nonce is no sign-in.
add_filter( 'rest_authentication_errors', 'mude_core_guard_rest', 101 );
// The first save adds the option, later ones update it. Neither runs when the value stays the same.
add_action( 'add_option_mude_maintenance', 'mude_core_purge_page_cache', 10, 0 );
add_action( 'update_option_mude_maintenance', 'mude_core_purge_page_cache', 10, 0 );

function mude_core_maintenance_active(): bool {
	return '1' === get_option( 'mude_maintenance' );
}

/** Whether this request must see the notice instead of the site. */
function mude_core_maintenance_blocked(): bool {
	return mude_core_maintenance_active() && ! current_user_can( 'manage_options' );
}

/** Returns the address of the notice. */
function mude_core_maintenance_url(): string {
	return home_url( '/?maintenance=1' );
}

function mude_core_maintenance_redirect( string $url ): void {
	// A stored redirect would outlast the mode.
	nocache_headers();
	wp_safe_redirect( $url, 302 );
	exit;
}

/** Sends visitors to the notice, and answers 503 there. */
function mude_core_guard_site(): void {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read only: which page is asked for.
	$on_notice = isset( $_GET['maintenance'] );

	if ( ! mude_core_maintenance_blocked() ) {
		// Someone reloads the notice after the end of the maintenance.
		if ( $on_notice && ! mude_core_maintenance_active() ) {
			mude_core_maintenance_redirect( home_url( '/' ) );
		}
		return;
	}
	if ( ! $on_notice ) {
		mude_core_maintenance_redirect( mude_core_maintenance_url() );
	}

	header( 'Retry-After: 3600' );
	wp_die(
		'<p lang="id">Situs ini sedang dalam pemeliharaan. Silakan kembali lagi nanti.</p>'
		. '<p lang="de">Diese Website wird gerade gewartet. Bitte besuchen Sie uns später wieder.</p>'
		. '<p lang="en">This website is under maintenance. Please come back later.</p>',
		esc_html( get_bloginfo( 'name' ) ),
		array( 'response' => 503 )
	);
}

/** Signed-in accounts other than Administrators get the notice in place of wp-admin. */
function mude_core_guard_wp_admin(): void {
	// Signed-out requests to admin-ajax.php and admin-post.php keep working.
	if ( ! wp_doing_ajax() && is_user_logged_in() && mude_core_maintenance_blocked() ) {
		mude_core_maintenance_redirect( mude_core_maintenance_url() );
	}
}

/**
 * The REST API shows the content too. A program gets an error, not a redirect.
 *
 * @param WP_Error|true|null $result Result of the earlier checks.
 * @return WP_Error|true|null
 */
function mude_core_guard_rest( $result ) {
	if ( is_wp_error( $result ) || ! mude_core_maintenance_blocked() ) {
		return $result;
	}
	return new WP_Error( 'mude_maintenance', 'Situs ini sedang dalam pemeliharaan.', array( 'status' => 503 ) );
}

/**
 * Asks the Varnish cache of the hosting provider to drop every page of the site.
 *
 * This is the request that the one.com plugin sends for "Clear Performance Cache". A host without
 * such a cache refuses it, and then the Administrator is told to clear the cache by hand.
 */
function mude_core_purge_page_cache(): void {
	$response = wp_remote_request(
		home_url( '/.*' ),
		array(
			'method'  => 'PURGE',
			'headers' => array(
				'X-VC-Purge-Method' => 'regex',
				'X-VC-Purge-Host'   => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
			),
		)
	);

	// add_settings_error() exists in wp-admin only.
	if ( 200 !== wp_remote_retrieve_response_code( $response ) && function_exists( 'add_settings_error' ) ) {
		add_settings_error(
			'mude_maintenance',
			'mude_cache_not_purged',
			'Pilihan tersimpan, tetapi cache tidak dapat dikosongkan otomatis. Jika hosting memakai cache, kosongkan secara manual.',
			'warning'
		);
	}
}

function mude_core_register_maintenance(): void {
	register_setting(
		'mude_maintenance',
		'mude_maintenance',
		array(
			'type'              => 'string',
			'sanitize_callback' => 'mude_core_sanitize_maintenance',
		)
	);
}

/**
 * Cleans the switch before it is stored.
 *
 * @param mixed $input Unslashed input.
 */
function mude_core_sanitize_maintenance( $input ): string {
	return '1' === $input ? '1' : '0';
}

function mude_core_maintenance_menu(): void {
	add_options_page(
		'Mode pemeliharaan',
		'Mode pemeliharaan',
		'manage_options',
		'mude_maintenance',
		'mude_core_maintenance_screen'
	);
}

function mude_core_maintenance_screen(): void {
	?>
	<div class="wrap">
		<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
		<form action="options.php" method="post">
			<?php settings_fields( 'mude_maintenance' ); ?>
			<p>
				<label>
					<input type="checkbox" name="mude_maintenance" value="1" <?php checked( mude_core_maintenance_active() ); ?>>
					Aktifkan mode pemeliharaan
				</label>
			</p>
			<p class="description">Selama aktif, pengunjung dialihkan ke pemberitahuan pemeliharaan dalam tiga bahasa. Hanya Administrator yang dapat memakai situs dan wp-admin; Editor juga melihat pemberitahuan. Halaman masuk tetap terbuka. Cache halaman hosting (Varnish) dikosongkan otomatis saat pilihan ini diubah. Jika hosting memakai cache lain, kosongkan secara manual.</p>
			<?php submit_button( 'Simpan' ); ?>
		</form>
	</div>
	<?php
}

/** Administrators see the normal site, so wp-admin reminds them. */
function mude_core_maintenance_warning(): void {
	if ( ! mude_core_maintenance_active() || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	printf(
		'<div class="notice notice-warning" id="mude-maintenance-active"><p><strong>Mode pemeliharaan aktif.</strong> Pengunjung tidak dapat membuka situs. <a href="%s">Ubah</a></p></div>',
		esc_url( admin_url( 'options-general.php?page=mude_maintenance' ) )
	);
}

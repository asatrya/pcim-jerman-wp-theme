<?php
/**
 * Plugin Name: Maintenance mode
 * Description: Visitors see a short notice while Administrators keep working. Delete this file to turn it off.
 *
 * @package Mude
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'init',
	static function () {
		if (
			( defined( 'WP_CLI' ) && WP_CLI )
			|| current_user_can( 'manage_options' )
			// Not $pagenow: it comes from the address, so a visitor can fake it.
			|| 'wp-login.php' === basename( $_SERVER['SCRIPT_FILENAME'] ?? '' )
			// WordPress itself sends a signed-out visitor of wp-admin to the sign-in screen.
			|| ( is_admin() && ! is_user_logged_in() )
		) {
			return;
		}

		header( 'Retry-After: 3600' );
		wp_die(
			'<p lang="id">Situs ini sedang dalam pemeliharaan. Silakan kembali lagi nanti.</p>'
			. '<p lang="de">Diese Website wird gerade gewartet. Bitte besuchen Sie uns später wieder.</p>'
			. '<p lang="en">This website is under maintenance. Please come back later.</p>',
			esc_html( get_bloginfo( 'name' ) ),
			array( 'response' => 503 )
		);
	},
	0
);

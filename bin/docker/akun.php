<?php
/**
 * Adds the two accounts of the copy, with the passwords of .env. Run by bin/salinan.sh.
 * The accounts of a restored site stay as they are.
 */

defined( 'ABSPATH' ) || exit;

$akun = array(
	'salinan-admin'  => array( 'administrator', getenv( 'MUDE_ADMIN_PASSWORD' ) ),
	'salinan-editor' => array( 'editor', getenv( 'MUDE_EDITOR_PASSWORD' ) ),
);
foreach ( $akun as $login => list( $peran, $sandi ) ) {
	$user = get_user_by( 'login', $login );
	$id   = wp_insert_user(
		array(
			'ID'         => $user ? $user->ID : 0,
			'user_login' => $login,
			'user_pass'  => $user ? wp_hash_password( $sandi ) : $sandi,
			'user_email' => "$login@example.com",
			'role'       => $peran,
		)
	);
	if ( is_wp_error( $id ) ) {
		WP_CLI::error( "$login: " . $id->get_error_message() );
	}
}

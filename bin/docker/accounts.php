<?php
/**
 * Adds the two accounts of the copy, with the passwords of .env. Run by bin/site-copy.sh.
 * The accounts of a restored site stay as they are.
 */

defined( 'ABSPATH' ) || exit;

$account = array(
	'copy-admin'  => array( 'administrator', getenv( 'MUDE_ADMIN_PASSWORD' ) ),
	'copy-editor' => array( 'editor', getenv( 'MUDE_EDITOR_PASSWORD' ) ),
);
foreach ( $account as $login => list( $role, $password ) ) {
	$user = get_user_by( 'login', $login );
	$id   = wp_insert_user(
		array(
			'ID'         => $user ? $user->ID : 0,
			'user_login' => $login,
			'user_pass'  => $user ? wp_hash_password( $password ) : $password,
			'user_email' => "$login@example.com",
			'role'       => $role,
		)
	);
	if ( is_wp_error( $id ) ) {
		WP_CLI::error( "$login: " . $id->get_error_message() );
	}
}

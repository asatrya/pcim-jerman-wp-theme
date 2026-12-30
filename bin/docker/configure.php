<?php
/**
 * Brings the local site to the wanted state. Run by setup.sh through WP-CLI.
 * Local only: it is not part of the theme or the plugin.
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'PLL' ) || ! function_exists( 'mude_core_languages' ) || 'mude' !== get_stylesheet() ) {
	WP_CLI::error( 'Polylang, mude-core or the theme mude is not active.' );
}

$check = static function ( $result ) {
	if ( is_wp_error( $result ) && $result->has_errors() ) {
		WP_CLI::error( $result );
	}
	return $result;
};

$url = getenv( 'MUDE_URL' );
update_option( 'home', $url );
update_option( 'siteurl', $url );
update_option( 'WPLANG', 'id_ID' );

$account = array(
	'admin'  => array( 'administrator', getenv( 'MUDE_ADMIN_PASSWORD' ) ),
	'editor' => array( 'editor', getenv( 'MUDE_EDITOR_PASSWORD' ) ),
);
foreach ( $account as $login => list( $role, $password ) ) {
	$user = get_user_by( 'login', $login );
	if ( ! $user ) {
		$check(
			wp_insert_user(
				array(
					'user_login' => $login,
					'user_pass'  => $password,
					'user_email' => "$login@example.com",
					'role'       => $role,
				)
			)
		);
	} elseif ( ! wp_check_password( $password, $user->user_pass, $user->ID ) ) {
		wp_set_password( $password, $user->ID );
	}
}

$options = array(
	'force_lang'    => 1,     // Language from the directory in the URL.
	'rewrite'       => true,  // /de/ instead of /language/de/.
	'hide_default'  => true,
	'redirect_lang' => true,  // The front page is /de/, not /de/startseite/.
	'browser'       => false,
);
foreach ( $options as $key => $value ) {
	$check( PLL()->options->set( $key, $value ) );
}

$language = PLL()->model->languages;
$fresh   = ! $language->has();
$locales  = array(
	'id' => 'id_ID',
	'de' => 'de_DE',
	'en' => 'en_GB',
);
$order = 0;
foreach ( mude_core_languages() as $code => $name ) {
	if ( ! $language->get( $code ) ) {
		$check(
			$language->add(
				array(
					'slug'       => $code,
					'name'       => $name,
					'locale'     => $locales[ $code ],
					'term_group' => $order,
				)
			)
		);
	}
	++$order;
}
$check( $language->update_default( 'id' ) );
if ( $fresh ) {
	PLL()->model->set_language_in_mass();
}

if ( '/%postname%/' !== get_option( 'permalink_structure' ) ) {
	$GLOBALS['wp_rewrite']->set_permalink_structure( '/%postname%/' );
}
// WordPress rebuilds the rules on the next page load, then with all Polylang filters active.
delete_option( 'rewrite_rules' );

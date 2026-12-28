<?php
/**
 * Brings the local site to the wanted state. Run by siapkan.sh through WP-CLI.
 * Local only: it is not part of the theme or the plugin.
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'PLL' ) || ! function_exists( 'mude_core_bahasa' ) || 'mude' !== get_stylesheet() ) {
	WP_CLI::error( 'Polylang, mude-core or the theme mude is not active.' );
}

$periksa = static function ( $hasil ) {
	if ( is_wp_error( $hasil ) && $hasil->has_errors() ) {
		WP_CLI::error( $hasil );
	}
	return $hasil;
};

$url = getenv( 'MUDE_URL' );
update_option( 'home', $url );
update_option( 'siteurl', $url );
update_option( 'WPLANG', 'id_ID' );

$akun = array(
	'admin'  => array( 'administrator', getenv( 'MUDE_ADMIN_PASSWORD' ) ),
	'editor' => array( 'editor', getenv( 'MUDE_EDITOR_PASSWORD' ) ),
);
foreach ( $akun as $login => list( $peran, $sandi ) ) {
	$user = get_user_by( 'login', $login );
	if ( ! $user ) {
		$periksa(
			wp_insert_user(
				array(
					'user_login' => $login,
					'user_pass'  => $sandi,
					'user_email' => "$login@example.com",
					'role'       => $peran,
				)
			)
		);
	} elseif ( ! wp_check_password( $sandi, $user->user_pass, $user->ID ) ) {
		wp_set_password( $sandi, $user->ID );
	}
}

$opsi = array(
	'force_lang'    => 1,     // Language from the directory in the URL.
	'rewrite'       => true,  // /de/ instead of /language/de/.
	'hide_default'  => true,
	'redirect_lang' => true,  // The front page is /de/, not /de/startseite/.
	'browser'       => false,
);
foreach ( $opsi as $kunci => $nilai ) {
	$periksa( PLL()->options->set( $kunci, $nilai ) );
}

$bahasa = PLL()->model->languages;
$baru   = ! $bahasa->has();
$lokal  = array(
	'id' => 'id_ID',
	'de' => 'de_DE',
	'en' => 'en_GB',
);
$urutan = 0;
foreach ( mude_core_bahasa() as $kode => $nama ) {
	if ( ! $bahasa->get( $kode ) ) {
		$periksa(
			$bahasa->add(
				array(
					'slug'       => $kode,
					'name'       => $nama,
					'locale'     => $lokal[ $kode ],
					'term_group' => $urutan,
				)
			)
		);
	}
	++$urutan;
}
$periksa( $bahasa->update_default( 'id' ) );
if ( $baru ) {
	PLL()->model->set_language_in_mass();
}

if ( '/%postname%/' !== get_option( 'permalink_structure' ) ) {
	$GLOBALS['wp_rewrite']->set_permalink_structure( '/%postname%/' );
}
// WordPress rebuilds the rules on the next page load, then with all Polylang filters active.
delete_option( 'rewrite_rules' );

<?php
/**
 * Texts of the theme in three languages.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Returns the language of the request: 'id', 'de' or 'en'. It is 'id' without Polylang.
 */
function mude_bahasa(): string {
	$kode = function_exists( 'pll_current_language' ) ? pll_current_language( 'slug' ) : false;
	// The editor preview renders in the language of the page (inc/editor.php).
	return (string) apply_filters( 'mude_bahasa', in_array( $kode, array( 'id', 'de', 'en' ), true ) ? $kode : 'id' );
}

/**
 * Returns a text in the wanted language. The result is not escaped.
 *
 * @param string      $id     The Indonesian text, which is the key of the tables.
 * @param string|null $bahasa 'id', 'de' or 'en'. Null for the language of the request.
 * @return string The translation, or the Indonesian text if there is none.
 */
function mude_teks( string $id, ?string $bahasa = null ): string {
	static $tabel = null;

	$bahasa ??= mude_bahasa();
	if ( 'id' === $bahasa ) {
		return $id;
	}
	$tabel ??= ( require __DIR__ . '/teks-tambahan.php' ) + ( require __DIR__ . '/teks-tabel.php' );
	if ( isset( $tabel[ $id ][ $bahasa ] ) ) {
		return $tabel[ $id ][ $bahasa ];
	}
	if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
		error_log( "mude: no '$bahasa' translation for: $id" ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}
	return $id;
}

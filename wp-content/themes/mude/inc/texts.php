<?php
/**
 * Texts of the theme in three languages.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Returns the language of the request: 'id', 'de' or 'en'. It is 'id' without Polylang.
 */
function mude_language(): string {
	$code = function_exists( 'pll_current_language' ) ? pll_current_language( 'slug' ) : false;
	// The editor preview renders in the language of the page (inc/editor.php).
	return (string) apply_filters( 'mude_language', in_array( $code, array( 'id', 'de', 'en' ), true ) ? $code : 'id' );
}

/**
 * Returns a text in the wanted language. The result is not escaped.
 *
 * @param string      $id     The Indonesian text, which is the key of the tables.
 * @param string|null $language 'id', 'de' or 'en'. Null for the language of the request.
 * @return string The translation, or the Indonesian text if there is none.
 */
function mude_text( string $id, ?string $language = null ): string {
	static $table = null;

	$language ??= mude_language();
	if ( 'id' === $language ) {
		return $id;
	}
	$table ??= ( require __DIR__ . '/texts-extra.php' ) + ( require __DIR__ . '/texts-table.php' );
	if ( isset( $table[ $id ][ $language ] ) ) {
		return $table[ $id ][ $language ];
	}
	if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
		error_log( "mude: no '$language' translation for: $id" ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}
	return $id;
}

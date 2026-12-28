<?php
/**
 * Languages and helpers for three-language texts.
 *
 * A "Teks" is always array{id:string,de:string,en:string}.
 */

defined( 'ABSPATH' ) || exit;

// The URL alone decides the language (ADR-005). Polylang reads this constant on
// plugins_loaded, so it must be set while the plugin files load. A theme is too late.
if ( ! defined( 'PLL_COOKIE' ) ) {
	define( 'PLL_COOKIE', false );
}

/**
 * Returns the site languages, default language first.
 *
 * @return array<string,string> Language code => name.
 */
function mude_core_bahasa(): array {
	return array(
		'id' => 'Indonesia',
		'de' => 'Deutsch',
		'en' => 'English',
	);
}

/**
 * Turns form input into a clean Teks. Unknown keys are dropped, missing ones become ''.
 *
 * @param mixed $masukan   Unslashed input, normally an array keyed by language code.
 * @param bool  $multibaris Whether to keep line breaks.
 * @return array{id:string,de:string,en:string}
 */
function mude_core_bersihkan_teks( $masukan, bool $multibaris = false ): array {
	$teks = array();
	foreach ( array_keys( mude_core_bahasa() ) as $kode ) {
		$nilai = is_array( $masukan ) ? ( $masukan[ $kode ] ?? '' ) : '';
		$nilai = is_string( $nilai ) ? $nilai : '';

		$teks[ $kode ] = $multibaris ? sanitize_textarea_field( $nilai ) : sanitize_text_field( $nilai );
	}
	return $teks;
}

/**
 * Tells whether a Teks has a text in every language.
 *
 * @param mixed $teks Teks to test.
 */
function mude_core_teks_lengkap( $teks ): bool {
	foreach ( array_keys( mude_core_bahasa() ) as $kode ) {
		if ( ! is_array( $teks ) || ! is_string( $teks[ $kode ] ?? null ) || '' === trim( $teks[ $kode ] ) ) {
			return false;
		}
	}
	return true;
}

/**
 * Prints one labelled input per language, named $nama[id], $nama[de] and $nama[en].
 *
 * @param string $nama       Field name, may itself contain brackets.
 * @param string $label      Label, already translated. The language name is added.
 * @param array  $teks       Current Teks.
 * @param bool   $multibaris Whether to print textareas.
 */
function mude_core_input_teks( string $nama, string $label, array $teks, bool $multibaris = false ): void {
	foreach ( mude_core_bahasa() as $kode => $bahasa ) {
		$nama_input = $nama . '[' . $kode . ']';
		$id         = trim( preg_replace( '/[^A-Za-z0-9_]+/', '-', $nama_input ), '-' );
		$nilai      = $teks[ $kode ] ?? '';

		printf( '<p><label for="%s">%s</label><br>', esc_attr( $id ), esc_html( "$label ($bahasa)" ) );
		if ( $multibaris ) {
			printf(
				'<textarea class="widefat" rows="4" id="%s" name="%s" lang="%s">%s</textarea>',
				esc_attr( $id ),
				esc_attr( $nama_input ),
				esc_attr( $kode ),
				esc_textarea( $nilai )
			);
		} else {
			printf(
				'<input type="text" class="widefat" id="%s" name="%s" lang="%s" value="%s">',
				esc_attr( $id ),
				esc_attr( $nama_input ),
				esc_attr( $kode ),
				esc_attr( $nilai )
			);
		}
		echo '</p>';
	}
}

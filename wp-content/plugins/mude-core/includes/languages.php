<?php
/**
 * Languages and helpers for three-language texts.
 *
 * A "Text" is always array{id:string,de:string,en:string}.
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
function mude_core_languages(): array {
	return array(
		'id' => 'Indonesia',
		'de' => 'Deutsch',
		'en' => 'English',
	);
}

/**
 * Turns form input into a clean Text. Unknown keys are dropped, missing ones become ''.
 *
 * @param mixed $input   Unslashed input, normally an array keyed by language code.
 * @param bool  $multiline Whether to keep line breaks.
 * @return array{id:string,de:string,en:string}
 */
function mude_core_sanitize_text( $input, bool $multiline = false ): array {
	$text = array();
	foreach ( array_keys( mude_core_languages() ) as $code ) {
		$value = is_array( $input ) ? ( $input[ $code ] ?? '' ) : '';
		$value = is_string( $value ) ? $value : '';

		$text[ $code ] = $multiline ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
	}
	return $text;
}

/**
 * Tells whether a Text has a text in every language.
 *
 * @param mixed $text Text to test.
 */
function mude_core_text_complete( $text ): bool {
	foreach ( array_keys( mude_core_languages() ) as $code ) {
		if ( ! is_array( $text ) || ! is_string( $text[ $code ] ?? null ) || '' === trim( $text[ $code ] ) ) {
			return false;
		}
	}
	return true;
}

/**
 * Prints one labelled input per language, named $name[id], $name[de] and $name[en].
 *
 * @param string $name       Field name, may itself contain brackets.
 * @param string $label      Label, already translated. The language name is added.
 * @param array  $text       Current Text.
 * @param bool   $multiline Whether to print textareas.
 */
function mude_core_input_text( string $name, string $label, array $text, bool $multiline = false ): void {
	foreach ( mude_core_languages() as $code => $language ) {
		$input_name = $name . '[' . $code . ']';
		$id         = trim( preg_replace( '/[^A-Za-z0-9_]+/', '-', $input_name ), '-' );
		$value      = $text[ $code ] ?? '';

		printf( '<p><label for="%s">%s</label><br>', esc_attr( $id ), esc_html( "$label ($language)" ) );
		if ( $multiline ) {
			printf(
				'<textarea class="widefat" rows="4" id="%s" name="%s" lang="%s">%s</textarea>',
				esc_attr( $id ),
				esc_attr( $input_name ),
				esc_attr( $code ),
				esc_textarea( $value )
			);
		} else {
			printf(
				'<input type="text" class="widefat" id="%s" name="%s" lang="%s" value="%s">',
				esc_attr( $id ),
				esc_attr( $input_name ),
				esc_attr( $code ),
				esc_attr( $value )
			);
		}
		echo '</p>';
	}
}

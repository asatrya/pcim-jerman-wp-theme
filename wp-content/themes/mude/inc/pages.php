<?php
/**
 * Finds pages by their key (page meta "mude_page_key") and language, never by slug or title.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Returns the published pages that have a key. It queries once per request.
 *
 * @return array<string,array<string,int>> Page key => language => page ID.
 */
function mude_pages(): array {
	static $pages = null;
	if ( null !== $pages ) {
		return $pages;
	}
	$pages = array();
	$list  = get_posts(
		array(
			'post_type'   => 'page',
			'post_status' => 'publish',
			'meta_key'    => 'mude_page_key', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'numberposts' => -1,
			'orderby'     => 'ID',
			'order'       => 'ASC',
			'lang'        => '', // All languages: Polylang would otherwise filter by the current one.
		)
	);
	foreach ( $list as $page ) {
		$key  = (string) get_post_meta( $page->ID, 'mude_page_key', true );
		$language = function_exists( 'pll_get_post_language' ) ? (string) pll_get_post_language( $page->ID ) : 'id';

		$pages[ $key ][ $language ] ??= $page->ID;
	}
	return $pages;
}

/**
 * Returns the URL of a page.
 *
 * @param string      $key  Page key, such as 'about'.
 * @param string|null $language Language. Null for the language of the request.
 * @return string The published page, or the home page of the language if it is missing.
 */
function mude_url( string $key, ?string $language = null ): string {
	$language ??= mude_language();
	$id       = mude_pages()[ $key ][ $language ] ?? 0;
	if ( $id ) {
		return (string) get_permalink( $id );
	}
	return function_exists( 'pll_home_url' ) ? pll_home_url( $language ) : home_url( '/' );
}

/**
 * Returns the page key of the requested page, or '' if it has none. The front page is 'home'.
 */
function mude_current_page_key(): string {
	if ( is_front_page() ) {
		return 'home';
	}
	return is_page() ? (string) get_post_meta( get_queried_object_id(), 'mude_page_key', true ) : '';
}

/**
 * Returns the links of the language switcher: to the same page in each language,
 * or to the home page of a language that has no translation.
 *
 * @return list<array{code:string,name:string,url:string,active:bool}> Empty without Polylang.
 */
function mude_language_links(): array {
	if ( ! function_exists( 'pll_the_languages' ) ) {
		return array();
	}
	$polylang = array_column(
		(array) pll_the_languages(
			array(
				'raw'           => 1,
				'hide_if_empty' => 0,
			)
		),
		null,
		'slug'
	);

	$links = array();
	$name   = array(
		'id' => 'Bahasa Indonesia',
		'de' => 'Deutsch',
		'en' => 'English',
	);
	foreach ( $name as $code => $label ) {
		if ( isset( $polylang[ $code ] ) ) {
			$links[] = array(
				'code'  => $code,
				'name'  => $label,
				'url'   => (string) $polylang[ $code ]['url'],
				'active' => (bool) $polylang[ $code ]['current_lang'],
			);
		}
	}
	return $links;
}

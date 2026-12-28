<?php
/**
 * Finds pages by their key (page meta "mude_kunci") and language, never by slug or title.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Returns the published pages that have a key. It queries once per request.
 *
 * @return array<string,array<string,int>> Page key => language => page ID.
 */
function mude_halaman(): array {
	static $halaman = null;
	if ( null !== $halaman ) {
		return $halaman;
	}
	$halaman = array();
	$daftar  = get_posts(
		array(
			'post_type'   => 'page',
			'post_status' => 'publish',
			'meta_key'    => 'mude_kunci', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'numberposts' => -1,
			'orderby'     => 'ID',
			'order'       => 'ASC',
			'lang'        => '', // All languages: Polylang would otherwise filter by the current one.
		)
	);
	foreach ( $daftar as $laman ) {
		$kunci  = (string) get_post_meta( $laman->ID, 'mude_kunci', true );
		$bahasa = function_exists( 'pll_get_post_language' ) ? (string) pll_get_post_language( $laman->ID ) : 'id';

		$halaman[ $kunci ][ $bahasa ] ??= $laman->ID;
	}
	return $halaman;
}

/**
 * Returns the URL of a page.
 *
 * @param string      $kunci  Page key, such as 'tentang'.
 * @param string|null $bahasa Language. Null for the language of the request.
 * @return string The published page, or the home page of the language if it is missing.
 */
function mude_url( string $kunci, ?string $bahasa = null ): string {
	$bahasa ??= mude_bahasa();
	$id       = mude_halaman()[ $kunci ][ $bahasa ] ?? 0;
	if ( $id ) {
		return (string) get_permalink( $id );
	}
	return function_exists( 'pll_home_url' ) ? pll_home_url( $bahasa ) : home_url( '/' );
}

/**
 * Returns the page key of the requested page, or '' if it has none. The front page is 'beranda'.
 */
function mude_kunci_halaman(): string {
	if ( is_front_page() ) {
		return 'beranda';
	}
	return is_page() ? (string) get_post_meta( get_queried_object_id(), 'mude_kunci', true ) : '';
}

/**
 * Returns the links of the language switcher: to the same page in each language,
 * or to the home page of a language that has no translation.
 *
 * @return list<array{kode:string,nama:string,url:string,aktif:bool}> Empty without Polylang.
 */
function mude_tautan_bahasa(): array {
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

	$tautan = array();
	$nama   = array(
		'id' => 'Bahasa Indonesia',
		'de' => 'Deutsch',
		'en' => 'English',
	);
	foreach ( $nama as $kode => $label ) {
		if ( isset( $polylang[ $kode ] ) ) {
			$tautan[] = array(
				'kode'  => $kode,
				'nama'  => $label,
				'url'   => (string) $polylang[ $kode ]['url'],
				'aktif' => (bool) $polylang[ $kode ]['current_lang'],
			);
		}
	}
	return $tautan;
}

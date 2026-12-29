<?php
/**
 * Theme setup.
 */

defined( 'ABSPATH' ) || exit;

// The legal name. It is the brand in the header and in the page titles, whatever the site title says.
const MUDE_NAMA = 'Muhammadiyah Deutschland e.V.';

require __DIR__ . '/inc/teks.php';
require __DIR__ . '/inc/halaman.php';
require __DIR__ . '/inc/bagian.php';
require __DIR__ . '/inc/blok.php';
require __DIR__ . '/inc/kunci.php';
require __DIR__ . '/inc/editor.php';
require __DIR__ . '/inc/isi-awal.php';
require __DIR__ . '/inc/fallback.php';

add_action( 'after_setup_theme', 'mude_siapkan_tema' );
add_action( 'init', 'mude_buang_bawaan' );
add_action( 'wp_enqueue_scripts', 'mude_muat_aset' );
add_action( 'wp', 'mude_tanpa_cookie_bahasa', 6 ); // Polylang sets its cookie at priority 7.
add_filter( 'body_class', 'mude_kelas_body' );
add_filter( 'document_title_separator', 'mude_pemisah_judul' );
add_filter( 'document_title_parts', 'mude_judul_dokumen' );

/**
 * Registers the theme features.
 */
function mude_siapkan_tema(): void {
	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'html5', array( 'gallery', 'caption', 'style', 'script' ) );
	// theme.json turns block templates on. A template made in the editor of a page would replace
	// page.php, and with it the header, the menu and the footer.
	remove_theme_support( 'block-templates' );
}

/**
 * Removes what WordPress adds to every page and the theme does not use.
 * The global styles would override the look of the prototype.
 */
function mude_buang_bawaan(): void {
	remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
	remove_action( 'wp_print_styles', 'print_emoji_styles' );
	remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
	add_filter( 'emoji_svg_url', '__return_false' );

	remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
	remove_action( 'wp_head', 'wp_oembed_add_host_js' );
	remove_action( 'wp_head', 'wp_generator' );

	remove_action( 'wp_enqueue_scripts', 'wp_enqueue_global_styles' );
	remove_action( 'wp_footer', 'wp_enqueue_global_styles', 1 );
}

/**
 * No language cookie (ADR-005). The plugin mude-core turns it off with the constant PLL_COOKIE.
 * A theme loads too late for the constant, so without the plugin it removes what sets the cookie.
 */
function mude_tanpa_cookie_bahasa(): void {
	if ( function_exists( 'PLL' ) && isset( PLL()->choose_lang ) ) {
		remove_action( 'wp', array( PLL()->choose_lang, 'maybe_setcookie' ), 7 );
	}
	// With a page cache, Polylang sets the cookie with this script instead.
	add_action( 'wp_enqueue_scripts', static fn() => wp_dequeue_script( 'pll_cookie_script' ), 20 );
}

/**
 * Loads the stylesheet and the menu script.
 */
function mude_muat_aset(): void {
	// The version of style.css busts the cache. File times are useless: the ZIP sets them to 1980.
	$versi = wp_get_theme()->get( 'Version' );

	wp_enqueue_style( 'mude', get_theme_file_uri( 'assets/css/mude.css' ), array(), $versi );
	wp_enqueue_script( 'mude-menu', get_theme_file_uri( 'assets/js/menu.js' ), array(), $versi, array( 'strategy' => 'defer' ) );
}

/**
 * Adds the class hal-<page key>, which some style rules use.
 *
 * @param string[] $kelas Body classes.
 * @return string[]
 */
function mude_kelas_body( array $kelas ): array {
	$kunci = mude_kunci_halaman();
	if ( '' !== $kunci ) {
		$kelas[] = sanitize_html_class( "hal-$kunci" );
	}
	return $kelas;
}

/**
 * Separator of the page title.
 */
function mude_pemisah_judul(): string {
	return '|';
}

/**
 * Page title as in the prototype: "Page | name", and only the name on the home page.
 *
 * @param array<string,string> $bagian Title parts.
 * @return array<string,string>
 */
function mude_judul_dokumen( array $bagian ): array {
	if ( is_front_page() ) {
		return array( 'title' => MUDE_NAMA );
	}
	unset( $bagian['tagline'] );
	$bagian['site'] = MUDE_NAMA;
	return $bagian;
}

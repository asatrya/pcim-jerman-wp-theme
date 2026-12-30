<?php
/**
 * Theme setup.
 */

defined( 'ABSPATH' ) || exit;

// The legal name. It is the brand in the header and in the page titles, whatever the site title says.
const MUDE_NAME = 'Muhammadiyah Deutschland e.V.';

require __DIR__ . '/inc/texts.php';
require __DIR__ . '/inc/pages.php';
require __DIR__ . '/inc/parts.php';
require __DIR__ . '/inc/blocks.php';
require __DIR__ . '/inc/lock.php';
require __DIR__ . '/inc/editor.php';
require __DIR__ . '/inc/initial-content.php';
require __DIR__ . '/inc/fallback.php';

add_action( 'after_setup_theme', 'mude_setup_theme' );
add_action( 'init', 'mude_remove_defaults' );
add_action( 'wp_enqueue_scripts', 'mude_enqueue_assets' );
add_action( 'wp', 'mude_no_language_cookie', 6 ); // Polylang sets its cookie at priority 7.
add_filter( 'body_class', 'mude_body_class' );
add_filter( 'document_title_separator', 'mude_title_separator' );
add_filter( 'document_title_parts', 'mude_document_title' );

/**
 * Registers the theme features.
 */
function mude_setup_theme(): void {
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
function mude_remove_defaults(): void {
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
function mude_no_language_cookie(): void {
	if ( function_exists( 'PLL' ) && isset( PLL()->choose_lang ) ) {
		remove_action( 'wp', array( PLL()->choose_lang, 'maybe_setcookie' ), 7 );
	}
	// With a page cache, Polylang sets the cookie with this script instead.
	add_action( 'wp_enqueue_scripts', static fn() => wp_dequeue_script( 'pll_cookie_script' ), 20 );
}

/**
 * Loads the stylesheet and the menu script.
 */
function mude_enqueue_assets(): void {
	// The version of style.css busts the cache. File times are useless: the ZIP sets them to 1980.
	$version = wp_get_theme()->get( 'Version' );

	wp_enqueue_style( 'mude', get_theme_file_uri( 'assets/css/mude.css' ), array(), $version );
	wp_enqueue_script( 'mude-menu', get_theme_file_uri( 'assets/js/menu.js' ), array(), $version, array( 'strategy' => 'defer' ) );
}

/**
 * Adds the class hal-<page key>, which some style rules use.
 *
 * @param string[] $classes Body classes.
 * @return string[]
 */
function mude_body_class( array $classes ): array {
	$key = mude_current_page_key();
	if ( '' !== $key ) {
		$classes[] = sanitize_html_class( "page-key-$key" );
	}
	return $classes;
}

/**
 * Separator of the page title.
 */
function mude_title_separator(): string {
	return '|';
}

/**
 * Page title as in the prototype: "Page | name", and only the name on the home page.
 *
 * @param array<string,string> $part Title parts.
 * @return array<string,string>
 */
function mude_document_title( array $part ): array {
	if ( is_front_page() ) {
		return array( 'title' => MUDE_NAME );
	}
	unset( $part['tagline'] );
	$part['site'] = MUDE_NAME;
	return $part;
}

<?php
/**
 * The 404 and article fallbacks (ADR-007): their title, and the URLs that the site does not have.
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'comments_open', '__return_false' );
add_filter( 'pings_open', '__return_false' );
// The "?p=<id>" shortlink of a page answers 404, so it is not advertised.
remove_action( 'wp_head', 'wp_shortlink_wp_head', 10 );
remove_action( 'template_redirect', 'wp_shortlink_header', 11 );
remove_action( 'wp_head', 'feed_links_extra', 3 ); // It would link feeds that answer 404.
add_filter( 'wp_sitemaps_add_provider', 'mude_remove_sitemaps', 10, 2 );
// Priority 1: before Polylang (4) and WordPress (10) redirect.
add_action( 'template_redirect', 'mude_close_urls', 1 );
add_filter( 'document_title_parts', 'mude_title_404' );

/**
 * Removes the sitemaps that list URLs which answer 404.
 *
 * @param WP_Sitemaps_Provider|false $provider Sitemap provider.
 * @param string                     $name     Name of the provider.
 * @return WP_Sitemaps_Provider|false
 */
function mude_remove_sitemaps( $provider, string $name ) {
	return in_array( $name, array( 'users', 'taxonomies' ), true ) ? false : $provider;
}

/**
 * Answers 404 for archives, author pages, search, feeds, attachment pages and the removed sitemaps:
 * the site has none of them, and they would show user names. No 404 URL may redirect (ADR-008),
 * not even to a page with a similar slug, a new slug, another language or the login.
 */
function mude_close_urls(): void {
	global $wp, $wp_query;
	if ( is_archive() || is_search() || is_feed() || is_attachment() || $wp_query->is_posts_page
		// Lists by "?post_type=". Only what the URL asks counts: Polylang adds a post type to "/de/".
		|| ( isset( $wp->query_vars['post_type'] ) && ! is_singular() )
		// No page has further pages: "/page/N/". A sitemap counts its own pages this way.
		|| ( ( is_singular() || is_home() ) && ! get_query_var( 'sitemap' ) && get_query_var( 'paged' ) > 1 )
		|| mude_wrong_language()
		|| in_array( get_query_var( 'sitemap' ), array( 'users', 'taxonomies' ), true ) ) {
		$wp_query->set_404();
		$wp_query->is_feed = false; // set_404() keeps it.
		status_header( 404 );
		nocache_headers();
		// WordPress has already announced the content type of a feed.
		header( 'Content-Type: ' . get_option( 'html_type' ) . '; charset=' . get_option( 'blog_charset' ) );
		header_remove( 'ETag' );
	}
	if ( ! is_404() ) {
		return;
	}
	$wp_query->is_embed = false; // Or ".../embed/" shows the embed page of WordPress.
	// Without this, "?author=1" would still redirect to the URL with the user name.
	remove_action( 'template_redirect', 'redirect_canonical' );
	remove_action( 'template_redirect', 'wp_old_slug_redirect' );
	remove_action( 'template_redirect', 'wp_redirect_admin_locations', 1000 ); // "/login" and "/admin".
	add_filter( 'pll_check_canonical_url', '__return_false' );
}

/**
 * Tells whether the URL asks for a page or article in a language it is not written in.
 */
function mude_wrong_language(): bool {
	if ( ! function_exists( 'pll_get_post_language' ) || ! is_singular() ) {
		return false;
	}
	$id     = get_queried_object_id();
	$language = pll_get_post_language( $id );
	if ( ! $language || mude_language() === $language || ( is_preview() && current_user_can( 'edit_post', $id ) ) ) {
		return false;
	}
	// The shortlinks of WordPress ("/?p=1") name no language: they keep their redirect.
	return 'id' !== mude_language() || ! ( isset( $_GET['p'] ) || isset( $_GET['page_id'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
}

/**
 * Page title of the 404 page. WordPress has its own, which needs a language pack.
 *
 * @param array<string,string> $part Title parts.
 * @return array<string,string>
 */
function mude_title_404( array $part ): array {
	if ( is_404() ) {
		$part['title'] = mude_text( 'Halaman tidak ditemukan' );
	}
	return $part;
}

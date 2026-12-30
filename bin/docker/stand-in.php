<?php
/**
 * Fills a fresh site with the public content of the live site, with the same IDs and addresses.
 * Run by bin/site-copy.sh through WP-CLI.
 */

defined( 'ABSPATH' ) || exit;

$site = json_decode( (string) file_get_contents( $args[0] ), true );
if ( ! $site ) {
	WP_CLI::error( "Cannot read $args[0]." );
}
if ( $site['posts'] ) {
	WP_CLI::warning( count( $site['posts'] ) . ' posts of the live site are not copied: this stand-in knows pages and media only.' );
}

// The sample content of a fresh WordPress would hold addresses the live site may not hold.
foreach ( get_posts( array( 'post_type' => 'any', 'post_status' => 'any', 'numberposts' => -1 ) ) as $sample ) {
	wp_delete_post( $sample->ID, true );
}
update_option( 'permalink_structure', '/%postname%/' );

$text = static fn( array $entry, string $part ): string => html_entity_decode( $entry[ $part ]['rendered'] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8' );

$insert = static function ( array $columns, string $slug ): void {
	$id = wp_insert_post( wp_slash( $columns ), true );
	if ( is_wp_error( $id ) ) {
		WP_CLI::error( "$slug: " . $id->get_error_message() );
	}
	if ( $id !== $columns['import_id'] || get_post_field( 'post_name', $id ) !== $slug ) {
		WP_CLI::error( "$slug: got ID $id and address " . get_post_field( 'post_name', $id ) );
	}
};

// Parents first, so that a child page gets its address under them.
usort( $site['pages'], static fn( $a, $b ) => (int) (bool) $a['parent'] <=> (int) (bool) $b['parent'] );
foreach ( $site['pages'] as $pages ) {
	$insert(
		array(
			'import_id'    => $pages['id'],
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => $text( $pages, 'title' ),
			'post_name'    => $pages['slug'],
			'post_content' => $pages['content']['rendered'],
			'post_parent'  => $pages['parent'],
			'menu_order'   => $pages['menu_order'],
			'post_date'    => str_replace( 'T', ' ', $pages['date'] ),
		),
		$pages['slug']
	);
}

$uploads = wp_upload_dir()['basedir'];
// One pixel stands in for every file.
$pixels = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==' );
foreach ( $site['media'] as $media ) {
	$file = explode( '/uploads/', $media['source_url'], 2 )[1] ?? basename( $media['source_url'] );
	wp_mkdir_p( dirname( "$uploads/$file" ) );
	file_put_contents( "$uploads/$file", $pixels );
	$insert(
		array(
			'import_id'      => $media['id'],
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'post_title'     => $text( $media, 'title' ),
			'post_name'      => $media['slug'],
			'post_mime_type' => $media['mime_type'],
			'post_parent'    => (int) ( $media['post'] ?? 0 ),
			'meta_input'     => array( '_wp_attached_file' => $file ),
		),
		$media['slug']
	);
}

if ( $site['front'] ) {
	update_option( 'show_on_front', 'page' );
	update_option( 'page_on_front', $site['front'] );
}
WP_CLI::success( sprintf( '%d pages and %d media entries created.', count( $site['pages'] ), count( $site['media'] ) ) );

<?php
/**
 * Fills a fresh site with the public content of the live site, with the same IDs and addresses.
 * Run by bin/salinan.sh through WP-CLI.
 */

defined( 'ABSPATH' ) || exit;

$situs = json_decode( (string) file_get_contents( $args[0] ), true );
if ( ! $situs ) {
	WP_CLI::error( "Cannot read $args[0]." );
}
if ( $situs['tulisan'] ) {
	WP_CLI::warning( count( $situs['tulisan'] ) . ' posts of the live site are not copied: this stand-in knows pages and media only.' );
}

// The sample content of a fresh WordPress would hold addresses the live site may not hold.
foreach ( get_posts( array( 'post_type' => 'any', 'post_status' => 'any', 'numberposts' => -1 ) ) as $contoh ) {
	wp_delete_post( $contoh->ID, true );
}
update_option( 'permalink_structure', '/%postname%/' );

$teks = static fn( array $satu, string $bagian ): string => html_entity_decode( $satu[ $bagian ]['rendered'] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8' );

$sisipkan = static function ( array $kolom, string $slug ): void {
	$id = wp_insert_post( wp_slash( $kolom ), true );
	if ( is_wp_error( $id ) ) {
		WP_CLI::error( "$slug: " . $id->get_error_message() );
	}
	if ( $id !== $kolom['import_id'] || get_post_field( 'post_name', $id ) !== $slug ) {
		WP_CLI::error( "$slug: got ID $id and address " . get_post_field( 'post_name', $id ) );
	}
};

// Parents first, so that a child page gets its address under them.
usort( $situs['halaman'], static fn( $a, $b ) => (int) (bool) $a['parent'] <=> (int) (bool) $b['parent'] );
foreach ( $situs['halaman'] as $halaman ) {
	$sisipkan(
		array(
			'import_id'    => $halaman['id'],
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => $teks( $halaman, 'title' ),
			'post_name'    => $halaman['slug'],
			'post_content' => $halaman['content']['rendered'],
			'post_parent'  => $halaman['parent'],
			'menu_order'   => $halaman['menu_order'],
			'post_date'    => str_replace( 'T', ' ', $halaman['date'] ),
		),
		$halaman['slug']
	);
}

$unggahan = wp_upload_dir()['basedir'];
// One pixel stands in for every file.
$piksel = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==' );
foreach ( $situs['media'] as $media ) {
	$berkas = explode( '/uploads/', $media['source_url'], 2 )[1] ?? basename( $media['source_url'] );
	wp_mkdir_p( dirname( "$unggahan/$berkas" ) );
	file_put_contents( "$unggahan/$berkas", $piksel );
	$sisipkan(
		array(
			'import_id'      => $media['id'],
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'post_title'     => $teks( $media, 'title' ),
			'post_name'      => $media['slug'],
			'post_mime_type' => $media['mime_type'],
			'post_parent'    => (int) ( $media['post'] ?? 0 ),
			'meta_input'     => array( '_wp_attached_file' => $berkas ),
		),
		$media['slug']
	);
}

if ( $situs['depan'] ) {
	update_option( 'show_on_front', 'page' );
	update_option( 'page_on_front', $situs['depan'] );
}
WP_CLI::success( sprintf( '%d pages and %d media entries created.', count( $situs['halaman'] ), count( $situs['media'] ) ) );

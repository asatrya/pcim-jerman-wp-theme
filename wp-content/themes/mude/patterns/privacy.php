<?php
/**
 * Title: Privasi
 * Slug: mude/privacy
 * Inserter: no
 */

defined( 'ABSPATH' ) || exit;

$t = mude_translator( $mude_language ?? null );

echo mude_b_header( '', $t( 'Privasi' ), 'teal', mude_text( 'Informasi hukum', $mude_language ?? null ), $t( 'Perlindungan data (Datenschutz) di situs ini.' ) );

echo mude_b_section(
	'sec wrap',
	mude_b_group(
		'legal',
		mude_b_heading( $t( 'Rancangan isi' ) )
		. mude_b_p( $t( 'Situs ini hanya menampilkan informasi. Tidak ada akun, komentar, maupun formulir.' ) )
		. mude_b_p( $t( 'Instagram, YouTube, dan Substack adalah layanan luar dengan aturan privasi masing-masing.' ) )
		. mude_b( 'mude/privacy' )
	)
);

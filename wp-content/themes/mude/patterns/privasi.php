<?php
/**
 * Title: Privasi
 * Slug: mude/privasi
 * Inserter: no
 */

defined( 'ABSPATH' ) || exit;

$t = mude_penerjemah( $mude_bahasa ?? null );

echo mude_b_kepala( '', $t( 'Privasi' ), 'teal', mude_teks( 'Informasi hukum', $mude_bahasa ?? null ), $t( 'Perlindungan data (Datenschutz) di situs ini.' ) );

echo mude_b_bagian(
	'sec wrap',
	mude_b_grup(
		'legal',
		mude_b_judul( $t( 'Rancangan isi' ) )
		. mude_b_p( $t( 'Situs ini hanya menampilkan informasi. Tidak ada akun, komentar, maupun formulir.' ) )
		. mude_b_p( $t( 'Instagram, YouTube, dan Substack adalah layanan luar dengan aturan privasi masing-masing.' ) )
		. mude_b( 'mude/privasi' )
	)
);

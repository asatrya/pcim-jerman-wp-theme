<?php
/**
 * Title: Impressum
 * Slug: mude/impressum
 * Inserter: no
 */

defined( 'ABSPATH' ) || exit;

$t = mude_penerjemah( $mude_bahasa ?? null );

echo mude_b_kepala( '', $t( 'Impressum' ), 'teal', mude_teks( 'Informasi hukum', $mude_bahasa ?? null ), $t( 'Informasi hukum penyelenggara situs.' ) );

echo mude_b_bagian(
	'sec wrap',
	mude_b_grup(
		'legal',
		mude_b_judul( $t( 'Penyelenggara' ) )
		. mude_b_p( 'Muhammadiyah Deutschland e.V.<br>Eisenacher Weg 5a, 65931 Frankfurt am Main<br>pcim.jerman@gmail.com' )
		. mude_b_judul( $t( 'Diwakili oleh pengurus (Vorstand)' ) )
		. mude_b( 'mude/data-hukum', array( 'bidang' => 'vorstand' ) )
		. mude_b_judul( $t( 'Register perkumpulan (Vereinsregister)' ) )
		. mude_b( 'mude/data-hukum', array( 'bidang' => 'register' ) )
		. mude_b_judul( $t( 'Penanggung jawab isi' ) )
		. mude_b( 'mude/data-hukum', array( 'bidang' => 'penanggung_jawab' ) )
	)
);

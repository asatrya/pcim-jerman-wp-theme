<?php
/**
 * Title: Program & Galeri
 * Slug: mude/program
 * Inserter: no
 */

defined( 'ABSPATH' ) || exit;

$t = mude_penerjemah( $mude_bahasa ?? null );

echo mude_b_kepala( 'ph-program', $t( 'Program & Galeri' ), 'blue' );

$panel = static function ( string $kelas, string $judul, array $butir ): string {
	$butir = array_map( static fn( array $satu ): string => mude_b_judul( $satu[0], 4 ) . mude_b_p( $satu[1] ), $butir );
	return mude_b_grup( $kelas, mude_b_judul( $judul, 3 ) . mude_b_daftar_blok( '', $butir ), 'article' );
};

echo mude_b_bagian(
	'sec wrap',
	mude_b_judul( $t( 'Program' ), 2, 'bab' )
	. mude_b_grup(
		'prog',
		$panel(
			'lebar',
			$t( 'Ilmu dan riset' ),
			array(
				array( 'PENNA', $t( 'Pengajian Online Uni-Eropa, dengan tema keislaman dan kehidupan di Eropa.' ) ),
				array( $t( 'Kajian dan pengajian' ), $t( 'Kajian Sirah Nabawiyah, kajian Ramadan, dan kajian bersama tokoh-tokoh Muhammadiyah.' ) ),
			)
		)
		. $panel(
			'warna-gold',
			$t( 'Budaya Indonesia' ),
			array( array( $t( 'Tapak Suci Jerman' ), $t( 'Seni bela diri yang turut mengembangkan dakwah Muhammadiyah di Eropa.' ) ) )
		)
		. $panel(
			'warna-steel',
			$t( 'Kerja sama' ),
			array( array( $t( 'Dialog antaragama' ), $t( 'Kerja sama dengan lembaga lokal dan akademik di Jerman.' ) ) )
		)
		. $panel(
			'lebar warna-teal',
			$t( 'Ibadah dan sosial' ),
			array(
				array( 'GIRO', $t( 'Gerakan Infaq Satu Euro.' ) ),
				array( $t( 'Zakat fitrah dan kurban' ), $t( 'Pengumpulan zakat fitrah dan kurban Iduladha.' ) ),
			)
		)
	)
);

echo mude_b_bagian( 'sec wrap tanpa-atas', mude_b_judul( $t( 'Galeri foto' ) ) . mude_b( 'mude/galeri' ) );

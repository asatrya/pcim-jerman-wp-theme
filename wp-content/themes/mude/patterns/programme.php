<?php
/**
 * Title: Program & Galeri
 * Slug: mude/programme
 * Inserter: no
 */

defined( 'ABSPATH' ) || exit;

$t = mude_translator( $mude_language ?? null );

echo mude_b_header( 'ph-programme', $t( 'Program & Galeri' ), 'blue' );

$panel = static function ( string $classes, string $title, array $item ): string {
	$item = array_map( static fn( array $entry ): string => mude_b_heading( $entry[0], 4 ) . mude_b_p( $entry[1] ), $item );
	return mude_b_group( $classes, mude_b_heading( $title, 3 ) . mude_b_block_list( '', $item ), 'article' );
};

echo mude_b_section(
	'sec wrap',
	mude_b_heading( $t( 'Program' ), 2, 'chapter' )
	. mude_b_group(
		'programs',
		$panel(
			'wide',
			$t( 'Ilmu dan riset' ),
			array(
				array( 'PENNA', $t( 'Pengajian Online Uni-Eropa, dengan tema keislaman dan kehidupan di Eropa.' ) ),
				array( $t( 'Kajian dan pengajian' ), $t( 'Kajian Sirah Nabawiyah, kajian Ramadan, dan kajian bersama tokoh-tokoh Muhammadiyah.' ) ),
			)
		)
		. $panel(
			'color-gold',
			$t( 'Budaya Indonesia' ),
			array( array( $t( 'Tapak Suci Jerman' ), $t( 'Seni bela diri yang turut mengembangkan dakwah Muhammadiyah di Eropa.' ) ) )
		)
		. $panel(
			'color-steel',
			$t( 'Kerja sama' ),
			array( array( $t( 'Dialog antaragama' ), $t( 'Kerja sama dengan lembaga lokal dan akademik di Jerman.' ) ) )
		)
		. $panel(
			'wide color-teal',
			$t( 'Ibadah dan sosial' ),
			array(
				array( 'GIRO', $t( 'Gerakan Infaq Satu Euro.' ) ),
				array( $t( 'Zakat fitrah dan kurban' ), $t( 'Pengumpulan zakat fitrah dan kurban Iduladha.' ) ),
			)
		)
	)
);

echo mude_b_section( 'sec wrap no-top', mude_b_heading( $t( 'Galeri foto' ) ) . mude_b( 'mude/gallery' ) );

<?php
/**
 * Title: Kontak
 * Slug: mude/kontak
 * Inserter: no
 */

defined( 'ABSPATH' ) || exit;

$t = mude_penerjemah( $mude_bahasa ?? null );

echo mude_b_kepala( 'ph-kontak', $t( 'Kontak' ), 'blue', 'Frankfurt am Main' );

$kontak = static fn( string $judul, string $isi ): string => mude_b_grup( '', mude_b_p( $judul, 'tag-dt' ) . mude_b_p( $isi, 'tag-dd' ) );

echo mude_b_bagian(
	'sec wrap',
	mude_b_grup(
		'tag-dl kon',
		$kontak( $t( 'Email' ), '<a href="mailto:pcim.jerman@gmail.com">pcim.jerman@gmail.com</a><br><a href="mailto:redaksi@muhammadiyah.de">redaksi@muhammadiyah.de</a>' )
		. $kontak( $t( 'Alamat' ), 'Muhammadiyah Deutschland e.V.<br>Eisenacher Weg 5a<br>65931 Frankfurt am Main' )
		. $kontak(
			$t( 'Media sosial dan newsletter' ),
			'<a href="https://www.instagram.com/pcim_jermanraya/">Instagram @pcim_jermanraya</a><br><a href="https://www.youtube.com/@PCIMJermanRaya">YouTube @PCIMJermanRaya</a><br><a href="' . MUDE_KANAL_AWAL['substack'] . '">' . $t( 'Newsletter di Substack' ) . '</a>'
		)
	)
);

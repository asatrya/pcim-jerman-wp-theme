<?php
/**
 * Title: Impressum
 * Slug: mude/legal-notice
 * Inserter: no
 */

defined( 'ABSPATH' ) || exit;

$t = mude_translator( $mude_language ?? null );

echo mude_b_header( '', $t( 'Impressum' ), 'teal', mude_text( 'Informasi hukum', $mude_language ?? null ), $t( 'Informasi hukum penyelenggara situs.' ) );

echo mude_b_section(
	'sec wrap',
	mude_b_group(
		'legal',
		mude_b_heading( $t( 'Penyelenggara' ) )
		. mude_b_p( 'Muhammadiyah Deutschland e.V.<br>Eisenacher Weg 5a, 65931 Frankfurt am Main<br>pcim.jerman@gmail.com' )
		. mude_b_heading( $t( 'Diwakili oleh pengurus (Vorstand)' ) )
		. mude_b( 'mude/legal-data', array( 'field' => 'board_members' ) )
		. mude_b_heading( $t( 'Register perkumpulan (Vereinsregister)' ) )
		. mude_b( 'mude/legal-data', array( 'field' => 'register' ) )
		. mude_b_heading( $t( 'Penanggung jawab isi' ) )
		. mude_b( 'mude/legal-data', array( 'field' => 'content_responsible' ) )
	)
);

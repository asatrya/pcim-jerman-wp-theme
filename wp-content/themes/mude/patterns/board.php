<?php
/**
 * Title: Pengurus
 * Slug: mude/board
 * Inserter: no
 */

defined( 'ABSPATH' ) || exit;

$t = mude_translator( $mude_language ?? null );

echo mude_b_header(
	'',
	$t( 'Pengurus' ),
	'teal',
	str_replace( '2025–2027', '[mude_term_of_office]', mude_text( 'Masa khidmat 2025–2027', $mude_language ?? null ) ),
	$t( 'Pimpinan Muhammadiyah Deutschland e.V. masa khidmat 2025–2027.' )
);

echo mude_b_section(
	'wrap leaders',
	mude_b_group( '', mude_b_heading( $t( 'Vorsitzender' ) ) . mude_b( 'mude/board', array( 'group' => 'chair' ) ) )
	. mude_b_group( '', mude_b_heading( $t( 'Pimpinan harian' ) ) . mude_b( 'mude/board', array( 'group' => 'executive' ) ) )
);

echo mude_b_section( 'wrap advisers-box', mude_b_heading( $t( 'Penasehat' ) ) . mude_b( 'mude/advisers' ) );

echo mude_b_section(
	'sec wrap',
	mude_b_heading( $t( 'Majelis' ) )
	. mude_b_p( $t( 'Setiap majelis dipimpin seorang ketua.' ), 'spaced-medium' )
	. mude_b( 'mude/departments' )
);

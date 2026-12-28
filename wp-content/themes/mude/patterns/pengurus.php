<?php
/**
 * Title: Pengurus
 * Slug: mude/pengurus
 * Inserter: no
 */

defined( 'ABSPATH' ) || exit;

$t = mude_penerjemah( $mude_bahasa ?? null );

echo mude_b_kepala(
	'',
	$t( 'Pengurus' ),
	'teal',
	str_replace( '2025–2027', '[mude_masa_khidmat]', mude_teks( 'Masa khidmat 2025–2027', $mude_bahasa ?? null ) ),
	$t( 'Pimpinan Muhammadiyah Deutschland e.V. masa khidmat 2025–2027.' )
);

echo mude_b_bagian(
	'wrap pimp',
	mude_b_grup( '', mude_b_judul( $t( 'Vorsitzender' ) ) . mude_b( 'mude/pengurus', array( 'kelompok' => 'vorsitzender' ) ) )
	. mude_b_grup( '', mude_b_judul( $t( 'Pimpinan harian' ) ) . mude_b( 'mude/pengurus', array( 'kelompok' => 'harian' ) ) )
);

echo mude_b_bagian( 'wrap pena', mude_b_judul( $t( 'Penasehat' ) ) . mude_b( 'mude/penasehat' ) );

echo mude_b_bagian(
	'sec wrap',
	mude_b_judul( $t( 'Majelis' ) )
	. mude_b_p( $t( 'Setiap majelis dipimpin seorang ketua.' ), 'jarak-sedang' )
	. mude_b( 'mude/majelis' )
);

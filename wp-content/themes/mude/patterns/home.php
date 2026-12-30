<?php
/**
 * Title: Beranda
 * Slug: mude/home
 * Inserter: no
 */

defined( 'ABSPATH' ) || exit;

$t = mude_translator( $mude_language ?? null );

echo mude_b_section(
	'hero',
	mude_b_group(
		'wrap in',
		mude_b_group(
			'txt',
			mude_b_heading( 'Muhammadiyah Deutschland e.V.', 1 )
			. mude_b_p( $t( 'Pimpinan Cabang Istimewa Muhammadiyah (PCIM) Jerman, bagian dari Persyarikatan Muhammadiyah.' ), 'lead' )
			. mude_b( 'mude/channels', array( 'display' => 'buttons' ) )
			. mude_b_page_link( 'about', mude_text( 'Kenali organisasi', $mude_language ?? null ), 'more' )
		)
		. mude_b( 'mude/decoration', array( 'kind' => 'emblem-hero' ) )
	)
	. mude_b( 'mude/decoration', array( 'kind' => 'skyline' ) )
	. mude_b( 'mude/sign', array( 'text' => 'Frankfurt am Main' ) )
);

echo mude_b_section(
	'sec wrap',
	mude_b_group(
		'two',
		mude_b_heading( $t( 'Cabang istimewa Muhammadiyah di Jerman' ) )
		. mude_b_group(
			'',
			mude_b_p( $t( 'Kami memajukan ilmu pengetahuan, toleransi, dan saling pengertian antarbangsa, serta mendukung integrasi masyarakat Islam yang menjunjung perdamaian, kemajuan, keadilan, dan kemanusiaan.' ), 'lead' )
			. mude_b_page_link( 'about', mude_text( 'Baca profil lengkap', $mude_language ?? null ), 'go' )
		)
	)
	. mude_b_list(
		'road',
		array(
			'<b>2007</b>' . $t( 'PCIM Jerman berdiri pada 22 Januari' ),
			'<b>2021</b>' . $t( 'Berbadan hukum sebagai Muhammadiyah Deutschland e.V.' ),
			'<b>[mude_term_of_office part="start"]</b>' . $t( 'Kepengurusan masa khidmat 2025–2027' ),
		),
		true
	)
);

echo mude_b_section(
	'gold',
	mude_b_group(
		'sec wrap',
		mude_b_group(
			'two',
			mude_b_heading( $t( 'Pengurus' ) )
			. mude_b_group(
				'',
				mude_b_p( $t( 'Pimpinan Muhammadiyah Deutschland e.V. masa khidmat 2025–2027.' ) )
				. mude_b_page_link( 'board', mude_text( 'Lihat semua pengurus dan majelis', $mude_language ?? null ), 'go' )
			)
		)
		. mude_b( 'mude/board-summary' )
	)
);

echo mude_b_section(
	'channels join',
	mude_b_group(
		'sec wrap',
		mude_b_group( 'two', mude_b_heading( $t( 'Instagram, YouTube, dan newsletter' ) ) )
		. mude_b(
			'mude/channels',
			array(
				'display' => 'cards',
				'ig'       => mude_text( 'Ikuti @pcim_jermanraya', $mude_language ?? null ),
				'yt'       => mude_text( 'Tonton kajian kami', $mude_language ?? null ),
				'nl'       => mude_text( 'Berlangganan di Substack', $mude_language ?? null ),
			)
		)
	)
);

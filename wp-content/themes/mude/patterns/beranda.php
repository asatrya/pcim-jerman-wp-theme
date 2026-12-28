<?php
/**
 * Title: Beranda
 * Slug: mude/beranda
 * Inserter: no
 */

defined( 'ABSPATH' ) || exit;

$t = mude_penerjemah( $mude_bahasa ?? null );

echo mude_b_bagian(
	'hero',
	mude_b_grup(
		'wrap in',
		mude_b_grup(
			'txt',
			mude_b_judul( 'Muhammadiyah Deutschland e.V.', 1 )
			. mude_b_p( $t( 'Pimpinan Cabang Istimewa Muhammadiyah (PCIM) Jerman, bagian dari Persyarikatan Muhammadiyah.' ), 'lead' )
			. mude_b( 'mude/kanal', array( 'tampilan' => 'tombol' ) )
			. mude_b_tautan( 'tentang', mude_teks( 'Kenali organisasi', $mude_bahasa ?? null ), 'more' )
		)
		. mude_b( 'mude/hiasan', array( 'jenis' => 'lambang-hero' ) )
	)
	. mude_b( 'mude/hiasan', array( 'jenis' => 'siluet' ) )
	. mude_b( 'mude/papan', array( 'teks' => 'Frankfurt am Main' ) )
);

echo mude_b_bagian(
	'sec wrap',
	mude_b_grup(
		'two',
		mude_b_judul( $t( 'Cabang istimewa Muhammadiyah di Jerman' ) )
		. mude_b_grup(
			'',
			mude_b_p( $t( 'Kami memajukan ilmu pengetahuan, toleransi, dan saling pengertian antarbangsa, serta mendukung integrasi masyarakat Islam yang menjunjung perdamaian, kemajuan, keadilan, dan kemanusiaan.' ), 'lead' )
			. mude_b_tautan( 'tentang', mude_teks( 'Baca profil lengkap', $mude_bahasa ?? null ), 'go' )
		)
	)
	. mude_b_daftar(
		'road',
		array(
			'<b>2007</b>' . $t( 'PCIM Jerman berdiri pada 22 Januari' ),
			'<b>2021</b>' . $t( 'Berbadan hukum sebagai Muhammadiyah Deutschland e.V.' ),
			'<b>[mude_masa_khidmat bagian="awal"]</b>' . $t( 'Kepengurusan masa khidmat 2025–2027' ),
		),
		true
	)
);

echo mude_b_bagian(
	'gold',
	mude_b_grup(
		'sec wrap',
		mude_b_grup(
			'two',
			mude_b_judul( $t( 'Pengurus' ) )
			. mude_b_grup(
				'',
				mude_b_p( $t( 'Pimpinan Muhammadiyah Deutschland e.V. masa khidmat 2025–2027.' ) )
				. mude_b_tautan( 'pengurus', mude_teks( 'Lihat semua pengurus dan majelis', $mude_bahasa ?? null ), 'go' )
			)
		)
		. mude_b( 'mude/sekilas' )
	)
);

echo mude_b_bagian(
	'kanal join',
	mude_b_grup(
		'sec wrap',
		mude_b_grup( 'two', mude_b_judul( $t( 'Instagram, YouTube, dan newsletter' ) ) )
		. mude_b(
			'mude/kanal',
			array(
				'tampilan' => 'kartu',
				'ig'       => mude_teks( 'Ikuti @pcim_jermanraya', $mude_bahasa ?? null ),
				'yt'       => mude_teks( 'Tonton kajian kami', $mude_bahasa ?? null ),
				'nl'       => mude_teks( 'Berlangganan di Substack', $mude_bahasa ?? null ),
			)
		)
	)
);

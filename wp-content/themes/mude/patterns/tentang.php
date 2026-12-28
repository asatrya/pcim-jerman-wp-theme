<?php
/**
 * Title: Tentang
 * Slug: mude/tentang
 * Inserter: no
 */

defined( 'ABSPATH' ) || exit;

$t = mude_penerjemah( $mude_bahasa ?? null );

echo mude_b_kepala( 'ph-tentang', $t( 'Tentang Muhammadiyah Deutschland' ), 'blue' );

echo mude_b_bagian(
	'sec wrap two',
	mude_b_judul( $t( 'Siapa kami' ) )
	. mude_b_grup(
		'',
		mude_b_p( $t( 'Muhammadiyah Deutschland e.V. dikenal juga sebagai Pimpinan Cabang Istimewa Muhammadiyah (PCIM) Jerman.' ), 'lead' )
		. mude_b_p( $t( 'Perkumpulan ini berkedudukan di Frankfurt am Main dan mengejar tujuan nirlaba menurut hukum pajak Jerman.' ) )
		. mude_b_p( $t( 'Muhammadiyah di Indonesia adalah gerakan Islam modern yang didirikan K.H. Ahmad Dahlan di Yogyakarta pada 1912.' ) )
	)
);

echo mude_b_bagian(
	'wrap two bawah',
	mude_b_grup(
		'',
		mude_b_judul( $t( 'Tujuan perkumpulan' ) )
		. mude_b_p( $t( 'Menurut pasal 2 Anggaran Dasar (Satzung) Muhammadiyah Deutschland e.V.' ), 'jarak' )
	)
	. mude_b_uraian(
		'rows',
		array(
			array( $t( 'Ilmu dan riset' ), $t( 'Memajukan ilmu pengetahuan dan penelitian.' ) ),
			array( $t( 'Saling pengertian antarbangsa' ), $t( 'Memajukan wawasan internasional, toleransi di semua bidang kebudayaan, dan saling pengertian antarbangsa.' ) ),
			array( $t( 'Integrasi' ), $t( 'Mendukung integrasi dan orientasi masyarakat Islam yang berpegang pada nilai perdamaian, kemajuan, keadilan, dan kemanusiaan.' ) ),
		)
	)
);

echo mude_b_bagian(
	'sec wrap two',
	mude_b_grup(
		'',
		mude_b_judul( $t( 'Peran cabang istimewa' ) )
		. mude_b_p( $t( 'Cabang istimewa adalah kesatuan anggota dan simpatisan Muhammadiyah di luar Indonesia.' ), 'jarak' )
	)
	. mude_b_uraian(
		'rows',
		array(
			array( $t( 'Silaturahmi' ), $t( 'Mempertemukan anggota, warga, dan simpatisan Muhammadiyah.' ) ),
			array( $t( 'Penghubung' ), $t( 'Menjadi perantara antara Muhammadiyah dengan pemerintah dan lembaga setempat.' ) ),
			array( $t( 'Pengembangan anggota' ), $t( 'Menjadi forum untuk meningkatkan kualitas dan jumlah anggota.' ) ),
			array( $t( 'Pembinaan organisasi' ), $t( 'Membina organisasi dan pemahaman tentang ideologi Muhammadiyah.' ) ),
			array( $t( 'Dakwah' ), $t( 'Melaksanakan dakwah dan syiar Islam sesuai paham agama dalam Muhammadiyah.' ) ),
		)
	)
);

echo mude_b_bagian(
	'wrap two bawah',
	mude_b_grup( '', mude_b_judul( $t( 'Arah pengembangan' ) ) )
	. mude_b_uraian(
		'rows',
		array(
			array( $t( 'Kaderisasi' ), $t( 'Menguatkan kaderisasi agar kepengurusan berkesinambungan.' ) ),
			array( $t( 'Pelibatan mukimin' ), $t( 'Melibatkan warga yang menetap dalam berbagai kegiatan.' ) ),
			array( $t( 'Status badan hukum' ), $t( 'Memanfaatkan status Muhammadiyah Deutschland e.V. untuk memperluas dakwah.' ) ),
			array( $t( 'Cabang istimewa baru' ), $t( 'Menginisiasi cabang istimewa di negara-negara Eropa lain.' ) ),
		)
	)
);

echo mude_b_bagian(
	'hijau',
	mude_b_grup(
		'sec wrap emb',
		mude_b_grup(
			'',
			mude_b( 'mude/hiasan', array( 'jenis' => 'lambang' ) )
			. mude_b_judul( $t( 'Makna lambang' ) )
		)
		. mude_b_uraian(
			'',
			array(
				array( $t( 'Matahari' ), $t( 'Muhammadiyah diharapkan menyinari hati dan pikiran masyarakat di mana saja dengan ajaran Islam yang benar, berdasarkan Al-Qur’an dan Sunnah.' ) ),
				array( $t( 'Kaligrafi di tengah' ), $t( 'Tulisan Arab “Muhammadiyah” di dalam lingkaran.' ) ),
				array( $t( 'Kaligrafi yang melingkar' ), $t( 'Dua kalimat syahadat: tekad menegakkan kalimat tauhid di tengah masyarakat dan mengikuti Nabi Muhammad.' ) ),
				array( $t( 'Dua belas sinar putih' ), $t( 'Berdakwah dengan niat yang bersih dan hati yang suci, tanpa pamrih, hanya mencari rida Allah.' ) ),
				array( $t( 'Warna hijau' ), $t( 'Warna yang dijanjikan bagi orang beriman yang beramal saleh (QS Ar-Rahman 76, Al-Insan 21, Al-Kahfi 31). Kemudian dimaknai pula sebagai segar, sejuk, damai, teduh, dan menenteramkan hati.' ) ),
			)
		)
	)
);

echo mude_b_bagian(
	'sec wrap two',
	mude_b_judul( $t( 'Muhammadiyah di Indonesia' ) )
	. mude_b_grup(
		'',
		mude_b_p( $t( 'Landasan, ciri gerakan, dan sifat Muhammadiyah di Indonesia.' ) )
		. mude_b_tautan( 'landasan', mude_teks( 'Baca landasan Muhammadiyah', $mude_bahasa ?? null ), 'go' )
	)
);

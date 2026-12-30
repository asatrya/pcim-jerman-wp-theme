<?php
/**
 * Title: Sejarah
 * Slug: mude/history
 * Inserter: no
 */

defined( 'ABSPATH' ) || exit;

$t = mude_translator( $mude_language ?? null );

echo mude_b_header( 'ph-history', $t( 'Sejarah' ), '', mude_text( 'Sejak 22 Januari 2007', $mude_language ?? null ) );

$event = static fn( string $years, string $content ): string => mude_b_p( $years, 'tag-time' ) . $content;

echo mude_b_section(
	'sec wrap',
	mude_b_heading( $t( 'Di Jerman' ), 2, 'chapter' )
	. mude_b_block_list(
		'time',
		array(
			$event(
				'2007',
				mude_b_group(
					'b',
					mude_b_heading( $t( 'PCIM Jerman berdiri' ), 3 )
					. mude_b_p( $t( 'Cabang istimewa di Jerman hadir sejak 22 Januari 2007, dan dikenal sebagai PCIM Jerman Raya.' ) )
					. mude_b_p( $t( 'Program unggulannya: kajian dan pengajian oleh tokoh-tokoh Muhammadiyah, PENNA, GIRO, serta pengumpulan zakat fitrah dan kurban. Tapak Suci Jerman turut mengembangkan dakwah di Eropa.' ) )
				)
			),
			$event(
				'2021',
				mude_b_group(
					'b',
					mude_b_heading( $t( 'Resmi berbadan hukum' ), 3 )
					. mude_b_p( $t( 'PCIM Jerman Raya resmi menjadi organisasi berbadan hukum di Jerman dengan nama Muhammadiyah Deutschland e.V.' ) )
				)
			),
		),
		'ol'
	)
);

$chronicle = array(
	array( '1912', 'Sekolah pertama', 'Di kamar tamu rumahnya yang berukuran 6 × 2,5 meter, Ahmad Dahlan membuka Madrasah Ibtidaiyah Diniyah Islamiyah dengan sembilan santri. Ia membiayainya dari hartanya sendiri.' ),
	array( '1912', 'Muhammadiyah berdiri', 'Berdiri di Kauman, Yogyakarta, pada 18 November 1912 (8 Dzulhijjah 1330 H), dengan Ahmad Dahlan sebagai ketua. Para santri dan murid Kweekschool Jetis mendorong pembentukan organisasi agar madrasah itu terus berlanjut.' ),
	array( '1914', 'Pengesahan pemerintah', 'Setelah proses pengajuan yang panjang, Pemerintah Hindia Belanda mengakui Muhammadiyah sebagai badan hukum lewat Besluit No. 81 tanggal 22 Agustus 1914.' ),
	array( '1917', '‘Aisyiyah berdiri', 'Berdiri pada 19 Mei 1917 (27 Rajab 1335 H) dengan peran Siti Walidah, sebagai organisasi perempuan muslim modernis pertama di Indonesia.' ),
	array( '1917', 'Dakwah meluas', 'Dalam Kongres Budi Utomo di rumahnya, Ahmad Dahlan menyatakan bahwa Muhammadiyah perlu berdiri di seluruh Jawa, Sumatera, Sulawesi, Kalimantan, dan daerah lain di Nusantara.' ),
	array( '1918', 'Hizbul Wathan', 'Ahmad Dahlan mendirikan gerakan kepanduan Hizbul Wathan.' ),
);
$ideas = array(
	array( $t( 'Teologi Al-Ma’un' ), $t( 'Ahmad Dahlan mengulang pelajaran Surah Al-Ma’un sampai para santri mengamalkannya dengan membagikan makanan kepada orang miskin. Semangat ini melahirkan klinik, panti asuhan, dan PKO.' ) ),
	array( $t( 'Dakwah dan tajdid' ), $t( 'Amar ma’ruf nahi munkar adalah tugas setiap muslim, dijalankan dengan semangat pembaruan: Islam dikaji bersama ilmu pengetahuan untuk menjawab persoalan baru.' ) ),
	array( $t( 'Islam Berkemajuan' ), $t( 'Islam adalah agama peradaban. Pembaruan mencakup urusan dunia, di samping peneguhan akidah, ibadah, dan akhlak. Landasannya Surah Ali Imran ayat 104 dan 110 serta Al-Baqarah ayat 143.' ) ),
	array( $t( 'Wasathiyah' ), $t( 'Bersikap tengahan: memiliki ciri khas tanpa menafikan gerakan Islam lain, dengan merawat ukhuwah, toleransi, dan sinergi.' ) ),
);
$source  = '<a href="https://muhammadiyah.or.id/sejarah-muhammadiyah/">' . $t( 'Sejarah Muhammadiyah di muhammadiyah.or.id' ) . '</a>';

echo mude_b_section(
	'sec wrap compact no-top',
	mude_b_group(
		'two',
		mude_b_group(
			'',
			mude_b_heading( $t( 'Muhammadiyah di Indonesia' ) )
			. mude_b_p( $t( 'Diringkas dari' ) . ' ' . $source, 'source' )
			. mude_b_p( $t( 'Muhammadiyah adalah gerakan Islam modernis tertua dan terbesar di Indonesia yang masih aktif, dengan perkiraan 30–40 juta anggota dan 30 cabang istimewa di luar negeri.' ), 'spaced' )
			. mude_b_p( $t( 'Kiprahnya di bidang pendidikan, kesehatan, dan pemberdayaan sosial juga dirasakan oleh masyarakat dari beragam agama dan suku.' ) )
		)
		. mude_b_block_list(
			'chronicle',
			array_map(
				static fn( array $entry ): string => $event( $entry[0], mude_b_group( '', mude_b_heading( $t( $entry[1] ), 3 ) . mude_b_p( $t( $entry[2] ) ) ) ),
				$chronicle
			),
			'ol'
		)
	)
	. mude_b_group(
		'two',
		mude_b_heading( $t( 'Gagasan dasar' ), 3 )
		. mude_b_description_list( 'chronicle ideas', $ideas )
	)
);

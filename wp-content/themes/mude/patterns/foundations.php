<?php
/**
 * Title: Landasan
 * Slug: mude/foundations
 * Inserter: no
 */

defined( 'ABSPATH' ) || exit;

$t = mude_translator( $mude_language ?? null );

echo mude_b_header( 'ph-foundations', $t( 'Landasan' ), 'teal' );

$signature = array(
	array( $t( 'Gerakan Islam' ), $t( 'Lahir dari pendalaman K.H. Ahmad Dahlan atas Al-Qur’an. Setiap geraknya bertujuan mewujudkan ajaran Islam yang dirasakan manfaatnya oleh semua.' ) ),
	array( $t( 'Gerakan dakwah' ), $t( 'Mengajak kepada kebaikan dan mencegah kemungkaran, berpijak pada Surah Ali Imran ayat 104. Sekolah, universitas, dan panti asuhan adalah wujud nyatanya.' ) ),
	array( $t( 'Gerakan tajdid' ), $t( 'Memurnikan ajaran sesuai Al-Qur’an dan Sunnah, sekaligus memperbarui cara menjalankannya dalam kehidupan bermasyarakat.' ) ),
);
echo mude_b_section(
	'sec wrap',
	mude_b_heading( $t( 'Ciri gerakan' ) )
	. mude_b_group(
		'tiles',
		implode(
			'',
			array_map(
				static fn( array $entry ): string => mude_b_group( '', mude_b_heading( $entry[0], 3 ) . mude_b_p( $entry[1], 'spaced-small' ), 'article' ),
				$signature
			)
		)
	)
);

echo mude_b_section(
	'wrap two bottom',
	mude_b_group(
		'',
		mude_b_heading( $t( 'Keyakinan dan cita-cita hidup' ) )
		. mude_b_p( $t( 'Rumusan Tanwir 1969 di Ponorogo, diubah atas kuasa Tanwir 1970 di Yogyakarta dan disesuaikan dengan Keputusan Muktamar ke-41 di Surakarta.' ), 'spaced' )
	)
	. mude_b_group(
		'',
		mude_b_list(
			'points',
			array(
				$t( 'Muhammadiyah adalah gerakan Islam dan dakwah amar ma’ruf nahi munkar, berakidah Islam dan bersumber pada Al-Qur’an dan Sunnah. Muhammadiyah bercita-cita dan bekerja untuk terwujudnya masyarakat utama, adil, dan makmur yang diridhai Allah, agar manusia menjalankan fungsinya sebagai hamba dan khalifah Allah di bumi.' ),
				$t( 'Islam adalah agama Allah yang diwahyukan kepada para rasul sejak Nabi Adam hingga Nabi penutup Muhammad, sebagai hidayah dan rahmat sepanjang masa, dan menjamin kesejahteraan hidup lahir dan batin, dunia dan akhirat.' ),
				$t( 'Muhammadiyah mengamalkan Islam berdasarkan Al-Qur’an, kitab Allah yang diwahyukan kepada Nabi Muhammad, dan Sunnah Rasul, penjelasan dan pelaksanaan ajaran Al-Qur’an, dengan menggunakan akal pikiran sesuai jiwa ajaran Islam.' ),
				$t( 'Muhammadiyah bekerja untuk terlaksananya ajaran Islam di bidang akidah, akhlak, ibadah, dan muamalah duniawiyah.' ),
				$t( 'Muhammadiyah mengajak segenap lapisan bangsa Indonesia untuk bersama-sama menjadikan negara yang berdasar Pancasila dan UUD 1945 sebagai negara yang adil, makmur, dan diridhai Allah: baldatun thayyibatun wa rabbun ghafur.' ),
			),
			true
		)
	)
);

echo mude_b_section(
	'wrap two bottom',
	mude_b_group( '', mude_b_heading( $t( 'Empat bidang kerja' ) ) )
	. mude_b_description_list(
		'rows',
		array(
			array( $t( 'Akidah' ), $t( 'Menegakkan akidah Islam yang murni, tanpa mengabaikan toleransi menurut ajaran Islam.' ) ),
			array( $t( 'Akhlak' ), $t( 'Menegakkan akhlak mulia dengan berpedoman pada Al-Qur’an dan Sunnah.' ) ),
			array( $t( 'Ibadah' ), $t( 'Menjalankan ibadah sebagaimana dituntunkan Rasulullah.' ) ),
			array( $t( 'Muamalah duniawiyah' ), $t( 'Mengelola urusan dunia dan membina masyarakat sebagai bagian dari ibadah kepada Allah.' ) ),
		)
	)
);

echo mude_b_section(
	'wrap two bottom',
	mude_b_group( '', mude_b_heading( $t( 'Kepribadian Muhammadiyah' ) ) )
	. mude_b_group(
		'',
		mude_b_p( $t( 'Muhammadiyah adalah persyarikatan yang merupakan Gerakan Islam. Dakwah dan amar ma’ruf nahi munkar ditujukan kepada perseorangan dan masyarakat.' ) )
		. mude_b_p( $t( 'Bagi yang telah Islam, sifatnya pembaruan: kembali kepada ajaran Islam yang asli dan murni. Bagi yang belum Islam, sifatnya seruan dan ajakan. Bagi masyarakat, sifatnya kebaikan, bimbingan, dan peringatan.' ) )
	)
);

echo mude_b_section(
	'wrap two bottom',
	mude_b_group( '', mude_b_heading( $t( 'Dasar amal usaha' ) ) )
	. mude_b_group(
		'',
		mude_b_list(
			'points',
			array(
				$t( 'Hidup manusia harus berdasar tauhid, ibadah, dan taat kepada Allah.' ),
				$t( 'Hidup manusia bermasyarakat.' ),
				$t( 'Mematuhi ajaran Islam dengan keyakinan bahwa ajaran itu satu-satunya landasan kepribadian dan ketertiban bersama untuk kebahagiaan dunia dan akhirat.' ),
				$t( 'Menegakkan dan menjunjung tinggi agama Islam adalah kewajiban, sebagai ibadah kepada Allah dan ihsan kepada kemanusiaan.' ),
				$t( 'Mengikuti langkah dan perjuangan Nabi Muhammad.' ),
				$t( 'Menjalankan amal usaha dan perjuangan dengan tertib berorganisasi.' ),
			),
			true
		)
	)
);

echo mude_b_section(
	'gold',
	mude_b_group(
		'sec wrap two',
		mude_b_heading( $t( 'Pedoman perjuangan' ) )
		. mude_b_group( '', mude_b_p( $t( 'Berpegang teguh akan ajaran Allah dan Rasul-Nya, bergerak membangun di segenap bidang dan lapangan dengan menggunakan cara serta menempuh jalan yang diridhai Allah.' ), 'tag-blockquote' ) )
	)
);

echo mude_b_section(
	'navy',
	mude_b_group(
		'sec wrap',
		mude_b_heading( $t( 'Sepuluh sifat Muhammadiyah' ) )
		. mude_b_list(
			'traits',
			array(
				$t( 'Beramal dan berjuang untuk perdamaian dan kesejahteraan' ),
				$t( 'Memperbanyak kawan dan mengamalkan ukhuwah Islamiyah' ),
				$t( 'Lapang dada dan luas pandangan, dengan memegang teguh ajaran Islam' ),
				$t( 'Bersifat keagamaan dan kemasyarakatan' ),
				$t( 'Mengindahkan hukum, undang-undang, dan dasar negara yang sah' ),
				$t( 'Mengajak kepada kebaikan, mencegah kemungkaran, dan menjadi teladan' ),
				$t( 'Aktif dalam perkembangan masyarakat untuk perbaikan dan pembangunan' ),
				$t( 'Bekerja sama dengan golongan Islam mana pun' ),
				$t( 'Membantu pemerintah dan bekerja sama dengan golongan lain demi masyarakat yang adil dan makmur' ),
				$t( 'Bersikap adil dan bijaksana, ke dalam maupun ke luar' ),
			),
			true
		)
	)
);

// The names of the autonomous organisations are the same in all languages.
$autonomous_bodies = array( 'Aisyiyah', 'Pemuda Muhammadiyah', 'Nasyiatul Aisyiyah', 'Ikatan Pelajar Muhammadiyah', 'Ikatan Mahasiswa Muhammadiyah', 'Tapak Suci Putera Muhammadiyah', 'Hizbul Wathan' );
echo mude_b_section(
	'sec wrap two',
	mude_b_group(
		'',
		mude_b_heading( $t( 'Organisasi otonom' ) )
		. mude_b_p( $t( 'Dibentuk Muhammadiyah untuk membina kelompok dan bidang tertentu, dengan hak mengatur rumah tangganya sendiri.' ), 'spaced' )
	)
	. mude_b_block_list( 'rows names', array_map( static fn( string $name ): string => mude_b_heading( $name, 3 ), $autonomous_bodies ) )
);

<?php
/**
 * Settings: links of the channels, term of office and legal data.
 *
 * Everything is in the option mude_pengaturan. Nothing here deletes it, so it survives
 * deactivation and removal of the plugin.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', 'mude_core_daftarkan_shortcode_masa_khidmat' );
add_action( 'admin_init', 'mude_core_daftarkan_pengaturan' );
add_action( 'admin_menu', 'mude_core_menu_pengaturan' );
add_action( 'admin_notices', 'mude_core_peringatan_data_hukum' );

/**
 * Returns the legal data fields with their labels, in the order of the Impressum.
 *
 * @return array<string,string> Option key => label.
 */
function mude_core_label_data_hukum(): array {
	return array(
		'vorstand'            => 'Nama pengurus (Vorstand) yang tercatat di register',
		'register_pengadilan' => 'Pengadilan register (Registergericht)',
		'register_nomor'      => 'Nomor register (VR)',
		'penanggung_jawab'    => 'Penanggung jawab isi',
		'privasi'             => 'Keterangan privasi',
	);
}

/**
 * Returns the default links of the channels. The theme holds the same ones (MUDE_KANAL_AWAL).
 *
 * @return array<string,string> Service => URL.
 */
function mude_core_tautan_awal(): array {
	return array(
		'instagram' => 'https://www.instagram.com/pcim_jermanraya/',
		'youtube'   => 'https://www.youtube.com/@PCIMJermanRaya',
		'substack'  => 'https://muhammadiyahjerman.substack.com',
	);
}

/**
 * Returns the names of the channels and the form that their links must have.
 *
 * @return array<string,array{0:string,1:string}> Service => name, form of the link.
 */
function mude_core_bentuk_tautan(): array {
	return array(
		'instagram' => array( 'Instagram', 'alamat profil, misalnya https://www.instagram.com/nama_akun/' ),
		'youtube'   => array( 'YouTube', 'alamat kanal dengan tanda @, misalnya https://www.youtube.com/@namakanal' ),
		'substack'  => array( 'Substack', 'alamat newsletter, misalnya https://nama.substack.com' ),
	);
}

/**
 * Brings a channel link into its canonical form. Returns '' when it is not a link of the service.
 * Query and fragment are dropped: share buttons add them.
 *
 * sanitize_textarea_field() is no help here, it would remove "%xx" from a link.
 *
 * @param string $layanan 'instagram', 'youtube' or 'substack'.
 * @param mixed  $masukan Link, with or without "https://".
 */
function mude_core_baca_tautan( string $layanan, $masukan ): string {
	// No whitespace, control character, quote or angle bracket anywhere in the link.
	if ( ! is_string( $masukan ) || 1 !== preg_match( '/^[^\s\p{C}"\'<>]+$/u', trim( $masukan ) ) ) {
		return '';
	}
	// The host admits neither "@" nor ":", so no user info and no port.
	if ( 1 !== preg_match( '~^(?:https?://)?([\p{L}\p{M}\p{N}.-]+)(/[^?#]*)?(?:[?#].*)?$~iu', trim( $masukan ), $bagian ) ) {
		return '';
	}
	$host  = strtolower( $bagian[1] );
	$jalur = $bagian[2] ?? '';

	switch ( $layanan ) {
		case 'instagram':
			if ( in_array( $host, array( 'instagram.com', 'www.instagram.com' ), true )
				&& preg_match( '~^/(\.*[A-Za-z0-9_][A-Za-z0-9_.]*)/?$~', $jalur, $akun ) ) {
				return "https://www.instagram.com/{$akun[1]}/";
			}
			break;
		case 'youtube':
			// Only the "@" form: the account name that the site shows comes from the link.
			if ( in_array( $host, array( 'youtube.com', 'www.youtube.com', 'm.youtube.com' ), true )
				&& preg_match( '~^/@((?:[\p{L}\p{M}\p{N}_.·-]|%[0-9a-f]{2})+)/?$~iu', $jalur, $akun ) ) {
				return "https://www.youtube.com/@{$akun[1]}";
			}
			break;
		case 'substack':
			// Any domain: a newsletter may have its own.
			if ( preg_match( '/^[^.]+(\.[^.]+)+$/', $host ) ) {
				return "https://$host" . rtrim( $jalur, '/' );
			}
			break;
	}
	return '';
}

/**
 * Returns the settings. Every key is present, also when the stored option is damaged.
 *
 * @return array{instagram:string,youtube:string,substack:string,masa_khidmat:string,vorstand:string,register_pengadilan:string,register_nomor:string,penanggung_jawab:string,privasi:array{id:string,de:string,en:string}}
 */
function mude_core_pengaturan(): array {
	$tersimpan = get_option( 'mude_pengaturan' );
	$tersimpan = is_array( $tersimpan ) ? $tersimpan : array();

	$hasil = array( 'masa_khidmat' => mude_core_baca_masa_khidmat( $tersimpan['masa_khidmat'] ?? '' ) );
	foreach ( array_keys( mude_core_label_data_hukum() ) as $kunci ) {
		$nilai = $tersimpan[ $kunci ] ?? '';
		if ( 'privasi' === $kunci ) {
			$hasil[ $kunci ] = mude_core_bersihkan_teks( $nilai, true );
		} else {
			$hasil[ $kunci ] = is_string( $nilai ) ? $nilai : '';
		}
	}
	foreach ( mude_core_tautan_awal() as $layanan => $awal ) {
		$tautan            = mude_core_baca_tautan( $layanan, $tersimpan[ $layanan ] ?? '' );
		$hasil[ $layanan ] = '' === $tautan ? $awal : $tautan;
	}
	return $hasil;
}

/**
 * Returns the term of office, or '' when it is not set.
 *
 * @param string $bagian 'awal' for the first year, anything else for the whole term.
 */
function mude_core_masa_khidmat( string $bagian = '' ): string {
	$masa = mude_core_pengaturan()['masa_khidmat'];
	return 'awal' === $bagian ? substr( $masa, 0, 4 ) : $masa;
}

/**
 * Brings a term into the form 2025–2027. Returns '' when it is not a valid term.
 *
 * @param mixed $masukan Term with a hyphen or an en dash, with or without spaces.
 */
function mude_core_baca_masa_khidmat( $masukan ): string {
	if ( ! is_string( $masukan ) || ! preg_match( '/^\s*([0-9]{4})\s*[-–]\s*([0-9]{4})\s*$/u', $masukan, $tahun ) ) {
		return '';
	}
	return (int) $tahun[2] > (int) $tahun[1] ? $tahun[1] . '–' . $tahun[2] : '';
}

function mude_core_daftarkan_shortcode_masa_khidmat(): void {
	add_shortcode( 'mude_masa_khidmat', 'mude_core_shortcode_masa_khidmat' );
}

/**
 * Shortcode [mude_masa_khidmat] and [mude_masa_khidmat bagian="awal"].
 *
 * @param array|string $atribut Shortcode attributes, '' when there are none.
 */
function mude_core_shortcode_masa_khidmat( $atribut ): string {
	$atribut = shortcode_atts( array( 'bagian' => '' ), $atribut, 'mude_masa_khidmat' );
	return esc_html( mude_core_masa_khidmat( (string) $atribut['bagian'] ) );
}

function mude_core_daftarkan_pengaturan(): void {
	register_setting(
		'mude_pengaturan',
		'mude_pengaturan',
		array(
			'type'              => 'array',
			'sanitize_callback' => 'mude_core_bersihkan_pengaturan',
		)
	);

	add_settings_section( 'mude_tautan', 'Media sosial dan newsletter', 'mude_core_pengantar_tautan', 'mude_pengaturan' );
	foreach ( mude_core_bentuk_tautan() as $layanan => list( $nama ) ) {
		add_settings_field(
			$layanan,
			$nama,
			'mude_core_input_tautan',
			'mude_pengaturan',
			'mude_tautan',
			array(
				'label_for' => 'mude-' . $layanan,
				'layanan'   => $layanan,
			)
		);
	}

	add_settings_section( 'mude_masa', 'Masa khidmat', '__return_empty_string', 'mude_pengaturan' );
	add_settings_field(
		'masa_khidmat',
		'Masa khidmat',
		'mude_core_input_masa_khidmat',
		'mude_pengaturan',
		'mude_masa',
		array( 'label_for' => 'mude-masa_khidmat' )
	);

	add_settings_section( 'mude_hukum', 'Data hukum', 'mude_core_pengantar_data_hukum', 'mude_pengaturan' );
	$petunjuk = array(
		'vorstand'         => 'Satu nama per baris.',
		'penanggung_jawab' => 'Nama dan alamat.',
	);
	foreach ( mude_core_label_data_hukum() as $kunci => $label ) {
		if ( 'privasi' === $kunci ) {
			add_settings_field( $kunci, $label, 'mude_core_input_privasi', 'mude_pengaturan', 'mude_hukum' );
			continue;
		}
		add_settings_field(
			$kunci,
			$label,
			'mude_core_input_data_hukum',
			'mude_pengaturan',
			'mude_hukum',
			array(
				'label_for' => 'mude-' . $kunci,
				'kunci'     => $kunci,
				'petunjuk'  => $petunjuk[ $kunci ] ?? '',
			)
		);
	}
}

/**
 * Cleans the settings before they are stored.
 *
 * A key that is missing in the input keeps its old value, so an incomplete request deletes nothing.
 * WordPress runs this twice when the option is new, so clean input must pass unchanged.
 *
 * @param mixed $masukan Unslashed input.
 */
function mude_core_bersihkan_pengaturan( $masukan ): array {
	$hasil = mude_core_pengaturan();
	if ( ! is_array( $masukan ) ) {
		return $hasil;
	}

	if ( isset( $masukan['masa_khidmat'] ) ) {
		$masa   = mude_core_baca_masa_khidmat( $masukan['masa_khidmat'] );
		$kosong = is_string( $masukan['masa_khidmat'] ) && '' === trim( $masukan['masa_khidmat'] );

		if ( '' !== $masa ) {
			$hasil['masa_khidmat'] = $masa;
		} elseif ( ! $kosong || '' !== $hasil['masa_khidmat'] ) {
			add_settings_error(
				'mude_pengaturan',
				'masa_khidmat',
				'Masa khidmat tidak diubah. Tulis dua tahun, misalnya 2025-2027. Tahun kedua harus setelah tahun pertama. Isian lain sudah disimpan.'
			);
		}
	}

	foreach ( mude_core_bentuk_tautan() as $layanan => list( $nama, $bentuk ) ) {
		if ( ! isset( $masukan[ $layanan ] ) ) {
			continue;
		}
		$nilai  = $masukan[ $layanan ];
		$tautan = mude_core_baca_tautan( $layanan, $nilai );

		if ( '' !== $tautan ) {
			$hasil[ $layanan ] = $tautan;
		} elseif ( is_string( $nilai ) && '' === trim( $nilai ) ) {
			$hasil[ $layanan ] = mude_core_tautan_awal()[ $layanan ];
		} else {
			add_settings_error(
				'mude_pengaturan',
				$layanan,
				"Link $nama tidak diubah. Tulis $bentuk. Isian lain sudah disimpan."
			);
		}
	}

	foreach ( array_keys( mude_core_label_data_hukum() ) as $kunci ) {
		$nilai = $masukan[ $kunci ] ?? null;
		if ( 'privasi' === $kunci && is_array( $nilai ) ) {
			$hasil[ $kunci ] = mude_core_bersihkan_teks( $nilai + $hasil[ $kunci ], true );
		} elseif ( 'privasi' !== $kunci && is_string( $nilai ) ) {
			$hasil[ $kunci ] = sanitize_textarea_field( $nilai );
		}
	}
	return $hasil;
}

function mude_core_menu_pengaturan(): void {
	add_options_page(
		'Link, masa khidmat, dan data hukum',
		'Link, masa khidmat, dan data hukum',
		'manage_options',
		'mude_pengaturan',
		'mude_core_halaman_pengaturan'
	);
}

function mude_core_halaman_pengaturan(): void {
	?>
	<div class="wrap">
		<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
		<form action="options.php" method="post">
			<?php
			settings_fields( 'mude_pengaturan' );
			do_settings_sections( 'mude_pengaturan' );
			submit_button( 'Simpan' );
			?>
		</form>
	</div>
	<?php
}

function mude_core_pengantar_tautan(): void {
	echo '<p>Link ini tampil di menu Berita, tombol media sosial, bagian bawah situs, dan halaman Kontak. Isian kosong berarti link bawaan. Editor halaman Beranda dan Kontak bisa tetap menampilkan nama akun atau link bawaan; pengunjung melihat yang diisi di sini.</p>';
}

/**
 * Prints the field of one channel link. The type is "text": "url" would refuse a link without "https://".
 *
 * @param array{label_for:string,layanan:string} $argumen Field arguments.
 */
function mude_core_input_tautan( array $argumen ): void {
	$layanan = $argumen['layanan'];
	printf(
		'<input type="text" inputmode="url" class="large-text code" id="%1$s" name="mude_pengaturan[%2$s]" value="%3$s" aria-describedby="%1$s-petunjuk">
		<p class="description" id="%1$s-petunjuk">%4$s</p>',
		esc_attr( $argumen['label_for'] ),
		esc_attr( $layanan ),
		esc_attr( mude_core_pengaturan()[ $layanan ] ),
		esc_html( ucfirst( mude_core_bentuk_tautan()[ $layanan ][1] ) . '.' )
	);
}

function mude_core_input_masa_khidmat(): void {
	printf(
		'<input type="text" id="mude-masa_khidmat" name="mude_pengaturan[masa_khidmat]" value="%s" aria-describedby="mude-masa_khidmat-petunjuk">
		<p class="description" id="mude-masa_khidmat-petunjuk">Dua tahun, misalnya 2025-2027. Semua halaman yang menampilkan masa khidmat ikut berubah.</p>',
		esc_attr( mude_core_masa_khidmat() )
	);
}

function mude_core_pengantar_data_hukum(): void {
	echo '<p>Data ini tampil di halaman Impressum dan Privasi. Isi hanya dengan data resmi. Selama kosong, halaman menampilkan "Belum diisi".</p>';
}

/**
 * Prints the field of one legal text.
 *
 * @param array{label_for:string,kunci:string,petunjuk:string} $argumen Field arguments.
 */
function mude_core_input_data_hukum( array $argumen ): void {
	printf(
		'<textarea class="large-text" rows="3" id="%s" name="mude_pengaturan[%s]">%s</textarea>',
		esc_attr( $argumen['label_for'] ),
		esc_attr( $argumen['kunci'] ),
		esc_textarea( mude_core_pengaturan()[ $argumen['kunci'] ] )
	);
	if ( '' !== $argumen['petunjuk'] ) {
		printf( '<p class="description">%s</p>', esc_html( $argumen['petunjuk'] ) );
	}
}

function mude_core_input_privasi(): void {
	echo '<p class="description">Penyedia hosting, catatan server, dan hak pengguna menurut DSGVO. Wajib diisi dalam ketiga bahasa.</p>';
	mude_core_input_teks( 'mude_pengaturan[privasi]', 'Privasi', mude_core_pengaturan()['privasi'], true );
}

/**
 * Returns the labels of the legal data that is still missing.
 *
 * @return string[]
 */
function mude_core_data_hukum_kosong(): array {
	$pengaturan = mude_core_pengaturan();
	$kosong     = array();
	foreach ( mude_core_label_data_hukum() as $kunci => $label ) {
		if ( 'privasi' !== $kunci ) {
			if ( '' === trim( $pengaturan[ $kunci ] ) ) {
				$kosong[] = $label;
			}
			continue;
		}

		$bahasa = array();
		foreach ( mude_core_bahasa() as $kode => $nama ) {
			if ( '' === trim( $pengaturan[ $kunci ][ $kode ] ) ) {
				$bahasa[] = $nama;
			}
		}
		if ( $bahasa ) {
			$kosong[] = $label . ' (' . implode( ', ', $bahasa ) . ')';
		}
	}
	return $kosong;
}

function mude_core_peringatan_data_hukum(): void {
	if ( ! current_user_can( 'edit_pages' ) ) {
		return;
	}
	$kosong = mude_core_data_hukum_kosong();
	if ( ! $kosong ) {
		return;
	}

	echo '<div class="notice notice-warning" id="mude-data-hukum-kosong"><p><strong>Data hukum situs belum lengkap.</strong> Yang belum diisi:</p><ul class="ul-disc">';
	foreach ( $kosong as $label ) {
		printf( '<li>%s</li>', esc_html( $label ) );
	}
	echo '</ul><p>';
	if ( current_user_can( 'manage_options' ) ) {
		printf(
			'<a href="%s">Isi data hukum</a>',
			esc_url( admin_url( 'options-general.php?page=mude_pengaturan' ) )
		);
	} else {
		echo 'Hanya administrator yang dapat mengisinya.';
	}
	echo '</p></div>';
}

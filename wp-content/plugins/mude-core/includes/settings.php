<?php
/**
 * Settings: links of the channels, term of office and legal data.
 *
 * Everything is in the option mude_settings. Nothing here deletes it, so it survives
 * deactivation and removal of the plugin.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', 'mude_core_register_term_shortcode' );
add_action( 'admin_init', 'mude_core_register_settings' );
add_action( 'admin_menu', 'mude_core_settings_menu' );
add_action( 'admin_notices', 'mude_core_legal_data_warning' );

/**
 * Returns the legal data fields with their labels, in the order of the Impressum.
 *
 * @return array<string,string> Option key => label.
 */
function mude_core_legal_data_labels(): array {
	return array(
		'board_members'            => 'Nama pengurus (Vorstand) yang tercatat di register',
		'register_court' => 'Pengadilan register (Registergericht)',
		'register_number'      => 'Nomor register (VR)',
		'content_responsible'    => 'Penanggung jawab isi',
		'privacy'             => 'Keterangan privasi',
	);
}

/**
 * Returns the default links of the channels. The theme holds the same ones (MUDE_DEFAULT_CHANNELS).
 *
 * @return array<string,string> Service => URL.
 */
function mude_core_default_links(): array {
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
function mude_core_link_formats(): array {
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
 * @param string $service 'instagram', 'youtube' or 'substack'.
 * @param mixed  $input Link, with or without "https://".
 */
function mude_core_parse_link( string $service, $input ): string {
	// No whitespace, control character, quote or angle bracket anywhere in the link.
	if ( ! is_string( $input ) || 1 !== preg_match( '/^[^\s\p{C}"\'<>]+$/u', trim( $input ) ) ) {
		return '';
	}
	// The host admits neither "@" nor ":", so no user info and no port.
	if ( 1 !== preg_match( '~^(?:https?://)?([\p{L}\p{M}\p{N}.-]+)(/[^?#]*)?(?:[?#].*)?$~iu', trim( $input ), $part ) ) {
		return '';
	}
	$host  = strtolower( $part[1] );
	$path = $part[2] ?? '';

	switch ( $service ) {
		case 'instagram':
			if ( in_array( $host, array( 'instagram.com', 'www.instagram.com' ), true )
				&& preg_match( '~^/(\.*[A-Za-z0-9_][A-Za-z0-9_.]*)/?$~', $path, $account ) ) {
				return "https://www.instagram.com/{$account[1]}/";
			}
			break;
		case 'youtube':
			// Only the "@" form: the account name that the site shows comes from the link.
			if ( in_array( $host, array( 'youtube.com', 'www.youtube.com', 'm.youtube.com' ), true )
				&& preg_match( '~^/@((?:[\p{L}\p{M}\p{N}_.·-]|%[0-9a-f]{2})+)/?$~iu', $path, $account ) ) {
				return "https://www.youtube.com/@{$account[1]}";
			}
			break;
		case 'substack':
			// Any domain: a newsletter may have its own.
			if ( preg_match( '/^[^.]+(\.[^.]+)+$/', $host ) ) {
				return "https://$host" . rtrim( $path, '/' );
			}
			break;
	}
	return '';
}

/**
 * Returns the settings. Every key is present, also when the stored option is damaged.
 *
 * @return array{instagram:string,youtube:string,substack:string,term_of_office:string,board_members:string,register_court:string,register_number:string,content_responsible:string,privacy:array{id:string,de:string,en:string}}
 */
function mude_core_settings(): array {
	$stored = get_option( 'mude_settings' );
	$stored = is_array( $stored ) ? $stored : array();

	$result = array( 'term_of_office' => mude_core_parse_term( $stored['term_of_office'] ?? '' ) );
	foreach ( array_keys( mude_core_legal_data_labels() ) as $key ) {
		$value = $stored[ $key ] ?? '';
		if ( 'privacy' === $key ) {
			$result[ $key ] = mude_core_sanitize_text( $value, true );
		} else {
			$result[ $key ] = is_string( $value ) ? $value : '';
		}
	}
	foreach ( mude_core_default_links() as $service => $default_url ) {
		$links            = mude_core_parse_link( $service, $stored[ $service ] ?? '' );
		$result[ $service ] = '' === $links ? $default_url : $links;
	}
	return $result;
}

/**
 * Returns the term of office, or '' when it is not set.
 *
 * @param string $part 'start' for the first year, anything else for the whole term.
 */
function mude_core_term( string $part = '' ): string {
	$term = mude_core_settings()['term_of_office'];
	return 'start' === $part ? substr( $term, 0, 4 ) : $term;
}

/**
 * Brings a term into the form 2025–2027. Returns '' when it is not a valid term.
 *
 * @param mixed $input Term with a hyphen or an en dash, with or without spaces.
 */
function mude_core_parse_term( $input ): string {
	if ( ! is_string( $input ) || ! preg_match( '/^\s*([0-9]{4})\s*[-–]\s*([0-9]{4})\s*$/u', $input, $years ) ) {
		return '';
	}
	return (int) $years[2] > (int) $years[1] ? $years[1] . '–' . $years[2] : '';
}

function mude_core_register_term_shortcode(): void {
	add_shortcode( 'mude_term_of_office', 'mude_core_term_shortcode' );
}

/**
 * Shortcode [mude_term_of_office] and [mude_term_of_office part="start"].
 *
 * @param array|string $attributes Shortcode attributes, '' when there are none.
 */
function mude_core_term_shortcode( $attributes ): string {
	$attributes = shortcode_atts( array( 'part' => '' ), $attributes, 'mude_term_of_office' );
	return esc_html( mude_core_term( (string) $attributes['part'] ) );
}

function mude_core_register_settings(): void {
	register_setting(
		'mude_settings',
		'mude_settings',
		array(
			'type'              => 'array',
			'sanitize_callback' => 'mude_core_sanitize_settings',
		)
	);

	add_settings_section( 'mude_links', 'Media sosial dan newsletter', 'mude_core_links_intro', 'mude_settings' );
	foreach ( mude_core_link_formats() as $service => list( $name ) ) {
		add_settings_field(
			$service,
			$name,
			'mude_core_input_link',
			'mude_settings',
			'mude_links',
			array(
				'label_for' => 'mude-' . $service,
				'service'   => $service,
			)
		);
	}

	add_settings_section( 'mude_term_section', 'Masa khidmat', '__return_empty_string', 'mude_settings' );
	add_settings_field(
		'term_of_office',
		'Masa khidmat',
		'mude_core_input_term',
		'mude_settings',
		'mude_term_section',
		array( 'label_for' => 'mude-term-of-office' )
	);

	add_settings_section( 'mude_legal', 'Data hukum', 'mude_core_legal_data_intro', 'mude_settings' );
	$hint = array(
		'board_members'         => 'Satu nama per baris.',
		'content_responsible' => 'Nama dan alamat.',
	);
	foreach ( mude_core_legal_data_labels() as $key => $label ) {
		if ( 'privacy' === $key ) {
			add_settings_field( $key, $label, 'mude_core_input_privacy', 'mude_settings', 'mude_legal' );
			continue;
		}
		add_settings_field(
			$key,
			$label,
			'mude_core_input_legal_data',
			'mude_settings',
			'mude_legal',
			array(
				'label_for' => 'mude-' . $key,
				'key'     => $key,
				'hint'  => $hint[ $key ] ?? '',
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
 * @param mixed $input Unslashed input.
 */
function mude_core_sanitize_settings( $input ): array {
	$result = mude_core_settings();
	if ( ! is_array( $input ) ) {
		return $result;
	}

	if ( isset( $input['term_of_office'] ) ) {
		$term   = mude_core_parse_term( $input['term_of_office'] );
		$blank_fields = is_string( $input['term_of_office'] ) && '' === trim( $input['term_of_office'] );

		if ( '' !== $term ) {
			$result['term_of_office'] = $term;
		} elseif ( ! $blank_fields || '' !== $result['term_of_office'] ) {
			add_settings_error(
				'mude_settings',
				'term_of_office',
				'Masa khidmat tidak diubah. Tulis dua tahun, misalnya 2025-2027. Tahun kedua harus setelah tahun pertama. Isian lain sudah disimpan.'
			);
		}
	}

	foreach ( mude_core_link_formats() as $service => list( $name, $format ) ) {
		if ( ! isset( $input[ $service ] ) ) {
			continue;
		}
		$value  = $input[ $service ];
		$links = mude_core_parse_link( $service, $value );

		if ( '' !== $links ) {
			$result[ $service ] = $links;
		} elseif ( is_string( $value ) && '' === trim( $value ) ) {
			$result[ $service ] = mude_core_default_links()[ $service ];
		} else {
			add_settings_error(
				'mude_settings',
				$service,
				"Link $name tidak diubah. Tulis $format. Isian lain sudah disimpan."
			);
		}
	}

	foreach ( array_keys( mude_core_legal_data_labels() ) as $key ) {
		$value = $input[ $key ] ?? null;
		if ( 'privacy' === $key && is_array( $value ) ) {
			$result[ $key ] = mude_core_sanitize_text( $value + $result[ $key ], true );
		} elseif ( 'privacy' !== $key && is_string( $value ) ) {
			$result[ $key ] = sanitize_textarea_field( $value );
		}
	}
	return $result;
}

function mude_core_settings_menu(): void {
	add_options_page(
		'Link, masa khidmat, dan data hukum',
		'Link, masa khidmat, dan data hukum',
		'manage_options',
		'mude_settings',
		'mude_core_settings_screen'
	);
}

function mude_core_settings_screen(): void {
	?>
	<div class="wrap">
		<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
		<form action="options.php" method="post">
			<?php
			settings_fields( 'mude_settings' );
			do_settings_sections( 'mude_settings' );
			submit_button( 'Simpan' );
			?>
		</form>
	</div>
	<?php
}

function mude_core_links_intro(): void {
	echo '<p>Link ini tampil di menu Berita, tombol media sosial, bagian bawah situs, dan halaman Kontak. Isian kosong berarti link bawaan. Editor halaman Beranda dan Kontak bisa tetap menampilkan nama akun atau link bawaan; pengunjung melihat yang diisi di sini.</p>';
}

/**
 * Prints the field of one channel link. The type is "text": "url" would refuse a link without "https://".
 *
 * @param array{label_for:string,service:string} $params Field arguments.
 */
function mude_core_input_link( array $params ): void {
	$service = $params['service'];
	printf(
		'<input type="text" inputmode="url" class="large-text code" id="%1$s" name="mude_settings[%2$s]" value="%3$s" aria-describedby="%1$s-hint">
		<p class="description" id="%1$s-hint">%4$s</p>',
		esc_attr( $params['label_for'] ),
		esc_attr( $service ),
		esc_attr( mude_core_settings()[ $service ] ),
		esc_html( ucfirst( mude_core_link_formats()[ $service ][1] ) . '.' )
	);
}

function mude_core_input_term(): void {
	printf(
		'<input type="text" id="mude-term-of-office" name="mude_settings[term_of_office]" value="%s" aria-describedby="mude-term-of-office-hint">
		<p class="description" id="mude-term-of-office-hint">Dua tahun, misalnya 2025-2027. Semua halaman yang menampilkan masa khidmat ikut berubah.</p>',
		esc_attr( mude_core_term() )
	);
}

function mude_core_legal_data_intro(): void {
	echo '<p>Data ini tampil di halaman Impressum dan Privasi. Isi hanya dengan data resmi. Selama kosong, halaman menampilkan "Belum diisi".</p>';
}

/**
 * Prints the field of one legal text.
 *
 * @param array{label_for:string,key:string,hint:string} $params Field arguments.
 */
function mude_core_input_legal_data( array $params ): void {
	printf(
		'<textarea class="large-text" rows="3" id="%s" name="mude_settings[%s]">%s</textarea>',
		esc_attr( $params['label_for'] ),
		esc_attr( $params['key'] ),
		esc_textarea( mude_core_settings()[ $params['key'] ] )
	);
	if ( '' !== $params['hint'] ) {
		printf( '<p class="description">%s</p>', esc_html( $params['hint'] ) );
	}
}

function mude_core_input_privacy(): void {
	echo '<p class="description">Penyedia hosting, catatan server, dan hak pengguna menurut DSGVO. Wajib diisi dalam ketiga bahasa.</p>';
	mude_core_input_text( 'mude_settings[privacy]', 'Privasi', mude_core_settings()['privacy'], true );
}

/**
 * Returns the labels of the legal data that is still missing.
 *
 * @return string[]
 */
function mude_core_missing_legal_data(): array {
	$settings = mude_core_settings();
	$blank_fields     = array();
	foreach ( mude_core_legal_data_labels() as $key => $label ) {
		if ( 'privacy' !== $key ) {
			if ( '' === trim( $settings[ $key ] ) ) {
				$blank_fields[] = $label;
			}
			continue;
		}

		$languages = array();
		foreach ( mude_core_languages() as $code => $name ) {
			if ( '' === trim( $settings[ $key ][ $code ] ) ) {
				$languages[] = $name;
			}
		}
		if ( $languages ) {
			$blank_fields[] = $label . ' (' . implode( ', ', $languages ) . ')';
		}
	}
	return $blank_fields;
}

function mude_core_legal_data_warning(): void {
	if ( ! current_user_can( 'edit_pages' ) ) {
		return;
	}
	$blank_fields = mude_core_missing_legal_data();
	if ( ! $blank_fields ) {
		return;
	}

	echo '<div class="notice notice-warning" id="mude-legal-data-missing"><p><strong>Data hukum situs belum lengkap.</strong> Yang belum diisi:</p><ul class="ul-disc">';
	foreach ( $blank_fields as $label ) {
		printf( '<li>%s</li>', esc_html( $label ) );
	}
	echo '</ul><p>';
	if ( current_user_can( 'manage_options' ) ) {
		printf(
			'<a href="%s">Isi data hukum</a>',
			esc_url( admin_url( 'options-general.php?page=mude_settings' ) )
		);
	} else {
		echo 'Hanya administrator yang dapat mengisinya.';
	}
	echo '</p></div>';
}

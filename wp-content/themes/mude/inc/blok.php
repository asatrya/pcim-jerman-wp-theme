<?php
/**
 * Server-rendered blocks, the elements that core blocks cannot save, and the editor lock.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', 'mude_daftarkan_blok' );
add_action( 'init', 'mude_shortcode_cadangan', 20 ); // After the plugin has registered the real one.
add_filter( 'render_block_core/group', 'mude_ganti_elemen', 10, 2 );
add_filter( 'render_block_core/paragraph', 'mude_ganti_elemen', 10, 2 );
add_filter( 'render_block_core/list', 'mude_bungkus_butir', 10, 2 );
add_filter( 'render_block_core/list', 'mude_tebalkan_tahun', 10, 2 );
add_filter( 'the_content', 'mude_tautan_kanal', 20 );
add_filter( 'the_content', 'mude_tautan_isi', 20 );
add_action( 'enqueue_block_editor_assets', 'mude_muat_skrip_editor' );
add_filter( 'block_editor_settings_all', 'mude_kunci_editor', 10, 2 );
add_filter( 'rest_pre_insert_page', 'mude_jaga_susunan' );
add_filter( 'wp_insert_post_data', 'mude_jaga_tulis', 99, 2 ); // After every other change of the content.
add_filter( 'is_protected_meta', 'mude_lindungi_kunci', 10, 3 );
// "sizes=auto" goes by the width of the box. The cropped photos in upright tiles need a wider file.
add_filter( 'wp_img_tag_add_auto_sizes', '__return_false' );

/**
 * Registers the blocks of the theme. Each one is rendered by mude_blok_<name>().
 */
function mude_daftarkan_blok(): void {
	$teks = array(
		'type'    => 'string',
		'default' => '',
		'role'    => 'content',
	);
	$opsi = array(
		'type'    => 'string',
		'default' => '',
	);
	$blok = array(
		'hiasan'     => array( 'Hiasan', array( 'jenis' => $opsi ) ),
		'papan'      => array(
			'Pita nama',
			array(
				'teks'  => $teks,
				'warna' => $opsi,
			),
		),
		'kanal'      => array(
			'Tombol media sosial',
			array(
				'tampilan' => $opsi,
				'ig'       => $teks,
				'yt'       => $teks,
				'nl'       => $teks,
			),
		),
		'tautan'     => array(
			'Tautan halaman',
			array(
				'teks'    => $teks,
				'halaman' => $opsi,
				'kelas'   => $opsi,
			),
		),
		'sekilas'    => array( 'Ringkasan pengurus', array() ),
		'pengurus'   => array( 'Kartu pengurus', array( 'kelompok' => $opsi ) ),
		'penasehat'  => array( 'Daftar penasehat', array() ),
		'majelis'    => array( 'Majelis', array() ),
		'galeri'     => array( 'Galeri foto', array() ),
		'data-hukum' => array( 'Data hukum', array( 'bidang' => $opsi ) ),
		'privasi'    => array( 'Keterangan privasi', array() ),
	);
	foreach ( $blok as $nama => list( $judul, $atribut ) ) {
		register_block_type(
			"mude/$nama",
			array(
				'api_version'     => 3,
				'title'           => $judul,
				'category'        => 'theme',
				'attributes'      => $atribut,
				'supports'        => array(
					'html'            => false,
					'inserter'        => false,
					'customClassName' => false,
					'reusable'        => false,
				),
				'render_callback' => 'mude_blok_' . str_replace( '-', '_', $nama ),
			)
		);
	}
}

/**
 * Prints nothing for the shortcode of the term while the plugin is inactive.
 */
function mude_shortcode_cadangan(): void {
	if ( ! shortcode_exists( 'mude_masa_khidmat' ) ) {
		add_shortcode( 'mude_masa_khidmat', '__return_empty_string' );
	}
}

/**
 * The emblem and the skyline.
 *
 * @param array<string,string> $atribut 'jenis': 'lambang-hero', 'lambang' or 'siluet'.
 */
function mude_blok_hiasan( array $atribut ): string {
	switch ( $atribut['jenis'] ) {
		case 'lambang-hero':
			return '<span class="star" aria-hidden="true"></span>';
		case 'lambang':
			return '<span class="star" role="img" aria-label="' . esc_attr( mude_teks( 'Lambang Muhammadiyah: matahari bersinar dengan kaligrafi di tengahnya' ) ) . '"></span>';
		case 'siluet':
			return '<svg class="sky" viewBox="0 0 1400 250" preserveAspectRatio="xMidYMax slice" role="img" aria-label="' . esc_attr( mude_teks( 'Siluet bangunan kota-kota Jerman: Köln, Frankfurt, Berlin, München, dan Hamburg' ) ) . '">'
				. '<g fill="#1D5F82" opacity=".75"><path d="M0 250V190H60V170H120V200H190V160H235V185H300V205H380V150H420V180H500V200H560V165H610V190H700V205H760V175H815V195H900V160H950V200H1040V180H1100V205H1190V170H1250V195H1320V180H1400V250Z"/></g>'
				. '<g fill="#2C368B">'
				// Cologne cathedral.
				. '<path d="M90 250V130L98 112 104 118 118 34 121 22 124 34 138 118 144 112 152 130V148H160V130L168 112 174 118 188 34 191 22 194 34 208 118 214 112 222 130V160L300 160 312 176V250Z"/><path d="M262 160L268 118 274 160Z"/>'
				// Frankfurt.
				. '<path d="M400 250V96H444V250ZM452 250V72H458V40H461V72H494V250ZM504 250V84L528 52 552 84V250ZM562 250V120H602V250Z"/>'
				// Brandenburg Gate.
				. '<path d="M650 250V176H664V164H690V152H790V164H816V176H830V250H812V188H794V250H780V188H764V250H750V188H730V250H716V188H700V250H686V188H668V250Z"/><path d="M722 152V143H730L734 132 740 143H748V130L754 126V143H760V152Z"/>'
				// Television tower.
				. '<path d="M884 250L891 112H897L904 250Z"/><circle cx="894" cy="98" r="17"/><path d="M890 84L893 14H895L898 84Z"/>'
				// Church of Our Lady, Munich.
				. '<path d="M960 250V122C952 106 962 92 975 84L977 72 979 84C992 92 1002 106 994 122V168H1012V122C1004 106 1014 92 1027 84L1029 72 1031 84C1044 92 1054 106 1046 122V176L1120 176 1130 196V250Z"/>'
				// Elbphilharmonie.
				. '<path d="M1180 250V108Q1196 132 1214 118T1250 112 1288 124 1322 90V250Z"/>'
				. '</g></svg>';
	}
	return '';
}

/**
 * The sign strip.
 *
 * @param array<string,string> $atribut 'teks' and 'warna', a colour name of the palette or ''.
 */
function mude_blok_papan( array $atribut ): string {
	$warna = sanitize_key( $atribut['warna'] );
	return mude_papan( do_shortcode( $atribut['teks'] ), '' === $warna ? '' : "var(--$warna)" );
}

/**
 * The channel links of the home page.
 *
 * @param array<string,string> $atribut 'tampilan': 'tombol' or 'kartu'. 'ig', 'yt', 'nl': card button texts.
 */
function mude_blok_kanal( array $atribut ): string {
	$kartu = 'kartu' === $atribut['tampilan'];
	$html  = '';
	foreach ( mude_kanal() as $kelas => $kanal ) {
		$html .= '<a class="' . esc_attr( $kartu ? $kelas : "btn $kelas" ) . '" href="' . esc_url( $kanal['url'] ) . '"' . MUDE_TAB_BARU . '>' . mude_ikon( $kanal['ikon'] );
		$html .= $kartu
			? '<h3>' . esc_html( $kanal['nama'] ) . '</h3><span class="act">' . esc_html( mude_ganti_akun( $atribut[ $kelas ] ) ) . '</span></a>'
			: '<span>' . esc_html( $kanal['nama'] ) . '</span></a>';
	}
	return '<div class="' . ( $kartu ? 'duo' : 'cta' ) . '">' . $html . '</div>';
}

/**
 * A link to another page of the site. The target is not part of the text that an Editor types.
 *
 * @param array<string,string> $atribut 'teks', 'halaman' (page key) and 'kelas' (CSS class of the link).
 */
function mude_blok_tautan( array $atribut ): string {
	$teks = trim( $atribut['teks'] );
	return '' === $teks ? '' : '<a class="' . esc_attr( $atribut['kelas'] ) . '" href="' . esc_url( mude_url( $atribut['halaman'] ) ) . '">' . esc_html( $teks ) . '</a>';
}

/**
 * Returns a three-language text of the plugin in the language of the request.
 *
 * @param array<string,string> $teks Language code => text.
 */
function mude_teks_data( array $teks ): string {
	return (string) ( $teks[ mude_bahasa() ] ?? '' );
}

/**
 * Returns width divided by height of an image, 1 if unknown. The photos are cropped to their
 * box, so "sizes" has to grow with this ratio to get a file that is high enough.
 *
 * @param int $id Attachment ID.
 */
function mude_rasio_foto( int $id ): float {
	$data = wp_get_attachment_metadata( $id );
	return empty( $data['width'] ) || empty( $data['height'] ) ? 1.0 : $data['width'] / $data['height'];
}

/**
 * Returns the photo area of a card: the photo if there is one, then the wave and the emblem.
 *
 * @param int    $foto_id Attachment ID, 0 for none.
 * @param string $nama    Name of the person, the alternative text of the photo.
 */
function mude_foto_kartu( int $foto_id, string $nama ): string {
	$lebar = max( 1, 1.25 * mude_rasio_foto( $foto_id ) ); // The box is 4:5 or square.
	$foto  = $foto_id ? wp_get_attachment_image(
		$foto_id,
		'medium_large',
		false,
		array(
			'alt'     => $nama,
			'loading' => 'lazy',
			'sizes'   => sprintf( '(max-width: 760px) %.0fvw, (max-width: 1080px) %.0fvw, %.0fpx', 50 * $lebar, 33 * $lebar, 300 * $lebar ),
		)
	) : '';

	// Each card needs its own gradient: they share one document.
	$id = esc_attr( wp_unique_id( 'mude-w' ) );
	return '<div class="foto">' . $foto . '<svg viewBox="0 0 400 78" aria-hidden="true"><defs><linearGradient id="' . $id . '"><stop stop-color="#F4CE2A"/><stop offset=".55" stop-color="#EC782E"/><stop offset="1" stop-color="#E8242A"/></linearGradient></defs><path d="M210 38H400V66H210Z" fill="url(#' . $id . ')"/><path d="M0 0H170C240 0 236 62 310 62H400V78H0Z" fill="#10816F"/></svg><span class="star" aria-hidden="true"></span></div>';
}

/**
 * Returns one card of a board member.
 *
 * @param array{nama:string,foto_id:int,jabatan:array<int,array<string,string>>} $orang Entry of the plugin.
 */
function mude_kartu( array $orang ): string {
	// A word of 13 letters or more is wider than the narrowest card: only such a name may be broken.
	// Shorter names keep the line breaks of the prototype.
	$kelas = preg_match( '/[^\s-]{13}/u', $orang['nama'] ) ? ' class="panjang"' : '';
	$html  = '<article class="card">' . mude_foto_kartu( $orang['foto_id'], $orang['nama'] ) . '<div><h3' . $kelas . '>' . esc_html( $orang['nama'] ) . '</h3>';
	foreach ( $orang['jabatan'] as $jabatan ) {
		$html .= '<p>' . esc_html( mude_teks_data( $jabatan ) ) . '</p>';
	}
	return $html . '</div></article>';
}

/*
 * The data areas print nothing without data, so that no empty grid leaves a gap on the page.
 */

/**
 * Board summary of the home page: every person once.
 */
function mude_blok_sekilas(): string {
	$daftar = function_exists( 'mude_core_pimpinan' ) ? mude_core_pimpinan() : array();
	if ( ! $daftar ) {
		return '';
	}
	return '<div class="cards sekilas" id="sekilas">' . implode( '', array_map( 'mude_kartu', $daftar ) ) . '</div>';
}

/**
 * Board cards of one group.
 *
 * @param array<string,string> $atribut 'kelompok': 'vorsitzender' or 'harian'.
 */
function mude_blok_pengurus( array $atribut ): string {
	$daftar = function_exists( 'mude_core_pengurus' ) ? mude_core_pengurus( $atribut['kelompok'] ) : array();
	if ( ! $daftar ) {
		return '';
	}
	$id = 'vorsitzender' === $atribut['kelompok'] ? 'vorstand' : 'cards';
	return '<div class="cards" id="' . $id . '">' . implode( '', array_map( 'mude_kartu', $daftar ) ) . '</div>';
}

/**
 * Names of the advisers.
 */
function mude_blok_penasehat(): string {
	$html = '';
	foreach ( function_exists( 'mude_core_pengurus' ) ? mude_core_pengurus( 'penasehat' ) : array() as $orang ) {
		$html .= '<li>' . esc_html( $orang['nama'] ) . '</li>';
	}
	return '' === $html ? '' : '<ul id="penasehat">' . $html . '</ul>';
}

/**
 * Departments.
 */
function mude_blok_majelis(): string {
	$html = '';
	foreach ( function_exists( 'mude_core_majelis' ) ? mude_core_majelis() : array() as $nomor => $majelis ) {
		$ketua = '' === $majelis['ketua']
			? '<span class="blank">' . esc_html( mude_teks( 'Belum diisi' ) ) . '</span>'
			: esc_html( $majelis['ketua'] );
		$html .= '<article id="majelis-' . ( $nomor + 1 ) . '"><h3>' . esc_html( mude_teks_data( $majelis['nama'] ) ) . '</h3><dl><dt>' . esc_html( mude_teks( 'Ketua' ) ) . '</dt><dd>' . $ketua . '</dd>';
		if ( $majelis['anggota'] ) {
			$html .= '<dt>' . esc_html( mude_teks( 'Anggota' ) ) . '</dt><dd><div>' . implode( '</div><div>', array_map( 'esc_html', $majelis['anggota'] ) ) . '</div></dd>';
		}
		$html .= '</dl></article>';
	}
	return '' === $html ? '' : '<div class="maj" id="majelis">' . $html . '</div>';
}

/**
 * Photo gallery, newest photo first. All photos are in the HTML and visible without JavaScript.
 * The script is inline: an enqueued one could run after the browser has begun to load the photos
 * that "load more" keeps back.
 */
function mude_blok_galeri(): string {
	$html   = '';
	$daftar = function_exists( 'mude_core_foto' ) ? mude_core_foto() : array();
	foreach ( $daftar as $nomor => $foto ) {
		$keterangan = mude_teks_data( $foto['keterangan'] );
		$rasio      = mude_rasio_foto( $foto['gambar_id'] );
		$akhir      = count( $daftar ) - 1 === $nomor; // The last tile may fill its whole row.
		$gambar     = wp_get_attachment_image(
			$foto['gambar_id'],
			'large',
			false,
			array(
				'alt'     => $keterangan,
				'loading' => 'lazy',
				// The largest tile: half of the grid wide (all of it on a phone) and two rows high.
				'sizes'   => sprintf( '(max-width: 760px) %.0fvw, (max-width: 1360px) %.0fvw, %.0fpx', max( 100, 80 * $rasio ), max( $akhir ? 100 : 50, 34 * $rasio ), max( $akhir ? 1216 : 660, 480 * $rasio ) ),
			)
		);
		if ( '' === $gambar ) {
			continue;
		}
		// The size of the full file lets the popup reserve its place while the file is on its way.
		$penuh = (array) wp_get_attachment_image_src( $foto['gambar_id'], 'full' );
		$html .= '<figure><a href="' . esc_url( (string) $penuh[0] ) . '" data-lebar="' . (int) $penuh[1] . '" data-tinggi="' . (int) $penuh[2] . '">' . $gambar . '</a><figcaption>' . esc_html( $keterangan ) . '</figcaption></figure>';
	}
	if ( '' === $html ) {
		return '';
	}
	add_action( 'wp_footer', 'mude_popup_foto' );
	return '<div class="galeri">' . $html . '</div><button type="button" class="lagi" id="lagi" hidden>' . esc_html( mude_teks( 'Muat lebih banyak' ) ) . '</button>'
		. wp_get_inline_script_tag( (string) file_get_contents( get_theme_file_path( 'assets/js/galeri.js' ) ) );
}

/**
 * The photo popup of the gallery, a child of the body as in the prototype.
 */
function mude_popup_foto(): void {
	echo '<dialog id="pop" aria-labelledby="pop-teks"><form method="dialog"><button aria-label="' . esc_attr( mude_teks( 'Tutup' ) ) . '">✕</button></form><img alt=""><p id="pop-teks"></p></dialog>';
}

/**
 * One section of the legal data of the Impressum.
 *
 * @param array<string,string> $atribut 'bidang': 'vorstand', 'register' or 'penanggung_jawab'.
 */
function mude_blok_data_hukum( array $atribut ): string {
	$daftar = array(
		'vorstand'         => array( array( 'vorstand' ), 'Belum diisi: nama pengurus yang tercatat di register' ),
		'register'         => array( array( 'register_pengadilan', 'register_nomor' ), 'Belum diisi: pengadilan register dan nomor VR' ),
		'penanggung_jawab' => array( array( 'penanggung_jawab' ), 'Belum diisi: nama dan alamat' ),
	);
	if ( ! function_exists( 'mude_core_pengaturan' ) || ! isset( $daftar[ $atribut['bidang'] ] ) ) {
		return '';
	}
	list( $kunci, $kosong ) = $daftar[ $atribut['bidang'] ];

	$pengaturan = mude_core_pengaturan();
	$baris      = array();
	foreach ( $kunci as $satu ) {
		if ( '' !== trim( $pengaturan[ $satu ] ) ) {
			$baris[] = trim( $pengaturan[ $satu ] );
		}
	}
	$html = $baris ? '<p>' . nl2br( esc_html( implode( "\n", $baris ) ), false ) . '</p>' : '';
	if ( count( $baris ) < count( $kunci ) ) {
		$html .= '<p class="blank">' . esc_html( mude_teks( $kosong ) ) . '</p>';
	}
	return $html;
}

/**
 * Privacy text of the administrator. It shows only when it exists in all languages,
 * so that no page mixes languages.
 */
function mude_blok_privasi(): string {
	if ( ! function_exists( 'mude_core_pengaturan' ) || ! function_exists( 'mude_core_teks_lengkap' ) ) {
		return '';
	}
	$privasi = mude_core_pengaturan()['privasi'];
	if ( mude_core_teks_lengkap( $privasi ) ) {
		return wpautop( esc_html( mude_teks_data( $privasi ) ) );
	}
	return '<p class="blank">' . esc_html( mude_teks( 'Belum diisi: penyedia hosting, catatan server, dan hak pengguna menurut DSGVO' ) ) . '</p>';
}

/**
 * Gives a group or a paragraph the element of the prototype that the block cannot save.
 *
 * The class "tag-<element>" turns the block into that element. The saved content stays
 * valid core markup, so the block editor can still read it.
 *
 * @param string $html  Rendered block.
 * @param array  $blok  Parsed block.
 */
function mude_ganti_elemen( string $html, array $blok ): string {
	$kelas = preg_split( '/\s+/', (string) ( $blok['attrs']['className'] ?? '' ), -1, PREG_SPLIT_NO_EMPTY );

	foreach ( $kelas as $satu ) {
		if ( preg_match( '/^tag-(ul|ol|li|dl|dt|dd|time|blockquote)$/', $satu, $cocok ) ) {
			return (string) preg_replace( '#^(\s*)<(?:div|p)\b(.*)</(?:div|p)>(\s*)$#s', "\$1<{$cocok[1]}\$2</{$cocok[1]}>\$3", $html );
		}
	}
	return $html;
}

/**
 * Wraps the text of each item of a numbered grid in a span, as the style sheet expects:
 * without it, bold text or a link in an item would become a grid cell of its own.
 *
 * @param string $html Rendered list.
 * @param array  $blok Parsed block.
 */
function mude_bungkus_butir( string $html, array $blok ): string {
	if ( ! preg_match( '/(^|\s)(butir|sifat)(\s|$)/', (string) ( $blok['attrs']['className'] ?? '' ) ) ) {
		return $html;
	}
	return (string) preg_replace( '#(<li\b[^>]*>)(.*?)(</li>)#s', '$1<span>$2</span>$3', $html );
}

/**
 * The year of a timeline item is large because it is bold. Retyping the line drops the bold.
 *
 * @param string $html Rendered list.
 * @param array  $blok Parsed block.
 */
function mude_tebalkan_tahun( string $html, array $blok ): string {
	if ( ! preg_match( '/(^|\s)road(\s|$)/', (string) ( $blok['attrs']['className'] ?? '' ) ) ) {
		return $html;
	}
	return (string) preg_replace( '#(<li\b[^>]*>)\s*(\d{4}(?!\d)|\[mude_masa_khidmat[^\]]*\])#', '$1<b>$2</b>', $html );
}

/**
 * Points the channel links of a page to the current channels, with their account names.
 * The content of the imported pages holds the default links. Other links stay as written.
 *
 * @param string $isi Page content.
 */
function mude_tautan_kanal( string $isi ): string {
	$ganti = array();
	foreach ( mude_kanal_url() as $layanan => $url ) {
		if ( MUDE_KANAL_AWAL[ $layanan ] !== $url ) {
			$ganti[ rtrim( MUDE_KANAL_AWAL[ $layanan ], '/' ) ] = $url;
		}
	}
	if ( ! $ganti ) {
		return $isi;
	}

	$tag   = new WP_HTML_Tag_Processor( $isi );
	$dalam = false; // Inside a channel link.
	while ( $tag->next_token() ) {
		if ( 'A' === $tag->get_token_name() ) {
			$href  = $tag->is_tag_closer() ? '' : rtrim( trim( (string) $tag->get_attribute( 'href' ) ), '/' );
			$dalam = isset( $ganti[ $href ] );
			if ( $dalam ) {
				$tag->set_attribute( 'href', $ganti[ $href ] );
			}
		} elseif ( $dalam && '#text' === $tag->get_token_name() ) {
			$teks = $tag->get_modifiable_text();
			$baru = mude_ganti_akun( $teks );
			if ( $baru !== $teks ) {
				$tag->set_modifiable_text( $baru );
			}
		}
	}
	return $tag->get_updated_html();
}

/**
 * Opens external and mail links in a new tab.
 *
 * @param string $isi Page content.
 */
function mude_tautan_isi( string $isi ): string {
	$situs = wp_parse_url( home_url(), PHP_URL_HOST );
	$tag   = new WP_HTML_Tag_Processor( $isi );
	while ( $tag->next_tag( 'A' ) ) {
		$href = trim( (string) $tag->get_attribute( 'href' ) );
		if ( preg_match( '#^(mailto:|(https?:)?//)#i', $href ) && wp_parse_url( $href, PHP_URL_HOST ) !== $situs ) {
			$rel = preg_split( '/\s+/', (string) $tag->get_attribute( 'rel' ), -1, PREG_SPLIT_NO_EMPTY );
			$tag->set_attribute( 'target', '_blank' );
			$tag->set_attribute( 'rel', implode( ' ', array_unique( array_merge( $rel, array( 'noopener' ) ) ) ) );
		}
	}
	return $tag->get_updated_html();
}

/**
 * Loads the edit views of the theme blocks and the design lock of the editor.
 */
function mude_muat_skrip_editor(): void {
	wp_enqueue_script(
		'mude-blok',
		get_theme_file_uri( 'assets/js/blok.js' ),
		array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-compose', 'wp-data', 'wp-element', 'wp-hooks', 'wp-rich-text' ),
		wp_get_theme()->get( 'Version' ),
		true
	);
}

/**
 * Tells whether the structure of a page is fixed: the pages of the site, found by their key.
 *
 * @param mixed $laman Post, or anything else.
 */
function mude_halaman_terkunci( $laman ): bool {
	return $laman instanceof WP_Post && 'page' === $laman->post_type && '' !== (string) get_post_meta( $laman->ID, 'mude_kunci', true );
}

/**
 * Locks the editor for everyone but administrators. assets/js/blok.js reads templateLock
 * and canLockBlocks to hide the design controls as well.
 *
 * @param array                   $pengaturan Editor settings.
 * @param WP_Block_Editor_Context $konteks    Editor context.
 */
function mude_kunci_editor( array $pengaturan, WP_Block_Editor_Context $konteks ): array {
	if ( current_user_can( 'manage_options' ) ) {
		return $pengaturan;
	}
	$pengaturan['canLockBlocks'] = false;
	if ( mude_halaman_terkunci( $konteks->post ) ) {
		$pengaturan['templateLock']       = 'all';
		$pengaturan['codeEditingEnabled'] = false;

		// Typography and colour controls would stay on a heading or paragraph in the sidebar and toolbar.
		$mati = array( 'customFontSize', 'defaultFontSizes', 'dropCap', 'fontStyle', 'fontWeight', 'letterSpacing', 'lineHeight', 'textAlign', 'textColumns', 'textDecoration', 'textIndent', 'textShadow', 'textTransform', 'writingMode' );

		$pengaturan['__experimentalFeatures']['typography'] = array_fill_keys( $mati, false );
		$pengaturan['__experimentalFeatures']['color']      = array_fill_keys( array( 'background', 'custom', 'customGradient', 'defaultGradients', 'defaultPalette', 'link', 'text' ), false );
	}
	return $pengaturan;
}

/**
 * Returns the blocks of a content without their texts: names, order, nesting and the
 * settings that decide structure and look.
 *
 * @param array[] $blok Parsed blocks.
 */
function mude_susunan( array $blok ): array {
	// Every attribute belongs to the structure or the design, apart from the texts of the theme blocks.
	$teks    = array_flip( array( 'teks', 'ig', 'yt', 'nl' ) );
	$susunan = array();
	foreach ( $blok as $satu ) {
		if ( null === $satu['blockName'] && '' === trim( $satu['innerHTML'] ) ) {
			continue;
		}
		$atribut = array_diff_key( $satu['attrs'], $teks );
		// A block note (Ctrl/Cmd+Alt+M) stores its number in the block. It changes nothing on the page.
		if ( is_array( $atribut['metadata'] ?? null ) ) {
			unset( $atribut['metadata']['noteId'] );
			if ( ! $atribut['metadata'] ) {
				unset( $atribut['metadata'] );
			}
		}
		ksort( $atribut );
		$susunan[] = array( $satu['blockName'], $atribut, mude_susunan( $satu['innerBlocks'] ) );
	}
	return $susunan;
}

/**
 * Tells whether the current user may not save this content: the editor lock works in the
 * browser only, so the server compares the structure too. Saves without a user come from the
 * server itself (cron, WP-CLI).
 *
 * @param int    $id  Post ID.
 * @param string $isi New content, unslashed.
 */
function mude_melanggar_kunci( int $id, string $isi ): bool {
	if ( ! is_user_logged_in() || current_user_can( 'manage_options' ) ) {
		return false;
	}
	$lama = get_post( $id );
	return mude_halaman_terkunci( $lama ) && mude_susunan( parse_blocks( $isi ) ) !== mude_susunan( parse_blocks( $lama->post_content ) );
}

const MUDE_PESAN_TERKUNCI = 'Susunan halaman ini terkunci: hanya teks yang dapat diubah. Muat ulang halaman, lalu ubah teksnya saja.';

/**
 * Refuses a save through the REST API with a message that the block editor shows.
 *
 * @param stdClass|WP_Error $data Post data about to be saved.
 * @return stdClass|WP_Error
 */
function mude_jaga_susunan( $data ) {
	if ( ! isset( $data->ID, $data->post_content ) || ! mude_melanggar_kunci( $data->ID, $data->post_content ) ) {
		return $data;
	}
	// The autosave endpoint of WordPress cannot handle an error here.
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		$data->post_content = get_post( $data->ID )->post_content;
		return $data;
	}
	return new WP_Error( 'mude_susunan_terkunci', MUDE_PESAN_TERKUNCI, array( 'status' => 403 ) );
}

/**
 * Stops every other way to save: the classic form of post.php, XML-RPC and the restore of
 * a revision with another structure. All of them go through wp_insert_post().
 *
 * @param array $data    Slashed post data about to be saved.
 * @param array $postarr Data as passed to wp_insert_post().
 */
function mude_jaga_tulis( array $data, array $postarr ): array {
	if ( ! empty( $postarr['ID'] ) && mude_melanggar_kunci( (int) $postarr['ID'], wp_unslash( $data['post_content'] ) ) ) {
		wp_die( esc_html( MUDE_PESAN_TERKUNCI ), '', array( 'response' => 403, 'back_link' => true ) );
	}
	return $data;
}

/**
 * The lock and the menu links depend on the page key. As protected meta it is not listed in the
 * custom fields box, and no user can add, change or delete it: not there, not by AJAX, not by XML-RPC.
 *
 * @param bool   $dilindungi Whether the key is protected so far.
 * @param string $kunci_meta Meta key.
 * @param string $jenis      Object type.
 */
function mude_lindungi_kunci( bool $dilindungi, string $kunci_meta, string $jenis ): bool {
	// The database compares meta keys without regard to case.
	return $dilindungi || ( 'post' === $jenis && 0 === strcasecmp( $kunci_meta, 'mude_kunci' ) );
}

<?php
/**
 * One-time import of the initial content: Alat > Impor isi awal.
 *
 * Every entry has a stable key. The key is in the option mude_impor (key => post ID) and in the
 * post meta mude_impor. The option remembers entries that were later deleted for good, so they
 * do not come back. The meta recognises an entry when the run stopped before the option was written.
 * The key 'selesai' marks a complete import: after it, nothing is created anymore.
 */

defined( 'ABSPATH' ) || exit;

// Well below the usual limits of shared hosting and its web server. One photo takes a few seconds.
const MUDE_CORE_IMPOR_BATAS_DETIK = 20;
const MUDE_CORE_IMPOR_KUNCI       = 'mude_core_impor';

add_action( 'admin_menu', 'mude_core_impor_menu' );
add_action( 'admin_post_mude_core_impor', 'mude_core_impor_proses' );
add_action( 'admin_notices', 'mude_core_impor_peringatan' );

/**
 * Adds the screen. Only administrators have manage_options.
 */
function mude_core_impor_menu(): void {
	add_management_page( 'Impor isi awal', 'Impor isi awal', 'manage_options', 'mude_impor', 'mude_core_impor_halaman' );
}

/**
 * Returns the seed data of data/awal.json, or null when it cannot be read.
 */
function mude_core_impor_data(): ?array {
	static $data = null;
	if ( null === $data ) {
		$berkas = MUDE_CORE_DIR . '/data/awal.json';
		$isi    = is_readable( $berkas ) ? json_decode( (string) file_get_contents( $berkas ), true ) : null;
		$data   = isset( $isi['masa_khidmat'], $isi['pengurus'], $isi['majelis'], $isi['foto'] ) ? $isi : null;
	}
	return $data;
}

/**
 * Returns the pages that the theme offers, grouped by page key and language.
 *
 * @return array<string,array<string,array>> Empty when the theme offers none or the list is incomplete.
 */
function mude_core_impor_daftar_halaman(): array {
	$halaman = array();
	foreach ( (array) apply_filters( 'mude_core_halaman_awal', array() ) as $satu ) {
		foreach ( array( 'kunci', 'bahasa', 'judul', 'slug', 'isi' ) as $bagian ) {
			if ( ! is_string( $satu[ $bagian ] ?? null ) || '' === $satu[ $bagian ] ) {
				return array();
			}
		}
		$halaman[ $satu['kunci'] ][ $satu['bahasa'] ] = $satu;
	}
	foreach ( $halaman as $per_bahasa ) {
		if ( array_diff_key( mude_core_bahasa(), $per_bahasa ) ) {
			return array();
		}
	}
	return isset( $halaman['beranda'] ) ? $halaman : array();
}

/**
 * Returns what earlier runs have recorded.
 *
 * @return array<string,int> Key => post ID, 0 for a step without a post.
 */
function mude_core_impor_catatan(): array {
	$catatan = get_option( 'mude_impor' );
	return is_array( $catatan ) ? $catatan : array();
}

/**
 * Records that one step is done.
 *
 * @param string $kunci Stable key.
 * @param int    $id    Post ID or 0.
 */
function mude_core_impor_catat( string $kunci, int $id ): void {
	$catatan           = mude_core_impor_catatan();
	$catatan[ $kunci ] = $id;
	update_option( 'mude_impor', $catatan, false );
}

/**
 * Returns the post of an imported entry in any status, also in the trash.
 *
 * @param string $kunci Stable key.
 * @param string $jenis Post type.
 * @return int Post ID, 0 when there is none.
 */
function mude_core_impor_cari( string $kunci, string $jenis ): int {
	$temuan = get_posts(
		array(
			'post_type'   => $jenis,
			'post_status' => array_values( get_post_stati() ),
			'meta_key'    => 'mude_impor', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_value'  => $kunci, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			'numberposts' => 1,
			'fields'      => 'ids',
			'lang'        => '', // All languages: Polylang would otherwise filter by the admin language.
		)
	);
	return $temuan ? (int) $temuan[0] : 0;
}

/**
 * Returns the post ID of a step that is done, or null when it is still to do. Changes nothing.
 *
 * @param string $kunci Stable key.
 * @param string $jenis Post type, '' for a step without a post.
 */
function mude_core_impor_terimpor( string $kunci, string $jenis ): ?int {
	$catatan = mude_core_impor_catatan();
	if ( isset( $catatan[ $kunci ] ) ) {
		return (int) $catatan[ $kunci ];
	}
	$id = '' === $jenis ? 0 : mude_core_impor_cari( $kunci, $jenis );
	return $id ? $id : null;
}

/**
 * Checks everything that must be right before the first write.
 *
 * @return string[] What the administrator has to do, as safe HTML. Empty when the import can run.
 */
function mude_core_impor_periksa(): array {
	$masalah = array();

	$data = mude_core_impor_data();
	if ( ! $data ) {
		$masalah[] = 'Data isi awal tidak ditemukan di plugin. Unggah ulang berkas ZIP plugin Mude Core.';
	} else {
		$hilang = array_filter(
			array_column( $data['foto'], 'berkas' ),
			static fn( $berkas ) => ! is_readable( MUDE_CORE_DIR . "/data/galeri/$berkas" )
		);
		if ( $hilang ) {
			$masalah[] = sprintf(
				'%d foto galeri tidak ditemukan di plugin, misalnya %s. Unggah ulang berkas ZIP plugin Mude Core.',
				count( $hilang ),
				esc_html( reset( $hilang ) )
			);
		}
	}

	if ( ! wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) ) ) {
		$masalah[] = 'Server ini tidak bisa mengolah gambar WebP, jadi foto galeri tidak bisa diimpor. Minta penyedia hosting mengaktifkan dukungan WebP (Imagick atau GD).';
	}
	$unggahan = wp_upload_dir();
	if ( ! empty( $unggahan['error'] ) ) {
		$masalah[] = 'Folder unggahan tidak bisa ditulis: ' . esc_html( $unggahan['error'] );
	}

	$masalah = array_merge( $masalah, mude_core_impor_periksa_bahasa() );

	$halaman = mude_core_impor_daftar_halaman();
	if ( ! $halaman ) {
		$masalah[] = 'Aktifkan tema Mude (Tampilan > Tema). Tema itu menyediakan isi halaman.';
	}
	foreach ( $halaman as $kunci => $per_bahasa ) {
		foreach ( $per_bahasa as $bahasa => $satu ) {
			// The rule of WordPress itself, so that no page can silently get an address such as tentang-2.
			if ( null !== mude_core_impor_terimpor( "halaman:$kunci:$bahasa", 'page' )
				|| wp_unique_post_slug( $satu['slug'], 0, 'publish', 'page', 0 ) === $satu['slug'] ) {
				continue;
			}
			$masalah[] = mude_core_impor_pesan_slug( $satu );
		}
	}
	return $masalah;
}

/**
 * Checks the settings that give the addresses /, /de/ and /en/ (ADR-005).
 *
 * The box for the front page address counts only after the import has set the front page:
 * Polylang offers it only with a static front page, so the import ticks it itself.
 *
 * @return string[] What the administrator has to do, as safe HTML. Empty when all is right.
 */
function mude_core_impor_periksa_bahasa(): array {
	if ( ! function_exists( 'PLL' ) || ! function_exists( 'pll_languages_list' ) || ! function_exists( 'pll_set_post_language' ) || ! function_exists( 'pll_save_post_translations' ) ) {
		return array( 'Pasang dan aktifkan plugin Polylang (menu Plugin).' );
	}
	$masalah = array();

	$permalink = (string) get_option( 'permalink_structure' );
	if ( '' === $permalink || str_contains( $permalink, 'index.php' ) ) {
		$masalah[] = sprintf(
			'Buka <a href="%s">Pengaturan &gt; Permalink</a>, pilih struktur "Nama tulisan" (Post name), lalu simpan.',
			esc_url( admin_url( 'options-permalink.php' ) )
		);
	}

	$daftar = sprintf( '<a href="%s">Languages &gt; Languages</a>', esc_url( admin_url( 'admin.php?page=mlang' ) ) );
	$kurang = array_diff( array_keys( mude_core_bahasa() ), pll_languages_list() );
	if ( $kurang ) {
		$masalah[] = sprintf( 'Tambahkan bahasa berikut di %s, dengan kode yang sama persis: %s.', $daftar, esc_html( implode( ', ', $kurang ) ) );
	} elseif ( 'id' !== pll_default_language() ) {
		$masalah[] = "Jadikan bahasa Indonesia (id) bahasa utama di $daftar.";
	}

	$opsi  = PLL()->options;
	$ubah  = array();
	$depan = isset( mude_core_impor_catatan()['beranda-depan'] );
	if ( 1 !== (int) $opsi['force_lang'] ) {
		$ubah[] = 'pilih "The language is set from the directory name in pretty permalinks"';
	}
	if ( ! $opsi['hide_default'] ) {
		$ubah[] = 'centang "Hide URL language information for default language"';
	}
	if ( ! $opsi['rewrite'] ) {
		$ubah[] = 'pilih "Remove /language/ in pretty permalinks"';
	}
	if ( $depan && ! $opsi['redirect_lang'] ) {
		$ubah[] = 'centang "The front page URL contains the language code instead of the page name or page id"';
	}

	$pengaturan = sprintf( '<a href="%s">Languages &gt; Settings</a>', esc_url( admin_url( 'admin.php?page=mlang_settings' ) ) );
	foreach ( $ubah as $satu ) {
		$masalah[] = sprintf( 'Di %s, bagian "URL modifications": %s, lalu simpan.', $pengaturan, esc_html( $satu ) );
	}
	if ( $opsi['browser'] ) {
		$masalah[] = sprintf( 'Di %s, matikan (Deactivate) "Detect browser language".', $pengaturan );
	}
	return $masalah;
}

/**
 * Keeps a wrong setting visible after the import: the public addresses would change without a sign.
 */
function mude_core_impor_peringatan(): void {
	$catatan = mude_core_impor_catatan();
	if ( ! current_user_can( 'manage_options' ) || ! isset( $catatan['beranda-depan'] ) ) {
		return;
	}
	// Until the import is complete, its screen lists the same problems itself.
	if ( ! isset( $catatan['selesai'] ) && 'tools_page_mude_impor' === get_current_screen()?->id ) {
		return;
	}
	$masalah = mude_core_impor_periksa_bahasa();
	if ( ! $masalah ) {
		return;
	}
	echo '<div class="notice notice-error"><p><strong>Alamat bahasa situs (/, /de/, /en/) tidak diatur dengan benar.</strong> Perbaiki:</p><ul class="ul-disc">';
	foreach ( $masalah as $satu ) {
		echo '<li>' . wp_kses_post( $satu ) . '</li>';
	}
	echo '</ul></div>';
}

/**
 * Says who holds the address of a page and how to free it.
 *
 * @param array $satu Page of the theme.
 * @return string Safe HTML.
 */
function mude_core_impor_pesan_slug( array $satu ): string {
	$pemakai = get_posts(
		array(
			'post_type'     => array( 'page', 'attachment' ),
			'post_status'   => array_values( get_post_stati() ),
			'post_name__in' => array( $satu['slug'] ),
			'post_parent'   => 0,
			'numberposts'   => -1,
			'lang'          => '',
		)
	);

	$awal = sprintf(
		'Alamat <code>%s</code> untuk halaman %s (%s)',
		esc_html( $satu['slug'] ),
		esc_html( $satu['judul'] ),
		esc_html( mude_core_bahasa()[ $satu['bahasa'] ] ?? $satu['bahasa'] )
	);
	if ( ! $pemakai ) {
		return $awal . ' tidak bisa dipakai di situs ini. Periksa plugin lain yang mengatur alamat halaman.';
	}

	$daftar = array();
	foreach ( $pemakai as $pos ) {
		$media    = 'attachment' === $pos->post_type;
		$status   = get_post_status_object( $pos->post_status );
		$daftar[] = sprintf(
			'%s <a href="%s">%s</a> (ID %d%s). %s',
			$media ? 'berkas media' : 'halaman',
			esc_url( (string) get_edit_post_link( $pos->ID, 'raw' ) ),
			esc_html( '' !== $pos->post_title ? $pos->post_title : '(tanpa judul)' ),
			$pos->ID,
			$media || ! $status ? '' : ', status: ' . esc_html( $status->label ),
			$media
				? 'Ubah slugnya: buka berkas itu, centang Slug di Opsi Layar, ganti, lalu simpan.'
				: sprintf( 'Ubah slugnya di Halaman > Semua Halaman > Edit Cepat, misalnya menjadi <code>%s-lama</code>.', esc_html( $satu['slug'] ) )
		);
	}
	return $awal . ' sudah dipakai oleh ' . implode( ' Juga oleh ', $daftar );
}

/**
 * Returns every step of the import, in the order of execution.
 *
 * Fast steps come first and photos last, so that a run that stops early leaves a usable site.
 *
 * @return array<string,array{grup:string,label:string,jenis:string,buat:callable}> Key => step. 'buat' returns a post ID, 0, or WP_Error. Pages also hold 'slug'.
 */
function mude_core_impor_langkah(): array {
	$data    = mude_core_impor_data();
	$halaman = mude_core_impor_daftar_halaman();
	$langkah = array();

	foreach ( $halaman as $kunci => $per_bahasa ) {
		foreach ( $per_bahasa as $bahasa => $satu ) {
			$langkah[ "halaman:$kunci:$bahasa" ] = array(
				'grup'  => 'Halaman',
				'label' => sprintf( '%s (%s), alamat %s', $satu['judul'], mude_core_bahasa()[ $bahasa ] ?? $bahasa, $satu['slug'] ),
				'jenis' => 'page',
				'slug'  => $satu['slug'],
				'buat'  => static fn() => mude_core_impor_buat_halaman( $satu ),
			);
		}
	}
	foreach ( $halaman as $kunci => $per_bahasa ) {
		$langkah[ "terjemahan:$kunci" ] = array(
			'grup'  => 'Tautan terjemahan',
			'label' => $per_bahasa['id']['judul'],
			'jenis' => '',
			'buat'  => static fn() => mude_core_impor_tautkan( $kunci, array_keys( $per_bahasa ) ),
		);
	}
	$langkah['beranda-depan'] = array(
		'grup'  => 'Pengaturan',
		'label' => 'Halaman depan statis: Beranda (/, /de/, /en/)',
		'jenis' => '',
		'buat'  => 'mude_core_impor_halaman_depan',
	);
	$langkah['masa-khidmat']  = array(
		'grup'  => 'Pengaturan',
		'label' => 'Masa khidmat ' . $data['masa_khidmat'] . ' (hanya jika belum diisi)',
		'jenis' => '',
		'buat'  => static fn() => mude_core_impor_masa( $data['masa_khidmat'] ),
	);

	foreach ( $data['pengurus'] as $i => $orang ) {
		$kunci             = 'pengurus:' . $orang['nama'];
		$langkah[ $kunci ] = array(
			'grup'  => 'Pengurus',
			'label' => $orang['nama'],
			'jenis' => 'mude_pengurus',
			'buat'  => static fn() => mude_core_impor_sisipkan(
				$kunci,
				'mude_pengurus',
				array(
					'post_title' => $orang['nama'],
					'menu_order' => $i + 1,
				),
				array( 'mude_jabatan' => $orang['jabatan'] )
			),
		);
	}
	foreach ( $data['majelis'] as $i => $majelis ) {
		$kunci             = 'majelis:' . $majelis['nama']['id'];
		$langkah[ $kunci ] = array(
			'grup'  => 'Majelis',
			'label' => $majelis['nama']['id'],
			'jenis' => 'mude_majelis',
			'buat'  => static fn() => mude_core_impor_sisipkan(
				$kunci,
				'mude_majelis',
				array( 'menu_order' => $i + 1 ),
				array(
					'mude_nama'    => $majelis['nama'],
					'mude_ketua'   => $majelis['ketua'],
					'mude_anggota' => $majelis['anggota'],
				)
			),
		);
	}
	// In ascending file name order: among equal dates the site shows the newest entry first.
	foreach ( $data['foto'] as $foto ) {
		$langkah[ 'foto:' . $foto['berkas'] ] = array(
			'grup'  => 'Foto galeri',
			'label' => $foto['berkas'] . ': ' . $foto['keterangan']['id'],
			'jenis' => 'mude_foto',
			'buat'  => static fn() => mude_core_impor_buat_foto( $foto ),
		);
	}
	return $langkah;
}

/**
 * Creates one published entry that carries its key.
 *
 * @param string $kunci Stable key.
 * @param string $jenis Post type.
 * @param array  $kolom Post fields, unslashed.
 * @param array  $meta  Meta values, unslashed.
 * @return int|WP_Error
 */
function mude_core_impor_sisipkan( string $kunci, string $jenis, array $kolom, array $meta ) {
	return wp_insert_post(
		wp_slash(
			$kolom + array(
				'post_type'   => $jenis,
				'post_status' => 'publish',
				'meta_input'  => array( 'mude_impor' => $kunci ) + $meta,
			)
		),
		true
	);
}

/**
 * Creates one page in its language.
 *
 * @param array $satu Page of the theme.
 * @return int|WP_Error
 */
function mude_core_impor_buat_halaman( array $satu ) {
	$id = mude_core_impor_sisipkan(
		"halaman:{$satu['kunci']}:{$satu['bahasa']}",
		'page',
		array(
			'post_title'     => $satu['judul'],
			'post_name'      => $satu['slug'],
			'post_content'   => $satu['isi'],
			'comment_status' => 'closed',
			'ping_status'    => 'closed',
		),
		array( 'mude_kunci' => $satu['kunci'] )
	);
	if ( ! is_wp_error( $id ) ) {
		pll_set_post_language( $id, $satu['bahasa'] );
	}
	return $id;
}

/**
 * Links the pages of one key as translations of each other.
 *
 * @param string   $kunci  Page key.
 * @param string[] $bahasa Language codes.
 */
function mude_core_impor_tautkan( string $kunci, array $bahasa ): int {
	$terjemahan = array();
	foreach ( $bahasa as $kode ) {
		$id = (int) mude_core_impor_terimpor( "halaman:$kunci:$kode", 'page' );
		if ( $id && 'page' === get_post_type( $id ) ) {
			// Again, in case an earlier run stopped between creating the page and this call.
			pll_set_post_language( $id, $kode );
			$terjemahan[ $kode ] = $id;
		}
	}
	if ( count( $terjemahan ) > 1 ) {
		pll_save_post_translations( $terjemahan );
	}
	return 0;
}

/**
 * Makes the Indonesian Beranda the front page. Polylang serves its translations at /de/ and /en/.
 */
function mude_core_impor_halaman_depan(): int {
	$id = (int) mude_core_impor_terimpor( 'halaman:beranda:id', 'page' );
	if ( $id && 'publish' === get_post_status( $id ) ) {
		// Without this setting, /de/ redirects to /de/startseite/.
		PLL()->options['redirect_lang'] = true;
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $id );
		PLL()->model->clean_languages_cache();
	}
	return 0;
}

/**
 * Sets the term of office, unless somebody has set one. Legal data stays empty.
 *
 * @param string $masa Term such as 2025–2027.
 */
function mude_core_impor_masa( string $masa ): int {
	if ( '' === mude_core_masa_khidmat() ) {
		$tersimpan = get_option( 'mude_pengaturan' );
		update_option( 'mude_pengaturan', array( 'masa_khidmat' => $masa ) + ( is_array( $tersimpan ) ? $tersimpan : array() ) );
	}
	return 0;
}

/**
 * Creates one gallery photo: the media file, then the entry.
 *
 * @param array $foto Seed data of the photo.
 * @return int|WP_Error
 */
function mude_core_impor_buat_foto( array $foto ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';

	$kunci  = 'lampiran:' . $foto['berkas'];
	$gambar = mude_core_impor_cari( $kunci, 'attachment' );
	if ( $gambar ) {
		// The earlier run stopped here, perhaps before all sizes were made.
		wp_update_image_subsizes( $gambar );
	} else {
		// WordPress moves the file it gets, so it gets a copy.
		$salinan = wp_tempnam( $foto['berkas'] );
		if ( ! copy( MUDE_CORE_DIR . '/data/galeri/' . $foto['berkas'], $salinan ) ) {
			wp_delete_file( $salinan );
			return new WP_Error( 'mude_impor_salin', 'Berkas foto tidak bisa disalin ke folder sementara.' );
		}
		$gambar = media_handle_sideload(
			array(
				'name'     => $foto['berkas'],
				'tmp_name' => $salinan,
			),
			0,
			null,
			wp_slash(
				array(
					'post_title' => $foto['keterangan']['id'],
					'meta_input' => array( 'mude_impor' => $kunci ),
				)
			)
		);
		if ( is_wp_error( $gambar ) ) {
			wp_delete_file( $salinan );
			return $gambar;
		}
	}
	return mude_core_impor_sisipkan(
		'foto:' . $foto['berkas'],
		'mude_foto',
		array(),
		array(
			'mude_tanggal'    => $foto['tanggal'],
			'mude_keterangan' => $foto['keterangan'],
			'_thumbnail_id'   => $gambar,
		)
	);
}

/**
 * Runs as many steps as fit into the time budget.
 *
 * It stops at the first failure: a photo that came later would get a wrong place in the gallery.
 *
 * @return array{dibuat:array<string,string[]>,galat:string[],sisa:int,terblokir:bool}
 */
function mude_core_impor_jalankan(): array {
	$hasil = array(
		'dibuat'    => array(),
		'galat'     => array(),
		'sisa'      => 0,
		'terblokir' => false,
	);
	if ( isset( mude_core_impor_catatan()['selesai'] ) ) {
		return $hasil;
	}
	if ( mude_core_impor_periksa() ) {
		$hasil['terblokir'] = true;
		return $hasil;
	}

	ignore_user_abort( true );
	$batas_php  = (int) ini_get( 'max_execution_time' );
	$perpanjang = $batas_php > 0 && function_exists( 'set_time_limit' );
	// Without set_time_limit() the whole run must fit into the limit of PHP.
	$batas      = (float) apply_filters(
		'mude_core_impor_batas_detik',
		$batas_php > 0 && ! $perpanjang ? min( MUDE_CORE_IMPOR_BATAS_DETIK, $batas_php / 2 ) : MUDE_CORE_IMPOR_BATAS_DETIK
	);
	$mulai      = microtime( true );
	$langkah    = mude_core_impor_langkah();
	$selesai    = 0;
	$baru       = 0;

	foreach ( $langkah as $kunci => $satu ) {
		$id = mude_core_impor_terimpor( $kunci, $satu['jenis'] );
		if ( null !== $id ) {
			mude_core_impor_catat( $kunci, $id );
			++$selesai;
			continue;
		}
		// At least one step per run, so that every run makes progress.
		if ( $baru && microtime( true ) - $mulai >= $batas ) {
			break;
		}
		if ( $perpanjang ) {
			// Fresh time for each step.
			set_time_limit( $batas_php );
		}
		$id = $satu['buat']();
		if ( is_wp_error( $id ) ) {
			$hasil['galat'][] = sprintf( '%s: %s. Langkah ini gagal: %s', $satu['grup'], $satu['label'], $id->get_error_message() );
			break;
		}
		mude_core_impor_catat( $kunci, $id );
		++$selesai;
		++$baru;
		$hasil['dibuat'][ $satu['grup'] ][] = $satu['label'];
		if ( $id && 'publish' !== get_post_status( $id ) ) {
			$hasil['galat'][] = sprintf( '%s: %s tersimpan sebagai konsep, belum terbit. Periksa dan terbitkan.', $satu['grup'], $satu['label'] );
		}
		if ( isset( $satu['slug'] ) && get_post_field( 'post_name', $id ) !== $satu['slug'] ) {
			$hasil['galat'][] = sprintf( 'Halaman %s mendapat alamat lain, yaitu %s. Periksa halaman itu.', $satu['label'], get_post_field( 'post_name', $id ) );
		}
	}

	$hasil['sisa'] = count( $langkah ) - $selesai;
	if ( ! $hasil['sisa'] ) {
		mude_core_impor_catat( 'selesai', 0 );
	}
	return $hasil;
}

/**
 * Handles the button.
 */
function mude_core_impor_proses(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Hanya administrator yang boleh mengimpor isi awal.', '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'mude_core_impor' );

	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
	// Two runs at the same time would create everything twice. The lock expires if PHP is killed.
	if ( ! WP_Upgrader::create_lock( MUDE_CORE_IMPOR_KUNCI, 2 * MINUTE_IN_SECONDS ) ) {
		wp_die( 'Impor sedang berjalan. Tunggu dua menit, lalu coba lagi.', '', array( 'response' => 409, 'back_link' => true ) );
	}
	// Also runs after a fatal error, such as the time limit.
	register_shutdown_function( array( 'WP_Upgrader', 'release_lock' ), MUDE_CORE_IMPOR_KUNCI );

	set_transient( 'mude_core_impor_hasil_' . get_current_user_id(), mude_core_impor_jalankan(), 10 * MINUTE_IN_SECONDS );

	wp_safe_redirect( admin_url( 'tools.php?page=mude_impor' ) );
	exit;
}

/**
 * Prints the screen: the result of the last run, what blocks the import, and the button.
 */
function mude_core_impor_halaman(): void {
	$nama_hasil = 'mude_core_impor_hasil_' . get_current_user_id();
	$hasil      = get_transient( $nama_hasil );
	delete_transient( $nama_hasil );

	$catatan = mude_core_impor_catatan();
	$selesai = isset( $catatan['selesai'] );
	$masalah = $selesai ? array() : mude_core_impor_periksa();
	?>
	<div class="wrap">
		<h1>Impor isi awal</h1>
		<p>Tombol ini memasukkan isi awal situs: halaman dalam tiga bahasa, halaman depan, pengurus, majelis, masa khidmat dan foto galeri. Isi yang sudah pernah diimpor tidak diubah dan tidak dibuat ulang, juga jika sudah Anda ubah atau hapus. Data hukum tidak diisi.</p>
		<p>Impor juga mengaktifkan pengaturan Polylang "The front page URL contains the language code instead of the page name or page id", supaya halaman depan beralamat /de/ dan /en/.</p>
		<?php
		if ( is_array( $hasil ) ) {
			mude_core_impor_tampilkan_hasil( $hasil );
		}
		if ( $selesai ) {
			echo '<div class="notice notice-info inline"><p>Isi awal sudah diimpor seluruhnya. Perubahan selanjutnya dilakukan lewat menu Halaman, Pengurus, Majelis dan Galeri.</p></div>';
		} elseif ( $masalah ) {
			echo '<div class="notice notice-error inline"><p><strong>Impor belum bisa dijalankan. Tidak ada yang diubah.</strong> Lakukan dulu:</p><ul class="ul-disc">';
			foreach ( $masalah as $satu ) {
				echo '<li>' . wp_kses_post( $satu ) . '</li>';
			}
			echo '</ul></div>';
		} elseif ( $catatan ) {
			$langkah = mude_core_impor_langkah();
			printf(
				'<div class="notice notice-warning inline"><p><strong>Impor belum selesai:</strong> %d dari %d langkah. Tekan tombol di bawah untuk melanjutkan.</p></div>',
				count( array_intersect_key( $catatan, $langkah ) ),
				count( $langkah )
			);
		}
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="mude_core_impor">
			<?php
			wp_nonce_field( 'mude_core_impor' );
			submit_button( 'Impor isi awal', 'primary', 'submit', true, $masalah ? array( 'disabled' => 'disabled' ) : null );
			?>
		</form>
		<p class="description">Foto perlu waktu. Jika impor belum selesai atau halaman berhenti dengan galat, buka lagi layar ini dan tekan tombol itu sekali lagi.</p>
	</div>
	<?php
}

/**
 * Prints the result list of one run.
 *
 * @param array $hasil As returned by mude_core_impor_jalankan().
 */
function mude_core_impor_tampilkan_hasil( array $hasil ): void {
	echo '<h2>Hasil</h2>';
	foreach ( $hasil['galat'] as $galat ) {
		echo '<div class="notice notice-error inline"><p>' . esc_html( $galat ) . '</p></div>';
	}
	if ( $hasil['terblokir'] ) {
		echo '<p>Tidak ada yang diubah.</p>';
		return;
	}
	if ( ! $hasil['dibuat'] ) {
		if ( ! $hasil['galat'] ) {
			echo '<p>Tidak ada perubahan: semua isi sudah pernah diimpor.</p>';
		}
		return;
	}
	if ( $hasil['sisa'] ) {
		printf( '<p>Sebagian sudah diimpor. Masih ada %d langkah.</p>', (int) $hasil['sisa'] );
	} else {
		echo '<p>Impor selesai.</p>';
	}
	foreach ( $hasil['dibuat'] as $grup => $daftar ) {
		printf( '<h3>%s: %d</h3><ul class="ul-disc">', esc_html( $grup ), count( $daftar ) );
		foreach ( $daftar as $label ) {
			echo '<li>' . esc_html( $label ) . '</li>';
		}
		echo '</ul>';
	}
}

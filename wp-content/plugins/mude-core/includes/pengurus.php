<?php
/**
 * Board members.
 *
 * Title = name, thumbnail = photo, menu_order = order,
 * meta mude_jabatan = list of array{kelompok:string,jabatan:Teks}.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', 'mude_core_daftar_pengurus' );
add_action( 'after_setup_theme', 'mude_core_pengurus_dukung_foto', 11 );
add_filter( 'wp_insert_post_data', 'mude_core_pengurus_periksa_data', 10, 2 );
add_action( 'save_post_mude_pengurus', 'mude_core_pengurus_simpan' );

add_action( 'add_meta_boxes_mude_pengurus', 'mude_core_pengurus_kotak' );
add_action( 'admin_enqueue_scripts', 'mude_core_pengurus_aset' );
add_action( 'admin_notices', 'mude_core_pengurus_pemberitahuan' );
add_filter( 'enter_title_here', 'mude_core_pengurus_petunjuk_nama', 10, 2 );
add_filter( 'post_updated_messages', 'mude_core_pengurus_pesan' );
add_filter( 'redirect_post_location', 'mude_core_pengurus_pesan_draf', 10, 2 );

add_action( 'pre_get_posts', 'mude_core_pengurus_urutkan_daftar' );
add_filter( 'manage_mude_pengurus_posts_columns', 'mude_core_pengurus_kolom' );
add_action( 'manage_mude_pengurus_posts_custom_column', 'mude_core_pengurus_isi_kolom', 10, 2 );
add_filter( 'manage_edit-mude_pengurus_sortable_columns', '__return_empty_array' );
add_filter( 'bulk_actions-edit-mude_pengurus', 'mude_core_pengurus_aksi_massal' );
add_filter( 'quick_edit_enabled_for_post_type', 'mude_core_pengurus_tanpa_edit_cepat', 10, 2 );
add_filter( 'disable_months_dropdown', 'mude_core_pengurus_tanpa_saringan_bulan', 10, 2 );
add_filter( 'removable_query_args', 'mude_core_pengurus_argumen_sementara' );
add_action( 'admin_post_mude_core_geser_pengurus', 'mude_core_pengurus_geser' );

/**
 * Registers the content type and its metadata.
 */
function mude_core_daftar_pengurus(): void {
	register_post_type(
		'mude_pengurus',
		array(
			'labels'              => array(
				'name'                  => 'Pengurus',
				'singular_name'         => 'Pengurus',
				'menu_name'             => 'Pengurus',
				'all_items'             => 'Semua pengurus',
				'add_new'               => 'Tambah pengurus',
				'add_new_item'          => 'Tambah pengurus',
				'new_item'              => 'Pengurus baru',
				'edit_item'             => 'Ubah pengurus',
				'search_items'          => 'Cari pengurus',
				'not_found'             => 'Belum ada pengurus.',
				'not_found_in_trash'    => 'Tidak ada pengurus di tempat sampah.',
				'featured_image'        => 'Foto (boleh kosong)',
				'set_featured_image'    => 'Pilih foto',
				'remove_featured_image' => 'Hapus foto',
				'use_featured_image'    => 'Pakai sebagai foto',
				'filter_items_list'     => 'Saring daftar pengurus',
				'items_list'            => 'Daftar pengurus',
				'items_list_navigation' => 'Navigasi daftar pengurus',
			),
			'public'              => false,
			'show_ui'             => true,
			'show_in_rest'        => false,
			'exclude_from_search' => true,
			'rewrite'             => false,
			'query_var'           => false,
			'capability_type'     => 'page',
			'map_meta_cap'        => true,
			'supports'            => array( 'title', 'thumbnail' ),
			'menu_icon'           => 'dashicons-groups',
			'menu_position'       => 21,
			'delete_with_user'    => false,
		)
	);

	register_post_meta(
		'mude_pengurus',
		'mude_jabatan',
		array(
			'type'              => 'array',
			'single'            => true,
			'sanitize_callback' => 'mude_core_pengurus_bersihkan_jabatan',
		)
	);
}

/**
 * Shows the photo box with every theme. WordPress merges this with the types of other callers.
 */
function mude_core_pengurus_dukung_foto(): void {
	add_theme_support( 'post-thumbnails', array( 'mude_pengurus' ) );
}

/**
 * Returns the board groups in display order.
 *
 * @return array<string,string> Key => admin label.
 */
function mude_core_pengurus_kelompok(): array {
	return array(
		'vorsitzender' => 'Vorsitzender',
		'harian'       => 'Pimpinan harian',
		'penasehat'    => 'Penasehat',
	);
}

/**
 * Returns the common roles that the form suggests.
 *
 * @return array<int,array{kelompok:string,id:string,de:string,en:string}>
 */
function mude_core_pengurus_saran_jabatan(): array {
	$saran = array(
		array( 'vorsitzender', 'Vorsitzender', 'Vorsitzender', 'Chair of the board' ),
		array( 'harian', 'Ketua', 'Vorsitz', 'Chair' ),
		array( 'harian', 'Wakil ketua I', 'Stellvertretender Vorsitz I', 'Deputy chair I' ),
		array( 'harian', 'Wakil ketua II', 'Stellvertretender Vorsitz II', 'Deputy chair II' ),
		array( 'harian', 'Sekretaris', 'Schriftführung', 'Secretary' ),
		array( 'harian', 'Sekretaris I', 'Schriftführung I', 'Secretary I' ),
		array( 'harian', 'Bendahara', 'Kassenführung', 'Treasurer' ),
		array( 'penasehat', 'Penasehat', 'Beirat', 'Advisory board' ),
	);
	return array_map(
		static fn( array $baris ): array => array_combine( array( 'kelompok', 'id', 'de', 'en' ), $baris ),
		$saran
	);
}

/**
 * Turns input into a clean list of positions. Rows without any input are dropped,
 * half-filled rows are kept so that a draft loses nothing.
 *
 * @param mixed $masukan Unslashed input.
 * @return array<int,array{kelompok:string,jabatan:array{id:string,de:string,en:string}}>
 */
function mude_core_pengurus_bersihkan_jabatan( $masukan ): array {
	$daftar = array();
	foreach ( is_array( $masukan ) ? $masukan : array() as $baris ) {
		if ( ! is_array( $baris ) ) {
			continue;
		}
		$kelompok = $baris['kelompok'] ?? '';
		$kelompok = is_string( $kelompok ) && isset( mude_core_pengurus_kelompok()[ $kelompok ] ) ? $kelompok : '';
		$jabatan  = mude_core_bersihkan_teks( $baris['jabatan'] ?? null );

		if ( '' !== $kelompok || '' !== implode( '', $jabatan ) ) {
			$daftar[] = array(
				'kelompok' => $kelompok,
				'jabatan'  => $jabatan,
			);
		}
	}
	return $daftar;
}

/**
 * Returns the stored positions of a member, complete or not.
 *
 * @param int $id Post ID.
 */
function mude_core_pengurus_jabatan_tersimpan( int $id ): array {
	return mude_core_pengurus_bersihkan_jabatan( get_post_meta( $id, 'mude_jabatan', true ) );
}

/**
 * Lists what is missing before a member can be published.
 *
 * @param string $nama   Name.
 * @param array  $daftar Clean list of positions.
 * @return string[] Indonesian sentences, empty when the member is complete.
 */
function mude_core_pengurus_kekurangan( string $nama, array $daftar ): array {
	$kekurangan = array();
	if ( '' === trim( $nama ) ) {
		$kekurangan[] = 'Nama belum diisi.';
	}
	if ( ! $daftar ) {
		$kekurangan[] = 'Belum ada jabatan. Isi paling sedikit satu jabatan.';
	}
	foreach ( $daftar as $i => $baris ) {
		if ( '' === $baris['kelompok'] ) {
			$kekurangan[] = sprintf( 'Jabatan %d: kelompok belum dipilih.', $i + 1 );
		}
		$kosong = array();
		foreach ( mude_core_bahasa() as $kode => $bahasa ) {
			if ( '' === $baris['jabatan'][ $kode ] ) {
				$kosong[] = $bahasa;
			}
		}
		if ( $kosong ) {
			$kekurangan[] = sprintf( 'Jabatan %d: nama jabatan belum diisi untuk bahasa %s.', $i + 1, implode( ', ', $kosong ) );
		}
	}
	return $kekurangan;
}

/*
 * Saving.
 */

/**
 * Returns the positions sent with the edit form, or null when this request is not a valid form for the post.
 *
 * @param int $id Post ID.
 */
function mude_core_pengurus_dari_formulir( int $id ): ?array {
	if ( ! $id || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
		return null;
	}
	$nonce = $_POST['mude_core_pengurus_nonce'] ?? '';
	if ( ! is_string( $nonce ) || ! wp_verify_nonce( sanitize_key( $nonce ), 'mude_core_pengurus_' . $id ) || ! current_user_can( 'edit_post', $id ) ) {
		return null;
	}
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The function sanitizes every field.
	return mude_core_pengurus_bersihkan_jabatan( wp_unslash( $_POST['mude_jabatan'] ?? array() ) );
}

/**
 * Cleans the name and the order, and keeps an incomplete member a draft on every way of saving.
 *
 * @param array $data    Slashed post fields.
 * @param array $postarr Slashed arguments of wp_insert_post().
 */
function mude_core_pengurus_periksa_data( array $data, array $postarr ): array {
	if ( 'mude_pengurus' !== $data['post_type'] ) {
		return $data;
	}

	$id                 = (int) ( $postarr['ID'] ?? 0 );
	$nama               = sanitize_text_field( wp_unslash( $data['post_title'] ) );
	$data['post_title'] = wp_slash( $nama );

	$daftar = mude_core_pengurus_dari_formulir( $id );
	if ( null !== $daftar ) {
		$urutan             = $_POST['menu_order'] ?? '';
		$urutan             = is_string( $urutan ) ? trim( $urutan ) : '';
		$data['menu_order'] = is_numeric( $urutan ) ? min( 9999, max( 0, (int) $urutan ) ) : mude_core_pengurus_urutan_berikut( $id );
	} elseif ( isset( $postarr['meta_input']['mude_jabatan'] ) ) {
		$daftar = mude_core_pengurus_bersihkan_jabatan( wp_unslash( $postarr['meta_input']['mude_jabatan'] ) );
	} else {
		$daftar = $id ? mude_core_pengurus_jabatan_tersimpan( $id ) : array();
	}

	if ( in_array( $data['post_status'], array( 'publish', 'future', 'private' ), true ) && mude_core_pengurus_kekurangan( $nama, $daftar ) ) {
		$data['post_status'] = 'draft';
	}
	return $data;
}

/**
 * Stores the positions from the edit form.
 *
 * @param int $id Post ID.
 */
function mude_core_pengurus_simpan( int $id ): void {
	$daftar = mude_core_pengurus_dari_formulir( $id );
	if ( null !== $daftar ) {
		update_post_meta( $id, 'mude_jabatan', wp_slash( $daftar ) );
	}
}

/*
 * Order.
 */

/**
 * Query arguments of the one display order. The ID decides between equal numbers.
 */
function mude_core_pengurus_susunan(): array {
	return array(
		'menu_order' => 'ASC',
		'ID'         => 'ASC',
	);
}

/**
 * Returns all members that are not in the trash, in display order.
 *
 * @param string|string[] $status Post status.
 * @return WP_Post[]
 */
function mude_core_pengurus_semua( $status = array( 'publish', 'future', 'draft', 'pending', 'private' ) ): array {
	return get_posts(
		array(
			'post_type'   => 'mude_pengurus',
			'post_status' => $status,
			'numberposts' => -1,
			'orderby'     => mude_core_pengurus_susunan(),
		)
	);
}

/**
 * Returns the number that puts a member at the end.
 *
 * @param int $kecuali Post ID to leave out.
 */
function mude_core_pengurus_urutan_berikut( int $kecuali = 0 ): int {
	$terakhir = 0;
	foreach ( mude_core_pengurus_semua() as $orang ) {
		if ( $orang->ID !== $kecuali ) {
			$terakhir = max( $terakhir, $orang->menu_order );
		}
	}
	return $terakhir + 1;
}

/**
 * Tells whether the user may renumber the members.
 */
function mude_core_pengurus_boleh_geser(): bool {
	$hak = get_post_type_object( 'mude_pengurus' )->cap;
	return current_user_can( $hak->edit_others_posts ) && current_user_can( $hak->edit_published_posts );
}

/**
 * Moves one member one place up or down and numbers everybody 1, 2, 3 and so on.
 */
function mude_core_pengurus_geser(): void {
	$id   = absint( $_GET['pengurus'] ?? 0 );
	$arah = 'naik' === ( $_GET['arah'] ?? '' ) ? 'naik' : 'turun';

	check_admin_referer( 'mude_core_geser_pengurus_' . $id );
	if ( ! mude_core_pengurus_boleh_geser() ) {
		wp_die( 'Anda tidak berhak mengubah urutan pengurus.', '', array( 'response' => 403 ) );
	}

	$semua  = mude_core_pengurus_semua();
	$posisi = array_search( $id, wp_list_pluck( $semua, 'ID' ), true );
	if ( false === $posisi ) {
		wp_die( 'Pengurus ini tidak ditemukan.', '', array( 'response' => 404 ) );
	}

	$tujuan = 'naik' === $arah ? $posisi - 1 : $posisi + 1;
	if ( isset( $semua[ $tujuan ] ) ) {
		$tetangga         = $semua[ $tujuan ];
		$semua[ $tujuan ] = $semua[ $posisi ];
		$semua[ $posisi ] = $tetangga;
	}
	foreach ( $semua as $i => $orang ) {
		if ( $orang->menu_order !== $i + 1 ) {
			wp_update_post(
				array(
					'ID'         => $orang->ID,
					'menu_order' => $i + 1,
				)
			);
		}
	}

	$kembali = array(
		'post_type'  => 'mude_pengurus',
		'mude_geser' => $id,
		'mude_arah'  => $arah,
	);
	$halaman = absint( $_GET['paged'] ?? 0 );
	if ( $halaman > 1 ) {
		$kembali['paged'] = $halaman;
	}
	wp_safe_redirect( add_query_arg( $kembali, admin_url( 'edit.php' ) ) );
	exit;
}

/*
 * Edit screen.
 */

/**
 * Registers the boxes of the edit screen.
 */
function mude_core_pengurus_kotak(): void {
	add_meta_box( 'mude-jabatan', 'Jabatan', 'mude_core_pengurus_kotak_jabatan', 'mude_pengurus', 'normal', 'high' );
	add_meta_box( 'mude-urutan', 'Urutan tampil', 'mude_core_pengurus_kotak_urutan', 'mude_pengurus', 'side', 'core' );
	remove_meta_box( 'slugdiv', 'mude_pengurus', 'normal' );
}

/**
 * Prints the list of positions.
 *
 * @param WP_Post $post Member.
 */
function mude_core_pengurus_kotak_jabatan( WP_Post $post ): void {
	$kosong = array(
		'kelompok' => '',
		'jabatan'  => mude_core_bersihkan_teks( null ),
	);
	$daftar = mude_core_pengurus_jabatan_tersimpan( $post->ID );
	$saran  = mude_core_pengurus_saran_jabatan();

	wp_nonce_field( 'mude_core_pengurus_' . $post->ID, 'mude_core_pengurus_nonce', false );
	?>
	<p>Satu orang boleh punya beberapa jabatan. Tulis nama jabatan dalam tiga bahasa. Untuk jabatan yang umum, pilih saran di kolom Indonesia: bahasa Jerman dan Inggris terisi sendiri dan tetap bisa diubah.</p>
	<p>Untuk kelompok Penasehat, situs hanya menampilkan nama.</p>
	<datalist id="mude-saran-jabatan">
		<?php foreach ( $saran as $baris ) : ?>
			<option value="<?php echo esc_attr( $baris['id'] ); ?>"></option>
		<?php endforeach; ?>
	</datalist>
	<div id="mude-daftar-jabatan" data-saran="<?php echo esc_attr( wp_json_encode( $saran ) ); ?>">
		<?php
		foreach ( $daftar ? $daftar : array( $kosong ) as $i => $baris ) {
			mude_core_pengurus_baris_jabatan( (string) $i, $baris );
		}
		?>
	</div>
	<template id="mude-templat-jabatan"><?php mude_core_pengurus_baris_jabatan( '__NOMOR__', $kosong ); ?></template>
	<p><button type="button" class="button" id="mude-tambah-jabatan">Tambah jabatan</button></p>
	<p id="mude-status-jabatan" role="status"></p>
	<?php
}

/**
 * Prints the fields of one position.
 *
 * @param string $i     Index in the form.
 * @param array  $baris Position.
 */
function mude_core_pengurus_baris_jabatan( string $i, array $baris ): void {
	$id = "mude_jabatan-$i-kelompok";
	?>
	<fieldset class="mude-jabatan">
		<legend>Jabatan <span class="mude-nomor"><?php echo esc_html( is_numeric( $i ) ? (string) ( (int) $i + 1 ) : '' ); ?></span></legend>
		<p>
			<label for="<?php echo esc_attr( $id ); ?>">Kelompok</label><br>
			<select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( "mude_jabatan[$i][kelompok]" ); ?>">
				<option value="">Pilih kelompok</option>
				<?php foreach ( mude_core_pengurus_kelompok() as $kunci => $label ) : ?>
					<option value="<?php echo esc_attr( $kunci ); ?>" <?php selected( $baris['kelompok'], $kunci ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<?php mude_core_input_teks( "mude_jabatan[$i][jabatan]", 'Nama jabatan', $baris['jabatan'] ); ?>
		<p><button type="button" class="button-link button-link-delete mude-hapus-jabatan">Hapus jabatan <span class="mude-nomor"><?php echo esc_html( is_numeric( $i ) ? (string) ( (int) $i + 1 ) : '' ); ?></span></button></p>
	</fieldset>
	<?php
}

/**
 * Prints the order field. WordPress itself stores menu_order.
 *
 * @param WP_Post $post Member.
 */
function mude_core_pengurus_kotak_urutan( WP_Post $post ): void {
	$urutan = 'auto-draft' === $post->post_status ? mude_core_pengurus_urutan_berikut( $post->ID ) : $post->menu_order;
	?>
	<p>
		<label for="mude-urutan-angka">Nomor urut di situs</label><br>
		<input type="number" class="small-text" id="mude-urutan-angka" name="menu_order" min="0" max="9999" step="1" value="<?php echo esc_attr( (string) $urutan ); ?>" aria-describedby="mude-urutan-petunjuk">
	</p>
	<p class="description" id="mude-urutan-petunjuk">Nomor kecil tampil lebih dulu. Jika nomornya sama, yang lebih dulu dimasukkan tampil lebih dulu. Cara termudah: pakai tombol Naik dan Turun di daftar Semua pengurus.</p>
	<?php
}

/**
 * Loads the script and the few styles of the member screens.
 */
function mude_core_pengurus_aset(): void {
	$layar = get_current_screen();
	if ( ! $layar || 'mude_pengurus' !== $layar->post_type ) {
		return;
	}
	// Private or password-protected members make no sense: only published ones reach the site.
	wp_add_inline_style(
		'common',
		'.post-type-mude_pengurus #visibility{display:none}
		.mude-jabatan{border:1px solid #c3c4c7;margin:0 0 16px;padding:0 12px}
		.mude-jabatan legend{font-weight:600;padding:0 4px}
		.column-mude_foto{width:70px}.column-mude_urutan{width:190px}
		.column-mude_foto img{width:50px;height:50px;object-fit:cover}'
	);
	if ( 'post' === $layar->base ) {
		wp_enqueue_script( 'mude-pengurus', plugins_url( 'admin/mude_pengurus.js', MUDE_CORE_BERKAS ), array(), MUDE_CORE_VERSI, true );
	}
}

/**
 * Explains why a member is still a draft, and confirms a move in the list.
 */
function mude_core_pengurus_pemberitahuan(): void {
	$layar = get_current_screen();
	if ( ! $layar || 'mude_pengurus' !== $layar->post_type ) {
		return;
	}

	if ( 'edit' === $layar->base ) {
		$orang = get_post( absint( $_GET['mude_geser'] ?? 0 ) );
		if ( isset( $_GET['mude_geser'] ) && $orang && 'mude_pengurus' === $orang->post_type ) {
			printf( '<div class="notice notice-success is-dismissible"><p>Urutan disimpan: %s.</p></div>', esc_html( $orang->post_title ) );
		}
		return;
	}

	$post = get_post();
	if ( 'post' !== $layar->base || ! $post || 'draft' !== $post->post_status ) {
		return;
	}
	$kekurangan = mude_core_pengurus_kekurangan( $post->post_title, mude_core_pengurus_jabatan_tersimpan( $post->ID ) );
	if ( $kekurangan ) {
		echo '<div class="notice notice-error"><p><strong>Disimpan sebagai draf dan tidak tampil di situs, karena belum lengkap:</strong></p><ul class="ul-disc">';
		foreach ( $kekurangan as $kalimat ) {
			printf( '<li>%s</li>', esc_html( $kalimat ) );
		}
		echo '</ul><p>Lengkapi isian ini, lalu tekan tombol terbitkan lagi.</p></div>';
	}
}

/**
 * Names the title field.
 *
 * @param string  $teks Placeholder.
 * @param WP_Post $post Post.
 */
function mude_core_pengurus_petunjuk_nama( string $teks, WP_Post $post ): string {
	return 'mude_pengurus' === $post->post_type ? 'Nama lengkap dengan gelar' : $teks;
}

/**
 * Sets the messages after saving.
 *
 * @param array $pesan Messages per post type.
 */
function mude_core_pengurus_pesan( array $pesan ): array {
	$pesan['mude_pengurus'] = array(
		0  => '',
		1  => 'Perubahan disimpan.',
		4  => 'Perubahan disimpan.',
		6  => 'Pengurus diterbitkan dan tampil di situs.',
		7  => 'Pengurus disimpan.',
		8  => 'Pengurus dikirim untuk ditinjau.',
		9  => 'Pengurus dijadwalkan.',
		10 => 'Draf disimpan.',
	);
	return $pesan;
}

/**
 * WordPress reports "published" after a click on Publish even when the member became a draft.
 *
 * @param string $alamat Redirect target.
 * @param int    $id     Post ID.
 */
function mude_core_pengurus_pesan_draf( string $alamat, int $id ): string {
	if ( 'mude_pengurus' === get_post_type( $id ) && 'draft' === get_post_status( $id ) ) {
		return add_query_arg( 'message', 10, $alamat );
	}
	return $alamat;
}

/*
 * Admin list.
 */

/**
 * Sorts the admin list exactly like the site.
 *
 * @param WP_Query $query Query.
 */
function mude_core_pengurus_urutkan_daftar( WP_Query $query ): void {
	if ( is_admin() && $query->is_main_query() && 'mude_pengurus' === $query->get( 'post_type' ) ) {
		$query->set( 'orderby', mude_core_pengurus_susunan() );
	}
}

/**
 * Sets the columns.
 *
 * @param array $kolom Columns.
 */
function mude_core_pengurus_kolom( array $kolom ): array {
	return array(
		'cb'           => $kolom['cb'] ?? '',
		'title'        => 'Nama',
		'mude_jabatan' => 'Jabatan',
		'mude_foto'    => 'Foto',
		'mude_urutan'  => 'Urutan',
	);
}

/**
 * Prints one cell.
 *
 * @param string $kolom Column key.
 * @param int    $id    Post ID.
 */
function mude_core_pengurus_isi_kolom( string $kolom, int $id ): void {
	if ( 'mude_jabatan' === $kolom ) {
		$daftar   = mude_core_pengurus_jabatan_tersimpan( $id );
		$kelompok = mude_core_pengurus_kelompok();
		foreach ( $daftar as $baris ) {
			printf(
				'<div>%s (%s)</div>',
				esc_html( '' !== $baris['jabatan']['id'] ? $baris['jabatan']['id'] : 'Belum diisi' ),
				esc_html( $kelompok[ $baris['kelompok'] ] ?? 'kelompok belum dipilih' )
			);
		}
		if ( mude_core_pengurus_kekurangan( get_post( $id )->post_title, $daftar ) ) {
			echo '<div><strong>Belum lengkap, tidak tampil di situs</strong></div>';
		}
	} elseif ( 'mude_foto' === $kolom ) {
		$foto = get_the_post_thumbnail( $id, 'thumbnail', array( 'alt' => 'Ada foto' ) );
		echo $foto ? wp_kses_post( $foto ) : 'Tanpa foto';
	} elseif ( 'mude_urutan' === $kolom ) {
		$post = get_post( $id );
		echo esc_html( (string) $post->menu_order ) . ' ';
		mude_core_pengurus_tombol_geser( $post );
	}
}

/**
 * Prints the move buttons. A filtered list hides neighbours, so it gets no buttons.
 *
 * @param WP_Post $post Member.
 */
function mude_core_pengurus_tombol_geser( WP_Post $post ): void {
	$tersaring = ! empty( $_GET['s'] ) || ! in_array( $_GET['post_status'] ?? 'all', array( '', 'all' ), true ) || ! empty( $_GET['author'] );
	if ( $tersaring || 'trash' === $post->post_status || ! mude_core_pengurus_boleh_geser() ) {
		return;
	}
	foreach ( array( 'naik' => 'Naik', 'turun' => 'Turun' ) as $arah => $label ) {
		$alamat = add_query_arg(
			array(
				'action'   => 'mude_core_geser_pengurus',
				'pengurus' => $post->ID,
				'arah'     => $arah,
				'paged'    => absint( $_GET['paged'] ?? 0 ),
			),
			admin_url( 'admin-post.php' )
		);
		// Focus stays on the pressed button, so that a person can be moved several places by keyboard.
		$fokus = absint( $_GET['mude_geser'] ?? 0 ) === $post->ID && ( $_GET['mude_arah'] ?? '' ) === $arah;
		printf(
			'<a class="button button-small" href="%s" aria-label="%s"%s>%s</a> ',
			esc_url( wp_nonce_url( $alamat, 'mude_core_geser_pengurus_' . $post->ID ) ),
			esc_attr( $label . ': ' . $post->post_title ),
			$fokus ? ' autofocus' : '',
			esc_html( $label )
		);
	}
}

/**
 * Leaves only the trash actions: bulk edit offers nothing useful here.
 *
 * @param array $aksi Actions.
 */
function mude_core_pengurus_aksi_massal( array $aksi ): array {
	unset( $aksi['edit'] );
	return $aksi;
}

/**
 * Turns off Quick Edit, which cannot show why a member stays a draft.
 *
 * @param bool   $aktif Whether Quick Edit is on.
 * @param string $jenis Post type.
 */
function mude_core_pengurus_tanpa_edit_cepat( bool $aktif, string $jenis ): bool {
	return 'mude_pengurus' === $jenis ? false : $aktif;
}

/**
 * Removes the month filter.
 *
 * @param bool   $mati  Whether the filter is off.
 * @param string $jenis Post type.
 */
function mude_core_pengurus_tanpa_saringan_bulan( bool $mati, string $jenis ): bool {
	return 'mude_pengurus' === $jenis ? true : $mati;
}

/**
 * Drops the move confirmation from the address, so that a reload does not repeat it.
 *
 * @param string[] $argumen Query arguments.
 */
function mude_core_pengurus_argumen_sementara( array $argumen ): array {
	return array_merge( $argumen, array( 'mude_geser', 'mude_arah' ) );
}

/*
 * Read functions for the theme.
 */

/**
 * Returns the published members of one group, with their roles in that group.
 *
 * @param string $kelompok vorsitzender, harian or penasehat.
 * @return array<int,array{id:int,nama:string,foto_id:int,jabatan:array}>
 */
function mude_core_pengurus( string $kelompok ): array {
	$hasil = array();
	foreach ( mude_core_pengurus_semua( 'publish' ) as $orang ) {
		$jabatan = array();
		foreach ( mude_core_pengurus_jabatan_tersimpan( $orang->ID ) as $baris ) {
			if ( $baris['kelompok'] === $kelompok && mude_core_teks_lengkap( $baris['jabatan'] ) ) {
				$jabatan[] = $baris['jabatan'];
			}
		}
		if ( $jabatan ) {
			$hasil[] = array(
				'id'      => $orang->ID,
				'nama'    => $orang->post_title,
				'foto_id' => (int) get_post_thumbnail_id( $orang ),
				'jabatan' => $jabatan,
			);
		}
	}
	return $hasil;
}

/**
 * Returns every Vorsitzender, then every other member of the Pimpinan harian, each once with all roles of both groups.
 *
 * @return array<int,array{id:int,nama:string,foto_id:int,jabatan:array}>
 */
function mude_core_pimpinan(): array {
	$hasil = array();
	foreach ( array( 'vorsitzender', 'harian' ) as $kelompok ) {
		foreach ( mude_core_pengurus( $kelompok ) as $orang ) {
			$id = $orang['id'];
			if ( isset( $hasil[ $id ] ) ) {
				array_push( $hasil[ $id ]['jabatan'], ...$orang['jabatan'] );
			} else {
				$hasil[ $id ] = $orang;
			}
		}
	}
	return array_values( $hasil );
}

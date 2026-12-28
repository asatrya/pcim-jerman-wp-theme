<?php
/**
 * Departments.
 *
 * Content type `mude_majelis`: the title is the Indonesian name, `menu_order` is the order.
 * Meta: `mude_nama` (Teks), `mude_ketua` (string), `mude_anggota` (list of strings).
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', 'mude_core_majelis_daftarkan' );
add_filter( 'wp_insert_post_data', 'mude_core_majelis_siapkan_data', 10, 2 );
add_action( 'save_post_mude_majelis', 'mude_core_majelis_simpan' );
add_filter( 'redirect_post_location', 'mude_core_majelis_pesan_konsep', 10, 2 );
add_action( 'admin_notices', 'mude_core_majelis_pemberitahuan' );
add_filter( 'post_updated_messages', 'mude_core_majelis_pesan' );
add_filter( 'manage_mude_majelis_posts_columns', 'mude_core_majelis_kolom' );
add_action( 'manage_mude_majelis_posts_custom_column', 'mude_core_majelis_isi_kolom', 10, 2 );
add_filter( 'manage_edit-mude_majelis_sortable_columns', 'mude_core_majelis_kolom_urut' );
add_action( 'pre_get_posts', 'mude_core_majelis_urutkan_daftar' );
add_filter( 'post_row_actions', 'mude_core_majelis_aksi_baris', 10, 2 );
add_filter( 'display_post_states', 'mude_core_majelis_status_baris', 10, 2 );
add_filter( 'disable_months_dropdown', 'mude_core_majelis_tanpa_bulan', 10, 2 );

/**
 * Returns the published departments in their order. Equal order numbers: oldest entry first.
 *
 * @return array<int,array{id:int,nama:array{id:string,de:string,en:string},ketua:string,anggota:string[]}>
 */
function mude_core_majelis(): array {
	$entri = get_posts(
		array(
			'post_type'   => 'mude_majelis',
			'post_status' => 'publish',
			'numberposts' => -1,
			'orderby'     => array(
				'menu_order' => 'ASC',
				'ID'         => 'ASC',
			),
		)
	);

	$daftar = array();
	foreach ( $entri as $pos ) {
		$nama = get_post_meta( $pos->ID, 'mude_nama', true );
		if ( ! mude_core_teks_lengkap( $nama ) ) {
			continue;
		}
		$daftar[] = array(
			'id'      => $pos->ID,
			'nama'    => $nama,
			'ketua'   => (string) get_post_meta( $pos->ID, 'mude_ketua', true ),
			'anggota' => mude_core_majelis_anggota( $pos->ID ),
		);
	}
	return $daftar;
}

/**
 * Returns the stored members of one department.
 *
 * @param int $id Post ID.
 * @return string[]
 */
function mude_core_majelis_anggota( int $id ): array {
	$anggota = get_post_meta( $id, 'mude_anggota', true );
	return is_array( $anggota ) ? $anggota : array();
}

/**
 * Registers the content type and its meta.
 */
function mude_core_majelis_daftarkan(): void {
	register_post_type(
		'mude_majelis',
		array(
			'labels'               => array(
				'name'                  => 'Majelis',
				'singular_name'         => 'Majelis',
				'add_new'               => 'Tambah Majelis',
				'add_new_item'          => 'Tambah Majelis',
				'edit_item'             => 'Ubah Majelis',
				'new_item'              => 'Majelis Baru',
				'search_items'          => 'Cari Majelis',
				'not_found'             => 'Belum ada majelis.',
				'not_found_in_trash'    => 'Tidak ada majelis di tempat sampah.',
				'all_items'             => 'Semua Majelis',
				'filter_items_list'     => 'Saring daftar majelis',
				'items_list_navigation' => 'Navigasi daftar majelis',
				'items_list'            => 'Daftar majelis',
			),
			'public'               => false,
			'show_ui'              => true,
			'menu_position'        => 22,
			'menu_icon'            => 'dashicons-networking',
			'capability_type'      => 'page',
			'map_meta_cap'         => true,
			'supports'             => false,
			'rewrite'              => false,
			'query_var'            => false,
			'register_meta_box_cb' => 'mude_core_majelis_kotak',
		)
	);

	$meta = array(
		// Wrapped, because WordPress passes the meta key as second argument.
		'mude_nama'    => array( 'object', static fn( $nilai ) => mude_core_bersihkan_teks( $nilai ) ),
		'mude_ketua'   => array( 'string', 'sanitize_text_field' ),
		'mude_anggota' => array( 'array', 'mude_core_majelis_bersihkan_anggota' ),
	);
	foreach ( $meta as $kunci => list( $jenis, $pembersih ) ) {
		register_post_meta(
			'mude_majelis',
			$kunci,
			array(
				'type'              => $jenis,
				'single'            => true,
				'sanitize_callback' => $pembersih,
			)
		);
	}
}

/**
 * Turns the textarea text, or a list, into a clean list with one name per item.
 *
 * Splits at line breaks only: a comma belongs to an academic title.
 *
 * @param mixed $masukan Unslashed text or list of strings.
 * @return string[]
 */
function mude_core_majelis_bersihkan_anggota( $masukan ): array {
	if ( is_array( $masukan ) ) {
		$masukan = implode( "\n", array_filter( $masukan, 'is_string' ) );
	}
	$baris = preg_split( '/\R/u', sanitize_textarea_field( $masukan ) );
	return array_values( array_filter( array_map( 'sanitize_text_field', $baris ), 'strlen' ) );
}

/**
 * Adds the form to the edit screen.
 */
function mude_core_majelis_kotak(): void {
	remove_meta_box( 'slugdiv', 'mude_majelis', 'normal' );
	add_meta_box( 'mude-majelis', 'Data majelis', 'mude_core_majelis_formulir', 'mude_majelis', 'normal', 'high' );
}

/**
 * Prints the form.
 *
 * @param WP_Post $pos Department.
 */
function mude_core_majelis_formulir( WP_Post $pos ): void {
	$nama   = get_post_meta( $pos->ID, 'mude_nama', true );
	$urutan = 'auto-draft' === $pos->post_status ? mude_core_majelis_urutan_berikut() : $pos->menu_order;

	wp_nonce_field( 'mude_majelis_' . $pos->ID, 'mude_majelis_nonce', false );

	echo '<p class="description">Isi nama dalam ketiga bahasa. Majelis baru bisa terbit setelah ketiganya lengkap.</p>';
	mude_core_input_teks( 'mude_majelis[nama]', 'Nama majelis', is_array( $nama ) ? $nama : array() );
	?>
	<p>
		<label for="mude-majelis-ketua">Ketua (boleh kosong)</label><br>
		<input type="text" class="widefat" id="mude-majelis-ketua" name="mude_majelis[ketua]" aria-describedby="mude-majelis-ketua-ket" value="<?php echo esc_attr( get_post_meta( $pos->ID, 'mude_ketua', true ) ); ?>">
		<span class="description" id="mude-majelis-ketua-ket">Jika kosong, situs menampilkan “Belum diisi”.</span>
	</p>
	<p>
		<label for="mude-majelis-anggota">Anggota (boleh kosong)</label><br>
		<textarea class="widefat" rows="8" id="mude-majelis-anggota" name="mude_majelis[anggota]" aria-describedby="mude-majelis-anggota-ket"><?php echo esc_textarea( implode( "\n", mude_core_majelis_anggota( $pos->ID ) ) ); ?></textarea>
		<span class="description" id="mude-majelis-anggota-ket">Tulis satu nama per baris. Gelar dengan koma boleh ditulis di baris yang sama.</span>
	</p>
	<p>
		<label for="mude-majelis-urutan">Urutan tampil</label><br>
		<input type="number" class="small-text" min="0" step="1" required id="mude-majelis-urutan" name="menu_order" aria-describedby="mude-majelis-urutan-ket" value="<?php echo esc_attr( $urutan ); ?>">
		<span class="description" id="mude-majelis-urutan-ket">Angka terkecil tampil paling atas.</span>
	</p>
	<?php
}

/**
 * Returns the order number that puts a new department last.
 */
function mude_core_majelis_urutan_berikut(): int {
	$terakhir = get_posts(
		array(
			'post_type'   => 'mude_majelis',
			'post_status' => array( 'publish', 'future', 'private', 'pending', 'draft' ),
			'numberposts' => 1,
			'orderby'     => 'menu_order',
			'order'       => 'DESC',
		)
	);
	return $terakhir ? $terakhir[0]->menu_order + 1 : 1;
}

/**
 * Returns the submitted form of one department, or null when this request holds no valid one.
 *
 * @param int $id Post ID.
 */
function mude_core_majelis_kiriman( int $id ): ?array {
	if ( ! is_string( $_POST['mude_majelis_nonce'] ?? null ) || ! is_array( $_POST['mude_majelis'] ?? null ) ) {
		return null;
	}
	if ( ! wp_verify_nonce( sanitize_key( $_POST['mude_majelis_nonce'] ), 'mude_majelis_' . $id ) ) {
		return null;
	}
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $id ) ) {
		return null;
	}
	// Sanitized by the callbacks in register_post_meta().
	return wp_unslash( $_POST['mude_majelis'] );
}

/**
 * Derives the title from the Indonesian name and keeps an incomplete department unpublished.
 *
 * Runs for every write (form, bulk edit, import), before the entry reaches the database.
 *
 * @param array $data    Slashed post data.
 * @param array $postarr Slashed input of wp_insert_post().
 */
function mude_core_majelis_siapkan_data( array $data, array $postarr ): array {
	if ( 'mude_majelis' !== $data['post_type'] || in_array( $data['post_status'], array( 'auto-draft', 'trash' ), true ) ) {
		return $data;
	}

	$id       = (int) ( $postarr['ID'] ?? 0 );
	$kiriman  = mude_core_majelis_kiriman( $id );
	$nama_isi = $postarr['meta_input']['mude_nama'] ?? null;
	if ( null !== $kiriman ) {
		$nama = $kiriman['nama'] ?? array();
	} elseif ( null !== $nama_isi ) {
		$nama = wp_unslash( $nama_isi );
	} else {
		$nama = get_post_meta( $id, 'mude_nama', true );
	}
	$nama = mude_core_bersihkan_teks( $nama );

	$data['post_title'] = wp_slash( $nama['id'] );
	if ( ! mude_core_teks_lengkap( $nama ) && in_array( $data['post_status'], array( 'publish', 'future', 'private' ), true ) ) {
		$data['post_status'] = 'draft';
	}
	return $data;
}

/**
 * Saves the fields of the form. WordPress itself saves `menu_order`.
 *
 * @param int $id Post ID.
 */
function mude_core_majelis_simpan( int $id ): void {
	$kiriman = mude_core_majelis_kiriman( $id );
	if ( null === $kiriman ) {
		return;
	}
	update_post_meta( $id, 'mude_nama', wp_slash( $kiriman['nama'] ?? array() ) );
	update_post_meta( $id, 'mude_ketua', wp_slash( $kiriman['ketua'] ?? '' ) );
	update_post_meta( $id, 'mude_anggota', wp_slash( $kiriman['anggota'] ?? '' ) );
}

/**
 * Tells whether a department is a draft because its name is incomplete.
 *
 * @param WP_Post|null $pos Post.
 */
function mude_core_majelis_tertahan( ?WP_Post $pos ): bool {
	return $pos && 'mude_majelis' === $pos->post_type && 'draft' === $pos->post_status
		&& ! mude_core_teks_lengkap( get_post_meta( $pos->ID, 'mude_nama', true ) );
}

/**
 * Replaces the message "published" when the department became a draft.
 *
 * @param string $lokasi Redirect URL.
 * @param int    $id     Post ID.
 */
function mude_core_majelis_pesan_konsep( $lokasi, $id ) {
	return mude_core_majelis_tertahan( get_post( $id ) ) ? add_query_arg( 'message', 10, $lokasi ) : $lokasi;
}

/**
 * Explains on the edit screen why the department is not published.
 */
function mude_core_majelis_pemberitahuan(): void {
	$pos = 'post' === get_current_screen()->base ? get_post() : null;
	if ( ! mude_core_majelis_tertahan( $pos ) ) {
		return;
	}
	$nama   = mude_core_bersihkan_teks( get_post_meta( $pos->ID, 'mude_nama', true ) );
	$kosong = array_intersect_key( mude_core_bahasa(), array_filter( $nama, static fn( $isi ) => '' === $isi ) );
	wp_admin_notice(
		sprintf(
			'<strong>Majelis ini belum terbit.</strong> Nama belum diisi dalam bahasa: %s. Data disimpan sebagai konsep dan tidak tampil di situs. Lengkapi nama, lalu terbitkan.',
			esc_html( implode( ', ', $kosong ) )
		),
		array( 'type' => 'error' )
	);
}

/**
 * Sets the messages shown after saving. The keys are fixed by WordPress.
 *
 * @param array $pesan Messages per post type.
 */
function mude_core_majelis_pesan( $pesan ) {
	$pesan['mude_majelis'] = array(
		0  => '',
		1  => 'Majelis diperbarui.',
		4  => 'Majelis diperbarui.',
		6  => 'Majelis diterbitkan.',
		7  => 'Majelis disimpan.',
		8  => 'Majelis dikirim untuk ditinjau.',
		9  => 'Majelis dijadwalkan.',
		10 => 'Konsep majelis disimpan.',
	);
	return $pesan;
}

/**
 * Sets the columns of the admin list.
 *
 * @param array $kolom Default columns.
 */
function mude_core_majelis_kolom( $kolom ) {
	return array(
		'cb'      => $kolom['cb'],
		'title'   => 'Nama',
		'ketua'   => 'Ketua',
		'anggota' => 'Jumlah anggota',
		'urutan'  => 'Urutan tampil',
	);
}

/**
 * Prints one cell of the admin list.
 *
 * @param string $kolom Column key.
 * @param int    $id    Post ID.
 */
function mude_core_majelis_isi_kolom( $kolom, $id ): void {
	if ( 'ketua' === $kolom ) {
		$ketua = (string) get_post_meta( $id, 'mude_ketua', true );
		echo esc_html( '' === $ketua ? 'Belum diisi' : $ketua );
	} elseif ( 'anggota' === $kolom ) {
		echo count( mude_core_majelis_anggota( $id ) );
	} elseif ( 'urutan' === $kolom ) {
		echo (int) get_post_field( 'menu_order', $id );
	}
}

/**
 * Makes the order column sortable and marks it as the initial sorting.
 *
 * @param array $kolom Sortable columns.
 */
function mude_core_majelis_kolom_urut( $kolom ) {
	$kolom['urutan'] = array( 'menu_order', false, 'Urutan tampil', 'Diurutkan menurut urutan tampil.', 'asc' );
	return $kolom;
}

/**
 * Sorts the admin list like the site: by order, then by ID.
 *
 * @param WP_Query $kueri Query.
 */
function mude_core_majelis_urutkan_daftar( WP_Query $kueri ): void {
	if ( ! is_admin() || ! $kueri->is_main_query() || 'mude_majelis' !== $kueri->get( 'post_type' ) ) {
		return;
	}
	// Read from the URL: WordPress sorts its draft view by date without being asked.
	$diminta = $_GET['orderby'] ?? ''; // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
	if ( '' !== $diminta && 'menu_order' !== $diminta ) {
		return;
	}
	$arah = 'menu_order' === $diminta && 'DESC' === strtoupper( (string) $kueri->get( 'order' ) ) ? 'DESC' : 'ASC';
	$kueri->set(
		'orderby',
		array(
			'menu_order' => $arah,
			'ID'         => $arah,
		)
	);
}

/**
 * Removes Quick Edit, which offers only fields without a use here (slug, password, date).
 *
 * @param array   $aksi Row actions.
 * @param WP_Post $pos  Post.
 */
function mude_core_majelis_aksi_baris( $aksi, $pos ) {
	if ( 'mude_majelis' === $pos->post_type ) {
		unset( $aksi['inline hide-if-no-js'] );
	}
	return $aksi;
}

/**
 * Shows in the admin list why a draft cannot be published.
 *
 * @param array   $status States.
 * @param WP_Post $pos    Post.
 */
function mude_core_majelis_status_baris( $status, $pos ) {
	if ( mude_core_majelis_tertahan( $pos ) ) {
		$status['mude_nama'] = 'Nama belum lengkap';
	}
	return $status;
}

/**
 * Hides the month filter, because departments have no date.
 *
 * @param bool   $sembunyi Whether to hide it.
 * @param string $jenis    Post type.
 */
function mude_core_majelis_tanpa_bulan( $sembunyi, $jenis ) {
	return 'mude_majelis' === $jenis ? true : $sembunyi;
}

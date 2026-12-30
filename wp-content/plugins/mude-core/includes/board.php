<?php
/**
 * Board members.
 *
 * Title = name, thumbnail = photo, menu_order = order,
 * meta mude_positions = list of array{group:string,role:Text}.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', 'mude_core_register_board' );
add_action( 'after_setup_theme', 'mude_core_board_thumbnail_support', 11 );
add_filter( 'wp_insert_post_data', 'mude_core_board_check_data', 10, 2 );
add_action( 'save_post_mude_board_member', 'mude_core_board_save' );

add_action( 'add_meta_boxes_mude_board_member', 'mude_core_board_meta_boxes' );
add_action( 'admin_enqueue_scripts', 'mude_core_board_assets' );
add_action( 'admin_notices', 'mude_core_board_notice' );
add_filter( 'enter_title_here', 'mude_core_board_name_placeholder', 10, 2 );
add_filter( 'post_updated_messages', 'mude_core_board_messages' );
add_filter( 'redirect_post_location', 'mude_core_board_draft_message', 10, 2 );

add_action( 'pre_get_posts', 'mude_core_board_sort_list' );
add_filter( 'manage_mude_board_member_posts_columns', 'mude_core_board_columns' );
add_action( 'manage_mude_board_member_posts_custom_column', 'mude_core_board_column_content', 10, 2 );
add_filter( 'manage_edit-mude_board_member_sortable_columns', '__return_empty_array' );
add_filter( 'bulk_actions-edit-mude_board_member', 'mude_core_board_bulk_actions' );
add_filter( 'quick_edit_enabled_for_post_type', 'mude_core_board_no_quick_edit', 10, 2 );
add_filter( 'disable_months_dropdown', 'mude_core_board_no_month_filter', 10, 2 );
add_filter( 'removable_query_args', 'mude_core_board_removable_args' );
add_action( 'admin_post_mude_core_move_member', 'mude_core_board_move' );

/**
 * Registers the content type and its metadata.
 */
function mude_core_register_board(): void {
	register_post_type(
		'mude_board_member',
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
		'mude_board_member',
		'mude_positions',
		array(
			'type'              => 'array',
			'single'            => true,
			'sanitize_callback' => 'mude_core_board_sanitize_positions',
		)
	);
}

/**
 * Shows the photo box with every theme. WordPress merges this with the types of other callers.
 */
function mude_core_board_thumbnail_support(): void {
	add_theme_support( 'post-thumbnails', array( 'mude_board_member' ) );
}

/**
 * Returns the board groups in display order.
 *
 * @return array<string,string> Key => admin label.
 */
function mude_core_board_groups(): array {
	return array(
		'chair' => 'Vorsitzender',
		'executive'       => 'Pimpinan harian',
		'adviser'    => 'Penasehat',
	);
}

/**
 * Returns the common roles that the form suggests.
 *
 * @return array<int,array{group:string,id:string,de:string,en:string}>
 */
function mude_core_board_role_suggestions(): array {
	$suggestions = array(
		array( 'chair', 'Vorsitzender', 'Vorsitzender', 'Chair of the board' ),
		array( 'executive', 'Ketua', 'Vorsitz', 'Chair' ),
		array( 'executive', 'Wakil ketua I', 'Stellvertretender Vorsitz I', 'Deputy chair I' ),
		array( 'executive', 'Wakil ketua II', 'Stellvertretender Vorsitz II', 'Deputy chair II' ),
		array( 'executive', 'Sekretaris', 'Schriftführung', 'Secretary' ),
		array( 'executive', 'Sekretaris I', 'Schriftführung I', 'Secretary I' ),
		array( 'executive', 'Bendahara', 'Kassenführung', 'Treasurer' ),
		array( 'adviser', 'Penasehat', 'Beirat', 'Advisory board' ),
	);
	return array_map(
		static fn( array $row ): array => array_combine( array( 'group', 'id', 'de', 'en' ), $row ),
		$suggestions
	);
}

/**
 * Turns input into a clean list of positions. Rows without any input are dropped,
 * half-filled rows are kept so that a draft loses nothing.
 *
 * @param mixed $input Unslashed input.
 * @return array<int,array{group:string,role:array{id:string,de:string,en:string}}>
 */
function mude_core_board_sanitize_positions( $input ): array {
	$list = array();
	foreach ( is_array( $input ) ? $input : array() as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$group = $row['group'] ?? '';
		$group = is_string( $group ) && isset( mude_core_board_groups()[ $group ] ) ? $group : '';
		$role  = mude_core_sanitize_text( $row['role'] ?? null );

		if ( '' !== $group || '' !== implode( '', $role ) ) {
			$list[] = array(
				'group' => $group,
				'role'  => $role,
			);
		}
	}
	return $list;
}

/**
 * Returns the stored positions of a member, complete or not.
 *
 * @param int $id Post ID.
 */
function mude_core_board_stored_positions( int $id ): array {
	return mude_core_board_sanitize_positions( get_post_meta( $id, 'mude_positions', true ) );
}

/**
 * Lists what is missing before a member can be published.
 *
 * @param string $name   Name.
 * @param array  $list Clean list of positions.
 * @return string[] Indonesian sentences, empty when the member is complete.
 */
function mude_core_board_missing( string $name, array $list ): array {
	$missing = array();
	if ( '' === trim( $name ) ) {
		$missing[] = 'Nama belum diisi.';
	}
	if ( ! $list ) {
		$missing[] = 'Belum ada jabatan. Isi paling sedikit satu jabatan.';
	}
	foreach ( $list as $i => $row ) {
		if ( '' === $row['group'] ) {
			$missing[] = sprintf( 'Jabatan %d: kelompok belum dipilih.', $i + 1 );
		}
		$blank = array();
		foreach ( mude_core_languages() as $code => $language ) {
			if ( '' === $row['role'][ $code ] ) {
				$blank[] = $language;
			}
		}
		if ( $blank ) {
			$missing[] = sprintf( 'Jabatan %d: nama jabatan belum diisi untuk bahasa %s.', $i + 1, implode( ', ', $blank ) );
		}
	}
	return $missing;
}

/*
 * Saving.
 */

/**
 * Returns the positions sent with the edit form, or null when this request is not a valid form for the post.
 *
 * @param int $id Post ID.
 */
function mude_core_board_from_form( int $id ): ?array {
	if ( ! $id || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
		return null;
	}
	$nonce = $_POST['mude_core_board_nonce'] ?? '';
	if ( ! is_string( $nonce ) || ! wp_verify_nonce( sanitize_key( $nonce ), 'mude_core_board_' . $id ) || ! current_user_can( 'edit_post', $id ) ) {
		return null;
	}
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The function sanitizes every field.
	return mude_core_board_sanitize_positions( wp_unslash( $_POST['mude_positions'] ?? array() ) );
}

/**
 * Cleans the name and the order, and keeps an incomplete member a draft on every way of saving.
 *
 * @param array $data    Slashed post fields.
 * @param array $postarr Slashed arguments of wp_insert_post().
 */
function mude_core_board_check_data( array $data, array $postarr ): array {
	if ( 'mude_board_member' !== $data['post_type'] ) {
		return $data;
	}

	$id                 = (int) ( $postarr['ID'] ?? 0 );
	$name               = sanitize_text_field( wp_unslash( $data['post_title'] ) );
	$data['post_title'] = wp_slash( $name );

	$list = mude_core_board_from_form( $id );
	if ( null !== $list ) {
		$order             = $_POST['menu_order'] ?? '';
		$order             = is_string( $order ) ? trim( $order ) : '';
		$data['menu_order'] = is_numeric( $order ) ? min( 9999, max( 0, (int) $order ) ) : mude_core_board_next_order( $id );
	} elseif ( isset( $postarr['meta_input']['mude_positions'] ) ) {
		$list = mude_core_board_sanitize_positions( wp_unslash( $postarr['meta_input']['mude_positions'] ) );
	} else {
		$list = $id ? mude_core_board_stored_positions( $id ) : array();
	}

	if ( in_array( $data['post_status'], array( 'publish', 'future', 'private' ), true ) && mude_core_board_missing( $name, $list ) ) {
		$data['post_status'] = 'draft';
	}
	return $data;
}

/**
 * Stores the positions from the edit form.
 *
 * @param int $id Post ID.
 */
function mude_core_board_save( int $id ): void {
	$list = mude_core_board_from_form( $id );
	if ( null !== $list ) {
		update_post_meta( $id, 'mude_positions', wp_slash( $list ) );
	}
}

/*
 * Order.
 */

/**
 * Query arguments of the one display order. The ID decides between equal numbers.
 */
function mude_core_board_orderby(): array {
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
function mude_core_board_all( $status = array( 'publish', 'future', 'draft', 'pending', 'private' ) ): array {
	return get_posts(
		array(
			'post_type'   => 'mude_board_member',
			'post_status' => $status,
			'numberposts' => -1,
			'orderby'     => mude_core_board_orderby(),
		)
	);
}

/**
 * Returns the number that puts a member at the end.
 *
 * @param int $except_id Post ID to leave out.
 */
function mude_core_board_next_order( int $except_id = 0 ): int {
	$last = 0;
	foreach ( mude_core_board_all() as $person ) {
		if ( $person->ID !== $except_id ) {
			$last = max( $last, $person->menu_order );
		}
	}
	return $last + 1;
}

/**
 * Tells whether the user may renumber the members.
 */
function mude_core_board_can_move(): bool {
	$capability = get_post_type_object( 'mude_board_member' )->cap;
	return current_user_can( $capability->edit_others_posts ) && current_user_can( $capability->edit_published_posts );
}

/**
 * Moves one member one place up or down and numbers everybody 1, 2, 3 and so on.
 */
function mude_core_board_move(): void {
	$id   = absint( $_GET['member'] ?? 0 );
	$direction = 'up' === ( $_GET['direction'] ?? '' ) ? 'up' : 'down';

	check_admin_referer( 'mude_core_move_member_' . $id );
	if ( ! mude_core_board_can_move() ) {
		wp_die( 'Anda tidak berhak mengubah urutan pengurus.', '', array( 'response' => 403 ) );
	}

	$all  = mude_core_board_all();
	$position = array_search( $id, wp_list_pluck( $all, 'ID' ), true );
	if ( false === $position ) {
		wp_die( 'Pengurus ini tidak ditemukan.', '', array( 'response' => 404 ) );
	}

	$destination = 'up' === $direction ? $position - 1 : $position + 1;
	if ( isset( $all[ $destination ] ) ) {
		$neighbour         = $all[ $destination ];
		$all[ $destination ] = $all[ $position ];
		$all[ $position ] = $neighbour;
	}
	foreach ( $all as $i => $person ) {
		if ( $person->menu_order !== $i + 1 ) {
			wp_update_post(
				array(
					'ID'         => $person->ID,
					'menu_order' => $i + 1,
				)
			);
		}
	}

	$back_args = array(
		'post_type'  => 'mude_board_member',
		'mude_moved' => $id,
		'mude_direction'  => $direction,
	);
	$paged = absint( $_GET['paged'] ?? 0 );
	if ( $paged > 1 ) {
		$back_args['paged'] = $paged;
	}
	wp_safe_redirect( add_query_arg( $back_args, admin_url( 'edit.php' ) ) );
	exit;
}

/*
 * Edit screen.
 */

/**
 * Registers the boxes of the edit screen.
 */
function mude_core_board_meta_boxes(): void {
	add_meta_box( 'mude-position', 'Jabatan', 'mude_core_board_positions_box', 'mude_board_member', 'normal', 'high' );
	add_meta_box( 'mude-order', 'Urutan tampil', 'mude_core_board_order_box', 'mude_board_member', 'side', 'core' );
	remove_meta_box( 'slugdiv', 'mude_board_member', 'normal' );
}

/**
 * Prints the list of positions.
 *
 * @param WP_Post $post Member.
 */
function mude_core_board_positions_box( WP_Post $post ): void {
	$blank = array(
		'group' => '',
		'role'  => mude_core_sanitize_text( null ),
	);
	$list = mude_core_board_stored_positions( $post->ID );
	$suggestions  = mude_core_board_role_suggestions();

	wp_nonce_field( 'mude_core_board_' . $post->ID, 'mude_core_board_nonce', false );
	?>
	<p>Satu orang boleh punya beberapa jabatan. Tulis nama jabatan dalam tiga bahasa. Untuk jabatan yang umum, pilih saran di kolom Indonesia: bahasa Jerman dan Inggris terisi sendiri dan tetap bisa diubah.</p>
	<p>Untuk kelompok Penasehat, situs hanya menampilkan nama.</p>
	<datalist id="mude-role-suggestions">
		<?php foreach ( $suggestions as $row ) : ?>
			<option value="<?php echo esc_attr( $row['id'] ); ?>"></option>
		<?php endforeach; ?>
	</datalist>
	<div id="mude-position-list" data-suggestions="<?php echo esc_attr( wp_json_encode( $suggestions ) ); ?>">
		<?php
		foreach ( $list ? $list : array( $blank ) as $i => $row ) {
			mude_core_board_position_row( (string) $i, $row );
		}
		?>
	</div>
	<template id="mude-position-template"><?php mude_core_board_position_row( '__NUMBER__', $blank ); ?></template>
	<p><button type="button" class="button" id="mude-add-position">Tambah jabatan</button></p>
	<p id="mude-position-status" role="status"></p>
	<?php
}

/**
 * Prints the fields of one position.
 *
 * @param string $i     Index in the form.
 * @param array  $row Position.
 */
function mude_core_board_position_row( string $i, array $row ): void {
	$id = "mude_positions-$i-group";
	?>
	<fieldset class="mude-position">
		<legend>Jabatan <span class="mude-number"><?php echo esc_html( is_numeric( $i ) ? (string) ( (int) $i + 1 ) : '' ); ?></span></legend>
		<p>
			<label for="<?php echo esc_attr( $id ); ?>">Kelompok</label><br>
			<select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( "mude_positions[$i][group]" ); ?>">
				<option value="">Pilih kelompok</option>
				<?php foreach ( mude_core_board_groups() as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $row['group'], $key ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<?php mude_core_input_text( "mude_positions[$i][role]", 'Nama jabatan', $row['role'] ); ?>
		<p><button type="button" class="button-link button-link-delete mude-remove-position">Hapus jabatan <span class="mude-number"><?php echo esc_html( is_numeric( $i ) ? (string) ( (int) $i + 1 ) : '' ); ?></span></button></p>
	</fieldset>
	<?php
}

/**
 * Prints the order field. WordPress itself stores menu_order.
 *
 * @param WP_Post $post Member.
 */
function mude_core_board_order_box( WP_Post $post ): void {
	$order = 'auto-draft' === $post->post_status ? mude_core_board_next_order( $post->ID ) : $post->menu_order;
	?>
	<p>
		<label for="mude-order-number">Nomor urut di situs</label><br>
		<input type="number" class="small-text" id="mude-order-number" name="menu_order" min="0" max="9999" step="1" value="<?php echo esc_attr( (string) $order ); ?>" aria-describedby="mude-order-hint">
	</p>
	<p class="description" id="mude-order-hint">Nomor kecil tampil lebih dulu. Jika nomornya sama, yang lebih dulu dimasukkan tampil lebih dulu. Cara termudah: pakai tombol Naik dan Turun di daftar Semua pengurus.</p>
	<?php
}

/**
 * Loads the script and the few styles of the member screens.
 */
function mude_core_board_assets(): void {
	$screen = get_current_screen();
	if ( ! $screen || 'mude_board_member' !== $screen->post_type ) {
		return;
	}
	// Private or password-protected members make no sense: only published ones reach the site.
	wp_add_inline_style(
		'common',
		'.post-type-mude_board_member #visibility{display:none}
		.mude-position{border:1px solid #c3c4c7;margin:0 0 16px;padding:0 12px}
		.mude-position legend{font-weight:600;padding:0 4px}
		.column-mude_photo{width:70px}.column-mude_order{width:190px}
		.column-mude_photo img{width:50px;height:50px;object-fit:cover}'
	);
	if ( 'post' === $screen->base ) {
		wp_enqueue_script( 'mude-board', plugins_url( 'admin/board.js', MUDE_CORE_FILE ), array(), MUDE_CORE_VERSION, true );
	}
}

/**
 * Explains why a member is still a draft, and confirms a move in the list.
 */
function mude_core_board_notice(): void {
	$screen = get_current_screen();
	if ( ! $screen || 'mude_board_member' !== $screen->post_type ) {
		return;
	}

	if ( 'edit' === $screen->base ) {
		$person = get_post( absint( $_GET['mude_moved'] ?? 0 ) );
		if ( isset( $_GET['mude_moved'] ) && $person && 'mude_board_member' === $person->post_type ) {
			printf( '<div class="notice notice-success is-dismissible"><p>Urutan disimpan: %s.</p></div>', esc_html( $person->post_title ) );
		}
		return;
	}

	$post = get_post();
	if ( 'post' !== $screen->base || ! $post || 'draft' !== $post->post_status ) {
		return;
	}
	$missing = mude_core_board_missing( $post->post_title, mude_core_board_stored_positions( $post->ID ) );
	if ( $missing ) {
		echo '<div class="notice notice-error"><p><strong>Disimpan sebagai draf dan tidak tampil di situs, karena belum lengkap:</strong></p><ul class="ul-disc">';
		foreach ( $missing as $sentence ) {
			printf( '<li>%s</li>', esc_html( $sentence ) );
		}
		echo '</ul><p>Lengkapi isian ini, lalu tekan tombol terbitkan lagi.</p></div>';
	}
}

/**
 * Names the title field.
 *
 * @param string  $placeholder Placeholder.
 * @param WP_Post $post Post.
 */
function mude_core_board_name_placeholder( string $placeholder, WP_Post $post ): string {
	return 'mude_board_member' === $post->post_type ? 'Nama lengkap dengan gelar' : $placeholder;
}

/**
 * Sets the messages after saving.
 *
 * @param array $messages Messages per post type.
 */
function mude_core_board_messages( array $messages ): array {
	$messages['mude_board_member'] = array(
		0  => '',
		1  => 'Perubahan disimpan.',
		4  => 'Perubahan disimpan.',
		6  => 'Pengurus diterbitkan dan tampil di situs.',
		7  => 'Pengurus disimpan.',
		8  => 'Pengurus dikirim untuk ditinjau.',
		9  => 'Pengurus dijadwalkan.',
		10 => 'Draf disimpan.',
	);
	return $messages;
}

/**
 * WordPress reports "published" after a click on Publish even when the member became a draft.
 *
 * @param string $address Redirect target.
 * @param int    $id     Post ID.
 */
function mude_core_board_draft_message( string $address, int $id ): string {
	if ( 'mude_board_member' === get_post_type( $id ) && 'draft' === get_post_status( $id ) ) {
		return add_query_arg( 'message', 10, $address );
	}
	return $address;
}

/*
 * Admin list.
 */

/**
 * Sorts the admin list exactly like the site.
 *
 * @param WP_Query $query Query.
 */
function mude_core_board_sort_list( WP_Query $query ): void {
	if ( is_admin() && $query->is_main_query() && 'mude_board_member' === $query->get( 'post_type' ) ) {
		$query->set( 'orderby', mude_core_board_orderby() );
	}
}

/**
 * Sets the columns.
 *
 * @param array $columns Columns.
 */
function mude_core_board_columns( array $columns ): array {
	return array(
		'cb'           => $columns['cb'] ?? '',
		'title'        => 'Nama',
		'mude_positions' => 'Jabatan',
		'mude_photo'    => 'Foto',
		'mude_order'  => 'Urutan',
	);
}

/**
 * Prints one cell.
 *
 * @param string $columns Column key.
 * @param int    $id    Post ID.
 */
function mude_core_board_column_content( string $columns, int $id ): void {
	if ( 'mude_positions' === $columns ) {
		$list   = mude_core_board_stored_positions( $id );
		$group = mude_core_board_groups();
		foreach ( $list as $row ) {
			printf(
				'<div>%s (%s)</div>',
				esc_html( '' !== $row['role']['id'] ? $row['role']['id'] : 'Belum diisi' ),
				esc_html( $group[ $row['group'] ] ?? 'kelompok belum dipilih' )
			);
		}
		if ( mude_core_board_missing( get_post( $id )->post_title, $list ) ) {
			echo '<div><strong>Belum lengkap, tidak tampil di situs</strong></div>';
		}
	} elseif ( 'mude_photo' === $columns ) {
		$thumbnail = get_the_post_thumbnail( $id, 'thumbnail', array( 'alt' => 'Ada foto' ) );
		echo $thumbnail ? wp_kses_post( $thumbnail ) : 'Tanpa foto';
	} elseif ( 'mude_order' === $columns ) {
		$post = get_post( $id );
		echo esc_html( (string) $post->menu_order ) . ' ';
		mude_core_board_move_buttons( $post );
	}
}

/**
 * Prints the move buttons. A filtered list hides neighbours, so it gets no buttons.
 *
 * @param WP_Post $post Member.
 */
function mude_core_board_move_buttons( WP_Post $post ): void {
	$filtered = ! empty( $_GET['s'] ) || ! in_array( $_GET['post_status'] ?? 'all', array( '', 'all' ), true ) || ! empty( $_GET['author'] );
	if ( $filtered || 'trash' === $post->post_status || ! mude_core_board_can_move() ) {
		return;
	}
	foreach ( array( 'up' => 'Naik', 'down' => 'Turun' ) as $direction => $label ) {
		$address = add_query_arg(
			array(
				'action'   => 'mude_core_move_member',
				'member' => $post->ID,
				'direction'     => $direction,
				'paged'    => absint( $_GET['paged'] ?? 0 ),
			),
			admin_url( 'admin-post.php' )
		);
		// Focus stays on the pressed button, so that a person can be moved several places by keyboard.
		$focusBlock = absint( $_GET['mude_moved'] ?? 0 ) === $post->ID && ( $_GET['mude_direction'] ?? '' ) === $direction;
		printf(
			'<a class="button button-small" href="%s" aria-label="%s"%s>%s</a> ',
			esc_url( wp_nonce_url( $address, 'mude_core_move_member_' . $post->ID ) ),
			esc_attr( $label . ': ' . $post->post_title ),
			$focusBlock ? ' autofocus' : '',
			esc_html( $label )
		);
	}
}

/**
 * Leaves only the trash actions: bulk edit offers nothing useful here.
 *
 * @param array $actions Actions.
 */
function mude_core_board_bulk_actions( array $actions ): array {
	unset( $actions['edit'] );
	return $actions;
}

/**
 * Turns off Quick Edit, which cannot show why a member stays a draft.
 *
 * @param bool   $enabled Whether Quick Edit is on.
 * @param string $post_type Post type.
 */
function mude_core_board_no_quick_edit( bool $enabled, string $post_type ): bool {
	return 'mude_board_member' === $post_type ? false : $enabled;
}

/**
 * Removes the month filter.
 *
 * @param bool   $disabled  Whether the filter is off.
 * @param string $post_type Post type.
 */
function mude_core_board_no_month_filter( bool $disabled, string $post_type ): bool {
	return 'mude_board_member' === $post_type ? true : $disabled;
}

/**
 * Drops the move confirmation from the address, so that a reload does not repeat it.
 *
 * @param string[] $params Query arguments.
 */
function mude_core_board_removable_args( array $params ): array {
	return array_merge( $params, array( 'mude_moved', 'mude_direction' ) );
}

/*
 * Read functions for the theme.
 */

/**
 * Returns the published members of one group, with their roles in that group.
 *
 * @param string $group chair, executive or adviser.
 * @return array<int,array{id:int,name:string,photo_id:int,roles:array}>
 */
function mude_core_board( string $group ): array {
	$result = array();
	foreach ( mude_core_board_all( 'publish' ) as $person ) {
		$roles = array();
		foreach ( mude_core_board_stored_positions( $person->ID ) as $row ) {
			if ( $row['group'] === $group && mude_core_text_complete( $row['role'] ) ) {
				$roles[] = $row['role'];
			}
		}
		if ( $roles ) {
			$result[] = array(
				'id'      => $person->ID,
				'name'    => $person->post_title,
				'photo_id' => (int) get_post_thumbnail_id( $person ),
				'roles'    => $roles,
			);
		}
	}
	return $result;
}

/**
 * Returns every Vorsitzender, then every other member of the Pimpinan harian, each once with all roles of both groups.
 *
 * @return array<int,array{id:int,name:string,photo_id:int,roles:array}>
 */
function mude_core_leadership(): array {
	$result = array();
	foreach ( array( 'chair', 'executive' ) as $group ) {
		foreach ( mude_core_board( $group ) as $person ) {
			$id = $person['id'];
			if ( isset( $result[ $id ] ) ) {
				array_push( $result[ $id ]['roles'], ...$person['roles'] );
			} else {
				$result[ $id ] = $person;
			}
		}
	}
	return array_values( $result );
}

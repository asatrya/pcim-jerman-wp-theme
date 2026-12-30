<?php
/**
 * Departments.
 *
 * Content type `mude_department`: the title is the Indonesian name, `menu_order` is the order.
 * Meta: `mude_name` (Text), `mude_chair` (string), `mude_members` (list of strings).
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', 'mude_core_department_register' );
add_filter( 'wp_insert_post_data', 'mude_core_department_prepare_data', 10, 2 );
add_action( 'save_post_mude_department', 'mude_core_department_save' );
add_filter( 'redirect_post_location', 'mude_core_department_draft_message', 10, 2 );
add_action( 'admin_notices', 'mude_core_department_notice' );
add_filter( 'post_updated_messages', 'mude_core_department_messages' );
add_filter( 'manage_mude_department_posts_columns', 'mude_core_department_columns' );
add_action( 'manage_mude_department_posts_custom_column', 'mude_core_department_column_content', 10, 2 );
add_filter( 'manage_edit-mude_department_sortable_columns', 'mude_core_department_sortable_columns' );
add_action( 'pre_get_posts', 'mude_core_department_sort_list' );
add_filter( 'post_row_actions', 'mude_core_department_row_actions', 10, 2 );
add_filter( 'display_post_states', 'mude_core_department_row_states', 10, 2 );
add_filter( 'disable_months_dropdown', 'mude_core_department_no_month_filter', 10, 2 );

/**
 * Returns the published departments in their order. Equal order numbers: oldest entry first.
 *
 * @return array<int,array{id:int,name:array{id:string,de:string,en:string},chair:string,members:string[]}>
 */
function mude_core_departments(): array {
	$entries = get_posts(
		array(
			'post_type'   => 'mude_department',
			'post_status' => 'publish',
			'numberposts' => -1,
			'orderby'     => array(
				'menu_order' => 'ASC',
				'ID'         => 'ASC',
			),
		)
	);

	$list = array();
	foreach ( $entries as $post ) {
		$name = get_post_meta( $post->ID, 'mude_name', true );
		if ( ! mude_core_text_complete( $name ) ) {
			continue;
		}
		$list[] = array(
			'id'      => $post->ID,
			'name'    => $name,
			'chair'   => (string) get_post_meta( $post->ID, 'mude_chair', true ),
			'members' => mude_core_department_members( $post->ID ),
		);
	}
	return $list;
}

/**
 * Returns the stored members of one department.
 *
 * @param int $id Post ID.
 * @return string[]
 */
function mude_core_department_members( int $id ): array {
	$members = get_post_meta( $id, 'mude_members', true );
	return is_array( $members ) ? $members : array();
}

/**
 * Registers the content type and its meta.
 */
function mude_core_department_register(): void {
	register_post_type(
		'mude_department',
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
			'register_meta_box_cb' => 'mude_core_department_meta_boxes',
		)
	);

	$meta = array(
		// Wrapped, because WordPress passes the meta key as second argument.
		'mude_name'    => array( 'object', static fn( $value ) => mude_core_sanitize_text( $value ) ),
		'mude_chair'   => array( 'string', 'sanitize_text_field' ),
		'mude_members' => array( 'array', 'mude_core_department_sanitize_members' ),
	);
	foreach ( $meta as $key => list( $value_type, $sanitizer ) ) {
		register_post_meta(
			'mude_department',
			$key,
			array(
				'type'              => $value_type,
				'single'            => true,
				'sanitize_callback' => $sanitizer,
			)
		);
	}
}

/**
 * Turns the textarea text, or a list, into a clean list with one name per item.
 *
 * Splits at line breaks only: a comma belongs to an academic title.
 *
 * @param mixed $input Unslashed text or list of strings.
 * @return string[]
 */
function mude_core_department_sanitize_members( $input ): array {
	if ( is_array( $input ) ) {
		$input = implode( "\n", array_filter( $input, 'is_string' ) );
	}
	$lines = preg_split( '/\R/u', sanitize_textarea_field( $input ) );
	return array_values( array_filter( array_map( 'sanitize_text_field', $lines ), 'strlen' ) );
}

/**
 * Adds the form to the edit screen.
 */
function mude_core_department_meta_boxes(): void {
	remove_meta_box( 'slugdiv', 'mude_department', 'normal' );
	add_meta_box( 'mude-department', 'Data majelis', 'mude_core_department_form', 'mude_department', 'normal', 'high' );
}

/**
 * Prints the form.
 *
 * @param WP_Post $post Department.
 */
function mude_core_department_form( WP_Post $post ): void {
	$name   = get_post_meta( $post->ID, 'mude_name', true );
	$order = 'auto-draft' === $post->post_status ? mude_core_department_next_order() : $post->menu_order;

	wp_nonce_field( 'mude_department_' . $post->ID, 'mude_department_nonce', false );

	echo '<p class="description">Isi nama dalam ketiga bahasa. Majelis baru bisa terbit setelah ketiganya lengkap.</p>';
	mude_core_input_text( 'mude_department[name]', 'Nama majelis', is_array( $name ) ? $name : array() );
	?>
	<p>
		<label for="mude-department-chair">Ketua (boleh kosong)</label><br>
		<input type="text" class="widefat" id="mude-department-chair" name="mude_department[chair]" aria-describedby="mude-department-chair-hint" value="<?php echo esc_attr( get_post_meta( $post->ID, 'mude_chair', true ) ); ?>">
		<span class="description" id="mude-department-chair-hint">Jika kosong, situs menampilkan “Belum diisi”.</span>
	</p>
	<p>
		<label for="mude-department-members">Anggota (boleh kosong)</label><br>
		<textarea class="widefat" rows="8" id="mude-department-members" name="mude_department[members]" aria-describedby="mude-department-members-hint"><?php echo esc_textarea( implode( "\n", mude_core_department_members( $post->ID ) ) ); ?></textarea>
		<span class="description" id="mude-department-members-hint">Tulis satu nama per baris. Gelar dengan koma boleh ditulis di baris yang sama.</span>
	</p>
	<p>
		<label for="mude-department-order">Urutan tampil</label><br>
		<input type="number" class="small-text" min="0" step="1" required id="mude-department-order" name="menu_order" aria-describedby="mude-department-order-hint" value="<?php echo esc_attr( $order ); ?>">
		<span class="description" id="mude-department-order-hint">Angka terkecil tampil paling atas.</span>
	</p>
	<?php
}

/**
 * Returns the order number that puts a new department last.
 */
function mude_core_department_next_order(): int {
	$last = get_posts(
		array(
			'post_type'   => 'mude_department',
			'post_status' => array( 'publish', 'future', 'private', 'pending', 'draft' ),
			'numberposts' => 1,
			'orderby'     => 'menu_order',
			'order'       => 'DESC',
		)
	);
	return $last ? $last[0]->menu_order + 1 : 1;
}

/**
 * Returns the submitted form of one department, or null when this request holds no valid one.
 *
 * @param int $id Post ID.
 */
function mude_core_department_submission( int $id ): ?array {
	if ( ! is_string( $_POST['mude_department_nonce'] ?? null ) || ! is_array( $_POST['mude_department'] ?? null ) ) {
		return null;
	}
	if ( ! wp_verify_nonce( sanitize_key( $_POST['mude_department_nonce'] ), 'mude_department_' . $id ) ) {
		return null;
	}
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $id ) ) {
		return null;
	}
	// Sanitized by the callbacks in register_post_meta().
	return wp_unslash( $_POST['mude_department'] );
}

/**
 * Derives the title from the Indonesian name and keeps an incomplete department unpublished.
 *
 * Runs for every write (form, bulk edit, import), before the entry reaches the database.
 *
 * @param array $data    Slashed post data.
 * @param array $postarr Slashed input of wp_insert_post().
 */
function mude_core_department_prepare_data( array $data, array $postarr ): array {
	if ( 'mude_department' !== $data['post_type'] || in_array( $data['post_status'], array( 'auto-draft', 'trash' ), true ) ) {
		return $data;
	}

	$id       = (int) ( $postarr['ID'] ?? 0 );
	$submission  = mude_core_department_submission( $id );
	$meta_name = $postarr['meta_input']['mude_name'] ?? null;
	if ( null !== $submission ) {
		$name = $submission['name'] ?? array();
	} elseif ( null !== $meta_name ) {
		$name = wp_unslash( $meta_name );
	} else {
		$name = get_post_meta( $id, 'mude_name', true );
	}
	$name = mude_core_sanitize_text( $name );

	$data['post_title'] = wp_slash( $name['id'] );
	if ( ! mude_core_text_complete( $name ) && in_array( $data['post_status'], array( 'publish', 'future', 'private' ), true ) ) {
		$data['post_status'] = 'draft';
	}
	return $data;
}

/**
 * Saves the fields of the form. WordPress itself saves `menu_order`.
 *
 * @param int $id Post ID.
 */
function mude_core_department_save( int $id ): void {
	$submission = mude_core_department_submission( $id );
	if ( null === $submission ) {
		return;
	}
	update_post_meta( $id, 'mude_name', wp_slash( $submission['name'] ?? array() ) );
	update_post_meta( $id, 'mude_chair', wp_slash( $submission['chair'] ?? '' ) );
	update_post_meta( $id, 'mude_members', wp_slash( $submission['members'] ?? '' ) );
}

/**
 * Tells whether a department is a draft because its name is incomplete.
 *
 * @param WP_Post|null $post Post.
 */
function mude_core_department_held_back( ?WP_Post $post ): bool {
	return $post && 'mude_department' === $post->post_type && 'draft' === $post->post_status
		&& ! mude_core_text_complete( get_post_meta( $post->ID, 'mude_name', true ) );
}

/**
 * Replaces the message "published" when the department became a draft.
 *
 * @param string $location Redirect URL.
 * @param int    $id     Post ID.
 */
function mude_core_department_draft_message( $location, $id ) {
	return mude_core_department_held_back( get_post( $id ) ) ? add_query_arg( 'message', 10, $location ) : $location;
}

/**
 * Explains on the edit screen why the department is not published.
 */
function mude_core_department_notice(): void {
	$post = 'post' === get_current_screen()->base ? get_post() : null;
	if ( ! mude_core_department_held_back( $post ) ) {
		return;
	}
	$name   = mude_core_sanitize_text( get_post_meta( $post->ID, 'mude_name', true ) );
	$missing = array_intersect_key( mude_core_languages(), array_filter( $name, static fn( $content ) => '' === $content ) );
	wp_admin_notice(
		sprintf(
			'<strong>Majelis ini belum terbit.</strong> Nama belum diisi dalam bahasa: %s. Data disimpan sebagai konsep dan tidak tampil di situs. Lengkapi nama, lalu terbitkan.',
			esc_html( implode( ', ', $missing ) )
		),
		array( 'type' => 'error' )
	);
}

/**
 * Sets the messages shown after saving. The keys are fixed by WordPress.
 *
 * @param array $messages Messages per post type.
 */
function mude_core_department_messages( $messages ) {
	$messages['mude_department'] = array(
		0  => '',
		1  => 'Majelis diperbarui.',
		4  => 'Majelis diperbarui.',
		6  => 'Majelis diterbitkan.',
		7  => 'Majelis disimpan.',
		8  => 'Majelis dikirim untuk ditinjau.',
		9  => 'Majelis dijadwalkan.',
		10 => 'Konsep majelis disimpan.',
	);
	return $messages;
}

/**
 * Sets the columns of the admin list.
 *
 * @param array $columns Default columns.
 */
function mude_core_department_columns( $columns ) {
	return array(
		'cb'      => $columns['cb'],
		'title'   => 'Nama',
		'chair'   => 'Ketua',
		'members' => 'Jumlah anggota',
		'order'  => 'Urutan tampil',
	);
}

/**
 * Prints one cell of the admin list.
 *
 * @param string $columns Column key.
 * @param int    $id    Post ID.
 */
function mude_core_department_column_content( $columns, $id ): void {
	if ( 'chair' === $columns ) {
		$chair = (string) get_post_meta( $id, 'mude_chair', true );
		echo esc_html( '' === $chair ? 'Belum diisi' : $chair );
	} elseif ( 'members' === $columns ) {
		echo count( mude_core_department_members( $id ) );
	} elseif ( 'order' === $columns ) {
		echo (int) get_post_field( 'menu_order', $id );
	}
}

/**
 * Makes the order column sortable and marks it as the initial sorting.
 *
 * @param array $columns Sortable columns.
 */
function mude_core_department_sortable_columns( $columns ) {
	$columns['order'] = array( 'menu_order', false, 'Urutan tampil', 'Diurutkan menurut urutan tampil.', 'asc' );
	return $columns;
}

/**
 * Sorts the admin list like the site: by order, then by ID.
 *
 * @param WP_Query $query Query.
 */
function mude_core_department_sort_list( WP_Query $query ): void {
	if ( ! is_admin() || ! $query->is_main_query() || 'mude_department' !== $query->get( 'post_type' ) ) {
		return;
	}
	// Read from the URL: WordPress sorts its draft view by date without being asked.
	$requested = $_GET['orderby'] ?? ''; // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
	if ( '' !== $requested && 'menu_order' !== $requested ) {
		return;
	}
	$direction = 'menu_order' === $requested && 'DESC' === strtoupper( (string) $query->get( 'order' ) ) ? 'DESC' : 'ASC';
	$query->set(
		'orderby',
		array(
			'menu_order' => $direction,
			'ID'         => $direction,
		)
	);
}

/**
 * Removes Quick Edit, which offers only fields without a use here (slug, password, date).
 *
 * @param array   $actions Row actions.
 * @param WP_Post $post  Post.
 */
function mude_core_department_row_actions( $actions, $post ) {
	if ( 'mude_department' === $post->post_type ) {
		unset( $actions['inline hide-if-no-js'] );
	}
	return $actions;
}

/**
 * Shows in the admin list why a draft cannot be published.
 *
 * @param array   $states States.
 * @param WP_Post $post    Post.
 */
function mude_core_department_row_states( $states, $post ) {
	if ( mude_core_department_held_back( $post ) ) {
		$states['mude_name'] = 'Nama belum lengkap';
	}
	return $states;
}

/**
 * Hides the month filter, because departments have no date.
 *
 * @param bool   $hide Whether to hide it.
 * @param string $value_type    Post type.
 */
function mude_core_department_no_month_filter( $hide, $value_type ) {
	return 'mude_department' === $value_type ? true : $hide;
}

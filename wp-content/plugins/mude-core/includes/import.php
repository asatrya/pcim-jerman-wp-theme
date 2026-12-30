<?php
/**
 * One-time import of the initial content: Alat > Impor isi awal.
 *
 * Every entry has a stable key. The key is in the option mude_import (key => post ID) and in the
 * post meta mude_import. The option remembers entries that were later deleted for good, so they
 * do not come back. The meta recognises an entry when the run stopped before the option was written.
 * The key 'done' marks a complete import: after it, nothing is created anymore.
 */

defined( 'ABSPATH' ) || exit;

// Well below the usual limits of shared hosting and its web server. One photo takes a few seconds.
const MUDE_CORE_IMPORT_TIME_LIMIT = 20;
const MUDE_CORE_IMPORT_LOCK       = 'mude_core_import';

add_action( 'admin_menu', 'mude_core_import_menu' );
add_action( 'admin_post_mude_core_import', 'mude_core_import_handle' );
add_action( 'admin_notices', 'mude_core_import_warning' );

/**
 * Adds the screen. Only administrators have manage_options.
 */
function mude_core_import_menu(): void {
	add_management_page( 'Impor isi awal', 'Impor isi awal', 'manage_options', 'mude_import', 'mude_core_import_screen' );
}

/**
 * Returns the seed data of data/seed.json, or null when it cannot be read.
 */
function mude_core_import_data(): ?array {
	static $data = null;
	if ( null === $data ) {
		$file = MUDE_CORE_DIR . '/data/seed.json';
		$seed    = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null;
		$data   = isset( $seed['term_of_office'], $seed['board'], $seed['departments'], $seed['photos'] ) ? $seed : null;
	}
	return $data;
}

/**
 * Returns the pages that the theme offers, grouped by page key and language.
 *
 * @return array<string,array<string,array>> Empty when the theme offers none or the list is incomplete.
 */
function mude_core_import_page_list(): array {
	$pages = array();
	foreach ( (array) apply_filters( 'mude_core_initial_pages', array() ) as $entry ) {
		foreach ( array( 'key', 'language', 'title', 'slug', 'content' ) as $part ) {
			if ( ! is_string( $entry[ $part ] ?? null ) || '' === $entry[ $part ] ) {
				return array();
			}
		}
		$pages[ $entry['key'] ][ $entry['language'] ] = $entry;
	}
	foreach ( $pages as $per_language ) {
		if ( array_diff_key( mude_core_languages(), $per_language ) ) {
			return array();
		}
	}
	return isset( $pages['home'] ) ? $pages : array();
}

/**
 * Returns what earlier runs have recorded.
 *
 * @return array<string,int> Key => post ID, 0 for a step without a post.
 */
function mude_core_import_records(): array {
	$records = get_option( 'mude_import' );
	return is_array( $records ) ? $records : array();
}

/**
 * Records that one step is done.
 *
 * @param string $key Stable key.
 * @param int    $id    Post ID or 0.
 */
function mude_core_import_record( string $key, int $id ): void {
	$records           = mude_core_import_records();
	$records[ $key ] = $id;
	update_option( 'mude_import', $records, false );
}

/**
 * Returns the post of an imported entry in any status, also in the trash.
 *
 * @param string $key Stable key.
 * @param string $post_type Post type.
 * @return int Post ID, 0 when there is none.
 */
function mude_core_import_find( string $key, string $post_type ): int {
	$found = get_posts(
		array(
			'post_type'   => $post_type,
			'post_status' => array_values( get_post_stati() ),
			'meta_key'    => 'mude_import', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_value'  => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			'numberposts' => 1,
			'fields'      => 'ids',
			'lang'        => '', // All languages: Polylang would otherwise filter by the admin language.
		)
	);
	return $found ? (int) $found[0] : 0;
}

/**
 * Returns the post ID of a step that is done, or null when it is still to do. Changes nothing.
 *
 * @param string $key Stable key.
 * @param string $post_type Post type, '' for a step without a post.
 */
function mude_core_import_imported( string $key, string $post_type ): ?int {
	$records = mude_core_import_records();
	if ( isset( $records[ $key ] ) ) {
		return (int) $records[ $key ];
	}
	$id = '' === $post_type ? 0 : mude_core_import_find( $key, $post_type );
	return $id ? $id : null;
}

/**
 * Checks everything that must be right before the first write.
 *
 * @return string[] What the administrator has to do, as safe HTML. Empty when the import can run.
 */
function mude_core_import_check(): array {
	$problems = array();

	$data = mude_core_import_data();
	if ( ! $data ) {
		$problems[] = 'Data isi awal tidak ditemukan di plugin. Unggah ulang berkas ZIP plugin Mude Core.';
	} else {
		$missing = array_filter(
			array_column( $data['photos'], 'file' ),
			static fn( $file ) => ! is_readable( MUDE_CORE_DIR . "/data/gallery/$file" )
		);
		if ( $missing ) {
			$problems[] = sprintf(
				'%d foto galeri tidak ditemukan di plugin, misalnya %s. Unggah ulang berkas ZIP plugin Mude Core.',
				count( $missing ),
				esc_html( reset( $missing ) )
			);
		}
	}

	if ( ! wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) ) ) {
		$problems[] = 'Server ini tidak bisa mengolah gambar WebP, jadi foto galeri tidak bisa diimpor. Minta penyedia hosting mengaktifkan dukungan WebP (Imagick atau GD).';
	}
	$uploads = wp_upload_dir();
	if ( ! empty( $uploads['error'] ) ) {
		$problems[] = 'Folder unggahan tidak bisa ditulis: ' . esc_html( $uploads['error'] );
	}

	$problems = array_merge( $problems, mude_core_import_check_languages() );

	$pages = mude_core_import_page_list();
	if ( ! $pages ) {
		$problems[] = 'Aktifkan tema Mude (Tampilan > Tema). Tema itu menyediakan isi halaman.';
	}
	foreach ( $pages as $key => $per_language ) {
		foreach ( $per_language as $language => $entry ) {
			// The rule of WordPress itself, so that no page can silently get an address such as tentang-2.
			if ( null !== mude_core_import_imported( "page:$key:$language", 'page' )
				|| wp_unique_post_slug( $entry['slug'], 0, 'publish', 'page', 0 ) === $entry['slug'] ) {
				continue;
			}
			$problems[] = mude_core_import_slug_message( $entry );
		}
	}
	return $problems;
}

/**
 * Checks the settings that give the addresses /, /de/ and /en/ (ADR-005).
 *
 * The box for the front page address counts only after the import has set the front page:
 * Polylang offers it only with a static front page, so the import ticks it itself.
 *
 * @return string[] What the administrator has to do, as safe HTML. Empty when all is right.
 */
function mude_core_import_check_languages(): array {
	if ( ! function_exists( 'PLL' ) || ! function_exists( 'pll_languages_list' ) || ! function_exists( 'pll_set_post_language' ) || ! function_exists( 'pll_save_post_translations' ) ) {
		return array( 'Pasang dan aktifkan plugin Polylang (menu Plugin).' );
	}
	$problems = array();

	$permalink = (string) get_option( 'permalink_structure' );
	if ( '' === $permalink || str_contains( $permalink, 'index.php' ) ) {
		$problems[] = sprintf(
			'Buka <a href="%s">Pengaturan &gt; Permalink</a>, pilih struktur "Nama tulisan" (Post name), lalu simpan.',
			esc_url( admin_url( 'options-permalink.php' ) )
		);
	}

	$list = sprintf( '<a href="%s">Languages &gt; Languages</a>', esc_url( admin_url( 'admin.php?page=mlang' ) ) );
	$lacking = array_diff( array_keys( mude_core_languages() ), pll_languages_list() );
	if ( $lacking ) {
		$problems[] = sprintf( 'Tambahkan bahasa berikut di %s, dengan kode yang sama persis: %s.', $list, esc_html( implode( ', ', $lacking ) ) );
	} elseif ( 'id' !== pll_default_language() ) {
		$problems[] = "Jadikan bahasa Indonesia (id) bahasa utama di $list.";
	}

	$options  = PLL()->options;
	$change  = array();
	$front = isset( mude_core_import_records()['front-page'] );
	if ( 1 !== (int) $options['force_lang'] ) {
		$change[] = 'pilih "The language is set from the directory name in pretty permalinks"';
	}
	if ( ! $options['hide_default'] ) {
		$change[] = 'centang "Hide URL language information for default language"';
	}
	if ( ! $options['rewrite'] ) {
		$change[] = 'pilih "Remove /language/ in pretty permalinks"';
	}
	if ( $front && ! $options['redirect_lang'] ) {
		$change[] = 'centang "The front page URL contains the language code instead of the page name or page id"';
	}

	$settings = sprintf( '<a href="%s">Languages &gt; Settings</a>', esc_url( admin_url( 'admin.php?page=mlang_settings' ) ) );
	foreach ( $change as $entry ) {
		$problems[] = sprintf( 'Di %s, bagian "URL modifications": %s, lalu simpan.', $settings, esc_html( $entry ) );
	}
	if ( $options['browser'] ) {
		$problems[] = sprintf( 'Di %s, matikan (Deactivate) "Detect browser language".', $settings );
	}
	return $problems;
}

/**
 * Keeps a wrong setting visible after the import: the public addresses would change without a sign.
 */
function mude_core_import_warning(): void {
	$records = mude_core_import_records();
	if ( ! current_user_can( 'manage_options' ) || ! isset( $records['front-page'] ) ) {
		return;
	}
	// Until the import is complete, its screen lists the same problems itself.
	if ( ! isset( $records['done'] ) && 'tools_page_mude_import' === get_current_screen()?->id ) {
		return;
	}
	$problems = mude_core_import_check_languages();
	if ( ! $problems ) {
		return;
	}
	echo '<div class="notice notice-error"><p><strong>Alamat bahasa situs (/, /de/, /en/) tidak diatur dengan benar.</strong> Perbaiki:</p><ul class="ul-disc">';
	foreach ( $problems as $entry ) {
		echo '<li>' . wp_kses_post( $entry ) . '</li>';
	}
	echo '</ul></div>';
}

/**
 * Says who holds the address of a page and how to free it.
 *
 * @param array $entry Page of the theme.
 * @return string Safe HTML.
 */
function mude_core_import_slug_message( array $entry ): string {
	$holders = get_posts(
		array(
			'post_type'     => array( 'page', 'attachment' ),
			'post_status'   => array_values( get_post_stati() ),
			'post_name__in' => array( $entry['slug'] ),
			'post_parent'   => 0,
			'numberposts'   => -1,
			'lang'          => '',
		)
	);

	$prefix = sprintf(
		'Alamat <code>%s</code> untuk halaman %s (%s)',
		esc_html( $entry['slug'] ),
		esc_html( $entry['title'] ),
		esc_html( mude_core_languages()[ $entry['language'] ] ?? $entry['language'] )
	);
	if ( ! $holders ) {
		return $prefix . ' tidak bisa dipakai di situs ini. Periksa plugin lain yang mengatur alamat halaman.';
	}

	$list = array();
	foreach ( $holders as $post ) {
		$media    = 'attachment' === $post->post_type;
		$status   = get_post_status_object( $post->post_status );
		$list[] = sprintf(
			'%s <a href="%s">%s</a> (ID %d%s). %s',
			$media ? 'berkas media' : 'halaman',
			esc_url( (string) get_edit_post_link( $post->ID, 'raw' ) ),
			esc_html( '' !== $post->post_title ? $post->post_title : '(tanpa judul)' ),
			$post->ID,
			$media || ! $status ? '' : ', status: ' . esc_html( $status->label ),
			$media
				? 'Ubah slugnya: buka berkas itu, centang Slug di Opsi Layar, ganti, lalu simpan.'
				: sprintf( 'Ubah slugnya di Halaman > Semua Halaman > Edit Cepat, misalnya menjadi <code>%s-lama</code>.', esc_html( $entry['slug'] ) )
		);
	}
	return $prefix . ' sudah dipakai oleh ' . implode( ' Juga oleh ', $list );
}

/**
 * Returns every step of the import, in the order of execution.
 *
 * Fast steps come first and photos last, so that a run that stops early leaves a usable site.
 *
 * @return array<string,array{group:string,label:string,kind:string,create:callable}> Key => step. 'create' returns a post ID, 0, or WP_Error. Pages also hold 'slug'.
 */
function mude_core_import_steps(): array {
	$data    = mude_core_import_data();
	$pages = mude_core_import_page_list();
	$steps = array();

	foreach ( $pages as $key => $per_language ) {
		foreach ( $per_language as $language => $entry ) {
			$steps[ "page:$key:$language" ] = array(
				'group'  => 'Halaman',
				'label' => sprintf( '%s (%s), alamat %s', $entry['title'], mude_core_languages()[ $language ] ?? $language, $entry['slug'] ),
				'type' => 'page',
				'slug'  => $entry['slug'],
				'create'  => static fn() => mude_core_import_create_page( $entry ),
			);
		}
	}
	foreach ( $pages as $key => $per_language ) {
		$steps[ "translation:$key" ] = array(
			'group'  => 'Tautan terjemahan',
			'label' => $per_language['id']['title'],
			'type' => '',
			'create'  => static fn() => mude_core_import_link_translations( $key, array_keys( $per_language ) ),
		);
	}
	$steps['front-page'] = array(
		'group'  => 'Pengaturan',
		'label' => 'Halaman depan statis: Beranda (/, /de/, /en/)',
		'type' => '',
		'create'  => 'mude_core_import_front_page',
	);
	$steps['term-of-office']  = array(
		'group'  => 'Pengaturan',
		'label' => 'Masa khidmat ' . $data['term_of_office'] . ' (hanya jika belum diisi)',
		'type' => '',
		'create'  => static fn() => mude_core_import_term( $data['term_of_office'] ),
	);

	foreach ( $data['board'] as $i => $person ) {
		$key             = 'member:' . $person['name'];
		$steps[ $key ] = array(
			'group'  => 'Pengurus',
			'label' => $person['name'],
			'type' => 'mude_board_member',
			'create'  => static fn() => mude_core_import_insert(
				$key,
				'mude_board_member',
				array(
					'post_title' => $person['name'],
					'menu_order' => $i + 1,
				),
				array( 'mude_positions' => $person['positions'] )
			),
		);
	}
	foreach ( $data['departments'] as $i => $department ) {
		$key             = 'department:' . $department['name']['id'];
		$steps[ $key ] = array(
			'group'  => 'Majelis',
			'label' => $department['name']['id'],
			'type' => 'mude_department',
			'create'  => static fn() => mude_core_import_insert(
				$key,
				'mude_department',
				array( 'menu_order' => $i + 1 ),
				array(
					'mude_name'    => $department['name'],
					'mude_chair'   => $department['chair'],
					'mude_members' => $department['members'],
				)
			),
		);
	}
	// In ascending file name order: among equal dates the site shows the newest entry first.
	foreach ( $data['photos'] as $photo ) {
		$steps[ 'photo:' . $photo['file'] ] = array(
			'group'  => 'Foto galeri',
			'label' => $photo['file'] . ': ' . $photo['caption']['id'],
			'type' => 'mude_photo',
			'create'  => static fn() => mude_core_import_create_photo( $photo ),
		);
	}
	return $steps;
}

/**
 * Creates one published entry that carries its key.
 *
 * @param string $key Stable key.
 * @param string $post_type Post type.
 * @param array  $fields Post fields, unslashed.
 * @param array  $meta  Meta values, unslashed.
 * @return int|WP_Error
 */
function mude_core_import_insert( string $key, string $post_type, array $fields, array $meta ) {
	return wp_insert_post(
		wp_slash(
			$fields + array(
				'post_type'   => $post_type,
				'post_status' => 'publish',
				'meta_input'  => array( 'mude_import' => $key ) + $meta,
			)
		),
		true
	);
}

/**
 * Creates one page in its language.
 *
 * @param array $entry Page of the theme.
 * @return int|WP_Error
 */
function mude_core_import_create_page( array $entry ) {
	$id = mude_core_import_insert(
		"page:{$entry['key']}:{$entry['language']}",
		'page',
		array(
			'post_title'     => $entry['title'],
			'post_name'      => $entry['slug'],
			'post_content'   => $entry['content'],
			'comment_status' => 'closed',
			'ping_status'    => 'closed',
		),
		array( 'mude_page_key' => $entry['key'] )
	);
	if ( ! is_wp_error( $id ) ) {
		pll_set_post_language( $id, $entry['language'] );
	}
	return $id;
}

/**
 * Links the pages of one key as translations of each other.
 *
 * @param string   $key  Page key.
 * @param string[] $language Language codes.
 */
function mude_core_import_link_translations( string $key, array $language ): int {
	$translations = array();
	foreach ( $language as $code ) {
		$id = (int) mude_core_import_imported( "page:$key:$code", 'page' );
		if ( $id && 'page' === get_post_type( $id ) ) {
			// Again, in case an earlier run stopped between creating the page and this call.
			pll_set_post_language( $id, $code );
			$translations[ $code ] = $id;
		}
	}
	if ( count( $translations ) > 1 ) {
		pll_save_post_translations( $translations );
	}
	return 0;
}

/**
 * Makes the Indonesian Beranda the front page. Polylang serves its translations at /de/ and /en/.
 */
function mude_core_import_front_page(): int {
	$id = (int) mude_core_import_imported( 'page:home:id', 'page' );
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
 * @param string $term Term such as 2025–2027.
 */
function mude_core_import_term( string $term ): int {
	if ( '' === mude_core_term() ) {
		$stored = get_option( 'mude_settings' );
		update_option( 'mude_settings', array( 'term_of_office' => $term ) + ( is_array( $stored ) ? $stored : array() ) );
	}
	return 0;
}

/**
 * Creates one gallery photo: the media file, then the entry.
 *
 * @param array $photo Seed data of the photo.
 * @return int|WP_Error
 */
function mude_core_import_create_photo( array $photo ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';

	$key  = 'attachment:' . $photo['file'];
	$image = mude_core_import_find( $key, 'attachment' );
	if ( $image ) {
		// The earlier run stopped here, perhaps before all sizes were made.
		wp_update_image_subsizes( $image );
	} else {
		// WordPress moves the file it gets, so it gets a copy.
		$temp_copy = wp_tempnam( $photo['file'] );
		if ( ! copy( MUDE_CORE_DIR . '/data/gallery/' . $photo['file'], $temp_copy ) ) {
			wp_delete_file( $temp_copy );
			return new WP_Error( 'mude_import_copy', 'Berkas foto tidak bisa disalin ke folder sementara.' );
		}
		$image = media_handle_sideload(
			array(
				'name'     => $photo['file'],
				'tmp_name' => $temp_copy,
			),
			0,
			null,
			wp_slash(
				array(
					'post_title' => $photo['caption']['id'],
					'meta_input' => array( 'mude_import' => $key ),
				)
			)
		);
		if ( is_wp_error( $image ) ) {
			wp_delete_file( $temp_copy );
			return $image;
		}
	}
	return mude_core_import_insert(
		'photo:' . $photo['file'],
		'mude_photo',
		array(),
		array(
			'mude_date'    => $photo['date'],
			'mude_caption' => $photo['caption'],
			'_thumbnail_id'   => $image,
		)
	);
}

/**
 * Runs as many steps as fit into the time budget.
 *
 * It stops at the first failure: a photo that came later would get a wrong place in the gallery.
 *
 * @return array{created:array<string,string[]>,errors:string[],remaining:int,blocked:bool}
 */
function mude_core_import_run(): array {
	$result = array(
		'created'    => array(),
		'errors'     => array(),
		'remaining'      => 0,
		'blocked' => false,
	);
	if ( isset( mude_core_import_records()['done'] ) ) {
		return $result;
	}
	if ( mude_core_import_check() ) {
		$result['blocked'] = true;
		return $result;
	}

	ignore_user_abort( true );
	$php_limit  = (int) ini_get( 'max_execution_time' );
	$extend = $php_limit > 0 && function_exists( 'set_time_limit' );
	// Without set_time_limit() the whole run must fit into the limit of PHP.
	$time_budget      = (float) apply_filters(
		'mude_core_import_time_limit',
		$php_limit > 0 && ! $extend ? min( MUDE_CORE_IMPORT_TIME_LIMIT, $php_limit / 2 ) : MUDE_CORE_IMPORT_TIME_LIMIT
	);
	$started      = microtime( true );
	$steps    = mude_core_import_steps();
	$done    = 0;
	$created_now       = 0;

	foreach ( $steps as $key => $entry ) {
		$id = mude_core_import_imported( $key, $entry['type'] );
		if ( null !== $id ) {
			mude_core_import_record( $key, $id );
			++$done;
			continue;
		}
		// At least one step per run, so that every run makes progress.
		if ( $created_now && microtime( true ) - $started >= $time_budget ) {
			break;
		}
		if ( $extend ) {
			// Fresh time for each step.
			set_time_limit( $php_limit );
		}
		$id = $entry['create']();
		if ( is_wp_error( $id ) ) {
			$result['errors'][] = sprintf( '%s: %s. Langkah ini gagal: %s', $entry['group'], $entry['label'], $id->get_error_message() );
			break;
		}
		mude_core_import_record( $key, $id );
		++$done;
		++$created_now;
		$result['created'][ $entry['group'] ][] = $entry['label'];
		if ( $id && 'publish' !== get_post_status( $id ) ) {
			$result['errors'][] = sprintf( '%s: %s tersimpan sebagai konsep, belum terbit. Periksa dan terbitkan.', $entry['group'], $entry['label'] );
		}
		if ( isset( $entry['slug'] ) && get_post_field( 'post_name', $id ) !== $entry['slug'] ) {
			$result['errors'][] = sprintf( 'Halaman %s mendapat alamat lain, yaitu %s. Periksa halaman itu.', $entry['label'], get_post_field( 'post_name', $id ) );
		}
	}

	$result['remaining'] = count( $steps ) - $done;
	if ( ! $result['remaining'] ) {
		mude_core_import_record( 'done', 0 );
	}
	return $result;
}

/**
 * Handles the button.
 */
function mude_core_import_handle(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Hanya administrator yang boleh mengimpor isi awal.', '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'mude_core_import' );

	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
	// Two runs at the same time would create everything twice. The lock expires if PHP is killed.
	if ( ! WP_Upgrader::create_lock( MUDE_CORE_IMPORT_LOCK, 2 * MINUTE_IN_SECONDS ) ) {
		wp_die( 'Impor sedang berjalan. Tunggu dua menit, lalu coba lagi.', '', array( 'response' => 409, 'back_link' => true ) );
	}
	// Also runs after a fatal error, such as the time limit.
	register_shutdown_function( array( 'WP_Upgrader', 'release_lock' ), MUDE_CORE_IMPORT_LOCK );

	set_transient( 'mude_core_import_result_' . get_current_user_id(), mude_core_import_run(), 10 * MINUTE_IN_SECONDS );

	wp_safe_redirect( admin_url( 'tools.php?page=mude_import' ) );
	exit;
}

/**
 * Prints the screen: the result of the last run, what blocks the import, and the button.
 */
function mude_core_import_screen(): void {
	$result_key = 'mude_core_import_result_' . get_current_user_id();
	$result      = get_transient( $result_key );
	delete_transient( $result_key );

	$records = mude_core_import_records();
	$done = isset( $records['done'] );
	$problems = $done ? array() : mude_core_import_check();
	?>
	<div class="wrap">
		<h1>Impor isi awal</h1>
		<p>Tombol ini memasukkan isi awal situs: halaman dalam tiga bahasa, halaman depan, pengurus, majelis, masa khidmat dan foto galeri. Isi yang sudah pernah diimpor tidak diubah dan tidak dibuat ulang, juga jika sudah Anda ubah atau hapus. Data hukum tidak diisi.</p>
		<p>Impor juga mengaktifkan pengaturan Polylang "The front page URL contains the language code instead of the page name or page id", supaya halaman depan beralamat /de/ dan /en/.</p>
		<?php
		if ( is_array( $result ) ) {
			mude_core_import_show_result( $result );
		}
		if ( $done ) {
			echo '<div class="notice notice-info inline"><p>Isi awal sudah diimpor seluruhnya. Perubahan selanjutnya dilakukan lewat menu Halaman, Pengurus, Majelis dan Galeri.</p></div>';
		} elseif ( $problems ) {
			echo '<div class="notice notice-error inline"><p><strong>Impor belum bisa dijalankan. Tidak ada yang diubah.</strong> Lakukan dulu:</p><ul class="ul-disc">';
			foreach ( $problems as $entry ) {
				echo '<li>' . wp_kses_post( $entry ) . '</li>';
			}
			echo '</ul></div>';
		} elseif ( $records ) {
			$steps = mude_core_import_steps();
			printf(
				'<div class="notice notice-warning inline"><p><strong>Impor belum selesai:</strong> %d dari %d langkah. Tekan tombol di bawah untuk melanjutkan.</p></div>',
				count( array_intersect_key( $records, $steps ) ),
				count( $steps )
			);
		}
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="mude_core_import">
			<?php
			wp_nonce_field( 'mude_core_import' );
			submit_button( 'Impor isi awal', 'primary', 'submit', true, $problems ? array( 'disabled' => 'disabled' ) : null );
			?>
		</form>
		<p class="description">Foto perlu waktu. Jika impor belum selesai atau halaman berhenti dengan galat, buka lagi layar ini dan tekan tombol itu sekali lagi.</p>
	</div>
	<?php
}

/**
 * Prints the result list of one run.
 *
 * @param array $result As returned by mude_core_import_run().
 */
function mude_core_import_show_result( array $result ): void {
	echo '<h2>Hasil</h2>';
	foreach ( $result['errors'] as $errors ) {
		echo '<div class="notice notice-error inline"><p>' . esc_html( $errors ) . '</p></div>';
	}
	if ( $result['blocked'] ) {
		echo '<p>Tidak ada yang diubah.</p>';
		return;
	}
	if ( ! $result['created'] ) {
		if ( ! $result['errors'] ) {
			echo '<p>Tidak ada perubahan: semua isi sudah pernah diimpor.</p>';
		}
		return;
	}
	if ( $result['remaining'] ) {
		printf( '<p>Sebagian sudah diimpor. Masih ada %d langkah.</p>', (int) $result['remaining'] );
	} else {
		echo '<p>Impor selesai.</p>';
	}
	foreach ( $result['created'] as $group => $list ) {
		printf( '<h3>%s: %d</h3><ul class="ul-disc">', esc_html( $group ), count( $list ) );
		foreach ( $list as $label ) {
			echo '<li>' . esc_html( $label ) . '</li>';
		}
		echo '</ul>';
	}
}

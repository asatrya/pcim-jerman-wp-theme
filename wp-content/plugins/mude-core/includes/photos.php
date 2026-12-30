<?php
/**
 * Gallery photos, and the cleaning of every uploaded image.
 *
 * Content type `mude_photo`: the thumbnail is the image, the title is the Indonesian caption.
 * Meta: `mude_date` (YYYY-MM-DD), `mude_caption` (Text).
 */

defined( 'ABSPATH' ) || exit;

const MUDE_CORE_PHOTO_MAX_SIDE = 1400;
const MUDE_CORE_PHOTO_QUALITY      = 90;
// Largest picture in pixels. Beyond it, processing can take more than the 30 seconds a server often allows, and a
// request that runs out of time ends without a message. JPEG allows more, because it is decoded at a reduced size.
const MUDE_CORE_PHOTO_PIXELS = array(
	'JPEG' => 220000000,
	'PNG'  => 30000000,
	'WEBP' => 50000000,
	'HEIC' => 50000000,
);
// A progressive JPEG is held in memory in full, however small it is decoded.
const MUDE_CORE_PHOTO_PIXELS_PROGRESSIVE = 110000000;
const MUDE_CORE_PHOTO_PIXELS_GD         = 30000000;

add_action( 'init', 'mude_core_photo_register' );
add_action( 'after_setup_theme', 'mude_core_photo_thumbnail_support', 20 );
add_filter( 'wp_insert_post_data', 'mude_core_photo_prepare_data', 10, 2 );
add_action( 'save_post_mude_photo', 'mude_core_photo_save' );
add_action( 'admin_notices', 'mude_core_photo_notice' );
add_filter( 'post_updated_messages', 'mude_core_photo_messages' );
add_filter( 'manage_mude_photo_posts_columns', 'mude_core_photo_columns' );
add_action( 'manage_mude_photo_posts_custom_column', 'mude_core_photo_column_content', 10, 2 );
add_action( 'pre_get_posts', 'mude_core_photo_sort_list' );

add_filter( 'wp_handle_upload_prefilter', 'mude_core_photo_filter_upload' );
add_filter( 'wp_handle_sideload_prefilter', 'mude_core_photo_filter_upload' );
add_filter( 'wp_upload_bits', 'mude_core_photo_reject_bits' );
// Since WordPress 7.1 the block editor can make the image sizes in the browser, from the
// uncleaned file. Off, so that every image takes the same way through the server.
add_filter( 'wp_client_side_media_processing_enabled', '__return_false' );

/**
 * Returns the published photos, newest first. Equal dates: newest entry first.
 *
 * @return array<int,array{id:int,image_id:int,date:string,caption:array{id:string,de:string,en:string}}>
 */
function mude_core_photos(): array {
	$entries = get_posts(
		array(
			'post_type'   => 'mude_photo',
			'post_status' => 'publish',
			'numberposts' => -1,
			'meta_key'    => 'mude_date',
			'orderby'     => array(
				'meta_value' => 'DESC',
				'ID'         => 'DESC',
			),
		)
	);

	$list = array();
	foreach ( $entries as $post ) {
		$values = mude_core_photo_stored( $post->ID );
		// The image may have been deleted from the media library after publishing.
		if ( ! mude_core_photo_missing( $values ) ) {
			$list[] = array( 'id' => $post->ID ) + $values;
		}
	}
	return $list;
}

/**
 * Returns the stored values of one photo.
 *
 * @param int $id Post ID.
 * @return array{image_id:int,date:string,caption:array{id:string,de:string,en:string}}
 */
function mude_core_photo_stored( int $id ): array {
	return array(
		'image_id'  => (int) get_post_thumbnail_id( $id ),
		'date'    => mude_core_photo_sanitize_date( get_post_meta( $id, 'mude_date', true ) ),
		'caption' => mude_core_sanitize_text( get_post_meta( $id, 'mude_caption', true ) ),
	);
}

/**
 * Lists what a photo still needs before it can be published, in Indonesian.
 *
 * @param array $values Values as returned by mude_core_photo_stored().
 * @return string[] Empty when the photo is complete.
 */
function mude_core_photo_missing( array $values ): array {
	$lacking = array();
	if ( ! wp_attachment_is_image( $values['image_id'] ) ) {
		$lacking[] = 'gambar';
	}
	if ( '' === $values['date'] ) {
		$lacking[] = 'tanggal yang benar';
	}
	foreach ( mude_core_languages() as $code => $language ) {
		if ( '' === $values['caption'][ $code ] ) {
			$lacking[] = "keterangan ($language)";
		}
	}
	return $lacking;
}

/**
 * Returns a date as YYYY-MM-DD, or '' when it does not exist in the calendar.
 *
 * @param mixed $input Unslashed input.
 */
function mude_core_photo_sanitize_date( $input ): string {
	if ( ! is_string( $input ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/D', $input, $part ) ) {
		return '';
	}
	return checkdate( (int) $part[2], (int) $part[3], (int) $part[1] ) ? $input : '';
}

/**
 * Registers the content type.
 */
function mude_core_photo_register(): void {
	register_post_type(
		'mude_photo',
		array(
			'labels'               => array(
				'name'                  => 'Galeri',
				'singular_name'         => 'Foto',
				'add_new'               => 'Tambah Foto',
				'add_new_item'          => 'Tambah Foto',
				'edit_item'             => 'Ubah Foto',
				'search_items'          => 'Cari Foto',
				'not_found'             => 'Belum ada foto.',
				'not_found_in_trash'    => 'Tidak ada foto di tempat sampah.',
				'all_items'             => 'Semua Foto',
				'featured_image'        => 'Gambar',
				'set_featured_image'    => 'Pilih gambar',
				'remove_featured_image' => 'Hapus gambar',
				'use_featured_image'    => 'Pakai gambar ini',
			),
			'public'               => false,
			'show_ui'              => true,
			'menu_position'        => 23,
			'menu_icon'            => 'dashicons-format-gallery',
			'capability_type'      => 'page',
			'map_meta_cap'         => true,
			'supports'             => array( 'thumbnail' ),
			'rewrite'              => false,
			'query_var'            => false,
			'register_meta_box_cb' => 'mude_core_photo_meta_boxes',
		)
	);
}

/**
 * Makes the image box available with any theme. Without theme support WordPress hides it.
 */
function mude_core_photo_thumbnail_support(): void {
	add_theme_support( 'post-thumbnails', array( 'mude_photo' ) );
}

/**
 * Sets up the edit screen: the image first, then the form.
 */
function mude_core_photo_meta_boxes(): void {
	remove_meta_box( 'slugdiv', 'mude_photo', 'normal' );
	remove_meta_box( 'postimagediv', 'mude_photo', 'side' );
	add_meta_box( 'postimagediv', 'Gambar', 'post_thumbnail_meta_box', 'mude_photo', 'normal', 'high' );
	add_meta_box( 'mude-photo', 'Data foto', 'mude_core_photo_form', 'mude_photo', 'normal', 'high' );
}

/**
 * Prints the form.
 *
 * @param WP_Post $post Photo.
 */
function mude_core_photo_form( WP_Post $post ): void {
	$values = mude_core_photo_stored( $post->ID );

	wp_nonce_field( 'mude_photo_' . $post->ID, 'mude_photo_nonce', false );
	?>
	<p class="description">Foto bisa terbit setelah gambar, tanggal dan keterangan dalam ketiga bahasa terisi. Saat diunggah, gambar diperkecil dan data lokasinya dihapus secara otomatis.</p>
	<p>
		<label for="mude-photo-date">Tanggal foto</label><br>
		<input type="date" id="mude-photo-date" name="mude_photo[date]" aria-describedby="mude-photo-date-hint" value="<?php echo esc_attr( $values['date'] ); ?>">
		<span class="description" id="mude-photo-date-hint">Foto terbaru tampil paling atas.</span>
	</p>
	<?php
	mude_core_input_text( 'mude_photo[caption]', 'Keterangan', $values['caption'] );
}

/**
 * Returns the submitted form of one photo, or null when this request holds no valid one.
 *
 * @param int $id Post ID.
 */
function mude_core_photo_submission( int $id ): ?array {
	if ( ! is_string( $_POST['mude_photo_nonce'] ?? null ) || ! is_array( $_POST['mude_photo'] ?? null ) ) {
		return null;
	}
	if ( ! wp_verify_nonce( sanitize_key( $_POST['mude_photo_nonce'] ), 'mude_photo_' . $id ) ) {
		return null;
	}
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $id ) ) {
		return null;
	}
	$submission = wp_unslash( $_POST['mude_photo'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	return array(
		'date'    => mude_core_photo_sanitize_date( $submission['date'] ?? '' ),
		'caption' => mude_core_sanitize_text( $submission['caption'] ?? array() ),
	);
}

/**
 * Derives the title from the Indonesian caption and keeps an incomplete photo unpublished.
 *
 * Runs for every write (form, bulk edit, import), before the entry reaches the database.
 *
 * @param array $data    Slashed post data.
 * @param array $postarr Slashed input of wp_insert_post().
 */
function mude_core_photo_prepare_data( array $data, array $postarr ): array {
	if ( 'mude_photo' !== $data['post_type'] || in_array( $data['post_status'], array( 'auto-draft', 'trash' ), true ) ) {
		return $data;
	}

	$id   = (int) ( $postarr['ID'] ?? 0 );
	$values  = mude_core_photo_stored( $id );
	$meta = wp_unslash( $postarr['meta_input'] ?? array() );
	if ( isset( $meta['mude_date'] ) ) {
		$values['date'] = mude_core_photo_sanitize_date( $meta['mude_date'] );
	}
	if ( isset( $meta['mude_caption'] ) ) {
		$values['caption'] = mude_core_sanitize_text( $meta['mude_caption'] );
	}
	$values              = array_merge( $values, mude_core_photo_submission( $id ) ?? array() );
	$values['image_id'] = (int) ( $postarr['_thumbnail_id'] ?? $meta['_thumbnail_id'] ?? $values['image_id'] );

	$data['post_title'] = wp_slash( $values['caption']['id'] );
	if ( in_array( $data['post_status'], array( 'publish', 'future', 'private' ), true ) && mude_core_photo_missing( $values ) ) {
		$data['post_status'] = 'draft';
	}
	return $data;
}

/**
 * Saves the fields of the form. WordPress itself saves the image.
 *
 * @param int $id Post ID.
 */
function mude_core_photo_save( int $id ): void {
	// Every entry has a date key, so that the admin list can sort by it without hiding entries.
	add_post_meta( $id, 'mude_date', '', true );

	$submission = mude_core_photo_submission( $id );
	if ( null === $submission ) {
		return;
	}
	update_post_meta( $id, 'mude_date', $submission['date'] );
	update_post_meta( $id, 'mude_caption', wp_slash( $submission['caption'] ) );
}

/**
 * Explains on the edit screen why a draft cannot be published.
 */
function mude_core_photo_notice(): void {
	$post = 'post' === get_current_screen()->base ? get_post() : null;
	if ( ! $post || 'mude_photo' !== $post->post_type || 'draft' !== $post->post_status ) {
		return;
	}
	$lacking = mude_core_photo_missing( mude_core_photo_stored( $post->ID ) );
	if ( ! $lacking ) {
		return;
	}
	wp_admin_notice(
		sprintf(
			'<strong>Foto ini belum terbit.</strong> Yang belum ada: %s. Data disimpan sebagai konsep dan tidak tampil di situs. Lengkapi, lalu terbitkan.',
			esc_html( implode( ', ', $lacking ) )
		),
		array( 'type' => 'error' )
	);
}

/**
 * Sets the message shown after saving. Neutral, so that it stays true when the photo became a draft.
 *
 * @param array $messages Messages per post type.
 */
function mude_core_photo_messages( $messages ) {
	$messages['mude_photo'] = array_fill( 1, 10, 'Foto disimpan.' );
	return $messages;
}

/**
 * Sets the columns of the admin list. The title column holds the Indonesian caption.
 *
 * @param array $columns Default columns.
 */
function mude_core_photo_columns( $columns ) {
	return array(
		'cb'      => $columns['cb'],
		'image'  => 'Gambar',
		'title'   => 'Keterangan',
		'date' => 'Tanggal foto',
	);
}

/**
 * Prints one cell of the admin list.
 *
 * @param string $columns Column key.
 * @param int    $id    Post ID.
 */
function mude_core_photo_column_content( $columns, $id ): void {
	if ( 'image' === $columns ) {
		echo get_the_post_thumbnail( $id, array( 80, 80 ), array( 'alt' => '' ) ) ?: 'Belum ada';
	} elseif ( 'date' === $columns ) {
		$date = mude_core_photo_stored( $id )['date'];
		echo esc_html( '' === $date ? 'Belum diisi' : mysql2date( 'j F Y', $date ) );
	}
}

/**
 * Sorts the admin list like the site: by photo date, then by ID, newest first.
 *
 * @param WP_Query $query Query.
 */
function mude_core_photo_sort_list( WP_Query $query ): void {
	// The URL is checked, not the query: WordPress sorts its draft view without being asked.
	if ( ! is_admin() || ! $query->is_main_query() || 'mude_photo' !== $query->get( 'post_type' ) || ! empty( $_GET['orderby'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return;
	}
	$query->set( 'meta_key', 'mude_date' );
	$query->set(
		'orderby',
		array(
			'meta_value' => 'DESC',
			'ID'         => 'DESC',
		)
	);
}

/**
 * Cleans an image before WordPress moves it into the uploads folder, or rejects it.
 *
 * So the unprocessed photo never gets a public address, not even when the server runs out of memory.
 *
 * @param array $file Entry of $_FILES, or the same shape for a sideload.
 */
function mude_core_photo_filter_upload( $file ) {
	if ( ! empty( $file['error'] ) || empty( $file['tmp_name'] ) || ! is_file( $file['tmp_name'] ) ) {
		return $file;
	}

	$name = (string) ( $file['name'] ?? '' );
	// The content decides. The name counts only for a broken image, which must not pass as another file.
	$mime  = wp_get_image_mime( $file['tmp_name'] );
	$file_type = (string) ( $mime ?: wp_check_filetype( $name, wp_get_mime_types() )['type'] );
	if ( ! str_starts_with( $file_type, 'image/' ) ) {
		return $file;
	}

	$new_mime = $mime ? mude_core_photo_process( $file['tmp_name'], $mime ) : null;
	if ( null === $new_mime ) {
		$file['error'] = 'Gambar ini tidak bisa diproses, jadi tidak disimpan. Unggah gambar JPEG, PNG atau WebP yang tidak bergerak dan tidak rusak. Jika gambarnya sangat besar, perkecil dulu.';
		return $file;
	}
	if ( $new_mime !== $mime ) {
		$file['name'] = pathinfo( $name, PATHINFO_FILENAME ) . '.' . wp_get_default_extension_for_mime_type( $new_mime );
	}
	clearstatcache( true, $file['tmp_name'] );
	$file['type'] = $new_mime;
	$file['size'] = filesize( $file['tmp_name'] );
	return $file;
}

/**
 * Rewrites an image in place: upright, at most 1400 px on the long side, without metadata.
 *
 * Only the colour profile is kept (Imagick), because phone photos look dull without it.
 * HEIC becomes JPEG.
 *
 * @param string $path Path of the file.
 * @param string $mime  Image type, as detected from the content.
 * @return string|null New image type, or null when the image cannot be processed.
 */
function mude_core_photo_process( string $path, string $mime ): ?string {
	$format = array(
		'image/jpeg' => 'JPEG',
		'image/png'  => 'PNG',
		'image/webp' => 'WEBP',
		'image/heic' => 'HEIC',
		'image/heif' => 'HEIC',
	)[ $mime ] ?? null;
	if ( null === $format ) {
		return null;
	}

	wp_raise_memory_limit( 'image' );
	try {
		// The extension may be present without support for the format, as in the WP-CLI image.
		return class_exists( 'Imagick' ) && Imagick::queryFormats( $format )
			? mude_core_photo_process_imagick( $path, $format )
			: mude_core_photo_process_gd( $path, $mime );
	} catch ( Throwable $e ) {
		return null;
	}
}

/**
 * Does the work of mude_core_photo_process() with Imagick.
 *
 * @param string $path  Path of the file.
 * @param string $format ImageMagick name of the source format.
 */
function mude_core_photo_process_imagick( string $path, string $format ): ?string {
	// From memory, because ImageMagick reads brackets and percent signs in file names as commands.
	$original = file_get_contents( $path );
	// Reads the headers only, so that a picture that is too large is rejected before it is decoded.
	$header = new Imagick();
	$header->pingImageBlob( $original );
	// A HEIC file of a phone can hold several pictures. Anywhere else they are an animation.
	if ( 'HEIC' !== $format && $header->getNumberImages() > 1 ) {
		return null;
	}
	$pixels = 0;
	foreach ( $header as $frame ) {
		$pixels += $frame->getImageWidth() * $frame->getImageHeight();
	}
	$header->setFirstIterator();
	$limit = 'JPEG' === $format && Imagick::INTERLACE_JPEG === $header->getImageInterlaceScheme()
		? MUDE_CORE_PHOTO_PIXELS_PROGRESSIVE
		: MUDE_CORE_PHOTO_PIXELS[ $format ];
	if ( $pixels > $limit ) {
		return null;
	}

	$image = new Imagick();
	$width  = $header->getImageWidth();
	$height = $header->getImageHeight();
	$scale  = 2 * MUDE_CORE_PHOTO_MAX_SIDE / max( $width, $height );
	if ( 'JPEG' === $format && $scale < 1 ) {
		// Decodes at a half, a third and so on, never below twice the target, with a fraction of the memory.
		$image->setOption( 'jpeg:size', (int) ceil( $width * $scale ) . 'x' . (int) ceil( $height * $scale ) );
	}
	$image->readImageBlob( $original );
	$image->setFirstIterator();
	$image = $image->getImage();

	// Smaller first: turning the full photo would need twice the memory.
	if ( max( $image->getImageWidth(), $image->getImageHeight() ) > MUDE_CORE_PHOTO_MAX_SIDE ) {
		$image->resizeImage( MUDE_CORE_PHOTO_MAX_SIDE, MUDE_CORE_PHOTO_MAX_SIDE, Imagick::FILTER_TRIANGLE, 1, true );
	}
	// The HEIC decoder has already turned the picture.
	if ( 'HEIC' !== $format ) {
		$image->autoOrient();
	}

	$profile = $image->getImageProfiles( 'icc' );
	// Removes EXIF (with GPS), XMP, IPTC and comments.
	$image->stripImage();
	if ( $profile ) {
		$image->profileImage( 'icc', $profile['icc'] );
	}

	$destination = 'HEIC' === $format ? 'JPEG' : $format;
	$image->setImageFormat( $destination );
	if ( 'PNG' === $destination ) {
		// stripImage() also tells the PNG writer to drop the colour profile.
		$image->deleteImageArtifact( 'png:exclude-chunk' );
		$values = mude_core_photo_filter_png( $image->getImageBlob() );
	} else {
		$image->setImageCompressionQuality( MUDE_CORE_PHOTO_QUALITY );
		$values = $image->getImageBlob();
	}
	return file_put_contents( $path, $values ) ? 'image/' . strtolower( $destination ) : null;
}

/**
 * Keeps only the chunks of a PNG that hold the picture and its colours.
 *
 * ImageMagick writes what it has read, such as EXIF values, back as text chunks.
 *
 * @param string $values PNG as written by ImageMagick.
 */
function mude_core_photo_filter_png( string $values ): string {
	$kept = array( 'IHDR', 'PLTE', 'tRNS', 'cHRM', 'gAMA', 'sRGB', 'iCCP', 'IDAT', 'IEND' );
	$result  = substr( $values, 0, 8 );
	for ( $post = 8; $post + 12 <= strlen( $values ); $post += $length ) {
		$length = 12 + unpack( 'N', $values, $post )[1];
		if ( in_array( substr( $values, $post + 4, 4 ), $kept, true ) ) {
			$result .= substr( $values, $post, $length );
		}
	}
	return $result;
}

/**
 * Does the work of mude_core_photo_process() with GD, which cannot write any metadata.
 *
 * @param string $path Path of the file.
 * @param string $mime  Image type.
 */
function mude_core_photo_process_gd( string $path, string $mime ): ?string {
	$size = wp_getimagesize( $path );
	if ( ! $size ) {
		return null;
	}
	$pixels = $size[0] * $size[1];
	// GD keeps each row of pixels in a block of PHP memory of its own, which takes whole 4 KB pages, and some
	// more per pixel. While it reads a PNG also the rows as stored, up to 4 bytes per pixel. The file itself is
	// there up to twice. Running out is a fatal error without a message, so this is asked first.
	$row = 4 * KB_IN_BYTES * (int) ceil( $size[0] / 1024 );
	$needed = $size[1] * $row + $pixels * ( 'image/png' === $mime ? 4 : 1 ) + 2 * filesize( $path );
	$limit = wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) );
	$remaining  = $limit > 0 ? $limit - mude_core_photo_memory_used() - 16 * MB_IN_BYTES : PHP_INT_MAX;
	if ( $pixels > MUDE_CORE_PHOTO_PIXELS_GD || $needed > $remaining ) {
		return null;
	}

	$only_gd = static fn() => array( 'WP_Image_Editor_GD' );
	add_filter( 'wp_image_editors', $only_gd, PHP_INT_MAX );
	$editor = wp_get_image_editor( $path );
	remove_filter( 'wp_image_editors', $only_gd, PHP_INT_MAX );
	if ( is_wp_error( $editor ) ) {
		return null;
	}

	if ( max( $size[0], $size[1] ) > MUDE_CORE_PHOTO_MAX_SIDE ) {
		// WordPress refuses to resize by a single pixel unless asked.
		add_filter( 'wp_image_resize_identical_dimensions', '__return_true', PHP_INT_MAX );
		$resized = $editor->resize( MUDE_CORE_PHOTO_MAX_SIDE, MUDE_CORE_PHOTO_MAX_SIDE );
		remove_filter( 'wp_image_resize_identical_dimensions', '__return_true', PHP_INT_MAX );
		if ( is_wp_error( $resized ) ) {
			return null;
		}
	}
	// WordPress reads the orientation of JPEG only.
	$orientation = 'image/jpeg' === $mime ? 0 : mude_core_photo_orientation( (string) file_get_contents( $path ) );
	$rotate     = static fn( $value ) => $orientation ?: $value;
	add_filter( 'wp_image_maybe_exif_rotate', $rotate, PHP_INT_MAX );
	$rotated = $editor->maybe_exif_rotate();
	remove_filter( 'wp_image_maybe_exif_rotate', $rotate, PHP_INT_MAX );
	if ( is_wp_error( $rotated ) ) {
		return null;
	}
	$editor->set_quality( MUDE_CORE_PHOTO_QUALITY );
	$result = $editor->save( $path . '-mude.' . wp_get_default_extension_for_mime_type( $mime ), $mime );
	if ( is_wp_error( $result ) || ! rename( $result['path'], $path ) ) {
		return null;
	}
	return $result['mime-type'];
}

/**
 * Returns the PHP memory that counts against memory_limit, after giving back what is only held in reserve.
 *
 * A web server worker keeps freed memory from earlier requests. How much depends on what it did before, and it
 * still counts when GD asks for a large block. Only lowering the limit frees it, one step at a time.
 */
function mude_core_photo_memory_used(): int {
	$limit = ini_get( 'memory_limit' );
	do {
		$used = memory_get_usage( true );
		// phpcs:ignore WordPress.PHP.NoSilencedErrors,WordPress.PHP.IniSet -- Warns once, when nothing is left to free.
		$lowered = @ini_set( 'memory_limit', (string) ( $used - 2 * MB_IN_BYTES ) );
	} while ( false !== $lowered && memory_get_usage( true ) < $used );
	ini_set( 'memory_limit', $limit ); // phpcs:ignore WordPress.PHP.IniSet -- Puts the limit back.
	return memory_get_usage( true );
}

/**
 * Reads the EXIF orientation of a PNG or WebP file. Returns 0 when there is none.
 *
 * Both keep a TIFF block in a chunk of their own, which exif_read_data() can parse.
 *
 * @param string $values File content.
 */
function mude_core_photo_orientation( string $values ): int {
	if ( ! function_exists( 'exif_read_data' ) || ! preg_match( '/(?:eXIf|EXIF.{4}(?:Exif\0\0)?)(?=II|MM)/s', $values, $found, PREG_OFFSET_CAPTURE ) ) {
		return 0;
	}
	$stream = fopen( 'php://memory', 'w+b' );
	// The orientation is near the start of the block. The rest of a large file is not copied.
	fwrite( $stream, substr( $values, $found[0][1] + strlen( $found[0][0] ), 65536 ) );
	rewind( $stream );
	$data = @exif_read_data( $stream ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- Broken EXIF only warns.
	fclose( $stream );
	return (int) ( $data['Orientation'] ?? 0 );
}

/**
 * Rejects images written through wp_upload_bits() (XML-RPC, importers), which skips the cleaning.
 *
 * @param array $data Name and content of the file.
 * @return array|string The data, or an error message.
 */
function mude_core_photo_reject_bits( $data ) {
	$file_type = (string) wp_check_filetype( $data['name'], wp_get_mime_types() )['type'];
	return str_starts_with( $file_type, 'image/' )
		? 'Unggah gambar lewat menu Media, supaya data lokasinya dihapus.'
		: $data;
}

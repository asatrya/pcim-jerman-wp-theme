<?php
/**
 * Gallery photos, and the cleaning of every uploaded image.
 *
 * Content type `mude_foto`: the thumbnail is the image, the title is the Indonesian caption.
 * Meta: `mude_tanggal` (YYYY-MM-DD), `mude_keterangan` (Teks).
 */

defined( 'ABSPATH' ) || exit;

const MUDE_CORE_FOTO_SISI_MAKS = 1400;
const MUDE_CORE_FOTO_MUTU      = 90;
// Largest picture in pixels. Beyond it, processing can take more than the 30 seconds a server often allows, and a
// request that runs out of time ends without a message. JPEG allows more, because it is decoded at a reduced size.
const MUDE_CORE_FOTO_PIKSEL = array(
	'JPEG' => 220000000,
	'PNG'  => 30000000,
	'WEBP' => 50000000,
	'HEIC' => 50000000,
);
// A progressive JPEG is held in memory in full, however small it is decoded.
const MUDE_CORE_FOTO_PIKSEL_PROGRESIF = 110000000;
const MUDE_CORE_FOTO_PIKSEL_GD         = 30000000;

add_action( 'init', 'mude_core_foto_daftarkan' );
add_action( 'after_setup_theme', 'mude_core_foto_dukung_gambar', 20 );
add_filter( 'wp_insert_post_data', 'mude_core_foto_siapkan_data', 10, 2 );
add_action( 'save_post_mude_foto', 'mude_core_foto_simpan' );
add_action( 'admin_notices', 'mude_core_foto_pemberitahuan' );
add_filter( 'post_updated_messages', 'mude_core_foto_pesan' );
add_filter( 'manage_mude_foto_posts_columns', 'mude_core_foto_kolom' );
add_action( 'manage_mude_foto_posts_custom_column', 'mude_core_foto_isi_kolom', 10, 2 );
add_action( 'pre_get_posts', 'mude_core_foto_urutkan_daftar' );

add_filter( 'wp_handle_upload_prefilter', 'mude_core_foto_saring_unggahan' );
add_filter( 'wp_handle_sideload_prefilter', 'mude_core_foto_saring_unggahan' );
add_filter( 'wp_upload_bits', 'mude_core_foto_tolak_bits' );
// Since WordPress 7.1 the block editor can make the image sizes in the browser, from the
// uncleaned file. Off, so that every image takes the same way through the server.
add_filter( 'wp_client_side_media_processing_enabled', '__return_false' );

/**
 * Returns the published photos, newest first. Equal dates: newest entry first.
 *
 * @return array<int,array{id:int,gambar_id:int,tanggal:string,keterangan:array{id:string,de:string,en:string}}>
 */
function mude_core_foto(): array {
	$entri = get_posts(
		array(
			'post_type'   => 'mude_foto',
			'post_status' => 'publish',
			'numberposts' => -1,
			'meta_key'    => 'mude_tanggal',
			'orderby'     => array(
				'meta_value' => 'DESC',
				'ID'         => 'DESC',
			),
		)
	);

	$daftar = array();
	foreach ( $entri as $pos ) {
		$isi = mude_core_foto_tersimpan( $pos->ID );
		// The image may have been deleted from the media library after publishing.
		if ( ! mude_core_foto_kekurangan( $isi ) ) {
			$daftar[] = array( 'id' => $pos->ID ) + $isi;
		}
	}
	return $daftar;
}

/**
 * Returns the stored values of one photo.
 *
 * @param int $id Post ID.
 * @return array{gambar_id:int,tanggal:string,keterangan:array{id:string,de:string,en:string}}
 */
function mude_core_foto_tersimpan( int $id ): array {
	return array(
		'gambar_id'  => (int) get_post_thumbnail_id( $id ),
		'tanggal'    => mude_core_foto_bersihkan_tanggal( get_post_meta( $id, 'mude_tanggal', true ) ),
		'keterangan' => mude_core_bersihkan_teks( get_post_meta( $id, 'mude_keterangan', true ) ),
	);
}

/**
 * Lists what a photo still needs before it can be published, in Indonesian.
 *
 * @param array $isi Values as returned by mude_core_foto_tersimpan().
 * @return string[] Empty when the photo is complete.
 */
function mude_core_foto_kekurangan( array $isi ): array {
	$kurang = array();
	if ( ! wp_attachment_is_image( $isi['gambar_id'] ) ) {
		$kurang[] = 'gambar';
	}
	if ( '' === $isi['tanggal'] ) {
		$kurang[] = 'tanggal yang benar';
	}
	foreach ( mude_core_bahasa() as $kode => $bahasa ) {
		if ( '' === $isi['keterangan'][ $kode ] ) {
			$kurang[] = "keterangan ($bahasa)";
		}
	}
	return $kurang;
}

/**
 * Returns a date as YYYY-MM-DD, or '' when it does not exist in the calendar.
 *
 * @param mixed $masukan Unslashed input.
 */
function mude_core_foto_bersihkan_tanggal( $masukan ): string {
	if ( ! is_string( $masukan ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/D', $masukan, $bagian ) ) {
		return '';
	}
	return checkdate( (int) $bagian[2], (int) $bagian[3], (int) $bagian[1] ) ? $masukan : '';
}

/**
 * Registers the content type.
 */
function mude_core_foto_daftarkan(): void {
	register_post_type(
		'mude_foto',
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
			'register_meta_box_cb' => 'mude_core_foto_kotak',
		)
	);
}

/**
 * Makes the image box available with any theme. Without theme support WordPress hides it.
 */
function mude_core_foto_dukung_gambar(): void {
	add_theme_support( 'post-thumbnails', array( 'mude_foto' ) );
}

/**
 * Sets up the edit screen: the image first, then the form.
 */
function mude_core_foto_kotak(): void {
	remove_meta_box( 'slugdiv', 'mude_foto', 'normal' );
	remove_meta_box( 'postimagediv', 'mude_foto', 'side' );
	add_meta_box( 'postimagediv', 'Gambar', 'post_thumbnail_meta_box', 'mude_foto', 'normal', 'high' );
	add_meta_box( 'mude-foto', 'Data foto', 'mude_core_foto_formulir', 'mude_foto', 'normal', 'high' );
}

/**
 * Prints the form.
 *
 * @param WP_Post $pos Photo.
 */
function mude_core_foto_formulir( WP_Post $pos ): void {
	$isi = mude_core_foto_tersimpan( $pos->ID );

	wp_nonce_field( 'mude_foto_' . $pos->ID, 'mude_foto_nonce', false );
	?>
	<p class="description">Foto bisa terbit setelah gambar, tanggal dan keterangan dalam ketiga bahasa terisi. Saat diunggah, gambar diperkecil dan data lokasinya dihapus secara otomatis.</p>
	<p>
		<label for="mude-foto-tanggal">Tanggal foto</label><br>
		<input type="date" id="mude-foto-tanggal" name="mude_foto[tanggal]" aria-describedby="mude-foto-tanggal-ket" value="<?php echo esc_attr( $isi['tanggal'] ); ?>">
		<span class="description" id="mude-foto-tanggal-ket">Foto terbaru tampil paling atas.</span>
	</p>
	<?php
	mude_core_input_teks( 'mude_foto[keterangan]', 'Keterangan', $isi['keterangan'] );
}

/**
 * Returns the submitted form of one photo, or null when this request holds no valid one.
 *
 * @param int $id Post ID.
 */
function mude_core_foto_kiriman( int $id ): ?array {
	if ( ! is_string( $_POST['mude_foto_nonce'] ?? null ) || ! is_array( $_POST['mude_foto'] ?? null ) ) {
		return null;
	}
	if ( ! wp_verify_nonce( sanitize_key( $_POST['mude_foto_nonce'] ), 'mude_foto_' . $id ) ) {
		return null;
	}
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $id ) ) {
		return null;
	}
	$kiriman = wp_unslash( $_POST['mude_foto'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	return array(
		'tanggal'    => mude_core_foto_bersihkan_tanggal( $kiriman['tanggal'] ?? '' ),
		'keterangan' => mude_core_bersihkan_teks( $kiriman['keterangan'] ?? array() ),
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
function mude_core_foto_siapkan_data( array $data, array $postarr ): array {
	if ( 'mude_foto' !== $data['post_type'] || in_array( $data['post_status'], array( 'auto-draft', 'trash' ), true ) ) {
		return $data;
	}

	$id   = (int) ( $postarr['ID'] ?? 0 );
	$isi  = mude_core_foto_tersimpan( $id );
	$meta = wp_unslash( $postarr['meta_input'] ?? array() );
	if ( isset( $meta['mude_tanggal'] ) ) {
		$isi['tanggal'] = mude_core_foto_bersihkan_tanggal( $meta['mude_tanggal'] );
	}
	if ( isset( $meta['mude_keterangan'] ) ) {
		$isi['keterangan'] = mude_core_bersihkan_teks( $meta['mude_keterangan'] );
	}
	$isi              = array_merge( $isi, mude_core_foto_kiriman( $id ) ?? array() );
	$isi['gambar_id'] = (int) ( $postarr['_thumbnail_id'] ?? $meta['_thumbnail_id'] ?? $isi['gambar_id'] );

	$data['post_title'] = wp_slash( $isi['keterangan']['id'] );
	if ( in_array( $data['post_status'], array( 'publish', 'future', 'private' ), true ) && mude_core_foto_kekurangan( $isi ) ) {
		$data['post_status'] = 'draft';
	}
	return $data;
}

/**
 * Saves the fields of the form. WordPress itself saves the image.
 *
 * @param int $id Post ID.
 */
function mude_core_foto_simpan( int $id ): void {
	// Every entry has a date key, so that the admin list can sort by it without hiding entries.
	add_post_meta( $id, 'mude_tanggal', '', true );

	$kiriman = mude_core_foto_kiriman( $id );
	if ( null === $kiriman ) {
		return;
	}
	update_post_meta( $id, 'mude_tanggal', $kiriman['tanggal'] );
	update_post_meta( $id, 'mude_keterangan', wp_slash( $kiriman['keterangan'] ) );
}

/**
 * Explains on the edit screen why a draft cannot be published.
 */
function mude_core_foto_pemberitahuan(): void {
	$pos = 'post' === get_current_screen()->base ? get_post() : null;
	if ( ! $pos || 'mude_foto' !== $pos->post_type || 'draft' !== $pos->post_status ) {
		return;
	}
	$kurang = mude_core_foto_kekurangan( mude_core_foto_tersimpan( $pos->ID ) );
	if ( ! $kurang ) {
		return;
	}
	wp_admin_notice(
		sprintf(
			'<strong>Foto ini belum terbit.</strong> Yang belum ada: %s. Data disimpan sebagai konsep dan tidak tampil di situs. Lengkapi, lalu terbitkan.',
			esc_html( implode( ', ', $kurang ) )
		),
		array( 'type' => 'error' )
	);
}

/**
 * Sets the message shown after saving. Neutral, so that it stays true when the photo became a draft.
 *
 * @param array $pesan Messages per post type.
 */
function mude_core_foto_pesan( $pesan ) {
	$pesan['mude_foto'] = array_fill( 1, 10, 'Foto disimpan.' );
	return $pesan;
}

/**
 * Sets the columns of the admin list. The title column holds the Indonesian caption.
 *
 * @param array $kolom Default columns.
 */
function mude_core_foto_kolom( $kolom ) {
	return array(
		'cb'      => $kolom['cb'],
		'gambar'  => 'Gambar',
		'title'   => 'Keterangan',
		'tanggal' => 'Tanggal foto',
	);
}

/**
 * Prints one cell of the admin list.
 *
 * @param string $kolom Column key.
 * @param int    $id    Post ID.
 */
function mude_core_foto_isi_kolom( $kolom, $id ): void {
	if ( 'gambar' === $kolom ) {
		echo get_the_post_thumbnail( $id, array( 80, 80 ), array( 'alt' => '' ) ) ?: 'Belum ada';
	} elseif ( 'tanggal' === $kolom ) {
		$tanggal = mude_core_foto_tersimpan( $id )['tanggal'];
		echo esc_html( '' === $tanggal ? 'Belum diisi' : mysql2date( 'j F Y', $tanggal ) );
	}
}

/**
 * Sorts the admin list like the site: by photo date, then by ID, newest first.
 *
 * @param WP_Query $kueri Query.
 */
function mude_core_foto_urutkan_daftar( WP_Query $kueri ): void {
	// The URL is checked, not the query: WordPress sorts its draft view without being asked.
	if ( ! is_admin() || ! $kueri->is_main_query() || 'mude_foto' !== $kueri->get( 'post_type' ) || ! empty( $_GET['orderby'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return;
	}
	$kueri->set( 'meta_key', 'mude_tanggal' );
	$kueri->set(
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
 * @param array $berkas Entry of $_FILES, or the same shape for a sideload.
 */
function mude_core_foto_saring_unggahan( $berkas ) {
	if ( ! empty( $berkas['error'] ) || empty( $berkas['tmp_name'] ) || ! is_file( $berkas['tmp_name'] ) ) {
		return $berkas;
	}

	$nama = (string) ( $berkas['name'] ?? '' );
	// The content decides. The name counts only for a broken image, which must not pass as another file.
	$mime  = wp_get_image_mime( $berkas['tmp_name'] );
	$jenis = (string) ( $mime ?: wp_check_filetype( $nama, wp_get_mime_types() )['type'] );
	if ( ! str_starts_with( $jenis, 'image/' ) ) {
		return $berkas;
	}

	$mime_baru = $mime ? mude_core_foto_olah( $berkas['tmp_name'], $mime ) : null;
	if ( null === $mime_baru ) {
		$berkas['error'] = 'Gambar ini tidak bisa diproses, jadi tidak disimpan. Unggah gambar JPEG, PNG atau WebP yang tidak bergerak dan tidak rusak. Jika gambarnya sangat besar, perkecil dulu.';
		return $berkas;
	}
	if ( $mime_baru !== $mime ) {
		$berkas['name'] = pathinfo( $nama, PATHINFO_FILENAME ) . '.' . wp_get_default_extension_for_mime_type( $mime_baru );
	}
	clearstatcache( true, $berkas['tmp_name'] );
	$berkas['type'] = $mime_baru;
	$berkas['size'] = filesize( $berkas['tmp_name'] );
	return $berkas;
}

/**
 * Rewrites an image in place: upright, at most 1400 px on the long side, without metadata.
 *
 * Only the colour profile is kept (Imagick), because phone photos look dull without it.
 * HEIC becomes JPEG.
 *
 * @param string $jalur Path of the file.
 * @param string $mime  Image type, as detected from the content.
 * @return string|null New image type, or null when the image cannot be processed.
 */
function mude_core_foto_olah( string $jalur, string $mime ): ?string {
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
			? mude_core_foto_olah_imagick( $jalur, $format )
			: mude_core_foto_olah_gd( $jalur, $mime );
	} catch ( Throwable $e ) {
		return null;
	}
}

/**
 * Does the work of mude_core_foto_olah() with Imagick.
 *
 * @param string $jalur  Path of the file.
 * @param string $format ImageMagick name of the source format.
 */
function mude_core_foto_olah_imagick( string $jalur, string $format ): ?string {
	// From memory, because ImageMagick reads brackets and percent signs in file names as commands.
	$asli = file_get_contents( $jalur );
	// Reads the headers only, so that a picture that is too large is rejected before it is decoded.
	$kepala = new Imagick();
	$kepala->pingImageBlob( $asli );
	// A HEIC file of a phone can hold several pictures. Anywhere else they are an animation.
	if ( 'HEIC' !== $format && $kepala->getNumberImages() > 1 ) {
		return null;
	}
	$piksel = 0;
	foreach ( $kepala as $satu ) {
		$piksel += $satu->getImageWidth() * $satu->getImageHeight();
	}
	$kepala->setFirstIterator();
	$batas = 'JPEG' === $format && Imagick::INTERLACE_JPEG === $kepala->getImageInterlaceScheme()
		? MUDE_CORE_FOTO_PIKSEL_PROGRESIF
		: MUDE_CORE_FOTO_PIKSEL[ $format ];
	if ( $piksel > $batas ) {
		return null;
	}

	$gambar = new Imagick();
	$lebar  = $kepala->getImageWidth();
	$tinggi = $kepala->getImageHeight();
	$skala  = 2 * MUDE_CORE_FOTO_SISI_MAKS / max( $lebar, $tinggi );
	if ( 'JPEG' === $format && $skala < 1 ) {
		// Decodes at a half, a third and so on, never below twice the target, with a fraction of the memory.
		$gambar->setOption( 'jpeg:size', (int) ceil( $lebar * $skala ) . 'x' . (int) ceil( $tinggi * $skala ) );
	}
	$gambar->readImageBlob( $asli );
	$gambar->setFirstIterator();
	$gambar = $gambar->getImage();

	// Smaller first: turning the full photo would need twice the memory.
	if ( max( $gambar->getImageWidth(), $gambar->getImageHeight() ) > MUDE_CORE_FOTO_SISI_MAKS ) {
		$gambar->resizeImage( MUDE_CORE_FOTO_SISI_MAKS, MUDE_CORE_FOTO_SISI_MAKS, Imagick::FILTER_TRIANGLE, 1, true );
	}
	// The HEIC decoder has already turned the picture.
	if ( 'HEIC' !== $format ) {
		$gambar->autoOrient();
	}

	$profil = $gambar->getImageProfiles( 'icc' );
	// Removes EXIF (with GPS), XMP, IPTC and comments.
	$gambar->stripImage();
	if ( $profil ) {
		$gambar->profileImage( 'icc', $profil['icc'] );
	}

	$tujuan = 'HEIC' === $format ? 'JPEG' : $format;
	$gambar->setImageFormat( $tujuan );
	if ( 'PNG' === $tujuan ) {
		// stripImage() also tells the PNG writer to drop the colour profile.
		$gambar->deleteImageArtifact( 'png:exclude-chunk' );
		$isi = mude_core_foto_saring_png( $gambar->getImageBlob() );
	} else {
		$gambar->setImageCompressionQuality( MUDE_CORE_FOTO_MUTU );
		$isi = $gambar->getImageBlob();
	}
	return file_put_contents( $jalur, $isi ) ? 'image/' . strtolower( $tujuan ) : null;
}

/**
 * Keeps only the chunks of a PNG that hold the picture and its colours.
 *
 * ImageMagick writes what it has read, such as EXIF values, back as text chunks.
 *
 * @param string $isi PNG as written by ImageMagick.
 */
function mude_core_foto_saring_png( string $isi ): string {
	$simpan = array( 'IHDR', 'PLTE', 'tRNS', 'cHRM', 'gAMA', 'sRGB', 'iCCP', 'IDAT', 'IEND' );
	$hasil  = substr( $isi, 0, 8 );
	for ( $pos = 8; $pos + 12 <= strlen( $isi ); $pos += $panjang ) {
		$panjang = 12 + unpack( 'N', $isi, $pos )[1];
		if ( in_array( substr( $isi, $pos + 4, 4 ), $simpan, true ) ) {
			$hasil .= substr( $isi, $pos, $panjang );
		}
	}
	return $hasil;
}

/**
 * Does the work of mude_core_foto_olah() with GD, which cannot write any metadata.
 *
 * @param string $jalur Path of the file.
 * @param string $mime  Image type.
 */
function mude_core_foto_olah_gd( string $jalur, string $mime ): ?string {
	$ukuran = wp_getimagesize( $jalur );
	if ( ! $ukuran ) {
		return null;
	}
	$piksel = $ukuran[0] * $ukuran[1];
	// GD keeps each row of pixels in a block of PHP memory of its own, which takes whole 4 KB pages, and some
	// more per pixel. While it reads a PNG also the rows as stored, up to 4 bytes per pixel. The file itself is
	// there up to twice. Running out is a fatal error without a message, so this is asked first.
	$baris = 4 * KB_IN_BYTES * (int) ceil( $ukuran[0] / 1024 );
	$perlu = $ukuran[1] * $baris + $piksel * ( 'image/png' === $mime ? 4 : 1 ) + 2 * filesize( $jalur );
	$batas = wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) );
	$sisa  = $batas > 0 ? $batas - mude_core_foto_memori_terpakai() - 16 * MB_IN_BYTES : PHP_INT_MAX;
	if ( $piksel > MUDE_CORE_FOTO_PIKSEL_GD || $perlu > $sisa ) {
		return null;
	}

	$hanya_gd = static fn() => array( 'WP_Image_Editor_GD' );
	add_filter( 'wp_image_editors', $hanya_gd, PHP_INT_MAX );
	$editor = wp_get_image_editor( $jalur );
	remove_filter( 'wp_image_editors', $hanya_gd, PHP_INT_MAX );
	if ( is_wp_error( $editor ) ) {
		return null;
	}

	if ( max( $ukuran[0], $ukuran[1] ) > MUDE_CORE_FOTO_SISI_MAKS ) {
		// WordPress refuses to resize by a single pixel unless asked.
		add_filter( 'wp_image_resize_identical_dimensions', '__return_true', PHP_INT_MAX );
		$diperkecil = $editor->resize( MUDE_CORE_FOTO_SISI_MAKS, MUDE_CORE_FOTO_SISI_MAKS );
		remove_filter( 'wp_image_resize_identical_dimensions', '__return_true', PHP_INT_MAX );
		if ( is_wp_error( $diperkecil ) ) {
			return null;
		}
	}
	// WordPress reads the orientation of JPEG only.
	$orientasi = 'image/jpeg' === $mime ? 0 : mude_core_foto_orientasi( (string) file_get_contents( $jalur ) );
	$putar     = static fn( $nilai ) => $orientasi ?: $nilai;
	add_filter( 'wp_image_maybe_exif_rotate', $putar, PHP_INT_MAX );
	$diputar = $editor->maybe_exif_rotate();
	remove_filter( 'wp_image_maybe_exif_rotate', $putar, PHP_INT_MAX );
	if ( is_wp_error( $diputar ) ) {
		return null;
	}
	$editor->set_quality( MUDE_CORE_FOTO_MUTU );
	$hasil = $editor->save( $jalur . '-mude.' . wp_get_default_extension_for_mime_type( $mime ), $mime );
	if ( is_wp_error( $hasil ) || ! rename( $hasil['path'], $jalur ) ) {
		return null;
	}
	return $hasil['mime-type'];
}

/**
 * Returns the PHP memory that counts against memory_limit, after giving back what is only held in reserve.
 *
 * A web server worker keeps freed memory from earlier requests. How much depends on what it did before, and it
 * still counts when GD asks for a large block. Only lowering the limit frees it, one step at a time.
 */
function mude_core_foto_memori_terpakai(): int {
	$batas = ini_get( 'memory_limit' );
	do {
		$terpakai = memory_get_usage( true );
		// phpcs:ignore WordPress.PHP.NoSilencedErrors,WordPress.PHP.IniSet -- Warns once, when nothing is left to free.
		$turun = @ini_set( 'memory_limit', (string) ( $terpakai - 2 * MB_IN_BYTES ) );
	} while ( false !== $turun && memory_get_usage( true ) < $terpakai );
	ini_set( 'memory_limit', $batas ); // phpcs:ignore WordPress.PHP.IniSet -- Puts the limit back.
	return memory_get_usage( true );
}

/**
 * Reads the EXIF orientation of a PNG or WebP file. Returns 0 when there is none.
 *
 * Both keep a TIFF block in a chunk of their own, which exif_read_data() can parse.
 *
 * @param string $isi File content.
 */
function mude_core_foto_orientasi( string $isi ): int {
	if ( ! function_exists( 'exif_read_data' ) || ! preg_match( '/(?:eXIf|EXIF.{4}(?:Exif\0\0)?)(?=II|MM)/s', $isi, $temuan, PREG_OFFSET_CAPTURE ) ) {
		return 0;
	}
	$aliran = fopen( 'php://memory', 'w+b' );
	// The orientation is near the start of the block. The rest of a large file is not copied.
	fwrite( $aliran, substr( $isi, $temuan[0][1] + strlen( $temuan[0][0] ), 65536 ) );
	rewind( $aliran );
	$data = @exif_read_data( $aliran ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- Broken EXIF only warns.
	fclose( $aliran );
	return (int) ( $data['Orientation'] ?? 0 );
}

/**
 * Rejects images written through wp_upload_bits() (XML-RPC, importers), which skips the cleaning.
 *
 * @param array $data Name and content of the file.
 * @return array|string The data, or an error message.
 */
function mude_core_foto_tolak_bits( $data ) {
	$jenis = (string) wp_check_filetype( $data['name'], wp_get_mime_types() )['type'];
	return str_starts_with( $jenis, 'image/' )
		? 'Unggah gambar lewat menu Media, supaya data lokasinya dihapus.'
		: $data;
}

<?php
/**
 * The layout lock: which blocks are items that may repeat, and the check of every save.
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'rest_pre_insert_page', 'mude_jaga_susunan' );
add_filter( 'wp_insert_post_data', 'mude_jaga_tulis', 99, 2 ); // After every other change of the content.
add_filter( 'is_protected_meta', 'mude_lindungi_kunci', 10, 3 );

/*
 * The blocks that a user may add, remove and move: the items of a section. Everything else is
 * layout. The editor gets the same table (inc/editor.php), so that both sides agree.
 *
 * Each entry: parent block, parent class, item block, item class, name of the item.
 * A class is a class name, '*' for any class or '' for no class. The first match counts.
 */
const MUDE_BUTIR = array(
	array( 'core/list', '*', 'core/list-item', '*', 'baris' ),
	array( 'core/group', 'sebab', 'core/group', 'tag-li', 'butir' ),
	array( 'core/group', 'time', 'core/group', 'tag-li', 'peristiwa' ),
	array( 'core/group', 'kronik', 'core/group', 'tag-li', 'peristiwa' ),
	array( 'core/group', 'tag-ul', 'core/group', 'tag-li', 'butir' ),
	array( 'core/group', 'tag-ol', 'core/group', 'tag-li', 'butir' ),
	array( 'core/group', 'maj', 'core/group', '*', 'kartu' ),
	array( 'core/group', 'prog', 'core/group', '*', 'kartu' ),
	array( 'core/group', 'kon', 'core/group', '*', 'kontak' ),
	array( 'core/group', '*', 'core/paragraph', '', 'paragraf' ),
);

// The blocks whose text a user types.
const MUDE_BLOK_TEKS = array( 'core/paragraph', 'core/heading', 'core/list-item' );

// The formats that a text may hold, each with its attributes. Colour and size need others.
const MUDE_FORMAT = array(
	'a'      => array( 'href', 'target', 'rel', 'title', 'data-type', 'data-id' ),
	'b'      => array(),
	'bdo'    => array( 'lang', 'dir' ),
	'br'     => array(),
	'code'   => array(),
	'em'     => array(),
	'i'      => array(),
	'kbd'    => array(),
	's'      => array(),
	'strong' => array(),
	'sub'    => array(),
	'sup'    => array(),
);

/**
 * Tells whether a page is one of the site: its layout is fixed. It is found by its key.
 *
 * @param mixed $laman Post, or anything else.
 */
function mude_halaman_terkunci( $laman ): bool {
	return $laman instanceof WP_Post && 'page' === $laman->post_type && '' !== (string) get_post_meta( $laman->ID, 'mude_kunci', true );
}

/**
 * Tells whether the class list of a block meets an entry of MUDE_BUTIR.
 *
 * @param string $syarat Class name, '*' or ''.
 * @param array  $blok   Parsed block.
 */
function mude_kelas_cocok( string $syarat, array $blok ): bool {
	$kelas = preg_split( '/\s+/', (string) ( $blok['attrs']['className'] ?? '' ), -1, PREG_SPLIT_NO_EMPTY );
	return '*' === $syarat || ( '' === $syarat ? ! $kelas : in_array( $syarat, $kelas, true ) );
}

/**
 * Returns the entry of MUDE_BUTIR that makes a block an item of its parent, or null.
 *
 * @param array $induk Parsed parent block.
 * @param array $anak  Parsed block.
 */
function mude_jenis_butir( array $induk, array $anak ): ?int {
	foreach ( MUDE_BUTIR as $jenis => list( $blok_induk, $kelas_induk, $blok_butir, $kelas_butir ) ) {
		if ( $induk['blockName'] === $blok_induk && $anak['blockName'] === $blok_butir
			&& mude_kelas_cocok( $kelas_induk, $induk ) && mude_kelas_cocok( $kelas_butir, $anak ) ) {
			return $jenis;
		}
	}
	return null;
}

/**
 * Returns what a text holds beyond its formats, such as a box or a colour.
 *
 * @param string $isi HTML inside the element of a text block.
 * @return string[]
 */
function mude_markup_asing( string $isi ): array {
	$asing = array();
	$tag   = new WP_HTML_Tag_Processor( $isi );
	while ( $tag->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
		$nama = strtolower( (string) $tag->get_tag() );
		if ( ! isset( MUDE_FORMAT[ $nama ] ) ) {
			$asing[] = $nama;
			continue;
		}
		foreach ( array_diff( (array) $tag->get_attribute_names_with_prefix( '' ), MUDE_FORMAT[ $nama ] ) as $atribut ) {
			$asing[] = "$nama $atribut";
		}
	}
	return $asing;
}

/**
 * Returns what makes the look of one block: its name, its settings and the markup around
 * its text or its inner blocks. The texts are left out.
 *
 * @param array $blok Parsed block.
 */
function mude_ciri( array $blok ): string {
	// Every attribute belongs to the layout or the design, apart from the texts of the theme blocks.
	$atribut = array_diff_key( $blok['attrs'], array_flip( array( 'teks', 'ig', 'yt', 'nl' ) ) );
	// A block note (Ctrl/Cmd+Alt+M) stores its number in the block. It changes nothing on the page.
	if ( is_array( $atribut['metadata'] ?? null ) ) {
		unset( $atribut['metadata']['noteId'] );
		if ( ! $atribut['metadata'] ) {
			unset( $atribut['metadata'] );
		}
	}
	ksort( $atribut );

	if ( in_array( $blok['blockName'], MUDE_BLOK_TEKS, true ) && ! $blok['innerBlocks']
		&& preg_match( '#^\s*(<(h[1-6]|p|li)\b[^>]*>)(.*)</\2>\s*$#s', $blok['innerHTML'], $cocok ) ) {
		$bingkai = array( $cocok[1], mude_markup_asing( $cocok[3] ) );
	} else {
		$bingkai = array_values( array_filter( array_map( 'trim', array_filter( $blok['innerContent'], 'is_string' ) ), 'strlen' ) );
	}
	return serialize( array( $blok['blockName'], $atribut, $bingkai ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
}

/**
 * Describes blocks without their texts. A run of items becomes one entry that holds the shape
 * of each item, so that their number and order are free.
 *
 * @param array[]    $blok  Parsed blocks.
 * @param array|null $induk Their parent block, null at the top of a page.
 */
function mude_kerangka( array $blok, ?array $induk = null ): array {
	$kerangka = array();
	foreach ( $blok as $satu ) {
		if ( null === $satu['blockName'] && '' === trim( $satu['innerHTML'] ) ) {
			continue;
		}
		$bentuk = array(
			'ciri' => mude_ciri( $satu ),
			'anak' => mude_kerangka( $satu['innerBlocks'], $satu ),
		);
		$jenis  = $induk ? mude_jenis_butir( $induk, $satu ) : null;
		$akhir  = array_key_last( $kerangka );
		if ( null === $jenis ) {
			$kerangka[] = $bentuk;
		} elseif ( null !== $akhir && ( $kerangka[ $akhir ]['jenis'] ?? null ) === $jenis ) {
			$kerangka[ $akhir ]['butir'][] = $bentuk;
		} else {
			$kerangka[] = array(
				'jenis' => $jenis,
				'butir' => array( $bentuk ),
			);
		}
	}
	return $kerangka;
}

/**
 * Tells whether a content has the layout of a reference: the same blocks in the same places,
 * and every item shaped like an item of the reference at that place.
 *
 * @param array $baru  Result of mude_kerangka().
 * @param array $acuan Result of mude_kerangka() of the reference.
 */
function mude_kerangka_cocok( array $baru, array $acuan ): bool {
	if ( count( $baru ) !== count( $acuan ) ) {
		return false;
	}
	foreach ( $baru as $nomor => $satu ) {
		$lain = $acuan[ $nomor ];
		if ( ( $satu['jenis'] ?? null ) !== ( $lain['jenis'] ?? null ) ) {
			return false;
		}
		if ( ! isset( $satu['jenis'] ) ) {
			if ( $satu['ciri'] !== $lain['ciri'] || ! mude_kerangka_cocok( $satu['anak'], $lain['anak'] ) ) {
				return false;
			}
			continue;
		}
		foreach ( $satu['butir'] as $butir ) {
			if ( ! array_filter( $lain['butir'], static fn( array $contoh ): bool => mude_kerangka_cocok( array( $butir ), array( $contoh ) ) ) ) {
				return false;
			}
		}
	}
	return true;
}

/**
 * Tells whether a new content keeps the layout of a page. The reference is the stored content,
 * or the pattern of the page: a revision may bring back a kind of item that was removed since.
 *
 * @param WP_Post $lama Stored page.
 * @param string  $isi  New content, unslashed.
 */
function mude_susunan_tetap( WP_Post $lama, string $isi ): bool {
	$baru = mude_kerangka( parse_blocks( $isi ) );
	if ( mude_kerangka_cocok( $baru, mude_kerangka( parse_blocks( $lama->post_content ) ) ) ) {
		return true;
	}
	$kunci = sanitize_key( (string) get_post_meta( $lama->ID, 'mude_kunci', true ) );
	return is_file( get_template_directory() . "/patterns/$kunci.php" )
		&& mude_kerangka_cocok( $baru, mude_kerangka( parse_blocks( mude_isi_pola( $kunci, 'id' ) ) ) );
}

/**
 * Tells whether a signed-in user may not save this content: the editor lock works in the
 * browser only, so the server compares the layout too. It holds for administrators as well.
 * Saves without a user come from the server itself (cron, WP-CLI).
 *
 * @param int    $id  Post ID.
 * @param string $isi New content, unslashed.
 */
function mude_melanggar_kunci( int $id, string $isi ): bool {
	if ( ! is_user_logged_in() ) {
		return false;
	}
	$lama = get_post( $id );
	return mude_halaman_terkunci( $lama ) && ! mude_susunan_tetap( $lama, $isi );
}

const MUDE_PESAN_TERKUNCI = 'Susunan halaman ini terkunci: hanya teks dan butir yang dapat diubah. Muat ulang halaman, lalu ubah lagi.';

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
 * a revision with another layout. All of them go through wp_insert_post().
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

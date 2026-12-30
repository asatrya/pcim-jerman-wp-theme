<?php
/**
 * The layout lock: which blocks are items that may repeat, and the check of every save.
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'rest_pre_insert_page', 'mude_guard_layout' );
add_filter( 'wp_insert_post_data', 'mude_guard_write', 99, 2 ); // After every other change of the content.
add_filter( 'is_protected_meta', 'mude_protect_page_key', 10, 3 );

/*
 * The blocks that a user may add, remove and move: the items of a section. Everything else is
 * layout. The editor gets the same table (inc/editor.php), so that both sides agree.
 *
 * Each entry: parent block, parent class, item block, item class, name of the item.
 * A class is a class name, '*' for any class or '' for no class. The first match counts.
 */
const MUDE_ITEMS = array(
	array( 'core/list', '*', 'core/list-item', '*', 'baris' ),
	array( 'core/group', 'ideas', 'core/group', 'tag-li', 'butir' ),
	array( 'core/group', 'time', 'core/group', 'tag-li', 'peristiwa' ),
	array( 'core/group', 'chronicle', 'core/group', 'tag-li', 'peristiwa' ),
	array( 'core/group', 'tag-ul', 'core/group', 'tag-li', 'butir' ),
	array( 'core/group', 'tag-ol', 'core/group', 'tag-li', 'butir' ),
	array( 'core/group', 'tiles', 'core/group', '*', 'kartu' ),
	array( 'core/group', 'programs', 'core/group', '*', 'kartu' ),
	array( 'core/group', 'contacts', 'core/group', '*', 'kontak' ),
	array( 'core/group', '*', 'core/paragraph', '', 'paragraf' ),
);

// The blocks whose text a user types.
const MUDE_TEXT_BLOCKS = array( 'core/paragraph', 'core/heading', 'core/list-item' );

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
 * @param mixed $page Post, or anything else.
 */
function mude_is_locked_page( $page ): bool {
	return $page instanceof WP_Post && 'page' === $page->post_type && '' !== (string) get_post_meta( $page->ID, 'mude_page_key', true );
}

/**
 * Tells whether the class list of a block meets an entry of MUDE_ITEMS.
 *
 * @param string $wanted Class name, '*' or ''.
 * @param array  $block   Parsed block.
 */
function mude_class_matches( string $wanted, array $block ): bool {
	$classes = preg_split( '/\s+/', (string) ( $block['attrs']['className'] ?? '' ), -1, PREG_SPLIT_NO_EMPTY );
	return '*' === $wanted || ( '' === $wanted ? ! $classes : in_array( $wanted, $classes, true ) );
}

/**
 * Returns the entry of MUDE_ITEMS that makes a block an item of its parent, or null.
 *
 * @param array $parent Parsed parent block.
 * @param array $child  Parsed block.
 */
function mude_item_type( array $parent, array $child ): ?int {
	foreach ( MUDE_ITEMS as $type => list( $parent_block, $parent_class, $item_block, $item_class ) ) {
		if ( $parent['blockName'] === $parent_block && $child['blockName'] === $item_block
			&& mude_class_matches( $parent_class, $parent ) && mude_class_matches( $item_class, $child ) ) {
			return $type;
		}
	}
	return null;
}

/**
 * Returns what a text holds beyond its formats, such as a box or a colour.
 *
 * @param string $content HTML inside the element of a text block.
 * @return string[]
 */
function mude_foreign_markup( string $content ): array {
	$foreign = array();
	$tag   = new WP_HTML_Tag_Processor( $content );
	while ( $tag->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
		$name = strtolower( (string) $tag->get_tag() );
		if ( ! isset( MUDE_FORMAT[ $name ] ) ) {
			$foreign[] = $name;
			continue;
		}
		foreach ( array_diff( (array) $tag->get_attribute_names_with_prefix( '' ), MUDE_FORMAT[ $name ] ) as $attributes ) {
			$foreign[] = "$name $attributes";
		}
	}
	return $foreign;
}

/**
 * Returns what makes the look of one block: its name, its settings and the markup around
 * its text or its inner blocks. The texts are left out.
 *
 * @param array $block Parsed block.
 */
function mude_block_signature( array $block ): string {
	// Every attribute belongs to the layout or the design, apart from the texts of the theme blocks.
	$attributes = array_diff_key( $block['attrs'], array_flip( array( 'text', 'ig', 'yt', 'nl' ) ) );
	// A block note (Ctrl/Cmd+Alt+M) stores its number in the block. It changes nothing on the page.
	if ( is_array( $attributes['metadata'] ?? null ) ) {
		unset( $attributes['metadata']['noteId'] );
		if ( ! $attributes['metadata'] ) {
			unset( $attributes['metadata'] );
		}
	}
	ksort( $attributes );

	if ( in_array( $block['blockName'], MUDE_TEXT_BLOCKS, true ) && ! $block['innerBlocks']
		&& preg_match( '#^\s*(<(h[1-6]|p|li)\b[^>]*>)(.*)</\2>\s*$#s', $block['innerHTML'], $matched ) ) {
		$frame = array( $matched[1], mude_foreign_markup( $matched[3] ) );
	} else {
		$frame = array_values( array_filter( array_map( 'trim', array_filter( $block['innerContent'], 'is_string' ) ), 'strlen' ) );
	}
	return serialize( array( $block['blockName'], $attributes, $frame ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
}

/**
 * Describes blocks without their texts. A run of items becomes one entry that holds the shape
 * of each item, so that their number and order are free.
 *
 * @param array[]    $block  Parsed blocks.
 * @param array|null $parent Their parent block, null at the top of a page.
 */
function mude_skeleton( array $block, ?array $parent = null ): array {
	$skeleton = array();
	foreach ( $block as $entry ) {
		if ( null === $entry['blockName'] && '' === trim( $entry['innerHTML'] ) ) {
			continue;
		}
		$shape = array(
			'signature' => mude_block_signature( $entry ),
			'children' => mude_skeleton( $entry['innerBlocks'], $entry ),
		);
		$type  = $parent ? mude_item_type( $parent, $entry ) : null;
		$last  = array_key_last( $skeleton );
		if ( null === $type ) {
			$skeleton[] = $shape;
		} elseif ( null !== $last && ( $skeleton[ $last ]['type'] ?? null ) === $type ) {
			$skeleton[ $last ]['items'][] = $shape;
		} else {
			$skeleton[] = array(
				'type' => $type,
				'items' => array( $shape ),
			);
		}
	}
	return $skeleton;
}

/**
 * Tells whether a content has the layout of a reference: the same blocks in the same places,
 * and every item shaped like an item of the reference at that place.
 *
 * @param array $incoming  Result of mude_skeleton().
 * @param array $reference Result of mude_skeleton() of the reference.
 */
function mude_skeleton_matches( array $incoming, array $reference ): bool {
	if ( count( $incoming ) !== count( $reference ) ) {
		return false;
	}
	foreach ( $incoming as $number => $entry ) {
		$other = $reference[ $number ];
		if ( ( $entry['type'] ?? null ) !== ( $other['type'] ?? null ) ) {
			return false;
		}
		if ( ! isset( $entry['type'] ) ) {
			if ( $entry['signature'] !== $other['signature'] || ! mude_skeleton_matches( $entry['children'], $other['children'] ) ) {
				return false;
			}
			continue;
		}
		foreach ( $entry['items'] as $item ) {
			if ( ! array_filter( $other['items'], static fn( array $sample ): bool => mude_skeleton_matches( array( $item ), array( $sample ) ) ) ) {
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
 * @param WP_Post $stored Stored page.
 * @param string  $content  New content, unslashed.
 */
function mude_keeps_layout( WP_Post $stored, string $content ): bool {
	$incoming = mude_skeleton( parse_blocks( $content ) );
	if ( mude_skeleton_matches( $incoming, mude_skeleton( parse_blocks( $stored->post_content ) ) ) ) {
		return true;
	}
	$key = sanitize_key( (string) get_post_meta( $stored->ID, 'mude_page_key', true ) );
	return is_file( get_template_directory() . "/patterns/$key.php" )
		&& mude_skeleton_matches( $incoming, mude_skeleton( parse_blocks( mude_pattern_content( $key, 'id' ) ) ) );
}

/**
 * Tells whether a signed-in user may not save this content: the editor lock works in the
 * browser only, so the server compares the layout too. It holds for administrators as well.
 * Saves without a user come from the server itself (cron, WP-CLI).
 *
 * @param int    $id  Post ID.
 * @param string $content New content, unslashed.
 */
function mude_breaks_lock( int $id, string $content ): bool {
	if ( ! is_user_logged_in() ) {
		return false;
	}
	$stored = get_post( $id );
	return mude_is_locked_page( $stored ) && ! mude_keeps_layout( $stored, $content );
}

const MUDE_LOCKED_MESSAGE = 'Susunan halaman ini terkunci: hanya teks dan butir yang dapat diubah. Muat ulang halaman, lalu ubah lagi.';

/**
 * Refuses a save through the REST API with a message that the block editor shows.
 *
 * @param stdClass|WP_Error $data Post data about to be saved.
 * @return stdClass|WP_Error
 */
function mude_guard_layout( $data ) {
	if ( ! isset( $data->ID, $data->post_content ) || ! mude_breaks_lock( $data->ID, $data->post_content ) ) {
		return $data;
	}
	// The autosave endpoint of WordPress cannot handle an error here.
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		$data->post_content = get_post( $data->ID )->post_content;
		return $data;
	}
	return new WP_Error( 'mude_layout_locked', MUDE_LOCKED_MESSAGE, array( 'status' => 403 ) );
}

/**
 * Stops every other way to save: the classic form of post.php, XML-RPC and the restore of
 * a revision with another layout. All of them go through wp_insert_post().
 *
 * @param array $data    Slashed post data about to be saved.
 * @param array $postarr Data as passed to wp_insert_post().
 */
function mude_guard_write( array $data, array $postarr ): array {
	if ( ! empty( $postarr['ID'] ) && mude_breaks_lock( (int) $postarr['ID'], wp_unslash( $data['post_content'] ) ) ) {
		wp_die( esc_html( MUDE_LOCKED_MESSAGE ), '', array( 'response' => 403, 'back_link' => true ) );
	}
	return $data;
}

/**
 * The lock and the menu links depend on the page key. As protected meta it is not listed in the
 * custom fields box, and no user can add, change or delete it: not there, not by AJAX, not by XML-RPC.
 *
 * @param bool   $is_protected Whether the key is protected so far.
 * @param string $meta_key_name Meta key.
 * @param string $type      Object type.
 */
function mude_protect_page_key( bool $is_protected, string $meta_key_name, string $type ): bool {
	// The database compares meta keys without regard to case.
	return $is_protected || ( 'post' === $type && 0 === strcasecmp( $meta_key_name, 'mude_page_key' ) );
}

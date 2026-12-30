<?php
/**
 * Content of the pages: the helpers the patterns are written with, and the answer to the
 * import of the plugin.
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'mude_core_initial_pages', 'mude_initial_pages' );

/**
 * Adds the nine pages in three languages to the list of the import.
 *
 * The content holds block attributes with backslashes: insert it with wp_slash().
 *
 * @param array[] $list Pages so far.
 * @return array[] Entries with 'key', 'language', 'title', 'slug' and 'content'.
 */
function mude_initial_pages( array $list ): array {
	// Page key => title, then the slugs.
	$pages = array(
		'home'         => array( 'Beranda', 'beranda', 'startseite', 'home' ),
		'about'        => array( 'Tentang', 'tentang', 'ueber-uns', 'about-us' ),
		'foundations'  => array( 'Landasan', 'landasan', 'grundlagen', 'foundations' ),
		'history'      => array( 'Sejarah', 'sejarah', 'geschichte', 'history' ),
		'board'        => array( 'Pengurus', 'pengurus', 'vorstand', 'board' ),
		'programme'    => array( 'Program & Galeri', 'program-galeri', 'programm-galerie', 'programme-gallery' ),
		'contact'      => array( 'Kontak', 'kontak', 'kontakt', 'contact' ),
		'legal-notice' => array( 'Impressum', 'informasi-hukum', 'impressum', 'legal-notice' ),
		'privacy'      => array( 'Privasi', 'privasi', 'datenschutz', 'privacy' ),
	);
	foreach ( $pages as $key => list( $title, $id, $de, $en ) ) {
		$slug = array(
			'id' => $id,
			'de' => $de,
			'en' => $en,
		);
		foreach ( $slug as $language => $entry ) {
			$list[] = array(
				'key'  => $key,
				'language' => $language,
				'title'  => mude_text( $title, $language ),
				'slug'   => $entry,
				'content'    => mude_pattern_content( $key, $language ),
			);
		}
	}
	return $list;
}

/**
 * Returns the content of a page pattern in one language.
 *
 * @param string $key       Page key, the name of the file in patterns/.
 * @param string $mude_language Language. The pattern reads this variable.
 */
function mude_pattern_content( string $key, string $mude_language ): string {
	ob_start();
	require dirname( __DIR__ ) . "/patterns/$key.php";
	return trim( (string) ob_get_clean() );
}

/**
 * Returns the translator of a pattern. The result is ready for the content of a block:
 * escaped, and with the shortcode in place of the term of office.
 *
 * @param string|null $language Language. Null for the language of the request.
 * @return Closure( string ): string Takes the Indonesian text.
 */
function mude_translator( ?string $language ): Closure {
	return static fn( string $text ): string => str_replace( '2025–2027', '[mude_term_of_office]', esc_html( mude_text( $text, $language ) ) );
}

/**
 * Returns the markup of one block. Attributes that equal their default must be left out,
 * as the block editor does.
 *
 * @param string $name    Block name.
 * @param array  $attributes Block attributes.
 * @param string $content     Inner HTML, '' for a server-rendered block.
 */
function mude_b( string $name, array $attributes = array(), string $content = '' ): string {
	return get_comment_delimited_block_content( $name, $attributes, '' === $content ? '' : "\n$content\n" ) . "\n";
}

/**
 * A group block.
 *
 * @param string $classes CSS classes.
 * @param string $content   Inner blocks.
 * @param string $tag   'div', 'section' or 'article'.
 * @param bool   $key Whether to lock the block and everything in it.
 */
function mude_b_group( string $classes, string $content, string $tag = 'div', bool $key = false ): string {
	$attributes = array();
	if ( 'div' !== $tag ) {
		$attributes['tagName'] = $tag;
	}
	if ( '' !== $classes ) {
		$attributes['className'] = $classes;
	}
	if ( $key ) {
		$attributes['templateLock'] = 'all';
		$attributes['lock']         = array(
			'move'   => true,
			'remove' => true,
		);
	}
	$classes = rtrim( "wp-block-group $classes" );
	return mude_b( 'core/group', $attributes, "<$tag class=\"$classes\">$content</$tag>" );
}

/**
 * A top-level section of a page. It is locked.
 *
 * @param string $classes CSS classes.
 * @param string $content   Inner blocks.
 */
function mude_b_section( string $classes, string $content ): string {
	return mude_b_group( $classes, $content, 'section', true );
}

/**
 * A heading block.
 *
 * @param string $text  Escaped HTML.
 * @param int    $level 1 to 4.
 * @param string $classes CSS classes.
 */
function mude_b_heading( string $text, int $level = 2, string $classes = '' ): string {
	$attributes = array();
	if ( 2 !== $level ) {
		$attributes['level'] = $level;
	}
	if ( '' !== $classes ) {
		$attributes['className'] = $classes;
	}
	$classes = rtrim( "wp-block-heading $classes" );
	return mude_b( 'core/heading', $attributes, "<h$level class=\"$classes\">$text</h$level>" );
}

/**
 * A paragraph block.
 *
 * @param string $text  Escaped HTML.
 * @param string $classes CSS classes.
 */
function mude_b_p( string $text, string $classes = '' ): string {
	if ( '' === $classes ) {
		return mude_b( 'core/paragraph', array(), "<p>$text</p>" );
	}
	return mude_b( 'core/paragraph', array( 'className' => $classes ), "<p class=\"$classes\">$text</p>" );
}

/**
 * A link to another page of the site. A theme block, so that typing cannot remove the link
 * or change its target.
 *
 * @param string $key Page key.
 * @param string $text  Link text, plain.
 * @param string $classes CSS classes of the link.
 */
function mude_b_page_link( string $key, string $text, string $classes ): string {
	return mude_b(
		'mude/page-link',
		array(
			'text'    => $text,
			'page' => $key,
			'linkClass'   => $classes,
		)
	);
}

/**
 * A list block whose items hold text only.
 *
 * @param string   $classes CSS classes.
 * @param string[] $items Escaped HTML of each item.
 * @param bool     $sorted  Whether the list is numbered.
 */
function mude_b_list( string $classes, array $items, bool $sorted = false ): string {
	$attributes = $sorted ? array( 'ordered' => true ) : array();

	$attributes['className'] = $classes;

	$content = '';
	foreach ( $items as $entry ) {
		$content .= mude_b( 'core/list-item', array(), "<li>$entry</li>" );
	}
	$tag = $sorted ? 'ol' : 'ul';
	return mude_b( 'core/list', $attributes, "<$tag class=\"wp-block-list $classes\">$content</$tag>" );
}

/**
 * A list whose items hold blocks. Core list items cannot, so the list and its items are
 * groups that render as ul, ol and li.
 *
 * @param string   $classes CSS classes of the list.
 * @param string[] $items Inner blocks of each item.
 * @param string   $tag   'ul' or 'ol'.
 */
function mude_b_block_list( string $classes, array $items, string $tag = 'ul' ): string {
	$content = '';
	foreach ( $items as $entry ) {
		$content .= mude_b_group( 'tag-li', $entry );
	}
	return mude_b_group( rtrim( "tag-$tag $classes" ), $content );
}

/**
 * A list of title and text pairs.
 *
 * @param string  $classes CSS classes of the list.
 * @param array[] $items Pairs of escaped title and text.
 */
function mude_b_description_list( string $classes, array $items ): string {
	return mude_b_block_list(
		$classes,
		array_map( static fn( array $entry ): string => mude_b_heading( $entry[0], 3 ) . mude_b_p( $entry[1] ), $items )
	);
}

/**
 * The coloured heading of an inner page, with its sign strip.
 *
 * @param string $classes  CSS class of the colour, '' for blue.
 * @param string $title  Escaped page heading.
 * @param string $color  Colour of the sign strip, '' for none.
 * @param string $sign_text   Text on the sign strip, plain.
 * @param string $description Escaped lead text, '' for none.
 */
function mude_b_header( string $classes, string $title, string $color, string $sign_text = '', string $description = '' ): string {
	$content   = mude_b_heading( $title, 1 ) . ( '' === $description ? '' : mude_b_p( $description, 'lead' ) );
	$sign = array_filter(
		array(
			'text'  => $sign_text,
			'color' => $color,
		)
	);
	return mude_b_section( rtrim( "ph $classes" ), mude_b_group( 'wrap', $content ) . mude_b( 'mude/sign', $sign ) );
}

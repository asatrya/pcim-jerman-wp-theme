<?php
/**
 * Server-rendered blocks and the elements that core blocks cannot save.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', 'mude_register_blocks' );
add_action( 'init', 'mude_fallback_shortcode', 20 ); // After the plugin has registered the real one.
add_filter( 'render_block_core/group', 'mude_replace_element', 10, 2 );
add_filter( 'render_block_core/paragraph', 'mude_replace_element', 10, 2 );
add_filter( 'render_block_core/list', 'mude_wrap_items', 10, 2 );
add_filter( 'render_block_core/list', 'mude_bold_years', 10, 2 );
add_filter( 'the_content', 'mude_channel_links', 20 );
add_filter( 'the_content', 'mude_external_links', 20 );
// "sizes=auto" goes by the width of the box. The cropped photos in upright tiles need a wider file.
add_filter( 'wp_img_tag_add_auto_sizes', '__return_false' );

/**
 * Registers the blocks of the theme. Each one is rendered by mude_block_<name>().
 */
function mude_register_blocks(): void {
	$text = array(
		'type'    => 'string',
		'default' => '',
		'role'    => 'content',
	);
	$options = array(
		'type'    => 'string',
		'default' => '',
	);
	$block = array(
		'decoration'     => array( 'Hiasan', array( 'kind' => $options ) ),
		'sign'      => array(
			'Pita nama',
			array(
				'text'  => $text,
				'color' => $options,
			),
		),
		'channels'      => array(
			'Tombol media sosial',
			array(
				'display' => $options,
				'ig'       => $text,
				'yt'       => $text,
				'nl'       => $text,
			),
		),
		'page-link'     => array(
			'Tautan halaman',
			array(
				'text'    => $text,
				'page' => $options,
				'linkClass'   => $options,
			),
		),
		'board-summary'    => array( 'Ringkasan pengurus', array() ),
		'board'   => array( 'Kartu pengurus', array( 'group' => $options ) ),
		'advisers'  => array( 'Daftar penasehat', array() ),
		'departments'    => array( 'Majelis', array() ),
		'gallery'     => array( 'Galeri foto', array() ),
		'legal-data' => array( 'Data hukum', array( 'field' => $options ) ),
		'privacy'    => array( 'Keterangan privasi', array() ),
	);
	foreach ( $block as $name => list( $title, $attributes ) ) {
		register_block_type(
			"mude/$name",
			array(
				'api_version'     => 3,
				'title'           => $title,
				'category'        => 'theme',
				'attributes'      => $attributes,
				'supports'        => array(
					'html'            => false,
					'inserter'        => false,
					'customClassName' => false,
					'reusable'        => false,
				),
				'render_callback' => 'mude_block_' . str_replace( '-', '_', $name ),
			)
		);
	}
}

/**
 * Prints nothing for the shortcode of the term while the plugin is inactive.
 */
function mude_fallback_shortcode(): void {
	if ( ! shortcode_exists( 'mude_term_of_office' ) ) {
		add_shortcode( 'mude_term_of_office', '__return_empty_string' );
	}
}

/**
 * The emblem and the skyline.
 *
 * @param array<string,string> $attributes 'kind': 'emblem-hero', 'emblem' or 'skyline'.
 */
function mude_block_decoration( array $attributes ): string {
	switch ( $attributes['kind'] ) {
		case 'emblem-hero':
			return '<span class="star" aria-hidden="true"></span>';
		case 'emblem':
			return '<span class="star" role="img" aria-label="' . esc_attr( mude_text( 'Lambang Muhammadiyah: matahari bersinar dengan kaligrafi di tengahnya' ) ) . '"></span>';
		case 'skyline':
			return '<svg class="sky" viewBox="0 0 1400 250" preserveAspectRatio="xMidYMax slice" role="img" aria-label="' . esc_attr( mude_text( 'Siluet bangunan kota-kota Jerman: Köln, Frankfurt, Berlin, München, dan Hamburg' ) ) . '">'
				. '<g fill="#1D5F82" opacity=".75"><path d="M0 250V190H60V170H120V200H190V160H235V185H300V205H380V150H420V180H500V200H560V165H610V190H700V205H760V175H815V195H900V160H950V200H1040V180H1100V205H1190V170H1250V195H1320V180H1400V250Z"/></g>'
				. '<g fill="#2C368B">'
				// Cologne cathedral.
				. '<path d="M90 250V130L98 112 104 118 118 34 121 22 124 34 138 118 144 112 152 130V148H160V130L168 112 174 118 188 34 191 22 194 34 208 118 214 112 222 130V160L300 160 312 176V250Z"/><path d="M262 160L268 118 274 160Z"/>'
				// Frankfurt.
				. '<path d="M400 250V96H444V250ZM452 250V72H458V40H461V72H494V250ZM504 250V84L528 52 552 84V250ZM562 250V120H602V250Z"/>'
				// Brandenburg Gate.
				. '<path d="M650 250V176H664V164H690V152H790V164H816V176H830V250H812V188H794V250H780V188H764V250H750V188H730V250H716V188H700V250H686V188H668V250Z"/><path d="M722 152V143H730L734 132 740 143H748V130L754 126V143H760V152Z"/>'
				// Television tower.
				. '<path d="M884 250L891 112H897L904 250Z"/><circle cx="894" cy="98" r="17"/><path d="M890 84L893 14H895L898 84Z"/>'
				// Church of Our Lady, Munich.
				. '<path d="M960 250V122C952 106 962 92 975 84L977 72 979 84C992 92 1002 106 994 122V168H1012V122C1004 106 1014 92 1027 84L1029 72 1031 84C1044 92 1054 106 1046 122V176L1120 176 1130 196V250Z"/>'
				// Elbphilharmonie.
				. '<path d="M1180 250V108Q1196 132 1214 118T1250 112 1288 124 1322 90V250Z"/>'
				. '</g></svg>';
	}
	return '';
}

/**
 * The sign strip.
 *
 * @param array<string,string> $attributes 'text' and 'color', a colour name of the palette or ''.
 */
function mude_block_sign( array $attributes ): string {
	$color = sanitize_key( $attributes['color'] );
	return mude_sign( do_shortcode( $attributes['text'] ), '' === $color ? '' : "var(--$color)" );
}

/**
 * The channel links of the home page.
 *
 * @param array<string,string> $attributes 'display': 'buttons' or 'cards'. 'ig', 'yt', 'nl': card button texts.
 */
function mude_block_channels( array $attributes ): string {
	$is_card = 'cards' === $attributes['display'];
	$html  = '';
	foreach ( mude_channels() as $classes => $channel ) {
		$html .= '<a class="' . esc_attr( $is_card ? $classes : "btn $classes" ) . '" href="' . esc_url( $channel['url'] ) . '"' . MUDE_NEW_TAB . '>' . mude_icon( $channel['icon'] );
		$html .= $is_card
			? '<h3>' . esc_html( $channel['name'] ) . '</h3><span class="act">' . esc_html( mude_replace_accounts( $attributes[ $classes ] ) ) . '</span></a>'
			: '<span>' . esc_html( $channel['name'] ) . '</span></a>';
	}
	return '<div class="' . ( $is_card ? 'duo' : 'cta' ) . '">' . $html . '</div>';
}

/**
 * A link to another page of the site. The target is not part of the text that an Editor types.
 *
 * @param array<string,string> $attributes 'text', 'page' (page key) and 'linkClass' (CSS class of the link).
 */
function mude_block_page_link( array $attributes ): string {
	$text = trim( $attributes['text'] );
	return '' === $text ? '' : '<a class="' . esc_attr( $attributes['linkClass'] ) . '" href="' . esc_url( mude_url( $attributes['page'] ) ) . '">' . esc_html( $text ) . '</a>';
}

/**
 * Returns a three-language text of the plugin in the language of the request.
 *
 * @param array<string,string> $text Language code => text.
 */
function mude_data_text( array $text ): string {
	return (string) ( $text[ mude_language() ] ?? '' );
}

/**
 * Returns width divided by height of an image, 1 if unknown. The photos are cropped to their
 * box, so "sizes" has to grow with this ratio to get a file that is high enough.
 *
 * @param int $id Attachment ID.
 */
function mude_photo_ratio( int $id ): float {
	$data = wp_get_attachment_metadata( $id );
	return empty( $data['width'] ) || empty( $data['height'] ) ? 1.0 : $data['width'] / $data['height'];
}

/**
 * Returns the photo area of a card: the photo if there is one, then the wave and the emblem.
 *
 * @param int    $photo_id Attachment ID, 0 for none.
 * @param string $name    Name of the person, the alternative text of the photo.
 */
function mude_card_photo( int $photo_id, string $name ): string {
	$width = max( 1, 1.25 * mude_photo_ratio( $photo_id ) ); // The box is 4:5 or square.
	$photo  = $photo_id ? wp_get_attachment_image(
		$photo_id,
		'medium_large',
		false,
		array(
			'alt'     => $name,
			'loading' => 'lazy',
			'sizes'   => sprintf( '(max-width: 760px) %.0fvw, (max-width: 1080px) %.0fvw, %.0fpx', 50 * $width, 33 * $width, 300 * $width ),
		)
	) : '';

	// Each card needs its own gradient: they share one document.
	$id = esc_attr( wp_unique_id( 'mude-w' ) );
	return '<div class="photo">' . $photo . '<svg viewBox="0 0 400 78" aria-hidden="true"><defs><linearGradient id="' . $id . '"><stop stop-color="#F4CE2A"/><stop offset=".55" stop-color="#EC782E"/><stop offset="1" stop-color="#E8242A"/></linearGradient></defs><path d="M210 38H400V66H210Z" fill="url(#' . $id . ')"/><path d="M0 0H170C240 0 236 62 310 62H400V78H0Z" fill="#10816F"/></svg><span class="star" aria-hidden="true"></span></div>';
}

/**
 * Returns one card of a board member.
 *
 * @param array{name:string,photo_id:int,role:array<int,array<string,string>>} $person Entry of the plugin.
 */
function mude_card( array $person ): string {
	// A word of 13 letters or more is wider than the narrowest card: only such a name may be broken.
	// Shorter names keep the line breaks of the prototype.
	$classes = preg_match( '/[^\s-]{13}/u', $person['name'] ) ? ' class="long"' : '';
	$html  = '<article class="card">' . mude_card_photo( $person['photo_id'], $person['name'] ) . '<div><h3' . $classes . '>' . esc_html( $person['name'] ) . '</h3>';
	foreach ( $person['roles'] as $role ) {
		$html .= '<p>' . esc_html( mude_data_text( $role ) ) . '</p>';
	}
	return $html . '</div></article>';
}

/*
 * The data areas print nothing without data, so that no empty grid leaves a gap on the page.
 */

/**
 * Board summary of the home page: every person once.
 */
function mude_block_board_summary(): string {
	$list = function_exists( 'mude_core_leadership' ) ? mude_core_leadership() : array();
	if ( ! $list ) {
		return '';
	}
	return '<div class="cards summary" id="summary">' . implode( '', array_map( 'mude_card', $list ) ) . '</div>';
}

/**
 * Board cards of one group.
 *
 * @param array<string,string> $attributes 'group': 'chair' or 'executive'.
 */
function mude_block_board( array $attributes ): string {
	$list = function_exists( 'mude_core_board' ) ? mude_core_board( $attributes['group'] ) : array();
	if ( ! $list ) {
		return '';
	}
	$id = 'chair' === $attributes['group'] ? 'chairs' : 'executives';
	return '<div class="cards" id="' . $id . '">' . implode( '', array_map( 'mude_card', $list ) ) . '</div>';
}

/**
 * Names of the advisers.
 */
function mude_block_advisers(): string {
	$html = '';
	foreach ( function_exists( 'mude_core_board' ) ? mude_core_board( 'adviser' ) : array() as $person ) {
		$html .= '<li>' . esc_html( $person['name'] ) . '</li>';
	}
	return '' === $html ? '' : '<ul id="advisers">' . $html . '</ul>';
}

/**
 * Departments.
 */
function mude_block_departments(): string {
	$html = '';
	foreach ( function_exists( 'mude_core_departments' ) ? mude_core_departments() : array() as $number => $department ) {
		$chair = '' === $department['chair']
			? '<span class="blank">' . esc_html( mude_text( 'Belum diisi' ) ) . '</span>'
			: esc_html( $department['chair'] );
		$html .= '<article id="department-' . ( $number + 1 ) . '"><h3>' . esc_html( mude_data_text( $department['name'] ) ) . '</h3><dl><dt>' . esc_html( mude_text( 'Ketua' ) ) . '</dt><dd>' . $chair . '</dd>';
		if ( $department['members'] ) {
			$html .= '<dt>' . esc_html( mude_text( 'Anggota' ) ) . '</dt><dd><div>' . implode( '</div><div>', array_map( 'esc_html', $department['members'] ) ) . '</div></dd>';
		}
		$html .= '</dl></article>';
	}
	return '' === $html ? '' : '<div class="tiles" id="departments">' . $html . '</div>';
}

/**
 * Photo gallery, newest photo first. All photos are in the HTML and visible without JavaScript.
 * The script is inline: an enqueued one could run after the browser has begun to load the photos
 * that "load more" keeps back.
 */
function mude_block_gallery(): string {
	$html   = '';
	$list = function_exists( 'mude_core_photos' ) ? mude_core_photos() : array();
	foreach ( $list as $number => $photo ) {
		$caption = mude_data_text( $photo['caption'] );
		$ratio      = mude_photo_ratio( $photo['image_id'] );
		$is_last      = count( $list ) - 1 === $number; // The last tile may fill its whole row.
		$image     = wp_get_attachment_image(
			$photo['image_id'],
			'large',
			false,
			array(
				'alt'     => $caption,
				'loading' => 'lazy',
				// The largest tile: half of the grid wide (all of it on a phone) and two rows high.
				'sizes'   => sprintf( '(max-width: 760px) %.0fvw, (max-width: 1360px) %.0fvw, %.0fpx', max( 100, 80 * $ratio ), max( $is_last ? 100 : 50, 34 * $ratio ), max( $is_last ? 1216 : 660, 480 * $ratio ) ),
			)
		);
		if ( '' === $image ) {
			continue;
		}
		// The size of the full file lets the popup reserve its place while the file is on its way.
		$full = (array) wp_get_attachment_image_src( $photo['image_id'], 'full' );
		$html .= '<figure><a href="' . esc_url( (string) $full[0] ) . '" data-width="' . (int) $full[1] . '" data-height="' . (int) $full[2] . '">' . $image . '</a><figcaption>' . esc_html( $caption ) . '</figcaption></figure>';
	}
	if ( '' === $html ) {
		return '';
	}
	add_action( 'wp_footer', 'mude_photo_popup' );
	return '<div class="photo-gallery">' . $html . '</div><button type="button" class="load-more" id="load-more" hidden>' . esc_html( mude_text( 'Muat lebih banyak' ) ) . '</button>'
		. wp_get_inline_script_tag( (string) file_get_contents( get_theme_file_path( 'assets/js/gallery.js' ) ) );
}

/**
 * The photo popup of the gallery, a child of the body as in the prototype.
 */
function mude_photo_popup(): void {
	echo '<dialog id="pop" aria-labelledby="pop-text"><form method="dialog"><button aria-label="' . esc_attr( mude_text( 'Tutup' ) ) . '">✕</button></form><img alt=""><p id="pop-text"></p></dialog>';
}

/**
 * One section of the legal data of the Impressum.
 *
 * @param array<string,string> $attributes 'field': 'board_members', 'register' or 'content_responsible'.
 */
function mude_block_legal_data( array $attributes ): string {
	$list = array(
		'board_members'         => array( array( 'board_members' ), 'Belum diisi: nama pengurus yang tercatat di register' ),
		'register'         => array( array( 'register_court', 'register_number' ), 'Belum diisi: pengadilan register dan nomor VR' ),
		'content_responsible' => array( array( 'content_responsible' ), 'Belum diisi: nama dan alamat' ),
	);
	if ( ! function_exists( 'mude_core_settings' ) || ! isset( $list[ $attributes['field'] ] ) ) {
		return '';
	}
	list( $key, $blank ) = $list[ $attributes['field'] ];

	$settings = mude_core_settings();
	$row      = array();
	foreach ( $key as $entry ) {
		if ( '' !== trim( $settings[ $entry ] ) ) {
			$row[] = trim( $settings[ $entry ] );
		}
	}
	$html = $row ? '<p>' . nl2br( esc_html( implode( "\n", $row ) ), false ) . '</p>' : '';
	if ( count( $row ) < count( $key ) ) {
		$html .= '<p class="blank">' . esc_html( mude_text( $blank ) ) . '</p>';
	}
	return $html;
}

/**
 * Privacy text of the administrator. It shows only when it exists in all languages,
 * so that no page mixes languages.
 */
function mude_block_privacy(): string {
	if ( ! function_exists( 'mude_core_settings' ) || ! function_exists( 'mude_core_text_complete' ) ) {
		return '';
	}
	$privacy = mude_core_settings()['privacy'];
	if ( mude_core_text_complete( $privacy ) ) {
		return wpautop( esc_html( mude_data_text( $privacy ) ) );
	}
	return '<p class="blank">' . esc_html( mude_text( 'Belum diisi: penyedia hosting, catatan server, dan hak pengguna menurut DSGVO' ) ) . '</p>';
}

/**
 * Gives a group or a paragraph the element of the prototype that the block cannot save.
 *
 * The class "tag-<element>" turns the block into that element. The saved content stays
 * valid core markup, so the block editor can still read it.
 *
 * @param string $html  Rendered block.
 * @param array  $block  Parsed block.
 */
function mude_replace_element( string $html, array $block ): string {
	$classes = preg_split( '/\s+/', (string) ( $block['attrs']['className'] ?? '' ), -1, PREG_SPLIT_NO_EMPTY );

	foreach ( $classes as $entry ) {
		if ( preg_match( '/^tag-(ul|ol|li|dl|dt|dd|time|blockquote)$/', $entry, $matched ) ) {
			return (string) preg_replace( '#^(\s*)<(?:div|p)\b(.*)</(?:div|p)>(\s*)$#s', "\$1<{$matched[1]}\$2</{$matched[1]}>\$3", $html );
		}
	}
	return $html;
}

/**
 * Wraps the text of each item of a numbered grid in a span, as the style sheet expects:
 * without it, bold text or a link in an item would become a grid cell of its own.
 *
 * @param string $html Rendered list.
 * @param array  $block Parsed block.
 */
function mude_wrap_items( string $html, array $block ): string {
	if ( ! preg_match( '/(^|\s)(points|traits)(\s|$)/', (string) ( $block['attrs']['className'] ?? '' ) ) ) {
		return $html;
	}
	return (string) preg_replace( '#(<li\b[^>]*>)(.*?)(</li>)#s', '$1<span>$2</span>$3', $html );
}

/**
 * The year of a timeline item is large because it is bold. Retyping the line drops the bold.
 *
 * @param string $html Rendered list.
 * @param array  $block Parsed block.
 */
function mude_bold_years( string $html, array $block ): string {
	if ( ! preg_match( '/(^|\s)road(\s|$)/', (string) ( $block['attrs']['className'] ?? '' ) ) ) {
		return $html;
	}
	return (string) preg_replace( '#(<li\b[^>]*>)\s*(\d{4}(?!\d)|\[mude_term_of_office[^\]]*\])#', '$1<b>$2</b>', $html );
}

/**
 * Points the channel links of a page to the current channels, with their account names.
 * The content of the imported pages holds the default links. Other links stay as written.
 *
 * @param string $content Page content.
 */
function mude_channel_links( string $content ): string {
	$replacements = array();
	foreach ( mude_channel_urls() as $service => $url ) {
		if ( MUDE_DEFAULT_CHANNELS[ $service ] !== $url ) {
			$replacements[ rtrim( MUDE_DEFAULT_CHANNELS[ $service ], '/' ) ] = $url;
		}
	}
	if ( ! $replacements ) {
		return $content;
	}

	$tag   = new WP_HTML_Tag_Processor( $content );
	$inside = false; // Inside a channel link.
	while ( $tag->next_token() ) {
		if ( 'A' === $tag->get_token_name() ) {
			$href  = $tag->is_tag_closer() ? '' : rtrim( trim( (string) $tag->get_attribute( 'href' ) ), '/' );
			$inside = isset( $replacements[ $href ] );
			if ( $inside ) {
				$tag->set_attribute( 'href', $replacements[ $href ] );
			}
		} elseif ( $inside && '#text' === $tag->get_token_name() ) {
			$text = $tag->get_modifiable_text();
			$fresh = mude_replace_accounts( $text );
			if ( $fresh !== $text ) {
				$tag->set_modifiable_text( $fresh );
			}
		}
	}
	return $tag->get_updated_html();
}

/**
 * Opens external and mail links in a new tab.
 *
 * @param string $content Page content.
 */
function mude_external_links( string $content ): string {
	$site = wp_parse_url( home_url(), PHP_URL_HOST );
	$tag   = new WP_HTML_Tag_Processor( $content );
	while ( $tag->next_tag( 'A' ) ) {
		$href = trim( (string) $tag->get_attribute( 'href' ) );
		if ( preg_match( '#^(mailto:|(https?:)?//)#i', $href ) && wp_parse_url( $href, PHP_URL_HOST ) !== $site ) {
			$rel = preg_split( '/\s+/', (string) $tag->get_attribute( 'rel' ), -1, PREG_SPLIT_NO_EMPTY );
			$tag->set_attribute( 'target', '_blank' );
			$tag->set_attribute( 'rel', implode( ' ', array_unique( array_merge( $rel, array( 'noopener' ) ) ) ) );
		}
	}
	return $tag->get_updated_html();
}

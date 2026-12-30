<?php
/**
 * The block editor of the pages of the site: it looks like the site, and only content changes.
 * assets/js/lock.js holds the lock and the item menu, assets/js/blocks.js the theme blocks.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'enqueue_block_editor_assets', 'mude_enqueue_editor_scripts' );
add_filter( 'block_editor_settings_all', 'mude_editor_settings', 10, 2 );

/**
 * Loads the edit views of the theme blocks and the lock of the editor.
 */
function mude_enqueue_editor_scripts(): void {
	$needed = array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-compose', 'wp-data', 'wp-editor', 'wp-element', 'wp-hooks', 'wp-rich-text' );
	foreach ( array( 'blocks', 'lock' ) as $name ) {
		wp_enqueue_script( "mude-$name", get_theme_file_uri( "assets/js/$name.js" ), $needed, wp_get_theme()->get( 'Version' ), true );
	}
	// The toolbar floats on top of the block: lift it, so that the label of the field stays visible.
	if ( mude_is_locked_page( get_post() ) ) {
		// As specific as the rule of WordPress that it replaces, and one class more.
		wp_add_inline_style( 'wp-block-editor', '.components-popover.block-editor-block-popover.block-editor-block-list__block-popover .block-editor-block-contextual-toolbar{margin-bottom:28px}' );
	}
}

/**
 * Sets up the editor of a locked page, for every user. assets/js/lock.js reads templateLock
 * and canLockBlocks to hide the design controls as well.
 *
 * @param array                   $settings Editor settings.
 * @param WP_Block_Editor_Context $context    Editor context.
 */
function mude_editor_settings( array $settings, WP_Block_Editor_Context $context ): array {
	if ( ! current_user_can( 'manage_options' ) ) {
		$settings['canLockBlocks'] = false;
	}
	$page = $context->post;
	if ( ! mude_is_locked_page( $page ) ) {
		return $settings;
	}
	$settings['canLockBlocks']      = false;
	$settings['templateLock']       = 'all';
	$settings['codeEditingEnabled'] = false;

	// Typography and colour controls would stay on a heading or paragraph in the sidebar and toolbar.
	$is_disabled = array( 'customFontSize', 'defaultFontSizes', 'dropCap', 'fontStyle', 'fontWeight', 'letterSpacing', 'lineHeight', 'textAlign', 'textColumns', 'textDecoration', 'textIndent', 'textShadow', 'textTransform', 'writingMode' );

	$settings['__experimentalFeatures']['typography'] = array_fill_keys( $is_disabled, false );
	$settings['__experimentalFeatures']['color']      = array_fill_keys( array( 'background', 'custom', 'customGradient', 'defaultGradients', 'defaultPalette', 'link', 'text' ), false );

	// The style sheet of the site in place of the styles of the editor, as on the public page.
	$settings['disableLayoutStyles'] = true;
	$settings['styles']              = array();
	foreach ( array( 'assets/css/mude.css', 'assets/css/editor.css' ) as $file ) {
		$settings['styles'][] = array(
			'css'     => (string) file_get_contents( get_theme_file_path( $file ) ),
			'baseURL' => get_theme_file_uri( $file ),
		);
	}

	$settings['mude'] = mude_editor_data( $page );
	return $settings;
}

/**
 * Returns what the editor scripts need to know about one page.
 *
 * @param WP_Post $page Locked page.
 * @return array<string,mixed>
 */
function mude_editor_data( WP_Post $page ): array {
	$language = function_exists( 'pll_get_post_language' ) ? (string) pll_get_post_language( $page->ID ) : '';
	$force  = static fn( string $current ): string => '' === $language ? $current : $language;
	add_filter( 'mude_language', $force ); // The preview speaks the language of the page, not of wp-admin.

	$channel = array();
	foreach ( mude_channels() as $classes => $entry ) {
		$channel[ $classes ] = array(
			'name' => $entry['name'],
			'icon' => mude_icon( $entry['icon'] ),
		);
	}
	$data = array(
		'key'     => (string) get_post_meta( $page->ID, 'mude_page_key', true ),
		'items'     => MUDE_ITEMS,
		'format'    => MUDE_FORMAT,
		'channels'     => $channel,
		'previews' => mude_previews( parse_blocks( $page->post_content ) ),
		'sources'    => mude_data_sources(),
		'term'      => function_exists( 'mude_core_term' ) ? mude_core_term() : '',
	);

	remove_filter( 'mude_language', $force );
	return $data;
}

/**
 * Returns the HTML of the theme blocks that the server renders, for the editor to show.
 *
 * @param array[] $blocks Parsed blocks.
 * @return array<string,string> "block name|option" => HTML.
 */
function mude_previews( array $blocks ): array {
	$result = array();
	foreach ( $blocks as $entry ) {
		if ( str_starts_with( (string) $entry['blockName'], 'mude/' ) ) {
			$options = (string) ( $entry['attrs']['kind'] ?? $entry['attrs']['group'] ?? $entry['attrs']['field'] ?? $entry['attrs']['display'] ?? '' );
			// No script and no "load more" button: the editor shows every photo.
			$result[ "{$entry['blockName']}|$options" ] = (string) preg_replace( '#<(script|button)\b.*?</\1>#s', '', render_block( $entry ) );
		}
		$result += mude_previews( $entry['innerBlocks'] );
	}
	return $result;
}

/**
 * Returns for each data area where its content comes from, with a link if the user may open it.
 *
 * @return array<string,array{text:string,menu:string,url:string}>
 */
function mude_data_sources(): array {
	$source = static function ( string $text, string $name, string $address, string $capability ): array {
		return array(
			'text' => $text,
			'menu' => $name,
			'url'  => current_user_can( $capability ) ? admin_url( $address ) : '',
		);
	};

	$board_source = static fn( string $text ): array => $source( $text, 'Pengurus', 'edit.php?post_type=mude_board_member', 'edit_pages' );
	$legal_source    = static fn( string $text ): array => $source( $text, 'Pengaturan', 'options-general.php?page=mude_settings', 'manage_options' );

	return array(
		'mude/board-summary'    => $board_source( 'Ringkasan pengurus' ),
		'mude/board'   => $board_source( 'Kartu pengurus' ),
		'mude/advisers'  => $board_source( 'Daftar penasehat' ),
		'mude/departments'    => $source( 'Daftar majelis', 'Majelis', 'edit.php?post_type=mude_department', 'edit_pages' ),
		'mude/gallery'     => $source( 'Foto galeri', 'Galeri', 'edit.php?post_type=mude_photo', 'edit_pages' ),
		'mude/legal-data' => $legal_source( 'Data hukum' ),
		'mude/privacy'    => $legal_source( 'Keterangan privasi' ),
	);
}

<?php
/**
 * The block editor of the pages of the site: it looks like the site, and only content changes.
 * assets/js/kunci.js holds the lock and the item menu, assets/js/blok.js the theme blocks.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'enqueue_block_editor_assets', 'mude_muat_skrip_editor' );
add_filter( 'block_editor_settings_all', 'mude_atur_editor', 10, 2 );

/**
 * Loads the edit views of the theme blocks and the lock of the editor.
 */
function mude_muat_skrip_editor(): void {
	$butuh = array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-compose', 'wp-data', 'wp-editor', 'wp-element', 'wp-hooks', 'wp-rich-text' );
	foreach ( array( 'blok', 'kunci' ) as $nama ) {
		wp_enqueue_script( "mude-$nama", get_theme_file_uri( "assets/js/$nama.js" ), $butuh, wp_get_theme()->get( 'Version' ), true );
	}
	// The toolbar floats on top of the block: lift it, so that the label of the field stays visible.
	if ( mude_halaman_terkunci( get_post() ) ) {
		// As specific as the rule of WordPress that it replaces, and one class more.
		wp_add_inline_style( 'wp-block-editor', '.components-popover.block-editor-block-popover.block-editor-block-list__block-popover .block-editor-block-contextual-toolbar{margin-bottom:28px}' );
	}
}

/**
 * Sets up the editor of a locked page, for every user. assets/js/kunci.js reads templateLock
 * and canLockBlocks to hide the design controls as well.
 *
 * @param array                   $pengaturan Editor settings.
 * @param WP_Block_Editor_Context $konteks    Editor context.
 */
function mude_atur_editor( array $pengaturan, WP_Block_Editor_Context $konteks ): array {
	if ( ! current_user_can( 'manage_options' ) ) {
		$pengaturan['canLockBlocks'] = false;
	}
	$laman = $konteks->post;
	if ( ! mude_halaman_terkunci( $laman ) ) {
		return $pengaturan;
	}
	$pengaturan['canLockBlocks']      = false;
	$pengaturan['templateLock']       = 'all';
	$pengaturan['codeEditingEnabled'] = false;

	// Typography and colour controls would stay on a heading or paragraph in the sidebar and toolbar.
	$mati = array( 'customFontSize', 'defaultFontSizes', 'dropCap', 'fontStyle', 'fontWeight', 'letterSpacing', 'lineHeight', 'textAlign', 'textColumns', 'textDecoration', 'textIndent', 'textShadow', 'textTransform', 'writingMode' );

	$pengaturan['__experimentalFeatures']['typography'] = array_fill_keys( $mati, false );
	$pengaturan['__experimentalFeatures']['color']      = array_fill_keys( array( 'background', 'custom', 'customGradient', 'defaultGradients', 'defaultPalette', 'link', 'text' ), false );

	// The style sheet of the site in place of the styles of the editor, as on the public page.
	$pengaturan['disableLayoutStyles'] = true;
	$pengaturan['styles']              = array();
	foreach ( array( 'assets/css/mude.css', 'assets/css/editor.css' ) as $berkas ) {
		$pengaturan['styles'][] = array(
			'css'     => (string) file_get_contents( get_theme_file_path( $berkas ) ),
			'baseURL' => get_theme_file_uri( $berkas ),
		);
	}

	$pengaturan['mude'] = mude_data_editor( $laman );
	return $pengaturan;
}

/**
 * Returns what the editor scripts need to know about one page.
 *
 * @param WP_Post $laman Locked page.
 * @return array<string,mixed>
 */
function mude_data_editor( WP_Post $laman ): array {
	$bahasa = function_exists( 'pll_get_post_language' ) ? (string) pll_get_post_language( $laman->ID ) : '';
	$paksa  = static fn( string $kini ): string => '' === $bahasa ? $kini : $bahasa;
	add_filter( 'mude_bahasa', $paksa ); // The preview speaks the language of the page, not of wp-admin.

	$kanal = array();
	foreach ( mude_kanal() as $kelas => $satu ) {
		$kanal[ $kelas ] = array(
			'nama' => $satu['nama'],
			'ikon' => mude_ikon( $satu['ikon'] ),
		);
	}
	$data = array(
		'kunci'     => (string) get_post_meta( $laman->ID, 'mude_kunci', true ),
		'butir'     => MUDE_BUTIR,
		'format'    => MUDE_FORMAT,
		'kanal'     => $kanal,
		'pratinjau' => mude_pratinjau( parse_blocks( $laman->post_content ) ),
		'sumber'    => mude_sumber_data(),
		'masa'      => function_exists( 'mude_core_masa_khidmat' ) ? mude_core_masa_khidmat() : '',
	);

	remove_filter( 'mude_bahasa', $paksa );
	return $data;
}

/**
 * Returns the HTML of the theme blocks that the server renders, for the editor to show.
 *
 * @param array[] $blok Parsed blocks.
 * @return array<string,string> "block name|option" => HTML.
 */
function mude_pratinjau( array $blok ): array {
	$hasil = array();
	foreach ( $blok as $satu ) {
		if ( str_starts_with( (string) $satu['blockName'], 'mude/' ) ) {
			$opsi = (string) ( $satu['attrs']['jenis'] ?? $satu['attrs']['kelompok'] ?? $satu['attrs']['bidang'] ?? $satu['attrs']['tampilan'] ?? '' );
			// No script and no "load more" button: the editor shows every photo.
			$hasil[ "{$satu['blockName']}|$opsi" ] = (string) preg_replace( '#<(script|button)\b.*?</\1>#s', '', render_block( $satu ) );
		}
		$hasil += mude_pratinjau( $satu['innerBlocks'] );
	}
	return $hasil;
}

/**
 * Returns for each data area where its content comes from, with a link if the user may open it.
 *
 * @return array<string,array{teks:string,menu:string,url:string}>
 */
function mude_sumber_data(): array {
	$menu = static function ( string $teks, string $nama, string $alamat, string $hak ): array {
		return array(
			'teks' => $teks,
			'menu' => $nama,
			'url'  => current_user_can( $hak ) ? admin_url( $alamat ) : '',
		);
	};

	$pengurus = static fn( string $teks ): array => $menu( $teks, 'Pengurus', 'edit.php?post_type=mude_pengurus', 'edit_pages' );
	$hukum    = static fn( string $teks ): array => $menu( $teks, 'Pengaturan', 'options-general.php?page=mude_pengaturan', 'manage_options' );

	return array(
		'mude/sekilas'    => $pengurus( 'Ringkasan pengurus' ),
		'mude/pengurus'   => $pengurus( 'Kartu pengurus' ),
		'mude/penasehat'  => $pengurus( 'Daftar penasehat' ),
		'mude/majelis'    => $menu( 'Daftar majelis', 'Majelis', 'edit.php?post_type=mude_majelis', 'edit_pages' ),
		'mude/galeri'     => $menu( 'Foto galeri', 'Galeri', 'edit.php?post_type=mude_foto', 'edit_pages' ),
		'mude/data-hukum' => $hukum( 'Data hukum' ),
		'mude/privasi'    => $hukum( 'Keterangan privasi' ),
	);
}

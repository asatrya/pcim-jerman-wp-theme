<?php
/**
 * Content of the pages: the helpers the patterns are written with, and the answer to the
 * import of the plugin.
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'mude_core_halaman_awal', 'mude_halaman_awal' );

/**
 * Adds the nine pages in three languages to the list of the import.
 *
 * The content holds block attributes with backslashes: insert it with wp_slash().
 *
 * @param array[] $daftar Pages so far.
 * @return array[] Entries with 'kunci', 'bahasa', 'judul', 'slug' and 'isi'.
 */
function mude_halaman_awal( array $daftar ): array {
	// Page key => title, then the slugs.
	$halaman = array(
		'beranda'   => array( 'Beranda', 'beranda', 'startseite', 'home' ),
		'tentang'   => array( 'Tentang', 'tentang', 'ueber-uns', 'about-us' ),
		'landasan'  => array( 'Landasan', 'landasan', 'grundlagen', 'foundations' ),
		'sejarah'   => array( 'Sejarah', 'sejarah', 'geschichte', 'history' ),
		'pengurus'  => array( 'Pengurus', 'pengurus', 'vorstand', 'board' ),
		'program'   => array( 'Program & Galeri', 'program-galeri', 'programm-galerie', 'programme-gallery' ),
		'kontak'    => array( 'Kontak', 'kontak', 'kontakt', 'contact' ),
		'impressum' => array( 'Impressum', 'informasi-hukum', 'impressum', 'legal-notice' ),
		'privasi'   => array( 'Privasi', 'privasi', 'datenschutz', 'privacy' ),
	);
	foreach ( $halaman as $kunci => list( $judul, $id, $de, $en ) ) {
		$slug = array(
			'id' => $id,
			'de' => $de,
			'en' => $en,
		);
		foreach ( $slug as $bahasa => $satu ) {
			$daftar[] = array(
				'kunci'  => $kunci,
				'bahasa' => $bahasa,
				'judul'  => mude_teks( $judul, $bahasa ),
				'slug'   => $satu,
				'isi'    => mude_isi_pola( $kunci, $bahasa ),
			);
		}
	}
	return $daftar;
}

/**
 * Returns the content of a page pattern in one language.
 *
 * @param string $kunci       Page key, the name of the file in patterns/.
 * @param string $mude_bahasa Language. The pattern reads this variable.
 */
function mude_isi_pola( string $kunci, string $mude_bahasa ): string {
	ob_start();
	require dirname( __DIR__ ) . "/patterns/$kunci.php";
	return trim( (string) ob_get_clean() );
}

/**
 * Returns the translator of a pattern. The result is ready for the content of a block:
 * escaped, and with the shortcode in place of the term of office.
 *
 * @param string|null $bahasa Language. Null for the language of the request.
 * @return Closure( string ): string Takes the Indonesian text.
 */
function mude_penerjemah( ?string $bahasa ): Closure {
	return static fn( string $teks ): string => str_replace( '2025–2027', '[mude_masa_khidmat]', esc_html( mude_teks( $teks, $bahasa ) ) );
}

/**
 * Returns the markup of one block. Attributes that equal their default must be left out,
 * as the block editor does.
 *
 * @param string $nama    Block name.
 * @param array  $atribut Block attributes.
 * @param string $isi     Inner HTML, '' for a server-rendered block.
 */
function mude_b( string $nama, array $atribut = array(), string $isi = '' ): string {
	return get_comment_delimited_block_content( $nama, $atribut, '' === $isi ? '' : "\n$isi\n" ) . "\n";
}

/**
 * A group block.
 *
 * @param string $kelas CSS classes.
 * @param string $isi   Inner blocks.
 * @param string $tag   'div', 'section' or 'article'.
 * @param bool   $kunci Whether to lock the block and everything in it.
 */
function mude_b_grup( string $kelas, string $isi, string $tag = 'div', bool $kunci = false ): string {
	$atribut = array();
	if ( 'div' !== $tag ) {
		$atribut['tagName'] = $tag;
	}
	if ( '' !== $kelas ) {
		$atribut['className'] = $kelas;
	}
	if ( $kunci ) {
		$atribut['templateLock'] = 'all';
		$atribut['lock']         = array(
			'move'   => true,
			'remove' => true,
		);
	}
	$kelas = rtrim( "wp-block-group $kelas" );
	return mude_b( 'core/group', $atribut, "<$tag class=\"$kelas\">$isi</$tag>" );
}

/**
 * A top-level section of a page. It is locked.
 *
 * @param string $kelas CSS classes.
 * @param string $isi   Inner blocks.
 */
function mude_b_bagian( string $kelas, string $isi ): string {
	return mude_b_grup( $kelas, $isi, 'section', true );
}

/**
 * A heading block.
 *
 * @param string $teks  Escaped HTML.
 * @param int    $level 1 to 4.
 * @param string $kelas CSS classes.
 */
function mude_b_judul( string $teks, int $level = 2, string $kelas = '' ): string {
	$atribut = array();
	if ( 2 !== $level ) {
		$atribut['level'] = $level;
	}
	if ( '' !== $kelas ) {
		$atribut['className'] = $kelas;
	}
	$kelas = rtrim( "wp-block-heading $kelas" );
	return mude_b( 'core/heading', $atribut, "<h$level class=\"$kelas\">$teks</h$level>" );
}

/**
 * A paragraph block.
 *
 * @param string $teks  Escaped HTML.
 * @param string $kelas CSS classes.
 */
function mude_b_p( string $teks, string $kelas = '' ): string {
	if ( '' === $kelas ) {
		return mude_b( 'core/paragraph', array(), "<p>$teks</p>" );
	}
	return mude_b( 'core/paragraph', array( 'className' => $kelas ), "<p class=\"$kelas\">$teks</p>" );
}

/**
 * A link to another page of the site. A theme block, so that typing cannot remove the link
 * or change its target.
 *
 * @param string $kunci Page key.
 * @param string $teks  Link text, plain.
 * @param string $kelas CSS classes of the link.
 */
function mude_b_tautan( string $kunci, string $teks, string $kelas ): string {
	return mude_b(
		'mude/tautan',
		array(
			'teks'    => $teks,
			'halaman' => $kunci,
			'kelas'   => $kelas,
		)
	);
}

/**
 * A list block whose items hold text only.
 *
 * @param string   $kelas CSS classes.
 * @param string[] $butir Escaped HTML of each item.
 * @param bool     $urut  Whether the list is numbered.
 */
function mude_b_daftar( string $kelas, array $butir, bool $urut = false ): string {
	$atribut = $urut ? array( 'ordered' => true ) : array();

	$atribut['className'] = $kelas;

	$isi = '';
	foreach ( $butir as $satu ) {
		$isi .= mude_b( 'core/list-item', array(), "<li>$satu</li>" );
	}
	$tag = $urut ? 'ol' : 'ul';
	return mude_b( 'core/list', $atribut, "<$tag class=\"wp-block-list $kelas\">$isi</$tag>" );
}

/**
 * A list whose items hold blocks. Core list items cannot, so the list and its items are
 * groups that render as ul, ol and li.
 *
 * @param string   $kelas CSS classes of the list.
 * @param string[] $butir Inner blocks of each item.
 * @param string   $tag   'ul' or 'ol'.
 */
function mude_b_daftar_blok( string $kelas, array $butir, string $tag = 'ul' ): string {
	$isi = '';
	foreach ( $butir as $satu ) {
		$isi .= mude_b_grup( 'tag-li', $satu );
	}
	return mude_b_grup( rtrim( "tag-$tag $kelas" ), $isi );
}

/**
 * A list of title and text pairs.
 *
 * @param string  $kelas CSS classes of the list.
 * @param array[] $butir Pairs of escaped title and text.
 */
function mude_b_uraian( string $kelas, array $butir ): string {
	return mude_b_daftar_blok(
		$kelas,
		array_map( static fn( array $satu ): string => mude_b_judul( $satu[0], 3 ) . mude_b_p( $satu[1] ), $butir )
	);
}

/**
 * The coloured heading of an inner page, with its sign strip.
 *
 * @param string $kelas  CSS class of the colour, '' for blue.
 * @param string $judul  Escaped page heading.
 * @param string $warna  Colour of the sign strip, '' for none.
 * @param string $pita   Text on the sign strip, plain.
 * @param string $uraian Escaped lead text, '' for none.
 */
function mude_b_kepala( string $kelas, string $judul, string $warna, string $pita = '', string $uraian = '' ): string {
	$isi   = mude_b_judul( $judul, 1 ) . ( '' === $uraian ? '' : mude_b_p( $uraian, 'lead' ) );
	$papan = array_filter(
		array(
			'teks'  => $pita,
			'warna' => $warna,
		)
	);
	return mude_b_bagian( rtrim( "ph $kelas" ), mude_b_grup( 'wrap', $isi ) . mude_b( 'mude/papan', $papan ) );
}

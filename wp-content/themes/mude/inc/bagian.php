<?php
/**
 * Markup that the header, the footer and the page patterns share.
 */

defined( 'ABSPATH' ) || exit;

// The default links of the channels. The plugin mude-core can change them and holds the same ones.
// The content of the imported pages holds these, see mude_tautan_kanal().
const MUDE_KANAL_AWAL = array(
	'instagram' => 'https://www.instagram.com/pcim_jermanraya/',
	'youtube'   => 'https://www.youtube.com/@PCIMJermanRaya',
	'substack'  => 'https://muhammadiyahjerman.substack.com',
);

// Attributes of every link that leaves the site, mailto links included.
const MUDE_TAB_BARU = ' target="_blank" rel="noopener"';

/**
 * Returns an icon of the prototype as inline SVG.
 *
 * @param string $nama 'instagram', 'youtube', 'substack' or 'tab-baru'.
 */
function mude_ikon( string $nama ): string {
	switch ( $nama ) {
		case 'instagram':
			return '<svg viewBox="0 0 24 24" aria-hidden="true"><g fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4.2"/></g><circle cx="17.2" cy="6.8" r="1.3" fill="currentColor"/></svg>';
		case 'youtube':
			return '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="5" width="20" height="14" rx="4" fill="none" stroke="currentColor" stroke-width="2"/><path fill="currentColor" d="M10 8.8l5.5 3.2-5.5 3.2z"/></svg>';
		case 'substack':
			return '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M3 2h18v2.6H3zM3 6.7h18v2.6H3zM3 11.4h18V22l-9-5-9 5z"/></svg>';
		case 'tab-baru':
			return '<svg viewBox="0 0 24 24" role="img" aria-label="' . esc_attr( mude_teks( 'dibuka di tab baru' ) ) . '"><path fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/></svg>';
	}
	return '';
}

/**
 * Returns the current links of the channels: those of mude-core, else the defaults.
 *
 * @return array{instagram:string,youtube:string,substack:string}
 */
function mude_kanal_url(): array {
	$pengaturan = function_exists( 'mude_core_pengaturan' ) ? mude_core_pengaturan() : array();
	return array_intersect_key( $pengaturan, MUDE_KANAL_AWAL ) + MUDE_KANAL_AWAL;
}

/**
 * Returns the account name of an Instagram or YouTube link: "@" and the last part of its path.
 *
 * @param string $url Link in the form of mude_core_baca_tautan().
 */
function mude_akun( string $url ): string {
	$bagian = explode( '/', rtrim( $url, '/' ) );
	return '@' . ltrim( rawurldecode( end( $bagian ) ), '@' );
}

/**
 * Replaces the default account names in a text of a page with the current ones.
 *
 * @param string $teks Plain text.
 */
function mude_ganti_akun( string $teks ): string {
	$url   = mude_kanal_url();
	$ganti = array();
	foreach ( array( 'instagram', 'youtube' ) as $layanan ) {
		$ganti[ mude_akun( MUDE_KANAL_AWAL[ $layanan ] ) ] = mude_akun( $url[ $layanan ] );
	}
	return strtr( $teks, $ganti );
}

/**
 * Returns the channels of the association, keyed by their CSS class.
 *
 * @return array<string,array{url:string,nama:string,akun:string,ikon:string}>
 */
function mude_kanal(): array {
	$url = mude_kanal_url();
	return array(
		'ig' => array(
			'url'  => $url['instagram'],
			'nama' => 'Instagram',
			'akun' => mude_akun( $url['instagram'] ),
			'ikon' => 'instagram',
		),
		'yt' => array(
			'url'  => $url['youtube'],
			'nama' => 'YouTube',
			'akun' => mude_akun( $url['youtube'] ),
			'ikon' => 'youtube',
		),
		'nl' => array(
			'url'  => $url['substack'],
			'nama' => 'Newsletter',
			'akun' => 'Substack',
			'ikon' => 'substack',
		),
	);
}

/**
 * Returns the sign strip at the bottom of the hero and of the page headings.
 *
 * @param string $teks  Text on the left, already in the right language.
 * @param string $strip Colour of the strip, such as 'var(--teal)'. Empty for none.
 */
function mude_papan( string $teks, string $strip = '' ): string {
	$gaya = '' === $strip ? '' : ' style="' . esc_attr( "--strip:$strip" ) . '"';
	return '<div class="sign"' . $gaya . '><div class="bar">' . esc_html( $teks ) . '</div><div class="tab"><svg viewBox="0 0 130 60" preserveAspectRatio="none" aria-hidden="true"><path d="M0 60C62 60 58 0 130 0V60Z" fill="#fff"/></svg><span>muhammadiyah.de</span></div></div>';
}

/**
 * Prints the link to a page of the site.
 *
 * @param string $kunci  Page key.
 * @param string $label  Indonesian link text.
 * @param bool   $tandai Whether to mark the link when its page is shown.
 */
function mude_tautan_halaman( string $kunci, string $label, bool $tandai = false ): void {
	printf(
		'<a href="%s"%s>%s</a>',
		esc_url( mude_url( $kunci ) ),
		$tandai && mude_kunci_halaman() === $kunci ? ' aria-current="page"' : '',
		esc_html( mude_teks( $label ) )
	);
}

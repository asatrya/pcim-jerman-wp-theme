<?php
/**
 * Markup that the header, the footer and the page patterns share.
 */

defined( 'ABSPATH' ) || exit;

// The default links of the channels. The plugin mude-core can change them and holds the same ones.
// The content of the imported pages holds these, see mude_channel_links().
const MUDE_DEFAULT_CHANNELS = array(
	'instagram' => 'https://www.instagram.com/pcim_jermanraya/',
	'youtube'   => 'https://www.youtube.com/@PCIMJermanRaya',
	'substack'  => 'https://muhammadiyahjerman.substack.com',
);

// Attributes of every link that leaves the site, mailto links included.
const MUDE_NEW_TAB = ' target="_blank" rel="noopener"';

/**
 * Returns an icon of the prototype as inline SVG.
 *
 * @param string $name 'instagram', 'youtube', 'substack' or 'new-tab'.
 */
function mude_icon( string $name ): string {
	switch ( $name ) {
		case 'instagram':
			return '<svg viewBox="0 0 24 24" aria-hidden="true"><g fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4.2"/></g><circle cx="17.2" cy="6.8" r="1.3" fill="currentColor"/></svg>';
		case 'youtube':
			return '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="5" width="20" height="14" rx="4" fill="none" stroke="currentColor" stroke-width="2"/><path fill="currentColor" d="M10 8.8l5.5 3.2-5.5 3.2z"/></svg>';
		case 'substack':
			return '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M3 2h18v2.6H3zM3 6.7h18v2.6H3zM3 11.4h18V22l-9-5-9 5z"/></svg>';
		case 'new-tab':
			return '<svg viewBox="0 0 24 24" role="img" aria-label="' . esc_attr( mude_text( 'dibuka di tab baru' ) ) . '"><path fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/></svg>';
	}
	return '';
}

/**
 * Returns the current links of the channels: those of mude-core, else the defaults.
 *
 * @return array{instagram:string,youtube:string,substack:string}
 */
function mude_channel_urls(): array {
	$settings = function_exists( 'mude_core_settings' ) ? mude_core_settings() : array();
	return array_intersect_key( $settings, MUDE_DEFAULT_CHANNELS ) + MUDE_DEFAULT_CHANNELS;
}

/**
 * Returns the account name of an Instagram or YouTube link: "@" and the last part of its path.
 *
 * @param string $url Link in the form of mude_core_parse_link().
 */
function mude_account( string $url ): string {
	$parts = explode( '/', rtrim( $url, '/' ) );
	return '@' . ltrim( rawurldecode( end( $parts ) ), '@' );
}

/**
 * Replaces the default account names in a text of a page with the current ones.
 *
 * @param string $text Plain text.
 */
function mude_replace_accounts( string $text ): string {
	$url   = mude_channel_urls();
	$replacements = array();
	foreach ( array( 'instagram', 'youtube' ) as $service ) {
		$replacements[ mude_account( MUDE_DEFAULT_CHANNELS[ $service ] ) ] = mude_account( $url[ $service ] );
	}
	return strtr( $text, $replacements );
}

/**
 * Returns the channels of the association, keyed by their CSS class.
 *
 * @return array<string,array{url:string,name:string,account:string,icon:string}>
 */
function mude_channels(): array {
	$url = mude_channel_urls();
	return array(
		'ig' => array(
			'url'  => $url['instagram'],
			'name' => 'Instagram',
			'account' => mude_account( $url['instagram'] ),
			'icon' => 'instagram',
		),
		'yt' => array(
			'url'  => $url['youtube'],
			'name' => 'YouTube',
			'account' => mude_account( $url['youtube'] ),
			'icon' => 'youtube',
		),
		'nl' => array(
			'url'  => $url['substack'],
			'name' => 'Newsletter',
			'account' => 'Substack',
			'icon' => 'substack',
		),
	);
}

/**
 * Returns the sign strip at the bottom of the hero and of the page headings.
 *
 * @param string $text  Text on the left, already in the right language.
 * @param string $strip Colour of the strip, such as 'var(--teal)'. Empty for none.
 */
function mude_sign( string $text, string $strip = '' ): string {
	$style = '' === $strip ? '' : ' style="' . esc_attr( "--strip:$strip" ) . '"';
	return '<div class="sign"' . $style . '><div class="bar">' . esc_html( $text ) . '</div><div class="tab"><svg viewBox="0 0 130 60" preserveAspectRatio="none" aria-hidden="true"><path d="M0 60C62 60 58 0 130 0V60Z" fill="#fff"/></svg><span>muhammadiyah.de</span></div></div>';
}

/**
 * Prints the link to a page of the site.
 *
 * @param string $key  Page key.
 * @param string $label  Indonesian link text.
 * @param bool   $mark_current Whether to mark the link when its page is shown.
 */
function mude_nav_link( string $key, string $label, bool $mark_current = false ): void {
	printf(
		'<a href="%s"%s>%s</a>',
		esc_url( mude_url( $key ) ),
		$mark_current && mude_current_page_key() === $key ? ' aria-current="page"' : '',
		esc_html( mude_text( $label ) )
	);
}

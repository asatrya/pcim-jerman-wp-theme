<?php
/**
 * Title: Kontak
 * Slug: mude/contact
 * Inserter: no
 */

defined( 'ABSPATH' ) || exit;

$t = mude_translator( $mude_language ?? null );

echo mude_b_header( 'ph-contact', $t( 'Kontak' ), 'blue', 'Frankfurt am Main' );

$contact = static fn( string $title, string $content ): string => mude_b_group( '', mude_b_p( $title, 'tag-dt' ) . mude_b_p( $content, 'tag-dd' ) );

echo mude_b_section(
	'sec wrap',
	mude_b_group(
		'tag-dl contacts',
		$contact( $t( 'Email' ), '<a href="mailto:pcim.jerman@gmail.com">pcim.jerman@gmail.com</a><br><a href="mailto:redaksi@muhammadiyah.de">redaksi@muhammadiyah.de</a>' )
		. $contact( $t( 'Alamat' ), 'Muhammadiyah Deutschland e.V.<br>Eisenacher Weg 5a<br>65931 Frankfurt am Main' )
		. $contact(
			$t( 'Media sosial dan newsletter' ),
			'<a href="https://www.instagram.com/pcim_jermanraya/">Instagram @pcim_jermanraya</a><br><a href="https://www.youtube.com/@PCIMJermanRaya">YouTube @PCIMJermanRaya</a><br><a href="' . MUDE_DEFAULT_CHANNELS['substack'] . '">' . $t( 'Newsletter di Substack' ) . '</a>'
		)
	)
);

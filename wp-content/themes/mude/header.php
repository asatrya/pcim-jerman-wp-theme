<?php
/**
 * Document head and site header.
 */

defined( 'ABSPATH' ) || exit;
?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( mude_language() ); ?>">
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="description" content="<?php echo esc_attr( mude_text( 'Profil Muhammadiyah Deutschland e.V. (PCIM Jerman): tentang organisasi, sejarah, pengurus, program dan galeri, serta kontak.' ) ); ?>">
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="skip" href="#content"><?php echo esc_html( mude_text( 'Langsung ke isi' ) ); ?></a>
<header class="top"><div class="wrap">
<a class="brand" href="<?php echo esc_url( mude_url( 'home' ) ); ?>"><span class="star" role="img" aria-label="<?php echo esc_attr( mude_text( 'Lambang Muhammadiyah' ) ); ?>"></span><span>Muhammadiyah<br>Deutschland e.V</span></a>
<?php
$mude_links = mude_language_links();
if ( $mude_links ) {
	echo '<div class="lang" role="group" aria-label="' . esc_attr( mude_text( 'Pilih bahasa' ) ) . '">';
	foreach ( $mude_links as $mude_item ) {
		printf(
			'<a href="%1$s" lang="%2$s" hreflang="%2$s" aria-label="%3$s"%4$s>%5$s</a>',
			esc_url( $mude_item['url'] ),
			esc_attr( $mude_item['code'] ),
			esc_attr( $mude_item['name'] ),
			$mude_item['active'] ? ' aria-current="true"' : '',
			esc_html( strtoupper( $mude_item['code'] ) )
		);
	}
	echo '</div>';
}
?>
<button type="button" class="burger" id="burger" aria-expanded="false" aria-controls="nav" data-menu="<?php echo esc_attr( mude_text( 'Menu' ) ); ?>" data-close="<?php echo esc_attr( mude_text( 'Tutup' ) ); ?>"><?php echo esc_html( mude_text( 'Menu' ) ); ?></button>
<nav class="nav" id="nav" aria-label="<?php echo esc_attr( mude_text( 'Utama' ) ); ?>">
<?php
mude_nav_link( 'home', 'Beranda', true );
mude_nav_link( 'about', 'Tentang', true );
mude_nav_link( 'history', 'Sejarah', true );
mude_nav_link( 'board', 'Pengurus', true );
mude_nav_link( 'programme', 'Program & Galeri', true );
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup.
echo '<a class="external" href="' . esc_url( mude_channel_urls()['substack'] ) . '"' . MUDE_NEW_TAB . '>' . esc_html( mude_text( 'Berita' ) ) . mude_icon( 'new-tab' ) . '</a>';
mude_nav_link( 'contact', 'Kontak', true );
?>
</nav>
</div></header>

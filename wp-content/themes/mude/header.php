<?php
/**
 * Document head and site header.
 */

defined( 'ABSPATH' ) || exit;
?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( mude_bahasa() ); ?>">
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="description" content="<?php echo esc_attr( mude_teks( 'Profil Muhammadiyah Deutschland e.V. (PCIM Jerman): tentang organisasi, sejarah, pengurus, program dan galeri, serta kontak.' ) ); ?>">
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="skip" href="#isi"><?php echo esc_html( mude_teks( 'Langsung ke isi' ) ); ?></a>
<header class="top"><div class="wrap">
<a class="brand" href="<?php echo esc_url( mude_url( 'beranda' ) ); ?>"><span class="star" role="img" aria-label="<?php echo esc_attr( mude_teks( 'Lambang Muhammadiyah' ) ); ?>"></span><span>Muhammadiyah<br>Deutschland e.V</span></a>
<?php
$mude_tautan = mude_tautan_bahasa();
if ( $mude_tautan ) {
	echo '<div class="lang" role="group" aria-label="' . esc_attr( mude_teks( 'Pilih bahasa' ) ) . '">';
	foreach ( $mude_tautan as $mude_item ) {
		printf(
			'<a href="%1$s" lang="%2$s" hreflang="%2$s" aria-label="%3$s"%4$s>%5$s</a>',
			esc_url( $mude_item['url'] ),
			esc_attr( $mude_item['kode'] ),
			esc_attr( $mude_item['nama'] ),
			$mude_item['aktif'] ? ' aria-current="true"' : '',
			esc_html( strtoupper( $mude_item['kode'] ) )
		);
	}
	echo '</div>';
}
?>
<button type="button" class="burger" id="burger" aria-expanded="false" aria-controls="nav" data-menu="<?php echo esc_attr( mude_teks( 'Menu' ) ); ?>" data-tutup="<?php echo esc_attr( mude_teks( 'Tutup' ) ); ?>"><?php echo esc_html( mude_teks( 'Menu' ) ); ?></button>
<nav class="nav" id="nav" aria-label="<?php echo esc_attr( mude_teks( 'Utama' ) ); ?>">
<?php
mude_tautan_halaman( 'beranda', 'Beranda', true );
mude_tautan_halaman( 'tentang', 'Tentang', true );
mude_tautan_halaman( 'sejarah', 'Sejarah', true );
mude_tautan_halaman( 'pengurus', 'Pengurus', true );
mude_tautan_halaman( 'program', 'Program & Galeri', true );
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup.
echo '<a class="luar" href="' . esc_url( mude_kanal_url()['substack'] ) . '"' . MUDE_TAB_BARU . '>' . esc_html( mude_teks( 'Berita' ) ) . mude_ikon( 'tab-baru' ) . '</a>';
mude_tautan_halaman( 'kontak', 'Kontak', true );
?>
</nav>
</div></header>

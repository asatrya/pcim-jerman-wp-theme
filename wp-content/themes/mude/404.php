<?php
/**
 * Page not found. The language follows the URL.
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<main id="isi" tabindex="-1">
<section class="ph"><div class="wrap">
<h1><?php echo esc_html( mude_teks( 'Halaman tidak ditemukan' ) ); ?></h1>
<p class="lead"><?php echo esc_html( mude_teks( 'Alamat yang Anda buka tidak ada di situs ini.' ) ); ?></p>
</div>
<?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by mude_papan().
echo mude_papan( '', 'var(--teal)' );
?>
</section>
<section class="sec wrap">
<p><?php echo esc_html( mude_teks( 'Halaman itu mungkin sudah dipindahkan atau dihapus. Pilih halaman dari menu, atau mulai dari beranda.' ) ); ?></p>
<p><a class="btn" href="<?php echo esc_url( mude_url( 'beranda' ) ); ?>"><?php echo esc_html( mude_teks( 'Ke beranda' ) ); ?></a></p>
</section>
</main>
<?php
get_footer();

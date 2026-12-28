<?php
/**
 * Channel strip and site footer.
 */

defined( 'ABSPATH' ) || exit;

// The home page has its own channel section.
if ( ! is_front_page() ) :
	?>
<aside class="join" id="join"><div class="sec wrap two"><div><h2><?php echo esc_html( mude_teks( 'Instagram, YouTube, dan newsletter' ) ); ?></h2></div><div class="links">
	<?php
	foreach ( mude_kanal() as $mude_kelas => $mude_item ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup.
		echo '<a class="' . esc_attr( $mude_kelas ) . '" href="' . esc_url( $mude_item['url'] ) . '"' . MUDE_TAB_BARU . '>' . mude_ikon( $mude_item['ikon'] ) . '<span>' . esc_html( $mude_item['nama'] ) . '<small>' . esc_html( $mude_item['akun'] ) . '</small></span></a>';
	}
	?>
</div></div></aside>
<?php endif; ?>
<footer><div class="rib"></div><div class="wrap">
<div><a class="brand" href="<?php echo esc_url( mude_url( 'beranda' ) ); ?>"><span class="star" aria-hidden="true"></span><span>Muhammadiyah<br>Deutschland e.V</span></a></div>
<?php
$mude_kolom = array(
	array(
		'tentang'  => 'Tentang',
		'program'  => 'Program & Galeri',
		'pengurus' => 'Pengurus',
		'sejarah'  => 'Sejarah',
		'landasan' => 'Landasan',
	),
	array(
		'kontak'    => 'Kontak',
		'impressum' => 'Impressum',
		'privasi'   => 'Privasi',
	),
);
foreach ( $mude_kolom as $mude_daftar ) {
	echo '<ul>';
	foreach ( $mude_daftar as $mude_kunci => $mude_label ) {
		echo '<li>';
		mude_tautan_halaman( $mude_kunci, $mude_label );
		echo '</li>';
	}
	echo '</ul>';
}
echo '<ul>';
foreach ( mude_kanal() as $mude_item ) {
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup.
	echo '<li><a href="' . esc_url( $mude_item['url'] ) . '"' . MUDE_TAB_BARU . '>' . esc_html( $mude_item['nama'] ) . '</a></li>';
}
echo '</ul>';
?>
</div></footer>
<?php wp_footer(); ?>
</body>
</html>

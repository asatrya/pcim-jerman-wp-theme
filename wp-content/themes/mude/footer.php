<?php
/**
 * Channel strip and site footer.
 */

defined( 'ABSPATH' ) || exit;

// The home page has its own channel section.
if ( ! is_front_page() ) :
	?>
<aside class="join" id="join"><div class="sec wrap two"><div><h2><?php echo esc_html( mude_text( 'Instagram, YouTube, dan newsletter' ) ); ?></h2></div><div class="links">
	<?php
	foreach ( mude_channels() as $mude_class => $mude_item ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup.
		echo '<a class="' . esc_attr( $mude_class ) . '" href="' . esc_url( $mude_item['url'] ) . '"' . MUDE_NEW_TAB . '>' . mude_icon( $mude_item['icon'] ) . '<span>' . esc_html( $mude_item['name'] ) . '<small>' . esc_html( $mude_item['account'] ) . '</small></span></a>';
	}
	?>
</div></div></aside>
<?php endif; ?>
<footer><div class="rib"></div><div class="wrap">
<div><a class="brand" href="<?php echo esc_url( mude_url( 'home' ) ); ?>"><span class="star" aria-hidden="true"></span><span>Muhammadiyah<br>Deutschland e.V</span></a></div>
<?php
$mude_columns = array(
	array(
		'about'  => 'Tentang',
		'programme'  => 'Program & Galeri',
		'board' => 'Pengurus',
		'history'  => 'Sejarah',
		'foundations' => 'Landasan',
	),
	array(
		'contact'    => 'Kontak',
		'legal-notice' => 'Impressum',
		'privacy'   => 'Privasi',
	),
);
foreach ( $mude_columns as $mude_list ) {
	echo '<ul>';
	foreach ( $mude_list as $mude_page_key => $mude_label ) {
		echo '<li>';
		mude_nav_link( $mude_page_key, $mude_label );
		echo '</li>';
	}
	echo '</ul>';
}
echo '<ul>';
foreach ( mude_channels() as $mude_item ) {
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup.
	echo '<li><a href="' . esc_url( $mude_item['url'] ) . '"' . MUDE_NEW_TAB . '>' . esc_html( $mude_item['name'] ) . '</a></li>';
}
echo '</ul>';
?>
</div></footer>
<?php wp_footer(); ?>
</body>
</html>

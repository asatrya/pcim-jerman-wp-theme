<?php
/**
 * An article. A fallback only: the news of the association are on Substack (ADR-007).
 */

defined( 'ABSPATH' ) || exit;

// Own month names: the date must not depend on an installed language pack.
$mude_bulan = array( 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember' );

get_header();
?>
<main id="isi" tabindex="-1">
<?php
while ( have_posts() ) {
	the_post();
	?>
	<article>
	<div class="ph"><div class="wrap">
	<?php the_title( '<h1>', '</h1>' ); ?>
	<p class="lead"><time datetime="<?php echo esc_attr( get_the_date( 'Y-m-d' ) ); ?>"><?php echo esc_html( get_the_date( 'j' ) . ( 'de' === mude_bahasa() ? '. ' : ' ' ) . mude_teks( $mude_bulan[ (int) get_the_date( 'n' ) - 1 ] ) . ' ' . get_the_date( 'Y' ) ); ?></time></p>
	</div>
	<?php
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by mude_papan().
	echo mude_papan( '', 'var(--teal)' );
	?>
	</div>
	<div class="sec wrap"><div class="legal artikel">
	<?php
	the_post_thumbnail( 'large' );
	the_content();
	wp_link_pages(
		array(
			'before' => '<p>',
			'after'  => '</p>',
		)
	);
	?>
	</div></div>
	</article>
	<?php
}
?>
</main>
<?php
get_footer();

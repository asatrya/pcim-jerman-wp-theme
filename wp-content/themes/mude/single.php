<?php
/**
 * An article. A fallback only: the news of the association are on Substack (ADR-007).
 */

defined( 'ABSPATH' ) || exit;

// Own month names: the date must not depend on an installed language pack.
$mude_months = array( 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember' );

get_header();
?>
<main id="content" tabindex="-1">
<?php
while ( have_posts() ) {
	the_post();
	?>
	<article>
	<div class="ph"><div class="wrap">
	<?php the_title( '<h1>', '</h1>' ); ?>
	<p class="lead"><time datetime="<?php echo esc_attr( get_the_date( 'Y-m-d' ) ); ?>"><?php echo esc_html( get_the_date( 'j' ) . ( 'de' === mude_language() ? '. ' : ' ' ) . mude_text( $mude_months[ (int) get_the_date( 'n' ) - 1 ] ) . ' ' . get_the_date( 'Y' ) ); ?></time></p>
	</div>
	<?php
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by mude_sign().
	echo mude_sign( '', 'var(--teal)' );
	?>
	</div>
	<div class="sec wrap"><div class="legal article">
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

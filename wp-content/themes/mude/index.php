<?php
/**
 * Fallback template.
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<main id="content" tabindex="-1">
<?php
while ( have_posts() ) {
	the_post();
	echo '<section class="sec wrap">';
	the_title( '<h1>', '</h1>' );
	the_content();
	echo '</section>';
}
?>
</main>
<?php
get_footer();

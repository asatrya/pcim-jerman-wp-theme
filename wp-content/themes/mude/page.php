<?php
/**
 * A page. Its content holds the headings and the sections.
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<main id="content" tabindex="-1">
<?php
while ( have_posts() ) {
	the_post();
	the_content();
}
?>
</main>
<?php
get_footer();

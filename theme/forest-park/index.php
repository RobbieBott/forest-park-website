<?php get_header(); ?>
<div class="fp-content">
	<div class="wp-block-cover alignfull fp-hero"><span aria-hidden="true" class="wp-block-cover__background"></span><div class="wp-block-cover__inner-container"><h1><?php echo esc_html(is_search() ? 'Search' : wp_strip_all_tags(get_the_archive_title())); ?></h1></div></div>
	<div class="wp-block-group alignfull"><?php echo fp_studies_list($wp_query->posts); ?></div>
</div>
<?php get_footer();

<?php get_header(); ?>
<div class="fp-content">
	<div class="wp-block-cover alignfull fp-hero"><span aria-hidden="true" class="wp-block-cover__background"></span><div class="wp-block-cover__inner-container"><h1>we can't find that page</h1><div class="wp-block-buttons"><div class="wp-block-button"><a class="wp-block-button__link" style="color:#fff;border-color:#fff" href="<?php echo esc_url(home_url('/')); ?>">Go to the home page</a></div></div></div></div>
	<div class="wp-block-group alignfull"><nav class="all" style="box-shadow:none;padding:0;max-height:none" aria-label="All pages"><?php echo fp_menu('all', 2); ?></nav></div>
</div>
<?php get_footer();

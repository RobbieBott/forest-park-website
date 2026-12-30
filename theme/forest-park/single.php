<?php get_header(); while (have_posts()) : the_post(); ?>
<div class="fp-content">
	<div class="wp-block-cover alignfull fp-hero"><span aria-hidden="true" class="wp-block-cover__background"></span><div class="wp-block-cover__inner-container"><p class="kicker"><?php echo esc_html(get_the_category()[0]->name ?? ''); ?></p><h1><?php the_title(); ?></h1><p><?php echo esc_html(get_the_date() . ' by ' . (get_post_meta(get_the_ID(), 'fp_author', true) ?: get_the_author())); ?></p></div></div>
	<div class="study"><?php the_post_thumbnail('full', ['alt' => '']); the_content(); ?></div>
</div>
<?php endwhile; get_footer();

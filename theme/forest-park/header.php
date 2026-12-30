<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo('charset'); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="skip" href="#main">Skip to the page</a>
<div class="top">
	<header class="wrap">
		<div class="bar">
			<div class="times"><?php echo esc_html(fp_info('times')); ?></div>
			<a href="<?php echo esc_url(home_url('/app/')); ?>">Get the App</a>
		</div>
		<div class="nav">
			<?php echo fp_logo(); ?>
			<nav class="nav-right" aria-label="Main">
				<?php echo fp_menu('main'); ?>
				<a class="visit" href="<?php echo esc_url(home_url('/visit/')); ?>">Visit</a>
				<button class="burger" type="button" aria-label="All pages" aria-expanded="false" aria-controls="all-pages"><svg width="22" height="16" viewBox="0 0 22 16" aria-hidden="true"><path d="M1 2h20M1 8h20M1 14h20" stroke="#2b7f76" stroke-width="2"/></svg></button>
			</nav>
		</div>
		<nav class="all" id="all-pages" aria-label="All pages" hidden><?php echo fp_menu('all', 2); ?></nav>
	</header>
</div>
<main id="main">

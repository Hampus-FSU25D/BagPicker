<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo('charset'); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<header class="site-header">
	<p class="site-title"><a href="<?php echo esc_url(home_url('/')); ?>">BagPicker</a></p>
	<nav class="site-navigation" aria-label="Huvudmeny">
		<ul>
			<li><a href="<?php echo esc_url(home_url('/')); ?>">Startsida</a></li>
			<?php if (function_exists('wc_get_page_permalink')) : ?>
				<li><a href="<?php echo esc_url(wc_get_page_permalink('shop')); ?>">Butik</a></li>
				<li><a href="<?php echo esc_url(wc_get_cart_url()); ?>">Varukorg</a></li>
			<?php endif; ?>
		</ul>
	</nav>
</header>

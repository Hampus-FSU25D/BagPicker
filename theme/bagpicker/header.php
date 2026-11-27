<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo('charset'); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php wp_head(); ?>
</head>
<body id="top" <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="skip-link" href="#main">Hoppa till innehåll</a>
<header class="site-header">
	<div class="site-header__inner">
		<a class="site-wordmark" href="<?php echo esc_url(home_url('/')); ?>" rel="home">BagPicker</a>
		<nav class="site-navigation site-navigation--desktop" aria-label="Huvudmeny">
			<?php
			wp_nav_menu(array(
				'theme_location' => 'primary',
				'container' => false,
				'menu_id' => 'primary-menu',
				'menu_class' => 'menu',
				'fallback_cb' => 'bagpicker_primary_menu_fallback',
			));
			?>
		</nav>
		<div class="site-header__actions">
			<?php if (function_exists('wc_get_cart_url')) : ?>
				<?php $cart_count = (function_exists('WC') && WC()->cart) ? WC()->cart->get_cart_contents_count() : 0; ?>
				<a class="cart-link" href="<?php echo esc_url(wc_get_cart_url()); ?>" aria-label="<?php echo esc_attr(sprintf(_n('Varukorg, %d produkt', 'Varukorg, %d produkter', $cart_count, 'bagpicker'), $cart_count)); ?>">
					<span>Varukorg</span>
					<span class="cart-count" aria-hidden="true"><?php echo esc_html($cart_count); ?></span>
				</a>
			<?php endif; ?>
			<details class="mobile-menu">
				<summary aria-label="Öppna navigering">Meny</summary>
				<nav class="site-navigation site-navigation--mobile" aria-label="Mobilmeny">
					<?php
					wp_nav_menu(array(
						'theme_location' => 'primary',
						'container' => false,
						'menu_id' => 'mobile-menu',
						'menu_class' => 'menu',
						'fallback_cb' => 'bagpicker_primary_menu_fallback',
					));
					?>
				</nav>
			</details>
		</div>
	</div>
</header>
<aside class="demo-notice" aria-label="Information om utbildningsbutiken">
	<p><strong>Utbildningsdemo.</strong> Priser, lager och köpflöde är simulerade. Kategoribilder kan vara platshållare och visa en annan modell.</p>
</aside>

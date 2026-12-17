<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo('charset'); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php wp_head(); ?>
</head>
<body id="top" <?php body_class(); ?>>
<?php wp_body_open(); ?>
<?php
$product_menu = bagpicker_product_menu();
$quick_build_url = bagpicker_quick_build_url();
$account_url = bagpicker_store_page_url('myaccount');
$cart_url = bagpicker_store_page_url('cart');
?>
<a class="skip-link" href="#main">Hoppa till innehåll</a>
<header class="site-header">
	<div class="site-header__inner">
		<a class="site-wordmark" href="<?php echo esc_url(home_url('/')); ?>" rel="home" aria-label="BagPicker – startsida">
			<img src="<?php echo esc_url(bagpicker_asset_url('assets/images/brand/logo.svg')); ?>" alt="BagPicker" width="2172" height="724">
		</a>
		<?php if (post_type_exists('product')) : ?>
			<form class="site-search" role="search" aria-label="Produktsökning" method="get" action="<?php echo esc_url(home_url('/')); ?>">
				<label class="screen-reader-text" for="site-product-search">Sök produkter</label>
				<input id="site-product-search" type="search" name="s" placeholder="Sök produkter" value="<?php echo get_search_query(); ?>">
				<input type="hidden" name="post_type" value="product">
				<button type="submit">Sök</button>
			</form>
		<?php endif; ?>
		<div class="site-header__actions">
			<?php if ($account_url) : ?>
				<a class="account-link" href="<?php echo esc_url($account_url); ?>">Mitt konto</a>
			<?php endif; ?>
			<?php if ($cart_url) : ?>
				<?php echo wp_kses_post(bagpicker_cart_link($cart_url)); ?>
			<?php endif; ?>
		</div>
	</div>
	<?php if ($product_menu) : ?>
		<div class="site-header__navigation">
			<nav class="site-navigation site-navigation--desktop" aria-label="Butiksmeny">
				<?php echo wp_kses_post($product_menu); ?>
			</nav>
			<div class="mobile-store-nav">
				<?php if ($quick_build_url) : ?>
					<a class="mobile-store-nav__quick-build quick-build-nav" href="<?php echo esc_url($quick_build_url); ?>" <?php if (bagpicker_is_quick_build_page()) : ?>aria-current="page"<?php endif; ?>>Quick Build</a>
				<?php endif; ?>
				<details class="mobile-menu">
					<summary>Butik och kategorier</summary>
					<nav class="site-navigation" aria-label="Butiksmeny">
						<?php echo wp_kses_post(bagpicker_product_menu(false)); ?>
					</nav>
				</details>
			</div>
		</div>
	<?php endif; ?>
</header>
<?php bagpicker_render_cookie_banner(); ?>

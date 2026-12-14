<?php
/** BagPicker theme setup. */

if (!defined('ABSPATH')) {
	exit;
}

function bagpicker_setup() {
	add_theme_support('title-tag');
	add_theme_support('post-thumbnails');
	add_theme_support('woocommerce');
	remove_action('woocommerce_sidebar', 'woocommerce_get_sidebar', 10);
}
add_action('after_setup_theme', 'bagpicker_setup');

function bagpicker_asset_url($path) {
	$file_path = get_theme_file_path($path);
	$url = get_theme_file_uri($path);
	return file_exists($file_path) ? add_query_arg('ver', (string) filemtime($file_path), $url) : '';
}

function bagpicker_brand_icons() {
	$icons = array(
		array('favicon.svg', 'image/svg+xml', ''),
		array('favicon-32.png', 'image/png', ' sizes="32x32"'),
		array('favicon.ico', 'image/x-icon', ' sizes="any"'),
	);

	foreach ($icons as $icon) {
		$url = bagpicker_asset_url('assets/images/brand/' . $icon[0]);
		if ($url) {
			printf('<link rel="icon" href="%s" type="%s"%s>' . "\n", esc_url($url), esc_attr($icon[1]), $icon[2]);
		}
	}

	$touch_icon = bagpicker_asset_url('assets/images/brand/apple-touch-icon.png');
	if ($touch_icon) {
		printf('<link rel="apple-touch-icon" href="%s">' . "\n", esc_url($touch_icon));
	}
}
add_action('wp_head', 'bagpicker_brand_icons', 1);

function bagpicker_store_page_url($page) {
	if (!function_exists('wc_get_page_id')) {
		return '';
	}

	$page_id = wc_get_page_id($page);
	return $page_id > 0 && is_post_publicly_viewable($page_id) ? wc_get_page_permalink($page) : '';
}

function bagpicker_product_menu() {
	$shop_url = bagpicker_store_page_url('shop');
	$categories = wp_list_categories(array(
		'taxonomy' => 'product_cat',
		'hide_empty' => true,
		'exclude' => (int) get_option('default_product_cat'),
		'depth' => -1,
		'title_li' => '',
		'show_option_none' => '',
		'echo' => false,
	));

	if (!$shop_url && !$categories) {
		return '';
	}

	$shop_link = $shop_url ? sprintf(
		'<li><a href="%s"%s>Butik</a></li>',
		esc_url($shop_url),
		is_shop() && !is_search() ? ' aria-current="page"' : ''
	) : '';

	return '<ul class="shop-menu">' . $shop_link . $categories . '</ul>';
}

function bagpicker_cart_link($cart_url) {
	$count = WC()->cart ? WC()->cart->get_cart_contents_count() : 0;
	$label = sprintf(_n('Varukorg, %d produkt', 'Varukorg, %d produkter', $count, 'bagpicker'), $count);

	return sprintf(
		'<a class="cart-link" href="%s" aria-label="%s" data-cart-count="%d">Varukorg <span class="cart-count" aria-hidden="true">%s</span></a>',
		esc_url($cart_url),
		esc_attr($label),
		$count,
		esc_html(number_format_i18n($count))
	);
}

function bagpicker_cart_fragment($fragments) {
	$cart_url = bagpicker_store_page_url('cart');
	if ($cart_url) {
		$fragments['a.cart-link'] = bagpicker_cart_link($cart_url);
	}
	return $fragments;
}
add_filter('woocommerce_add_to_cart_fragments', 'bagpicker_cart_fragment');

function bagpicker_store_page_title($title, $post_id) {
	if (is_admin() || !function_exists('wc_get_page_id')) {
		return $title;
	}

	// Translate only the original WooCommerce page names, keeping custom titles.
	$pages = array(
		'Shop' => array('shop', 'Butik'),
		'Cart' => array('cart', 'Varukorg'),
		'Checkout' => array('checkout', 'Kassa'),
		'My account' => array('myaccount', 'Mitt konto'),
	);

	if (isset($pages[$title]) && $post_id === wc_get_page_id($pages[$title][0])) {
		return $pages[$title][1];
	}

	return $title;
}
add_filter('the_title', 'bagpicker_store_page_title', 9, 2);

function bagpicker_store_document_title($title, $post) {
	return bagpicker_store_page_title($title, $post->ID);
}
add_filter('single_post_title', 'bagpicker_store_document_title', 10, 2);

function bagpicker_breadcrumb_defaults($defaults) {
	$defaults['wrap_before'] = '<nav class="woocommerce-breadcrumb" aria-label="Brödsmulor">';
	return $defaults;
}
add_filter('woocommerce_breadcrumb_defaults', 'bagpicker_breadcrumb_defaults');

function bagpicker_enqueue_styles() {
	$style_path = get_stylesheet_directory() . '/style.css';
	$version = file_exists($style_path) ? (string) filemtime($style_path) : '1.0.0';
	wp_enqueue_style('bagpicker-style', get_stylesheet_uri(), array(), $version);

	if (bagpicker_store_page_url('cart')) {
		wp_enqueue_script('wc-cart-fragments');

		// WooCommerce's Cart and Checkout blocks update their store without reloading the page.
		if (is_cart() || is_checkout()) {
			wp_add_inline_script('wc-blocks-data-store', "
				const cartStore = wp.data.select('wc/store/cart');
				let headerCartCount = Number(document.querySelector('.site-header .cart-link').dataset.cartCount);
				wp.data.subscribe(function () {
					if (!cartStore.hasFinishedResolution('getCartData')) {
						return;
					}
					const count = cartStore.getCartData().itemsCount;
					if (count !== headerCartCount) {
						headerCartCount = count;
						jQuery(document.body).trigger('wc_fragment_refresh');
					}
				}, 'wc/store/cart');
			");
		}
	}
}
add_action('wp_enqueue_scripts', 'bagpicker_enqueue_styles');

function bagpicker_checkout_notice_markup() {
	return '<div class="woocommerce-info bagpicker-checkout-notice" role="note">Den här kassan är en visning. Beställningar och betalningar genomförs inte.</div>';
}

function bagpicker_classic_checkout_notice() {
	echo bagpicker_checkout_notice_markup();
}
add_action('woocommerce_before_checkout_form', 'bagpicker_classic_checkout_notice', 5);

function bagpicker_checkout_block_notice($content, $block) {
	if (is_checkout() && ($block['blockName'] ?? '') === 'woocommerce/checkout') {
		return bagpicker_checkout_notice_markup() . $content;
	}
	return $content;
}
add_filter('render_block', 'bagpicker_checkout_block_notice', 10, 2);

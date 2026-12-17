<?php
/** BagPicker theme setup. */

if (!defined('ABSPATH')) {
	exit;
}

require_once __DIR__ . '/catalog-filters.php';
require_once __DIR__ . '/product-details.php';
require_once __DIR__ . '/quick-build-page.php';
require_once __DIR__ . '/cookies.php';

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

function bagpicker_product_menu($include_quick_build = true) {
	$shop_url = bagpicker_store_page_url('shop');
	$quick_build_url = $include_quick_build ? bagpicker_quick_build_url() : '';
	$categories = wp_list_categories(array(
		'taxonomy' => 'product_cat',
		'hide_empty' => true,
		'exclude' => (int) get_option('default_product_cat'),
		'depth' => -1,
		'title_li' => '',
		'show_option_none' => '',
		'echo' => false,
	));

	if (!$shop_url && !$categories && !$quick_build_url) {
		return '';
	}

	$shop_link = $shop_url ? sprintf(
		'<li><a href="%s"%s>Butik</a></li>',
		esc_url($shop_url),
		is_shop() && !is_search() ? ' aria-current="page"' : ''
	) : '';

	$quick_build_link = $quick_build_url ? sprintf('<li><a class="quick-build-nav" href="%s"%s>Quick Build</a></li>',
		esc_url($quick_build_url), bagpicker_is_quick_build_page() ? ' aria-current="page"' : '') : '';
	return '<ul class="shop-menu">' . $quick_build_link . $shop_link . $categories . '</ul>';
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

	if (bagpicker_is_quick_build_page()) {
		wp_enqueue_style('bagpicker-quick-build', bagpicker_asset_url('assets/css/quick-build.css'), array('bagpicker-style'), null);
		wp_enqueue_script('bagpicker-quick-build', bagpicker_asset_url('assets/js/quick-build.js'), array(), null, true);
	}

	if (function_exists('is_account_page') && is_account_page()) {
		wp_enqueue_style('bagpicker-account', bagpicker_asset_url('assets/css/account.css'), array('bagpicker-style'), null);
	}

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

add_filter('woocommerce_account_menu_items', function ($items) {
	if (isset($items['dashboard'])) {
		$items['dashboard'] = 'Översikt';
	}
	return $items;
});

add_action('woocommerce_account_content', function () {
	if (!is_wc_endpoint_url()) {
		echo '<h2>Översikt</h2>';
	}
}, 5);

function bagpicker_shop_archive_setup() {
	if (!function_exists('is_shop') || (!is_shop() && !is_product_category())) {
		return;
	}

	bagpicker_use_catalog_cards();

	add_action('woocommerce_archive_description', function () {
		echo '<p class="catalog-notice">Utbildningsbutik med simulerade priser och lagersaldon. Illustrationsbilder kan avvika från produkten.</p>';
	}, 20);
	if (get_query_var('bagpicker_catalog_filters')) {
		// Keep the search and its filters available even when only one product matches.
		add_filter('woocommerce_redirect_single_search_result', '__return_false');
		add_action('woocommerce_shop_loop_header', 'bagpicker_catalog_filter_layout', 20);
		add_action('woocommerce_after_main_content', function () {
			echo '</div></div>';
		}, 5);
		remove_action('woocommerce_no_products_found', 'wc_no_products_found', 10);
		add_action('woocommerce_no_products_found', 'bagpicker_catalog_filter_empty', 10);
	}
	add_action('woocommerce_before_shop_loop', function () {
		echo '<div class="catalog-toolbar">';
	}, 15);
	remove_action('woocommerce_before_shop_loop', 'woocommerce_catalog_ordering', 30);
	add_action('woocommerce_before_shop_loop', function () {
		woocommerce_catalog_ordering(array('useLabel' => true));
	}, 30);
	add_action('woocommerce_before_shop_loop', function () {
		echo '</div>';
	}, 35);

	add_filter('woocommerce_pagination_args', function ($args) {
		$args['prev_text'] = 'Föregående';
		$args['next_text'] = 'Nästa';
		$args['end_size'] = 1;
		$args['mid_size'] = 1;
		return $args;
	});
}
add_action('wp', 'bagpicker_shop_archive_setup');

add_action('wp', function () {
	if (is_front_page() && function_exists('wc_get_products')) {
		bagpicker_use_catalog_cards();
	}
});

function bagpicker_home_product_ids($categories) {
	$ids = array();
	if (!function_exists('wc_get_products')) {
		return $ids;
	}

	// Represent different parts of the assortment before filling from the other categories.
	$priority = array_flip(array('drivers', 'jarnset', 'putters', 'golfbagar'));
	usort($categories, function ($first, $second) use ($priority) {
		return ($priority[$first->slug] ?? 4) <=> ($priority[$second->slug] ?? 4);
	});

	foreach ($categories as $category) {
		$candidates = wc_get_products(array(
			'status' => 'publish',
			'visibility' => 'catalog',
			'stock_status' => 'instock',
			'category' => array($category->slug),
			'exclude' => $ids,
			'limit' => 8,
			'orderby' => 'date',
			'order' => 'DESC',
		));
		if (!$candidates) {
			continue;
		}

		// Prefer images of the same brand and category, then other usable category images.
		$selected = null;
		foreach ($candidates as $candidate) {
			$match = $candidate->get_meta('_bagpicker_image_match_level');
			if ($match === 'placeholder' || !wp_attachment_is_image($candidate->get_image_id())) {
				continue;
			}
			$selected ??= $candidate;
			if ($match === 'brand_category') {
				$selected = $candidate;
				break;
			}
		}
		$ids[] = ($selected ?? reset($candidates))->get_id();
		if (count($ids) === 4) {
			break;
		}
	}

	return $ids;
}

function bagpicker_use_catalog_cards() {
	add_filter('body_class', function ($classes) {
		$classes[] = 'bagpicker-catalog';
		return $classes;
	});

	remove_action('woocommerce_before_shop_loop_item_title', 'woocommerce_template_loop_product_thumbnail', 10);
	add_action('woocommerce_before_shop_loop_item_title', 'bagpicker_catalog_image', 10);
	remove_action('woocommerce_shop_loop_item_title', 'woocommerce_template_loop_product_title', 10);
	add_action('woocommerce_shop_loop_item_title', 'bagpicker_catalog_title', 10);
	add_action('woocommerce_after_shop_loop_item_title', 'bagpicker_catalog_stock', 9);
}

function bagpicker_catalog_image() {
	global $product;

	$image = woocommerce_get_product_thumbnail('medium_large', array(
		'sizes' => '(max-width: 23rem) 90vw, (max-width: 50rem) 44vw, (max-width: 68rem) 29vw, (max-width: 85rem) 21vw, 260px',
	), false);
	$placeholder = $image && $product->get_meta('_bagpicker_image_match_level') === 'placeholder';

	echo $placeholder ? '<div class="catalog-image catalog-image--placeholder">' : '<div class="catalog-image">';
	if ($image) {
		echo $image; // WordPress generates the responsive attachment markup.
		if ($placeholder) {
			echo '<span class="catalog-image__label">Produktfoto saknas</span>';
		}
	} else {
		echo '<span class="catalog-image__missing">Produktfoto saknas</span>';
	}
	echo '</div>';
}

function bagpicker_product_identity($product) {
	$brands = wc_get_product_terms($product->get_id(), 'product_brand', array('fields' => 'names'));
	if (!$brands) {
		// The catalog importer stores the brand as the product's only tag.
		$brands = wc_get_product_terms($product->get_id(), 'product_tag', array('fields' => 'names'));
	}
	$brand = count($brands) === 1 ? reset($brands) : '';
	$name = $product->get_name();
	$year = '';

	// Imported product names carry the model year as a parenthesized suffix.
	if (preg_match('/\s+\(((?:19|20)\d{2})\)$/', $name, $match, PREG_OFFSET_CAPTURE)) {
		$year = $match[1][0];
		$name = substr($name, 0, $match[0][1]);
		$name = preg_replace('/\s+\(' . $year . '\)$/', '', $name);
	}
	if ($brand && str_starts_with($name, $brand . ' ')) {
		$name = substr($name, strlen($brand) + 1);
	}

	return array($brand, $name, $year);
}

function bagpicker_catalog_title() {
	global $product;

	list($brand, $name, $year) = bagpicker_product_identity($product);
	if ($brand || $year) {
		echo '<div class="catalog-product-meta">';
		if ($brand) {
			echo '<span>' . esc_html($brand) . '</span>';
		}
		if ($year) {
			echo '<span>' . esc_html($year) . '</span>';
		}
		echo '</div>';
	}
	$heading = is_front_page() ? 'h3' : 'h2';
	printf('<%1$s class="woocommerce-loop-product__title">%2$s</%1$s>', $heading, esc_html($name));
}

function bagpicker_catalog_stock() {
	global $product;

	$labels = array(
		'instock' => $product->is_type('variable') ? 'Varianter i lager' : 'I lager',
		'outofstock' => 'Slut i lager',
		'onbackorder' => 'Restnoterad',
	);
	$status = $product->get_stock_status();
	if (isset($labels[$status])) {
		printf('<span class="catalog-stock catalog-stock--%s">%s</span>', esc_attr($status), esc_html($labels[$status]));
	}
}

function bagpicker_checkout_notice_markup() {
	return '<p class="bagpicker-checkout-notice">Utbildningsbutik. Använd fiktiva kund- och leveransuppgifter för att prova kassan.</p>';
}

function bagpicker_classic_checkout_notice() {
	echo bagpicker_checkout_notice_markup();
}
add_action('woocommerce_before_checkout_form', 'bagpicker_classic_checkout_notice', 5);

function bagpicker_checkout_block_notice($content, $block) {
	if (is_checkout() && !is_order_received_page() && ($block['blockName'] ?? '') === 'woocommerce/checkout') {
		return bagpicker_checkout_notice_markup() . $content;
	}
	return $content;
}
add_filter('render_block', 'bagpicker_checkout_block_notice', 10, 2);

function bagpicker_shop_link_markup($label, $class) {
	$url = bagpicker_store_page_url('shop');
	return $url ? sprintf('<a class="%s" href="%s">%s</a>', esc_attr($class), esc_url($url), esc_html($label)) : '';
}

function bagpicker_cart_continue_link() {
	return '<p class="bagpicker-cart-continue">' . bagpicker_shop_link_markup('Fortsätt handla', 'text-link') . '</p>';
}
add_filter('render_block_woocommerce/cart', function ($content) {
	return is_cart() ? bagpicker_cart_continue_link() . $content : $content;
});
add_action('woocommerce_before_cart', function () {
	echo bagpicker_cart_continue_link();
});

add_filter('woocommerce_order_button_text', function ($label) {
	return is_checkout() ? 'Slutför demoköp' : $label;
});

add_filter('woocommerce_thankyou_order_received_text', function ($text, $order) {
	if ($order && $order->has_status('bagpicker-demo')) {
		return 'Din demobeställning har registrerats. Inga pengar har dragits och ingen vara skickas.';
	}
	return $text;
}, 10, 2);

add_filter('woocommerce_date_format', function ($format) {
	return is_order_received_page() || is_account_page() ? 'j F Y' : $format;
});

add_action('woocommerce_thankyou', function ($order_id) {
	$order = wc_get_order($order_id);
	if ($order && $order->has_status('bagpicker-demo')) {
		echo '<p class="bagpicker-order-return">' . bagpicker_shop_link_markup('Tillbaka till butiken', 'button button--primary') . '</p>';
	}
}, 30);

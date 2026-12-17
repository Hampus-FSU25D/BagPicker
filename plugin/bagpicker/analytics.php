<?php

defined('ABSPATH') || exit;

function bagpicker_statistics_allowed() {
	return ($_COOKIE['bagpicker_statistics'] ?? '') === 'granted';
}

function bagpicker_analytics_id($name, $pattern) {
	$value = defined($name) ? constant($name) : getenv($name);
	return is_string($value) && preg_match($pattern, $value) ? $value : '';
}

// Public paths and generic labels keep request URLs and referrers out of Analytics.
function bagpicker_analytics_page() {
	$page = array('path' => '/', 'title' => 'BagPicker');
	if (is_search()) {
		$page = array('path' => '/sok/', 'title' => 'Produktsökning');
	} elseif (is_order_received_page()) {
		$page = array('path' => '/orderbekraftelse/', 'title' => 'Orderbekräftelse');
	} elseif (is_checkout()) {
		$page = array('path' => '/kassa/', 'title' => 'Kassa');
	} elseif (is_account_page()) {
		$page = array('path' => '/konto/', 'title' => 'Mitt konto');
	} elseif (is_cart()) {
		$page = array('path' => '/varukorg/', 'title' => 'Varukorg');
	} elseif (is_shop() || is_product_taxonomy()) {
		$page = array('path' => '/butik/', 'title' => 'Butik');
	} elseif (is_singular() && get_post_status() === 'publish' && !get_post_field('post_password')) {
		$post = get_queried_object();
		$page = array('path' => '/' . $post->post_name . '/', 'title' => get_the_title($post));
	}
	return array(
		'page_location' => home_url($page['path']),
		'page_title' => $page['title'],
		// Supply a safe URL explicitly so the Google tag never falls back to document.referrer.
		'page_referrer' => home_url('/'),
	);
}

add_action('wp_enqueue_scripts', static function () {
	$path = 'assets/js/analytics.js';
	wp_enqueue_script('bagpicker-analytics', plugins_url($path, BAGPICKER_PLUGIN_FILE), array(), (string) filemtime(__DIR__ . '/' . $path), true);
	$config = array(
		'container' => bagpicker_analytics_id('BAGPICKER_GTM_ID', '/\AGTM-[A-Z0-9]+\z/'),
		'measurement' => bagpicker_analytics_id('BAGPICKER_GA4_ID', '/\AG-[A-Z0-9]+\z/'),
		'cookiePath' => wp_parse_url(home_url('/'), PHP_URL_PATH) ?: '/',
		'page' => function_exists('WC') ? bagpicker_analytics_page() : array(),
	);
	wp_add_inline_script('bagpicker-analytics', 'const bagpickerAnalytics = ' . wp_json_encode($config, JSON_HEX_TAG) . ';', 'before');
});

function bagpicker_analytics_item($product, $quantity = 1) {
	return array(
		'item_id' => (string) $product->get_id(),
		'item_name' => $product->get_name(),
		'price' => (float) wc_get_price_excluding_tax($product),
		'quantity' => $quantity,
	);
}

function bagpicker_analytics_ecommerce($items, $currency = null) {
	return array(
		'currency' => $currency ?? get_woocommerce_currency(),
		'value' => round(array_sum(array_map(static fn($item) => $item['price'] * $item['quantity'], $items)), wc_get_price_decimals()),
		'items' => $items,
	);
}

// Only the classic product form and WooCommerce's catalogue AJAX endpoint use this path.
// Quick Build publishes the whole batch after success, including after any price confirmation.
function bagpicker_analytics_cart_items($item = null) {
	static $items = array();
	if ($item !== null) {
		$items[] = $item;
	}
	return $items;
}

add_action('woocommerce_add_to_cart', static function ($key, $id, $quantity, $variation) {
	if (!bagpicker_statistics_allowed() || (!isset($_REQUEST['add-to-cart']) && ($_GET['wc-ajax'] ?? '') !== 'add_to_cart')) {
		return;
	}
	$product = wc_get_product($variation ?: $id);
	if ($product) {
		bagpicker_analytics_cart_items(bagpicker_analytics_item($product, $quantity));
	}
}, 10, 4);

function bagpicker_analytics_save_cart_event() {
	if (bagpicker_analytics_cart_items() && WC()->session) {
		WC()->session->set('bagpicker_analytics_cart', array(
			'payload' => bagpicker_analytics_ecommerce(bagpicker_analytics_cart_items()),
			'expires' => time() + MINUTE_IN_SECONDS,
		));
	}
}

add_filter('woocommerce_add_to_cart_redirect', static function ($url) {
	if ($url || get_option('woocommerce_cart_redirect_after_add') === 'yes') {
		bagpicker_analytics_save_cart_event();
	}
	return $url;
}, PHP_INT_MAX);

add_filter('woocommerce_add_to_cart_fragments', static function ($fragments) {
	if (($_GET['wc-ajax'] ?? '') === 'add_to_cart' && bagpicker_analytics_cart_items()) {
		if (get_option('woocommerce_cart_redirect_after_add') === 'yes') {
			bagpicker_analytics_save_cart_event();
		} else {
			// This response-only field has no matching DOM element and is read on Woo's success event.
			$payload = wp_json_encode(bagpicker_analytics_ecommerce(bagpicker_analytics_cart_items()), JSON_HEX_AMP);
			$fragments['#bagpicker-cart-analytics'] = '<template data-ecommerce="' . esc_attr($payload) . '"></template>';
		}
	}
	return $fragments;
});

function bagpicker_analytics_event($name = '', $payload = array(), $key = '') {
	static $events = array();
	if ($name !== '') {
		$events[] = array('name' => $name, 'payload' => $payload, 'key' => $key);
	}
	return $events;
}

add_action('bagpicker_quick_build_generated', static function ($id) {
	if (bagpicker_statistics_allowed()) {
		bagpicker_analytics_event('quick_build_generate', array(), $id);
	}
});

add_action('bagpicker_quick_build_added', static function ($id, $strategy, $lines) {
	if (!bagpicker_statistics_allowed()) {
		return;
	}
	$items = array();
	foreach ($lines as $line) {
		$product = wc_get_product($line['variation_id'] ?: $line['product_id']);
		if ($product) {
			$items[] = bagpicker_analytics_item($product, $line['quantity']);
		}
	}
	$key = $id . ':' . $strategy;
	$selection = array('recommendation_strategy' => $strategy);
	bagpicker_analytics_event('quick_build_select', $selection, $key);
	bagpicker_analytics_event('add_to_cart', array('ecommerce' => bagpicker_analytics_ecommerce($items), 'cart_source' => 'quick_build'), $key);
	bagpicker_analytics_event('quick_build_add_to_cart', $selection, $key);
}, 10, 3);

// WooCommerce runs this on both confirmation templates after checking order access.
add_action('woocommerce_thankyou_bagpicker_demo', static function ($order_id) {
	if (!bagpicker_statistics_allowed()) {
		return;
	}
	$order = wc_get_order($order_id);
	if (!$order || !$order->has_status('bagpicker-demo') || $order->get_meta('_bagpicker_demo_order') !== 'yes') {
		return;
	}
	$items = array();
	foreach ($order->get_items() as $line) {
		$quantity = $line->get_quantity();
		if ($quantity > 0) {
			$items[] = array(
				'item_id' => (string) ($line->get_variation_id() ?: $line->get_product_id()),
				'item_name' => $line->get_name(),
				'price' => (float) $line->get_total() / $quantity,
				'quantity' => $quantity,
			);
		}
	}
	$transaction = 'demo-' . substr(wp_hash('bagpicker-analytics:' . $order->get_id()), 0, 24);
	$ecommerce = bagpicker_analytics_ecommerce($items, $order->get_currency()) + array('transaction_id' => $transaction);
	bagpicker_analytics_event('purchase', array('ecommerce' => $ecommerce, 'purchase_mode' => 'simulation'), $transaction);
});

add_action('wp_footer', static function () {
	if (!function_exists('WC')) {
		return;
	}
	$session = WC()->session;
	$pending = $session ? $session->get('bagpicker_analytics_cart') : null;
	if ($pending) {
		$session->__unset('bagpicker_analytics_cart');
	}

	if (is_product() && get_post_status() === 'publish' && !get_post_field('post_password') && ($product = wc_get_product(get_queried_object_id()))) {
		bagpicker_analytics_event('view_item', array('ecommerce' => bagpicker_analytics_ecommerce(array(bagpicker_analytics_item($product)))));
	}
	if (bagpicker_statistics_allowed() && ($items = bagpicker_analytics_cart_items())) {
		bagpicker_analytics_event('add_to_cart', array('ecommerce' => bagpicker_analytics_ecommerce($items), 'cart_source' => 'shop'));
	} elseif (bagpicker_statistics_allowed() && $pending && $pending['expires'] >= time()) {
		bagpicker_analytics_event('add_to_cart', array('ecommerce' => $pending['payload'], 'cart_source' => 'shop'));
	}

	if (is_checkout() && !is_wc_endpoint_url() && WC()->cart && !WC()->cart->is_empty()) {
		$items = array();
		foreach (WC()->cart->get_cart() as $line) {
			$items[] = bagpicker_analytics_item($line['data'], $line['quantity']);
		}
		$composition = array_map(static fn($item) => array($item['item_id'], $item['quantity']), $items);
		sort($composition);
		bagpicker_analytics_event('begin_checkout', array('ecommerce' => bagpicker_analytics_ecommerce($items)), md5(wp_json_encode($composition)));
	}

	$events = bagpicker_analytics_event();
	if ($events) {
		printf('<script type="application/json" id="bagpicker-analytics-events">%s</script>', wp_json_encode($events, JSON_HEX_TAG));
	}
}, 15);

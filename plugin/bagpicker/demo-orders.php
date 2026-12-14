<?php
/** Complete native WooCommerce checkout as a simulation without collecting payment. */

defined('ABSPATH') || exit;

add_action('init', function () {
	register_post_status('wc-bagpicker-demo', array(
		'label' => 'Simulerad',
		'public' => false,
		'exclude_from_search' => true,
		'show_in_admin_all_list' => true,
		'show_in_admin_status_list' => true,
		'label_count' => _n_noop('Simulerad <span class="count">(%s)</span>', 'Simulerade <span class="count">(%s)</span>', 'bagpicker'),
	));
});

add_filter('wc_order_statuses', function ($statuses) {
	$statuses['wc-bagpicker-demo'] = 'Simulerad';
	return $statuses;
});

add_filter('woocommerce_payment_gateways', function ($gateways) {
	$gateways[] = new class extends WC_Payment_Gateway {
		public function __construct() {
			$this->id = 'bagpicker_demo';
			$this->title = 'Simulerat köp';
			$this->method_title = $this->title;
			$this->description = 'Ingen betalning tas ut och ingen vara skickas.';
			$this->method_description = $this->description;
			$this->enabled = 'yes';
			$this->has_fields = false;
			$this->supports = array('products');
		}

		public function process_payment($order_id) {
			$order = wc_get_order($order_id);
			if (!$order || $order->get_meta('_bagpicker_demo_order') !== 'yes'
				|| $order->get_payment_method() !== $this->id
				|| !$order->has_status(array('pending', 'failed', 'bagpicker-demo'))) {
				wc_add_notice('Demobeställningen kunde inte registreras. Gå tillbaka till varukorgen och försök igen.', 'error');
				return array('result' => 'failure');
			}

			// This status is neither paid nor eligible for normal fulfillment.
			if (!$order->has_status('bagpicker-demo') && !$order->update_status('bagpicker-demo')) {
				wc_add_notice('Demobeställningen kunde inte registreras. Försök igen.', 'error');
				return array('result' => 'failure');
			}
			wc_release_stock_for_order($order);
			wc_release_coupons_for_order($order);
			if (WC()->cart && $order->has_cart_hash(WC()->cart->get_cart_hash())) {
				WC()->cart->empty_cart();
			}
			return array('result' => 'success', 'redirect' => $this->get_return_url($order));
		}
	};
	return $gateways;
});

add_filter('woocommerce_available_payment_gateways', function ($gateways) {
	return array_intersect_key($gateways, array('bagpicker_demo' => true));
}, PHP_INT_MAX);

function bagpicker_mark_demo_order($order) {
	$order->update_meta_data('_bagpicker_demo_order', 'yes');
}
add_action('woocommerce_checkout_create_order', 'bagpicker_mark_demo_order');
add_action('woocommerce_store_api_checkout_update_order_from_request', 'bagpicker_mark_demo_order');

// Keep zero-total checkouts on the demo gateway too, so WooCommerce never calls payment_complete.
add_filter('woocommerce_cart_needs_payment', function ($needs_payment, $cart) {
	return $needs_payment || !$cart->is_empty();
}, 10, 2);
add_filter('woocommerce_order_needs_payment', function ($needs_payment, $order) {
	return $needs_payment || ($order->get_meta('_bagpicker_demo_order') === 'yes' && $order->has_status(array('pending', 'failed')));
}, 10, 2);

// Skip creating holds for demo orders while keeping existing holds visible to stock validation.
add_filter('woocommerce_order_hold_stock_minutes', function ($minutes, $order) {
	return $order->get_meta('_bagpicker_demo_order') === 'yes' ? 0 : $minutes;
}, 10, 2);
add_filter('woocommerce_can_reduce_order_stock', function ($can_reduce, $order) {
	return $can_reduce && $order->get_meta('_bagpicker_demo_order') !== 'yes';
}, 10, 2);

add_filter('woocommerce_webhook_should_deliver', function ($deliver, $webhook) {
	return $deliver && $webhook->get_resource() !== 'order';
}, 10, 2);

add_action('woocommerce_shipping_init', function () {
	class BagPicker_Demo_Shipping extends WC_Shipping_Method {
		public function __construct() {
			$this->id = 'bagpicker_demo';
			$this->title = 'Demoleverans';
			$this->method_title = $this->title;
			$this->enabled = 'yes';
			$this->supports = array();
		}

		public function calculate_shipping($package = array()) {
			$this->add_rate(array('id' => $this->id, 'label' => $this->title, 'cost' => 0));
		}
	}
});
add_filter('woocommerce_shipping_methods', function ($methods) {
	$methods['bagpicker_demo'] = BagPicker_Demo_Shipping::class;
	return $methods;
});

add_filter('transient_wc_shipping_method_count', function ($count) {
	// Recount a pre-demo cache that could otherwise hide shipping until it expires.
	return is_array($count) && isset($count['legacy']) && !$count['legacy'] ? false : $count;
});

add_filter('woocommerce_cart_shipping_packages', function ($packages) {
	foreach ($packages as &$package) {
		// Invalidate older, pre-demo rates already cached in cart sessions.
		$package['bagpicker_demo_shipping'] = true;
	}
	unset($package);
	return $packages;
});
add_filter('woocommerce_package_rates', function ($rates) {
	return array_intersect_key($rates, array('bagpicker_demo' => true));
}, 20);

add_action('woocommerce_blocks_payment_method_type_registration', function ($registry) {
	$registry->register(new class extends \Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType {
		protected $name = 'bagpicker_demo';

		public function initialize() {}

		public function get_payment_method_script_handles() {
			$path = 'assets/js/demo-payment.js';
			wp_register_script(
				'bagpicker-demo-payment',
				plugins_url($path, BAGPICKER_PLUGIN_FILE),
				array('wc-blocks-registry', 'wc-blocks-checkout', 'wc-settings', 'wp-element'),
				(string) filemtime(__DIR__ . '/' . $path),
				true
			);
			return array('bagpicker-demo-payment');
		}

		public function get_payment_method_data() {
			$gateway = WC()->payment_gateways()->payment_gateways()[$this->name];
			return array(
				'title' => $gateway->get_title(),
				'description' => $gateway->get_description(),
				'supports' => $gateway->supports,
			);
		}
	});
});

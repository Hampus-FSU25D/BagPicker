<?php
// Run with php tests/catalog-filters.php /path/to/disposable-wordpress.
if (PHP_SAPI !== 'cli') {
	exit;
}

$wp_root = $argv[1] ?? '';
if (!$wp_root || !is_file($wp_root . '/wp-load.php')) {
	throw new RuntimeException('Pass the path to a disposable WordPress site with WooCommerce and BagPicker active.');
}
require $wp_root . '/wp-load.php';
if (wp_get_environment_type() !== 'local' || !function_exists('bagpicker_catalog_filter_query')) {
	throw new RuntimeException('This test requires an isolated local WordPress site with BagPicker active.');
}

function check($condition, $message) {
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

$visibility_checks = 0;
add_filter('woocommerce_variation_is_visible', function ($visible) use (&$visibility_checks) {
	++$visibility_checks;
	return $visible;
});

function shop_query($page, $filters = array()) {
	$_GET = $filters;
	$query = new WP_Query();
	$query->parse_query(array('post_type' => 'product', 'paged' => $page));
	WC()->query->product_query($query);
	return $query;
}

wp_set_current_user(0);
$model = new WC_Product_Variable();
$model->set_name('Temporary catalog filter test');
$model->set_status('publish');
$model->set_catalog_visibility('visible');
$attribute = new WC_Product_Attribute();
$attribute->set_name('Test option');
$attribute->set_options(array('A', 'B'));
$attribute->set_variation(true);
$model->set_attributes(array($attribute));
$variants = array();
try {
	$model->save();
	foreach (array('A' => array('100', 'outofstock'), 'B' => array('300', 'instock')) as $option => [$price, $stock]) {
		$variation = new WC_Product_Variation();
		$variation->set_parent_id($model->get_id());
		$variation->set_attributes(array('test-option' => $option));
		$variation->set_regular_price($price);
		$variation->set_stock_status($stock);
		$variation->save();
		$variants[$option] = $variation;
	}
	WC_Product_Variable::sync($model->get_id());
	add_filter('loop_shop_post_in', static fn() => array($model->get_id()));

	$cold = shop_query(1)->get('bagpicker_catalog_filters');
	check($cold['has_prices'] && isset($cold['available']['stock']['instock']), 'The fixture must provide available filter choices.');

	wp_cache_flush_runtime();
	$visibility_checks = 0;
	$second_page = shop_query(2);
	check($cold === $second_page->get('bagpicker_catalog_filters'), 'Filter choices must cover the whole archive on every page.');
	check($second_page->get('paged') === 2 && $second_page->get('post__in') === array($model->get_id()), 'Leave unfiltered WooCommerce pagination and constraints in place.');
	check($visibility_checks === 0, 'A repeated unfiltered archive request must not scan variations for filter choices.');

	$filters = array('bp_stock' => 'instock', 'bp_max' => '150');
	check(shop_query(1, $filters)->get('post__in') === array(0), 'Stock and price on different variations must not match.');
	check(shop_query(1, array('bp_stock' => 'instock', 'bp_max' => '350'))->get('post__in') === array($model->get_id()), 'A matching variation must return its parent.');

	$hide_stock = static fn() => 'yes';
	add_filter('pre_option_woocommerce_hide_out_of_stock_items', $hide_stock);
	$hidden_stock = shop_query(1, array('bp_max' => '150'));
	check($hidden_stock->get('post__in') === array(0), 'WooCommerce must exclude the cheaper out-of-stock variation when configured to hide it.');
	check(!isset($hidden_stock->get('bagpicker_catalog_filters')['available']['stock']['outofstock']), 'Filter choices must respect the WooCommerce stock setting.');
	remove_filter('pre_option_woocommerce_hide_out_of_stock_items', $hide_stock);

	$variants['A']->set_stock_status('instock');
	$variants['A']->save();
	$visibility_checks = 0;
	$updated = shop_query(1)->get('bagpicker_catalog_filters');
	check($visibility_checks > 0 && !isset($updated['available']['stock']['outofstock']), 'A variation stock change must refresh filter choices.');
	check(shop_query(1, $filters)->get('post__in') === array($model->get_id()), 'Matching must use the current variation stock.');

	$variants['A']->set_status('private');
	$variants['A']->save();
	check(shop_query(1, $filters)->get('post__in') === array(0), 'A disabled variation must not match.');

	$model = wc_get_product($model->get_id());
	$model->set_catalog_visibility('hidden');
	$model->save();
	check(shop_query(1, array('bp_max' => '350'))->get('post__in') === array(0), 'A hidden parent must stay out of the shop results.');
	echo "Catalog filter checks passed.\n";
} finally {
	foreach ($variants as $variation) {
		$variation->delete(true);
	}
	if ($model->get_id()) {
		$model->delete(true);
	}
}

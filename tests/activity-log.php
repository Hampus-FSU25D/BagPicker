<?php
// Run with php tests/activity-log.php /path/to/disposable-wordpress.
if (PHP_SAPI !== 'cli') {
	exit;
}

$root = $argv[1] ?? '';
if (!$root || !is_file($root . '/wp-load.php')) {
	throw new RuntimeException('Pass an isolated WordPress site with WooCommerce and BagPicker active.');
}
require $root . '/wp-load.php';
if (wp_get_environment_type() !== 'local' || !function_exists('bagpicker_submit_quick_build')) {
	throw new RuntimeException('This test requires an isolated local WordPress site with BagPicker active.');
}
require_once dirname(BAGPICKER_PLUGIN_FILE) . '/batch-admin.php';

$failures = array();
function check($condition, $message) {
	global $failures;
	if (!$condition) {
		$failures[] = $message;
	}
}

function log_ids() {
	return get_posts(array('post_type' => 'bagpicker_event', 'post_status' => 'private', 'fields' => 'ids', 'numberposts' => -1));
}

function new_events($previous) {
	return array_values(array_map('bagpicker_log_read', array_diff(log_ids(), $previous)));
}

function batch_request($action, $post) {
	$_POST = $post;
	$_REQUEST = $post;
	$redirect = static function ($location, $status) {
		throw new LogicException($location, $status);
	};
	add_filter('wp_redirect', $redirect, 10, 2);
	try {
		do_action('admin_post_bagpicker_batch_' . $action);
		throw new RuntimeException('Batch did not redirect.');
	} catch (LogicException $response) {
		check($response->getCode() === 303, 'Batch must still redirect with HTTP 303.');
		parse_str((string) wp_parse_url($response->getMessage(), PHP_URL_QUERY), $query);
		return $query;
	} finally {
		remove_filter('wp_redirect', $redirect, 10);
	}
}

$original_events = log_ids();
$session = wp_generate_uuid4();
$_SERVER['REMOTE_ADDR'] = 'activity-test-' . $session;
$network = substr(wp_hash($_SERVER['REMOTE_ADDR']), 0, 32);
$rate_key = 'bp_qb_rate_' . $network;
$lock = 'bp_qb_lock_' . $network;
$product = new WC_Product_Variable();
$variation = new WC_Product_Variation();
try {
	wp_set_current_user(0);
	$form = wp_generate_uuid4();
	$state = array('values' => array('budget' => '', 'handicap' => ''), 'notice' => '', 'result' => null);
	$issued = time() - HOUR_IN_SECONDS;
	$_POST = array('qb_form' => $form, 'qb_issued' => (string) $issued,
		'qb_nonce' => wp_create_nonce('bagpicker_qb_' . $session . $form . $issued), 'budget' => 'raw-test-input');
	$previous = log_ids();
	check(bagpicker_submit_quick_build($state, $session)['notice'] !== '', 'Expired form must still display a notice.');
	bagpicker_submit_quick_build($state, $session);
	$events = new_events($previous);
	check(count($events) === 1 && ($events[0]['operation'] ?? '') === 'quick_build'
		&& ($events[0]['data']['result']['reason'] ?? '') === 'invalid_or_expired_form', 'Expired form must produce one rejection log for repeated requests.');
	check(!str_contains(wp_json_encode($events), 'raw-test-input') && !str_contains(wp_json_encode($events), $session), 'Rejection log must omit raw input and request identifiers.');

	$issued = time();
	$_POST['qb_issued'] = (string) $issued;
	$_POST['qb_nonce'] = wp_create_nonce('bagpicker_qb_' . $session . $form . $issued);
	add_option($lock, $issued, '', false);
	$previous = log_ids();
	bagpicker_submit_quick_build($state, $session);
	check((new_events($previous)[0]['data']['result']['reason'] ?? '') === 'busy', 'Busy Quick Build must log the rejection.');
	delete_option($lock);
	set_transient($rate_key, array('count' => 20, 'until' => $issued + MINUTE_IN_SECONDS), MINUTE_IN_SECONDS);
	$previous = log_ids();
	bagpicker_submit_quick_build($state, $session);
	check((new_events($previous)[0]['data']['result']['reason'] ?? '') === 'rate_limited', 'Rate-limited Quick Build must log the rejection.');

	$admin = get_users(array('role' => 'administrator', 'number' => 1, 'fields' => 'ID'))[0] ?? 0;
	wp_set_current_user($admin);
	if (!current_user_can('manage_options') || !current_user_can('edit_products')) {
		throw new RuntimeException('The local fixture needs a WooCommerce administrator.');
	}
	$previous = log_ids();
	$response = batch_request('preview', array('_wpnonce' => wp_create_nonce('bagpicker_batch_preview'), 'change' => 'enabled:yes'));
	$event = new_events($previous)[0] ?? array();
	check(($response['notice'] ?? '') === 'no_selection', 'An empty batch selection must still be rejected.');
	check(($event['operation'] ?? '') === 'batch' && ($event['data']['stage'] ?? '') === 'preview'
		&& ($event['data']['result']['reason'] ?? '') === 'no_selection', 'An invalid preview must be recorded with its reason.');

	$previous = log_ids();
	$response = batch_request('preview', array('_wpnonce' => wp_create_nonce('bagpicker_batch_preview'),
		'change' => 'enabled:yes', 'products' => array('raw-test-input')));
	$events = new_events($previous);
	check(($response['notice'] ?? '') === 'invalid_selection'
		&& ($events[0]['data']['result']['reason'] ?? '') === 'invalid_selection', 'Invalid batch IDs must be logged with the rejection reason.');
	check(!str_contains(wp_json_encode($events), 'raw-test-input'), 'Batch rejections must omit submitted product IDs.');

	$id = wp_generate_uuid4();
	$previous = log_ids();
	$response = batch_request('apply', array('_wpnonce' => wp_create_nonce('bagpicker_batch_apply_' . $id), 'batch_id' => $id));
	$event = new_events($previous)[0] ?? array();
	check(($response['notice'] ?? '') === 'needs_preview', 'An expired preview must still be rejected.');
	check(($event['data']['stage'] ?? '') === 'apply' && ($event['data']['result']['reason'] ?? '') === 'needs_preview', 'An expired preview must be recorded.');

	$product->set_name('Temporary activity log test product');
	$product->save();
	$variation->set_parent_id($product->get_id());
	$variation->save();
	$_POST = array('bagpicker_product_data_nonce' => wp_create_nonce('bagpicker_save_product_data'),
		'_bagpicker_enabled' => 'yes', '_bagpicker_classification_source' => 'private-test-note');
	$previous = log_ids();
	do_action('woocommerce_admin_process_product_object', $product);
	check(new_events($previous) === array(), 'Metadata must be logged after saving.');
	$product->save();
	$events = new_events($previous);
	$event = $events[0] ?? array();
	check(count($events) === 1 && ($event['operation'] ?? '') === 'product_metadata'
		&& ($event['data']['product_id'] ?? 0) === $product->get_id()
		&& isset($event['data']['changes']['_bagpicker_enabled'], $event['data']['changes']['_bagpicker_classification_source']), 'Changed product metadata must be logged in one event.');
	check(!str_contains(wp_json_encode($events), 'private-test-note'), 'Metadata log must omit source text.');

	$previous = log_ids();
	do_action('woocommerce_admin_process_product_object', $product);
	$product->save();
	check(new_events($previous) === array(), 'Saving unchanged metadata must not create another event.');

	unset($_POST['_bagpicker_classification_source']);
	$previous = log_ids();
	do_action('woocommerce_admin_process_product_object', $product);
	$product->save();
	$event = new_events($previous)[0] ?? array();
	check(($event['data']['changes']['_bagpicker_classification_source'] ?? '') === 'removed', 'Removing metadata must be logged as a removal.');

	$_POST['bagpicker_variations'] = array(array('enabled' => 'no'));
	$previous = log_ids();
	do_action('woocommerce_save_product_variation', $variation->get_id(), 0);
	$event = new_events($previous)[0] ?? array();
	check(($event['data']['variation_id'] ?? 0) === $variation->get_id()
		&& ($event['data']['product_id'] ?? 0) === $product->get_id(), 'Variation changes must link to the model and variation.');

	$previous = log_ids();
	$result = bagpicker_batch_apply(bagpicker_batch_prepare(array('change' => 'enabled:no', 'products' => array((string) $product->get_id()))));
	$events = new_events($previous);
	check(!is_wp_error($result) && count($events) === 1 && ($events[0]['operation'] ?? '') === 'batch', 'An applied batch must keep its own log without duplicate metadata events.');
} finally {
	delete_option($lock);
	delete_transient($rate_key);
	foreach (array('invalid_or_expired_form', 'busy', 'rate_limited') as $reason) {
		delete_transient('bp_qb_rejection_' . $reason . '_' . $network);
	}
	if ($variation->get_id()) {
		$variation->delete(true);
	}
	if ($product->get_id()) {
		$product->delete(true);
	}
	foreach (array_diff(log_ids(), $original_events) as $id) {
		wp_delete_post($id, true);
	}
}

if ($failures) {
	throw new RuntimeException(implode(PHP_EOL, $failures));
}
echo "Activity log checks passed.\n";

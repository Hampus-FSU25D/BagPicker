<?php

if (!defined('ABSPATH')) {
	exit;
}

function bagpicker_install_quick_build_page() {
	if (get_option('bagpicker_quick_build_page')) {
		return;
	}
	$page = get_page_by_path('quick-build');
	$id = $page ? $page->ID : wp_insert_post(array(
		'post_type' => 'page',
		'post_status' => 'publish',
		'post_name' => 'quick-build',
		'post_title' => 'Quick Build',
		'comment_status' => 'closed',
	), true);
	if ($id && !is_wp_error($id)) {
		add_option('bagpicker_quick_build_page', $id);
	}
}
add_action('init', 'bagpicker_install_quick_build_page');

function bagpicker_is_quick_build_page() {
	$id = (int) get_option('bagpicker_quick_build_page');
	return $id > 0 && is_page($id);
}

function bagpicker_quick_build_url() {
	$id = (int) get_option('bagpicker_quick_build_page');
	return $id && get_post_status($id) === 'publish' ? get_permalink($id) : '';
}

add_filter('page_template', static function ($template) {
	return bagpicker_is_quick_build_page() ? __DIR__ . '/page-quick-build.php' : $template;
});

/** Uncached server-side form. Its nonce is tied to this browser and form instance. */
function bagpicker_prepare_quick_build_page() {
	if (!bagpicker_is_quick_build_page()) {
		return;
	}
	nocache_headers();
	$session = $_COOKIE['bagpicker_qb'] ?? '';
	if (!is_string($session) || !wp_is_uuid($session, 4)) {
		$session = wp_generate_uuid4();
		setcookie('bagpicker_qb', $session, array(
			'path' => wp_parse_url(home_url('/'), PHP_URL_PATH) ?: '/',
			'secure' => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		));
	}
	$state = array(
		'values' => array('budget' => '15000', 'handicap' => '', 'handedness' => '', 'preference' => 'balanced', 'bag_type' => ''),
		'beginner' => false,
		'include_bag' => false,
		'result' => null,
		'notice' => '',
		'form_id' => wp_generate_uuid4(),
		'issued' => time(),
	);
	if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['qb_form'])) {
		$state = bagpicker_submit_quick_build($state, $session);
	}
	$state['nonce'] = wp_create_nonce('bagpicker_qb_' . $session . $state['form_id'] . $state['issued']);
	set_query_var('bagpicker_quick_build_state', $state);
}
add_action('template_redirect', 'bagpicker_prepare_quick_build_page');

function bagpicker_quick_build_post_value($name) {
	$value = $_POST[$name] ?? '';
	return is_string($value) && strlen($value) <= 64 ? wp_unslash($value) : '';
}

function bagpicker_submit_quick_build($state, $session) {
	foreach ($state['values'] as $name => $default) {
		$state['values'][$name] = bagpicker_quick_build_post_value($name);
	}
	$state['beginner'] = bagpicker_quick_build_post_value('beginner') === '1';
	$state['include_bag'] = bagpicker_quick_build_post_value('include_bag') === '1';
	$form = bagpicker_quick_build_post_value('qb_form');
	$issued = bagpicker_quick_build_post_value('qb_issued');
	$nonce = bagpicker_quick_build_post_value('qb_nonce');
	$now = time();
	if (!wp_is_uuid($form, 4) || !ctype_digit($issued) || (int) $issued > $now
		|| (int) $issued < $now - 30 * MINUTE_IN_SECONDS
		|| !wp_verify_nonce($nonce, 'bagpicker_qb_' . $session . $form . $issued)) {
		status_header(403);
		$state['notice'] = 'Formuläret har gått ut. Dina uppgifter finns kvar och kan skickas igen.';
		return $state;
	}

	$response_key = 'bp_qb_result_' . md5($session . $form);
	$previous = get_transient($response_key);
	if (is_array($previous)) {
		return array_replace($state, $previous);
	}

	// Use a short-lived network counter without storing the address itself.
	$network = substr(wp_hash($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 0, 32);
	$rate_key = 'bp_qb_rate_' . $network;
	$lock = 'bp_qb_lock_' . $network;
	$locked_at = (int) get_option($lock, 0);
	if ($locked_at && $locked_at < $now - MINUTE_IN_SECONDS) {
		delete_option($lock);
	}
	if (!add_option($lock, $now, '', false)) {
		status_header(429);
		$state['notice'] = 'En begäran bearbetas redan. Vänta ett ögonblick och försök sedan igen.';
		return $state;
	}
	try {
		$previous = get_transient($response_key);
		if (is_array($previous)) {
			return array_replace($state, $previous);
		}
		$rate = get_transient($rate_key);
		if (!$rate || $rate['until'] <= $now) {
			$rate = array('count' => 0, 'until' => $now + MINUTE_IN_SECONDS);
		}
		if ($rate['count'] >= 20) {
			status_header(429);
			$state['notice'] = 'Många förslag har begärts på kort tid. Vänta en minut och försök igen.';
			return $state;
		}
		$rate['count']++;
		set_transient($rate_key, $rate, max(1, $rate['until'] - $now));

		$request = $state['values'];
		// Accept Swedish thousands grouping while keeping the entered value in the form.
		if (preg_match('/^\s*[0-9]{1,3}(?:[ \x{00a0}\x{202f}][0-9]{3})+(?:[,.][0-9]{1,2})?\s*$/uD', $request['budget'])) {
			$request['budget'] = preg_replace('/[\s\x{00a0}\x{202f}]/u', '', $request['budget']);
		}
		// The engine uses null for novice profiles. A blank HCP without that choice is invalid.
		$beginner_invalid = isset($_POST['beginner']) && !$state['beginner'];
		$request['handicap'] = $state['beginner'] ? null : ($beginner_invalid || $request['handicap'] === '' ? ' ' : $request['handicap']);
		$request['include_bag'] = isset($_POST['include_bag']) ? bagpicker_quick_build_post_value('include_bag') : false;
		$request['bag_type'] = $state['include_bag'] ? $request['bag_type'] : '';
		if ($state['include_bag'] && isset($_POST['bag_type']) && !is_string($_POST['bag_type'])) {
			$request['bag_type'] = 'invalid';
		}
		try {
			$state['result'] = bagpicker_quick_build($request);
		} catch (Throwable $failure) {
			$state['notice'] = 'Förslagen kunde inte tas fram just nu. Försök igen om en stund.';
			if (function_exists('bagpicker_log_event')) {
				[$normalized] = bagpicker_quick_build_input($request);
				bagpicker_log_event('quick_build', array(
					'input' => $normalized,
					'result' => array('status' => 'generation_failed', 'rule_version' => BAGPICKER_QUICK_BUILD_RULES),
				));
			}
		}
		set_transient($response_key, array_intersect_key($state, array_flip(array('values', 'beginner', 'include_bag', 'result', 'notice'))), 31 * MINUTE_IN_SECONDS);
		return $state;
	} finally {
		delete_option($lock);
	}
}

function bagpicker_quick_build_price($ore) {
	return number_format($ore / 100, $ore % 100 ? 2 : 0, ',', ' ') . ' kr';
}

<?php

if (!defined('ABSPATH')) {
	exit;
}

function bagpicker_quick_build_cart_owner($session) {
	return wp_hash($session . ':' . WC()->session->get_customer_id());
}

function bagpicker_submit_quick_build_cart($state, $session) {
	$state = bagpicker_quick_build_submitted_state($state);
	$id = bagpicker_quick_build_post_value('qb_result');
	$choice = bagpicker_quick_build_post_value('qb_cart');
	$confirmation = str_starts_with($choice, 'confirm:');
	$strategy = $confirmation ? substr($choice, 8) : $choice;
	$valid_strategy = isset(bagpicker_quick_build_strategies()[$strategy]);
	$selection = wp_is_uuid($id, 4) ? get_transient('bp_qb_selection_' . $id) : false;
	$cart = function_exists('WC') ? WC()->cart : null;
	$owner = $cart && WC()->session ? bagpicker_quick_build_cart_owner($session) : '';
	$form = bagpicker_quick_build_post_value('qb_form');
	$attempt = 'bp_qb_attempt_' . md5($session . $form . $id . $choice);
	$log = array('recommendation_id' => wp_is_uuid($id, 4) ? $id : null, 'strategy' => $valid_strategy ? $strategy : null);
	$valid_form = bagpicker_quick_build_valid_form($session);
	if (!$valid_form || !$valid_strategy || !$selection
		|| !$owner || !hash_equals($selection['owner'], $owner)
		|| ($selection['result']['rule_version'] ?? null) !== BAGPICKER_QUICK_BUILD_RULES) {
		$rejection = $valid_form ? $attempt : 'bp_qb_rejected_' . wp_hash($_SERVER['REMOTE_ADDR'] ?? 'unknown');
		if (!get_transient($rejection)) {
			$status = 'invalid_or_expired';
			bagpicker_log_event('quick_build_cart', $log + array('result' => array('status' => $status)));
			set_transient($rejection, true, MINUTE_IN_SECONDS);
		}
		$state['notice'] = 'Förslaget har gått ut eller hör till en annan session. Skapa ett nytt utrustningsförslag.';
		return $state;
	}

	$result = $selection['result'];
	$state['result'] = $result;
	$state['result_id'] = $id;
	$state['result_form'] = $selection['form'];
	$by_strategy = array_column($result['recommendations'], null, 'strategy');
	$recommendation = $by_strategy[$strategy] ?? null;
	[$profile, $errors] = bagpicker_quick_build_input(bagpicker_quick_build_request($state));
	$stale = $errors || $profile !== $result['profile'];
	$attempt .= '_' . md5(wp_json_encode(array($profile, $errors, bagpicker_quick_build_post_value('qb_quote'))));
	$state['outdated'] = (bool) $stale;
	$log += array('rule_version' => $result['rule_version'], 'original_total_ore' => $recommendation['total_ore'] ?? null);
	if ($recommendation) {
		$log['items'] = array_map(static fn($item) => array_intersect_key($item, array_flip(array('product_id', 'variation_id', 'quantity'))), $recommendation['items']);
	}
	$receipt = 'bp_qb_added_' . md5($owner . $id . $strategy);
	$lock = 'bp_qb_cart_lock_' . $owner;
	$locked_at = (int) get_option($lock, 0);
	if ($locked_at && $locked_at < time() - MINUTE_IN_SECONDS) {
		delete_option($lock);
	}
	if (!add_option($lock, time(), '', false)) {
		$state['cart_feedback'] = array('status' => 'busy');
		bagpicker_log_event('quick_build_cart', $log + array('result' => array('status' => 'busy')));
		return $state;
	}
	try {
		$previous = get_transient($attempt);
		if (is_array($previous)) {
			$state['cart_feedback'] = $previous;
			return $state;
		}
		$added = get_transient($receipt);
		if (!$stale && $added) {
			$state['cart_feedback'] = $added;
			return $state;
		}
		if ($stale || !$recommendation) {
			$outcome = array('status' => $stale ? 'outdated' : 'invalid_or_expired');
		} else {
			try {
				$outcome = bagpicker_quick_build_validate_cart($recommendation, $profile, $cart);
			} catch (Throwable $failure) {
				$outcome = array('status' => 'validation_failed');
			}
			if ($outcome['status'] === 'validated') {
				$quote = wp_hash($owner . $id . $strategy . wp_json_encode(array_column($outcome['lines'], 'price_ore')));
				if (($outcome['changes'] || $confirmation) && (!$confirmation || !hash_equals($quote, bagpicker_quick_build_post_value('qb_quote')))) {
					$outcome['status'] = 'price_confirmation';
					$outcome['quote'] = $quote;
				} else {
					$outcome = array_replace($outcome, bagpicker_quick_build_add_validated($cart, $outcome['lines']));
				}
			}
		}
		$outcome['strategy'] = $strategy;
		$outcome['label'] = $recommendation['label'] ?? '';
		$outcome['original_total_ore'] = $recommendation['total_ore'] ?? null;
		$lines = $outcome['lines'] ?? array();
		unset($outcome['lines']);
		$state['cart_feedback'] = $outcome;
		set_transient($attempt, $outcome, 30 * MINUTE_IN_SECONDS);
		if ($outcome['status'] === 'added') {
			set_transient($receipt, $outcome, 30 * MINUTE_IN_SECONDS);
		}
		$log['result'] = array_diff_key($outcome, array('quote' => true, 'name' => true));
		$log['price_confirmation_requested'] = $confirmation;
		bagpicker_log_event('quick_build_cart', $log);
		if ($outcome['status'] === 'added') {
			do_action('bagpicker_quick_build_added', $id, $strategy, $lines);
		}
		return $state;
	} finally {
		delete_option($lock);
	}
}

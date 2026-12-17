<?php

if (!defined('ABSPATH')) {
	exit;
}

/** Recheck the stored configuration against the current catalog and WooCommerce cart. */
function bagpicker_quick_build_validate_cart($recommendation, $profile, $cart) {
	$roles = array(
		'tee' => array('drivers', 'fairwaywoods', 'hybrider'),
		'long' => array('fairwaywoods', 'hybrider'),
		'extra_long' => array('fairwaywoods', 'hybrider'),
		'irons' => array('jarnset'),
		'wedges' => array('wedgar'),
		'extra_wedge' => array('wedgar'),
		'high_wedge' => array('wedgar'),
		'putter' => array('putters'),
		'bag' => array('golfbagar'),
	);
	$required = array('tee', 'long', 'irons', 'wedges', 'putter');
	if ($profile['include_bag']) {
		$required[] = 'bag';
	}
	$lines = $changes = $selected = $seen_roles = array();
	$quantities = $cart->get_cart_item_quantities();
	$total = $clubs = 0;
	if (get_woocommerce_currency() !== 'SEK') {
		return array('status' => 'catalog_changed');
	}
	foreach ($recommendation['items'] as $item) {
		$id = $item['variation_id'] ?? $item['product_id'];
		$context = array('product_id' => $item['product_id'], 'variation_id' => $item['variation_id'], 'name' => $item['name']);
		$role = $item['role'];
		if (!isset($roles[$role]) || !in_array($item['category'], $roles[$role], true)
			|| ($role === 'bag' && !$profile['include_bag']) || isset($seen_roles[$role]) || isset($selected[$id])
			|| (int) $item['quantity'] < 1) {
			return array('status' => 'invalid_configuration') + $context;
		}
		$seen_roles[$role] = true;
		$selected[$id] = true;
		$parent = wc_get_product($item['product_id']);
		$unit = $id === $item['product_id'] ? $parent : wc_get_product($id);
		if (!$parent || $parent->get_status() !== 'publish' || !$unit
			|| ($item['variation_id'] ? (!$unit->is_type('variation') || $unit->get_parent_id() !== $parent->get_id()) : !$unit->is_type('simple'))) {
			return array('status' => 'catalog_changed') + $context;
		}
		$terms = wp_get_post_terms($parent->get_id(), 'product_cat', array('fields' => 'slugs'));
		if (is_wp_error($terms) || array_values(array_intersect($terms, array_keys(bagpicker_product_categories()))) !== array($item['category'])) {
			return array('status' => 'catalog_changed') + $context;
		}
		$current = bagpicker_quick_build_candidate($parent, $unit, $item['category'], $profile);
		if (is_string($current)) {
			return array('status' => 'unavailable', 'reason' => $current) + $context;
		}
		foreach (array('handedness', 'attributes', 'loft', 'set_clubs', 'iron_type', 'bag_type', 'club_count', 'equipment_role') as $field) {
			if ($current[$field] !== $item[$field]) {
				return array('status' => 'catalog_changed', 'reason' => $field) + $context;
			}
		}
		if (($role === 'wedges' && $current['wedge_role'] !== 'sand')
			|| (in_array($role, array('extra_wedge', 'high_wedge'), true) && $current['wedge_role'] === 'chipper')) {
			return array('status' => 'catalog_changed', 'reason' => 'wedge_role') + $context;
		}
		$qty = (int) $item['quantity'];
		$pool = $current['stock_pool'];
		if ($pool !== null) {
			$quantities[$pool] = ($quantities[$pool] ?? 0) + $qty;
			if ($quantities[$pool] > $current['available_quantity']) {
				return array('status' => 'unavailable', 'reason' => 'cart_stock') + $context;
			}
		}
		if ($current['price_ore'] !== $item['price_ore']) {
			$changes[] = $context + array('from_ore' => $item['price_ore'], 'to_ore' => $current['price_ore']);
		}
		$total += $current['price_ore'] * $qty;
		$clubs += $current['club_count'] * $qty;
		$lines[] = $context + array(
			'quantity' => $qty,
			'price_ore' => $current['price_ore'],
			'attributes' => $unit->is_type('variation') ? $unit->get_variation_attributes() : array(),
		);
	}
	if (array_diff($required, array_keys($seen_roles)) || $clubs < 1 || $clubs > 14 || $clubs !== $recommendation['club_count']) {
		return array('status' => 'invalid_configuration');
	}
	return array(
		'status' => $total > $profile['budget_ore'] ? 'over_budget' : 'validated',
		'total_ore' => $total,
		'remaining_ore' => $profile['budget_ore'] - $total,
		'club_count' => $clubs,
		'changes' => $changes,
		'lines' => $lines,
	);
}

/** Native additions can merge into existing rows. Restore the exact previous rows on failure. */
function bagpicker_quick_build_add_validated($cart, $lines) {
	$before = $cart->get_cart();
	$quantities = array_map(static fn($row) => $row['quantity'], $before);
	$notices = wc_get_notices();
	$session = new WC_Cart_Session($cart);
	$reason = 'cart_addition';
	try {
		foreach ($lines as $line) {
			$variation = $line['variation_id'] ?? 0;
			$reason = 'cart_validation';
			if (!apply_filters('woocommerce_add_to_cart_validation', true, $line['product_id'], $line['quantity'], $variation, $line['attributes'])) {
				throw new RuntimeException('cart_validation');
			}
			$reason = 'cart_addition';
			$key = $cart->add_to_cart($line['product_id'], $line['quantity'], $variation, $line['attributes']);
			$row = $key ? $cart->get_cart_item($key) : array();
			$expected = ($quantities[$key] ?? 0) + $line['quantity'];
			if (!$row || $row['product_id'] !== $line['product_id'] || $row['variation_id'] !== $variation
				|| (float) $row['quantity'] !== (float) $expected) {
				throw new RuntimeException('cart_addition');
			}
			$quantities[$key] = $expected;
		}
		$session->set_session();
		WC()->session->set_customer_session_cookie(true);
		return array('status' => 'added', 'rollback' => false);
	} catch (Throwable $failure) {
		$cart->set_cart_contents($before);
		$session->set_session();
		$session->persistent_cart_update();
		try {
			$cart->calculate_totals();
		} catch (Throwable $totals_failure) {
			WC()->session->set('refresh_totals', true);
		}
		$session->maybe_set_cart_cookies();
		wc_set_notices($notices);
		return array('status' => 'addition_failed', 'reason' => $reason, 'rollback' => true);
	}
}

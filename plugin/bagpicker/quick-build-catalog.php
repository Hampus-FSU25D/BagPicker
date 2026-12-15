<?php

if (!defined('ABSPATH')) {
	exit;
}

/** Resolve a taxonomy value from the actual SKU or an unambiguous fixed attribute. */
function bagpicker_quick_build_attribute($parent, $unit, $taxonomy) {
	$attribute = $parent->get_attributes()[$taxonomy] ?? null;
	if (!$attribute || !$attribute->is_taxonomy()) {
		return null;
	}
	$options = $attribute->get_options();
	if ($unit->is_type('variation') && $attribute->get_variation()) {
		$slug = $unit->get_variation_attributes(false)[$taxonomy] ?? '';
		$term = $slug !== '' ? get_term_by('slug', $slug, $taxonomy) : false;
		return $term && in_array((int) $term->term_id, array_map('intval', $options), true) ? $term->slug : null;
	}
	$term = count($options) === 1 ? get_term(reset($options), $taxonomy) : false;
	return $term && !is_wp_error($term) ? $term->slug : null;
}

function bagpicker_quick_build_wedge_role($unit, $source_url, $loft) {
	$role = $unit->get_meta('_bagpicker_wedge_role');
	if (in_array($role, array('sand', 'other'), true)) {
		return $role;
	}
	// Compatibility with the audited catalog. Use the already stored specification URL
	// and Titleist's explicit sand-wedge rows, independent of model name, SKU or post ID.
	if ($source_url === 'https://www.titleist.com/golf-clubs/wedges/sm9' && in_array($loft, array(54.0, 56.0), true)) {
		return 'sand';
	}
	return null;
}

function bagpicker_quick_build_candidate($parent, $unit, $category, $input) {
	if ($unit->get_status() !== 'publish') {
		return 'unpublished';
	}
	if (bagpicker_recommendation_status($unit, $parent) !== 'yes') {
		return 'disabled';
	}
	if ($category === 'golfbagar' && !$input['include_bag']) {
		return 'bag_not_requested';
	}
	$hand = bagpicker_quick_build_attribute($parent, $unit, 'pa_handedness');
	if ($category !== 'golfbagar') {
		$hand = array('hoger' => 'right', 'vanster' => 'left')[$hand] ?? $hand;
		if (!in_array($hand, array('right', 'left'), true)) {
			return 'unknown_handedness';
		}
		if ($hand !== $input['handedness']) {
			return 'other_handedness';
		}
	}
	if ($unit->get_price() === '' || !is_numeric($unit->get_price())) {
		return 'unknown_price';
	}
	if ($unit->is_on_backorder(1) || $unit->get_stock_status() === 'onbackorder') {
		return 'backorder';
	}
	$available = $unit->managing_stock() ? (float) $unit->get_stock_quantity() - wc_get_held_stock_quantity($unit) : null;
	if (!$unit->is_in_stock() || !$unit->has_enough_stock(1) || ($available !== null && $available < 1)) {
		return 'out_of_stock';
	}
	if (!$unit->is_purchasable() || ($unit->is_type('variation') && (!$unit->variation_is_visible() || !$unit->variation_is_active()))) {
		return 'not_purchasable';
	}
	$price = bagpicker_quick_build_ore(wc_format_decimal(wc_get_price_to_display($unit, array('display_context' => 'cart')), 2));
	if ($price === null) {
		return 'unknown_price';
	}
	$data = bagpicker_get_product_data($unit, $parent);
	$source = is_string($data['source_url']) ? wp_parse_url($data['source_url']) : false;
	if (empty($source['host']) || !in_array($source['scheme'] ?? '', array('https', 'http'), true)) {
		return 'missing_source';
	}
	$loft = $data['loft'];
	$set = array();
	$iron_type = null;
	if ($category === 'jarnset') {
		$composition_varies = ($parent->get_attributes()['pa_club-number'] ?? null)?->get_variation();
		$set = bagpicker_validate_set_clubs($composition_varies ? $unit->get_meta('_bagpicker_set_clubs') : $data['set_clubs']);
		if (is_wp_error($set) || !$set) {
			return 'missing_set_composition';
		}
		$iron_type = is_string($data['iron_type']) && isset(bagpicker_iron_types()[$data['iron_type']]) ? $data['iron_type'] : null;
	}
	$variation = $unit->is_type('variation');
	return array(
		'product_id' => $parent->get_id(),
		'variation_id' => $variation ? $unit->get_id() : null,
		'name' => $parent->get_name(),
		'configuration' => $variation ? wc_get_formatted_variation($unit, true, true) : '',
		'attributes' => $variation ? $unit->get_variation_attributes() : array(),
		'category' => $category,
		'handedness' => $hand,
		'price_ore' => $price,
		'quantity' => 1,
		'stock_pool' => $available !== null ? $unit->get_stock_managed_by_id() : null,
		'available_quantity' => $available,
		'club_count' => $set ? count($set) : (int) ($category !== 'golfbagar'),
		'iron_type' => $iron_type,
		'head_profiles' => array_values(array_intersect(array_keys(bagpicker_head_profiles()), (array) $data['head_profile'])),
		'loft' => $loft,
		'set_clubs' => $set,
		'wedge_role' => $category === 'wedgar' ? bagpicker_quick_build_wedge_role($unit, $data['source_url'], $loft) : null,
		'bag_type' => $category === 'golfbagar' ? bagpicker_quick_build_attribute($parent, $unit, 'pa_bag-type') : null,
		'source_url' => $data['source_url'],
	);
}

function bagpicker_quick_build_catalog($input) {
	$categories = bagpicker_product_categories();
	$catalog = array_fill_keys(array_keys($categories), array());
	$excluded = array();
	$eligible = array();
	$products = wc_get_products(array(
		'status' => 'publish',
		'category' => array_keys($categories),
		'type' => array('simple', 'variable'),
		'limit' => -1,
		'orderby' => 'ID',
		'order' => 'ASC',
	));
	foreach ($products as $parent) {
		$slugs = wp_get_post_terms($parent->get_id(), 'product_cat', array('fields' => 'slugs'));
		$types = is_wp_error($slugs) ? array() : array_intersect($slugs, array_keys($categories));
		if (count($types) !== 1) {
			$excluded['ambiguous_category'][] = $parent->get_id();
			continue;
		}
		$category = reset($types);
		$units = $parent->is_type('variable') ? array_map('wc_get_product', $parent->get_children()) : array($parent);
		foreach (array_filter($units) as $unit) {
			$candidate = bagpicker_quick_build_candidate($parent, $unit, $category, $input);
			if (is_string($candidate)) {
				$excluded[$candidate][] = $unit->get_id();
				continue;
			}
			$eligible[$category][] = $unit->get_id();
			$catalog[$category][] = $candidate;
		}
	}
	foreach ($catalog as &$candidates) {
		usort($candidates, static fn($a, $b) => array($a['price_ore'], $a['product_id'], $a['variation_id'])
			<=> array($b['price_ore'], $b['product_id'], $b['variation_id']));
	}
	unset($candidates);
	return array($catalog, array('eligible' => $eligible, 'excluded' => $excluded));
}

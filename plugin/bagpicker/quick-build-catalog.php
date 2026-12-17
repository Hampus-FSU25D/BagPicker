<?php

if (!defined('ABSPATH')) {
	exit;
}

/** Resolve a taxonomy value from the actual SKU or an unambiguous fixed attribute. */
function bagpicker_quick_build_attribute($parent, $unit, $taxonomy, $terms = null) {
	$attribute = $parent->get_attributes()[$taxonomy] ?? null;
	if (!$attribute || !$attribute->is_taxonomy()) {
		return null;
	}
	$options = $attribute->get_options();
	if ($unit->is_type('variation') && $attribute->get_variation()) {
		$slug = $unit->get_variation_attributes(false)[$taxonomy] ?? '';
		if ($terms !== null) {
			return isset($terms[$slug]) && in_array($terms[$slug], array_map('intval', $options), true) ? $slug : null;
		}
		$term = $slug !== '' ? get_term_by('slug', $slug, $taxonomy) : false;
		return $term && in_array((int) $term->term_id, array_map('intval', $options), true) ? $term->slug : null;
	}
	if ($terms !== null) {
		return count($options) === 1 ? (array_search((int) reset($options), $terms, true) ?: null) : null;
	}
	$term = count($options) === 1 ? get_term(reset($options), $taxonomy) : false;
	return $term && !is_wp_error($term) ? $term->slug : null;
}

function bagpicker_quick_build_wedge_role($unit, $source_url, $loft) {
	$role = $unit->get_meta('_bagpicker_wedge_role');
	if (in_array($role, array('sand', 'other', 'chipper'), true)) {
		return $role;
	}
	// Compatibility with the audited catalog. Use the already stored specification URL
	// and Titleist's explicit sand-wedge rows, independent of model name, SKU or post ID.
	if ($source_url === 'https://www.titleist.com/golf-clubs/wedges/sm9' && in_array($loft, array(54.0, 56.0), true)) {
		return 'sand';
	}
	return null;
}

function bagpicker_quick_build_candidate($parent, $unit, $category, $input, $check_reservations = true, $terms = null) {
	if ($unit->get_status() !== 'publish') {
		return 'unpublished';
	}
	if (bagpicker_recommendation_status($unit, $parent) !== 'yes') {
		return 'disabled';
	}
	if ($category === 'golfbagar' && !$input['include_bag']) {
		return 'bag_not_requested';
	}
	$hand = bagpicker_quick_build_attribute($parent, $unit, 'pa_handedness', $terms['pa_handedness'] ?? null);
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
	$available = $unit->managing_stock() ? (float) $unit->get_stock_quantity() : null;
	if ($available !== null && $check_reservations) {
		$available -= wc_get_held_stock_quantity($unit);
	}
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
	$origin = $unit->get_meta('_bagpicker_configuration_origin') ?: $parent->get_meta('_bagpicker_configuration_origin');
	$source = is_string($data['source_url']) ? wp_parse_url($data['source_url']) : false;
	if ($origin !== 'generated_demo' && (empty($source['host']) || !in_array($source['scheme'] ?? '', array('https', 'http'), true))) {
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
		'configuration' => $variation && $terms === null ? wc_get_formatted_variation($unit, true, true) : '',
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
		'equipment_role' => $parent->get_meta('_bagpicker_equipment_role'),
		'configuration_origin' => $origin ?: 'existing_native',
		'bag_type' => $category === 'golfbagar' ? bagpicker_quick_build_attribute($parent, $unit, 'pa_bag-type', $terms['pa_bag-type'] ?? null) : null,
		'putter_type' => $category === 'putters' ? bagpicker_quick_build_attribute($parent, $unit, 'pa_putter-type', $terms['pa_putter-type'] ?? null) : null,
		'source_url' => $origin === 'generated_demo' ? '' : $data['source_url'],
	);
}

/** Use WooCommerce's per-product check whenever there may be an active hold. */
function bagpicker_quick_build_has_stock_holds() {
	global $wpdb;
	if (has_filter('woocommerce_query_for_reserved_stock') || empty($wpdb->wc_reserved_stock)) {
		return true;
	}
	$found = $wpdb->get_var($wpdb->prepare(
		"SELECT 1 FROM %i WHERE expires > %s LIMIT 1",
		$wpdb->wc_reserved_stock,
		gmdate('Y-m-d H:i:s')
	));
	return $found !== null || $wpdb->last_error !== '';
}

function bagpicker_quick_build_invalidate_catalog() {
	update_option('bagpicker_quick_build_catalog_revision', wp_generate_uuid4(), false);
}

add_action('clean_post_cache', static function ($id, $post) {
	if (in_array($post->post_type, array('product', 'product_variation'), true)) {
		bagpicker_quick_build_invalidate_catalog();
	}
}, 10, 2);

foreach (array('added_post_meta', 'updated_post_meta', 'deleted_post_meta') as $hook) {
	add_action($hook, static function ($meta_ids, $id, $key) {
		if ((str_starts_with($key, '_bagpicker_') || str_starts_with($key, 'attribute_')
			|| in_array($key, array('_price', '_regular_price', '_sale_price', '_sale_price_dates_from', '_sale_price_dates_to',
				'_stock', '_stock_status', '_manage_stock', '_backorders', '_product_attributes'), true))
			&& in_array(get_post_type($id), array('product', 'product_variation'), true)) {
			bagpicker_quick_build_invalidate_catalog();
		}
	}, 10, 3);
}

foreach (array('created_term', 'edited_term', 'delete_term') as $hook) {
	add_action($hook, static function ($term_id, $tt_id, $taxonomy) {
		if ($taxonomy === 'product_cat' || str_starts_with($taxonomy, 'pa_')) {
			bagpicker_quick_build_invalidate_catalog();
		}
	}, 10, 3);
}

add_action('set_object_terms', static function ($id, $terms, $term_ids, $taxonomy) {
	if ($taxonomy === 'product_cat' || $taxonomy === 'product_type' || str_starts_with($taxonomy, 'pa_')) {
		bagpicker_quick_build_invalidate_catalog();
	}
}, 10, 4);

add_action('woocommerce_product_set_stock', 'bagpicker_quick_build_invalidate_catalog');
add_action('woocommerce_variation_set_stock', 'bagpicker_quick_build_invalidate_catalog');

function bagpicker_quick_build_catalog($input) {
	$check_reservations = bagpicker_quick_build_has_stock_holds();
	$can_cache = !$check_reservations && get_option('woocommerce_calc_taxes') !== 'yes';
	foreach (array('woocommerce_get_price', 'woocommerce_get_stock_quantity', 'woocommerce_product_get_price', 'woocommerce_product_variation_get_price',
		'woocommerce_get_price_excluding_tax', 'woocommerce_get_price_including_tax',
		'woocommerce_product_get_stock_quantity', 'woocommerce_product_variation_get_stock_quantity',
		'woocommerce_product_get_stock_status', 'woocommerce_product_variation_get_stock_status',
		'woocommerce_product_is_in_stock', 'woocommerce_product_managing_stock',
		'woocommerce_is_purchasable', 'woocommerce_variation_is_purchasable', 'woocommerce_variation_is_visible', 'woocommerce_variation_is_active') as $filter) {
		foreach (($GLOBALS['wp_filter'][$filter]->callbacks ?? array()) as $callbacks) {
			foreach ($callbacks as $callback) {
				$function = $callback['function'];
				$can_cache = $can_cache && is_array($function) && (
					($function[0] instanceof WC_Deprecated_Filter_Hooks && $function[1] === 'maybe_handle_deprecated_hook')
					|| ($function[0] instanceof \Automattic\WooCommerce\Internal\ScheduledSalePriceReconciler && $function[1] === 'reconcile_price')
				);
			}
		}
	}
	if (!$can_cache) {
		return bagpicker_quick_build_load_catalog($input, $check_reservations);
	}
	$key = 'bp_qb_catalog_' . $input['handedness'] . (int) $input['include_bag'];
	// The parent recommendation switch now applies to all of its variations.
	$revision = 'parent-eligibility:' . get_option('bagpicker_quick_build_catalog_revision') . BAGPICKER_QUICK_BUILD_RULES
		. WC_Cache_Helper::get_transient_version('product') . get_option('woocommerce_manage_stock') . get_locale();
	$cached = get_transient($key);
	if (($cached['revision'] ?? null) === $revision) {
		return $cached['data'];
	}
	$expires = time() + 10 * MINUTE_IN_SECONDS;
	$data = bagpicker_quick_build_load_catalog($input, false, $expires);
	if ($expires > time()) {
		set_transient($key, array('revision' => $revision, 'data' => $data), $expires - time());
	}
	return $data;
}

/** Populate WooCommerce's separate raw metadata cache without a query for each SKU. */
function bagpicker_quick_build_prime_product_meta($ids) {
	global $wpdb;
	if (!$ids) {
		return;
	}
	$placeholders = implode(', ', array_fill(0, count($ids), '%d'));
	$rows = $wpdb->get_results($wpdb->prepare(
		"SELECT post_id, meta_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id IN ($placeholders) ORDER BY meta_id",
		$ids
	));
	if (is_array($rows) && $wpdb->last_error === '') {
		$objects = array_fill_keys($ids, array());
		foreach ($rows as $row) {
			$objects[$row->post_id][] = $row;
		}
		WC_Data::prime_raw_meta_data_cache($objects, 'products');
	}
}

function bagpicker_quick_build_load_catalog($input, $check_reservations, &$expires = null) {
	$categories = bagpicker_product_categories();
	$catalog = array_fill_keys(array_keys($categories), array());
	$excluded = array();
	$eligible = array();
	$origins = array();
	$terms = array();
	foreach (array('pa_handedness', 'pa_bag-type', 'pa_putter-type') as $taxonomy) {
		$entries = get_terms(array('taxonomy' => $taxonomy, 'hide_empty' => false));
		if (!is_wp_error($entries)) {
			$terms[$taxonomy] = array_map('intval', array_column($entries, 'term_id', 'slug'));
		}
	}
	$product_ids = wc_get_products(array(
		'status' => 'publish',
		'category' => array_keys($categories),
		'type' => array('simple', 'variable'),
		'return' => 'ids',
		'limit' => -1,
		'orderby' => 'ID',
		'order' => 'ASC',
	));
	foreach (array_chunk($product_ids, 40) as $batch) {
		_prime_post_caches($batch, true, true);
		$parents = $children_by_parent = array();
		$meta_ids = $batch;
		foreach ($batch as $id) {
			$parent = wc_get_product($id);
			$terms = get_the_terms($id, 'product_cat');
			$types = is_array($terms) ? array_intersect(array_column($terms, 'slug'), array_keys($categories)) : array();
			if (!$parent || count($types) !== 1) {
				$excluded['ambiguous_category'][] = $id;
				continue;
			}
			$category = reset($types);
			$children = $parent->is_type('variable') ? $parent->get_children() : array();
			$parents[$id] = array($parent, $category);
			$children_by_parent[$id] = $children;
			$meta_ids = array_merge($meta_ids, $children);
		}
		bagpicker_quick_build_prime_product_meta($meta_ids);
		_prime_post_caches($meta_ids, true, true);
		foreach ($parents as $id => [$parent, $category]) {
			$units = $parent->is_type('variable') ? $children_by_parent[$id] : array($id);
			$hand_varies = ($parent->get_attributes()['pa_handedness'] ?? null)?->get_variation();
			foreach ($units as $unit_id) {
				if ($hand_varies && $category !== 'golfbagar') {
					$slug = get_post_meta($unit_id, 'attribute_pa_handedness', true);
					$hand = array('hoger' => 'right', 'vanster' => 'left')[$slug] ?? $slug;
					if (in_array($hand, array('right', 'left'), true) && $hand !== $input['handedness']) {
						$excluded['other_handedness'][] = $unit_id;
						continue;
					}
				}
				$unit = $unit_id === $id ? $parent : wc_get_product($unit_id);
				if (!$unit) {
					continue;
				}
				if ($expires !== null && $unit->get_sale_price('edit') !== '') {
					$now = time();
					foreach (array($unit->get_date_on_sale_from('edit')?->getTimestamp(),
						($unit->get_date_on_sale_to('edit')?->getTimestamp() ?? -1) + 1) as $boundary) {
						if ($boundary !== null && $boundary >= $now) {
							$expires = min($expires, $boundary);
						}
					}
				}
				$candidate = bagpicker_quick_build_candidate($parent, $unit, $category, $input, $check_reservations, $terms);
				if (is_string($candidate)) {
					$excluded[$candidate][] = $unit_id;
					continue;
				}
				$eligible[$category][] = $unit_id;
				$catalog[$category][] = $candidate;
				$origin = $candidate['configuration_origin'];
				$origins[$origin] = ($origins[$origin] ?? 0) + 1;
			}
		}
		// Recommendation data is already extracted. Release request-local WordPress objects.
		wp_cache_flush_runtime();
	}
	foreach ($catalog as &$candidates) {
		usort($candidates, static fn($a, $b) => array($a['price_ore'], $a['product_id'], $a['variation_id'])
			<=> array($b['price_ore'], $b['product_id'], $b['variation_id']));
	}
	unset($candidates);
	return array($catalog, array('eligible' => $eligible, 'excluded' => $excluded, 'configuration_origins' => $origins));
}

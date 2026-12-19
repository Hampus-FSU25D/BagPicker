<?php
/** Filters for the WooCommerce shop, category archives and product search. */

defined('ABSPATH') || exit;

function bagpicker_catalog_filter_fields() {
	$fields = array(
		'category' => array('label' => 'Kategori', 'taxonomy' => 'product_cat'),
		'brand' => array('label' => 'Varumärke', 'taxonomy' => 'product_brand'),
		'stock' => array(
			'label' => 'Lagerstatus',
			'choices' => array('instock' => 'I lager', 'outofstock' => 'Slut i lager', 'onbackorder' => 'Restnoterad'),
		),
		'hand' => array('label' => 'Fattning', 'taxonomy' => 'pa_handedness'),
		'flex' => array('label' => 'Skaftflex', 'taxonomy' => 'pa_shaft-flex'),
		'loft' => array('label' => 'Loft', 'taxonomy' => 'pa_loft'),
		'iron' => array('label' => 'Järntyp', 'choices' => function_exists('bagpicker_iron_types') ? bagpicker_iron_types() : array()),
		'putter' => array('label' => 'Puttertyp', 'taxonomy' => 'pa_putter-type'),
		'bag' => array('label' => 'Bagtyp', 'taxonomy' => 'pa_bag-type'),
	);
	$translations = array(
		'bag' => array('carry' => 'Bärbag', 'cart' => 'Vagnbag', 'stand' => 'Stativbag'),
		'putter' => array('blade' => 'Bladputter', 'mallet' => 'Malletputter', 'mid-mallet' => 'Mellanstor malletputter', 'high-moi-mallet' => 'Malletputter med högt MOI'),
		'iron' => array('sgi' => 'Extra spelförbättrande (SGI)', 'gi' => 'Spelförbättrande (GI)', 'players_distance' => 'Spelarjärn med längd', 'players' => 'Spelarjärn'),
	);

	foreach ($fields as $key => &$field) {
		if (isset($field['taxonomy'])) {
			$terms = get_terms(array('taxonomy' => $field['taxonomy'], 'hide_empty' => false));
			$field['choices'] = is_wp_error($terms) ? array() : wp_list_pluck($terms, 'name', 'slug');
		}
		if ($key === 'brand') {
			$tags = get_terms(array('taxonomy' => 'product_tag', 'hide_empty' => false));
			if (!is_wp_error($tags)) {
				$field['choices'] += wp_list_pluck($tags, 'name', 'slug');
			}
		}
		foreach ($field['choices'] as $slug => &$label) {
			$label = $translations[$key][$slug] ?? $label;
			if ($key === 'loft' && is_numeric(str_replace(',', '.', $label))) {
				$label = str_replace('.', ',', $label) . '°';
			}
		}
		unset($label);
		if ($key !== 'stock') {
			natcasesort($field['choices']);
		}
	}
	unset($field);
	return $fields;
}

function bagpicker_catalog_filter_selection($fields, $is_category) {
	$selected = array();
	foreach ($fields as $key => $field) {
		$input = $_GET['bp_' . $key] ?? '';
		$value = is_string($input) ? sanitize_title(wp_unslash($input)) : '';
		if (isset($field['choices'][$value]) && !($key === 'category' && $is_category)) {
			$selected[$key] = $value;
		}
	}
	foreach (array('min', 'max') as $key) {
		$input = $_GET['bp_' . $key] ?? '';
		$value = is_string($input) ? trim(wp_unslash($input)) : '';
		if (preg_match('/^\d{1,9}(?:[.,]\d{1,2})?$/D', $value)) {
			$selected[$key] = str_replace(',', '.', $value);
		}
	}
	return $selected;
}

function bagpicker_catalog_filter_terms($product_id, $taxonomy) {
	$terms = get_the_terms($product_id, $taxonomy);
	return is_array($terms) ? $terms : array();
}

function bagpicker_catalog_filter_unit($product, $unit, $fields) {
	$stock = $unit->get_stock_status();
	$values = array();
	if ($stock !== 'instock' || ($unit->is_in_stock() && $unit->is_purchasable())) {
		$values['stock'] = array($stock);
	}
	$attributes = $product->get_attributes();
	$is_variation = $unit->is_type('variation');
	$variation = $is_variation ? $unit->get_variation_attributes(false) : array();
	foreach ($fields as $key => $field) {
		$taxonomy = $field['taxonomy'] ?? '';
		$attribute = $attributes[$taxonomy] ?? null;
		if (!$attribute || !$attribute->is_taxonomy()) {
			continue;
		}
		$slugs = wp_list_pluck(bagpicker_catalog_filter_terms($product->get_id(), $taxonomy), 'slug');
		if ($is_variation && $attribute->get_variation()) {
			// Only explicit variation values count as documented specifications.
			$value = $variation[$taxonomy] ?? '';
			$slugs = $value !== '' && in_array($value, $slugs, true) ? array($value) : array();
		}
		if ($key === 'hand' && count($slugs) !== 1) {
			// A model offered in both hands does not identify this purchase.
			continue;
		}
		$values[$key] = $slugs;
	}
	if ($fields['iron']['choices']) {
		// This is BagPicker post metadata. Use the already primed WordPress meta cache.
		$iron_type = get_post_meta($unit->get_id(), '_bagpicker_iron_type', true)
			?: get_post_meta($product->get_id(), '_bagpicker_iron_type', true);
		if (is_string($iron_type) && isset($fields['iron']['choices'][$iron_type])) {
			$values['iron'] = array($iron_type);
		}
	}
	return $values;
}

function bagpicker_catalog_filter_unit_matches($values, $price, $selected) {
	if ((isset($selected['min']) && ($price === null || $price < (float) $selected['min']))
		|| (isset($selected['max']) && ($price === null || $price > (float) $selected['max']))) {
		return false;
	}
	foreach (array_diff_key($selected, array('min' => true, 'max' => true)) as $key => $value) {
		if (!in_array($value, $values[$key] ?? array(), true)) {
			return false;
		}
	}
	return true;
}

function bagpicker_catalog_invalidate_facets() {
	update_option('bagpicker_catalog_facets_revision', wp_generate_uuid4(), false);
}
add_action('woocommerce_delete_product_transients', 'bagpicker_catalog_invalidate_facets');
add_action('woocommerce_product_set_stock', 'bagpicker_catalog_invalidate_facets');
add_action('woocommerce_variation_set_stock', 'bagpicker_catalog_invalidate_facets');

foreach (array('added_post_meta', 'updated_post_meta', 'deleted_post_meta') as $hook) {
	add_action($hook, static function ($meta_ids, $id, $key) {
		if ((in_array($key, array('_price', '_stock_status', '_product_attributes', '_bagpicker_iron_type'), true)
			|| str_starts_with($key, 'attribute_'))
			&& in_array(get_post_type($id), array('product', 'product_variation'), true)) {
			bagpicker_catalog_invalidate_facets();
		}
	}, 10, 3);
}

foreach (array('created_term', 'edited_term', 'delete_term', 'deleted_term_relationships') as $hook) {
	add_action($hook, 'bagpicker_catalog_term_changed', 10, 3);
}
add_action('set_object_terms', static function ($id, $terms, $term_ids, $taxonomy) {
	bagpicker_catalog_term_changed($id, $term_ids, $taxonomy);
}, 10, 4);

function bagpicker_catalog_term_changed($id, $term_ids, $taxonomy) {
	if (in_array($taxonomy, array('product_cat', 'product_tag', 'product_brand', 'product_type', 'product_visibility'), true)
		|| str_starts_with($taxonomy, 'pa_')) {
		bagpicker_catalog_invalidate_facets();
	}
}

add_action('transition_post_status', static function ($new, $old, $post) {
	if ($new !== $old && in_array($post->post_type, array('product', 'product_variation'), true)) {
		bagpicker_catalog_invalidate_facets();
	}
}, 10, 3);
add_action('deleted_post', static function ($id, $post) {
	if (in_array($post->post_type, array('product', 'product_variation'), true)) {
		bagpicker_catalog_invalidate_facets();
	}
}, 10, 2);

function bagpicker_catalog_filter_query($query, $wc_query) {
	$is_category = $query->is_tax('product_cat');
	if (!$is_category && !$query->is_post_type_archive('product')) {
		return;
	}
	$fields = bagpicker_catalog_filter_fields();
	$selected = bagpicker_catalog_filter_selection($fields, $is_category);
	$unit_filters = array_diff_key($selected, array('category' => true, 'brand' => true));

	// Use the same search, archive and visibility constraints as the WooCommerce loop.
	// Choices and filter matches must cover the whole archive, including later pages.
	$args = $query->query_vars;
	unset($args['wc_query'], $args['meta_key'], $args['offset']);
	$candidates = new WP_Query(array_merge($args, array(
		'posts_per_page' => -1,
		'nopaging' => true,
		'paged' => 1,
		'fields' => 'ids',
		'orderby' => 'none',
		'no_found_rows' => true,
		'suppress_filters' => true,
	)));
	$parent_ids = $candidates->posts;

	$hide_out_of_stock = get_option('woocommerce_hide_out_of_stock_items') === 'yes';
	$cache_key = '';
	$signature = null;
	$facets = false;
	$category_id = $is_category ? $query->get_queried_object_id() : 0;
	if (!$query->is_search() && !is_user_logged_in() && !isset($selected['category']) && (!$is_category || $category_id)) {
		// Bound storage to one entry per public archive. Sort and pagination share choices.
		$cache_key = 'bp_catalog_facets_' . $category_id;
		$sorted_ids = $parent_ids;
		sort($sorted_ids, SORT_NUMERIC);
		$signature = array(get_option('bagpicker_catalog_facets_revision'), $hide_out_of_stock, md5(implode(',', $sorted_ids)));
		$cached = get_transient($cache_key);
		if (($cached['signature'] ?? null) === $signature) {
			$facets = $cached['facets'];
		}
	}

	$matches = array();
	$has_variable_matches = false;
	if ($facets === false || $selected) {
		list($facets, $matches, $has_variable_matches) = bagpicker_catalog_filter_scan(
			$query, $wc_query, $parent_ids, $fields, $selected, $unit_filters, $hide_out_of_stock, $facets
		);
		if ($cache_key && ($cached['signature'] ?? null) !== $signature) {
			set_transient($cache_key, array('signature' => $signature, 'facets' => $facets), 10 * MINUTE_IN_SECONDS);
		}
	}
	if ($selected) {
		$query->set('post__in', $matches ?: array(0));
	}
	$query->set('bagpicker_catalog_filters', $facets + array(
		'fields' => $fields,
		'selected' => $selected,
		'show_variant_note' => $has_variable_matches,
	));
}
add_action('woocommerce_product_query', 'bagpicker_catalog_filter_query', 20, 2);

function bagpicker_catalog_filter_scan($query, $wc_query, $parent_ids, $fields, $selected, $unit_filters, $hide_out_of_stock, $facets) {
	$collect_facets = $facets === false;
	$available = $facets['available'] ?? array();
	$has_prices = $facets['has_prices'] ?? false;
	$matches = array();
	$has_variable_matches = false;
	$price_filters = array_intersect_key($unit_filters, array('min' => true, 'max' => true));
	$attribute_filters = array_diff_key($unit_filters, $price_filters);

	update_object_term_cache($parent_ids, 'product');
	$products_to_scan = array();
	foreach ($parent_ids as $id) {
		if ($collect_facets || isset($selected['category'])) {
			$category_terms = bagpicker_catalog_filter_terms($id, 'product_cat');
			$categories = wp_list_pluck($category_terms, 'slug');
			foreach ($category_terms as $term) {
				foreach (get_ancestors($term->term_id, 'product_cat', 'taxonomy') as $ancestor_id) {
					$ancestor = get_term($ancestor_id, 'product_cat');
					if ($ancestor instanceof WP_Term) {
						$categories[] = $ancestor->slug;
					}
				}
			}
			$available['category'] = ($available['category'] ?? array()) + array_fill_keys($categories, true);
			if (isset($selected['category']) && !in_array($selected['category'], $categories, true)) {
				continue;
			}
		}

		$brand_matches = true;
		if ($collect_facets || isset($selected['brand'])) {
			$brands = bagpicker_catalog_filter_terms($id, 'product_brand');
			if (!$brands) {
				// Imported products use a single product tag for their brand.
				$tags = bagpicker_catalog_filter_terms($id, 'product_tag');
				$brands = count($tags) === 1 ? $tags : array();
			}
			$brand_slugs = wp_list_pluck($brands, 'slug');
			if ($collect_facets) {
				$available['brand'] = ($available['brand'] ?? array()) + array_fill_keys($brand_slugs, true);
			}
			$brand_matches = !isset($selected['brand']) || in_array($selected['brand'], $brand_slugs, true);
		}
		if ($collect_facets || ($brand_matches && $unit_filters)) {
			$products_to_scan[$id] = $brand_matches;
		} elseif ($brand_matches) {
			$matches[] = $id;
		}
	}

	$variations = array();
	$scan_ids = array_keys($products_to_scan);
	if ($scan_ids) {
		_prime_post_caches($scan_ids, false, true);
		// WooCommerce already provides bulk priming for variable product options.
		if (is_callable(array($wc_query, 'prime_variable_products_transients'))) {
			foreach (array_chunk($scan_ids, 100) as $batch) {
				$wc_query->prime_variable_products_transients(array_map('get_post', $batch), $query);
			}
		}
		$children = new WP_Query(array(
			'post_type' => 'product_variation',
			'post_status' => 'publish',
			'post_parent__in' => $scan_ids,
			'posts_per_page' => -1,
			'orderby' => 'none',
			'fields' => 'id=>parent',
			'no_found_rows' => true,
			'suppress_filters' => true,
		));
		foreach ($children->posts as $child) {
			$variations[$child->post_parent][] = $child->ID;
		}
		foreach (array_chunk(wp_list_pluck($children->posts, 'ID'), 500) as $batch) {
			// Loading a variation also reads its shipping class, even in the catalog.
			_prime_post_caches($batch, true, true);
		}
	}

	foreach ($products_to_scan as $id => $brand_matches) {
		$product = wc_get_product($id);
		if (!$product) {
			continue;
		}
		$is_variable = $product->is_type('variable');
		$units = $is_variable ? ($variations[$id] ?? array()) : array($id);
		$unit_matches = !$unit_filters;
		foreach ($units as $unit_id) {
			if (!$collect_facets && $unit_matches) {
				break;
			}
			$unit = $unit_id === $id ? $product : wc_get_product($unit_id);
			if (!$unit || ($unit->is_type('variation') && !$unit->variation_is_visible())
				|| ($hide_out_of_stock && !$unit->is_in_stock())) {
				continue;
			}
			$values = bagpicker_catalog_filter_unit($product, $unit, $fields);
			$has_price = $unit->get_price() !== '';
			if ($collect_facets) {
				$has_prices = $has_prices || $has_price;
				foreach ($values as $key => $slugs) {
					$available[$key] = ($available[$key] ?? array()) + array_fill_keys($slugs, true);
				}
			}
			// Price, stock and technical attributes must agree on one purchasable unit.
			if ($brand_matches && !$unit_matches && bagpicker_catalog_filter_unit_matches($values, null, $attribute_filters)) {
				$price = $price_filters && $has_price ? (float) wc_get_price_to_display($unit) : null;
				$unit_matches = bagpicker_catalog_filter_unit_matches($values, $price, $price_filters);
			}
		}
		if ($selected && $brand_matches && $unit_matches) {
			$matches[] = $id;
			$has_variable_matches = $has_variable_matches || ($is_variable && $unit_filters);
		}
	}
	return array(array('available' => $available, 'has_prices' => $has_prices), $matches, $has_variable_matches);
}

function bagpicker_catalog_filter_base_url() {
	$url = wc_get_page_permalink('shop');
	if (is_product_category()) {
		$category_url = get_term_link(get_queried_object());
		$url = is_wp_error($category_url) ? $url : $category_url;
	}
	if (is_search()) {
		$url = add_query_arg(array('s' => rawurlencode(get_search_query(false)), 'post_type' => 'product'), home_url('/'));
	}
	$raw_order = $_GET['orderby'] ?? '';
	$order = is_string($raw_order) ? sanitize_key(wp_unslash($raw_order)) : '';
	if (in_array($order, array('menu_order', 'popularity', 'rating', 'date', 'price', 'price-desc', 'relevance'), true)) {
		$url = add_query_arg('orderby', $order, $url);
	}
	return $url;
}

function bagpicker_catalog_filter_layout() {
	$state = get_query_var('bagpicker_catalog_filters');
	$selected = $state['selected'];
	$base_url = bagpicker_catalog_filter_base_url();
	$has_panel = $state['available'] || $state['has_prices'] || $selected;
	?>
	<div class="catalog-layout<?php echo $has_panel ? ' catalog-layout--filters' : ''; ?>">
		<?php if ($has_panel) : ?>
			<?php bagpicker_catalog_filter_panel($state, $base_url); ?>
		<?php endif; ?>
		<div class="catalog-results">
			<?php if ($selected) : ?>
				<ul class="catalog-selections" aria-label="Aktiva filter">
					<?php foreach ($selected as $key => $value) :
						$label = $state['fields'][$key]['label'] ?? ($key === 'min' ? 'Lägsta pris' : 'Högsta pris');
						$choice = $state['fields'][$key]['choices'][$value] ?? wc_format_localized_price($value) . ' ' . get_woocommerce_currency_symbol();
						$params = array();
						foreach (array_diff_key($selected, array($key => true)) as $remaining => $selection) {
							$params['bp_' . $remaining] = $selection;
						}
						?>
						<li><a class="catalog-selection" href="<?php echo esc_url(add_query_arg($params, $base_url)); ?>" aria-label="<?php echo esc_attr('Ta bort ' . $label . ' ' . $choice); ?>">
							<?php echo esc_html($label . ': ' . $choice); ?> <span aria-hidden="true">&times;</span>
						</a></li>
					<?php endforeach; ?>
					<li><a class="text-link catalog-clear" href="<?php echo esc_url($base_url); ?>">Rensa alla</a></li>
				</ul>
				<?php if ($state['show_variant_note']) : ?>
					<p class="catalog-variant-note">För produkter med varianter visar kortet hela modellens pris och lagerstatus. Välj utförande på produktsidan.</p>
				<?php endif; ?>
			<?php endif; ?>
	<?php
}

function bagpicker_catalog_filter_panel($state, $base_url) {
	$selected = $state['selected'];
	$context = array();
	wp_parse_str((string) wp_parse_url($base_url, PHP_URL_QUERY), $context);
	?>
	<details class="catalog-filters" id="catalog-filters" open>
		<summary>Filtrera<?php if ($selected) : ?> <span class="catalog-filters__count"><?php echo esc_html(number_format_i18n(count($selected))); ?></span><?php endif; ?></summary>
		<form class="catalog-filter-form" method="get" action="<?php echo esc_url(strtok($base_url, '?')); ?>">
			<?php foreach ($context as $key => $value) : ?>
				<input type="hidden" name="<?php echo esc_attr($key); ?>" value="<?php echo esc_attr($value); ?>">
			<?php endforeach; ?>
			<?php foreach ($state['fields'] as $key => $field) :
				$options = array_intersect_key($field['choices'], $state['available'][$key] ?? array());
				$current = $selected[$key] ?? '';
				if (!$options || ($key === 'category' && is_product_category())) :
					if ($current !== '') :
						?>
						<input type="hidden" name="bp_<?php echo esc_attr($key); ?>" value="<?php echo esc_attr($current); ?>">
						<?php
					endif;
					continue;
				endif;
				if ($current !== '' && !isset($options[$current])) {
					$options[$current] = $field['choices'][$current];
				}
				?>
				<label class="catalog-filter-field">
					<?php echo esc_html($field['label']); ?>
					<select name="bp_<?php echo esc_attr($key); ?>">
						<option value="">Alla</option>
						<?php foreach ($options as $value => $label) : ?>
							<option value="<?php echo esc_attr($value); ?>" <?php selected($current, $value); ?>><?php echo esc_html($label); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
			<?php endforeach; ?>

			<?php if ($state['has_prices'] || isset($selected['min']) || isset($selected['max'])) : ?>
				<fieldset class="catalog-filter-price">
					<legend>Pris (<?php echo esc_html(get_woocommerce_currency_symbol()); ?>)</legend>
					<label class="catalog-filter-field">Från
						<input type="number" min="0" max="999999999.99" step="0.01" inputmode="decimal" name="bp_min" value="<?php echo esc_attr($selected['min'] ?? ''); ?>">
					</label>
					<label class="catalog-filter-field">Till
						<input type="number" min="0" max="999999999.99" step="0.01" inputmode="decimal" name="bp_max" value="<?php echo esc_attr($selected['max'] ?? ''); ?>">
					</label>
				</fieldset>
			<?php endif; ?>
			<button class="button button--primary" type="submit">Visa produkter</button>
		</form>
	</details>
	<?php
	wp_print_inline_script_tag("
		const catalogFilters = document.getElementById('catalog-filters');
		const compactCatalog = window.matchMedia('(max-width: 58rem)');
		catalogFilters.open = !compactCatalog.matches;
		compactCatalog.addEventListener('change', (event) => {
			catalogFilters.open = !event.matches;
		});
	");
}

function bagpicker_catalog_filter_empty() {
	$selected = get_query_var('bagpicker_catalog_filters')['selected'];
	?>
	<div class="catalog-empty">
		<h2>Inga produkter hittades</h2>
		<?php if (isset($selected['min'], $selected['max']) && (float) $selected['min'] > (float) $selected['max']) : ?>
			<p>Lägsta pris behöver vara lägre än eller lika med högsta pris. Justera prisintervallet eller ta bort ett prisfilter.</p>
		<?php elseif ($selected) : ?>
			<p>Ta bort ett filter eller välj Rensa alla för att se fler produkter.</p>
		<?php elseif (is_search()) : ?>
			<p>Prova ett annat sökord eller sök på ett varumärke eller modellnamn.</p>
			<a class="text-link" href="<?php echo esc_url(wc_get_page_permalink('shop')); ?>">Visa alla produkter</a>
		<?php else : ?>
			<p>Välj en annan kategori eller gå till hela butiken.</p>
		<?php endif; ?>
	</div>
	<?php
}

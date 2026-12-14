<?php
/** Presentation for the native WooCommerce product page. */

defined('ABSPATH') || exit;

function bagpicker_single_product_setup() {
	if (!function_exists('is_product') || !is_product()) {
		return;
	}

	bagpicker_use_catalog_cards();
	remove_action('woocommerce_before_single_product_summary', 'woocommerce_show_product_sale_flash', 10);
	add_action('woocommerce_before_single_product_summary', function () {
		echo '<div class="product-media">';
	}, 5);
	add_action('woocommerce_before_single_product_summary', function () {
		echo '</div>';
	}, 30);

	remove_action('woocommerce_single_product_summary', 'woocommerce_template_single_title', 5);
	add_action('woocommerce_single_product_summary', 'bagpicker_single_product_title', 5);
	remove_action('woocommerce_single_product_summary', 'woocommerce_template_single_excerpt', 20);
	remove_action('woocommerce_single_product_summary', 'woocommerce_template_single_meta', 40);
	add_action('woocommerce_single_product_summary', function () {
		echo '<p class="product-demo-note">Utbildningsbutik med simulerade priser, lagersaldon och köp.</p>';
	}, 40);

	add_action('woocommerce_after_variations_table', function () {
		echo '<p class="product-variation-help">Välj utförande för att se pris och lagerstatus.</p>';
	});
	add_filter('woocommerce_attribute_label', function ($label, $name) {
		return $name === 'pa_club-number' && has_term('jarnset', 'product_cat', get_queried_object_id())
			? 'Setets sammansättning'
			: $label;
	}, 10, 2);
	add_filter('woocommerce_variation_option_name', function ($label, $term, $attribute) {
		return $attribute === 'pa_loft' ? bagpicker_product_loft_label($label) : $label;
	}, 10, 3);
	add_filter('woocommerce_get_stock_html', function ($html, $product) {
		return !$html && $product->is_purchasable() && $product->is_in_stock()
			? '<p class="stock in-stock">I lager</p>'
			: $html;
	}, 10, 2);

	add_filter('woocommerce_product_tabs', function ($tabs) {
		unset($tabs['description'], $tabs['additional_information']);
		return $tabs;
	}, 20);
	add_action('woocommerce_after_single_product_summary', 'bagpicker_single_product_details', 8);
	add_filter('woocommerce_output_related_products_args', function ($args) {
		$args['posts_per_page'] = 4;
		$args['columns'] = 4;
		return $args;
	});
}
add_action('wp', 'bagpicker_single_product_setup');

function bagpicker_single_product_title() {
	global $product;

	list($brand, $name, $year) = bagpicker_product_identity($product);
	$categories = wc_get_product_category_list($product->get_id(), ', ');
	if ($brand) {
		echo '<p class="product-brand">' . esc_html($brand) . '</p>';
	}
	echo '<h1 class="product_title entry-title">' . esc_html($name) . '</h1>';
	if ($categories || $year) {
		echo '<p class="product-identity">';
		if ($categories) {
			echo wp_kses_post($categories);
		}
		if ($year) {
			echo '<span>Modellår ' . esc_html($year) . '</span>';
		}
		echo '</p>';
	}
}

function bagpicker_product_loft_label($value) {
	$decimal = str_replace(',', '.', (string) $value);
	return is_numeric($decimal) ? wc_format_localized_decimal($decimal) . '°' : $value;
}

function bagpicker_single_product_attribute_rows($product) {
	$rows = array();
	$labels = array(
		'pa_bag-type' => array('carry' => 'Bärbag', 'cart' => 'Vagnbag', 'stand' => 'Stativbag'),
		'pa_putter-type' => array('blade' => 'Bladputter', 'mallet' => 'Malletputter', 'mid-mallet' => 'Mellanstor malletputter', 'high-moi-mallet' => 'Malletputter med högt MOI'),
	);
	foreach ($product->get_attributes() as $attribute) {
		if (!$attribute->get_visible() || ($product->is_type('variable') && $attribute->get_variation())) {
			continue;
		}
		$name = $attribute->get_name();
		$values = $attribute->get_options();
		if ($attribute->is_taxonomy()) {
			$values = array();
			foreach (wc_get_product_terms($product->get_id(), $name, array('fields' => 'all')) as $term) {
				$value = $labels[$name][$term->slug] ?? $term->name;
				$values[] = $name === 'pa_loft' ? bagpicker_product_loft_label($value) : $value;
			}
		}
		$value = implode(', ', array_filter(array_map('trim', $values), 'strlen'));
		if ($value !== '') {
			$rows[wc_attribute_label($name, $product)] = esc_html($value);
		}
	}
	return $rows;
}

function bagpicker_single_product_details() {
	global $product;

	$description = $product->get_description() ?: $product->get_short_description();
	$rows = bagpicker_single_product_attribute_rows($product);
	$is_iron_set = has_term('jarnset', 'product_cat', $product->get_id());
	$attributes = $product->get_attributes();
	$repeated = array_keys($rows);
	if ($product->is_type('variable')) {
		$repeated[] = 'Utföranden';
	}
	foreach (array('pa_loft' => array('Loft', 'Loftalternativ'), 'pa_handedness' => array('Fattning'), 'pa_putter-type' => array('Huvudform')) as $attribute => $labels) {
		if (isset($attributes[$attribute])) {
			$repeated = array_merge($repeated, $labels);
		}
	}
	if ($is_iron_set) {
		$repeated[] = 'Loft per klubba';
		$types = array('sgi' => 'Extra spelförbättrande (SGI)', 'gi' => 'Spelförbättrande (GI)', 'players_distance' => 'Spelarjärn med längd', 'players' => 'Spelarjärn');
		$type = $product->get_meta('_bagpicker_iron_type');
		if (isset($types[$type])) {
			$rows['Järntyp'] = $types[$type];
		}
	}

	// Imported descriptions keep extra technical facts in a labeled list.
	// Leave other description markup in place and use WooCommerce for overlapping values.
	$description = preg_replace_callback('~<h3>Produktinformation</h3>\s*<ul>(.*?)</ul>~s', function ($section) use (&$rows, $repeated) {
		$remaining = preg_replace_callback('~<li>\s*<strong>([^<]+):</strong>\s*(.*?)</li>~s', function ($item) use (&$rows, $repeated) {
			$label = trim($item[1]);
			$value = trim($item[2]);
			if ($label === 'Längder') {
				$value = str_replace('tum tum', 'tum', $value);
			}
			if (!in_array($label, $repeated, true) && trim(wp_strip_all_tags($value)) !== '') {
				$rows[$label] = $value;
			}
			return '';
		}, $section[1]);
		return trim($remaining) !== '' ? '<h3>Produktinformation</h3><ul>' . $remaining . '</ul>' : '';
	}, $description);

	// A variable iron set can have a different club list for each configuration.
	$set_specs = $is_iron_set && !$product->is_type('variable') ? bagpicker_iron_loft_table($product) : '';
	$source = $product->get_meta('_bagpicker_source_url');
	if (trim($description) === '' && !$rows && !$set_specs) {
		return;
	}
	?>
	<div class="product-details">
		<?php if (trim($description) !== '') : ?>
			<section class="product-description" aria-labelledby="product-description-title">
				<h2 id="product-description-title">Om produkten</h2>
				<?php echo apply_filters('the_content', $description); // Same content pipeline as the WooCommerce description tab. ?>
			</section>
		<?php endif; ?>
		<?php if ($rows || $set_specs) : ?>
			<section class="product-specification" aria-labelledby="product-specification-title">
				<h2 id="product-specification-title">Specifikationer</h2>
				<?php if ($rows) : ?>
					<dl class="product-specification__list">
						<?php foreach ($rows as $label => $value) : ?>
							<div><dt><?php echo esc_html($label); ?></dt><dd><?php echo wp_kses_post($value); ?></dd></div>
						<?php endforeach; ?>
					</dl>
				<?php endif; ?>
				<?php echo $set_specs; // Generated with escaped cells. ?>
				<?php if (esc_url($source)) : ?>
					<a class="text-link product-specification__source" href="<?php echo esc_url($source); ?>">Specifikationskälla</a>
				<?php endif; ?>
			</section>
		<?php endif; ?>
	</div>
	<?php
}

function bagpicker_iron_loft_table($product) {
	$clubs = $product->get_meta('_bagpicker_set_clubs');
	if (!$clubs || !function_exists('bagpicker_validate_set_clubs')) {
		return '';
	}
	$clubs = bagpicker_validate_set_clubs($clubs);
	if (is_wp_error($clubs) || !$clubs) {
		return '';
	}
	$html = '<table class="product-lofts"><caption>Loft per klubba</caption><thead><tr><th scope="col">Klubba</th><th scope="col">Loft</th></tr></thead><tbody>';
	foreach ($clubs as $club) {
		$loft = bagpicker_product_loft_label($club['loft']);
		$html .= '<tr><th scope="row">' . esc_html($club['club']) . '</th><td>' . esc_html($loft) . '</td></tr>';
	}
	return $html . '</tbody></table>';
}

function bagpicker_variation_specifications($data, $product, $variation) {
	if ((is_product() || did_action('wc_ajax_get_variation')) && has_term('jarnset', 'product_cat', $product->get_id())) {
		$lofts = bagpicker_iron_loft_table($variation);
		if ($lofts) {
			$data['variation_description'] .= '<details class="product-set-lofts"><summary>Loft per klubba i valt set</summary>' . $lofts . '</details>';
		}
	}
	return $data;
}
add_filter('woocommerce_available_variation', 'bagpicker_variation_specifications', 10, 3);

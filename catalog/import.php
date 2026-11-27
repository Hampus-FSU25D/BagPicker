<?php
/**
 * Idempotent WooCommerce importer for the educational BagPicker catalog.
 * Run from a bootstrapped WordPress context, e.g. `wp eval-file catalog/import.php`.
 */

if (!defined('ABSPATH') || !function_exists('wc_get_product')) {
	return new WP_Error('bagpicker_import_not_bootstrapped', 'Load WordPress and WooCommerce before importing the catalog.');
}

function bagpicker_import_demo_catalog($category_filter = '') {
	$catalog_path = __DIR__ . '/products.json';
	$catalog = is_readable($catalog_path) ? json_decode(file_get_contents($catalog_path), true) : null;
	if (!is_array($catalog) || empty($catalog['products']) || (int) ($catalog['schema_version'] ?? 0) !== 1) {
		return new WP_Error('bagpicker_import_catalog_invalid', 'catalog/products.json saknas eller har ett ogiltigt format.');
	}
	if (!class_exists('WooCommerce') || !function_exists('wc_get_attribute_taxonomies')) {
		return new WP_Error('bagpicker_import_woocommerce_missing', 'WooCommerce är inte aktivt.');
	}
	if (!function_exists('bagpicker_validate_set_clubs') || !function_exists('bagpicker_iron_types')) {
		return new WP_Error('bagpicker_import_plugin_missing', 'BagPicker-produktmetadata är inte tillgänglig.');
	}

	$products = array_values(array_filter($catalog['products'], function ($product) use ($category_filter) {
		return $category_filter === '' || ($product['category']['slug'] ?? '') === $category_filter;
	}));
	$validation = bagpicker_import_validate_products($products);
	if (is_wp_error($validation)) {
		return $validation;
	}

	$report = array('models' => 0, 'created' => 0, 'updated' => 0, 'variations' => 0, 'images_assigned' => 0, 'image_warnings' => array(), 'errors' => array());
	foreach ($products as $data) {
		try {
			$image_id = bagpicker_import_image($data['image'], $report);
			$product_id = wc_get_product_id_by_sku($data['sku']);
			$product = $product_id ? wc_get_product($product_id) : false;
			$was_existing = $product instanceof WC_Product;
			$must_be_variable = !empty($data['variations']);
			if ($product && (($must_be_variable && !$product->is_type('variable')) || (!$must_be_variable && !$product->is_type('simple')))) {
				throw new RuntimeException('SKU finns redan på en produkt av en annan typ. Ingen dubblett skapades.');
			}
			if (!$product) {
				$product = $must_be_variable ? new WC_Product_Variable() : new WC_Product_Simple();
			}

			$product->set_name($data['name']);
			$product->set_status('publish');
			$product->set_sku($data['sku']);
			$product->set_description(wp_kses_post($data['description_sv']));
			$product->set_short_description(wp_kses_post($data['short_description_sv']));
			$product->set_catalog_visibility('visible');
			$product->set_virtual(false);
			$product->set_category_ids(array(bagpicker_import_category_id($data['category']['slug'])));
			$product->set_tag_ids(array(bagpicker_import_brand_tag($data['brand'])));
			$product->set_image_id($image_id);
			$product->set_attributes(bagpicker_import_attributes($data['attributes']));
			bagpicker_import_product_metadata($product, $data['bagpicker_metadata']);

			if ($must_be_variable) {
				$product->set_manage_stock(false);
				$product->set_stock_status('instock');
			} else {
				$product->set_regular_price(number_format((int) $data['regular_price'], 2, '.', ''));
				$product->set_manage_stock(true);
				$product->set_stock_quantity((int) $data['stock_quantity']);
				$product->set_stock_status($data['stock_status']);
			}
			$product_id = $product->save();
			if (!$product_id) {
				throw new RuntimeException('WooCommerce kunde inte spara produkten.');
			}
			$report[$was_existing ? 'updated' : 'created']++;
			$report['models']++;
			if ($image_id) {
				$report['images_assigned']++;
			}

			foreach ($data['variations'] as $variation_data) {
				bagpicker_import_variation($product_id, $data, $variation_data);
				$report['variations']++;
			}
			if ($must_be_variable) {
				WC_Product_Variable::sync($product_id);
				wc_delete_product_transients($product_id);
			}
		} catch (Throwable $error) {
			$report['errors'][] = array('sku' => $data['sku'] ?? '', 'message' => $error->getMessage());
		}
	}

	return $report;
}

function bagpicker_import_validate_products($products) {
	$seen_skus = array();
	foreach ($products as $data) {
		foreach (array('sku', 'name', 'regular_price', 'category', 'attributes', 'variations', 'bagpicker_metadata') as $required) {
			if (!array_key_exists($required, $data)) {
				return new WP_Error('bagpicker_import_product_invalid', 'En katalogprodukt saknar fältet ' . $required . '.');
			}
		}
		$sku = (string) $data['sku'];
		if ($sku === '' || isset($seen_skus[$sku]) || !is_numeric($data['regular_price']) || (int) $data['regular_price'] < 1) {
			return new WP_Error('bagpicker_import_sku_invalid', 'SKU:n måste vara unika och priserna positiva.');
		}
		$seen_skus[$sku] = true;
		if (!term_exists($data['category']['slug'], 'product_cat')) {
			return new WP_Error('bagpicker_import_category_missing', 'WooCommerce-kategorin saknas: ' . $data['category']['slug']);
		}
		foreach ($data['bagpicker_metadata'] as $meta_key => $meta_value) {
			if ($meta_key === '_bagpicker_iron_type' && $meta_value && !array_key_exists($meta_value, bagpicker_iron_types())) {
				return new WP_Error('bagpicker_import_iron_type_invalid', 'Ogiltig BagPicker-järnklassificering i ' . $sku . '.');
			}
			if ($meta_key === '_bagpicker_set_clubs' && !empty($meta_value) && is_wp_error(bagpicker_validate_set_clubs($meta_value))) {
				return new WP_Error('bagpicker_import_set_invalid', 'Järnsetet kunde inte godkännas av BagPickers metadata-validering: ' . $sku);
			}
		}
		foreach ($data['variations'] as $variation) {
			$variation_sku = (string) ($variation['sku'] ?? '');
			if ($variation_sku === '' || isset($seen_skus[$variation_sku])) {
				return new WP_Error('bagpicker_import_variation_sku_invalid', 'Variations-SKU saknas eller är duplicerad för ' . $sku . '.');
			}
			$seen_skus[$variation_sku] = true;
		}
	}
	return true;
}

function bagpicker_import_category_id($slug) {
	$term = get_term_by('slug', $slug, 'product_cat');
	if (!$term || is_wp_error($term)) {
		throw new RuntimeException('WooCommerce-kategorin saknas: ' . $slug);
	}
	return (int) $term->term_id;
}

function bagpicker_import_brand_tag($brand) {
	$term = term_exists($brand, 'product_tag');
	if (!$term) {
		$term = wp_insert_term($brand, 'product_tag');
	}
	if (is_wp_error($term)) {
		throw new RuntimeException('Kunde inte skapa varumärkestaggen ' . $brand . ': ' . $term->get_error_message());
	}
	return (int) (is_array($term) ? $term['term_id'] : $term);
}

function bagpicker_import_attributes($definitions) {
	$attributes = array();
	foreach ($definitions as $definition) {
		$taxonomy = wc_attribute_taxonomy_name($definition['slug']);
		if (!taxonomy_exists($taxonomy)) {
			throw new RuntimeException('Globalt WooCommerce-attribut saknas: ' . $taxonomy);
		}
		$term_ids = array();
		foreach ($definition['values'] as $value) {
			$value = (string) $value;
			$term = term_exists($value, $taxonomy);
			if (!$term) {
				$term = wp_insert_term($value, $taxonomy);
			}
			if (is_wp_error($term)) {
				throw new RuntimeException('Kunde inte skapa attributvärdet ' . $value . ': ' . $term->get_error_message());
			}
			$term_ids[] = (int) (is_array($term) ? $term['term_id'] : $term);
		}
		$attribute_id = wc_attribute_taxonomy_id_by_name($definition['slug']);
		$attribute = new WC_Product_Attribute();
		$attribute->set_id((int) $attribute_id);
		$attribute->set_name($taxonomy);
		$attribute->set_options($term_ids);
		$attribute->set_position(count($attributes));
		$attribute->set_visible(true);
		$attribute->set_variation(!empty($definition['variation']));
		$attributes[$taxonomy] = $attribute;
	}
	return $attributes;
}

function bagpicker_import_product_metadata($product, $metadata) {
	$source = bagpicker_valid_source_url($metadata['_bagpicker_source_url'] ?? '');
	if (!$source) {
		throw new RuntimeException('En giltig specifikationskälla krävs för BagPicker-metadata.');
	}
	$product->update_meta_data('_bagpicker_enabled', ($metadata['_bagpicker_enabled'] ?? 'no') === 'yes' ? 'yes' : 'no');
	$product->update_meta_data('_bagpicker_source_url', $source);
	foreach (array('_bagpicker_iron_type', '_bagpicker_head_profile', '_bagpicker_set_clubs', '_bagpicker_classification_source') as $key) {
		$value = $metadata[$key] ?? null;
		if ($value === null || $value === '' || $value === array()) {
			$product->delete_meta_data($key);
		} else {
			$product->update_meta_data($key, $value);
		}
	}
}

function bagpicker_import_variation($parent_id, $parent_data, $data) {
	$existing_id = wc_get_product_id_by_sku($data['sku']);
	$variation = $existing_id ? wc_get_product($existing_id) : false;
	if (!$variation instanceof WC_Product_Variation) {
		$variation = new WC_Product_Variation();
	}
	$variation->set_parent_id($parent_id);
	$variation->set_status('publish');
	$variation->set_sku($data['sku']);
	$variation->set_regular_price(number_format((int) $data['regular_price'], 2, '.', ''));
	$variation->set_manage_stock(true);
	$variation->set_stock_quantity((int) $data['stock_quantity']);
	$variation->set_stock_status((int) $data['stock_quantity'] > 0 ? 'instock' : 'outofstock');
	$attributes = array();
	foreach ($data['attributes'] as $attribute_slug => $value) {
		$taxonomy = wc_attribute_taxonomy_name($attribute_slug);
		$term = get_term_by('name', (string) $value, $taxonomy);
		if (!$term || is_wp_error($term)) {
			throw new RuntimeException('Attributvärdet saknas för variation ' . $data['sku'] . ': ' . $value);
		}
		$attributes[$taxonomy] = $term->slug;
	}
	$variation->set_attributes($attributes);
	if (!empty($data['bagpicker_set_clubs'])) {
		$clubs = bagpicker_validate_set_clubs($data['bagpicker_set_clubs']);
		if (is_wp_error($clubs)) {
			throw new RuntimeException($clubs->get_error_message());
		}
		$variation->update_meta_data('_bagpicker_set_clubs', $clubs);
	}
	$variation->save();
}

function bagpicker_import_image($image, &$report) {
	if (empty($image['source_url']) || empty($image['asset_id'])) {
		return 0;
	}
	$existing = get_posts(array(
		'post_type' => 'attachment',
		'post_status' => 'inherit',
		'posts_per_page' => 1,
		'fields' => 'ids',
		'meta_key' => '_bagpicker_image_source_url',
		'meta_value' => $image['source_url'],
	));
	if ($existing) {
		return (int) $existing[0];
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$temporary_file = download_url($image['source_url'], 30);
	if (is_wp_error($temporary_file)) {
		$report['image_warnings'][] = array('asset' => $image['asset_id'], 'message' => $temporary_file->get_error_message());
		return 0;
	}
	$extension = wp_check_filetype(basename((string) parse_url($image['source_url'], PHP_URL_PATH)))['ext'] ?? 'jpg';
	$file = array('name' => sanitize_file_name('bagpicker-' . $image['asset_id'] . '.' . $extension), 'tmp_name' => $temporary_file);
	$attachment_id = media_handle_sideload($file, 0, 'Kategoribild – illustrativt, inte ett foto av en specifik produkt');
	if (is_wp_error($attachment_id)) {
		@unlink($temporary_file);
		$report['image_warnings'][] = array('asset' => $image['asset_id'], 'message' => $attachment_id->get_error_message());
		return 0;
	}
	wp_update_post(array(
		'ID' => $attachment_id,
		'post_title' => 'BagPicker kategoriplatshållare: ' . sanitize_text_field($image['asset_id']),
		'post_excerpt' => 'Kategoribild, inte ett produktfoto. Källa: ' . esc_url_raw($image['source_page']) . '. Licens: ' . sanitize_text_field($image['license']) . '.',
	));
	update_post_meta($attachment_id, '_wp_attachment_image_alt', 'Illustrativ kategoribild – visar inte den specifika produktmodellen.');
	update_post_meta($attachment_id, '_bagpicker_image_source_url', esc_url_raw($image['source_url']));
	update_post_meta($attachment_id, '_bagpicker_image_source_page', esc_url_raw($image['source_page']));
	update_post_meta($attachment_id, '_bagpicker_image_author', sanitize_text_field(wp_strip_all_tags($image['author'])));
	update_post_meta($attachment_id, '_bagpicker_image_license', sanitize_text_field($image['license']));
	update_post_meta($attachment_id, '_bagpicker_image_license_url', esc_url_raw($image['license_url']));
	return (int) $attachment_id;
}

function bagpicker_import_draft_confirmed_test_product(&$report) {
	$test = get_page_by_path('testprodukt-golfklubba', OBJECT, 'product');
	if (!$test) {
		return;
	}
	$product = wc_get_product($test->ID);
	if ($product && $product->get_name() === 'Testprodukt – Golfklubba' && $product->is_virtual() && strpos($product->get_description(), 'fiktiv') !== false && $product->get_sku() === '') {
		$product->set_status('draft');
		$product->save();
		$report['original_test_product_drafted'] = true;
	}
}

if (defined('WP_CLI') && WP_CLI) {
	$result = bagpicker_import_demo_catalog();
	if (is_wp_error($result)) {
		\WP_CLI::error($result->get_error_message());
	}
	\WP_CLI::line(wp_json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

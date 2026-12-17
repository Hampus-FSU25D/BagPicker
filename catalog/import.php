<?php
/**
 * Idempotent WooCommerce importer for the educational BagPicker catalog.
 * Run from a bootstrapped WordPress context, e.g. `wp eval-file catalog/import.php`.
 */

if (!defined('ABSPATH') || !function_exists('wc_get_product')) {
	return new WP_Error('bagpicker_import_not_bootstrapped', 'Load WordPress and WooCommerce before importing the catalog.');
}

function bagpicker_import_demo_catalog($category_filter = '', $existing_configurations_only = false) {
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

	$report = array('models' => 0, 'created' => 0, 'updated' => 0, 'variations' => 0, 'origins' => array(), 'images_assigned' => 0, 'image_warnings' => array(), 'errors' => array());
	foreach ($products as $data) {
		try {
			$product_id = wc_get_product_id_by_sku($data['sku']);
			$product = $product_id ? wc_get_product($product_id) : false;
			$was_existing = $product instanceof WC_Product;
			$was_simple = $was_existing && $product->is_type('simple');
			$must_be_variable = !empty($data['variations']);
			$verified = !empty($data['configuration_source']);
			$origin = $data['configuration_origin'] ?? ($verified ? 'source_documented' : 'existing_native');
			$configured = $verified || $origin === 'generated_demo';
			if ($existing_configurations_only && (!$was_existing || $data['category']['slug'] === 'golfbagar')) {
				continue;
			}
			if ($configured) {
				bagpicker_import_check_existing_variations($product, $data);
			}
			if ($was_simple && $configured && $must_be_variable) {
				// Changing the WooCommerce type keeps the parent post, SKU, media and URL.
				$product = new WC_Product_Variable($product_id);
			}
			if ($product && (($must_be_variable && !$product->is_type('variable')) || (!$must_be_variable && !$product->is_type('simple')))) {
				throw new RuntimeException('SKU finns redan på en produkt av en annan typ. Ingen dubblett skapades.');
			}
			if ($was_existing) {
				if ($configured && $must_be_variable) {
					if (!empty($data['verified_display_name'])) {
						$product->set_name($data['verified_display_name']);
					}
					if (!empty($data['verified_store_copy'])) {
						$product->set_description(wp_kses_post($data['description_sv']));
						$product->set_short_description(wp_kses_post($data['short_description_sv']));
					}
					bagpicker_import_product_metadata($product, $data['bagpicker_metadata'], $origin, true, !empty($data['enable_on_migration']));
					$product->set_attributes(bagpicker_import_attributes($data['attributes']) + $product->get_attributes());
					if ($was_simple) {
						$product->set_manage_stock(false);
					}
					$product->save();
					foreach ($data['variations'] as $variation_data) {
						bagpicker_import_variation($product_id, $variation_data, $data['configuration_source'] ?? '', true);
						$report['variations']++;
					}
					bagpicker_import_retire_variations($product_id, $data['retired_variations'] ?? array());
					WC_Product_Variable::sync($product_id);
					wc_delete_product_transients($product_id);
				}
				bagpicker_import_model_origin($product, $data, $origin);
				$report['updated']++;
				$report['models']++;
				$report['origins'][$origin] = ($report['origins'][$origin] ?? 0) + 1;
				continue;
			}
			$image_id = bagpicker_catalog_image_id($data['sku'], $data['name'], $report);
			if (!$product) {
				$product = $must_be_variable ? new WC_Product_Variable() : new WC_Product_Simple();
			}

			$product->set_name($data['verified_display_name'] ?? $data['name']);
			$product->set_status('publish');
			$product->set_sku($data['sku']);
			$product->set_description(wp_kses_post($data['description_sv']));
			$product->set_short_description(wp_kses_post($data['short_description_sv']));
			$product->set_catalog_visibility('visible');
			$product->set_virtual(false);
			$product->set_category_ids(array(bagpicker_import_category_id($data['category']['slug'])));
			$product->set_tag_ids(array(bagpicker_import_brand_tag($data['brand'])));
			$product->set_image_id($image_id);
			$image_entry = bagpicker_catalog_image_entry($data['sku'], $data['name']);
			if ($image_entry) {
				$product->update_meta_data('_bagpicker_image_status', sanitize_key($image_entry['status'] ?? 'missing'));
				$product->update_meta_data('_bagpicker_product_image_alt', sanitize_text_field($image_entry['alt'] ?? $data['name'] . ' – Produktbild saknas'));
				$product->update_meta_data('_bagpicker_image_asset_id', sanitize_key($image_entry['asset_id'] ?? ''));
				$product->update_meta_data('_bagpicker_image_match_level', sanitize_key($image_entry['match_level'] ?? 'placeholder'));
			}
			$product->set_attributes(bagpicker_import_attributes($data['attributes']));
			bagpicker_import_product_metadata($product, $data['bagpicker_metadata'], $origin);
			$product->update_meta_data('_bagpicker_configuration_origin', $origin);
			if (!empty($data['equipment_role'])) {
				$product->update_meta_data('_bagpicker_equipment_role', $data['equipment_role']);
			}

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
			$report['origins'][$origin] = ($report['origins'][$origin] ?? 0) + 1;
			if ($image_id) {
				$report['images_assigned']++;
			}

			bagpicker_import_retire_variations($product_id, $data['retired_variations'] ?? array());
			foreach ($data['variations'] as $variation_data) {
				bagpicker_import_variation($product_id, $variation_data, $data['configuration_source'] ?? '');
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

function bagpicker_catalog_image_manifest() {
	static $loaded = false;
	static $cached_manifest = null;
	if ($loaded) {
		return $cached_manifest;
	}
	$loaded = true;
	$path = __DIR__ . '/images.json';
	$manifest = is_readable($path) ? json_decode(file_get_contents($path), true) : null;
	if (!is_array($manifest) || (int) ($manifest['schema_version'] ?? 0) !== 1 || empty($manifest['assets']) || empty($manifest['products'])) {
		$cached_manifest = new WP_Error('bagpicker_image_manifest_invalid', 'catalog/images.json saknas eller har ett ogiltigt format.');
		return $cached_manifest;
	}
	$cached_manifest = $manifest;
	return $cached_manifest;
}

function bagpicker_catalog_image_entry($sku, $product_name = '') {
	$manifest = bagpicker_catalog_image_manifest();
	if (is_wp_error($manifest)) {
		return null;
	}
	return $manifest['products'][$sku] ?? array(
		'asset_id' => $manifest['fallback_asset_id'] ?? 'missing-product',
		'status' => 'placeholder',
		'alt' => ($product_name ? $product_name . ' – ' : '') . 'Produktbild saknas',
	);
}

function bagpicker_catalog_image_id($sku, $product_name, &$report) {
	$manifest = bagpicker_catalog_image_manifest();
	if (is_wp_error($manifest)) {
		throw new RuntimeException($manifest->get_error_message());
	}
	$entry = bagpicker_catalog_image_entry($sku, $product_name);
	if (!$entry || empty($entry['asset_id']) || empty($manifest['assets'][$entry['asset_id']])) {
		throw new RuntimeException('SKU saknar en giltig bild i katalogens bildmanifest: ' . $sku);
	}
	$asset_id = sanitize_key($entry['asset_id']);
	$attachment_id = bagpicker_catalog_local_image_attachment($asset_id, $manifest['assets'][$entry['asset_id']]);
	if ($attachment_id && !empty($entry['status']) && $entry['status'] === 'placeholder') {
		$report['image_placeholders'] = ($report['image_placeholders'] ?? 0) + 1;
	}
	return $attachment_id;
}

function bagpicker_catalog_local_image_attachment($asset_id, $asset) {
	$existing = get_posts(array(
		'post_type' => 'attachment',
		'post_status' => 'inherit',
		'posts_per_page' => 1,
		'fields' => 'ids',
		'meta_key' => '_bagpicker_image_asset_id',
		'meta_value' => $asset_id,
	));
	if ($existing) {
		return (int) $existing[0];
	}
	$temporary_file = '';
	$source_url = esc_url_raw($asset['source_url'] ?? '');
	if ($source_url) {
		$existing_source = get_posts(array(
			'post_type' => 'attachment', 'post_status' => 'inherit', 'posts_per_page' => 1, 'fields' => 'ids',
			'meta_key' => '_bagpicker_image_source_url', 'meta_value' => $source_url,
		));
		if ($existing_source) {
			$attachment_id = (int) $existing_source[0];
			$file_path = get_attached_file($attachment_id);
			if ($file_path && is_readable($file_path)) {
				update_post_meta($attachment_id, '_bagpicker_image_sha256', hash_file('sha256', $file_path));
			}
			$source_page = esc_url_raw($asset['source_page'] ?? '');
			wp_update_post(array(
				'ID' => $attachment_id,
				'post_title' => sanitize_text_field($asset['title'] ?? $asset_id),
				'post_excerpt' => sanitize_text_field($asset['required_attribution'] ?? '') . ($source_page ? ' Källa: ' . $source_page . '.' : ''),
			));
			update_post_meta($attachment_id, '_wp_attachment_image_alt', sanitize_text_field($asset['alt'] ?? 'Illustrativ produktbild.'));
			update_post_meta($attachment_id, '_bagpicker_image_asset_id', $asset_id);
			update_post_meta($attachment_id, '_bagpicker_image_source_page', $source_page);
			update_post_meta($attachment_id, '_bagpicker_image_author', sanitize_text_field($asset['author'] ?? ''));
			update_post_meta($attachment_id, '_bagpicker_image_license', sanitize_text_field($asset['license'] ?? ''));
			update_post_meta($attachment_id, '_bagpicker_image_license_url', esc_url_raw($asset['license_url'] ?? ''));
			return $attachment_id;
		}
	}
	if ($source_url && empty($asset['path'])) {
		$source = wp_parse_url($source_url);
		if (($source['scheme'] ?? '') !== 'https' || empty($source['host'])) {
			throw new RuntimeException('Bildkällan måste använda HTTPS: ' . $asset_id);
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$temporary_file = download_url($source_url, 30);
		if (is_wp_error($temporary_file)) {
			throw new RuntimeException('Kunde inte hämta bildkällan: ' . $temporary_file->get_error_message());
		}
		$file_path = $temporary_file;
	} else {
		$catalog_root = realpath(__DIR__);
		$file_path = realpath(__DIR__ . '/' . ltrim((string) ($asset['path'] ?? ''), '/\\'));
		if (!$catalog_root || !$file_path || strpos($file_path, $catalog_root . DIRECTORY_SEPARATOR) !== 0 || !is_readable($file_path)) {
			throw new RuntimeException('Bildfilen saknas eller ligger utanför katalogmappen: ' . $asset_id);
		}
	}
	$image_info = @getimagesize($file_path);
	$filetype = wp_check_filetype($file_path);
	$file_extension = pathinfo($file_path, PATHINFO_EXTENSION);
	if (empty($image_info['mime']) || strpos($image_info['mime'], 'image/') !== 0) {
		if ($temporary_file) {
			@unlink($temporary_file);
		}
		throw new RuntimeException('Katalogbilden är inte en giltig bildfil: ' . $asset_id);
	}
	if (empty($filetype['type']) || strpos($filetype['type'], 'image/') !== 0) {
		$mime_extensions = array('image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp');
		$file_extension = $mime_extensions[$image_info['mime']] ?? '';
		if (!$file_extension) {
			if ($temporary_file) {
				@unlink($temporary_file);
			}
			throw new RuntimeException('Bildformatet stöds inte: ' . $asset_id);
		}
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	if (!$temporary_file) {
		$temporary_file = wp_tempnam(basename($file_path));
		if (!$temporary_file || !copy($file_path, $temporary_file)) {
			throw new RuntimeException('Kunde inte förbereda katalogbilden för Media Library.');
		}
	}
	$hash = hash_file('sha256', $file_path);
	$duplicates = get_posts(array(
		'post_type' => 'attachment', 'post_status' => 'inherit', 'posts_per_page' => 1, 'fields' => 'ids',
		'meta_key' => '_bagpicker_image_sha256', 'meta_value' => $hash,
	));
	if ($duplicates) {
		$duplicate_id = (int) $duplicates[0];
		$same_license = get_post_meta($duplicate_id, '_bagpicker_image_license_url', true) === esc_url_raw($asset['license_url'] ?? '');
		$same_author = get_post_meta($duplicate_id, '_bagpicker_image_author', true) === sanitize_text_field($asset['author'] ?? '');
		if ($same_license && $same_author) {
			@unlink($temporary_file);
			update_post_meta($duplicate_id, '_bagpicker_image_asset_id', $asset_id);
			return $duplicate_id;
		}
	}
	$file_name = sanitize_file_name($asset['filename'] ?? ('bagpicker-' . $asset_id . '.' . $file_extension));
	$attachment_id = media_handle_sideload(array(
		'name' => $file_name,
		'tmp_name' => $temporary_file,
	), 0, sanitize_text_field($asset['alt'] ?? $asset_id));
	if (is_wp_error($attachment_id)) {
		@unlink($temporary_file);
		throw new RuntimeException($attachment_id->get_error_message());
	}
	$author = sanitize_text_field($asset['author'] ?? '');
	$source_page = esc_url_raw($asset['source_page'] ?? '');
	$license = sanitize_text_field($asset['license'] ?? '');
	$license_url = esc_url_raw($asset['license_url'] ?? '');
	wp_update_post(array(
		'ID' => $attachment_id,
		'post_title' => sanitize_text_field($asset['title'] ?? $asset_id),
		'post_excerpt' => sanitize_text_field($asset['required_attribution'] ?? '') . ($source_page ? ' Källa: ' . $source_page . '.' : ''),
	));
	update_post_meta($attachment_id, '_wp_attachment_image_alt', sanitize_text_field($asset['alt'] ?? 'Illustrativ produktbild.'));
	update_post_meta($attachment_id, '_bagpicker_image_asset_id', $asset_id);
	update_post_meta($attachment_id, '_bagpicker_image_source_url', $source_url);
	update_post_meta($attachment_id, '_bagpicker_image_source_page', $source_page);
	update_post_meta($attachment_id, '_bagpicker_image_author', $author);
	update_post_meta($attachment_id, '_bagpicker_image_license', $license);
	update_post_meta($attachment_id, '_bagpicker_image_license_url', $license_url);
	update_post_meta($attachment_id, '_bagpicker_image_sha256', $hash);
	return (int) $attachment_id;
}

function bagpicker_update_catalog_images() {
	$manifest = bagpicker_catalog_image_manifest();
	if (is_wp_error($manifest)) {
		return $manifest;
	}
	$report = array('updated' => 0, 'unchanged' => 0, 'image_attributions_removed' => 0, 'missing_skus' => array(), 'errors' => array());
	foreach ($manifest['products'] as $sku => $entry) {
		$product_id = wc_get_product_id_by_sku($sku);
		$product = $product_id ? wc_get_product($product_id) : false;
		if (!$product instanceof WC_Product || $product instanceof WC_Product_Variation) {
			$report['missing_skus'][] = $sku;
			continue;
		}
		try {
			$image_id = bagpicker_catalog_local_image_attachment($entry['asset_id'], $manifest['assets'][$entry['asset_id']]);
			$changed = (int) $product->get_image_id() !== $image_id;
			$product->set_image_id($image_id);
			$product->update_meta_data('_bagpicker_image_status', sanitize_key($entry['status'] ?? 'missing'));
			$product->update_meta_data('_bagpicker_product_image_alt', sanitize_text_field($entry['alt'] ?? $product->get_name() . ' – Produktbild saknas'));
			$product->update_meta_data('_bagpicker_image_asset_id', sanitize_key($entry['asset_id'] ?? ''));
			$product->update_meta_data('_bagpicker_image_match_level', sanitize_key($entry['match_level'] ?? 'placeholder'));
			$description = $product->get_description();
			$description_parts = explode('</p>', $description);
			$clean_description_parts = array();
			$removed_attributions = 0;
			foreach ($description_parts as $description_part) {
				$is_old_image_credit = stripos($description_part, 'Illustrativ') !== false
					&& stripos($description_part, 'kategoriebild') !== false;
				foreach (array('File:Golf-driver_1.jpg', 'File:Golf_clubs.jpg', 'File:Golf_bag_and_clubs.jpg') as $old_image_source) {
					if (stripos($description_part, $old_image_source) !== false) {
						$is_old_image_credit = true;
						break;
					}
				}
				if ($is_old_image_credit) {
					$removed_attributions++;
				} else {
					$clean_description_parts[] = $description_part;
				}
			}
			$description = implode('</p>', $clean_description_parts);
			if ($removed_attributions) {
				$product->set_description($description);
				$report['image_attributions_removed']++;
			}
			$product->save();
			$report[$changed ? 'updated' : 'unchanged']++;
		} catch (Throwable $error) {
			$report['errors'][] = array('sku' => $sku, 'message' => $error->getMessage());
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
		$axes = array_column(array_filter($data['attributes'], static fn($attribute) => !empty($attribute['variation'])), 'values', 'slug');
		$verified = !empty($data['configuration_source']);
		$fixture = ($data['configuration_origin'] ?? '') === 'generated_demo';
		$club = $data['category']['slug'] !== 'golfbagar';
		if (($verified && !bagpicker_valid_source_url($data['configuration_source']))
			|| (($verified || $fixture) && $club && (!isset($axes['handedness']) || !$data['variations']))) {
			return new WP_Error('bagpicker_import_configuration_invalid', 'Verifierad fattning och en konfigurationskälla krävs för ' . $sku . '.');
		}
		$seen_combinations = array();
		foreach ($data['variations'] as $variation) {
			$variation_sku = (string) ($variation['sku'] ?? '');
			if ($variation_sku === '' || isset($seen_skus[$variation_sku])) {
				return new WP_Error('bagpicker_import_variation_sku_invalid', 'Variations-SKU saknas eller är duplicerad för ' . $sku . '.');
			}
			$seen_skus[$variation_sku] = true;
			$attributes = $variation['attributes'];
			foreach ($axes as $slug => $values) {
				if (!in_array($attributes[$slug] ?? null, $values, true)) {
					return new WP_Error('bagpicker_import_attribute_invalid', 'Variationen saknar ett tillåtet värde för ' . $slug . ': ' . $variation_sku);
				}
			}
			ksort($attributes);
			$combination = wp_json_encode($attributes);
			if (array_diff_key($attributes, $axes) || isset($seen_combinations[$combination])) {
				return new WP_Error('bagpicker_import_combination_invalid', 'Variationen har oväntade attribut eller duplicerar en kombination: ' . $variation_sku);
			}
			$seen_combinations[$combination] = true;
			if (!empty($variation['bagpicker_set_clubs']) && is_wp_error(bagpicker_validate_set_clubs($variation['bagpicker_set_clubs']))) {
				return new WP_Error('bagpicker_import_set_invalid', 'Ogiltigt setinnehåll i ' . $variation_sku . '.');
			}
		}
		foreach ($data['retired_variations'] ?? array() as $retired_sku => $reason) {
			if (!$verified || $retired_sku === '' || isset($seen_skus[$retired_sku]) || !is_string($reason) || trim($reason) === '') {
				return new WP_Error('bagpicker_import_retirement_invalid', 'Ogiltig indragning av en variation för ' . $sku . '.');
			}
			$seen_skus[$retired_sku] = true;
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

function bagpicker_import_product_metadata($product, $metadata, $origin, $preserve = false, $enable_on_migration = false) {
	$previous_origin = $product->get_meta('_bagpicker_configuration_origin');
	$initial_configuration = $enable_on_migration && !$previous_origin;
	$source = bagpicker_valid_source_url($metadata['_bagpicker_source_url'] ?? '');
	if (!$source && $origin !== 'generated_demo') {
		throw new RuntimeException('En giltig specifikationskälla krävs för BagPicker-metadata.');
	}
	if (!$preserve || $initial_configuration) {
		$product->update_meta_data('_bagpicker_enabled', ($metadata['_bagpicker_enabled'] ?? 'no') === 'yes' ? 'yes' : 'no');
	}
	if ($source && (!$preserve || !$product->get_meta('_bagpicker_source_url') || $initial_configuration || $origin !== $previous_origin)) {
		$product->update_meta_data('_bagpicker_source_url', $source);
	}
	foreach (array('_bagpicker_iron_type', '_bagpicker_head_profile', '_bagpicker_set_clubs', '_bagpicker_classification_source') as $key) {
		if ($preserve && $product->get_meta($key) && !$initial_configuration) {
			continue;
		}
		$value = $metadata[$key] ?? null;
		if ($value === null || $value === '' || $value === array()) {
			$product->delete_meta_data($key);
		} else {
			$product->update_meta_data($key, $value);
		}
	}
}

function bagpicker_import_model_origin($product, $data, $origin) {
	$product->update_meta_data('_bagpicker_configuration_origin', $origin);
	if (!empty($data['equipment_role'])) {
		$product->update_meta_data('_bagpicker_equipment_role', $data['equipment_role']);
	}
	$product->save_meta_data();
}

function bagpicker_import_check_existing_variations($product, $data) {
	$skus = array_merge(array_column($data['variations'], 'sku'), array_keys($data['retired_variations'] ?? array()));
	if ($product instanceof WC_Product_Variable) {
		foreach ($product->get_children() as $id) {
			$child = wc_get_product($id);
			if ($child && !in_array($child->get_sku(), $skus, true)) {
				throw new RuntimeException('Produkten har en variant utanför importen. Granska den före ändring av variantattribut.');
			}
		}
	}
	foreach ($skus as $sku) {
		$id = wc_get_product_id_by_sku($sku);
		$child = $id ? wc_get_product($id) : false;
		if ($child && (!$child->is_type('variation') || !$product || $child->get_parent_id() !== $product->get_id())) {
			throw new RuntimeException('Variantens SKU används av en annan produkt: ' . $sku);
		}
	}
}

/** Keep the old variation ID for orders, while withdrawing a contradicted configuration. */
function bagpicker_import_retire_variations($parent_id, $retired) {
	foreach ($retired as $sku => $reason) {
		$id = wc_get_product_id_by_sku($sku);
		$variation = $id ? wc_get_product($id) : false;
		if ($variation && $variation->is_type('variation') && $variation->get_parent_id() === $parent_id) {
			$variation->set_status('private');
			$variation->update_meta_data('_bagpicker_enabled', 'no');
			$variation->update_meta_data('_bagpicker_configuration_note', sanitize_text_field($reason));
			$variation->save();
		}
	}
}

function bagpicker_import_variation($parent_id, $data, $configuration_source = '', $preserve_inventory = false) {
	$existing_id = wc_get_product_id_by_sku($data['sku']);
	$variation = $existing_id ? wc_get_product($existing_id) : false;
	if ($variation && (!$variation->is_type('variation') || $variation->get_parent_id() !== $parent_id)) {
		throw new RuntimeException('Variantens SKU används av en annan produkt: ' . $data['sku']);
	}
	if (!$variation) {
		$variation = new WC_Product_Variation();
	}
	$variation->set_parent_id($parent_id);
	$variation->set_sku($data['sku']);
	if (!$existing_id || !$preserve_inventory) {
		$variation->set_status('publish');
		$variation->set_regular_price(number_format((int) $data['regular_price'], 2, '.', ''));
		$variation->set_manage_stock(true);
		$variation->set_stock_quantity((int) $data['stock_quantity']);
		$variation->set_stock_status((int) $data['stock_quantity'] > 0 ? 'instock' : 'outofstock');
	}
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
	if ($configuration_source) {
		$variation->update_meta_data('_bagpicker_source_url', $configuration_source);
	}
	if (!empty($data['configuration_origin'])) {
		$variation->update_meta_data('_bagpicker_configuration_origin', $data['configuration_origin']);
	}
	if (!empty($data['club_number'])) {
		$variation->update_meta_data('_bagpicker_club_number', sanitize_text_field($data['club_number']));
	}
	if (in_array($data['wedge_role'] ?? '', array('sand', 'other', 'chipper'), true)) {
		$variation->update_meta_data('_bagpicker_wedge_role', $data['wedge_role']);
	}
	if (!empty($data['bagpicker_set_clubs'])) {
		$clubs = bagpicker_validate_set_clubs($data['bagpicker_set_clubs']);
		if (is_wp_error($clubs)) {
			throw new RuntimeException($clubs->get_error_message());
		}
		$variation->update_meta_data('_bagpicker_set_clubs', $clubs);
	}
	if (!$existing_id || $variation->get_changes()) {
		$variation->save();
	} else {
		$variation->save_meta_data();
	}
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

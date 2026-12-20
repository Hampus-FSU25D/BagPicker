<?php

if (!defined('ABSPATH')) {
	exit;
}

const BAGPICKER_BATCH_CAPABILITY = 'manage_options';
const BAGPICKER_BATCH_PAGE_SIZE = 25;

add_action('admin_menu', static function () {
	add_management_page('BagPicker batchändringar', 'BagPicker-batch', BAGPICKER_BATCH_CAPABILITY, 'bagpicker-batch', 'bagpicker_render_batch');
});

function bagpicker_batch_require_access() {
	if (!current_user_can(BAGPICKER_BATCH_CAPABILITY) || !current_user_can('edit_products')) {
		wp_die('Du saknar behörighet att ändra BagPickers produkter.', '', array('response' => 403));
	}
}

function bagpicker_batch_options() {
	return array(
		'enabled' => array('label' => 'Rekommendationsstatus', 'key' => '_bagpicker_enabled', 'values' => array('yes' => 'Aktiverad', 'no' => 'Avstängd')),
		'iron_type' => array('label' => 'Järnklassificering', 'key' => '_bagpicker_iron_type', 'values' => bagpicker_iron_types()),
	);
}

function bagpicker_batch_input($data, $key) {
	return isset($data[$key]) && is_string($data[$key]) ? wp_unslash($data[$key]) : '';
}

function bagpicker_batch_url($args = array()) {
	return add_query_arg(array('page' => 'bagpicker-batch') + $args, admin_url('tools.php'));
}

function bagpicker_batch_value_label($field, $value) {
	return bagpicker_batch_options()[$field]['values'][$value] ?? ($field === 'enabled' ? 'Avstängd som standard' : 'Ej klassificerat');
}

/** Review the selected model, even when it is hidden or has no eligible variations. */
function bagpicker_batch_row($id, $field, $value) {
	$row = array('id' => $id, 'name' => '', 'previous' => '', 'requested' => $value, 'reason' => 'invalid_product');
	$product = wc_get_product($id);
	if (!$product || !$product->is_type(array('simple', 'variable')) || in_array($product->get_status(), array('trash', 'auto-draft'), true)) {
		return array($row, null);
	}
	if (!current_user_can('edit_post', $id)) {
		$row['reason'] = 'forbidden_product';
		return array($row, null);
	}
	$key = bagpicker_batch_options()[$field]['key'];
	$row['name'] = $product->get_name();
	$row['previous'] = (string) $product->get_meta($key, true, 'edit');
	$row['reason'] = $row['previous'] === $value ? 'unchanged' : '';
	if ($field === 'iron_type') {
		$terms = wp_get_post_terms($id, 'product_cat', array('fields' => 'slugs'));
		if (is_wp_error($terms) || array_values(array_intersect($terms, array_keys(bagpicker_product_categories()))) !== array('jarnset')) {
			$row['reason'] = 'not_an_iron_set';
			return array($row, null);
		}
		$row['previous_source'] = (string) $product->get_meta('_bagpicker_classification_source', true, 'edit');
		$row['variation_overrides'] = array();
		if ($product->is_type('variable')) {
			foreach ($product->get_children() as $variant_id) {
				$variant = wc_get_product($variant_id);
				$class = $variant ? (string) $variant->get_meta($key, true, 'edit') : '';
				if ($class !== '') {
					$row['variation_overrides'][$variant_id] = $class;
				}
			}
		}
	}
	return array($row, $product);
}

function bagpicker_batch_reason($reason) {
	return array(
		'needs_preview' => 'Förhandsgranskningen har löpt ut eller redan använts. Gör ett nytt urval.',
		'no_selection' => 'Markera minst en produkt i listan.',
		'invalid_selection' => 'Urvalet innehåller ogiltiga produkt-ID:n.',
		'invalid_change' => 'Välj en giltig egenskap och ett giltigt värde.',
		'missing_source' => 'Ange en källa eller kort motivering för järnklassificeringen.',
		'preview_failed' => 'Förhandsgranskningen kunde inte sparas.',
		'invalid_product' => 'Produkt saknas eller kan inte ändras här.',
		'forbidden_product' => 'Behörighet att ändra produkten saknas.',
		'not_an_iron_set' => 'Produkten tillhör inte entydigt kategorin Järnset.',
		'unchanged' => 'Värdet är redan valt.',
		'changed_since_preview' => 'Uppgifterna har ändrats sedan förhandsgranskningen.',
		'write_failed' => 'WooCommerce kunde inte bekräfta att ändringen sparades.',
		'log_failed' => 'Loggen kunde inte sparas. Kontrollera loggen och produkterna.',
	)[$reason] ?? 'Kan ändras';
}

function bagpicker_batch_prepare($data) {
	[$field, $value] = array_pad(explode(':', bagpicker_batch_input($data, 'change'), 2), 2, '');
	if (!isset(bagpicker_batch_options()[$field]['values'][$value])) {
		return 'invalid_change';
	}
	$ids = $data['products'] ?? array();
	if (!$ids) {
		return 'no_selection';
	}
	if (!is_array($ids) || count($ids) > BAGPICKER_BATCH_PAGE_SIZE) {
		return 'invalid_selection';
	}
	foreach ($ids as $id) {
		if (!is_string($id) || !preg_match('/^[1-9][0-9]*$/D', $id) || (string) (int) $id !== $id) {
			return 'invalid_selection';
		}
	}
	$source = $field === 'iron_type' ? sanitize_text_field(bagpicker_batch_input($data, 'source')) : '';
	if ($field === 'iron_type' && ($source === '' || strlen($source) > 500)) {
		return 'missing_source';
	}
	$rows = array();
	foreach (array_unique($ids) as $id) {
		[$rows[]] = bagpicker_batch_row((int) $id, $field, $value);
	}
	return array('batch_id' => wp_generate_uuid4(), 'administrator_id' => get_current_user_id(),
		'field' => $field, 'requested_value' => $value, 'source' => $source, 'products' => $rows);
}

function bagpicker_batch_redirect($args) {
	wp_safe_redirect(bagpicker_batch_url($args), 303);
	exit;
}

function bagpicker_batch_log_rejection($stage, $reason) {
	bagpicker_log_event('batch', array(
		'stage' => $stage,
		'administrator_id' => get_current_user_id(),
		'result' => array('status' => 'rejected', 'reason' => $reason),
	));
}

add_action('admin_post_bagpicker_batch_preview', static function () {
	bagpicker_batch_require_access();
	check_admin_referer('bagpicker_batch_preview');
	$batch = bagpicker_batch_prepare($_POST);
	if (is_string($batch)) {
		bagpicker_batch_log_rejection('preview', $batch);
		bagpicker_batch_redirect(array('notice' => $batch));
	}
	if (!set_transient('bp_batch_' . $batch['batch_id'], $batch, 20 * MINUTE_IN_SECONDS)) {
		bagpicker_batch_log_rejection('preview', 'preview_failed');
		bagpicker_batch_redirect(array('notice' => 'preview_failed'));
	}
	bagpicker_batch_redirect(array('preview' => $batch['batch_id']));
});

add_action('admin_post_bagpicker_batch_apply', static function () {
	bagpicker_batch_require_access();
	$id = bagpicker_batch_input($_POST, 'batch_id');
	check_admin_referer('bagpicker_batch_apply_' . $id);
	$key = 'bp_batch_' . $id;
	$batch = wp_is_uuid($id, 4) ? get_transient($key) : false;
	if (!$batch || $batch['administrator_id'] !== get_current_user_id() || !delete_transient($key)) {
		bagpicker_batch_log_rejection('apply', 'needs_preview');
		bagpicker_batch_redirect(array('notice' => 'needs_preview'));
	}
	$result = bagpicker_batch_apply($batch);
	bagpicker_batch_redirect(is_wp_error($result) ? array('notice' => 'log_failed') : array('result' => $result));
});

function bagpicker_batch_apply($batch) {
	bagpicker_batch_require_access();
	$field = $batch['field'];
	$value = $batch['requested_value'];
	$option = bagpicker_batch_options()[$field] ?? null;
	if (!isset($option['values'][$value]) || ($field === 'iron_type' && !$batch['source'])) {
		bagpicker_batch_log_rejection('apply', 'invalid_change');
		return new WP_Error('invalid_change', bagpicker_batch_reason('invalid_change'));
	}
	$batch['result'] = array('status' => 'running');
	$log_id = bagpicker_log_event('batch', $batch);
	if (is_wp_error($log_id)) {
		return $log_id;
	}
	$applied = $skipped = $failed = 0;
	foreach ($batch['products'] as &$preview) {
		[$current, $product] = bagpicker_batch_row($preview['id'], $field, $value);
		$reason = $current['reason'] ?: ($current !== $preview ? 'changed_since_preview' : '');
		$preview['previous_at_execution'] = $current['previous'];
		if ($reason !== '') {
			$preview['outcome'] = 'skipped';
			$preview['execution_reason'] = $reason;
			$skipped++;
			continue;
		}
		try {
			$product->update_meta_data($option['key'], $value);
			if ($field === 'iron_type') {
				$product->update_meta_data('_bagpicker_classification_source', $batch['source']);
			}
			$product->save_meta_data();
			$saved = wc_get_product($preview['id']);
			if (!$saved || $saved->get_meta($option['key'], true, 'edit') !== $value
				|| ($field === 'iron_type' && $saved->get_meta('_bagpicker_classification_source', true, 'edit') !== $batch['source'])) {
				throw new RuntimeException('write_failed');
			}
			$preview['outcome'] = 'applied';
			$preview['applied'] = $value;
			if ($field === 'iron_type') {
				$preview['applied_source'] = $batch['source'];
			}
			$applied++;
		} catch (Throwable $failure) {
			$preview['outcome'] = 'failed';
			$preview['execution_reason'] = 'write_failed';
			$failed++;
		}
	}
	unset($preview);
	if ($applied || $failed) {
		bagpicker_quick_build_invalidate_catalog();
	}
	$batch['result'] = array('status' => $applied ? ($skipped || $failed ? 'partial' : 'success') : ($failed ? 'failed' : 'skipped'),
		'selected' => count($batch['products']), 'applied' => $applied, 'skipped' => $skipped, 'failed' => $failed);
	return bagpicker_log_update($log_id, $batch) ? $log_id : new WP_Error('log_failed', bagpicker_batch_reason('log_failed'));
}

function bagpicker_render_batch_products() {
	$search = sanitize_text_field(bagpicker_batch_input($_GET, 'search'));
	$categories = bagpicker_product_categories();
	$category = bagpicker_batch_input($_GET, 'category');
	$enabled = bagpicker_batch_input($_GET, 'enabled');
	$page = max(1, absint(bagpicker_batch_input($_GET, 'product_page')));
	$args = array('post_type' => 'product', 'post_status' => array('publish', 'private', 'draft', 'pending', 'future'),
		'posts_per_page' => BAGPICKER_BATCH_PAGE_SIZE, 'paged' => $page, 'orderby' => array('title' => 'ASC', 'ID' => 'ASC'),
		's' => $search, 'search_columns' => array('post_title'));
	if (isset($categories[$category])) {
		$args['tax_query'] = array(array('taxonomy' => 'product_cat', 'field' => 'slug', 'terms' => $category));
	}
	if ($enabled === 'yes') {
		$args['meta_query'] = array(array('key' => '_bagpicker_enabled', 'value' => 'yes'));
	} elseif ($enabled === 'no') {
		$args['meta_query'] = array('relation' => 'OR', array('key' => '_bagpicker_enabled', 'compare' => 'NOT EXISTS'),
			array('key' => '_bagpicker_enabled', 'value' => 'yes', 'compare' => '!='));
	}
	$list = new WP_Query($args);
	?>
	<p>Markera de produkter som ska ändras på den här sidan. Du får granska ändringen innan den sparas.</p>
	<form method="get" action="<?php echo esc_url(admin_url('tools.php')); ?>">
		<input type="hidden" name="page" value="bagpicker-batch">
		<label for="bp-search">Sök produkt</label>
		<input id="bp-search" type="search" name="search" value="<?php echo esc_attr($search); ?>">
		<label class="screen-reader-text" for="bp-category">Produktkategori</label>
		<select id="bp-category" name="category">
			<option value="">Alla kategorier</option>
			<?php foreach ($categories as $slug => $label) : ?>
				<option value="<?php echo esc_attr($slug); ?>" <?php selected($category, $slug); ?>><?php echo esc_html($label); ?></option>
			<?php endforeach; ?>
		</select>
		<label class="screen-reader-text" for="bp-enabled">Rekommendationsstatus</label>
		<select id="bp-enabled" name="enabled">
			<option value="">Alla rekommendationsstatusar</option>
			<option value="yes" <?php selected($enabled, 'yes'); ?>>Aktiverade</option>
			<option value="no" <?php selected($enabled, 'no'); ?>>Avstängda</option>
		</select>
		<?php submit_button('Filtrera', 'secondary', '', false); ?>
	</form>
	<p><?php echo esc_html(sprintf('%d produkter matchar filtret.', $list->found_posts)); ?></p>
	<?php if (!$list->posts) { return; } ?>
	<form id="bp-batch-selection" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
		<input type="hidden" name="action" value="bagpicker_batch_preview">
		<?php wp_nonce_field('bagpicker_batch_preview'); ?>
		<p>
			<label for="bp-change">Ändring</label>
			<select id="bp-change" name="change" required>
				<option value="">Välj egenskap och värde</option>
				<?php foreach (bagpicker_batch_options() as $field => $option) : ?>
					<optgroup label="<?php echo esc_attr($option['label']); ?>">
						<?php foreach ($option['values'] as $value => $label) : ?>
							<option value="<?php echo esc_attr($field . ':' . $value); ?>"><?php echo esc_html($label); ?></option>
						<?php endforeach; ?>
					</optgroup>
				<?php endforeach; ?>
			</select>
			<?php submit_button('Förhandsgranska', 'primary', 'submit', false); ?>
			<span id="bp-selection-count" role="status">0 valda</span>
		</p>
		<p id="bp-source-field"><label for="bp-source">Källa eller motivering för järnklassificering</label>
			<input id="bp-source" name="source" type="text" class="regular-text" maxlength="250"></p>
		<table class="widefat striped">
			<thead><tr>
				<td class="column-cb"><label class="screen-reader-text" for="bp-select-visible">Markera alla visade produkter</label><input id="bp-select-visible" type="checkbox"></td>
				<th scope="col">Produkt</th><th scope="col">SKU</th><th scope="col">Kategori</th><th scope="col">Rekommendation</th><th scope="col">Järnklass</th>
			</tr></thead>
			<tbody>
			<?php foreach ($list->posts as $post) :
				$product = wc_get_product($post->ID);
				if (!$product || !$product->is_type(array('simple', 'variable')) || !current_user_can('edit_post', $post->ID)) {
					continue;
				}
				$terms = get_the_terms($post->ID, 'product_cat');
				?>
				<tr>
					<td class="check-column"><input type="checkbox" name="products[]" value="<?php echo esc_attr($post->ID); ?>" aria-label="<?php echo esc_attr('Markera ' . $product->get_name()); ?>"></td>
					<th scope="row"><a href="<?php echo esc_url(get_edit_post_link($post->ID)); ?>"><?php echo esc_html($product->get_name()); ?></a></th>
					<td><?php echo esc_html($product->get_sku()); ?></td>
					<td><?php echo esc_html(is_array($terms) ? implode(', ', array_column($terms, 'name')) : '–'); ?></td>
					<td><?php echo esc_html(bagpicker_batch_value_label('enabled', (string) $product->get_meta('_bagpicker_enabled'))); ?></td>
					<td><?php echo esc_html(has_term('jarnset', 'product_cat', $post->ID) ? bagpicker_batch_value_label('iron_type', (string) $product->get_meta('_bagpicker_iron_type')) : '–'); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</form>
	<?php if ($list->max_num_pages > 1) {
		$url = bagpicker_batch_url(array('search' => $search, 'category' => $category, 'enabled' => $enabled));
		echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post(paginate_links(array(
			'base' => $url . '&product_page=%#%', 'format' => '', 'current' => $page, 'total' => $list->max_num_pages,
			'prev_text' => 'Föregående', 'next_text' => 'Nästa',
		))) . '</div></div>';
	} ?>
	<script>
	(() => {
		const form = document.getElementById('bp-batch-selection');
		const selectAll = document.getElementById('bp-select-visible');
		const count = document.getElementById('bp-selection-count');
		const source = document.getElementById('bp-source');
		const change = document.getElementById('bp-change');
		const products = Array.from(form.querySelectorAll('[name="products[]"]'));
		const update = () => {
			const selected = products.filter(product => product.checked).length;
			count.textContent = `${selected} valda`;
			selectAll.checked = selected > 0 && selected === products.length;
			selectAll.indeterminate = selected > 0 && selected < products.length;
			source.required = change.value.startsWith('iron_type:');
			document.getElementById('bp-source-field').hidden = !source.required;
		};
		form.addEventListener('change', event => {
			if (event.target === selectAll) products.forEach(product => { product.checked = selectAll.checked; });
			update();
		});
		update();
	})();
	</script>
	<?php
}

function bagpicker_render_batch() {
	bagpicker_batch_require_access();
	$notice = bagpicker_batch_input($_GET, 'notice');
	$preview = bagpicker_batch_input($_GET, 'preview');
	$result_id = absint(bagpicker_batch_input($_GET, 'result'));
	?>
	<div class="wrap">
		<h1>BagPicker batchändringar</h1>
		<?php if ($notice !== '') : ?>
			<div class="notice notice-error"><p><?php echo esc_html(bagpicker_batch_reason($notice)); ?></p></div>
		<?php endif; ?>
		<?php if ($preview !== '') {
			$batch = wp_is_uuid($preview, 4) ? get_transient('bp_batch_' . $preview) : false;
			if ($batch && $batch['administrator_id'] === get_current_user_id()) {
				bagpicker_render_batch_preview($batch);
			} else {
				echo '<p>' . esc_html(bagpicker_batch_reason('needs_preview')) . '</p>';
			}
		} elseif ($result_id) {
			$event = bagpicker_log_read($result_id);
			if (($event['operation'] ?? null) === 'batch' && $event['data']['administrator_id'] === get_current_user_id()) {
				bagpicker_render_batch_record($event['data']);
				printf('<p><a href="%s">Visa loggpost</a> · <a href="%s">Gör ett nytt urval</a></p>',
					esc_url(add_query_arg(array('page' => 'bagpicker-log', 'event' => $result_id), admin_url('tools.php'))), esc_url(bagpicker_batch_url()));
			}
		} else {
			bagpicker_render_batch_products();
		} ?>
	</div>
	<?php
}

function bagpicker_render_batch_preview($batch) {
	$affected = count(array_filter($batch['products'], static fn($product) => $product['reason'] === ''));
	?>
	<h2>Förhandsgranska ändring</h2>
	<p><?php echo esc_html(sprintf('%d valda produkter, %d kan ändras.', count($batch['products']), $affected)); ?></p>
	<?php bagpicker_render_batch_record($batch); ?>
	<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
		<input type="hidden" name="action" value="bagpicker_batch_apply">
		<input type="hidden" name="batch_id" value="<?php echo esc_attr($batch['batch_id']); ?>">
		<?php wp_nonce_field('bagpicker_batch_apply_' . $batch['batch_id']); ?>
		<p><?php if ($affected) { submit_button('Bekräfta och ändra', 'primary', 'submit', false); } ?>
			<a class="button" href="<?php echo esc_url(bagpicker_batch_url()); ?>">Tillbaka till urvalet</a></p>
	</form>
	<?php
}

function bagpicker_render_batch_record($batch) {
	$field = $batch['field'];
	$summary = $batch['result'] ?? null;
	?>
	<?php if (isset($summary['applied'])) : ?>
		<h2>Resultat</h2>
		<p><?php echo esc_html(sprintf('%d ändrade, %d överhoppade, %d misslyckade.', $summary['applied'], $summary['skipped'], $summary['failed'])); ?></p>
	<?php endif; ?>
	<p><strong><?php echo esc_html(bagpicker_batch_options()[$field]['label']); ?></strong> → <?php echo esc_html(bagpicker_batch_value_label($field, $batch['requested_value'])); ?></p>
	<?php if ($batch['source']) : ?><p><strong>Källa eller motivering</strong> <?php echo esc_html($batch['source']); ?></p><?php endif; ?>
	<table class="widefat striped">
		<thead><tr><th scope="col">Produkt</th><th scope="col">Tidigare värde</th><th scope="col">Begärt värde</th><th scope="col">Ändring</th></tr></thead>
		<tbody>
		<?php foreach ($batch['products'] as $row) : ?>
			<tr>
				<th scope="row"><?php echo esc_html(trim($row['name'] . ' #' . $row['id'])); ?></th>
				<td><?php echo esc_html(bagpicker_batch_value_label($field, $row['previous_at_execution'] ?? $row['previous'])); ?>
					<?php if (!empty($row['previous_source'])) : ?><br><small><?php echo esc_html($row['previous_source']); ?></small><?php endif; ?>
					<?php if (!empty($row['variation_overrides'])) : ?>
						<br><small><?php echo esc_html(sprintf('%d varianter har egen klassificering.', count($row['variation_overrides']))); ?></small>
					<?php endif; ?>
				</td>
				<td><?php echo esc_html(bagpicker_batch_value_label($field, $row['requested'])); ?></td>
				<td><?php echo esc_html(isset($row['applied']) ? 'Sparat: ' . bagpicker_batch_value_label($field, $row['applied'])
					: bagpicker_batch_reason($row['execution_reason'] ?? $row['reason'])); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php
}

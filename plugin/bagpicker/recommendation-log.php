<?php

if (!defined('ABSPATH')) {
	exit;
}

add_action('init', static function () {
	register_post_type('bagpicker_event', array('public' => false, 'show_ui' => false, 'rewrite' => false, 'query_var' => false));
});

/** Callers supply operation data only. Keep customer identifiers out of the payload. */
function bagpicker_log_event($operation, array $data) {
	$event = array(
		'operation_id' => wp_generate_uuid4(),
		'operation' => sanitize_key($operation),
		'timestamp_utc' => gmdate('c'),
		'data' => $data,
	);
	$json = wp_json_encode($event, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	if ($json === false || !post_type_exists('bagpicker_event')) {
		return new WP_Error('bagpicker_log_unavailable', 'Händelseloggen är inte tillgänglig.');
	}
	return wp_insert_post(array(
		'post_type' => 'bagpicker_event',
		'post_status' => 'private',
		'post_author' => 0,
		'post_title' => $event['operation'],
		'meta_input' => array('_bagpicker_event' => wp_slash($json), '_bagpicker_event_status' => $data['result']['status'] ?? ''),
	), true);
}

function bagpicker_product_metadata_labels() {
	return array(
		'_bagpicker_enabled' => 'Rekommendationsstatus',
		'_bagpicker_iron_type' => 'Järnklassificering',
		'_bagpicker_head_profile' => 'Egenskaper',
		'_bagpicker_wedge_role' => 'Wedge-roll',
		'_bagpicker_source_url' => 'Specifikationskälla',
		'_bagpicker_classification_source' => 'Klassificeringskälla',
		'_bagpicker_set_clubs' => 'Klubbinnehåll',
	);
}

/** Audit only the persisted changes from this editor save. */
function bagpicker_log_product_metadata_after_save($product) {
	$before = array();
	foreach (bagpicker_product_metadata_labels() as $key => $label) {
		$before[$key] = $product->get_id() ? get_post_meta($product->get_id(), $key) : array();
	}
	$actor = get_current_user_id();
	$record = static function ($saved) use ($product, $before, $actor, &$record) {
		if ($saved !== $product) {
			return;
		}
		remove_action('woocommerce_after_product_object_save', $record);
		$changes = array();
		foreach ($before as $key => $previous) {
			$current = get_post_meta($saved->get_id(), $key);
			if ($current !== $previous) {
				$changes[$key] = !$previous ? 'added' : (!$current ? 'removed' : 'changed');
			}
		}
		if (!$changes) {
			return;
		}
		$is_variation = $saved->is_type('variation');
		bagpicker_log_event('product_metadata', array(
			'product_id' => $is_variation ? $saved->get_parent_id() : $saved->get_id(),
			'variation_id' => $is_variation ? $saved->get_id() : null,
			'editor_id' => $actor,
			'changes' => $changes,
			'result' => array('status' => 'success'),
		));
	};
	add_action('woocommerce_after_product_object_save', $record);
}

function bagpicker_log_read($id) {
	if (get_post_type($id) !== 'bagpicker_event' || get_post_status($id) !== 'private') {
		return null;
	}
	$event = json_decode(get_post_meta($id, '_bagpicker_event', true), true);
	return is_array($event) ? $event : null;
}

function bagpicker_log_update($id, array $data) {
	$event = bagpicker_log_read($id);
	if (!$event) {
		return false;
	}
	$event['data'] = $data;
	$json = wp_json_encode($event, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	if ($json === false || !update_post_meta($id, '_bagpicker_event', wp_slash($json))) {
		return false;
	}
	update_post_meta($id, '_bagpicker_event_status', $data['result']['status'] ?? '');
	return true;
}

add_action('admin_menu', static function () {
	add_management_page('BagPickers aktivitetslogg', 'BagPicker-logg', 'manage_options', 'bagpicker-log', 'bagpicker_render_log');
});

function bagpicker_render_log() {
	if (!current_user_can('manage_options')) {
		wp_die('Du saknar behörighet att läsa BagPickers logg.', '', array('response' => 403));
	}
	$types = array('quick_build' => 'Rekommendation', 'quick_build_cart' => 'Varukorg',
		'batch' => 'Batchändring', 'product_metadata' => 'Produktmetadata');
	$statuses = array('ok' => 'Förslag skapat', 'invalid_input' => 'Ogiltiga indata', 'insufficient_budget' => 'Otillräcklig budget',
		'missing_equipment' => 'Utrustning saknas', 'catalog_unavailable' => 'Katalogen är otillgänglig', 'generation_failed' => 'Genereringen misslyckades',
		'added' => 'Uppsättning tillagd', 'price_confirmation' => 'Prisändring väntar på godkännande', 'addition_failed' => 'Tillägg misslyckades',
		'unavailable' => 'Artikel otillgänglig', 'over_budget' => 'Priset överskrider budgeten', 'invalid_or_expired' => 'Ogiltigt eller utgånget förslag',
		'outdated' => 'Inaktuellt förslag', 'catalog_changed' => 'Katalogen har ändrats', 'invalid_configuration' => 'Ogiltig uppsättning',
		'validation_failed' => 'Validering misslyckades', 'busy' => 'Varukorgen behandlar en annan begäran',
		'running' => 'Påbörjad', 'success' => 'Genomförd', 'partial' => 'Delvis genomförd', 'failed' => 'Misslyckad',
		'skipped' => 'Överhoppad', 'validated' => 'Validerad', 'rejected' => 'Avvisad');
	$type = bagpicker_batch_input($_GET, 'event_type');
	$status = bagpicker_batch_input($_GET, 'event_status');
	$page = max(1, absint(bagpicker_batch_input($_GET, 'log_page')));
	$id = absint(bagpicker_batch_input($_GET, 'event'));
	$args = array('post_type' => 'bagpicker_event', 'post_status' => 'private', 'posts_per_page' => 20, 'paged' => $page, 'orderby' => array('date' => 'DESC', 'ID' => 'DESC'));
	if ($id) { $args['p'] = $id; } else {
		if (isset($types[$type])) { $args['title'] = $type; }
		if (isset($statuses[$status])) {
			$args['meta_query'] = array('relation' => 'OR', array('key' => '_bagpicker_event_status', 'value' => $status),
				array('relation' => 'AND', array('key' => '_bagpicker_event_status', 'compare' => 'NOT EXISTS'), array('key' => '_bagpicker_event', 'value' => '"status":"' . $status . '"', 'compare' => 'LIKE')));
		}
	}
	$events = new WP_Query($args);
	?>
	<div class="wrap bp-log"><h1>BagPickers aktivitetslogg</h1>
	<form class="bp-log-filters" method="get" action="<?php echo esc_url(admin_url('tools.php')); ?>">
		<input type="hidden" name="page" value="bagpicker-log">
		<label for="bp-event-type">Händelsetyp</label><select name="event_type" id="bp-event-type"><option value="">Alla typer</option>
			<?php foreach ($types as $value => $label) : ?><option value="<?php echo esc_attr($value); ?>" <?php selected($type, $value); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?>
		</select><label for="bp-event-status">Status</label><select name="event_status" id="bp-event-status"><option value="">Alla statusar</option>
			<?php foreach ($statuses as $value => $label) : ?><option value="<?php echo esc_attr($value); ?>" <?php selected($status, $value); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?>
		</select><?php submit_button('Filtrera', 'secondary', '', false); ?>
		<a class="button" href="<?php echo esc_url(add_query_arg('page', 'bagpicker-log', admin_url('tools.php'))); ?>">Rensa filter</a>
	</form>
	<p class="description"><?php echo esc_html(sprintf('%d händelser · sida %d av %d', (int) $events->found_posts, min($page, max(1, (int) $events->max_num_pages)), max(1, (int) $events->max_num_pages))); ?></p>
	<table class="widefat striped bp-log-table"><thead><tr><th scope="col">Tidpunkt</th><th scope="col">Händelsetyp</th><th scope="col">Status</th><th scope="col">Sammanfattning</th><th scope="col">Detaljer</th></tr></thead><tbody>
	<?php if (!$events->posts) : ?><tr><td colspan="5">Det finns inga loggposter på den här sidan.</td></tr><?php endif; ?>
	<?php foreach ($events->posts as $post) : $event = bagpicker_log_read($post->ID); if (!$event) { continue; }
		$state = $event['data']['result']['status'] ?? ''; $event_type = $event['operation'];
		$status_class = in_array($state, array('ok', 'success', 'added', 'validated'), true) ? 'success' : (in_array($state, array('partial', 'running', 'price_confirmation'), true) ? 'warning' : 'error'); ?>
		<tr><td><time datetime="<?php echo esc_attr(get_gmt_from_date($post->post_date_gmt, DATE_ATOM)); ?>"><?php echo esc_html(get_date_from_gmt($post->post_date_gmt, 'Y-m-d H:i:s')); ?></time></td>
		<td><?php echo esc_html($types[$event_type] ?? $event_type); ?></td><td><span class="bp-log-status bp-log-status-<?php echo esc_attr($status_class); ?>"><?php echo esc_html($statuses[$state] ?? ($state ?: 'Okänd')); ?></span></td>
		<td><?php echo esc_html(bagpicker_log_summary($event_type, $event['data'], $statuses)); ?></td><td><button type="button" class="button-link bp-log-toggle" aria-expanded="<?php echo $id ? 'true' : 'false'; ?>" aria-controls="bp-log-details-<?php echo (int) $post->ID; ?>"><?php echo $id ? 'Dölj detaljer' : 'Visa detaljer'; ?></button></td></tr>
		<tr id="bp-log-details-<?php echo (int) $post->ID; ?>" class="bp-log-detail-row"<?php echo $id ? '' : ' hidden'; ?>><td colspan="5">
		<?php bagpicker_render_log_event_details($event_type, $event['data'], $statuses); ?>
		<?php if ($id) : ?><details class="bp-log-json"><summary>Tekniska JSON-data</summary><pre><?php echo esc_html(wp_json_encode($event, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?></pre></details>
		<?php else : ?><a href="<?php echo esc_url(add_query_arg(array('page' => 'bagpicker-log', 'event' => $post->ID), admin_url('tools.php'))); ?>">Öppna posten med tekniska JSON-data</a><?php endif; ?>
		</td></tr>
	<?php endforeach; ?></tbody></table>
	<?php if ($events->max_num_pages > 1) : ?><nav class="tablenav"><div class="tablenav-pages"><?php echo wp_kses_post(paginate_links(array(
		'base' => add_query_arg(array('page' => 'bagpicker-log', 'event_type' => $type, 'event_status' => $status), admin_url('tools.php')) . '&log_page=%#%',
		'format' => '', 'current' => $page, 'total' => $events->max_num_pages, 'prev_text' => 'Föregående', 'next_text' => 'Nästa'))); ?></div></nav><?php endif; ?>
	</div>
	<script>document.addEventListener('click', event => { const button = event.target.closest('.bp-log-toggle'); if (!button) return; const row = document.getElementById(button.getAttribute('aria-controls')); const open = button.getAttribute('aria-expanded') !== 'true'; button.setAttribute('aria-expanded', open ? 'true' : 'false'); button.textContent = open ? 'Dölj detaljer' : 'Visa detaljer'; row.hidden = !open; });</script>
	<?php
}

function bagpicker_log_rejection_reason($type, $data) {
	$reason = $data['result']['reason'] ?? '';
	if ($type === 'batch') {
		$stage = ($data['stage'] ?? '') === 'preview' ? 'Förhandsgranskning' : 'Genomförande';
		return $stage . ' · ' . bagpicker_batch_reason($reason);
	}
	return array(
		'invalid_or_expired_form' => 'Ogiltigt eller utgånget formulär',
		'busy' => 'En begäran bearbetas redan',
		'rate_limited' => 'För många begäranden på kort tid',
	)[$reason] ?? 'Begäran avvisades';
}

function bagpicker_log_summary($type, $data, $statuses) {
	if (($data['result']['status'] ?? '') === 'rejected') {
		return bagpicker_log_rejection_reason($type, $data);
	}
	if ($type === 'product_metadata') {
		return sprintf('Produkt #%d%s · %d ändrade fält', (int) $data['product_id'],
			empty($data['variation_id']) ? '' : ' · Variant #' . (int) $data['variation_id'], count($data['changes']));
	}
	if ($type === 'batch') { $result = $data['result'] ?? array(); return sprintf('%s · %d valda, %d ändrade, %d överhoppade, %d misslyckade',
		bagpicker_batch_options()[$data['field']]['label'] ?? 'Batchändring', (int) ($result['selected'] ?? count($data['products'] ?? array())), (int) ($result['applied'] ?? 0), (int) ($result['skipped'] ?? 0), (int) ($result['failed'] ?? 0)); }
	if ($type === 'quick_build') { $result = $data['result'] ?? array(); $recommendations = $result['recommendations'] ?? array(); $counts = array_column($recommendations, 'club_count');
		return $recommendations ? sprintf('%d förslag · %d–%d klubbor', count($recommendations), min($counts), max($counts)) : ($statuses[$result['status'] ?? ''] ?? 'Rekommendation kunde inte skapas'); }
	return $statuses[$data['result']['status'] ?? ''] ?? 'Varukorgshändelse';
}
function bagpicker_render_log_event_details($type, $data, $statuses) {
	if (($data['result']['status'] ?? '') === 'rejected') {
		echo '<p>' . esc_html(bagpicker_log_rejection_reason($type, $data)) . '</p>';
		if ($type === 'batch') {
			printf('<p>Administratör #%d</p>', (int) ($data['administrator_id'] ?? 0));
		}
		return;
	}
	if ($type === 'product_metadata') {
		printf('<p>%s · Redigerare #%d</p>', esc_html(bagpicker_log_summary($type, $data, $statuses)), (int) $data['editor_id']);
		$labels = bagpicker_product_metadata_labels();
		$actions = array('added' => 'Tillagt', 'removed' => 'Borttaget', 'changed' => 'Ändrat');
		echo '<ul>';
		foreach ($data['changes'] as $key => $change) {
			echo '<li>' . esc_html(($labels[$key] ?? $key) . ' · ' . ($actions[$change] ?? $change)) . '</li>';
		}
		echo '</ul>';
		return;
	}
	if ($type === 'batch') { printf('<p><strong>Batch-ID:</strong> %s &nbsp; <strong>Administratör:</strong> #%d</p>', esc_html($data['batch_id'] ?? '–'), (int) ($data['administrator_id'] ?? 0)); bagpicker_render_batch_record($data); return; }
	if ($type === 'quick_build') {
		$input = $data['input'] ?? array(); $result = $data['result'] ?? array();
		$labels = array('budget_ore' => 'Budget', 'handicap' => 'Handicap', 'group' => 'Spelargrupp', 'handedness' => 'Fattning', 'preference' => 'Utrustningspreferens', 'include_bag' => 'Golfbag ingår', 'bag_type' => 'Bagtyp');
		echo '<section class="bp-log-section"><h3>Spelarprofil</h3><dl class="bp-log-pairs">';
		foreach ($labels as $key => $label) { if (!array_key_exists($key, $input)) { continue; } $value = $input[$key];
			if ($key === 'budget_ore') { $value = number_format_i18n(((int) $value) / 100, 0) . ' kr'; }
			elseif ($key === 'handicap' && $value === null) { $value = 'Ej angivet'; }
			elseif ($key === 'handedness') { $value = $value === 'left' ? 'Vänster' : 'Höger'; }
			elseif ($key === 'preference') { $value = array('auto' => 'Automatisk', 'forgiving' => 'Förlåtande', 'balanced' => 'Balanserad', 'control' => 'Kontroll')[$value] ?? $value; }
			elseif ($key === 'include_bag') { $value = $value ? 'Ja' : 'Nej'; }
			elseif ($key === 'group') { $value = array('over_36' => 'Över 36', 'over_18' => 'Över 18–36', 'over_9' => 'Över 9–18', 'up_to_9' => 'Högst 9')[$value] ?? $value; }
			echo '<dt>' . esc_html($label) . '</dt><dd>' . esc_html((string) ($value ?? '–')) . '</dd>'; }
		echo '</dl></section><section class="bp-log-section"><h3>Resultat</h3><p><strong>Status:</strong> ' . esc_html($statuses[$result['status'] ?? ''] ?? ($result['status'] ?? 'Okänd')) . '</p>';
		if (!empty($result['recommendations'])) { echo '<div class="bp-log-recommendations">'; foreach ($result['recommendations'] as $recommendation) {
			echo '<section class="bp-log-recommendation"><h4>' . esc_html($recommendation['label'] ?? 'Förslag') . '</h4><p><strong>Pris:</strong> ' . esc_html(number_format_i18n(((int) ($recommendation['total_ore'] ?? 0)) / 100, 0)) . ' kr · <strong>Klubbor:</strong> ' . (int) ($recommendation['club_count'] ?? 0) . '</p><ul>';
			foreach ($recommendation['items'] ?? array() as $item) { echo '<li>' . esc_html($item['name'] ?? 'Utrustning') . '</li>'; }
			echo '</ul></section>'; } echo '</div>'; }
		if (!empty($result['failures'])) { echo '<h4>Orsaker</h4><ul>'; foreach ($result['failures'] as $reason) { echo '<li>' . esc_html(is_scalar($reason) ? (string) $reason : wp_json_encode($reason)) . '</li>'; } echo '</ul>'; }
		echo '</section>'; return;
	}
	$result = $data['result'] ?? $data;
	echo '<section class="bp-log-section"><h3>Varukorg</h3><dl class="bp-log-pairs">';
	foreach ($result as $label => $value) { if (is_array($value)) { $value = implode(', ', array_map(static fn($item) => is_scalar($item) ? (string) $item : wp_json_encode($item), $value)); } echo '<dt>' . esc_html(ucfirst(str_replace('_', ' ', (string) $label))) . '</dt><dd>' . esc_html(is_bool($value) ? ($value ? 'Ja' : 'Nej') : (string) ($value ?? '–')) . '</dd>'; }
	echo '</dl></section>';
}
add_action('admin_head-tools_page_bagpicker-log', static function () {
	echo '<style>.bp-log-filters{display:flex;align-items:end;gap:12px;flex-wrap:wrap;margin:16px 0}.bp-log-filters label{font-weight:600}.bp-log-filters select{min-width:170px}.bp-log-table{margin-top:12px}.bp-log-table th,.bp-log-table td{vertical-align:top;padding:10px 12px}.bp-log-table td:first-child{white-space:nowrap}.bp-log-detail-row>td{background:#f6f7f7}.bp-log-toggle{font-size:13px;font-weight:500}.bp-log-toggle:focus-visible{outline:2px solid #2271b1;outline-offset:2px}.bp-log-table details summary{cursor:pointer;color:#2271b1;font-weight:500}.bp-log-table summary:focus-visible{outline:2px solid #2271b1;outline-offset:2px}.bp-log-status{display:inline-block;padding:2px 8px;border-radius:10px;font-size:12px;font-weight:600;white-space:nowrap}.bp-log-status-success{background:#edfaef;color:#116329}.bp-log-status-warning{background:#fcf0d7;color:#6e4b00}.bp-log-status-error{background:#fce8e8;color:#8a2424}.bp-log-section{margin:4px 0 18px}.bp-log-section h3{margin:8px 0}.bp-log-recommendations{display:flex;gap:12px;flex-wrap:wrap}.bp-log-recommendation{flex:1 1 220px;min-width:0;border:1px solid #dcdcde;background:#fff;padding:12px}.bp-log-recommendation h4{margin:0 0 8px}.bp-log-recommendation ul{margin:8px 0 0 18px}.bp-log-pairs{display:grid;grid-template-columns:minmax(145px,220px) minmax(160px,1fr);gap:6px 14px;max-width:760px;margin:8px 0}.bp-log-pairs dt{font-weight:600}.bp-log-pairs dd{margin:0;overflow-wrap:anywhere}.bp-log-json{margin-top:12px}.bp-log-json pre{max-height:360px;overflow:auto;white-space:pre-wrap;overflow-wrap:anywhere;background:#f6f7f7;padding:12px}@media(max-width:782px){.bp-log-table{display:block;overflow-x:auto}.bp-log-filters{align-items:stretch;flex-direction:column}.bp-log-filters>*{max-width:100%}.bp-log-pairs{grid-template-columns:1fr;gap:2px}.bp-log-pairs dd{margin-bottom:8px}.bp-log-recommendations{display:block}.bp-log-recommendation{margin:8px 0}}</style>';
});

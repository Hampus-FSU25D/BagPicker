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
	$types = array('quick_build' => 'Rekommendation', 'quick_build_cart' => 'Varukorg', 'batch' => 'Batchändring');
	$statuses = array('ok' => 'Förslag skapat', 'invalid_input' => 'Ogiltiga indata', 'insufficient_budget' => 'Otillräcklig budget',
		'missing_equipment' => 'Utrustning saknas', 'catalog_unavailable' => 'Katalogen är otillgänglig', 'generation_failed' => 'Genereringen misslyckades',
		'added' => 'Uppsättning tillagd', 'price_confirmation' => 'Prisändring väntar på godkännande', 'addition_failed' => 'Tillägg misslyckades',
		'unavailable' => 'Artikel otillgänglig', 'over_budget' => 'Priset överskrider budgeten', 'invalid_or_expired' => 'Ogiltigt eller utgånget förslag',
		'outdated' => 'Inaktuellt förslag', 'catalog_changed' => 'Utförandet har ändrats', 'invalid_configuration' => 'Ogiltig uppsättning',
		'validation_failed' => 'Validering misslyckades', 'busy' => 'Varukorgen behandlar en annan begäran',
		'running' => 'Påbörjad', 'success' => 'Genomförd', 'partial' => 'Delvis genomförd', 'failed' => 'Misslyckad', 'skipped' => 'Överhoppad');
	$type = bagpicker_batch_input($_GET, 'event_type');
	$status = bagpicker_batch_input($_GET, 'event_status');
	$page = max(1, absint(bagpicker_batch_input($_GET, 'log_page')));
	$id = absint(bagpicker_batch_input($_GET, 'event'));
	$args = array(
		'post_type' => 'bagpicker_event',
		'post_status' => 'private',
		'posts_per_page' => 20,
		'paged' => $page,
		'orderby' => array('date' => 'DESC', 'ID' => 'DESC'),
	);
	if ($id) {
		$args['p'] = $id;
	} else {
		if (isset($types[$type])) {
			// The event name has always been stored as the post title.
			$args['title'] = $type;
		}
		if (isset($statuses[$status])) {
			$args['meta_query'] = array('relation' => 'OR',
				array('key' => '_bagpicker_event_status', 'value' => $status),
				array('relation' => 'AND', array('key' => '_bagpicker_event_status', 'compare' => 'NOT EXISTS'),
					array('key' => '_bagpicker_event', 'value' => '"status":"' . $status . '"', 'compare' => 'LIKE')),
			);
		}
	}
	$events = new WP_Query($args);
	?>
	<div class="wrap"><h1>BagPickers aktivitetslogg</h1>
	<form method="get" action="<?php echo esc_url(admin_url('tools.php')); ?>">
		<input type="hidden" name="page" value="bagpicker-log">
		<label for="bp-event-type">Händelsetyp</label>
		<select name="event_type" id="bp-event-type"><option value="">Alla typer</option>
			<?php foreach ($types as $value => $label) : ?><option value="<?php echo esc_attr($value); ?>" <?php selected($type, $value); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?>
		</select>
		<label for="bp-event-status">Status</label>
		<select name="event_status" id="bp-event-status"><option value="">Alla statusar</option>
			<?php foreach ($statuses as $value => $label) : ?><option value="<?php echo esc_attr($value); ?>" <?php selected($status, $value); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?>
		</select>
		<?php submit_button('Filtrera', 'secondary', '', false); ?>
	</form>
	<?php
	if (!$events->posts) {
		echo '<p>Det finns inga loggposter på den här sidan.</p>';
	}
	foreach ($events->posts as $post) {
		$event = bagpicker_log_read($post->ID);
		if (!$event) {
			continue;
		}
		$state = $event['data']['result']['status'] ?? '';
		$event_type = $event['operation'];
		printf('<details%s><summary>%s · %s · %s</summary>', $id ? ' open' : '',
			esc_html(get_date_from_gmt($post->post_date_gmt, 'Y-m-d H:i:s')), esc_html($types[$event_type] ?? $event_type), esc_html($statuses[$state] ?? $state));
		if ($event_type === 'batch') {
			printf('<p>Batch-ID %s · Administratör #%d</p>', esc_html($event['data']['batch_id']), (int) $event['data']['administrator_id']);
			bagpicker_render_batch_record($event['data']);
		}
		printf('<details><summary>Händelsedata</summary><pre style="white-space:pre-wrap;overflow-wrap:anywhere">%s</pre></details></details>',
			esc_html(wp_json_encode($event, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)));
	}
	if ($events->max_num_pages > 1) {
		echo wp_kses_post(paginate_links(array(
			'base' => add_query_arg(array('page' => 'bagpicker-log', 'event_type' => $type, 'event_status' => $status), admin_url('tools.php')) . '&log_page=%#%',
			'format' => '',
			'current' => $page,
			'total' => $events->max_num_pages,
			'prev_text' => 'Föregående',
			'next_text' => 'Nästa',
		)));
	}
	echo '</div>';
}

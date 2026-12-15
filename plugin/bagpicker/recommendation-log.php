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
		'meta_input' => array('_bagpicker_event' => wp_slash($json)),
	), true);
}

add_action('admin_menu', static function () {
	add_management_page('BagPickers rekommendationslogg', 'BagPicker-logg', 'manage_options', 'bagpicker-log', 'bagpicker_render_log');
});

function bagpicker_render_log() {
	if (!current_user_can('manage_options')) {
		wp_die('Du saknar behörighet att läsa BagPickers logg.', '', array('response' => 403));
	}
	$page = isset($_GET['log_page']) && is_scalar($_GET['log_page']) ? max(1, absint($_GET['log_page'])) : 1;
	$events = new WP_Query(array(
		'post_type' => 'bagpicker_event',
		'post_status' => 'private',
		'posts_per_page' => 20,
		'paged' => $page,
		'orderby' => array('date' => 'DESC', 'ID' => 'DESC'),
	));
	echo '<div class="wrap"><h1>BagPickers rekommendationslogg</h1>';
	if (!$events->posts) {
		echo '<p>Det finns inga loggposter på den här sidan.</p>';
	}
	foreach ($events->posts as $post) {
		$event = json_decode(get_post_meta($post->ID, '_bagpicker_event', true), true);
		if (!is_array($event)) {
			continue;
		}
		$status = $event['data']['result']['status'] ?? '';
		$label = array('ok' => 'Förslag skapat', 'invalid_input' => 'Ogiltiga indata', 'insufficient_budget' => 'Otillräcklig budget',
			'missing_equipment' => 'Utrustning saknas', 'catalog_unavailable' => 'Katalogen är otillgänglig',
			'added' => 'Uppsättning tillagd', 'price_confirmation' => 'Prisändring väntar på godkännande',
			'addition_failed' => 'Tillägg misslyckades', 'unavailable' => 'Artikel otillgänglig',
			'over_budget' => 'Varukorgen avvisad på grund av pris', 'invalid_or_expired' => 'Ogiltigt eller utgånget förslag',
			'outdated' => 'Inaktuellt förslag', 'catalog_changed' => 'Utförandet har ändrats')[$status] ?? $event['operation'];
		printf('<details><summary>%s · %s · %s</summary><pre style="white-space:pre-wrap;overflow-wrap:anywhere">%s</pre></details>',
			esc_html(get_date_from_gmt($post->post_date_gmt, 'Y-m-d H:i:s')), esc_html($label), esc_html($event['operation_id']),
			esc_html(wp_json_encode($event, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)));
	}
	if ($events->max_num_pages > 1) {
		echo wp_kses_post(paginate_links(array(
			'base' => admin_url('tools.php?page=bagpicker-log&log_page=%#%'),
			'format' => '',
			'current' => $page,
			'total' => $events->max_num_pages,
			'prev_text' => 'Föregående',
			'next_text' => 'Nästa',
		)));
	}
	echo '</div>';
}

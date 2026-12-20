<?php
/**
 * Plugin Name: BagPicker
 * Description: Produktdata för BagPickers framtida golfbagsbyggare.
 * Version: 1.1.0
 * Requires at least: 6.9
 * Requires PHP: 8.3
 * Text Domain: bagpicker
 */

if (!defined('ABSPATH')) {
	exit;
}

define('BAGPICKER_PLUGIN_FILE', __FILE__);
require_once __DIR__ . '/demo-orders.php';
require_once __DIR__ . '/analytics.php';
require_once __DIR__ . '/quick-build.php';
if (is_admin()) {
	require_once __DIR__ . '/batch-admin.php';
}

function bagpicker_missing_product_image_alt($attributes, $attachment) {
	global $product;
	if ($product instanceof WC_Product && (int) $product->get_image_id() === (int) $attachment->ID) {
		$attributes['alt'] = $product->get_meta('_bagpicker_product_image_alt') ?: $attributes['alt'];
	}
	return $attributes;
}
add_filter('wp_get_attachment_image_attributes', 'bagpicker_missing_product_image_alt', 10, 2);

function bagpicker_render_product_image_note() {
	global $product;
	if (!$product instanceof WC_Product) {
		return;
	}
	$attachment_id = $product->get_image_id();
	$level = $product->get_meta('_bagpicker_image_match_level');
	$source_page = get_post_meta($attachment_id, '_bagpicker_image_source_page', true);
	$author = get_post_meta($attachment_id, '_bagpicker_image_author', true);
	$license = get_post_meta($attachment_id, '_bagpicker_image_license', true);
	$license_url = get_post_meta($attachment_id, '_bagpicker_image_license_url', true);
	$disclosure = '';
	if ((!$attachment_id && !$product->get_gallery_image_ids()) || $level === 'placeholder') {
		$disclosure = 'Produktfoto saknas.';
	}

	$credits = array();
	if ($author) {
		$credits[] = esc_html($author);
	}
	if ($source_page) {
		$credits[] = '<a href="' . esc_url($source_page) . '" rel="noopener">Bildkälla</a>';
	}
	if ($license_url) {
		$credits[] = '<a href="' . esc_url($license_url) . '" rel="license noopener">' . esc_html($license ?: 'Licens') . '</a>';
	} elseif ($license) {
		$credits[] = esc_html($license);
	}
	if (!$disclosure && !$credits) {
		return;
	}
	echo '<div class="bagpicker-product-image-note">';
	if ($disclosure) {
		echo '<p class="bagpicker-product-image-disclosure">' . esc_html($disclosure) . '</p>';
	}
	if ($credits) {
		echo '<p class="bagpicker-product-image-credit">' . implode(' · ', $credits) . '</p>';
	}
	echo '</div>';
}
add_action('woocommerce_before_single_product_summary', 'bagpicker_render_product_image_note', 25);

/** WooCommerce owns product categories and global attribute definitions. */
function bagpicker_initialize_product_data() {
	if (!class_exists('WooCommerce') || !function_exists('wc_create_attribute')) {
		return;
	}

	$categories = array(
		'drivers' => 'Drivers',
		'fairwaywoods' => 'Fairwaywoods',
		'hybrider' => 'Hybrider',
		'jarnset' => 'Järnset',
		'wedgar' => 'Wedgar',
		'putters' => 'Putters',
		'golfbagar' => 'Golfbagar',
	);

	foreach ($categories as $slug => $name) {
		if (!term_exists($slug, 'product_cat')) {
			wp_insert_term($name, 'product_cat', array('slug' => $slug));
		}
	}

	$attributes = array(
		'handedness' => 'Fattning',
		'shaft-flex' => 'Skaftflex',
		'loft' => 'Loft',
		'club-number' => 'Klubbnummer',
		'bag-type' => 'Bagtyp',
		'putter-type' => 'Puttertyp',
	);
	$existing = wp_list_pluck(wc_get_attribute_taxonomies(), 'attribute_name');
	$created = false;

	foreach ($attributes as $slug => $name) {
		if (!in_array($slug, $existing, true)) {
			$result = wc_create_attribute(array(
				'name' => $name,
				'slug' => $slug,
				'type' => 'select',
				'order_by' => 'menu_order',
				'has_archives' => false,
			));
			$created = !is_wp_error($result) || $created;
		}
	}

	if ($created) {
		delete_transient('wc_attribute_taxonomies');
		if (class_exists('WC_Cache_Helper')) {
			WC_Cache_Helper::invalidate_cache_group('woocommerce-attributes');
		}
	}
	update_option('bagpicker_product_data_initialized', '1');
}
register_activation_hook(BAGPICKER_PLUGIN_FILE, 'bagpicker_initialize_product_data');

// The plugin can be activated before WooCommerce is available. Retry once Woo is loaded.
add_action('admin_init', function () {
	if (!get_option('bagpicker_product_data_initialized')) {
		bagpicker_initialize_product_data();
	}
});

function bagpicker_product_categories() {
	return array(
		'drivers' => 'Driver',
		'fairwaywoods' => 'Fairwaywood',
		'hybrider' => 'Hybrid',
		'jarnset' => 'Järnset',
		'wedgar' => 'Wedge',
		'putters' => 'Putter',
		'golfbagar' => 'Golfbag',
	);
}

function bagpicker_iron_types() {
	return array(
		'sgi' => 'Super game-improvement (SGI)',
		'gi' => 'Game-improvement (GI)',
		'players_distance' => 'Players distance',
		'players' => 'Players',
	);
}

/** Controlled terms follow the classifications in the local research reference. */
function bagpicker_head_profiles() {
	return array(
		'allround_forgiving' => 'Förlåtande / allround',
		'draw_bias' => 'Draw-bias',
		'low_spin' => 'Low-spin',
		'neutral' => 'Neutral',
		'other' => 'Annat (ange källa)',
	);
}

function bagpicker_add_product_data_tab($tabs) {
	$tabs['bagpicker'] = array(
		'label' => 'BagPicker',
		'target' => 'bagpicker_product_data',
		'class' => array('show_if_simple', 'show_if_variable', 'show_if_external'),
		'priority' => 80,
	);
	return $tabs;
}
add_filter('woocommerce_product_data_tabs', 'bagpicker_add_product_data_tab');

function bagpicker_render_checkbox_group($name, $selected, $options, $description) {
	echo '<p class="form-field"><span class="description" style="display:block;margin-bottom:6px">' . esc_html($description) . '</span><span class="wrap">';
	foreach ($options as $value => $label) {
		echo '<label style="display:inline-block;margin:0 14px 6px 0"><input type="checkbox" name="' . esc_attr($name) . '[]" value="' . esc_attr($value) . '" ' . checked(in_array($value, (array) $selected, true), true, false) . '> ' . esc_html($label) . '</label>';
	}
	echo '</span></p>';
}

function bagpicker_render_set_clubs($name, $clubs) {
	$clubs = is_array($clubs) ? array_values($clubs) : array();
	echo '<div class="bagpicker-set-clubs">';
	echo '<p class="form-field"><label>Klubbor i setet</label><span class="description">Ange klubbens beteckning och tillverkarens nominella loft i grader. Lämna tomt om uppgiften inte är verifierad.</span></p>';
	echo '<div class="bagpicker-club-rows">';
	foreach ($clubs as $index => $club) {
		bagpicker_render_set_club_row($name, $index, $club);
	}
	echo '</div><button type="button" class="button bagpicker-add-club">Lägg till klubba</button>';
	echo '<template class="bagpicker-club-template">';
	bagpicker_render_set_club_row($name, '__ROW__', array());
	echo '</template></div>';
}

function bagpicker_render_set_club_row($name, $index, $club) {
	$prefix = $name . '[' . $index . ']';
	echo '<p class="form-field bagpicker-club-row">';
	echo '<label><span class="screen-reader-text">Klubb</span><input type="text" maxlength="20" name="' . esc_attr($prefix . '[club]') . '" value="' . esc_attr(isset($club['club']) ? $club['club'] : '') . '" placeholder="t.ex. 7i eller PW"></label> ';
	echo '<label><span class="screen-reader-text">Loft i grader</span><input type="number" min="5" max="80" step="0.1" name="' . esc_attr($prefix . '[loft]') . '" value="' . esc_attr(isset($club['loft']) ? $club['loft'] : '') . '" placeholder="Loft °"></label> ';
	echo '<button type="button" class="button-link-delete bagpicker-remove-club">Ta bort</button></p>';
}

function bagpicker_render_product_data_panel() {
	global $post;
	$product = $post ? wc_get_product($post->ID) : false;
	$enabled = $product ? $product->get_meta('_bagpicker_enabled') : 'no';
	$iron_type = $product ? $product->get_meta('_bagpicker_iron_type') : '';
	$profiles = $product ? $product->get_meta('_bagpicker_head_profile', true) : array();
	$source = $product ? $product->get_meta('_bagpicker_source_url') : '';
	$classification_source = $product ? $product->get_meta('_bagpicker_classification_source') : '';
	$set_clubs = $product ? $product->get_meta('_bagpicker_set_clubs', true) : array();
	wp_nonce_field('bagpicker_save_product_data', 'bagpicker_product_data_nonce');
	?>
	<div id="bagpicker_product_data" class="panel woocommerce_options_panel hidden">
		<div class="options_group">
			<?php
			woocommerce_wp_checkbox(array(
				'id' => '_bagpicker_enabled',
				'label' => 'Kan ingå i framtida BagPicker-rekommendationer',
				'value' => $enabled,
				'cbvalue' => 'yes',
				'description' => 'Avstängt som standard. Påverkar inte produktens vanliga synlighet eller köpbarhet.',
			));
			woocommerce_wp_text_input(array(
				'id' => '_bagpicker_source_url',
				'label' => 'Specifikationskälla',
				'value' => $source,
				'desc_tip' => true,
				'description' => 'Länk till tillverkarens sida med produktens faktiska specifikationer.',
				'type' => 'url',
			));
			woocommerce_wp_text_input(array(
				'id' => '_bagpicker_classification_source',
				'label' => 'Källa för klassificering',
				'value' => $classification_source,
				'desc_tip' => true,
				'description' => 'Kort källa eller motivering för vald klassificering. Skilj tillverkaruppgifter från BagPickers bedömning.',
			));
			if ($product && !$product->is_type('variable') && has_term('wedgar', 'product_cat', $product->get_id())) {
				bagpicker_render_wedge_role($product, '_bagpicker_wedge_role');
			}
			?>
		</div>
		<div class="options_group bagpicker-irons">
			<p class="form-field"><label for="_bagpicker_iron_type">Järnklassificering</label><select id="_bagpicker_iron_type" name="_bagpicker_iron_type"><option value="">Ej klassificerat</option>
			<?php foreach (bagpicker_iron_types() as $value => $label) : ?>
				<option value="<?php echo esc_attr($value); ?>" <?php selected($iron_type, $value); ?>><?php echo esc_html($label); ?></option>
			<?php endforeach; ?>
			</select><span class="description">Välj endast när produktens egenskaper har granskats. Klassificeringen begränsar inte köp.</span></p>
			<?php bagpicker_render_set_clubs('_bagpicker_set_clubs', $set_clubs); ?>
		</div>
		<div class="options_group bagpicker-club-head">
			<?php bagpicker_render_checkbox_group('_bagpicker_head_profile', $profiles, bagpicker_head_profiles(), 'Dokumenterade huvudegenskaper'); ?>
		</div>
		<p class="form-field"><span class="description">Loft, fattning, flex och andra köpbara val hanteras som WooCommerce-attribut och variationer. Ange faktiska tillverkarvärden där de skiljer mellan varianter.</span></p>
	</div>
	<?php
}
add_action('woocommerce_product_data_panels', 'bagpicker_render_product_data_panel');

function bagpicker_enqueue_product_admin_assets($hook) {
	if (!in_array($hook, array('post.php', 'post-new.php'), true) || get_post_type() !== 'product') {
		return;
	}
	wp_enqueue_script('bagpicker-product-admin', plugins_url('assets/js/product-admin.js', __FILE__), array('jquery'), '1.1.0', true);
	$category_ids = array();
	foreach (array_keys(bagpicker_product_categories()) as $slug) {
		$term = get_term_by('slug', $slug, 'product_cat');
		if ($term && !is_wp_error($term)) {
			$category_ids[$slug] = (int) $term->term_id;
		}
	}
	wp_localize_script('bagpicker-product-admin', 'bagpickerProductAdmin', array('categories' => $category_ids));
}
add_action('admin_enqueue_scripts', 'bagpicker_enqueue_product_admin_assets');

function bagpicker_valid_source_url($value) {
	$url = esc_url_raw(trim((string) $value), array('http', 'https'));
	return $url && wp_http_validate_url($url) ? $url : '';
}

function bagpicker_validate_set_clubs($clubs) {
	if (!is_array($clubs) || count($clubs) > 14) {
		return new WP_Error('invalid_set_clubs', 'Klubbinnehållet måste vara en lista.');
	}
	$clean = array();
	$seen = array();
	foreach ($clubs as $club) {
		if (!is_array($club)) {
			return new WP_Error('invalid_set_club', 'En klubbrad är ogiltig.');
		}
		$name_value = isset($club['club']) && is_scalar($club['club']) ? (string) $club['club'] : '';
		$loft_value = isset($club['loft']) && is_scalar($club['loft']) ? (string) $club['loft'] : '';
		$name = sanitize_text_field($name_value);
		$loft = trim($loft_value);
		if ($name === '' && $loft === '') {
			continue;
		}
		$club_key = strtolower($name);
		if ($name === '' || isset($seen[$club_key]) || !is_numeric($loft) || (float) $loft < 5 || (float) $loft > 80 || !preg_match('/^\d{1,2}(?:[.,]\d{1,2})?$/', $loft)) {
			return new WP_Error('invalid_set_club', 'Varje klubba behöver en beteckning och ett loft mellan 5 och 80 grader (högst två decimaler).');
		}
		$seen[$club_key] = true;
		$clean[] = array('club' => $name, 'loft' => (float) str_replace(',', '.', $loft));
	}
	return $clean;
}

function bagpicker_save_product_metadata($product) {
	if (!isset($_POST['bagpicker_product_data_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['bagpicker_product_data_nonce'])), 'bagpicker_save_product_data') || !current_user_can('edit_post', $product->get_id())) {
		return;
	}

	bagpicker_log_product_metadata_after_save($product);
	$product->update_meta_data('_bagpicker_enabled', isset($_POST['_bagpicker_enabled']) && 'yes' === wp_unslash($_POST['_bagpicker_enabled']) ? 'yes' : 'no');
	if (isset($_POST['_bagpicker_wedge_role'])) {
		bagpicker_save_wedge_role($product, wp_unslash($_POST['_bagpicker_wedge_role']));
	}
	$iron_type_value = isset($_POST['_bagpicker_iron_type']) && is_scalar($_POST['_bagpicker_iron_type']) ? wp_unslash($_POST['_bagpicker_iron_type']) : '';
	$iron_type = sanitize_key($iron_type_value);
	if ($iron_type === '' || array_key_exists($iron_type, bagpicker_iron_types())) {
		$iron_type === '' ? $product->delete_meta_data('_bagpicker_iron_type') : $product->update_meta_data('_bagpicker_iron_type', $iron_type);
	}
	$allowed_profiles = bagpicker_head_profiles();
	$profile_values = isset($_POST['_bagpicker_head_profile']) && is_array($_POST['_bagpicker_head_profile']) ? wp_unslash($_POST['_bagpicker_head_profile']) : array();
	$profile_values = array_filter($profile_values, 'is_string');
	$profiles = array_values(array_intersect(array_map('sanitize_key', $profile_values), array_keys($allowed_profiles)));
	$profiles ? $product->update_meta_data('_bagpicker_head_profile', $profiles) : $product->delete_meta_data('_bagpicker_head_profile');
	$source = isset($_POST['_bagpicker_source_url']) && is_scalar($_POST['_bagpicker_source_url']) ? bagpicker_valid_source_url(wp_unslash($_POST['_bagpicker_source_url'])) : '';
	$source ? $product->update_meta_data('_bagpicker_source_url', $source) : $product->delete_meta_data('_bagpicker_source_url');
	$classification_source = isset($_POST['_bagpicker_classification_source']) && is_scalar($_POST['_bagpicker_classification_source']) ? sanitize_textarea_field(wp_unslash($_POST['_bagpicker_classification_source'])) : '';
	$classification_source ? $product->update_meta_data('_bagpicker_classification_source', $classification_source) : $product->delete_meta_data('_bagpicker_classification_source');

	if (isset($_POST['_bagpicker_set_clubs']) && is_array($_POST['_bagpicker_set_clubs'])) {
		$clubs = bagpicker_validate_set_clubs(wp_unslash($_POST['_bagpicker_set_clubs']));
		if (is_wp_error($clubs)) {
			if (class_exists('WC_Admin_Meta_Boxes')) {
				WC_Admin_Meta_Boxes::add_error($clubs->get_error_message());
			}
		} else {
			$clubs ? $product->update_meta_data('_bagpicker_set_clubs', $clubs) : $product->delete_meta_data('_bagpicker_set_clubs');
		}
	}
}
add_action('woocommerce_admin_process_product_object', 'bagpicker_save_product_metadata');

function bagpicker_render_wedge_role($product, $name) {
	woocommerce_wp_select(array(
		'id' => $name,
		'name' => $name,
		'label' => 'Dokumenterad wedge-roll',
		'value' => $product->get_meta('_bagpicker_wedge_role'),
		'options' => array('' => 'Ej angiven', 'sand' => 'Sandwedge', 'other' => 'Annan wedge'),
		'description' => 'Ange rollen för det konkreta utförandet och länka specifikationskällan.',
		'desc_tip' => true,
	));
}

function bagpicker_save_wedge_role($product, $role) {
	if ($role === '') {
		$product->delete_meta_data('_bagpicker_wedge_role');
	} elseif (in_array($role, array('sand', 'other'), true)) {
		$product->update_meta_data('_bagpicker_wedge_role', $role);
	}
}

function bagpicker_render_variation_metadata($loop, $variation_data, $variation) {
	$variation_product = wc_get_product($variation->ID);
	$enabled = $variation_product->get_meta('_bagpicker_enabled');
	$iron_type = $variation_product->get_meta('_bagpicker_iron_type');
	$profiles = $variation_product->get_meta('_bagpicker_head_profile', true);
	$clubs = $variation_product->get_meta('_bagpicker_set_clubs', true);
	$name = 'bagpicker_variations[' . absint($loop) . ']';
	echo '<div class="form-row form-row-full bagpicker-variation-fields"><h4>BagPicker-data för den här varianten</h4>';
	echo '<p><label>Rekommendationsstatus <select name="' . esc_attr($name . '[enabled]') . '"><option value="inherit" ' . selected($enabled === '' ? 'inherit' : $enabled, 'inherit', false) . '>Ärv från produkten</option><option value="yes" ' . selected($enabled, 'yes', false) . '>Aktiverad</option><option value="no" ' . selected($enabled, 'no', false) . '>Avstängd</option></select></label></p>';
	echo '<p><label>Järnklassificering <select name="' . esc_attr($name . '[iron_type]') . '"><option value="">Ärv från produkten / ej klassificerat</option>';
	foreach (bagpicker_iron_types() as $value => $label) {
		echo '<option value="' . esc_attr($value) . '" ' . selected($iron_type, $value, false) . '>' . esc_html($label) . '</option>';
	}
	echo '</select></label></p>';
	echo '<div class="bagpicker-variation-head">';
	bagpicker_render_checkbox_group($name . '[head_profile]', $profiles, bagpicker_head_profiles(), 'Egenskaper (tomt = ärv från produkten)');
	echo '</div>';
	woocommerce_wp_text_input(array('id' => $name . '[source_url]', 'name' => $name . '[source_url]', 'label' => 'Specifikationskälla', 'value' => $variation_product->get_meta('_bagpicker_source_url'), 'wrapper_class' => 'form-row form-row-full', 'type' => 'url'));
	woocommerce_wp_text_input(array('id' => $name . '[classification_source]', 'name' => $name . '[classification_source]', 'label' => 'Källa för klassificering', 'value' => $variation_product->get_meta('_bagpicker_classification_source'), 'wrapper_class' => 'form-row form-row-full'));
	if (has_term('wedgar', 'product_cat', $variation_product->get_parent_id())) {
		bagpicker_render_wedge_role($variation_product, $name . '[wedge_role]');
	}
	echo '<div class="bagpicker-variation-iron">';
	bagpicker_render_set_clubs($name . '[set_clubs]', $clubs);
	echo '</div>';
	echo '</div>';
}
add_action('woocommerce_product_after_variable_attributes', 'bagpicker_render_variation_metadata', 10, 3);

function bagpicker_save_variation_metadata($variation_id, $loop) {
	if (!isset($_POST['bagpicker_product_data_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['bagpicker_product_data_nonce'])), 'bagpicker_save_product_data') || !current_user_can('edit_post', $variation_id)) {
		return;
	}
	$posted = isset($_POST['bagpicker_variations'][$loop]) && is_array($_POST['bagpicker_variations'][$loop]) ? wp_unslash($_POST['bagpicker_variations'][$loop]) : array();
	$variation = wc_get_product($variation_id);
	if (!$variation) {
		return;
	}
	bagpicker_log_product_metadata_after_save($variation);
	if (isset($posted['wedge_role'])) {
		bagpicker_save_wedge_role($variation, $posted['wedge_role']);
	}
	$enabled = isset($posted['enabled']) ? sanitize_key($posted['enabled']) : 'inherit';
	if (in_array($enabled, array('inherit', 'yes', 'no'), true)) {
		$enabled === 'inherit' ? $variation->delete_meta_data('_bagpicker_enabled') : $variation->update_meta_data('_bagpicker_enabled', $enabled);
	}
	$iron_type = isset($posted['iron_type']) && is_scalar($posted['iron_type']) ? sanitize_key($posted['iron_type']) : '';
	if ($iron_type === '' || array_key_exists($iron_type, bagpicker_iron_types())) {
		$iron_type === '' ? $variation->delete_meta_data('_bagpicker_iron_type') : $variation->update_meta_data('_bagpicker_iron_type', $iron_type);
	}
	$profile_values = isset($posted['head_profile']) && is_array($posted['head_profile']) ? array_filter($posted['head_profile'], 'is_string') : array();
	$profiles = array_values(array_intersect(array_map('sanitize_key', $profile_values), array_keys(bagpicker_head_profiles())));
	$profiles ? $variation->update_meta_data('_bagpicker_head_profile', $profiles) : $variation->delete_meta_data('_bagpicker_head_profile');
	$source = isset($posted['source_url']) && is_scalar($posted['source_url']) ? bagpicker_valid_source_url($posted['source_url']) : '';
	$source ? $variation->update_meta_data('_bagpicker_source_url', $source) : $variation->delete_meta_data('_bagpicker_source_url');
	$classification_source = isset($posted['classification_source']) && is_scalar($posted['classification_source']) ? sanitize_textarea_field($posted['classification_source']) : '';
	$classification_source ? $variation->update_meta_data('_bagpicker_classification_source', $classification_source) : $variation->delete_meta_data('_bagpicker_classification_source');
	if (isset($posted['set_clubs']) && is_array($posted['set_clubs'])) {
		$clubs = bagpicker_validate_set_clubs($posted['set_clubs']);
		if (is_wp_error($clubs)) {
			if (class_exists('WC_Admin_Meta_Boxes')) {
				WC_Admin_Meta_Boxes::add_error($clubs->get_error_message());
			}
		} else {
			$clubs ? $variation->update_meta_data('_bagpicker_set_clubs', $clubs) : $variation->delete_meta_data('_bagpicker_set_clubs');
		}
	}
	$variation->save();
}
add_action('woocommerce_save_product_variation', 'bagpicker_save_variation_metadata', 10, 2);

/** Read metadata with explicit variation overrides and valid parent inheritance. */
function bagpicker_get_product_data($product, $parent = null) {
	$product = is_numeric($product) ? wc_get_product($product) : $product;
	if (!$product instanceof WC_Product) {
		return array();
	}
	$meta_keys = array(
		'iron_type' => '_bagpicker_iron_type',
		'head_profile' => '_bagpicker_head_profile',
		'set_clubs' => '_bagpicker_set_clubs',
		'source_url' => '_bagpicker_source_url',
		'classification_source' => '_bagpicker_classification_source',
	);
	$data = array();
	foreach ($meta_keys as $key => $meta_key) {
		$data[$key] = $product->get_meta($meta_key, true);
	}
	$variation = $product->is_type('variation');
	if ($variation) {
		$parent = $parent ?: wc_get_product($product->get_parent_id());
		if ($parent) {
			foreach (array('iron_type', 'head_profile', 'set_clubs', 'source_url', 'classification_source') as $key) {
				if (empty($data[$key])) {
					$data[$key] = $parent->get_meta($meta_keys[$key], true);
				}
			}
		}
		$variation_attributes = $product->get_variation_attributes();
		$loft_key = 'attribute_pa_loft';
		$loft = isset($variation_attributes[$loft_key]) ? $variation_attributes[$loft_key] : '';
		if ($loft !== '' && taxonomy_exists('pa_loft')) {
			$term = get_term_by('slug', $loft, 'pa_loft');
			if ($term && !is_wp_error($term)) {
				$loft = $term->name;
			}
		}
		if ($loft === '' && $parent && isset($parent->get_attributes()['pa_loft'])) {
			$loft_attribute = $parent->get_attributes()['pa_loft'];
			if (!$loft_attribute->get_variation()) {
				$loft = $parent->get_attribute('pa_loft');
			}
		}
		$data['loft'] = bagpicker_numeric_loft($loft);
	} else {
		$data['loft'] = bagpicker_numeric_loft($product->get_attribute('pa_loft'));
	}
	$data['enabled'] = bagpicker_recommendation_status($product, $parent);
	return $data;
}

function bagpicker_recommendation_status($product, $parent) {
	if ($parent && $product->is_type('variation')) {
		$parent_status = $parent->get_meta('_bagpicker_enabled');
		if ($parent_status === 'no' || !metadata_exists('post', $product->get_id(), '_bagpicker_enabled')) {
			return $parent_status ?: 'no';
		}
	}
	return $product->get_meta('_bagpicker_enabled');
}

function bagpicker_numeric_loft($value) {
	$value = trim((string) $value);
	if (!preg_match('/^\d{1,2}(?:[.,]\d{1,2})?$/', $value)) {
		return null;
	}
	$loft = (float) str_replace(',', '.', $value);
	return $loft >= 5 && $loft <= 80 ? $loft : null;
}

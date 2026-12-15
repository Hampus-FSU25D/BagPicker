<?php

if (!defined('ABSPATH')) {
	exit;
}

function bagpicker_quick_build_categories() {
	return array(
		'drivers' => 'Driver',
		'fairwaywoods' => 'Fairwaywood',
		'hybrider' => 'Hybrid',
		'jarnset' => 'Järnset',
		'wedgar' => 'Wedgar',
		'putters' => 'Putter',
		'golfbagar' => 'Golfbag',
	);
}

function bagpicker_quick_build_name($name) {
	return preg_replace('/(\([0-9]{4}\))(?:\s+\1)+/u', '$1', $name);
}

function bagpicker_quick_build_bag_label($type) {
	return array('carry' => 'Bärbag', 'stand' => 'Ståbag', 'cart' => 'Vagnbag')[$type] ?? 'Ingen preferens';
}

function bagpicker_quick_build_spec($item) {
	$parts = array();
	if ($item['set_clubs']) {
		$clubs = array_column($item['set_clubs'], 'club');
		$numbers = array_values(array_filter($clubs, 'ctype_digit'));
		$last = end($clubs);
		$is_range = count($clubs) > 1 && count($numbers) >= count($clubs) - 1
			&& $numbers && array_map('intval', $numbers) === range((int) $numbers[0], (int) end($numbers));
		$parts[] = $is_range ? $clubs[0] . '–' . $last : implode(', ', $clubs);
	} elseif ($item['loft'] !== null && !in_array($item['category'], array('putters', 'golfbagar'), true)) {
		$parts[] = bagpicker_product_loft_label($item['loft']);
	}
	if ($item['category'] === 'golfbagar' && $item['bag_type']) {
		$parts[] = bagpicker_quick_build_bag_label($item['bag_type']);
	} elseif ($item['handedness']) {
		$parts[] = $item['handedness'] === 'left' ? 'Vänster' : 'Höger';
	}
	return implode(' · ', $parts);
}

/** Match wedges by nominal loft and long clubs by their actual category and role. */
function bagpicker_quick_build_equipment_rows($recommendations) {
	$rows = array();
	$order = array_flip(array_keys(bagpicker_quick_build_categories()));
	foreach ($recommendations as $index => $recommendation) {
		foreach ($recommendation['items'] as $item) {
			$category = $item['category'];
			$role = $item['role'];
			$loft = $category === 'wedgar' ? ($item['loft'] ?? 999) : 0;
			$key = $category . ':' . ($category === 'wedgar' ? $loft : $role);
			$rows[$key]['order'] = array($order[$category], $loft, $role === 'tee' ? 0 : 1);
			$rows[$key]['category'] = $category;
			$rows[$key]['cells'][$index] = $item;
		}
	}
	uasort($rows, static fn($a, $b) => $a['order'] <=> $b['order']);
	return $rows;
}

function bagpicker_quick_build_has_difference($cells, $columns) {
	return count($cells) !== $columns || count(array_unique(array_map(
		static fn($item) => wp_json_encode(array_intersect_key($item, array_flip(array('product_id', 'variation_id', 'attributes', 'quantity', 'role', 'price_ore')))),
		$cells
	))) > 1;
}

function bagpicker_quick_build_product_link($item) {
	$url = add_query_arg($item['attributes'] ?? array(), get_permalink($item['product_id']));
	printf('<a href="%s" data-product-id="%d" data-variation-id="%s">%s</a>',
		esc_url($url), (int) $item['product_id'], esc_attr($item['variation_id'] ?? ''), esc_html(bagpicker_quick_build_name($item['name'])));
	$spec = bagpicker_quick_build_spec($item);
	if ($spec) {
		printf('<span class="quick-build__configuration">%s</span>', esc_html($spec));
	}
}

function bagpicker_quick_build_utilization($recommendation, $budget) {
	return number_format_i18n(100 * $recommendation['total_ore'] / $budget, 1) . ' %';
}

function bagpicker_quick_build_wedge_chain($gaps) {
	if (!$gaps) {
		return 'Wedgekedjan saknar loftunderlag.';
	}
	$lofts = array_merge(array($gaps[0]['from']['loft']), array_column(array_column($gaps, 'to'), 'loft'));
	$segments = array_map(static function ($gap) {
		$label = array('small' => 'litet', 'large' => 'stort')[$gap['status']] ?? '';
		return bagpicker_product_loft_label($gap['gap']) . ($label ? ' (' . $label . ' gap)' : '');
	}, $gaps);
	return implode(' → ', array_map('bagpicker_product_loft_label', $lofts)) . ' · ' . implode(' / ', $segments);
}

function bagpicker_quick_build_render_loft($analysis) {
	if ($analysis['clubs']) : ?>
		<div class="quick-build__loft-axis" aria-hidden="true"><span>0°</span><span>20°</span><span>40°</span><span>60°</span><span>80°</span></div>
		<ol class="quick-build__loft">
			<?php foreach ($analysis['clubs'] as $i => $club) :
				$gap = $analysis['gaps'][$i - 1]['gap'] ?? null;
				?>
				<li>
					<span><?php echo esc_html(bagpicker_quick_build_name($club['name'])); ?></span>
					<span class="quick-build__loft-value"><?php echo esc_html(bagpicker_product_loft_label($club['loft'])); ?><?php if ($gap !== null) : ?>
						<small><?php echo esc_html($gap == 0 ? 'möjligt överlapp' : '+' . bagpicker_product_loft_label($gap) . ' från föregående'); ?></small>
					<?php endif; ?></span>
					<span class="quick-build__loft-track" aria-hidden="true"><span style="left:<?php echo esc_attr(max(0, min(100, 1.25 * $club['loft']))); ?>%"></span></span>
				</li>
			<?php endforeach; ?>
		</ol>
	<?php endif; ?>
	<?php if ($analysis['missing']) : ?>
		<p>Loft saknas för <?php echo esc_html(implode(', ', array_map('bagpicker_quick_build_name', $analysis['missing']))); ?>. Analysen är ofullständig.</p>
	<?php endif; ?>
	<p><strong>PW till wedge:</strong> <?php echo esc_html(bagpicker_quick_build_wedge_chain($analysis['wedge_gaps'])); ?></p>
	<?php
}

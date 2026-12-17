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
			$by_loft = in_array($category, array('wedgar', 'fairwaywoods', 'hybrider'), true) && $item['loft'] !== null;
			$loft = $by_loft ? $item['loft'] : 0;
			$key = $category . ':' . ($by_loft ? ($role === 'tee' ? 'tee:' : '') . $loft : $role);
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
		static fn($item) => wp_json_encode(
			array_intersect_key($item, array_flip(array('product_id', 'variation_id', 'attributes', 'quantity', 'price_ore')))
			+ array('uses_tee' => $item['role'] === 'tee')
		),
		$cells
	))) > 1;
}

/** Match unchanged purchases first, then configurations and model replacements. */
function bagpicker_quick_build_changes($before, $after) {
	$changes = array();
	$matchers = array(
		static fn($a, $b) => $a['product_id'] === $b['product_id'] && $a['variation_id'] === $b['variation_id'],
		static fn($a, $b) => $a['product_id'] === $b['product_id'] && $a['role'] === $b['role'],
		static fn($a, $b) => $a['product_id'] === $b['product_id'],
		static fn($a, $b) => $a['category'] === $b['category'] && $a['role'] === $b['role'],
		static fn($a, $b) => $a['category'] === $b['category'] && ($a['role'] === 'tee') === ($b['role'] === 'tee'),
		static fn($a, $b) => $a['role'] === $b['role'] && in_array($a['role'], array('tee', 'long', 'extra_long'), true),
	);
	foreach ($matchers as $index => $matches) {
		foreach ($before as $old_key => $old) {
			foreach ($after as $new_key => $new) {
				if (!$matches($old, $new)) {
					continue;
				}
				if ($index > 0 || $old['price_ore'] !== $new['price_ore'] || $old['club_count'] !== $new['club_count']) {
					$changes[] = array($old, $new);
				}
				unset($before[$old_key], $after[$new_key]);
				break;
			}
		}
	}
	foreach ($before as $old) {
		$changes[] = array($old, null);
	}
	foreach ($after as $new) {
		$changes[] = array(null, $new);
	}
	return $changes;
}

function bagpicker_quick_build_change_label($old, $new) {
	$item = $new ?? $old;
	$name = bagpicker_quick_build_name($item['name']);
	$spec = bagpicker_quick_build_spec($item);
	$description = $name . ($spec ? ' · ' . $spec : '');
	if (!$old || !$new) {
		$type = match ($item['category']) {
			'golfbagar' => $new ? 'Tillagd golfbag' : 'Borttagen golfbag',
			'jarnset' => $new ? 'Tillagt järnset' : 'Borttaget järnset',
			default => $new ? 'Tillagd klubb' : 'Borttagen klubb',
		};
		return $type . ': ' . $description;
	}
	if ($old['product_id'] !== $new['product_id']) {
		return 'Bytt modell: ' . bagpicker_quick_build_name($old['name']) . ' → ' . $description;
	}
	$loft_attribute = array('attribute_pa_loft' => true);
	if ($new['category'] === 'drivers' && $old['loft'] !== null && $new['loft'] !== null && $old['loft'] != $new['loft']
		&& array_diff_key($old['attributes'], $loft_attribute) === array_diff_key($new['attributes'], $loft_attribute)) {
		return 'Ändrat driverloft: ' . bagpicker_product_loft_label($old['loft']) . ' → ' . bagpicker_product_loft_label($new['loft']);
	}
	$old_spec = bagpicker_quick_build_spec($old);
	if ($old_spec !== $spec || $old['variation_id'] !== $new['variation_id']) {
		if ($old_spec === $spec) {
			$old_spec = $old['configuration'] ?? '';
			$spec = $new['configuration'] ?? '';
		}
		return 'Ändrat utförande: ' . $name . ($old_spec && $spec && $old_spec !== $spec ? ' · ' . $old_spec . ' → ' . $spec : '');
	}
	return 'Prisändring: ' . $description;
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

function bagpicker_quick_build_club_count($count) {
	?>
	<div class="quick-build__club-count">
		<strong><?php echo esc_html(sprintf('%d av 14 klubbor', $count)); ?></strong>
		<span class="quick-build__club-slots" aria-hidden="true">
			<?php for ($slot = 1; $slot <= 14; $slot++) : ?>
				<span<?php echo $slot <= $count ? ' class="is-filled"' : ''; ?>></span>
			<?php endfor; ?>
		</span>
	</div>
	<?php
}

function bagpicker_quick_build_completion_message($completion) {
	if ($completion['status'] === 'budget') {
		return sprintf('Inom din budget ryms upp till %d klubbor. Den billigaste passande uppsättningen med 14 klubbor kostar %s.',
			$completion['club_count'], bagpicker_quick_build_price($completion['minimum_ore']));
	}
	if ($completion['status'] === 'preference') {
		return sprintf('Med järn som passar din spelarprofil kan vi sätta ihop %d användbara klubbor. En uppsättning med 14 kräver ett annat slags järnset.',
			$completion['club_count']);
	}
	if ($completion['status'] === 'catalog') {
		return sprintf('Med de köpbara järnseten, långa klubborna och wedgarna i din fattning går det att kombinera upp till %d klubbor med användbara klubbval.%s',
			$completion['club_count'], $completion['stock_limited'] ? ' Vissa utföranden har begränsat lager.' : '');
	}
	return '';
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
				$previous = $analysis['clubs'][$i - 1]['category'] ?? '';
				$category = $club['category'] ?? '';
				$long_categories = array('fairwaywoods', 'hybrider');
				$close_long_clubs = $gap !== null && ($gap < 2 || ($gap < 3 && in_array('hybrider', array($previous, $category), true)))
					&& array_intersect($long_categories, array($previous, $category))
					&& !array_diff(array($previous, $category), array('fairwaywoods', 'hybrider', 'jarnset'));
				?>
				<li>
					<span><?php echo esc_html(bagpicker_quick_build_name($club['name'])); ?></span>
					<span class="quick-build__loft-value"><?php echo esc_html(bagpicker_product_loft_label($club['loft'])); ?><?php if ($gap !== null) : ?>
						<small><?php
							$label = $gap == 0 ? 'möjligt överlapp' : '+' . bagpicker_product_loft_label($gap) . ' från föregående';
							if ($close_long_clubs) {
								bagpicker_context_help($label, 'Klubborna ligger nära varandra i nominellt loft. Klubbtyp och bollträff påverkar hur långt du slår med dem.');
							} else {
								echo esc_html($label);
							}
						?></small>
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

/** One entry per physical club; the iron set remains a single cart line. */
function bagpicker_quick_build_physical_clubs($recommendation) {
	$clubs = array();
	$labels = array('drivers' => 'D', 'fairwaywoods' => 'FW', 'hybrider' => 'H', 'wedgar' => 'Wedge', 'putters' => 'P');
	$categories = bagpicker_quick_build_categories();
	foreach (bagpicker_quick_build_equipment_rows(array($recommendation)) as $row) {
		$item = $row['cells'][0];
		$category = $item['category'];
		if ($category === 'golfbagar') {
			continue;
		}
		$name = bagpicker_quick_build_name($item['name']);
		if ($item['set_clubs']) {
			foreach ($item['set_clubs'] as $iron) {
				$clubs[] = array(
					'category' => $category,
					'label' => $iron['club'],
					'name' => ($iron['club'] === 'PW' ? 'Pitching wedge' : 'Järn ' . $iron['club']) . ' · ' . $name,
					'key' => array($item['product_id'], $item['handedness'], $iron['club'], $iron['loft']),
				);
			}
			continue;
		}
		$label = $labels[$category];
		$number = strtoupper($item['attributes']['attribute_pa_club-number'] ?? '');
		if ($number === '' && in_array($category, array('fairwaywoods', 'hybrider'), true) && $item['variation_id']) {
			// Some catalogue variations document the number in metadata, outside the buying attributes.
			$unit = wc_get_product($item['variation_id']);
			if ($unit instanceof WC_Product_Variation && $unit->get_parent_id() === $item['product_id']
				&& $unit->get_variation_attributes() === $item['attributes']) {
				$number = strtoupper((string) $unit->get_meta('_bagpicker_club_number'));
			}
		}
		if (($category === 'fairwaywoods' && preg_match('/^[1-9][0-9]?W$/D', $number))
			|| ($category === 'hybrider' && preg_match('/^[1-9][0-9]?H$/D', $number))) {
			$label = $number;
		} elseif ($category === 'wedgar' && $item['loft'] !== null) {
			$label = bagpicker_product_loft_label($item['loft']);
		}
		$clubs[] = array(
			'category' => $category,
			'label' => $label,
			'name' => ($category === 'wedgar' ? 'Wedge' : $categories[$category]) . ' · ' . $name,
			'key' => array($item['product_id'], $item['variation_id']),
		);
	}
	return $clubs;
}

function bagpicker_quick_build_club_symbols() {
	?>
	<svg class="quick-build__club-symbols" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
		<defs>
			<path id="qb-shaft" d="M37 5 20 46" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
			<path id="qb-grip" d="M37 5l-4.5 11" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round"/>
		</defs>
		<symbol id="qb-club-drivers" viewBox="0 0 46 62">
			<use href="#qb-shaft"/><use href="#qb-grip"/>
			<path d="M20 43c-4-2-12 0-15 4-4 5-1 10 5 11 7 2 15-2 16-6 1-3-1-7-6-9Z" fill="currentColor"/>
		</symbol>
		<symbol id="qb-club-fairwaywoods" viewBox="0 0 46 62">
			<use href="#qb-shaft"/><use href="#qb-grip"/>
			<path d="M20 45c-5-1-14 3-16 7-1 3 2 6 8 6 6 0 13-3 13-7 0-3-2-5-5-6Z" fill="currentColor"/>
		</symbol>
		<symbol id="qb-club-hybrider" viewBox="0 0 46 62">
			<use href="#qb-shaft"/><use href="#qb-grip"/>
			<path d="M20 45c-4 0-10 2-14 5-2 2-2 6 1 7 5 2 13-1 17-4l-1-5Z" fill="currentColor"/>
		</symbol>
		<symbol id="qb-club-jarnset" viewBox="0 0 46 62">
			<use href="#qb-shaft"/><use href="#qb-grip"/>
			<path d="m19 45 4 2-2 5-12 6c-3 1-6-1-6-4l1-5Z" fill="currentColor"/>
		</symbol>
		<symbol id="qb-club-wedgar" viewBox="0 0 46 62">
			<use href="#qb-shaft"/><use href="#qb-grip"/>
			<path d="m19 46 4 1-2 6-12 6c-4 0-6-3-6-7l2-7Z" fill="currentColor"/>
		</symbol>
		<symbol id="qb-club-putters" viewBox="0 0 46 62">
			<use href="#qb-shaft"/><use href="#qb-grip"/>
			<path d="m20 44 2 2-1 6 5 2-1 4H4v-5l11-2 2-5Z" fill="currentColor"/>
		</symbol>
	</svg>
	<?php
}

function bagpicker_quick_build_club_icon($category) {
	printf('<svg class="quick-build__club-icon" viewBox="0 0 46 62" aria-hidden="true" focusable="false"><use href="#qb-club-%s"/></svg>', esc_attr($category));
}

/** Supplementary text shared by Quick Build and other equipment views. */
function bagpicker_context_help($label, $description, $accessible_label = '') {
	$id = wp_unique_id('bp-help-');
	?>
	<span class="context-help" data-context-help>
		<button class="context-help__trigger" type="button" aria-describedby="<?php echo esc_attr($id); ?>"<?php if ($accessible_label) : ?> aria-label="<?php echo esc_attr($accessible_label); ?>"<?php endif; ?>><?php echo esc_html($label); ?></button>
		<span class="context-help__popup" id="<?php echo esc_attr($id); ?>" role="tooltip" hidden><?php echo esc_html($description); ?></span>
	</span>
	<?php
}

function bagpicker_quick_build_card_difference($baseline, $recommendation, $categories) {
	$differences = array();
	foreach (bagpicker_quick_build_changes($baseline['items'], $recommendation['items']) as [$old, $new]) {
		$item = $new ?? $old;
		if ($item['category'] === 'golfbagar') {
			continue;
		}
		if ($item['category'] === 'jarnset') {
			$club_count = ($new['club_count'] ?? 0) - ($old['club_count'] ?? 0);
			$differences[] = match (true) {
				!$new => 'Utan järnset',
				$old && $old['product_id'] !== $new['product_id'] => 'Annat järnset',
				$club_count === 1 => 'Ett extra järn',
				$club_count > 1 => sprintf('%d extra järn', $club_count),
				$club_count < 0 => 'Färre järn',
				default => 'Annat järnset',
			};
		} else {
			$category = $item['category'] === 'wedgar' ? 'Wedge' : $categories[$item['category']];
			$loft = $item['loft'] !== null && $item['category'] !== 'putters' ? ' ' . bagpicker_product_loft_label($item['loft']) : '';
			$differences[] = match (true) {
				!$new => 'Utan ' . strtolower($category),
				!$old => 'Extra ' . strtolower($category) . $loft,
				$old['product_id'] !== $new['product_id'] => 'Bytt ' . strtolower($category),
				default => 'Ändrat utförande' . $loft,
			};
		}
	}
	return $differences ? implode(' · ', array_slice($differences, 0, 2)) : 'Annan golfbag';
}

function bagpicker_quick_build_render_wedge_scale($gaps) {
	if (!$gaps) {
		echo '<p>Loftuppgifter saknas för wedgarnas steg.</p>';
		return;
	}
	$marker = static function ($club) {
		$short = array('irons' => 'PW', 'wedges' => 'SW')[$club['role']] ?? 'Wedge';
		$long = array('PW' => 'Pitching wedge', 'SW' => 'Sandwedge')[$short] ?? 'Wedge';
		?>
		<span class="quick-build__wedge-marker">
			<span aria-hidden="true"><?php echo esc_html($short); ?></span><span class="screen-reader-text"><?php echo esc_html($long); ?></span>
			<strong><?php echo esc_html(bagpicker_product_loft_label($club['loft'])); ?></strong>
		</span>
		<?php
	};
	?>
	<div class="quick-build__wedge-chain">
		<?php $marker($gaps[0]['from']); ?>
		<?php foreach ($gaps as $gap) :
			$value = bagpicker_product_loft_label($gap['gap']);
			$description = match (true) {
				$gap['gap'] == 0 => 'Klubborna har samma märkta loft. De kan ändå användas på olika sätt.',
				$gap['status'] === 'within_reference' => 'Det här steget ligger inom riktvärdet 4–6°. Slaglängden påverkas också av bollträffen.',
				$gap['status'] === 'large' => 'Steget är större än riktvärdet 4–6°. En extra wedge kan ge fler val för korta slag.',
				$gap['status'] === 'small' => 'Steget är mindre än riktvärdet 4–6°. Klubborna kan ändå fylla olika roller.',
				default => 'Loft är vinkeln på klubbans slagyta.',
			};
			?>
			<span class="quick-build__wedge-step <?php echo $gap['status'] === 'within_reference' ? 'is-within' : 'is-outside'; ?>">
				<?php bagpicker_context_help($value, $description, $value . ' mellan klubborna'); ?>
			</span>
			<?php $marker($gap['to']); ?>
		<?php endforeach; ?>
	</div>
	<?php
}

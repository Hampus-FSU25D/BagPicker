<?php

if (!defined('ABSPATH')) {
	exit;
}

require_once __DIR__ . '/quick-build-catalog.php';
require_once __DIR__ . '/recommendation-log.php';
require_once __DIR__ . '/quick-build-cart.php';

const BAGPICKER_QUICK_BUILD_RULES = '1.0.0';

/**
 * Entry point for the future Quick Build interface. Budget is in SEK, results are in öre.
 * Input keys: budget, handicap (null for a beginner), handedness (right/left),
 * preference (forgiving/balanced/control), include_bag and bag_type (carry/stand/cart).
 */
function bagpicker_quick_build(array $request, $recommendation_id = null) {
	[$input, $errors] = bagpicker_quick_build_input($request);
	$result = array(
		'rule_version' => BAGPICKER_QUICK_BUILD_RULES,
		'status' => 'invalid_input',
		'minimum_ore' => null,
		'minimum_driver_ore' => null,
		'recommendations' => array(),
		'failures' => $errors,
	);
	$audit = array();
	if (!$errors && function_exists('wc_get_products') && get_woocommerce_currency() === 'SEK') {
		[$catalog, $audit] = bagpicker_quick_build_catalog($input);
		$result = array_replace($result, bagpicker_quick_build_search($input, $catalog));
	} elseif (!$errors) {
		$result['status'] = 'catalog_unavailable';
		$result['failures']['catalog'] = 'En WooCommerce-katalog i SEK behövs för att skapa ett förslag.';
	}
	$logged = bagpicker_log_event('quick_build', array('recommendation_id' => $recommendation_id, 'input' => $input, 'catalog' => $audit, 'result' => $result));
	if (is_wp_error($logged)) {
		$result['warnings'][] = 'Rekommendationsloggen kunde inte sparas.';
	}
	return $result;
}

function bagpicker_quick_build_ore($value) {
	if ((!is_string($value) && !is_int($value) && !is_float($value))
		|| !preg_match('/^([0-9]{1,9})(?:[,.]([0-9]{1,2}))?$/D', trim((string) $value), $matches)) {
		return null;
	}
	return 100 * (int) $matches[1] + (int) str_pad($matches[2] ?? '', 2, '0');
}

function bagpicker_quick_build_input($request) {
	$errors = array();
	$budget = bagpicker_quick_build_ore($request['budget'] ?? null);
	if (!$budget) {
		$errors['budget'] = 'Ange en positiv budget i SEK med högst två decimaler.';
	}
	$raw_hcp = $request['handicap'] ?? null;
	$hcp = null;
	if ($raw_hcp !== null && $raw_hcp !== '') {
		$value = is_string($raw_hcp) || is_int($raw_hcp) || is_float($raw_hcp) ? trim((string) $raw_hcp) : '';
		if (!preg_match('/^[+-]?[0-9]+(?:[,.][0-9]+)?$/D', $value)) {
			$errors['handicap'] = 'Ange ett handicap, till exempel 23,5 eller +2,0, eller lämna fältet tomt.';
		} else {
			$hcp = (float) str_replace(',', '.', $value);
			$hcp = $value[0] === '+' ? -$hcp : $hcp;
			if (!is_finite($hcp) || $hcp > 54) {
				$errors['handicap'] = 'Handicap måste vara ett ändligt värde på högst 54.';
				$hcp = null;
			}
		}
	}
	$hand = $request['handedness'] ?? null;
	if (!in_array($hand, array('right', 'left'), true)) {
		$errors['handedness'] = 'Välj höger- eller vänsterfattning.';
	}
	$preference = $request['preference'] ?? 'balanced';
	if (!in_array($preference, array('forgiving', 'balanced', 'control'), true)) {
		$errors['preference'] = 'Välj förlåtande, balanserad eller kontroll.';
	}
	$bag = $request['include_bag'] ?? false;
	if (!in_array($bag, array(true, false, 1, 0, '1', '0'), true)) {
		$errors['include_bag'] = 'Ange om en fysisk bag ska ingå.';
	}
	$bag_type = $request['bag_type'] ?? '';
	if (!in_array($bag_type, array('', 'carry', 'stand', 'cart'), true)) {
		$errors['bag_type'] = 'Välj bärbag, ståbag eller vagnbag.';
	}
	$include_bag = !isset($errors['include_bag']) && (bool) $bag;
	return array(array(
		'budget_ore' => $budget,
		'handicap' => $hcp,
		'group' => $hcp === null || $hcp > 36 ? 'over_36' : ($hcp > 18 ? 'over_18' : ($hcp > 9 ? 'over_9' : 'up_to_9')),
		'handedness' => isset($errors['handedness']) ? null : $hand,
		'preference' => isset($errors['preference']) ? null : $preference,
		'include_bag' => $include_bag,
		'bag_type' => $include_bag && !isset($errors['bag_type']) && $bag_type !== '' ? $bag_type : null,
	), $errors);
}

function bagpicker_quick_build_rules($group) {
	// Approved project heuristics from research.md section 13 and the Phase 8B brief.
	return array(
		'over_36' => array(array('sgi', 'gi'), array(20, 15, 40, 15, 10)),
		'over_18' => array(array('gi', 'sgi'), array(22, 15, 38, 15, 10)),
		'over_9' => array(array('gi', 'players_distance'), array(24, 16, 34, 16, 10)),
		'up_to_9' => array(array('players_distance', 'players'), array(25, 15, 33, 17, 10)),
	)[$group];
}

function bagpicker_quick_build_search($input, $catalog) {
	$long_clubs = array_merge($catalog['fairwaywoods'], $catalog['hybrider']);
	$tee_clubs = array_merge($catalog['drivers'], $long_clubs);
	$irons = array_values(array_filter($catalog['jarnset'], static fn($item) => $item['club_count'] <= 10));
	$sand = array_values(array_filter($catalog['wedgar'], static fn($item) => $item['wedge_role'] === 'sand'));
	$putter = $catalog['putters'][0] ?? null;
	$bags = $input['include_bag'] ? array_slice($catalog['golfbagar'], 0, 1) : array(null);
	if ($input['bag_type']) {
		$matching = array_values(array_filter($catalog['golfbagar'], static fn($item) => $item['bag_type'] === $input['bag_type']));
		if ($matching && $matching[0] !== ($bags[0] ?? null)) {
			$bags[] = $matching[0];
		}
	}
	$minimum = $driver_minimum = $best = $best_key = null;
	$failures = array();
	foreach (array(
		'tee' => array($tee_clubs, 'Det saknas en lämplig tee-klubba i vald fattning.'),
		'long' => array($long_clubs, 'Det saknas en separat fairwaywood eller hybrid i vald fattning.'),
		'irons' => array($irons, 'Det saknas ett järnset med verifierat innehåll som ryms inom 14 klubbor.'),
		'wedges' => array($sand, 'Det saknas en dokumenterad sandwedge i vald fattning.'),
		'putter' => array($putter, 'Det saknas en köpbar putter i vald fattning.'),
		'bag' => array($bags, 'Det saknas en köpbar fysisk golfbag.'),
	) as $role => [$available, $message]) {
		if (!$available) {
			$failures[$role] = $message;
		}
	}
	if (!$failures) {
		[$preferred, $weights] = bagpicker_quick_build_rules($input['group']);
		foreach ($tee_clubs as $tee) {
			foreach ($long_clubs as $long) {
				if (!bagpicker_quick_build_tee_pair($tee, $long)) {
					continue;
				}
				$fixed = $tee['price_ore'] + $long['price_ore'] + $putter['price_ore'];
				// Independent cheapest role choices prove both floors even when the user's budget is too low.
				$floor = $fixed + $irons[0]['price_ore'] + $sand[0]['price_ore'] + ($bags[0]['price_ore'] ?? 0);
				$minimum = min($minimum ?? $floor, $floor);
				if ($tee['category'] === 'drivers') {
					$driver_minimum = min($driver_minimum ?? $floor, $floor);
				}
				if ($floor > $input['budget_ore']) {
					continue;
				}
				foreach ($irons as $iron) {
					if ($fixed + $iron['price_ore'] + $sand[0]['price_ore'] + ($bags[0]['price_ore'] ?? 0) > $input['budget_ore']) {
						break;
					}
					foreach ($bags as $bag) {
						$cost = $fixed + $iron['price_ore'] + $sand[0]['price_ore'] + ($bag['price_ore'] ?? 0);
						if ($cost > $input['budget_ore']) {
							continue;
						}
						$items = array('tee' => $tee, 'long' => $long, 'irons' => $iron, 'wedges' => $sand[0], 'putter' => $putter);
						if ($bag) {
							$items['bag'] = $bag;
						}
						$key = bagpicker_quick_build_rank($items, $input, $preferred, $weights, $cost);
						if ($best_key === null || $key < $best_key) {
							$best = $items;
							$best_key = $key;
						}
					}
				}
			}
		}
	}
	$status = 'ok';
	$recommendations = array();
	$strategies = array();
	if ($best) {
		[$recommendations, $strategies] = bagpicker_quick_build_strategies($best, $input, $catalog, $weights);
	} elseif ($minimum !== null) {
		$status = 'insufficient_budget';
		$failures['budget'] = 'Budgeten räcker inte till en komplett utrustningsuppsättning.';
	} else {
		$status = 'missing_equipment';
		if (!$failures) {
			$failures['tee_pair'] = 'Sortimentet saknar en lämplig kombination av tee-klubba och separat lång klubba.';
		}
	}
	return array(
		'status' => $status,
		'profile' => $input,
		'minimum_ore' => $minimum,
		'minimum_driver_ore' => $driver_minimum,
		'recommendations' => $recommendations,
		'strategies' => $strategies,
		'failures' => $failures,
	);
}

function bagpicker_quick_build_tee_pair($tee, $long) {
	if ($tee['category'] === 'drivers') {
		return true;
	}
	// Different club types can serve distinct roles at the same nominal loft.
	// Two versions of the same club type need different lofts for these roles.
	return $tee['loft'] !== null && $long['loft'] !== null
		&& ($tee['category'] !== $long['category'] || $tee['loft'] !== $long['loft'])
		&& bagpicker_quick_build_stock_fits(array($tee, $long));
}

function bagpicker_quick_build_rank($items, $input, $preferred, $weights, $cost) {
	$type = $items['irons']['iron_type'];
	$hcp_order = array_search($type, $preferred, true);
	$tee = $items['tee'];
	$bag_match = $input['bag_type'] && ($items['bag']['bag_type'] ?? null) === $input['bag_type'];
	return array(
		array('drivers' => 0, 'fairwaywoods' => 1, 'hybrider' => 2)[$tee['category']],
		-(int) bagpicker_quick_build_iron_matches($type, $input['preference']),
		$hcp_order === false ? count($preferred) : $hcp_order,
		-(int) $bag_match,
		-(int) ($input['preference'] !== 'control' && in_array('allround_forgiving', $tee['head_profiles'], true)),
		$cost,
		(int) ($tee['category'] !== 'drivers' && $tee['loft'] >= $items['long']['loft']),
		bagpicker_quick_build_allocation_distance($items, $input, $weights),
		bagpicker_quick_build_ids($items),
	);
}

function bagpicker_quick_build_iron_matches($type, $preference) {
	$classes = array('forgiving' => array('sgi', 'gi'), 'control' => array('players', 'players_distance'), 'balanced' => array());
	return in_array($type, $classes[$preference], true);
}

function bagpicker_quick_build_ids($items) {
	return array_values(array_map(static fn($item) => $item['variation_id'] ?? $item['product_id'], $items));
}

function bagpicker_quick_build_spend($items) {
	$spend = array_fill_keys(array('tee', 'long', 'irons', 'wedges', 'putter', 'bag'), 0);
	foreach ($items as $role => $item) {
		$spend[$role === 'extra_wedge' ? 'wedges' : $role] += $item['price_ore'];
	}
	return $spend;
}

function bagpicker_quick_build_allocation_distance($items, $input, $weights) {
	$spend = bagpicker_quick_build_spend($items);
	$equipment = $input['budget_ore'] - $spend['bag'];
	unset($spend['bag']);
	return array_sum(array_map(static fn($actual, $weight) => abs(100 * $actual - $equipment * $weight), $spend, $weights));
}

function bagpicker_quick_build_strategies($baseline, $input, $catalog, $base_weights) {
	$results = $strategies = $seen = array();
	$labels = array('balanced' => 'Balanserad', 'iron_focused' => 'Järnspelsfokus', 'short_game_focused' => 'Närspelsfokus');
	foreach (array('balanced' => array(0, 0, 0, 0, 0), 'iron_focused' => array(-4, -3, 8, -1, 0), 'short_game_focused' => array(-4, -2, -4, 7, 3)) as $strategy => $change) {
		$weights = array_map(static fn($base, $delta) => $base + $delta, $base_weights, $change);
		[$items, $reason] = bagpicker_quick_build_upgrade($baseline, $catalog, $input, $strategy, $weights);
		$identity = bagpicker_quick_build_ids($items);
		sort($identity, SORT_NUMERIC);
		$key = implode(',', $identity);
		$allocation = array_combine(array('tee', 'long', 'irons', 'wedges', 'putter'), $weights);
		$duplicate = $seen[$key] ?? null;
		$strategies[$strategy] = array('label' => $labels[$strategy], 'weights_percent' => $allocation, 'duplicate_of' => $duplicate, 'decision' => $reason);
		if ($duplicate === null) {
			$seen[$key] = $strategy;
			$results[] = bagpicker_quick_build_result($items, $input, $strategy, $labels[$strategy], $allocation, $reason);
		}
	}
	return array($results, $strategies);
}

function bagpicker_quick_build_upgrade($base, $catalog, $input, $strategy, $weights) {
	$best = $base;
	$best_key = null;
	if ($strategy === 'iron_focused') {
		$iron = $base['irons'];
		$original = array_column($iron['set_clubs'], 'loft', 'club');
		foreach ($catalog['jarnset'] as $candidate) {
			$expanded = array_column($candidate['set_clubs'], 'loft', 'club');
			if ($candidate['product_id'] !== $iron['product_id'] || $candidate['iron_type'] !== $iron['iron_type']
				|| count($expanded) <= count($original) || array_diff_assoc($original, $expanded)) {
				continue;
			}
			$items = array_replace($base, array('irons' => $candidate));
			if (!bagpicker_quick_build_fits($items, $input)) {
				continue;
			}
			$key = array($candidate['club_count'], $candidate['price_ore'], bagpicker_quick_build_allocation_distance($items, $input, $weights), bagpicker_quick_build_ids($items));
			if ($best_key === null || $key < $best_key) {
				$best = $items;
				$best_key = $key;
			}
		}
		return array($best, $best_key === null ? 'Inget större dokumenterat utförande av järnsetet ryms.' : 'Ett större utförande av samma järnset ger ytterligare klubbval för inspel.');
	}
	if ($strategy === 'short_game_focused') {
		$pw = array_column($base['irons']['set_clubs'], 'loft', 'club')['PW'] ?? null;
		$sw = $base['wedges']['loft'];
		foreach ($catalog['wedgar'] as $wedge) {
			$loft = $wedge['loft'];
			if ($pw === null || $sw === null || $loft === null || $sw - $pw <= 6 || $loft - $pw < 4 || $sw - $loft < 4) {
				continue;
			}
			$items = $base + array('extra_wedge' => $wedge);
			if (!bagpicker_quick_build_fits($items, $input)) {
				continue;
			}
			$key = array(max($loft - $pw, $sw - $loft), $wedge['price_ore'], bagpicker_quick_build_allocation_distance($items, $input, $weights), bagpicker_quick_build_ids($items));
			if ($best_key === null || $key < $best_key) {
				$best = $items;
				$best_key = $key;
			}
		}
		return array($best, $best_key === null ? 'Ingen extra wedge inom budgeten delar det nominella gapet på ett meningsfullt sätt.' : 'En extra wedge delar det stora nominella loftgapet mellan pitching wedge och sandwedge.');
	}
	return array($base, 'Uppställningen använder de obligatoriska rollerna och det billigare valet vid likvärdig matchning.');
}

function bagpicker_quick_build_fits($items, $input) {
	return array_sum(array_column($items, 'price_ore')) <= $input['budget_ore']
		&& array_sum(array_column($items, 'club_count')) <= 14
		&& count(array_unique(bagpicker_quick_build_ids($items))) === count($items)
		&& bagpicker_quick_build_stock_fits($items);
}

function bagpicker_quick_build_stock_fits($items) {
	$used = array();
	foreach ($items as $item) {
		$pool = $item['stock_pool'];
		if ($pool !== null) {
			$used[$pool] = ($used[$pool] ?? 0) + $item['quantity'];
			if ($used[$pool] > $item['available_quantity']) {
				return false;
			}
		}
	}
	return true;
}

function bagpicker_quick_build_result($items, $input, $strategy, $label, $weights, $reason) {
	$spend = bagpicker_quick_build_spend($items);
	$total = array_sum($spend);
	$club_budget = $input['budget_ore'] - $spend['bag'];
	$loft = bagpicker_quick_build_loft($items);
	$reasons = array($reason);
	$warnings = $loft['warnings'];
	$iron = $items['irons']['iron_type'];
	if ($iron !== null) {
		[$preferred] = bagpicker_quick_build_rules($input['group']);
		$class = bagpicker_iron_types()[$iron];
		if (bagpicker_quick_build_iron_matches($iron, $input['preference'])) {
			$reasons[] = 'Järnklassen ' . $class . ' matchar din uttryckliga utrustningspreferens.';
		} elseif (in_array($iron, $preferred, true)) {
			$reasons[] = 'Järnklassen ' . $class . ' är en av de prioriterade klasserna för din handicapgrupp.';
		} else {
			$reasons[] = 'Järnsetet i klassen ' . $class . ' uppfyller kraven för utrustning och budget.';
		}
	} else {
		$warnings[] = 'Järnklassificering saknas för det valda setet.';
	}
	$reasons[] = 'Sandwedgens roll stöds av den angivna specifikationskällan.';
	if ($items['tee']['category'] !== 'drivers') {
		$reasons[] = 'En lång klubba med dokumenterat loft fyller tee-rollen eftersom en komplett uppsättning med driver inte ryms i budgeten eller saknas i sortimentet.';
	}
	if (isset($items['bag'])) {
		$reasons[] = 'Golfbagens faktiska pris är avdraget före fördelningen av klubbbudgeten.';
		if ($input['bag_type'] && $items['bag']['bag_type'] !== $input['bag_type']) {
			$warnings[] = 'Den önskade bagtypen kunde inte kombineras med alla obligatoriska klubbor inom budgeten.';
		}
		if (10 * $spend['bag'] > $input['budget_ore']) {
			$warnings[] = 'Golfbagen kostar mer än det mjuka riktvärdet på 10 procent.';
		}
	}
	foreach ($items as $role => &$item) {
		$item['role'] = $role;
		unset($item['stock_pool'], $item['available_quantity']);
	}
	unset($item);
	return array(
		'strategy' => $strategy,
		'label' => $label,
		'items' => array_values($items),
		'total_ore' => $total,
		'remaining_ore' => $input['budget_ore'] - $total,
		'actual_allocation_ore' => $spend,
		'budget_weights_percent' => $weights,
		'budget_targets_ore' => array_map(static fn($weight) => (int) round($club_budget * $weight / 100), $weights),
		'club_budget_ore' => $club_budget,
		'club_count' => array_sum(array_column($items, 'club_count')),
		'iron_type' => $iron,
		'loft_analysis' => $loft,
		'reasons' => $reasons,
		'warnings' => $warnings,
	);
}

function bagpicker_quick_build_loft($items) {
	$clubs = $missing = $warnings = $gaps = $wedges = array();
	$pitching = null;
	foreach ($items as $role => $item) {
		if (in_array($role, array('putter', 'bag'), true)) {
			continue;
		}
		$rows = $role === 'irons' ? $item['set_clubs'] : array(array('club' => '', 'loft' => $item['loft']));
		foreach ($rows as $row) {
			$label = trim($item['name'] . ' ' . $row['club']);
			if ($row['loft'] === null) {
				$missing[] = $label;
				continue;
			}
			$club = array('name' => $label, 'loft' => $row['loft'], 'role' => $role);
			$clubs[] = $club;
			if ($role === 'irons' && strtoupper($row['club']) === 'PW') {
				$pitching = $club;
			} elseif (in_array($role, array('wedges', 'extra_wedge'), true)) {
				$wedges[] = $club;
			}
		}
	}
	usort($clubs, static fn($a, $b) => $a['loft'] <=> $b['loft']);
	foreach ($clubs as $i => $club) {
		if ($i === 0) {
			continue;
		}
		$previous = $clubs[$i - 1];
		$gap = round($club['loft'] - $previous['loft'], 2);
		$gaps[] = array('from' => $previous['name'], 'to' => $club['name'], 'gap' => $gap);
		if ($gap == 0) {
			$warnings[] = sprintf('%s och %s har samma nominella loft. Det kan innebära överlapp.', $previous['name'], $club['name']);
		}
	}
	$wedge_gaps = array();
	if ($wedges && !$pitching) {
		$warnings[] = 'Pitching wedge med känt loft saknas. Wedgekedjan kan inte bedömas.';
	}
	if ($pitching) {
		usort($wedges, static fn($a, $b) => $a['loft'] <=> $b['loft']);
		foreach ($wedges as $wedge) {
			$gap = round($wedge['loft'] - $pitching['loft'], 2);
			$status = $gap < 4 ? 'small' : ($gap > 6 ? 'large' : 'within_reference');
			$wedge_gaps[] = array('from' => $pitching, 'to' => $wedge, 'gap' => $gap, 'status' => $status);
			if ($status !== 'within_reference') {
				$warnings[] = sprintf('Loftgapet mellan %s och %s är %s°. Referensen för wedgar är 4–6°.',
					$pitching['name'], $wedge['name'], str_replace('.', ',', (string) $gap));
			}
			$pitching = $wedge;
		}
	}
	foreach ($missing as $label) {
		$warnings[] = sprintf('Loft saknas för %s. Loftanalysen är ofullständig.', $label);
	}
	return array('clubs' => $clubs, 'gaps' => $gaps, 'wedge_gaps' => $wedge_gaps, 'missing' => $missing, 'warnings' => $warnings);
}

<?php

if (!defined('ABSPATH')) {
	exit;
}

require_once __DIR__ . '/quick-build-catalog.php';
require_once __DIR__ . '/recommendation-log.php';
require_once __DIR__ . '/quick-build-cart.php';

const BAGPICKER_QUICK_BUILD_RULES = '1.3.0';

function bagpicker_quick_build_strategies() {
	return array('value' => 'Prisvärd', 'balanced' => 'Balanserad', 'complete' => 'Komplett');
}

/**
 * Entry point for the Quick Build interface. Budget is in SEK, results are in öre.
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
		$result = array_replace($result, bagpicker_quick_build_search($input, $catalog, $audit));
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

function bagpicker_quick_build_search($input, $catalog, $audit = array()) {
	$long_clubs = array_merge($catalog['fairwaywoods'], $catalog['hybrider']);
	$tee_clubs = array_merge($catalog['drivers'], $long_clubs);
	$irons = array_values(array_filter($catalog['jarnset'], static fn($item) => $item['club_count'] <= 10));
	$sand = array_values(array_filter($catalog['wedgar'], static fn($item) => $item['wedge_role'] === 'sand'));
	// Putter and bag prices are not measures of suitability. Only bag type is a stated preference.
	$putter = $catalog['putters'][0] ?? null;
	$bags = $input['include_bag'] ? array_slice($catalog['golfbagar'], 0, 1) : array(null);
	if ($input['bag_type']) {
		foreach ($catalog['golfbagar'] as $bag) {
			if ($bag['bag_type'] === $input['bag_type']) {
				if ($bag !== $bags[0]) {
					$bags[] = $bag;
				}
				break;
			}
		}
	}
	$minimum = $driver_minimum = null;
	$full_minimum = array(null, null);
	$full_stock_limited = false;
	$failures = $best = array();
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
	[$preferred, $base_weights] = bagpicker_quick_build_rules($input['group']);
	$labels = bagpicker_quick_build_strategies();
	$weights = array_combine(array('tee', 'long', 'irons', 'wedges', 'putter'), $base_weights);
	$driver_feasible = false;
	if (!$failures) {
		$base_cost = $putter['price_ore'] + ($bags[0]['price_ore'] ?? 0);
		foreach ($tee_clubs as $tee) {
			foreach ($long_clubs as $long) {
				if (!bagpicker_quick_build_tee_pair($tee, $long)) {
					continue;
				}
				// Minimums are independent of the requested budget and optional equipment.
				$floor = $base_cost + $tee['price_ore'] + $long['price_ore'] + $irons[0]['price_ore'] + $sand[0]['price_ore'];
				$minimum = min($minimum ?? $floor, $floor);
				if ($tee['category'] === 'drivers') {
					$driver_minimum = min($driver_minimum ?? $floor, $floor);
				}
			}
		}
		if ($minimum !== null && $minimum <= $input['budget_ore']) {
			$driver_feasible = $driver_minimum !== null && $driver_minimum <= $input['budget_ore'];
			foreach ($irons as $iron) {
				$preference_match = (int) bagpicker_quick_build_iron_matches($iron['iron_type'], $input['preference']);
				$wedge_options = bagpicker_quick_build_wedge_options($iron, $sand, $catalog['wedgar']);
				foreach ($tee_clubs as $tee) {
					// Value and Balanced keep the usual driver preference. Complete can use a documented substitute to fit more clubs.
					$standard_tee = !$driver_feasible || $tee['category'] === 'drivers';
					$long_options = bagpicker_quick_build_long_options($tee, $iron, $long_clubs);
					foreach ($long_options as $long_set) {
						foreach ($wedge_options as [$short_set, $wedge_loss]) {
							$clubs = array('tee' => $tee, 'irons' => $iron, 'putter' => $putter) + $long_set + $short_set;
							$club_count = array_sum(array_column($clubs, 'club_count'));
							$club_cost = array_sum(array_column($clubs, 'price_ore'));
							if ($club_count > 14 || ($club_count < 14 && $club_cost + ($bags[0]['price_ore'] ?? 0) > $input['budget_ore'])) {
								continue;
							}
							foreach ($bags as $bag) {
								$items = $bag ? $clubs + array('bag' => $bag) : $clubs;
								$cost = $club_cost + ($bag['price_ore'] ?? 0);
								$ids = bagpicker_quick_build_ids($items);
								if (count(array_unique($ids)) !== count($items)) {
									continue;
								}
								if (!bagpicker_quick_build_stock_fits($items)) {
									$full_stock_limited = $full_stock_limited || $club_count === 14;
									continue;
								}
								if ($club_count === 14) {
									$full_minimum[$preference_match] = min($full_minimum[$preference_match] ?? $cost, $cost);
								}
								if ($cost > $input['budget_ore']) {
									continue;
								}
								$fit = bagpicker_quick_build_rank($items, $input, $preferred);
								$spend = bagpicker_quick_build_spend($items);
								$allocation = bagpicker_quick_build_allocation_overrun($spend, $input, $weights);
								$extra_long = isset($items['extra_long']);
								$keys = array(
									'complete' => array_merge(array(-$preference_match, -$club_count), $fit, array($wedge_loss, $allocation, $cost, $ids)),
								);
								if ($standard_tee) {
									$keys['balanced'] = array_merge($fit, array($wedge_loss, -(int) $extra_long,
										max(0, 100 * $cost - 95 * $input['budget_ore']), $allocation, $cost, $ids));
									if (!$extra_long && !isset($items['extra_wedge']) && !isset($items['high_wedge'])) {
										$keys['value'] = array_merge($fit, array($cost, $wedge_loss, $club_count, $ids));
									}
								}
								sort($ids, SORT_NUMERIC);
								foreach ($keys as $strategy => $key) {
									if (!isset($best[$strategy]) || $key < $best[$strategy]['key']) {
										$best[$strategy] = array('key' => $key, 'items' => $items, 'identity' => $ids, 'club_count' => $club_count, 'preference_match' => $preference_match);
									}
								}
							}
						}
					}
				}
			}
		}
	}
	$status = 'ok';
	$recommendations = $strategies = $seen = array();
	$completion = array();
	if (isset($best['complete'])) {
		$club_count = $best['complete']['club_count'];
		$full_price = $full_minimum[$best['complete']['preference_match']];
		$preference_limits_full_set = $best['complete']['preference_match'] && $full_minimum[0] !== null;
		$completion = array(
			'club_count' => $club_count,
			'status' => match (true) {
				$club_count === 14 => 'full',
				$full_price !== null => 'budget',
				$preference_limits_full_set => 'preference',
				default => 'catalog',
			},
			'minimum_ore' => $full_price,
			'stock_limited' => $full_stock_limited || !empty($audit['excluded']['out_of_stock']) || !empty($audit['excluded']['backorder']),
		);
	}
	foreach (array_intersect_key($labels, $best) as $strategy => $label) {
		$selection = $best[$strategy];
		$items = $selection['items'];
		$key = implode(',', $selection['identity']);
		$duplicate = $seen[$key] ?? null;
		// If two strategies choose the same full set, reserve that set for Komplett.
		if ($strategy !== 'complete' && $completion['status'] === 'full' && $selection['identity'] === $best['complete']['identity']) {
			$duplicate = 'complete';
		}
		$reason = match ($strategy) {
			'value' => 'Det här är ett prisvärt grundset med de viktigaste klubbvalen för din profil.',
			'complete' => 'Den här uppsättningen samlar så många användbara klubbval som budgeten och sortimentet medger, upp till 14 klubbor.',
			default => 'Den här uppsättningen ger klubbval för långa slag, inspel och närspel.',
		};
		$strategies[$strategy] = array('label' => $label, 'weights_percent' => $weights, 'duplicate_of' => $duplicate, 'decision' => $reason);
		if ($duplicate === null) {
			$seen[$key] = $strategy;
			$result = bagpicker_quick_build_result($items, $input, $strategy, $label, $weights, $reason, $driver_feasible);
			$result['budget_explanation'] = bagpicker_quick_build_budget_explanation($result, $input, $catalog, $audit);
			$recommendations[] = $result;
		}
	}
	if (!$recommendations && $minimum !== null) {
		$status = 'insufficient_budget';
		$failures['budget'] = 'Budgeten räcker inte till en komplett utrustningsuppsättning.';
	} elseif (!$recommendations) {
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
		'completion' => $completion,
		'failures' => $failures,
	);
}

/** Check long-club spacing without selecting a driver loft from nominal gaps. */
function bagpicker_quick_build_long_options($tee, $iron, $candidates) {
	$options = array();
	$iron_lofts = array_column($iron['set_clubs'], 'loft');
	$end = $iron_lofts && !in_array(null, $iron_lofts, true) ? min($iron_lofts) : null;
	$uses_driver = $tee['category'] === 'drivers';
	$start = $uses_driver ? null : $tee['loft'];
	foreach ($candidates as $index => $first) {
		if (!bagpicker_quick_build_tee_pair($tee, $first)) {
			continue;
		}
		$options[] = array('long' => $first);
		$a = $first['loft'];
		if ($a === null || $end === null || $a >= $end || (!$uses_driver && ($start === null || $a <= $start))) {
			continue;
		}
		foreach (array_slice($candidates, $index + 1) as $second) {
			$b = $second['loft'];
			if ($b === null || $b >= $end || $a == $b || (!$uses_driver && $b <= $start) || !bagpicker_quick_build_tee_pair($tee, $second)) {
				continue;
			}
			$low = min($a, $b);
			$high = max($a, $b);
			// A second distinct loft before the irons splits the step from the lower-loft long club.
			if ($uses_driver || max($low - $start, $high - $low, $end - $high) < min(max($a - $start, $end - $a), max($b - $start, $end - $b))) {
				$options[] = $a < $b ? array('long' => $first, 'extra_long' => $second) : array('long' => $second, 'extra_long' => $first);
			}
		}
	}
	return $options;
}

/** The approved 4–6° wedge reference applies only from PW through the wedges. */
function bagpicker_quick_build_wedge_options($iron, $sand_options, $wedges) {
	$pw = array_column($iron['set_clubs'], 'loft', 'club')['PW'] ?? null;
	$loss = static fn($gap) => round(max(0, 4 - $gap, $gap - 6), 2);
	$options = array();
	foreach ($sand_options as $sand) {
		$sw = $sand['loft'];
		$start = array('wedges' => $sand);
		$baseline_loss = $pw === null || $sw === null ? INF : $loss($sw - $pw);
		$chains = array(array($start, $baseline_loss));
		if (is_finite($baseline_loss) && $baseline_loss > 0) {
			foreach ($wedges as $wedge) {
				$loft = $wedge['loft'];
				if ($loft === null || $loft - $pw < 4 || $sw - $loft < 4) {
					continue;
				}
				$split_loss = $loss($loft - $pw) + $loss($sw - $loft);
				if ($split_loss < $baseline_loss) {
					$chains[] = array($start + array('extra_wedge' => $wedge), $split_loss);
				}
			}
		}
		foreach ($chains as [$chain, $wedge_loss]) {
			$options[] = array($chain, $wedge_loss);
			if ($wedge_loss === 0.0) {
				foreach ($wedges as $wedge) {
					if ($wedge['loft'] !== null && $wedge['wedge_role'] !== 'sand' && $loss($wedge['loft'] - $sw) === 0.0) {
						$options[] = array($chain + array('high_wedge' => $wedge), $wedge_loss);
					}
				}
			}
		}
	}
	return $options;
}

function bagpicker_quick_build_budget_explanation($result, $input, $catalog, $audit) {
	if (100 * $result['total_ore'] >= 80 * $input['budget_ore']) {
		return array();
	}
	$messages = array('needs_covered' => 'Förslaget täcker de viktigaste klubbvalen. Du kan behålla det som blir kvar av budgeten.');
	$limited = array();
	foreach (array('drivers' => 'driver', 'fairwaywoods' => 'fairwaywood', 'hybrider' => 'hybrid', 'jarnset' => 'järnset', 'wedgar' => 'wedgar', 'putters' => 'putter') as $category => $label) {
		if (count(array_unique(array_column($catalog[$category], 'product_id'))) <= 1) {
			$limited[] = $label;
		}
	}
	if ($limited) {
		$messages['limited_assortment'] = 'I din fattning finns högst en modell per klubbtyp bland ' . implode(', ', $limited) . ' som Quick Build kan välja.';
	}
	$items = array_column($result['items'], null, 'role');
	if (!isset($items['extra_long']) && !array_filter(
		bagpicker_quick_build_long_options($items['tee'], $items['irons'], array_merge($catalog['fairwaywoods'], $catalog['hybrider'])),
		static fn($option) => isset($option['extra_long'])
	)) {
		$messages['no_compatible_long'] = 'Med den här drivern eller utslagsklubban och järnsetet finns ingen köpbar extra lång klubba som ger tydligare loftsteg.';
	}
	$gaps = $result['loft_analysis']['wedge_gaps'];
	if (!$gaps) {
		$messages['missing_wedge_specs'] = 'Det saknas loftuppgifter för att bedöma om en extra wedge skulle passa in.';
	} elseif ($gaps[0]['status'] === 'large' && !array_filter(
		bagpicker_quick_build_wedge_options($items['irons'], array($items['wedges']), $catalog['wedgar']),
		static fn($option) => isset($option[0]['extra_wedge'])
	)) {
		$messages['no_compatible_wedge'] = 'De köpbara wedgarna har inget loft som ger användbara steg mellan din pitching wedge och sandwedge.';
	}
	if (!empty($audit['excluded']['out_of_stock']) || !empty($audit['excluded']['backorder'])) {
		$messages['stock_limited'] = 'Några utrustningsalternativ är slut i lager eller kan bara restbeställas.';
	}
	return $messages;
}


function bagpicker_quick_build_tee_pair($tee, $long) {
	if ($tee['category'] === 'drivers') {
		return true;
	}
	// Different club types can serve distinct roles at the same nominal loft.
	// Two versions of the same club type need different lofts for these roles.
	return $tee['loft'] !== null && $long['loft'] !== null
		&& ($tee['category'] !== $long['category'] || $tee['loft'] != $long['loft'])
		&& bagpicker_quick_build_stock_fits(array($tee, $long));
}

function bagpicker_quick_build_rank($items, $input, $preferred) {
	$type = $items['irons']['iron_type'];
	$hcp_order = array_search($type, $preferred, true);
	$tee = $items['tee'];
	$uses_driver = $tee['category'] === 'drivers';
	$long = $items['long'];
	$iron_lofts = array_filter(array_column($items['irons']['set_clubs'], 'loft'), static fn($loft) => $loft !== null);
	$lofts = array_filter(array_merge($iron_lofts, array_column(array_intersect_key($items,
		array_flip(array('long', 'extra_long', 'wedges', 'extra_wedge', 'high_wedge'))), 'loft'),
		$uses_driver ? array() : array($tee['loft'])), static fn($loft) => $loft !== null);
	return array(
		array('drivers' => 0, 'fairwaywoods' => 1, 'hybrider' => 2)[$tee['category']],
		-(int) bagpicker_quick_build_iron_matches($type, $input['preference']),
		$hcp_order === false ? count($preferred) : $hcp_order,
		-(int) ($input['bag_type'] && ($items['bag']['bag_type'] ?? null) === $input['bag_type']),
		-(int) ($input['preference'] !== 'control' && in_array('allround_forgiving', $tee['head_profiles'], true)),
		(int) (!$uses_driver && $tee['loft'] !== null && $long['loft'] !== null && $tee['loft'] >= $long['loft']),
		(int) ($iron_lofts && $long['loft'] !== null && $long['loft'] >= min($iron_lofts)),
		count($lofts) - count(array_unique($lofts)),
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
		$bucket = array('extra_long' => 'long', 'extra_wedge' => 'wedges', 'high_wedge' => 'wedges')[$role] ?? $role;
		$spend[$bucket] += $item['price_ore'];
	}
	return $spend;
}

function bagpicker_quick_build_allocation_overrun($spend, $input, $weights) {
	$equipment = $input['budget_ore'] - $spend['bag'];
	$overrun = 0;
	foreach ($weights as $role => $weight) {
		// Prefer a useful redistribution over overspending in several categories.
		// Being under a target never favors a higher price for otherwise equivalent gear.
		$overrun += max(0, 100 * $spend[$role] - $equipment * $weight);
	}
	return $overrun;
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

function bagpicker_quick_build_result($items, $input, $strategy, $label, $weights, $reason, $driver_feasible) {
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
	if (isset($items['extra_long'])) {
		$reasons[] = 'Två långa klubbor med olika dokumenterade loft ger fler klubbval före järnsetet.';
	}
	if (isset($items['extra_wedge'])) {
		$reasons[] = 'En extra wedge delar loftsteget mellan pitching wedge och sandwedge.';
	}
	if (isset($items['high_wedge'])) {
		$reasons[] = 'En wedge med högre loft ger ytterligare ett val nära green och fortsätter loftkedjan efter sandwedgen.';
	}
	$reasons[] = 'Sandwedgens roll stöds av den angivna specifikationskällan.';
	if ($items['tee']['category'] !== 'drivers') {
		$reasons[] = $driver_feasible
			? 'En annan utslagsklubba gör plats för fler användbara klubbval inom budgeten.'
			: 'En lång klubba med dokumenterat loft fyller tee-rollen eftersom en komplett uppsättning med driver inte ryms i budgeten eller saknas i sortimentet.';
	}
	if (isset($items['bag'])) {
		$reasons[] = 'Golfbagens faktiska pris är avdraget före fördelningen av klubbbudgeten.';
		if ($input['bag_type'] && $items['bag']['bag_type'] !== $input['bag_type']) {
			$warnings[] = 'Bagen i förslaget är ett tillgängligt alternativ till den typ du önskade.';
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
			} elseif (in_array($role, array('wedges', 'extra_wedge', 'high_wedge'), true)) {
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

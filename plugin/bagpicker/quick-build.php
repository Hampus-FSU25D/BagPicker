<?php

if (!defined('ABSPATH')) {
	exit;
}

require_once __DIR__ . '/quick-build-catalog.php';
require_once __DIR__ . '/recommendation-log.php';
require_once __DIR__ . '/quick-build-cart.php';

const BAGPICKER_QUICK_BUILD_RULES = '1.7.0';

function bagpicker_quick_build_strategies() {
	return array('value' => 'Prisvärd', 'balanced' => 'Balanserad', 'complete' => 'Komplett');
}

/**
 * Entry point for the Quick Build interface. Budget is in SEK, results are in öre.
 * Input keys: budget, handicap (null for a beginner), handedness (right/left),
 * preference (auto/forgiving/balanced/control), include_bag and bag_type (carry/stand/cart).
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
	$preference = $request['preference'] ?? 'auto';
	if (!in_array($preference, array('auto', 'forgiving', 'balanced', 'control'), true)) {
		$errors['preference'] = 'Välj automatiskt, förlåtande, balanserat eller kontroll.';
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

function bagpicker_quick_build_iron_priorities($input, $preferred) {
	// Keep the approved handicap classes for Control; prefer the more control-oriented
	// class within that group. Forgiving is an explicit request for a more forgiving class.
	return match ($input['preference']) {
		'control' => $input['group'] === 'over_18' ? $preferred : array_reverse($preferred),
		'forgiving' => $input['group'] === 'over_36' ? $preferred : array('gi', 'sgi'),
		default => $preferred,
	};
}

function bagpicker_quick_build_shared_stock_pools($catalog) {
	$pools = array();
	foreach ($catalog as $candidates) {
		foreach ($candidates as $item) {
			if ($item['stock_pool'] !== null) {
				$pools[$item['stock_pool']] = ($pools[$item['stock_pool']] ?? 0) + 1;
			}
		}
	}
	return array_filter($pools, static fn($count) => $count > 1);
}

/** Lower price dominates only if the searchable specifications and stock constraints are equivalent. */
function bagpicker_quick_build_distinct_candidates($catalog, $shared_pools, $long_only = false) {
	foreach ($catalog as $category => &$candidates) {
		if (!in_array($category, array('drivers', 'fairwaywoods', 'hybrider', 'jarnset', 'wedgar'), true)) {
			continue;
		}
		$distinct = array();
		$seen = array();
		foreach ($candidates as $item) {
			$pool = $item['stock_pool'];
			$key = serialize(array($category === 'drivers' ? null : $item['loft'], $item['iron_type'],
				$long_only ? array() : $item['head_profiles'], $item['set_clubs'], $item['club_count'], $item['wedge_role'], $item['equipment_role'] ?? ''));
			if ($pool !== null && isset($shared_pools[$pool])) {
				$distinct[] = $item;
			} elseif (!isset($seen[$key])) {
				$seen[$key] = count($distinct);
				$distinct[] = $item;
			} elseif ($long_only) {
				$index = $seen[$key];
				$previous = $distinct[$index];
				if ($item['price_ore'] === $previous['price_ore']
					&& ($item['variation_id'] ?? $item['product_id']) < ($previous['variation_id'] ?? $previous['product_id'])) {
					$distinct[$index] = $item;
				}
			}
		}
		$candidates = $distinct;
	}
	unset($candidates);
	return $catalog;
}

function bagpicker_quick_build_search($input, $catalog, $audit = array()) {
	$shared_pools = bagpicker_quick_build_shared_stock_pools($catalog);
	$search_catalog = bagpicker_quick_build_distinct_candidates($catalog, $shared_pools);
	[$preferred, $base_weights] = bagpicker_quick_build_rules($input['group']);
	$preferred = bagpicker_quick_build_iron_priorities($input, $preferred);
	$woods_and_hybrids = array_merge($search_catalog['fairwaywoods'], $search_catalog['hybrider']);
	$long_catalog = bagpicker_quick_build_distinct_candidates(array_intersect_key($search_catalog,
		array('fairwaywoods' => true, 'hybrider' => true)), $shared_pools, true);
	$long_clubs = array_values(array_filter(array_merge($long_catalog['fairwaywoods'], $long_catalog['hybrider']),
		static fn($item) => ($item['equipment_role'] ?? '') !== 'mini_driver'));
	$tee_clubs = array_merge($search_catalog['drivers'], $woods_and_hybrids);
	$irons = array_values(array_filter($search_catalog['jarnset'], static fn($item) => $item['club_count'] <= 10));
	$sand = array_values(array_filter($search_catalog['wedgar'], static fn($item) => $item['wedge_role'] === 'sand'));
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
		'irons' => array($irons, 'Det saknas ett järnset med känt innehåll som ryms inom 14 klubbor.'),
		'wedges' => array($sand, 'Det saknas en köpbar sandwedge i vald fattning.'),
		'putter' => array($putter, 'Det saknas en köpbar putter i vald fattning.'),
		'bag' => array($bags, 'Det saknas en köpbar fysisk golfbag.'),
	) as $role => [$available, $message]) {
		if (!$available) {
			$failures[$role] = $message;
		}
	}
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
			$wedges_by_pw = array();
		$long_options_cache = array();
		$other_lofts = array_unique(array_column($woods_and_hybrids, 'loft'));
		$cheapest_long = min(array_column($long_clubs, 'price_ore'));
			foreach ($irons as $iron) {
				$profile_match = (int) in_array($iron['iron_type'], $preferred, true);
				$pw = array_column($iron['set_clubs'], 'loft', 'club')['PW'] ?? null;
				$wedge_options = $wedges_by_pw[(string) $pw] ??= bagpicker_quick_build_wedge_options($iron, $sand, $search_catalog['wedgar']);
			$iron_lofts = array_column($iron['set_clubs'], 'loft');
			$known_iron_lofts = array_filter($iron_lofts, static fn($loft) => $loft !== null);
			if (!$shared_pools) {
				$wedge_options = bagpicker_quick_build_wedge_compositions($wedge_options, array_merge($other_lofts, $iron_lofts));
			}
				$wedge_minimums = array();
				if (!$shared_pools) {
					foreach ($wedge_options as [$short_set]) {
						$count = count($short_set);
						$cost = array_sum(array_column($short_set, 'price_ore'));
						$wedge_minimums[$count] = min($wedge_minimums[$count] ?? $cost, $cost);
					}
				}
			$iron_start = $iron_lofts && !in_array(null, $iron_lofts, true) ? min($iron_lofts) : null;
				foreach ($tee_clubs as $tee) {
					// Value and Balanced keep the usual driver preference. Complete can use a documented substitute to fit more clubs.
					$standard_tee = !$driver_feasible || $tee['category'] === 'drivers';
				$prefixes = array_map(static fn($bag) => bagpicker_quick_build_rank_prefix($tee, $iron, $bag, $input, $preferred), $bags);
				$core_cost = $tee['price_ore'] + $iron['price_ore'] + $putter['price_ore'];
				if (!$shared_pools && $full_minimum[$profile_match] !== null) {
					$floor = $core_cost + ($bags[0]['price_ore'] ?? 0);
					$full_floor = min(
						$cheapest_long + ($wedge_minimums[11 - $iron['club_count']] ?? INF),
						2 * $cheapest_long + ($wedge_minimums[10 - $iron['club_count']] ?? INF)
					);
					if ($floor + $full_floor >= $full_minimum[$profile_match]) {
						$can_rank = false;
						foreach ($prefixes as $prefix) {
							$can_rank = $can_rank || bagpicker_quick_build_prefix_can_win(
								array_merge(array(-$profile_match, -14), $prefix), $best['complete']['key'] ?? null
							) || ($standard_tee && (bagpicker_quick_build_prefix_can_win($prefix, $best['value']['key'] ?? null)
								|| bagpicker_quick_build_prefix_can_win($prefix, $best['balanced']['key'] ?? null)));
						}
						if (!$can_rank) {
							continue;
						}
					}
				}
				$long_key = serialize(array($iron_start, $known_iron_lofts ? min($known_iron_lofts) : null,
					$tee['category'], $tee['category'] === 'drivers' ? null : $tee['loft']));
				$ranked_longs = $long_options_cache[$long_key] ?? null;
				if ($ranked_longs === null) {
					$ranked_longs = array();
					foreach (bagpicker_quick_build_long_options($tee, $iron, $long_clubs) as $long_set) {
						$ranked_longs[] = array($long_set, bagpicker_quick_build_long_fit($tee, $long_set, $iron_lofts, $input));
					}
					if (!$shared_pools) {
						$long_options_cache[$long_key] = $ranked_longs;
					}
				}
					foreach ($ranked_longs as [$long_set, $long_fit]) {
						$long_cost = $core_cost + array_sum(array_column($long_set, 'price_ore'));
						$base_club_count = 2 + $iron['club_count'] + count($long_set);
						if (!$shared_pools) {
							// The shortest legal wedge chain of this size determines the price floor.
							$needed = 14 - $base_club_count;
							if (isset($wedge_minimums[$needed])) {
								$floor = $long_cost + $wedge_minimums[$needed] + ($bags[0]['price_ore'] ?? 0);
								$full_minimum[$profile_match] = min($full_minimum[$profile_match] ?? $floor, $floor);
							}
							$could_rank = false;
							foreach ($prefixes as $prefix) {
								$could_rank = $could_rank || bagpicker_quick_build_prefix_can_win(
								array_merge(array(-$profile_match, -14), $prefix, $long_fit), $best['complete']['key'] ?? null
							) || ($standard_tee && (bagpicker_quick_build_prefix_can_win(array_merge($prefix, $long_fit), $best['balanced']['key'] ?? null)
								|| (!isset($long_set['extra_long']) && bagpicker_quick_build_prefix_can_win(array_merge($prefix, $long_fit), $best['value']['key'] ?? null))));
							}
							if (!$could_rank) {
								continue;
							}
						}
						foreach ($wedge_options as [$short_set, $wedge_loss]) {
							$club_count = $base_club_count + count($short_set);
							$club_cost = $long_cost + array_sum(array_column($short_set, 'price_ore'));
							if ($club_count > 14 || ($club_count < 14 && $club_cost + ($bags[0]['price_ore'] ?? 0) > $input['budget_ore'])) {
								continue;
							}
							foreach ($bags as $bag_index => $bag) {
								$cost = $club_cost + ($bag['price_ore'] ?? 0);
								$items = null;
								if ($shared_pools) {
									$items = array('tee' => $tee, 'irons' => $iron, 'putter' => $putter) + $long_set + $short_set;
									$items += $bag ? array('bag' => $bag) : array();
									if (!bagpicker_quick_build_stock_fits($items)) {
										$full_stock_limited = $full_stock_limited || $club_count === 14;
										continue;
									}
								}
								if ($shared_pools && $club_count === 14) {
									$full_minimum[$profile_match] = min($full_minimum[$profile_match] ?? $cost, $cost);
								}
								if ($cost > $input['budget_ore']) {
									continue;
								}
								$prefix = $prefixes[$bag_index];
								$complete_prefix = array_merge(array(-$profile_match, -$club_count), $prefix);
								$extra_long = isset($long_set['extra_long']);
								$score_complete = bagpicker_quick_build_prefix_can_win($complete_prefix, $best['complete']['key'] ?? null);
								$score_balanced = $standard_tee && bagpicker_quick_build_prefix_can_win($prefix, $best['balanced']['key'] ?? null);
								$score_value = $standard_tee && !$extra_long && !isset($short_set['extra_wedge']) && !isset($short_set['high_wedge'])
									&& bagpicker_quick_build_prefix_can_win($prefix, $best['value']['key'] ?? null);
								if (!$score_complete && !$score_balanced && !$score_value) {
									continue;
								}
								if ($items === null) {
									$items = array('tee' => $tee, 'irons' => $iron, 'putter' => $putter) + $long_set + $short_set;
									$items += $bag ? array('bag' => $bag) : array();
								}
								$ids = bagpicker_quick_build_ids($items);
								if (count(array_unique($ids)) !== count($items)) {
									continue;
								}
								$fit = array_merge($long_fit, array(bagpicker_quick_build_duplicate_lofts($items, $iron_lofts)));
								$spend = bagpicker_quick_build_spend($items);
								$allocation = bagpicker_quick_build_allocation_distance($spend, $weights);
								$keys = array();
								if ($score_complete) {
									$keys['complete'] = array_merge($complete_prefix, $fit, array($wedge_loss, $allocation, $cost, $ids));
								}
								if ($score_balanced) {
									$keys['balanced'] = array_merge($prefix, $fit, array($wedge_loss, -(int) $extra_long, (int) isset($short_set['high_wedge']),
										max(0, 100 * $cost - 95 * $input['budget_ore']), $allocation, $cost, $ids));
								}
								if ($score_value) {
									$keys['value'] = array_merge($prefix, $fit, array($cost, $wedge_loss, $club_count, $ids));
								}
								sort($ids, SORT_NUMERIC);
								foreach ($keys as $strategy => $key) {
									if (!isset($best[$strategy]) || $key < $best[$strategy]['key']) {
										$best[$strategy] = array('key' => $key, 'items' => $items, 'identity' => $ids, 'club_count' => $club_count, 'profile_match' => $profile_match);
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
	foreach (array('balanced', 'complete') as $strategy) {
		if (isset($best[$strategy])) {
			$best[$strategy] = bagpicker_quick_build_budget_alternatives($best[$strategy], $strategy, $catalog, $input, $weights, $preferred);
		}
	}
	if (isset($best['complete'])) {
		$club_count = $best['complete']['club_count'];
		$full_price = $full_minimum[$best['complete']['profile_match']];
		$profile_limits_full_set = $best['complete']['profile_match'] && $full_minimum[0] !== null;
		$completion = array(
			'club_count' => $club_count,
			'status' => match (true) {
				$club_count === 14 => 'full',
				$full_price !== null => 'budget',
				$profile_limits_full_set => 'preference',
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
		if ($strategy !== 'complete' && ($completion['status'] ?? '') === 'full' && $selection['identity'] === $best['complete']['identity']) {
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
			$result['budget_explanation'] = bagpicker_quick_build_budget_explanation($result, $input, $catalog, $audit, $long_clubs);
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
		'iron_priorities' => $preferred,
		'search_candidate_counts' => array_map('count', $search_catalog),
		'minimum_ore' => $minimum,
		'minimum_driver_ore' => $driver_minimum,
		'recommendations' => $recommendations,
		'strategies' => $strategies,
		'completion' => $completion,
		'failures' => $failures,
	);
}

function bagpicker_quick_build_budget_band($strategy) {
	return match ($strategy) {
		'balanced' => array(80, 90),
		'complete' => array(90, 100),
		default => array(0, 100),
	};
}

/** Comparable equipment retains the lowest price for the same searchable characteristics. */
function bagpicker_quick_build_equipment_signature($item, $role) {
	return match ($role) {
		'tee' => $item['category'] === 'drivers' ? $item['head_profiles'] : array($item['category'], $item['loft'], $item['head_profiles'], $item['equipment_role'] ?? ''),
		'irons' => array($item['iron_type'], $item['set_clubs']),
		'putter' => $item['putter_type'] ?? null,
		'wedges', 'extra_wedge', 'high_wedge' => array($item['loft'], $item['wedge_role']),
		default => array($item['category'], $item['loft'], $item['head_profiles']),
	};
}

/** Reprice the selected composition through compatible, materially different equipment. */
function bagpicker_quick_build_budget_alternatives($selection, $strategy, $catalog, $input, $weights, $preferred) {
	[$lower, $upper] = bagpicker_quick_build_budget_band($strategy);
	$budget = $input['budget_ore'];
	$rank = static function ($items) use ($lower, $upper, $budget, $weights) {
		$spend = bagpicker_quick_build_spend($items);
		$cost = array_sum($spend);
		$outside = max(0, $lower - 100 * $cost / $budget, 100 * $cost / $budget - $upper);
		$allocation = bagpicker_quick_build_allocation_distance($spend, $weights);
		// Both distances are in percentage points. Spending more only helps with a comparable fit.
		return array(round($allocation + $outside, 4), $allocation, $cost);
	};
	$items = $selection['items'];
	$prefix = bagpicker_quick_build_rank_prefix($items['tee'], $items['irons'], $items['bag'] ?? null, $input, $preferred);
	$spacing = bagpicker_quick_build_rank_spacing($items, $input);
	$wedge_loss = bagpicker_quick_build_wedge_loss($items);
	$best_rank = $rank($items);
	$alternatives = array();
	foreach ($items as $role => $current) {
		if ($role === 'bag') {
			continue;
		}
		$candidates = in_array($role, array('long', 'extra_long'), true)
			? array_merge($catalog['fairwaywoods'], $catalog['hybrider']) : $catalog[$current['category']];
		foreach ($candidates as $candidate) {
			if ($candidate['club_count'] !== $current['club_count'] || $candidate['wedge_role'] !== $current['wedge_role']
				|| ($candidate['equipment_role'] ?? '') !== ($current['equipment_role'] ?? '')
				|| ($role === 'irons' && $candidate['iron_type'] !== $current['iron_type'])) {
				continue;
			}
			$key = serialize(bagpicker_quick_build_equipment_signature($candidate, $role));
			$alternatives[$role][$key][] = $candidate;
		}
	}
	// Recheck other categories after a replacement, with at most one pass per equipment role.
	for ($pass = 0, $limit = count($alternatives); $pass < $limit; $pass++) {
		$winner = $items;
		foreach ($alternatives as $role => $groups) {
			$current = $items[$role];
			$current_key = serialize(bagpicker_quick_build_equipment_signature($current, $role));
			foreach ($groups as $key => $candidates) {
				if ($key === $current_key) {
					continue;
				}
				foreach ($candidates as $candidate) {
					if ($role === 'tee' && $current['category'] === 'drivers' && $candidate['product_id'] === $current['product_id']) {
						continue;
					}
					$trial = $items;
					$trial[$role] = $candidate;
					$ids = bagpicker_quick_build_ids($trial);
					if (count(array_unique($ids)) !== count($ids) || !bagpicker_quick_build_stock_fits($trial)
						|| !bagpicker_quick_build_same_composition($trial)
						|| bagpicker_quick_build_rank_prefix($trial['tee'], $trial['irons'], $trial['bag'] ?? null, $input, $preferred) > $prefix
						|| bagpicker_quick_build_rank_spacing($trial, $input) > $spacing
						|| bagpicker_quick_build_wedge_loss($trial) > $wedge_loss) {
						continue;
					}
					$trial_rank = $rank($trial);
					if ($trial_rank[2] <= $budget && $trial_rank < $best_rank) {
						$winner = $trial;
						$best_rank = $trial_rank;
					}
					// Later SKUs with equivalent characteristics cannot justify a higher price.
					break;
				}
			}
		}
		if ($winner === $items) {
			break;
		}
		$items = $winner;
	}
	$selection['items'] = $items;
	$selection['identity'] = bagpicker_quick_build_ids($items);
	sort($selection['identity'], SORT_NUMERIC);
	return $selection;
}

function bagpicker_quick_build_same_composition($items) {
	$long = array_intersect_key($items, array('long' => true, 'extra_long' => true));
	$wedges = array_intersect_key($items, array('wedges' => true, 'extra_wedge' => true, 'high_wedge' => true));
	foreach (bagpicker_quick_build_long_options($items['tee'], $items['irons'], array_values($long)) as $option) {
		if ($option === $long) {
			foreach (bagpicker_quick_build_wedge_options($items['irons'], array($items['wedges']), array_values($wedges)) as [$chain]) {
				if ($chain === $wedges) {
					return true;
				}
			}
		}
	}
	return false;
}

function bagpicker_quick_build_wedge_loss($items) {
	$previous = array_column($items['irons']['set_clubs'], 'loft', 'club')['PW'] ?? null;
	$loss = 0.0;
	foreach (array('extra_wedge', 'wedges', 'high_wedge') as $role) {
		if (isset($items[$role])) {
			$loft = $items[$role]['loft'];
			if ($previous === null || $loft === null) {
				return INF;
			}
			$gap = $loft - $previous;
			$loss += max(0, 4 - $gap, $gap - 6);
			$previous = $loft;
		}
	}
	return round($loss, 2);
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
		if ($a === null || $end === null || (!$uses_driver && ($start === null || $a <= $start))) {
			continue;
		}
		foreach (array_slice($candidates, $index + 1) as $second) {
			$b = $second['loft'];
			if ($b === null || min($a, $b) >= $end || $a == $b || (!$uses_driver && ($b <= $start || max($a, $b) >= $end)) || !bagpicker_quick_build_tee_pair($tee, $second)) {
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
				if ($wedge['wedge_role'] === 'chipper' || $loft === null || $loft - $pw < 4 || $sw - $loft < 4) {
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
					if ($wedge['loft'] !== null && !in_array($wedge['wedge_role'], array('sand', 'chipper'), true) && $loss($wedge['loft'] - $sw) === 0.0) {
						$options[] = array($chain + array('high_wedge' => $wedge), $wedge_loss);
					}
				}
			}
		}
	}
	return $options;
}

/** For the affordable starting set, identical counts, gaps and overlaps need only one chain. */
function bagpicker_quick_build_wedge_compositions($options, $other_lofts) {
	$best = array();
	foreach ($options as [$items, $loss]) {
		$lofts = array_column($items, 'loft');
		$overlap = array_values(array_intersect($lofts, $other_lofts));
		sort($overlap, SORT_NUMERIC);
		$key = serialize(array(count($items), $loss, $overlap));
		$rank = array(array_sum(array_column($items, 'price_ore')), bagpicker_quick_build_ids($items));
		if (!isset($best[$key]) || $rank < $best[$key][0]) {
			$best[$key] = array($rank, array($items, $loss));
		}
	}
	return array_column($best, 1);
}

function bagpicker_quick_build_budget_explanation($result, $input, $catalog, $audit, $long_clubs) {
	[$lower] = bagpicker_quick_build_budget_band($result['strategy']);
	if (100 * $result['total_ore'] >= max(80, $lower) * $input['budget_ore']) {
		return array();
	}
	$messages = array('needs_covered' => 'Förslaget täcker de viktigaste klubbvalen. Du kan behålla det som blir kvar av budgeten.');
	$messages['budget_decision'] = match ($result['strategy']) {
		'value' => 'Prisvärd prioriterar ett användbart grundset med lägre kostnad.',
		'complete' => $result['club_count'] === 14
			? 'Förslaget har 14 klubbor. De prövade modellbytena som passade lika bra räckte inte för att nå närmare budgeten.'
			: 'Urvalet prioriterar fler användbara klubbval. De prövade modellbytena räckte inte för att ta tillvara mer av budgeten.',
		default => 'De prövade modellbytena som passade lika bra räckte inte för att nå budgetmålet.',
	};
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
		bagpicker_quick_build_long_options($items['tee'], $items['irons'], $long_clubs),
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

/** A worse leading score cannot be rescued by later budget or spacing criteria. */
function bagpicker_quick_build_prefix_can_win($prefix, $best) {
	return $best === null || $prefix <= array_slice($best, 0, count($prefix));
}

function bagpicker_quick_build_rank_prefix($tee, $iron, $bag, $input, $preferred) {
	$hcp_order = array_search($iron['iron_type'], $preferred, true);
	$tee_profile = match (true) {
		$input['group'] === 'over_36', $input['preference'] === 'forgiving' => 'allround_forgiving',
		$input['preference'] === 'balanced' => 'neutral',
		default => null,
	};
	return array(
		array('drivers' => 0, 'fairwaywoods' => 1, 'hybrider' => 2)[$tee['category']],
		$hcp_order === false ? count($preferred) : $hcp_order,
		-(int) ($input['bag_type'] && ($bag['bag_type'] ?? null) === $input['bag_type']),
		-(int) ($tee_profile && in_array($tee_profile, $tee['head_profiles'], true)),
	);
}

function bagpicker_quick_build_rank_spacing($items, $input) {
	$iron_lofts = array_column($items['irons']['set_clubs'], 'loft');
	$long = array_intersect_key($items, array('long' => true, 'extra_long' => true));
	return array_merge(bagpicker_quick_build_long_fit($items['tee'], $long, $iron_lofts, $input),
		array(bagpicker_quick_build_duplicate_lofts($items, $iron_lofts)));
}

function bagpicker_quick_build_duplicate_lofts($items, $iron_lofts) {
	$lofts = array_filter(array_merge($iron_lofts, array_column(array_intersect_key($items,
		array_flip(array('long', 'extra_long', 'wedges', 'extra_wedge', 'high_wedge'))), 'loft'),
		$items['tee']['category'] === 'drivers' ? array() : array($items['tee']['loft'])), static fn($loft) => $loft !== null);
	return count($lofts) - count(array_unique($lofts));
}

function bagpicker_quick_build_long_fit($tee, $long_set, $iron_lofts, $input) {
	$known = array_filter($iron_lofts, static fn($loft) => $loft !== null);
	$iron_start = $known ? min($known) : null;
	$long = $long_set['long'];
	$extra = $long_set['extra_long'] ?? null;
	$beginner = $input['group'] === 'over_36';
	$clubs = $tee['category'] === 'drivers' ? $long_set : array('tee' => $tee) + $long_set;
	$overlap = 0;
	$clubs = array_values(array_filter($clubs, static fn($club) => $club['loft'] !== null));
	// Project heuristic for near-identical nominal lofts. The research on loft analysis in
	// research.md distinguishes possible overlap from fitting and from the Titleist/Vokey wedge reference.
	foreach ($clubs as $index => $club) {
		$hybrid = $club['category'] === 'hybrider';
		// For beginners, prefer the higher-lofted fairwaywood options when otherwise comparable.
		// Research.md lists 5W/7W as possible alternatives to a 3W in a simpler set.
		if ($beginner && $club['category'] === 'fairwaywoods') {
			$overlap += max(0, 15 - $club['loft']);
		}
		if ($iron_start !== null) {
			$overlap += max(0, ($hybrid ? 3 : 2) - ($iron_start - $club['loft']));
		}
		foreach (array_slice($clubs, $index + 1) as $other) {
			$reference = $hybrid || $other['category'] === 'hybrider' ? 3 : 2;
			$overlap += max(0, $reference - abs($other['loft'] - $club['loft']));
		}
	}
	return array(
		(int) ($tee['category'] !== 'drivers' && $tee['loft'] !== null && $long['loft'] !== null && $tee['loft'] >= $long['loft']),
		(int) ($iron_start !== null && $long['loft'] !== null && $long['loft'] >= $iron_start),
		-(int) ($beginner && ($long['category'] === 'hybrider' || ($extra['category'] ?? null) === 'hybrider')),
		$overlap,
		(int) (!$beginner && $extra && $extra['category'] === $long['category']),
	);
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

function bagpicker_quick_build_allocation_distance($spend, $weights) {
	$equipment = array_sum($spend) - $spend['bag'];
	if ($equipment === 0) {
		return 0.0;
	}
	$distance = 0;
	foreach ($weights as $role => $weight) {
		$distance += abs(100 * $spend[$role] / $equipment - $weight);
	}
	// Moving one percentage point between two categories corrects two deviations.
	return round($distance / 2, 4);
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
	$wedge_loss = bagpicker_quick_build_wedge_loss($items);
	$reasons = array($reason);
	$warnings = $loft['warnings'];
	$iron = $items['irons']['iron_type'];
	if ($iron !== null) {
		[$preferred] = bagpicker_quick_build_rules($input['group']);
		$class = bagpicker_iron_types()[$iron];
		if ($input['preference'] === 'forgiving' && in_array($iron, array('gi', 'sgi'), true)) {
			$reasons[] = 'Järnklassen ' . $class . ' matchar ditt önskemål om mer förlåtande klubbor.';
		} elseif ($input['preference'] === 'control' && in_array($iron, array('players', 'players_distance'), true)
			&& in_array($iron, $preferred, true)) {
			$reasons[] = 'Järnklassen ' . $class . ' matchar din handicapgrupp och ditt önskemål om mer kontroll.';
		} elseif (in_array($iron, $preferred, true)) {
			$reasons[] = 'Järnklassen ' . $class . ' är en av de prioriterade klasserna för din handicapgrupp.';
		} else {
			$reasons[] = 'Järnsetet i klassen ' . $class . ' uppfyller kraven för utrustning och budget.';
		}
	} else {
		$warnings[] = 'Järnklassificering saknas för det valda setet.';
	}
	if ($input['group'] === 'over_36' && $items['long']['category'] === 'hybrider') {
		$reasons[] = 'Hybriden ger ett alternativ till ett långt järn vid längre slag.';
	}
	if (isset($items['extra_long'])) {
		$reasons[] = $items['long']['category'] === $items['extra_long']['category']
			? 'Två långa klubbor med olika loft ger fler klubbval.'
			: 'En fairwaywood och en hybrid ger två olika klubbtyper för det långa spelet.';
	}
	if (isset($items['extra_wedge'])) {
		$reasons[] = 'En extra wedge delar loftsteget mellan pitching wedge och sandwedge.';
	}
	if (isset($items['high_wedge'])) {
		$reasons[] = 'En wedge med högre loft ger ytterligare ett val nära green och fortsätter loftkedjan efter sandwedgen.';
	}
	if ($items['tee']['category'] !== 'drivers') {
		$reasons[] = $driver_feasible
			? 'En annan utslagsklubba gör plats för fler användbara klubbval inom budgeten.'
			: 'En lång klubba fyller tee-rollen eftersom en komplett uppsättning med driver inte ryms i budgeten eller saknas i sortimentet.';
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
		if (!empty($item['variation_id']) && ($item['configuration'] ?? '') === '' && function_exists('wc_get_product')) {
			$unit = wc_get_product($item['variation_id']);
			$item['configuration'] = $unit ? wc_get_formatted_variation($unit, true, true) : '';
		}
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
		'ranking' => array(
			'long_club_overlap' => bagpicker_quick_build_rank_spacing($items, $input)[3],
			'wedge_gap_loss' => is_finite($wedge_loss) ? $wedge_loss : null,
			'allocation_deviation_percent' => bagpicker_quick_build_allocation_distance($spend, $weights),
		),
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
			$club = array('name' => $label, 'loft' => $row['loft'], 'role' => $role, 'category' => $item['category']);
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

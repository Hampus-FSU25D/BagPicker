<?php
// Run with php tests/quick-build-budget.php.
if (PHP_SAPI !== 'cli') {
	exit;
}
define('ABSPATH', __DIR__);
function add_action(...$arguments) {}
function bagpicker_iron_types() {
	return array('sgi' => 'Super game improvement', 'gi' => 'Game improvement', 'players_distance' => 'Players distance', 'players' => 'Players');
}
require __DIR__ . '/../plugin/bagpicker/quick-build.php';
require __DIR__ . '/../theme/bagpicker/quick-build-results.php';

function bagpicker_product_loft_label($loft) {
	return $loft . '°';
}

function check($condition, $message) {
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

function club($id, $category, $price, $loft, $attributes = array()) {
	return $attributes + array(
		'product_id' => $id,
		'variation_id' => null,
		'name' => $category . ' ' . $id,
		'category' => $category,
		'price_ore' => 100 * $price,
		'loft' => $loft,
		'iron_type' => null,
		'head_profiles' => array(),
		'club_count' => 1,
		'stock_pool' => null,
		'available_quantity' => null,
		'quantity' => 1,
		'wedge_role' => null,
		'bag_type' => null,
		'handedness' => 'right',
		'attributes' => array(),
		'set_clubs' => array(),
	);
}

$iron = array_map(static fn($club, $loft) => array('club' => $club, 'loft' => $loft),
	array('5', '6', '7', '8', '9', 'PW'), array(25, 28, 31, 35, 40, 45));
$catalog = array(
	'drivers' => array(club(10, 'drivers', 3500, 10), club(11, 'drivers', 8000, 10)),
	'fairwaywoods' => array(club(20, 'fairwaywoods', 2000, 15)),
	'hybrider' => array(club(21, 'hybrider', 1500, 19)),
	'jarnset' => array(
		club(30, 'jarnset', 4500, null, array('iron_type' => 'players_distance', 'club_count' => 6, 'set_clubs' => $iron)),
		club(31, 'jarnset', 5000, null, array('iron_type' => 'players_distance', 'club_count' => 7, 'set_clubs' => array_merge(array(array('club' => '4', 'loft' => 22)), $iron))),
	),
	'wedgar' => array(
		club(40, 'wedgar', 800, 54, array('wedge_role' => 'sand')),
		club(41, 'wedgar', 800, 50),
		club(42, 'wedgar', 800, 58),
		club(43, 'wedgar', 800, 54),
	),
	'putters' => array(club(50, 'putters', 1500, null), club(51, 'putters', 6500, null)),
	'golfbagar' => array(club(60, 'golfbagar', 2400, null, array('club_count' => 0, 'bag_type' => 'stand'))),
);
[$profile] = bagpicker_quick_build_input(array('budget' => 15000, 'handicap' => 23.5,
	'handedness' => 'right', 'preference' => 'control', 'include_bag' => true, 'bag_type' => 'stand'));
$low = bagpicker_quick_build_search($profile, $catalog);
$profile['budget_ore'] = 2500000;
$high = bagpicker_quick_build_search($profile, $catalog);
check($low['status'] === 'ok' && $high['status'] === 'ok', 'Both budgets must yield a complete recommendation.');
$by_strategy = array_column($high['recommendations'], null, 'strategy');
$low_by_strategy = array_column($low['recommendations'], null, 'strategy');
check(array_keys($by_strategy) === array('value', 'balanced', 'complete'), 'The three customer strategies must be distinct.');
check($by_strategy['value']['total_ore'] === $low_by_strategy['value']['total_ore'], 'Value must stay affordable as the budget grows.');
check($by_strategy['value']['club_count'] < $by_strategy['balanced']['club_count'], 'Balanced must offer useful extras over Value.');
$base = $by_strategy['balanced'];
$driver_catalog = $catalog;
$driver_catalog['drivers'] = array(
	club(10, 'drivers', 3500, 9),
	club(11, 'drivers', 3500, 12),
);
$driver_catalog['hybrider'][0]['loft'] = 17;
$driver_catalog['jarnset'][1]['set_clubs'][0]['loft'] = 21;
$driver_results = bagpicker_quick_build_search($profile, $driver_catalog)['recommendations'];
foreach ($driver_results as $result) {
	check(array_column($result['items'], 'product_id', 'role')['tee'] === 10, 'Driver loft must not drive long-club spacing.');
}
$units = array_column($base['items'], null, 'role');
check(isset($units['extra_long'], $units['extra_wedge']), 'Balanced should be able to combine a wood/hybrid and the wedge upgrade.');
$complete = array_column($by_strategy['complete']['items'], null, 'role');
check($by_strategy['complete']['club_count'] === 14 && $complete['irons']['club_count'] === 7
	&& isset($complete['extra_long'], $complete['extra_wedge'], $complete['high_wedge']), 'Complete must combine larger irons with both improvements.');
check($low['completion']['status'] === 'budget' && $low['completion']['minimum_ore'] === 1830000, 'Explain when 14 clubs cost more than the budget.');
$alternative = $catalog;
array_unshift($alternative['fairwaywoods'], club(19, 'fairwaywoods', 1500, 11));
$middle = bagpicker_quick_build_search(array_replace($profile, array('budget_ore' => 1700000)), $alternative);
$middle_by_strategy = array_column($middle['recommendations'], null, 'strategy');
check($middle['completion']['status'] === 'full' && $middle_by_strategy['complete']['club_count'] === 14, 'A coherent substitute can complete the bag when the driver would take it over budget.');
check(array_column($middle_by_strategy['value']['items'], 'category', 'role')['tee'] === 'drivers', 'Value keeps a driver when a basic set with one fits.');
$preference_catalog = $catalog;
$preference_catalog['jarnset'][] = array_replace($catalog['jarnset'][1], array('product_id' => 32, 'iron_type' => 'gi'));
$preference_catalog['jarnset'][] = array_replace($catalog['jarnset'][1], array('product_id' => 33, 'iron_type' => 'players'));
foreach (array(array(null, 'control', 'gi'), array('0', 'control', 'players'), array('0', 'forgiving', 'gi')) as [$handicap, $preference, $class]) {
	[$player] = bagpicker_quick_build_input(array('budget' => 25000, 'handedness' => 'right', 'handicap' => $handicap, 'preference' => $preference));
	$result = bagpicker_quick_build_search($player, $preference_catalog);
	check($player['group'] === ($handicap === null ? 'over_36' : 'up_to_9'), 'Zero handicap must remain distinct from beginner.');
	check(array_unique(array_column($result['recommendations'], 'iron_type')) === array($class), 'Preferences must operate within the player profile.');
	check($result['completion']['status'] === 'full', 'Search for 14 clubs with the suitable irons.');
}
[$automatic, $errors] = bagpicker_quick_build_input(array('budget' => 25000, 'handedness' => 'right'));
check($automatic['preference'] === 'auto' && !$errors, 'Automatic preference is the default.');
$expanded = $preference_catalog;
foreach (range(100, 160) as $id) {
	$expanded['drivers'][] = club($id, 'drivers', 8500, 9);
}
$expanded['drivers'][] = club(161, 'drivers', 3500, 9, array('head_profiles' => array('allround_forgiving')));
$expanded_results = bagpicker_quick_build_search($automatic, $expanded);
check(array_column($expanded_results['recommendations'][0]['items'], 'product_id', 'role')['tee'] === 161,
	'A suitable candidate late in a larger catalog must remain eligible for selection.');
$specialists = $catalog;
array_unshift($specialists['fairwaywoods'], club(162, 'fairwaywoods', 900, 13, array('equipment_role' => 'mini_driver')));
array_unshift($specialists['wedgar'], club(163, 'wedgar', 500, 50, array('wedge_role' => 'chipper')));
foreach (bagpicker_quick_build_search($profile, $specialists)['recommendations'] as $recommendation) {
	foreach ($recommendation['items'] as $item) {
		check($item['product_id'] !== 162 || $item['role'] === 'tee', 'A mini-driver may only fill the tee role.');
		check($item['product_id'] !== 163, 'A chipper may not fill a conventional wedge role.');
	}
}
check(!array_intersect(array(11, 51, 43), bagpicker_quick_build_ids($base['items'])), 'Equivalent expensive items and duplicate lofts must not be added.');
check(count($high['recommendations']) === 3, 'Distinct documented strategies should be offered.');
check($high === bagpicker_quick_build_search($profile, $catalog), 'Identical input must produce identical output.');
foreach ($high['recommendations'] as $result) {
	check($result['total_ore'] <= $profile['budget_ore'] && $result['club_count'] <= 14, 'Hard limits must hold.');
	check(array_sum($result['actual_allocation_ore']) === $result['total_ore'], 'Budget graphic must include optional items.');
	check($result['club_budget_ore'] === 2260000, 'Actual bag cost must be deducted before allocation.');
}
$limited = $catalog;
$limited['fairwaywoods'] = array();
$limited['wedgar'] = array($catalog['wedgar'][0]);
$result = bagpicker_quick_build_search($profile, $limited, array('excluded' => array('out_of_stock' => array(20))));
check($result['completion']['status'] === 'catalog' && $result['completion']['club_count'] < 14, 'Explain catalog limits separately from price.');
check(count($result['recommendations']) === 2 && $result['strategies']['balanced']['duplicate_of'] === 'value', 'Equivalent strategies must appear once.');
$explanation = $result['recommendations'][0]['budget_explanation'];
foreach (array('needs_covered', 'limited_assortment', 'no_compatible_long', 'no_compatible_wedge', 'stock_limited') as $reason) {
	check(isset($explanation[$reason]), 'Unused budget should distinguish ' . $reason);
}
$stock = $catalog;
$stock['fairwaywoods'][0]['stock_pool'] = $stock['hybrider'][0]['stock_pool'] = 999;
$stock['fairwaywoods'][0]['available_quantity'] = $stock['hybrider'][0]['available_quantity'] = 1;
$result = bagpicker_quick_build_search($profile, $stock);
check($result['completion']['stock_limited'], 'Explain when individually stocked variants cannot be combined from a shared stock pool.');
foreach ($result['recommendations'] as $recommendation) {
	check(!isset(array_column($recommendation['items'], null, 'role')['extra_long']), 'Two clubs cannot share one available unit.');
}
$oversized = $catalog;
$oversized['fairwaywoods'] = array();
$oversized['jarnset'] = array($catalog['jarnset'][0]);
$extra_irons = array_map(static fn($club, $loft) => array('club' => $club, 'loft' => $loft),
	array('1', '2', '3', '4'), array(14, 17, 20, 22));
$oversized['jarnset'][0]['set_clubs'] = array_merge($extra_irons, $iron);
$oversized['jarnset'][0]['club_count'] = 10;
$oversized_result = bagpicker_quick_build_search($profile, $oversized);
foreach ($oversized_result['recommendations'] as $result) {
	check($result['club_count'] <= 14, 'Optional equipment cannot push a ten-club iron set past 14.');
}
check(array_column($oversized_result['recommendations'], 'strategy') === array('complete'), 'Reserve the same 14-club result for Complete.');

$alternatives = $catalog;
$alternatives['drivers'][] = club(12, 'drivers', 7000, 10, array('head_profiles' => array('neutral')));
$alternatives['putters'][] = club(52, 'putters', 3900, null, array('putter_type' => 'mallet'));
$less = $profile;
$less['budget_ore'] = 1900000;
$at_19 = array_column(bagpicker_quick_build_search($less, $alternatives)['recommendations'], null, 'strategy');
$at_25 = array_column(bagpicker_quick_build_search($profile, $alternatives)['recommendations'], null, 'strategy');
check($at_19['complete']['club_count'] === 14 && $at_25['complete']['club_count'] === 14, 'Both budgets can fit 14 clubs.');
check($at_25['complete']['total_ore'] > $at_19['complete']['total_ore']
	&& array_column($at_25['complete']['items'], 'product_id') !== array_column($at_19['complete']['items'], 'product_id'),
	'Complete should consider different equipment at the same club count.');
check($at_25['value']['total_ore'] === $at_19['value']['total_ore'], 'Value keeps its low-cost choice.');

$mixed_longs = array('long' => club(20, 'fairwaywoods', 2000, 15), 'extra_long' => club(21, 'hybrider', 1500, 19));
$close_longs = array('long' => club(22, 'hybrider', 1500, 17), 'extra_long' => club(21, 'hybrider', 1500, 19));
$near_iron = array_replace($mixed_longs, array('extra_long' => club(23, 'hybrider', 1500, 21)));
$long_fit = static fn($clubs) => bagpicker_quick_build_long_fit($catalog['drivers'][0], $clubs, array(22, 25), $profile);
check($long_fit($mixed_longs) < $long_fit($close_longs) && $long_fit($mixed_longs) < $long_fit($near_iron),
	'Rank the whole long-club combination, including the second hybrid and longest iron.');
[, $shares] = bagpicker_quick_build_rules('up_to_9');
$weights = array_combine(array('tee', 'long', 'irons', 'wedges', 'putter'), $shares);
$balanced_spend = $weights + array('bag' => 100);
$imbalanced_spend = array_replace($balanced_spend, array('tee' => 7, 'irons' => 51));
check(bagpicker_quick_build_allocation_distance($balanced_spend, $weights) === 0.0
	&& bagpicker_quick_build_allocation_distance($imbalanced_spend, $weights) === 18.0,
	'Compare category shares of actual equipment spending, excluding the bag.');
check(bagpicker_quick_build_allocation_distance(array_fill_keys(array_keys($balanced_spend), 0), $weights) === 0.0,
	'Equipment with zero total cost has no allocation penalty.');

$before = array(
	club(70, 'drivers', 3500, 9, array('variation_id' => 71, 'role' => 'tee')),
	club(72, 'hybrider', 1600, 17, array('role' => 'long')),
	club(73, 'jarnset', 3500, null, array('variation_id' => 74, 'role' => 'irons', 'set_clubs' => $iron, 'club_count' => 6)),
	club(75, 'wedgar', 800, 54, array('role' => 'wedges')),
);
$after = array(
	array_replace($before[0], array('variation_id' => 76, 'loft' => 12)),
	club(77, 'hybrider', 1499, 17, array('role' => 'long')),
	array_replace($before[2], array('variation_id' => 78, 'price_ore' => 399900, 'club_count' => 7, 'set_clubs' => $catalog['jarnset'][1]['set_clubs'])),
	club(79, 'hybrider', 1499, 22, array('role' => 'extra_long')),
);
$changes = bagpicker_quick_build_changes($before, $after);
check(count($changes) === 5 && $changes[3][1] === null && $changes[4][0] === null, 'Show one removal and one addition apart from three paired changes.');
check(bagpicker_quick_build_change_label(...$changes[0]) === 'Ändrat driverloft: 9° → 12°', 'A driver variation is a loft change, not an extra club.');
check(str_starts_with(bagpicker_quick_build_change_label(...$changes[2]), 'Bytt modell'), 'A hybrid replacement should be identified.');
foreach (array('price_ore', 'club_count') as $field) {
	$delta = array_sum(array_map(static fn($change) => ($change[1][$field] ?? 0) - ($change[0][$field] ?? 0), $changes));
	check($delta === array_sum(array_column($after, $field)) - array_sum(array_column($before, $field)), 'Differences must reconcile for ' . $field);
}
echo "Quick Build budget cases passed\n";

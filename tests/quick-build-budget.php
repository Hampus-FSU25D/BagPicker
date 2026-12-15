<?php
// Run with php tests/quick-build-budget.php.
if (PHP_SAPI !== 'cli') {
	exit;
}
define('ABSPATH', __DIR__);
function add_action(...$arguments) {}
function bagpicker_iron_types() {
	return array('gi' => 'Game improvement', 'players_distance' => 'Players distance');
}
require __DIR__ . '/../plugin/bagpicker/quick-build.php';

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
$base = $high['recommendations'][0];
check($base['club_count'] > $low['recommendations'][0]['club_count'], 'A higher budget must unlock useful clubs together in Balanced.');
$units = array_column($base['items'], null, 'role');
check(isset($units['extra_long'], $units['extra_wedge']), 'Balanced should be able to combine a wood/hybrid and the wedge upgrade.');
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
$explanation = $result['recommendations'][0]['budget_explanation'];
foreach (array('needs_covered', 'limited_assortment', 'no_compatible_long', 'no_compatible_wedge', 'stock_limited') as $reason) {
	check(isset($explanation[$reason]), 'Unused budget should distinguish ' . $reason);
}
$stock = $catalog;
$stock['fairwaywoods'][0]['stock_pool'] = $stock['hybrider'][0]['stock_pool'] = 999;
$stock['fairwaywoods'][0]['available_quantity'] = $stock['hybrider'][0]['available_quantity'] = 1;
$result = bagpicker_quick_build_search($profile, $stock);
foreach ($result['recommendations'] as $recommendation) {
	check(!isset(array_column($recommendation['items'], null, 'role')['extra_long']), 'Two clubs cannot share one available unit.');
}
$oversized = $catalog;
$oversized['jarnset'] = array($catalog['jarnset'][0]);
$extra_irons = array_map(static fn($club, $loft) => array('club' => $club, 'loft' => $loft),
	array('1', '2', '3', '4'), array(14, 17, 20, 22));
$oversized['jarnset'][0]['set_clubs'] = array_merge($extra_irons, $iron);
$oversized['jarnset'][0]['club_count'] = 10;
foreach (bagpicker_quick_build_search($profile, $oversized)['recommendations'] as $result) {
	check($result['club_count'] <= 14, 'Optional equipment cannot push a ten-club iron set past 14.');
}
echo "Quick Build budget cases passed\n";

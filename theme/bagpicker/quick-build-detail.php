<?php
$items = array_column($recommendation['items'], null, 'role');
$analysis = $recommendation['loft_analysis'];
$allocation = $recommendation['actual_allocation_ore'] + array('remaining' => $recommendation['remaining_ore']);
$budget_labels = array(
	'tee' => $items['tee']['category'] === 'drivers' ? 'Driver' : 'Utslagsklubba',
	'long' => 'Långa klubbor',
	'irons' => 'Järnset',
	'wedges' => 'Wedgar',
	'putter' => 'Putter',
	'bag' => 'Golfbag',
);
$groups = array();
foreach ($physical[$index] as $club) {
	$group = in_array($club['category'], array('drivers', 'fairwaywoods', 'hybrider'), true) ? 'long' : $club['category'];
	$groups[$group][] = $club;
}
$group_labels = array(
	'long' => 'Långa klubbor',
	'jarnset' => bagpicker_quick_build_name($items['irons']['name']) . ' · ' . explode(' · ', bagpicker_quick_build_spec($items['irons']))[0],
	'wedgar' => 'Wedgar',
	'putters' => 'Putter',
);
$notes = array_diff($recommendation['warnings'], $analysis['warnings'], array('Golfbagen kostar mer än det mjuka riktvärdet på 10 procent.'));
$budget_info = $recommendation['budget_explanation'] ?? array();
$remaining_help = isset($budget_info['needs_covered']) ? 'Förslaget täcker de viktigaste klubbvalen.' : '';
if (isset($budget_info['limited_assortment'], $budget_info['stock_limited'])) {
	$remaining_help .= ' Få modeller och utföranden finns i lager för din fattning.';
} elseif (isset($budget_info['limited_assortment'])) {
	$remaining_help .= ' Urvalet av modeller för din fattning är begränsat.';
} elseif (isset($budget_info['stock_limited'])) {
	$remaining_help .= ' Vissa utföranden är tillfälligt slut.';
} elseif (isset($budget_info['no_compatible_long']) || isset($budget_info['no_compatible_wedge'])) {
	$remaining_help .= ' De tillgängliga klubbvalen begränsar vilka tillskott som passar.';
}
?>
<div class="quick-build__plan<?php echo $recommendation['strategy'] === $selected ? ' is-default' : ''; ?>" id="qb-plan-<?php echo esc_attr($recommendation['strategy']); ?>" tabindex="-1">
	<h4 class="screen-reader-text"><?php echo esc_html($recommendation['label']); ?></h4>
	<?php if ($recommendation['strategy'] === 'complete' && $completion_message) : ?>
		<p class="quick-build__rack-note"><?php echo esc_html($completion_message); ?></p>
	<?php endif; ?>

	<div class="quick-build__equipment-groups">
		<?php foreach ($groups as $group => $clubs) : ?>
			<div class="quick-build__equipment-group" data-group="<?php echo esc_attr($group); ?>" role="group" aria-labelledby="<?php echo esc_attr('qb-group-' . $index . '-' . $group); ?>">
				<strong id="<?php echo esc_attr('qb-group-' . $index . '-' . $group); ?>"><?php echo esc_html($group_labels[$group]); ?></strong>
				<ul class="quick-build__club-rack" role="list">
					<?php foreach ($clubs as $club) :
						$is_changed = $index > 0 && !in_array($club['key'], $base_keys, true);
						?>
						<li<?php echo $is_changed ? ' class="is-changed"' : ''; ?>>
							<?php bagpicker_quick_build_club_icon($club['category']); ?>
							<span aria-hidden="true"><?php echo esc_html($club['label']); ?></span>
							<span class="screen-reader-text"><?php echo esc_html($club['label'] . ' · ' . ($group === 'jarnset' ? 'Ur järnsetet' : $club['name']) . ($is_changed ? ' · Tillagd eller ändrad jämfört med ' . $base_label : '')); ?></span>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>
		<?php endforeach; ?>
	</div>
	<?php if (isset($items['bag'])) : ?>
		<div class="quick-build__bag"><strong>Golfbag</strong> <?php bagpicker_quick_build_product_link($items['bag']); ?></div>
	<?php endif; ?>
	<?php if ($items['tee']['category'] !== 'drivers') : ?>
		<p class="quick-build__rack-note">
			<?php bagpicker_context_help($categories[$items['tee']['category']] . ' för utslag',
				isset($result['minimum_driver_ore']) && $result['minimum_driver_ore'] <= $budget
					? 'En annan utslagsklubba ger plats för fler användbara klubbor inom budgeten.'
					: 'Den här klubban fungerar som utslagsklubba i förslaget.'); ?>
		</p>
	<?php endif; ?>
	<?php foreach ($notes as $note) : ?><p class="quick-build__rack-note"><?php echo esc_html($note); ?></p><?php endforeach; ?>

	<details class="quick-build__disclosure quick-build__explanation">
		<summary>Produkter och specifikationer</summary>
		<ul class="quick-build__items" role="list">
			<?php foreach ($rows as $row) :
				$item = $row['cells'][$index] ?? null;
				if (!$item) {
					continue;
				}
				?>
				<li>
					<span class="quick-build__product-icon" aria-hidden="true">
						<?php if ($item['category'] !== 'golfbagar') : ?><?php bagpicker_quick_build_club_icon($item['category']); ?><?php endif; ?>
					</span>
					<div>
						<span class="screen-reader-text"><?php echo esc_html($categories[$item['category']]); ?></span>
						<?php bagpicker_quick_build_product_link($item); ?>
					</div>
					<span class="quick-build__price"><?php echo esc_html(bagpicker_quick_build_price($item['price_ore'])); ?></span>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php if ($recommendation['iron_type']) : ?><p><?php echo esc_html($recommendation['reasons'][1]); ?></p><?php endif; ?>
	</details>

	<div class="quick-build__detail-grid">
		<section class="quick-build__budget" aria-label="Budget">
			<div class="quick-build__budget-summary">
				<span>Totalt <strong><?php echo esc_html(bagpicker_quick_build_price($recommendation['total_ore'])); ?></strong></span>
				<span>Kvar <strong><?php
					$remaining = bagpicker_quick_build_price($recommendation['remaining_ore']);
					if ($remaining_help) {
						bagpicker_context_help($remaining, trim($remaining_help), $remaining . ' kvar av budgeten');
					} else {
						echo esc_html($remaining);
					}
				?></strong></span>
			</div>
			<div class="quick-build__budget-bar" aria-hidden="true">
				<?php foreach ($allocation as $role => $amount) : ?>
					<?php if ($amount > 0) : ?><span data-budget-role="<?php echo esc_attr($role); ?>" style="flex:<?php echo esc_attr($amount); ?> 1 0%"></span><?php endif; ?>
				<?php endforeach; ?>
			</div>
			<dl class="quick-build__budget-list">
				<?php foreach ($budget_labels as $role => $label) :
					if ($allocation[$role] === 0) {
						continue;
					}
					?>
					<dt><span class="quick-build__budget-key" data-budget-role="<?php echo esc_attr($role); ?>" aria-hidden="true"></span><?php echo esc_html($label); ?></dt>
					<dd><?php echo esc_html(bagpicker_quick_build_price($allocation[$role])); ?></dd>
				<?php endforeach; ?>
			</dl>
		</section>
		<section class="quick-build__wedge-view" aria-label="Loftsteg mellan wedgar">
			<?php bagpicker_quick_build_render_wedge_scale($analysis['wedge_gaps']); ?>
			<details class="quick-build__disclosure quick-build__explanation">
				<summary>Fullständig loftanalys</summary>
				<?php bagpicker_quick_build_render_loft($analysis); ?>
			</details>
		</section>
	</div>
	<button class="button button--primary" type="submit" form="qb-build-form" name="qb_cart" value="<?php echo esc_attr($recommendation['strategy']); ?>" <?php disabled($purchase_disabled); ?>>Lägg <?php echo esc_html($recommendation['label']); ?> i varukorgen</button>
</div>

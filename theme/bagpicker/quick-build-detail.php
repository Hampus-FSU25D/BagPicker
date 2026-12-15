<?php
$items = array_column($recommendation['items'], null, 'role');
$analysis = $recommendation['loft_analysis'];
$overlap = in_array(0.0, array_column($analysis['gaps'], 'gap'), true);
$allocation = $recommendation['actual_allocation_ore'] + array('remaining' => $recommendation['remaining_ore']);
$budget_labels = array(
	'tee' => $items['tee']['category'] === 'drivers' ? 'Driver' : $categories[$items['tee']['category']] . ' för utslag',
	'long' => 'Övriga långa klubbor',
	'irons' => 'Järnset',
	'wedges' => 'Wedgar',
	'putter' => 'Putter',
	'bag' => 'Golfbag',
	'remaining' => 'Kvar av budgeten',
);
$club_delta = $index > 0 && array_filter($physical[$index], static fn($club) => !in_array($club['key'], $base_keys, true));
$notes = array_diff($recommendation['warnings'], $analysis['warnings'], array('Golfbagen kostar mer än det mjuka riktvärdet på 10 procent.'));
?>
<div class="quick-build__plan<?php echo $recommendation['strategy'] === $selected ? ' is-default' : ''; ?>" id="qb-plan-<?php echo esc_attr($recommendation['strategy']); ?>" tabindex="-1">
	<header class="quick-build__plan-header">
		<h4><?php echo esc_html($recommendation['label']); ?></h4>
		<p><?php echo esc_html(bagpicker_quick_build_price($recommendation['total_ore'])); ?></p>
	</header>
	<?php bagpicker_quick_build_club_count($recommendation['club_count']); ?>
	<?php if ($recommendation['strategy'] === 'complete' && $completion_message) : ?>
		<p class="quick-build__rack-note"><?php echo esc_html($completion_message); ?></p>
	<?php endif; ?>

	<ul class="quick-build__club-rack" role="list" aria-label="Klubbor i uppsättningen">
		<?php foreach ($physical[$index] as $club) :
			$is_changed = $index > 0 && !in_array($club['key'], $base_keys, true);
			?>
			<li<?php echo $is_changed ? ' class="is-changed"' : ''; ?>>
				<?php bagpicker_quick_build_club_icon($club['category']); ?>
				<span aria-hidden="true"><?php echo esc_html($club['label']); ?></span>
				<span class="screen-reader-text"><?php echo esc_html($club['label'] . ' · ' . $club['name'] . ($is_changed ? ' · Tillagd eller ändrad jämfört med ' . $base_label : '')); ?></span>
			</li>
		<?php endforeach; ?>
	</ul>
	<p class="quick-build__rack-note">Varje järn räknas som en klubba. Järnsetet köps som en produkt.<?php if ($club_delta) : ?> <span>Markerade klubbor har lagts till eller ändrats jämfört med <?php echo esc_html($base_label); ?>.</span><?php endif; ?></p>
	<?php if (isset($items['extra_long'])) : ?>
		<p class="quick-build__rack-note">De två långa klubborna ger olika loft före järnsetet.</p>
	<?php endif; ?>
	<?php if (isset($items['bag'])) : ?>
		<div class="quick-build__bag"><strong>Golfbag ingår</strong> <?php bagpicker_quick_build_product_link($items['bag']); ?></div>
	<?php endif; ?>

	<details class="quick-build__explanation">
		<summary>Visa produkter och specifikationer</summary>
		<ul class="quick-build__items" role="list">
			<?php foreach ($rows as $row) :
				$item = $row['cells'][$index] ?? null;
				if (!$item) {
					continue;
				}
				?>
				<li>
					<div>
						<span class="quick-build__role"><?php echo esc_html($categories[$item['category']]); ?></span>
						<?php bagpicker_quick_build_product_link($item); ?>
					</div>
					<span class="quick-build__price"><?php echo esc_html(bagpicker_quick_build_price($item['price_ore'])); ?></span>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php if ($recommendation['iron_type']) : ?>
			<p><?php echo esc_html($recommendation['reasons'][1]); ?></p>
		<?php endif; ?>
		<?php if ($items['tee']['category'] === 'drivers') : ?>
			<p>Driverloftet är den valda variantens märkta loft. Personligt loft provas ut individuellt.</p>
		<?php endif; ?>
	</details>

	<div class="quick-build__detail-grid">
		<section class="quick-build__budget">
			<h5>Så används din budget</h5>
			<div class="quick-build__budget-bar" aria-hidden="true">
				<?php foreach ($budget_labels as $role => $label) : ?>
					<?php if ($allocation[$role] > 0) : ?><span data-budget-role="<?php echo esc_attr($role); ?>" style="flex:<?php echo esc_attr($allocation[$role]); ?> 1 0%"></span><?php endif; ?>
				<?php endforeach; ?>
			</div>
			<dl class="quick-build__budget-list">
				<?php foreach ($budget_labels as $role => $label) :
					if ($allocation[$role] === 0 && $role !== 'remaining') {
						continue;
					}
					?>
					<dt><span class="quick-build__budget-key" data-budget-role="<?php echo esc_attr($role); ?>" aria-hidden="true"></span><?php echo esc_html($label); ?></dt>
					<dd><?php echo esc_html(bagpicker_quick_build_price($allocation[$role])); ?></dd>
				<?php endforeach; ?>
			</dl>
			<?php if (!empty($recommendation['budget_explanation'])) : ?>
				<details class="quick-build__explanation" open>
					<summary>Varför finns pengar kvar?</summary>
					<?php foreach ($recommendation['budget_explanation'] as $message) : ?><p><?php echo esc_html($message); ?></p><?php endforeach; ?>
				</details>
			<?php endif; ?>
			<details class="quick-build__explanation">
				<summary>Visa budgetens riktvärden</summary>
				<p>Förslaget utgår från en tänkt fördelning av klubbarnas budget.</p>
				<dl class="quick-build__budget-list">
					<?php foreach ($recommendation['budget_weights_percent'] as $role => $weight) : ?>
						<dt><?php echo esc_html($budget_labels[$role]); ?></dt>
						<dd><?php echo esc_html($weight . ' % · ' . bagpicker_quick_build_price($recommendation['budget_targets_ore'][$role])); ?></dd>
					<?php endforeach; ?>
				</dl>
			</details>
		</section>
		<section class="quick-build__wedge-view">
			<h5>Loftsteg från pitching wedge</h5>
			<?php bagpicker_quick_build_render_wedge_scale($analysis['wedge_gaps']); ?>
			<details class="quick-build__explanation">
				<summary>Visa loft för alla klubbor med kända värden</summary>
				<?php bagpicker_quick_build_render_loft($analysis); ?>
			</details>
		</section>
	</div>
	<?php if ($notes || $analysis['missing'] || $overlap || $items['tee']['category'] !== 'drivers') : ?>
		<div class="quick-build__warnings">
			<strong>Bra att veta</strong>
			<ul>
				<?php if ($items['tee']['category'] !== 'drivers') : ?>
					<li><?php echo esc_html(bagpicker_quick_build_name($items['tee']['name'])); ?> används för utslag.
						<?php if (isset($result['minimum_driver_ore']) && $result['minimum_driver_ore'] <= $budget) : ?>
							Det ger plats för fler användbara klubbor inom budgeten.
						<?php else : ?>
							<?php echo isset($result['minimum_driver_ore']) ? 'En uppsättning med driver kostar mer än din budget.' : 'Det tillgängliga sortimentet innehåller en uppsättning med en annan utslagsklubba.'; ?>
						<?php endif; ?>
					</li>
				<?php endif; ?>
				<?php if ($analysis['missing']) : ?><li>Loft saknas för några klubbor. Du hittar dem i den fullständiga loftöversikten.</li><?php endif; ?>
				<?php if ($overlap) : ?><li>Några klubbor har samma loft. De kan ändå ha olika användning. Du hittar dem i den fullständiga loftöversikten.</li><?php endif; ?>
				<?php foreach ($notes as $note) : ?><li><?php echo esc_html($note); ?></li><?php endforeach; ?>
			</ul>
		</div>
	<?php endif; ?>
	<button class="button button--primary" type="submit" form="qb-build-form" name="qb_cart" value="<?php echo esc_attr($recommendation['strategy']); ?>" <?php disabled($purchase_disabled); ?>>Lägg <?php echo esc_html($recommendation['label']); ?> i varukorgen</button>
</div>

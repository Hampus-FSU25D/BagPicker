<?php
$profile = $result['profile'];
$budget = $profile['budget_ore'];
$categories = bagpicker_quick_build_categories();
$rows = bagpicker_quick_build_equipment_rows($recommendations);
$columns = count($recommendations);
$feedback = $state['cart_feedback'] ?? null;
$warning_strategies = array();
foreach ($recommendations as $recommendation) {
	foreach (array_unique($recommendation['warnings']) as $warning) {
		$warning_strategies[$warning][] = $recommendation['label'];
	}
}
$shared_warnings = array_filter($warning_strategies, static fn($strategies) => count($strategies) > 1);
$preference = array('forgiving' => 'Förlåtande', 'balanced' => 'Balanserad', 'control' => 'Kontroll')[$profile['preference']];
$hcp = $profile['handicap'];
$handicap = $hcp === null ? 'Nybörjare utan HCP' : 'HCP ' . ($hcp < 0 ? '+' : '') . str_replace('.', ',', (string) abs($hcp));
$bag = $profile['include_bag'] ? ($profile['bag_type'] ? 'Golfbag önskas · ' . bagpicker_quick_build_bag_label($profile['bag_type']) : 'Golfbag önskas') : 'Utan golfbag';
$purchase_disabled = empty($state['result_id']) || !empty($state['outdated']);
?>
<section class="quick-build__results" aria-labelledby="qb-result-title" data-result-form="<?php echo esc_attr(wp_json_encode($state['result_form'] ?? null)); ?>">
	<h2 id="qb-result-title" tabindex="-1">Dina utrustningsförslag</h2>
	<p class="quick-build__profile"><?php echo esc_html(implode(' · ', array(bagpicker_quick_build_price($budget), $handicap, $profile['handedness'] === 'left' ? 'Vänsterfattad' : 'Högerfattad', $preference, $bag))); ?></p>
	<p class="quick-build__notice quick-build__stale" role="status" <?php if (empty($state['outdated'])) : ?>hidden<?php endif; ?>>Formuläret har ändrats. Visa nya utrustningsförslag eller återställ dina tidigare val innan du lägger till en uppsättning.</p>
	<?php if ($feedback && $feedback['status'] !== 'outdated') : ?>
		<div id="qb-cart-feedback" class="quick-build__notice" tabindex="-1">
			<?php if ($feedback['status'] === 'added') : ?>
				<h3>Uppsättningen ligger i varukorgen</h3>
				<p><?php echo esc_html(sprintf('%s · %s · %d klubbor', $feedback['label'], bagpicker_quick_build_price($feedback['total_ore']), $feedback['club_count'])); ?></p>
				<a class="button button--primary" data-qb-cart-link href="<?php echo esc_url(wc_get_cart_url()); ?>">Till varukorgen</a>
			<?php elseif (in_array($feedback['status'], array('price_confirmation', 'over_budget'), true)) : ?>
				<h3><?php echo $feedback['status'] === 'over_budget' ? 'Det nya priset överskrider budgeten' : 'Priset har ändrats'; ?></h3>
				<p><?php echo esc_html(sprintf('%s · tidigare %s · nu %s', $feedback['label'], bagpicker_quick_build_price($feedback['original_total_ore']), bagpicker_quick_build_price($feedback['total_ore']))); ?></p>
				<ul>
					<?php foreach ($feedback['changes'] as $change) : ?>
						<li><?php echo esc_html(sprintf('%s · %s → %s', bagpicker_quick_build_name($change['name']), bagpicker_quick_build_price($change['from_ore']), bagpicker_quick_build_price($change['to_ore']))); ?></li>
					<?php endforeach; ?>
				</ul>
				<?php if ($feedback['status'] === 'price_confirmation') : ?>
					<p><?php echo esc_html(bagpicker_quick_build_price($feedback['remaining_ore'])); ?> kvar av budgeten.</p>
					<button class="button button--primary" type="submit" form="qb-build-form" name="qb_cart" value="<?php echo esc_attr('confirm:' . $feedback['strategy']); ?>" <?php disabled($purchase_disabled); ?>>Godkänn priset och lägg i varukorgen</button>
				<?php else : ?>
					<p><?php echo esc_html(bagpicker_quick_build_price(-$feedback['remaining_ore'])); ?> över budget. Visa nya förslag för de aktuella priserna.</p>
				<?php endif; ?>
			<?php else :
				$messages = array(
					'unavailable' => in_array($feedback['reason'] ?? '', array('out_of_stock', 'backorder', 'cart_stock'), true)
						? 'Det finns inte tillräckligt i lager för uppsättningen och det som redan ligger i varukorgen.' : 'En artikel i uppsättningen är inte längre tillgänglig för köp här.',
					'catalog_changed' => 'Ett utförande har ändrats. Visa nya utrustningsförslag.',
					'invalid_or_expired' => 'Det valda förslaget är inte längre giltigt. Visa nya utrustningsförslag.',
					'invalid_configuration' => 'Uppsättningen kunde inte verifieras. Visa nya utrustningsförslag.',
					'addition_failed' => 'Uppsättningen kunde inte läggas till. Din tidigare varukorg har återställts.',
					'busy' => 'En varukorgsåtgärd pågår. Vänta ett ögonblick och försök igen.',
				); ?>
				<h3>Uppsättningen kunde inte läggas till</h3>
				<p><?php echo esc_html($messages[$feedback['status']] ?? 'Försök igen eller visa nya utrustningsförslag.'); ?></p>
				<?php if (!empty($feedback['name'])) : ?><p>Berörd artikel: <?php echo esc_html(bagpicker_quick_build_name($feedback['name'])); ?></p><?php endif; ?>
			<?php endif; ?>
		</div>
	<?php endif; ?>
	<div class="quick-build__result-grid">
		<?php foreach ($recommendations as $index => $recommendation) :
			$items = array_column($recommendation['items'], null, 'role');
			$baseline = array_column($recommendations[0]['items'], null, 'role');
			$description = 'En komplett uppsättning med fokus på prisvärda val.';
			if ($recommendation['strategy'] === 'iron_focused') {
				$added_clubs = $items['irons']['club_count'] - $baseline['irons']['club_count'];
				$description = $added_clubs === 1 ? 'Järnsetet innehåller en extra klubba jämfört med det balanserade förslaget.'
					: sprintf('Järnsetet innehåller %d fler klubbor än det balanserade förslaget.', $added_clubs);
			} elseif ($recommendation['strategy'] === 'short_game_focused') {
				$description = sprintf('En extra wedge på %s delar gapet mellan pitching wedge och sandwedge.', bagpicker_product_loft_label($items['extra_wedge']['loft']));
			}
			$warnings = array_diff($recommendation['warnings'], array_keys($shared_warnings));
			?>
			<article class="quick-build__result">
				<header>
					<h3><?php echo esc_html($recommendation['label']); ?></h3>
					<p class="quick-build__total"><?php echo esc_html(bagpicker_quick_build_price($recommendation['total_ore'])); ?></p>
					<p><?php echo esc_html(sprintf('%d klubbor · %s kvar', $recommendation['club_count'], bagpicker_quick_build_price($recommendation['remaining_ore']))); ?></p>
					<p><?php echo esc_html(bagpicker_quick_build_utilization($recommendation, $budget)); ?> av budgeten</p>
				</header>
				<div class="quick-build__card-action">
					<p><?php echo esc_html($description); ?></p>
					<button class="button button--primary" type="submit" form="qb-build-form" name="qb_cart" value="<?php echo esc_attr($recommendation['strategy']); ?>" <?php disabled($purchase_disabled); ?>>Lägg hela uppsättningen i varukorgen</button>
				</div>
				<?php if ($warnings) : ?>
					<div class="quick-build__warnings">
						<strong>Att tänka på</strong>
						<ul><?php foreach ($warnings as $warning) : ?><li><?php echo esc_html(bagpicker_quick_build_name($warning)); ?></li><?php endforeach; ?></ul>
					</div>
				<?php endif; ?>
				<details class="quick-build__explanation">
					<summary>Utrustning och specifikationer</summary>
					<?php if ($items['tee']['category'] !== 'drivers') : ?>
						<p><?php echo esc_html(bagpicker_quick_build_name($items['tee']['name'])); ?> används från tee. <?php echo isset($result['minimum_driver_ore']) ? 'En komplett uppsättning med driver kostar mer än din budget.' : 'En komplett uppsättning med driver saknas i det tillgängliga sortimentet.'; ?></p>
					<?php endif; ?>
					<?php if ($recommendation['iron_type']) : ?>
						<p><?php echo esc_html($recommendation['reasons'][1]); ?></p>
					<?php endif; ?>
					<ul class="quick-build__items">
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
					<p>Klubbantalet räknar varje järn. Järnsetet köps som en produkt.</p>
				</details>
				<details class="quick-build__explanation">
					<summary>Budget och riktvärden</summary>
					<?php
					$spending = array();
					foreach ($recommendation['items'] as $item) {
						$category = $item['category'];
						$spending[$category] = ($spending[$category] ?? 0) + $item['price_ore'] * $item['quantity'];
					}
					?>
					<dl class="quick-build__budget-list">
						<dt>Din totalbudget</dt><dd><?php echo esc_html(bagpicker_quick_build_price($budget)); ?></dd>
						<?php foreach (array_intersect_key($categories, $spending) as $category => $label) : ?>
							<dt><?php echo esc_html($label); ?></dt><dd><?php echo esc_html(bagpicker_quick_build_price($spending[$category])); ?></dd>
						<?php endforeach; ?>
						<dt>Utrustning totalt</dt><dd><?php echo esc_html(bagpicker_quick_build_price($recommendation['total_ore'])); ?></dd>
						<dt>Kvar av budgeten</dt><dd><?php echo esc_html(bagpicker_quick_build_price($recommendation['remaining_ore'])); ?></dd>
					</dl>
					<p>Mjuka riktvärden för klubbarna, med bagens faktiska pris avdraget om den ingår.</p>
					<dl class="quick-build__budget-list">
						<?php foreach (array('tee' => 'Tee-utrustning', 'long' => 'Övriga långa klubbor', 'irons' => 'Järnset', 'wedges' => 'Wedgar', 'putter' => 'Putter') as $role => $label) : ?>
							<dt><?php echo esc_html($label); ?></dt><dd><?php echo esc_html($recommendation['budget_weights_percent'][$role] . ' % · ' . bagpicker_quick_build_price($recommendation['budget_targets_ore'][$role])); ?></dd>
						<?php endforeach; ?>
					</dl>
				</details>
				<details class="quick-build__explanation">
					<summary>Loft och loftgap</summary>
					<?php bagpicker_quick_build_render_loft($recommendation['loft_analysis']); ?>
					<p>Loft anges i grader. Samma loft kan ge olika slaglängder. 4–6° är en generell referens för wedgegap.</p>
				</details>
			</article>
		<?php endforeach; ?>
	</div>
	<?php if ($shared_warnings) : ?>
		<div class="quick-build__common-warnings" id="qb-shared-warnings"><strong>Varningar som gäller flera förslag</strong>
			<ul><?php foreach ($shared_warnings as $warning => $strategies) : ?>
				<li><strong><?php echo esc_html(implode(' och ', $strategies)); ?></strong> · <?php echo esc_html(bagpicker_quick_build_name($warning)); ?></li>
			<?php endforeach; ?></ul>
		</div>
	<?php endif; ?>

	<?php if ($columns > 1) : ?>
		<section class="quick-build__comparison">
			<h3 id="qb-comparison-title">Jämför uppsättningarna</h3>
			<label class="quick-build__check quick-build__difference-control" hidden><input type="checkbox" id="qb-only-differences"> Visa endast skillnader</label>
			<p id="qb-comparison-help">Markerade rader visar skillnader. På en smal skärm kan du rulla tabellen i sidled.</p>
			<div class="quick-build__comparison-scroll" role="region" aria-labelledby="qb-comparison-title" aria-describedby="qb-comparison-help" tabindex="0">
				<table>
					<thead><tr><th scope="col">Utrustning</th><?php foreach ($recommendations as $recommendation) : ?><th scope="col"><?php echo esc_html($recommendation['label']); ?></th><?php endforeach; ?></tr></thead>
					<tbody>
						<?php
						$metrics = array(
							'Totalpris' => array_map('bagpicker_quick_build_price', array_column($recommendations, 'total_ore')),
							'Kvar av budgeten' => array_map('bagpicker_quick_build_price', array_column($recommendations, 'remaining_ore')),
							'Använd budget' => array_map(static fn($rec) => bagpicker_quick_build_utilization($rec, $budget), $recommendations),
							'Antal klubbor' => array_column($recommendations, 'club_count'),
						);
						foreach ($metrics as $label => $cells) : ?>
							<tr data-difference="<?php echo count(array_unique($cells)) > 1 ? 'yes' : 'no'; ?>"><th scope="row"><?php echo esc_html($label); ?></th><?php foreach ($cells as $cell) : ?><td><?php echo esc_html($cell); ?></td><?php endforeach; ?></tr>
						<?php endforeach; ?>
						<?php foreach ($rows as $row) :
							$first = reset($row['cells']);
							$label = $categories[$row['category']];
							if ($row['category'] === 'wedgar' && $first['loft'] !== null) {
								$label = 'Wedge ' . bagpicker_product_loft_label($first['loft']);
							}
							?>
							<tr data-difference="<?php echo bagpicker_quick_build_has_difference($row['cells'], $columns) ? 'yes' : 'no'; ?>">
								<th scope="row"><?php echo esc_html($label); ?></th>
								<?php foreach ($recommendations as $index => $recommendation) : ?>
									<td>
										<?php if (isset($row['cells'][$index])) :
											$item = $row['cells'][$index];
											bagpicker_quick_build_product_link($item);
											if ($item['role'] === 'tee' && $item['category'] !== 'drivers') : ?><span class="quick-build__configuration">Används från tee</span><?php endif;
										else : ?>–<?php endif; ?>
									</td>
								<?php endforeach; ?>
							</tr>
						<?php endforeach; ?>
						<?php
						$chains = array_map(static fn($rec) => bagpicker_quick_build_wedge_chain($rec['loft_analysis']['wedge_gaps']), $recommendations);
						$loft_warnings = array_column(array_column($recommendations, 'loft_analysis'), 'warnings');
						?>
						<tr data-difference="<?php echo count(array_unique($chains)) > 1 ? 'yes' : 'no'; ?>"><th scope="row">Loftgap från PW</th><?php foreach ($chains as $chain) : ?><td><?php echo esc_html($chain); ?></td><?php endforeach; ?></tr>
						<tr data-difference="<?php echo count(array_unique(array_map('wp_json_encode', $loft_warnings))) > 1 ? 'yes' : 'no'; ?>">
							<th scope="row">Loftvarningar</th>
							<?php foreach ($loft_warnings as $warnings) : ?>
								<td>
									<?php echo $warnings ? esc_html(implode(' ', array_map('bagpicker_quick_build_name', array_diff($warnings, array_keys($shared_warnings))))) : '–'; ?>
									<?php if (array_intersect($warnings, array_keys($shared_warnings))) : ?><a href="#qb-shared-warnings">Se gemensamma varningar</a><?php endif; ?>
								</td>
							<?php endforeach; ?>
						</tr>
					</tbody>
				</table>
			</div>
		</section>
	<?php endif; ?>
</section>

<?php
$profile = $result['profile'];
$budget = $profile['budget_ore'];
$categories = bagpicker_quick_build_categories();
$rows = bagpicker_quick_build_equipment_rows($recommendations);
$columns = count($recommendations);
$feedback = $state['cart_feedback'] ?? null;
$baseline = $recommendations[0];
$base_label = $baseline['label'];
$completion_message = bagpicker_quick_build_completion_message($result['completion']);
$selected = $feedback['strategy'] ?? $baseline['strategy'];
if (!in_array($selected, array_column($recommendations, 'strategy'), true)) {
	$selected = $baseline['strategy'];
}
$physical = array_map('bagpicker_quick_build_physical_clubs', $recommendations);
$base_keys = array_column($physical[0], 'key');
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
	<?php bagpicker_quick_build_club_symbols(); ?>
	<div class="quick-build__result-grid">
		<?php foreach ($recommendations as $index => $recommendation) :
			$description = match ($recommendation['strategy']) {
				'value' => 'Ett prisvärt grundset med de viktigaste klubborna.',
				'complete' => 'Så många användbara klubbval som ryms i budgeten, upp till 14 klubbor.',
				default => 'Klubbval för långa slag, inspel och närspel.',
			};
			$club_delta = $recommendation['club_count'] - $baseline['club_count'];
			$change = match ($club_delta) {
				1 => '1 klubb till',
				-1 => '1 klubb färre',
				0 => 'Andra klubbval',
				default => sprintf('%d %s', abs($club_delta), $club_delta > 0 ? 'fler klubbor' : 'färre klubbor'),
			};
			$delta = $recommendation['total_ore'] - $baseline['total_ore'];
			?>
			<article class="quick-build__result">
				<h3><?php echo esc_html($recommendation['label']); ?></h3>
				<p><?php echo esc_html($description); ?></p>
				<p class="quick-build__total"><?php echo esc_html(bagpicker_quick_build_price($recommendation['total_ore'])); ?></p>
				<p class="quick-build__card-meta"><?php echo esc_html(bagpicker_quick_build_price($recommendation['remaining_ore'])); ?> kvar av budgeten</p>
				<?php bagpicker_quick_build_club_count($recommendation['club_count']); ?>
				<?php if ($index > 0) : ?>
					<p class="quick-build__card-delta"><?php echo esc_html($change . ' · ' . ($delta === 0 ? 'samma pris som' : bagpicker_quick_build_price(abs($delta)) . ($delta > 0 ? ' mer än' : ' mindre än')) . ' ' . $base_label); ?></p>
				<?php endif; ?>
				<div class="quick-build__card-action">
					<button class="button button--primary" type="submit" form="qb-build-form" name="qb_cart" value="<?php echo esc_attr($recommendation['strategy']); ?>" <?php disabled($purchase_disabled); ?>>Lägg i varukorgen<span class="screen-reader-text"> – <?php echo esc_html($recommendation['label']); ?></span></button>
					<a href="#qb-plan-<?php echo esc_attr($recommendation['strategy']); ?>">Visa utrustningen<span class="screen-reader-text"> – <?php echo esc_html($recommendation['label']); ?></span></a>
				</div>
			</article>
		<?php endforeach; ?>
	</div>
	<p class="quick-build__options-note">Du får spela med upp till 14 klubbor. En mindre uppsättning räcker ofta bra när du börjar spela.</p>
	<?php if ($columns < count(bagpicker_quick_build_strategies())) : ?>
		<p class="quick-build__options-note">När flera strategier ger samma uppsättning visas den bara en gång.</p>
		<?php if ($completion_message && !in_array('complete', array_column($recommendations, 'strategy'), true)) : ?>
			<p class="quick-build__options-note"><?php echo esc_html($completion_message); ?></p>
		<?php endif; ?>
	<?php endif; ?>

	<?php if ($columns > 1) : ?>
		<section class="quick-build__differences" aria-labelledby="qb-differences-title">
			<h3 id="qb-differences-title">Vad skiljer förslagen?</h3>
			<p>Här ser du vilka klubbval som skiljer sig från <?php echo esc_html($base_label); ?>.</p>
			<?php foreach (array_slice($recommendations, 1, null, true) as $index => $recommendation) :
				$changes = bagpicker_quick_build_changes($baseline['items'], $recommendation['items']);
				$gaps = $recommendation['loft_analysis']['wedge_gaps'];
				$base_gaps = $baseline['loft_analysis']['wedge_gaps'];
				?>
				<div class="quick-build__difference">
					<h4><?php echo esc_html($recommendation['label']); ?></h4>
					<div>
						<ul class="quick-build__equipment-changes" role="list">
							<?php foreach ($changes as [$old, $new]) :
								$price = ($new['price_ore'] ?? 0) - ($old['price_ore'] ?? 0);
								$count = ($new['club_count'] ?? 0) - ($old['club_count'] ?? 0);
								$old_irons = array_column($old['set_clubs'] ?? array(), 'club');
								$new_irons = array_column($new['set_clubs'] ?? array(), 'club');
								$added_irons = array_diff($new_irons, $old_irons);
								$removed_irons = array_diff($old_irons, $new_irons);
								$category = ($new ?? $old)['category'];
								?>
								<li>
									<?php if ($category !== 'golfbagar') : ?><?php bagpicker_quick_build_club_icon($category); ?><?php endif; ?>
									<div>
										<strong><?php echo esc_html(bagpicker_quick_build_change_label($old, $new)); ?></strong>
										<?php if ($added_irons) : ?><span><?php echo esc_html('Tillagda järn · ' . implode(', ', $added_irons)); ?></span><?php endif; ?>
										<?php if ($removed_irons) : ?><span><?php echo esc_html('Borttagna järn · ' . implode(', ', $removed_irons)); ?></span><?php endif; ?>
									</div>
									<span class="quick-build__change-amount"><?php echo esc_html(($price > 0 ? '+' : ($price < 0 ? '−' : '')) . bagpicker_quick_build_price(abs($price))); ?>
										<?php if ($count) : ?><small><?php echo esc_html(($count > 0 ? '+' : '−') . abs($count) . (abs($count) === 1 ? ' klubb' : ' klubbor')); ?></small><?php endif; ?>
									</span>
								</li>
							<?php endforeach; ?>
						</ul>
						<?php if ($gaps && $base_gaps && array_column($gaps, 'gap') !== array_column($base_gaps, 'gap')) : ?>
							<p><?php echo esc_html(sprintf('Loftsteg från PW förändras från %s till %s.', bagpicker_quick_build_gap_sizes($base_gaps), bagpicker_quick_build_gap_sizes($gaps))); ?></p>
						<?php endif; ?>
					</div>
				</div>
			<?php endforeach; ?>
		</section>
	<?php endif; ?>

	<section class="quick-build__detail" aria-labelledby="qb-detail-title">
		<h3 id="qb-detail-title">Titta närmare på utrustningen</h3>
		<?php if ($columns > 1) : ?>
			<nav class="quick-build__detail-nav" aria-label="Välj utrustningsförslag">
				<?php foreach ($recommendations as $recommendation) : ?>
					<a href="#qb-plan-<?php echo esc_attr($recommendation['strategy']); ?>"><?php echo esc_html($recommendation['label']); ?></a>
				<?php endforeach; ?>
			</nav>
		<?php endif; ?>
		<?php foreach ($recommendations as $index => $recommendation) :
			require __DIR__ . '/quick-build-detail.php';
		endforeach; ?>
	</section>

	<?php if ($columns > 1) : ?>
		<details class="quick-build__comparison quick-build__explanation">
			<summary id="qb-comparison-title">Visa fullständig jämförelse</summary>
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
							if (in_array($row['category'], array('wedgar', 'fairwaywoods', 'hybrider'), true) && $first['loft'] !== null) {
								$label = ($row['category'] === 'wedgar' ? 'Wedge' : $label) . ' ' . bagpicker_product_loft_label($first['loft']);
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
									<?php echo $warnings ? esc_html(implode(' ', array_map('bagpicker_quick_build_name', $warnings))) : '–'; ?>
								</td>
							<?php endforeach; ?>
						</tr>
					</tbody>
				</table>
			</div>
		</details>
	<?php endif; ?>
</section>

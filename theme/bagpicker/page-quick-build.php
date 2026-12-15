<?php
$state = get_query_var('bagpicker_quick_build_state');
$values = $state['values'];
$result = $state['result'];
$failures = $result['failures'] ?? array();
$recommendations = $result['recommendations'] ?? array();
$field_ids = array('budget' => 'qb-budget', 'handicap' => 'qb-handicap', 'handedness' => 'qb-right', 'preference' => 'qb-preference', 'bag_type' => 'qb-bag-type');
$roles = array('tee' => 'Tee-klubba', 'long' => 'Lång klubba', 'irons' => 'Järnset', 'wedges' => 'Sandwedge', 'extra_wedge' => 'Extra wedge', 'putter' => 'Putter', 'bag' => 'Golfbag');
get_header();
?>
<main id="main" class="site-main quick-build">
	<header class="quick-build__intro">
		<h1>Quick Build</h1>
		<p>Hitta en komplett uppsättning golfklubbor utifrån din budget, ditt handicap och vad du prioriterar.</p>
	</header>

	<?php if ($state['notice'] || ($result && $result['status'] !== 'ok')) : ?>
		<section class="quick-build__notice" id="qb-feedback" aria-labelledby="qb-feedback-title" tabindex="-1">
			<h2 id="qb-feedback-title"><?php echo $result && $result['status'] === 'invalid_input' ? 'Kontrollera dina uppgifter' : 'Inget förslag just nu'; ?></h2>
			<?php if ($state['notice']) : ?>
				<p><?php echo esc_html($state['notice']); ?></p>
			<?php elseif ($failures) : ?>
				<ul>
					<?php foreach ($failures as $field => $message) : ?>
						<li>
							<?php if ($result['status'] === 'invalid_input' && isset($field_ids[$field])) : ?>
								<a href="#<?php echo esc_attr($field_ids[$field]); ?>"><?php echo esc_html($message); ?></a>
							<?php else : ?>
								<?php echo esc_html($message); ?>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<?php if (isset($result['minimum_ore'])) : ?>
				<p>Lägsta möjliga totalpris: <strong><?php echo esc_html(bagpicker_quick_build_price($result['minimum_ore'])); ?></strong>.</p>
			<?php endif; ?>
		</section>
	<?php endif; ?>

	<form class="quick-build__form" method="post" action="<?php echo esc_url(bagpicker_quick_build_url()); ?>" novalidate>
		<input type="hidden" name="qb_form" value="<?php echo esc_attr($state['form_id']); ?>">
		<input type="hidden" name="qb_issued" value="<?php echo esc_attr($state['issued']); ?>">
		<input type="hidden" name="qb_nonce" value="<?php echo esc_attr($state['nonce']); ?>">
		<div class="quick-build__fields">
			<fieldset>
				<legend>Budget</legend>
				<label for="qb-budget">Total budget i kronor</label>
				<input id="qb-budget" name="budget" inputmode="decimal" maxlength="24" required
					value="<?php echo esc_attr($values['budget']); ?>" aria-describedby="qb-budget-help" <?php if (isset($failures['budget']) && $result['status'] === 'invalid_input') : ?>aria-invalid="true"<?php endif; ?>>
				<div class="quick-build__presets" aria-label="Budgetförslag" role="group" hidden>
					<?php foreach (array(10000, 15000, 25000, 40000) as $preset) : ?>
						<button type="button" data-budget="<?php echo esc_attr($preset); ?>" aria-pressed="false"><?php echo esc_html(bagpicker_quick_build_price($preset * 100)); ?></button>
					<?php endforeach; ?>
				</div>
				<p id="qb-budget-help">Budgeten gäller utrustning och eventuell golfbag, före frakt.</p>
			</fieldset>

			<fieldset>
				<legend>Spelarprofil</legend>
				<label for="qb-handicap">Handicap</label>
				<input id="qb-handicap" name="handicap" type="text" maxlength="20" placeholder="23,5 eller +2,0"
					value="<?php echo esc_attr($values['handicap']); ?>" aria-describedby="qb-handicap-help" <?php if (isset($failures['handicap'])) : ?>aria-invalid="true"<?php endif; ?>>
				<p id="qb-handicap-help" class="screen-reader-text">Ange exempelvis 23,5, 0 eller +2,0.</p>
				<label class="quick-build__check"><input id="qb-beginner" name="beginner" type="checkbox" value="1" <?php checked($state['beginner']); ?>> Jag är nybörjare utan handicap</label>
				<fieldset class="quick-build__hand">
					<legend>Fattning</legend>
					<div class="quick-build__choices">
						<label><input id="qb-right" name="handedness" type="radio" value="right" required <?php checked($values['handedness'], 'right'); ?> <?php if (isset($failures['handedness'])) : ?>aria-invalid="true"<?php endif; ?>> Höger</label>
						<label><input name="handedness" type="radio" value="left" <?php checked($values['handedness'], 'left'); ?> <?php if (isset($failures['handedness'])) : ?>aria-invalid="true"<?php endif; ?>> Vänster</label>
					</div>
				</fieldset>
			</fieldset>

			<fieldset>
				<legend>Utrustningspreferens</legend>
				<label for="qb-preference">Vad prioriterar du?</label>
				<select id="qb-preference" name="preference" <?php if (isset($failures['preference'])) : ?>aria-invalid="true"<?php endif; ?>>
					<?php foreach (array('forgiving' => 'Förlåtande', 'balanced' => 'Balanserad', 'control' => 'Kontroll') as $value => $label) : ?>
						<option value="<?php echo esc_attr($value); ?>" <?php selected($values['preference'], $value); ?>><?php echo esc_html($label); ?></option>
					<?php endforeach; ?>
				</select>
			</fieldset>

			<fieldset>
				<legend>Fysisk golfbag</legend>
				<label class="quick-build__check"><input id="qb-include-bag" name="include_bag" type="checkbox" value="1" <?php checked($state['include_bag']); ?>> Ta med en golfbag</label>
				<div class="quick-build__bag-type">
					<label for="qb-bag-type">Önskad bagtyp</label>
					<select id="qb-bag-type" name="bag_type" <?php if (isset($failures['bag_type'])) : ?>aria-invalid="true"<?php endif; ?>>
						<?php foreach (array('' => 'Ingen preferens', 'carry' => 'Bärbag', 'stand' => 'Ståbag', 'cart' => 'Vagnbag') as $value => $label) : ?>
							<option value="<?php echo esc_attr($value); ?>" <?php selected($values['bag_type'], $value); ?>><?php echo esc_html($label); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
			</fieldset>
		</div>
		<div class="quick-build__submit">
			<button class="button button--primary" type="submit">Visa utrustningsförslag</button>
			<p>Förslagen bygger på dokumenterade utrustningsegenskaper. En individuell utprovning görs separat.</p>
		</div>
	</form>

	<?php if ($recommendations) : ?>
		<section class="quick-build__results" aria-labelledby="qb-result-title">
			<h2 id="qb-result-title" tabindex="-1">Dina utrustningsförslag</h2>
			<div class="quick-build__result-grid">
				<?php foreach ($recommendations as $recommendation) : ?>
					<article class="quick-build__result">
						<header>
							<h3><?php echo esc_html($recommendation['label']); ?></h3>
							<p class="quick-build__total"><?php echo esc_html(bagpicker_quick_build_price($recommendation['total_ore'])); ?></p>
							<p><?php echo esc_html(sprintf('%d klubbor · %s kvar', $recommendation['club_count'], bagpicker_quick_build_price($recommendation['remaining_ore']))); ?></p>
						</header>
						<ul class="quick-build__items">
							<?php foreach ($recommendation['items'] as $item) : ?>
								<li data-product-id="<?php echo esc_attr($item['product_id']); ?>" data-variation-id="<?php echo esc_attr($item['variation_id'] ?? ''); ?>">
									<div>
										<span class="quick-build__role"><?php echo esc_html($roles[$item['role']] ?? $item['role']); ?></span>
										<a href="<?php echo esc_url(get_permalink($item['product_id'])); ?>"><?php echo esc_html($item['name']); ?></a>
										<?php if ($item['configuration'] || $item['bag_type']) : ?>
											<span class="quick-build__configuration"><?php echo esc_html($item['configuration'] ?: (array('carry' => 'Bärbag', 'stand' => 'Ståbag', 'cart' => 'Vagnbag')[$item['bag_type']] ?? '')); ?></span>
										<?php endif; ?>
									</div>
									<span class="quick-build__price"><?php echo esc_html(bagpicker_quick_build_price($item['price_ore'])); ?></span>
								</li>
							<?php endforeach; ?>
						</ul>
						<details class="quick-build__explanation">
							<summary>Varför den här uppsättningen?</summary>
							<ul>
								<?php foreach ($recommendation['reasons'] as $reason) : ?>
									<li><?php echo esc_html($reason); ?></li>
								<?php endforeach; ?>
							</ul>
						</details>
						<?php if ($recommendation['warnings']) : ?>
							<div class="quick-build__warnings">
								<strong>Att tänka på</strong>
								<ul>
									<?php foreach ($recommendation['warnings'] as $warning) : ?>
										<li><?php echo esc_html($warning); ?></li>
									<?php endforeach; ?>
								</ul>
							</div>
						<?php endif; ?>
					</article>
				<?php endforeach; ?>
			</div>
		</section>
	<?php endif; ?>
</main>
<?php get_footer(); ?>

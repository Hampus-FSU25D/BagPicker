<?php
$state = get_query_var('bagpicker_quick_build_state');
$values = $state['values'];
$result = $state['result'];
$failures = $result['failures'] ?? array();
$recommendations = $result['recommendations'] ?? array();
$field_ids = array('budget' => 'qb-budget', 'handicap' => 'qb-handicap', 'handedness' => 'qb-right', 'preference' => 'qb-preference', 'bag_type' => 'qb-bag-type');
$preferences = array('auto' => 'Automatiskt utifrån handicap', 'forgiving' => 'Mer förlåtande', 'balanced' => 'Balanserade egenskaper', 'control' => 'Mer kontroll');
get_header();
?>
<main id="main" class="site-main quick-build">
	<header class="quick-build__intro">
		<h1>Quick Build</h1>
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

	<?php if ($recommendations) :
		$profile = $result['profile'];
		$hcp = $profile['handicap'];
		$handicap = $hcp === null ? 'Nybörjare utan handicap' : 'HCP ' . ($hcp < 0 ? '+' : '') . str_replace('.', ',', (string) abs($hcp));
		$preference = $preferences[$profile['preference']];
		$bag = !$profile['include_bag'] ? 'Utan golfbag' : ($profile['bag_type'] ? bagpicker_quick_build_bag_label($profile['bag_type']) : 'Golfbag önskas');
		?>
		<details class="quick-build__disclosure quick-build__profile-editor" <?php if (!empty($state['outdated']) || $failures) : ?>open<?php endif; ?>>
			<summary>
				<span class="quick-build__profile-action">Ändra spelarprofil</span>
				<span class="quick-build__profile"><?php echo esc_html(implode(' · ', array(bagpicker_quick_build_price($profile['budget_ore']), $handicap, $profile['handedness'] === 'left' ? 'Vänsterfattad' : 'Högerfattad', $preference, $bag))); ?></span>
			</summary>
	<?php endif; ?>
	<form id="qb-build-form" class="quick-build__form" method="post" action="<?php echo esc_url(bagpicker_quick_build_url()); ?>" novalidate>
		<input type="hidden" name="qb_form" value="<?php echo esc_attr($state['form_id']); ?>">
		<input type="hidden" name="qb_issued" value="<?php echo esc_attr($state['issued']); ?>">
		<input type="hidden" name="qb_nonce" value="<?php echo esc_attr($state['nonce']); ?>">
		<input type="hidden" name="qb_result" value="<?php echo esc_attr($state['result_id'] ?? ''); ?>">
		<input type="hidden" name="qb_quote" value="<?php echo esc_attr($state['cart_feedback']['quote'] ?? ''); ?>">
		<div class="quick-build__fields">
			<fieldset>
				<legend>Budget</legend>
				<label for="qb-budget">Total budget i kronor</label>
				<input id="qb-budget" name="budget" inputmode="decimal" maxlength="24" required
					value="<?php echo esc_attr($values['budget']); ?>" aria-describedby="qb-budget-help" <?php if (isset($failures['budget']) && $result['status'] === 'invalid_input') : ?>aria-invalid="true"<?php endif; ?>>
				<div class="quick-build__presets" aria-label="Budgetförslag" role="group" hidden>
					<?php foreach (array(10000, 12000, 15000, 18000) as $preset) : ?>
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
				<legend>Klubbegenskaper</legend>
				<label for="qb-preference">Vad prioriterar du?</label>
				<select id="qb-preference" name="preference" aria-describedby="qb-preference-help" <?php if (isset($failures['preference'])) : ?>aria-invalid="true"<?php endif; ?>>
					<?php foreach ($preferences as $value => $label) : ?>
						<option value="<?php echo esc_attr($value); ?>" <?php selected($values['preference'], $value); ?>><?php echo esc_html($label); ?></option>
					<?php endforeach; ?>
				</select>
				<p id="qb-preference-help" aria-live="polite">
					<?php foreach (array('auto' => 'Ditt handicap hjälper oss att prioritera järn. Du behöver inte välja klubbegenskaper själv.',
						'forgiving' => 'Förlåtande järn prioriteras när bollträffen varierar.',
						'balanced' => 'Ditt handicap hjälper oss att välja järn med en balans mellan förlåtelse och kontroll.',
						'control' => 'Vi väger in mer kontroll bland järn som passar din handicapgrupp.') as $value => $help) : ?>
						<span data-preference="<?php echo esc_attr($value); ?>" <?php if ($values['preference'] !== $value) : ?>hidden<?php endif; ?>><?php echo esc_html($help); ?></span>
					<?php endforeach; ?>
				</p>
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
		</div>
	</form>

	<?php if ($recommendations) : ?>
		</details>
		<?php require __DIR__ . '/quick-build-result-view.php'; ?>
	<?php endif; ?>
	<p class="quick-build__fitting">BagPicker ger allmänna utrustningsförslag. Personlig utprovning görs individuellt.</p>
</main>
<?php get_footer(); ?>

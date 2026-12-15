{
	const form = document.querySelector('.quick-build__form');
	const budget = form.elements.budget;
	const presets = form.querySelector('.quick-build__presets');
	const buttons = presets.querySelectorAll('button[data-budget]');
	const beginner = form.elements.beginner;
	const handicap = form.elements.handicap;
	const bag = form.elements.include_bag;
	const bagType = form.elements.bag_type;
	const submit = form.querySelector('button[type="submit"]');

	function syncPresets() {
		for (const button of buttons) {
			button.setAttribute('aria-pressed', Number(budget.value.replace(',', '.')) === Number(button.dataset.budget));
		}
	}

	function syncOptions() {
		handicap.disabled = beginner.checked;
		bagType.disabled = !bag.checked;
		bagType.closest('.quick-build__bag-type').hidden = !bag.checked;
	}

	presets.hidden = false;
	syncPresets();
	syncOptions();
	budget.addEventListener('input', syncPresets);
	presets.addEventListener('click', (event) => {
		const button = event.target.closest('button[data-budget]');
		if (!button) return;
		budget.value = button.dataset.budget;
		syncPresets();
	});
	beginner.addEventListener('change', syncOptions);
	bag.addEventListener('change', syncOptions);
	form.addEventListener('submit', (event) => {
		if (submit.disabled) {
			event.preventDefault();
			return;
		}
		submit.disabled = true;
		submit.textContent = 'Tar fram förslag …';
	});
	window.addEventListener('pageshow', () => {
		submit.disabled = false;
		submit.textContent = 'Visa utrustningsförslag';
		syncPresets();
		syncOptions();
	});
	document.querySelector('#qb-feedback, #qb-result-title')?.focus();
}

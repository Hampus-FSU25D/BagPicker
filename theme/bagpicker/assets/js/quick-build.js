function setupQuickBuild(form) {
	const budget = form.elements.budget;
	const presets = form.querySelector('.quick-build__presets');
	const buttons = presets.querySelectorAll('button[data-budget]');
	const beginner = form.elements.beginner;
	const handicap = form.elements.handicap;
	const preference = form.elements.preference;
	const preferenceHelp = form.querySelectorAll('[data-preference]');
	const bag = form.elements.include_bag;
	const bagType = form.elements.bag_type;
	const submit = form.querySelector('button[type="submit"]');
	const results = document.querySelector('.quick-build__results');
	const original = results ? JSON.parse(results.dataset.resultForm) : null;
	const purchaseButtons = results?.querySelectorAll('button[name="qb_cart"]') ?? [];
	const staleNotice = results?.querySelector('.quick-build__stale');
	let cartSubmitting = false;

	function syncPresets() {
		for (const button of buttons) {
			button.setAttribute('aria-pressed', Number(budget.value.replace(',', '.')) === Number(button.dataset.budget));
		}
	}

	function syncOptions() {
		handicap.disabled = beginner.checked;
		bagType.disabled = !bag.checked;
		bagType.closest('.quick-build__bag-type').hidden = !bag.checked;
		for (const help of preferenceHelp) help.hidden = help.dataset.preference !== preference.value;
		syncResults();
	}

	function syncResults() {
		if (!original) return;
		const stale = budget.value.trim() !== original.values.budget.trim()
			|| beginner.checked !== original.beginner
			|| (!beginner.checked && handicap.value.trim() !== original.values.handicap.trim())
			|| form.elements.handedness.value !== original.values.handedness
			|| form.elements.preference.value !== original.values.preference
			|| bag.checked !== original.include_bag
			|| (bag.checked && bagType.value !== original.values.bag_type);
		staleNotice.hidden = !stale;
		for (const button of purchaseButtons) button.disabled = stale;
	}

	presets.hidden = false;
	syncPresets();
	syncOptions();
	budget.addEventListener('input', syncPresets);
	form.addEventListener('input', syncResults);
	form.addEventListener('change', syncResults);
	presets.addEventListener('click', (event) => {
		const button = event.target.closest('button[data-budget]');
		if (!button) return;
		budget.value = button.dataset.budget;
		syncPresets();
		syncResults();
	});
	beginner.addEventListener('change', syncOptions);
	bag.addEventListener('change', syncOptions);
	preference.addEventListener('change', syncOptions);
	form.addEventListener('submit', (event) => {
		if (event.submitter?.name === 'qb_cart') {
			if (cartSubmitting || event.submitter.disabled || (staleNotice && !staleNotice.hidden)) {
				event.preventDefault();
			} else {
				cartSubmitting = true;
				event.submitter.setAttribute('aria-disabled', 'true');
			}
			return;
		}
		if (submit.disabled) {
			event.preventDefault();
			return;
		}
		submit.disabled = true;
		submit.textContent = 'Tar fram förslag …';
	});
	window.addEventListener('pageshow', () => {
		cartSubmitting = false;
		for (const button of purchaseButtons) button.removeAttribute('aria-disabled');
		submit.disabled = false;
		submit.textContent = 'Visa utrustningsförslag';
		syncPresets();
		syncOptions();
	});
	const differences = document.querySelector('#qb-only-differences');
	if (differences) {
		differences.closest('label').hidden = false;
		const syncDifferences = () => {
			for (const row of document.querySelectorAll('[data-difference="no"]')) row.hidden = differences.checked;
		};
		differences.addEventListener('change', syncDifferences);
		syncDifferences();
	}
	const detailLinks = results?.querySelectorAll('.quick-build__detail-nav a');
	if (detailLinks?.length) {
		const syncDetailLinks = () => {
			const target = results.querySelector('.quick-build__plan:target') ?? results.querySelector('.quick-build__plan.is-default');
			for (const link of detailLinks) {
				if (link.hash === '#' + target.id) link.setAttribute('aria-current', 'true');
				else link.removeAttribute('aria-current');
			}
		};
		window.addEventListener('hashchange', syncDetailLinks);
		syncDetailLinks();
	}
	const cartFeedback = document.querySelector('#qb-cart-feedback');
	(cartFeedback || document.querySelector('#qb-feedback, #qb-result-title'))?.focus();
	if (cartFeedback?.querySelector('[data-qb-cart-link]')) {
		window.jQuery?.(document.body).trigger('wc_fragment_refresh');
	}
}

const quickBuildForm = document.querySelector('.quick-build__form');
if (quickBuildForm) setupQuickBuild(quickBuildForm);

{
	let active;
	let pinned = false;

	function closeHelp() {
		if (!active) return;
		active.popup.hidden = true;
		active = null;
		pinned = false;
	}

	function positionHelp() {
		if (!active) return;
		const rect = active.trigger.getBoundingClientRect();
		if (!rect.width || rect.bottom < 0 || rect.top > window.innerHeight) {
			closeHelp();
			return;
		}
		const { offsetWidth, offsetHeight } = active.popup;
		const left = Math.max(12, Math.min(rect.left, window.innerWidth - offsetWidth - 12));
		const top = rect.bottom + offsetHeight + 8 <= window.innerHeight
			? rect.bottom
			: Math.max(8, rect.top - offsetHeight);
		active.popup.style.left = left + 'px';
		active.popup.style.top = top + 'px';
	}

	for (const container of document.querySelectorAll('[data-context-help]')) {
		const trigger = container.querySelector('button');
		const popup = document.getElementById(trigger.getAttribute('aria-describedby'));

		function openHelp() {
			if (active?.trigger !== trigger) {
				closeHelp();
				active = { trigger, popup };
				popup.hidden = false;
				positionHelp();
			}
		}

		container.addEventListener('pointerenter', (event) => {
			if (event.pointerType === 'mouse') openHelp();
		});
		container.addEventListener('pointerleave', () => {
			if (active?.trigger === trigger && !pinned && document.activeElement !== trigger) closeHelp();
		});
		trigger.addEventListener('focus', openHelp);
		trigger.addEventListener('blur', () => {
			if (active?.trigger === trigger) closeHelp();
		});
		trigger.addEventListener('click', () => {
			if (active?.trigger === trigger && pinned) closeHelp();
			else {
				openHelp();
				pinned = Boolean(active);
			}
		});
	}

	document.addEventListener('pointerdown', (event) => {
		if (active && !active.trigger.parentElement.contains(event.target)) closeHelp();
	});
	document.addEventListener('keydown', (event) => {
		if (event.key === 'Escape' && active) closeHelp();
	});
	window.addEventListener('scroll', positionHelp, { passive: true });
	window.addEventListener('resize', positionHelp);
	window.addEventListener('hashchange', closeHelp);
}

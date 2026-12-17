{
	const { container, measurement, cookiePath, page } = bagpickerAnalytics;
	const banner = document.querySelector('#bagpicker-cookie-settings');
	const cookieName = 'bagpicker_statistics';
	const consentSignal = 'bagpicker-statistics-change';
	const purchaseKey = 'bagpicker-statistics-purchases';
	const processed = new Set();
	const navigation = performance.getEntriesByType('navigation')[0]?.type;
	let started = false;
	let activation = false;
	let opener;

	function choice() {
		const value = document.cookie.split('; ').find((entry) => entry.startsWith(cookieName + '='));
		return value?.split('=')[1];
	}

	function isDuplicate(name, key) {
		if (!key) return false;
		const id = name + ':' + key;
		if (processed.has(id)) return true;
		processed.add(id);
		try {
			if (name === 'purchase') {
				const previous = JSON.parse(localStorage.getItem(purchaseKey) || '[]');
				if (previous.includes(key)) return true;
				localStorage.setItem(purchaseKey, JSON.stringify([...previous.slice(-99), key]));
			} else {
				if (sessionStorage.getItem(id) && (name !== 'begin_checkout' || navigation !== 'navigate')) return true;
				sessionStorage.setItem(id, '1');
			}
		} catch {
			// This page still deduplicates when browser storage is disabled.
		}
		return false;
	}

	function send(name, payload = {}, key = '') {
		if (!started || choice() !== 'granted' || isDuplicate(name, key)) return;
		window.dataLayer.push({ ecommerce: null, purchase_mode: null, cart_source: null, recommendation_strategy: null });
		window.dataLayer.push({ ...page, ...payload, event: name });
	}

	function start() {
		if (started || choice() !== 'granted') return;
		started = true;
		const layer = window.dataLayer = window.dataLayer || [];
		layer.push({ ...page, bagpicker_measurement_id: measurement });

		if (container && measurement) {
			activation = true;
			window['ga-disable-' + measurement] = false;
			layer.push({ 'gtm.start': Date.now(), event: 'gtm.js' });
			const script = document.createElement('script');
			script.async = true;
			script.referrerPolicy = 'no-referrer';
			script.src = 'https://www.googletagmanager.com/gtm.js?id=' + encodeURIComponent(container);
			document.head.append(script);
		}
		send('page_view');
		const events = document.getElementById('bagpicker-analytics-events');
		if (events) {
			for (const { name, payload, key } of JSON.parse(events.textContent)) {
				if (navigation === 'reload' && name === 'add_to_cart' && payload.cart_source === 'shop') continue;
				send(name, payload, key);
			}
		}
	}

	function removeAnalyticsCookies() {
		for (const entry of document.cookie.split('; ')) {
			const name = entry.split('=')[0];
			if (!/^_ga(?:_[A-Z0-9]+)?$/.test(name)) continue;
			document.cookie = name + '=; Max-Age=0; Path=/';
		}
	}

	function stop() {
		if (measurement) window['ga-disable-' + measurement] = true;
		removeAnalyticsCookies();
		if (activation) {
			// Unload Google code with a GET, even when the current page resulted from a cart POST.
			activation = false;
			const next = new URL(location.href);
			next.searchParams.delete('add-to-cart');
			next.searchParams.set('bagpicker_cookie', 'updated');
			location.replace(next.href);
		}
	}

	function synchronize() {
		const current = choice();
		if (current === 'granted') start();
		else stop();
		if (banner) banner.hidden = current === 'granted' || current === 'denied';
	}

	for (const link of document.querySelectorAll('[data-cookie-settings]')) {
		link.addEventListener('click', (event) => {
			if (!banner) return;
			event.preventDefault();
			opener = link;
			banner.hidden = false;
			banner.querySelector('h2').focus();
		});
	}

	function closeBanner() {
		banner.hidden = true;
		const target = opener || document.querySelector('#main');
		if (target && !opener) target.setAttribute('tabindex', '-1');
		target?.focus();
		opener = null;
	}

	banner?.addEventListener('click', (event) => {
		const button = event.target.closest('button[data-statistics]');
		if (!button) return;
		const value = button.dataset.statistics;
		const secure = location.protocol === 'https:' ? '; Secure' : '';
		document.cookie = cookieName + '=' + value + '; Max-Age=15552000; Path=' + cookiePath + '; SameSite=Lax' + secure;
		if (choice() !== value) return;
		if (value === 'granted') start();
		else stop();
		try { localStorage.setItem(consentSignal, String(Date.now())); } catch {}
		closeBanner();
	});

	banner?.addEventListener('keydown', (event) => {
		if (event.key === 'Escape' && opener && choice()) closeBanner();
	});
	window.addEventListener('storage', (event) => {
		if (event.key === consentSignal) synchronize();
	});
	window.addEventListener('pageshow', (event) => {
		if (event.persisted) synchronize();
	});

	const results = document.querySelector('.quick-build__results[data-result-id]');
	results?.addEventListener('click', (event) => {
		const link = event.target.closest('a[href^="#qb-plan-"]');
		if (!link || !results.dataset.resultId) return;
		const strategy = link.hash.slice('#qb-plan-'.length);
		send('quick_build_select', { recommendation_strategy: strategy }, results.dataset.resultId + ':' + strategy);
	});

	const seenFragments = new WeakSet();
	window.jQuery?.(document.body).on('added_to_cart', (_event, fragments) => {
		const fragment = fragments?.['#bagpicker-cart-analytics'];
		if (typeof fragment !== 'string' || seenFragments.has(fragments)) return;
		seenFragments.add(fragments);
		const template = document.createElement('template');
		template.innerHTML = fragment;
		const data = template.content.firstElementChild?.dataset.ecommerce;
		if (data) send('add_to_cart', { ecommerce: JSON.parse(data), cart_source: 'shop' });
	});

	const currentUrl = new URL(location.href);
	if (currentUrl.searchParams.get('bagpicker_cookie') === 'updated') {
		currentUrl.searchParams.delete('bagpicker_cookie');
		history.replaceState(history.state, '', currentUrl.href);
	}
	synchronize();
}

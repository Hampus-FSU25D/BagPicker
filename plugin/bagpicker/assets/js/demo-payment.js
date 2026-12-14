(function () {
	const { registerPaymentMethod } = window.wc.wcBlocksRegistry;
	const { registerCheckoutFilters } = window.wc.blocksCheckout;
	const { getSetting } = window.wc.wcSettings;
	const { createElement } = window.wp.element;
	const settings = getSetting('bagpicker_demo_data', {});
	const description = createElement('p', null, settings.description);

	registerPaymentMethod({
		name: 'bagpicker_demo',
		label: settings.title,
		ariaLabel: settings.title,
		content: description,
		edit: description,
		canMakePayment: () => true,
		supports: { features: settings.supports },
	});

	registerCheckoutFilters('bagpicker-demo', {
		placeOrderButtonLabel: () => 'Slutför demoköp',
	});
})();

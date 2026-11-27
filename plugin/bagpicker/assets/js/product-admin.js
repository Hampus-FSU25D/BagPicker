(function ($) {
	'use strict';

	function selectedCategory(slug) {
		var id = bagpickerProductAdmin.categories[slug];
		return id && $('#product_catchecklist input[value="' + id + '"]').is(':checked');
	}

	function updateFields() {
		var irons = selectedCategory('jarnset');
		var clubHead = irons || selectedCategory('drivers') || selectedCategory('fairwaywoods') || selectedCategory('hybrider');
		$('.bagpicker-irons').toggle(irons);
		$('.bagpicker-club-head').toggle(clubHead);
		$('.bagpicker-variation-iron').toggle(irons);
		$('.bagpicker-variation-head').toggle(clubHead);
	}

	$(function () {
		$(document).on('change', '#product_catchecklist input', updateFields);
		updateFields();

		$(document).on('click', '.bagpicker-add-club', function () {
			var $container = $(this).siblings('.bagpicker-club-rows');
			var $template = $(this).siblings('.bagpicker-club-template');
			var next = 0;
			$container.find('input[name]').each(function () {
				var match = this.name.match(/\[(\d+)\]\[(?:club|loft)\]$/);
				if (match) next = Math.max(next, parseInt(match[1], 10) + 1);
			});
			$container.append($template.html().replaceAll('__ROW__', String(next)));
		});

		$(document).on('click', '.bagpicker-remove-club', function () {
			$(this).closest('.bagpicker-club-row').remove();
		});
	});
})(jQuery);

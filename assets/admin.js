/* Auto Free Gift – admin offer rows */
jQuery(function ($) {
	var $body = $('#afg-rules-body');
	var template = $('#afg-rule-template').html();

	// Show only the fields that belong to the chosen condition.
	function toggleConditions($row) {
		var trigger = $row.find('.afg-trigger').val();
		$row.find('.afg-cond').each(function () {
			$(this).toggle($(this).hasClass('afg-cond-' + trigger));
		});
	}

	function addRow() {
		var index = 'n' + Date.now();
		var $row = $(template.split('{{i}}').join(index));
		$body.append($row);
		$(document.body).trigger('wc-enhanced-select-init');
		toggleConditions($row);
	}

	$('#afg-add-rule').on('click', addRow);

	$body.on('change', '.afg-trigger', function () {
		toggleConditions($(this).closest('tr'));
	});

	$body.on('click', '.afg-remove-rule', function () {
		$(this).closest('tr').remove();
	});

	$body.children('tr').each(function () {
		toggleConditions($(this));
	});

	// Start with one empty row so the owner sees what to fill in.
	if (!$body.children('tr').length) {
		addRow();
	}
});

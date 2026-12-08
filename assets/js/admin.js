/**
 * MemberCraft Admin Interactions (Plan Type Toggles + Custom Signup Field Builder).
 */
(function () {
	'use strict';

	document.addEventListener('DOMContentLoaded', function () {
		// Toggle Paid / Recurring rows on Plan Add/Edit form.
		var typeSelect = document.querySelector('.mc-plan-type-toggle');
		if (typeSelect) {
			var syncVisibility = function () {
				var val = typeSelect.value;
				document.querySelectorAll('.mc-paid-only').forEach(function (row) {
					row.style.display = val === 'free' ? 'none' : '';
				});
				document.querySelectorAll('.mc-recurring-only').forEach(function (row) {
					row.style.display = val === 'recurring' ? '' : 'none';
				});
			};
			typeSelect.addEventListener('change', syncVisibility);
			syncVisibility();
		}

		// Dynamic Custom Registration Fields Builder.
		var addBtn = document.getElementById('mc-add-field-row');
		var tableBody = document.querySelector('#mc-custom-fields-table tbody');

		if (addBtn && tableBody) {
			addBtn.addEventListener('click', function () {
				var idx = Date.now();
				var tr = document.createElement('tr');
				tr.innerHTML =
					'<td><input type="text" name="fields[' + idx + '][label]" placeholder="e.g. Company Name" required /></td>' +
					'<td><input type="text" name="fields[' + idx + '][key]" placeholder="company_name" required /></td>' +
					'<td><select name="fields[' + idx + '][type]">' +
						'<option value="text">Text</option>' +
						'<option value="tel">Phone</option>' +
						'<option value="url">URL</option>' +
						'<option value="number">Number</option>' +
						'<option value="textarea">Textarea</option>' +
						'<option value="select">Dropdown</option>' +
					'</select></td>' +
					'<td><input type="text" name="fields[' + idx + '][options]" placeholder="Option A, Option B" /></td>' +
					'<td><input type="checkbox" name="fields[' + idx + '][required]" value="1" /></td>' +
					'<td><button type="button" class="button mc-remove-field-row">&times;</button></td>';
				tableBody.appendChild(tr);
			});

			tableBody.addEventListener('click', function (e) {
				if (e.target && e.target.classList.contains('mc-remove-field-row')) {
					var row = e.target.closest('tr');
					if (row) {
						row.remove();
					}
				}
			});
		}

		// Quick-Lock plan dropdown in WordPress Pages & Posts list table.
		document.querySelectorAll('.mc-quick-plan-select').forEach(function (select) {
			select.addEventListener('change', function () {
				var container = this.parentElement;
				var btn = container ? container.querySelector('.mc-quick-assign-btn') : null;
				if (btn && btn.dataset.baseUrl) {
					btn.href = btn.dataset.baseUrl + '&mc_plan_id=' + encodeURIComponent(this.value);
				}
			});
		});
	});
})();

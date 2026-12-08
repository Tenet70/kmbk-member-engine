/**
 * KMBK Member Engine Frontend Interactions (vanilla JS — zero dependencies).
 */
(function () {
	'use strict';

	document.addEventListener('DOMContentLoaded', function () {
		// Plan switcher dropdown on checkout page.
		var switcher = document.querySelector('.kmbkmb-plan-switch-select');
		if (switcher) {
			switcher.addEventListener('change', function () {
				if (this.value) {
					window.location.href = this.value;
				}
			});
		}

		// Visual highlight for selected payment gateway card (Stripe / PayPal / Square).
		var gatewayInputs = document.querySelectorAll('.kmbkmb-gateway-option input[type="radio"]');
		gatewayInputs.forEach(function (input) {
			input.addEventListener('change', function () {
				document.querySelectorAll('.kmbkmb-gateway-option').forEach(function (opt) {
					opt.classList.remove('is-selected');
				});
				if (this.checked && this.closest('.kmbkmb-gateway-option')) {
					this.closest('.kmbkmb-gateway-option').classList.add('is-selected');
				}
			});
		});
	});
})();

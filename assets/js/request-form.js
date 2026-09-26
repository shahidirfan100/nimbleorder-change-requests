(function () {
	'use strict';

	var countrySelect = document.querySelector('[data-ocrw-country]');
	var stateControl = document.querySelector('[data-ocrw-state]');
	if (!countrySelect || !stateControl || !window.OCRWRequestForm) {
		return;
	}

	function updateStates() {
		var country = countrySelect.value;
		var states = window.OCRWRequestForm.states[country] || {};
		var name = 'ocrw_address[shipping_state]';
		var current = stateControl.value;
		var replacement;
		var option;
		var stateCode;

		if (Object.keys(states).length) {
			replacement = document.createElement('select');
			replacement.id = 'ocrw-shipping-state';
			replacement.name = name;
			replacement.setAttribute('data-ocrw-state', '');
			option = document.createElement('option');
			option.value = '';
			option.textContent = '';
			replacement.appendChild(option);
			for (stateCode in states) {
				if (Object.prototype.hasOwnProperty.call(states, stateCode)) {
					option = document.createElement('option');
					option.value = stateCode;
					option.textContent = states[stateCode];
					if (stateCode === current) {
						option.selected = true;
					}
					replacement.appendChild(option);
				}
			}
		} else {
			replacement = document.createElement('input');
			replacement.type = 'text';
			replacement.id = 'ocrw-shipping-state';
			replacement.name = name;
			replacement.value = current;
			replacement.setAttribute('data-ocrw-state', '');
			replacement.autocomplete = 'address-level1';
		}

		stateControl.parentNode.replaceChild(replacement, stateControl);
		stateControl = replacement;
	}

	countrySelect.addEventListener('change', function () {
		stateControl.value = '';
		updateStates();
	});
}());

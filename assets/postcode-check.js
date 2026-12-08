/* Frozen delivery postcode check dialog (see src/WooCommerce/PostcodeCheckPopup.php). Links to #verificar-cep open it. */
(function () {
	'use strict';
	var dialog = document.getElementById('cbfd-check');
	if (!dialog || typeof dialog.showModal !== 'function') {
		return;
	}
	var config = JSON.parse(dialog.getAttribute('data-config'));
	var form = dialog.querySelector('form');
	var input = dialog.querySelector('input[name="postcode"]');
	var submit = dialog.querySelector('.cbfd-check__submit');
	var result = dialog.querySelector('.cbfd-check__result');

	var open = function () {
		if (!dialog.open) {
			dialog.showModal();
			input.focus();
		}
	};

	var show = function (state, text, link, linkText) {
		result.className = 'cbfd-check__result is-' + state;
		result.textContent = text;
		if (link) {
			var a = document.createElement('a');
			a.href = link;
			a.className = 'cbfd-check__link';
			a.textContent = linkText;
			result.appendChild(document.createElement('br'));
			result.appendChild(a);
		}
	};

	var format = function (template, values) {
		var i = 0;
		return template.replace(/%(\d)\$s|%s/g, function (match, n) {
			return values[n ? Number(n) - 1 : i++];
		});
	};

	document.addEventListener('click', function (event) {
		var link = event.target.closest ? event.target.closest('a[href]') : null;
		if (link && link.hash === '#' + config.anchor && link.pathname.replace(/\/$/, '') === location.pathname.replace(/\/$/, '')) {
			event.preventDefault();
			open();
		}
	});
	if (location.hash === '#' + config.anchor) {
		open();
	}

	dialog.querySelector('[data-close]').addEventListener('click', function () { dialog.close(); });
	dialog.addEventListener('click', function (event) {
		if (event.target === dialog) {
			dialog.close(); // click on the backdrop
		}
	});

	form.addEventListener('submit', function (event) {
		event.preventDefault();
		var postcode = input.value.trim();
		if (!/^[1-9][0-9]{3}\s*[a-zA-Z]{2}$/.test(postcode)) {
			show('invalid', config.invalid);
			input.focus();
			return;
		}
		submit.disabled = true;
		dialog.setAttribute('aria-busy', 'true');
		fetch(config.endpoint, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': config.nonce },
			body: JSON.stringify({ postcode: postcode })
		}).then(function (response) {
			return response.json().then(function (body) { return { ok: response.ok, status: response.status, body: body }; });
		}).then(function (r) {
			if (r.ok) {
				input.value = r.body.postcode;
				if (r.body.in_area) {
					show('yes', format(config.yes, [r.body.postcode, r.body.area_name]), config.yesLink, config.yesLinkText);
				} else {
					show('no', format(config.no, [r.body.postcode]), config.noLink, config.noLinkText);
				}
			} else {
				show(r.status === 400 ? 'invalid' : 'error', r.status === 400 ? config.invalid : config.error);
			}
		}).catch(function () {
			show('error', config.error);
		}).then(function () {
			submit.disabled = false;
			dialog.removeAttribute('aria-busy');
		});
	});
})();

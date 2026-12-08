/* CB Frozen Delivery — blocked dates editor (chips backed by a hidden textarea). */
document.querySelectorAll('[data-cbfd-blocked]').forEach(function (root) {
	var store = root.querySelector('textarea');
	var chips = root.querySelector('.cbfd-chips');
	var picker = root.querySelector('input[type=date]');
	var today = picker.min;

	function dates() {
		return store.value.split(/\s+/).filter(Boolean).sort();
	}

	function save(list) {
		store.value = Array.from(new Set(list)).sort().join('\n');
		draw();
	}

	function draw() {
		chips.textContent = '';
		dates().forEach(function (date) {
			var chip = document.createElement('span');
			chip.className = 'cbfd-chip' + (date < today ? ' is-past' : '');
			var label = new Date(date + 'T12:00:00').toLocaleDateString(document.documentElement.lang || undefined, { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' });
			chip.appendChild(document.createTextNode(label));
			var remove = document.createElement('button');
			remove.type = 'button';
			remove.setAttribute('aria-label', 'Remove ' + date);
			remove.textContent = '×';
			remove.addEventListener('click', function () {
				save(dates().filter(function (d) { return d !== date; }));
			});
			chip.appendChild(remove);
			chips.appendChild(chip);
		});
	}

	root.querySelector('.cbfd-add button').addEventListener('click', function () {
		if (picker.value) {
			save(dates().concat(picker.value));
			picker.value = '';
		}
	});
	draw();
});

/* Time ranges editor: add/remove rows; new rows get a unique index. */
document.querySelectorAll('[data-cbfd-ranges]').forEach(function (root) {
	var list = root.querySelector('.cbfd-range-list');
	var template = root.querySelector('template');

	root.addEventListener('click', function (event) {
		if (event.target.closest('.cbfd-range-remove')) {
			event.target.closest('.cbfd-range').remove();
		}
		if (event.target.closest('.cbfd-range-add')) {
			list.insertAdjacentHTML('beforeend', template.innerHTML.replace(/__i__/g, 'n' + Date.now()));
			list.lastElementChild.querySelector('input').focus();
		}
	});
});

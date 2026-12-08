/* CB Frozen Delivery — shows the time slots of the chosen day. The order review is re-rendered by WooCommerce, so events are delegated. */
document.addEventListener('change', function (event) {
	var input = event.target;
	if (!input || input.name !== 'cb_frozen_date') {
		return;
	}
	var root = input.closest('[data-cbfd]');
	if (!root) {
		return;
	}
	root.querySelectorAll('.cbfd-slots').forEach(function (group) {
		var show = group.getAttribute('data-date') === input.value;
		group.hidden = !show;
		group.querySelectorAll('input').forEach(function (slot) {
			if (!show) {
				slot.checked = false;
			}
			slot.disabled = !show || slot.getAttribute('data-open') !== '1';
		});
	});
});

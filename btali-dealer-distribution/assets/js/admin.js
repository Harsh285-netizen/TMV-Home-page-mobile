/* Btali Dealer Distribution – admin */
(function () {
	'use strict';
	var cfg = window.btaliDDAdmin || {};
	document.addEventListener('click', function (e) {
		var el = e.target.closest('[data-btali-confirm]');
		if (el && !window.confirm(el.getAttribute('data-btali-confirm') || cfg.confirm || 'Are you sure?')) {
			e.preventDefault();
		}
	});
	// Settings tabs (no reload; remembers the hash).
	var wrap = document.querySelector('[data-btali-tabs]');
	if (wrap) {
		var tabs = wrap.querySelectorAll('a.nav-tab');
		var show = function (id) {
			var found = false;
			tabs.forEach(function (t) {
				var on = t.getAttribute('href') === '#' + id;
				t.classList.toggle('nav-tab-active', on);
				var panel = document.getElementById(t.getAttribute('href').slice(1));
				if (panel) { panel.hidden = !on; }
				found = found || on;
			});
			return found;
		};
		tabs.forEach(function (t) {
			t.addEventListener('click', function (e) {
				e.preventDefault();
				var id = t.getAttribute('href').slice(1);
				show(id);
				if (history.replaceState) { history.replaceState(null, '', '#' + id); }
			});
		});
		if (location.hash) { show(location.hash.slice(1)); }
		// Keep the active tab after saving.
		var form = wrap.closest('form');
		if (form) {
			form.addEventListener('submit', function () {
				var back = form.querySelector('input[name="_back"]');
				if (back && location.hash) { back.value = back.value.split('#')[0] + location.hash; }
			});
		}
	}
	// Close admin popovers on outside click / Escape.
	document.addEventListener('click', function (e) {
		if (!e.target.closest('details.btali-details')) {
			document.querySelectorAll('details.btali-details[open]').forEach(function (d) { d.open = false; });
		}
	});
	document.addEventListener('keydown', function (e) {
		if (e.key === 'Escape') {
			document.querySelectorAll('details.btali-details[open]').forEach(function (d) { d.open = false; });
		}
	});
})();

/* Btali Dealer Portal */
(function () {
	'use strict';
	var body = document.body;
	var toggle = document.querySelector('[data-bd-toggle-nav]');
	var backdrop = document.querySelector('[data-bd-close-nav]');

	function setNav(open) {
		body.classList.toggle('bd-nav-open', open);
		if (toggle) { toggle.setAttribute('aria-expanded', open ? 'true' : 'false'); }
		if (backdrop) { backdrop.hidden = !open; }
		if (open) {
			var first = document.querySelector('.bd-nav__link');
			if (first) { first.focus(); }
		}
	}
	if (toggle) {
		toggle.addEventListener('click', function () { setNav(!body.classList.contains('bd-nav-open')); });
	}
	if (backdrop) { backdrop.addEventListener('click', function () { setNav(false); }); }
	document.addEventListener('keydown', function (e) {
		if (e.key === 'Escape') {
			if (body.classList.contains('bd-nav-open')) { setNav(false); if (toggle) { toggle.focus(); } }
			document.querySelectorAll('details.bd-details--pop[open]').forEach(function (d) { d.open = false; });
		}
	});

	// Only one adjust popover open at a time; close on outside click.
	document.addEventListener('toggle', function (e) {
		var t = e.target;
		if (t.matches && t.matches('details.bd-details--pop') && t.open) {
			document.querySelectorAll('details.bd-details--pop[open]').forEach(function (d) { if (d !== t) { d.open = false; } });
		}
	}, true);
	document.addEventListener('click', function (e) {
		if (!e.target.closest('details.bd-details--pop')) {
			document.querySelectorAll('details.bd-details--pop[open]').forEach(function (d) { d.open = false; });
		}
	});

	// Confirmation prompts.
	document.addEventListener('submit', function (e) {
		var btn = e.submitter || e.target.querySelector('[data-bd-confirm]');
		var msg = btn && btn.getAttribute('data-bd-confirm');
		if (msg && !window.confirm(msg)) {
			e.preventDefault();
			return;
		}
		// Prevent double submits.
		var form = e.target;
		if (form.dataset.bdSubmitting) { e.preventDefault(); return; }
		form.dataset.bdSubmitting = '1';
		form.querySelectorAll('button[type="submit"]').forEach(function (b) { b.disabled = true; });
		if (btn && btn.form && btn.form !== form) { btn.disabled = true; }
	});
	// Re-enable on back/forward cache restore.
	window.addEventListener('pageshow', function (e) {
		if (e.persisted) {
			document.querySelectorAll('form[data-bd-submitting]').forEach(function (f) {
				delete f.dataset.bdSubmitting;
				f.querySelectorAll('button[type="submit"]').forEach(function (b) { b.disabled = false; });
			});
		}
	});

	// Highlight changed bulk stock inputs.
	document.querySelectorAll('.bd-qty').forEach(function (input) {
		var initial = input.value;
		input.addEventListener('input', function () {
			input.style.borderColor = input.value !== initial ? '#f55023' : '';
		});
	});

	// Client-side PDF check for invoice upload.
	document.querySelectorAll('input[type="file"][name="invoice_file"]').forEach(function (input) {
		input.addEventListener('change', function () {
			var f = input.files && input.files[0];
			input.setCustomValidity('');
			if (f && !/\.pdf$/i.test(f.name)) {
				input.setCustomValidity('Please choose a PDF file.');
				input.reportValidity();
			}
		});
	});

	// Focus flash message for screen readers.
	var flash = document.querySelector('[data-bd-flash]');
	if (flash) { flash.setAttribute('tabindex', '-1'); flash.focus({ preventScroll: true }); }
})();

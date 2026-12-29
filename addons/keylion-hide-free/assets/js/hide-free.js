/* "Hide $0.00 Product" switch on WooCommerce > Products: reload the list with the choice in the address. */
(function () {
	'use strict';
	var box = document.getElementById('kl-wcfilter-free');
	var cfg = window.keylionHideFree;
	if (!box || !cfg) { return; }
	box.addEventListener('change', function () {
		var url = new URL(window.location.href);
		url.searchParams.set(cfg.param, box.checked ? '1' : '0');
		url.searchParams.delete('paged');
		window.location.assign(url.toString());
	});
}());

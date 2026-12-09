/* Terra Firma product compare: hide rows where every product is the same. */
(function () {
	function BOOT(name, init) {
		var ready = function () { init(document); };
		if (document.readyState !== 'loading') { ready(); } else { document.addEventListener('DOMContentLoaded', ready); }
		var hook = function () { window.elementorFrontend.hooks.addAction('frontend/element_ready/' + name + '.default', function ($el) { init($el[0]); }); };
		if (window.elementorFrontend && window.elementorFrontend.hooks) { hook(); } else { window.addEventListener('elementor/frontend/init', hook); }
	}

	function init(root) {
		(root || document).querySelectorAll('[data-tf-wcompare]:not([data-tf-ready])').forEach(function (el) {
			el.setAttribute('data-tf-ready', '1');
			var box = el.querySelector('.tf-wcx-diff input');
			if (box) { box.addEventListener('change', function () { el.classList.toggle('is-diff', box.checked); }); }
		});
	}
	BOOT('tf-woo-compare', init);
})();

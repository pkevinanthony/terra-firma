/* Terra Firma flip box: click/tap and keyboard flipping. */
(function () {
	function BOOT(name, init) {
		var ready = function () { init(document); };
		if (document.readyState !== 'loading') { ready(); } else { document.addEventListener('DOMContentLoaded', ready); }
		var hook = function () { window.elementorFrontend.hooks.addAction('frontend/element_ready/' + name + '.default', function ($el) { init($el[0]); }); };
		if (window.elementorFrontend && window.elementorFrontend.hooks) { hook(); } else { window.addEventListener('elementor/frontend/init', hook); }
	}

	function init(root) {
		(root || document).querySelectorAll('[data-tf-flip]:not([data-tf-ready])').forEach(function (box) {
			box.setAttribute('data-tf-ready', '1');
			var touch = window.matchMedia('(hover: none)').matches;
			box.addEventListener('click', function (e) {
				if (e.target.closest('a')) { return; }
				if (box.classList.contains('tf-fb-click') || touch) { box.classList.toggle('is-flipped'); }
			});
			box.addEventListener('keydown', function (e) {
				if (e.target !== box || (e.key !== 'Enter' && e.key !== ' ')) { return; }
				e.preventDefault();
				box.classList.toggle('is-flipped');
			});
		});
	}
	BOOT('tf-flip-box', init);
})();

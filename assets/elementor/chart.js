/* Terra Firma chart: play the drawing in once it's on screen. */
(function () {
	function BOOT(name, init) {
		var ready = function () { init(document); };
		if (document.readyState !== 'loading') { ready(); } else { document.addEventListener('DOMContentLoaded', ready); }
		var hook = function () { window.elementorFrontend.hooks.addAction('frontend/element_ready/' + name + '.default', function ($el) { init($el[0]); }); };
		if (window.elementorFrontend && window.elementorFrontend.hooks) { hook(); } else { window.addEventListener('elementor/frontend/init', hook); }
	}

	function init(root) {
		(root || document).querySelectorAll('[data-tf-chart]:not([data-tf-ready])').forEach(function (el) {
			el.setAttribute('data-tf-ready', '1');
			if (!el.classList.contains('tf-chart-anim')) { return; }
			if (!('IntersectionObserver' in window)) { el.classList.add('is-in'); return; }
			var io = new IntersectionObserver(function (en) { if (en[0].isIntersecting) { io.disconnect(); el.classList.add('is-in'); } }, { threshold: 0.25 });
			io.observe(el);
		});
	}
	BOOT('tf-chart', init);
})();

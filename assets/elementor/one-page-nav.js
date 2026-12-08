/* Terra Firma one-page navigation: smooth jumps to sections and a dot for the current one. */
(function () {
	function BOOT(name, init) {
		var ready = function () { init(document); };
		if (document.readyState !== 'loading') { ready(); } else { document.addEventListener('DOMContentLoaded', ready); }
		var hook = function () { window.elementorFrontend.hooks.addAction('frontend/element_ready/' + name + '.default', function ($el) { init($el[0]); }); };
		if (window.elementorFrontend && window.elementorFrontend.hooks) { hook(); } else { window.addEventListener('elementor/frontend/init', hook); }
	}

	function setup(el) {
		var c = JSON.parse(el.getAttribute('data-tf-opn') || '{}'), links = [], reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
		el.querySelectorAll('a[href^="#"]').forEach(function (a) {
			var t = document.getElementById(a.getAttribute('href').slice(1));
			if (!t) { return; }
			links.push([a, t]);
			a.addEventListener('click', function (e) {
				e.preventDefault();
				window.scrollTo({ top: t.getBoundingClientRect().top + window.pageYOffset - (c.offset || 0), behavior: reduce ? 'auto' : 'smooth' });
				if (history.replaceState) { history.replaceState(null, '', '#' + t.id); }
			});
		});
		if (!links.length || !('IntersectionObserver' in window)) { return; }
		var ratio = new Map();
		var io = new IntersectionObserver(function (es) {
			es.forEach(function (e) { ratio.set(e.target, e.isIntersecting ? e.intersectionRect.height : 0); });
			var best = null, h = 0;
			links.forEach(function (l) { var r = ratio.get(l[1]) || 0; if (r > h) { h = r; best = l; } });
			links.forEach(function (l) { if (l === best) { l[0].setAttribute('aria-current', 'true'); } else { l[0].removeAttribute('aria-current'); } });
		}, { threshold: [0, 0.1, 0.25, 0.5, 0.75, 1] });
		links.forEach(function (l) { io.observe(l[1]); });
	}
	function init(root) { (root || document).querySelectorAll('[data-tf-opn]:not([data-tf-ready])').forEach(function (el) { el.setAttribute('data-tf-ready', '1'); setup(el); }); }
	BOOT('tf-one-page-nav', init);
})();

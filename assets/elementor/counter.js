/* Terra Firma counter: counts up when scrolled into view. */
(function () {
	function BOOT(name, init) {
		var ready = function () { init(document); };
		if (document.readyState !== 'loading') { ready(); } else { document.addEventListener('DOMContentLoaded', ready); }
		var hook = function () { window.elementorFrontend.hooks.addAction('frontend/element_ready/' + name + '.default', function ($el) { init($el[0]); }); };
		if (window.elementorFrontend && window.elementorFrontend.hooks) { hook(); } else { window.addEventListener('elementor/frontend/init', hook); }
	}

	var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	function fmt(c, v) {
		try { return new Intl.NumberFormat(c.locale || undefined, { minimumFractionDigits: c.dec, maximumFractionDigits: c.dec, useGrouping: !!c.sep }).format(v); } catch (e) { return v.toFixed(c.dec); }
	}
	function init(root) {
		(root || document).querySelectorAll('[data-tf-counter]:not([data-tf-ready])').forEach(function (el) {
			el.setAttribute('data-tf-ready', '1');
			var c = JSON.parse(el.getAttribute('data-tf-counter') || '{}');
			el.textContent = fmt(c, c.end);
			if (reduce || !c.ms || !('IntersectionObserver' in window)) { return; }
			el.textContent = fmt(c, c.start);
			var io = new IntersectionObserver(function (en) {
				en.forEach(function (e) {
					if (!e.isIntersecting) { return; }
					io.disconnect();
					var t0 = performance.now();
					(function step(t) {
						var p = Math.min(1, (t - t0) / c.ms), k = 1 - Math.pow(1 - p, 3);
						el.textContent = fmt(c, c.start + (c.end - c.start) * k);
						if (p < 1) { requestAnimationFrame(step); } else { el.textContent = fmt(c, c.end); }
					})(t0);
				});
			}, { threshold: 0.4 });
			io.observe(el);
		});
	}
	BOOT('tf-counter', init);
})();

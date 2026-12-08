/* Terra Firma SVG draw: strokes draw themselves on view, with scrolling, on hover or in a loop. */
(function () {
	function BOOT(name, init) {
		var ready = function () { init(document); };
		if (document.readyState !== 'loading') { ready(); } else { document.addEventListener('DOMContentLoaded', ready); }
		var hook = function () { window.elementorFrontend.hooks.addAction('frontend/element_ready/' + name + '.default', function ($el) { init($el[0]); }); };
		if (window.elementorFrontend && window.elementorFrontend.hooks) { hook(); } else { window.addEventListener('elementor/frontend/init', hook); }
	}

	var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	function setup(el) {
		var c = JSON.parse(el.getAttribute('data-tf-draw') || '{}'), shapes = Array.prototype.slice.call(el.querySelectorAll('path,line,polyline,polygon,circle,ellipse,rect'));
		if (reduce || !shapes.length) { if (c.fill) { el.classList.add('is-filled'); } return; }
		shapes.forEach(function (s) { s.setAttribute('pathLength', '1'); s.style.strokeDasharray = '1'; s.style.strokeDashoffset = '1'; });
		function at(p) { shapes.forEach(function (s) { s.style.strokeDashoffset = String(1 - p); }); el.classList.toggle('is-filled', !!c.fill && p >= 1); }
		function play(back) {
			var t0 = performance.now();
			(function f(t) { var p = Math.min(1, (t - t0) / c.ms); at(back ? 1 - p : p); if (p < 1) { requestAnimationFrame(f); } else if (c.when === 'loop') { setTimeout(function () { play(!back); }, 600); } })(t0);
		}
		if (c.when === 'hover') { el.addEventListener('mouseenter', function () { play(false); }); el.addEventListener('mouseleave', function () { at(0); }); return; }
		if (c.when === 'scroll') {
			var raf = 0, draw = function () { raf = 0; var r = el.getBoundingClientRect(), vh = window.innerHeight; at(Math.max(0, Math.min(1, (vh - r.top) / (vh * 0.6 + r.height * 0.4)))); };
			window.addEventListener('scroll', function () { if (!raf) { raf = requestAnimationFrame(draw); } }, { passive: true });
			draw();
			return;
		}
		var io = new IntersectionObserver(function (en) { if (en[0].isIntersecting) { io.disconnect(); play(false); } }, { threshold: 0.3 });
		io.observe(el);
	}
	function init(root) { (root || document).querySelectorAll('[data-tf-draw]:not([data-tf-ready])').forEach(function (el) { el.setAttribute('data-tf-ready', '1'); setup(el); }); }
	BOOT('tf-svg-draw', init);
})();

/* Terra Firma progress bars: play in when scrolled into view. */
(function () {
	function BOOT(name, init) {
		var ready = function () { init(document); };
		if (document.readyState !== 'loading') { ready(); } else { document.addEventListener('DOMContentLoaded', ready); }
		var hook = function () { window.elementorFrontend.hooks.addAction('frontend/element_ready/' + name + '.default', function ($el) { init($el[0]); }); };
		if (window.elementorFrontend && window.elementorFrontend.hooks) { hook(); } else { window.addEventListener('elementor/frontend/init', hook); }
	}

	var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	function play(el) {
		var c = JSON.parse(el.getAttribute('data-tf-progress') || '{}'), n = el.querySelector('.tf-pg-n'), arc = el.querySelector('.tf-pg-arc');
		el.style.setProperty('--tf-pg-ms', (c.ms || 0) + 'ms');
		requestAnimationFrame(function () {
			el.classList.add('is-in');
			if (arc) { arc.style.strokeDashoffset = (arc.getAttribute('data-len') * (1 - c.v / 100)).toFixed(2); }
		});
		if (n && c.ms) {
			var t0 = performance.now();
			(function step(t) { var p = Math.min(1, (t - t0) / c.ms); n.textContent = Math.round(c.v * (1 - Math.pow(1 - p, 3))); if (p < 1) { requestAnimationFrame(step); } })(t0);
		}
	}
	function init(root) {
		var els = (root || document).querySelectorAll('[data-tf-progress]:not([data-tf-ready])');
		els.forEach(function (el) {
			el.setAttribute('data-tf-ready', '1');
			var c = JSON.parse(el.getAttribute('data-tf-progress') || '{}');
			if (reduce || !c.ms || !('IntersectionObserver' in window)) { return; }
			el.classList.add('tf-pg-anim');
			var arc = el.querySelector('.tf-pg-arc');
			if (arc) { arc.style.strokeDashoffset = arc.getAttribute('data-len'); }
			var n = el.querySelector('.tf-pg-n'); if (n) { n.textContent = '0'; }
			var io = new IntersectionObserver(function (en) { en.forEach(function (e) { if (e.isIntersecting) { io.disconnect(); play(el); } }); }, { threshold: 0.3 });
			io.observe(el);
		});
	}
	BOOT('tf-progress', init);
})();

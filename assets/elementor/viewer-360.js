/* Terra Firma 360° viewer: drag, swipe or use arrow keys to turn the object. */
(function () {
	function BOOT(name, init) {
		var ready = function () { init(document); };
		if (document.readyState !== 'loading') { ready(); } else { document.addEventListener('DOMContentLoaded', ready); }
		var hook = function () { window.elementorFrontend.hooks.addAction('frontend/element_ready/' + name + '.default', function ($el) { init($el[0]); }); };
		if (window.elementorFrontend && window.elementorFrontend.hooks) { hook(); } else { window.addEventListener('elementor/frontend/init', hook); }
	}

	function setup(el) {
		var c = JSON.parse(el.getAttribute('data-tf-360') || '{}'), fr = c.frames || [], img = el.querySelector('.tf-360-img'), i = 0, timer = 0;
		if (fr.length < 2) { return; }
		// Preload every frame so turning is smooth.
		fr.forEach(function (u) { var p = new Image(); p.decoding = 'async'; p.src = u; });
		function show(k) {
			i = ((k % fr.length) + fr.length) % fr.length;
			img.src = fr[i];
			var deg = Math.round(i / fr.length * 360);
			el.setAttribute('aria-valuenow', String(deg));
			el.setAttribute('aria-valuetext', deg + '°');
		}
		function touched() { el.classList.add('is-touched'); clearInterval(timer); timer = 0; }
		var x0 = null, i0 = 0, step = 0;
		el.addEventListener('pointerdown', function (e) { touched(); x0 = e.clientX; i0 = i; step = Math.max(4, el.clientWidth / fr.length); try { el.setPointerCapture(e.pointerId); } catch (x) {} });
		el.addEventListener('pointermove', function (e) { if (x0 === null) { return; } var d = Math.round((e.clientX - x0) / step); show(i0 + (c.rev ? d : -d)); });
		el.addEventListener('pointerup', function () { x0 = null; });
		el.addEventListener('pointercancel', function () { x0 = null; });
		el.addEventListener('keydown', function (e) {
			if (e.key === 'ArrowRight' || e.key === 'ArrowUp') { e.preventDefault(); touched(); show(i + 1); }
			if (e.key === 'ArrowLeft' || e.key === 'ArrowDown') { e.preventDefault(); touched(); show(i - 1); }
			if (e.key === 'Home') { e.preventDefault(); touched(); show(0); }
		});
		if (c.auto && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
			timer = setInterval(function () { show(i + 1); }, Math.max(16, c.turn / fr.length));
		}
	}
	function init(root) { (root || document).querySelectorAll('[data-tf-360]:not([data-tf-ready])').forEach(function (el) { el.setAttribute('data-tf-ready', '1'); setup(el); }); }
	BOOT('tf-viewer-360', init);
})();

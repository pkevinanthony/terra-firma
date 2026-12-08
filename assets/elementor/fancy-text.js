/* Terra Firma fancy text: typing / fading / sliding words. */
(function () {
	function BOOT(name, init) {
		var ready = function () { init(document); };
		if (document.readyState !== 'loading') { ready(); } else { document.addEventListener('DOMContentLoaded', ready); }
		var hook = function () { window.elementorFrontend.hooks.addAction('frontend/element_ready/' + name + '.default', function ($el) { init($el[0]); }); };
		if (window.elementorFrontend && window.elementorFrontend.hooks) { hook(); } else { window.addEventListener('elementor/frontend/init', hook); }
	}

	var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	function init(root) {
		(root || document).querySelectorAll('[data-tf-fancy]:not([data-tf-ready])').forEach(function (el) {
			el.setAttribute('data-tf-ready', '1');
			var c = JSON.parse(el.getAttribute('data-tf-fancy') || '{}'), w = c.words || [], i = 0;
			if (reduce || w.length < 2) { return; }
			function next() {
				if (!el.isConnected) { return; }
				if (i >= w.length - 1 && !c.loop) { return; }
				i = (i + 1) % w.length;
				if (c.effect === 'typing') { erase(); } else { swap(); }
			}
			function swap() {
				el.classList.add('is-out');
				setTimeout(function () { el.textContent = w[i]; el.classList.remove('is-out'); setTimeout(next, c.pause); }, 350);
			}
			function erase() {
				var t = el.textContent;
				if (t.length) { el.textContent = t.slice(0, -1); setTimeout(erase, 40); } else { type(0); }
			}
			function type(n) {
				el.textContent = w[i].slice(0, n);
				if (n < w[i].length) { setTimeout(function () { type(n + 1); }, 80); } else { setTimeout(next, c.pause); }
			}
			setTimeout(next, c.pause);
		});
	}
	BOOT('tf-fancy-text', init);
})();

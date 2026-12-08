/* Terra Firma interactive circle: tabs laid out around a ring. */
(function () {
	function BOOT(name, init) {
		var ready = function () { init(document); };
		if (document.readyState !== 'loading') { ready(); } else { document.addEventListener('DOMContentLoaded', ready); }
		var hook = function () { window.elementorFrontend.hooks.addAction('frontend/element_ready/' + name + '.default', function ($el) { init($el[0]); }); };
		if (window.elementorFrontend && window.elementorFrontend.hooks) { hook(); } else { window.addEventListener('elementor/frontend/init', hook); }
	}

	function setup(el) {
		var c = JSON.parse(el.getAttribute('data-tf-circle') || '{}'), tabs = Array.prototype.slice.call(el.querySelectorAll('.tf-circ-item')), timer = 0;
		function pick(t, focus) {
			tabs.forEach(function (x) { var on = x === t; x.setAttribute('aria-selected', on ? 'true' : 'false'); x.tabIndex = on ? 0 : -1; var p = document.getElementById(x.getAttribute('aria-controls')); if (p) { p.hidden = !on; } });
			if (focus) { t.focus(); }
		}
		function stop() { clearInterval(timer); timer = 0; }
		tabs.forEach(function (t, i) {
			t.addEventListener('click', function () { stop(); pick(t); });
			if (c.hover) { t.addEventListener('mouseenter', function () { stop(); pick(t); }); }
			t.addEventListener('keydown', function (e) {
				var n = -1;
				if (e.key === 'ArrowRight' || e.key === 'ArrowDown') { n = (i + 1) % tabs.length; }
				if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') { n = (i - 1 + tabs.length) % tabs.length; }
				if (n >= 0) { e.preventDefault(); stop(); pick(tabs[n], true); }
			});
		});
		if (c.auto && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
			timer = setInterval(function () { var i = tabs.findIndex(function (t) { return t.getAttribute('aria-selected') === 'true'; }); pick(tabs[(i + 1) % tabs.length]); }, 4000);
			el.addEventListener('focusin', stop);
		}
	}
	function init(root) { (root || document).querySelectorAll('[data-tf-circle]:not([data-tf-ready])').forEach(function (el) { el.setAttribute('data-tf-ready', '1'); setup(el); }); }
	BOOT('tf-circle', init);
})();

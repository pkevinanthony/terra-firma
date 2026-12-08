/* Terra Firma hotspots: one open at a time, Escape or outside click closes. */
(function () {
	function BOOT(name, init) {
		var ready = function () { init(document); };
		if (document.readyState !== 'loading') { ready(); } else { document.addEventListener('DOMContentLoaded', ready); }
		var hook = function () { window.elementorFrontend.hooks.addAction('frontend/element_ready/' + name + '.default', function ($el) { init($el[0]); }); };
		if (window.elementorFrontend && window.elementorFrontend.hooks) { hook(); } else { window.addEventListener('elementor/frontend/init', hook); }
	}

	function setup(el) {
		var hover = el.getAttribute('data-tf-hotspots') === 'hover', spots = Array.prototype.slice.call(el.querySelectorAll('.tf-hs-spot'));
		function set(sp, on) {
			var b = sp.querySelector('.tf-hs-dot'), c = sp.querySelector('.tf-hs-card');
			sp.classList.toggle('is-open', on); b.setAttribute('aria-expanded', on ? 'true' : 'false'); c.hidden = !on;
		}
		function only(sp) { spots.forEach(function (x) { set(x, x === sp); }); }
		spots.forEach(function (sp) {
			var b = sp.querySelector('.tf-hs-dot');
			b.addEventListener('click', function () { if (sp.classList.contains('is-open')) { set(sp, false); } else { only(sp); } });
			if (hover) {
				sp.addEventListener('mouseenter', function () { only(sp); });
				sp.addEventListener('mouseleave', function () { set(sp, false); });
			}
		});
		document.addEventListener('keydown', function (e) {
			if (e.key !== 'Escape') { return; }
			var open = el.querySelector('.tf-hs-spot.is-open');
			if (open) { set(open, false); open.querySelector('.tf-hs-dot').focus(); }
		});
		document.addEventListener('click', function (e) { if (!el.contains(e.target)) { only(null); } });
	}
	function init(root) { (root || document).querySelectorAll('[data-tf-hotspots]:not([data-tf-ready])').forEach(function (el) { el.setAttribute('data-tf-ready', '1'); setup(el); }); }
	BOOT('tf-hotspots', init);
})();

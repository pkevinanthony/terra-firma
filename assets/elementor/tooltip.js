/* Terra Firma tooltip: click-to-open mode, Escape to dismiss, stays on screen. */
(function () {
	function BOOT(name, init) {
		var ready = function () { init(document); };
		if (document.readyState !== 'loading') { ready(); } else { document.addEventListener('DOMContentLoaded', ready); }
		var hook = function () { window.elementorFrontend.hooks.addAction('frontend/element_ready/' + name + '.default', function ($el) { init($el[0]); }); };
		if (window.elementorFrontend && window.elementorFrontend.hooks) { hook(); } else { window.addEventListener('elementor/frontend/init', hook); }
	}

	function init(root) {
		(root || document).querySelectorAll('[data-tf-tooltip]:not([data-tf-ready])').forEach(function (el) {
			el.setAttribute('data-tf-ready', '1');
			var trig = el.querySelector('.tf-tt-trigger'), tip = el.querySelector('.tf-tt-tip');
			if (el.classList.contains('tf-tt-on-click') && trig.tagName === 'BUTTON') {
				trig.setAttribute('aria-expanded', 'false');
				trig.addEventListener('click', function () {
					var open = !el.classList.contains('is-open');
					el.classList.toggle('is-open', open);
					trig.setAttribute('aria-expanded', open ? 'true' : 'false');
				});
				document.addEventListener('click', function (e) { if (!el.contains(e.target)) { el.classList.remove('is-open'); trig.setAttribute('aria-expanded', 'false'); } });
			}
			// WCAG 1.4.13: Escape hides the tooltip without moving the pointer or focus.
			document.addEventListener('keydown', function (e) {
				if (e.key === 'Escape') { el.classList.add('is-hidden'); el.classList.remove('is-open'); }
			});
			el.addEventListener('mouseenter', function () { el.classList.remove('is-hidden'); nudge(); });
			el.addEventListener('focusin', function () { el.classList.remove('is-hidden'); nudge(); });
			// Keep the tip inside the window.
			function nudge() {
				tip.style.marginLeft = '';
				var r = tip.getBoundingClientRect();
				if (r.left < 8) { tip.style.marginLeft = (8 - r.left) + 'px'; } else if (r.right > window.innerWidth - 8) { tip.style.marginLeft = (window.innerWidth - 8 - r.right) + 'px'; }
			}
		});
	}
	BOOT('tf-tooltip', init);
})();

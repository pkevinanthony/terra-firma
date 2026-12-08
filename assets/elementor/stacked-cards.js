/* Terra Firma stacked cards: the card behind shrinks as the next one slides over it. */
(function () {
	function BOOT(name, init) {
		var ready = function () { init(document); };
		if (document.readyState !== 'loading') { ready(); } else { document.addEventListener('DOMContentLoaded', ready); }
		var hook = function () { window.elementorFrontend.hooks.addAction('frontend/element_ready/' + name + '.default', function ($el) { init($el[0]); }); };
		if (window.elementorFrontend && window.elementorFrontend.hooks) { hook(); } else { window.addEventListener('elementor/frontend/init', hook); }
	}

	if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) { return; }
	function setup(list) {
		var cards = Array.prototype.slice.call(list.children), raf = 0;
		function draw() {
			raf = 0;
			cards.forEach(function (c, i) {
				var next = cards[i + 1];
				if (!next) { c.style.transform = ''; return; }
				var top = parseFloat(getComputedStyle(c).top) || 0, h = c.offsetHeight;
				// 0 while the next card is a full card-height away, 1 once it has slid all the way over.
				var p = Math.max(0, Math.min(1, 1 - (next.getBoundingClientRect().top - top) / h));
				c.style.transform = 'scale(' + (1 - p * 0.08) + ')';
				c.style.filter = 'brightness(' + (1 - p * 0.1) + ')';
			});
		}
		window.addEventListener('scroll', function () { if (!raf) { raf = requestAnimationFrame(draw); } }, { passive: true });
		draw();
	}
	function init(root) { (root || document).querySelectorAll('.tf-sc-shrink:not([data-tf-ready])').forEach(function (el) { el.setAttribute('data-tf-ready', '1'); setup(el); }); }
	BOOT('tf-stacked-cards', init);
})();

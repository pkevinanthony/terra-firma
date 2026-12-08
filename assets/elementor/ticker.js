/* Terra Firma news ticker: fade/slide rotation and a pause button (WCAG 2.2.2). */
(function () {
	function BOOT(name, init) {
		var ready = function () { init(document); };
		if (document.readyState !== 'loading') { ready(); } else { document.addEventListener('DOMContentLoaded', ready); }
		var hook = function () { window.elementorFrontend.hooks.addAction('frontend/element_ready/' + name + '.default', function ($el) { init($el[0]); }); };
		if (window.elementorFrontend && window.elementorFrontend.hooks) { hook(); } else { window.addEventListener('elementor/frontend/init', hook); }
	}

	var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	function setup(el) {
		var c = JSON.parse(el.getAttribute('data-tf-ticker') || '{}'), pause = el.querySelector('.tf-tk-pause'), timer = 0, i = 0, hold = false;
		function paused(on) { el.classList.toggle('is-paused', on); if (pause) { pause.setAttribute('aria-label', pause.getAttribute(on ? 'data-play' : 'data-pause')); } }
		if (pause) { pause.addEventListener('click', function () { paused(!el.classList.contains('is-paused')); }); }
		if (c.motion === 'scroll') { return; }
		var items = Array.prototype.slice.call(el.querySelectorAll('.tf-tk-item'));
		el.classList.add('is-ready');
		items[0].classList.add('is-on');
		if (reduce || items.length < 2) { if (pause) { pause.hidden = true; } return; }
		el.addEventListener('mouseenter', function () { hold = true; }); el.addEventListener('mouseleave', function () { hold = false; });
		el.addEventListener('focusin', function () { hold = true; }); el.addEventListener('focusout', function () { hold = false; });
		timer = setInterval(function () {
			if (hold || el.classList.contains('is-paused')) { return; }
			items[i].classList.remove('is-on'); i = (i + 1) % items.length; items[i].classList.add('is-on');
		}, c.ms);
	}
	function init(root) { (root || document).querySelectorAll('[data-tf-ticker]:not([data-tf-ready])').forEach(function (el) { el.setAttribute('data-tf-ready', '1'); setup(el); }); }
	BOOT('tf-ticker', init);
})();

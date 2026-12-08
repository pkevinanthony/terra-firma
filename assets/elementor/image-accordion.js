/* Terra Firma image accordion. */
(function () {
	function BOOT(name, init) {
		var ready = function () { init(document); };
		if (document.readyState !== 'loading') { ready(); } else { document.addEventListener('DOMContentLoaded', ready); }
		var hook = function () { window.elementorFrontend.hooks.addAction('frontend/element_ready/' + name + '.default', function ($el) { init($el[0]); }); };
		if (window.elementorFrontend && window.elementorFrontend.hooks) { hook(); } else { window.addEventListener('elementor/frontend/init', hook); }
	}

	function setup(el) {
		var panels = Array.prototype.slice.call(el.querySelectorAll(':scope > .tf-ia-panel')), hover = el.getAttribute('data-tf-ia') === 'hover';
		function open(p) {
			panels.forEach(function (x) { var on = x === p; x.classList.toggle('is-active', on); x.querySelector('.tf-ia-toggle').setAttribute('aria-expanded', on ? 'true' : 'false'); });
		}
		panels.forEach(function (p) {
			var b = p.querySelector('.tf-ia-toggle');
			b.addEventListener('click', function () { open(p.classList.contains('is-active') && !hover ? null : p); });
			b.addEventListener('focus', function () { open(p); });
			if (hover) { p.addEventListener('mouseenter', function () { open(p); }); }
		});
	}
	function init(root) { (root || document).querySelectorAll('[data-tf-ia]:not([data-tf-ready])').forEach(function (el) { el.setAttribute('data-tf-ready', '1'); setup(el); }); }
	BOOT('tf-image-accordion', init);
})();

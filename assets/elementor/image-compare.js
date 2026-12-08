/* Terra Firma before & after: drag anywhere; the range input handles keys and screen readers. */
(function () {
	function BOOT(name, init) {
		var ready = function () { init(document); };
		if (document.readyState !== 'loading') { ready(); } else { document.addEventListener('DOMContentLoaded', ready); }
		var hook = function () { window.elementorFrontend.hooks.addAction('frontend/element_ready/' + name + '.default', function ($el) { init($el[0]); }); };
		if (window.elementorFrontend && window.elementorFrontend.hooks) { hook(); } else { window.addEventListener('elementor/frontend/init', hook); }
	}

	function setup(el) {
		var r = el.querySelector('.tf-cmp-range'), vert = el.classList.contains('tf-cmp-vertical');
		function set(v) { v = Math.max(0, Math.min(100, v)); el.style.setProperty('--tf-cmp', v + '%'); r.value = Math.round(v); r.setAttribute('aria-valuetext', Math.round(v) + '%'); }
		r.addEventListener('input', function () { set(+r.value); });
		// Vertical: a horizontal range can't be dragged up and down, so follow the pointer directly.
		function at(e) { var b = el.getBoundingClientRect(); return vert ? (e.clientY - b.top) / b.height * 100 : (e.clientX - b.left) / b.width * 100; }
		var down = false;
		el.addEventListener('pointerdown', function (e) { down = true; set(at(e)); try { el.setPointerCapture(e.pointerId); } catch (x) {} });
		el.addEventListener('pointermove', function (e) { if (down) { set(at(e)); } });
		el.addEventListener('pointerup', function () { down = false; });
		el.addEventListener('pointercancel', function () { down = false; });
		if (vert) { r.addEventListener('keydown', function (e) { if (e.key === 'ArrowUp' || e.key === 'ArrowDown') { e.preventDefault(); set(+r.value + (e.key === 'ArrowDown' ? 2 : -2)); } }); }
	}
	function init(root) { (root || document).querySelectorAll('[data-tf-compare]:not([data-tf-ready])').forEach(function (el) { el.setAttribute('data-tf-ready', '1'); setup(el); }); }
	BOOT('tf-image-compare', init);
})();

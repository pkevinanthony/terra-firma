/* Terra Firma interactive card: open/close with focus handling; videos load on open. */
(function () {
	function BOOT(name, init) {
		var ready = function () { init(document); };
		if (document.readyState !== 'loading') { ready(); } else { document.addEventListener('DOMContentLoaded', ready); }
		var hook = function () { window.elementorFrontend.hooks.addAction('frontend/element_ready/' + name + '.default', function ($el) { init($el[0]); }); };
		if (window.elementorFrontend && window.elementorFrontend.hooks) { hook(); } else { window.addEventListener('elementor/frontend/init', hook); }
	}

	function setup(el) {
		var open = el.querySelector('.tf-ic-open'), back = el.querySelector('.tf-ic-back'), close = el.querySelector('.tf-ic-close');
		function set(on) {
			if (on) {
				var b = el.getBoundingClientRect(), o = open.getBoundingClientRect();
				el.style.setProperty('--x', (o.left + o.width / 2 - b.left) + 'px');
				el.style.setProperty('--y', (o.top + o.height / 2 - b.top) + 'px');
				back.hidden = false;
				back.querySelectorAll('[data-src]').forEach(function (m) { m.src = m.getAttribute('data-src'); });
				requestAnimationFrame(function () { el.classList.add('is-open'); });
				close.focus();
			} else {
				el.classList.remove('is-open');
				back.querySelectorAll('[data-src]').forEach(function (m) { if (m.pause) { m.pause(); } m.removeAttribute('src'); });
				setTimeout(function () { if (!el.classList.contains('is-open')) { back.hidden = true; } }, 560);
				open.focus();
			}
			open.setAttribute('aria-expanded', on ? 'true' : 'false');
		}
		open.addEventListener('click', function () { set(true); });
		close.addEventListener('click', function () { set(false); });
		el.addEventListener('keydown', function (e) { if (e.key === 'Escape' && el.classList.contains('is-open')) { set(false); } });
	}
	function init(root) { (root || document).querySelectorAll('[data-tf-card]:not([data-tf-ready])').forEach(function (el) { el.setAttribute('data-tf-ready', '1'); setup(el); }); }
	BOOT('tf-interactive-card', init);
})();

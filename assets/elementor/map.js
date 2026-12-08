/* Terra Firma map: click-to-load and switching between locations. */
(function () {
	function BOOT(name, init) {
		var ready = function () { init(document); };
		if (document.readyState !== 'loading') { ready(); } else { document.addEventListener('DOMContentLoaded', ready); }
		var hook = function () { window.elementorFrontend.hooks.addAction('frontend/element_ready/' + name + '.default', function ($el) { init($el[0]); }); };
		if (window.elementorFrontend && window.elementorFrontend.hooks) { hook(); } else { window.addEventListener('elementor/frontend/init', hook); }
	}

	function setup(el) {
		var frame = el.querySelector('.tf-map-frame'), tabs = Array.prototype.slice.call(el.querySelectorAll('.tf-map-loc')), dir = el.querySelector('.tf-map-dir'), consent = el.querySelector('.tf-map-consent'), want = null;
		function load(src, title) {
			var f = frame.querySelector('iframe');
			if (!f) { f = document.createElement('iframe'); f.setAttribute('loading', 'lazy'); f.setAttribute('allowfullscreen', ''); f.setAttribute('referrerpolicy', 'no-referrer-when-downgrade'); frame.innerHTML = ''; frame.appendChild(f); }
			f.src = src; f.title = title;
		}
		if (consent) { consent.addEventListener('click', function () { load(want ? want.src : consent.getAttribute('data-src'), want ? want.title : consent.getAttribute('data-title')); consent = null; }); }
		function select(t, focus) {
			tabs.forEach(function (o) { var on = o === t; o.setAttribute('aria-selected', String(on)); o.tabIndex = on ? 0 : -1; });
			frame.setAttribute('aria-labelledby', t.id);
			var title = t.getAttribute('data-title'); want = { src: t.getAttribute('data-src'), title: title };
			if (!consent) { load(want.src, title); }
			if (dir) { dir.href = dir.getAttribute('data-base').replace(/&amp;/g, '&') + encodeURIComponent(t.getAttribute('data-addr') || ''); }
			if (focus) { t.focus(); }
		}
		tabs.forEach(function (t, i) {
			t.addEventListener('click', function () { select(t); });
			t.addEventListener('keydown', function (e) {
				var k = e.key, n = tabs.length, j = -1;
				if (k === 'ArrowDown' || k === 'ArrowRight') { j = (i + 1) % n; } else if (k === 'ArrowUp' || k === 'ArrowLeft') { j = (i - 1 + n) % n; } else if (k === 'Home') { j = 0; } else if (k === 'End') { j = n - 1; }
				if (j > -1) { e.preventDefault(); select(tabs[j], true); }
			});
		});
	}
	function init(root) { (root || document).querySelectorAll('[data-tf-map]:not([data-tf-ready])').forEach(function (el) { el.setAttribute('data-tf-ready', '1'); setup(el); }); }
	BOOT('tf-map', init);
})();

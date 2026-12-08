/* Terra Firma form embed: load the frame when it comes into view, or open it in a dialog. */
(function () {
	function BOOT(name, init) {
		var ready = function () { init(document); };
		if (document.readyState !== 'loading') { ready(); } else { document.addEventListener('DOMContentLoaded', ready); }
		var hook = function () { window.elementorFrontend.hooks.addAction('frontend/element_ready/' + name + '.default', function ($el) { init($el[0]); }); };
		if (window.elementorFrontend && window.elementorFrontend.hooks) { hook(); } else { window.addEventListener('elementor/frontend/init', hook); }
	}

	function load(f) { if (f && !f.src && f.getAttribute('data-src')) { f.src = f.getAttribute('data-src'); } }
	function setup(el) {
		var dlg = el.querySelector('dialog'), open = el.querySelector('.tf-fe-open'), close = el.querySelector('.tf-fe-close'), f = el.querySelector('iframe');
		if (!dlg) {
			if ('IntersectionObserver' in window) { var io = new IntersectionObserver(function (es) { if (es[0].isIntersecting) { load(f); io.disconnect(); } }, { rootMargin: '300px' }); io.observe(el); } else { load(f); }
			return;
		}
		open.addEventListener('click', function () { load(f); if (dlg.showModal) { dlg.showModal(); } else { dlg.setAttribute('open', ''); } close.focus(); });
		close.addEventListener('click', function () { dlg.close ? dlg.close() : dlg.removeAttribute('open'); });
		dlg.addEventListener('click', function (e) { if (e.target === dlg) { dlg.close(); } });
		dlg.addEventListener('close', function () { open.focus(); });
	}
	function init(root) { (root || document).querySelectorAll('[data-tf-fembed]:not([data-tf-ready])').forEach(function (el) { el.setAttribute('data-tf-ready', '1'); setup(el); }); }
	BOOT('tf-form-embed', init);
})();

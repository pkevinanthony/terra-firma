/* Terra Firma popups and off-canvas panels: native <dialog>, focus handled by the browser. */
(function () {
	function BOOT(name, init) {
		var ready = function () { init(document); };
		if (document.readyState !== 'loading') { ready(); } else { document.addEventListener('DOMContentLoaded', ready); }
		var hook = function () { window.elementorFrontend.hooks.addAction('frontend/element_ready/' + name + '.default', function ($el) { init($el[0]); }); };
		if (window.elementorFrontend && window.elementorFrontend.hooks) { hook(); } else { window.addEventListener('elementor/frontend/init', hook); }
	}

	function setup(root) {
		var c = JSON.parse(root.getAttribute('data-tf-dialog') || '{}'), dlg = root.querySelector('dialog'), opener = null;
		if (!dlg) { return; }
		function open(from) {
			opener = from || document.activeElement;
			dlg.querySelectorAll('[data-src]').forEach(function (m) { m.src = m.getAttribute('data-src'); if (m.play) { try { m.play(); } catch (e) {} } });
			if (!dlg.open) { dlg.showModal(); }
			document.documentElement.classList.add('tf-pop-lock');
			if (c.key && c.days) { try { localStorage.setItem(c.key, String(Date.now())); } catch (e) {} }
		}
		function close() { if (dlg.open) { dlg.close(); } }
		dlg.addEventListener('close', function () {
			// Stop videos by unloading them.
			dlg.querySelectorAll('[data-src]').forEach(function (m) { if (m.pause) { m.pause(); } m.removeAttribute('src'); if (m.load) { m.load(); } });
			document.documentElement.classList.remove('tf-pop-lock');
			if (opener && opener.focus) { opener.focus(); }
		});
		dlg.addEventListener('click', function (e) {
			if (e.target.closest('[data-tf-close]')) { close(); return; }
			if (c.outside && e.target === dlg) { close(); }
		});
		root.querySelectorAll('[data-tf-open]').forEach(function (b) { b.addEventListener('click', function () { open(b); }); });
		// Automatic popups, never in the editor and not again within the chosen number of days.
		if (!c.auto || c.edit) { return; }
		try { var last = +localStorage.getItem(c.key || ''); if (c.days && last && Date.now() - last < c.days * 864e5) { return; } } catch (e) {}
		var done = false;
		function fire() { if (!done) { done = true; open(null); } }
		if (c.auto === 'load') { setTimeout(fire, (c.delay || 0) * 1000); }
		if (c.auto === 'scroll') {
			var on = function () { var h = document.documentElement; if ((h.scrollTop / Math.max(1, h.scrollHeight - h.clientHeight)) * 100 >= c.percent) { window.removeEventListener('scroll', on); fire(); } };
			window.addEventListener('scroll', on, { passive: true });
		}
		if (c.auto === 'exit' && window.matchMedia('(hover: hover)').matches) {
			document.addEventListener('mouseout', function ex(e) { if (!e.relatedTarget && e.clientY <= 0) { document.removeEventListener('mouseout', ex); fire(); } });
		}
	}
	function init(root) { (root || document).querySelectorAll('[data-tf-dialog]:not([data-tf-ready])').forEach(function (el) { el.setAttribute('data-tf-ready', '1'); setup(el); }); }
	BOOT('tf-popup', init);
	BOOT('tf-offcanvas', init);
})();

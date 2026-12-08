/* Terra Firma menus: disclosure buttons for sub-menus, hover with a grace delay, the menu button on small screens. */
(function () {
	function BOOT(name, init) {
		var ready = function () { init(document); };
		if (document.readyState !== 'loading') { ready(); } else { document.addEventListener('DOMContentLoaded', ready); }
		var hook = function () { window.elementorFrontend.hooks.addAction('frontend/element_ready/' + name + '.default', function ($el) { init($el[0]); }); };
		if (window.elementorFrontend && window.elementorFrontend.hooks) { hook(); } else { window.addEventListener('elementor/frontend/init', hook); }
	}

	var ARROW = '<svg viewBox="0 0 12 12" aria-hidden="true"><path d="M2 4l4 4 4-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>';
	function setup(nav) {
		var c = JSON.parse(nav.getAttribute('data-tf-menu') || '{}'), list = nav.querySelector('.tf-nm-list'), burger = nav.querySelector('.tf-nm-burger'), mq = c.bp ? window.matchMedia('(max-width: ' + c.bp + 'px)') : null;
		if (!list) { return; }
		var items = list.querySelectorAll('li.menu-item-has-children');
		function mobile() { return nav.classList.contains('is-mobile'); }
		function setOpen(li, on) {
			li.classList.toggle('is-open', on);
			var b = li._tfBtn; if (b) { b.setAttribute('aria-expanded', String(on)); if (b.classList.contains('tf-nm-sub')) { b.setAttribute('aria-label', (on ? c.close : c.open) + ': ' + li._tfName); } }
			if (!on) { li.querySelectorAll('li.is-open').forEach(function (x) { setOpen(x, false); }); }
		}
		function closeSiblings(li) { Array.prototype.forEach.call(li.parentNode.children, function (x) { if (x !== li && x.classList.contains('is-open')) { setOpen(x, false); } }); }
		items.forEach(function (li) {
			var top = li.querySelector(':scope > .tf-nm-top'), a = li.querySelector(':scope > a'), panel = li.querySelector(':scope > .sub-menu'), btn;
			if (!panel) { return; }
			if (!panel.id) { panel.id = 'tf-nm-s' + Math.random().toString(36).slice(2, 9); }
			li._tfName = (a || top).textContent.trim();
			if (top && top.tagName === 'BUTTON') { btn = top; btn.insertAdjacentHTML('beforeend', ARROW); }
			else {
				btn = document.createElement('button'); btn.type = 'button'; btn.className = 'tf-nm-sub'; btn.innerHTML = ARROW;
				btn.setAttribute('aria-controls', panel.id); btn.setAttribute('aria-expanded', 'false'); btn.setAttribute('aria-label', c.open + ': ' + li._tfName);
				(a || top).insertAdjacentElement('afterend', btn);
			}
			li._tfBtn = btn;
			btn.addEventListener('click', function (e) { e.stopPropagation(); if (li.classList.contains('is-open') && Date.now() - (li._tfHoverAt || 0) < 600) { return; } var on = !li.classList.contains('is-open'); if (on) { closeSiblings(li); } setOpen(li, on); });
			if (c.hover) {
				var t = 0;
				li.addEventListener('mouseenter', function () { if (mobile() || !matchMedia('(hover: hover)').matches) { return; } clearTimeout(t); if (!li.classList.contains('is-open')) { li._tfHoverAt = Date.now(); } closeSiblings(li); setOpen(li, true); });
				li.addEventListener('mouseleave', function () { if (mobile() || !matchMedia('(hover: hover)').matches) { return; } t = setTimeout(function () { setOpen(li, false); }, 280); });
			}
		});
		nav.addEventListener('keydown', function (e) {
			if (e.key !== 'Escape') { return; }
			var open = e.target.closest('li.is-open');
			if (open) { setOpen(open, false); if (open._tfBtn) { open._tfBtn.focus(); } e.stopPropagation(); }
			else if (mobile() && nav.classList.contains('is-expanded')) { toggle(false); burger.focus(); }
		});
		document.addEventListener('click', function (e) { if (!nav.contains(e.target)) { list.querySelectorAll(':scope > li.is-open').forEach(function (x) { setOpen(x, false); }); if (mobile() && nav.classList.contains('tf-nm-m-panel')) { toggle(false); } } });
		nav.addEventListener('focusout', function (e) { if (!mobile() && e.relatedTarget && !nav.contains(e.relatedTarget)) { list.querySelectorAll('li.is-open').forEach(function (x) { setOpen(x, false); }); } });
		function toggle(on) { nav.classList.toggle('is-expanded', on); burger.setAttribute('aria-expanded', String(on)); }
		if (burger) { burger.addEventListener('click', function (e) { e.stopPropagation(); toggle(!nav.classList.contains('is-expanded')); }); }
		function fit() { var m = !!(mq && mq.matches); nav.classList.toggle('is-mobile', m); if (burger) { burger.hidden = !m; } if (!m) { toggle(false); } list.querySelectorAll('li.is-open').forEach(function (x) { setOpen(x, false); }); }
		if (mq) { if (mq.addEventListener) { mq.addEventListener('change', fit); } else { mq.addListener(fit); } }
		fit();
	}
	function init(root) { (root || document).querySelectorAll('[data-tf-menu]:not([data-tf-ready])').forEach(function (el) { el.setAttribute('data-tf-ready', '1'); setup(el); }); }
	BOOT('tf-nav-menu', init);
	BOOT('tf-mega-menu', init);
})();

/* Terra Firma accordion, tabs and content toggle. */
(function () {
	function BOOT(name, init) {
		var ready = function () { init(document); };
		if (document.readyState !== 'loading') { ready(); } else { document.addEventListener('DOMContentLoaded', ready); }
		var hook = function () { window.elementorFrontend.hooks.addAction('frontend/element_ready/' + name + '.default', function ($el) { init($el[0]); }); };
		if (window.elementorFrontend && window.elementorFrontend.hooks) { hook(); } else { window.addEventListener('elementor/frontend/init', hook); }
	}

	var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	function setOpen(btn, open) {
		var panel = document.getElementById(btn.getAttribute('aria-controls'));
		if (!panel || (btn.getAttribute('aria-expanded') === 'true') === open) { return; }
		btn.setAttribute('aria-expanded', open ? 'true' : 'false');
		btn.closest('.tf-acc-item').classList.toggle('is-open', open);
		if (reduce) { panel.hidden = !open; return; }
		if (open) {
			panel.hidden = false;
			var h = panel.scrollHeight;
			panel.style.height = '0px';
			panel.classList.add('is-animating');
			requestAnimationFrame(function () { panel.style.height = h + 'px'; });
		} else {
			panel.style.height = panel.scrollHeight + 'px';
			panel.classList.add('is-animating');
			requestAnimationFrame(function () { panel.style.height = '0px'; });
		}
		panel.addEventListener('transitionend', function done() {
			panel.removeEventListener('transitionend', done);
			panel.classList.remove('is-animating');
			panel.style.height = '';
			if (btn.getAttribute('aria-expanded') !== 'true') { panel.hidden = true; }
		});
	}
	function accordion(el) {
		var multi = el.getAttribute('data-multi') === '1';
		el.addEventListener('click', function (e) {
			var btn = e.target.closest('.tf-acc-btn');
			if (!btn || btn.closest('[data-tf-panels]') !== el) { return; }
			var open = btn.getAttribute('aria-expanded') !== 'true';
			if (open && !multi) {
				el.querySelectorAll(':scope > .tf-acc-item > .tf-acc-head > .tf-acc-btn[aria-expanded="true"]').forEach(function (b) { if (b !== btn) { setOpen(b, false); } });
			}
			setOpen(btn, open);
		});
		// Open the item a link points at (#tf-acc-…), e.g. from a search result or a shared link.
		if (location.hash.length > 1) {
			var t = null; try { t = document.getElementById(decodeURIComponent(location.hash.slice(1))); } catch (x) {}
			t = t && el.contains(t) ? t : null;
			var b = t && (t.classList.contains('tf-acc-btn') ? t : t.closest('.tf-acc-item') && t.closest('.tf-acc-item').querySelector('.tf-acc-btn'));
			if (b) { setOpen(b, true); }
		}
	}
	function tabs(el) {
		var list = el.querySelector(':scope > .tf-tabs-list'), all = Array.prototype.slice.call(list.querySelectorAll(':scope > .tf-tabs-tab'));
		function pick(tab, focus) {
			all.forEach(function (t) {
				var on = t === tab, p = document.getElementById(t.getAttribute('aria-controls'));
				t.setAttribute('aria-selected', on ? 'true' : 'false');
				t.tabIndex = on ? 0 : -1;
				if (p) { p.hidden = !on; }
			});
			if (focus) { tab.focus(); }
			window.dispatchEvent(new Event('resize')); // Let sliders or maps inside the panel re-measure.
		}
		list.addEventListener('click', function (e) { var t = e.target.closest('.tf-tabs-tab'); if (t) { pick(t); } });
		list.addEventListener('keydown', function (e) {
			var i = all.indexOf(document.activeElement); if (i < 0) { return; }
			var v = list.getAttribute('aria-orientation') === 'vertical', n = -1;
			if (e.key === (v ? 'ArrowDown' : 'ArrowRight')) { n = (i + 1) % all.length; }
			if (e.key === (v ? 'ArrowUp' : 'ArrowLeft')) { n = (i - 1 + all.length) % all.length; }
			if (e.key === 'Home') { n = 0; }
			if (e.key === 'End') { n = all.length - 1; }
			if (n >= 0) { e.preventDefault(); pick(all[n], true); }
		});
	}
	function toggle(el) {
		var btns = el.querySelectorAll(':scope > .tf-tg-switch > .tf-tg-label'), track = el.querySelector(':scope > .tf-tg-switch > .tf-tg-track');
		function show(k) {
			btns.forEach(function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-k') === k ? 'true' : 'false'); });
			el.querySelectorAll(':scope > .tf-tg-panel').forEach(function (p) { p.hidden = p.getAttribute('data-k') !== k; });
			el.classList.toggle('is-b', k === 'b');
			window.dispatchEvent(new Event('resize'));
		}
		btns.forEach(function (b) { b.addEventListener('click', function () { show(b.getAttribute('data-k')); }); });
		if (track) { track.addEventListener('click', function () { show(el.classList.contains('is-b') ? 'a' : 'b'); }); }
		var cur = el.querySelector(':scope > .tf-tg-switch > [aria-pressed="true"]');
		el.classList.toggle('is-b', !!cur && cur.getAttribute('data-k') === 'b');
	}
	function init(root) {
		(root || document).querySelectorAll('[data-tf-panels]:not([data-tf-ready])').forEach(function (el) {
			el.setAttribute('data-tf-ready', '1');
			var kind = el.getAttribute('data-tf-panels');
			if (kind === 'accordion') { accordion(el); } else if (kind === 'tabs') { tabs(el); } else { toggle(el); }
		});
	}
	BOOT('tf-accordion', init);
	BOOT('tf-tabs', init);
	BOOT('tf-content-toggle', init);
})();

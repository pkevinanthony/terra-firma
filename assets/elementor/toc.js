/* Terra Firma table of contents: lists the page's headings, then highlights the one being read. */
(function () {
	function BOOT(name, init) {
		var ready = function () { init(document); };
		if (document.readyState !== 'loading') { ready(); } else { document.addEventListener('DOMContentLoaded', ready); }
		var hook = function () { window.elementorFrontend.hooks.addAction('frontend/element_ready/' + name + '.default', function ($el) { init($el[0]); }); };
		if (window.elementorFrontend && window.elementorFrontend.hooks) { hook(); } else { window.addEventListener('elementor/frontend/init', hook); }
	}

	function slug(t, used) { var b = t.toLowerCase().normalize('NFKD').replace(/[̀-ͯ]/g, '').replace(/[^\w\s-]/g, '').trim().replace(/[\s_]+/g, '-').slice(0, 60) || 'section', s = b, i = 2; while (used[s] || document.getElementById(s)) { s = b + '-' + i++; } used[s] = 1; return s; }
	function scopeFor(el, sel) {
		if (sel) { try { var x = document.querySelector(sel); if (x) { return x; } } catch (e) {} }
		return document.querySelector('[data-elementor-type="single-post"],[data-elementor-type="single-page"],[data-elementor-type="wp-post"],[data-elementor-type="wp-page"]') || document.querySelector('main') || document.querySelector('.entry-content') || document.body;
	}
	function setup(el) {
		var c = JSON.parse(el.getAttribute('data-tf-toc') || '{}'), body = el.querySelector('.tf-toc-body'), btn = el.querySelector('.tf-toc-toggle');
		var root = scopeFor(el, c.scope), used = {}, sel = (c.levels || ['h2', 'h3']).join(',');
		var hs = Array.prototype.filter.call(root.querySelectorAll(sel), function (h) {
			if (el.contains(h) || h.closest('header,footer,nav,[data-elementor-type="header"],[data-elementor-type="footer"],.tf-toc,.tf-cal,.tf-prot-locked,.tf-login,.tf-search,.tf-ps,[aria-hidden="true"]')) { return false; }
			if (c.exclude) { try { if (h.matches(c.exclude) || h.closest(c.exclude)) { return false; } } catch (e) {} }
			return h.textContent.trim() !== '' && h.offsetParent !== null;
		});
		body.innerHTML = '';
		if (!hs.length) { var p = document.createElement('p'); p.className = 'tf-toc-empty'; p.textContent = c.empty; body.appendChild(p); return; }
		var top = document.createElement('ol'); top.className = 'tf-toc-list'; body.appendChild(top);
		var stack = [{ lvl: 0, sub: top }], links = [];
		hs.forEach(function (h) {
			var lvl = parseInt(h.tagName.charAt(1), 10);
			if (!h.id) { h.id = slug(h.textContent, used); }
			while (stack.length > 1 && stack[stack.length - 1].lvl >= lvl) { stack.pop(); }
			var parent = stack[stack.length - 1];
			if (!parent.sub) { parent.sub = document.createElement('ol'); parent.sub.className = 'tf-toc-list'; parent.li.appendChild(parent.sub); }
			var list = parent.sub;
			var li = document.createElement('li'), a = document.createElement('a');
			a.href = '#' + h.id; a.textContent = h.textContent.trim(); li.appendChild(a); list.appendChild(li);
			stack.push({ lvl: lvl, li: li }); links.push([a, h]);
			a.addEventListener('click', function (e) {
				e.preventDefault();
				var y = h.getBoundingClientRect().top + window.pageYOffset - (c.offset || 0);
				window.scrollTo({ top: y, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
				if (history.replaceState) { history.replaceState(null, '', '#' + h.id); }
				if (!h.hasAttribute('tabindex')) { h.setAttribute('tabindex', '-1'); }
				h.focus({ preventScroll: true });
			});
		});
		if (btn) {
			if (c.fold && window.matchMedia('(max-width: 767px)').matches) { btn.setAttribute('aria-expanded', 'false'); body.hidden = true; }
			btn.addEventListener('click', function () { var open = btn.getAttribute('aria-expanded') !== 'true'; btn.setAttribute('aria-expanded', String(open)); body.hidden = !open; });
		}
		if (c.spy && 'IntersectionObserver' in window) {
			var vis = new Map();
			var io = new IntersectionObserver(function (entries) {
				entries.forEach(function (en) { vis.set(en.target, en.isIntersecting); });
				var active = null;
				for (var i = 0; i < links.length; i++) { if (vis.get(links[i][1])) { active = links[i]; break; } }
				if (!active) { for (var j = links.length - 1; j >= 0; j--) { if (links[j][1].getBoundingClientRect().top < window.innerHeight * 0.3) { active = links[j]; break; } } }
				links.forEach(function (l) { if (l === active) { l[0].setAttribute('aria-current', 'true'); } else { l[0].removeAttribute('aria-current'); } });
			}, { rootMargin: '-' + (c.offset || 0) + 'px 0px -55% 0px' });
			links.forEach(function (l) { io.observe(l[1]); });
		}
	}
	function init(root) { (root || document).querySelectorAll('[data-tf-toc]:not([data-tf-ready])').forEach(function (el) { el.setAttribute('data-tf-ready', '1'); setup(el); }); }
	BOOT('tf-toc', init);
})();

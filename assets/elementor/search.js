/* Terra Firma live search: results from the core /wp/v2/search endpoint, as an ARIA combobox. */
(function () {
	function BOOT(name, init) {
		var ready = function () { init(document); };
		if (document.readyState !== 'loading') { ready(); } else { document.addEventListener('DOMContentLoaded', ready); }
		var hook = function () { window.elementorFrontend.hooks.addAction('frontend/element_ready/' + name + '.default', function ($el) { init($el[0]); }); };
		if (window.elementorFrontend && window.elementorFrontend.hooks) { hook(); } else { window.addEventListener('elementor/frontend/init', hook); }
	}

	function setup(form) {
		var c = JSON.parse(form.getAttribute('data-tf-search') || '{}'), inp = form.querySelector('.tf-search-input'), pop = form.querySelector('.tf-search-pop'),
			list = form.querySelector('.tf-search-list'), all = form.querySelector('.tf-search-all'), said = form.querySelector('.tf-search-said'), timer = 0, ctrl = null, idx = -1, cache = {};
		function close() { pop.hidden = true; inp.setAttribute('aria-expanded', 'false'); inp.removeAttribute('aria-activedescendant'); idx = -1; }
		function pick(i) {
			var opts = list.querySelectorAll('[role=option]'); if (!opts.length) { return; }
			idx = (i + opts.length) % opts.length;
			opts.forEach(function (o, k) { o.setAttribute('aria-selected', String(k === idx)); });
			inp.setAttribute('aria-activedescendant', opts[idx].id); opts[idx].scrollIntoView({ block: 'nearest' });
		}
		function mark(text, q) {
			var frag = document.createDocumentFragment(), lo = text.toLowerCase(), ql = q.toLowerCase(), at = ql ? lo.indexOf(ql) : -1;
			if (at < 0) { frag.appendChild(document.createTextNode(text)); return frag; }
			frag.appendChild(document.createTextNode(text.slice(0, at)));
			var m = document.createElement('mark'); m.textContent = text.slice(at, at + q.length); frag.appendChild(m);
			frag.appendChild(document.createTextNode(text.slice(at + q.length))); return frag;
		}
		function show(rows, q) {
			list.innerHTML = ''; idx = -1;
			var tmp = document.createElement('textarea');
			rows.forEach(function (r, k) {
				tmp.innerHTML = r.title || ''; var title = tmp.value;
				var li = document.createElement('li'), a = document.createElement('a'), t = document.createElement('span'), ty = document.createElement('span');
				li.id = inp.id + '-o' + k; li.setAttribute('role', 'option'); li.setAttribute('aria-selected', 'false');
				a.href = r.url; a.tabIndex = -1; t.appendChild(mark(title, q)); ty.className = 'tf-search-type'; ty.textContent = r.subtype || '';
				a.appendChild(t); a.appendChild(ty); li.appendChild(a); list.appendChild(li);
			});
			if (!rows.length) { var n = document.createElement('li'); n.className = 'tf-search-none'; n.textContent = c.none; list.appendChild(n); }
			all.href = form.action + (form.action.indexOf('?') > -1 ? '&' : '?') + 's=' + encodeURIComponent(q) + (c.types && c.types.length === 1 ? '&post_type=' + encodeURIComponent(c.types[0]) : '');
			pop.hidden = false; inp.setAttribute('aria-expanded', 'true');
			said.textContent = rows.length ? c.found.replace('%d', rows.length) : c.none;
		}
		function run() {
			var q = inp.value.trim(); if (q.length < 2) { close(); return; }
			if (cache[q]) { show(cache[q], q); return; }
			if (ctrl) { ctrl.abort(); } ctrl = 'AbortController' in window ? new AbortController() : null;
			var url = c.api + (c.api.indexOf('?') > -1 ? '&' : '?') + 'search=' + encodeURIComponent(q) + '&per_page=' + c.n + '&type=post' + (c.types && c.types.length ? '&subtype=' + c.types.map(encodeURIComponent).join(',') : '');
			form.classList.add('is-busy');
			fetch(url, { credentials: 'same-origin', signal: ctrl ? ctrl.signal : undefined }).then(function (r) { return r.ok ? r.json() : []; }).then(function (rows) { cache[q] = Array.isArray(rows) ? rows : []; if (inp.value.trim() === q) { show(cache[q], q); } }).catch(function () {}).then(function () { form.classList.remove('is-busy'); });
		}
		inp.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(run, 220); });
		inp.addEventListener('keydown', function (e) {
			if (e.key === 'ArrowDown') { e.preventDefault(); if (pop.hidden) { run(); } else { pick(idx + 1); } }
			else if (e.key === 'ArrowUp') { e.preventDefault(); pick(idx - 1); }
			else if (e.key === 'Escape') { if (!pop.hidden) { e.preventDefault(); close(); } }
			else if (e.key === 'Enter' && idx > -1 && !pop.hidden) { var a = list.querySelectorAll('[role=option] a')[idx]; if (a) { e.preventDefault(); window.location.href = a.href; } }
		});
		document.addEventListener('click', function (e) { if (!form.contains(e.target)) { close(); } });
		form.addEventListener('focusout', function (e) { if (e.relatedTarget && !form.contains(e.relatedTarget)) { close(); } });
	}
	function init(root) { (root || document).querySelectorAll('[data-tf-search]:not([data-tf-ready])').forEach(function (el) { el.setAttribute('data-tf-ready', '1'); setup(el); }); }
	BOOT('tf-search', init);
	BOOT('tf-docs-search', init);
})();

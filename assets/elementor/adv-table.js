/* Terra Firma advanced table: sort, search and pages over a server-rendered table. */
(function () {
	function BOOT(name, init) {
		var ready = function () { init(document); };
		if (document.readyState !== 'loading') { ready(); } else { document.addEventListener('DOMContentLoaded', ready); }
		var hook = function () { window.elementorFrontend.hooks.addAction('frontend/element_ready/' + name + '.default', function ($el) { init($el[0]); }); };
		if (window.elementorFrontend && window.elementorFrontend.hooks) { hook(); } else { window.addEventListener('elementor/frontend/init', hook); }
	}

	function val(td) { var t = (td ? td.textContent : '').trim(), n = t.replace(/[,$€£%\s]/g, ''); return n !== '' && !isNaN(n) ? { n: parseFloat(n), t: t } : { n: null, t: t.toLowerCase() }; }
	function setup(el) {
		var c = JSON.parse(el.getAttribute('data-tf-table') || '{}'), tx = c.txt || {}, table = el.querySelector('table'), body = table.tBodies[0];
		var rows = Array.prototype.slice.call(body.rows), shown = rows, page = 0, q = el.querySelector('.tf-at-search'), status = el.querySelector('.tf-at-status'), pages = el.querySelector('.tf-at-pages');
		function fmt(s, a) { return String(s).replace(/%(\d)\$s/g, function (m, i) { return a[i - 1]; }); }
		function draw() {
			var per = c.per || shown.length || 1, max = Math.max(1, Math.ceil(shown.length / per));
			if (page >= max) { page = max - 1; }
			rows.forEach(function (r) { r.hidden = true; });
			shown.forEach(function (r, i) { body.appendChild(r); r.hidden = !(i >= page * per && i < (page + 1) * per); });
			status.textContent = shown.length ? (c.per || q ? fmt(tx.range, [page * per + 1, Math.min(shown.length, (page + 1) * per), shown.length]) : '') : tx.none;
			pages.innerHTML = '';
			if (!c.per || max < 2) { return; }
			function btn(label, p, cur, aria) { var b = document.createElement('button'); b.type = 'button'; b.textContent = label; if (aria) { b.setAttribute('aria-label', aria); } if (cur) { b.setAttribute('aria-current', 'page'); } b.disabled = p < 0 || p >= max; b.addEventListener('click', function () { page = p; draw(); }); pages.appendChild(b); }
			btn('‹', page - 1, false, tx.prev);
			for (var p = 0; p < max; p++) { if (max <= 7 || p === 0 || p === max - 1 || Math.abs(p - page) <= 1) { btn(String(p + 1), p, p === page); } else if (Math.abs(p - page) === 2) { var s = document.createElement('span'); s.textContent = '…'; s.setAttribute('aria-hidden', 'true'); pages.appendChild(s); } }
			btn('›', page + 1, false, tx.next);
		}
		if (q) { q.addEventListener('input', function () { var v = q.value.trim().toLowerCase(); shown = rows.filter(function (r) { return !v || r.textContent.toLowerCase().indexOf(v) > -1; }); page = 0; draw(); }); }
		if (c.sort && table.tHead) {
			Array.prototype.forEach.call(table.tHead.rows[0].cells, function (th, col) {
				var b = document.createElement('button'); b.type = 'button'; b.className = 'tf-at-sort';
				while (th.firstChild) { b.appendChild(th.firstChild); }
				th.appendChild(b); th.setAttribute('aria-sort', 'none');
				b.addEventListener('click', function () {
					var dir = th.getAttribute('aria-sort') === 'ascending' ? -1 : 1;
					Array.prototype.forEach.call(table.tHead.rows[0].cells, function (o) { o.setAttribute('aria-sort', 'none'); });
					th.setAttribute('aria-sort', dir > 0 ? 'ascending' : 'descending');
					var cmp = function (a, z) { var x = val(a.cells[col]), y = val(z.cells[col]); if (x.n !== null && y.n !== null) { return (x.n - y.n) * dir; } return x.t.localeCompare(y.t, undefined, { numeric: true }) * dir; };
					rows.sort(cmp); shown.sort(cmp); page = 0; draw();
					status.textContent = fmt(tx.sorted, [b.textContent.trim(), dir > 0 ? tx.asc : tx.desc]);
				});
			});
		}
		draw();
	}
	function init(root) { (root || document).querySelectorAll('[data-tf-table]:not([data-tf-ready])').forEach(function (el) { el.setAttribute('data-tf-ready', '1'); setup(el); }); }
	BOOT('tf-adv-table', init);
})();

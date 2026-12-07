/* Form Reports: public read-only report page. No dependencies. */
(function () {
	'use strict';

	var root = document.getElementById('tffrs-app');
	var D = readJSON('tffrs-data');
	var C = readJSON('tffrs-config') || {};
	if (!root || !D) return;

	// What the visitor is looking at. Searching, sorting and paging all happen on the server.
	var P = { page: D.page, per: D.per, q: D.q || '', sort: D.sort.key, dir: D.sort.dir, bd: (new URLSearchParams(location.search).get('bd')) || '' };
	var S = { flash: {}, maxSeen: maxId(D.rows), lastCheck: Date.now(), gone: false, seq: 0, loading: false };

	var locale = C.locale || undefined;
	var nf = new Intl.NumberFormat(locale);
	var cf; try { cf = new Intl.NumberFormat(locale, { style: 'currency', currency: C.currency || 'USD' }); } catch (e) { cf = nf; }
	var dtf = new Intl.DateTimeFormat(locale, { month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' });
	var df = new Intl.DateTimeFormat(locale, { month: 'short', day: 'numeric', year: 'numeric' });
	var dShort = new Intl.DateTimeFormat(locale, { month: 'short', day: 'numeric' });
	var dWeek = new Intl.DateTimeFormat(locale, { weekday: 'short', month: 'short', day: 'numeric' });

	function readJSON(id) {
		var el = document.getElementById(id);
		try { return el ? JSON.parse(el.textContent) : null; } catch (e) { return null; }
	}
	function maxId(rows) { return rows.reduce(function (m, r) { return Math.max(m, r.id); }, 0); }

	function h(tag, attrs) {
		var el = document.createElement(tag);
		Object.keys(attrs || {}).forEach(function (k) {
			var v = attrs[k];
			if (v === null || v === undefined || v === false) return;
			if (k === 'class') el.className = v;
			else if (k === 'text') el.textContent = v;
			else if (k.slice(0, 2) === 'on') el.addEventListener(k.slice(2), v);
			else el.setAttribute(k, v === true ? '' : v);
		});
		for (var i = 2; i < arguments.length; i++) add(el, arguments[i]);
		return el;
	}
	function add(el, c) {
		if (c === null || c === undefined || c === false) return;
		if (Array.isArray(c)) return c.forEach(function (x) { add(el, x); });
		el.appendChild(typeof c === 'object' ? c : document.createTextNode(String(c)));
	}
	function clear(el) { while (el.firstChild) el.removeChild(el.firstChild); return el; }
	function parseLocal(s) {
		var m = /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::(\d{2}))?)?$/.exec(s || '');
		return m ? new Date(+m[1], +m[2] - 1, +m[3], +(m[4] || 0), +(m[5] || 0), +(m[6] || 0)) : null;
	}
	function ago(ms) {
		var s = Math.max(0, Math.round(ms / 1000));
		if (s < 10) return 'just now';
		if (s < 60) return s + ' seconds ago';
		var m = Math.round(s / 60);
		return m === 1 ? '1 minute ago' : (m < 60 ? m + ' minutes ago' : Math.round(m / 60) + ' hours ago');
	}
	function plural(n, one, many) { return nf.format(n) + ' ' + (n === 1 ? one : many); }
	function debounce(fn, ms) { var t; return function () { clearTimeout(t); t = setTimeout(fn, ms); }; }

	/* ---------- Formatting ---------- */

	function cell(col, v) {
		if (v === '' || v === null || v === undefined) return h('span', { class: 'tffrs-nil', text: '—' });
		switch (col.kind) {
			case 'datetime':
				var d = parseLocal(v);
				return d ? h('time', { datetime: v, text: dtf.format(d) }) : String(v);
			case 'number':
				if (col.key === 'entry_id') return String(v);
				if (col.key === 'payment_amount') return cf.format(+v);
				var n = typeof v === 'number' ? v : parseFloat(String(v).replace(/[^0-9.\-]/g, ''));
				if (isNaN(n) || !/^[\s$€£¥]*-?[\d,.]+\s*$/.test(String(v))) return String(v);
				return col.type === 'total' || col.type === 'product' ? cf.format(n) : nf.format(n);
			case 'bool':
				return v ? 'Yes' : h('span', { class: 'tffrs-nil', text: 'No' });
			case 'email':
				return h('a', { href: 'mailto:' + v, text: v });
			case 'url':
				var urls = String(v).split(/,\s*(?=https?:)/).filter(Boolean);
				if (!/^https?:/i.test(urls[0] || '')) return String(v);
				if (urls.length > 1) return h('span', null, urls.map(function (u, i) { return [i ? ' ' : '', h('a', { href: u, target: '_blank', rel: 'noopener noreferrer', text: 'File ' + (i + 1) })]; }));
				return h('a', { href: urls[0], target: '_blank', rel: 'noopener noreferrer', title: urls[0], text: shortUrl(urls[0]) });
			default:
				if (col.key === 'status') return String(v).charAt(0).toUpperCase() + String(v).slice(1);
				var s = String(v);
				return s.length > 140 ? h('span', { class: 'tffrs-clamp', title: s, text: s }) : s;
		}
	}
	function shortUrl(u) {
		try { var x = new URL(u); var t = x.pathname.replace(/\/$/, '').split('/').pop(); return x.hostname.replace(/^www\./, '') + (t ? '/…/' + t : ''); }
		catch (e) { return u; }
	}

	/* ---------- Data ---------- */

	function url(extra) {
		var qs = [];
		Object.keys(extra).forEach(function (k) {
			if (extra[k] !== '' && extra[k] !== null && extra[k] !== undefined) qs.push(encodeURIComponent(k) + '=' + encodeURIComponent(extra[k]));
		});
		return C.endpoint + (C.endpoint.indexOf('?') > -1 ? '&' : '?') + qs.join('&');
	}

	function viewParams() {
		var p = { page: P.page > 1 ? P.page : '', per: P.per !== D.default_per ? P.per : '', q: P.q, sort: P.sort, dir: P.dir, bd: P.bd };
		if (P.sort === D.default_sort.key && P.dir === D.default_sort.dir) { p.sort = ''; p.dir = ''; }
		return p;
	}

	/* Keep the address bar in step so a refresh or a shared URL opens the same page. */
	function syncAddress() {
		try { history.replaceState(null, '', url(viewParams())); } catch (e) {}
	}

	function load(quiet) {
		var seq = ++S.seq;
		if (!quiet) { S.loading = true; UI.table.classList.add('is-loading'); }
		var params = viewParams();
		params.json = 1;
		params.page = P.page;
		params.per = P.per;
		params.t = Date.now();
		return fetch(url(params), { credentials: C.credentials || 'omit', cache: 'no-store' }).then(function (r) {
			if (r.status === 401) { location.reload(); return null; }
			if (r.status === 404) { S.gone = true; return null; }
			return r.ok ? r.json() : null;
		}).then(function (next) {
			if (seq !== S.seq) return;
			if (!next) { renderHead(); return; }
			if (quiet) {
				next.rows.forEach(function (r) { if (r.id > S.maxSeen) S.flash[r.id] = Date.now(); });
			}
			S.maxSeen = Math.max(S.maxSeen, maxId(next.rows), (next.pulse && next.pulse.max_id) || 0);
			D = next;
			P.page = D.page; P.per = D.per;
			S.lastCheck = Date.now();
			renderAll();
			syncAddress();
		}).catch(function () {}).then(function () {
			if (seq === S.seq) { S.loading = false; UI.table.classList.remove('is-loading'); }
		});
	}

	function go(patch) {
		Object.keys(patch).forEach(function (k) { P[k] = patch[k]; });
		load(false);
	}

	/* ---------- Render ---------- */

	var UI = {};

	function shell() {
		clear(root);
		UI.head = h('header', { class: 'tffrs-head' });
		UI.search = h('input', { type: 'search', class: 'tffrs-search', placeholder: 'Search these entries', 'aria-label': 'Search these entries', value: P.q });
		UI.search.addEventListener('input', debounce(function () { go({ q: UI.search.value.trim(), page: 1 }); }, 300));
		UI.count = h('span', { class: 'tffrs-count', role: 'status', 'aria-live': 'polite' });
		UI.table = h('div', { class: 'tffrs-tablewrap', tabindex: '0', 'aria-label': 'Entries' });
		UI.pager = h('nav', { class: 'tffrs-pager', 'aria-label': 'Pages' });
		UI.foot = h('footer', { class: 'tffrs-foot' });
		add(root, [UI.head, h('section', { class: 'tffrs-board' }, h('div', { class: 'tffrs-tools' }, UI.search, UI.count), UI.table, UI.pager), UI.foot]);
	}

	function renderHead() {
		clear(UI.head);
		UI.live = h('span', { class: 'tffrs-live' + (S.gone ? ' is-off' : '') });
		renderLive();

		var brand = D.logo
			? h('div', { class: 'tffrs-brand' },
				h('span', { class: 'tffrs-logo' + (D.logo.plate ? ' has-plate' : '') },
					h('img', { src: D.logo.url, srcset: D.logo.url2x && D.logo.url2x !== D.logo.url ? D.logo.url + ' 1x, ' + D.logo.url2x + ' 2x' : null, alt: D.site, width: D.logo.width || null, height: D.logo.height || null })
				))
			: h('p', { class: 'tffrs-site', text: D.site });

		var download = D.download ? h('a', { class: 'tffrs-btn', href: url({ download: 'csv' }), rel: 'nofollow' }, 'Download CSV') : null;

		add(UI.head, [
			h('div', { class: 'tffrs-head__top' }, brand, UI.live),
			h('div', { class: 'tffrs-titlerow' },
				h('div', null,
					h('h1', { class: 'tffrs-title', text: D.title }),
					D.form !== D.title ? h('p', { class: 'tffrs-sub', text: D.form }) : null
				),
				D.stats ? download : null
			),
			D.stats ? charts(D.stats) : h('div', { class: 'tffrs-head__row' },
				h('div', { class: 'tffrs-stat' }, h('span', { class: 'tffrs-stat__n', text: nf.format(D.total) }), h('span', { text: D.total === 1 ? 'entry' : 'entries' })),
				D.newest ? h('div', { class: 'tffrs-stat tffrs-stat--quiet' }, h('span', { text: 'Latest ' + dtf.format(parseLocal(D.newest)) })) : null,
				h('span', { class: 'tffrs-spacer' }),
				download
			)
		]);
	}

	/* ---------- Charts: the same summary as the dashboard ---------- */

	function charts(st) {
		var delta = st.prev7 ? Math.round(((st.last7 - st.prev7) / st.prev7) * 100) : null;
		var deltaText = delta === null ? (st.last7 ? 'none the week before' : '') : (delta === 0 ? 'same as the week before' : (delta > 0 ? '+' : '\u2212') + Math.abs(delta) + '% on the week before');
		var kpis = h('div', { class: 'tffrs-kpis' },
			kpi(st.today, 'today', st.yesterday === st.today ? 'same as yesterday' : nf.format(st.yesterday) + ' yesterday', 'is-today'),
			kpi(st.last7, 'in the last 7 days', deltaText, delta === null ? '' : (delta >= 0 ? 'is-up' : 'is-down')),
			kpi(D.total, D.total === 1 ? 'entry in all' : 'entries in all', D.newest ? 'latest ' + dtf.format(parseLocal(D.newest)) : '', '')
		);
		return [
			h('div', { class: 'tffrs-charts' }, kpis, strip(st.series)),
			breakdown(st)
		];
	}

	function kpi(n, label, sub, cls) {
		return h('div', { class: 'tffrs-kpi ' + (cls || '') },
			h('div', { class: 'tffrs-kpi__n', text: nf.format(n) }),
			h('div', { class: 'tffrs-kpi__label', text: label }),
			sub ? h('div', { class: 'tffrs-kpi__sub', text: sub }) : null
		);
	}

	function strip(series) {
		if (!series || !series.length) return null;
		var max = Math.max.apply(null, series.map(function (s) { return s.count; })) || 1;
		var today = new Date(); today = today.getFullYear() + '-' + String(today.getMonth() + 1).padStart(2, '0') + '-' + String(today.getDate()).padStart(2, '0');
		var total = series.reduce(function (a, s) { return a + s.count; }, 0);
		var bars = h('div', { class: 'tffrs-bars', role: 'img', 'aria-label': 'Entries per day: ' + nf.format(total) + ' over ' + series.length + ' days' });
		series.forEach(function (s) {
			var d = parseLocal(s.date);
			var pct = s.count ? Math.max(6, Math.round((s.count / max) * 100)) : 0;
			bars.appendChild(h('span', {
				class: 'tffrs-bar' + (s.date === today ? ' is-today' : '') + (!s.count ? ' is-zero' : ''),
				tabindex: '0',
				'data-tip': dWeek.format(d) + '\n' + plural(s.count, 'entry', 'entries')
			}, h('span', { class: 'tffrs-bar__fill', style: 'height:' + pct + '%' })));
		});
		var last = series[series.length - 1].date;
		return h('div', { class: 'tffrs-strip' },
			h('div', { class: 'tffrs-strip__head' }, h('span', { text: 'Entries per day' }), h('span', { class: 'tffrs-strip__total', text: nf.format(total) + ' over ' + series.length + ' days' })),
			bars,
			h('div', { class: 'tffrs-strip__axis' }, h('span', { text: dShort.format(parseLocal(series[0].date)) }), h('span', { text: last === today ? 'Today' : dShort.format(parseLocal(last)) }))
		);
	}

	function breakdown(st) {
		var opts = st.breakdown_options || [];
		var b = st.breakdown;
		if (!opts.length || !b) return null;
		var sel = h('select', { class: 'tffrs-bdselect', 'aria-label': 'Break down by field', onchange: function () { go({ bd: this.value }); } },
			opts.map(function (o) { return h('option', { value: o.key, text: o.label }); }));
		sel.value = b.key;
		var head = h('div', { class: 'tffrs-bd__head' }, h('span', { text: 'Answers to' }), opts.length > 1 ? sel : h('b', { text: b.label }),
			h('span', { class: 'tffrs-bd__answered', text: nf.format(b.answered) + ' answered' }));
		if (!b.items.length) return h('div', { class: 'tffrs-bd' }, head, h('p', { class: 'tffrs-bd__none', text: 'No answers yet.' }));
		var max = Math.max.apply(null, b.items.map(function (i) { return i.count; })) || 1;
		return h('div', { class: 'tffrs-bd' }, head, h('ul', { class: 'tffrs-hbars' }, b.items.map(function (it) {
			var share = b.answered ? Math.round((it.count / b.answered) * 100) : 0;
			return h('li', { class: 'tffrs-hbar' },
				h('span', { class: 'tffrs-hbar__label', text: it.label || '(blank)', title: it.label }),
				h('span', { class: 'tffrs-hbar__track' }, h('span', { class: 'tffrs-hbar__fill', style: 'width:' + Math.max(2, Math.round((it.count / max) * 100)) + '%' })),
				h('span', { class: 'tffrs-hbar__n', text: nf.format(it.count) }),
				h('span', { class: 'tffrs-hbar__pct', text: share + '%' })
			);
		})));
	}

	function renderLive() {
		if (!UI.live) return;
		clear(UI.live);
		if (S.gone) { UI.live.textContent = 'This link has been turned off'; return; }
		add(UI.live, [h('span', { class: 'tffrs-live__dot', 'aria-hidden': 'true' }), 'Updates automatically, checked ' + ago(Date.now() - S.lastCheck)]);
	}

	function rangeText() {
		if (!D.matching) return '';
		var size = D.per || D.matching;
		var from = (D.page - 1) * size + 1;
		var to = from + D.rows.length - 1;
		if (D.q) return plural(D.matching, 'match', 'matches') + (D.pages > 1 ? ', showing ' + nf.format(from) + '–' + nf.format(to) : '');
		return D.pages > 1 || D.capped ? 'Showing ' + nf.format(from) + '–' + nf.format(to) + ' of ' + nf.format(D.matching) : plural(D.matching, 'entry', 'entries');
	}

	function renderTable() {
		UI.count.textContent = rangeText();
		clear(UI.table);

		if (!D.rows.length) {
			UI.table.appendChild(h('div', { class: 'tffrs-empty' },
				h('p', { class: 'tffrs-empty__title', text: D.q ? 'Nothing matches “' + D.q + '”' : 'No entries yet' }),
				h('p', { text: D.q ? 'Try a different word, or clear the search.' : 'New entries will appear here automatically.' })
			));
			return;
		}

		var thead = h('thead', null, h('tr', null, D.columns.map(function (c) {
			var active = P.sort === c.key;
			return h('th', { scope: 'col', class: 'tffrs-k-' + c.kind + (active ? ' is-sorted' : ''), 'aria-sort': active ? (P.dir === 'asc' ? 'ascending' : 'descending') : 'none' },
				h('button', { type: 'button', onclick: function () {
					var dir = active ? (P.dir === 'asc' ? 'desc' : 'asc') : ((c.kind === 'number' || c.kind === 'datetime') ? 'desc' : 'asc');
					go({ sort: c.key, dir: dir, page: 1 });
				} }, c.label, h('span', { class: 'tffrs-arrow', 'aria-hidden': 'true', text: active ? (P.dir === 'asc' ? '↑' : '↓') : '' }))
			);
		})));

		var tbody = h('tbody');
		D.rows.forEach(function (r) {
			tbody.appendChild(h('tr', { class: S.flash[r.id] ? 'is-new' : '' }, D.columns.map(function (c) {
				return h('td', { class: 'tffrs-k-' + c.kind, 'data-label': c.label }, cell(c, r.cells[c.key]));
			})));
		});
		UI.table.appendChild(h('table', { class: 'tffrs-table' }, thead, tbody));
	}

	function renderPager() {
		clear(UI.pager);
		if (!D.matching) return;

		var sizes = h('div', { class: 'tffrs-sizes', role: 'group', 'aria-label': 'Entries per page' },
			h('span', { class: 'tffrs-sizes__label', text: 'Show' }),
			[[50, '50'], [100, '100'], [0, 'All']].map(function (o) {
				return h('button', { type: 'button', class: 'tffrs-size', 'aria-pressed': D.per === o[0] ? 'true' : 'false', text: o[1], onclick: function () {
					if (D.per !== o[0]) go({ per: o[0], page: 1 });
				} });
			})
		);

		var nav = null;
		if (D.per && D.pages > 1) {
			var prevCount = D.per;
			var nextCount = Math.min(D.per, D.matching - D.page * D.per);
			nav = h('div', { class: 'tffrs-nav' },
				h('button', { type: 'button', class: 'tffrs-btn tffrs-btn--quiet', disabled: D.page <= 1 ? true : null, onclick: function () { go({ page: D.page - 1 }); top(); } }, '‹ Previous ' + nf.format(prevCount)),
				h('span', { class: 'tffrs-nav__where', text: 'Page ' + nf.format(D.page) + ' of ' + nf.format(D.pages) }),
				h('button', { type: 'button', class: 'tffrs-btn tffrs-btn--quiet', disabled: D.page >= D.pages ? true : null, onclick: function () { go({ page: D.page + 1 }); top(); } }, 'Next ' + nf.format(Math.max(nextCount, 0) || D.per) + ' ›')
			);
		}
		add(UI.pager, [sizes, nav]);
	}

	function top() {
		var r = UI.table.getBoundingClientRect();
		if (r.top < 0) UI.table.scrollIntoView({ block: 'start' });
	}

	function renderFoot() {
		clear(UI.foot);
		var exp = parseLocal(D.expires_at);
		add(UI.foot, [
			'Read-only report shared from ' + D.site + '.',
			exp ? ' This link stops working on ' + df.format(exp) + '.' : '',
			D.capped ? ' “All” shows up to ' + nf.format(D.rows.length) + ' entries at once; use 50 or 100 per page to see the rest.' : ''
		]);
	}

	function renderAll() { renderHead(); renderTable(); renderPager(); renderFoot(); }

	/* ---------- Live refresh ---------- */

	function poll() {
		if (document.hidden || S.gone || S.loading) return;
		fetch(url({ pulse: 1, t: Date.now() }), { credentials: C.credentials || 'omit', cache: 'no-store' }).then(function (r) {
			if (r.status === 401) { location.reload(); return null; }
			if (r.status === 404) { S.gone = true; renderHead(); return null; }
			return r.json();
		}).then(function (p) {
			if (!p) return;
			S.lastCheck = Date.now();
			var prev = D.pulse || {};
			if (p.changed_at === prev.changed_at && p.total === prev.total) { renderLive(); return; }
			load(true);
		}).catch(function () {});
	}

	shell();
	renderAll();
	setInterval(renderLive, 5000);
	setInterval(poll, (C.pollSeconds || 15) * 1000);
	setInterval(function () {
		var now = Date.now(), changed = false;
		Object.keys(S.flash).forEach(function (id) { if (now - S.flash[id] > 8000) { delete S.flash[id]; changed = true; } });
		if (changed) UI.table.querySelectorAll('tr.is-new').forEach(function (tr) { tr.classList.remove('is-new'); });
	}, 2000);
	document.addEventListener('visibilitychange', function () { if (!document.hidden) poll(); });
})();

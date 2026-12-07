/* Form Reports — dashboard. No build step, no dependencies. */
(function () {
	'use strict';

	var G = window.TFFR || {};
	var root = document.getElementById('tf-fr-app');
	if (!root) return;

	/* ------------------------------------------------------------------ *
	 * Helpers
	 * ------------------------------------------------------------------ */

	function h(tag, attrs) {
		var el = document.createElement(tag);
		if (attrs) {
			Object.keys(attrs).forEach(function (k) {
				var v = attrs[k];
				if (v === null || v === undefined || v === false) return;
				if (k === 'class') el.className = v;
				else if (k === 'text') el.textContent = v;
				else if (k === 'html') el.innerHTML = v;
				else if (k.slice(0, 2) === 'on') el.addEventListener(k.slice(2), v);
				else if (k === 'value') el.value = v;
				else if (k === 'checked' || k === 'selected' || k === 'disabled') el[k] = !!v;
				else el.setAttribute(k, v === true ? '' : v);
			});
		}
		for (var i = 2; i < arguments.length; i++) append(el, arguments[i]);
		return el;
	}
	function append(el, c) {
		if (c === null || c === undefined || c === false) return;
		if (Array.isArray(c)) { c.forEach(function (x) { append(el, x); }); return; }
		el.appendChild(typeof c === 'object' ? c : document.createTextNode(String(c)));
	}
	function clear(el) { while (el.firstChild) el.removeChild(el.firstChild); return el; }
	function clone(o) { return JSON.parse(JSON.stringify(o)); }
	function debounce(fn, ms) {
		var t;
		return function () { var a = arguments, s = this; clearTimeout(t); t = setTimeout(function () { fn.apply(s, a); }, ms); };
	}
	function svg(tag, attrs) {
		var el = document.createElementNS('http://www.w3.org/2000/svg', tag);
		Object.keys(attrs || {}).forEach(function (k) { el.setAttribute(k, attrs[k]); });
		return el;
	}
	var ICONS = {
		star: '<path d="M10 2.5l2.3 4.8 5.2.7-3.8 3.6.9 5.2L10 14.3l-4.6 2.5.9-5.2L2.5 8l5.2-.7z"/>',
		x: '<path d="M5 5l10 10M15 5L5 15"/>',
		grip: '<path d="M7 5h.01M13 5h.01M7 10h.01M13 10h.01M7 15h.01M13 15h.01"/>',
		cols: '<path d="M3 4h14v12H3zM8 4v12M13 4v12"/>',
		down: '<path d="M10 3v10m-4-4l4 4 4-4M4 17h12"/>',
		plus: '<path d="M10 4v12M4 10h12"/>',
		up: '<path d="M6 12l4-4 4 4"/>',
		dn: '<path d="M6 8l4 4 4-4"/>',
		ext: '<path d="M11 3h6v6M17 3l-8 8M14 12v4H4V6h4"/>',
		check: '<path d="M4 10.5l4 4 8-9"/>',
		link: '<path d="M8.5 11.5a3.5 3.5 0 005 0l2.5-2.5a3.5 3.5 0 00-5-5l-1 1M11.5 8.5a3.5 3.5 0 00-5 0L4 11a3.5 3.5 0 005 5l1-1"/>'
	};
	function icon(name, cls) {
		var s = svg('svg', { viewBox: '0 0 20 20', 'aria-hidden': 'true', class: 'tf-fr-ic' + (cls ? ' ' + cls : '') });
		s.innerHTML = ICONS[name] || '';
		return s;
	}

	var locale = G.locale || undefined;
	var nf = new Intl.NumberFormat(locale);
	var cf;
	try { cf = new Intl.NumberFormat(locale, { style: 'currency', currency: G.currency || 'USD' }); } catch (e) { cf = nf; }
	var dtf = new Intl.DateTimeFormat(locale, { month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' });
	var df = new Intl.DateTimeFormat(locale, { month: 'short', day: 'numeric', year: 'numeric' });
	var dShort = new Intl.DateTimeFormat(locale, { month: 'short', day: 'numeric' });
	var dWeek = new Intl.DateTimeFormat(locale, { weekday: 'short', month: 'short', day: 'numeric' });

	/* Server sends site-local "Y-m-d H:i:s"; build a Date from parts so the browser's zone doesn't shift it. */
	function parseLocal(s) {
		var m = /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::(\d{2}))?)?$/.exec(s || '');
		if (!m) return null;
		return new Date(+m[1], +m[2] - 1, +m[3], +(m[4] || 0), +(m[5] || 0), +(m[6] || 0));
	}
	function ymd(d) {
		return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
	}
	function ago(ms) {
		var s = Math.max(0, Math.round(ms / 1000));
		if (s < 5) return 'just now';
		if (s < 60) return s + 's ago';
		var m = Math.round(s / 60);
		return m < 60 ? m + 'm ago' : Math.round(m / 60) + 'h ago';
	}

	/* ------------------------------------------------------------------ *
	 * API
	 * ------------------------------------------------------------------ */

	function api(path, opts) {
		opts = opts || {};
		var init = {
			method: opts.method || 'GET',
			credentials: 'same-origin',
			headers: { 'X-WP-Nonce': G.nonce, 'Content-Type': 'application/json' }
		};
		if (opts.body !== undefined) init.body = JSON.stringify(opts.body);
		return fetch(G.rest + path, init).then(function (r) {
			return r.json().catch(function () { return {}; }).then(function (data) {
				if (!r.ok) {
					var err = new Error((data && data.message) || ('Request failed (' + r.status + ')'));
					err.status = r.status;
					throw err;
				}
				return data;
			});
		});
	}

	/* ------------------------------------------------------------------ *
	 * State
	 * ------------------------------------------------------------------ */

	var DEFAULT_CONFIG = {
		columns: [], sort: { key: 'date_created', dir: 'desc' }, search: '', status: 'active',
		starred: false, unread: false, date_from: '', date_to: '', range: 'any',
		filters: [], per_page: 50, page: 1, breakdown: ''
	};

	var S = {
		forms: [],
		formId: 0,
		form: null,
		columns: [],
		colMap: {},
		defaults: [],
		config: clone(DEFAULT_CONFIG),
		results: null,
		stats: null,
		views: [],
		viewId: 0,
		dirty: false,
		live: true,
		pulse: null,
		lastCheck: 0,
		maxSeen: 0,
		pendingNew: 0,
		flash: {},
		loading: false,
		reqSeq: 0
	};

	var UI = {};

	/* ------------------------------------------------------------------ *
	 * Boot
	 * ------------------------------------------------------------------ */

	function boot() {
		api('/forms').then(function (forms) {
			S.forms = forms;
			if (!forms.length) return renderEmptyForms();
			var prefs = G.prefs || {};
			var params = new URLSearchParams(location.search);
			var want = (G.hub && G.hub.form_id) || +params.get('form') || +prefs.form_id;
			var pick = forms.filter(function (f) { return f.id === want; })[0] || forms[0];
			buildShell();
			selectForm(pick.id, true);
			startPolling();
		}).catch(function (e) { fatal(e.message); });
	}

	function fatal(msg) {
		clear(root).appendChild(h('div', { class: 'tf-fr-empty' },
			h('h2', { text: 'Reports could not load' }),
			h('p', { text: msg }),
			h('button', { class: 'tf-fr-btn tf-fr-btn--primary', type: 'button', onclick: function () { location.reload(); }, text: 'Try again' })
		));
	}

	function renderEmptyForms() {
		clear(root).appendChild(h('div', { class: 'tf-fr-empty' },
			h('h2', { text: 'No forms to report on yet' }),
			h('p', { text: 'Create a form in Gravity Forms, and its entries will show up here as they arrive.' })
		));
	}

	/* ------------------------------------------------------------------ *
	 * Shell
	 * ------------------------------------------------------------------ */

	function buildShell() {
		clear(root);

		// Masthead: form picker, saved views, live status.
		UI.formSelect = h('select', { class: 'tf-fr-form-select', id: 'tf-fr-form', 'aria-label': 'Form', onchange: function () { selectForm(+this.value); } });
		UI.viewSelect = h('select', { class: 'tf-fr-select tf-fr-select--quiet', 'aria-label': 'Saved view', onchange: onViewChange });
		UI.viewActions = h('div', { class: 'tf-fr-view-actions' });
		UI.live = h('button', { type: 'button', class: 'tf-fr-live', 'aria-pressed': 'true', onclick: toggleLive });

		var masthead = h('header', { class: 'tf-fr-mast' },
			h('div', { class: 'tf-fr-mast__title' },
				h('label', { for: 'tf-fr-form', class: 'screen-reader-text', text: 'Form' }),
				UI.formSelect
			),
			h('div', { class: 'tf-fr-mast__views' }, UI.viewSelect, UI.viewActions),
			UI.live
		);

		// Pulse: headline numbers + 30-day strip + breakdown.
		UI.kpis = h('div', { class: 'tf-fr-kpis' });
		UI.strip = h('div', { class: 'tf-fr-strip' });
		UI.breakdown = h('div', { class: 'tf-fr-breakdown' });
		var pulse = h('section', { class: 'tf-fr-pulse', 'aria-label': 'Submission summary' },
			h('div', { class: 'tf-fr-pulse__top' }, UI.kpis, UI.strip),
			UI.breakdown
		);

		UI.notice = h('div', { class: 'tf-fr-notice-slot' });

		// Toolbar.
		UI.search = h('input', { type: 'search', class: 'tf-fr-input tf-fr-search', placeholder: 'Search entries', 'aria-label': 'Search entries', oninput: debounce(function () { setConfig({ search: UI.search.value }); }, 300) });
		UI.range = h('select', { class: 'tf-fr-select', 'aria-label': 'Date range', onchange: onRangeChange },
			[['any', 'Any time'], ['today', 'Today'], ['yesterday', 'Yesterday'], ['7', 'Last 7 days'], ['30', 'Last 30 days'], ['90', 'Last 90 days'], ['month', 'This month'], ['custom', 'Custom range']].map(function (o) {
				return h('option', { value: o[0], text: o[1] });
			})
		);
		UI.dateFrom = h('input', { type: 'date', class: 'tf-fr-input tf-fr-date', 'aria-label': 'From date', onchange: function () { setConfig({ date_from: this.value, range: 'custom' }); } });
		UI.dateTo = h('input', { type: 'date', class: 'tf-fr-input tf-fr-date', 'aria-label': 'To date', onchange: function () { setConfig({ date_to: this.value, range: 'custom' }); } });
		UI.custom = h('span', { class: 'tf-fr-custom-range', hidden: true }, UI.dateFrom, h('span', { class: 'tf-fr-dash', text: 'to' }), UI.dateTo);
		UI.status = h('select', { class: 'tf-fr-select', 'aria-label': 'Entry status', onchange: function () { setConfig({ status: this.value }); } },
			[['active', 'Active'], ['spam', 'Spam'], ['trash', 'Trash'], ['all', 'Active and spam']].map(function (o) { return h('option', { value: o[0], text: o[1] }); })
		);
		UI.starred = toggleChip('Starred', function (on) { setConfig({ starred: on }); });
		UI.unread = toggleChip('Unread', function (on) { setConfig({ unread: on }); });
		UI.addFilter = h('button', { type: 'button', class: 'tf-fr-btn tf-fr-btn--ghost', onclick: function () { openFilterEditor(null, UI.addFilter); } }, icon('plus'), 'Add filter');

		UI.colBtn = h('button', { type: 'button', class: 'tf-fr-btn', onclick: openColumns }, icon('cols'), 'Columns');
		UI.shareBtn = h('button', { type: 'button', class: 'tf-fr-btn', onclick: openShare }, icon('link'), 'Share');
		UI.exportBtn = h('button', { type: 'button', class: 'tf-fr-btn tf-fr-btn--primary', 'aria-haspopup': 'menu', onclick: openExportMenu }, icon('down'), 'Export');

		var toolbar = h('div', { class: 'tf-fr-toolbar', role: 'toolbar', 'aria-label': 'Filter and arrange entries' },
			h('div', { class: 'tf-fr-toolbar__filters' }, UI.search, UI.range, UI.custom, UI.status, UI.starred, UI.unread, UI.addFilter),
			h('div', { class: 'tf-fr-toolbar__actions' }, UI.colBtn, G.canShare ? UI.shareBtn : null, G.canExport ? UI.exportBtn : null)
		);

		UI.chips = h('div', { class: 'tf-fr-chips', 'aria-label': 'Active filters' });
		UI.newPill = h('button', { type: 'button', class: 'tf-fr-newpill', hidden: true, onclick: showNew });

		UI.tableWrap = h('div', { class: 'tf-fr-table-wrap', tabindex: '0', 'aria-label': 'Entries' });
		UI.pager = h('div', { class: 'tf-fr-pager' });

		var board = h('section', { class: 'tf-fr-board' }, toolbar, UI.chips, UI.newPill, UI.tableWrap, UI.pager);

		UI.toasts = h('div', { class: 'tf-fr-toasts', role: 'status', 'aria-live': 'polite' });
		UI.layer = h('div', { class: 'tf-fr-layer' });

		UI.hubBar = G.hub ? buildHubBar() : null;
		append(root, [UI.hubBar, masthead, UI.notice, pulse, board, UI.layer, UI.toasts]);

		S.forms.forEach(function (f) {
			UI.formSelect.appendChild(h('option', { value: f.id, text: f.title }));
		});

		renderLive();
		setInterval(renderLive, 1000);
		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape') closeLayer();
		});
	}

	/* Opened from Report hub > Edit columns: save this view onto that hub tab. */
	function buildHubBar() {
		var save = h('button', { type: 'button', class: 'tf-fr-btn tf-fr-btn--primary', onclick: function () {
			save.disabled = true;
			api('/hub/tabs/' + G.hub.id, { method: 'POST', body: { config: S.config } }).then(function () {
				toast('Saved. The “' + G.hub.label + '” tab now shows these columns and filters.', 'ok');
			}).catch(function (e) { toast(e.message, 'error'); }).then(function () { save.disabled = false; });
		} }, 'Save to report hub');
		return h('div', { class: 'tf-fr-hubbar' },
			h('div', { class: 'tf-fr-hubbar__text' },
				h('strong', { text: 'Editing the “' + G.hub.label + '” tab of the report hub' }),
				h('span', { text: 'Choose columns, sort and filters below, then save. Search and paging aren’t saved.' })
			),
			h('div', { class: 'tf-fr-hubbar__actions' },
				save,
				h('a', { class: 'tf-fr-btn', href: G.hub.url, target: '_blank', rel: 'noopener' }, 'Open hub ↗'),
				h('a', { class: 'tf-fr-btn tf-fr-btn--ghost', href: G.hub.back }, 'Back to Report hub')
			)
		);
	}

	function toggleChip(label, onChange) {
		var b = h('button', { type: 'button', class: 'tf-fr-toggle', 'aria-pressed': 'false', text: label });
		b.addEventListener('click', function () {
			var on = b.getAttribute('aria-pressed') !== 'true';
			b.setAttribute('aria-pressed', on ? 'true' : 'false');
			onChange(on);
		});
		return b;
	}

	/* ------------------------------------------------------------------ *
	 * Form selection & loading
	 * ------------------------------------------------------------------ */

	function selectForm(id, initial) {
		S.formId = id;
		UI.formSelect.value = String(id);
		S.results = null; S.stats = null; S.viewId = 0; S.dirty = false; S.pendingNew = 0; S.flash = {}; S.maxSeen = 0; S.pulse = null;
		renderTableLoading();

		var url = new URL(location.href);
		url.searchParams.set('form', id);
		history.replaceState(null, '', url);

		Promise.all([api('/forms/' + id + '/columns'), api('/forms/' + id + '/views')]).then(function (res) {
			var meta = res[0];
			S.form = meta.form;
			S.columns = meta.columns;
			S.defaults = meta.defaults;
			S.colMap = {};
			S.columns.forEach(function (c) { S.colMap[c.key] = c; });
			S.views = res[1];

			var saved = G.prefs && G.prefs.configs && G.prefs.configs[id];
			var hubCfg = G.hub && +G.hub.form_id === id && G.hub.config && G.hub.config.columns ? G.hub.config : null;
			S.config = Object.assign(clone(DEFAULT_CONFIG), { columns: meta.defaults.slice() }, hubCfg ? clone(hubCfg) : (initial && saved ? saved : {}));
			if (UI.hubBar) UI.hubBar.hidden = !(G.hub && +G.hub.form_id === id);
			S.config.page = 1;
			sanitizeConfig();
			if (!S.config.breakdown) S.config.breakdown = firstChoiceField();

			syncToolbar();
			renderViews();

			if (!meta.state.indexed) return runReindex(true);
			renderNotice(meta.state.stale ? staleNotice() : null);
			load();
		}).catch(function (e) { toast(e.message, 'error'); });
	}

	function sanitizeConfig() {
		var c = S.config;
		c.columns = (c.columns || []).filter(function (k) { return S.colMap[k]; });
		if (!c.columns.length) c.columns = S.defaults.slice();
		if (!c.sort || !S.colMap[c.sort.key]) c.sort = { key: 'date_created', dir: 'desc' };
		c.filters = (c.filters || []).filter(function (f) { return S.colMap[f.key]; });
		if (c.breakdown && !S.colMap[c.breakdown]) c.breakdown = '';
		if (c.range && c.range !== 'custom' && c.range !== 'any') applyRange(c.range, c);
	}

	function firstChoiceField() {
		var f = S.columns.filter(function (c) { return c.group === 'field' && c.kind === 'choice'; })[0];
		return f ? f.key : '';
	}

	function setConfig(patch, opts) {
		Object.assign(S.config, patch);
		if (!opts || !opts.keepPage) S.config.page = 1;
		S.dirty = true;
		renderViews();
		syncToolbar();
		load();
		savePrefs();
	}

	var savePrefs = debounce(function () {
		api('/prefs', { method: 'POST', body: { form_id: S.formId, config: S.config } }).catch(function () {});
	}, 800);

	function load(quiet) {
		var seq = ++S.reqSeq;
		if (!quiet) { S.loading = true; UI.tableWrap.classList.add('is-loading'); }
		var body = S.config;
		return Promise.all([
			api('/forms/' + S.formId + '/query', { method: 'POST', body: body }),
			api('/forms/' + S.formId + '/stats', { method: 'POST', body: body }),
			api('/forms/' + S.formId + '/pulse')
		]).then(function (res) {
			if (seq !== S.reqSeq) return;
			var prevIds = {};
			if (quiet && S.results) S.results.rows.forEach(function (r) { prevIds[r.id] = 1; });
			S.results = res[0];
			S.stats = res[1];
			S.pulse = res[2];
			S.lastCheck = Date.now();
			if (quiet) {
				S.results.rows.forEach(function (r) {
					if (!prevIds[r.id] && r.id > S.maxSeen) S.flash[r.id] = Date.now();
				});
			}
			S.maxSeen = Math.max(S.maxSeen, S.pulse.max_id);
			S.pendingNew = 0;
			UI.newPill.hidden = true;
			renderStats();
			renderTable();
			renderPager();
		}).catch(function (e) {
			if (seq === S.reqSeq) toast(e.message, 'error');
		}).then(function () {
			if (seq === S.reqSeq) { S.loading = false; UI.tableWrap.classList.remove('is-loading'); }
		});
	}

	/* ------------------------------------------------------------------ *
	 * Live updates
	 * ------------------------------------------------------------------ */

	function startPolling() {
		var every = Math.max(3, G.pollSeconds || 8) * 1000;
		setInterval(function () {
			if (!S.live || document.hidden || S.loading || !S.formId || !S.pulse) return;
			api('/forms/' + S.formId + '/pulse').then(function (p) {
				S.lastCheck = Date.now();
				var prev = S.pulse;
				if (!prev || (p.changed_at === prev.changed_at && p.total === prev.total)) return;
				var fresh = Math.max(0, p.total - prev.total);
				if (isFollowingNewest()) {
					load(true).then(function () {
						if (fresh) toast(fresh === 1 ? '1 new entry' : fresh + ' new entries', 'new');
					});
				} else {
					S.pulse = p;
					S.pendingNew += fresh;
					if (S.pendingNew) {
						UI.newPill.hidden = false;
						UI.newPill.textContent = S.pendingNew === 1 ? 'Show 1 new entry' : 'Show ' + S.pendingNew + ' new entries';
					} else {
						load(true);
					}
				}
			}).catch(function () {});
		}, every);
		document.addEventListener('visibilitychange', function () {
			if (!document.hidden && S.live && S.formId && S.pulse) load(true);
		});
	}

	/* New rows appear in place only when the person is looking at the newest entries. */
	function isFollowingNewest() {
		var s = S.config.sort;
		return S.config.page === 1 && s.dir === 'desc' && (s.key === 'date_created' || s.key === 'entry_id');
	}

	function showNew() {
		S.config.page = 1;
		S.config.sort = { key: 'date_created', dir: 'desc' };
		syncToolbar();
		load(true);
	}

	function toggleLive() {
		S.live = !S.live;
		UI.live.setAttribute('aria-pressed', S.live ? 'true' : 'false');
		if (S.live) load(true);
		renderLive();
	}

	function renderLive() {
		if (!UI.live) return;
		clear(UI.live);
		append(UI.live, [
			h('span', { class: 'tf-fr-live__dot', 'aria-hidden': 'true' }),
			h('span', { text: S.live ? 'Live' : 'Paused' }),
			S.live && S.lastCheck ? h('span', { class: 'tf-fr-live__ago', text: ', checked ' + ago(Date.now() - S.lastCheck) }) : null
		]);
		UI.live.title = S.live ? 'Watching for new entries. Click to pause.' : 'Click to resume watching for new entries.';
		UI.live.classList.toggle('is-paused', !S.live);

		// Let the new-row highlight fade, then forget it.
		var now = Date.now(), changed = false;
		Object.keys(S.flash).forEach(function (id) {
			if (now - S.flash[id] > 8000) { delete S.flash[id]; changed = true; }
		});
		if (changed && UI.tableWrap) {
			UI.tableWrap.querySelectorAll('tr.is-new').forEach(function (tr) {
				if (!S.flash[tr.dataset.id]) tr.classList.remove('is-new');
			});
		}
	}

	/* ------------------------------------------------------------------ *
	 * Index build
	 * ------------------------------------------------------------------ */

	function runReindex(first) {
		var bar = h('span', { class: 'tf-fr-progress__bar' });
		var txt = h('span', { text: 'Preparing…' });
		renderNotice(h('div', { class: 'tf-fr-notice tf-fr-notice--build' },
			h('div', null,
				h('strong', { text: first ? 'Setting up reports for this form' : 'Rebuilding this form’s report' }),
				h('p', { text: 'Existing entries are being copied into a fast reporting table. New entries are added automatically from now on.' })
			),
			h('div', { class: 'tf-fr-progress', role: 'progressbar', 'aria-valuemin': '0', 'aria-valuemax': '100' }, bar),
			txt
		));
		renderTableLoading();

		function step(page) {
			return api('/forms/' + S.formId + '/reindex', { method: 'POST', body: { page: page } }).then(function (r) {
				var pct = r.total ? Math.round((r.processed / r.total) * 100) : 100;
				bar.style.width = pct + '%';
				bar.parentNode.setAttribute('aria-valuenow', pct);
				txt.textContent = nf.format(r.processed) + ' of ' + nf.format(r.total) + ' entries';
				if (!r.done) return step(r.next_page);
			});
		}
		return step(0).then(function () {
			renderNotice(null);
			var f = S.forms.filter(function (x) { return x.id === S.formId; })[0];
			if (f) { f.indexed = true; f.stale = false; }
			toast('Report is ready', 'ok');
			load();
		}).catch(function (e) {
			renderNotice(h('div', { class: 'tf-fr-notice tf-fr-notice--error' },
				h('div', null, h('strong', { text: 'The report could not be built' }), h('p', { text: e.message })),
				h('button', { type: 'button', class: 'tf-fr-btn', text: 'Try again', onclick: function () { runReindex(first); } })
			));
		});
	}

	function staleNotice() {
		return h('div', { class: 'tf-fr-notice' },
			h('div', null,
				h('strong', { text: 'This form’s fields have changed' }),
				h('p', { text: 'Older entries may show values in their previous format until the report is rebuilt.' })
			),
			h('button', { type: 'button', class: 'tf-fr-btn', text: 'Rebuild report', onclick: function () { runReindex(false); } })
		);
	}

	function renderNotice(node) {
		clear(UI.notice);
		if (node) UI.notice.appendChild(node);
	}

	/* ------------------------------------------------------------------ *
	 * Toolbar & chips
	 * ------------------------------------------------------------------ */

	function syncToolbar() {
		var c = S.config;
		if (document.activeElement !== UI.search) UI.search.value = c.search || '';
		UI.range.value = c.range || 'any';
		UI.custom.hidden = (c.range !== 'custom');
		UI.dateFrom.value = c.date_from || '';
		UI.dateTo.value = c.date_to || '';
		UI.status.value = c.status;
		UI.starred.setAttribute('aria-pressed', c.starred ? 'true' : 'false');
		UI.unread.setAttribute('aria-pressed', c.unread ? 'true' : 'false');
		renderChips();
	}

	function applyRange(range, target) {
		var t = new Date(); t.setHours(0, 0, 0, 0);
		var from = '', to = '';
		if (range === 'today') { from = to = ymd(t); }
		else if (range === 'yesterday') { var y = new Date(t); y.setDate(y.getDate() - 1); from = to = ymd(y); }
		else if (range === 'month') { from = ymd(new Date(t.getFullYear(), t.getMonth(), 1)); to = ymd(t); }
		else if (/^\d+$/.test(range)) { var s = new Date(t); s.setDate(s.getDate() - (+range - 1)); from = ymd(s); to = ymd(t); }
		target.date_from = from; target.date_to = to; target.range = range;
		return target;
	}

	function onRangeChange() {
		var r = UI.range.value;
		if (r === 'custom') {
			UI.custom.hidden = false;
			S.config.range = 'custom';
			UI.dateFrom.focus();
			return;
		}
		setConfig(applyRange(r, {}));
	}

	var OPS = {
		contains: 'contains', not_contains: 'does not contain', is: 'is', is_not: 'is not',
		gt: 'is greater than', lt: 'is less than', empty: 'is empty', not_empty: 'is not empty'
	};
	function opsFor(col) {
		if (col.kind === 'number') return ['is', 'is_not', 'gt', 'lt', 'empty', 'not_empty'];
		if (col.kind === 'date' || col.kind === 'datetime') return ['is', 'gt', 'lt', 'empty', 'not_empty'];
		if (col.kind === 'bool') return ['is'];
		if (col.kind === 'choice') return ['is', 'is_not', 'contains', 'empty', 'not_empty'];
		return ['contains', 'not_contains', 'is', 'is_not', 'empty', 'not_empty'];
	}
	function opLabel(col, op) {
		if (col.kind === 'date' || col.kind === 'datetime') {
			if (op === 'gt') return 'is after';
			if (op === 'lt') return 'is before';
		}
		return OPS[op];
	}

	function renderChips() {
		clear(UI.chips);
		var c = S.config;
		c.filters.forEach(function (f, i) {
			var col = S.colMap[f.key];
			if (!col) return;
			var val = f.op === 'empty' || f.op === 'not_empty' ? '' : (col.kind === 'bool' ? (/^(1|yes|true|y)$/i.test(f.value) ? 'Yes' : 'No') : f.value);
			var chip = h('span', { class: 'tf-fr-chip' },
				h('button', { type: 'button', class: 'tf-fr-chip__body', title: 'Edit filter', onclick: function (e) { openFilterEditor(i, e.currentTarget); } },
					h('span', { class: 'tf-fr-chip__key', text: col.label }), ' ', opLabel(col, f.op), val ? ' ' : '', val ? h('b', { text: val }) : null
				),
				h('button', { type: 'button', class: 'tf-fr-chip__x', 'aria-label': 'Remove filter ' + col.label, onclick: function () {
					var next = c.filters.slice(); next.splice(i, 1); setConfig({ filters: next });
				} }, icon('x'))
			);
			UI.chips.appendChild(chip);
		});
		var any = c.filters.length || c.search || c.starred || c.unread || c.status !== 'active' || (c.range && c.range !== 'any');
		if (any) {
			UI.chips.appendChild(h('button', { type: 'button', class: 'tf-fr-link', text: 'Clear all', onclick: function () {
				UI.search.value = '';
				setConfig({ filters: [], search: '', starred: false, unread: false, status: 'active', range: 'any', date_from: '', date_to: '' });
			} }));
		}
		UI.chips.hidden = !any;
	}

	/* ------------------------------------------------------------------ *
	 * Popovers & drawers
	 * ------------------------------------------------------------------ */

	var lastFocus = null;
	function closeLayer() {
		if (!UI.layer || !UI.layer.firstChild) return;
		clear(UI.layer);
		UI.layer.className = 'tf-fr-layer';
		if (lastFocus && lastFocus.focus) lastFocus.focus();
	}

	function popover(anchor, content, cls) {
		closeLayer();
		lastFocus = anchor;
		var rect = anchor.getBoundingClientRect();
		var box = h('div', { class: 'tf-fr-pop ' + (cls || ''), role: 'dialog' }, content);
		var scrim = h('div', { class: 'tf-fr-scrim tf-fr-scrim--clear', onclick: closeLayer });
		UI.layer.className = 'tf-fr-layer is-open';
		append(UI.layer, [scrim, box]);
		var w = box.offsetWidth;
		var left = Math.min(rect.left, window.innerWidth - w - 16);
		box.style.top = (rect.bottom + 6) + 'px';
		box.style.left = Math.max(16, left) + 'px';
		var first = box.querySelector('select, input, button');
		if (first) first.focus();
		return box;
	}

	function drawer(title, body, footer) {
		closeLayer();
		lastFocus = document.activeElement;
		var panel = h('aside', { class: 'tf-fr-drawer', role: 'dialog', 'aria-modal': 'true', 'aria-label': title },
			h('header', { class: 'tf-fr-drawer__head' },
				h('h2', { text: title }),
				h('button', { type: 'button', class: 'tf-fr-iconbtn', 'aria-label': 'Close', onclick: closeLayer }, icon('x'))
			),
			h('div', { class: 'tf-fr-drawer__body' }, body),
			footer ? h('footer', { class: 'tf-fr-drawer__foot' }, footer) : null
		);
		UI.layer.className = 'tf-fr-layer is-open';
		append(UI.layer, [h('div', { class: 'tf-fr-scrim', onclick: closeLayer }), panel]);
		var f = panel.querySelector('.tf-fr-drawer__body input, .tf-fr-drawer__body button, .tf-fr-iconbtn');
		if (f) f.focus();
		return panel;
	}

	/* Filter editor */
	function openFilterEditor(index, anchor) {
		var existing = index !== null ? S.config.filters[index] : null;
		var fieldCols = S.columns;
		var keySel = h('select', { class: 'tf-fr-select', 'aria-label': 'Column' },
			h('optgroup', { label: 'Form fields' }, fieldCols.filter(function (c) { return c.group === 'field'; }).map(function (c) { return h('option', { value: c.key, text: c.label }); })),
			h('optgroup', { label: 'Entry details' }, fieldCols.filter(function (c) { return c.group === 'entry'; }).map(function (c) { return h('option', { value: c.key, text: c.label }); }))
		);
		var opSel = h('select', { class: 'tf-fr-select', 'aria-label': 'Condition' });
		var valWrap = h('div', { class: 'tf-fr-pop__val' });
		var valInput;

		function refresh(keepVal) {
			var col = S.colMap[keySel.value];
			var current = keepVal ? opSel.value : null;
			clear(opSel);
			opsFor(col).forEach(function (op) { opSel.appendChild(h('option', { value: op, text: opLabel(col, op) })); });
			if (current && opsFor(col).indexOf(current) > -1) opSel.value = current;
			refreshVal(keepVal ? (valInput && valInput.value) : '');
		}
		function refreshVal(v) {
			var col = S.colMap[keySel.value];
			var op = opSel.value;
			clear(valWrap);
			if (op === 'empty' || op === 'not_empty') { valInput = null; return; }
			if (col.kind === 'bool') {
				valInput = h('select', { class: 'tf-fr-select', 'aria-label': 'Value' }, h('option', { value: '1', text: 'Yes' }), h('option', { value: '0', text: 'No' }));
			} else if (col.choices && col.choices.length && (op === 'is' || op === 'is_not')) {
				valInput = h('select', { class: 'tf-fr-select', 'aria-label': 'Value' }, col.choices.map(function (ch) { return h('option', { value: ch, text: ch }); }));
			} else if (col.kind === 'date' || col.kind === 'datetime') {
				valInput = h('input', { type: 'date', class: 'tf-fr-input', 'aria-label': 'Value' });
			} else {
				valInput = h('input', { type: col.kind === 'number' ? 'number' : 'text', step: 'any', class: 'tf-fr-input', 'aria-label': 'Value', placeholder: 'Value' });
			}
			if (v) valInput.value = v;
			valWrap.appendChild(valInput);
		}

		keySel.addEventListener('change', function () { refresh(false); });
		opSel.addEventListener('change', function () { refreshVal(valInput && valInput.value); });

		if (existing) { keySel.value = existing.key; refresh(false); opSel.value = existing.op; refreshVal(existing.value); }
		else refresh(false);

		var form = h('form', { class: 'tf-fr-pop__form', onsubmit: function (e) {
			e.preventDefault();
			var f = { key: keySel.value, op: opSel.value, value: valInput ? String(valInput.value).trim() : '' };
			if (valInput && !f.value) { valInput.focus(); return; }
			var next = S.config.filters.slice();
			if (existing) next[index] = f; else next.push(f);
			closeLayer();
			setConfig({ filters: next });
		} },
			h('p', { class: 'tf-fr-pop__title', text: existing ? 'Edit filter' : 'Show entries where' }),
			keySel, opSel, valWrap,
			h('div', { class: 'tf-fr-pop__actions' },
				h('button', { type: 'button', class: 'tf-fr-btn tf-fr-btn--ghost', text: 'Cancel', onclick: closeLayer }),
				h('button', { type: 'submit', class: 'tf-fr-btn tf-fr-btn--primary', text: existing ? 'Update filter' : 'Add filter' })
			)
		);
		popover(anchor, form, 'tf-fr-pop--filter');
	}

	/* Column picker: check to show, drag (or use arrows) to reorder. */
	function openColumns() {
		var order = S.config.columns.slice();
		S.columns.forEach(function (c) { if (order.indexOf(c.key) === -1) order.push(c.key); });
		var shown = {};
		S.config.columns.forEach(function (k) { shown[k] = true; });

		var list = h('ol', { class: 'tf-fr-collist' });
		var find = h('input', { type: 'search', class: 'tf-fr-input', placeholder: 'Find a column', 'aria-label': 'Find a column', oninput: draw });
		var count = h('span', { class: 'tf-fr-muted' });
		var dragKey = null;

		function move(key, delta) {
			var i = order.indexOf(key), j = i + delta;
			if (j < 0 || j >= order.length) return;
			order.splice(i, 1); order.splice(j, 0, key);
			draw();
			var btn = list.querySelector('[data-key="' + key + '"] .tf-fr-move-' + (delta < 0 ? 'up' : 'dn'));
			if (btn) btn.focus();
		}

		function draw() {
			clear(list);
			var q = find.value.trim().toLowerCase();
			order.forEach(function (key) {
				var col = S.colMap[key];
				if (q && col.label.toLowerCase().indexOf(q) === -1) return;
				var id = 'tf-fr-col-' + key;
				var li = h('li', { class: 'tf-fr-colrow' + (shown[key] ? ' is-on' : ''), 'data-key': key, draggable: q ? null : 'true' },
					h('span', { class: 'tf-fr-grip', 'aria-hidden': 'true' }, icon('grip')),
					h('input', { type: 'checkbox', id: id, checked: !!shown[key], onchange: function () { shown[key] = this.checked; li.classList.toggle('is-on', this.checked); updateCount(); } }),
					h('label', { for: id }, col.label, (function () { var k = col.group === 'entry' ? 'Entry detail' : prettyType(col.type); return k.toLowerCase() === col.label.toLowerCase() ? null : h('span', { class: 'tf-fr-colrow__kind', text: k }); })()),
					h('span', { class: 'tf-fr-colrow__move' },
						h('button', { type: 'button', class: 'tf-fr-iconbtn tf-fr-move-up', 'aria-label': 'Move ' + col.label + ' up', onclick: function () { move(key, -1); } }, icon('up')),
						h('button', { type: 'button', class: 'tf-fr-iconbtn tf-fr-move-dn', 'aria-label': 'Move ' + col.label + ' down', onclick: function () { move(key, 1); } }, icon('dn'))
					)
				);
				li.addEventListener('dragstart', function (e) { dragKey = key; li.classList.add('is-drag'); e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', key); });
				li.addEventListener('dragend', function () { li.classList.remove('is-drag'); dragKey = null; });
				li.addEventListener('dragover', function (e) {
					if (!dragKey || dragKey === key) return;
					e.preventDefault();
					var r = li.getBoundingClientRect();
					var after = e.clientY > r.top + r.height / 2;
					var from = order.indexOf(dragKey);
					order.splice(from, 1);
					var to = order.indexOf(key) + (after ? 1 : 0);
					order.splice(to, 0, dragKey);
					var dragged = list.querySelector('[data-key="' + dragKey + '"]');
					if (after) li.after(dragged); else li.before(dragged);
				});
				list.appendChild(li);
			});
			updateCount();
		}
		function updateCount() {
			var n = order.filter(function (k) { return shown[k]; }).length;
			count.textContent = n + ' of ' + order.length + ' shown';
		}
		draw();

		drawer('Columns',
			[h('div', { class: 'tf-fr-colhead' }, find, count), list],
			[
				h('button', { type: 'button', class: 'tf-fr-link', text: 'Reset to default', onclick: function () {
					order = S.defaults.slice(); S.columns.forEach(function (c) { if (order.indexOf(c.key) === -1) order.push(c.key); });
					shown = {}; S.defaults.forEach(function (k) { shown[k] = true; }); draw();
				} }),
				h('span', { class: 'tf-fr-spacer' }),
				h('button', { type: 'button', class: 'tf-fr-btn', text: 'Cancel', onclick: closeLayer }),
				h('button', { type: 'button', class: 'tf-fr-btn tf-fr-btn--primary', text: 'Apply columns', onclick: function () {
					var cols = order.filter(function (k) { return shown[k]; });
					if (!cols.length) { toast('Choose at least one column', 'error'); return; }
					closeLayer();
					setConfig({ columns: cols }, { keepPage: true });
				} })
			]
		);
	}

	function prettyType(t) {
		var map = { text: 'Single line', textarea: 'Paragraph', select: 'Drop down', radio: 'Radio buttons', checkbox: 'Checkboxes', multiselect: 'Multi select', number: 'Number', name: 'Name', email: 'Email', phone: 'Phone', address: 'Address', date: 'Date', time: 'Time', website: 'Website', fileupload: 'File upload', list: 'List', consent: 'Consent', product: 'Product', total: 'Total', hidden: 'Hidden' };
		return map[t] || (t ? t.charAt(0).toUpperCase() + t.slice(1) : 'Field');
	}

	/* ------------------------------------------------------------------ *
	 * Share links: read-only, no sign-in needed
	 * ------------------------------------------------------------------ */

	function copyText(text) {
		if (navigator.clipboard && window.isSecureContext) return navigator.clipboard.writeText(text);
		return new Promise(function (resolve, reject) {
			var ta = h('textarea', { class: 'tf-fr-hidden' }); ta.value = text;
			document.body.appendChild(ta); ta.select();
			try { document.execCommand('copy') ? resolve() : reject(); } catch (e) { reject(e); }
			ta.remove();
		});
	}

	function limitLabel(n) { return n ? n + ' per page' : 'All on one page'; }

	/* The Google Apps Script that adds a share link's new entries to a sheet as new rows. */
	var scriptTemplate = null;
	function sheetScript(link) {
		var ready = scriptTemplate ? Promise.resolve(scriptTemplate) : fetch(G.sheetScriptUrl, { credentials: 'same-origin' }).then(function (r) {
			if (!r.ok) throw new Error('The Google Sheets script could not be loaded (' + r.status + ').');
			return r.text();
		}).then(function (t) { scriptTemplate = t; return t; });
		return ready.then(function (t) {
			var esc = function (v) { return String(v).replace(/\\/g, '\\\\').replace(/'/g, "\\'"); };
			return t.split('__REPORT_URL__').join(esc(link.sheet_url))
				.split('__NAME__').join(String(link.name).replace(/\*\//g, '').replace(/[\r\n]+/g, ' '));
		});
	}

	function openSheets(link) {
		var script = '';
		var code = h('textarea', { class: 'tf-fr-input tf-fr-code', readonly: true, rows: '12', 'aria-label': 'Apps Script code', spellcheck: 'false' });
		code.value = 'Loading…';
		var copyBtn = h('button', { type: 'button', class: 'tf-fr-btn tf-fr-btn--primary tf-fr-btn--small', text: 'Copy script', disabled: true, onclick: function () {
			copyText(script).then(function () { toast('Script copied', 'ok'); }, function () { code.focus(); code.select(); });
		} });
		sheetScript(link).then(function (s) { script = s; code.value = s; copyBtn.disabled = false; })
			.catch(function (e) { code.value = e.message; });

		var steps = [
			['Open the Google Sheet', 'Use a new or existing spreadsheet. Entries go on a tab called “Live report”, which is created for you. You can rename it later.'],
			['Open Apps Script', 'In the sheet, choose Extensions, then Apps Script. Delete anything in the editor, including an older version of this script.'],
			['Paste the script and save', 'Copy the script below, paste it in, and click Save.'],
			['Run it once', 'Choose startAutoSync from the function list at the top and click Run. Google asks you to allow access the first time; approve it.'],
			['Done', 'Existing entries are copied in, then new ones are added as new rows every 5 minutes. A Live report menu in the sheet lets you sync now, stop, or check the status.']
		];
		drawer('Sync to Google Sheets', [
			h('button', { type: 'button', class: 'tf-fr-link tf-fr-back', text: 'Back to share links', onclick: openShare }),
			h('p', { class: 'tf-fr-share-intro' }, 'Adds new entries from “', h('b', { text: link.name }), '” to a Google Sheet as new rows every 5 minutes, like Zapier. Rows already in the sheet are never changed, so you can edit, sort, highlight and add your own columns.'),
			h('ol', { class: 'tf-fr-steps' }, steps.map(function (s) { return h('li', null, h('b', { text: s[0] }), h('span', { text: s[1] })); })),
			h('div', { class: 'tf-fr-codehead' }, h('span', { text: 'Apps Script' }), copyBtn),
			code,
			h('ul', { class: 'tf-fr-notes' },
				h('li', { text: 'Keep the Entry ID column: it’s how the sync knows which entries are already in the sheet. Other columns can be moved, and new rows still line up by header name.' }),
				h('li', { text: 'Deleted rows aren’t added back, and changes made to an entry after it was added aren’t copied over.' }),
				h('li', { text: 'Replacing the older version of this script? Paste over it and run startAutoSync again. Rows already in the sheet stay as they are; only newer entries are added.' }),
				h('li', { text: 'Anyone the sheet is shared with can see these entries, so share it as carefully as the link. Turning off the link stops the sync and keeps the rows already added.' })
			)
		]);
	}

	function brandingRow(state, onChange) {
		var wrap = h('div', { class: 'tf-fr-brand' });
		function draw() {
			clear(wrap);
			var preview = h('div', { class: 'tf-fr-brand__preview' },
				state.logo
					? h('span', { class: 'tf-fr-brand__logo' + (state.plate ? ' has-plate' : '') }, h('img', { src: state.logo.url, alt: 'Current logo' }))
					: h('span', { class: 'tf-fr-brand__none', text: 'No logo' })
			);
			var pick = h('button', { type: 'button', class: 'tf-fr-btn tf-fr-btn--small', text: state.logo ? 'Change logo' : 'Choose logo', onclick: chooseLogo });
			var remove = state.logo ? h('button', { type: 'button', class: 'tf-fr-btn tf-fr-btn--small tf-fr-btn--ghost', text: 'Remove', onclick: function () { save({ logo_id: 0 }); } }) : null;
			var plate = h('input', { type: 'checkbox', id: 'tf-fr-brand-plate', checked: state.plate });
			plate.addEventListener('change', function () { save({ plate: plate.checked }); });
			add2(wrap, [
				preview,
				h('div', { class: 'tf-fr-brand__body' },
					h('span', { class: 'tf-fr-field__label', text: 'Logo on shared pages' }),
					h('span', { class: 'tf-fr-field__hint', text: 'Shown at the top left of every link. Wide logos work best.' }),
					h('div', { class: 'tf-fr-brand__actions' }, pick, remove),
					state.logo ? h('label', { class: 'tf-fr-check' }, plate, ' White background behind the logo') : null
				)
			]);
		}
		function add2(el, c) { append(el, c); }
		function save(patch) {
			api('/branding', { method: 'POST', body: patch }).then(function (b) {
				state.logo = b.logo; state.plate = b.plate; draw(); onChange(state);
			}).catch(function (e) { toast(e.message, 'error'); });
		}
		function chooseLogo() {
			if (!window.wp || !wp.media) { toast('The media library isn’t available on this page.', 'error'); return; }
			var frame = wp.media({ title: 'Choose a logo for shared pages', library: { type: 'image' }, multiple: false, button: { text: 'Use this logo' } });
			frame.on('select', function () {
				var a = frame.state().get('selection').first().toJSON();
				save({ logo_id: a.id });
			});
			frame.open();
		}
		draw();
		return wrap;
	}

	function openShare() {
		var created = h('div', { class: 'tf-fr-share-created', hidden: true });
		var list = h('ul', { class: 'tf-fr-sharelist', 'aria-live': 'polite' });
		var view = currentView();
		var name = h('input', { type: 'text', class: 'tf-fr-input', id: 'tf-fr-share-name', maxlength: '120', value: view ? view.name : (S.form ? S.form.title : '') });
		var limit = 50;
		var hint = h('p', { class: 'tf-fr-field__hint' });
		var limits = h('div', { class: 'tf-fr-seg', role: 'radiogroup', 'aria-labelledby': 'tf-fr-share-limit' });
		[[50, '50'], [100, '100'], [0, 'All']].forEach(function (o) {
			var b = h('button', { type: 'button', role: 'radio', class: 'tf-fr-seg__opt', 'aria-checked': o[0] === limit ? 'true' : 'false', text: o[1], onclick: function () {
				limit = o[0];
				limits.querySelectorAll('.tf-fr-seg__opt').forEach(function (x) { x.setAttribute('aria-checked', 'false'); });
				b.setAttribute('aria-checked', 'true');
				hint.textContent = limitHint();
			} });
			limits.appendChild(b);
		});
		function limitHint() {
			var total = S.results ? S.results.total : 0;
			if (!limit) return 'All ' + nf.format(total) + ' matching entries on one page. Visitors can switch to 50 or 100 per page.';
			return 'Visitors see ' + limit + ' at a time, newest first unless you sorted otherwise, with Next ' + limit + ' at the bottom to see more. They can also switch page size.';
		}
		hint.textContent = limitHint();

		var expiry = h('select', { class: 'tf-fr-select', id: 'tf-fr-share-exp' },
			[[0, 'Never, until you turn it off'], [1, 'After 1 day'], [7, 'After 7 days'], [30, 'After 30 days'], [90, 'After 90 days']].map(function (o) { return h('option', { value: o[0], text: o[1] }); })
		);
		var dl = h('input', { type: 'checkbox', id: 'tf-fr-share-dl' });
		var showCharts = h('input', { type: 'checkbox', id: 'tf-fr-share-charts', checked: true });
		var showLogo = h('input', { type: 'checkbox', id: 'tf-fr-share-logo', checked: true });
		var logoRow = h('label', { class: 'tf-fr-check', hidden: true }, showLogo, ' Show the logo on this link');

		var cols = S.config.columns.map(function (k) { return S.colMap[k]; }).filter(Boolean);
		var sensitive = cols.filter(function (c) { return c.kind === 'email' || ['phone', 'address', 'name'].indexOf(c.type) > -1 || c.key === 'ip'; });
		var nFilters = S.config.filters.length + (S.config.search ? 1 : 0) + (S.config.starred ? 1 : 0) + (S.config.unread ? 1 : 0);

		var submit = h('button', { type: 'submit', class: 'tf-fr-btn tf-fr-btn--primary', text: 'Create link' });
		var form = h('form', { class: 'tf-fr-share-form', onsubmit: function (e) {
			e.preventDefault();
			submit.disabled = true;
			api('/forms/' + S.formId + '/shares', { method: 'POST', body: {
				name: name.value.trim(), limit: limit, expires_days: +expiry.value, allow_download: dl.checked, show_logo: showLogo.checked, show_charts: showCharts.checked, config: S.config
			} }).then(function (link) {
				shares.unshift(link);
				drawList();
				showCreated(link);
				copyText(link.url).then(function () { toast('Link created and copied', 'ok'); }, function () { toast('Link created', 'ok'); });
			}).catch(function (err) { toast(err.message, 'error'); }).then(function () { submit.disabled = false; });
		} },
			h('div', { class: 'tf-fr-field' }, h('label', { for: 'tf-fr-share-name', text: 'Name' }), name),
			h('div', { class: 'tf-fr-field' }, h('span', { class: 'tf-fr-field__label', id: 'tf-fr-share-limit', text: 'Entries per page' }), limits, hint),
			h('div', { class: 'tf-fr-field' }, h('label', { for: 'tf-fr-share-exp', text: 'Link stops working' }), expiry),
			h('label', { class: 'tf-fr-check' }, showCharts, ' Show charts: today, last 7 days, entries per day and answer breakdown'),
			h('label', { class: 'tf-fr-check' }, dl, ' Let people with the link download a CSV'),
			logoRow,
			h('div', { class: 'tf-fr-share-scope' },
				h('p', null, 'Shares ', h('b', { text: cols.length + (cols.length === 1 ? ' column' : ' columns') }), ': ', cols.map(function (c) { return c.label; }).join(', '), '.',
					nFilters ? ' Uses this view’s ' + (nFilters === 1 ? 'filter' : nFilters + ' filters') + '.' : ''),
				sensitive.length ? h('p', { class: 'tf-fr-share-warn', text: 'Includes contact details (' + sensitive.map(function (c) { return c.label; }).join(', ') + '). Anyone with the link can see them without signing in. Change columns first to leave them out.' }) : null
			),
			h('div', { class: 'tf-fr-share-actions' }, submit)
		);

		function showCreated(link) {
			clear(created);
			created.hidden = false;
			var input = h('input', { type: 'text', class: 'tf-fr-input tf-fr-share-url', readonly: true, value: link.url, 'aria-label': 'Share link', onfocus: function () { this.select(); } });
			append(created, [
				h('p', { class: 'tf-fr-share-created__title', text: 'Your link is ready' }),
				h('div', { class: 'tf-fr-share-urlrow' }, input,
					h('button', { type: 'button', class: 'tf-fr-btn', text: 'Copy', onclick: function () { copyText(link.url).then(function () { toast('Link copied', 'ok'); }); } }),
					h('a', { class: 'tf-fr-btn', href: link.url, target: '_blank', rel: 'noopener noreferrer', text: 'Open' })
				)
			]);
			input.focus();
		}

		var shares = [];
		function drawList() {
			clear(list);
			if (!shares.length) {
				list.appendChild(h('li', { class: 'tf-fr-sharelist__none', text: 'No links for this form yet.' }));
				return;
			}
			shares.forEach(function (sh) {
				var exp = parseLocal(sh.expires_at);
				var seen = sh.views ? 'Opened ' + (sh.views === 1 ? 'once' : sh.views + ' times') + (sh.last_viewed_at ? ', last ' + df.format(parseLocal(sh.last_viewed_at)) : '') : 'Not opened yet';
				list.appendChild(h('li', { class: 'tf-fr-sharelist__item' + (sh.expired ? ' is-expired' : '') },
					h('div', { class: 'tf-fr-sharelist__main' },
						h('span', { class: 'tf-fr-sharelist__name', text: sh.name }),
						h('span', { class: 'tf-fr-sharelist__meta', text: limitLabel(sh.limit) + ', ' + sh.columns + ' columns' + (sh.show_charts ? ', with charts' : '') + (sh.allow_download ? ', CSV allowed' : '') + '.' }),
						h('span', { class: 'tf-fr-sharelist__meta', text: (sh.expired ? 'Expired ' + df.format(exp) : (exp ? 'Works until ' + df.format(exp) : 'No expiry')) + '. ' + seen + '.' })
					),
					h('div', { class: 'tf-fr-sharelist__actions' },
						sh.expired ? null : h('button', { type: 'button', class: 'tf-fr-btn tf-fr-btn--small', text: 'Copy link', onclick: function () { copyText(sh.url).then(function () { toast('Link copied', 'ok'); }, function () { showCreated(sh); }); } }),
						sh.expired ? null : h('a', { class: 'tf-fr-btn tf-fr-btn--small tf-fr-btn--ghost', href: sh.url, target: '_blank', rel: 'noopener noreferrer', text: 'Open' }),
						sh.expired ? null : h('button', { type: 'button', class: 'tf-fr-btn tf-fr-btn--small tf-fr-btn--ghost', text: 'Google Sheets', onclick: function () { openSheets(sh); } }),
						h('button', { type: 'button', class: 'tf-fr-btn tf-fr-btn--small tf-fr-btn--danger', text: sh.expired ? 'Delete' : 'Turn off', onclick: function () {
							if (!sh.expired && !window.confirm('Turn off “' + sh.name + '”? Anyone using this link, and any Google Sheet syncing from it, will lose access right away. This can’t be undone.')) return;
							api('/shares/' + sh.id, { method: 'DELETE' }).then(function () {
								shares = shares.filter(function (x) { return x.id !== sh.id; });
								drawList();
								created.hidden = true;
								toast(sh.expired ? 'Deleted “' + sh.name + '”' : 'Turned off “' + sh.name + '”', 'ok');
							}).catch(function (err) { toast(err.message, 'error'); });
						} })
					)
				));
			});
		}

		var brandSlot = h('div');
		drawer('Share a read-only link', [
			h('p', { class: 'tf-fr-share-intro', text: 'Anyone with the link can see these entries without signing in. It updates as new entries arrive, and you can turn it off at any time.' }),
			brandSlot,
			form,
			created,
			h('h3', { class: 'tf-fr-entry__sub', text: 'Links for this form' }),
			list
		]);

		if (G.canBrand) {
			api('/branding').then(function (b) {
				brandSlot.appendChild(brandingRow({ logo: b.logo, plate: b.plate }, function (st) { logoRow.hidden = !st.logo; }));
				logoRow.hidden = !b.logo;
			}).catch(function () {});
		}

		list.appendChild(h('li', { class: 'tf-fr-sharelist__none', text: 'Loading…' }));
		api('/forms/' + S.formId + '/shares').then(function (rows) { shares = rows; drawList(); })
			.catch(function (err) { clear(list).appendChild(h('li', { class: 'tf-fr-sharelist__none', text: err.message })); });
		name.focus();
		name.select();
	}

	/* Export menu */
	function openExportMenu() {
		var total = S.results ? S.results.total : 0;
		function go(format, scope) {
			closeLayer();
			var f = h('form', { method: 'post', action: G.exportUrl, class: 'tf-fr-hidden' },
				h('input', { type: 'hidden', name: 'action', value: 'tf_fr_export' }),
				h('input', { type: 'hidden', name: '_wpnonce', value: G.exportNonce }),
				h('input', { type: 'hidden', name: 'form_id', value: S.formId }),
				h('input', { type: 'hidden', name: 'format', value: format }),
				h('input', { type: 'hidden', name: 'scope', value: scope }),
				h('input', { type: 'hidden', name: 'config', value: JSON.stringify(S.config) })
			);
			document.body.appendChild(f);
			f.submit();
			setTimeout(function () { f.remove(); }, 1000);
			toast('Preparing your ' + (format === 'xlsx' ? 'Excel' : 'CSV') + ' file of ' + nf.format(total) + ' ' + (total === 1 ? 'entry' : 'entries'), 'ok');
		}
		var item = function (label, sub, fn) {
			return h('button', { type: 'button', class: 'tf-fr-menu__item', role: 'menuitem', onclick: fn }, h('span', { text: label }), h('small', { text: sub }));
		};
		var visible = S.config.columns.length;
		var menu = h('div', { class: 'tf-fr-menu', role: 'menu' },
			h('p', { class: 'tf-fr-pop__title', text: 'Export ' + nf.format(total) + ' matching ' + (total === 1 ? 'entry' : 'entries') }),
			G.xlsx ? item('Excel, shown columns', visible + ' columns in this order', function () { go('xlsx', 'visible'); }) : null,
			G.xlsx ? item('Excel, every column', S.columns.length + ' columns', function () { go('xlsx', 'all'); }) : null,
			item('CSV, shown columns', visible + ' columns in this order', function () { go('csv', 'visible'); }),
			item('CSV, every column', S.columns.length + ' columns', function () { go('csv', 'all'); })
		);
		var pop = popover(UI.exportBtn, menu, 'tf-fr-pop--menu');
		// Right-align with the button.
		var r = UI.exportBtn.getBoundingClientRect();
		pop.style.left = Math.max(16, r.right - pop.offsetWidth) + 'px';
	}

	/* ------------------------------------------------------------------ *
	 * Saved views
	 * ------------------------------------------------------------------ */

	function renderViews() {
		clear(UI.viewSelect);
		UI.viewSelect.appendChild(h('option', { value: '0', text: S.viewId ? 'Unsaved view' : (S.dirty ? 'Unsaved view' : 'Default view') }));
		var mine = S.views.filter(function (v) { return v.mine; });
		var shared = S.views.filter(function (v) { return !v.mine; });
		if (mine.length) UI.viewSelect.appendChild(h('optgroup', { label: 'Your views' }, mine.map(function (v) { return h('option', { value: v.id, text: v.name + (v.shared ? ' (shared)' : '') }); })));
		if (shared.length) UI.viewSelect.appendChild(h('optgroup', { label: 'Shared with you' }, shared.map(function (v) { return h('option', { value: v.id, text: v.name }); })));
		UI.viewSelect.value = String(S.viewId);

		clear(UI.viewActions);
		var active = currentView();
		if (active && active.mine && S.dirty) {
			UI.viewActions.appendChild(h('button', { type: 'button', class: 'tf-fr-btn tf-fr-btn--small', text: 'Save changes', onclick: function () {
				api('/views/' + active.id, { method: 'POST', body: { config: S.config } }).then(function (v) {
					replaceView(v); S.dirty = false; renderViews(); toast('Saved changes to “' + v.name + '”', 'ok');
				}).catch(function (e) { toast(e.message, 'error'); });
			} }));
		}
		if (!active || S.dirty) {
			UI.viewActions.appendChild(h('button', { type: 'button', class: 'tf-fr-btn tf-fr-btn--small tf-fr-btn--ghost', text: active ? 'Save as new' : 'Save view', onclick: function (e) { openSaveView(e.currentTarget); } }));
		}
		if (active && active.mine) {
			UI.viewActions.appendChild(h('button', { type: 'button', class: 'tf-fr-btn tf-fr-btn--small tf-fr-btn--ghost', text: 'Delete', onclick: function () {
				if (!window.confirm('Delete the view “' + active.name + '”? This can’t be undone.')) return;
				api('/views/' + active.id, { method: 'DELETE' }).then(function () {
					S.views = S.views.filter(function (v) { return v.id !== active.id; });
					S.viewId = 0; renderViews(); toast('Deleted “' + active.name + '”', 'ok');
				}).catch(function (e) { toast(e.message, 'error'); });
			} }));
		}
	}

	function currentView() {
		return S.views.filter(function (v) { return v.id === S.viewId; })[0] || null;
	}
	function replaceView(v) {
		S.views = S.views.map(function (x) { return x.id === v.id ? v : x; });
	}

	function onViewChange() {
		var id = +UI.viewSelect.value;
		var v = S.views.filter(function (x) { return x.id === id; })[0];
		S.viewId = id;
		S.config = Object.assign(clone(DEFAULT_CONFIG), { columns: S.defaults.slice() }, v ? clone(v.config) : {});
		sanitizeConfig();
		if (!S.config.breakdown) S.config.breakdown = firstChoiceField();
		S.dirty = false;
		renderViews();
		syncToolbar();
		load();
		savePrefs();
	}

	function openSaveView(anchor) {
		var name = h('input', { type: 'text', class: 'tf-fr-input', placeholder: 'For example, Unread this week', 'aria-label': 'View name', maxlength: '120', required: true });
		var share = h('input', { type: 'checkbox', id: 'tf-fr-share' });
		var form = h('form', { class: 'tf-fr-pop__form', onsubmit: function (e) {
			e.preventDefault();
			if (!name.value.trim()) { name.focus(); return; }
			api('/forms/' + S.formId + '/views', { method: 'POST', body: { name: name.value.trim(), shared: share.checked, config: S.config } }).then(function (v) {
				S.views.push(v); S.viewId = v.id; S.dirty = false; closeLayer(); renderViews(); toast('Saved “' + v.name + '”', 'ok');
			}).catch(function (err) { toast(err.message, 'error'); });
		} },
			h('p', { class: 'tf-fr-pop__title', text: 'Save this view' }),
			h('p', { class: 'tf-fr-muted', text: 'Keeps the columns, sort and filters you have now.' }),
			name,
			h('label', { class: 'tf-fr-check' }, share, ' Share with everyone who can see reports'),
			h('div', { class: 'tf-fr-pop__actions' },
				h('button', { type: 'button', class: 'tf-fr-btn tf-fr-btn--ghost', text: 'Cancel', onclick: closeLayer }),
				h('button', { type: 'submit', class: 'tf-fr-btn tf-fr-btn--primary', text: 'Save view' })
			)
		);
		popover(anchor, form, 'tf-fr-pop--save');
	}

	/* ------------------------------------------------------------------ *
	 * Pulse: numbers, day strip, breakdown
	 * ------------------------------------------------------------------ */

	function renderStats() {
		var st = S.stats;
		if (!st) return;
		clear(UI.kpis);

		var delta = st.prev7 ? Math.round(((st.last7 - st.prev7) / st.prev7) * 100) : null;
		var deltaText = delta === null ? (st.last7 ? 'none the week before' : '') : (delta === 0 ? 'same as the week before' : (delta > 0 ? '+' : '−') + Math.abs(delta) + '% on the week before');

		append(UI.kpis, [
			kpi(st.today, 'today', st.yesterday === st.today ? 'same as yesterday' : nf.format(st.yesterday) + ' yesterday', 'is-today'),
			kpi(st.last7, 'in the last 7 days', deltaText, delta === null ? '' : (delta >= 0 ? 'is-up' : 'is-down')),
			kpi(st.matching, st.matching === 1 ? 'entry matches' : 'entries match', describeScope(), '')
		]);

		renderStrip(st.series);
		renderBreakdown(st.breakdown);
	}

	function describeScope() {
		var c = S.config, bits = [];
		var label = { any: 'all time', today: 'today', yesterday: 'yesterday', '7': 'last 7 days', '30': 'last 30 days', '90': 'last 90 days', month: 'this month' }[c.range];
		if (c.range === 'custom' && (c.date_from || c.date_to)) {
			var a = parseLocal(c.date_from), b = parseLocal(c.date_to);
			label = (a ? df.format(a) : 'start') + ' to ' + (b ? df.format(b) : 'today');
		}
		bits.push(label || 'all time');
		var n = c.filters.length + (c.search ? 1 : 0) + (c.starred ? 1 : 0) + (c.unread ? 1 : 0);
		if (n) bits.push(n === 1 ? '1 filter' : n + ' filters');
		return bits.join(', ');
	}

	function kpi(n, label, sub, cls) {
		return h('div', { class: 'tf-fr-kpi ' + (cls || '') },
			h('div', { class: 'tf-fr-kpi__n', text: nf.format(n) }),
			h('div', { class: 'tf-fr-kpi__label', text: label }),
			sub ? h('div', { class: 'tf-fr-kpi__sub', text: sub }) : null
		);
	}

	function renderStrip(series) {
		clear(UI.strip);
		if (!series || !series.length) return;
		var max = Math.max.apply(null, series.map(function (s) { return s.count; })) || 1;
		var today = ymd(new Date());
		var first = parseLocal(series[0].date), last = parseLocal(series[series.length - 1].date);
		var total = series.reduce(function (a, s) { return a + s.count; }, 0);

		var bars = h('div', { class: 'tf-fr-strip__bars', role: 'list', 'aria-label': 'Entries per day' });
		series.forEach(function (s) {
			var d = parseLocal(s.date);
			var pct = s.count ? Math.max(6, Math.round((s.count / max) * 100)) : 0;
			var b = h('button', {
				type: 'button', role: 'listitem',
				class: 'tf-fr-bar' + (s.date === today ? ' is-today' : '') + (!s.count ? ' is-zero' : '') + (S.config.date_from === s.date && S.config.date_to === s.date ? ' is-picked' : ''),
				'aria-label': dWeek.format(d) + ': ' + s.count + (s.count === 1 ? ' entry' : ' entries') + '. Show only this day.',
				'data-tip': dWeek.format(d) + '\n' + nf.format(s.count) + (s.count === 1 ? ' entry' : ' entries'),
				onclick: function () {
					if (S.config.date_from === s.date && S.config.date_to === s.date) setConfig(applyRange('any', {}));
					else setConfig({ date_from: s.date, date_to: s.date, range: 'custom' });
				}
			}, h('span', { class: 'tf-fr-bar__fill', style: 'height:' + pct + '%' }));
			bars.appendChild(b);
		});

		append(UI.strip, [
			h('div', { class: 'tf-fr-strip__head' },
				h('span', { text: 'Entries per day' }),
				h('span', { class: 'tf-fr-muted', text: nf.format(total) + ' over ' + series.length + ' days' })
			),
			bars,
			h('div', { class: 'tf-fr-strip__axis' },
				h('span', { text: dShort.format(first) }),
				h('span', { text: series[series.length - 1].date === today ? 'Today' : dShort.format(last) })
			)
		]);
	}

	function renderBreakdown(b) {
		clear(UI.breakdown);
		var options = S.columns.filter(function (c) { return c.group === 'field' && (c.kind === 'choice' || c.type === 'text' || c.type === 'hidden' || c.type === 'number'); });
		if (!options.length) { UI.breakdown.hidden = true; return; }
		UI.breakdown.hidden = false;

		var sel = h('select', { class: 'tf-fr-select tf-fr-select--quiet', 'aria-label': 'Break down by field', onchange: function () { setConfig({ breakdown: this.value }, { keepPage: true }); } },
			h('option', { value: '', text: 'Choose a field' }),
			options.map(function (c) { return h('option', { value: c.key, text: c.label }); })
		);
		sel.value = S.config.breakdown || '';

		var head = h('div', { class: 'tf-fr-breakdown__head' }, h('span', { text: 'Answers to' }), sel,
			b ? h('span', { class: 'tf-fr-muted', text: nf.format(b.answered) + ' answered' }) : null);
		UI.breakdown.appendChild(head);

		if (!b) return;
		if (!b.items.length) {
			UI.breakdown.appendChild(h('p', { class: 'tf-fr-muted tf-fr-breakdown__none', text: 'No answers to this field among the matching entries.' }));
			return;
		}
		var max = Math.max.apply(null, b.items.map(function (i) { return i.count; })) || 1;
		var list = h('ul', { class: 'tf-fr-hbars' });
		b.items.forEach(function (it) {
			var share = b.answered ? Math.round((it.count / b.answered) * 100) : 0;
			var active = S.config.filters.some(function (f) { return f.key === b.key && f.value === it.label; });
			list.appendChild(h('li', null,
				h('button', { type: 'button', class: 'tf-fr-hbar' + (active ? ' is-active' : ''), title: active ? 'Remove this filter' : 'Show only entries with this answer', onclick: function () {
					var rest = S.config.filters.filter(function (f) { return !(f.key === b.key && f.value === it.label); });
					if (!active) rest.push({ key: b.key, op: (S.colMap[b.key].type === 'checkbox' || S.colMap[b.key].type === 'multiselect') ? 'contains' : 'is', value: it.label });
					setConfig({ filters: rest });
				} },
					h('span', { class: 'tf-fr-hbar__label', text: it.label || '(blank)' }),
					h('span', { class: 'tf-fr-hbar__track' }, h('span', { class: 'tf-fr-hbar__fill', style: 'width:' + Math.max(2, Math.round((it.count / max) * 100)) + '%' })),
					h('span', { class: 'tf-fr-hbar__n', text: nf.format(it.count) }),
					h('span', { class: 'tf-fr-hbar__pct', text: share + '%' })
				)
			));
		});
		UI.breakdown.appendChild(list);
	}

	/* ------------------------------------------------------------------ *
	 * Table
	 * ------------------------------------------------------------------ */

	function renderTableLoading() {
		clear(UI.tableWrap).appendChild(h('div', { class: 'tf-fr-skeleton', 'aria-hidden': 'true' },
			Array.from({ length: 8 }).map(function () { return h('span'); })
		));
		clear(UI.pager);
	}

	function renderTable() {
		var res = S.results;
		clear(UI.tableWrap);
		if (!res) return;
		var cols = S.config.columns.map(function (k) { return S.colMap[k]; }).filter(Boolean);

		if (!res.rows.length) {
			var filtered = S.config.filters.length || S.config.search || S.config.starred || S.config.unread || S.config.range !== 'any' || S.config.status !== 'active';
			UI.tableWrap.appendChild(h('div', { class: 'tf-fr-empty tf-fr-empty--table' },
				h('h2', { text: filtered ? 'No entries match these filters' : 'No entries yet' }),
				h('p', { text: filtered ? 'Loosen a filter or clear them to see more.' : 'New submissions to this form will appear here within seconds.' }),
				filtered ? h('button', { type: 'button', class: 'tf-fr-btn', text: 'Clear filters', onclick: function () {
					UI.search.value = '';
					setConfig({ filters: [], search: '', starred: false, unread: false, status: 'active', range: 'any', date_from: '', date_to: '' });
				} }) : null
			));
			return;
		}

		var sort = S.config.sort;
		var thead = h('thead', null, h('tr', null,
			G.canEdit ? h('th', { class: 'tf-fr-th-star', scope: 'col' }, h('span', { class: 'screen-reader-text', text: 'Starred' })) : null,
			cols.map(function (c) {
				var active = sort.key === c.key;
				var dir = active ? sort.dir : null;
				return h('th', { scope: 'col', 'aria-sort': active ? (dir === 'asc' ? 'ascending' : 'descending') : 'none', class: 'tf-fr-th tf-fr-k-' + c.kind + (active ? ' is-sorted' : '') },
					h('button', { type: 'button', class: 'tf-fr-sort', onclick: function () {
						var next = active ? (dir === 'asc' ? 'desc' : 'asc') : (c.kind === 'text' || c.kind === 'choice' || c.kind === 'email' ? 'asc' : 'desc');
						setConfig({ sort: { key: c.key, dir: next } });
					} },
						h('span', { text: c.label }),
						h('span', { class: 'tf-fr-sort__ind', 'aria-hidden': 'true' }, icon(active && dir === 'asc' ? 'up' : 'dn'))
					)
				);
			})
		));

		var tbody = h('tbody');
		res.rows.forEach(function (row) {
			var tr = h('tr', {
				class: (row.read ? '' : 'is-unread') + (S.flash[row.id] ? ' is-new' : ''),
				'data-id': row.id, tabindex: '0',
				'aria-label': 'Entry ' + row.id + (row.read ? '' : ', unread'),
				onclick: function (e) { if (!e.target.closest('a, button')) openEntry(row.id); },
				onkeydown: function (e) { if (e.key === 'Enter' && e.target === tr) openEntry(row.id); }
			},
				G.canEdit ? h('td', { class: 'tf-fr-td-star' }, starButton(row)) : null,
				cols.map(function (c) { return h('td', { class: 'tf-fr-k-' + c.kind }, formatCell(c, row.cells[c.key])); })
			);
			tbody.appendChild(tr);
		});

		UI.tableWrap.appendChild(h('table', { class: 'tf-fr-table' }, thead, tbody));
	}

	function starButton(row) {
		var b = h('button', { type: 'button', class: 'tf-fr-star' + (row.starred ? ' is-on' : ''), 'aria-pressed': row.starred ? 'true' : 'false', 'aria-label': row.starred ? 'Unstar entry ' + row.id : 'Star entry ' + row.id }, icon('star'));
		b.addEventListener('click', function () {
			var on = !row.starred;
			row.starred = on;
			b.classList.toggle('is-on', on);
			b.setAttribute('aria-pressed', on ? 'true' : 'false');
			api('/entries/' + row.id + '/flags', { method: 'POST', body: { is_starred: on } }).catch(function (e) {
				row.starred = !on; b.classList.toggle('is-on', !on); toast(e.message, 'error');
			});
		});
		return b;
	}

	function formatCell(col, v) {
		if (v === '' || v === null || v === undefined) return h('span', { class: 'tf-fr-nil', 'aria-label': 'empty', text: '—' });
		switch (col.kind) {
			case 'datetime':
				var d = parseLocal(v);
				return d ? h('time', { datetime: v, text: dtf.format(d) }) : String(v);
			case 'date':
				return String(v);
			case 'number':
				if (col.key === 'entry_id') return String(v);
				if (col.key === 'payment_amount') return cf.format(+v);
				var n = typeof v === 'number' ? v : parseFloat(String(v).replace(/[^0-9.\-]/g, ''));
				return isNaN(n) || !/^[\s$€£¥]*-?[\d,.]+\s*$/.test(String(v)) ? String(v) : (col.type === 'total' || col.type === 'product' ? cf.format(n) : nf.format(n));
			case 'bool':
				return v ? h('span', { class: 'tf-fr-yes' }, icon('check'), h('span', { class: 'screen-reader-text', text: 'Yes' })) : h('span', { class: 'tf-fr-nil', text: 'No' });
			case 'email':
				return h('a', { href: 'mailto:' + v, text: v });
			case 'url':
				var urls = String(v).split(/,\s*(?=https?:)/).filter(Boolean);
				if (urls.length > 1) return h('span', null, urls.map(function (u, i) { return [i ? ' ' : '', h('a', { href: u, target: '_blank', rel: 'noopener', text: 'File ' + (i + 1) })]; }));
				if (!/^https?:/i.test(urls[0] || '')) return String(v);
				return h('a', { href: urls[0], target: '_blank', rel: 'noopener', title: urls[0], text: shortUrl(urls[0]) });
			default:
				if (col.key === 'status') return h('span', { class: 'tf-fr-status tf-fr-status--' + v, text: v.charAt(0).toUpperCase() + v.slice(1) });
				var s = String(v);
				return s.length > 120 ? h('span', { class: 'tf-fr-clamp', title: s, text: s }) : s;
		}
	}

	function shortUrl(u) {
		try {
			var x = new URL(u);
			var p = x.pathname.replace(/\/$/, '');
			var tail = p.split('/').pop();
			return x.hostname.replace(/^www\./, '') + (tail ? '/…/' + tail : '');
		} catch (e) { return u; }
	}

	function renderPager() {
		clear(UI.pager);
		var res = S.results;
		if (!res || !res.total) return;
		var from = (res.page - 1) * res.per_page + 1;
		var to = Math.min(res.total, res.page * res.per_page);
		var pages = Math.max(1, Math.ceil(res.total / res.per_page));
		var per = h('select', { class: 'tf-fr-select tf-fr-select--quiet', 'aria-label': 'Entries per page', onchange: function () { setConfig({ per_page: +this.value }); } },
			[25, 50, 100, 250, 500].map(function (n) { return h('option', { value: n, text: n + ' per page' }); })
		);
		per.value = String(res.per_page);
		append(UI.pager, [
			h('span', { class: 'tf-fr-pager__count', text: nf.format(from) + '–' + nf.format(to) + ' of ' + nf.format(res.total) }),
			per,
			h('span', { class: 'tf-fr-spacer' }),
			h('button', { type: 'button', class: 'tf-fr-btn tf-fr-btn--small', disabled: res.page <= 1, text: 'Previous', onclick: function () { setConfig({ page: res.page - 1 }, { keepPage: true }); UI.tableWrap.scrollTop = 0; } }),
			h('span', { class: 'tf-fr-pager__pages', text: 'Page ' + res.page + ' of ' + nf.format(pages) }),
			h('button', { type: 'button', class: 'tf-fr-btn tf-fr-btn--small', disabled: res.page >= pages, text: 'Next', onclick: function () { setConfig({ page: res.page + 1 }, { keepPage: true }); UI.tableWrap.scrollTop = 0; } })
		]);
	}

	/* ------------------------------------------------------------------ *
	 * Entry drawer
	 * ------------------------------------------------------------------ */

	function openEntry(id) {
		var body = h('div', { class: 'tf-fr-entry' }, h('div', { class: 'tf-fr-skeleton tf-fr-skeleton--short', 'aria-hidden': 'true' }, [1, 2, 3, 4].map(function () { return h('span'); })));
		var foot = h('div', { class: 'tf-fr-entry__foot' });
		drawer('Entry #' + id, body, foot);
		api('/entries/' + id).then(function (e) {
			clear(body);
			var fields = S.columns.filter(function (c) { return c.group === 'field'; });
			var meta = S.columns.filter(function (c) { return c.group === 'entry' && c.key !== 'entry_id'; });
			var dl = h('dl', { class: 'tf-fr-dl' });
			fields.forEach(function (c) {
				var v = e.cells[c.key];
				append(dl, [h('dt', { text: c.label }), h('dd', { class: 'tf-fr-k-' + c.kind }, formatCell(c, v))]);
			});
			var dl2 = h('dl', { class: 'tf-fr-dl tf-fr-dl--meta' });
			meta.forEach(function (c) {
				var v = e.cells[c.key];
				if (v === '' || v === null) return;
				append(dl2, [h('dt', { text: c.label }), h('dd', null, formatCell(c, v))]);
			});
			append(body, [dl, h('h3', { class: 'tf-fr-entry__sub', text: 'Entry details' }), dl2]);
			clear(foot).appendChild(h('a', { class: 'tf-fr-btn', href: e.admin_url }, 'Open in Gravity Forms', icon('ext')));
			if (G.canEdit && !e.read) {
				api('/entries/' + id + '/flags', { method: 'POST', body: { is_read: true } }).then(function () {
					var tr = UI.tableWrap.querySelector('tr[data-id="' + id + '"]');
					if (tr) tr.classList.remove('is-unread');
					if (S.results) S.results.rows.forEach(function (r) { if (r.id === id) r.read = true; });
				}).catch(function () {});
			}
		}).catch(function (err) {
			clear(body).appendChild(h('p', { text: err.message }));
		});
	}

	/* ------------------------------------------------------------------ *
	 * Toasts
	 * ------------------------------------------------------------------ */

	function toast(msg, kind) {
		var t = h('div', { class: 'tf-fr-toast tf-fr-toast--' + (kind || 'info') }, msg);
		UI.toasts.appendChild(t);
		setTimeout(function () { t.classList.add('is-out'); }, kind === 'error' ? 6000 : 3200);
		setTimeout(function () { t.remove(); }, kind === 'error' ? 6400 : 3600);
	}

	boot();
})();

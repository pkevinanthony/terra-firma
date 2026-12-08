/* Terra Firma events calendar: month grid and list, with details in a small dialog. Times are the site's wall-clock times. */
(function () {
	function BOOT(name, init) {
		var ready = function () { init(document); };
		if (document.readyState !== 'loading') { ready(); } else { document.addEventListener('DOMContentLoaded', ready); }
		var hook = function () { window.elementorFrontend.hooks.addAction('frontend/element_ready/' + name + '.default', function ($el) { init($el[0]); }); };
		if (window.elementorFrontend && window.elementorFrontend.hooks) { hook(); } else { window.addEventListener('elementor/frontend/init', hook); }
	}

	function parse(iso) { var m = /^(\d{4})-(\d\d)-(\d\d)(?:[T ](\d\d):(\d\d))?/.exec(iso || ''); return m ? new Date(+m[1], +m[2] - 1, +m[3], +(m[4] || 0), +(m[5] || 0)) : null; }
	function key(d) { return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2); }
	function dayStart(d) { return new Date(d.getFullYear(), d.getMonth(), d.getDate()); }
	function setup(el) {
		var c = JSON.parse(el.getAttribute('data-tf-calendar') || '{}'), tx = c.txt || {}, lang = document.documentElement.lang || undefined;
		var fMonth = new Intl.DateTimeFormat(lang, { month: 'long', year: 'numeric' }), fDay = new Intl.DateTimeFormat(lang, { weekday: 'short' }), fLong = new Intl.DateTimeFormat(lang, { weekday: 'long', month: 'long', day: 'numeric' }),
			fTime = new Intl.DateTimeFormat(lang, { hour: 'numeric', minute: '2-digit' }), fShort = new Intl.DateTimeFormat(lang, { month: 'short' });
		var evs = (c.ev || []).map(function (e) { var s = parse(e.s), en = parse(e.e) || s; if (!s) { return null; } if (en < s) { en = s; } var last = en; if (e.a) { en = new Date(en.getFullYear(), en.getMonth(), en.getDate() + 1); } return { e: e, s: s, en: en, last: last }; }).filter(Boolean);
		var body = el.querySelector('.tf-cal-body'), title = el.querySelector('.tf-cal-title'), prev = el.querySelector('.tf-cal-prev'), next = el.querySelector('.tf-cal-next'), today = el.querySelector('.tf-cal-today'), views = el.querySelector('.tf-cal-views');
		var now = parse(c.today) || new Date(), view = c.view, pop = null, back = null;
		var first = evs.filter(function (x) { return x.en >= dayStart(now); })[0];
		var cur = new Date(now.getFullYear(), now.getMonth(), 1);
		if (first && !evs.some(function (x) { return x.s.getMonth() === now.getMonth() && x.s.getFullYear() === now.getFullYear(); })) { cur = new Date(first.s.getFullYear(), first.s.getMonth(), 1); }
		function on(day) { var a = dayStart(day), b = new Date(a.getFullYear(), a.getMonth(), a.getDate() + 1); return evs.filter(function (x) { return x.s < b && (x.en > a || +dayStart(x.s) === +a); }); }
		function when(x) {
			var same = key(x.s) === key(x.e.a ? x.last : x.en);
			if (x.e.a) { return same ? tx.allday : fLong.format(x.s) + ' – ' + fLong.format(x.last); }
			return (same ? fTime.format(x.s) + (x.en > x.s ? ' – ' + fTime.format(x.en) : '') : fLong.format(x.s) + ' ' + fTime.format(x.s) + ' – ' + fLong.format(x.en) + ' ' + fTime.format(x.en));
		}
		function item(x, withDate) {
			var li = document.createElement('li'); li.className = 'tf-cal-ev-item';
			if (x.e.c) { li.style.setProperty('--tf-cal-c', x.e.c); }
			if (withDate) { var b = document.createElement('span'); b.className = 'tf-cal-badge'; b.innerHTML = '<span></span><strong></strong>'; b.firstChild.textContent = fShort.format(x.s); b.lastChild.textContent = x.s.getDate(); li.appendChild(b); }
			var d = document.createElement('div'), h = document.createElement(x.e.u ? 'a' : 'strong');
			h.className = 'tf-cal-ev-title'; h.textContent = x.e.t; if (x.e.u) { h.href = x.e.u; if (x.e.x) { h.target = '_blank'; h.rel = 'noopener'; } }
			d.appendChild(h);
			var m = document.createElement('p'); m.className = 'tf-cal-ev-meta'; m.textContent = (withDate && !x.e.a ? fLong.format(x.s) + ', ' : '') + when(x) + (x.e.p ? ' · ' + x.e.p : ''); d.appendChild(m);
			if (x.e.d) { var p = document.createElement('p'); p.className = 'tf-cal-ev-text'; p.textContent = x.e.d; d.appendChild(p); }
			li.appendChild(d); return li;
		}
		function closePop() { if (pop) { pop.remove(); pop = null; if (back) { back.focus(); back = null; } } }
		function openPop(from, heading, list) {
			closePop(); back = from;
			pop = document.createElement('div'); pop.className = 'tf-cal-pop'; pop.setAttribute('role', 'dialog'); pop.setAttribute('aria-label', heading); pop.tabIndex = -1;
			var h = document.createElement('p'); h.className = 'tf-cal-pop-h'; h.textContent = heading;
			var x = document.createElement('button'); x.type = 'button'; x.className = 'tf-cal-pop-x'; x.setAttribute('aria-label', tx.close); x.textContent = '×'; x.addEventListener('click', closePop);
			var ul = document.createElement('ul'); ul.className = 'tf-cal-evs'; list.forEach(function (e) { ul.appendChild(item(e, false)); });
			pop.appendChild(x); pop.appendChild(h); pop.appendChild(ul); el.appendChild(pop);
			var r = from.getBoundingClientRect(), base = el.getBoundingClientRect(), w = Math.min(320, base.width - 16);
			pop.style.width = w + 'px'; pop.style.top = (r.bottom - base.top + 6) + 'px'; pop.style.left = Math.max(8, Math.min(r.left - base.left, base.width - w - 8)) + 'px';
			pop.focus();
		}
		el.addEventListener('keydown', function (e) { if (e.key === 'Escape' && pop) { e.preventDefault(); closePop(); } });
		document.addEventListener('click', function (e) { if (pop && !pop.contains(e.target) && !e.target.closest('.tf-cal-chip,.tf-cal-day,.tf-cal-more')) { closePop(); } });
		function month() {
			title.textContent = fMonth.format(cur);
			var t = document.createElement('table'), thead = document.createElement('thead'), tr = document.createElement('tr'), tb = document.createElement('tbody');
			t.className = 'tf-cal-grid';
			for (var i = 0; i < 7; i++) { var wd = new Date(2023, 0, 1 + ((i + c.week) % 7)), th = document.createElement('th'); th.scope = 'col'; th.textContent = fDay.format(wd); th.setAttribute('abbr', new Intl.DateTimeFormat(lang, { weekday: 'long' }).format(wd)); tr.appendChild(th); }
			thead.appendChild(tr); t.appendChild(thead);
			var start = new Date(cur.getFullYear(), cur.getMonth(), 1 - ((cur.getDay() - c.week + 7) % 7)), row;
			for (var k = 0; k < 42; k++) {
				var day = new Date(start.getFullYear(), start.getMonth(), start.getDate() + k);
				if (k % 7 === 0) { if (k >= 35 && day.getMonth() !== cur.getMonth()) { break; } row = document.createElement('tr'); tb.appendChild(row); }
				var td = document.createElement('td'), list = on(day), out = day.getMonth() !== cur.getMonth();
				td.className = (out ? 'is-out ' : '') + (key(day) === key(now) ? 'is-today ' : '') + (list.length ? 'has-ev' : '');
				var num = document.createElement(list.length ? 'button' : 'span'); num.className = 'tf-cal-day'; num.textContent = day.getDate();
				if (list.length) { num.type = 'button'; num.setAttribute('aria-label', fLong.format(day) + ', ' + (list.length === 1 ? tx.event : tx.events.replace('%d', list.length))); (function (d, l) { num.addEventListener('click', function () { openPop(this, fLong.format(d), l); }); })(day, list); }
				else { num.setAttribute('aria-hidden', 'true'); var sr = document.createElement('span'); sr.className = 'screen-reader-text'; sr.textContent = fLong.format(day); td.appendChild(sr); }
				if (key(day) === key(now)) { td.setAttribute('aria-current', 'date'); }
				td.appendChild(num);
				list.slice(0, 3).forEach(function (x) {
					var b = document.createElement('button'); b.type = 'button'; b.className = 'tf-cal-chip' + (x.e.a || key(x.s) !== key(x.last) ? ' is-span' : ''); b.tabIndex = -1; b.setAttribute('aria-hidden', 'true');
					if (x.e.c) { b.style.setProperty('--tf-cal-c', x.e.c); }
					b.textContent = (x.e.a || key(x.s) !== key(day) ? '' : fTime.format(x.s) + ' ') + x.e.t;
					b.addEventListener('click', function () { openPop(this, x.e.t, [x]); }); td.appendChild(b);
				});
				if (list.length > 3) { var more = document.createElement('button'); more.type = 'button'; more.className = 'tf-cal-more'; more.tabIndex = -1; more.setAttribute('aria-hidden', 'true'); more.textContent = tx.more.replace('%d', list.length - 3); (function (d, l) { more.addEventListener('click', function () { openPop(this, fLong.format(d), l); }); })(day, list); td.appendChild(more); }
				row.appendChild(td);
			}
			t.appendChild(tb); body.innerHTML = ''; body.appendChild(t);
		}
		function list() {
			var from = dayStart(now), l = evs.filter(function (x) { return c.past || x.en >= from; });
			if (!c.past) { l = l.slice(0, c.n); } else { l = l.slice(-c.n); }
			title.textContent = '';
			var ul = document.createElement('ul'); ul.className = 'tf-cal-evs tf-cal-agenda';
			l.forEach(function (x) { ul.appendChild(item(x, true)); });
			if (!l.length) { var li = document.createElement('li'); li.className = 'tf-cal-none'; li.textContent = tx.none; ul.appendChild(li); }
			body.innerHTML = ''; body.appendChild(ul);
		}
		function draw() {
			closePop(); el.classList.toggle('is-list', view === 'list');
			[prev, next, today].forEach(function (b) { b.hidden = view === 'list'; });
			if (views) { views.hidden = false; views.querySelectorAll('button').forEach(function (b) { b.setAttribute('aria-pressed', String(b.getAttribute('data-view') === view)); }); }
			if (view === 'list') { list(); } else { month(); }
		}
		prev.addEventListener('click', function () { cur = new Date(cur.getFullYear(), cur.getMonth() - 1, 1); draw(); });
		next.addEventListener('click', function () { cur = new Date(cur.getFullYear(), cur.getMonth() + 1, 1); draw(); });
		today.addEventListener('click', function () { cur = new Date(now.getFullYear(), now.getMonth(), 1); draw(); });
		if (views) { views.addEventListener('click', function (e) { var b = e.target.closest('[data-view]'); if (b) { view = b.getAttribute('data-view'); draw(); } }); }
		draw();
	}
	function init(root) { (root || document).querySelectorAll('[data-tf-calendar]:not([data-tf-ready])').forEach(function (el) { el.setAttribute('data-tf-ready', '1'); setup(el); }); }
	BOOT('tf-calendar', init);
})();

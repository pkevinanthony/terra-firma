/* Terra Firma code block: copy button and a small, safe highlighter (text nodes only). */
(function () {
	function BOOT(name, init) {
		var ready = function () { init(document); };
		if (document.readyState !== 'loading') { ready(); } else { document.addEventListener('DOMContentLoaded', ready); }
		var hook = function () { window.elementorFrontend.hooks.addAction('frontend/element_ready/' + name + '.default', function ($el) { init($el[0]); }); };
		if (window.elementorFrontend && window.elementorFrontend.hooks) { hook(); } else { window.addEventListener('elementor/frontend/init', hook); }
	}

	var KW = {
		js: 'async await break case catch class const continue default delete do else export extends false finally for from function if import in instanceof let new null of return static super switch this throw true try typeof undefined var void while yield',
		php: 'abstract and array as break case catch class clone const continue declare default do echo else elseif empty endforeach endif extends false final finally fn for foreach function global if implements include instanceof interface isset list match namespace new null or private protected public readonly require require_once return static switch throw trait true try use var while yield',
		py: 'and as assert async await break class continue def del elif else except False finally for from global if import in is lambda None nonlocal not or pass raise return True try while with yield',
		sh: 'case do done elif else esac export fi for function if in local return then until while echo cd sudo',
		sql: 'select from where and or not insert into values update set delete create table alter drop index join left right inner outer on group by order having limit offset as distinct null is in like between union all primary key',
		css: 'important media supports keyframes from to root',
		json: 'true false null'
	};
	KW.ts = KW.js + ' interface type enum implements private public protected readonly declare namespace keyof as any string number boolean';
	var RULES = {
		c: /^(\/\/[^\n]*|\/\*[\s\S]*?\*\/|#(?!\{)[^\n]*|--[^\n]*|<!--[\s\S]*?-->)/,
		s: /^("(?:\\.|[^"\\])*"|'(?:\\.|[^'\\])*'|`(?:\\.|[^`\\])*`)/,
		n: /^(0x[\da-f]+|\d+(?:\.\d+)?(?:e[+-]?\d+)?)\b/i,
		w: /^[$@]?[A-Za-z_][\w-]*/
	};
	function tokens(src, lang) {
		var out = [], kw = (' ' + (KW[lang] || '') + ' '), ci = lang === 'sql', cm = { js: /^\/[\/*]/, ts: /^\/[\/*]/, php: /^(\/[\/*]|#)/, py: /^#/, sh: /^#/, sql: /^--|^\/\*/, css: /^\/\*/, html: /^<!--/, json: /^$^/ }[lang] || /^$^/;
		var buf = '';
		function flush() { if (buf) { out.push([null, buf]); buf = ''; } }
		while (src) {
			var m = null, cls = null;
			if (cm.test(src) && (m = RULES.c.exec(src))) { cls = 'c'; }
			else if (lang === 'html' && (m = /^<\/?[A-Za-z][\w-]*/.exec(src))) { cls = 't'; }
			else if ((m = RULES.s.exec(src))) { cls = 's'; }
			else if (/[\w$@]/.test(buf.slice(-1)) === false && (m = RULES.n.exec(src))) { cls = 'n'; }
			else if ((m = RULES.w.exec(src))) {
				var w = m[0], test = ci ? w.toLowerCase() : w;
				if (kw.indexOf(' ' + test + ' ') > -1) { cls = 'k'; }
				else if (/^\s*\(/.test(src.slice(w.length))) { cls = 'f'; }
				else if (lang === 'php' && w.charAt(0) === '$') { cls = 'n'; }
				else if (lang === 'css' && /^\s*:/.test(src.slice(w.length))) { cls = 'f'; }
				else { buf += w; src = src.slice(w.length); continue; }
			}
			if (m && cls) { flush(); out.push([cls, m[0]]); src = src.slice(m[0].length); }
			else { buf += src.charAt(0); src = src.slice(1); }
		}
		flush();
		return out;
	}
	function paint(code, lang) {
		var lines = code.querySelectorAll('.tf-code-line');
		var texts = Array.prototype.map.call(lines, function (l) { return l.textContent; }), all = texts.join('\n'), toks = tokens(all, lang), li = 0;
		lines.forEach(function (l) { l.textContent = ''; });
		toks.forEach(function (t) {
			t[1].split('\n').forEach(function (part, k) {
				if (k > 0) { li++; }
				if (!part || !lines[li]) { return; }
				var node = document.createTextNode(part);
				if (t[0]) { var sp = document.createElement('span'); sp.className = t[0]; sp.appendChild(node); node = sp; }
				lines[li].appendChild(node);
			});
		});
	}
	function setup(el) {
		var c = JSON.parse(el.getAttribute('data-tf-code') || '{}'), code = el.querySelector('code'), btn = el.querySelector('.tf-code-copy'), said = el.querySelector('.tf-code-said');
		if (c.hl && c.lang !== 'plain' && code.textContent.length < 60000) { paint(code, c.lang); }
		if (btn && navigator.clipboard) {
			btn.hidden = false;
			var label = btn.querySelector('span'), orig = label.textContent;
			btn.addEventListener('click', function () {
				var text = Array.prototype.map.call(code.querySelectorAll('.tf-code-line'), function (l) { return l.textContent; }).join('\n');
				navigator.clipboard.writeText(text).then(function () { label.textContent = c.copied; said.textContent = c.copied; }, function () { label.textContent = c.failed; said.textContent = c.failed; });
				setTimeout(function () { label.textContent = orig; said.textContent = ''; }, 2000);
			});
		}
	}
	function init(root) { (root || document).querySelectorAll('[data-tf-code]:not([data-tf-ready])').forEach(function (el) { el.setAttribute('data-tf-ready', '1'); setup(el); }); }
	BOOT('tf-code', init);
})();

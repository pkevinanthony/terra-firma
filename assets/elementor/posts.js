/* Terra Firma post widgets: "Load more" and category tabs. */
(function () {
	function BOOT(name, init) {
		var ready = function () { init(document); };
		if (document.readyState !== 'loading') { ready(); } else { document.addEventListener('DOMContentLoaded', ready); }
		var hook = function () { window.elementorFrontend.hooks.addAction('frontend/element_ready/' + name + '.default', function ($el) { init($el[0]); }); };
		if (window.elementorFrontend && window.elementorFrontend.hooks) { hook(); } else { window.addEventListener('elementor/frontend/init', hook); }
	}

	function setup(el) {
		var c = JSON.parse(el.getAttribute('data-tf-posts') || '{}'), per = c.per || 0, shown = per, filter = '*';
		var items = Array.prototype.slice.call(el.querySelectorAll('.tf-pg-item,.tf-pl-item'));
		var wrap = el.querySelector('.tf-pg-more-wrap'), more = el.querySelector('.tf-pg-more');
		function apply() {
			var m = items.filter(function (it) { return filter === '*' || it.getAttribute('data-cats') === filter; });
			items.forEach(function (it) { it.hidden = true; });
			m.forEach(function (it, i) { it.hidden = per > 0 && i >= shown; });
			if (wrap) { wrap.hidden = !(per > 0 && m.length > shown); }
		}
		el.querySelectorAll('.tf-pl-tab').forEach(function (b) {
			b.addEventListener('click', function () {
				filter = b.getAttribute('data-filter');
				el.querySelectorAll('.tf-pl-tab').forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
				apply();
			});
		});
		if (more) {
			more.addEventListener('click', function () {
				var before = items.filter(function (it) { return !it.hidden; }).length;
				shown += per; apply();
				var first = items.filter(function (it) { return !it.hidden; })[before], a = first && first.querySelector('.tf-pc-title a');
				if (a) { a.focus(); }
			});
		}
		apply();
	}
	function init(root) { (root || document).querySelectorAll('[data-tf-posts]:not([data-tf-ready])').forEach(function (el) { el.setAttribute('data-tf-ready', '1'); setup(el); }); }
	BOOT('tf-post-grid', init);
	BOOT('tf-post-list', init);
})();

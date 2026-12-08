/* Terra Firma galleries: filter buttons and "Load more". */
(function () {
	function BOOT(name, init) {
		var ready = function () { init(document); };
		if (document.readyState !== 'loading') { ready(); } else { document.addEventListener('DOMContentLoaded', ready); }
		var hook = function () { window.elementorFrontend.hooks.addAction('frontend/element_ready/' + name + '.default', function ($el) { init($el[0]); }); };
		if (window.elementorFrontend && window.elementorFrontend.hooks) { hook(); } else { window.addEventListener('elementor/frontend/init', hook); }
	}

	function setup(el) {
		var c = JSON.parse(el.getAttribute('data-tf-gallery') || '{}'), per = c.per || 0, shown = per;
		var items = Array.prototype.slice.call(el.querySelectorAll('.tf-gal-item')), filter = '*';
		var moreWrap = el.querySelector('.tf-gal-more-wrap'), more = el.querySelector('.tf-gal-more');
		function apply() {
			var match = items.filter(function (it) { return filter === '*' || (' ' + it.getAttribute('data-cats') + ' ').indexOf(' ' + filter + ' ') > -1; });
			items.forEach(function (it) { it.hidden = true; });
			match.forEach(function (it, i) { it.hidden = per > 0 && i >= shown; });
			if (moreWrap) { moreWrap.hidden = !(per > 0 && match.length > shown); }
		}
		el.querySelectorAll('.tf-gal-filter').forEach(function (b) {
			b.addEventListener('click', function () {
				filter = b.getAttribute('data-filter');
				el.querySelectorAll('.tf-gal-filter').forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
				shown = per;
				apply();
			});
		});
		if (more) {
			more.addEventListener('click', function () {
				var before = items.filter(function (it) { return !it.hidden; }).length;
				shown += per;
				apply();
				// Move focus to the first new item so keyboard users continue where the new content starts.
				var first = items.filter(function (it) { return !it.hidden; })[before];
				var link = first && first.querySelector('a');
				if (link) { link.focus(); }
			});
		}
		apply();
	}
	function init(root) {
		(root || document).querySelectorAll('[data-tf-gallery]:not([data-tf-ready])').forEach(function (el) { el.setAttribute('data-tf-ready', '1'); setup(el); });
	}
	BOOT('tf-filter-gallery', init);
	BOOT('tf-post-gallery', init);
})();

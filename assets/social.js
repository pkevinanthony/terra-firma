/* Terra Firma – Social Feeds: load more, carousel and lightbox. Videos load only when opened. */
(function () {
	'use strict';

	function esc(s) {
		return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}
	function safe(u) {
		return /^https?:\/\//i.test(u || '') ? u : '';
	}
	var names = { instagram: 'Instagram', facebook: 'Facebook', youtube: 'YouTube', tiktok: 'TikTok', x: 'X', vimeo: 'Vimeo', threads: 'Threads', pinterest: 'Pinterest', google: 'Google', woo: '', web: '' };

	function setup(feed) {
		if (feed.__tf) { return; }
		feed.__tf = 1;
		var data = [];
		try { data = JSON.parse((feed.querySelector('.tf-feed-data') || {}).textContent || '[]'); } catch (e) {}
		var items = feed.querySelector('.tf-feed-items');
		var per = parseInt(feed.getAttribute('data-count'), 10) || 12;

		var more = feed.querySelector('.tf-feed-more');
		if (more) {
			more.addEventListener('click', function () {
				var hid = feed.querySelectorAll('.tf-feed-item[hidden]');
				for (var i = 0; i < hid.length && i < per; i++) { hid[i].hidden = false; }
				if (hid.length <= per) { more.parentNode.removeChild(more); }
			});
		}

		if (feed.classList.contains('tf-feed--carousel') && items) {
			var step = function (d) {
				var it = items.querySelector('.tf-feed-item');
				var w = it ? it.getBoundingClientRect().width + parseFloat(getComputedStyle(items).columnGap || 0) : items.clientWidth;
				var end = items.scrollLeft + items.clientWidth >= items.scrollWidth - 4;
				if (d > 0 && end) { items.scrollLeft = 0; } else { items.scrollLeft += d * w; }
			};
			var p = feed.querySelector('.tf-feed-prev'), n = feed.querySelector('.tf-feed-next');
			if (p) { p.addEventListener('click', function () { step(-1); }); }
			if (n) { n.addEventListener('click', function () { step(1); }); }
			var secs = parseInt(feed.getAttribute('data-autoplay'), 10);
			if (secs && !matchMedia('(prefers-reduced-motion: reduce)').matches) {
				var paused = false;
				feed.addEventListener('mouseenter', function () { paused = true; });
				feed.addEventListener('mouseleave', function () { paused = false; });
				feed.addEventListener('focusin', function () { paused = true; });
				var timer = setInterval(function () {
					// The feed editor replaces its preview often: stop timers for feeds no longer on the page.
					if (!document.documentElement.contains(feed)) { clearInterval(timer); return; }
					if (!paused && !document.hidden) { step(1); }
				}, secs * 1000);
			}
		}

		if (feed.getAttribute('data-lightbox') && data.length) {
			feed.addEventListener('click', function (e) {
				var a = e.target.closest('[data-i]');
				if (!a || !feed.contains(a) || e.metaKey || e.ctrlKey || e.shiftKey) { return; }
				e.preventDefault();
				open(data, parseInt(a.getAttribute('data-i'), 10) || 0, a, feed.getAttribute('data-shop') || 'Shop');
			});
		}
	}

	var lb = null, back = null;
	function open(data, i, from, shopText) {
		close();
		var st = shopText;
		back = from;
		lb = document.createElement('div');
		lb.className = 'tf-lb';
		lb.setAttribute('role', 'dialog');
		lb.setAttribute('aria-modal', 'true');
		lb._shop = st;
		document.body.appendChild(lb);
		document.documentElement.style.overflow = 'hidden';
		show(data, i);
		lb.addEventListener('click', function (e) { if (e.target === lb) { close(); } });
		document.addEventListener('keydown', keys);
		lb._data = data;
	}
	function show(data, i) {
		i = (i + data.length) % data.length;
		lb._i = i;
		var p = data[i], m = '';
		if (p.embed) {
			var tall = p.n === 'tiktok' || p.t === 'short';
			m = '<iframe' + (tall ? ' class="tf-lb-tall"' : '') + ' src="' + esc(safe(p.embed)) + '" allow="autoplay; encrypted-media; picture-in-picture" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen title="' + esc(p.title || 'Video') + '"></iframe>';
		} else if (p.video && safe(p.video)) {
			m = '<video src="' + esc(p.video) + '" poster="' + esc(safe(p.img)) + '" controls autoplay playsinline></video>';
		} else if (p.img) {
			m = '<img src="' + esc(safe(p.img)) + '" alt="">';
		}
		var stars = '';
		if (p.rating) { stars = '<div class="tf-lb-meta" aria-label="' + p.rating + '/5">' + '★★★★★'.slice(0, p.rating) + '☆☆☆☆☆'.slice(0, 5 - p.rating) + '</div>'; }
		var site = names[p.n] ? 'View on ' + names[p.n] : 'Open';
		lb.innerHTML = '<div class="tf-lb-box">' + (m ? '<div class="tf-lb-media">' + m + '</div>' : '') +
			'<div class="tf-lb-side">' + (p.title ? '<h3>' + esc(p.title) + '</h3>' : '') + stars +
			'<p>' + esc(p.text) + '</p><div class="tf-lb-meta">' + (safe(p.face) ? '<img src="' + esc(p.face) + '" alt="" referrerpolicy="no-referrer" style="width:24px;height:24px;border-radius:50%;vertical-align:middle;margin-right:6px">' : '') + esc(p.author) + (p.author && p.date ? ' · ' : '') + esc(p.date) + '</div>' +
			'<div class="tf-lb-links">' + (safe(p.shop) ? '<a href="' + esc(p.shop) + '">' + esc(lb._shop) + '</a>' : '') +
			(safe(p.link) ? '<a class="alt" href="' + esc(p.link) + '" target="_blank" rel="noopener">' + esc(site) + '</a>' : '') + '</div></div></div>' +
			'<button type="button" class="tf-lb-x" aria-label="Close">×</button>' +
			(data.length > 1 ? '<button type="button" class="tf-lb-p" aria-label="Previous">‹</button><button type="button" class="tf-lb-n" aria-label="Next">›</button>' : '');
		lb.querySelector('.tf-lb-x').onclick = close;
		var pv = lb.querySelector('.tf-lb-p'), nx = lb.querySelector('.tf-lb-n');
		if (pv) { pv.onclick = function () { show(data, lb._i - 1); }; }
		if (nx) { nx.onclick = function () { show(data, lb._i + 1); }; }
		lb.querySelector('.tf-lb-x').focus();
	}
	function keys(e) {
		if (!lb) { return; }
		if (e.key === 'Escape') { close(); }
		else if (e.key === 'ArrowLeft') { show(lb._data, lb._i - 1); }
		else if (e.key === 'ArrowRight') { show(lb._data, lb._i + 1); }
	}
	function close() {
		if (!lb) { return; }
		lb.parentNode.removeChild(lb);
		lb = null;
		document.documentElement.style.overflow = '';
		document.removeEventListener('keydown', keys);
		if (back && back.focus) { back.focus({ preventScroll: true }); }
	}

	function all() {
		var f = document.querySelectorAll('.tf-feed');
		for (var i = 0; i < f.length; i++) { setup(f[i]); }
	}
	window.tfSocialInit = all;
	if (document.readyState !== 'loading') { all(); } else { document.addEventListener('DOMContentLoaded', all); }
	// Block editor previews and the feed editor add feeds later.
	if (window.MutationObserver) {
		var queued = false;
		new MutationObserver(function () {
			if (queued) { return; }
			queued = true;
			requestAnimationFrame(function () { queued = false; all(); });
		}).observe(document.documentElement, { childList: true, subtree: true });
	}
})();

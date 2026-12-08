/* Terra Firma lightbox: images, videos and inline content in one accessible <dialog>, grouped for prev/next. */
(function () {
	var dlg, stage, cap, count, prev, next, items = [], at = 0, opener = null;
	function svg(d) { return '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="' + d + '"/></svg>'; }
	function build() {
		if (dlg) { return; }
		var t = window.tfLightboxText || { close: 'Close', prev: 'Previous', next: 'Next', label: 'Media viewer' };
		dlg = document.createElement('dialog');
		dlg.className = 'tf-lb';
		dlg.setAttribute('aria-label', t.label);
		dlg.innerHTML = '<div class="tf-lb-count" aria-live="polite"></div><div class="tf-lb-stage"></div><button type="button" class="tf-lb-close" aria-label="' + t.close + '">' + svg('M19 6.4 17.6 5 12 10.6 6.4 5 5 6.4 10.6 12 5 17.6 6.4 19 12 13.4 17.6 19 19 17.6 13.4 12z') + '</button><button type="button" class="tf-lb-prev" aria-label="' + t.prev + '">' + svg('M15.4 7.4 14 6l-6 6 6 6 1.4-1.4L10.8 12z') + '</button><button type="button" class="tf-lb-next" aria-label="' + t.next + '">' + svg('M8.6 16.6 10 18l6-6-6-6-1.4 1.4 4.6 4.6z') + '</button>';
		document.body.appendChild(dlg);
		stage = dlg.querySelector('.tf-lb-stage'); count = dlg.querySelector('.tf-lb-count');
		prev = dlg.querySelector('.tf-lb-prev'); next = dlg.querySelector('.tf-lb-next');
		dlg.querySelector('.tf-lb-close').addEventListener('click', close);
		prev.addEventListener('click', function () { show(at - 1); });
		next.addEventListener('click', function () { show(at + 1); });
		dlg.addEventListener('click', function (e) { if (e.target === dlg) { close(); } });
		dlg.addEventListener('close', function () { stage.innerHTML = ''; document.documentElement.classList.remove('tf-lb-lock'); if (opener) { opener.focus(); } });
		dlg.addEventListener('keydown', function (e) {
			if (e.key === 'ArrowRight' && items.length > 1) { show(at + 1); }
			if (e.key === 'ArrowLeft' && items.length > 1) { show(at - 1); }
		});
		var x0 = null;
		dlg.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; }, { passive: true });
		dlg.addEventListener('touchend', function (e) { if (x0 === null) { return; } var dx = e.changedTouches[0].clientX - x0; x0 = null; if (Math.abs(dx) > 50 && items.length > 1) { show(at + (dx < 0 ? 1 : -1)); } });
	}
	function embed(url) {
		var m = url.match(/(?:youtube\.com\/(?:watch\?v=|embed\/|shorts\/)|youtu\.be\/)([\w-]{11})/);
		if (m) { return 'https://www.youtube-nocookie.com/embed/' + m[1] + '?autoplay=1&rel=0&playsinline=1'; }
		m = url.match(/vimeo\.com\/(?:video\/)?(\d+)/);
		if (m) { return 'https://player.vimeo.com/video/' + m[1] + '?autoplay=1&dnt=1'; }
		return '';
	}
	function show(i) {
		at = (i + items.length) % items.length;
		var it = items[at], type = it.getAttribute('data-tf-lb'), href = it.getAttribute('href') || it.getAttribute('data-src') || '', capText = it.getAttribute('data-tf-lb-caption') || '', html = '';
		stage.innerHTML = '';
		if (type === 'inline') {
			var src = document.getElementById(it.getAttribute('data-tf-lb-inline') || '');
			var box = document.createElement('div');
			box.className = 'tf-lb-inline';
			if (src) { box.innerHTML = src.tagName === 'TEMPLATE' ? src.innerHTML : src.innerHTML; }
			stage.appendChild(box);
		} else if (type === 'video') {
			var e = embed(href);
			if (e) { html = '<iframe src="' + e + '" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen title="' + (capText || 'Video').replace(/"/g, '&quot;') + '"></iframe>'; }
			else { html = '<video src="' + href.replace(/"/g, '&quot;') + '" controls autoplay playsinline></video>'; }
			stage.innerHTML = html;
		} else {
			var img = document.createElement('img');
			img.src = href;
			var inner = it.querySelector('img');
			img.alt = (inner && inner.alt) || capText || '';
			stage.appendChild(img);
		}
		if (capText) { cap = document.createElement('div'); cap.className = 'tf-lb-cap'; cap.textContent = capText; stage.appendChild(cap); }
		count.textContent = items.length > 1 ? (at + 1) + ' / ' + items.length : '';
		prev.hidden = next.hidden = items.length < 2;
	}
	function open(el) {
		build();
		var g = el.getAttribute('data-tf-lb-group');
		items = g ? Array.prototype.slice.call(document.querySelectorAll('[data-tf-lb][data-tf-lb-group="' + g.replace(/"/g, '') + '"]')).filter(function (n) { return n.offsetParent !== null || n === el; }) : [el];
		opener = el;
		document.documentElement.classList.add('tf-lb-lock');
		if (!dlg.open) { dlg.showModal(); }
		show(Math.max(0, items.indexOf(el)));
	}
	function close() { if (dlg && dlg.open) { dlg.close(); } }
	document.addEventListener('click', function (e) {
		var el = e.target.closest && e.target.closest('[data-tf-lb]');
		if (!el || e.ctrlKey || e.metaKey || e.shiftKey) { return; }
		if (window.elementorFrontend && window.elementorFrontend.isEditMode && window.elementorFrontend.isEditMode() && !el.hasAttribute('data-tf-lb-editor')) { e.preventDefault(); return; }
		e.preventDefault();
		open(el);
	});
	window.tfLightbox = { open: open, close: close };
})();

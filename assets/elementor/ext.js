/* Terra Firma Elementor extensions: entrance and scroll motion, tilt, parallax, particles, tooltips, container sliders and cursors. */
(function () {
	var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches, fine = window.matchMedia('(pointer: fine)').matches;
	var scrollers = [], ticking = false;
	function onScroll() { if (!ticking) { ticking = true; requestAnimationFrame(function () { ticking = false; scrollers.forEach(function (f) { f(); }); }); } }
	window.addEventListener('scroll', onScroll, { passive: true }); window.addEventListener('resize', onScroll);
	function progress(el) { var r = el.getBoundingClientRect(), h = window.innerHeight; return Math.max(-1, Math.min(1, ((r.top + r.height / 2) - h / 2) / (h / 2 + r.height / 2))); }

	function enter(el) {
		if (reduce) { return; }
		var r = el.getBoundingClientRect();
		if (r.top < window.innerHeight * 0.92 && r.bottom > 0) { return; } // Already in view: never hide it.
		el.classList.add('tf-x-pre');
		var io = new IntersectionObserver(function (es) { es.forEach(function (e) { if (e.isIntersecting) { el.classList.add('tf-x-in'); io.disconnect(); } }); }, { rootMargin: '0px 0px -8% 0px' });
		io.observe(el);
	}
	function scrollMotion(el) {
		if (reduce) { return; }
		var v = el.getAttribute('data-tf-x-scroll').split(':'), kind = v[0], amt = parseFloat(v[1]) || 4;
		scrollers.push(function () {
			var p = progress(el);
			if (kind === 'up') { el.style.translate = '0 ' + (p * amt * 12) + 'px'; }
			else if (kind === 'down') { el.style.translate = '0 ' + (-p * amt * 12) + 'px'; }
			else if (kind === 'rotate') { el.style.rotate = (-p * amt * 4) + 'deg'; }
			else if (kind === 'scale') { el.style.scale = String(1 + (1 - Math.abs(p)) * amt * 0.02); }
			else if (kind === 'fade') { el.style.opacity = String(Math.max(0, 1 - Math.max(0, -p) * amt * 0.2)); }
		});
		onScroll();
	}
	function tilt(el) {
		if (reduce || !fine) { return; }
		el.addEventListener('pointermove', function (e) { var r = el.getBoundingClientRect(), x = (e.clientX - r.left) / r.width - 0.5, y = (e.clientY - r.top) / r.height - 0.5; el.style.setProperty('--tf-ry', (x * 10).toFixed(2) + 'deg'); el.style.setProperty('--tf-rx', (-y * 10).toFixed(2) + 'deg'); });
		el.addEventListener('pointerleave', function () { el.style.setProperty('--tf-ry', '0deg'); el.style.setProperty('--tf-rx', '0deg'); });
	}
	function parallax(el) {
		var bg = getComputedStyle(el).backgroundImage;
		if (!bg || bg === 'none' || reduce) { return; }
		var depth = parseFloat(el.getAttribute('data-tf-x-parallax')) || 4, range = depth * 18;
		var layer = document.createElement('div'); layer.className = 'tf-x-plx'; layer.setAttribute('aria-hidden', 'true');
		layer.style.backgroundImage = bg; layer.style.top = -range + 'px'; layer.style.bottom = -range + 'px';
		el.classList.add('tf-x-layered'); if (getComputedStyle(el).overflow === 'visible') { el.style.overflow = 'hidden'; }
		el.style.backgroundImage = 'none'; el.insertBefore(layer, el.firstChild);
		scrollers.push(function () { layer.style.transform = 'translate3d(0,' + (progress(el) * range).toFixed(1) + 'px,0)'; });
		onScroll();
	}
	function particles(el) {
		var c = JSON.parse(el.getAttribute('data-tf-x-particles') || '{}'), cv = document.createElement('canvas'), ctx = cv.getContext('2d');
		if (!ctx) { return; }
		cv.className = 'tf-x-ptc'; cv.setAttribute('aria-hidden', 'true');
		el.classList.add('tf-x-layered'); el.insertBefore(cv, el.firstChild);
		var dpr = Math.min(2, window.devicePixelRatio || 1), W = 0, H = 0, ps = [], run = false, raf = 0;
		function size() { W = el.clientWidth; H = el.clientHeight; cv.width = W * dpr; cv.height = H * dpr; ctx.setTransform(dpr, 0, 0, dpr, 0, 0); }
		size();
		for (var i = 0; i < c.n; i++) { ps.push({ x: Math.random() * W, y: Math.random() * H, vx: (Math.random() - 0.5) * 0.5, vy: c.t === 'snow' ? 0.4 + Math.random() * 0.8 : c.t === 'bubbles' ? -(0.3 + Math.random() * 0.7) : (Math.random() - 0.5) * 0.5, r: c.t === 'bubbles' ? 3 + Math.random() * 9 : 1 + Math.random() * 2.2 }); }
		function draw() {
			ctx.clearRect(0, 0, W, H); ctx.fillStyle = c.c; ctx.strokeStyle = c.c;
			ps.forEach(function (p) {
				if (!reduce) { p.x += p.vx; p.y += p.vy; if (p.x < -10) { p.x = W + 10; } if (p.x > W + 10) { p.x = -10; } if (p.y < -10) { p.y = H + 10; } if (p.y > H + 10) { p.y = -10; } }
				ctx.globalAlpha = c.t === 'bubbles' ? 0.35 : 0.8; ctx.beginPath(); ctx.arc(p.x, p.y, p.r, 0, Math.PI * 2);
				if (c.t === 'bubbles') { ctx.lineWidth = 1.2; ctx.stroke(); } else { ctx.fill(); }
			});
			if (c.t === 'network') {
				ctx.lineWidth = 0.8;
				for (var a = 0; a < ps.length; a++) { for (var b = a + 1; b < ps.length; b++) { var dx = ps[a].x - ps[b].x, dy = ps[a].y - ps[b].y, d = dx * dx + dy * dy; if (d < 14400) { ctx.globalAlpha = 0.5 * (1 - d / 14400); ctx.beginPath(); ctx.moveTo(ps[a].x, ps[a].y); ctx.lineTo(ps[b].x, ps[b].y); ctx.stroke(); } } }
			}
			if (run) { raf = requestAnimationFrame(draw); }
		}
		draw();
		if (reduce) { return; }
		new IntersectionObserver(function (es) { var v = es[0].isIntersecting; if (v && !run) { run = true; draw(); } else if (!v) { run = false; cancelAnimationFrame(raf); } }).observe(el);
		window.addEventListener('resize', size);
	}
	var tipN = 0;
	function tooltip(el) {
		var text = el.getAttribute('data-tf-x-tip'), pos = el.getAttribute('data-tf-x-tip-pos') || 'top', box = null, id = 'tf-x-tip-' + (++tipN);
		var target = el.querySelector('a,button,input,select,textarea,[tabindex]') || el;
		target.setAttribute('aria-describedby', ((target.getAttribute('aria-describedby') || '') + ' ' + id).trim());
		var sr = document.createElement('span'); sr.id = id; sr.className = 'screen-reader-text'; sr.hidden = true; sr.textContent = text; el.appendChild(sr);
		function show() {
			if (!box) { box = document.createElement('div'); box.className = 'tf-x-tipbox'; box.setAttribute('aria-hidden', 'true'); box.textContent = text; document.body.appendChild(box); }
			var r = el.getBoundingClientRect(), b = box.getBoundingClientRect(), x, y, g = 10;
			if (pos === 'bottom') { x = r.left + r.width / 2 - b.width / 2; y = r.bottom + g; } else if (pos === 'left') { x = r.left - b.width - g; y = r.top + r.height / 2 - b.height / 2; } else if (pos === 'right') { x = r.right + g; y = r.top + r.height / 2 - b.height / 2; } else { x = r.left + r.width / 2 - b.width / 2; y = r.top - b.height - g; }
			box.style.left = Math.max(6, Math.min(x, window.innerWidth - b.width - 6)) + 'px'; box.style.top = Math.max(6, y) + 'px'; box.classList.add('is-on');
		}
		function hide() { if (box) { box.classList.remove('is-on'); } }
		el.addEventListener('mouseenter', show); el.addEventListener('mouseleave', hide); el.addEventListener('focusin', show); el.addEventListener('focusout', hide);
		document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { hide(); } });
		window.addEventListener('scroll', function () { if (box && box.classList.contains('is-on')) { show(); } }, { passive: true });
	}
	function slider(el) {
		var c = JSON.parse(el.getAttribute('data-tf-x-slider') || '{}'), tx = c.txt || {};
		var track = el.querySelector(':scope > .e-con-inner') || el.querySelector(':scope > .elementor-container') || el;
		var slides = Array.prototype.filter.call(track.children, function (n) { return n.classList.contains('elementor-element'); });
		if (slides.length < 2) { return; }
		el.classList.add('tf-x-slider'); track.classList.add('tf-xs-track'); track.setAttribute('tabindex', '0'); track.setAttribute('role', 'region'); track.setAttribute('aria-roledescription', 'carousel');
		slides.forEach(function (s, i) { s.setAttribute('role', 'group'); s.setAttribute('aria-roledescription', 'slide'); s.setAttribute('aria-label', (i + 1) + ' / ' + slides.length); });
		if (track === el) { var wrap0 = document.createElement('div'); wrap0.className = 'tf-xs-host'; el.parentNode.insertBefore(wrap0, el); wrap0.appendChild(el); }
		var host = track === el ? el.parentNode : el, prev, next, dots = [], timer = 0, paused = false;
		function step() { return slides[1].offsetLeft - slides[0].offsetLeft; }
		function index() { return Math.round(track.scrollLeft / Math.max(1, step())); }
		function pages() { var pv = Math.max(1, Math.round(track.clientWidth / Math.max(1, step()))); return Math.max(1, slides.length - pv + 1); }
		function go(i) { var n = pages(); i = (i + n) % n; track.scrollTo({ left: i * step(), behavior: reduce ? 'auto' : 'smooth' }); }
		function sync() { var i = index(), n = pages(); if (prev && !c.auto) { prev.disabled = i <= 0; next.disabled = i >= n - 1; } dots.forEach(function (d, k) { d.hidden = k >= n; if (k === i) { d.setAttribute('aria-current', 'true'); } else { d.removeAttribute('aria-current'); } }); slides.forEach(function (s, k) { var vis = k >= i && k < i + (slides.length - n + 1); s.toggleAttribute('inert', !vis); }); }
		var svg = function (d) { return '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="' + d + '"/></svg>'; };
		if (c.arrows) {
			prev = document.createElement('button'); prev.type = 'button'; prev.className = 'tf-xs-btn tf-xs-prev'; prev.setAttribute('aria-label', tx.prev); prev.innerHTML = svg('M15.4 7.4 14 6l-6 6 6 6 1.4-1.4L10.8 12z');
			next = document.createElement('button'); next.type = 'button'; next.className = 'tf-xs-btn tf-xs-next'; next.setAttribute('aria-label', tx.next); next.innerHTML = svg('M8.6 16.6 10 18l6-6-6-6-1.4 1.4 4.6 4.6z');
			prev.addEventListener('click', function () { go(index() - 1); }); next.addEventListener('click', function () { go(index() + 1); });
			host.appendChild(prev); host.appendChild(next);
		}
		if (c.dots) {
			var wrap = document.createElement('div'); wrap.className = 'tf-xs-dots';
			slides.forEach(function (s, k) { var d = document.createElement('button'); d.type = 'button'; d.setAttribute('aria-label', (tx.go || '%d').replace('%d', k + 1)); d.addEventListener('click', function () { go(k); }); wrap.appendChild(d); dots.push(d); });
			el.insertAdjacentElement('afterend', wrap);
		}
		track.addEventListener('scroll', function () { clearTimeout(track._t); track._t = setTimeout(sync, 80); }, { passive: true });
		window.addEventListener('resize', sync); window.addEventListener('load', sync);
		if ('ResizeObserver' in window) { new ResizeObserver(function () { sync(); }).observe(track); }
		if (c.auto > 0 && !reduce) {
			var pb = document.createElement('button'); pb.type = 'button'; pb.className = 'tf-xs-pause'; pb.setAttribute('aria-label', tx.pause); pb.innerHTML = '<svg class="i-pause" viewBox="0 0 24 24" aria-hidden="true"><path d="M7 5h4v14H7zm6 0h4v14h-4z"/></svg><svg class="i-play" viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg>';
			pb.addEventListener('click', function () { paused = !paused; pb.classList.toggle('is-paused', paused); pb.setAttribute('aria-label', paused ? tx.play : tx.pause); });
			host.appendChild(pb);
			var hold = false; el.addEventListener('mouseenter', function () { hold = true; }); el.addEventListener('mouseleave', function () { hold = false; }); el.addEventListener('focusin', function () { hold = true; }); el.addEventListener('focusout', function () { hold = false; });
			timer = setInterval(function () { if (!paused && !hold && !document.hidden) { go(index() + 1); } }, c.auto * 1000);
		}
		sync();
	}
	var curEls = null;
	function cursor(el) {
		var c = JSON.parse(el.getAttribute('data-tf-x-cursor') || '{}');
		if (!fine) { return; }
		if (c.t === 'image') { if (/^https?:\/\//.test(c.u || '')) { el.style.cursor = 'url("' + c.u.replace(/"/g, '') + '") 16 16, auto'; } return; }
		if (!curEls) { curEls = { dot: document.createElement('div'), ring: document.createElement('div') }; curEls.dot.className = 'tf-x-cur-dot'; curEls.ring.className = 'tf-x-cur-ring'; [curEls.dot, curEls.ring].forEach(function (d) { d.setAttribute('aria-hidden', 'true'); document.body.appendChild(d); }); }
		var dot = curEls.dot, ring = curEls.ring, rx = 0, ry = 0, mx = 0, my = 0, on = false;
		el.style.cursor = 'none'; el.querySelectorAll('a,button').forEach(function (a) { a.style.cursor = 'none'; });
		function loop() { rx += (mx - rx) * (reduce ? 1 : 0.2); ry += (my - ry) * (reduce ? 1 : 0.2); ring.style.transform = 'translate(' + rx + 'px,' + ry + 'px)'; if (on) { requestAnimationFrame(loop); } }
		el.addEventListener('pointermove', function (e) {
			if (e.pointerType !== 'mouse') { return; }
			mx = e.clientX; my = e.clientY; dot.style.transform = 'translate(' + mx + 'px,' + my + 'px)';
			ring.classList.toggle('tf-x-cur-blend', c.t === 'blend'); dot.style.display = c.t === 'blend' ? 'none' : '';
			dot.style.background = c.c; ring.style.borderColor = c.c; ring.classList.toggle('is-link', !!e.target.closest('a,button'));
			if (!on) { on = true; rx = mx; ry = my; dot.classList.add('tf-x-cur-on'); ring.classList.add('tf-x-cur-on'); loop(); }
		});
		el.addEventListener('pointerleave', function () { on = false; dot.classList.remove('tf-x-cur-on'); ring.classList.remove('tf-x-cur-on'); });
	}
	var map = [['[data-tf-x-enter]', enter], ['[data-tf-x-scroll]', scrollMotion], ['.tf-x-hover-tilt', tilt], ['[data-tf-x-parallax]', parallax], ['[data-tf-x-particles]', particles], ['[data-tf-x-tip]', tooltip], ['[data-tf-x-slider]', slider], ['[data-tf-x-cursor]', cursor]];
	/* In the editor, containers and widgets are drawn by Elementor's own script, so the settings are read from its model. */
	function fromModel(el) {
		var cid = el.getAttribute && el.getAttribute('data-model-cid'), fe = window.elementorFrontend, m = cid && fe && fe.config && fe.config.elements && fe.config.elements.data[cid];
		var s = m && m.attributes ? m.attributes : null;
		if (!s) { return; }
		['tf-x-hover-lift', 'tf-x-hover-grow', 'tf-x-hover-shrink', 'tf-x-hover-tilt', 'tf-x-hover-glow', 'tf-x-hover-shine', 'tf-x-loop-float', 'tf-x-loop-pulse', 'tf-x-loop-sway', 'tf-x-loop-spin'].forEach(function (c) { el.classList.remove(c); });
		if (s.tf_x_hover) { el.classList.add('tf-x-hover-' + s.tf_x_hover); }
		if (s.tf_x_loop) { el.classList.add('tf-x-loop-' + s.tf_x_loop); }
		if (s.tf_x_tip) { el.setAttribute('data-tf-x-tip', String(s.tf_x_tip).replace(/<[^>]*>/g, '')); el.setAttribute('data-tf-x-tip-pos', s.tf_x_tip_pos || 'top'); }
		var old = el.querySelector(':scope > .tf-x-ptc');
		if (old) { old.remove(); delete el.dataset.tfxparticles; }
		if (s.tf_x_particles) { el.setAttribute('data-tf-x-particles', JSON.stringify({ t: s.tf_x_particles, c: s.tf_x_particles_color || '#ffffff', n: Math.max(5, Math.min(200, parseInt(s.tf_x_particles_n, 10) || 60)) })); } else { el.removeAttribute('data-tf-x-particles'); }
	}
	var editing = function () { return !!(window.elementorFrontend && window.elementorFrontend.isEditMode && window.elementorFrontend.isEditMode()); };
	function init(root) {
		root = root || document;
		if (editing()) {
			if (root.matches && root.matches('[data-model-cid]')) { fromModel(root); }
			root.querySelectorAll('[data-model-cid]').forEach(fromModel);
			map = map.filter(function (m) { return ['enter', 'scrollMotion', 'parallax', 'slider', 'cursor'].indexOf(m[1].name) < 0; });
		}
		map.forEach(function (m) {
			var list = Array.prototype.slice.call(root.querySelectorAll(m[0]));
			if (root.matches && root.matches(m[0])) { list.unshift(root); }
			list.forEach(function (el) { var k = 'tfx' + m[1].name; if (el.dataset[k]) { return; } el.dataset[k] = '1'; try { m[1](el); } catch (e) { if (window.console) { console.warn('Terra Firma:', e); } } });
		});
	}
	if (document.readyState !== 'loading') { init(document); } else { document.addEventListener('DOMContentLoaded', function () { init(document); }); }
	var hook = function () { window.elementorFrontend.hooks.addAction('frontend/element_ready/global', function ($el) { init($el[0]); }); };
	if (window.elementorFrontend && window.elementorFrontend.hooks) { hook(); } else { window.addEventListener('elementor/frontend/init', hook); }
})();

/* Terra Firma carousel: native scroll-snap, arrows, dots, autoplay with pause, coverflow. */
(function () {
	function BOOT(name, init) {
		var ready = function () { init(document); };
		if (document.readyState !== 'loading') { ready(); } else { document.addEventListener('DOMContentLoaded', ready); }
		var hook = function () { window.elementorFrontend.hooks.addAction('frontend/element_ready/' + name + '.default', function ($el) { init($el[0]); }); };
		if (window.elementorFrontend && window.elementorFrontend.hooks) { hook(); } else { window.addEventListener('elementor/frontend/init', hook); }
	}

	var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	function setup(el) {
		var c = JSON.parse(el.getAttribute('data-tf-carousel') || '{}');
		var track = el.querySelector(':scope > .tf-car-track'), slides = Array.prototype.slice.call(track.children);
		var prev = el.querySelector(':scope > .tf-car-prev'), next = el.querySelector(':scope > .tf-car-next');
		var dots = el.querySelector(':scope > .tf-car-dots'), pause = el.querySelector(':scope > .tf-car-pause');
		var cover = c.effect === 'coverflow', timer = 0, paused = false, hold = false;
		if (!slides.length) { return; }
		function step() { return slides.length > 1 ? slides[1].offsetLeft - slides[0].offsetLeft : track.clientWidth; }
		function perView() { return cover ? 1 : Math.max(1, Math.round(track.clientWidth / step())); }
		function stops() { return cover ? slides.length : Math.max(1, slides.length - perView() + 1); }
		function index() { return Math.round(track.scrollLeft / step()); }
		function go(i, smooth) {
			var n = stops();
			if (i >= n) { i = c.loop ? 0 : n - 1; }
			if (i < 0) { i = c.loop ? n - 1 : 0; }
			track.scrollTo({ left: i * step(), behavior: smooth === false || reduce ? 'auto' : 'smooth' });
		}
		function draw() {
			var i = index(), n = stops();
			if (prev) { prev.disabled = !c.loop && i <= 0; }
			if (next) { next.disabled = !c.loop && i >= n - 1; }
			if (dots) {
				if (dots.children.length !== n) {
					dots.innerHTML = '';
					for (var k = 0; k < n; k++) {
						var b = document.createElement('button');
						b.type = 'button';
						b.setAttribute('aria-label', String(k + 1));
						(function (k) { b.addEventListener('click', function () { stop(); go(k); }); })(k);
						dots.appendChild(b);
					}
					dots.hidden = n < 2;
				}
				Array.prototype.forEach.call(dots.children, function (b, k) { b.setAttribute('aria-current', k === i ? 'true' : 'false'); });
			}
			// Slides out of view are hidden from keyboard and screen readers.
			var pv = perView();
			slides.forEach(function (s, k) {
				var vis = cover ? k === i : k >= i && k < i + pv;
				s.classList.toggle('is-current', vis);
				// Coverflow side slides stay clickable (a click brings them to the middle); others leave the tab order.
				if (vis || cover) { s.removeAttribute('inert'); } else { s.setAttribute('inert', ''); }
			});
			if (cover) { flow(); }
		}
		function flow() {
			var mid = track.scrollLeft + track.clientWidth / 2;
			slides.forEach(function (s) {
				var d = (s.offsetLeft + s.offsetWidth / 2 - mid) / s.offsetWidth;
				var a = Math.max(-1.6, Math.min(1.6, d));
				s.style.transform = 'translateX(' + (-a * 18) + '%) rotateY(' + (-a * 38) + 'deg) scale(' + (1 - Math.min(1, Math.abs(a)) * 0.18) + ')';
				s.style.zIndex = String(100 - Math.round(Math.abs(d) * 10));
				s.style.opacity = String(Math.max(0.35, 1 - Math.abs(a) * 0.35));
			});
		}
		var raf = 0;
		track.addEventListener('scroll', function () { if (!raf) { raf = requestAnimationFrame(function () { raf = 0; draw(); }); } }, { passive: true });
		window.addEventListener('resize', draw);
		if (prev) { prev.addEventListener('click', function () { stop(); go(index() - 1); }); }
		if (next) { next.addEventListener('click', function () { stop(); go(index() + 1); }); }
		track.addEventListener('keydown', function (e) {
			if (e.target !== track) { return; }
			if (e.key === 'ArrowRight') { e.preventDefault(); stop(); go(index() + 1); }
			if (e.key === 'ArrowLeft') { e.preventDefault(); stop(); go(index() - 1); }
		});
		if (cover) {
			slides.forEach(function (s, k) { s.addEventListener('click', function (e) { if (k !== index()) { e.preventDefault(); stop(); go(k); } }, true); });
		}
		// Autoplay: never with reduced motion; pauses on hover and focus; a press of pause, an arrow or a dot stops it.
		function tick() { if (!paused && !hold) { go(index() + 1); } }
		function stop() { if (timer) { clearInterval(timer); timer = 0; paused = true; el.classList.add('is-paused'); if (pause) { pause.setAttribute('aria-label', pause.getAttribute('data-play')); } } }
		function start() { if (!c.autoplay || reduce) { return; } paused = false; el.classList.remove('is-paused'); if (pause) { pause.setAttribute('aria-label', pause.getAttribute('data-pause')); } clearInterval(timer); timer = setInterval(tick, c.autoplay); }
		if (pause) {
			if (!c.autoplay || reduce) { pause.hidden = true; }
			pause.addEventListener('click', function () { if (timer) { stop(); } else { start(); } });
		}
		el.addEventListener('mouseenter', function () { hold = true; });
		el.addEventListener('mouseleave', function () { hold = false; });
		el.addEventListener('focusin', function () { hold = true; });
		el.addEventListener('focusout', function () { hold = false; });
		if (cover && c.start === 'mid' && slides.length > 2) { go(Math.floor(slides.length / 2), false); }
		draw();
		start();
	}
	function init(root) {
		(root || document).querySelectorAll('[data-tf-carousel]:not([data-tf-ready])').forEach(function (el) { el.setAttribute('data-tf-ready', '1'); setup(el); });
	}
	BOOT('tf-testimonial-slider', init);
	BOOT('tf-team-carousel', init);
	BOOT('tf-logo-carousel', init);
	BOOT('tf-flip-carousel', init);
	BOOT('tf-post-carousel', init);
})();

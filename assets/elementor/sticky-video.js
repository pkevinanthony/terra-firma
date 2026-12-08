/* Terra Firma sticky video: loads the player only on play; floats in a corner while playing out of view. */
(function () {
	function BOOT(name, init) {
		var ready = function () { init(document); };
		if (document.readyState !== 'loading') { ready(); } else { document.addEventListener('DOMContentLoaded', ready); }
		var hook = function () { window.elementorFrontend.hooks.addAction('frontend/element_ready/' + name + '.default', function ($el) { init($el[0]); }); };
		if (window.elementorFrontend && window.elementorFrontend.hooks) { hook(); } else { window.addEventListener('elementor/frontend/init', hook); }
	}

	function setup(el) {
		var c = JSON.parse(el.getAttribute('data-tf-video') || '{}'), frame = el.querySelector('.tf-sv-frame'), play = el.querySelector('.tf-sv-play'), x = el.querySelector('.tf-sv-unfloat');
		var started = false, dismissed = false;
		play.addEventListener('click', function () {
			var m;
			if (c.type === 'iframe') {
				m = document.createElement('iframe');
				m.src = c.src; m.title = c.title || 'Video'; m.allow = 'autoplay; fullscreen; picture-in-picture'; m.allowFullscreen = true;
			} else {
				m = document.createElement('video');
				m.src = c.src; m.controls = true; m.autoplay = true; m.playsInline = true;
			}
			frame.insertBefore(m, x);
			play.remove();
			started = true;
			m.focus();
		});
		if (x) { x.addEventListener('click', function () { dismissed = true; el.classList.remove('is-floating'); x.hidden = true; }); }
		if (!c.sticky || !('IntersectionObserver' in window)) { return; }
		new IntersectionObserver(function (en) {
			en.forEach(function (e) {
				var float = started && !dismissed && !e.isIntersecting && e.boundingClientRect.top < 0;
				el.classList.toggle('is-floating', float);
				if (x) { x.hidden = !float; }
			});
		}, { threshold: 0 }).observe(el);
	}
	function init(root) { (root || document).querySelectorAll('[data-tf-video]:not([data-tf-ready])').forEach(function (el) { el.setAttribute('data-tf-ready', '1'); setup(el); }); }
	BOOT('tf-sticky-video', init);
})();

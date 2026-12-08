/* Terra Firma countdown: fixed date or per-visitor ("evergreen") timers. */
(function () {
	function BOOT(name, init) {
		var ready = function () { init(document); };
		if (document.readyState !== 'loading') { ready(); } else { document.addEventListener('DOMContentLoaded', ready); }
		var hook = function () { window.elementorFrontend.hooks.addAction('frontend/element_ready/' + name + '.default', function ($el) { init($el[0]); }); };
		if (window.elementorFrontend && window.elementorFrontend.hooks) { hook(); } else { window.addEventListener('elementor/frontend/init', hook); }
	}

	function pad(n) { return (n < 10 ? '0' : '') + n; }
	function endOf(c) {
		if (c.mode !== 'evergreen') { return c.end; }
		var now = Date.now(), saved = 0;
		try { saved = parseInt(localStorage.getItem(c.key) || '0', 10); } catch (e) {}
		if (!saved || (c.restart && now > saved + c.restart * 1000)) {
			saved = now + c.span * 1000;
			try { localStorage.setItem(c.key, String(saved)); } catch (e) {}
		}
		return saved;
	}
	function init(root) {
		(root || document).querySelectorAll('[data-tf-countdown]:not([data-tf-ready])').forEach(function (el) {
			el.setAttribute('data-tf-ready', '1');
			var c = JSON.parse(el.getAttribute('data-tf-countdown') || '{}'), end = endOf(c), timer = 0;
			var units = {}; el.querySelectorAll('[data-u]').forEach(function (n) { units[n.getAttribute('data-u')] = n; });
			var msg = el.nextElementSibling && el.nextElementSibling.classList.contains('tf-cd-msg') ? el.nextElementSibling : null;
			function tick() {
				var left = Math.max(0, Math.floor((end - Date.now()) / 1000));
				var d = Math.floor(left / 86400), h = Math.floor(left % 86400 / 3600), m = Math.floor(left % 3600 / 60), s = left % 60;
				// Fold larger units into smaller ones that are shown when the larger one is hidden.
				if (!units.days) { h += d * 24; }
				if (!units.hours) { m += h * 60; }
				if (!units.minutes) { s += m * 60; }
				if (units.days) { units.days.textContent = pad(d); }
				if (units.hours) { units.hours.textContent = pad(h); }
				if (units.minutes) { units.minutes.textContent = pad(m); }
				if (units.seconds) { units.seconds.textContent = pad(s); }
				if (left > 0) { return; }
				clearInterval(timer);
				if (c.edit) { return; } // Never hide or redirect inside the editor.
				if (c.expire === 'hide') { el.hidden = true; }
				if (c.expire === 'message') { el.hidden = true; if (msg) { msg.hidden = false; } }
				if (c.expire === 'redirect' && c.url) { window.location.href = c.url; }
			}
			tick();
			timer = setInterval(tick, 1000);
		});
	}
	BOOT('tf-countdown', init);
})();

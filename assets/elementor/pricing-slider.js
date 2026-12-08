/* Terra Firma pricing slider: the range picks a tier; price, note and button follow. */
(function () {
	function BOOT(name, init) {
		var ready = function () { init(document); };
		if (document.readyState !== 'loading') { ready(); } else { document.addEventListener('DOMContentLoaded', ready); }
		var hook = function () { window.elementorFrontend.hooks.addAction('frontend/element_ready/' + name + '.default', function ($el) { init($el[0]); }); };
		if (window.elementorFrontend && window.elementorFrontend.hooks) { hook(); } else { window.addEventListener('elementor/frontend/init', hook); }
	}

	function setup(el) {
		var c = JSON.parse(el.getAttribute('data-tf-pslider') || '{}'), t = c.t || [], r = el.querySelector('.tf-ps-range'), lab = el.querySelector('.tf-ps-label'),
			num = el.querySelector('.tf-ps-num'), note = el.querySelector('.tf-ps-note'), btn = el.querySelector('.tf-ps-btn'), yearly = false;
		function show() {
			var i = parseInt(r.value, 10) || 0, d = t[i]; if (!d) { return; }
			lab.textContent = d.l; num.textContent = yearly ? d.y : d.m; note.textContent = d.n; note.hidden = !d.n;
			r.setAttribute('aria-valuetext', d.l + ' ' + (c.unit || '') + ', ' + (yearly ? d.y : d.m));
			r.style.setProperty('--tf-ps-pct', (t.length > 1 ? i / (t.length - 1) * 100 : 0) + '%');
			if (btn && d.u) { btn.setAttribute('href', d.u); }
		}
		r.addEventListener('input', show);
		el.querySelectorAll('.tf-ps-billing input').forEach(function (inp) { inp.addEventListener('change', function () { yearly = inp.value === 'y' && inp.checked; show(); }); });
		show();
	}
	function init(root) { (root || document).querySelectorAll('[data-tf-pslider]:not([data-tf-ready])').forEach(function (el) { el.setAttribute('data-tf-ready', '1'); setup(el); }); }
	BOOT('tf-pricing-slider', init);
})();

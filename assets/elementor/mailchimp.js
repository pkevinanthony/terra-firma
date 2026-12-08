/* Terra Firma Mailchimp signup: sends to Mailchimp's JSONP endpoint and shows the answer here. Without JavaScript the form opens Mailchimp's own page. */
(function () {
	function BOOT(name, init) {
		var ready = function () { init(document); };
		if (document.readyState !== 'loading') { ready(); } else { document.addEventListener('DOMContentLoaded', ready); }
		var hook = function () { window.elementorFrontend.hooks.addAction('frontend/element_ready/' + name + '.default', function ($el) { init($el[0]); }); };
		if (window.elementorFrontend && window.elementorFrontend.hooks) { hook(); } else { window.addEventListener('elementor/frontend/init', hook); }
	}

	var n = 0;
	function setup(form) {
		var c = JSON.parse(form.getAttribute('data-tf-mailchimp') || '{}'), msg = form.querySelector('.tf-mc-msg'), btn = form.querySelector('.tf-mc-btn');
		function say(text, ok) { msg.textContent = text; msg.className = 'tf-mc-msg ' + (ok ? 'is-ok' : 'is-bad'); }
		form.addEventListener('submit', function (e) {
			e.preventDefault();
			var email = form.querySelector('input[type=email]'), consent = form.querySelector('.tf-mc-consent input');
			if (!email.checkValidity()) { email.setAttribute('aria-invalid', 'true'); email.reportValidity(); return; }
			if (consent && !consent.checked) { consent.reportValidity(); return; }
			email.removeAttribute('aria-invalid');
			var cb = 'tfMc' + Date.now() + (n++), params = new URLSearchParams(new FormData(form));
			params.set('c', cb);
			var url = form.action.replace('/subscribe/post?', '/subscribe/post-json?') + '&' + params.toString();
			var s = document.createElement('script'), done = false, orig = btn.textContent;
			btn.disabled = true; btn.textContent = c.busy;
			function finish() { done = true; btn.disabled = false; btn.textContent = orig; s.remove(); try { delete window[cb]; } catch (x) { window[cb] = undefined; } }
			window[cb] = function (r) {
				finish();
				var text = String((r && r.msg) || '').replace(/<[^>]*>/g, '').replace(/^\d+ - /, '');
				if (r && r.result === 'success') { say(c.ok || text, true); form.reset(); } else { say(text || c.fail, false); }
			};
			s.onerror = function () { if (!done) { finish(); say(c.fail, false); } };
			setTimeout(function () { if (!done) { finish(); say(c.fail, false); } }, 15000);
			s.src = url; document.body.appendChild(s);
		});
	}
	function init(root) { (root || document).querySelectorAll('[data-tf-mailchimp]:not([data-tf-ready])').forEach(function (el) { el.setAttribute('data-tf-ready', '1'); setup(el); }); }
	BOOT('tf-mailchimp', init);
})();

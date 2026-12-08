/* Terra Firma: a whole section/container/column as a link. Inner links and buttons keep working. */
(function () {
	document.addEventListener('click', function (e) {
		var box = e.target.closest('[data-tf-link]');
		if (!box || e.defaultPrevented || e.button > 1 || e.target.closest('a,button,input,select,textarea,label,[role="button"]')) { return; }
		if (window.getSelection && String(window.getSelection())) { return; } // Selecting text isn't a click.
		var url = box.getAttribute('data-tf-link');
		if (!/^(https?:|\/|#|mailto:|tel:)/i.test(url)) { return; }
		if (e.ctrlKey || e.metaKey || e.button === 1 || box.getAttribute('data-tf-link-new') === '1') { window.open(url, '_blank', 'noopener'); } else { window.location.href = url; }
	});
	document.addEventListener('keydown', function (e) {
		var box = e.target.closest && e.target.closest('[data-tf-link]');
		if (box && e.target === box && e.key === 'Enter') { box.click(); }
	});
	function mark(root) {
		(root || document).querySelectorAll('[data-tf-link]:not([data-tf-ready])').forEach(function (b) {
			b.setAttribute('data-tf-ready', '1');
			b.style.cursor = 'pointer';
			// Only a box with no links or buttons inside becomes a keyboard link itself; otherwise its own links do the job.
			if (!b.querySelector('a,button,input,select,textarea')) { b.setAttribute('tabindex', '0'); b.setAttribute('role', 'link'); }
		});
	}
	if (document.readyState !== 'loading') { mark(); } else { document.addEventListener('DOMContentLoaded', function () { mark(); }); }
})();

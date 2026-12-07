/* Slick Cart – front-end controller */
(function ($) {
	'use strict';

	var cfg = window.SlickCart || {};
	var root, drawer, body, toastEl, toastTimer, lastFocus;
	var nonce = '';
	var busy = 0;
	var qtyTimers = {};

	function url(action) {
		return cfg.endpoint.replace('%%endpoint%%', action);
	}

	function hasCartCookie() {
		return /(?:^|;\s*)woocommerce_items_in_cart=/.test(document.cookie);
	}

	/* ---------------- Requests ---------------- */

	function request(action, data) {
		var fd = data instanceof FormData ? data : new FormData();
		if (!(data instanceof FormData) && data) {
			Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
		}
		fd.append('nonce', nonce);
		setBusy(1);
		return fetch(url(action), { method: 'POST', body: fd, credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.then(function (res) {
				var p = res && res.data ? res.data : null;
				if (p && typeof p.html === 'string') render(p);
				if (p && p.message) toast(p.message, res.success ? '' : 'error');
				if (action !== 'slick_cart_get') $(document.body).trigger('wc_fragment_refresh');
				if (!res.success && !p) throw new Error('bad');
				return res;
			})
			.catch(function (e) {
				toast(cfg.i18n.error, 'error');
				throw e;
			})
			.finally(function () { setBusy(-1); });
	}

	function refresh() {
		return request('slick_cart_get');
	}

	function setBusy(d) {
		busy = Math.max(0, busy + d);
		root.classList.toggle('is-busy', busy > 0);
	}

	/* ---------------- Rendering ---------------- */

	function render(p) {
		if (p.nonce) nonce = p.nonce;
		var openDetails = body.querySelector('.sc-coupon[open]');
		var scroller = body.querySelector('.sc-scroll');
		var scrollTop = scroller ? scroller.scrollTop : 0;

		body.innerHTML = p.html;

		if (openDetails) {
			var d = body.querySelector('.sc-coupon');
			if (d) d.setAttribute('open', '');
		}
		var ns = body.querySelector('.sc-scroll');
		if (ns) ns.scrollTop = scrollTop;

		setCount(p.count);
	}

	function setCount(n) {
		n = parseInt(n, 10) || 0;
		document.querySelectorAll('.slick-cart-count').forEach(function (el) {
			var prev = parseInt(el.getAttribute('data-count'), 10) || 0;
			el.textContent = n;
			el.setAttribute('data-count', n);
			if (n > prev) {
				var bubble = el.closest('.sc-bubble');
				if (bubble) {
					bubble.classList.remove('is-bump');
					void bubble.offsetWidth;
					bubble.classList.add('is-bump');
				}
			}
		});
		document.querySelectorAll('.sc-bubble').forEach(function (b) {
			b.classList.toggle('is-empty', n === 0);
		});
	}

	function toast(msg, type) {
		if (!toastEl || !msg) return;
		clearTimeout(toastTimer);
		toastEl.textContent = msg;
		toastEl.className = 'sc-toast is-show' + (type ? ' is-' + type : '');
		toastTimer = setTimeout(function () { toastEl.className = 'sc-toast'; }, 3200);
	}

	/* ---------------- Open / close ---------------- */

	function open() {
		if (root.classList.contains('is-open')) return;
		lastFocus = document.activeElement;
		root.inert = false;
		root.removeAttribute('inert');
		root.classList.add('is-open');
		root.setAttribute('aria-hidden', 'false');
		document.documentElement.classList.add('sc-lock');
		setTimeout(function () { drawer.focus({ preventScroll: true }); }, 50);
		$(document.body).trigger('slick_cart_opened');
	}

	function close() {
		if (!root.classList.contains('is-open')) return;
		root.classList.remove('is-open');
		root.setAttribute('aria-hidden', 'true');
		root.inert = true;
		root.setAttribute('inert', '');
		document.documentElement.classList.remove('sc-lock');
		if (lastFocus && lastFocus.focus) lastFocus.focus({ preventScroll: true });
		$(document.body).trigger('slick_cart_closed');
	}

	function trapFocus(e) {
		if (e.key !== 'Tab' || !root.classList.contains('is-open')) return;
		var f = drawer.querySelectorAll('a[href],button:not([disabled]),input:not([disabled]),summary,[tabindex]:not([tabindex="-1"])');
		if (!f.length) return;
		var first = f[0], last = f[f.length - 1];
		if (e.shiftKey && (document.activeElement === first || document.activeElement === drawer)) { e.preventDefault(); last.focus(); }
		else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
	}

	/* ---------------- Cart actions ---------------- */

	function updateQty(key, qty) {
		clearTimeout(qtyTimers[key]);
		return request('slick_cart_update', { key: key, qty: qty });
	}

	function queueQty(key, qty) {
		clearTimeout(qtyTimers[key]);
		qtyTimers[key] = setTimeout(function () { updateQty(key, qty); }, 380);
	}

	function onClick(e) {
		var t = e.target;
		var el;

		if ((el = t.closest('[data-sc-open]'))) { e.preventDefault(); open(); return; }

		// Quick-add buttons (inside the drawer, or "Pairs well with" on product pages).
		if ((el = t.closest('[data-sc-add]'))) {
			var outside = !root.contains(el);
			el.classList.add('is-loading');
			request('slick_cart_add', { product_id: el.getAttribute('data-sc-add'), quantity: 1 })
				.then(function (res) {
					if (outside) open(); // show the result, including "couldn't add" messages
					if (res.success) toast(cfg.i18n.added, 'success');
				})
				.catch(function () {})
				.finally(function () { el.classList.remove('is-loading'); });
			return;
		}

		if (!root.contains(t)) return;

		if ((el = t.closest('[data-sc-close]'))) {
			if (el.tagName !== 'A') e.preventDefault();
			close();
			return;
		}

		if ((el = t.closest('[data-sc-step]'))) {
			var wrap = el.closest('.sc-qty');
			var input = wrap.querySelector('input');
			var max = parseInt(wrap.getAttribute('data-max'), 10) || Infinity;
			var val = Math.min(max, Math.max(0, (parseInt(input.value, 10) || 0) + parseInt(el.getAttribute('data-sc-step'), 10)));
			input.value = val;
			wrap.querySelector('[data-sc-step="1"]').disabled = val >= max;
			var item = el.closest('.sc-item');
			if (val === 0) { removeItem(item); } else { queueQty(item.getAttribute('data-key'), val); }
			return;
		}

		if ((el = t.closest('[data-sc-remove]'))) {
			removeItem(el.closest('.sc-item'));
			return;
		}

		if ((el = t.closest('[data-sc-remove-coupon]'))) {
			request('slick_cart_coupon', { code: el.getAttribute('data-sc-remove-coupon'), remove: 1 });
			return;
		}

	}

	function removeItem(item) {
		if (!item) return;
		item.classList.add('is-removing');
		setTimeout(function () { updateQty(item.getAttribute('data-key'), 0).catch(function () {}); }, 220);
	}

	function onChange(e) {
		if (!e.target.matches('.sc-qty__input')) return;
		var item = e.target.closest('.sc-item');
		var v = Math.max(0, parseInt(e.target.value, 10) || 0);
		if (v === 0) removeItem(item); else queueQty(item.getAttribute('data-key'), v);
	}

	function onSubmit(e) {
		var form = e.target;

		// Coupon form inside the drawer.
		if (form.matches('[data-sc-coupon-form]')) {
			e.preventDefault();
			var input = form.querySelector('input');
			if (!input.value.trim()) return;
			request('slick_cart_coupon', { code: input.value.trim() })
				.then(function (res) { if (res.success) toast('✓ ' + input.value.trim().toUpperCase(), 'success'); })
				.catch(function () {});
			return;
		}

		// Single-product add to cart without reload.
		if (!cfg.ajaxSingle || !form.matches('form.cart') || form.hasAttribute('data-sc-skip') || form.closest('.sc-root')) return;
		var submitter = e.submitter || form.querySelector('[type=submit][name="add-to-cart"], .single_add_to_cart_button:not([name="slick_buy_now"])');
		if (submitter && (submitter.classList.contains('disabled') || submitter.disabled)) return;
		if (submitter && submitter.name === 'slick_buy_now') return; // "Buy it now" goes straight to checkout

		var fd;
		try { fd = submitter ? new FormData(form, submitter) : new FormData(form); } catch (err) { fd = new FormData(form); }
		if (!fd.get('add-to-cart')) {
			var id = (submitter && submitter.value) || (form.querySelector('[name="add-to-cart"]') || {}).value;
			if (!id) return; // not something we can handle; let the browser submit
			fd.set('add-to-cart', id);
		}

		e.preventDefault();
		if (submitter) submitter.classList.add('sc-adding', 'loading');

		request('slick_cart_add', fd)
			.then(function (res) {
				open(); // also shows why an item couldn't be added
				if (res.success) toast(cfg.i18n.added, 'success');
			})
			.catch(function () {})
			.finally(function () { if (submitter) submitter.classList.remove('sc-adding', 'loading'); });
	}

	/* ---------------- Theme cart links ---------------- */

	function norm(u) {
		try { var a = new URL(u, location.href); return (a.origin + a.pathname).replace(/\/+$/, ''); } catch (e) { return ''; }
	}

	function hijack(e) {
		if (!cfg.hijack || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey) return;
		if (root.contains(e.target)) return;
		var trigger = e.target.closest('.wc-block-mini-cart__button, .cart-contents, .site-header-cart > li > a, .header-cart-link, [data-slick-cart-trigger]');
		var link = e.target.closest('a[href]');
		var cartHit = link && !link.closest('form') && norm(link.href) === norm(cfg.cartUrl) && !link.search.match(/remove_item|add-to-cart/);
		if (trigger || cartHit) {
			e.preventDefault();
			e.stopPropagation();
			open();
		}
	}

	/* ---------------- Boot ---------------- */

	function init() {
		root = document.getElementById('slick-cart');
		if (!root) return;
		drawer = root.querySelector('.sc-drawer');
		body = root.querySelector('.sc-body');
		toastEl = root.querySelector('.sc-toast');

		document.addEventListener('click', hijack, true);
		document.addEventListener('click', onClick);
		document.addEventListener('change', onChange);
		document.addEventListener('submit', onSubmit);
		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape') close();
			trapFocus(e);
		});

		// Sync state (important on cached pages) and get a fresh nonce.
		var shownCount = parseInt((document.querySelector('.slick-cart-count') || {}).textContent, 10) || 0;
		if (hasCartCookie() || shownCount > 0) refresh().catch(function () {});

		// Shop/archive AJAX buttons (classic WooCommerce).
		$(document.body).on('added_to_cart', function () {
			refresh().then(function () { if (cfg.autoOpen) open(); }).catch(function () {});
		});
		$(document.body).on('removed_from_cart', function () { refresh().catch(function () {}); });

		// Block-based themes / Product Collection blocks.
		document.body.addEventListener('wc-blocks_added_to_cart', function () {
			refresh().then(function () { if (cfg.autoOpen) open(); }).catch(function () {});
		});

		// Public API for themes & other plugins.
		window.SlickCart.open = open;
		window.SlickCart.close = close;
		window.SlickCart.refresh = refresh;
	}

	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
	else init();
})(jQuery);

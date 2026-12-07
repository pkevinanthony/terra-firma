/* Slick Cart – product page interactions */
(function ($) {
	'use strict';

	var LOW = 5;

	/* ---------------- Gallery ---------------- */

	function initGallery(g) {
		if (g.__sp) return;
		g.__sp = true;
		var track = g.querySelector('[data-sp-track]');
		var slides = function () { return track.querySelectorAll('.sp-gallery__slide'); };
		var thumbs = g.querySelectorAll('[data-sp-goto]');
		var dots = g.querySelectorAll('.sp-gallery__dots span');
		var current = 0;

		function go(i, smooth) {
			var n = slides().length;
			if (!n) return;
			i = (i + n) % n;
			track.scrollTo({ left: i * track.clientWidth, behavior: smooth === false ? 'auto' : 'smooth' });
			mark(i);
		}
		function mark(i) {
			current = i;
			thumbs.forEach(function (t, k) { t.classList.toggle('is-active', k === i); });
			dots.forEach(function (d, k) { d.classList.toggle('is-active', k === i); });
			var active = thumbs[i];
			if (active && active.parentNode.scrollWidth > active.parentNode.clientWidth) {
				active.parentNode.scrollTo({ left: active.offsetLeft - 20, behavior: 'smooth' });
			}
		}
		var raf;
		track.addEventListener('scroll', function () {
			cancelAnimationFrame(raf);
			raf = requestAnimationFrame(function () {
				var i = Math.round(track.scrollLeft / Math.max(1, track.clientWidth));
				if (i !== current) mark(i);
			});
		}, { passive: true });

		g.addEventListener('click', function (e) {
			var el;
			if ((el = e.target.closest('[data-sp-goto]'))) return go(parseInt(el.getAttribute('data-sp-goto'), 10));
			if (e.target.closest('[data-sp-prev]')) return go(current - 1);
			if (e.target.closest('[data-sp-next]')) return go(current + 1);
			if (g.getAttribute('data-zoom') === '1' && (el = e.target.closest('.sp-gallery__slide img'))) lightbox(el.getAttribute('data-full') || el.currentSrc || el.src, el.alt);
		});
		g.addEventListener('keydown', function (e) {
			if (e.key === 'ArrowLeft') go(current - 1);
			if (e.key === 'ArrowRight') go(current + 1);
		});

		// Variation image switching.
		var first = slides()[0] && slides()[0].querySelector('img');
		var original = first ? { src: first.src, srcset: first.getAttribute('srcset') || '', full: first.getAttribute('data-full') || '' } : null;

		g.__showVariation = function (img) {
			if (!img || !img.src || !first) return;
			var list = slides();
			for (var k = 0; k < list.length; k++) {
				var im = list[k].querySelector('img');
				if (!im) continue;
				var s = im.getAttribute('data-full') || '';
				if (s === img.full_src || im.src === img.src || (im.getAttribute('srcset') || '').indexOf(img.src) > -1) { go(k); return; }
			}
			first.src = img.src;
			first.setAttribute('srcset', img.srcset || '');
			first.setAttribute('data-full', img.full_src || img.src);
			go(0);
		};
		g.__reset = function () {
			if (!original || !first) return;
			first.src = original.src;
			first.setAttribute('srcset', original.srcset);
			first.setAttribute('data-full', original.full);
		};
	}

	function lightbox(src, alt) {
		if (!src) return;
		var box = document.createElement('div');
		box.className = 'sp-lightbox';
		var back = document.activeElement;
		box.setAttribute('role', 'dialog');
		box.setAttribute('aria-modal', 'true');
		box.innerHTML = '<img alt=""><button type="button" class="sp-lightbox__close">&times;</button>';
		box.querySelector('img').src = src;
		box.querySelector('img').alt = alt || '';
		box.querySelector('button').setAttribute('aria-label', t('close'));
		document.body.appendChild(box);
		document.documentElement.style.overflow = 'hidden';
		requestAnimationFrame(function () { box.classList.add('is-open'); box.querySelector('button').focus(); });
		function close() {
			box.classList.remove('is-open');
			document.documentElement.style.overflow = '';
			document.removeEventListener('keydown', esc);
			setTimeout(function () { box.remove(); }, 250);
			if (back && back.focus) back.focus({ preventScroll: true });
		}
		function esc(e) { if (e.key === 'Escape') close(); }
		box.addEventListener('click', close);
		document.addEventListener('keydown', esc);
	}

	/* ---------------- Buy box ---------------- */

	function t(k) {
		return (window.SlickProduct && SlickProduct.i18n && SlickProduct.i18n[k]) || { soldOut: 'Sold out', onlyLeft: 'Only %d left — order soon', inStock: 'In stock, ready to ship', close: 'Close' }[k];
	}

	function stockHtml(v) {
		if (!v.is_in_stock) return { cls: 'sp-stock sp-stock--out', html: t('soldOut') };
		var q = parseInt(v.max_qty, 10);
		if (LOW && q && q <= LOW) return { cls: 'sp-stock sp-stock--low', html: '<span class="sp-dot"></span>' + t('onlyLeft').replace('%d', q) };
		return { cls: 'sp-stock sp-stock--in', html: '<span class="sp-dot"></span>' + t('inStock') };
	}

	function galleryFor(box) {
		var page = box.closest('.sp-page');
		return (page && page.querySelector('[data-sp-gallery]')) || document.querySelector('[data-sp-gallery]');
	}

	function initBuybox(box) {
		if (box.__sp) return;
		box.__sp = true;

		// Quantity stepper.
		box.addEventListener('click', function (e) {
			var b = e.target.closest('[data-sp-step]');
			if (!b) return;
			var input = b.parentNode.querySelector('input');
			var min = parseInt(input.min, 10) || 1;
			var max = parseInt(input.max, 10) || Infinity;
			input.value = Math.min(max, Math.max(min, (parseInt(input.value, 10) || min) + parseInt(b.getAttribute('data-sp-step'), 10)));
			$(input).trigger('change');
		});

		var form = box.querySelector('.variations_form');
		if (!form) return;
		var $form = $(form);
		var price = box.querySelector('[data-sp-price]');
		var stock = box.querySelector('[data-sp-stock]');
		var stockDefault = stock ? { cls: stock.className, html: stock.innerHTML } : null;

		// In the Elementor editor, WooCommerce's variation script doesn't see widgets rendered later.
		if (window.elementorFrontend && elementorFrontend.isEditMode && elementorFrontend.isEditMode() && $.fn.wc_variation_form && !form.__spWc) {
			form.__spWc = true;
			$form.wc_variation_form();
		}

		var options = box.querySelectorAll('[data-sp-option]');

		function sync() {
			options.forEach(function (opt) {
				var select = opt.querySelector('select');
				if (!select) return;
				var label = opt.querySelector('[data-sp-option-value]');
				var chosen = '';
				opt.querySelectorAll('.sp-swatch').forEach(function (sw) {
					var val = sw.getAttribute('data-value');
					var on = select.value === val;
					sw.setAttribute('aria-checked', on ? 'true' : 'false');
					if (on) chosen = sw.getAttribute('data-label');
					var o = Array.prototype.find.call(select.options, function (x) { return x.value === val; });
					sw.classList.toggle('is-unavailable', !o || (o.className && o.className.indexOf('enabled') === -1));
				});
				if (label) label.textContent = chosen;
			});
		}

		box.addEventListener('click', function (e) {
			var sw = e.target.closest('.sp-swatch');
			if (!sw) return;
			var select = sw.closest('[data-sp-option]').querySelector('select');
			var val = sw.getAttribute('data-value');
			if (!Array.prototype.some.call(select.options, function (x) { return x.value === val; })) return;
			select.value = val;
			$(select).trigger('change');
			sync();
		});

		// Auto-pick attributes that only have one choice.
		options.forEach(function (opt) {
			var select = opt.querySelector('select');
			if (!select || select.value) return;
			var real = Array.prototype.filter.call(select.options, function (o) { return o.value; });
			if (real.length === 1) { select.value = real[0].value; $(select).trigger('change'); }
		});

		$form.on('woocommerce_update_variation_values check_variations woocommerce_variation_has_changed', function () { setTimeout(sync, 0); });

		$form.on('found_variation', function (e, v) {
			if (price && v.price_html) price.innerHTML = v.price_html;
			if (stock) { var s = stockHtml(v); stock.className = s.cls; stock.innerHTML = s.html; }
			var qty = box.querySelector('.sp-qty input');
			if (qty) {
				if (v.max_qty) qty.max = v.max_qty; else qty.removeAttribute('max');
				if (v.min_qty) qty.min = v.min_qty;
			}
			var g = galleryFor(box);
			if (g && g.__showVariation && v.image) g.__showVariation(v.image);
			$(document.body).trigger('sp_variation', [v, box]);
			sync();
		});

		$form.on('reset_data hide_variation', function () {
			if (price) price.innerHTML = price.getAttribute('data-default');
			if (stock && stockDefault) { stock.className = stockDefault.cls; stock.innerHTML = stockDefault.html; }
			var g = galleryFor(box);
			if (g && g.__reset) g.__reset();
			$(document.body).trigger('sp_variation', [null, box]);
			sync();
		});

		setTimeout(sync, 0);
	}

	/* ---------------- Sticky bar ---------------- */

	function initSticky() {
		var bar = document.querySelector('[data-sp-sticky]');
		if (!bar || bar.__sp) return;
		bar.__sp = true;
		var form = document.querySelector('.sp-buybox form.cart') || document.querySelector('form.cart');
		if (!form) return;
		var target = form.querySelector('.single_add_to_cart_button') || form;
		var btn = bar.querySelector('[data-sp-sticky-btn]');
		var priceEl = bar.querySelector('[data-sp-sticky-price]');
		var variationInput = form.querySelector('input.variation_id');

		function needsChoice() {
			return variationInput && (!variationInput.value || variationInput.value === '0');
		}
		function label() {
			btn.textContent = needsChoice() ? btn.getAttribute('data-choose') : btn.getAttribute('data-add');
		}

		if ('IntersectionObserver' in window) {
			new IntersectionObserver(function (entries) {
				var en = entries[0];
				var show = !en.isIntersecting && en.boundingClientRect.top < 0;
				bar.classList.toggle('is-visible', show);
				bar.setAttribute('aria-hidden', show ? 'false' : 'true');
				bar.inert = !show;
				if (show) bar.removeAttribute('inert'); else bar.setAttribute('inert', '');
				document.body.classList.toggle('sp-has-sticky', show);
			}).observe(target);
		}

		btn.addEventListener('click', function () {
			if (needsChoice()) {
				var opts = form.querySelector('.sp-options') || form;
				opts.scrollIntoView({ behavior: 'smooth', block: 'center' });
				return;
			}
			var atc = form.querySelector('.single_add_to_cart_button:not([name="slick_buy_now"])');
			if (form.requestSubmit && atc) form.requestSubmit(atc); else if (atc) atc.click();
		});

		$(document.body).on('sp_variation', function (e, v) {
			if (priceEl && v && v.price_html) priceEl.innerHTML = v.price_html;
			label();
		});
		$(form).on('found_variation reset_data', function () { setTimeout(label, 0); });
		label();
	}

	/* ---------------- Misc ---------------- */

	function initReviewsLink(root) {
		root.querySelectorAll('[data-sp-open-reviews]').forEach(function (a) {
			if (a.__sp) return;
			a.__sp = true;
			a.addEventListener('click', function (e) {
				var d = document.getElementById('sp-reviews');
				if (!d) return;
				e.preventDefault();
				d.open = true;
				d.scrollIntoView({ behavior: 'smooth', block: 'start' });
			});
		});
	}

	function init(root) {
		root = root || document;
		if (window.SlickProduct && window.SlickProduct.low !== undefined) LOW = parseInt(window.SlickProduct.low, 10) || 0;
		root.querySelectorAll('[data-sp-gallery]').forEach(initGallery);
		root.querySelectorAll('[data-sp-buybox]').forEach(initBuybox);
		initReviewsLink(root);
		initSticky();
	}

	$(function () { init(document); });

	// Elementor: re-init when widgets render (editor + popups).
	$(window).on('elementor/frontend/init', function () {
		if (window.elementorFrontend && elementorFrontend.hooks) {
			elementorFrontend.hooks.addAction('frontend/element_ready/global', function ($scope) { init($scope[0]); });
		}
	});
})(jQuery);

<?php
defined( 'ABSPATH' ) || exit;

/**
 * Builds the dynamic HTML inside the drawer. Everything here is re-rendered
 * after every cart change and swapped in by the front-end script.
 */
class Slick_Cart_Renderer {

	/** Cart payload sent to the browser. */
	public static function payload() {
		$cart = WC()->cart;
		if ( $cart ) {
			$cart->calculate_totals();
		}
		return array(
			'count'    => $cart ? (int) $cart->get_cart_contents_count() : 0,
			'html'     => self::body(),
			'subtotal' => $cart ? wp_strip_all_tags( $cart->get_cart_subtotal() ) : '',
			'nonce'    => wp_create_nonce( 'slick-cart' ),
		);
	}

	public static function body() {
		ob_start();
		$cart = WC()->cart;

		if ( ! $cart || $cart->is_empty() ) {
			self::empty_state();
			return ob_get_clean();
		}

		echo '<div class="sc-scroll">';
		self::shipping_bar();
		self::items();
		if ( Slick_Cart_Settings::is( 'show_upsells' ) ) {
			self::upsells();
		}
		echo '</div>';
		self::footer();

		return ob_get_clean();
	}

	private static function empty_state() {
		$url = Slick_Cart_Settings::get( 'empty_button_url' );
		if ( ! $url ) {
			$url = wc_get_page_permalink( 'shop' );
		}
		?>
		<div class="sc-empty">
			<div class="sc-empty__icon" aria-hidden="true">
				<svg viewBox="0 0 24 24" width="44" height="44" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"><path d="M6 7h12l-1 13H7L6 7Z"/><path d="M9 7a3 3 0 0 1 6 0"/></svg>
			</div>
			<p class="sc-empty__title"><?php echo esc_html( Slick_Cart_Settings::get( 'empty_text' ) ); ?></p>
			<a class="sc-btn sc-btn--primary" href="<?php echo esc_url( $url ); ?>" data-sc-close><?php esc_html_e( 'Start shopping', 'terra-firma' ); ?></a>
		</div>
		<?php
	}

	/** Threshold: setting value, or the lowest free-shipping minimum in your zones. */
	public static function free_shipping_threshold() {
		$setting = Slick_Cart_Settings::get( 'free_shipping_amount' );
		// Amounts are stored in the store currency; tf_currency_convert shows them in the shopper's.
		if ( '' !== $setting && null !== $setting ) {
			return (float) apply_filters( 'tf_currency_convert', (float) $setting );
		}
		$cached = get_transient( 'slick_cart_fs_threshold' );
		if ( is_array( $cached ) ) {
			return (float) apply_filters( 'tf_currency_convert', (float) $cached['min'] );
		}
		$min    = 0;
		$ignore = false;
		$zones  = class_exists( 'WC_Shipping_Zones' ) ? WC_Shipping_Zones::get_zones() : array();
		$zones[] = array( 'shipping_methods' => ( new WC_Shipping_Zone( 0 ) )->get_shipping_methods( true ) );
		foreach ( $zones as $zone ) {
			if ( empty( $zone['shipping_methods'] ) ) {
				continue;
			}
			foreach ( $zone['shipping_methods'] as $method ) {
				if ( 'free_shipping' !== $method->id || 'yes' !== $method->enabled ) {
					continue;
				}
				$req = $method->get_option( 'requires' );
				if ( empty( $method->instance_settings ) && is_callable( array( $method, 'init_instance_settings' ) ) ) {
					$method->init_instance_settings();
				}
				$amt = (float) ( $method->instance_settings['min_amount'] ?? $method->get_option( 'min_amount' ) ); // Raw store-currency value.
				if ( in_array( $req, array( 'min_amount', 'either', 'both' ), true ) && $amt > 0 && ( ! $min || $amt < $min ) ) {
					$min    = $amt;
					$ignore = 'yes' === $method->get_option( 'ignore_discounts' );
				}
			}
		}
		set_transient( 'slick_cart_fs_threshold', array( 'min' => $min, 'ignore_discounts' => $ignore ), HOUR_IN_SECONDS );
		return (float) apply_filters( 'tf_currency_convert', (float) $min );
	}

	private static function shipping_bar() {
		$threshold = self::free_shipping_threshold();
		if ( $threshold <= 0 ) {
			return;
		}
		$cart   = WC()->cart;
		$cached = get_transient( 'slick_cart_fs_threshold' );
		$total  = (float) $cart->get_displayed_subtotal();
		// Match WooCommerce's own rule: coupons count against the minimum unless the method ignores them.
		if ( ! ( is_array( $cached ) && ! empty( $cached['ignore_discounts'] ) ) ) {
			$total -= (float) $cart->get_discount_total();
			if ( 'incl' === get_option( 'woocommerce_tax_display_cart' ) ) {
				$total -= (float) $cart->get_discount_tax();
			}
		}
		$pct  = min( 100, max( 0, ( $total / $threshold ) * 100 ) );
		$done = $total >= $threshold;
		$msg  = $done
			? esc_html( Slick_Cart_Settings::get( 'free_shipping_done' ) )
			: str_replace( '{amount}', '<strong>' . wc_price( $threshold - $total ) . '</strong>', esc_html( Slick_Cart_Settings::get( 'free_shipping_msg' ) ) );
		?>
		<div class="sc-ship<?php echo $done ? ' is-done' : ''; ?>">
			<p class="sc-ship__msg"><?php echo $done ? '<span aria-hidden="true">🎉</span> ' : ''; ?><?php echo wp_kses_post( $msg ); ?></p>
			<div class="sc-ship__track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr( round( $pct ) ); ?>">
				<span class="sc-ship__fill" style="width:<?php echo esc_attr( round( $pct, 2 ) ); ?>%"></span>
			</div>
		</div>
		<?php
	}

	private static function items() {
		echo '<ul class="sc-items">';
		foreach ( WC()->cart->get_cart() as $key => $item ) {
			$product = apply_filters( 'woocommerce_cart_item_product', $item['data'], $item, $key );
			if ( ! $product || ! $product->exists() || $item['quantity'] <= 0 || ! apply_filters( 'woocommerce_widget_cart_item_visible', true, $item, $key ) ) {
				continue;
			}
			$name      = apply_filters( 'woocommerce_cart_item_name', $product->get_name(), $item, $key );
			$permalink = apply_filters( 'woocommerce_cart_item_permalink', $product->is_visible() ? $product->get_permalink( $item ) : '', $item, $key );
			$thumb     = apply_filters( 'woocommerce_cart_item_thumbnail', $product->get_image( 'woocommerce_thumbnail' ), $item, $key );
			$line      = apply_filters( 'woocommerce_cart_item_subtotal', WC()->cart->get_product_subtotal( $product, $item['quantity'] ), $item, $key );
			$unit      = apply_filters( 'woocommerce_cart_item_price', WC()->cart->get_product_price( $product ), $item, $key );
			$max       = $product->get_max_purchase_quantity();
			$min       = $product->get_min_purchase_quantity();
			$regular   = (float) $product->get_regular_price();
			$on_sale   = $product->is_on_sale() && $regular > 0;
			?>
			<li class="sc-item" data-key="<?php echo esc_attr( $key ); ?>">
				<div class="sc-item__img">
					<?php echo $permalink ? '<a href="' . esc_url( $permalink ) . '">' . $thumb . '</a>' : $thumb; // phpcs:ignore WordPress.Security.EscapeOutput ?>
				</div>
				<div class="sc-item__info">
					<div class="sc-item__top">
						<div class="sc-item__name">
							<?php echo $permalink ? '<a href="' . esc_url( $permalink ) . '">' . wp_kses_post( $name ) . '</a>' : wp_kses_post( $name ); ?>
						</div>
						<button type="button" class="sc-item__remove" data-sc-remove aria-label="<?php /* translators: %s: product name */ echo esc_attr( sprintf( __( 'Remove %s', 'terra-firma' ), wp_strip_all_tags( $name ) ) ); ?>">
							<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/></svg>
						</button>
					</div>
					<div class="sc-item__meta"><?php echo wc_get_formatted_cart_item_data( $item ); // phpcs:ignore ?></div>
					<div class="sc-item__unit">
						<?php if ( $on_sale ) : ?><del><?php echo wc_price( wc_get_price_to_display( $product, array( 'price' => $regular ) ) ); ?></del><?php endif; ?>
						<?php echo wp_kses_post( $unit ); ?>
					</div>
					<div class="sc-item__bottom">
						<?php if ( $product->is_sold_individually() ) : ?>
							<span class="sc-qty-static"><?php esc_html_e( 'Qty 1', 'terra-firma' ); ?></span>
						<?php else : ?>
							<div class="sc-qty" data-min="<?php echo esc_attr( max( 0, $min ) ); ?>" data-max="<?php echo esc_attr( $max > 0 ? $max : '' ); ?>">
								<button type="button" class="sc-qty__btn" data-sc-step="-1" aria-label="<?php esc_attr_e( 'Decrease quantity', 'terra-firma' ); ?>">&minus;</button>
								<input class="sc-qty__input" type="number" inputmode="numeric" min="0" <?php echo $max > 0 ? 'max="' . esc_attr( $max ) . '"' : ''; ?> value="<?php echo esc_attr( $item['quantity'] ); ?>" aria-label="<?php esc_attr_e( 'Quantity', 'terra-firma' ); ?>" />
								<button type="button" class="sc-qty__btn" data-sc-step="1" aria-label="<?php esc_attr_e( 'Increase quantity', 'terra-firma' ); ?>" <?php disabled( $max > 0 && $item['quantity'] >= $max ); ?>>+</button>
							</div>
						<?php endif; ?>
						<div class="sc-item__total"><?php echo wp_kses_post( $line ); ?></div>
					</div>
				</div>
			</li>
			<?php
		}
		echo '</ul>';
	}

	private static function recommendation_ids() {
		$limit   = max( 1, (int) Slick_Cart_Settings::get( 'upsell_limit' ) );
		$in_cart = array();
		$ids     = array();
		foreach ( WC()->cart->get_cart() as $item ) {
			$in_cart[] = (int) $item['product_id'];
		}
		$ids = WC()->cart->get_cross_sells();
		if ( count( $ids ) < $limit ) {
			foreach ( $in_cart as $pid ) {
				$p = wc_get_product( $pid );
				if ( $p ) {
					$ids = array_merge( $ids, $p->get_upsell_ids() );
				}
			}
		}
		if ( count( $ids ) < $limit && $in_cart ) {
			$ids = array_merge( $ids, wc_get_related_products( $in_cart[0], $limit * 2, $in_cart ) );
		}
		$ids = array_values( array_diff( array_unique( array_map( 'intval', $ids ) ), $in_cart ) );
		return apply_filters( 'slick_cart_recommendation_ids', array_slice( $ids, 0, $limit * 2 ), $in_cart );
	}

	private static function upsells() {
		$limit    = max( 1, (int) Slick_Cart_Settings::get( 'upsell_limit' ) );
		$products = array();
		foreach ( self::recommendation_ids() as $id ) {
			$p = wc_get_product( $id );
			if ( $p && $p->is_visible() && $p->is_purchasable() && $p->is_in_stock() ) {
				$products[] = $p;
			}
			if ( count( $products ) >= $limit ) {
				break;
			}
		}
		if ( ! $products ) {
			return;
		}
		?>
		<div class="sc-upsells">
			<p class="sc-section-title"><?php echo esc_html( Slick_Cart_Settings::get( 'upsell_title' ) ); ?></p>
			<div class="sc-upsells__row">
				<?php foreach ( $products as $p ) : ?>
					<div class="sc-upsell">
						<a class="sc-upsell__img" href="<?php echo esc_url( $p->get_permalink() ); ?>"><?php echo $p->get_image( 'woocommerce_thumbnail' ); // phpcs:ignore ?></a>
						<a class="sc-upsell__name" href="<?php echo esc_url( $p->get_permalink() ); ?>"><?php echo esc_html( $p->get_name() ); ?></a>
						<span class="sc-upsell__price"><?php echo wp_kses_post( $p->get_price_html() ); ?></span>
						<?php if ( $p->is_type( 'simple' ) ) : ?>
							<button type="button" class="sc-btn sc-btn--ghost sc-btn--sm" data-sc-add="<?php echo esc_attr( $p->get_id() ); ?>"><?php esc_html_e( 'Add', 'terra-firma' ); ?></button>
						<?php else : ?>
							<a class="sc-btn sc-btn--ghost sc-btn--sm" href="<?php echo esc_url( $p->get_permalink() ); ?>"><?php esc_html_e( 'Choose', 'terra-firma' ); ?></a>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}

	private static function footer() {
		$cart = WC()->cart;
		?>
		<div class="sc-footer">
			<?php if ( wc_coupons_enabled() && Slick_Cart_Settings::is( 'show_coupon' ) ) : ?>
				<details class="sc-coupon">
					<summary><?php esc_html_e( 'Have a discount code?', 'terra-firma' ); ?></summary>
					<form class="sc-coupon__form" data-sc-coupon-form>
						<input type="text" name="coupon" placeholder="<?php esc_attr_e( 'Discount code', 'terra-firma' ); ?>" autocomplete="off" aria-label="<?php esc_attr_e( 'Discount code', 'terra-firma' ); ?>" />
						<button type="submit" class="sc-btn sc-btn--ghost"><?php esc_html_e( 'Apply', 'terra-firma' ); ?></button>
					</form>
				</details>
			<?php endif; ?>

			<div class="sc-totals">
				<div class="sc-row"><span><?php esc_html_e( 'Subtotal', 'terra-firma' ); ?></span><span><?php echo wp_kses_post( $cart->get_cart_subtotal() ); ?></span></div>
				<?php foreach ( $cart->get_coupons() as $code => $coupon ) : ?>
					<div class="sc-row sc-row--discount">
						<span class="sc-chip">
							<svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 12V4h8l10 10-8 8L3 12Z"/><circle cx="7.5" cy="7.5" r="1.3"/></svg>
							<?php echo esc_html( strtoupper( $code ) ); ?>
							<button type="button" data-sc-remove-coupon="<?php echo esc_attr( $code ); ?>" aria-label="<?php esc_attr_e( 'Remove code', 'terra-firma' ); ?>">&times;</button>
						</span>
						<span>&minus;<?php echo wc_price( $cart->get_coupon_discount_amount( $code, $cart->display_cart_ex_tax ) ); ?></span>
					</div>
				<?php endforeach; ?>
				<div class="sc-row sc-row--total"><span><?php esc_html_e( 'Total', 'terra-firma' ); ?></span><span><?php echo wp_kses_post( $cart->get_cart_total() ); ?></span></div>
				<?php if ( Slick_Cart_Settings::get( 'footer_note' ) ) : ?>
					<p class="sc-note"><?php echo esc_html( Slick_Cart_Settings::get( 'footer_note' ) ); ?></p>
				<?php endif; ?>
			</div>

			<a class="sc-btn sc-btn--primary sc-btn--block sc-checkout" href="<?php echo esc_url( wc_get_checkout_url() ); ?>">
				<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
				<span><?php echo esc_html( Slick_Cart_Settings::get( 'checkout_text' ) ); ?></span>
				<span class="sc-checkout__sep" aria-hidden="true">&middot;</span>
				<span><?php echo wp_kses_post( $cart->get_cart_total() ); ?></span>
			</a>
			<?php do_action( 'slick_cart_after_checkout_button' ); ?>
			<div class="sc-sublinks">
				<?php if ( Slick_Cart_Settings::is( 'show_view_cart' ) ) : ?>
					<a href="<?php echo esc_url( wc_get_cart_url() ); ?>"><?php esc_html_e( 'View cart', 'terra-firma' ); ?></a>
				<?php endif; ?>
				<button type="button" data-sc-close><?php esc_html_e( 'Continue shopping', 'terra-firma' ); ?></button>
			</div>
			<?php if ( Slick_Cart_Settings::is( 'trust_badges' ) ) : ?>
				<p class="sc-trust">
					<svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 3 5 6v6c0 4.5 3 7.5 7 9 4-1.5 7-4.5 7-9V6l-7-3Z"/><path d="m9 12 2 2 4-4"/></svg>
					<?php esc_html_e( 'Secure checkout', 'terra-firma' ); ?>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}
}

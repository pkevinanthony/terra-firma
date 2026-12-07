<?php
defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/store/class-tf-store-module.php';

class TF_Mod_Store_Checkout extends TF_Store_Module {

	public $id   = 'store_checkout';
	public $wide = true;

	public function title() {
		return __( 'Cart & Checkout', 'terra-firma' );
	}

	public function description() {
		return __( 'Smooth out the cart and checkout: an “Empty cart” button, coupons that apply from a link, a minimum order amount, a handling or small-order fee, free shipping that hides the other rates, your own notes on the cart, checkout and thank-you pages, and checkout fields you can hide, relabel or make optional.', 'terra-firma' );
	}

	private function field_options() {
		return array(
			'billing_first_name' => __( 'Billing first name', 'terra-firma' ),
			'billing_last_name'  => __( 'Billing last name', 'terra-firma' ),
			'billing_company'    => __( 'Billing company', 'terra-firma' ),
			'billing_country'    => __( 'Billing country', 'terra-firma' ),
			'billing_address_1'  => __( 'Billing street address', 'terra-firma' ),
			'billing_address_2'  => __( 'Billing apartment, suite…', 'terra-firma' ),
			'billing_city'       => __( 'Billing town / city', 'terra-firma' ),
			'billing_state'      => __( 'Billing state / county', 'terra-firma' ),
			'billing_postcode'   => __( 'Billing postcode / ZIP', 'terra-firma' ),
			'billing_phone'      => __( 'Billing phone', 'terra-firma' ),
			'billing_email'      => __( 'Billing email', 'terra-firma' ),
			'shipping_company'   => __( 'Shipping company', 'terra-firma' ),
			'shipping_address_2' => __( 'Shipping apartment, suite…', 'terra-firma' ),
			'shipping_phone'     => __( 'Shipping phone', 'terra-firma' ),
			'order_comments'     => __( 'Order notes', 'terra-firma' ),
		);
	}

	private function places() {
		return array(
			'cart_top'        => __( 'Cart — top', 'terra-firma' ),
			'cart_totals'     => __( 'Cart — above the totals', 'terra-firma' ),
			'cart_bottom'     => __( 'Cart — bottom', 'terra-firma' ),
			'checkout_top'    => __( 'Checkout — top', 'terra-firma' ),
			'checkout_pay'    => __( 'Checkout — above payment', 'terra-firma' ),
			'checkout_button' => __( 'Checkout — under the “Place order” button', 'terra-firma' ),
			'thankyou'        => __( 'Thank-you page — top', 'terra-firma' ),
		);
	}

	private function place_hooks() {
		return array(
			'cart_top'        => array( 'woocommerce_before_cart', 5 ),
			'cart_totals'     => array( 'woocommerce_before_cart_totals', 10 ),
			'cart_bottom'     => array( 'woocommerce_after_cart', 10 ),
			'checkout_top'    => array( 'woocommerce_before_checkout_form', 5 ),
			'checkout_pay'    => array( 'woocommerce_review_order_before_payment', 10 ),
			'checkout_button' => array( 'woocommerce_review_order_after_submit', 10 ),
			'thankyou'        => array( 'woocommerce_before_thankyou', 5 ),
		);
	}

	public function fields() {
		return array(
			array( 'key' => 's_cart', 'type' => 'section', 'label' => __( 'Cart', 'terra-firma' ) ),
			array( 'key' => 'empty_cart', 'type' => 'checkbox', 'label' => __( 'Add an “Empty cart” button to the cart page', 'terra-firma' ), 'default' => false ),
			array( 'key' => 'empty_cart_text', 'type' => 'text', 'label' => __( 'Button text', 'terra-firma' ), 'default' => __( 'Empty cart', 'terra-firma' ) ),
			array( 'key' => 'empty_cart_confirm', 'type' => 'checkbox', 'label' => __( 'Ask “Are you sure?” first', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'hide_coupon_cart', 'type' => 'checkbox', 'label' => __( 'Hide the coupon box on the cart page', 'terra-firma' ), 'default' => false ),
			array( 'key' => 'hide_coupon_checkout', 'type' => 'checkbox', 'label' => __( 'Hide the coupon box on the checkout page', 'terra-firma' ), 'default' => false ),

			array( 'key' => 's_coupon', 'type' => 'section', 'label' => __( 'Coupon links', 'terra-firma' ) ),
			array( 'key' => 'url_coupons', 'type' => 'checkbox', 'label' => __( 'Apply coupons from links, e.g. yoursite.com/?coupon=SAVE10', 'terra-firma' ), 'default' => false, 'description' => __( 'Works on any page. If the cart is empty, the coupon is kept and applied as soon as something is added.', 'terra-firma' ) ),
			array( 'key' => 'url_coupon_key', 'type' => 'key', 'label' => __( 'Link parameter', 'terra-firma' ), 'default' => 'coupon' ),

			array( 'key' => 's_min', 'type' => 'section', 'label' => __( 'Minimum order', 'terra-firma' ) ),
			array( 'key' => 'min_amount', 'type' => 'text', 'label' => __( 'Minimum order amount (blank = none)', 'terra-firma' ), 'default' => '', 'placeholder' => '25.00' ),
			array( 'key' => 'min_message', 'type' => 'text', 'label' => __( 'Message ({min} = minimum, {total} = cart, {left} = still needed)', 'terra-firma' ), 'default' => __( 'Orders need to be at least {min} — add {left} more to check out.', 'terra-firma' ) ),

			array( 'key' => 's_fee', 'type' => 'section', 'label' => __( 'Extra fee', 'terra-firma' ) ),
			array( 'key' => 'fee_name', 'type' => 'text', 'label' => __( 'Fee name (blank = no fee)', 'terra-firma' ), 'default' => '', 'placeholder' => __( 'Handling', 'terra-firma' ) ),
			array( 'key' => 'fee_amount', 'type' => 'text', 'label' => __( 'Amount — a number, or a percentage like 3%', 'terra-firma' ), 'default' => '', 'placeholder' => '2.50' ),
			array( 'key' => 'fee_below', 'type' => 'text', 'label' => __( 'Only when the cart is under (blank = always) — a “small-order fee”', 'terra-firma' ), 'default' => '' ),
			array( 'key' => 'fee_taxable', 'type' => 'checkbox', 'label' => __( 'Charge tax on the fee', 'terra-firma' ), 'default' => false ),

			array( 'key' => 's_ship', 'type' => 'section', 'label' => __( 'Shipping', 'terra-firma' ) ),
			array( 'key' => 'free_only', 'type' => 'checkbox', 'label' => __( 'When free shipping is available, hide the paid rates', 'terra-firma' ), 'default' => false ),
			array( 'key' => 'free_keep_pickup', 'type' => 'checkbox', 'label' => __( '…but keep local pickup', 'terra-firma' ), 'default' => true ),

			array( 'key' => 's_fields', 'type' => 'section', 'label' => __( 'Checkout fields', 'terra-firma' ), 'description' => __( 'Changes apply to the classic (shortcode) checkout.', 'terra-firma' ) ),
			array(
				'key'     => 'field_rules',
				'type'    => 'repeater',
				'label'   => __( 'Field changes', 'terra-firma' ),
				'default' => array(),
				'fields'  => array(
					array(
						'key'     => 'field',
						'type'    => 'select',
						'label'   => __( 'Field', 'terra-firma' ),
						'options' => $this->field_options(),
						'default' => 'billing_company',
					),
					array(
						'key'     => 'action',
						'type'    => 'select',
						'label'   => __( 'Change', 'terra-firma' ),
						'options' => array(
							'keep'     => __( 'Just relabel', 'terra-firma' ),
							'hide'     => __( 'Hide', 'terra-firma' ),
							'optional' => __( 'Make optional', 'terra-firma' ),
							'required' => __( 'Make required', 'terra-firma' ),
						),
						'default' => 'keep',
					),
					array( 'key' => 'label', 'type' => 'text', 'label' => __( 'New label (optional)', 'terra-firma' ) ),
					array( 'key' => 'placeholder', 'type' => 'text', 'label' => __( 'New placeholder (optional)', 'terra-firma' ) ),
				),
			),

			array( 'key' => 's_info', 'type' => 'section', 'label' => __( 'Notes on the cart, checkout and thank-you pages', 'terra-firma' ) ),
			array(
				'key'     => 'info_blocks',
				'type'    => 'repeater',
				'label'   => __( 'Notes', 'terra-firma' ),
				'default' => array(),
				'fields'  => array(
					array(
						'key'     => 'where',
						'type'    => 'select',
						'label'   => __( 'Where', 'terra-firma' ),
						'options' => $this->places(),
						'default' => 'cart_top',
					),
					array( 'key' => 'content', 'type' => 'html', 'label' => __( 'Text (HTML allowed)', 'terra-firma' ) ),
				),
			),
		);
	}

	protected function card_note() {
		return __( 'Empty cart, coupon boxes, fields and notes apply to the classic (shortcode) cart and checkout; the minimum order, fee, coupon links and shipping rule work with both.', 'terra-firma' );
	}

	protected function hooks() {
		if ( $this->get( 'empty_cart', false ) ) {
			add_action( 'woocommerce_cart_actions', array( $this, 'empty_cart_button' ) );
			add_action( 'wp_loaded', array( $this, 'maybe_empty_cart' ), 20 );
		}
		if ( $this->get( 'hide_coupon_cart', false ) || $this->get( 'hide_coupon_checkout', false ) ) {
			add_filter( 'woocommerce_coupons_enabled', array( $this, 'coupons_enabled' ), 20 );
		}
		if ( $this->get( 'url_coupons', false ) ) {
			add_action( 'wp_loaded', array( $this, 'url_coupon' ), 30 );
			add_action( 'woocommerce_add_to_cart', array( $this, 'apply_pending_coupon' ), 20 );
		}
		if ( null !== $this->amount( 'min_amount' ) ) {
			// Runs on the cart, the classic checkout and the block checkout (the Store API turns these notices into errors).
			add_action( 'woocommerce_check_cart_items', array( $this, 'check_minimum' ) );
		}
		if ( '' !== $this->get( 'fee_name', '' ) && null !== $this->fee_value() ) {
			add_action( 'woocommerce_cart_calculate_fees', array( $this, 'add_fee' ) );
		}
		if ( $this->get( 'free_only', false ) ) {
			add_filter( 'woocommerce_package_rates', array( $this, 'free_only' ), 100 );
		}
		if ( $this->get( 'field_rules', array() ) ) {
			add_filter( 'woocommerce_checkout_fields', array( $this, 'checkout_fields' ), 20 );
			add_filter( 'woocommerce_enable_order_notes_field', array( $this, 'order_notes_enabled' ), 20 );
		}
		$hooks = $this->place_hooks();
		foreach ( (array) $this->get( 'info_blocks', array() ) as $block ) {
			if ( empty( $block['where'] ) || empty( $hooks[ $block['where'] ] ) || '' === trim( (string) ( $block['content'] ?? '' ) ) ) {
				continue;
			}
			$content = (string) $block['content'];
			$where   = $block['where'];
			add_action(
				$hooks[ $where ][0],
				function () use ( $content, $where ) {
					echo '<div class="tf-store-note tf-store-note-' . esc_attr( $where ) . '">' . wpautop( wp_kses_post( $content ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- kses'd.
				},
				$hooks[ $where ][1]
			);
		}
	}

	/* ---------------- Empty cart ---------------- */

	public function empty_cart_button() {
		$url     = wp_nonce_url( add_query_arg( 'tf_empty_cart', '1', wc_get_cart_url() ), 'tf-empty-cart' );
		$confirm = $this->get( 'empty_cart_confirm', true )
			? ' onclick="return confirm(' . esc_attr( wp_json_encode( __( 'Remove everything from your cart?', 'terra-firma' ) ) ) . ')"'
			: '';
		echo '<a class="button tf-empty-cart" href="' . esc_url( $url ) . '"' . $confirm . '>' . esc_html( (string) $this->get( 'empty_cart_text', __( 'Empty cart', 'terra-firma' ) ) ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput -- $confirm is escaped above.
	}

	public function maybe_empty_cart() {
		if ( empty( $_GET['tf_empty_cart'] ) || ! isset( $_GET['_wpnonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'tf-empty-cart' ) || ! WC()->cart ) {
			return;
		}
		WC()->cart->empty_cart();
		wc_add_notice( __( 'Your cart is now empty.', 'terra-firma' ), 'notice' );
		wp_safe_redirect( wc_get_cart_url() );
		exit;
	}

	public function coupons_enabled( $enabled ) {
		if ( ! $enabled || is_admin() ) {
			return $enabled;
		}
		if ( $this->get( 'hide_coupon_cart', false ) && is_cart() ) {
			return false;
		}
		if ( $this->get( 'hide_coupon_checkout', false ) && is_checkout() && ! is_wc_endpoint_url() ) {
			return false;
		}
		return $enabled;
	}

	/* ---------------- Coupon links ---------------- */

	public function url_coupon() {
		$key = (string) $this->get( 'url_coupon_key', 'coupon' );
		$key = '' !== $key ? $key : 'coupon';
		// phpcs:ignore WordPress.Security.NonceVerification -- a public share link; applying a valid coupon is harmless.
		if ( is_admin() || wp_doing_ajax() || empty( $_GET[ $key ] ) || ! function_exists( 'WC' ) || ! WC()->session ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification
		$code = wc_format_coupon_code( sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) );
		if ( '' === $code ) {
			return;
		}
		if ( ! WC()->session->has_session() ) {
			WC()->session->set_customer_session_cookie( true );
		}
		if ( WC()->cart && ! WC()->cart->is_empty() ) {
			if ( ! WC()->cart->has_discount( $code ) ) {
				WC()->cart->apply_coupon( $code );
			}
		} else {
			$coupon = new WC_Coupon( $code );
			if ( $coupon->get_id() ) {
				WC()->session->set( 'tf_pending_coupon', $code );
				/* translators: %s: coupon code */
				wc_add_notice( sprintf( __( 'Coupon “%s” will be applied when you add something to your cart.', 'terra-firma' ), esc_html( $code ) ), 'notice' );
			} else {
				/* translators: %s: coupon code */
				wc_add_notice( sprintf( __( 'Coupon “%s” doesn’t exist.', 'terra-firma' ), esc_html( $code ) ), 'error' );
			}
		}
		wp_safe_redirect( remove_query_arg( $key ) );
		exit;
	}

	public function apply_pending_coupon() {
		if ( ! WC()->session || ! WC()->cart ) {
			return;
		}
		$code = WC()->session->get( 'tf_pending_coupon' );
		if ( $code ) {
			WC()->session->set( 'tf_pending_coupon', null );
			if ( ! WC()->cart->has_discount( $code ) ) {
				WC()->cart->apply_coupon( $code );
			}
		}
	}

	/* ---------------- Minimum order ---------------- */

	/** array( minimum, current ) or null when the cart is fine. */
	private function short_of_minimum() {
		$min = $this->amount( 'min_amount' );
		if ( null === $min || ! WC()->cart || WC()->cart->is_empty() ) {
			return null;
		}
		$total = (float) WC()->cart->get_displayed_subtotal();
		if ( WC()->cart->display_prices_including_tax() ) {
			$total -= (float) WC()->cart->get_discount_tax();
		}
		$total -= (float) WC()->cart->get_discount_total();
		return $total < $min ? array( $min, max( 0, $total ) ) : null;
	}

	private function minimum_message( $short ) {
		$msg = (string) $this->get( 'min_message', '' );
		$msg = '' !== $msg ? $msg : __( 'Orders need to be at least {min}.', 'terra-firma' );
		return strtr(
			esc_html( $msg ),
			array(
				'{min}'   => wc_price( $short[0] ),
				'{total}' => wc_price( $short[1] ),
				'{left}'  => wc_price( $short[0] - $short[1] ),
			)
		);
	}

	public function check_minimum() {
		$short = $this->short_of_minimum();
		if ( $short ) {
			wc_add_notice( $this->minimum_message( $short ), 'error' );
		}
	}

	/* ---------------- Fee ---------------- */

	/** array( value, is_percent ) or null. */
	private function fee_value() {
		$raw = trim( (string) $this->get( 'fee_amount', '' ) );
		if ( '' === $raw ) {
			return null;
		}
		$pct = '%' === substr( $raw, -1 );
		$num = trim( rtrim( $raw, '%' ) );
		$num = function_exists( 'wc_format_decimal' ) ? wc_format_decimal( $num ) : $num;
		return is_numeric( $num ) && (float) $num > 0 ? array( (float) $num, $pct ) : null;
	}

	public function add_fee( $cart ) {
		if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
			return;
		}
		$fee = $this->fee_value();
		if ( ! $fee || $cart->is_empty() ) {
			return;
		}
		$base  = (float) $cart->get_cart_contents_total();
		$below = $this->amount( 'fee_below' );
		if ( null !== $below && (float) $cart->get_subtotal() >= $below ) {
			return;
		}
		$amount = $fee[1] ? round( $base * $fee[0] / 100, wc_get_price_decimals() ) : $fee[0];
		if ( $amount > 0 ) {
			$cart->add_fee( (string) $this->get( 'fee_name', '' ), $amount, (bool) $this->get( 'fee_taxable', false ) );
		}
	}

	/* ---------------- Shipping ---------------- */

	public function free_only( $rates ) {
		$free = array();
		foreach ( $rates as $id => $rate ) {
			if ( 'free_shipping' === $rate->get_method_id() ) {
				$free[ $id ] = $rate;
			}
		}
		if ( ! $free ) {
			return $rates;
		}
		if ( $this->get( 'free_keep_pickup', true ) ) {
			foreach ( $rates as $id => $rate ) {
				if ( in_array( $rate->get_method_id(), array( 'local_pickup', 'pickup_location' ), true ) ) {
					$free[ $id ] = $rate;
				}
			}
		}
		return $free;
	}

	/* ---------------- Checkout fields ---------------- */

	public function checkout_fields( $fields ) {
		foreach ( (array) $this->get( 'field_rules', array() ) as $rule ) {
			$key = isset( $rule['field'] ) ? $rule['field'] : '';
			if ( '' === $key ) {
				continue;
			}
			$group = 'order_comments' === $key ? 'order' : strtok( $key, '_' );
			if ( ! isset( $fields[ $group ][ $key ] ) ) {
				continue;
			}
			switch ( $rule['action'] ?? 'keep' ) {
				case 'hide':
					unset( $fields[ $group ][ $key ] );
					continue 2;
				case 'optional':
					$fields[ $group ][ $key ]['required'] = false;
					break;
				case 'required':
					$fields[ $group ][ $key ]['required'] = true;
					break;
			}
			if ( '' !== (string) ( $rule['label'] ?? '' ) ) {
				$fields[ $group ][ $key ]['label'] = $rule['label'];
			}
			if ( '' !== (string) ( $rule['placeholder'] ?? '' ) ) {
				$fields[ $group ][ $key ]['placeholder'] = $rule['placeholder'];
			}
		}
		return $fields;
	}

	public function order_notes_enabled( $enabled ) {
		foreach ( (array) $this->get( 'field_rules', array() ) as $rule ) {
			if ( 'order_comments' === ( $rule['field'] ?? '' ) && 'hide' === ( $rule['action'] ?? '' ) ) {
				return false;
			}
		}
		return $enabled;
	}
}

return new TF_Mod_Store_Checkout();

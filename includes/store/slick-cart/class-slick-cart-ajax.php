<?php
defined( 'ABSPATH' ) || exit;

/**
 * Lightweight endpoints on WooCommerce's own ?wc-ajax= router (faster than admin-ajax).
 *
 *  slick_cart_get     – current drawer HTML + count (also hands out a fresh nonce, so cached pages work)
 *  slick_cart_add     – add to cart from a single-product form or an upsell button
 *  slick_cart_update  – change a line's quantity (0 removes it)
 *  slick_cart_coupon  – apply or remove a coupon
 */
class Slick_Cart_Ajax {

	/** Set when anything is added during this request. */
	private $added = false;

	public function __construct() {
		foreach ( array( 'get', 'add', 'update', 'coupon' ) as $a ) {
			add_action( 'wc_ajax_slick_cart_' . $a, array( $this, $a ) );
		}

		// For our add endpoint, WooCommerce's own form handler (on wp_loaded) does the actual
		// adding, so product add-ons, grouped products and validation hooks all keep working.
		// We just stop it from redirecting.
		if ( isset( $_GET['wc-ajax'] ) && 'slick_cart_add' === $_GET['wc-ajax'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			add_action( 'woocommerce_add_to_cart', function () {
				$this->added = true;
			} );
			add_filter( 'woocommerce_add_to_cart_redirect', '__return_false', PHP_INT_MAX );
			add_filter( 'pre_option_woocommerce_cart_redirect_after_add', function () {
				return 'no';
			} );
		}
	}

	private function verify() {
		if ( ! check_ajax_referer( 'slick-cart', 'nonce', false ) ) {
			wp_send_json_error( array_merge( Slick_Cart_Renderer::payload(), array( 'message' => __( 'Your session refreshed. Please try again.', 'terra-firma' ) ) ), 403 );
		}
	}

	/** Collect & clear WooCommerce notices so they don't pop up on the next page load. */
	private function take_notices( $type = 'error' ) {
		$messages = array();
		foreach ( wc_get_notices( $type ) as $n ) {
			$messages[] = html_entity_decode( wp_strip_all_tags( is_array( $n ) ? $n['notice'] : $n ), ENT_QUOTES, 'UTF-8' );
		}
		wc_clear_notices();
		return implode( ' ', $messages );
	}

	private function respond( $message = '', $ok = true ) {
		$data            = Slick_Cart_Renderer::payload();
		$data['message'] = $message;
		$ok ? wp_send_json_success( $data ) : wp_send_json_error( $data );
	}

	public function get() {
		$this->respond();
	}

	public function add() {
		// Upsell buttons send only product_id: add those directly.
		// phpcs:disable WordPress.Security.NonceVerification
		if ( empty( $_REQUEST['add-to-cart'] ) && ! empty( $_POST['product_id'] ) ) {
			$pid = absint( $_POST['product_id'] );
			$qty = isset( $_POST['quantity'] ) ? wc_stock_amount( wp_unslash( $_POST['quantity'] ) ) : 1;
			if ( apply_filters( 'woocommerce_add_to_cart_validation', true, $pid, $qty ) ) {
				WC()->cart->add_to_cart( $pid, max( 1, $qty ) );
			}
		}
		// phpcs:enable

		$error = $this->take_notices( 'error' );
		$added = $this->added;

		if ( $added ) {
			do_action( 'slick_cart_added' );
		} elseif ( '' === $error ) {
			$error = __( 'That product couldn’t be added. Please choose your options and try again.', 'terra-firma' );
		}
		$this->respond( $added ? '' : $error, $added );
	}

	public function update() {
		$this->verify();
		$key = isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';
		$qty = isset( $_POST['qty'] ) ? wc_stock_amount( wp_unslash( $_POST['qty'] ) ) : 0;
		$item = WC()->cart->get_cart_item( $key );

		if ( ! $item ) {
			$this->respond( __( 'That item is no longer in your cart.', 'terra-firma' ), false );
		}

		if ( $qty <= 0 ) {
			WC()->cart->remove_cart_item( $key );
		} else {
			$product = $item['data'];
			$max     = $product->get_max_purchase_quantity();
			if ( $max > 0 && $qty > $max ) {
				$qty = $max;
				/* translators: %d: quantity available */
				wc_add_notice( sprintf( __( 'Only %d available.', 'terra-firma' ), $max ), 'error' );
			}
			if ( apply_filters( 'woocommerce_update_cart_validation', true, $key, $item, $qty ) ) {
				WC()->cart->set_quantity( $key, $qty, true );
			}
		}
		$this->respond( $this->take_notices( 'error' ) );
	}

	public function coupon() {
		$this->verify();
		$code   = isset( $_POST['code'] ) ? wc_format_coupon_code( wp_unslash( $_POST['code'] ) ) : '';
		$remove = ! empty( $_POST['remove'] );

		if ( ! $code ) {
			$this->respond( __( 'Please enter a code.', 'terra-firma' ), false );
		}
		if ( $remove ) {
			WC()->cart->remove_coupon( $code );
			wc_clear_notices();
			$this->respond();
		}
		$ok    = WC()->cart->apply_coupon( $code );
		$error = $this->take_notices( 'error' );
		$this->respond( $ok ? '' : $error, (bool) $ok );
	}
}

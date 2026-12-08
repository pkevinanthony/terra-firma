<?php
/**
 * Slick Cart: pay with a Gravity Forms form instead of WooCommerce's checkout.
 *
 * WooCommerce keeps the products, cart and orders. The checkout page shows an
 * order summary and the chosen Gravity Forms form, which takes the payment
 * (Stripe, Square, PayPal…). Then:
 *
 * - The amount charged always comes from the cart on the server (the
 *   gform_product_info filter), so it can't be changed in the browser.
 * - The cart is saved with the entry, and when the payment completes a
 *   WooCommerce order is created from it and marked paid. Simple License
 *   Server (if active) then issues the license keys as for any order.
 * - A hidden field named "billing" is set to "yearly" when every item is a
 *   yearly license (Simple License Server), otherwise "once". Use it in the
 *   form's payment feeds: a yearly Stripe subscription when it is "yearly",
 *   a one-time payment when it is "once". The subscription is stored on the
 *   order, so each yearly charge renews the keys.
 */

defined( 'ABSPATH' ) || exit;

class Slick_GF_Checkout {

	const ENTRY_CART  = 'tf_cart';
	const ENTRY_ORDER = 'tf_wc_order';

	/** @var array|null Cart snapshot for this request. */
	private static $snap = null;

	public static function form_id() {
		return (int) TF_Settings::get_value( 'slick_cart', 'gf_form', 0 );
	}

	public static function active() {
		return 'gravityforms' === TF_Settings::get_value( 'slick_cart', 'checkout_mode', 'woocommerce' ) && self::form_id() && class_exists( 'GFAPI' ) && function_exists( 'WC' );
	}

	public static function init() {
		if ( ! self::active() ) {
			return;
		}
		add_filter( 'the_content', array( __CLASS__, 'checkout_page' ), 999 );
		add_filter( 'woocommerce_checkout_redirect_empty_cart', '__return_true' );
		$f = self::form_id();
		add_filter( 'gform_product_info_' . $f, array( __CLASS__, 'product_info' ), 20, 3 );
		add_filter( 'gform_pre_render_' . $f, array( __CLASS__, 'show_total' ) );
		add_filter( 'gform_pre_validation_' . $f, array( __CLASS__, 'show_total' ) );
		add_filter( 'gform_pre_submission_' . $f, array( __CLASS__, 'set_billing' ) );
		add_filter( 'gform_field_value_billing', array( __CLASS__, 'billing_value' ) );
		add_filter( 'gform_field_value_license_key', array( __CLASS__, 'renew_value' ) );
		add_filter( 'gform_validation_' . $f, array( __CLASS__, 'validate' ) );
		add_action( 'gform_entry_created', array( __CLASS__, 'save_cart' ), 10, 2 );
		add_filter( 'gform_entry_post_save', array( __CLASS__, 'free_order' ), 20, 2 );
		add_action( 'gform_post_payment_completed', array( __CLASS__, 'on_payment' ), 5, 2 );
		add_action( 'gform_post_subscription_started', array( __CLASS__, 'on_subscription' ), 5, 2 );
		add_action( 'gform_after_submission_' . $f, array( __CLASS__, 'after_submission' ), 5, 2 );
		add_filter( 'gform_confirmation_' . $f, array( __CLASS__, 'confirmation' ), 20, 4 );
	}

	/* ------------------------------------------------------------------ */
	/* The cart                                                            */
	/* ------------------------------------------------------------------ */

	private static function cart() {
		if ( function_exists( 'wc_load_cart' ) && ( ! WC()->cart ) ) {
			wc_load_cart();
		}
		return WC()->cart;
	}

	/** The cart as a plain list: items (ids, quantity, line prices), coupons and totals. */
	public static function snapshot() {
		if ( null !== self::$snap ) {
			return self::$snap;
		}
		$cart = self::cart();
		$snap = array( 'items' => array(), 'coupons' => array(), 'discount' => 0.0, 'shipping' => 0.0, 'tax' => 0.0, 'total' => 0.0, 'yearly' => false, 'currency' => get_woocommerce_currency() );
		if ( ! $cart || $cart->is_empty() ) {
			return self::$snap = $snap;
		}
		$cart->calculate_totals();
		$yearly = true;
		foreach ( $cart->get_cart() as $line ) {
			$p = $line['data'];
			$snap['items'][] = array(
				'product_id'   => (int) $line['product_id'],
				'variation_id' => (int) ( $line['variation_id'] ?? 0 ),
				'variation'    => (array) ( $line['variation'] ?? array() ),
				'quantity'     => (int) $line['quantity'],
				'name'         => $p ? wp_strip_all_tags( $p->get_name() ) : '',
				'subtotal'     => (float) $line['line_subtotal'],
			);
			$yearly = $yearly && 'year' === self::license_term( (int) $line['product_id'], (int) ( $line['variation_id'] ?? 0 ) );
		}
		$snap['coupons']  = array_values( $cart->get_applied_coupons() );
		$snap['discount'] = (float) $cart->get_discount_total();
		$snap['shipping'] = (float) $cart->get_shipping_total();
		$snap['tax']      = (float) $cart->get_total_tax();
		$snap['total']    = (float) $cart->get_total( 'edit' );
		$snap['yearly']   = $yearly && $snap['items'];
		return self::$snap = $snap;
	}

	/** "year", "lifetime"… for a product sold as a Simple License Server key, or "" for anything else. */
	private static function license_term( $product_id, $variation_id ) {
		if ( ! class_exists( 'SLS_DB' ) ) {
			return '';
		}
		$raw = $variation_id ? (string) get_post_meta( $variation_id, '_sls_license', true ) : '';
		$raw = '' !== $raw ? $raw : (string) get_post_meta( $product_id, '_sls_license', true );
		if ( false === strpos( $raw, '|' ) ) {
			return '';
		}
		list( $pid, $plan ) = explode( '|', $raw, 2 );
		$product = SLS_DB::product( (int) $pid );
		$plan    = $product ? SLS_DB::plan( $product, $plan ) : null;
		return $plan ? (string) $plan['term'] : '';
	}

	/* ------------------------------------------------------------------ */
	/* Checkout page                                                       */
	/* ------------------------------------------------------------------ */

	public static function checkout_page( $content ) {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_wc_endpoint_url() || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$snap = self::snapshot();
		if ( ! $snap['items'] ) {
			return '<p class="sc-gf-empty">' . esc_html__( 'Your cart is empty.', 'terra-firma' ) . ' <a href="' . esc_url( wc_get_page_permalink( 'shop' ) ) . '">' . esc_html__( 'Continue shopping', 'terra-firma' ) . '</a></p>';
		}
		ob_start();
		?>
		<div class="sc-gf-checkout">
			<section class="sc-gf-summary" aria-label="<?php esc_attr_e( 'Order summary', 'terra-firma' ); ?>">
				<h2><?php esc_html_e( 'Order summary', 'terra-firma' ); ?></h2>
				<table>
					<?php foreach ( $snap['items'] as $it ) : ?>
						<tr><td><?php echo esc_html( $it['name'] ); ?><?php echo $it['quantity'] > 1 ? ' &times; ' . (int) $it['quantity'] : ''; ?></td><td><?php echo wp_kses_post( wc_price( $it['subtotal'] ) ); ?></td></tr>
					<?php endforeach; ?>
					<?php if ( $snap['discount'] > 0 ) : ?>
						<tr><td><?php echo esc_html( __( 'Discount', 'terra-firma' ) . ( $snap['coupons'] ? ' (' . implode( ', ', $snap['coupons'] ) . ')' : '' ) ); ?></td><td>&minus;<?php echo wp_kses_post( wc_price( $snap['discount'] ) ); ?></td></tr>
					<?php endif; ?>
					<?php if ( $snap['shipping'] > 0 ) : ?>
						<tr><td><?php esc_html_e( 'Shipping', 'terra-firma' ); ?></td><td><?php echo wp_kses_post( wc_price( $snap['shipping'] ) ); ?></td></tr>
					<?php endif; ?>
					<?php if ( $snap['tax'] > 0 ) : ?>
						<tr><td><?php esc_html_e( 'Tax', 'terra-firma' ); ?></td><td><?php echo wp_kses_post( wc_price( $snap['tax'] ) ); ?></td></tr>
					<?php endif; ?>
					<tr class="sc-gf-total"><th><?php esc_html_e( 'Total', 'terra-firma' ); ?></th><th><?php echo wp_kses_post( wc_price( $snap['total'] ) ); ?><?php echo $snap['yearly'] ? ' <small>' . esc_html__( 'per year', 'terra-firma' ) . '</small>' : ''; ?></th></tr>
				</table>
				<?php if ( $snap['yearly'] ) : ?>
					<p class="sc-gf-note"><?php esc_html_e( 'Renews automatically each year. Cancel any time; your license keeps working until the end of the year you’ve paid for.', 'terra-firma' ); ?></p>
				<?php endif; ?>
			</section>
			<section class="sc-gf-form">
				<?php echo do_shortcode( '[gravityform id="' . (int) self::form_id() . '" title="false" description="false" ajax="true"]' ); // phpcs:ignore WordPress.Security.EscapeOutput -- Gravity Forms output. ?>
			</section>
		</div>
		<style>
			.sc-gf-checkout{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.3fr);gap:32px;align-items:start}
			.sc-gf-summary{border:1px solid rgba(0,0,0,.12);border-radius:12px;padding:20px 22px;position:sticky;top:24px}
			.sc-gf-summary h2{margin:0 0 12px;font-size:1.15em}
			.sc-gf-summary table{width:100%;border-collapse:collapse;margin:0}
			.sc-gf-summary td,.sc-gf-summary th{padding:8px 0;border-top:1px solid rgba(0,0,0,.08);text-align:left;vertical-align:top}
			.sc-gf-summary td:last-child,.sc-gf-summary th:last-child{text-align:right;white-space:nowrap}
			.sc-gf-total th{font-size:1.1em;border-top:2px solid rgba(0,0,0,.2)}
			.sc-gf-note{font-size:.9em;opacity:.8;margin:12px 0 0}
			@media (max-width:820px){.sc-gf-checkout{grid-template-columns:1fr}.sc-gf-summary{position:static}}
		</style>
		<?php
		return (string) ob_get_clean();
	}

	/* ------------------------------------------------------------------ */
	/* The form                                                            */
	/* ------------------------------------------------------------------ */

	/** What Gravity Forms charges: the cart's lines, discount, shipping and tax — never what the browser sent. */
	public static function product_info( $info, $form, $entry ) {
		$snap = ! empty( $entry['id'] ) && function_exists( 'gform_get_meta' ) && gform_get_meta( $entry['id'], self::ENTRY_CART ) ? gform_get_meta( $entry['id'], self::ENTRY_CART ) : self::snapshot();
		$products = array();
		foreach ( (array) $snap['items'] as $i => $it ) {
			$products[ 'tf' . $i ] = array( 'name' => $it['name'], 'price' => self::money( $it['subtotal'] / max( 1, $it['quantity'] ) ), 'quantity' => (int) $it['quantity'], 'options' => array() );
		}
		if ( $snap['discount'] > 0 ) {
			$products['tf_discount'] = array( 'name' => __( 'Discount', 'terra-firma' ), 'price' => self::money( -1 * $snap['discount'] ), 'quantity' => 1, 'options' => array() );
		}
		if ( $snap['tax'] > 0 ) {
			$products['tf_tax'] = array( 'name' => __( 'Tax', 'terra-firma' ), 'price' => self::money( $snap['tax'] ), 'quantity' => 1, 'options' => array() );
		}
		$info['products'] = $products;
		$info['shipping'] = $snap['shipping'] > 0 ? array( 'id' => 'tf_shipping', 'name' => __( 'Shipping', 'terra-firma' ), 'price' => (float) $snap['shipping'] ) : array( 'id' => '', 'name' => '', 'price' => 0 );
		return $info;
	}

	/** The form's own product price and Total show the cart's total (what's charged is set in product_info()). */
	public static function show_total( $form ) {
		$snap  = self::snapshot();
		$first = true;
		foreach ( (array) $form['fields'] as $field ) {
			if ( 'product' !== $field->type ) {
				continue;
			}
			if ( $first ) {
				$field->basePrice       = self::money( $snap['total'] );
				$field->disableQuantity = true;
				$field->label           = $snap['yearly'] ? __( 'Yearly total', 'terra-firma' ) : $field->label;
				$first                  = false;
			} else {
				$field->basePrice = self::money( 0 ); // Only one product field counts; the cart is the order.
			}
		}
		return $form;
	}

	private static function money( $amount ) {
		return class_exists( 'GFCommon' ) ? GFCommon::to_money( round( (float) $amount, 2 ), get_woocommerce_currency() ) : (string) round( (float) $amount, 2 );
	}

	public static function billing_value() {
		return self::snapshot()['yearly'] ? 'yearly' : 'once';
	}

	public static function renew_value( $value ) {
		if ( '' !== (string) $value ) {
			return $value;
		}
		return WC()->session ? (string) WC()->session->get( 'sls_renew_key' ) : '';
	}

	/** The "billing" field always says what the server decided, before any payment feed reads it. */
	public static function set_billing( $form ) {
		foreach ( (array) $form['fields'] as $field ) {
			if ( 'billing' === ( $field->inputName ?? '' ) || 'billing' === ( $field->adminLabel ?? '' ) ) {
				$_POST[ 'input_' . $field->id ] = self::billing_value(); // phpcs:ignore WordPress.Security.NonceVerification -- Gravity Forms handles the submission.
			}
		}
		return $form;
	}

	public static function validate( $result ) {
		if ( ! self::snapshot()['items'] ) {
			$result['is_valid'] = false;
			foreach ( $result['form']['fields'] as $field ) {
				if ( 'email' === $field->type ) {
					$field->failed_validation  = true;
					$field->validation_message = __( 'Your cart is empty — it may have timed out. Add your items again, then check out.', 'terra-firma' );
					break;
				}
			}
		}
		return $result;
	}

	/** Keep the cart with the entry: the order is made from this, even if payment finishes later. */
	public static function save_cart( $entry, $form ) {
		if ( (int) $form['id'] !== self::form_id() ) {
			return;
		}
		gform_update_meta( $entry['id'], self::ENTRY_CART, self::snapshot() );
		if ( is_user_logged_in() ) {
			gform_update_meta( $entry['id'], 'tf_user', get_current_user_id() );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Paid → WooCommerce order                                            */
	/* ------------------------------------------------------------------ */

	public static function on_payment( $entry, $action ) {
		self::make_order( $entry, (string) ( $action['transaction_id'] ?? '' ), '', (string) ( $action['payment_method'] ?? '' ) );
	}

	public static function on_subscription( $entry, $subscription ) {
		self::make_order( $entry, (string) ( $subscription['subscription_id'] ?? '' ), (string) ( $subscription['subscription_id'] ?? '' ), '' );
	}

	/** Nothing to pay (a 100% discount, a free item): no payment hook will come, so make the order now, before the confirmation. */
	public static function free_order( $entry, $form ) {
		if ( (int) $form['id'] === self::form_id() ) {
			$snap = gform_get_meta( $entry['id'], self::ENTRY_CART );
			if ( is_array( $snap ) && $snap['items'] && $snap['total'] <= 0 ) {
				self::make_order( $entry, '', '', '' );
			}
		}
		return $entry;
	}

	public static function after_submission( $entry, $form ) {
		$paid = in_array( strtolower( (string) rgar( $entry, 'payment_status' ) ), array( 'paid', 'active', 'approved' ), true ) || gform_get_meta( $entry['id'], self::ENTRY_ORDER );
		if ( $paid && self::cart() ) {
			self::cart()->empty_cart();
		}
	}

	/** Find the form's first field of a type. */
	private static function field_value( $form, $entry, $type ) {
		foreach ( (array) $form['fields'] as $f ) {
			if ( $type === $f->type ) {
				if ( 'name' === $type ) {
					return array( (string) rgar( $entry, $f->id . '.3' ), (string) rgar( $entry, $f->id . '.6' ) );
				}
				if ( 'address' === $type ) {
					return array( rgar( $entry, $f->id . '.1' ), rgar( $entry, $f->id . '.2' ), rgar( $entry, $f->id . '.3' ), rgar( $entry, $f->id . '.4' ), rgar( $entry, $f->id . '.5' ), rgar( $entry, $f->id . '.6' ) );
				}
				return (string) rgar( $entry, (string) $f->id );
			}
			if ( 'license_key' === $type && ( 'license_key' === ( $f->inputName ?? '' ) || 'license_key' === ( $f->adminLabel ?? '' ) ) ) {
				return (string) rgar( $entry, (string) $f->id );
			}
		}
		return null;
	}

	public static function make_order( $entry, $txn, $subscription_id, $method ) {
		if ( (int) rgar( $entry, 'form_id' ) !== self::form_id() ) {
			return 0;
		}
		$existing = (int) gform_get_meta( $entry['id'], self::ENTRY_ORDER );
		if ( $existing ) {
			return $existing;
		}
		$snap = gform_get_meta( $entry['id'], self::ENTRY_CART );
		if ( ! is_array( $snap ) || empty( $snap['items'] ) ) {
			return 0;
		}
		gform_update_meta( $entry['id'], self::ENTRY_ORDER, -1 ); // Claim it, so a second payment hook can't make a second order.
		$form  = GFAPI::get_form( $entry['form_id'] );
		$order = wc_create_order( array( 'customer_id' => (int) gform_get_meta( $entry['id'], 'tf_user' ) ) );
		if ( is_wp_error( $order ) ) {
			gform_delete_meta( $entry['id'], self::ENTRY_ORDER );
			return 0;
		}
		foreach ( $snap['items'] as $it ) {
			$product = wc_get_product( $it['variation_id'] ? $it['variation_id'] : $it['product_id'] );
			if ( $product ) {
				$order->add_product( $product, (int) $it['quantity'], array( 'variation' => (array) $it['variation'] ) );
			}
		}
		$email = (string) self::field_value( $form, $entry, 'email' );
		$name  = self::field_value( $form, $entry, 'name' );
		$addr  = self::field_value( $form, $entry, 'address' );
		$order->set_billing_email( $email );
		if ( is_array( $name ) ) {
			$order->set_billing_first_name( $name[0] );
			$order->set_billing_last_name( $name[1] );
		}
		if ( is_array( $addr ) ) {
			$order->set_billing_address_1( (string) $addr[0] );
			$order->set_billing_address_2( (string) $addr[1] );
			$order->set_billing_city( (string) $addr[2] );
			$order->set_billing_state( (string) $addr[3] );
			$order->set_billing_postcode( (string) $addr[4] );
			$country = (string) $addr[5];
			if ( $country && class_exists( 'GF_Fields' ) && method_exists( 'GF_Field_Address', 'get_country_code' ) ) {
				$code = ( new GF_Field_Address() )->get_country_code( $country );
				$country = $code ? $code : $country;
			}
			$order->set_billing_country( strlen( $country ) === 2 ? $country : '' );
		}
		foreach ( (array) $snap['coupons'] as $code ) {
			$order->apply_coupon( $code );
		}
		$order->calculate_totals();
		$order->set_payment_method( 'tf_gravityforms' );
		$order->set_payment_method_title( trim( 'Gravity Forms' . ( $method ? ' (' . $method . ')' : '' ) ) );
		$order->set_created_via( 'slick_cart_gravityforms' );
		$order->update_meta_data( '_tf_gf_entry', (int) $entry['id'] );
		if ( $subscription_id ) {
			$order->update_meta_data( '_sls_subscription_id', $subscription_id );
		}
		$renew = (string) self::field_value( $form, $entry, 'license_key' );
		if ( '' !== trim( $renew ) ) {
			$order->update_meta_data( '_sls_renew_key', strtoupper( trim( $renew ) ) );
		}
		$charged = (float) rgar( $entry, 'payment_amount' );
		/* translators: 1: entry id */
		$note = sprintf( __( 'Paid through Gravity Forms entry #%1$d.', 'terra-firma' ), (int) $entry['id'] ) . ( $subscription_id ? ' ' . __( 'Renews yearly as a Gravity Forms subscription:', 'terra-firma' ) . ' ' . $subscription_id : '' );
		if ( $charged > 0 && abs( $charged - (float) $order->get_total() ) > 0.01 ) {
			/* translators: 1: amount charged, 2: order total */
			$note .= ' ' . sprintf( __( 'Check the amounts: %1$s was charged but the order totals %2$s.', 'terra-firma' ), wc_price( $charged ), wc_price( $order->get_total() ) );
		}
		$order->add_order_note( $note );
		$order->save();
		gform_update_meta( $entry['id'], self::ENTRY_ORDER, $order->get_id() );
		if ( class_exists( 'GFAPI' ) && method_exists( 'GFAPI', 'add_note' ) ) {
			GFAPI::add_note( $entry['id'], 0, 'Slick Cart', sprintf( 'Created WooCommerce order #%d.', $order->get_id() ), 'slick_cart', 'success' );
		}
		$order->payment_complete( $txn ); // Processing or Completed; Simple License Server issues the keys here.
		return $order->get_id();
	}

	/** After a payment that finished on the spot, go to WooCommerce's thank-you page (with the keys). */
	public static function confirmation( $confirmation, $form, $entry, $ajax ) {
		$order_id = (int) gform_get_meta( $entry['id'], self::ENTRY_ORDER );
		$order    = $order_id > 0 ? wc_get_order( $order_id ) : null;
		if ( $order ) {
			return array( 'redirect' => $order->get_checkout_order_received_url() );
		}
		return $confirmation;
	}
}

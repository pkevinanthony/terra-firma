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
		return __( 'Smooth out the cart and checkout: an “Empty cart” button, coupons that apply from a link, a minimum order amount, a handling or small-order fee, free shipping that hides the other rates, your own notes on the cart, checkout and thank-you pages, checkout fields you can hide, relabel or make optional, per-product fees, minimum / maximum / multiple quantities, and coupons limited to certain roles.', 'terra-firma' );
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

			array( 'key' => 'product_fees', 'type' => 'checkbox', 'label' => __( 'Let products carry their own extra fee (set under Product data → General)', 'terra-firma' ), 'default' => false, 'description' => __( 'For deposits, setup or packaging fees. Added once per unit, or once per cart line.', 'terra-firma' ) ),

			array( 'key' => 's_qty', 'type' => 'section', 'label' => __( 'Quantities', 'terra-firma' ), 'description' => __( 'Defaults for every product. A product can override them under Product data → Inventory.', 'terra-firma' ) ),
			array( 'key' => 'qty_min', 'type' => 'number', 'label' => __( 'Minimum per product (0 = none)', 'terra-firma' ), 'default' => 0, 'min' => 0, 'max' => 100000 ),
			array( 'key' => 'qty_max', 'type' => 'number', 'label' => __( 'Maximum per product (0 = none)', 'terra-firma' ), 'default' => 0, 'min' => 0, 'max' => 100000 ),
			array( 'key' => 'qty_step', 'type' => 'number', 'label' => __( 'Sold in multiples of (1 = any amount)', 'terra-firma' ), 'default' => 1, 'min' => 1, 'max' => 10000 ),
			array( 'key' => 'qty_lifetime', 'type' => 'number', 'label' => __( 'Most one customer can ever buy of a product (0 = no limit)', 'terra-firma' ), 'default' => 0, 'min' => 0, 'max' => 100000, 'description' => __( 'Counts their earlier paid orders. Applies to logged-in customers and to the email used at checkout.', 'terra-firma' ) ),
			array( 'key' => 'qty_per_product', 'type' => 'checkbox', 'label' => __( 'Show min / max / multiple boxes on each product', 'terra-firma' ), 'default' => true ),

			array( 'key' => 's_coupon_roles', 'type' => 'section', 'label' => __( 'Coupons by role', 'terra-firma' ) ),
			array( 'key' => 'coupon_roles', 'type' => 'checkbox', 'label' => __( 'Add “Allowed roles” to coupons (Coupon → Usage restriction)', 'terra-firma' ), 'default' => false ),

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

			array( 'key' => 's_addr', 'type' => 'section', 'label' => __( 'Address formats', 'terra-firma' ), 'description' => __( 'How addresses are laid out in emails, invoices and the account area. Use | for a new line and {first_name} {last_name} {company} {address_1} {address_2} {city} {state} {postcode} {country}. Country “default” changes all others.', 'terra-firma' ) ),
			array(
				'key'     => 'address_formats',
				'type'    => 'repeater',
				'label'   => __( 'Formats', 'terra-firma' ),
				'default' => array(),
				'fields'  => array(
					array( 'key' => 'country', 'type' => 'text', 'label' => __( 'Country code', 'terra-firma' ), 'placeholder' => 'DE' ),
					array( 'key' => 'format', 'type' => 'text', 'label' => __( 'Format', 'terra-firma' ), 'placeholder' => '{company}|{first_name} {last_name}|{address_1}|{postcode} {city}|{country}' ),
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
		return __( 'Everything here works with both the block and the classic (shortcode) cart and checkout, except the checkout field changes, which apply to the classic checkout only.', 'terra-firma' );
	}

	protected function hooks() {
		if ( $this->get( 'empty_cart', false ) ) {
			add_action( 'woocommerce_cart_actions', array( $this, 'empty_cart_button' ) );
			add_action( 'wp_loaded', array( $this, 'maybe_empty_cart' ), 20 );
			add_filter( 'render_block_woocommerce/cart', array( $this, 'block_empty_cart' ), 20 );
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
		if ( $this->get( 'product_fees', false ) ) {
			add_action( 'woocommerce_product_options_pricing', array( $this, 'fee_fields' ), 40 );
			add_action( 'woocommerce_admin_process_product_object', array( $this, 'fee_save' ) );
			add_action( 'woocommerce_cart_calculate_fees', array( $this, 'product_fees' ), 20 );
		}
		if ( $this->get( 'qty_per_product', true ) ) {
			add_action( 'woocommerce_product_options_inventory_product_data', array( $this, 'qty_fields' ) );
			add_action( 'woocommerce_admin_process_product_object', array( $this, 'qty_save' ) );
		}
		add_filter( 'woocommerce_quantity_input_args', array( $this, 'qty_args' ), 20, 2 );
		add_filter( 'woocommerce_available_variation', array( $this, 'qty_variation' ), 20, 3 );
		add_action( 'woocommerce_check_cart_items', array( $this, 'qty_check' ) );
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'lifetime_checkout' ), 20, 2 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'lifetime_block_checkout' ), 20, 2 );
		add_filter( 'woocommerce_add_to_cart_validation', array( $this, 'qty_add_check' ), 20, 3 );
		add_filter( 'woocommerce_store_api_product_quantity_minimum', array( $this, 'qty_store_min' ), 20, 2 );
		add_filter( 'woocommerce_store_api_product_quantity_maximum', array( $this, 'qty_store_max' ), 20, 2 );
		add_filter( 'woocommerce_store_api_product_quantity_multiple_of', array( $this, 'qty_store_step' ), 20, 2 );
		if ( $this->get( 'coupon_roles', false ) ) {
			add_action( 'woocommerce_coupon_options_usage_restriction', array( $this, 'coupon_field' ), 20, 2 );
			add_action( 'woocommerce_coupon_options_save', array( $this, 'coupon_save' ), 20, 2 );
			add_filter( 'woocommerce_coupon_is_valid', array( $this, 'coupon_valid' ), 20, 2 );
		}
		if ( $this->get( 'address_formats', array() ) ) {
			add_filter( 'woocommerce_localisation_address_formats', array( $this, 'address_formats' ), 20 );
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
					echo $this->note_html( $where, $content ); // phpcs:ignore WordPress.Security.EscapeOutput -- kses'd.
				},
				$hooks[ $where ][1]
			);
			$this->block_notes[ $where ][] = $content;
		}
		if ( $this->block_notes ) {
			add_filter( 'render_block', array( $this, 'block_notes' ), 20, 2 );
		}
	}

	/* ---------------- Block cart and checkout ---------------- */

	/** Notes by place, for the block cart, checkout and order confirmation. */
	private $block_notes = array();

	/** Places already printed on this page (so a note never shows twice when both hooks fire). */
	private $printed = array();

	private function note_html( $where, $content ) {
		$this->printed[ $where ] = true;
		return '<div class="tf-store-note tf-store-note-' . esc_attr( $where ) . '">' . wpautop( wp_kses_post( $content ) ) . '</div>';
	}

	/**
	 * Notes in the block cart and checkout. Notes above or below the whole block are added to its HTML; notes inside it
	 * go in a template that a small script moves into place once the block has drawn itself (and again if it redraws).
	 */
	public function block_notes( $html, $block ) {
		$name   = isset( $block['blockName'] ) ? $block['blockName'] : '';
		$outer  = array(
			'woocommerce/cart'                        => array( 'cart_top', 'cart_bottom' ),
			'woocommerce/checkout'                    => array( 'checkout_top', '' ),
			'woocommerce/order-confirmation-status'   => array( 'thankyou', '' ),
		);
		if ( ! isset( $outer[ $name ] ) ) {
			return $html;
		}
		list( $top, $bottom ) = $outer[ $name ];
		$before = '';
		$after  = '';
		foreach ( array( $top => 'before', $bottom => 'after' ) as $where => $side ) {
			if ( '' === $where || empty( $this->block_notes[ $where ] ) || ! empty( $this->printed[ $where ] ) ) {
				continue;
			}
			$out = '';
			foreach ( $this->block_notes[ $where ] as $c ) {
				$out .= $this->note_html( $where, $c );
			}
			if ( 'before' === $side ) {
				$before .= $out;
			} else {
				$after .= $out;
			}
		}
		$inner = array(
			'woocommerce/cart'     => array(
				'cart_totals' => array( '.wp-block-woocommerce-cart-totals-block', 'prepend' ),
			),
			'woocommerce/checkout' => array(
				'checkout_pay'    => array( '.wp-block-woocommerce-checkout-payment-block', 'before' ),
				'checkout_button' => array( '.wp-block-woocommerce-checkout-actions-block', 'after' ),
			),
		);
		foreach ( isset( $inner[ $name ] ) ? $inner[ $name ] : array() as $where => $target ) {
			if ( empty( $this->block_notes[ $where ] ) ) {
				continue;
			}
			$out = '';
			foreach ( $this->block_notes[ $where ] as $c ) {
				$out .= $this->note_html( $where, $c );
			}
			$after .= $this->block_slot( $target[0], $target[1], $out );
		}
		return $before . $html . $after;
	}

	/** A hidden template plus the script that keeps it in place inside a block that React redraws. */
	private function block_slot( $selector, $how, $content ) {
		static $script = false;
		$out = '<template class="tf-block-slot" data-target="' . esc_attr( $selector ) . '" data-how="' . esc_attr( $how ) . '">' . $content . '</template>';
		if ( ! $script ) {
			$script = true;
			$out   .= <<<'JS'
<script>(function(){function place(){document.querySelectorAll('template.tf-block-slot').forEach(function(t){var el=document.querySelector(t.getAttribute('data-target'));if(!el){return;}var id=t.getAttribute('data-target')+t.getAttribute('data-how');var host=el.parentNode;if(host.querySelector('[data-tf-slot="'+id+'"]')){return;}var box=document.createElement('div');box.setAttribute('data-tf-slot',id);box.appendChild(t.content.cloneNode(true));var how=t.getAttribute('data-how');if(how==='before'){host.insertBefore(box,el);}else if(how==='after'){host.insertBefore(box,el.nextSibling);}else{el.insertBefore(box,el.firstChild);}});}var mo=new MutationObserver(place);function go(){place();mo.observe(document.body,{childList:true,subtree:true});}if(document.readyState==='loading'){document.addEventListener('DOMContentLoaded',go);}else{go();}})();</script>
JS;
		}
		return $out;
	}

	/** The Empty cart button in the block cart, under the list of items. */
	public function block_empty_cart( $html ) {
		ob_start();
		$this->empty_cart_button();
		$button = '<p class="tf-empty-cart-wrap" style="margin:0 0 1em">' . ob_get_clean() . '</p>';
		return $html . $this->block_slot( '.wp-block-woocommerce-cart-line-items-block', 'after', $button );
	}

	/** Guest lifetime limit on the block checkout (the email isn't known until the order is placed). */
	public function lifetime_block_checkout( $order, $request ) {
		if ( is_user_logged_in() || ! $order instanceof WC_Order || '' === $order->get_billing_email() ) {
			return;
		}
		$msg = $this->lifetime_problem( 0, sanitize_email( $order->get_billing_email() ) );
		if ( $msg && class_exists( '\\Automattic\\WooCommerce\\StoreApi\\Exceptions\\RouteException' ) ) {
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'tf_lifetime_limit', esc_html( $msg ), 400 );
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
		$amount = $fee[1] ? round( $base * $fee[0] / 100, wc_get_price_decimals() ) : (float) apply_filters( 'tf_currency_convert', $fee[0] );
		if ( $amount > 0 ) {
			$cart->add_fee( (string) $this->get( 'fee_name', '' ), $amount, (bool) $this->get( 'fee_taxable', false ) );
		}
	}

	/* ---------------- Product fees ---------------- */

	public function fee_fields() {
		woocommerce_wp_text_input(
			array(
				'id'          => '_tf_product_fee',
				'label'       => __( 'Extra fee', 'terra-firma' ) . ' (' . get_woocommerce_currency_symbol() . ')',
				'data_type'   => 'price',
				'desc_tip'    => true,
				'description' => __( 'Added to the cart as a separate fee when this product is bought (Terra Firma).', 'terra-firma' ),
			)
		);
		woocommerce_wp_text_input(
			array(
				'id'    => '_tf_product_fee_name',
				'label' => __( 'Fee name', 'terra-firma' ),
				'placeholder' => __( 'Setup fee', 'terra-firma' ),
			)
		);
		woocommerce_wp_checkbox(
			array(
				'id'          => '_tf_product_fee_once',
				'label'       => __( 'Charge once per order line', 'terra-firma' ),
				'description' => __( 'Instead of once per unit.', 'terra-firma' ),
			)
		);
	}

	public function fee_save( $product ) {
		// phpcs:disable WordPress.Security.NonceVerification -- WooCommerce checks the product form nonce.
		if ( ! isset( $_POST['_tf_product_fee'] ) ) {
			return;
		}
		$product->update_meta_data( '_tf_product_fee', wc_format_decimal( sanitize_text_field( wp_unslash( $_POST['_tf_product_fee'] ) ) ) );
		$product->update_meta_data( '_tf_product_fee_name', sanitize_text_field( wp_unslash( $_POST['_tf_product_fee_name'] ?? '' ) ) );
		$product->update_meta_data( '_tf_product_fee_once', ! empty( $_POST['_tf_product_fee_once'] ) ? 'yes' : 'no' );
		// phpcs:enable
	}

	public function product_fees( $cart ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		$fees = array();
		foreach ( $cart->get_cart() as $item ) {
			$id     = (int) $item['product_id'];
			$amount = (float) apply_filters( 'tf_currency_convert', (float) get_post_meta( $id, '_tf_product_fee', true ) );
			if ( $amount <= 0 ) {
				continue;
			}
			$name = (string) get_post_meta( $id, '_tf_product_fee_name', true );
			$name = '' !== $name ? $name : __( 'Fee', 'terra-firma' );
			/* translators: 1: fee name, 2: product name */
			$label = sprintf( __( '%1$s: %2$s', 'terra-firma' ), $name, get_the_title( $id ) );
			$total = 'yes' === get_post_meta( $id, '_tf_product_fee_once', true ) ? $amount : $amount * (int) $item['quantity'];
			$fees[ $label ] = ( $fees[ $label ] ?? 0 ) + $total;
		}
		foreach ( $fees as $label => $total ) {
			$cart->add_fee( $label, $total, false );
		}
	}

	/* ---------------- Quantities ---------------- */

	public function qty_fields() {
		echo '<div class="options_group">';
		foreach ( array(
			'_tf_qty_min'  => __( 'Minimum quantity', 'terra-firma' ),
			'_tf_qty_max'  => __( 'Maximum quantity', 'terra-firma' ),
			'_tf_qty_step' => __( 'Sold in multiples of', 'terra-firma' ),
			'_tf_qty_life' => __( 'Most per customer, ever', 'terra-firma' ),
		) as $key => $label ) {
			woocommerce_wp_text_input(
				array(
					'id'                => $key,
					'label'             => $label,
					'type'              => 'number',
					'placeholder'       => __( 'Store default', 'terra-firma' ),
					'custom_attributes' => array( 'min' => '0', 'step' => '1' ),
				)
			);
		}
		echo '</div>';
	}

	public function qty_save( $product ) {
		// phpcs:disable WordPress.Security.NonceVerification -- WooCommerce checks the product form nonce.
		foreach ( array( '_tf_qty_min', '_tf_qty_max', '_tf_qty_step', '_tf_qty_life' ) as $key ) {
			if ( isset( $_POST[ $key ] ) ) {
				$v = sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
				$product->update_meta_data( $key, '' === $v ? '' : (string) absint( $v ) );
			}
		}
		// phpcs:enable
	}

	/** array( min, max, step ) for a product (0 = no limit). */
	private function qty_rules( $product ) {
		$rules = array( (int) $this->get( 'qty_min', 0 ), (int) $this->get( 'qty_max', 0 ), max( 1, (int) $this->get( 'qty_step', 1 ) ) );
		if ( ! $product instanceof WC_Product ) {
			return $rules;
		}
		$id = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
		foreach ( array( '_tf_qty_min', '_tf_qty_max', '_tf_qty_step' ) as $i => $key ) {
			$v = get_post_meta( $id, $key, true );
			if ( '' !== (string) $v ) {
				$rules[ $i ] = 2 === $i ? max( 1, (int) $v ) : (int) $v;
			}
		}
		if ( $product->is_sold_individually() ) {
			return array( 0, 1, 1 );
		}
		return $rules;
	}

	public function qty_args( $args, $product ) {
		list( $min, $max, $step ) = $this->qty_rules( $product );
		if ( $min > 0 && ! is_cart() ) {
			$args['min_value']   = $min;
			$args['input_value'] = max( (int) ( $args['input_value'] ?? 1 ), $min );
		}
		if ( $max > 0 ) {
			$stock_max        = (int) ( $args['max_value'] ?? -1 );
			$args['max_value'] = $stock_max > 0 ? min( $stock_max, $max ) : $max;
		}
		if ( $step > 1 ) {
			$args['step'] = $step;
			if ( $min <= 0 && ! is_cart() ) {
				$args['min_value']   = $step;
				$args['input_value'] = max( (int) ( $args['input_value'] ?? 1 ), $step );
			}
		}
		return $args;
	}

	public function qty_variation( $data, $parent, $variation ) {
		list( $min, $max, $step ) = $this->qty_rules( $variation );
		if ( $min > 0 ) {
			$data['min_qty'] = $min;
		} elseif ( $step > 1 ) {
			$data['min_qty'] = $step;
		}
		if ( $max > 0 ) {
			$data['max_qty'] = '' !== (string) ( $data['max_qty'] ?? '' ) && (int) $data['max_qty'] > 0 ? min( (int) $data['max_qty'], $max ) : $max;
		}
		return $data;
	}

	/** Error message for a quantity, or ''. */
	private function qty_problem( $product, $qty ) {
		list( $min, $max, $step ) = $this->qty_rules( $product );
		$name = $product->get_name();
		if ( $min > 0 && $qty < $min ) {
			/* translators: 1: product, 2: number */
			return sprintf( __( '%1$s needs a quantity of at least %2$d.', 'terra-firma' ), $name, $min );
		}
		if ( $max > 0 && $qty > $max ) {
			/* translators: 1: product, 2: number */
			return sprintf( __( 'You can buy at most %2$d of %1$s.', 'terra-firma' ), $name, $max );
		}
		if ( $step > 1 && 0 !== $qty % $step ) {
			/* translators: 1: product, 2: number */
			return sprintf( __( '%1$s is sold in multiples of %2$d.', 'terra-firma' ), $name, $step );
		}
		return '';
	}

	private function lifetime_limit( $product ) {
		$id = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
		$v  = get_post_meta( $id, '_tf_qty_life', true );
		return '' !== (string) $v ? (int) $v : (int) $this->get( 'qty_lifetime', 0 );
	}

	/** Units of a product (by parent ID) already bought by a customer or email. */
	private function bought( $product_id, $customer_id, $email = '' ) {
		static $cache = array();
		$key = $product_id . '|' . $customer_id . '|' . $email;
		if ( isset( $cache[ $key ] ) ) {
			return $cache[ $key ];
		}
		$args = array(
			'status'  => wc_get_is_paid_statuses(),
			'limit'   => 200,
			'orderby' => 'ID',
			'order'   => 'ASC',
			'type'    => 'shop_order',
		);
		if ( $customer_id ) {
			$args['customer_id'] = $customer_id;
		} elseif ( $email ) {
			$args['billing_email'] = $email;
		} else {
			return 0;
		}
		$n    = 0;
		$page = 1;
		do {
			$args['page'] = $page++;
			$orders       = wc_get_orders( $args );
			foreach ( $orders as $o ) {
				foreach ( $o->get_items() as $item ) {
					if ( (int) $item->get_product_id() === (int) $product_id ) {
						$n += (int) $item->get_quantity() - abs( (int) $o->get_qty_refunded_for_item( $item->get_id() ) );
					}
				}
			}
		} while ( count( $orders ) === 200 ); // Every past order, 200 at a time.
		$cache[ $key ] = $n;
		return $n;
	}

	/** Lifetime-limit message for cart items, or ''. */
	private function lifetime_problem( $customer_id, $email = '' ) {
		$per = array();
		foreach ( WC()->cart->get_cart() as $item ) {
			$per[ (int) $item['product_id'] ] = ( $per[ (int) $item['product_id'] ] ?? 0 ) + (int) $item['quantity'];
		}
		foreach ( $per as $pid => $qty ) {
			$p     = wc_get_product( $pid );
			$limit = $p ? $this->lifetime_limit( $p ) : 0;
			if ( $limit > 0 ) {
				$left = max( 0, $limit - $this->bought( $pid, $customer_id, $email ) );
				if ( $qty > $left ) {
					return $left
						/* translators: 1: product, 2: number */
						? sprintf( __( 'You can buy %2$d more of %1$s.', 'terra-firma' ), $p->get_name(), $left )
						/* translators: %s: product */
						: sprintf( __( 'You’ve already bought the most of %s that one customer can.', 'terra-firma' ), $p->get_name() );
				}
			}
		}
		return '';
	}

	public function lifetime_checkout( $data, $errors ) {
		if ( is_user_logged_in() || empty( $data['billing_email'] ) ) {
			return;
		}
		$msg = $this->lifetime_problem( 0, sanitize_email( $data['billing_email'] ) );
		if ( $msg ) {
			$errors->add( 'tf_lifetime', esc_html( $msg ) );
		}
	}

	public function qty_check() {
		if ( ! WC()->cart ) {
			return;
		}
		if ( is_user_logged_in() ) {
			$msg = $this->lifetime_problem( get_current_user_id() );
			if ( $msg ) {
				wc_add_notice( esc_html( $msg ), 'error' );
			}
		}
		foreach ( WC()->cart->get_cart() as $item ) {
			if ( ! $item['data'] instanceof WC_Product ) {
				continue;
			}
			$msg = $this->qty_problem( $item['data'], (int) $item['quantity'] );
			if ( $msg ) {
				wc_add_notice( esc_html( $msg ), 'error' );
			}
		}
	}

	public function qty_add_check( $passed, $product_id, $qty ) {
		if ( ! $passed || ! WC()->cart ) {
			return $passed;
		}
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return $passed;
		}
		list( , $max ) = $this->qty_rules( $product );
		if ( $max <= 0 ) {
			return $passed;
		}
		$in_cart = 0;
		foreach ( WC()->cart->get_cart() as $item ) {
			if ( (int) $item['product_id'] === (int) $product_id ) {
				$in_cart += (int) $item['quantity'];
			}
		}
		if ( $in_cart + (int) $qty > $max ) {
			/* translators: 1: product, 2: number */
			wc_add_notice( esc_html( sprintf( __( 'You can buy at most %2$d of %1$s.', 'terra-firma' ), $product->get_name(), $max ) ), 'error' );
			return false;
		}
		return $passed;
	}

	public function qty_store_min( $value, $product ) {
		list( $min, , $step ) = $this->qty_rules( $product );
		return $min > 0 ? max( (int) $value, $min ) : ( $step > 1 ? max( (int) $value, $step ) : $value );
	}

	public function qty_store_max( $value, $product ) {
		list( , $max ) = $this->qty_rules( $product );
		return $max > 0 ? min( (int) $value, $max ) : $value;
	}

	public function qty_store_step( $value, $product ) {
		list( , , $step ) = $this->qty_rules( $product );
		return $step > 1 ? $step : $value;
	}

	/* ---------------- Coupons by role ---------------- */

	public function coupon_field( $coupon_id, $coupon ) {
		$saved = (array) $coupon->get_meta( '_tf_roles' );
		echo '<p class="form-field"><label for="tf_coupon_roles">' . esc_html__( 'Allowed roles', 'terra-firma' ) . '</label>';
		echo '<select id="tf_coupon_roles" name="tf_coupon_roles[]" multiple class="wc-enhanced-select" style="width:50%" data-placeholder="' . esc_attr__( 'Anyone', 'terra-firma' ) . '">';
		$roles = array_merge( array( 'guest' => __( 'Visitors (not logged in)', 'terra-firma' ) ), $this->role_options() );
		foreach ( $roles as $slug => $name ) {
			echo '<option value="' . esc_attr( $slug ) . '"' . selected( in_array( $slug, $saved, true ), true, false ) . '>' . esc_html( $name ) . '</option>';
		}
		echo '</select> ' . wc_help_tip( __( 'Only shoppers with one of these roles can use the coupon. Leave empty for anyone (Terra Firma).', 'terra-firma' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput -- wc_help_tip escapes.
	}

	public function coupon_save( $post_id, $coupon ) {
		// phpcs:ignore WordPress.Security.NonceVerification -- WooCommerce checks the coupon form nonce.
		$roles = isset( $_POST['tf_coupon_roles'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['tf_coupon_roles'] ) ) : array();
		$coupon->update_meta_data( '_tf_roles', array_values( $roles ) );
		$coupon->save_meta_data();
	}

	public function coupon_valid( $valid, $coupon ) {
		if ( ! $valid ) {
			return $valid;
		}
		$roles = array_filter( (array) $coupon->get_meta( '_tf_roles' ) );
		if ( ! $roles ) {
			return $valid;
		}
		$mine = is_user_logged_in() ? (array) wp_get_current_user()->roles : array( 'guest' );
		if ( ! array_intersect( $roles, $mine ) ) {
			throw new Exception( esc_html__( 'Sorry, this coupon isn’t available for your account.', 'terra-firma' ), 100 );
		}
		return $valid;
	}

	/* ---------------- Address formats ---------------- */

	public function address_formats( $formats ) {
		foreach ( (array) $this->get( 'address_formats', array() ) as $row ) {
			$cc  = strtoupper( trim( (string) ( $row['country'] ?? '' ) ) );
			$fmt = trim( (string) ( $row['format'] ?? '' ) );
			if ( '' === $fmt || ( 'DEFAULT' !== $cc && ! preg_match( '/^[A-Z]{2}$/', $cc ) ) ) {
				continue;
			}
			$formats[ 'DEFAULT' === $cc ? 'default' : $cc ] = implode( "\n", array_map( 'trim', explode( '|', $fmt ) ) );
		}
		return $formats;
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

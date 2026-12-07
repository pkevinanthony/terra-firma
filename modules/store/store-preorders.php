<?php
defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/store/class-tf-store-module.php';

class TF_Mod_Store_Preorders extends TF_Store_Module {

	public $id = 'store_preorders';

	const STATUS = 'pre-ordered';
	const CRON   = 'tf_preorders_release';

	public function title() {
		return __( 'Pre-orders', 'terra-firma' );
	}

	public function description() {
		return __( 'Sell products before they’re in stock. Mark a product as a pre-order with a release date: the button becomes “Pre-order now”, the date shows on the product, cart, order and emails, and paid orders wait in a “Pre-ordered” status until the date arrives.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 'button', 'type' => 'text', 'label' => __( 'Button text', 'terra-firma' ), 'default' => __( 'Pre-order now', 'terra-firma' ) ),
			array( 'key' => 'message', 'type' => 'text', 'label' => __( 'Message on the product ({date} = release date)', 'terra-firma' ), 'default' => __( 'Pre-order — ships on {date}', 'terra-firma' ) ),
			array( 'key' => 'no_date_message', 'type' => 'text', 'label' => __( 'Message when no date is set', 'terra-firma' ), 'default' => __( 'Pre-order — ships as soon as it arrives', 'terra-firma' ) ),
			array( 'key' => 'hold_status', 'type' => 'checkbox', 'label' => __( 'Put paid pre-orders in a “Pre-ordered” status (instead of Processing)', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'auto_release', 'type' => 'checkbox', 'label' => __( 'Move them to Processing automatically on the release date', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'no_mix', 'type' => 'checkbox', 'label' => __( 'Keep pre-orders and in-stock items in separate orders', 'terra-firma' ), 'default' => false ),
		);
	}

	protected function card_note() {
		return __( 'Turn it on per product under Product data → General → “Pre-order”. When the date passes the product sells normally again.', 'terra-firma' );
	}

	public function init() {
		parent::init();
		add_action( self::CRON, array( $this, 'release' ) );
	}

	protected function hooks() {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + 600, 'hourly', self::CRON );
		}
		add_action( 'woocommerce_product_options_pricing', array( $this, 'fields_html' ), 50 );
		add_action( 'woocommerce_admin_process_product_object', array( $this, 'save' ) );

		add_filter( 'woocommerce_product_is_in_stock', array( $this, 'in_stock' ), 30, 2 );
		add_filter( 'woocommerce_product_backorders_allowed', array( $this, 'backorders' ), 30, 3 );
		add_filter( 'woocommerce_product_single_add_to_cart_text', array( $this, 'button' ), 50, 2 );
		add_filter( 'woocommerce_product_add_to_cart_text', array( $this, 'button' ), 50, 2 );
		add_filter( 'woocommerce_get_availability_text', array( $this, 'availability' ), 50, 2 );
		add_filter( 'woocommerce_get_item_data', array( $this, 'item_data' ), 30, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'order_item' ), 30, 4 );
		add_filter( 'woocommerce_add_to_cart_validation', array( $this, 'mix_check' ), 30, 3 );

		if ( $this->get( 'hold_status', true ) ) {
			add_action( 'init', array( $this, 'register_status' ), 20 );
			add_filter( 'wc_order_statuses', array( $this, 'statuses' ), 30 );
			add_filter( 'woocommerce_order_is_paid_statuses', array( $this, 'paid' ) );
			add_filter( 'woocommerce_payment_complete_order_status', array( $this, 'hold' ), 30, 3 );
			add_filter( 'bulk_actions-edit-shop_order', array( $this, 'bulk' ), 30 );
			add_filter( 'bulk_actions-woocommerce_page_wc-orders', array( $this, 'bulk' ), 30 );
			add_filter( 'woocommerce_valid_order_statuses_for_payment_complete', array( $this, 'can_complete' ) );
		}
	}

	/* ---------------- Product ---------------- */

	public function fields_html() {
		echo '<div class="options_group">';
		woocommerce_wp_checkbox(
			array(
				'id'          => '_tf_preorder',
				'label'       => __( 'Pre-order', 'terra-firma' ),
				'description' => __( 'Sell this before it’s in stock (Terra Firma).', 'terra-firma' ),
			)
		);
		woocommerce_wp_text_input(
			array(
				'id'          => '_tf_preorder_date',
				'label'       => __( 'Release date', 'terra-firma' ),
				'type'        => 'date',
				'description' => __( 'Optional. After this date it sells normally.', 'terra-firma' ),
				'desc_tip'    => true,
			)
		);
		echo '</div>';
	}

	public function save( $product ) {
		// phpcs:disable WordPress.Security.NonceVerification -- WooCommerce checks the product form nonce.
		if ( ! isset( $_POST['_tf_preorder_date'] ) ) {
			return;
		}
		$date = sanitize_text_field( wp_unslash( $_POST['_tf_preorder_date'] ) );
		$product->update_meta_data( '_tf_preorder', ! empty( $_POST['_tf_preorder'] ) ? 'yes' : 'no' );
		$product->update_meta_data( '_tf_preorder_date', preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ? $date : '' );
		// phpcs:enable
	}

	/** Release date (Y-m-d or '') when the product is an active pre-order, else false. */
	public function preorder( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return false;
		}
		$id = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
		if ( 'yes' !== get_post_meta( $id, '_tf_preorder', true ) ) {
			return false;
		}
		$date = (string) get_post_meta( $id, '_tf_preorder_date', true );
		if ( '' !== $date && $date <= wp_date( 'Y-m-d' ) ) {
			return false; // Released.
		}
		return $date;
	}

	private function nice_date( $date ) {
		$ts = strtotime( $date . ' 12:00:00' );
		return $ts ? wp_date( get_option( 'date_format' ), $ts ) : $date;
	}

	private function message( $date ) {
		return '' !== $date
			? str_replace( '{date}', $this->nice_date( $date ), (string) $this->get( 'message', '' ) )
			: (string) $this->get( 'no_date_message', '' );
	}

	public function in_stock( $in, $product ) {
		return false !== $this->preorder( $product ) ? true : $in;
	}

	public function backorders( $allowed, $id = 0, $product = null ) {
		return $product && false !== $this->preorder( $product ) ? true : $allowed;
	}

	public function button( $text, $product = null ) {
		if ( $product && false !== $this->preorder( $product ) && ! $product->is_type( 'variable' ) && ! $product->is_type( 'grouped' ) ) {
			return (string) $this->get( 'button', $text );
		}
		return $text;
	}

	public function availability( $text, $product ) {
		$date = $this->preorder( $product );
		return false !== $date ? $this->message( $date ) : $text;
	}

	public function item_data( $data, $item ) {
		$date = $this->preorder( $item['data'] ?? null );
		if ( false !== $date ) {
			$data[] = array(
				'key'   => __( 'Pre-order', 'terra-firma' ),
				'value' => '' !== $date ? $this->nice_date( $date ) : __( 'Ships when available', 'terra-firma' ),
			);
		}
		return $data;
	}

	public function order_item( $item, $key, $values, $order ) {
		$date = $this->preorder( $item->get_product() );
		if ( false !== $date ) {
			$item->add_meta_data( __( 'Pre-order', 'terra-firma' ), '' !== $date ? $this->nice_date( $date ) : __( 'Ships when available', 'terra-firma' ) );
			$item->add_meta_data( '_tf_preorder_date', '' !== $date ? $date : 'tbc' );
		}
	}

	public function mix_check( $passed, $product_id, $qty = 1 ) {
		if ( ! $passed || ! $this->get( 'no_mix', false ) || ! WC()->cart || WC()->cart->is_empty() ) {
			return $passed;
		}
		$new_is = false !== $this->preorder( wc_get_product( $product_id ) );
		foreach ( WC()->cart->get_cart() as $item ) {
			if ( ( false !== $this->preorder( $item['data'] ) ) !== $new_is ) {
				wc_add_notice( __( 'Pre-order items need their own order. Please check out what’s in your cart first.', 'terra-firma' ), 'error' );
				return false;
			}
		}
		return $passed;
	}

	/* ---------------- Order status ---------------- */

	public function register_status() {
		register_post_status(
			'wc-' . self::STATUS,
			array(
				'label'                     => __( 'Pre-ordered', 'terra-firma' ),
				'public'                    => false,
				'exclude_from_search'       => false,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				/* translators: %s: count */
				'label_count'               => _n_noop( 'Pre-ordered <span class="count">(%s)</span>', 'Pre-ordered <span class="count">(%s)</span>', 'terra-firma' ),
			)
		);
	}

	public function statuses( $s ) {
		$out = array();
		foreach ( $s as $k => $v ) {
			$out[ $k ] = $v;
			if ( 'wc-processing' === $k ) {
				$out[ 'wc-' . self::STATUS ] = __( 'Pre-ordered', 'terra-firma' );
			}
		}
		return $out;
	}

	public function paid( $s ) {
		$s[] = self::STATUS;
		return $s;
	}

	public function can_complete( $s ) {
		$s[] = self::STATUS;
		return $s;
	}

	public function bulk( $a ) {
		$a[ 'mark_' . self::STATUS ] = __( 'Change status to pre-ordered', 'terra-firma' );
		return $a;
	}

	private function order_preorder_date( $order ) {
		$latest = null;
		foreach ( $order->get_items() as $item ) {
			$d = (string) $item->get_meta( '_tf_preorder_date' );
			if ( '' === $d ) {
				continue;
			}
			$latest = 'tbc' === $d || 'tbc' === $latest ? 'tbc' : max( (string) $latest, $d );
		}
		return $latest;
	}

	public function hold( $status, $order_id, $order = null ) {
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
		if ( $order && 'processing' === $status && null !== $this->order_preorder_date( $order ) ) {
			return self::STATUS;
		}
		return $status;
	}

	/** Hourly: release pre-orders whose date has arrived. */
	public function release() {
		if ( ! function_exists( 'wc_get_orders' ) || ! $this->get( 'hold_status', true ) || ! $this->get( 'auto_release', true ) ) {
			return;
		}
		$today  = wp_date( 'Y-m-d' );
		$orders = wc_get_orders(
			array(
				'status' => array( self::STATUS ),
				'limit'  => 100,
			)
		);
		foreach ( $orders as $order ) {
			$date = $this->order_preorder_date( $order );
			if ( null === $date || ( 'tbc' !== $date && $date <= $today ) ) {
				$order->update_status( 'processing', __( 'Pre-order released (Terra Firma).', 'terra-firma' ) );
			}
		}
	}
}

return new TF_Mod_Store_Preorders();

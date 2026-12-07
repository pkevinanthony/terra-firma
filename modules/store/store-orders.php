<?php
defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/store/class-tf-store-module.php';

class TF_Mod_Store_Orders extends TF_Store_Module {

	public $id = 'store_orders';

	const NUMBER_META = '_tf_order_number';
	const SEQ_OPTION  = 'tf_order_seq';

	public function title() {
		return __( 'Orders', 'terra-firma' );
	}

	public function description() {
		return __( 'Order numbers with your own prefix and suffix (and optional sequential numbering with no gaps), automatic completion of paid orders that don’t need shipping, and your own order statuses with colours.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 's_numbers', 'type' => 'section', 'label' => __( 'Order numbers', 'terra-firma' ), 'description' => __( 'Use {Y}, {m} and {d} for the order’s year, month and day, e.g. INV-{Y}-.', 'terra-firma' ) ),
			array( 'key' => 'number_prefix', 'type' => 'text', 'label' => __( 'Prefix', 'terra-firma' ), 'default' => '', 'placeholder' => 'ORD-' ),
			array( 'key' => 'number_suffix', 'type' => 'text', 'label' => __( 'Suffix', 'terra-firma' ), 'default' => '' ),
			array( 'key' => 'sequential', 'type' => 'checkbox', 'label' => __( 'Number new orders 1, 2, 3… instead of using the order’s database ID', 'terra-firma' ), 'default' => false, 'description' => __( 'Earlier orders keep their numbers. Order search and the order-tracking page understand the new numbers.', 'terra-firma' ) ),
			array( 'key' => 'seq_start', 'type' => 'number', 'label' => __( 'Start counting at', 'terra-firma' ), 'default' => 1000, 'min' => 1, 'max' => 99999999 ),
			array( 'key' => 'seq_pad', 'type' => 'number', 'label' => __( 'Pad with zeros to this many digits (0 = no padding)', 'terra-firma' ), 'default' => 0, 'min' => 0, 'max' => 12 ),

			array( 'key' => 's_complete', 'type' => 'section', 'label' => __( 'Automatic completion', 'terra-firma' ) ),
			array(
				'key'     => 'autocomplete',
				'type'    => 'select',
				'label'   => __( 'When an order is paid online, mark it Completed', 'terra-firma' ),
				'options' => array(
					''        => __( 'Never — keep WooCommerce’s behaviour', 'terra-firma' ),
					'virtual' => __( 'If everything in it is virtual or downloadable', 'terra-firma' ),
					'all'     => __( 'Always', 'terra-firma' ),
				),
				'default' => '',
				'description' => __( 'Applies to payments that complete online (cards, PayPal…). Bank transfer and cheque orders still wait for you.', 'terra-firma' ),
			),

			array( 'key' => 's_statuses', 'type' => 'section', 'label' => __( 'Custom order statuses', 'terra-firma' ) ),
			array(
				'key'     => 'statuses',
				'type'    => 'repeater',
				'label'   => __( 'Statuses', 'terra-firma' ),
				'default' => array(),
				'fields'  => array(
					array( 'key' => 'slug', 'type' => 'key', 'label' => __( 'Slug (letters, max 17)', 'terra-firma' ), 'placeholder' => 'awaiting-stock' ),
					array( 'key' => 'label', 'type' => 'text', 'label' => __( 'Name', 'terra-firma' ), 'placeholder' => __( 'Awaiting stock', 'terra-firma' ) ),
					array( 'key' => 'color', 'type' => 'color', 'label' => __( 'Colour (#hex)', 'terra-firma' ), 'placeholder' => '#c9a227' ),
					array( 'key' => 'paid', 'type' => 'checkbox', 'label' => __( 'Counts as paid', 'terra-firma' ) ),
				),
			),
		);
	}

	protected function card_note() {
		return __( 'Custom statuses appear in the order screen’s status list and the Orders “Bulk actions” menu.', 'terra-firma' );
	}

	protected function hooks() {
		add_filter( 'woocommerce_order_number', array( $this, 'order_number' ), 20, 2 );
		if ( $this->get( 'sequential', false ) ) {
			add_action( 'woocommerce_checkout_order_processed', array( $this, 'assign_from_id' ), 5 );
			add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'assign' ), 5 );
			add_action( 'woocommerce_new_order', array( $this, 'assign_new' ), 20, 2 );
			add_action( 'woocommerce_process_shop_order_meta', array( $this, 'assign_from_id' ), 60 );
		}
		add_filter( 'woocommerce_shop_order_search_fields', array( $this, 'search_fields' ) );
		add_filter( 'woocommerce_order_table_search_query_meta_keys', array( $this, 'search_fields' ) );
		add_filter( 'woocommerce_shortcode_order_tracking_order_id', array( $this, 'tracking_lookup' ) );

		if ( '' !== $this->get( 'autocomplete', '' ) ) {
			add_filter( 'woocommerce_payment_complete_order_status', array( $this, 'autocomplete' ), 20, 3 );
		}

		if ( $this->statuses() ) {
			add_action( 'init', array( $this, 'register_statuses' ), 20 );
			add_filter( 'wc_order_statuses', array( $this, 'order_statuses' ), 20 );
			add_filter( 'woocommerce_order_is_paid_statuses', array( $this, 'paid_statuses' ) );
			add_filter( 'bulk_actions-edit-shop_order', array( $this, 'bulk_actions' ), 30 );
			add_filter( 'bulk_actions-woocommerce_page_wc-orders', array( $this, 'bulk_actions' ), 30 );
			add_action( 'admin_head', array( $this, 'status_css' ) );
		}
	}

	/* ---------------- Numbers ---------------- */

	private function dated( $text, $order ) {
		if ( '' === $text || false === strpos( $text, '{' ) ) {
			return $text;
		}
		$date = $order && $order->get_date_created() ? $order->get_date_created() : null;
		$ts   = $date ? $date->getTimestamp() : time();
		return strtr(
			$text,
			array(
				'{Y}' => wp_date( 'Y', $ts ),
				'{y}' => wp_date( 'y', $ts ),
				'{m}' => wp_date( 'm', $ts ),
				'{d}' => wp_date( 'd', $ts ),
			)
		);
	}

	private function format( $core, $order ) {
		$pad = (int) $this->get( 'seq_pad', 0 );
		if ( $pad > 0 ) {
			$core = str_pad( (string) $core, $pad, '0', STR_PAD_LEFT );
		}
		return $this->dated( (string) $this->get( 'number_prefix', '' ), $order ) . $core . $this->dated( (string) $this->get( 'number_suffix', '' ), $order );
	}

	public function order_number( $number, $order ) {
		if ( ! $order instanceof WC_Abstract_Order || $order instanceof WC_Order_Refund ) {
			return $number;
		}
		$stored = $order->get_meta( self::NUMBER_META );
		if ( '' !== (string) $stored ) {
			return (string) $stored;
		}
		if ( '' === (string) $this->get( 'number_prefix', '' ) && '' === (string) $this->get( 'number_suffix', '' ) && ! (int) $this->get( 'seq_pad', 0 ) ) {
			return $number;
		}
		return $this->format( $order->get_id(), $order );
	}

	/** Atomically take the next sequential number. */
	private function next_seq() {
		global $wpdb;
		$start = max( 1, (int) $this->get( 'seq_start', 1000 ) );
		if ( false === get_option( self::SEQ_OPTION, false ) ) {
			add_option( self::SEQ_OPTION, $start - 1, '', false );
		}
		// Raise the counter if the start number was moved past it.
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = GREATEST( CAST( option_value AS UNSIGNED ), %d ) + 1 WHERE option_name = %s", $start - 1, self::SEQ_OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$n = (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::SEQ_OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_cache_delete( self::SEQ_OPTION, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		return $n;
	}

	public function assign( $order ) {
		if ( is_numeric( $order ) ) {
			$order = wc_get_order( $order );
		}
		if ( ! $order instanceof WC_Order || '' !== (string) $order->get_meta( self::NUMBER_META ) || in_array( $order->get_status(), array( 'checkout-draft', 'auto-draft', 'draft' ), true ) ) {
			return;
		}
		$order->update_meta_data( self::NUMBER_META, $this->format( $this->next_seq(), $order ) );
		$order->save_meta_data();
	}

	public function assign_from_id( $order_id ) {
		$this->assign( $order_id );
	}

	/** Orders made in the admin or over the REST API (checkout drafts wait until they're placed). */
	public function assign_new( $order_id, $order = null ) {
		if ( doing_action( 'woocommerce_checkout_order_processed' ) ) {
			return;
		}
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
		if ( $order && ! $order->get_meta( self::NUMBER_META ) ) {
			// Classic checkout orders are numbered once processed, so a failed checkout uses no number.
			if ( did_action( 'woocommerce_checkout_process' ) ) {
				return;
			}
			$this->assign( $order );
		}
	}

	public function search_fields( $fields ) {
		$fields[] = self::NUMBER_META;
		return array_values( array_unique( $fields ) );
	}

	public function tracking_lookup( $order_id ) {
		$entered = trim( (string) $order_id );
		if ( '' === $entered ) {
			return $order_id;
		}
		$found = wc_get_orders(
			array(
				'limit'      => 1,
				'return'     => 'ids',
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					array(
						'key'   => self::NUMBER_META,
						'value' => $entered,
					),
				),
			)
		);
		if ( $found ) {
			return $found[0];
		}
		// Prefix/suffix without sequential numbers: strip them to get the ID.
		$prefix = (string) $this->get( 'number_prefix', '' );
		$suffix = (string) $this->get( 'number_suffix', '' );
		if ( ( '' !== $prefix || '' !== $suffix ) && false === strpos( $prefix . $suffix, '{' ) ) {
			$core = $entered;
			if ( '' !== $prefix && 0 === strpos( $core, $prefix ) ) {
				$core = substr( $core, strlen( $prefix ) );
			}
			if ( '' !== $suffix && substr( $core, -strlen( $suffix ) ) === $suffix ) {
				$core = substr( $core, 0, -strlen( $suffix ) );
			}
			$core = ltrim( $core, '0' );
			if ( ctype_digit( $core ) ) {
				return $core;
			}
		}
		return $order_id;
	}

	/* ---------------- Auto-complete ---------------- */

	public function autocomplete( $status, $order_id, $order = null ) {
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
		if ( ! $order || 'processing' !== $status ) {
			return $status;
		}
		if ( 'all' === $this->get( 'autocomplete', '' ) ) {
			return 'completed';
		}
		foreach ( $order->get_items() as $item ) {
			$product = is_callable( array( $item, 'get_product' ) ) ? $item->get_product() : null;
			if ( ! $product || ( ! $product->is_virtual() && ! $product->is_downloadable() ) ) {
				return $status;
			}
		}
		return count( $order->get_items() ) ? 'completed' : $status;
	}

	/* ---------------- Custom statuses ---------------- */

	/** Clean list of slug => row. */
	private function statuses() {
		$core = array( 'pending', 'processing', 'on-hold', 'completed', 'cancelled', 'refunded', 'failed', 'checkout-draft', 'draft', 'trash' );
		$out  = array();
		foreach ( (array) $this->get( 'statuses', array() ) as $row ) {
			$slug = substr( sanitize_key( (string) ( $row['slug'] ?? '' ) ), 0, 17 );
			$slug = preg_replace( '/^wc-/', '', $slug );
			if ( '' === $slug || in_array( $slug, $core, true ) || isset( $out[ $slug ] ) ) {
				continue;
			}
			$label        = '' !== (string) ( $row['label'] ?? '' ) ? $row['label'] : ucwords( str_replace( array( '-', '_' ), ' ', $slug ) );
			$out[ $slug ] = array(
				'label' => $label,
				'color' => sanitize_hex_color( (string) ( $row['color'] ?? '' ) ),
				'paid'  => ! empty( $row['paid'] ),
			);
		}
		return $out;
	}

	public function register_statuses() {
		foreach ( $this->statuses() as $slug => $s ) {
			register_post_status(
				'wc-' . $slug,
				array(
					'label'                     => $s['label'],
					'public'                    => false,
					'exclude_from_search'       => false,
					'show_in_admin_all_list'    => true,
					'show_in_admin_status_list' => true,
					'label_count'               => array(
						0          => esc_html( $s['label'] ) . ' <span class="count">(%s)</span>',
						1          => esc_html( $s['label'] ) . ' <span class="count">(%s)</span>',
						'singular' => esc_html( $s['label'] ) . ' <span class="count">(%s)</span>',
						'plural'   => esc_html( $s['label'] ) . ' <span class="count">(%s)</span>',
						'context'  => null,
						'domain'   => null,
					),
				)
			);
		}
	}

	public function order_statuses( $statuses ) {
		$out = array();
		foreach ( $statuses as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'wc-on-hold' === $key ) {
				foreach ( $this->statuses() as $slug => $s ) {
					$out[ 'wc-' . $slug ] = $s['label'];
				}
			}
		}
		foreach ( $this->statuses() as $slug => $s ) {
			if ( ! isset( $out[ 'wc-' . $slug ] ) ) {
				$out[ 'wc-' . $slug ] = $s['label'];
			}
		}
		return $out;
	}

	public function paid_statuses( $statuses ) {
		foreach ( $this->statuses() as $slug => $s ) {
			if ( $s['paid'] ) {
				$statuses[] = $slug;
			}
		}
		return array_values( array_unique( $statuses ) );
	}

	public function bulk_actions( $actions ) {
		foreach ( $this->statuses() as $slug => $s ) {
			/* translators: %s: status name */
			$actions[ 'mark_' . $slug ] = sprintf( __( 'Change status to %s', 'terra-firma' ), strtolower( $s['label'] ) );
		}
		return $actions;
	}

	public function status_css() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ( false === strpos( (string) $screen->id, 'shop_order' ) && false === strpos( (string) $screen->id, 'wc-orders' ) ) ) {
			return;
		}
		$css = '';
		foreach ( $this->statuses() as $slug => $s ) {
			if ( $s['color'] ) {
				$css .= '.order-status.status-' . $slug . '{background:' . $s['color'] . ';color:#fff}';
			}
		}
		if ( $css ) {
			echo '<style id="tf-order-statuses">' . $css . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput -- slugs are sanitize_key'd and colours sanitize_hex_color'd.
		}
	}
}

return new TF_Mod_Store_Orders();

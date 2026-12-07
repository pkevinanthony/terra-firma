<?php
defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/store/class-tf-store-module.php';

class TF_Mod_Store_Invoices extends TF_Store_Module {

	public $id   = 'store_invoices';
	public $wide = true;

	const NUMBER_META = '_tf_invoice_number';
	const DATE_META   = '_tf_invoice_date';
	const SEQ_OPTION  = 'tf_invoice_seq';
	const CN_META     = '_tf_credit_number';
	const CN_SEQ      = 'tf_credit_seq';

	/** Temporary files written this request (email attachments). */
	private $temp = array();

	public function title() {
		return __( 'PDF Invoices & Packing Slips', 'terra-firma' );
	}

	public function description() {
		return __( 'Branded PDF invoices with their own numbering, attached to order emails and downloadable by customers from My Account, plus packing slips and credit notes for refunds. Print one or many from the Orders list. No extra plugin or PDF library needed.', 'terra-firma' );
	}

	private function status_options() {
		$out = array();
		if ( function_exists( 'wc_get_order_statuses' ) ) {
			foreach ( wc_get_order_statuses() as $k => $v ) {
				$out[ substr( $k, 3 ) ] = $v;
			}
		} else {
			$out = array(
				'processing' => __( 'Processing', 'terra-firma' ),
				'completed'  => __( 'Completed', 'terra-firma' ),
			);
		}
		return $out;
	}

	public function fields() {
		return array(
			array( 'key' => 's_shop', 'type' => 'section', 'label' => __( 'Your details', 'terra-firma' ) ),
			array( 'key' => 'logo', 'type' => 'image', 'label' => __( 'Logo (JPEG or PNG)', 'terra-firma' ), 'default' => '' ),
			array( 'key' => 'shop_name', 'type' => 'text', 'label' => __( 'Business name (shown when there’s no logo)', 'terra-firma' ), 'default' => '' ),
			array( 'key' => 'shop_address', 'type' => 'textarea', 'rows' => 4, 'label' => __( 'Business address', 'terra-firma' ), 'default' => '' ),
			array( 'key' => 'tax_id', 'type' => 'text', 'label' => __( 'Tax / VAT / company number line', 'terra-firma' ), 'default' => '', 'placeholder' => __( 'VAT no. GB123456789', 'terra-firma' ) ),
			array( 'key' => 'footer', 'type' => 'textarea', 'rows' => 2, 'label' => __( 'Footer text', 'terra-firma' ), 'default' => __( 'Thank you for your order!', 'terra-firma' ) ),
			array( 'key' => 'accent', 'type' => 'color', 'label' => __( 'Accent colour', 'terra-firma' ), 'default' => '#1f3a2e' ),
			array(
				'key'     => 'paper',
				'type'    => 'select',
				'label'   => __( 'Paper size', 'terra-firma' ),
				'options' => array(
					'A4'     => 'A4',
					'letter' => __( 'US Letter', 'terra-firma' ),
				),
				'default' => 'letter',
			),
			array( 'key' => 'show_sku', 'type' => 'checkbox', 'label' => __( 'Show SKUs on invoices', 'terra-firma' ), 'default' => true ),

			array( 'key' => 's_numbers', 'type' => 'section', 'label' => __( 'Invoice numbers', 'terra-firma' ), 'description' => __( 'Invoices get their own gap-free numbers the first time one is created for an order. {Y} = year.', 'terra-firma' ) ),
			array( 'key' => 'prefix', 'type' => 'text', 'label' => __( 'Prefix', 'terra-firma' ), 'default' => 'INV-{Y}-' ),
			array( 'key' => 'start', 'type' => 'number', 'label' => __( 'First number', 'terra-firma' ), 'default' => 1, 'min' => 1, 'max' => 99999999 ),
			array( 'key' => 'pad', 'type' => 'number', 'label' => __( 'Pad with zeros to this many digits', 'terra-firma' ), 'default' => 4, 'min' => 0, 'max' => 12 ),
			array(
				'key'     => 'create_on',
				'type'    => 'multicheck',
				'label'   => __( 'Create the invoice automatically when an order becomes', 'terra-firma' ),
				'options' => $this->status_options(),
				'default' => array( 'processing', 'completed' ),
			),

			array( 'key' => 'credit_prefix', 'type' => 'text', 'label' => __( 'Credit note prefix', 'terra-firma' ), 'default' => 'CN-{Y}-' ),

			array( 'key' => 's_send', 'type' => 'section', 'label' => __( 'Sending', 'terra-firma' ) ),
			array(
				'key'     => 'attach_to',
				'type'    => 'multicheck',
				'label'   => __( 'Attach the invoice to these emails', 'terra-firma' ),
				'options' => array(
					'customer_processing_order' => __( 'Processing order (to customer)', 'terra-firma' ),
					'customer_completed_order'  => __( 'Completed order (to customer)', 'terra-firma' ),
					'customer_invoice'          => __( 'Order details / invoice (sent manually)', 'terra-firma' ),
					'new_order'                 => __( 'New order (to you)', 'terra-firma' ),
					'customer_refunded_order'   => __( 'Refunded order (credit note, to customer)', 'terra-firma' ),
				),
				'default' => array( 'customer_completed_order', 'customer_invoice' ),
			),
			array( 'key' => 'my_account', 'type' => 'checkbox', 'label' => __( 'Let customers download their invoices from My Account → Orders', 'terra-firma' ), 'default' => true ),
		);
	}

	protected function card_note() {
		return __( 'Download from an order’s screen (Invoice / Packing slip buttons) or select orders in the Orders list and choose “PDF invoices” or “PDF packing slips”. Characters outside Western European alphabets print as “?”.', 'terra-firma' );
	}

	protected function hooks() {
		add_action( 'woocommerce_order_status_changed', array( $this, 'status_changed' ), 20, 4 );
		add_filter( 'woocommerce_email_attachments', array( $this, 'attach' ), 20, 4 );
		add_action( 'shutdown', array( $this, 'cleanup' ) );
		add_action( 'wp_ajax_tf_invoice_pdf', array( $this, 'download' ) );
		add_action( 'wp_ajax_nopriv_tf_invoice_pdf', array( $this, 'download' ) );

		add_action( 'add_meta_boxes', array( $this, 'meta_box' ), 30 );
		add_filter( 'bulk_actions-edit-shop_order', array( $this, 'bulk_actions' ), 40 );
		add_filter( 'bulk_actions-woocommerce_page_wc-orders', array( $this, 'bulk_actions' ), 40 );
		add_filter( 'handle_bulk_actions-edit-shop_order', array( $this, 'handle_bulk' ), 10, 3 );
		add_filter( 'handle_bulk_actions-woocommerce_page_wc-orders', array( $this, 'handle_bulk' ), 10, 3 );
		add_filter( 'woocommerce_admin_order_actions', array( $this, 'list_action' ), 20, 2 );
		add_action( 'admin_head', array( $this, 'admin_css' ) );

		if ( $this->get( 'my_account', true ) ) {
			add_filter( 'woocommerce_my_account_my_orders_actions', array( $this, 'account_action' ), 20, 2 );
		}
	}

	/* ---------------- Numbers ---------------- */

	private function next_seq( $option = self::SEQ_OPTION, $start = null ) {
		global $wpdb;
		$start = max( 1, null === $start ? (int) $this->get( 'start', 1 ) : (int) $start );
		if ( false === get_option( $option, false ) ) {
			add_option( $option, $start - 1, '', false );
		}
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = GREATEST( CAST( option_value AS UNSIGNED ), %d ) + 1 WHERE option_name = %s", $start - 1, $option ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$n = (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $option ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_cache_delete( $option, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		return $n;
	}

	/** Give an order its invoice number (once). */
	public function ensure_invoice( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return '';
		}
		$num = (string) $order->get_meta( self::NUMBER_META );
		if ( '' !== $num ) {
			return $num;
		}
		$pad    = (int) $this->get( 'pad', 4 );
		$core   = (string) $this->next_seq();
		$core   = $pad > 0 ? str_pad( $core, $pad, '0', STR_PAD_LEFT ) : $core;
		$prefix = strtr( (string) $this->get( 'prefix', '' ), array( '{Y}' => wp_date( 'Y' ), '{y}' => wp_date( 'y' ), '{m}' => wp_date( 'm' ) ) );
		$num    = $prefix . $core;
		$order->update_meta_data( self::NUMBER_META, $num );
		$order->update_meta_data( self::DATE_META, time() );
		$order->save_meta_data();
		return $num;
	}

	/** Give a refunded order its credit note number (once). */
	public function ensure_credit( $order ) {
		$num = (string) $order->get_meta( self::CN_META );
		if ( '' !== $num ) {
			return $num;
		}
		$pad    = (int) $this->get( 'pad', 4 );
		$core   = (string) $this->next_seq( self::CN_SEQ, 1 );
		$core   = $pad > 0 ? str_pad( $core, $pad, '0', STR_PAD_LEFT ) : $core;
		$prefix = strtr( (string) $this->get( 'credit_prefix', 'CN-{Y}-' ), array( '{Y}' => wp_date( 'Y' ), '{y}' => wp_date( 'y' ), '{m}' => wp_date( 'm' ) ) );
		$num    = $prefix . $core;
		$order->update_meta_data( self::CN_META, $num );
		$order->save_meta_data();
		return $num;
	}

	public function status_changed( $order_id, $from, $to, $order = null ) {
		if ( in_array( $to, (array) $this->get( 'create_on', array( 'processing', 'completed' ) ), true ) ) {
			$this->ensure_invoice( $order instanceof WC_Order ? $order : wc_get_order( $order_id ) );
		}
	}

	/* ---------------- Rendering ---------------- */

	private function renderer() {
		require_once TF_DIR . 'includes/store/pdf/class-tf-invoice-pdf.php';
		$self = $this;
		return new TF_Invoice_PDF(
			array(
				'shop_name'    => '' !== (string) $this->get( 'shop_name', '' ) ? $this->get( 'shop_name', '' ) : get_bloginfo( 'name' ),
				'shop_address' => $this->get( 'shop_address', '' ),
				'logo'         => $this->get( 'logo', '' ),
				'tax_id'       => $this->get( 'tax_id', '' ),
				'footer'       => $this->get( 'footer', '' ),
				'accent'       => $this->get( 'accent', '#1f3a2e' ),
				'paper'        => $this->get( 'paper', 'letter' ),
				'show_sku'     => (bool) $this->get( 'show_sku', true ),
				'number'       => function ( $order ) use ( $self ) {
					return $self->ensure_invoice( $order );
				},
				'date'          => function ( $order ) {
					return (int) $order->get_meta( self::DATE_META );
				},
				'credit_number' => function ( $order ) use ( $self ) {
					return $self->ensure_credit( $order );
				},
			)
		);
	}

	/** PDF bytes for one or more orders. */
	public function pdf( $orders, $type ) {
		return $this->renderer()->render( $orders, in_array( $type, array( 'slip', 'credit' ), true ) ? $type : 'invoice' );
	}

	private function filename( $orders, $type ) {
		$label = 'slip' === $type ? 'packing-slip' : ( 'credit' === $type ? 'credit-note' : 'invoice' );
		if ( 1 === count( $orders ) ) {
			$o   = reset( $orders );
			$num = 'slip' === $type ? $o->get_order_number() : ( 'credit' === $type ? $this->ensure_credit( $o ) : $this->ensure_invoice( $o ) );
			return sanitize_file_name( $label . '-' . $num . '.pdf' );
		}
		return sanitize_file_name( $label . 's-' . wp_date( 'Y-m-d-His' ) . '.pdf' );
	}

	private function send( $orders, $type, $inline = true ) {
		$bytes = $this->pdf( $orders, $type );
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: ' . ( $inline ? 'inline' : 'attachment' ) . '; filename="' . $this->filename( $orders, $type ) . '"' );
		header( 'Content-Length: ' . strlen( $bytes ) );
		header( 'X-Robots-Tag: noindex' );
		echo $bytes; // phpcs:ignore WordPress.Security.EscapeOutput -- binary PDF.
		exit;
	}

	/* ---------------- Download ---------------- */

	public static function url( $order, $type = 'invoice' ) {
		$args = array(
			'action' => 'tf_invoice_pdf',
			'type'   => $type,
			'order'  => $order->get_id(),
		);
		if ( current_user_can( 'edit_shop_orders' ) && is_admin() ) {
			$args['_wpnonce'] = wp_create_nonce( 'tf_invoice_pdf' );
		} else {
			$args['key'] = $order->get_order_key();
		}
		return add_query_arg( $args, admin_url( 'admin-ajax.php' ) );
	}

	public function download() {
		// phpcs:disable WordPress.Security.NonceVerification -- staff use a nonce; customers prove ownership with the order key below.
		$type  = isset( $_GET['type'] ) && in_array( $_GET['type'], array( 'slip', 'credit' ), true ) ? sanitize_key( $_GET['type'] ) : 'invoice';
		$ids   = isset( $_GET['order'] ) ? array_filter( array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_GET['order'] ) ) ) ) ) : array();
		$key   = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		// phpcs:enable
		$staff  = current_user_can( 'edit_shop_orders' ) && wp_verify_nonce( $nonce, 'tf_invoice_pdf' );
		$orders = array();
		foreach ( array_slice( $ids, 0, 200 ) as $id ) {
			$order = wc_get_order( $id );
			if ( ! $order instanceof WC_Order || ( 'credit' === $type && ! $order->get_total_refunded() ) ) {
				continue;
			}
			if ( ! $staff ) {
				// Customers: their own order (or the order key from their emails), invoices only, and only once created.
				$owns = ( is_user_logged_in() && (int) $order->get_customer_id() === get_current_user_id() ) || ( '' !== $key && hash_equals( $order->get_order_key(), $key ) );
				$ready = 'credit' === $type ? '' !== (string) $order->get_meta( self::CN_META ) : '' !== (string) $order->get_meta( self::NUMBER_META );
				if ( ! $owns || 'slip' === $type || ! $this->get( 'my_account', true ) || ! $ready || count( $ids ) > 1 ) {
					continue;
				}
			}
			$orders[] = $order;
		}
		if ( ! $orders ) {
			wp_die( esc_html__( 'Sorry, that document isn’t available.', 'terra-firma' ), '', array( 'response' => 403 ) );
		}
		$this->send( $orders, $type, true );
	}

	/* ---------------- Emails ---------------- */

	public function attach( $attachments, $email_id, $object = null, $email = null ) {
		if ( ! $object instanceof WC_Order || ! in_array( $email_id, (array) $this->get( 'attach_to', array() ), true ) ) {
			return $attachments;
		}
		try {
			if ( 'customer_refunded_order' === $email_id ) {
				$this->ensure_credit( $object );
				$file = trailingslashit( get_temp_dir() ) . 'tf-invoices-' . wp_hash( 'tf-invoices' );
				wp_mkdir_p( $file );
				$file = trailingslashit( $file ) . $this->filename( array( $object ), 'credit' );
				if ( false !== file_put_contents( $file, $this->pdf( array( $object ), 'credit' ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
					$attachments[] = $file;
					$this->temp[]  = $file;
				}
				return $attachments;
			}
			$this->ensure_invoice( $object );
			$dir = trailingslashit( get_temp_dir() ) . 'tf-invoices-' . wp_hash( 'tf-invoices' );
			if ( ! is_dir( $dir ) ) {
				wp_mkdir_p( $dir );
			}
			$file = trailingslashit( $dir ) . $this->filename( array( $object ), 'invoice' );
			if ( false !== file_put_contents( $file, $this->pdf( array( $object ), 'invoice' ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
				$attachments[] = $file;
				$this->temp[]  = $file;
			}
		} catch ( Throwable $e ) {
			// Never block an order email because of the PDF.
			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->error( 'Invoice PDF failed: ' . $e->getMessage(), array( 'source' => 'terra-firma' ) );
			}
		}
		return $attachments;
	}

	public function cleanup() {
		foreach ( $this->temp as $f ) {
			if ( is_file( $f ) ) {
				wp_delete_file( $f );
			}
		}
	}

	/* ---------------- Admin ---------------- */

	public function meta_box() {
		$screens = array( 'shop_order', 'woocommerce_page_wc-orders' );
		foreach ( $screens as $screen ) {
			add_meta_box( 'tf-invoice', __( 'Invoice', 'terra-firma' ), array( $this, 'meta_box_html' ), $screen, 'side', 'default' );
		}
	}

	public function meta_box_html( $post_or_order ) {
		$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order instanceof WP_Post ? $post_or_order->ID : $post_or_order );
		if ( ! $order ) {
			return;
		}
		$num = (string) $order->get_meta( self::NUMBER_META );
		if ( '' !== $num ) {
			/* translators: 1: invoice number, 2: date */
			echo '<p>' . esc_html( sprintf( __( '%1$s, %2$s', 'terra-firma' ), $num, wp_date( get_option( 'date_format' ), (int) $order->get_meta( self::DATE_META ) ) ) ) . '</p>';
		} else {
			echo '<p class="description">' . esc_html__( 'No invoice yet — opening one creates its number.', 'terra-firma' ) . '</p>';
		}
		echo '<p><a class="button" target="_blank" href="' . esc_url( self::url( $order, 'invoice' ) ) . '">' . esc_html__( 'Invoice PDF', 'terra-firma' ) . '</a> ';
		echo '<a class="button" target="_blank" href="' . esc_url( self::url( $order, 'slip' ) ) . '">' . esc_html__( 'Packing slip', 'terra-firma' ) . '</a>';
		if ( $order->get_total_refunded() > 0 ) {
			echo ' <a class="button" target="_blank" href="' . esc_url( self::url( $order, 'credit' ) ) . '">' . esc_html__( 'Credit note', 'terra-firma' ) . '</a>';
		}
		echo '</p>';
	}

	public function bulk_actions( $actions ) {
		$actions['tf_pdf_invoices'] = __( 'PDF invoices', 'terra-firma' );
		$actions['tf_pdf_slips']    = __( 'PDF packing slips', 'terra-firma' );
		return $actions;
	}

	public function handle_bulk( $redirect, $action, $ids ) {
		if ( ! in_array( $action, array( 'tf_pdf_invoices', 'tf_pdf_slips' ), true ) || ! current_user_can( 'edit_shop_orders' ) ) {
			return $redirect;
		}
		$orders = array_filter( array_map( 'wc_get_order', array_slice( array_map( 'absint', (array) $ids ), 0, 200 ) ) );
		if ( $orders ) {
			$this->send( $orders, 'tf_pdf_slips' === $action ? 'slip' : 'invoice', false );
		}
		return $redirect;
	}

	public function list_action( $actions, $order ) {
		$actions['tf_invoice'] = array(
			'url'    => self::url( $order, 'invoice' ),
			'name'   => __( 'Invoice PDF', 'terra-firma' ),
			'action' => 'tf-invoice',
		);
		return $actions;
	}

	public function admin_css() {
		echo '<style>.wc-action-button-tf-invoice::after{font-family:dashicons!important;content:"\f497"!important}</style>';
	}

	/* ---------------- My Account ---------------- */

	public function account_action( $actions, $order ) {
		if ( '' !== (string) $order->get_meta( self::NUMBER_META ) ) {
			$actions['tf_invoice'] = array(
				'url'  => self::url( $order, 'invoice' ),
				'name' => __( 'Invoice', 'terra-firma' ),
			);
		}
		if ( '' !== (string) $order->get_meta( self::CN_META ) && $order->get_total_refunded() > 0 ) {
			$actions['tf_credit'] = array(
				'url'  => self::url( $order, 'credit' ),
				'name' => __( 'Credit note', 'terra-firma' ),
			);
		}
		return $actions;
	}
}

return new TF_Mod_Store_Invoices();

<?php
defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/store/class-tf-store-module.php';

class TF_Mod_Store_Tools extends TF_Store_Module {

	public $id   = 'store_tools';
	public $wide = true;

	public function title() {
		return __( 'Store Tools', 'terra-firma' );
	}

	public function description() {
		return __( 'Handy store chores in one place: export orders or customers to a spreadsheet (CSV), create a batch of unique coupon codes in one go, a “Store” menu in the admin bar, extra Products-list columns, and a spreadsheet-style screen to edit SKUs, prices, stock and weights of many products at once.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 'admin_bar', 'type' => 'checkbox', 'label' => __( 'Add a “Store” menu to the admin bar', 'terra-firma' ), 'default' => true ),
			array(
				'key'     => 'product_cols',
				'type'    => 'multicheck',
				'label'   => __( 'Extra columns in the Products list', 'terra-firma' ),
				'options' => array(
					'qty'   => __( 'Stock quantity', 'terra-firma' ),
					'sales' => __( 'Units sold', 'terra-firma' ),
					'type'  => __( 'Product type', 'terra-firma' ),
					'id'    => __( 'ID', 'terra-firma' ),
				),
				'default' => array(),
			),
			array( 'key' => 'bulk_editor', 'type' => 'checkbox', 'label' => __( 'Add a spreadsheet-style “Bulk edit” screen under Products', 'terra-firma' ), 'default' => true ),
		);
	}

	public function init() {
		parent::init();
		add_action( 'admin_post_tf_export_orders', array( $this, 'export_orders' ) );
		add_action( 'admin_post_tf_export_customers', array( $this, 'export_customers' ) );
		add_action( 'admin_post_tf_make_coupons', array( $this, 'make_coupons' ) );
	}

	protected function hooks() {
		if ( $this->get( 'admin_bar', true ) ) {
			add_action( 'admin_bar_menu', array( $this, 'admin_bar' ), 75 );
		}
		if ( $this->get( 'product_cols', array() ) ) {
			add_filter( 'manage_edit-product_columns', array( $this, 'product_columns' ), 50 );
			add_action( 'manage_product_posts_custom_column', array( $this, 'product_column' ), 10, 2 );
		}
		if ( $this->get( 'bulk_editor', true ) ) {
			add_action( 'admin_menu', array( $this, 'bulk_menu' ), 60 );
			add_action( 'admin_post_tf_bulk_edit', array( $this, 'bulk_save' ) );
		}
	}

	/* ---------------- Card ---------------- */

	public function card_extra() {
		parent::card_extra();
		if ( ! TF_Settings::is_enabled( $this->id ) || ! function_exists( 'wc_get_order_statuses' ) ) {
			return;
		}
		$post = esc_url( admin_url( 'admin-post.php' ) );
		$from = wp_date( 'Y-m-01' );
		$to   = wp_date( 'Y-m-d' );

		echo '<details class="tf-tool"><summary><strong>' . esc_html__( 'Export orders (CSV)', 'terra-firma' ) . '</strong></summary><form method="post" action="' . $post . '">'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
		wp_nonce_field( 'tf_export_orders' );
		echo '<input type="hidden" name="action" value="tf_export_orders" />';
		echo '<p><label>' . esc_html__( 'From', 'terra-firma' ) . ' <input type="date" name="from" value="' . esc_attr( $from ) . '" /></label> <label>' . esc_html__( 'to', 'terra-firma' ) . ' <input type="date" name="to" value="' . esc_attr( $to ) . '" /></label></p><p>';
		foreach ( wc_get_order_statuses() as $k => $v ) {
			$on = in_array( $k, array( 'wc-processing', 'wc-completed', 'wc-on-hold' ), true );
			echo '<label style="margin-right:10px"><input type="checkbox" name="statuses[]" value="' . esc_attr( $k ) . '"' . checked( $on, true, false ) . ' /> ' . esc_html( $v ) . '</label>';
		}
		echo '</p><p><label><input type="checkbox" name="lines" value="1" /> ' . esc_html__( 'One row per product (instead of one row per order)', 'terra-firma' ) . '</label></p>';
		echo '<p><button class="button">' . esc_html__( 'Download CSV', 'terra-firma' ) . '</button></p></form></details>';

		echo '<details class="tf-tool"><summary><strong>' . esc_html__( 'Export customers (CSV)', 'terra-firma' ) . '</strong></summary><form method="post" action="' . $post . '">'; // phpcs:ignore WordPress.Security.EscapeOutput
		wp_nonce_field( 'tf_export_customers' );
		echo '<input type="hidden" name="action" value="tf_export_customers" />';
		echo '<p class="tf-muted tf-small">' . esc_html__( 'Everyone with an account who has the Customer role, with their order count and total spent.', 'terra-firma' ) . '</p>';
		echo '<p><button class="button">' . esc_html__( 'Download CSV', 'terra-firma' ) . '</button></p></form></details>';

		echo '<details class="tf-tool"><summary><strong>' . esc_html__( 'Create coupon codes in bulk', 'terra-firma' ) . '</strong></summary><form method="post" action="' . $post . '">'; // phpcs:ignore WordPress.Security.EscapeOutput
		wp_nonce_field( 'tf_make_coupons' );
		echo '<input type="hidden" name="action" value="tf_make_coupons" />';
		echo '<p><label>' . esc_html__( 'How many', 'terra-firma' ) . ' <input type="number" name="count" value="10" min="1" max="500" class="small-text" /></label> ';
		echo '<label>' . esc_html__( 'Prefix', 'terra-firma' ) . ' <input type="text" name="prefix" value="GIFT-" class="regular-text" style="width:8em" /></label></p>';
		echo '<p><label>' . esc_html__( 'Discount', 'terra-firma' ) . ' <input type="number" name="amount" value="10" min="0" step="0.01" class="small-text" required /></label> <select name="type"><option value="percent">' . esc_html__( '% off the cart', 'terra-firma' ) . '</option><option value="fixed_cart">' . esc_html__( 'Fixed amount off the cart', 'terra-firma' ) . '</option><option value="fixed_product">' . esc_html__( 'Fixed amount off each product', 'terra-firma' ) . '</option></select></p>';
		echo '<p><label>' . esc_html__( 'Each code can be used', 'terra-firma' ) . ' <input type="number" name="uses" value="1" min="0" class="small-text" /> ' . esc_html__( 'times (0 = unlimited)', 'terra-firma' ) . '</label></p>';
		echo '<p><label>' . esc_html__( 'Expires after (days, 0 = never)', 'terra-firma' ) . ' <input type="number" name="days" value="30" min="0" class="small-text" /></label> ';
		echo '<label><input type="checkbox" name="free_shipping" value="1" /> ' . esc_html__( 'Also gives free shipping', 'terra-firma' ) . '</label></p>';
		echo '<p><button class="button">' . esc_html__( 'Create and download the codes', 'terra-firma' ) . '</button></p></form></details>';
	}

	/* ---------------- CSV helpers ---------------- */

	private function csv_start( $name ) {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $name ) . '"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- BOM so Excel reads UTF-8.
		return $out;
	}

	/** Neutralise spreadsheet formulas in user-supplied text. */
	private static function cell( $v ) {
		$v = (string) $v;
		return ( '' !== $v && in_array( $v[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) && ! is_numeric( $v ) ) ? "'" . $v : $v;
	}

	private function row( $out, $cells ) {
		fputcsv( $out, array_map( array( __CLASS__, 'cell' ), $cells ) );
	}

	/* ---------------- Exports ---------------- */

	public function export_orders() {
		if ( ! current_user_can( 'view_woocommerce_reports' ) && ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Sorry, you can’t do that.', 'terra-firma' ) );
		}
		check_admin_referer( 'tf_export_orders' );
		$from     = sanitize_text_field( wp_unslash( $_POST['from'] ?? '' ) );
		$to       = sanitize_text_field( wp_unslash( $_POST['to'] ?? '' ) );
		$valid    = array_keys( wc_get_order_statuses() );
		$statuses = array_values( array_intersect( array_map( 'sanitize_key', (array) wp_unslash( $_POST['statuses'] ?? array() ) ), $valid ) );
		$lines    = ! empty( $_POST['lines'] );
		$range    = ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) ? $from : '2000-01-01' ) . '...' . ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $to ) ? $to : wp_date( 'Y-m-d' ) );
		$out      = $this->csv_start( 'orders-' . str_replace( '...', '-to-', $range ) . '.csv' );
		$head     = array( 'Order', 'Date', 'Status', 'First name', 'Last name', 'Email', 'Phone', 'Company', 'Address', 'City', 'State', 'Postcode', 'Country' );
		$head     = $lines
			? array_merge( $head, array( 'Product', 'SKU', 'Quantity', 'Line total', 'Currency' ) )
			: array_merge( $head, array( 'Items', 'Subtotal', 'Discount', 'Shipping', 'Fees', 'Tax', 'Refunded', 'Total', 'Currency', 'Payment method', 'Coupons', 'Shipping method' ) );
		$this->row( $out, $head );
		$page = 1;
		do {
			$orders = wc_get_orders(
				array(
					'status'       => $statuses ? $statuses : array_keys( wc_get_order_statuses() ),
					'date_created' => $range,
					'limit'        => 200,
					'page'         => $page,
					'orderby'      => 'date',
					'order'        => 'ASC',
					'type'         => 'shop_order',
				)
			);
			foreach ( $orders as $o ) {
				$base = array(
					$o->get_order_number(),
					$o->get_date_created() ? $o->get_date_created()->date_i18n( 'Y-m-d H:i' ) : '',
					wc_get_order_status_name( $o->get_status() ),
					$o->get_billing_first_name(),
					$o->get_billing_last_name(),
					$o->get_billing_email(),
					$o->get_billing_phone(),
					$o->get_billing_company(),
					trim( $o->get_billing_address_1() . ' ' . $o->get_billing_address_2() ),
					$o->get_billing_city(),
					$o->get_billing_state(),
					$o->get_billing_postcode(),
					$o->get_billing_country(),
				);
				if ( $lines ) {
					foreach ( $o->get_items() as $item ) {
						$p = $item->get_product();
						$this->row( $out, array_merge( $base, array( $item->get_name(), $p ? $p->get_sku() : '', $item->get_quantity(), wc_format_decimal( $item->get_total(), 2 ), $o->get_currency() ) ) );
					}
					continue;
				}
				$items = array();
				foreach ( $o->get_items() as $item ) {
					$items[] = $item->get_quantity() . ' x ' . $item->get_name();
				}
				$this->row(
					$out,
					array_merge(
						$base,
						array(
							implode( '; ', $items ),
							wc_format_decimal( $o->get_subtotal(), 2 ),
							wc_format_decimal( $o->get_discount_total(), 2 ),
							wc_format_decimal( $o->get_shipping_total(), 2 ),
							wc_format_decimal( $o->get_total_fees(), 2 ),
							wc_format_decimal( $o->get_total_tax(), 2 ),
							wc_format_decimal( $o->get_total_refunded(), 2 ),
							wc_format_decimal( $o->get_total(), 2 ),
							$o->get_currency(),
							$o->get_payment_method_title(),
							implode( ', ', $o->get_coupon_codes() ),
							$o->get_shipping_method(),
						)
					)
				);
			}
			++$page;
		} while ( count( $orders ) === 200 );
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	public function export_customers() {
		if ( ! current_user_can( 'list_users' ) || ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Sorry, you can’t do that.', 'terra-firma' ) );
		}
		check_admin_referer( 'tf_export_customers' );
		$out = $this->csv_start( 'customers-' . wp_date( 'Y-m-d' ) . '.csv' );
		$this->row( $out, array( 'ID', 'First name', 'Last name', 'Email', 'Phone', 'Company', 'City', 'State', 'Postcode', 'Country', 'Registered', 'Orders', 'Total spent', 'Last order' ) );
		$page = 1;
		do {
			$users = get_users(
				array(
					'role__in' => array( 'customer' ),
					'number'   => 200,
					'paged'    => $page,
					'orderby'  => 'ID',
				)
			);
			foreach ( $users as $u ) {
				$c    = new WC_Customer( $u->ID );
				$last = $c->get_last_order();
				$this->row(
					$out,
					array(
						$u->ID,
						$c->get_first_name(),
						$c->get_last_name(),
						$c->get_email(),
						$c->get_billing_phone(),
						$c->get_billing_company(),
						$c->get_billing_city(),
						$c->get_billing_state(),
						$c->get_billing_postcode(),
						$c->get_billing_country(),
						$u->user_registered,
						$c->get_order_count(),
						wc_format_decimal( $c->get_total_spent(), 2 ),
						$last && $last->get_date_created() ? $last->get_date_created()->date_i18n( 'Y-m-d' ) : '',
					)
				);
			}
			++$page;
		} while ( count( $users ) === 200 );
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	/* ---------------- Coupons ---------------- */

	public function make_coupons() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! current_user_can( 'publish_shop_coupons' ) ) {
			wp_die( esc_html__( 'Sorry, you can’t do that.', 'terra-firma' ) );
		}
		check_admin_referer( 'tf_make_coupons' );
		$count  = min( 500, max( 1, absint( $_POST['count'] ?? 10 ) ) );
		$prefix = strtoupper( preg_replace( '/[^A-Za-z0-9_-]/', '', sanitize_text_field( wp_unslash( $_POST['prefix'] ?? '' ) ) ) );
		$type   = in_array( $_POST['type'] ?? '', array( 'percent', 'fixed_cart', 'fixed_product' ), true ) ? sanitize_key( $_POST['type'] ) : 'percent';
		$amount = (float) wc_format_decimal( sanitize_text_field( wp_unslash( $_POST['amount'] ?? '0' ) ) );
		$uses   = absint( $_POST['uses'] ?? 1 );
		$days   = absint( $_POST['days'] ?? 0 );
		$free   = ! empty( $_POST['free_shipping'] );
		TF_History::$context = sprintf( 'Created %d coupon codes', $count );
		$codes  = array();
		$alpha  = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
		for ( $i = 0; $i < $count; $i++ ) {
			for ( $try = 0; $try < 5; $try++ ) {
				$code = $prefix;
				for ( $k = 0; $k < 8; $k++ ) {
					$code .= $alpha[ random_int( 0, strlen( $alpha ) - 1 ) ];
				}
				if ( ! wc_get_coupon_id_by_code( $code ) ) {
					break;
				}
			}
			$c = new WC_Coupon();
			$c->set_code( $code );
			$c->set_discount_type( $type );
			$c->set_amount( $amount );
			$c->set_free_shipping( $free );
			if ( $uses ) {
				$c->set_usage_limit( $uses );
			}
			if ( $days ) {
				$c->set_date_expires( time() + $days * DAY_IN_SECONDS );
			}
			$c->set_description( __( 'Created in bulk by Terra Firma.', 'terra-firma' ) );
			$c->save();
			$codes[] = $code;
		}
		$out = $this->csv_start( 'coupons-' . wp_date( 'Y-m-d-His' ) . '.csv' );
		$this->row( $out, array( 'Code', 'Type', 'Amount', 'Uses', 'Expires', 'Free shipping' ) );
		foreach ( $codes as $code ) {
			$this->row( $out, array( $code, $type, $amount, $uses ? $uses : 'unlimited', $days ? wp_date( 'Y-m-d', time() + $days * DAY_IN_SECONDS ) : 'never', $free ? 'yes' : 'no' ) );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	/* ---------------- Products list columns ---------------- */

	public function product_columns( $cols ) {
		$labels = array(
			'qty'   => __( 'Qty', 'terra-firma' ),
			'sales' => __( 'Sold', 'terra-firma' ),
			'type'  => __( 'Type', 'terra-firma' ),
			'id'    => __( 'ID', 'terra-firma' ),
		);
		foreach ( (array) $this->get( 'product_cols', array() ) as $c ) {
			if ( isset( $labels[ $c ] ) ) {
				$cols[ 'tf_' . $c ] = $labels[ $c ];
			}
		}
		return $cols;
	}

	public function product_column( $col, $post_id ) {
		if ( ! in_array( $col, array( 'tf_qty', 'tf_sales', 'tf_type', 'tf_id' ), true ) ) {
			return;
		}
		$p = wc_get_product( $post_id );
		if ( ! $p ) {
			return;
		}
		switch ( $col ) {
			case 'tf_qty':
				if ( $p->is_type( 'variable' ) ) {
					$sum = 0;
					$any = false;
					foreach ( $p->get_children() as $cid ) {
						$v = wc_get_product( $cid );
						if ( $v && $v->managing_stock() ) {
							$sum += (int) $v->get_stock_quantity();
							$any  = true;
						}
					}
					echo $any ? esc_html( (string) $sum ) : '<span class="tf-muted">–</span>';
				} else {
					echo $p->managing_stock() ? esc_html( (string) (int) $p->get_stock_quantity() ) : '<span class="tf-muted">–</span>';
				}
				break;
			case 'tf_sales':
				echo esc_html( number_format_i18n( (int) $p->get_total_sales() ) );
				break;
			case 'tf_type':
				$types = wc_get_product_types();
				echo esc_html( $types[ $p->get_type() ] ?? $p->get_type() );
				break;
			case 'tf_id':
				echo esc_html( (string) $p->get_id() );
				break;
		}
	}

	/* ---------------- Bulk editor ---------------- */

	public function bulk_menu() {
		add_submenu_page( 'edit.php?post_type=product', __( 'Bulk edit products', 'terra-firma' ), __( 'Bulk edit', 'terra-firma' ), 'edit_products', 'tf-bulk-edit', array( $this, 'bulk_page' ) );
	}

	private function bulk_fields() {
		return array(
			'sku'     => __( 'SKU', 'terra-firma' ),
			'regular' => __( 'Regular price', 'terra-firma' ),
			'sale'    => __( 'Sale price', 'terra-firma' ),
			'stock'   => __( 'Stock qty', 'terra-firma' ),
			'weight'  => __( 'Weight', 'terra-firma' ),
		);
	}

	private function bulk_value( $p, $field, $meta_key ) {
		switch ( $field ) {
			case 'sku':
				return (string) $p->get_sku( 'edit' );
			case 'regular':
				return (string) $p->get_regular_price( 'edit' );
			case 'sale':
				return (string) $p->get_sale_price( 'edit' );
			case 'stock':
				return $p->managing_stock() ? (string) $p->get_stock_quantity( 'edit' ) : '';
			case 'weight':
				return (string) $p->get_weight( 'edit' );
			case 'meta':
				$v = $p->get_meta( $meta_key );
				return is_scalar( $v ) ? (string) $v : '';
		}
		return '';
	}

	public function bulk_page() {
		if ( ! current_user_can( 'edit_products' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification -- read-only filters.
		$paged = max( 1, absint( $_GET['paged'] ?? 1 ) );
		$s     = sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) );
		$cat   = sanitize_title( wp_unslash( $_GET['cat'] ?? '' ) );
		$meta  = sanitize_key( wp_unslash( $_GET['meta'] ?? '' ) );
		$saved = isset( $_GET['saved'] ) ? absint( $_GET['saved'] ) : null;
		// phpcs:enable
		$args = array(
			'limit'    => 50,
			'page'     => $paged,
			'paginate' => true,
			'status'   => array( 'publish', 'draft', 'private', 'pending' ),
			'type'     => array( 'simple', 'variable', 'external' ),
			'orderby'  => 'title',
			'order'    => 'ASC',
		);
		if ( '' !== $s ) {
			$args['s'] = $s;
		}
		if ( '' !== $cat ) {
			$args['category'] = array( $cat );
		}
		$res    = wc_get_products( $args );
		$rows   = array();
		foreach ( $res->products as $p ) {
			$rows[] = $p;
			if ( $p->is_type( 'variable' ) ) {
				foreach ( $p->get_children() as $cid ) {
					$v = wc_get_product( $cid );
					if ( $v ) {
						$rows[] = $v;
					}
				}
			}
		}
		$fields = $this->bulk_fields();
		if ( '' !== $meta ) {
			$fields['meta'] = $meta;
		}
		echo '<div class="wrap"><h1>' . esc_html__( 'Bulk edit products', 'terra-firma' ) . '</h1>';
		if ( null !== $saved ) {
			/* translators: %d: number of products */
			echo '<div class="notice notice-success"><p>' . esc_html( sprintf( _n( '%d product updated.', '%d products updated.', $saved, 'terra-firma' ), $saved ) ) . '</p></div>';
		}
		echo '<form method="get" style="margin:10px 0"><input type="hidden" name="post_type" value="product" /><input type="hidden" name="page" value="tf-bulk-edit" />';
		echo '<input type="search" name="s" value="' . esc_attr( $s ) . '" placeholder="' . esc_attr__( 'Search products', 'terra-firma' ) . '" /> ';
		wc_product_dropdown_categories(
			array(
				'show_option_none' => __( 'All categories', 'terra-firma' ),
				'option_none_value' => '',
				'selected'         => $cat,
				'name'             => 'cat',
			)
		);
		echo ' <input type="text" name="meta" value="' . esc_attr( $meta ) . '" placeholder="' . esc_attr__( 'Extra field (meta key)', 'terra-firma' ) . '" /> <button class="button">' . esc_html__( 'Show', 'terra-firma' ) . '</button></form>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'tf_bulk_edit' );
		echo '<input type="hidden" name="action" value="tf_bulk_edit" /><input type="hidden" name="meta" value="' . esc_attr( $meta ) . '" /><input type="hidden" name="back" value="' . esc_attr( remove_query_arg( 'saved', wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) ) ) . '" />'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Product', 'terra-firma' ) . '</th>';
		foreach ( $fields as $label ) {
			echo '<th>' . esc_html( $label ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $p ) {
			$id   = $p->get_id();
			$name = $p->is_type( 'variation' ) ? '— ' . wc_get_formatted_variation( $p, true, false ) : $p->get_name();
			echo '<tr><td>' . ( $p->is_type( 'variation' ) ? '' : '<a href="' . esc_url( get_edit_post_link( $id ) ) . '">' ) . esc_html( $name ) . ( $p->is_type( 'variation' ) ? '' : '</a>' ) . '</td>';
			foreach ( array_keys( $fields ) as $f ) {
				$val      = $this->bulk_value( $p, $f, $meta );
				$disabled = ( $p->is_type( 'variable' ) && in_array( $f, array( 'regular', 'sale' ), true ) ) || ( 'stock' === $f && ! $p->managing_stock() );
				echo '<td><input type="text" name="p[' . (int) $id . '][' . esc_attr( $f ) . ']" value="' . esc_attr( $val ) . '" data-orig="' . esc_attr( $val ) . '" style="width:100%;min-width:70px"' . ( $disabled ? ' disabled title="' . esc_attr__( 'Not editable for this product', 'terra-firma' ) . '"' : '' ) . ' /></td>';
			}
			echo '</tr>';
		}
		if ( ! $rows ) {
			echo '<tr><td colspan="' . ( count( $fields ) + 1 ) . '">' . esc_html__( 'No products found.', 'terra-firma' ) . '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<p><button class="button button-primary">' . esc_html__( 'Save changes', 'terra-firma' ) . '</button> <span class="description">' . esc_html__( 'Only fields you change are saved.', 'terra-firma' ) . '</span></p></form>';
		if ( $res->max_num_pages > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post( paginate_links( array( 'base' => add_query_arg( 'paged', '%#%' ), 'format' => '', 'current' => $paged, 'total' => $res->max_num_pages ) ) ) . '</div></div>';
		}
		// Send only changed inputs, so untouched rows can't overwrite edits made elsewhere meanwhile.
		echo "<script>document.querySelector('input[name=action][value=tf_bulk_edit]').form.addEventListener('submit',function(){this.querySelectorAll('input[data-orig]').forEach(function(i){if(i.value===i.dataset.orig){i.disabled=true;}});});</script>";
		echo '</div>';
	}

	public function bulk_save() {
		if ( ! current_user_can( 'edit_products' ) ) {
			wp_die( esc_html__( 'Sorry, you can’t do that.', 'terra-firma' ) );
		}
		check_admin_referer( 'tf_bulk_edit' );
		$meta  = sanitize_key( wp_unslash( $_POST['meta'] ?? '' ) );
		$back  = wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['back'] ?? '' ) ), admin_url( 'edit.php?post_type=product&page=tf-bulk-edit' ) );
		$count = 0;
		TF_History::$context = 'Bulk edited products';
		foreach ( (array) wp_unslash( $_POST['p'] ?? array() ) as $id => $vals ) {
			$p = wc_get_product( absint( $id ) );
			if ( ! $p || ! current_user_can( 'edit_post', $p->is_type( 'variation' ) ? $p->get_parent_id() : $p->get_id() ) || ! is_array( $vals ) ) {
				continue;
			}
			try {
				foreach ( $vals as $f => $v ) {
					$v = sanitize_text_field( (string) $v );
					switch ( $f ) {
						case 'sku':
							$p->set_sku( $v );
							break;
						case 'regular':
							$p->set_regular_price( wc_format_decimal( $v ) );
							break;
						case 'sale':
							$p->set_sale_price( wc_format_decimal( $v ) );
							break;
						case 'stock':
							if ( $p->managing_stock() && '' !== $v ) {
								$p->set_stock_quantity( wc_stock_amount( $v ) );
							}
							break;
						case 'weight':
							$p->set_weight( wc_format_decimal( $v ) );
							break;
						case 'meta':
							// Hidden (underscore) fields need shop-manager rights.
							$allowed = '' !== $meta && ( ! is_protected_meta( $meta, 'post' ) || current_user_can( 'manage_woocommerce' ) );
							if ( $allowed ) {
								$p->update_meta_data( $meta, $v );
							}
							break;
					}
				}
				if ( '' !== (string) $p->get_sale_price( 'edit' ) && (float) $p->get_sale_price( 'edit' ) >= (float) $p->get_regular_price( 'edit' ) ) {
					$p->set_sale_price( '' );
				}
				$p->save();
				++$count;
			} catch ( Exception $e ) {
				continue; // e.g. a duplicate SKU.
			}
		}
		wp_safe_redirect( add_query_arg( 'saved', $count, $back ) );
		exit;
	}

	/* ---------------- Admin bar ---------------- */

	public function admin_bar( $bar ) {
		if ( ! current_user_can( 'edit_shop_orders' ) || ! is_admin_bar_showing() ) {
			return;
		}
		$orders_url = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()
			? admin_url( 'admin.php?page=wc-orders' )
			: admin_url( 'edit.php?post_type=shop_order' );
		$count      = (int) wc_orders_count( 'processing' );
		$badge      = $count ? ' <span class="ab-label awaiting-mod count-' . $count . '" style="background:#d63638;color:#fff;border-radius:9px;padding:0 6px;margin-left:4px;font-size:11px">' . $count . '</span>' : '';
		$bar->add_node(
			array(
				'id'    => 'tf-store',
				'title' => '<span class="ab-icon dashicons dashicons-cart" style="top:2px"></span>' . esc_html__( 'Store', 'terra-firma' ) . $badge,
				'href'  => $orders_url,
			)
		);
		$items = array(
			'orders'   => array( __( 'Orders to process', 'terra-firma' ) . ( $count ? ' (' . $count . ')' : '' ), add_query_arg( 'status', 'wc-processing', $orders_url ) ),
			'all'      => array( __( 'All orders', 'terra-firma' ), $orders_url ),
			'products' => array( __( 'Products', 'terra-firma' ), admin_url( 'edit.php?post_type=product' ) ),
			'new'      => array( __( 'Add product', 'terra-firma' ), admin_url( 'post-new.php?post_type=product' ) ),
			'coupons'  => array( __( 'Coupons', 'terra-firma' ), admin_url( 'edit.php?post_type=shop_coupon' ) ),
			'stats'    => array( __( 'Analytics', 'terra-firma' ), admin_url( 'admin.php?page=wc-admin&path=/analytics/overview' ) ),
			'settings' => array( __( 'WooCommerce settings', 'terra-firma' ), admin_url( 'admin.php?page=wc-settings' ) ),
			'modules'  => array( __( 'Terra Firma store modules', 'terra-firma' ), admin_url( 'admin.php?page=terra-firma-modules#cat-store' ) ),
		);
		foreach ( $items as $k => $it ) {
			$bar->add_node(
				array(
					'id'     => 'tf-store-' . $k,
					'parent' => 'tf-store',
					'title'  => esc_html( $it[0] ),
					'href'   => $it[1],
				)
			);
		}
	}
}

return new TF_Mod_Store_Tools();

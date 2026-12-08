<?php
defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/store/class-tf-store-module.php';

class TF_Mod_Store_Cost_Of_Goods extends TF_Store_Module {

	public $id = 'store_cost_of_goods';

	const META      = '_tf_cost';
	const ITEM_META = '_tf_cost';

	public function title() {
		return __( 'Cost of Goods & Profit', 'terra-firma' );
	}

	public function description() {
		return __( 'Record what each product costs you, then see the margin in the Products list and the profit on every order — plus a 30-day profit summary right here.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 'products_column', 'type' => 'checkbox', 'label' => __( 'Show cost and margin in the Products list', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'orders_column', 'type' => 'checkbox', 'label' => __( 'Show profit in the Orders list', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'include_shipping', 'type' => 'checkbox', 'label' => __( 'Count shipping charged as revenue when working out profit', 'terra-firma' ), 'default' => false ),
		);
	}

	protected function card_note() {
		return __( 'Enter costs under Product data → General (and on each variation). Orders remember the cost at the time of sale.', 'terra-firma' );
	}

	public function card_extra() {
		parent::card_extra();
		if ( ! TF_Settings::is_enabled( $this->id ) || ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		$s = $this->summary( 30 );
		if ( ! $s['orders'] ) {
			echo '<p class="tf-muted tf-small">' . esc_html__( 'No paid orders in the last 30 days yet.', 'terra-firma' ) . '</p>';
			return;
		}
		echo '<p class="tf-small"><strong>' . esc_html__( 'Last 30 days', 'terra-firma' ) . '</strong> — ';
		printf(
			/* translators: 1: orders, 2: revenue, 3: cost, 4: profit, 5: margin */
			esc_html__( '%1$d orders · revenue %2$s · cost %3$s · profit %4$s (%5$s%% margin)', 'terra-firma' ),
			(int) $s['orders'],
			wp_strip_all_tags( wc_price( $s['revenue'] ) ), // phpcs:ignore WordPress.Security.EscapeOutput -- stripped.
			wp_strip_all_tags( wc_price( $s['cost'] ) ), // phpcs:ignore WordPress.Security.EscapeOutput
			wp_strip_all_tags( wc_price( $s['revenue'] - $s['cost'] ) ), // phpcs:ignore WordPress.Security.EscapeOutput
			esc_html( $s['revenue'] > 0 ? (string) round( ( $s['revenue'] - $s['cost'] ) / $s['revenue'] * 100 ) : '0' )
		);
		if ( $s['missing'] ) {
			/* translators: %d: number of order lines */
			echo '<br><span class="tf-muted">' . esc_html( sprintf( __( '%d sold lines had no cost recorded and count as zero cost.', 'terra-firma' ), $s['missing'] ) ) . '</span>';
		}
		echo '</p>';
	}

	protected function hooks() {
		add_action( 'woocommerce_product_options_pricing', array( $this, 'field' ), 30 );
		add_action( 'woocommerce_variation_options_pricing', array( $this, 'variation_field' ), 20, 3 );
		add_action( 'woocommerce_admin_process_product_object', array( $this, 'save' ) );
		add_action( 'woocommerce_save_product_variation', array( $this, 'save_variation' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'stamp_item' ), 20, 4 );
		add_action( 'woocommerce_new_order_item', array( $this, 'stamp_new_item' ), 20, 3 );
		add_action( 'woocommerce_admin_order_totals_after_total', array( $this, 'order_totals' ) );

		if ( $this->get( 'products_column', true ) ) {
			add_filter( 'manage_edit-product_columns', array( $this, 'product_columns' ), 30 );
			add_action( 'manage_product_posts_custom_column', array( $this, 'product_column' ), 10, 2 );
		}
		if ( $this->get( 'orders_column', true ) ) {
			add_filter( 'manage_edit-shop_order_columns', array( $this, 'order_columns' ), 30 );
			add_filter( 'manage_woocommerce_page_wc-orders_columns', array( $this, 'order_columns' ), 30 );
			add_action( 'manage_shop_order_posts_custom_column', array( $this, 'order_column_legacy' ), 10, 2 );
			add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( $this, 'order_column' ), 10, 2 );
		}
	}

	/* ---------------- Product fields ---------------- */

	public function field() {
		woocommerce_wp_text_input(
			array(
				'id'          => self::META,
				'label'       => __( 'Cost of goods', 'terra-firma' ) . ' (' . get_woocommerce_currency_symbol() . ')',
				'data_type'   => 'price',
				'desc_tip'    => true,
				'description' => __( 'What one unit costs you. Never shown to shoppers (Terra Firma).', 'terra-firma' ),
			)
		);
	}

	public function variation_field( $loop, $data, $variation ) {
		woocommerce_wp_text_input(
			array(
				'id'            => self::META . '_v' . $loop,
				'name'          => 'tf_cost[' . $loop . ']',
				'value'         => wc_format_localized_price( get_post_meta( $variation->ID, self::META, true ) ),
				'label'         => __( 'Cost of goods', 'terra-firma' ) . ' (' . get_woocommerce_currency_symbol() . ')',
				'placeholder'   => __( 'Same as parent', 'terra-firma' ),
				'data_type'     => 'price',
				'wrapper_class' => 'form-row form-row-full',
			)
		);
	}

	public function save( $product ) {
		// phpcs:ignore WordPress.Security.NonceVerification -- WooCommerce checks the product form nonce.
		if ( isset( $_POST[ self::META ] ) ) {
			$product->update_meta_data( self::META, wc_format_decimal( sanitize_text_field( wp_unslash( $_POST[ self::META ] ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
		}
	}

	public function save_variation( $variation_id, $i ) {
		// phpcs:ignore WordPress.Security.NonceVerification -- WooCommerce checks the variations nonce.
		if ( isset( $_POST['tf_cost'][ $i ] ) ) {
			update_post_meta( $variation_id, self::META, wc_format_decimal( sanitize_text_field( wp_unslash( $_POST['tf_cost'][ $i ] ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
		}
	}

	/** Unit cost for a product or variation (variations fall back to the parent), or null. */
	public function unit_cost( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return null;
		}
		$c = $product->get_meta( self::META );
		if ( '' === (string) $c && $product->get_parent_id() ) {
			$c = get_post_meta( $product->get_parent_id(), self::META, true );
		}
		return '' === (string) $c ? null : (float) $c;
	}

	/* ---------------- Orders ---------------- */

	public function stamp_item( $item, $cart_item_key, $values, $order ) {
		$cost = $this->unit_cost( $item->get_product() );
		if ( null !== $cost ) {
			$item->update_meta_data( self::ITEM_META, wc_format_decimal( $cost * $item->get_quantity(), wc_get_price_decimals() ) );
		}
	}

	/** Items added in the admin or over the REST API. */
	public function stamp_new_item( $item_id, $item, $order_id ) {
		if ( ! $item instanceof WC_Order_Item_Product || '' !== (string) $item->get_meta( self::ITEM_META ) ) {
			return;
		}
		$cost = $this->unit_cost( $item->get_product() );
		if ( null !== $cost ) {
			wc_update_order_item_meta( $item_id, self::ITEM_META, wc_format_decimal( $cost * $item->get_quantity(), wc_get_price_decimals() ) );
		}
	}

	/** array( revenue, cost, missing_lines ) for one order. */
	public function order_figures( $order ) {
		$cost    = 0.0;
		$missing = 0;
		foreach ( $order->get_items() as $item ) {
			$c = $item->get_meta( self::ITEM_META );
			if ( '' === (string) $c ) {
				$unit = $this->unit_cost( $item->get_product() );
				if ( null === $unit ) {
					++$missing;
					continue;
				}
				$c = $unit * $item->get_quantity();
			}
			// Refunded quantities don't cost us goods.
			$qty      = max( 1, $item->get_quantity() );
			$refunded = abs( (int) $order->get_qty_refunded_for_item( $item->get_id() ) );
			$cost    += (float) $c * max( 0, $qty - $refunded ) / $qty;
		}
		$revenue = (float) $order->get_total() - (float) $order->get_total_tax() - (float) $order->get_total_refunded();
		if ( ! $this->get( 'include_shipping', false ) ) {
			$revenue -= (float) $order->get_shipping_total();
		}
		return array( $revenue, $cost, $missing );
	}

	public function order_totals( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		list( $rev, $cost ) = $this->order_figures( $order );
		echo '<tr><td class="label">' . esc_html__( 'Cost of goods:', 'terra-firma' ) . '</td><td width="1%"></td><td class="total">' . wp_kses_post( wc_price( $cost, array( 'currency' => $order->get_currency() ) ) ) . '</td></tr>';
		echo '<tr><td class="label">' . esc_html__( 'Profit:', 'terra-firma' ) . '</td><td width="1%"></td><td class="total"><strong>' . wp_kses_post( wc_price( $rev - $cost, array( 'currency' => $order->get_currency() ) ) ) . '</strong></td></tr>';
	}

	public function order_columns( $cols ) {
		$out = array();
		foreach ( $cols as $k => $v ) {
			$out[ $k ] = $v;
			if ( 'order_total' === $k ) {
				$out['tf_profit'] = __( 'Profit', 'terra-firma' );
			}
		}
		if ( ! isset( $out['tf_profit'] ) ) {
			$out['tf_profit'] = __( 'Profit', 'terra-firma' );
		}
		return $out;
	}

	public function order_column( $col, $order ) {
		if ( 'tf_profit' !== $col ) {
			return;
		}
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order );
		if ( ! $order ) {
			return;
		}
		list( $rev, $cost, $missing ) = $this->order_figures( $order );
		echo wp_kses_post( wc_price( $rev - $cost, array( 'currency' => $order->get_currency() ) ) );
		if ( $missing ) {
			echo ' <span class="tf-muted" title="' . esc_attr__( 'Some items have no cost recorded', 'terra-firma' ) . '">*</span>';
		}
	}

	public function order_column_legacy( $col, $post_id ) {
		$this->order_column( $col, $post_id );
	}

	/* ---------------- Products list ---------------- */

	public function product_columns( $cols ) {
		$out = array();
		foreach ( $cols as $k => $v ) {
			$out[ $k ] = $v;
			if ( 'price' === $k ) {
				$out['tf_cost'] = __( 'Cost / margin', 'terra-firma' );
			}
		}
		return isset( $out['tf_cost'] ) ? $out : $out + array( 'tf_cost' => __( 'Cost / margin', 'terra-firma' ) );
	}

	public function product_column( $col, $post_id ) {
		if ( 'tf_cost' !== $col ) {
			return;
		}
		$product = wc_get_product( $post_id );
		$cost    = $this->unit_cost( $product );
		if ( null === $cost ) {
			echo '<span class="tf-muted">–</span>';
			return;
		}
		$price = (float) $product->get_price( 'edit' );
		echo wp_kses_post( wc_price( $cost ) );
		if ( $price > 0 ) {
			echo '<br><span class="tf-muted">' . esc_html( round( ( $price - $cost ) / $price * 100 ) . '%' ) . '</span>';
		}
	}

	/* ---------------- Summary ---------------- */

	private function summary( $days ) {
		$key = 'tf_cog_summary_' . $days;
		$hit = get_transient( $key );
		if ( is_array( $hit ) ) {
			return $hit;
		}
		$out    = array(
			'orders'  => 0,
			'revenue' => 0.0,
			'cost'    => 0.0,
			'missing' => 0,
		);
		// Every paid order in the period, 250 at a time (the result is cached for 10 minutes).
		$page = 1;
		do {
			$orders = wc_get_orders(
				array(
					'limit'        => 250,
					'page'         => $page,
					'paginate'     => false,
					'orderby'      => 'ID',
					'order'        => 'ASC',
					'status'       => wc_get_is_paid_statuses(),
					'date_created' => '>' . ( time() - $days * DAY_IN_SECONDS ),
					'type'         => 'shop_order',
				)
			);
			foreach ( $orders as $order ) {
				list( $rev, $cost, $missing ) = $this->order_figures( $order );
				++$out['orders'];
				$out['revenue'] += $rev;
				$out['cost']    += $cost;
				$out['missing'] += $missing;
			}
			++$page;
		} while ( count( $orders ) === 250 );
		set_transient( $key, $out, 10 * MINUTE_IN_SECONDS );
		return $out;
	}
}

return new TF_Mod_Store_Cost_Of_Goods();

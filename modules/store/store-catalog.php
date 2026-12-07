<?php
defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/store/class-tf-store-module.php';

class TF_Mod_Store_Catalog extends TF_Store_Module {

	public $id = 'store_catalog';

	public function title() {
		return __( 'Shop Catalog', 'terra-firma' );
	}

	public function description() {
		return __( 'Control the shop pages: products per page (with a picker for shoppers), columns, sorting options (add “Name”, “SKU” and “In stock first”), hide add-to-cart buttons, members-only buying and prices, where shoppers go after adding to the cart, the quantity box, SKU search and automatic SKUs.', 'terra-firma' );
	}

	private function sort_options() {
		return array(
			'menu_order' => __( 'Default sorting', 'terra-firma' ),
			'popularity' => __( 'Popularity', 'terra-firma' ),
			'rating'     => __( 'Average rating', 'terra-firma' ),
			'date'       => __( 'Latest', 'terra-firma' ),
			'price'      => __( 'Price: low to high', 'terra-firma' ),
			'price-desc' => __( 'Price: high to low', 'terra-firma' ),
			'title'      => __( 'Name: A to Z', 'terra-firma' ),
			'sku'        => __( 'SKU', 'terra-firma' ),
			'stock'      => __( 'In stock first', 'terra-firma' ),
		);
	}

	public function fields() {
		return array(
			array( 'key' => 's_grid', 'type' => 'section', 'label' => __( 'Shop grid', 'terra-firma' ) ),
			array( 'key' => 'per_page', 'type' => 'number', 'label' => __( 'Products per page (0 = theme default)', 'terra-firma' ), 'default' => 0, 'min' => 0, 'max' => 200 ),
			array( 'key' => 'per_page_choices', 'type' => 'text', 'label' => __( 'Let shoppers choose (comma-separated, blank = no picker)', 'terra-firma' ), 'default' => '', 'placeholder' => '12, 24, 48' ),
			array( 'key' => 'columns', 'type' => 'number', 'label' => __( 'Products per row (0 = theme default)', 'terra-firma' ), 'default' => 0, 'min' => 0, 'max' => 8, 'description' => __( 'Some themes set their own columns and ignore this.', 'terra-firma' ) ),

			array( 'key' => 'hide_cat_count', 'type' => 'checkbox', 'label' => __( 'Hide the product counts next to category names', 'terra-firma' ), 'default' => false ),
			array( 'key' => 'shop_exclude_cats', 'type' => 'text', 'label' => __( 'Keep these categories off the main shop page (slugs; they still have their own pages)', 'terra-firma' ), 'default' => '', 'placeholder' => 'gift-cards, spare-parts' ),

			array( 'key' => 's_sort', 'type' => 'section', 'label' => __( 'Sorting', 'terra-firma' ) ),
			array( 'key' => 'sort_hide_dropdown', 'type' => 'checkbox', 'label' => __( 'Hide the sorting dropdown', 'terra-firma' ), 'default' => false ),
			array(
				'key'     => 'sort_default',
				'type'    => 'select',
				'label'   => __( 'Default order', 'terra-firma' ),
				'options' => array_merge( array( '' => __( 'Keep WooCommerce’s setting', 'terra-firma' ) ), $this->sort_options() ),
				'default' => '',
			),
			array(
				'key'     => 'sort_add',
				'type'    => 'multicheck',
				'label'   => __( 'Add these sorting options', 'terra-firma' ),
				'options' => array(
					'title' => __( 'Name: A to Z', 'terra-firma' ),
					'sku'   => __( 'SKU', 'terra-firma' ),
					'stock' => __( 'In stock first', 'terra-firma' ),
				),
				'default' => array(),
			),
			array(
				'key'     => 'sort_remove',
				'type'    => 'multicheck',
				'label'   => __( 'Remove these sorting options', 'terra-firma' ),
				'options' => array(
					'popularity' => __( 'Popularity', 'terra-firma' ),
					'rating'     => __( 'Average rating', 'terra-firma' ),
					'date'       => __( 'Latest', 'terra-firma' ),
					'price'      => __( 'Price: low to high', 'terra-firma' ),
					'price-desc' => __( 'Price: high to low', 'terra-firma' ),
				),
				'default' => array(),
			),

			array( 'key' => 's_buttons', 'type' => 'section', 'label' => __( 'Add-to-cart buttons', 'terra-firma' ) ),
			array( 'key' => 'hide_atc_loop', 'type' => 'checkbox', 'label' => __( 'Hide add-to-cart buttons in the shop (shoppers open the product to buy)', 'terra-firma' ), 'default' => false ),
			array( 'key' => 'hide_atc_single', 'type' => 'checkbox', 'label' => __( 'Hide add-to-cart on product pages (catalogue mode)', 'terra-firma' ), 'default' => false ),
			array( 'key' => 'hide_qty', 'type' => 'checkbox', 'label' => __( 'Hide the quantity box on product pages', 'terra-firma' ), 'default' => false ),
			array(
				'key'     => 'redirect',
				'type'    => 'select',
				'label'   => __( 'After adding to the cart, take shoppers to', 'terra-firma' ),
				'options' => array(
					''         => __( 'Stay on the page (WooCommerce setting)', 'terra-firma' ),
					'cart'     => __( 'The cart', 'terra-firma' ),
					'checkout' => __( 'The checkout', 'terra-firma' ),
					'url'      => __( 'A page of my choice', 'terra-firma' ),
				),
				'default' => '',
				'description' => __( 'If Slick Cart’s slide-out cart is on, it opens instead.', 'terra-firma' ),
			),
			array( 'key' => 'redirect_url', 'type' => 'url', 'label' => __( 'That page’s address', 'terra-firma' ), 'default' => '' ),

			array( 'key' => 's_sku', 'type' => 'section', 'label' => __( 'SKUs', 'terra-firma' ) ),
			array( 'key' => 'sku_search', 'type' => 'checkbox', 'label' => __( 'Let the shop search find products by SKU', 'terra-firma' ), 'default' => false ),
			array( 'key' => 'sku_auto', 'type' => 'checkbox', 'label' => __( 'Give products without a SKU one automatically when saved', 'terra-firma' ), 'default' => false ),
			array(
				'key'     => 'sku_format',
				'type'    => 'select',
				'label'   => __( 'SKU made from', 'terra-firma' ),
				'options' => array(
					'id'   => __( 'Prefix + product ID (e.g. TF-123)', 'terra-firma' ),
					'slug' => __( 'Prefix + product slug (e.g. TF-blue-mug)', 'terra-firma' ),
				),
				'default' => 'id',
			),
			array( 'key' => 'sku_prefix', 'type' => 'text', 'label' => __( 'Prefix', 'terra-firma' ), 'default' => '' ),
			array( 'key' => 'sku_variations', 'type' => 'checkbox', 'label' => __( 'Also give variations their own SKU (parent SKU + -1, -2…)', 'terra-firma' ), 'default' => false ),

			array( 'key' => 's_members', 'type' => 'section', 'label' => __( 'Members only', 'terra-firma' ) ),
			array( 'key' => 'guests_no_buy', 'type' => 'checkbox', 'label' => __( 'Only logged-in customers can buy', 'terra-firma' ), 'default' => false ),
			array( 'key' => 'guests_no_price', 'type' => 'checkbox', 'label' => __( 'Hide prices from visitors who aren’t logged in', 'terra-firma' ), 'default' => false ),
			array( 'key' => 'guest_buy_text', 'type' => 'text', 'label' => __( 'Button text for visitors', 'terra-firma' ), 'default' => __( 'Log in to buy', 'terra-firma' ) ),
			array( 'key' => 'guest_price_text', 'type' => 'text', 'label' => __( 'Text in place of the price', 'terra-firma' ), 'default' => __( 'Log in to see prices', 'terra-firma' ) ),
		);
	}

	protected function hooks() {
		if ( (int) $this->get( 'per_page', 0 ) > 0 || $this->choices() ) {
			add_filter( 'loop_shop_per_page', array( $this, 'per_page' ), 30 );
		}
		if ( $this->choices() ) {
			add_action( 'woocommerce_before_shop_loop', array( $this, 'per_page_picker' ), 25 );
		}
		if ( $this->get( 'hide_cat_count', false ) ) {
			add_filter( 'woocommerce_subcategory_count_html', '__return_empty_string', 20 );
		}
		if ( '' !== trim( (string) $this->get( 'shop_exclude_cats', '' ) ) ) {
			add_action( 'woocommerce_product_query', array( $this, 'shop_exclude' ), 20 );
		}
		if ( (int) $this->get( 'columns', 0 ) > 0 ) {
			add_filter( 'loop_shop_columns', array( $this, 'columns' ), 30 );
		}

		add_filter( 'woocommerce_catalog_orderby', array( $this, 'orderby_options' ), 20 );
		add_filter( 'woocommerce_default_catalog_orderby_options', array( $this, 'orderby_options' ), 20 );
		add_filter( 'woocommerce_get_catalog_ordering_args', array( $this, 'ordering_args' ), 20, 3 );
		if ( '' !== $this->get( 'sort_default', '' ) ) {
			add_filter( 'woocommerce_default_catalog_orderby', array( $this, 'default_orderby' ), 20 );
		}

		add_filter( 'woocommerce_loop_add_to_cart_link', array( $this, 'loop_button' ), 20, 2 );
		add_action( 'wp', array( $this, 'single_button' ) );
		add_filter( 'woocommerce_is_purchasable', array( $this, 'purchasable' ), 20, 2 );
		if ( $this->get( 'guests_no_price', false ) ) {
			add_filter( 'woocommerce_get_price_html', array( $this, 'guest_price' ), 200, 2 );
		}
		if ( $this->get( 'hide_qty', false ) ) {
			add_action( 'wp_head', array( $this, 'qty_css' ) );
		}

		if ( $this->get( 'sku_search', false ) ) {
			add_filter( 'posts_search', array( $this, 'sku_search' ), 20, 2 );
		}
		if ( $this->get( 'sku_auto', false ) ) {
			add_action( 'woocommerce_after_product_object_save', array( $this, 'auto_sku' ), 20 );
		}
		if ( '' !== $this->get( 'redirect', '' ) ) {
			add_filter( 'woocommerce_add_to_cart_redirect', array( $this, 'redirect_url' ), 20, 2 );
			add_filter( 'option_woocommerce_cart_redirect_after_add', array( $this, 'force_redirect_option' ) );
			add_filter( 'woocommerce_get_script_data', array( $this, 'script_data' ), 20, 2 );
		}
	}

	/* ---------------- Grid ---------------- */

	/** Shopper-selectable page sizes, as integers. */
	private function choices() {
		$out = array();
		foreach ( explode( ',', (string) $this->get( 'per_page_choices', '' ) ) as $n ) {
			$n = (int) trim( $n );
			if ( $n > 0 && $n <= 200 ) {
				$out[] = $n;
			}
		}
		return array_values( array_unique( $out ) );
	}

	public function per_page( $n ) {
		$choices = $this->choices();
		// phpcs:ignore WordPress.Security.NonceVerification -- read-only display choice.
		$asked = isset( $_GET['per_page'] ) ? (int) $_GET['per_page'] : 0;
		if ( $asked && in_array( $asked, $choices, true ) ) {
			return $asked;
		}
		$set = (int) $this->get( 'per_page', 0 );
		if ( $set > 0 ) {
			return $set;
		}
		return $choices ? $choices[0] : $n;
	}

	public function per_page_picker() {
		if ( ! wc_get_loop_prop( 'is_paginated' ) || ! woocommerce_products_will_display() ) {
			return;
		}
		$current = (int) apply_filters( 'loop_shop_per_page', wc_get_default_products_per_row() * wc_get_default_product_rows_per_page() );
		echo '<form class="tf-per-page" method="get" style="display:inline-block;margin:0 1em 1em 0">';
		echo '<label><span class="screen-reader-text">' . esc_html__( 'Products per page', 'terra-firma' ) . '</span>';
		echo '<select name="per_page" onchange="this.form.submit()">';
		foreach ( $this->choices() as $n ) {
			/* translators: %d: number of products */
			echo '<option value="' . esc_attr( (string) $n ) . '"' . selected( $current, $n, false ) . '>' . esc_html( sprintf( __( 'Show %d', 'terra-firma' ), $n ) ) . '</option>';
		}
		echo '</select></label>';
		wc_query_string_form_fields( null, array( 'per_page', 'submit', 'paged', 'product-page' ) );
		echo '<noscript><button type="submit" class="button">' . esc_html__( 'Go', 'terra-firma' ) . '</button></noscript></form>';
	}

	public function shop_exclude( $q ) {
		if ( ! is_shop() || is_search() ) {
			return;
		}
		$slugs = array_filter( array_map( 'sanitize_title', array_map( 'trim', explode( ',', (string) $this->get( 'shop_exclude_cats', '' ) ) ) ) );
		if ( ! $slugs ) {
			return;
		}
		$tax   = (array) $q->get( 'tax_query' );
		$tax[] = array(
			'taxonomy' => 'product_cat',
			'field'    => 'slug',
			'terms'    => $slugs,
			'operator' => 'NOT IN',
		);
		$q->set( 'tax_query', $tax );
	}

	public function columns() {
		return (int) $this->get( 'columns', 4 );
	}

	/* ---------------- Sorting ---------------- */

	public function orderby_options( $options ) {
		$labels = $this->sort_options();
		foreach ( (array) $this->get( 'sort_add', array() ) as $key ) {
			if ( isset( $labels[ $key ] ) ) {
				$options[ $key ] = $labels[ $key ];
			}
		}
		foreach ( (array) $this->get( 'sort_remove', array() ) as $key ) {
			unset( $options[ $key ] );
		}
		$default = $this->get( 'sort_default', '' );
		if ( '' !== $default && ! isset( $options[ $default ] ) && isset( $labels[ $default ] ) ) {
			$options[ $default ] = $labels[ $default ];
		}
		return $options;
	}

	public function default_orderby( $orderby ) {
		return (string) $this->get( 'sort_default', $orderby );
	}

	public function ordering_args( $args, $orderby = '', $order = '' ) {
		if ( '' === $orderby ) {
			// phpcs:ignore WordPress.Security.NonceVerification -- read-only sort choice.
			$orderby = isset( $_GET['orderby'] ) ? wc_clean( wp_unslash( $_GET['orderby'] ) ) : '';
		}
		switch ( $orderby ) {
			case 'title':
				$args['orderby']  = 'title';
				$args['order']    = 'DESC' === strtoupper( (string) $order ) ? 'DESC' : 'ASC';
				$args['meta_key'] = ''; // phpcs:ignore WordPress.DB.SlowDBQuery
				break;
			case 'sku':
			case 'stock':
				// Sort through WooCommerce's product lookup table, so products without a SKU still show (last).
				$this->sort_column = 'sku' === $orderby ? 'sku' : 'stock_status';
				$args['orderby']   = 'menu_order title';
				$args['order']     = 'ASC';
				$args['meta_key']  = ''; // phpcs:ignore WordPress.DB.SlowDBQuery
				add_filter( 'posts_clauses', array( $this, 'lookup_clauses' ), 20, 2 );
				break;
		}
		return $args;
	}

	/** Column of wc_product_meta_lookup to sort by for the current shop query. */
	private $sort_column = '';

	public function lookup_clauses( $clauses, $query = null ) {
		global $wpdb;
		$is_products = $query instanceof WP_Query && ( 'product_query' === $query->get( 'wc_query' ) || in_array( 'product', (array) $query->get( 'post_type' ), true ) );
		if ( ! $is_products ) {
			return $clauses; // Some other query ran first; wait for the product query.
		}
		remove_filter( 'posts_clauses', array( $this, 'lookup_clauses' ), 20 );
		if ( '' === $this->sort_column || empty( $wpdb->wc_product_meta_lookup ) ) {
			return $clauses;
		}
		if ( false === strpos( $clauses['join'], 'wc_product_meta_lookup' ) ) {
			$clauses['join'] .= " LEFT JOIN {$wpdb->wc_product_meta_lookup} wc_product_meta_lookup ON {$wpdb->posts}.ID = wc_product_meta_lookup.product_id ";
		}
		$col                = 'wc_product_meta_lookup.' . $this->sort_column;
		$empty_last         = 'sku' === $this->sort_column ? "( {$col} IS NULL OR {$col} = '' ) ASC, " : '';
		$clauses['orderby'] = $empty_last . $col . " ASC, {$wpdb->posts}.menu_order ASC, {$wpdb->posts}.post_title ASC";
		return $clauses;
	}

	/* ---------------- SKUs ---------------- */

	public function sku_search( $search, $query ) {
		global $wpdb;
		if ( '' === $search || is_admin() || ! $query->is_main_query() || ! $query->is_search() || empty( $wpdb->wc_product_meta_lookup ) ) {
			return $search;
		}
		$pt = (array) $query->get( 'post_type' );
		if ( $pt && ! in_array( 'product', $pt, true ) && ! in_array( 'any', $pt, true ) ) {
			return $search;
		}
		$term = trim( (string) $query->get( 's' ) );
		if ( '' === $term || strlen( $term ) < 2 ) {
			return $search;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT l.product_id, p.post_parent FROM {$wpdb->wc_product_meta_lookup} l JOIN {$wpdb->posts} p ON p.ID = l.product_id WHERE l.sku LIKE %s LIMIT 200", '%' . $wpdb->esc_like( $term ) . '%' ) );
		$ids  = array();
		foreach ( (array) $rows as $r ) {
			$ids[] = (int) ( $r->post_parent ? $r->post_parent : $r->product_id );
		}
		$ids = array_unique( array_filter( $ids ) );
		if ( ! $ids ) {
			return $search;
		}
		$in = implode( ',', array_map( 'intval', $ids ) );
		return preg_replace( '/^\s*AND\s*\(/', " AND ( {$wpdb->posts}.ID IN ({$in}) OR ", $search, 1 );
	}

	private function make_sku( $product ) {
		$prefix = (string) $this->get( 'sku_prefix', '' );
		$core   = 'slug' === $this->get( 'sku_format', 'id' ) && $product->get_slug() ? $product->get_slug() : (string) $product->get_id();
		return $prefix . $core;
	}

	private function try_sku( $product, $sku ) {
		$base = $sku;
		for ( $i = 2; $i < 50; $i++ ) {
			if ( wc_product_has_unique_sku( $product->get_id(), $sku ) ) {
				break;
			}
			$sku = $base . '-' . $i;
		}
		try {
			$product->set_sku( $sku );
			return true;
		} catch ( Exception $e ) {
			return false;
		}
	}

	public function auto_sku( $product ) {
		static $busy = false;
		if ( $busy || ! $product instanceof WC_Product || ! $product->get_id() || in_array( $product->get_status(), array( 'auto-draft', 'trash' ), true ) ) {
			return;
		}
		$busy = true;
		if ( $product->is_type( 'variation' ) ) {
			if ( $this->get( 'sku_variations', false ) && '' === (string) $product->get_sku( 'edit' ) ) {
				$parent = wc_get_product( $product->get_parent_id() );
				if ( $parent && '' !== (string) $parent->get_sku( 'edit' ) ) {
					$pos = array_search( $product->get_id(), $parent->get_children(), true );
					if ( $this->try_sku( $product, $parent->get_sku( 'edit' ) . '-' . ( false === $pos ? $product->get_id() : $pos + 1 ) ) ) {
						$product->save();
					}
				}
			}
		} elseif ( '' === (string) $product->get_sku( 'edit' ) ) {
			if ( $this->try_sku( $product, $this->make_sku( $product ) ) ) {
				$product->save();
			}
		}
		$busy = false;
	}

	/* ---------------- Buttons and members ---------------- */

	private function guest_blocked() {
		return $this->get( 'guests_no_buy', false ) && ! is_user_logged_in();
	}

	private function login_url() {
		$account = wc_get_page_permalink( 'myaccount' );
		return $account ? $account : wp_login_url( get_permalink() );
	}

	public function loop_button( $html, $product = null ) {
		if ( $this->guest_blocked() ) {
			return sprintf(
				'<a href="%s" class="button tf-login-to-buy">%s</a>',
				esc_url( $this->login_url() ),
				esc_html( (string) $this->get( 'guest_buy_text', __( 'Log in to buy', 'terra-firma' ) ) )
			);
		}
		return $this->get( 'hide_atc_loop', false ) ? '' : $html;
	}

	public function single_button() {
		if ( ! is_product() ) {
			return;
		}
		if ( $this->get( 'hide_atc_single', false ) || $this->guest_blocked() ) {
			remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_add_to_cart', 30 );
		}
		if ( $this->guest_blocked() ) {
			add_action( 'woocommerce_single_product_summary', array( $this, 'single_login_button' ), 30 );
		}
	}

	public function single_login_button() {
		printf(
			'<p class="tf-login-to-buy-wrap"><a href="%s" class="button alt tf-login-to-buy">%s</a></p>',
			esc_url( $this->login_url() ),
			esc_html( (string) $this->get( 'guest_buy_text', __( 'Log in to buy', 'terra-firma' ) ) )
		);
	}

	public function purchasable( $purchasable, $product = null ) {
		if ( $this->guest_blocked() && $this->front() ) {
			return false;
		}
		if ( $this->get( 'hide_atc_single', false ) && $this->get( 'hide_atc_loop', false ) && $this->front() ) {
			return false; // Full catalogue mode: nothing can be added.
		}
		return $purchasable;
	}

	public function guest_price( $html, $product = null ) {
		if ( is_user_logged_in() || ! $this->front() ) {
			return $html;
		}
		return sprintf(
			'<a class="tf-login-for-price" href="%s">%s</a>',
			esc_url( $this->login_url() ),
			esc_html( (string) $this->get( 'guest_price_text', __( 'Log in to see prices', 'terra-firma' ) ) )
		);
	}

	public function qty_css() {
		if ( is_product() ) {
			echo '<style id="tf-hide-qty">.single-product form.cart:not(.grouped_form) .quantity{display:none!important}</style>';
		}
	}

	/* ---------------- Redirect after add ---------------- */

	private function target() {
		switch ( $this->get( 'redirect', '' ) ) {
			case 'cart':
				return wc_get_cart_url();
			case 'checkout':
				return wc_get_checkout_url();
			case 'url':
				$url = (string) $this->get( 'redirect_url', '' );
				return '' !== $url ? $url : '';
		}
		return '';
	}

	public function redirect_url( $url, $product = null ) {
		$t = $this->target();
		return '' !== $t ? wp_validate_redirect( $t, $url ) : $url;
	}

	public function force_redirect_option( $value ) {
		return '' !== $this->target() ? 'yes' : $value;
	}

	public function script_data( $params, $handle ) {
		if ( 'wc-add-to-cart' === $handle && is_array( $params ) ) {
			$t = $this->target();
			if ( '' !== $t ) {
				$params['cart_url']                = esc_url_raw( wp_validate_redirect( $t, wc_get_cart_url() ) );
				$params['cart_redirect_after_add'] = 'yes';
			}
		}
		return $params;
	}
}

return new TF_Mod_Store_Catalog();

<?php
defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/store/class-tf-store-module.php';

class TF_Mod_Store_Access extends TF_Store_Module {

	public $id = 'store_access';

	const MAP     = 'tf_restricted_products';
	const COUNTRY = 'tf_country_hidden_products';

	public function title() {
		return __( 'Product Access & Sale Windows', 'terra-firma' );
	}

	public function description() {
		return __( 'Show some products only to certain user roles (wholesale, members, staff) or hide them in certain countries — hidden everywhere else, including search and related products — and sell products only between two dates, like a limited drop or a seasonal item.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array(
				'key'     => 'blocked',
				'type'    => 'select',
				'label'   => __( 'When someone opens a product they can’t see', 'terra-firma' ),
				'options' => array(
					'login' => __( 'Ask them to log in (visitors), otherwise “not found”', 'terra-firma' ),
					'404'   => __( 'Show “page not found”', 'terra-firma' ),
					'shop'  => __( 'Send them to the shop', 'terra-firma' ),
				),
				'default' => 'login',
			),
			array( 'key' => 'before_text', 'type' => 'text', 'label' => __( 'Message before the sale window opens ({date})', 'terra-firma' ), 'default' => __( 'Available from {date}', 'terra-firma' ) ),
			array( 'key' => 'after_text', 'type' => 'text', 'label' => __( 'Message after it closes', 'terra-firma' ), 'default' => __( 'This product is no longer available.', 'terra-firma' ) ),
		);
	}

	protected function card_note() {
		return __( 'Set it per product under Product data → Access. Hiding by country uses Cloudflare’s country header or WooCommerce geolocation; with page caching on, cached shop pages can’t vary by country.', 'terra-firma' );
	}

	protected function hooks() {
		add_filter( 'woocommerce_product_data_tabs', array( $this, 'tab' ) );
		add_action( 'woocommerce_product_data_panels', array( $this, 'panel' ) );
		add_action( 'woocommerce_admin_process_product_object', array( $this, 'save' ) );

		add_action( 'woocommerce_product_query', array( $this, 'shop_query' ) );
		add_action( 'pre_get_posts', array( $this, 'search_query' ) );
		add_filter( 'woocommerce_shortcode_products_query', array( $this, 'shortcode_query' ) );
		add_filter( 'woocommerce_related_products', array( $this, 'filter_ids' ), 30 );
		add_filter( 'woocommerce_product_get_upsell_ids', array( $this, 'filter_ids' ), 30 );
		add_filter( 'woocommerce_product_get_cross_sell_ids', array( $this, 'filter_ids' ), 30 );
		add_action( 'template_redirect', array( $this, 'guard' ), 5 );
		add_filter( 'woocommerce_is_purchasable', array( $this, 'purchasable' ), 40, 2 );
		add_filter( 'woocommerce_variation_is_purchasable', array( $this, 'purchasable' ), 40, 2 );
		add_action( 'woocommerce_single_product_summary', array( $this, 'window_message' ), 29 );
	}

	/* ---------------- Product screen ---------------- */

	public function tab( $tabs ) {
		$tabs['tf_access'] = array(
			'label'    => __( 'Access', 'terra-firma' ),
			'target'   => 'tf_access_panel',
			'class'    => array(),
			'priority' => 87,
		);
		return $tabs;
	}

	public function panel() {
		global $post;
		$roles = (array) get_post_meta( $post->ID, '_tf_roles', true );
		echo '<div id="tf_access_panel" class="panel woocommerce_options_panel hidden"><div class="options_group">';
		echo '<input type="hidden" name="tf_access_present" value="1" />';
		echo '<p class="form-field"><label for="tf_roles">' . esc_html__( 'Only visible to', 'terra-firma' ) . '</label><select id="tf_roles" name="tf_roles[]" multiple class="wc-enhanced-select" style="width:60%" data-placeholder="' . esc_attr__( 'Everyone', 'terra-firma' ) . '">';
		foreach ( $this->role_options() as $slug => $name ) {
			echo '<option value="' . esc_attr( $slug ) . '"' . selected( in_array( $slug, $roles, true ), true, false ) . '>' . esc_html( $name ) . '</option>';
		}
		echo '</select> ' . wc_help_tip( __( 'Leave empty for everyone. Administrators and shop managers always see every product.', 'terra-firma' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput -- wc_help_tip escapes.
		woocommerce_wp_text_input(
			array(
				'id'          => '_tf_hide_countries',
				'label'       => __( 'Hide in these countries', 'terra-firma' ),
				'placeholder' => 'US, CA',
				'description' => __( 'Two-letter country codes, comma-separated.', 'terra-firma' ),
				'desc_tip'    => true,
			)
		);
		woocommerce_wp_text_input(
			array(
				'id'    => '_tf_sell_from',
				'label' => __( 'Sell from', 'terra-firma' ),
				'type'  => 'date',
			)
		);
		woocommerce_wp_text_input(
			array(
				'id'          => '_tf_sell_until',
				'label'       => __( 'Sell until', 'terra-firma' ),
				'type'        => 'date',
				'description' => __( 'Outside these dates the product stays visible but can’t be bought.', 'terra-firma' ),
				'desc_tip'    => true,
			)
		);
		echo '</div></div>';
	}

	public function save( $product ) {
		// phpcs:disable WordPress.Security.NonceVerification -- WooCommerce checks the product form nonce.
		if ( empty( $_POST['tf_access_present'] ) ) {
			return;
		}
		$valid = array_keys( $this->role_options() );
		$roles = array_values( array_intersect( array_map( 'sanitize_key', (array) wp_unslash( $_POST['tf_roles'] ?? array() ) ), $valid ) );
		$product->update_meta_data( '_tf_roles', $roles );
		$product->update_meta_data( '_tf_restricted', $roles ? 'yes' : 'no' );
		foreach ( array( '_tf_sell_from', '_tf_sell_until' ) as $k ) {
			$d = sanitize_text_field( wp_unslash( $_POST[ $k ] ?? '' ) );
			$product->update_meta_data( $k, preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) ? $d : '' );
		}
		// phpcs:enable
		$cc = array_values( array_filter( array_map( 'strtoupper', array_map( 'trim', explode( ',', sanitize_text_field( wp_unslash( $_POST['_tf_hide_countries'] ?? '' ) ) ) ) ), function ( $c ) { // phpcs:ignore WordPress.Security.NonceVerification
			return (bool) preg_match( '/^[A-Z]{2}$/', $c );
		} ) );
		$product->update_meta_data( '_tf_hide_countries', implode( ', ', $cc ) );
		$cmap = (array) get_option( self::COUNTRY, array() );
		if ( $cc ) {
			$cmap[ $product->get_id() ] = $cc;
		} else {
			unset( $cmap[ $product->get_id() ] );
		}
		update_option( self::COUNTRY, $cmap, true );

		$map = (array) get_option( self::MAP, array() );
		if ( $roles ) {
			$map[ $product->get_id() ] = $roles;
		} else {
			unset( $map[ $product->get_id() ] );
		}
		update_option( self::MAP, $map, true );
	}

	/* ---------------- Visibility ---------------- */

	private function sees_all() {
		return current_user_can( 'edit_products' );
	}

	/** Product IDs the current visitor may not see. */
	private function hidden_ids() {
		static $cache = null;
		if ( null !== $cache ) {
			return $cache;
		}
		$cache = array();
		if ( $this->sees_all() ) {
			return $cache;
		}
		$mine = is_user_logged_in() ? (array) wp_get_current_user()->roles : array();
		foreach ( (array) get_option( self::MAP, array() ) as $id => $roles ) {
			if ( ! array_intersect( (array) $roles, $mine ) ) {
				$cache[] = (int) $id;
			}
		}
		$cmap = (array) get_option( self::COUNTRY, array() );
		if ( $cmap ) {
			$cc = $this->visitor_country();
			foreach ( $cmap as $id => $codes ) {
				if ( '' !== $cc && in_array( $cc, (array) $codes, true ) ) {
					$cache[] = (int) $id;
				}
			}
		}
		$cache = array_values( array_unique( $cache ) );
		return $cache;
	}

	private function visitor_country() {
		if ( ! empty( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ) {
			return strtoupper( substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ), 0, 2 ) );
		}
		if ( function_exists( 'WC' ) && WC()->customer && WC()->customer->get_billing_country() && is_user_logged_in() ) {
			return WC()->customer->get_billing_country();
		}
		if ( class_exists( 'WC_Geolocation' ) ) {
			$geo = WC_Geolocation::geolocate_ip( '', true, false );
			return strtoupper( (string) ( $geo['country'] ?? '' ) );
		}
		return '';
	}

	private function exclude( $q ) {
		$hidden = $this->hidden_ids();
		if ( $hidden ) {
			$q->set( 'post__not_in', array_unique( array_merge( (array) $q->get( 'post__not_in' ), $hidden ) ) );
		}
	}

	public function shop_query( $q ) {
		$this->exclude( $q );
	}

	public function search_query( $q ) {
		if ( is_admin() || ! $q->is_main_query() || ! $q->is_search() ) {
			return;
		}
		$this->exclude( $q );
	}

	public function shortcode_query( $args ) {
		$hidden = $this->hidden_ids();
		if ( $hidden ) {
			$args['post__not_in'] = array_unique( array_merge( (array) ( $args['post__not_in'] ?? array() ), $hidden ) );
		}
		return $args;
	}

	public function filter_ids( $ids ) {
		$hidden = $this->hidden_ids();
		return $hidden ? array_values( array_diff( array_map( 'intval', (array) $ids ), $hidden ) ) : $ids;
	}

	public function guard() {
		if ( ! is_singular( 'product' ) ) {
			return;
		}
		$id = (int) get_queried_object_id();
		if ( ! in_array( $id, $this->hidden_ids(), true ) ) {
			return;
		}
		$mode = $this->get( 'blocked', 'login' );
		if ( 'shop' === $mode ) {
			wp_safe_redirect( wc_get_page_permalink( 'shop' ) );
			exit;
		}
		if ( 'login' === $mode && ! is_user_logged_in() ) {
			wp_safe_redirect( add_query_arg( 'redirect_to', rawurlencode( get_permalink( $id ) ), wc_get_page_permalink( 'myaccount' ) ) );
			exit;
		}
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
	}

	/* ---------------- Sale window ---------------- */

	/** 'before' | 'after' | '' for a product's sale window today. */
	private function window( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return '';
		}
		$id    = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
		$today = wp_date( 'Y-m-d' );
		$from  = (string) get_post_meta( $id, '_tf_sell_from', true );
		$until = (string) get_post_meta( $id, '_tf_sell_until', true );
		if ( '' !== $from && $today < $from ) {
			return 'before';
		}
		if ( '' !== $until && $today > $until ) {
			return 'after';
		}
		return '';
	}

	public function purchasable( $purchasable, $product ) {
		if ( ! $purchasable || ( is_admin() && ! wp_doing_ajax() ) ) {
			return $purchasable;
		}
		$id = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
		if ( in_array( (int) $id, $this->hidden_ids(), true ) || '' !== $this->window( $product ) ) {
			return false;
		}
		return $purchasable;
	}

	public function window_message() {
		global $product;
		$w = $this->window( $product );
		if ( '' === $w ) {
			return;
		}
		$id   = $product->get_id();
		$from = (string) get_post_meta( $id, '_tf_sell_from', true );
		$text = 'before' === $w
			? str_replace( '{date}', wp_date( get_option( 'date_format' ), strtotime( $from . ' 12:00:00' ) ), (string) $this->get( 'before_text', '' ) )
			: (string) $this->get( 'after_text', '' );
		echo '<p class="stock tf-sale-window">' . esc_html( $text ) . '</p>';
	}
}

return new TF_Mod_Store_Access();

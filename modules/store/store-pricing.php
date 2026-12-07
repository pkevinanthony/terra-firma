<?php
defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/store/class-tf-store-module.php';

class TF_Mod_Store_Pricing extends TF_Store_Module {

	public $id   = 'store_pricing';
	public $wide = true;

	const NYP_META = '_tf_nyp';

	/** Cart product objects already priced this request => original price. */
	private $priced;

	public function title() {
		return __( 'Pricing', 'terra-firma' );
	}

	public function description() {
		return __( 'Smarter prices: a store-wide sale without editing products, discounts for user roles (wholesale, members, staff), quantity tiers (“buy 10+, save 15%”), prices with or without tax by role, name-your-price products for donations and tips, and a one-click bulk price change.', 'terra-firma' );
	}

	private function roles_with_guest() {
		return array_merge( array( 'guest' => __( 'Visitors (not logged in)', 'terra-firma' ) ), $this->role_options() );
	}

	public function fields() {
		return array(
			array( 'key' => 's_global', 'type' => 'section', 'label' => __( 'Store-wide sale', 'terra-firma' ), 'description' => __( 'Products show as on sale with the old price crossed out. Products already on sale keep whichever price is lower.', 'terra-firma' ) ),
			array( 'key' => 'global_pct', 'type' => 'number', 'label' => __( 'Percent off regular prices (0 = off)', 'terra-firma' ), 'default' => 0, 'min' => 0, 'max' => 95 ),
			array( 'key' => 'global_cats', 'type' => 'text', 'label' => __( 'Only these categories (slugs, comma-separated; blank = all)', 'terra-firma' ), 'default' => '' ),
			array( 'key' => 'global_from', 'type' => 'datetime', 'label' => __( 'Starts (optional)', 'terra-firma' ), 'default' => '' ),
			array( 'key' => 'global_to', 'type' => 'datetime', 'label' => __( 'Ends (optional)', 'terra-firma' ), 'default' => '' ),

			array( 'key' => 's_roles', 'type' => 'section', 'label' => __( 'Prices by user role', 'terra-firma' ), 'description' => __( 'Taken off the price the shopper would otherwise pay. If someone has several roles, the biggest discount wins.', 'terra-firma' ) ),
			array(
				'key'     => 'role_discounts',
				'type'    => 'repeater',
				'label'   => __( 'Role discounts', 'terra-firma' ),
				'default' => array(),
				'fields'  => array(
					array( 'key' => 'role', 'type' => 'select', 'label' => __( 'Role', 'terra-firma' ), 'options' => $this->roles_with_guest(), 'default' => 'customer' ),
					array( 'key' => 'pct', 'type' => 'text', 'label' => __( 'Percent off', 'terra-firma' ), 'placeholder' => '10' ),
				),
			),

			array( 'key' => 's_tiers', 'type' => 'section', 'label' => __( 'Quantity discounts (wholesale tiers)', 'terra-firma' ) ),
			array(
				'key'     => 'tiers',
				'type'    => 'repeater',
				'label'   => __( 'Tiers', 'terra-firma' ),
				'default' => array(),
				'fields'  => array(
					array( 'key' => 'min', 'type' => 'text', 'label' => __( 'From quantity', 'terra-firma' ), 'placeholder' => '10' ),
					array( 'key' => 'pct', 'type' => 'text', 'label' => __( 'Percent off', 'terra-firma' ), 'placeholder' => '5' ),
				),
			),
			array(
				'key'     => 'tier_count',
				'type'    => 'select',
				'label'   => __( 'Count quantity', 'terra-firma' ),
				'options' => array(
					'product' => __( 'Per product (all its variations together)', 'terra-firma' ),
					'line'    => __( 'Per cart line', 'terra-firma' ),
					'cart'    => __( 'Across the whole cart', 'terra-firma' ),
				),
				'default' => 'product',
			),
			array(
				'key'         => 'tier_roles',
				'type'        => 'multicheck',
				'label'       => __( 'Only for these roles (none ticked = everyone)', 'terra-firma' ),
				'options'     => $this->roles_with_guest(),
				'default'     => array(),
			),
			array( 'key' => 'tier_cats', 'type' => 'text', 'label' => __( 'Only these categories (slugs, comma-separated; blank = all)', 'terra-firma' ), 'default' => '' ),
			array( 'key' => 'tier_table', 'type' => 'checkbox', 'label' => __( 'Show the tiers as a small table on product pages', 'terra-firma' ), 'default' => true ),

			array( 'key' => 's_tax', 'type' => 'section', 'label' => __( 'Prices with or without tax', 'terra-firma' ), 'description' => __( 'Overrides WooCommerce’s “Display prices” settings for these roles — e.g. show trade customers prices without tax.', 'terra-firma' ) ),
			array( 'key' => 'excl_tax_roles', 'type' => 'multicheck', 'label' => __( 'Show prices without tax to', 'terra-firma' ), 'options' => $this->roles_with_guest(), 'default' => array() ),
			array( 'key' => 'incl_tax_roles', 'type' => 'multicheck', 'label' => __( 'Show prices with tax to', 'terra-firma' ), 'options' => $this->roles_with_guest(), 'default' => array() ),

			array( 'key' => 's_nyp', 'type' => 'section', 'label' => __( 'Name your price', 'terra-firma' ), 'description' => __( 'Turn it on for a product under Product data → General → “Let customers choose the price” (simple products).', 'terra-firma' ) ),
			array( 'key' => 'nyp_label', 'type' => 'text', 'label' => __( 'Field label', 'terra-firma' ), 'default' => __( 'Name your price', 'terra-firma' ) ),
			array( 'key' => 'nyp_button', 'type' => 'text', 'label' => __( 'Shop button text', 'terra-firma' ), 'default' => __( 'Choose amount', 'terra-firma' ) ),
		);
	}

	protected function card_note() {
		return __( 'Discounts apply to prices shown in the shop and to the cart. Orders you create by hand in the admin use normal prices.', 'terra-firma' );
	}

	public function card_extra() {
		parent::card_extra();
		if ( ! TF_Settings::is_enabled( $this->id ) || ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification -- display of a result flag.
		if ( isset( $_GET['tf_bulk_done'] ) ) {
			/* translators: %d: number of prices changed */
			echo '<p class="tf-alert tf-alert-ok">' . esc_html( sprintf( __( 'Bulk price change done: %d prices updated.', 'terra-firma' ), absint( $_GET['tf_bulk_done'] ) ) ) . '</p>'; // phpcs:ignore WordPress.Security.NonceVerification
		}
		$cats = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
			)
		);
		echo '<details class="tf-bulk-prices"><summary><strong>' . esc_html__( 'Bulk price change', 'terra-firma' ) . '</strong></summary>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" onsubmit="return confirm(' . esc_attr( wp_json_encode( __( 'Change these prices now? This edits the products themselves.', 'terra-firma' ) ) ) . ')">';
		wp_nonce_field( 'tf_bulk_prices' );
		echo '<input type="hidden" name="action" value="tf_bulk_prices" />';
		echo '<p><label>' . esc_html__( 'Change by (%) — negative lowers prices', 'terra-firma' ) . ' <input type="number" step="0.1" name="pct" required class="small-text" placeholder="-10" /></label></p>';
		echo '<p><label>' . esc_html__( 'Prices', 'terra-firma' ) . ' <select name="which"><option value="regular">' . esc_html__( 'Regular prices', 'terra-firma' ) . '</option><option value="sale">' . esc_html__( 'Sale prices', 'terra-firma' ) . '</option><option value="both">' . esc_html__( 'Both', 'terra-firma' ) . '</option></select></label></p>';
		echo '<p><label>' . esc_html__( 'Category', 'terra-firma' ) . ' <select name="cat"><option value="">' . esc_html__( 'All products', 'terra-firma' ) . '</option>';
		if ( ! is_wp_error( $cats ) ) {
			foreach ( $cats as $c ) {
				echo '<option value="' . esc_attr( $c->slug ) . '">' . esc_html( $c->name ) . '</option>';
			}
		}
		echo '</select></label></p>';
		echo '<p><label>' . esc_html__( 'Round to', 'terra-firma' ) . ' <select name="round"><option value="">' . esc_html__( 'Cents (normal)', 'terra-firma' ) . '</option><option value="99">' . esc_html__( 'Nearest .99', 'terra-firma' ) . '</option><option value="whole">' . esc_html__( 'Whole numbers', 'terra-firma' ) . '</option></select></label></p>';
		echo '<p><button type="submit" class="button">' . esc_html__( 'Change prices', 'terra-firma' ) . '</button></p></form></details>';
	}

	public function init() {
		parent::init();
		add_action( 'admin_post_tf_bulk_prices', array( $this, 'bulk_prices' ) );
	}

	protected function hooks() {
		$this->priced = new SplObjectStorage();

		if ( $this->has_price_rules() ) {
			foreach ( array( 'woocommerce_product_get_price', 'woocommerce_product_variation_get_price' ) as $h ) {
				add_filter( $h, array( $this, 'filter_price' ), 50, 2 );
			}
			foreach ( array( 'woocommerce_product_get_sale_price', 'woocommerce_product_variation_get_sale_price' ) as $h ) {
				add_filter( $h, array( $this, 'filter_sale_price' ), 50, 2 );
			}
			add_filter( 'woocommerce_variation_prices_price', array( $this, 'filter_variation_price' ), 50, 3 );
			add_filter( 'woocommerce_variation_prices_sale_price', array( $this, 'filter_variation_sale_price' ), 50, 3 );
			add_filter( 'woocommerce_get_variation_prices_hash', array( $this, 'prices_hash' ), 50 );
			add_filter( 'woocommerce_product_is_on_sale', array( $this, 'is_on_sale' ), 50, 2 );
		}
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'cart_prices' ), 30 );
		if ( $this->get( 'excl_tax_roles', array() ) || $this->get( 'incl_tax_roles', array() ) ) {
			add_filter( 'option_woocommerce_tax_display_shop', array( $this, 'tax_display' ), 20 );
			add_filter( 'option_woocommerce_tax_display_cart', array( $this, 'tax_display' ), 20 );
		}

		if ( $this->tiers() && $this->get( 'tier_table', true ) ) {
			add_action( 'woocommerce_single_product_summary', array( $this, 'tier_table' ), 25 );
		}

		// Name your price.
		add_action( 'woocommerce_product_options_pricing', array( $this, 'nyp_fields' ), 20 );
		add_action( 'woocommerce_admin_process_product_object', array( $this, 'nyp_save' ) );
		add_filter( 'woocommerce_is_purchasable', array( $this, 'nyp_purchasable' ), 20, 2 );
		add_filter( 'woocommerce_get_price_html', array( $this, 'nyp_price_html' ), 60, 2 );
		add_filter( 'woocommerce_empty_price_html', array( $this, 'nyp_price_html' ), 60, 2 );
		add_action( 'woocommerce_before_add_to_cart_button', array( $this, 'nyp_input' ) );
		add_filter( 'woocommerce_add_to_cart_validation', array( $this, 'nyp_validate' ), 20, 3 );
		add_filter( 'woocommerce_add_cart_item_data', array( $this, 'nyp_cart_data' ), 20, 2 );
		add_filter( 'woocommerce_product_add_to_cart_text', array( $this, 'nyp_loop_text' ), 30, 2 );
		add_filter( 'woocommerce_product_add_to_cart_url', array( $this, 'nyp_loop_url' ), 30, 2 );
		add_filter( 'woocommerce_product_supports', array( $this, 'nyp_supports' ), 30, 3 );
	}

	/* ---------------- Rules ---------------- */

	private function has_price_rules() {
		return $this->global_pct() > 0 || $this->role_pcts();
	}

	private function cats( $key ) {
		$out = array();
		foreach ( explode( ',', (string) $this->get( $key, '' ) ) as $c ) {
			$c = sanitize_title( trim( $c ) );
			if ( '' !== $c ) {
				$out[] = $c;
			}
		}
		return $out;
	}

	private function in_cats( $product, $cats ) {
		if ( ! $cats ) {
			return true;
		}
		$id = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
		return has_term( $cats, 'product_cat', $id );
	}

	/** Active store-wide percentage (respecting the date window). */
	private function global_pct() {
		$pct = (int) $this->get( 'global_pct', 0 );
		if ( $pct <= 0 ) {
			return 0;
		}
		$now  = current_time( 'Y-m-d\TH:i' );
		$from = (string) $this->get( 'global_from', '' );
		$to   = (string) $this->get( 'global_to', '' );
		if ( ( '' !== $from && $now < $from ) || ( '' !== $to && $now > $to ) ) {
			return 0;
		}
		return min( 95, $pct );
	}

	private function role_pcts() {
		$out = array();
		foreach ( (array) $this->get( 'role_discounts', array() ) as $row ) {
			$pct = (float) str_replace( '%', '', (string) ( $row['pct'] ?? '' ) );
			if ( ! empty( $row['role'] ) && $pct > 0 && $pct < 100 ) {
				$out[ $row['role'] ] = max( $pct, $out[ $row['role'] ] ?? 0 );
			}
		}
		return $out;
	}

	private function user_roles() {
		if ( ! is_user_logged_in() ) {
			return array( 'guest' );
		}
		$u = wp_get_current_user();
		return (array) $u->roles;
	}

	private function role_pct() {
		$best = 0;
		$map  = $this->role_pcts();
		foreach ( $this->user_roles() as $r ) {
			if ( isset( $map[ $r ] ) ) {
				$best = max( $best, $map[ $r ] );
			}
		}
		return $best;
	}

	private function is_nyp( $product ) {
		if ( ! $product instanceof WC_Product || ! $product->is_type( 'simple' ) ) {
			return false;
		}
		return 'yes' === $product->get_meta( self::NYP_META );
	}

	/** Apply the store-wide sale and role discount to a price. */
	private function adjust( $product, $price ) {
		if ( '' === $price || null === $price || ! $product instanceof WC_Product || ! $this->front() || $this->is_nyp( $product ) ) {
			return $price;
		}
		// The admin REST API (wc/v1-v3) edits stored prices: leave them alone. The Store API (wc/store) is the shop.
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( false !== strpos( $uri, '/wc/v' ) || false !== strpos( $uri, 'rest_route=/wc/v' ) ) {
			return $price;
		}
		$p   = (float) $price;
		$reg = (float) $product->get_regular_price( 'edit' );
		$g   = $this->global_pct();
		if ( $g > 0 && $reg > 0 && $this->in_cats( $product, $this->cats( 'global_cats' ) ) ) {
			$p = min( $p, $reg * ( 100 - $g ) / 100 );
		}
		$r = $this->role_pct();
		if ( $r > 0 ) {
			$p = $p * ( 100 - $r ) / 100;
		}
		return (float) $price === $p ? $price : (string) round( $p, wc_get_price_decimals() );
	}

	public function filter_price( $price, $product ) {
		if ( $this->priced && $this->priced->contains( $product ) ) {
			return $price; // Already priced in the cart.
		}
		return $this->adjust( $product, $price );
	}

	public function filter_sale_price( $sale, $product ) {
		if ( $this->priced && $this->priced->contains( $product ) ) {
			return $sale;
		}
		$base = '' !== (string) $product->get_price( 'edit' ) ? $product->get_price( 'edit' ) : $sale;
		$adj  = $this->adjust( $product, $base );
		$reg  = (float) $product->get_regular_price( 'edit' );
		if ( '' !== (string) $adj && (float) $adj < $reg ) {
			return $adj;
		}
		return $sale;
	}

	public function filter_variation_price( $price, $variation, $product ) {
		return $this->adjust( $variation, $price );
	}

	public function filter_variation_sale_price( $sale, $variation, $product ) {
		$base = '' !== (string) $variation->get_price( 'edit' ) ? $variation->get_price( 'edit' ) : $sale;
		$adj  = $this->adjust( $variation, $base );
		return '' !== (string) $adj && (float) $adj < (float) $variation->get_regular_price( 'edit' ) ? $adj : $sale;
	}

	public function prices_hash( $hash ) {
		$hash[] = 'tf' . $this->global_pct() . '-' . $this->role_pct() . '-' . md5( (string) $this->get( 'global_cats', '' ) );
		return $hash;
	}

	public function is_on_sale( $on_sale, $product ) {
		if ( $on_sale || ! $this->front() || $product->is_type( 'variable' ) || $product->is_type( 'grouped' ) || ( $this->priced && $this->priced->contains( $product ) ) ) {
			return $on_sale;
		}
		$reg = (float) $product->get_regular_price( 'edit' );
		$now = $this->adjust( $product, $product->get_price( 'edit' ) );
		return $reg > 0 && '' !== (string) $now && (float) $now < $reg;
	}

	public function tax_display( $value ) {
		if ( ! did_action( 'init' ) || ! $this->front() ) {
			return $value;
		}
		$mine = $this->user_roles();
		if ( array_intersect( (array) $this->get( 'excl_tax_roles', array() ), $mine ) ) {
			return 'excl';
		}
		if ( array_intersect( (array) $this->get( 'incl_tax_roles', array() ), $mine ) ) {
			return 'incl';
		}
		return $value;
	}

	/* ---------------- Tiers ---------------- */

	private function tiers() {
		$out = array();
		foreach ( (array) $this->get( 'tiers', array() ) as $row ) {
			$min = (int) ( $row['min'] ?? 0 );
			$pct = (float) str_replace( '%', '', (string) ( $row['pct'] ?? '' ) );
			if ( $min > 1 && $pct > 0 && $pct < 100 ) {
				$out[ $min ] = $pct;
			}
		}
		ksort( $out );
		return $out;
	}

	private function tier_eligible( $product ) {
		$roles = (array) $this->get( 'tier_roles', array() );
		if ( $roles && ! array_intersect( $roles, $this->user_roles() ) ) {
			return false;
		}
		return $this->in_cats( $product, $this->cats( 'tier_cats' ) ) && ! $this->is_nyp( $product );
	}

	private function tier_pct( $qty ) {
		$pct = 0;
		foreach ( $this->tiers() as $min => $p ) {
			if ( $qty >= $min ) {
				$pct = $p;
			}
		}
		return $pct;
	}

	public function cart_prices( $cart ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		$tiers = $this->tiers();
		$count = $this->get( 'tier_count', 'product' );
		$qty   = array();
		if ( $tiers ) {
			foreach ( $cart->get_cart() as $key => $item ) {
				$k         = 'cart' === $count ? 'all' : ( 'line' === $count ? $key : $item['product_id'] );
				$qty[ $k ] = ( $qty[ $k ] ?? 0 ) + (int) $item['quantity'];
			}
		}
		foreach ( $cart->get_cart() as $key => $item ) {
			$p = $item['data'];
			if ( ! $p instanceof WC_Product ) {
				continue;
			}
			if ( isset( $item['tf_nyp'] ) ) {
				$p->set_price( (float) $item['tf_nyp'] );
				$this->priced[ $p ] = true;
				continue;
			}
			if ( ! $this->priced->contains( $p ) ) {
				$this->priced[ $p ] = (string) $p->get_price( 'edit' );
			}
			$orig = $this->priced[ $p ];
			if ( true === $orig ) {
				continue;
			}
			$unit = (float) $this->adjust( $p, $orig );
			if ( $tiers && $this->tier_eligible( $p ) ) {
				$k    = 'cart' === $count ? 'all' : ( 'line' === $count ? $key : $item['product_id'] );
				$pct  = $this->tier_pct( $qty[ $k ] ?? 0 );
				$unit = $unit * ( 100 - $pct ) / 100;
			}
			if ( '' !== $orig ) {
				$p->set_price( round( $unit, wc_get_price_decimals() ) );
			}
		}
	}

	public function tier_table() {
		global $product;
		$tiers = $this->tiers();
		if ( ! $product instanceof WC_Product || ! $tiers || ! $this->tier_eligible( $product ) || ! $product->is_purchasable() ) {
			return;
		}
		echo '<table class="tf-tiers" style="width:auto;margin:.5em 0 1em"><thead><tr><th>' . esc_html__( 'Quantity', 'terra-firma' ) . '</th><th>' . esc_html__( 'Discount', 'terra-firma' ) . '</th></tr></thead><tbody>';
		foreach ( $tiers as $min => $pct ) {
			echo '<tr><td>' . esc_html( $min . '+' ) . '</td><td>' . esc_html( rtrim( rtrim( number_format( $pct, 2 ), '0' ), '.' ) . '%' ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/* ---------------- Name your price ---------------- */

	public function nyp_fields() {
		global $post;
		echo '<div class="options_group show_if_simple">';
		woocommerce_wp_checkbox(
			array(
				'id'          => self::NYP_META,
				'label'       => __( 'Let customers choose the price', 'terra-firma' ),
				'description' => __( 'Shows an amount box instead of a fixed price (Terra Firma).', 'terra-firma' ),
			)
		);
		woocommerce_wp_text_input(
			array(
				'id'        => '_tf_nyp_min',
				'label'     => __( 'Minimum amount', 'terra-firma' ) . ' (' . get_woocommerce_currency_symbol() . ')',
				'data_type' => 'price',
			)
		);
		woocommerce_wp_text_input(
			array(
				'id'        => '_tf_nyp_suggested',
				'label'     => __( 'Suggested amount', 'terra-firma' ) . ' (' . get_woocommerce_currency_symbol() . ')',
				'data_type' => 'price',
			)
		);
		echo '</div>';
	}

	public function nyp_save( $product ) {
		// phpcs:disable WordPress.Security.NonceVerification -- WooCommerce checks the product form nonce.
		if ( ! isset( $_POST['_tf_nyp_min'] ) ) {
			return;
		}
		$product->update_meta_data( self::NYP_META, ! empty( $_POST[ self::NYP_META ] ) ? 'yes' : 'no' );
		$product->update_meta_data( '_tf_nyp_min', wc_format_decimal( sanitize_text_field( wp_unslash( $_POST['_tf_nyp_min'] ) ) ) );
		$product->update_meta_data( '_tf_nyp_suggested', wc_format_decimal( sanitize_text_field( wp_unslash( $_POST['_tf_nyp_suggested'] ?? '' ) ) ) );
		// phpcs:enable
	}

	public function nyp_purchasable( $purchasable, $product ) {
		if ( ! $purchasable && $this->is_nyp( $product ) && $product->exists() && 'publish' === $product->get_status() ) {
			return true;
		}
		return $purchasable;
	}

	private function nyp_min( $product ) {
		return max( 0, (float) $product->get_meta( '_tf_nyp_min' ) );
	}

	public function nyp_price_html( $html, $product = null ) {
		if ( ! $this->is_nyp( $product ) ) {
			return $html;
		}
		$min = $this->nyp_min( $product );
		/* translators: %s: minimum price */
		return $min > 0 ? sprintf( esc_html__( 'Pay what you want (from %s)', 'terra-firma' ), wc_price( $min ) ) : esc_html__( 'Pay what you want', 'terra-firma' );
	}

	public function nyp_input() {
		global $product;
		if ( ! $this->is_nyp( $product ) ) {
			return;
		}
		$sug = (float) $product->get_meta( '_tf_nyp_suggested' );
		$min = $this->nyp_min( $product );
		$val = $sug > 0 ? $sug : ( '' !== (string) $product->get_price( 'edit' ) ? (float) $product->get_price( 'edit' ) : $min );
		// phpcs:ignore WordPress.Security.NonceVerification -- re-showing what the shopper typed.
		$val = isset( $_POST['tf_nyp'] ) ? wc_format_decimal( sanitize_text_field( wp_unslash( $_POST['tf_nyp'] ) ) ) : $val;
		echo '<p class="tf-nyp" style="margin:0 0 1em"><label for="tf_nyp" style="display:block;font-weight:600">' . esc_html( (string) $this->get( 'nyp_label', __( 'Name your price', 'terra-firma' ) ) ) . ' (' . esc_html( get_woocommerce_currency_symbol() ) . ')</label>';
		echo '<input type="number" id="tf_nyp" name="tf_nyp" step="any" min="' . esc_attr( (string) $min ) . '" value="' . esc_attr( (string) $val ) . '" required style="max-width:10em" /></p>';
	}

	public function nyp_validate( $passed, $product_id, $qty = 1 ) {
		$product = wc_get_product( $product_id );
		if ( ! $this->is_nyp( $product ) ) {
			return $passed;
		}
		// phpcs:ignore WordPress.Security.NonceVerification -- add-to-cart form.
		$raw = isset( $_REQUEST['tf_nyp'] ) ? wc_format_decimal( sanitize_text_field( wp_unslash( $_REQUEST['tf_nyp'] ) ) ) : '';
		$min = $this->nyp_min( $product );
		if ( '' === $raw || ! is_numeric( $raw ) || (float) $raw <= 0 ) {
			wc_add_notice( __( 'Please enter an amount.', 'terra-firma' ), 'error' );
			return false;
		}
		if ( (float) $raw < $min ) {
			/* translators: %s: minimum amount */
			wc_add_notice( sprintf( __( 'The amount must be at least %s.', 'terra-firma' ), wc_price( $min ) ), 'error' );
			return false;
		}
		return $passed;
	}

	public function nyp_cart_data( $data, $product_id ) {
		$product = wc_get_product( $product_id );
		// phpcs:ignore WordPress.Security.NonceVerification -- validated in nyp_validate().
		if ( $this->is_nyp( $product ) && isset( $_REQUEST['tf_nyp'] ) ) {
			$data['tf_nyp'] = (float) wc_format_decimal( sanitize_text_field( wp_unslash( $_REQUEST['tf_nyp'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
		}
		return $data;
	}

	public function nyp_loop_text( $text, $product = null ) {
		return $this->is_nyp( $product ) ? (string) $this->get( 'nyp_button', __( 'Choose amount', 'terra-firma' ) ) : $text;
	}

	public function nyp_loop_url( $url, $product = null ) {
		return $this->is_nyp( $product ) ? $product->get_permalink() : $url;
	}

	public function nyp_supports( $supports, $feature, $product ) {
		return 'ajax_add_to_cart' === $feature && $this->is_nyp( $product ) ? false : $supports;
	}

	/* ---------------- Bulk price change ---------------- */

	private function round_price( $v, $mode ) {
		if ( 'whole' === $mode ) {
			return (string) max( 0, round( $v ) );
		}
		if ( '99' === $mode ) {
			return (string) max( 0.99, round( $v ) - 0.01 );
		}
		return (string) max( 0, round( $v, wc_get_price_decimals() ) );
	}

	public function bulk_prices() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! check_admin_referer( 'tf_bulk_prices' ) ) {
			wp_die( esc_html__( 'Sorry, you can’t do that.', 'terra-firma' ) );
		}
		$pct   = isset( $_POST['pct'] ) ? (float) $_POST['pct'] : 0;
		$which = isset( $_POST['which'] ) ? sanitize_key( wp_unslash( $_POST['which'] ) ) : 'regular';
		$cat   = isset( $_POST['cat'] ) ? sanitize_title( wp_unslash( $_POST['cat'] ) ) : '';
		$round = isset( $_POST['round'] ) ? sanitize_key( wp_unslash( $_POST['round'] ) ) : '';
		$done  = 0;
		if ( $pct && $pct > -100 && $pct <= 1000 ) {
			TF_History::$context = sprintf( 'Bulk price change %+.1f%%', $pct );
			$args = array(
				'limit'  => 200,
				'page'   => 1,
				'status' => array( 'publish', 'private', 'draft' ),
				'type'   => array( 'simple', 'variable', 'external' ),
			);
			if ( $cat ) {
				$args['category'] = array( $cat );
			}
			do {
				$products = wc_get_products( $args );
				foreach ( $products as $product ) {
					$targets = $product->is_type( 'variable' ) ? array_filter( array_map( 'wc_get_product', $product->get_children() ) ) : array( $product );
					foreach ( $targets as $t ) {
						$changed = false;
						foreach ( array( 'regular', 'sale' ) as $kind ) {
							if ( 'both' !== $which && $which !== $kind ) {
								continue;
							}
							$cur = 'regular' === $kind ? $t->get_regular_price( 'edit' ) : $t->get_sale_price( 'edit' );
							if ( '' === (string) $cur ) {
								continue;
							}
							$new = $this->round_price( (float) $cur * ( 100 + $pct ) / 100, $round );
							if ( 'regular' === $kind ) {
								$t->set_regular_price( $new );
							} else {
								$t->set_sale_price( $new );
							}
							$changed = true;
							++$done;
						}
						if ( $changed ) {
							// Keep a sale price below the regular price.
							if ( '' !== (string) $t->get_sale_price( 'edit' ) && (float) $t->get_sale_price( 'edit' ) >= (float) $t->get_regular_price( 'edit' ) ) {
								$t->set_sale_price( '' );
							}
							$t->save();
						}
					}
					if ( $product->is_type( 'variable' ) ) {
						WC_Product_Variable::sync( $product->get_id() );
					}
				}
				++$args['page'];
			} while ( count( $products ) === $args['limit'] );
			wc_delete_product_transients();
		}
		wp_safe_redirect( add_query_arg( 'tf_bulk_done', $done, admin_url( 'admin.php?page=terra-firma-modules#module-' . $this->id ) ) );
		exit;
	}
}

return new TF_Mod_Store_Pricing();

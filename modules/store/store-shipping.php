<?php
defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/store/class-tf-store-module.php';

class TF_Mod_Store_Shipping extends TF_Store_Module {

	public $id   = 'store_shipping';
	public $wide = true;

	public function title() {
		return __( 'Shipping Rules', 'terra-firma' );
	}

	public function description() {
		return __( 'Decide when each shipping method is offered — by cart amount, number of items, weight, user role or the categories in the cart — add a short description or icon under any method, a simple table-rate method (by weight, items or subtotal), and simplify the cart’s shipping calculator.', 'terra-firma' );
	}

	/** method key => label, for every method instance in every zone (plus "any of this type"). */
	private function method_options() {
		$out = array();
		if ( ! class_exists( 'WC_Shipping_Zones' ) ) {
			return array( '' => __( '(WooCommerce not active)', 'terra-firma' ) );
		}
		$zones   = WC_Shipping_Zones::get_zones();
		$zones[] = array(
			'zone_name'        => __( 'Rest of the world', 'terra-firma' ),
			'shipping_methods' => ( new WC_Shipping_Zone( 0 ) )->get_shipping_methods(),
		);
		$types = array();
		foreach ( $zones as $z ) {
			foreach ( (array) $z['shipping_methods'] as $m ) {
				$out[ 'i:' . $m->get_instance_id() ] = $z['zone_name'] . ' — ' . $m->get_title();
				$types[ 't:' . $m->id ]              = sprintf( /* translators: %s: method type */ __( 'Any “%s” method', 'terra-firma' ), $m->get_method_title() );
			}
		}
		return $out + $types;
	}

	public function fields() {
		$methods = $this->method_options();
		return array(
			array( 'key' => 's_rules', 'type' => 'section', 'label' => __( 'When to hide a method', 'terra-firma' ), 'description' => __( 'Each row hides the method when its condition is true. Roles and categories: slugs, comma-separated.', 'terra-firma' ) ),
			array(
				'key'     => 'rules',
				'type'    => 'repeater',
				'label'   => __( 'Rules', 'terra-firma' ),
				'default' => array(),
				'fields'  => array(
					array( 'key' => 'method', 'type' => 'select', 'label' => __( 'Hide this method', 'terra-firma' ), 'options' => $methods, 'default' => (string) key( $methods ) ),
					array(
						'key'     => 'when',
						'type'    => 'select',
						'label'   => __( 'When', 'terra-firma' ),
						'options' => array(
							'total_below'  => __( 'Cart total is below', 'terra-firma' ),
							'total_above'  => __( 'Cart total is above', 'terra-firma' ),
							'qty_below'    => __( 'Number of items is below', 'terra-firma' ),
							'qty_above'    => __( 'Number of items is above', 'terra-firma' ),
							'weight_above' => __( 'Total weight is above', 'terra-firma' ),
							'role_is'      => __( 'Customer has one of these roles', 'terra-firma' ),
							'role_not'     => __( 'Customer has none of these roles', 'terra-firma' ),
							'cat_in'       => __( 'Cart contains these categories', 'terra-firma' ),
							'cat_only'     => __( 'Cart contains only these categories', 'terra-firma' ),
						),
						'default' => 'total_below',
					),
					array( 'key' => 'value', 'type' => 'text', 'label' => __( 'Value', 'terra-firma' ), 'placeholder' => '50' ),
				),
			),

			array( 'key' => 's_desc', 'type' => 'section', 'label' => __( 'Method descriptions', 'terra-firma' ) ),
			array(
				'key'     => 'descriptions',
				'type'    => 'repeater',
				'label'   => __( 'Descriptions', 'terra-firma' ),
				'default' => array(),
				'fields'  => array(
					array( 'key' => 'method', 'type' => 'select', 'label' => __( 'Method', 'terra-firma' ), 'options' => $methods, 'default' => (string) key( $methods ) ),
					array( 'key' => 'text', 'type' => 'text', 'label' => __( 'Shown under it', 'terra-firma' ), 'placeholder' => __( 'Arrives in 1–2 business days', 'terra-firma' ) ),
					array( 'key' => 'icon', 'type' => 'url', 'label' => __( 'Icon image address (optional)', 'terra-firma' ), 'placeholder' => 'https://' ),
				),
			),

			array( 'key' => 's_table', 'type' => 'section', 'label' => __( 'Table rate method', 'terra-firma' ) ),
			array( 'key' => 'table_rate', 'type' => 'checkbox', 'label' => __( 'Add a “Table rate (Terra Firma)” method you can use in your shipping zones', 'terra-firma' ), 'default' => true, 'description' => __( 'Charge by weight, number of items or subtotal with a simple table, e.g. up to 1 kg = 5, up to 5 kg = 10, above = 20. Add it under WooCommerce → Settings → Shipping → a zone → Add shipping method.', 'terra-firma' ) ),

			array( 'key' => 's_calc', 'type' => 'section', 'label' => __( 'Cart shipping calculator', 'terra-firma' ) ),
			array( 'key' => 'calc_off', 'type' => 'checkbox', 'label' => __( 'Hide the shipping calculator on the cart page', 'terra-firma' ), 'default' => false ),
			array( 'key' => 'calc_no_city', 'type' => 'checkbox', 'label' => __( 'Don’t ask for the town / city', 'terra-firma' ), 'default' => false ),
			array( 'key' => 'calc_no_state', 'type' => 'checkbox', 'label' => __( 'Don’t ask for the state / county', 'terra-firma' ), 'default' => false ),
			array( 'key' => 'calc_no_postcode', 'type' => 'checkbox', 'label' => __( 'Don’t ask for the postcode', 'terra-firma' ), 'default' => false ),
		);
	}

	protected function card_note() {
		return __( 'Rules work in every cart and checkout. Descriptions and calculator options apply to the classic (shortcode) cart and checkout.', 'terra-firma' );
	}

	protected function hooks() {
		if ( $this->get( 'rules', array() ) ) {
			add_filter( 'woocommerce_package_rates', array( $this, 'rates' ), 90, 2 );
		}
		// Shoppers' saved rates must be recalculated when these settings change.
		add_action( 'update_option_' . TF_OPTION, array( $this, 'bust_rates' ) );
		if ( $this->get( 'descriptions', array() ) ) {
			add_action( 'woocommerce_after_shipping_rate', array( $this, 'describe' ), 10, 2 );
			add_filter( 'woocommerce_cart_shipping_method_full_label', array( $this, 'icon' ), 20, 2 );
		}
		if ( $this->get( 'table_rate', true ) ) {
			require_once TF_DIR . 'includes/store/class-tf-shipping-table.php';
			add_filter( 'woocommerce_shipping_methods', array( $this, 'register_table' ) );
		}
		if ( $this->get( 'calc_off', false ) ) {
			add_filter( 'option_woocommerce_enable_shipping_calc', array( $this, 'no' ) );
		}
		foreach ( array( 'city', 'state', 'postcode' ) as $f ) {
			if ( $this->get( 'calc_no_' . $f, false ) ) {
				add_filter( 'woocommerce_shipping_calculator_enable_' . $f, '__return_false' );
			}
		}
	}

	public function bust_rates() {
		if ( class_exists( 'WC_Cache_Helper' ) ) {
			WC_Cache_Helper::get_transient_version( 'shipping', true );
		}
	}

	public function no() {
		return 'no';
	}

	private static function matches( $key, $rate ) {
		if ( 0 === strpos( $key, 'i:' ) ) {
			return (int) substr( $key, 2 ) === (int) $rate->get_instance_id();
		}
		if ( 0 === strpos( $key, 't:' ) ) {
			return substr( $key, 2 ) === $rate->get_method_id();
		}
		return false;
	}

	private static function list_of( $v ) {
		return array_filter( array_map( 'sanitize_title', array_map( 'trim', explode( ',', (string) $v ) ) ) );
	}

	/** Facts about a shipping package. */
	private function facts( $package ) {
		$total  = 0.0;
		$qty    = 0;
		$weight = 0.0;
		$cats   = array();
		foreach ( (array) ( $package['contents'] ?? array() ) as $item ) {
			$p      = $item['data'] ?? null;
			$total += (float) ( $item['line_total'] ?? 0 ) + (float) ( $item['line_tax'] ?? 0 );
			$qty   += (int) $item['quantity'];
			if ( $p instanceof WC_Product ) {
				$weight += (float) $p->get_weight() * (int) $item['quantity'];
			}
			$terms = wp_get_post_terms( (int) $item['product_id'], 'product_cat', array( 'fields' => 'slugs' ) );
			$cats[] = is_wp_error( $terms ) ? array() : $terms;
		}
		return compact( 'total', 'qty', 'weight', 'cats' );
	}

	private function condition( $rule, $f ) {
		$v = (string) ( $rule['value'] ?? '' );
		$n = (float) wc_format_decimal( $v );
		switch ( $rule['when'] ?? '' ) {
			case 'total_below':
				return $f['total'] < $n;
			case 'total_above':
				return $f['total'] > $n;
			case 'qty_below':
				return $f['qty'] < $n;
			case 'qty_above':
				return $f['qty'] > $n;
			case 'weight_above':
				return $f['weight'] > $n;
			case 'role_is':
			case 'role_not':
				$mine = is_user_logged_in() ? (array) wp_get_current_user()->roles : array( 'guest' );
				$hit  = (bool) array_intersect( self::list_of( $v ), $mine );
				return 'role_is' === $rule['when'] ? $hit : ! $hit;
			case 'cat_in':
				foreach ( $f['cats'] as $c ) {
					if ( array_intersect( $c, self::list_of( $v ) ) ) {
						return true;
					}
				}
				return false;
			case 'cat_only':
				if ( ! $f['cats'] ) {
					return false;
				}
				foreach ( $f['cats'] as $c ) {
					if ( ! array_intersect( $c, self::list_of( $v ) ) ) {
						return false;
					}
				}
				return true;
		}
		return false;
	}

	public function rates( $rates, $package ) {
		$f = $this->facts( $package );
		foreach ( (array) $this->get( 'rules', array() ) as $rule ) {
			if ( empty( $rule['method'] ) || ! $this->condition( $rule, $f ) ) {
				continue;
			}
			foreach ( $rates as $id => $rate ) {
				if ( self::matches( $rule['method'], $rate ) ) {
					unset( $rates[ $id ] );
				}
			}
		}
		return $rates;
	}

	public function register_table( $methods ) {
		$methods['tf_table_rate'] = 'TF_Shipping_Table';
		return $methods;
	}

	public function icon( $label, $rate ) {
		foreach ( (array) $this->get( 'descriptions', array() ) as $d ) {
			if ( ! empty( $d['method'] ) && ! empty( $d['icon'] ) && self::matches( $d['method'], $rate ) ) {
				return '<img src="' . esc_url( $d['icon'] ) . '" alt="" style="height:1.4em;width:auto;vertical-align:middle;margin-right:.4em;display:inline" />' . $label;
			}
		}
		return $label;
	}

	public function describe( $rate, $index = 0 ) {
		foreach ( (array) $this->get( 'descriptions', array() ) as $d ) {
			if ( ! empty( $d['method'] ) && '' !== (string) ( $d['text'] ?? '' ) && self::matches( $d['method'], $rate ) ) {
				echo '<div class="tf-shipping-desc" style="font-size:.85em;opacity:.75;margin:.15em 0 .4em">' . esc_html( $d['text'] ) . '</div>';
				return;
			}
		}
	}
}

return new TF_Mod_Store_Shipping();

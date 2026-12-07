<?php
/**
 * Slick Cart settings, stored in the Terra Firma "slick_cart" module.
 * get()/is() keep the original 'yes'/'no' contract the rest of Slick Cart uses.
 * Also adds the colour-swatch field to product attribute terms.
 */

defined( 'ABSPATH' ) || exit;

class Slick_Cart_Settings {

	const MODULE     = 'slick_cart';
	const OLD_OPTION = 'slick_cart_settings';

	/** Settings that are on/off switches. */
	public static function switches() {
		return array( 'enabled', 'auto_open', 'ajax_single', 'hijack_cart_links', 'show_bubble', 'show_coupon', 'show_upsells', 'show_view_cart', 'trust_badges', 'replace_layout', 'sticky_atc', 'buy_now' );
	}

	public static function defaults() {
		return array(
			'enabled'              => 'yes',
			'auto_open'            => 'yes',
			'ajax_single'          => 'yes',
			'hijack_cart_links'    => 'yes',
			'show_bubble'          => 'yes',
			'bubble_position'      => 'right',
			'accent_color'         => '#111111',
			'accent_text_color'    => '#ffffff',
			'drawer_width'         => 420,
			'title'                => __( 'Your cart', 'terra-firma' ),
			'free_shipping_amount' => '',
			'free_shipping_msg'    => __( 'You’re {amount} away from free shipping', 'terra-firma' ),
			'free_shipping_done'   => __( 'You’ve unlocked free shipping!', 'terra-firma' ),
			'show_coupon'          => 'yes',
			'show_upsells'         => 'yes',
			'upsell_title'         => __( 'You may also like', 'terra-firma' ),
			'upsell_limit'         => 4,
			'checkout_text'        => __( 'Checkout', 'terra-firma' ),
			'show_view_cart'       => 'no',
			'empty_text'           => __( 'Your cart is empty', 'terra-firma' ),
			'empty_button_url'     => '',
			'footer_note'          => __( 'Taxes and shipping calculated at checkout', 'terra-firma' ),
			'trust_badges'         => 'yes',
			'replace_layout'       => 'no',
			'sticky_atc'           => 'yes',
			'buy_now'              => 'yes',
			'buy_now_text'         => __( 'Buy it now', 'terra-firma' ),
			'low_stock_threshold'  => 5,
			'delivery_min'         => '3',
			'delivery_max'         => '6',
			'trust_lines'          => __( 'Free shipping on qualifying orders|30-day easy returns|Secure checkout', 'terra-firma' ),
			'shipping_returns'     => __( 'Orders ship within 1–2 business days. Returns are free within 30 days of delivery — items must be unused and in original packaging.', 'terra-firma' ),
		);
	}

	/** @var array|null */
	private static $cache = null;

	public static function flush() {
		self::$cache = null;
	}

	public static function get( $key = null ) {
		if ( null === self::$cache ) {
			$stored = class_exists( 'TF_Settings' ) ? TF_Settings::module( self::MODULE ) : array();
			$out    = self::defaults();
			foreach ( $out as $k => $default ) {
				if ( ! array_key_exists( $k, $stored ) ) {
					continue;
				}
				$out[ $k ] = in_array( $k, self::switches(), true ) ? ( $stored[ $k ] ? 'yes' : 'no' ) : $stored[ $k ];
			}
			// The drawer is the module itself; "enabled" means the drawer part is on.
			$out['enabled'] = array_key_exists( 'drawer', $stored ) ? ( $stored['drawer'] ? 'yes' : 'no' ) : 'yes';
			self::$cache    = $out;
		}
		if ( null === $key ) {
			return self::$cache;
		}
		return isset( self::$cache[ $key ] ) ? self::$cache[ $key ] : null;
	}

	public static function is( $key ) {
		return 'yes' === self::get( $key );
	}

	/** Settings saved by the stand-alone Slick Cart plugin, converted to module values. */
	public static function legacy_values() {
		$old = get_option( self::OLD_OPTION );
		if ( ! is_array( $old ) ) {
			return array();
		}
		$out = array();
		foreach ( self::defaults() as $k => $d ) {
			if ( ! array_key_exists( $k, $old ) ) {
				continue;
			}
			if ( 'enabled' === $k ) {
				$out['drawer'] = 'yes' === $old[ $k ];
			} elseif ( in_array( $k, self::switches(), true ) ) {
				$out[ $k ] = 'yes' === $old[ $k ];
			} else {
				$out[ $k ] = $old[ $k ];
			}
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* Colour swatches on attribute terms                                  */
	/* ------------------------------------------------------------------ */

	public function __construct() {
		add_action( 'admin_init', array( $this, 'swatch_fields' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_assets' ) );
		add_action( 'admin_menu', array( $this, 'menu' ), 60 );
	}

	/** WooCommerce → Slick Cart takes you to the module settings. */
	public function menu() {
		add_submenu_page( 'woocommerce', __( 'Slick Cart', 'terra-firma' ), __( 'Slick Cart', 'terra-firma' ), 'manage_options', 'admin.php?page=terra-firma-modules#module-slick_cart' );
	}

	public function swatch_fields() {
		if ( ! function_exists( 'wc_get_attribute_taxonomy_names' ) ) {
			return;
		}
		foreach ( wc_get_attribute_taxonomy_names() as $tax ) {
			add_action( $tax . '_add_form_fields', array( $this, 'swatch_add' ) );
			add_action( $tax . '_edit_form_fields', array( $this, 'swatch_edit' ) );
			add_action( 'created_' . $tax, array( $this, 'swatch_save' ) );
			add_action( 'edited_' . $tax, array( $this, 'swatch_save' ) );
		}
	}

	public function swatch_add() {
		wp_nonce_field( 'slick_swatch', 'slick_swatch_nonce' );
		echo '<div class="form-field"><label for="slick_swatch_color">' . esc_html__( 'Swatch colour', 'terra-firma' ) . '</label><input type="text" class="slick-color" id="slick_swatch_color" name="slick_swatch_color" value="" /><p>' . esc_html__( 'Optional. Shown as a colour circle on product pages.', 'terra-firma' ) . '</p></div>';
	}

	public function swatch_edit( $term ) {
		$val = get_term_meta( $term->term_id, 'slick_swatch_color', true );
		echo '<tr class="form-field"><th scope="row"><label for="slick_swatch_color">' . esc_html__( 'Swatch colour', 'terra-firma' ) . '</label></th><td>';
		wp_nonce_field( 'slick_swatch', 'slick_swatch_nonce' );
		echo '<input type="text" class="slick-color" id="slick_swatch_color" name="slick_swatch_color" value="' . esc_attr( $val ) . '" /><p class="description">' . esc_html__( 'Optional. Shown as a colour circle on product pages.', 'terra-firma' ) . '</p></td></tr>';
	}

	public function swatch_save( $term_id ) {
		if ( ! isset( $_POST['slick_swatch_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['slick_swatch_nonce'] ) ), 'slick_swatch' ) || ! current_user_can( 'manage_product_terms' ) ) {
			return;
		}
		$c = isset( $_POST['slick_swatch_color'] ) ? sanitize_hex_color( wp_unslash( $_POST['slick_swatch_color'] ) ) : '';
		$c ? update_term_meta( $term_id, 'slick_swatch_color', $c ) : delete_term_meta( $term_id, 'slick_swatch_color' );
	}

	public function admin_assets( $hook ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tax = isset( $_GET['taxonomy'] ) ? sanitize_key( wp_unslash( $_GET['taxonomy'] ) ) : '';
		if ( ! in_array( $hook, array( 'edit-tags.php', 'term.php' ), true ) || 0 !== strpos( $tax, 'pa_' ) ) {
			return;
		}
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_script( 'wp-color-picker' );
		wp_add_inline_script( 'wp-color-picker', 'jQuery(function($){$(".slick-color").wpColorPicker();});' );
	}
}

<?php
defined( 'ABSPATH' ) || exit;

class Slick_Cart {

	private static $instance;

	public static function instance() {
		if ( ! self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		new Slick_Cart_Settings();
		new Slick_Elementor();

		// Product pages.
		add_action( 'wp_enqueue_scripts', array( $this, 'register_product_assets' ), 5 );
		add_action( 'wp_enqueue_scripts', array( $this, 'product_assets' ), 20 );
		add_action( 'template_redirect', array( $this, 'maybe_replace_layout' ) );
		add_action( 'wp_footer', array( 'Slick_Product', 'sticky_bar' ), 5 );
		add_filter( 'woocommerce_add_to_cart_redirect', array( $this, 'buy_now_redirect' ), 99 );

		if ( ! Slick_Cart_Settings::is( 'enabled' ) ) {
			return;
		}

		new Slick_Cart_Ajax();

		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'wp_footer', array( $this, 'drawer' ) );
		add_shortcode( 'slick_cart_button', array( $this, 'shortcode' ) );

		// Clear the cached free-shipping threshold when shipping settings change.
		foreach ( array( 'woocommerce_shipping_zone_method_added', 'woocommerce_shipping_zone_method_deleted', 'woocommerce_shipping_zone_method_status_toggled', 'update_option_slick_cart_settings' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'flush_threshold' ) );
		}
		add_action( 'woocommerce_update_options_shipping', array( __CLASS__, 'flush_threshold' ) );
	}

	public function register_product_assets() {
		wp_register_style( 'slick-product', TF_URL . 'assets/slick-cart/slick-product.css', array(), TF_VERSION );
		wp_register_script( 'slick-product', TF_URL . 'assets/slick-cart/slick-product.js', array( 'jquery' ), TF_VERSION, true );
		wp_localize_script( 'slick-product', 'SlickProduct', array(
			'low'  => (int) Slick_Cart_Settings::get( 'low_stock_threshold' ),
			'i18n' => array(
				'soldOut'  => __( 'Sold out', 'terra-firma' ),
				/* translators: %d: stock left */
				'onlyLeft' => __( 'Only %d left — order soon', 'terra-firma' ),
				'inStock'  => __( 'In stock, ready to ship', 'terra-firma' ),
				'close'    => __( 'Close', 'terra-firma' ),
			),
		) );
	}

	public function product_assets() {
		if ( is_singular( 'product' ) ) {
			wp_enqueue_style( 'slick-product' );
			wp_enqueue_script( 'slick-product' );
			wp_enqueue_script( 'wc-add-to-cart-variation' );
		}
	}

	/** "Buy it now" → straight to checkout. */
	public function buy_now_redirect( $url ) {
		if ( empty( $_REQUEST['slick_buy_now'] ) || wp_doing_ajax() ) { // phpcs:ignore WordPress.Security.NonceVerification
			return $url;
		}
		return wc_get_checkout_url();
	}

	/** Optional: swap the theme's product layout for the Slick layout on every product. */
	public function maybe_replace_layout() {
		if ( ! is_singular( 'product' ) || ! Slick_Cart_Settings::is( 'replace_layout' ) ) {
			return;
		}
		// If this product page is built with Elementor (Theme Builder or the page itself), leave it alone.
		if ( did_action( 'elementor/loaded' ) && class_exists( '\Elementor\Plugin' ) ) {
			$doc = \Elementor\Plugin::$instance->documents->get( get_the_ID() );
			if ( $doc && $doc->is_built_with_elementor() ) {
				return;
			}
		}
		remove_all_actions( 'woocommerce_before_single_product_summary' );
		remove_all_actions( 'woocommerce_single_product_summary' );
		remove_all_actions( 'woocommerce_after_single_product_summary' );
		add_action( 'woocommerce_before_single_product_summary', function () {
			global $product;
			echo Slick_Product::page( $product ); // phpcs:ignore
		} );
		add_filter( 'body_class', function ( $c ) {
			$c[] = 'sp-replaced';
			return $c;
		} );
	}

	public static function flush_threshold() {
		delete_transient( 'slick_cart_fs_threshold' );
	}

	/** Don't show the drawer where it would get in the way. */
	private function should_load() {
		if ( is_admin() || ! function_exists( 'is_cart' ) ) {
			return false;
		}
		$load = ! ( is_cart() || is_checkout() );
		return (bool) apply_filters( 'slick_cart_should_load', $load );
	}

	public function assets() {
		if ( ! $this->should_load() ) {
			return;
		}
		$s = Slick_Cart_Settings::get();

		wp_enqueue_style( 'slick-cart', TF_URL . 'assets/slick-cart/slick-cart.css', array(), TF_VERSION );
		wp_add_inline_style( 'slick-cart', sprintf(
			':root{--sc-accent:%1$s;--sc-accent-text:%2$s;--sc-width:%3$dpx;}',
			esc_attr( $s['accent_color'] ),
			esc_attr( $s['accent_text_color'] ),
			max( 320, (int) $s['drawer_width'] )
		) );

		$deps = array( 'jquery' );
		if ( wp_script_is( 'wc-cart-fragments', 'registered' ) ) {
			$deps[] = 'wc-cart-fragments';
		}
		wp_enqueue_script( 'slick-cart', TF_URL . 'assets/slick-cart/slick-cart.js', $deps, TF_VERSION, true );
		wp_localize_script( 'slick-cart', 'SlickCart', array(
			'endpoint'   => WC_AJAX::get_endpoint( '%%endpoint%%' ),
			'cartUrl'    => wc_get_cart_url(),
			'autoOpen'   => Slick_Cart_Settings::is( 'auto_open' ),
			'ajaxSingle' => Slick_Cart_Settings::is( 'ajax_single' ),
			'hijack'     => Slick_Cart_Settings::is( 'hijack_cart_links' ),
			'i18n'       => array(
				'close' => __( 'Close', 'terra-firma' ),
				'added' => __( 'Added to cart', 'terra-firma' ),
				'error' => __( 'Something went wrong. Please try again.', 'terra-firma' ),
			),
		) );
	}

	private function bag_icon( $size = 22 ) {
		return '<svg viewBox="0 0 24 24" width="' . (int) $size . '" height="' . (int) $size . '" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 7h12l-1 13H7L6 7Z"/><path d="M9 7a3 3 0 0 1 6 0"/></svg>';
	}

	private function count() {
		return WC()->cart ? (int) WC()->cart->get_cart_contents_count() : 0;
	}

	public function drawer() {
		if ( ! $this->should_load() ) {
			return;
		}
		$s     = Slick_Cart_Settings::get();
		$count = $this->count();
		?>
		<div id="slick-cart" class="sc-root" aria-hidden="true" inert>
			<div class="sc-overlay" data-sc-close></div>
			<aside class="sc-drawer" role="dialog" aria-modal="true" aria-labelledby="sc-title" tabindex="-1">
				<header class="sc-header">
					<h2 id="sc-title" class="sc-title">
						<?php echo esc_html( $s['title'] ); ?>
						<span class="sc-title__count slick-cart-count" data-count="<?php echo esc_attr( $count ); ?>"><?php echo esc_html( $count ); ?></span>
					</h2>
					<button type="button" class="sc-close" data-sc-close aria-label="<?php esc_attr_e( 'Close cart', 'terra-firma' ); ?>">
						<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18"/></svg>
					</button>
				</header>
				<div class="sc-toast" role="status" aria-live="polite"></div>
				<div class="sc-body">
					<?php echo Slick_Cart_Renderer::body(); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				</div>
				<div class="sc-loader" aria-hidden="true"><span></span></div>
			</aside>
		</div>
		<?php if ( Slick_Cart_Settings::is( 'show_bubble' ) ) : ?>
			<button type="button" class="sc-bubble sc-bubble--<?php echo esc_attr( $s['bubble_position'] ); ?><?php echo $count ? '' : ' is-empty'; ?>" data-sc-open aria-label="<?php esc_attr_e( 'Open cart', 'terra-firma' ); ?>">
				<?php echo $this->bag_icon( 24 ); // phpcs:ignore ?>
				<span class="sc-bubble__count slick-cart-count" data-count="<?php echo esc_attr( $count ); ?>"><?php echo esc_html( $count ); ?></span>
			</button>
		<?php endif; ?>
		<?php
	}

	public function shortcode( $atts ) {
		$atts  = shortcode_atts( array( 'label' => '' ), $atts, 'slick_cart_button' );
		$count = $this->count();
		return '<button type="button" class="sc-inline-btn" data-sc-open aria-label="' . esc_attr__( 'Open cart', 'terra-firma' ) . '">'
			. $this->bag_icon( 22 )
			. ( $atts['label'] ? '<span class="sc-inline-btn__label">' . esc_html( $atts['label'] ) . '</span>' : '' )
			. '<span class="sc-inline-btn__count slick-cart-count" data-count="' . esc_attr( $count ) . '">' . esc_html( $count ) . '</span>'
			. '</button>';
	}

}

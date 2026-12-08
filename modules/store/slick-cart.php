<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Slick_Cart extends TF_Module {

	public $id       = 'slick_cart';
	public $category = 'store';
	public $also     = array( 'forms' ); // Its checkout can use a Gravity Forms form.
	public $wide     = true;

	public function title() {
		return __( 'Slick Cart', 'terra-firma' );
	}

	public function description() {
		return __( 'Shopify-style shopping for WooCommerce: a slide-out cart with free-shipping progress, recommendations and coupons, plus product pages with a swipe gallery, colour swatches, “Buy it now”, a sticky add-to-cart bar and Elementor widgets.', 'terra-firma' );
	}

	public function fields() {
		$f = array(
			array( 'key' => 's_drawer', 'type' => 'section', 'label' => __( 'Slide-out cart', 'terra-firma' ) ),
			array( 'key' => 'drawer', 'type' => 'checkbox', 'label' => __( 'Use the slide-out cart', 'terra-firma' ), 'default' => true, 'description' => __( 'Turn off to use only the product-page features.', 'terra-firma' ) ),
			array( 'key' => 'auto_open', 'type' => 'checkbox', 'label' => __( 'Open it when something is added', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'ajax_single', 'type' => 'checkbox', 'label' => __( 'Add to cart without reloading product pages', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'hijack_cart_links', 'type' => 'checkbox', 'label' => __( 'Open it when shoppers click your theme’s cart icon or link', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'show_bubble', 'type' => 'checkbox', 'label' => __( 'Show a floating cart button', 'terra-firma' ), 'default' => true ),
			array(
				'key'     => 'bubble_position',
				'type'    => 'select',
				'label'   => __( 'Floating button position', 'terra-firma' ),
				'options' => array( 'right' => __( 'Bottom right', 'terra-firma' ), 'left' => __( 'Bottom left', 'terra-firma' ) ),
				'default' => 'right',
			),
			array( 'key' => 'title', 'type' => 'text', 'label' => __( 'Cart title', 'terra-firma' ), 'default' => __( 'Your cart', 'terra-firma' ) ),
			array( 'key' => 'checkout_text', 'type' => 'text', 'label' => __( 'Checkout button text', 'terra-firma' ), 'default' => __( 'Checkout', 'terra-firma' ) ),
			array( 'key' => 'footer_note', 'type' => 'text', 'label' => __( 'Note under the total', 'terra-firma' ), 'default' => __( 'Taxes and shipping calculated at checkout', 'terra-firma' ) ),
			array( 'key' => 'show_view_cart', 'type' => 'checkbox', 'label' => __( 'Show a “View cart” link', 'terra-firma' ), 'default' => false ),
			array( 'key' => 'trust_badges', 'type' => 'checkbox', 'label' => __( 'Show “Secure checkout” under the button', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'empty_text', 'type' => 'text', 'label' => __( 'Empty cart message', 'terra-firma' ), 'default' => __( 'Your cart is empty', 'terra-firma' ) ),
			array( 'key' => 'empty_button_url', 'type' => 'url', 'label' => __( '“Start shopping” goes to (blank = shop page)', 'terra-firma' ), 'default' => '' ),

			array( 'key' => 's_checkout', 'type' => 'section', 'label' => __( 'Checkout', 'terra-firma' ), 'description' => __( 'Take payment with a Gravity Forms form (Stripe, Square, PayPal…) instead of WooCommerce’s checkout. Products, the cart and orders stay in WooCommerce: when the payment goes through, the order is created and marked paid.', 'terra-firma' ) ),
			array(
				'key'     => 'checkout_mode',
				'type'    => 'select',
				'label'   => __( 'Checkout with', 'terra-firma' ),
				'options' => array(
					'woocommerce'  => __( 'WooCommerce checkout', 'terra-firma' ),
					'gravityforms' => __( 'A Gravity Forms form', 'terra-firma' ),
				),
				'default' => 'woocommerce',
			),
			array(
				'key'         => 'gf_form',
				'type'        => 'select',
				'label'       => __( 'Checkout form', 'terra-firma' ),
				'options'     => $this->gf_forms(),
				'default'     => '0',
				'description' => __( 'Shown on your checkout page with an order summary. See “Setting up the checkout form” below.', 'terra-firma' ),
			),

			array( 'key' => 's_look', 'type' => 'section', 'label' => __( 'Look', 'terra-firma' ) ),
			array( 'key' => 'accent_color', 'type' => 'color', 'label' => __( 'Button colour', 'terra-firma' ), 'default' => '#111111' ),
			array( 'key' => 'accent_text_color', 'type' => 'color', 'label' => __( 'Button text colour', 'terra-firma' ), 'default' => '#ffffff' ),
			array( 'key' => 'drawer_width', 'type' => 'number', 'label' => __( 'Cart width on desktop (px)', 'terra-firma' ), 'default' => 420, 'min' => 320, 'max' => 720 ),

			array( 'key' => 's_extras', 'type' => 'section', 'label' => __( 'Free shipping, recommendations and coupons', 'terra-firma' ) ),
			array( 'key' => 'free_shipping_amount', 'type' => 'text', 'label' => __( 'Free shipping from (blank = read from your shipping zones, 0 = hide the bar)', 'terra-firma' ), 'default' => '', 'placeholder' => __( 'Automatic', 'terra-firma' ) ),
			array( 'key' => 'free_shipping_msg', 'type' => 'text', 'label' => __( 'Progress message ({amount} = what’s left)', 'terra-firma' ), 'default' => __( 'You’re {amount} away from free shipping', 'terra-firma' ) ),
			array( 'key' => 'free_shipping_done', 'type' => 'text', 'label' => __( 'Unlocked message', 'terra-firma' ), 'default' => __( 'You’ve unlocked free shipping!', 'terra-firma' ) ),
			array( 'key' => 'show_upsells', 'type' => 'checkbox', 'label' => __( 'Recommend products in the cart (cross-sells, then upsells, then related)', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'upsell_title', 'type' => 'text', 'label' => __( 'Recommendations heading', 'terra-firma' ), 'default' => __( 'You may also like', 'terra-firma' ) ),
			array( 'key' => 'upsell_limit', 'type' => 'number', 'label' => __( 'Most recommendations to show', 'terra-firma' ), 'default' => 4, 'min' => 1, 'max' => 12 ),
			array( 'key' => 'show_coupon', 'type' => 'checkbox', 'label' => __( 'Show the discount code field', 'terra-firma' ), 'default' => true ),

			array( 'key' => 's_product', 'type' => 'section', 'label' => __( 'Product pages', 'terra-firma' ), 'description' => __( 'In Elementor, look for the “Slick Shop” widgets to build product templates. Colour circles: Products → Attributes → Configure terms → Swatch colour (common colour names work automatically).', 'terra-firma' ) ),
			array( 'key' => 'replace_layout', 'type' => 'checkbox', 'label' => __( 'Use the Slick layout on every product page automatically', 'terra-firma' ), 'default' => false, 'description' => __( 'Leave off if you design product pages with Elementor templates — use the Slick Shop widgets there instead.', 'terra-firma' ) ),
			array( 'key' => 'sticky_atc', 'type' => 'checkbox', 'label' => __( 'Show a sticky add-to-cart bar once the main button scrolls away', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'buy_now', 'type' => 'checkbox', 'label' => __( 'Show a “Buy it now” button that goes straight to checkout', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'buy_now_text', 'type' => 'text', 'label' => __( '“Buy it now” text', 'terra-firma' ), 'default' => __( 'Buy it now', 'terra-firma' ) ),
			array( 'key' => 'low_stock_threshold', 'type' => 'number', 'label' => __( 'Show “Only X left” at or below (0 = never)', 'terra-firma' ), 'default' => 5, 'min' => 0, 'max' => 1000 ),
			array( 'key' => 'delivery_min', 'type' => 'text', 'label' => __( 'Delivery estimate from (business days, blank = hide)', 'terra-firma' ), 'default' => '3' ),
			array( 'key' => 'delivery_max', 'type' => 'text', 'label' => __( 'Delivery estimate to (business days)', 'terra-firma' ), 'default' => '6' ),
			array( 'key' => 'trust_lines', 'type' => 'text', 'label' => __( 'Trust lines (separate with | )', 'terra-firma' ), 'default' => __( 'Free shipping on qualifying orders|30-day easy returns|Secure checkout', 'terra-firma' ) ),
			array( 'key' => 'shipping_returns', 'type' => 'textarea', 'rows' => 3, 'label' => __( 'Shipping & returns text', 'terra-firma' ), 'default' => __( 'Orders ship within 1–2 business days. Returns are free within 30 days of delivery — items must be unused and in original packaging.', 'terra-firma' ) ),
		);
		return $f;
	}

	private function gf_forms() {
		$out = array( '0' => __( '— Choose a form —', 'terra-firma' ) );
		if ( class_exists( 'GFAPI' ) ) {
			foreach ( (array) GFAPI::get_forms( true, false, 'title' ) as $form ) {
				$out[ (string) $form['id'] ] = $form['title'] . ' (#' . $form['id'] . ')';
			}
		}
		return $out;
	}

	private function standalone_active() {
		$active = TF_Meta::active_plugins();
		foreach ( array_keys( $active ) as $file ) {
			if ( 'slick-cart.php' === basename( $file ) ) {
				return true;
			}
		}
		return false;
	}

	public function card_extra() {
		if ( ! class_exists( 'WooCommerce' ) && ! isset( TF_Meta::active_plugins()['woocommerce/woocommerce.php'] ) ) {
			echo '<p class="tf-alert tf-alert-warn">' . esc_html__( 'Needs WooCommerce, which isn’t active on this site.', 'terra-firma' ) . '</p>';
		}
		if ( $this->standalone_active() ) {
			echo '<p class="tf-alert tf-alert-warn">' . esc_html__( 'The stand-alone Slick Cart plugin is active, so this module stays idle. Switching the module on copies that plugin’s settings here — then deactivate the plugin.', 'terra-firma' ) . '</p>';
		}
		if ( TF_Settings::is_enabled( $this->id ) ) {
			echo '<p class="tf-muted tf-small">' . esc_html__( 'Shortcode for menus and headers: [slick_cart_button label="Cart"]', 'terra-firma' ) . '</p>';
		}
		echo '<details class="tf-small"><summary><strong>' . esc_html__( 'Setting up the checkout form (Gravity Forms)', 'terra-firma' ) . '</strong></summary><ol>';
		echo '<li>' . esc_html__( 'Make a form with Name, Email and your payment field (e.g. Stripe). Add an Address field only if you need one.', 'terra-firma' ) . '</li>';
		echo '<li>' . esc_html__( 'Add one Product field (Single product, any name) and a Total field. The price is replaced with the cart’s total when people pay, so whatever price you give it doesn’t matter, and it can’t be changed in the browser.', 'terra-firma' ) . '</li>';
		echo '<li>' . esc_html__( 'Add a Hidden field and, under Advanced, tick “Allow field to be populated dynamically” with the parameter name billing. It is set to “yearly” when every item in the cart is a yearly license, otherwise “once”.', 'terra-firma' ) . '</li>';
		echo '<li>' . esc_html__( 'Payment feeds: a Subscription feed (Recurring amount: Form total, every 1 year) with the condition billing is yearly, and a Products and services feed (Payment amount: Form total) with the condition billing is once.', 'terra-firma' ) . '</li>';
		echo '<li>' . esc_html__( 'Optional: a Single line text field with the parameter name license_key lets customers renew an existing key; a renewal link with ?license_key=… fills it in.', 'terra-firma' ) . '</li>';
		echo '<li>' . esc_html__( 'Choose the form above and set “Checkout with” to Gravity Forms. Your WooCommerce checkout page now shows the summary and this form; after paying, customers land on WooCommerce’s thank-you page with any license keys.', 'terra-firma' ) . '</li>';
		echo '<li>' . esc_html__( 'Don’t also add this form under Licenses › Settings › Sales forms in Simple License Server: the WooCommerce order issues the keys.', 'terra-firma' ) . '</li>';
		echo '</ol></details>';
	}

	public function init() {
		add_action( 'plugins_loaded', array( $this, 'boot' ), 20 );
		add_action( 'admin_init', array( $this, 'migrate' ) );
	}

	/** First run: bring over the stand-alone plugin's settings (only in the admin, once). */
	public function migrate() {
		$stored = TF_Settings::module( $this->id );
		if ( ! empty( $stored['migrated'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		require_once TF_DIR . 'includes/store/slick-cart/class-slick-cart-settings.php';
		TF_Settings::apply_changes( array( $this->id => array_merge( Slick_Cart_Settings::legacy_values(), array( 'migrated' => true ) ) ) );
		if ( class_exists( 'Slick_Cart_Settings' ) ) {
			Slick_Cart_Settings::flush();
		}
	}

	public function boot() {
		// The stand-alone plugin defines the same classes; never load both.
		if ( ! class_exists( 'WooCommerce' ) || class_exists( 'Slick_Cart' ) ) {
			return;
		}
		$dir = TF_DIR . 'includes/store/slick-cart/';
		require_once $dir . 'class-slick-cart-settings.php';
		require_once $dir . 'class-slick-cart-renderer.php';
		require_once $dir . 'class-slick-cart-ajax.php';
		require_once $dir . 'class-slick-product.php';
		require_once $dir . 'elementor/class-slick-elementor.php';
		require_once $dir . 'class-slick-cart.php';
		require_once $dir . 'class-slick-gf-checkout.php';
		Slick_Cart::instance();
		Slick_GF_Checkout::init();
		add_action( 'update_option_' . TF_OPTION, array( 'Slick_Cart_Settings', 'flush' ) );
		add_action( 'update_option_' . TF_OPTION, array( 'Slick_Cart', 'flush_threshold' ) );
	}
}

return new TF_Mod_Slick_Cart();

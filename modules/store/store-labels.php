<?php
defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/store/class-tf-store-module.php';

class TF_Mod_Store_Labels extends TF_Store_Module {

	public $id = 'store_labels';

	public function title() {
		return __( 'Price & Button Labels', 'terra-firma' );
	}

	public function description() {
		return __( 'Change the words around your prices and buttons: add-to-cart text by product type, “Call for price” for products without a price, a label for free products, text before or after prices, “From” prices for variable products and the “Place order” button.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 's_atc', 'type' => 'section', 'label' => __( 'Add-to-cart buttons', 'terra-firma' ), 'description' => __( 'Leave any box blank to keep WooCommerce’s wording.', 'terra-firma' ) ),
			array( 'key' => 'atc_single', 'type' => 'text', 'label' => __( 'On product pages', 'terra-firma' ), 'default' => '', 'placeholder' => __( 'Add to cart', 'terra-firma' ) ),
			array( 'key' => 'atc_simple', 'type' => 'text', 'label' => __( 'In the shop — simple products', 'terra-firma' ), 'default' => '', 'placeholder' => __( 'Add to cart', 'terra-firma' ) ),
			array( 'key' => 'atc_variable', 'type' => 'text', 'label' => __( 'In the shop — variable products', 'terra-firma' ), 'default' => '', 'placeholder' => __( 'Select options', 'terra-firma' ) ),
			array( 'key' => 'atc_grouped', 'type' => 'text', 'label' => __( 'In the shop — grouped products', 'terra-firma' ), 'default' => '', 'placeholder' => __( 'View products', 'terra-firma' ) ),
			array( 'key' => 'atc_out_of_stock', 'type' => 'text', 'label' => __( 'In the shop — out of stock', 'terra-firma' ), 'default' => '', 'placeholder' => __( 'Read more', 'terra-firma' ) ),
			array( 'key' => 'atc_in_cart', 'type' => 'text', 'label' => __( 'When the product is already in the cart', 'terra-firma' ), 'default' => '', 'placeholder' => __( 'e.g. Add another', 'terra-firma' ) ),

			array( 'key' => 's_price', 'type' => 'section', 'label' => __( 'Prices', 'terra-firma' ) ),
			array( 'key' => 'price_prefix', 'type' => 'text', 'label' => __( 'Text before every price', 'terra-firma' ), 'default' => '', 'placeholder' => __( 'e.g. Only', 'terra-firma' ) ),
			array( 'key' => 'price_suffix', 'type' => 'text', 'label' => __( 'Text after every price', 'terra-firma' ), 'default' => '', 'placeholder' => __( 'e.g. + VAT', 'terra-firma' ) ),
			array(
				'key'     => 'price_where',
				'type'    => 'select',
				'label'   => __( 'Show that text', 'terra-firma' ),
				'options' => array(
					'all'    => __( 'Everywhere', 'terra-firma' ),
					'single' => __( 'Only on product pages', 'terra-firma' ),
					'loop'   => __( 'Only in the shop and lists', 'terra-firma' ),
				),
				'default' => 'all',
			),
			array( 'key' => 'variable_from', 'type' => 'checkbox', 'label' => __( 'Show variable products as “From $X” instead of a price range', 'terra-firma' ), 'default' => false ),
			array( 'key' => 'from_text', 'type' => 'text', 'label' => __( '“From” wording', 'terra-firma' ), 'default' => __( 'From', 'terra-firma' ) ),
			array( 'key' => 'free_label', 'type' => 'text', 'label' => __( 'Label for free products', 'terra-firma' ), 'default' => '', 'placeholder' => __( 'e.g. Free', 'terra-firma' ) ),
			array( 'key' => 'empty_label', 'type' => 'html', 'rows' => 2, 'label' => __( 'Text when a product has no price (“Call for price”)', 'terra-firma' ), 'default' => '', 'description' => __( 'Products with no price can’t be bought, so this is a good place for a phone number or a link to your contact page.', 'terra-firma' ) ),

			array( 'key' => 's_checkout', 'type' => 'section', 'label' => __( 'Cart and checkout buttons', 'terra-firma' ) ),
			array( 'key' => 'proceed_text', 'type' => 'text', 'label' => __( '“Proceed to checkout” button', 'terra-firma' ), 'default' => '', 'placeholder' => __( 'Proceed to checkout', 'terra-firma' ) ),
			array( 'key' => 'place_order_text', 'type' => 'text', 'label' => __( '“Place order” button', 'terra-firma' ), 'default' => '', 'placeholder' => __( 'Place order', 'terra-firma' ) ),
		);
	}

	protected function card_note() {
		return __( 'The cart and checkout button text applies to the classic (shortcode) cart and checkout.', 'terra-firma' );
	}

	protected function hooks() {
		add_filter( 'woocommerce_product_single_add_to_cart_text', array( $this, 'single_text' ), 20, 2 );
		add_filter( 'woocommerce_product_add_to_cart_text', array( $this, 'loop_text' ), 20, 2 );
		add_filter( 'woocommerce_get_price_html', array( $this, 'price_html' ), 100, 2 );
		add_filter( 'woocommerce_empty_price_html', array( $this, 'empty_price' ), 20, 2 );
		if ( '' !== $this->get( 'place_order_text', '' ) ) {
			add_filter( 'woocommerce_order_button_text', array( $this, 'place_order' ), 20 );
		}
		if ( '' !== $this->get( 'proceed_text', '' ) ) {
			add_filter( 'gettext_woocommerce', array( $this, 'gettext' ), 20, 2 );
		}
	}

	/** Is this product already in the shopper's cart? */
	private function in_cart( $product ) {
		if ( ! function_exists( 'WC' ) || ! WC()->cart || ! $product ) {
			return false;
		}
		$id = $product->get_id();
		foreach ( WC()->cart->get_cart() as $item ) {
			if ( (int) $item['product_id'] === $id || (int) $item['variation_id'] === $id ) {
				return true;
			}
		}
		return false;
	}

	public function single_text( $text, $product = null ) {
		$in_cart = (string) $this->get( 'atc_in_cart', '' );
		if ( '' !== $in_cart && $product && $product->is_type( 'simple' ) && $this->in_cart( $product ) ) {
			return $in_cart;
		}
		$custom = (string) $this->get( 'atc_single', '' );
		return '' !== $custom ? $custom : $text;
	}

	public function loop_text( $text, $product = null ) {
		if ( ! $product || $product->is_type( 'external' ) ) {
			return $text;
		}
		if ( ! $product->is_in_stock() || ! $product->is_purchasable() ) {
			$custom = (string) $this->get( 'atc_out_of_stock', '' );
			return '' !== $custom && ! $product->is_in_stock() ? $custom : $text;
		}
		$in_cart = (string) $this->get( 'atc_in_cart', '' );
		if ( '' !== $in_cart && $product->is_type( 'simple' ) && $this->in_cart( $product ) ) {
			return $in_cart;
		}
		foreach ( array( 'simple', 'variable', 'grouped' ) as $type ) {
			if ( $product->is_type( $type ) ) {
				$custom = (string) $this->get( 'atc_' . $type, '' );
				return '' !== $custom ? $custom : $text;
			}
		}
		return $text;
	}

	/** Are we rendering a single product's own price (not a related/upsell loop)? */
	private function is_single_context( $product ) {
		if ( ! is_product() ) {
			return false;
		}
		global $woocommerce_loop;
		$in_loop = ! empty( $woocommerce_loop['name'] ) || ( function_exists( 'wc_get_loop_prop' ) && wc_get_loop_prop( 'name' ) );
		return ! $in_loop && (int) get_queried_object_id() === (int) ( $product->get_parent_id() ? $product->get_parent_id() : $product->get_id() );
	}

	public function price_html( $html, $product ) {
		if ( ! $this->front() || ! $product || '' === $html ) {
			return $html;
		}

		// Variable products: "From $X".
		if ( $this->get( 'variable_from', false ) && $product->is_type( 'variable' ) ) {
			$min = $product->get_variation_price( 'min', true );
			$max = $product->get_variation_price( 'max', true );
			if ( $min !== $max ) {
				$html = '<span class="tf-price-from">' . esc_html( (string) $this->get( 'from_text', __( 'From', 'terra-firma' ) ) ) . '</span> ' . wc_price( $min ) . $product->get_price_suffix();
			}
		}

		// Free products.
		$free = (string) $this->get( 'free_label', '' );
		if ( '' !== $free && '' !== (string) $product->get_price() && 0.0 === (float) $product->get_price() && ! $product->is_type( 'variable' ) && ! $product->is_type( 'grouped' ) ) {
			return '<span class="tf-price-free">' . esc_html( $free ) . '</span>';
		}

		$prefix = (string) $this->get( 'price_prefix', '' );
		$suffix = (string) $this->get( 'price_suffix', '' );
		if ( '' === $prefix && '' === $suffix ) {
			return $html;
		}
		$where = $this->get( 'price_where', 'all' );
		if ( 'all' !== $where ) {
			$single = $this->is_single_context( $product );
			if ( ( 'single' === $where && ! $single ) || ( 'loop' === $where && $single ) ) {
				return $html;
			}
		}
		if ( '' !== $prefix ) {
			$html = '<span class="tf-price-prefix">' . esc_html( $prefix ) . '</span> ' . $html;
		}
		if ( '' !== $suffix ) {
			$html .= ' <span class="tf-price-suffix">' . esc_html( $suffix ) . '</span>';
		}
		return $html;
	}

	public function empty_price( $html, $product = null ) {
		$label = (string) $this->get( 'empty_label', '' );
		return '' !== $label ? '<span class="tf-price-empty">' . wp_kses_post( $label ) . '</span>' : $html;
	}

	public function place_order( $text ) {
		return (string) $this->get( 'place_order_text', $text );
	}

	public function gettext( $translation, $text ) {
		if ( 'Proceed to checkout' === $text ) {
			return (string) $this->get( 'proceed_text', $translation );
		}
		return $translation;
	}
}

return new TF_Mod_Store_Labels();

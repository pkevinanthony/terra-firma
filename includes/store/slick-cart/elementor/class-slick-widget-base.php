<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;

/**
 * Shared controls for all Slick Shop widgets.
 */
abstract class Slick_Widget_Base extends \Elementor\Widget_Base {

	public function get_categories(): array {
		return array( 'slick-shop', 'woocommerce-elements-single' );
	}

	public function get_style_depends(): array {
		return array( 'slick-product' );
	}

	public function get_script_depends(): array {
		return array( 'wc-add-to-cart-variation', 'slick-product' );
	}

	public function get_keywords(): array {
		return array( 'woocommerce', 'product', 'shop', 'slick', 'shopify' );
	}

	protected function yes( $settings, $key ) {
		return isset( $settings[ $key ] ) && 'yes' === $settings[ $key ];
	}

	/** "Which product?" control — blank means the product being viewed. */
	protected function product_source_controls() {
		$this->start_controls_section( 'sp_source', array( 'label' => __( 'Product', 'terra-firma' ) ) );
		$this->add_control( 'product_id', array(
			'label'       => __( 'Product ID', 'terra-firma' ),
			'type'        => Controls_Manager::NUMBER,
			'description' => __( 'Leave blank to use the product being viewed (recommended in a Single Product template). In the editor, your newest product is shown as a preview.', 'terra-firma' ),
		) );
		$this->end_controls_section();
	}

	/** Brand colours + radius, scoped to this widget via CSS variables. */
	protected function style_controls( $with_title = true ) {
		$this->start_controls_section( 'sp_style', array(
			'label' => __( 'Style', 'terra-firma' ),
			'tab'   => Controls_Manager::TAB_STYLE,
		) );
		$this->add_control( 'accent', array(
			'label'     => __( 'Button color', 'terra-firma' ),
			'type'      => Controls_Manager::COLOR,
			'selectors' => array( '{{WRAPPER}}' => '--sp-accent: {{VALUE}};' ),
		) );
		$this->add_control( 'accent_text', array(
			'label'     => __( 'Button text color', 'terra-firma' ),
			'type'      => Controls_Manager::COLOR,
			'selectors' => array( '{{WRAPPER}}' => '--sp-accent-text: {{VALUE}};' ),
		) );
		$this->add_control( 'text_color', array(
			'label'     => __( 'Text color', 'terra-firma' ),
			'type'      => Controls_Manager::COLOR,
			'selectors' => array( '{{WRAPPER}}' => '--sp-text: {{VALUE}};' ),
		) );
		$this->add_control( 'sale_color', array(
			'label'     => __( 'Sale badge color', 'terra-firma' ),
			'type'      => Controls_Manager::COLOR,
			'selectors' => array( '{{WRAPPER}}' => '--sp-sale: {{VALUE}};' ),
		) );
		$this->add_responsive_control( 'radius', array(
			'label'      => __( 'Corner roundness', 'terra-firma' ),
			'type'       => Controls_Manager::SLIDER,
			'size_units' => array( 'px' ),
			'range'      => array( 'px' => array( 'min' => 0, 'max' => 32 ) ),
			'selectors'  => array( '{{WRAPPER}}' => '--sp-radius: {{SIZE}}{{UNIT}};' ),
		) );
		if ( $with_title ) {
			$this->add_group_control( Group_Control_Typography::get_type(), array(
				'name'     => 'title_typo',
				'label'    => __( 'Title typography', 'terra-firma' ),
				'selector' => '{{WRAPPER}} .sp-title, {{WRAPPER}} .sp-pairs__title',
			) );
			$this->add_group_control( Group_Control_Typography::get_type(), array(
				'name'     => 'price_typo',
				'label'    => __( 'Price typography', 'terra-firma' ),
				'selector' => '{{WRAPPER}} .sp-price',
			) );
		}
		$this->add_group_control( Group_Control_Typography::get_type(), array(
			'name'     => 'button_typo',
			'label'    => __( 'Button typography', 'terra-firma' ),
			'selector' => '{{WRAPPER}} .sp-atc, {{WRAPPER}} .sp-buynow, {{WRAPPER}} .sp-card__btn',
		) );
		$this->end_controls_section();
	}

	protected function buybox_controls() {
		$this->start_controls_section( 'sp_buybox', array( 'label' => __( 'Buy box', 'terra-firma' ) ) );
		foreach ( array(
			'bb_title'    => __( 'Show title', 'terra-firma' ),
			'bb_rating'   => __( 'Show star rating', 'terra-firma' ),
			'bb_excerpt'  => __( 'Show short description', 'terra-firma' ),
			'bb_stock'    => __( 'Show stock status', 'terra-firma' ),
			'bb_delivery' => __( 'Show delivery estimate', 'terra-firma' ),
			'bb_trust'    => __( 'Show trust badges', 'terra-firma' ),
			'bb_buy_now'  => __( 'Show "Buy it now" button', 'terra-firma' ),
		) as $k => $label ) {
			$this->add_control( $k, array( 'label' => $label, 'type' => Controls_Manager::SWITCHER, 'default' => 'yes' ) );
		}
		$this->add_control( 'bb_title_tag', array(
			'label'   => __( 'Title HTML tag', 'terra-firma' ),
			'type'    => Controls_Manager::SELECT,
			'default' => 'h1',
			'options' => array( 'h1' => 'H1', 'h2' => 'H2', 'h3' => 'H3', 'div' => 'div' ),
		) );
		$this->add_control( 'bb_atc_text', array( 'label' => __( 'Add to cart text', 'terra-firma' ), 'type' => Controls_Manager::TEXT, 'default' => __( 'Add to cart', 'terra-firma' ) ) );
		$this->add_control( 'bb_buy_text', array( 'label' => __( 'Buy now text', 'terra-firma' ), 'type' => Controls_Manager::TEXT, 'default' => Slick_Cart_Settings::get( 'buy_now_text' ), 'condition' => array( 'bb_buy_now' => 'yes' ) ) );
		$this->end_controls_section();
	}

	protected function buybox_args( $s ) {
		return array(
			'title'     => $this->yes( $s, 'bb_title' ),
			'title_tag' => isset( $s['bb_title_tag'] ) ? $s['bb_title_tag'] : 'h1',
			'rating'    => $this->yes( $s, 'bb_rating' ),
			'excerpt'   => $this->yes( $s, 'bb_excerpt' ),
			'stock'     => $this->yes( $s, 'bb_stock' ),
			'delivery'  => $this->yes( $s, 'bb_delivery' ),
			'trust'     => $this->yes( $s, 'bb_trust' ),
			'buy_now'   => $this->yes( $s, 'bb_buy_now' ),
			'atc_text'  => ! empty( $s['bb_atc_text'] ) ? $s['bb_atc_text'] : __( 'Add to cart', 'terra-firma' ),
			'buy_text'  => ! empty( $s['bb_buy_text'] ) ? $s['bb_buy_text'] : Slick_Cart_Settings::get( 'buy_now_text' ),
		);
	}

	protected function gallery_controls() {
		$this->start_controls_section( 'sp_gallery', array( 'label' => __( 'Gallery', 'terra-firma' ) ) );
		$this->add_control( 'g_thumbs', array(
			'label'   => __( 'Thumbnails', 'terra-firma' ),
			'type'    => Controls_Manager::SELECT,
			'default' => 'bottom',
			'options' => array( 'bottom' => __( 'Below image', 'terra-firma' ), 'left' => __( 'Left of image', 'terra-firma' ), 'none' => __( 'Hidden (dots only)', 'terra-firma' ) ),
		) );
		$this->add_control( 'g_zoom', array( 'label' => __( 'Click to zoom', 'terra-firma' ), 'type' => Controls_Manager::SWITCHER, 'default' => 'yes' ) );
		$this->end_controls_section();
	}

	protected function gallery_args( $s ) {
		return array( 'thumbs' => isset( $s['g_thumbs'] ) ? $s['g_thumbs'] : 'bottom', 'zoom' => $this->yes( $s, 'g_zoom' ) );
	}

	protected function details_controls() {
		$this->start_controls_section( 'sp_details', array( 'label' => __( 'Details accordion', 'terra-firma' ) ) );
		foreach ( array(
			'd_description' => __( 'Description', 'terra-firma' ),
			'd_additional'  => __( 'Details & specs', 'terra-firma' ),
			'd_shipping'    => __( 'Shipping & returns (text from Slick Cart settings)', 'terra-firma' ),
			'd_reviews'     => __( 'Reviews', 'terra-firma' ),
			'd_open_first'  => __( 'Open first section', 'terra-firma' ),
		) as $k => $label ) {
			$this->add_control( $k, array( 'label' => $label, 'type' => Controls_Manager::SWITCHER, 'default' => 'yes' ) );
		}
		$rep = new \Elementor\Repeater();
		$rep->add_control( 'title', array( 'label' => __( 'Title', 'terra-firma' ), 'type' => Controls_Manager::TEXT, 'default' => __( 'Care instructions', 'terra-firma' ) ) );
		$rep->add_control( 'content', array( 'label' => __( 'Content', 'terra-firma' ), 'type' => Controls_Manager::WYSIWYG ) );
		$this->add_control( 'd_extra', array(
			'label'       => __( 'Extra sections (same on every product)', 'terra-firma' ),
			'type'        => Controls_Manager::REPEATER,
			'fields'      => $rep->get_controls(),
			'title_field' => '{{{ title }}}',
			'default'     => array(),
		) );
		$this->end_controls_section();
	}

	protected function details_args( $s ) {
		return array(
			'description' => $this->yes( $s, 'd_description' ),
			'additional'  => $this->yes( $s, 'd_additional' ),
			'shipping'    => $this->yes( $s, 'd_shipping' ),
			'reviews'     => $this->yes( $s, 'd_reviews' ),
			'open_first'  => $this->yes( $s, 'd_open_first' ),
			'extra'       => isset( $s['d_extra'] ) ? $s['d_extra'] : array(),
		);
	}

	protected function pairs_controls( $toggle = false ) {
		$this->start_controls_section( 'sp_pairs', array( 'label' => __( 'Pairs well with', 'terra-firma' ) ) );
		if ( $toggle ) {
			$this->add_control( 'p_show', array( 'label' => __( 'Show section', 'terra-firma' ), 'type' => Controls_Manager::SWITCHER, 'default' => 'yes' ) );
		}
		$this->add_control( 'p_title', array( 'label' => __( 'Heading', 'terra-firma' ), 'type' => Controls_Manager::TEXT, 'default' => __( 'Pairs well with', 'terra-firma' ) ) );
		$this->add_control( 'p_limit', array( 'label' => __( 'Number of products', 'terra-firma' ), 'type' => Controls_Manager::NUMBER, 'default' => 4, 'min' => 1, 'max' => 12 ) );
		$this->add_control( 'p_source', array(
			'label'   => __( 'Source', 'terra-firma' ),
			'type'    => Controls_Manager::SELECT,
			'default' => 'auto',
			'options' => array( 'auto' => __( 'Upsells + cross-sells, then related', 'terra-firma' ), 'upsells' => __( 'Upsells', 'terra-firma' ), 'cross' => __( 'Cross-sells', 'terra-firma' ), 'related' => __( 'Related', 'terra-firma' ) ),
		) );
		$this->end_controls_section();
	}

	protected function pairs_args( $s ) {
		return array(
			'title'  => isset( $s['p_title'] ) ? $s['p_title'] : '',
			'limit'  => ! empty( $s['p_limit'] ) ? (int) $s['p_limit'] : 4,
			'source' => isset( $s['p_source'] ) ? $s['p_source'] : 'auto',
		);
	}

	protected function current_product() {
		$s = $this->get_settings_for_display();
		return Slick_Product::product( ! empty( $s['product_id'] ) ? $s['product_id'] : 0 );
	}

	/** Make the global $product match, so WooCommerce hooks inside our output behave. */
	protected function with_product( $product, $cb ) {
		global $post;
		$prev_product = isset( $GLOBALS['product'] ) ? $GLOBALS['product'] : null;
		$prev_post    = $post;
		if ( $product ) {
			$GLOBALS['product'] = $product;
			$post               = get_post( $product->get_id() ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
			setup_postdata( $post );
		}
		echo $cb( $product ); // phpcs:ignore
		$GLOBALS['product'] = $prev_product;
		$post               = $prev_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		if ( $prev_post ) {
			setup_postdata( $prev_post );
		}
	}
}

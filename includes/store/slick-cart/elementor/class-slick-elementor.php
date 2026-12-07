<?php
defined( 'ABSPATH' ) || exit;

/**
 * Registers the "Slick Shop" widget category and product-page widgets.
 */
class Slick_Elementor {

	public function __construct() {
		add_action( 'elementor/elements/categories_registered', array( $this, 'category' ) );
		add_action( 'elementor/widgets/register', array( $this, 'widgets' ) );
		add_action( 'elementor/preview/enqueue_styles', array( $this, 'preview_assets' ) );
	}

	public function category( $manager ) {
		$manager->add_category( 'slick-shop', array(
			'title' => __( 'Slick Shop', 'terra-firma' ),
			'icon'  => 'eicon-cart',
		) );
	}

	public function widgets( $manager ) {
		require_once __DIR__ . '/class-slick-widget-base.php';
		require_once __DIR__ . '/widgets.php';
		foreach ( array( 'Slick_Widget_Product_Page', 'Slick_Widget_Gallery', 'Slick_Widget_Buybox', 'Slick_Widget_Details', 'Slick_Widget_Pairs' ) as $cls ) {
			$manager->register( new $cls() );
		}
	}

	public function preview_assets() {
		wp_enqueue_style( 'slick-product' );
		wp_enqueue_script( 'slick-product' );
		if ( wp_script_is( 'wc-add-to-cart-variation', 'registered' ) ) {
			wp_enqueue_script( 'wc-add-to-cart-variation' );
		}
	}
}

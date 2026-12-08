<?php
defined( 'ABSPATH' ) || exit;

class TF_El_Woo_Carousel extends TF_El_Widget {

	const ID = 'woo-carousel';

	protected $styles  = array( 'tf-el-carousel', 'tf-el-wc' );
	protected $scripts = array( 'tf-el-carousel' );

	public function get_style_depends() {
		return $this->styles;
	}

	public function get_icon() {
		return 'eicon-product-related';
	}

	public function get_keywords() {
		return array( 'woocommerce', 'products', 'carousel', 'slider', 'shop' );
	}

	protected function register_controls() {
		$this->product_query_controls( 8 );
		$this->carousel_controls( 4 );
		$this->product_card_controls();
	}

	protected function render() {
		$s  = $this->s();
		$ps = self::products_query( $s );
		if ( ! $ps ) {
			return;
		}
		echo $this->carousel_open( $s, __( 'Products', 'terra-firma' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
		foreach ( $ps as $i => $p ) {
			echo self::carousel_slide_open( $i, count( $ps ) ) . self::product_card( $p, $s ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo self::carousel_close( $s ); // phpcs:ignore WordPress.Security.EscapeOutput
	}
}

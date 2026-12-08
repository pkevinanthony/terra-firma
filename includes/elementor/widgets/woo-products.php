<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;

class TF_El_Woo_Products extends TF_El_Widget {

	const ID = 'woo-products';

	protected $styles = array( 'tf-el-wc' );

	public function get_icon() {
		return 'eicon-products';
	}

	public function get_keywords() {
		return array( 'woocommerce', 'products', 'shop', 'grid', 'list', 'store' );
	}

	protected function register_controls() {
		$this->product_query_controls( 8 );
		$this->section( 'c_layout', __( 'Layout', 'terra-firma' ) );
		$this->select( 'layout', __( 'Layout', 'terra-firma' ), array( 'grid' => __( 'Grid', 'terra-firma' ), 'list' => __( 'List (image beside the details)', 'terra-firma' ) ), 'grid' );
		$this->add_responsive_control( 'columns', array( 'label' => __( 'Columns', 'terra-firma' ), 'type' => CM::NUMBER, 'min' => 1, 'max' => 6, 'default' => 4, 'tablet_default' => 2, 'mobile_default' => 1, 'condition' => array( 'layout' => 'grid' ), 'selectors' => array( '{{WRAPPER}} .tf-wcg' => '--tf-wcg-cols: {{VALUE}};' ) ) );
		$this->slider( 'gap', __( 'Space between products', 'terra-firma' ), '{{WRAPPER}} .tf-wcg', '--tf-wcg-gap', 24, array( 'px' => array( 'min' => 0, 'max' => 80 ) ) );
		$this->text( 'empty', __( 'Text when there are no products', 'terra-firma' ), __( 'No products to show yet.', 'terra-firma' ) );
		$this->end();
		$this->product_card_controls();
	}

	protected function render() {
		$s  = $this->s();
		$ps = self::products_query( $s );
		if ( ! $ps ) {
			echo '<p class="tf-wc-empty">' . esc_html( $s['empty'] ) . '</p>';
			return;
		}
		$list = 'list' === $s['layout'];
		echo '<ul class="tf-wcg' . ( $list ? ' tf-wcg-list' : '' ) . '">';
		foreach ( $ps as $p ) {
			echo '<li>' . self::product_card( $p, $s, $list ? 'tf-wc-side' : '' ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</ul>';
	}
}

<?php
defined( 'ABSPATH' ) || exit;

class TF_El_Woo_Title extends TF_El_Widget {

	const ID = 'woo-title';

	public function get_icon() {
		return 'eicon-product-title';
	}

	public function get_keywords() {
		return array( 'woocommerce', 'product', 'title', 'name', 'heading' );
	}

	/** The product being viewed, or the one chosen. */
	public static function product_for( $s ) {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return null;
		}
		$id = (int) ( $s['product_id'] ?? 0 );
		if ( ! $id && is_singular( 'product' ) ) {
			$id = get_queried_object_id();
		}
		if ( ! $id && \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
			$one = wc_get_products( array( 'limit' => 1, 'status' => 'publish', 'return' => 'ids' ) );
			$id  = $one ? (int) $one[0] : 0;
		}
		$p = $id ? wc_get_product( $id ) : null;
		return $p ? $p : null;
	}

	protected function register_controls() {
		$this->section( 'c_title', __( 'Product title', 'terra-firma' ) );
		$this->number( 'product_id', __( 'Product ID (0 = the product being viewed)', 'terra-firma' ), 0, array( 'min' => 0 ) );
		$this->tag_ctl( 'tag', 'h1' );
		$this->toggle( 'link', __( 'Link to the product', 'terra-firma' ), '' );
		$this->align_ctl( 'align', '{{WRAPPER}} .tf-wct' );
		$this->end();
		$this->section( 's_title', __( 'Title', 'terra-firma' ), 'style' );
		$this->typo( 'typo', '{{WRAPPER}} .tf-wct' );
		$this->color( 'color', __( 'Color', 'terra-firma' ), '{{WRAPPER}} .tf-wct, {{WRAPPER}} .tf-wct a' );
		$this->end();
	}

	protected function render() {
		$s = $this->s();
		$p = self::product_for( $s );
		if ( ! $p ) {
			return;
		}
		$tag  = self::tag( $s['tag'] );
		$name = esc_html( $p->get_name() );
		echo '<' . $tag . ' class="tf-wct">' . ( self::on( $s, 'link' ) ? '<a href="' . esc_url( $p->get_permalink() ) . '">' . $name . '</a>' : $name ) . '</' . $tag . '>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
}

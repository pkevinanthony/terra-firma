<?php
defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/woo-title.php';

class TF_El_Woo_Rating extends TF_El_Widget {

	const ID = 'woo-rating';

	protected $styles = array( 'tf-el-wc' );

	public function get_icon() {
		return 'eicon-product-rating';
	}

	public function get_keywords() {
		return array( 'woocommerce', 'product', 'rating', 'stars', 'reviews' );
	}

	protected function register_controls() {
		$this->section( 'c_rating', __( 'Product rating', 'terra-firma' ) );
		$this->number( 'product_id', __( 'Product ID (0 = the product being viewed)', 'terra-firma' ), 0, array( 'min' => 0 ) );
		$this->toggle( 'show_count', __( 'Number of reviews, linked to the reviews', 'terra-firma' ) );
		$this->toggle( 'show_empty', __( 'Show “No reviews yet” when there are none', 'terra-firma' ), '' );
		$this->align_ctl( 'align', '{{WRAPPER}} .tf-wcr', '', 'justify-content', false );
		$this->end();
		$this->section( 's_rating', __( 'Stars', 'terra-firma' ), 'style' );
		$this->color( 'star', __( 'Star color', 'terra-firma' ), '{{WRAPPER}} .tf-tq-stars', '--tf-star' );
		$this->slider( 'size', __( 'Star size', 'terra-firma' ), '{{WRAPPER}} .tf-tq-stars', 'font-size', 18, array( 'px' => array( 'min' => 10, 'max' => 48 ) ) );
		$this->color( 'link', __( 'Link color', 'terra-firma' ), '{{WRAPPER}} .tf-wcr a' );
		$this->end();
	}

	protected function render() {
		$s = $this->s();
		$p = TF_El_Woo_Title::product_for( $s );
		if ( ! $p ) {
			return;
		}
		$n = (int) $p->get_review_count();
		if ( $p->get_average_rating() <= 0 ) {
			if ( self::on( $s, 'show_empty' ) ) {
				echo '<div class="tf-wcr"><span class="tf-wcr-none">' . esc_html__( 'No reviews yet', 'terra-firma' ) . '</span></div>';
			}
			return;
		}
		echo '<div class="tf-wcr">' . self::stars( $p->get_average_rating() ); // phpcs:ignore WordPress.Security.EscapeOutput
		if ( self::on( $s, 'show_count' ) ) {
			$url = is_singular( 'product' ) && get_queried_object_id() === $p->get_id() ? '#reviews' : $p->get_permalink() . '#reviews';
			/* translators: %s: number of reviews */
			echo ' <a href="' . esc_url( $url ) . '">' . esc_html( sprintf( _n( '%s review', '%s reviews', $n, 'terra-firma' ), number_format_i18n( $n ) ) ) . '</a>';
		}
		echo '</div>';
	}
}

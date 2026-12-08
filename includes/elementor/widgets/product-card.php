<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;

class TF_El_Product_Card extends TF_El_Widget {

	const ID = 'product-card';

	public function get_icon() {
		return 'eicon-product-images';
	}

	public function get_keywords() {
		return array( 'product', 'card', 'shop', 'price', 'woocommerce', 'buy' );
	}

	protected function register_controls() {
		$this->section( 'c_product', __( 'Product', 'terra-firma' ) );
		if ( function_exists( 'wc_get_product' ) ) {
			$this->number( 'product_id', __( 'WooCommerce product ID (optional)', 'terra-firma' ), 0, array( 'min' => 0, 'description' => __( 'Fill this to take the name, image, price and link from the shop. The fields below are used when it is empty.', 'terra-firma' ) ) );
		}
		$this->media( 'image', __( 'Image', 'terra-firma' ) );
		$this->text( 'badge', __( 'Badge', 'terra-firma' ), __( 'New', 'terra-firma' ) );
		$this->text( 'title', __( 'Name', 'terra-firma' ), __( 'Linen throw blanket', 'terra-firma' ) );
		$this->text( 'category', __( 'Category', 'terra-firma' ), __( 'Home', 'terra-firma' ) );
		$this->number( 'rating', __( 'Rating (0 hides it)', 'terra-firma' ), 4.5, array( 'min' => 0, 'max' => 5, 'step' => 0.1 ) );
		$this->text( 'price', __( 'Price', 'terra-firma' ), '$68' );
		$this->text( 'old', __( 'Old price (shown struck through)', 'terra-firma' ), '$85' );
		$this->textarea( 'text', __( 'Short description', 'terra-firma' ), __( 'Stonewashed linen, soft from the first night.', 'terra-firma' ) );
		$this->text( 'button', __( 'Button text', 'terra-firma' ), __( 'Shop now', 'terra-firma' ) );
		$this->link( 'link', __( 'Link', 'terra-firma' ), array( 'default' => array( 'url' => '#' ) ) );
		$this->select( 'layout', __( 'Layout', 'terra-firma' ), array( 'stack' => __( 'Image on top', 'terra-firma' ), 'side' => __( 'Image beside', 'terra-firma' ) ), 'stack' );
		$this->select( 'hover', __( 'Image on hover', 'terra-firma' ), array( 'zoom' => __( 'Zoom', 'terra-firma' ), 'none' => __( 'None', 'terra-firma' ) ), 'zoom' );
		$this->end();
		$this->section( 's_card', __( 'Card', 'terra-firma' ), 'style' );
		$this->box( 'card', '{{WRAPPER}} .tf-prc' );
		$this->color( 'badge_bg', __( 'Badge color', 'terra-firma' ), '{{WRAPPER}} .tf-prc-badge', 'background-color' );
		$this->typo( 'title_typo', '{{WRAPPER}} .tf-prc-title', __( 'Name typography', 'terra-firma' ) );
		$this->color( 'price_color', __( 'Price color', 'terra-firma' ), '{{WRAPPER}} .tf-prc-price' );
		$this->color( 'star', __( 'Star color', 'terra-firma' ), '{{WRAPPER}} .tf-tq-stars', '--tf-star' );
		$this->end();
		$this->section( 's_btn', __( 'Button', 'terra-firma' ), 'style' );
		$this->button_style( 'btn', '{{WRAPPER}} .tf-prc-btn' );
		$this->end();
	}

	protected function render() {
		$s     = $this->s();
		$img   = self::image( $s['image'], 'medium_large', 'tf-prc-img' );
		$title = (string) $s['title'];
		$price = esc_html( $s['price'] );
		$old   = (string) $s['old'];
		$url   = $s['link'];
		$cat   = (string) $s['category'];
		$rate  = (float) $s['rating'];
		if ( ! empty( $s['product_id'] ) && function_exists( 'wc_get_product' ) ) {
			$p = wc_get_product( (int) $s['product_id'] );
			if ( $p ) {
				$title = $p->get_name();
				$img   = $p->get_image( 'woocommerce_thumbnail', array( 'class' => 'tf-prc-img' ) );
				$price = $p->get_price_html();
				$old   = '';
				$url   = array( 'url' => $p->get_permalink() );
				$rate  = (float) $p->get_average_rating();
				$cats  = wc_get_product_category_list( $p->get_id(), ', ' );
				$cat   = $cats ? wp_strip_all_tags( $cats ) : $cat;
			}
		}
		$a = $this->a_open( 'link', $url, 'tf-prc-link' );
		echo '<article class="tf-prc tf-prc-' . esc_attr( 'side' === $s['layout'] ? 'side' : 'stack' ) . ( 'zoom' === $s['hover'] ? ' tf-prc-zoom' : '' ) . '">';
		if ( $img ) {
			echo '<div class="tf-prc-media">' . $img; // phpcs:ignore WordPress.Security.EscapeOutput
			if ( '' !== (string) $s['badge'] ) {
				echo '<span class="tf-prc-badge">' . esc_html( $s['badge'] ) . '</span>';
			}
			echo '</div>';
		}
		echo '<div class="tf-prc-body">';
		if ( '' !== $cat ) {
			echo '<p class="tf-prc-cat">' . esc_html( $cat ) . '</p>';
		}
		echo '<h3 class="tf-prc-title">' . ( $a ? $a . esc_html( $title ) . '</a>' : esc_html( $title ) ) . '</h3>'; // phpcs:ignore WordPress.Security.EscapeOutput
		if ( $rate > 0 ) {
			echo self::stars( $rate ); // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '<p class="tf-prc-price">';
		if ( '' !== $old ) {
			echo '<del><span class="screen-reader-text">' . esc_html__( 'Was', 'terra-firma' ) . ' </span>' . esc_html( $old ) . '</del> <ins><span class="screen-reader-text">' . esc_html__( 'Now', 'terra-firma' ) . ' </span>' . $price . '</ins>'; // phpcs:ignore WordPress.Security.EscapeOutput
		} else {
			echo $price; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</p>';
		if ( '' !== (string) $s['text'] ) {
			echo '<p class="tf-prc-text">' . esc_html( $s['text'] ) . '</p>';
		}
		if ( ! empty( $url['url'] ) && '' !== (string) $s['button'] ) {
			echo '<span class="tf-prc-btn" aria-hidden="true">' . esc_html( $s['button'] ) . '</span>';
		}
		echo '</div></article>';
	}
}

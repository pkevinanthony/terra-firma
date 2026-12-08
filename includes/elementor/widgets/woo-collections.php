<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;

class TF_El_Woo_Collections extends TF_El_Widget {

	const ID = 'woo-collections';

	public function get_icon() {
		return 'eicon-product-categories';
	}

	public function get_keywords() {
		return array( 'woocommerce', 'categories', 'collections', 'shop', 'tiles' );
	}

	protected function register_controls() {
		$cats = array();
		foreach ( get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false, 'number' => 300 ) ) as $t ) {
			if ( is_object( $t ) ) {
				$cats[ $t->slug ] = $t->name;
			}
		}
		$this->section( 'c_coll', __( 'Collections', 'terra-firma' ) );
		$this->add_control( 'cats', array( 'label' => __( 'Categories (empty: the top-level ones)', 'terra-firma' ), 'type' => CM::SELECT2, 'multiple' => true, 'options' => $cats, 'default' => array() ) );
		$this->number( 'count', __( 'How many at most', 'terra-firma' ), 6, array( 'min' => 1, 'max' => 40 ) );
		$this->toggle( 'hide_empty', __( 'Leave out empty categories', 'terra-firma' ) );
		$this->select( 'style', __( 'Style', 'terra-firma' ), array( 'overlay' => __( 'Name over the image', 'terra-firma' ), 'below' => __( 'Name below the image', 'terra-firma' ) ), 'overlay' );
		$this->add_responsive_control( 'columns', array( 'label' => __( 'Columns', 'terra-firma' ), 'type' => CM::NUMBER, 'min' => 1, 'max' => 6, 'default' => 3, 'tablet_default' => 2, 'mobile_default' => 1, 'selectors' => array( '{{WRAPPER}} .tf-wcc' => '--tf-wcc-cols: {{VALUE}};' ) ) );
		$this->toggle( 'show_count', __( 'Number of products', 'terra-firma' ) );
		$this->text( 'button', __( 'Link text (empty: none)', 'terra-firma' ), __( 'Shop now', 'terra-firma' ) );
		$this->end();
		$this->section( 's_coll', __( 'Tiles', 'terra-firma' ), 'style' );
		$this->slider( 'height', __( 'Height', 'terra-firma' ), '{{WRAPPER}} .tf-wcc', '--tf-wcc-h', 280, array( 'px' => array( 'min' => 120, 'max' => 700 ) ) );
		$this->slider( 'radius', __( 'Corner radius', 'terra-firma' ), '{{WRAPPER}} .tf-wcc', '--tf-wcc-r', 14, array( 'px' => array( 'min' => 0, 'max' => 40 ) ) );
		$this->color( 'shade', __( 'Shade over the image', 'terra-firma' ), '{{WRAPPER}} .tf-wcc', '--tf-wcc-shade' );
		$this->typo( 'name_typo', '{{WRAPPER}} .tf-wcc-name', __( 'Name typography', 'terra-firma' ) );
		$this->end();
	}

	protected function render() {
		$s    = $this->s();
		$args = array( 'taxonomy' => 'product_cat', 'hide_empty' => self::on( $s, 'hide_empty' ), 'number' => max( 1, (int) $s['count'] ) );
		if ( ! empty( $s['cats'] ) ) {
			$args['slug']    = array_map( 'sanitize_title', (array) $s['cats'] );
			$args['orderby'] = 'slug__in';
		} else {
			$args['parent'] = 0;
			$args['exclude'] = array( (int) get_option( 'default_product_cat' ) );
		}
		$terms = get_terms( $args );
		if ( ! $terms || is_wp_error( $terms ) ) {
			return;
		}
		echo '<ul class="tf-wcc tf-wcc-' . esc_attr( 'below' === $s['style'] ? 'below' : 'overlay' ) . '">';
		foreach ( $terms as $t ) {
			$thumb = (int) get_term_meta( $t->term_id, 'thumbnail_id', true );
			$img   = $thumb ? wp_get_attachment_image( $thumb, 'woocommerce_single', false, array( 'class' => 'tf-wcc-img', 'alt' => '', 'loading' => 'lazy' ) ) : '<span class="tf-wcc-img tf-wcc-noimg"></span>';
			echo '<li class="tf-wcc-item"><a href="' . esc_url( get_term_link( $t ) ) . '">' . $img . '<span class="tf-wcc-text"><span class="tf-wcc-name">' . esc_html( $t->name ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput
			if ( self::on( $s, 'show_count' ) ) {
				/* translators: %s: number of products */
				echo '<span class="tf-wcc-count">' . esc_html( sprintf( _n( '%s product', '%s products', (int) $t->count, 'terra-firma' ), number_format_i18n( (int) $t->count ) ) ) . '</span>';
			}
			if ( '' !== (string) $s['button'] ) {
				echo '<span class="tf-wcc-more" aria-hidden="true">' . esc_html( $s['button'] ) . ' →</span>';
			}
			echo '</span></a></li>';
		}
		echo '</ul>';
	}
}

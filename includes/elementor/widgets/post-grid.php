<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;

class TF_El_Post_Grid extends TF_El_Widget {

	const ID = 'post-grid';

	protected $styles  = array( 'tf-el-cards' );
	protected $scripts = array( 'tf-el-posts' );

	public function get_icon() {
		return 'eicon-posts-grid';
	}

	public function get_keywords() {
		return array( 'posts', 'grid', 'blog', 'articles', 'news' );
	}

	protected function register_controls() {
		$this->posts_query_controls( 6 );
		$this->section( 'c_layout', __( 'Layout', 'terra-firma' ) );
		$this->add_responsive_control( 'cols', array( 'label' => __( 'Columns', 'terra-firma' ), 'type' => CM::NUMBER, 'min' => 1, 'max' => 6, 'default' => 3, 'tablet_default' => 2, 'mobile_default' => 1, 'selectors' => array( '{{WRAPPER}} .tf-pg-grid' => 'grid-template-columns: repeat({{VALUE}}, minmax(0, 1fr));' ) ) );
		$this->slider( 'gap', __( 'Space between', 'terra-firma' ), '{{WRAPPER}} .tf-pg-grid', 'gap', 24, array( 'px' => array( 'min' => 0, 'max' => 80 ) ) );
		$this->select( 'card_layout', __( 'Card layout', 'terra-firma' ), array( 'stack' => __( 'Image on top', 'terra-firma' ), 'side' => __( 'Image beside', 'terra-firma' ), 'overlay' => __( 'Text over the image', 'terra-firma' ) ), 'stack' );
		$this->number( 'per_page', __( 'Show at first (0 = all, then “Load more”)', 'terra-firma' ), 0, array( 'min' => 0 ) );
		$this->text( 'more_label', __( '“Load more” label', 'terra-firma' ), __( 'Load more', 'terra-firma' ) );
		$this->end();
		$this->posts_card_controls();
	}

	protected function render() {
		$s     = $this->s();
		$posts = self::posts_query( $s );
		if ( ! $posts ) {
			self::nothing_found();
			return;
		}
		$lay = in_array( $s['card_layout'], array( 'stack', 'side', 'overlay' ), true ) ? $s['card_layout'] : 'stack';
		echo '<div class="tf-pg-wrap" data-tf-posts="' . esc_attr( wp_json_encode( array( 'per' => max( 0, (int) $s['per_page'] ) ) ) ) . '"><div class="tf-pg-grid tf-pg-' . esc_attr( $lay ) . '">';
		foreach ( $posts as $p ) {
			echo '<div class="tf-pg-item">' . self::post_card( $p, $s, 'medium_large', 'tf-pc-' . $lay ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</div><div class="tf-pg-more-wrap" hidden><button type="button" class="tf-pg-more">' . esc_html( $s['more_label'] ) . '</button></div></div>';
	}
}

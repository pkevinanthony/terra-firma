<?php
defined( 'ABSPATH' ) || exit;

class TF_El_Post_Block extends TF_El_Widget {

	const ID = 'post-block';

	protected $styles = array( 'tf-el-cards' );

	public function get_icon() {
		return 'eicon-posts-group';
	}

	public function get_keywords() {
		return array( 'posts', 'block', 'featured', 'magazine', 'news' );
	}

	protected function register_controls() {
		$this->posts_query_controls( 5 );
		$this->section( 'c_layout', __( 'Layout', 'terra-firma' ) );
		$this->select( 'layout', __( 'Layout', 'terra-firma' ), array( 'left' => __( 'Big post left, list right', 'terra-firma' ), 'top' => __( 'Big post on top, row below', 'terra-firma' ), 'mosaic' => __( 'Mosaic', 'terra-firma' ) ), 'left' );
		$this->slider( 'gap', __( 'Space between', 'terra-firma' ), '{{WRAPPER}} .tf-pb', 'gap', 24, array( 'px' => array( 'min' => 0, 'max' => 80 ) ) );
		$this->slider( 'feat_h', __( 'Big post height', 'terra-firma' ), '{{WRAPPER}} .tf-pb', '--tf-pb-h', 460, array( 'px' => array( 'min' => 240, 'max' => 900 ) ) );
		$this->end();
		$this->posts_card_controls( array( 'excerpt' => '' ) );
	}

	protected function render() {
		$s     = $this->s();
		$posts = self::posts_query( $s );
		if ( ! $posts ) {
			self::nothing_found();
			return;
		}
		$lay   = in_array( $s['layout'], array( 'left', 'top', 'mosaic' ), true ) ? $s['layout'] : 'left';
		$first = array_shift( $posts );
		$big   = array_merge( $s, array( 'show_excerpt' => 'yes', 'show_image' => 'yes', 'title_tag' => 'h2' ) );
		echo '<div class="tf-pb tf-pb-' . esc_attr( $lay ) . '"><div class="tf-pb-main">' . self::post_card( $first, $big, 'large', 'tf-pc-overlay tf-pc-big' ) . '</div><div class="tf-pb-rest">'; // phpcs:ignore WordPress.Security.EscapeOutput
		foreach ( $posts as $p ) {
			echo self::post_card( $p, $s, 'medium', 'mosaic' === $lay ? 'tf-pc-overlay' : ( 'left' === $lay ? 'tf-pc-side tf-pc-small' : '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</div></div>';
	}
}

<?php
defined( 'ABSPATH' ) || exit;

class TF_El_Post_Carousel extends TF_El_Widget {

	const ID = 'post-carousel';

	protected $styles  = array( 'tf-el-carousel', 'tf-el-cards' );
	protected $scripts = array( 'tf-el-carousel' );

	public function get_icon() {
		return 'eicon-posts-carousel';
	}

	public function get_keywords() {
		return array( 'posts', 'carousel', 'slider', 'blog', 'related' );
	}

	public function get_style_depends() {
		return $this->styles;
	}

	protected function register_controls() {
		$this->posts_query_controls( 8 );
		$this->carousel_controls( 3 );
		$this->posts_card_controls( array( 'excerpt' => '' ) );
	}

	protected function render() {
		$s     = $this->s();
		$posts = self::posts_query( $s );
		if ( ! $posts ) {
			self::nothing_found();
			return;
		}
		$n = count( $posts );
		echo $this->carousel_open( $s, __( 'Posts', 'terra-firma' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
		foreach ( $posts as $i => $p ) {
			echo self::carousel_slide_open( $i, $n ) . self::post_card( $p, $s ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo self::carousel_close( $s ); // phpcs:ignore WordPress.Security.EscapeOutput
	}
}

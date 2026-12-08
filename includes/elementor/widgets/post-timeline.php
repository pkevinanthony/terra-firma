<?php
defined( 'ABSPATH' ) || exit;

class TF_El_Post_Timeline extends TF_El_Widget {

	const ID = 'post-timeline';

	protected $styles = array( 'tf-el-cards' );

	public function get_icon() {
		return 'eicon-time-line';
	}

	public function get_keywords() {
		return array( 'posts', 'timeline', 'history', 'blog' );
	}

	public function get_style_depends() {
		return array( 'tf-el-cards', 'tf-el-timeline' );
	}

	protected function register_controls() {
		$this->posts_query_controls( 6 );
		$this->section( 'c_layout', __( 'Timeline', 'terra-firma' ) );
		$this->select( 'side', __( 'Cards', 'terra-firma' ), array( 'alternate' => __( 'Alternate left and right', 'terra-firma' ), 'right' => __( 'All on the right', 'terra-firma' ) ), 'alternate' );
		$this->end();
		$this->posts_card_controls( array( 'meta' => '' ) );
		$this->section( 's_line', __( 'Line', 'terra-firma' ), 'style' );
		$this->color( 'line', __( 'Line color', 'terra-firma' ), '{{WRAPPER}} .tf-tl', '--tf-tl-line' );
		$this->color( 'dot', __( 'Dot color', 'terra-firma' ), '{{WRAPPER}} .tf-tl', '--tf-tl-dot' );
		$this->end();
	}

	protected function render() {
		$s     = $this->s();
		$posts = self::posts_query( $s );
		if ( ! $posts ) {
			self::nothing_found();
			return;
		}
		echo '<ol class="tf-tl tf-tl-' . esc_attr( 'right' === $s['side'] ? 'right' : 'alternate' ) . '">';
		foreach ( $posts as $p ) {
			echo '<li class="tf-tl-item"><time class="tf-tl-date" datetime="' . esc_attr( get_the_date( 'c', $p ) ) . '">' . esc_html( get_the_date( '', $p ) ) . '</time><span class="tf-tl-dot" aria-hidden="true"></span><div class="tf-tl-card">' . self::post_card( $p, $s, 'medium_large' ) . '</div></li>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</ol>';
	}
}

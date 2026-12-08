<?php
defined( 'ABSPATH' ) || exit;

class TF_El_Image_Scroller extends TF_El_Widget {

	const ID = 'image-scroller';

	public function get_icon() {
		return 'eicon-scroll';
	}

	public function get_keywords() {
		return array( 'image', 'scroll', 'screenshot', 'website', 'long' );
	}

	protected function register_controls() {
		$this->section( 'c_img', __( 'Image', 'terra-firma' ) );
		$this->media( 'image', __( 'Long image (e.g. a full-page screenshot)', 'terra-firma' ) );
		$this->select( 'direction', __( 'Scroll', 'terra-firma' ), array( 'vertical' => __( 'Down', 'terra-firma' ), 'horizontal' => __( 'Across', 'terra-firma' ) ), 'vertical' );
		$this->select( 'trigger', __( 'Scroll on', 'terra-firma' ), array( 'hover' => __( 'Hover', 'terra-firma' ), 'manual' => __( 'Let visitors scroll it themselves', 'terra-firma' ) ), 'hover' );
		$this->number( 'duration', __( 'Hover scroll time (seconds)', 'terra-firma' ), 4, array( 'min' => 0.5, 'max' => 30, 'step' => 0.5, 'condition' => array( 'trigger' => 'hover' ) ) );
		$this->add_responsive_control( 'height', array( 'label' => __( 'Frame height', 'terra-firma' ), 'type' => \Elementor\Controls_Manager::SLIDER, 'size_units' => array( 'px', 'vh' ), 'range' => array( 'px' => array( 'min' => 100, 'max' => 1200 ) ), 'default' => array( 'size' => 360, 'unit' => 'px' ), 'selectors' => array( '{{WRAPPER}} .tf-isc' => 'height: {{SIZE}}{{UNIT}}; --tf-isc-h: {{SIZE}}{{UNIT}};' ) ) );
		$this->select( 'frame', __( 'Frame', 'terra-firma' ), array( 'none' => __( 'None', 'terra-firma' ), 'browser' => __( 'Browser window', 'terra-firma' ), 'phone' => __( 'Phone', 'terra-firma' ) ), 'browser' );
		$this->link( 'link' );
		$this->end();

		$this->section( 's_box', __( 'Frame', 'terra-firma' ), 'style' );
		$this->box( 'frame_box', '{{WRAPPER}} .tf-isc-wrap', false );
		$this->end();
	}

	protected function render() {
		$s   = $this->s();
		$dir = 'horizontal' === $s['direction'] ? 'horizontal' : 'vertical';
		$img = self::image( $s['image'], 'full', 'tf-isc-img' );
		$cls = 'tf-isc tf-isc-' . $dir . ' tf-isc-' . ( 'manual' === $s['trigger'] ? 'manual' : 'hover' );
		$open  = ! empty( $s['link']['url'] ) ? $this->a_open( 'link', $s['link'], 'tf-isc-link' ) : '';
		echo '<div class="tf-isc-wrap tf-isc-frame-' . esc_attr( $s['frame'] ) . '">';
		if ( 'browser' === $s['frame'] ) {
			echo '<div class="tf-isc-bar" aria-hidden="true"><i></i><i></i><i></i></div>';
		}
		echo '<div class="' . esc_attr( $cls ) . '" style="--tf-isc-t:' . esc_attr( max( 0.5, (float) $s['duration'] ) ) . 's"' . ( 'manual' === $s['trigger'] ? ' tabindex="0" role="region" aria-label="' . esc_attr__( 'Scrollable image', 'terra-firma' ) . '"' : '' ) . '>' . $open . ( $img ? $img : '<span class="tf-isc-img tf-isc-ph"></span>' ) . ( $open ? '</a>' : '' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '</div>';
	}
}

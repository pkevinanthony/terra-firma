<?php
defined( 'ABSPATH' ) || exit;

class TF_El_Image_Compare extends TF_El_Widget {

	const ID = 'image-compare';

	protected $scripts = array( 'tf-el-compare' );

	public function get_icon() {
		return 'eicon-image-before-after';
	}

	public function get_keywords() {
		return array( 'before', 'after', 'compare', 'comparison', 'slider' );
	}

	protected function register_controls() {
		$this->section( 'c_images', __( 'Images', 'terra-firma' ) );
		$this->media( 'before', __( 'Before', 'terra-firma' ) );
		$this->text( 'before_label', __( 'Before label', 'terra-firma' ), __( 'Before', 'terra-firma' ) );
		$this->media( 'after', __( 'After', 'terra-firma' ) );
		$this->text( 'after_label', __( 'After label', 'terra-firma' ), __( 'After', 'terra-firma' ) );
		$this->select( 'direction', __( 'Direction', 'terra-firma' ), array( 'horizontal' => __( 'Side by side', 'terra-firma' ), 'vertical' => __( 'Top and bottom', 'terra-firma' ) ), 'horizontal' );
		$this->number( 'start', __( 'Start position (%)', 'terra-firma' ), 50, array( 'min' => 0, 'max' => 100 ) );
		$this->select( 'labels', __( 'Labels', 'terra-firma' ), array( 'always' => __( 'Always', 'terra-firma' ), 'hover' => __( 'On hover', 'terra-firma' ), 'never' => __( 'Never', 'terra-firma' ) ), 'always' );
		$this->end();

		$this->section( 's_handle', __( 'Handle', 'terra-firma' ), 'style' );
		$this->color( 'handle', __( 'Handle color', 'terra-firma' ), '{{WRAPPER}} .tf-cmp', '--tf-cmp-handle' );
		$this->color( 'label_bg', __( 'Label background', 'terra-firma' ), '{{WRAPPER}} .tf-cmp-label', 'background-color' );
		$this->color( 'label_color', __( 'Label color', 'terra-firma' ), '{{WRAPPER}} .tf-cmp-label' );
		$this->slider( 'radius', __( 'Corner radius', 'terra-firma' ), '{{WRAPPER}} .tf-cmp', 'border-radius', 8, array( 'px' => array( 'min' => 0, 'max' => 60 ) ) );
		$this->end();
	}

	protected function render() {
		$s     = $this->s();
		$v     = max( 0, min( 100, (int) $s['start'] ) );
		$dir   = 'vertical' === $s['direction'] ? 'vertical' : 'horizontal';
		$label = sprintf( /* translators: 1: before label 2: after label */ __( 'Compare %1$s and %2$s', 'terra-firma' ), $s['before_label'], $s['after_label'] );
		$a     = self::image( $s['after'], 'large', 'tf-cmp-img' );
		$b     = self::image( $s['before'], 'large', 'tf-cmp-img' );
		echo '<div class="tf-cmp tf-cmp-' . esc_attr( $dir ) . ' tf-cmp-labels-' . esc_attr( $s['labels'] ) . '" style="--tf-cmp:' . esc_attr( $v ) . '%" data-tf-compare>';
		echo '<div class="tf-cmp-after">' . ( $a ? $a : '<span class="tf-cmp-img tf-cmp-ph tf-cmp-ph-a"></span>' ) . '<span class="tf-cmp-label tf-cmp-label-after">' . esc_html( $s['after_label'] ) . '</span></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<div class="tf-cmp-before">' . ( $b ? $b : '<span class="tf-cmp-img tf-cmp-ph tf-cmp-ph-b"></span>' ) . '<span class="tf-cmp-label tf-cmp-label-before">' . esc_html( $s['before_label'] ) . '</span></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<span class="tf-cmp-handle" aria-hidden="true"><span></span></span>';
		// A real range input does the work: it's keyboard, touch and screen-reader accessible for free.
		echo '<input type="range" class="tf-cmp-range" min="0" max="100" step="1" value="' . esc_attr( $v ) . '" aria-label="' . esc_attr( $label ) . '"' . ( 'vertical' === $dir ? ' aria-orientation="vertical"' : '' ) . ' />';
		echo '</div>';
	}
}

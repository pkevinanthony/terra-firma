<?php
defined( 'ABSPATH' ) || exit;

class TF_El_Divider extends TF_El_Widget {

	const ID = 'divider';

	public function get_icon() {
		return 'eicon-divider';
	}

	public function get_keywords() {
		return array( 'divider', 'separator', 'line', 'hr', 'wave' );
	}

	protected function register_controls() {
		$this->section( 'c_line', __( 'Divider', 'terra-firma' ) );
		$this->select( 'style', __( 'Style', 'terra-firma' ), array( 'solid' => __( 'Solid', 'terra-firma' ), 'dashed' => __( 'Dashed', 'terra-firma' ), 'dotted' => __( 'Dotted', 'terra-firma' ), 'double' => __( 'Double', 'terra-firma' ), 'wave' => __( 'Wave', 'terra-firma' ), 'zigzag' => __( 'Zigzag', 'terra-firma' ), 'fade' => __( 'Fading ends', 'terra-firma' ) ), 'solid' );
		$this->select( 'middle', __( 'In the middle', 'terra-firma' ), array( 'none' => __( 'Nothing', 'terra-firma' ), 'text' => __( 'Text', 'terra-firma' ), 'icon' => __( 'Icon', 'terra-firma' ) ), 'none' );
		$this->text( 'text', __( 'Text', 'terra-firma' ), __( 'or', 'terra-firma' ), array( 'condition' => array( 'middle' => 'text' ) ) );
		$this->icon_ctl( 'icon', __( 'Icon', 'terra-firma' ), 'fas fa-leaf', array( 'condition' => array( 'middle' => 'icon' ) ) );
		$this->slider( 'width', __( 'Width', 'terra-firma' ), '{{WRAPPER}} .tf-dv', 'width', 100, array( '%' => array( 'min' => 5, 'max' => 100 ), 'px' => array( 'min' => 20, 'max' => 1600 ) ), array( '%', 'px' ) );
		$this->align_ctl( 'align', '{{WRAPPER}} .tf-dv-wrap', 'center', 'justify-content' );
		$this->end();

		$this->section( 's_line', __( 'Line', 'terra-firma' ), 'style' );
		$this->color( 'color', __( 'Color', 'terra-firma' ), '{{WRAPPER}} .tf-dv', '--tf-dv-c' );
		$this->slider( 'weight', __( 'Thickness', 'terra-firma' ), '{{WRAPPER}} .tf-dv', '--tf-dv-w', 2, array( 'px' => array( 'min' => 1, 'max' => 20 ) ) );
		$this->slider( 'gap', __( 'Space above and below', 'terra-firma' ), '{{WRAPPER}} .tf-dv-wrap', 'padding-block', 15, array( 'px' => array( 'min' => 0, 'max' => 120 ) ) );
		$this->color( 'mid_color', __( 'Text or icon color', 'terra-firma' ), '{{WRAPPER}} .tf-dv-mid' );
		$this->typo( 'mid_typo', '{{WRAPPER}} .tf-dv-mid', __( 'Text typography', 'terra-firma' ) );
		$this->end();
	}

	protected function render() {
		$s     = $this->s();
		$style = in_array( $s['style'], array( 'solid', 'dashed', 'dotted', 'double', 'wave', 'zigzag', 'fade' ), true ) ? $s['style'] : 'solid';
		$mid   = '';
		if ( 'text' === $s['middle'] && '' !== (string) $s['text'] ) {
			$mid = '<span class="tf-dv-mid">' . esc_html( $s['text'] ) . '</span>';
		} elseif ( 'icon' === $s['middle'] && ! empty( $s['icon']['value'] ) ) {
			ob_start();
			self::icon( $s['icon'] );
			$mid = '<span class="tf-dv-mid tf-dv-icon">' . ob_get_clean() . '</span>';
		}
		echo '<div class="tf-dv-wrap"><div class="tf-dv tf-dv-' . esc_attr( $style ) . '" role="separator"><span class="tf-dv-line"></span>' . $mid . ( $mid ? '<span class="tf-dv-line"></span>' : '' ) . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
}

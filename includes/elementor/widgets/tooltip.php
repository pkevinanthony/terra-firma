<?php
defined( 'ABSPATH' ) || exit;

class TF_El_Tooltip extends TF_El_Widget {

	const ID = 'tooltip';

	protected $scripts = array( 'tf-el-tooltip' );

	public function get_icon() {
		return 'eicon-info-circle-o';
	}

	public function get_keywords() {
		return array( 'tooltip', 'hint', 'popover', 'info' );
	}

	protected function register_controls() {
		$this->section( 'c_trigger', __( 'What people point at', 'terra-firma' ) );
		$this->select( 'type', __( 'Show', 'terra-firma' ), array( 'text' => __( 'Text', 'terra-firma' ), 'icon' => __( 'Icon', 'terra-firma' ), 'image' => __( 'Image', 'terra-firma' ) ), 'text' );
		$this->text( 'text', __( 'Text', 'terra-firma' ), __( 'Point at me', 'terra-firma' ), array( 'condition' => array( 'type' => 'text' ) ) );
		$this->icon_ctl( 'icon', __( 'Icon', 'terra-firma' ), 'fas fa-info-circle', array( 'condition' => array( 'type' => 'icon' ) ) );
		$this->media( 'image', __( 'Image', 'terra-firma' ), array( 'condition' => array( 'type' => 'image' ) ) );
		$this->text( 'label', __( 'Name for screen readers', 'terra-firma' ), __( 'More information', 'terra-firma' ), array( 'condition' => array( 'type!' => 'text' ) ) );
		$this->link( 'link', __( 'Link (optional)', 'terra-firma' ) );
		$this->align_ctl( 'align', '{{WRAPPER}} .tf-tt-wrap', 'left' );
		$this->end();

		$this->section( 'c_tip', __( 'Tooltip', 'terra-firma' ) );
		$this->textarea( 'tip', __( 'Tooltip text', 'terra-firma' ), __( 'A short, helpful explanation.', 'terra-firma' ) );
		$this->select( 'position', __( 'Position', 'terra-firma' ), array( 'top' => __( 'Above', 'terra-firma' ), 'bottom' => __( 'Below', 'terra-firma' ), 'left' => __( 'Left', 'terra-firma' ), 'right' => __( 'Right', 'terra-firma' ) ), 'top' );
		$this->select( 'trigger', __( 'Show on', 'terra-firma' ), array( 'hover' => __( 'Hover or focus', 'terra-firma' ), 'click' => __( 'Click or tap', 'terra-firma' ) ), 'hover' );
		$this->end();

		$this->section( 's_trigger', __( 'Text or icon', 'terra-firma' ), 'style' );
		$this->color( 'tr_color', __( 'Color', 'terra-firma' ), '{{WRAPPER}} .tf-tt-trigger' );
		$this->typo( 'tr_typo', '{{WRAPPER}} .tf-tt-trigger' );
		$this->slider( 'tr_size', __( 'Icon size', 'terra-firma' ), '{{WRAPPER}} .tf-tt-icon', 'font-size', 20, array( 'px' => array( 'min' => 8, 'max' => 120 ) ) );
		$this->end();

		$this->section( 's_tip', __( 'Tooltip', 'terra-firma' ), 'style' );
		$this->color( 'tip_bg', __( 'Background', 'terra-firma' ), '{{WRAPPER}} .tf-tt', '--tf-tt-bg' );
		$this->color( 'tip_color', __( 'Text color', 'terra-firma' ), '{{WRAPPER}} .tf-tt-tip', 'color' );
		$this->typo( 'tip_typo', '{{WRAPPER}} .tf-tt-tip' );
		$this->slider( 'tip_w', __( 'Maximum width', 'terra-firma' ), '{{WRAPPER}} .tf-tt-tip', 'width', 220, array( 'px' => array( 'min' => 80, 'max' => 600 ) ) );
		$this->end();
	}

	protected function render() {
		$s   = $this->s();
		$id  = 'tf-tt-' . $this->get_id();
		$pos = in_array( $s['position'], array( 'top', 'bottom', 'left', 'right' ), true ) ? $s['position'] : 'top';
		if ( 'icon' === $s['type'] ) {
			ob_start();
			self::icon( $s['icon'] );
			$inner = '<span class="tf-tt-icon">' . ob_get_clean() . '</span><span class="screen-reader-text">' . esc_html( $s['label'] ) . '</span>';
		} elseif ( 'image' === $s['type'] ) {
			$inner = self::image( $s['image'], 'medium' );
		} else {
			$inner = esc_html( $s['text'] );
		}
		$tag  = ! empty( $s['link']['url'] ) ? 'a' : 'button';
		$attr = 'class="tf-tt-trigger" aria-describedby="' . esc_attr( $id ) . '"';
		if ( 'a' === $tag ) {
			$this->add_link_attributes( 'tt_link', $s['link'] );
			$attr .= ' ' . $this->get_render_attribute_string( 'tt_link' );
		} else {
			$attr .= ' type="button"';
		}
		echo '<div class="tf-tt-wrap"><span class="tf-tt tf-tt-' . esc_attr( $pos ) . ' tf-tt-on-' . esc_attr( 'click' === $s['trigger'] ? 'click' : 'hover' ) . '" data-tf-tooltip>';
		echo '<' . $tag . ' ' . $attr . '>' . $inner . '</' . $tag . '>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<span class="tf-tt-tip" role="tooltip" id="' . esc_attr( $id ) . '">' . wp_kses_post( nl2br( $s['tip'] ) ) . '</span></span></div>';
	}
}

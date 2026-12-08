<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;

class TF_El_Button extends TF_El_Widget {

	const ID = 'button';

	public function get_icon() {
		return 'eicon-button';
	}

	public function get_keywords() {
		return array( 'button', 'link', 'cta', 'creative', 'hover' );
	}

	public static function effects() {
		return array(
			'none'      => __( 'None', 'terra-firma' ),
			'fill-up'   => __( 'Fill from bottom', 'terra-firma' ),
			'fill-left' => __( 'Fill from left', 'terra-firma' ),
			'shutter'   => __( 'Shutter', 'terra-firma' ),
			'swap'      => __( 'Swap text', 'terra-firma' ),
			'lift'      => __( 'Lift & shadow', 'terra-firma' ),
			'arrow'     => __( 'Slide in arrow', 'terra-firma' ),
			'pulse'     => __( 'Pulse ring', 'terra-firma' ),
			'shine'     => __( 'Shine', 'terra-firma' ),
		);
	}

	protected function register_controls() {
		$this->section( 'c_btn', __( 'Button', 'terra-firma' ) );
		$this->text( 'text', __( 'Text', 'terra-firma' ), __( 'Get started', 'terra-firma' ) );
		$this->text( 'hover_text', __( 'Text on hover', 'terra-firma' ), __( 'Let’s go', 'terra-firma' ), array( 'condition' => array( 'effect' => 'swap' ) ) );
		$this->link( 'link', '', array( 'default' => array( 'url' => '#' ) ) );
		$this->select( 'effect', __( 'Hover effect', 'terra-firma' ), self::effects(), 'fill-up' );
		$this->icon_ctl( 'icon', __( 'Icon', 'terra-firma' ), '' );
		$this->select( 'icon_pos', __( 'Icon position', 'terra-firma' ), array( 'before' => __( 'Before', 'terra-firma' ), 'after' => __( 'After', 'terra-firma' ) ), 'after' );
		$this->select( 'size', __( 'Size', 'terra-firma' ), array( 'sm' => __( 'Small', 'terra-firma' ), 'md' => __( 'Medium', 'terra-firma' ), 'lg' => __( 'Large', 'terra-firma' ) ), 'md' );
		$this->toggle( 'full', __( 'Full width', 'terra-firma' ), '' );
		$this->align_ctl( 'align', '{{WRAPPER}} .tf-btn-wrap', 'left' );
		$this->text( 'aria', __( 'Screen-reader label (optional)', 'terra-firma' ), '', array( 'description' => __( 'Use when the button text alone doesn’t say where it goes, e.g. “Read more about pricing”.', 'terra-firma' ) ) );
		$this->end();

		$this->section( 's_btn', __( 'Button', 'terra-firma' ), 'style' );
		$this->button_style( 'btn', '{{WRAPPER}} .tf-cbtn' );
		$this->color( 'fx_color', __( 'Effect color', 'terra-firma' ), '{{WRAPPER}} .tf-cbtn', '--tf-fx', '' );
		$this->slider( 'icon_gap', __( 'Icon spacing', 'terra-firma' ), '{{WRAPPER}} .tf-cbtn', 'gap', 8, array( 'px' => array( 'min' => 0, 'max' => 40 ) ) );
		$this->end();
	}

	protected function render() {
		$s   = $this->s();
		$eff = array_key_exists( $s['effect'], self::effects() ) ? $s['effect'] : 'none';
		$this->add_render_attribute( 'btn', 'class', array( 'tf-cbtn', 'tf-cbtn-' . $eff, 'tf-cbtn-' . ( in_array( $s['size'], array( 'sm', 'md', 'lg' ), true ) ? $s['size'] : 'md' ) ) );
		if ( self::on( $s, 'full' ) ) {
			$this->add_render_attribute( 'btn', 'class', 'tf-cbtn-full' );
		}
		if ( '' !== (string) $s['aria'] ) {
			$this->add_render_attribute( 'btn', 'aria-label', $s['aria'] );
		}
		$icon = '';
		if ( ! empty( $s['icon']['value'] ) ) {
			ob_start();
			self::icon( $s['icon'] );
			$icon = '<span class="tf-cbtn-icon">' . ob_get_clean() . '</span>';
		}
		$label = '<span class="tf-cbtn-text" data-hover="' . esc_attr( 'swap' === $eff ? $s['hover_text'] : '' ) . '"><span>' . esc_html( $s['text'] ) . '</span></span>';
		$inner = 'before' === $s['icon_pos'] ? $icon . $label : $label . $icon;
		if ( 'arrow' === $eff && ! $icon ) {
			$inner .= '<span class="tf-cbtn-arrow" aria-hidden="true">→</span>';
		}
		echo '<div class="tf-btn-wrap">';
		if ( ! empty( $s['link']['url'] ) ) {
			$this->add_link_attributes( 'btn', $s['link'] );
			echo '<a ' . $this->get_render_attribute_string( 'btn' ) . '>' . $inner . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput
		} else {
			echo '<button type="button" ' . $this->get_render_attribute_string( 'btn' ) . '>' . $inner . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</div>';
	}
}

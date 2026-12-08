<?php
defined( 'ABSPATH' ) || exit;

class TF_El_Flip_Box extends TF_El_Widget {

	const ID = 'flip-box';

	protected $scripts = array( 'tf-el-flip' );

	public function get_icon() {
		return 'eicon-flip-box';
	}

	public function get_keywords() {
		return array( 'flip', 'box', 'card', 'hover', '3d' );
	}

	protected function register_controls() {
		$this->section( 'c_front', __( 'Front', 'terra-firma' ) );
		$this->icon_ctl( 'f_icon', __( 'Icon', 'terra-firma' ), 'fas fa-seedling' );
		$this->text( 'f_title', __( 'Title', 'terra-firma' ), __( 'Hover to learn more', 'terra-firma' ) );
		$this->textarea( 'f_text', __( 'Text', 'terra-firma' ), __( 'A short teaser on the front.', 'terra-firma' ) );
		$this->end();

		$this->section( 'c_back', __( 'Back', 'terra-firma' ) );
		$this->text( 'b_title', __( 'Title', 'terra-firma' ), __( 'The details', 'terra-firma' ) );
		$this->textarea( 'b_text', __( 'Text', 'terra-firma' ), __( 'Everything else you want people to know, plus a button to act on it.', 'terra-firma' ) );
		$this->text( 'b_button', __( 'Button text', 'terra-firma' ), __( 'Get started', 'terra-firma' ) );
		$this->link( 'b_link' );
		$this->end();

		$this->section( 'c_settings', __( 'Flip', 'terra-firma' ) );
		$this->select( 'effect', __( 'Effect', 'terra-firma' ), array( 'left' => __( 'Flip left', 'terra-firma' ), 'right' => __( 'Flip right', 'terra-firma' ), 'up' => __( 'Flip up', 'terra-firma' ), 'down' => __( 'Flip down', 'terra-firma' ), 'fade' => __( 'Fade', 'terra-firma' ), 'slide' => __( 'Slide up', 'terra-firma' ) ), 'left' );
		$this->select( 'trigger', __( 'Flip on', 'terra-firma' ), array( 'hover' => __( 'Hover (tap on phones)', 'terra-firma' ), 'click' => __( 'Click or tap', 'terra-firma' ) ), 'hover' );
		$this->slider( 'height', __( 'Height', 'terra-firma' ), '{{WRAPPER}} .tf-fb', 'height', 300, array( 'px' => array( 'min' => 120, 'max' => 900 ) ), array( 'px', 'vh' ) );
		$this->align_ctl( 'align', '{{WRAPPER}} .tf-fb-side', 'center', 'text-align', true );
		$this->end();

		foreach ( array( 'f' => __( 'Front', 'terra-firma' ), 'b' => __( 'Back', 'terra-firma' ) ) as $k => $label ) {
			$sel = '{{WRAPPER}} .tf-fb-' . ( 'f' === $k ? 'front' : 'back' );
			$this->section( 's_' . $k, $label, 'style' );
			$this->box( $k . 'box', $sel );
			$this->color( $k . '_title_color', __( 'Title color', 'terra-firma' ), $sel . ' .tf-fb-title' );
			$this->typo( $k . '_title_typo', $sel . ' .tf-fb-title', __( 'Title typography', 'terra-firma' ) );
			$this->color( $k . '_text_color', __( 'Text color', 'terra-firma' ), $sel . ' .tf-fb-text' );
			$this->typo( $k . '_text_typo', $sel . ' .tf-fb-text', __( 'Text typography', 'terra-firma' ) );
			if ( 'f' === $k ) {
				$this->color( 'f_icon_color', __( 'Icon color', 'terra-firma' ), $sel . ' .tf-fb-icon' );
				$this->slider( 'f_icon_size', __( 'Icon size', 'terra-firma' ), $sel . ' .tf-fb-icon', 'font-size', 44, array( 'px' => array( 'min' => 12, 'max' => 160 ) ) );
			}
			$this->end();
		}
		$this->section( 's_btn', __( 'Button', 'terra-firma' ), 'style' );
		$this->button_style( 'btn', '{{WRAPPER}} .tf-fb-btn' );
		$this->end();
	}

	protected function render() {
		$s   = $this->s();
		$eff = in_array( $s['effect'], array( 'left', 'right', 'up', 'down', 'fade', 'slide' ), true ) ? $s['effect'] : 'left';
		$clk = 'click' === $s['trigger'];
		// The card is a button for keyboard and touch users; the back's own link stays a normal link.
		echo '<div class="tf-fb tf-fb-' . esc_attr( $eff ) . ( $clk ? ' tf-fb-click' : '' ) . '" tabindex="0" role="group" aria-roledescription="' . esc_attr__( 'flip card', 'terra-firma' ) . '" data-tf-flip>';
		echo '<div class="tf-fb-inner">';
		echo '<div class="tf-fb-side tf-fb-front">';
		if ( ! empty( $s['f_icon']['value'] ) ) {
			echo '<div class="tf-fb-icon">';
			self::icon( $s['f_icon'] );
			echo '</div>';
		}
		if ( '' !== (string) $s['f_title'] ) {
			echo '<h3 class="tf-fb-title">' . esc_html( $s['f_title'] ) . '</h3>';
		}
		if ( '' !== (string) $s['f_text'] ) {
			echo '<div class="tf-fb-text">' . wp_kses_post( nl2br( $s['f_text'] ) ) . '</div>';
		}
		echo '</div><div class="tf-fb-side tf-fb-back">';
		if ( '' !== (string) $s['b_title'] ) {
			echo '<h3 class="tf-fb-title">' . esc_html( $s['b_title'] ) . '</h3>';
		}
		if ( '' !== (string) $s['b_text'] ) {
			echo '<div class="tf-fb-text">' . wp_kses_post( nl2br( $s['b_text'] ) ) . '</div>';
		}
		if ( '' !== (string) $s['b_button'] && ! empty( $s['b_link']['url'] ) ) {
			echo $this->a_open( 'b_link', $s['b_link'], 'tf-fb-btn' ) . esc_html( $s['b_button'] ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</div></div></div>';
	}
}

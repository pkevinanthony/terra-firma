<?php
defined( 'ABSPATH' ) || exit;

class TF_El_Dual_Heading extends TF_El_Widget {

	const ID = 'dual-heading';

	public function get_icon() {
		return 'eicon-heading';
	}

	public function get_keywords() {
		return array( 'heading', 'title', 'dual', 'color', 'gradient' );
	}

	protected function register_controls() {
		$this->section( 'c_text', __( 'Heading', 'terra-firma' ) );
		$this->text( 'first', __( 'First part', 'terra-firma' ), __( 'Grow on', 'terra-firma' ) );
		$this->text( 'second', __( 'Highlighted part', 'terra-firma' ), __( 'solid ground', 'terra-firma' ) );
		$this->text( 'third', __( 'Last part', 'terra-firma' ), '' );
		$this->tag_ctl( 'tag', 'h2' );
		$this->textarea( 'sub', __( 'Text under the heading', 'terra-firma' ), '' );
		$this->toggle( 'line', __( 'Show a short line', 'terra-firma' ), '' );
		$this->select( 'line_pos', __( 'Line position', 'terra-firma' ), array( 'above' => __( 'Above', 'terra-firma' ), 'between' => __( 'Between heading and text', 'terra-firma' ), 'below' => __( 'Below everything', 'terra-firma' ) ), 'between', array( 'condition' => array( 'line' => 'yes' ) ) );
		$this->link( 'link' );
		$this->align_ctl( 'align', '{{WRAPPER}} .tf-dh', 'center', 'text-align', true );
		$this->end();

		$this->section( 's_main', __( 'Heading', 'terra-firma' ), 'style' );
		$this->typo( 'h_typo', '{{WRAPPER}} .tf-dh-title' );
		$this->color( 'first_color', __( 'Main color', 'terra-firma' ), '{{WRAPPER}} .tf-dh-title' );
		$this->select( 'second_style', __( 'Highlight style', 'terra-firma' ), array( 'color' => __( 'Color', 'terra-firma' ), 'gradient' => __( 'Gradient', 'terra-firma' ), 'marker' => __( 'Marker underline', 'terra-firma' ) ), 'color', array( 'prefix_class' => 'tf-dh-hl-' ) );
		$this->color( 'second_color', __( 'Highlight color', 'terra-firma' ), '{{WRAPPER}} .tf-dh-title', '--tf-dh-c1', '#5b7f6a' );
		$this->color( 'second_color2', __( 'Gradient end color', 'terra-firma' ), '{{WRAPPER}} .tf-dh-title', '--tf-dh-c2', '#c8a96a' );
		$this->typo( 'hl_typo', '{{WRAPPER}} .tf-dh-hl', __( 'Highlight typography', 'terra-firma' ) );
		$this->end();

		$this->section( 's_sub', __( 'Text & line', 'terra-firma' ), 'style' );
		$this->color( 'sub_color', __( 'Text color', 'terra-firma' ), '{{WRAPPER}} .tf-dh-sub' );
		$this->typo( 'sub_typo', '{{WRAPPER}} .tf-dh-sub' );
		$this->color( 'line_color', __( 'Line color', 'terra-firma' ), '{{WRAPPER}} .tf-dh-line', 'background-color' );
		$this->slider( 'line_w', __( 'Line width', 'terra-firma' ), '{{WRAPPER}} .tf-dh-line', 'width', 60, array( 'px' => array( 'min' => 10, 'max' => 400 ) ) );
		$this->slider( 'line_h', __( 'Line thickness', 'terra-firma' ), '{{WRAPPER}} .tf-dh-line', 'height', 3, array( 'px' => array( 'min' => 1, 'max' => 20 ) ) );
		$this->end();
	}

	protected function render() {
		$s    = $this->s();
		$tag  = self::tag( $s['tag'] );
		$line = self::on( $s, 'line' ) ? '<span class="tf-dh-line" aria-hidden="true"></span>' : '';
		$pos  = $s['line_pos'] ?? 'between';
		$h    = esc_html( $s['first'] );
		if ( '' !== (string) $s['second'] ) {
			$h .= ( '' !== (string) $s['first'] ? ' ' : '' ) . '<span class="tf-dh-hl">' . esc_html( $s['second'] ) . '</span>';
		}
		if ( '' !== (string) $s['third'] ) {
			$h .= ' ' . esc_html( $s['third'] );
		}
		if ( ! empty( $s['link']['url'] ) ) {
			$h = $this->a_open( 'link', $s['link'] ) . $h . '</a>';
		}
		echo '<div class="tf-dh">';
		echo 'above' === $pos ? $line : ''; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<' . $tag . ' class="tf-dh-title">' . $h . '</' . $tag . '>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo 'between' === $pos ? $line : ''; // phpcs:ignore WordPress.Security.EscapeOutput
		if ( '' !== (string) $s['sub'] ) {
			echo '<div class="tf-dh-sub">' . wp_kses_post( nl2br( $s['sub'] ) ) . '</div>';
		}
		echo 'below' === $pos ? $line : ''; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '</div>';
	}
}

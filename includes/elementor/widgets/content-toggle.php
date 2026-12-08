<?php
defined( 'ABSPATH' ) || exit;

class TF_El_Content_Toggle extends TF_El_Widget {

	const ID = 'content-toggle';

	protected $scripts = array( 'tf-el-panels' );

	public function get_icon() {
		return 'eicon-dual-button';
	}

	public function get_keywords() {
		return array( 'toggle', 'switch', 'monthly', 'yearly', 'content' );
	}

	protected function register_controls() {
		foreach ( array( 'a' => __( 'First', 'terra-firma' ), 'b' => __( 'Second', 'terra-firma' ) ) as $k => $label ) {
			$this->section( 'c_' . $k, $label );
			$this->text( $k . '_label', __( 'Label', 'terra-firma' ), 'a' === $k ? __( 'Monthly', 'terra-firma' ) : __( 'Yearly', 'terra-firma' ) );
			foreach ( self::content_source_fields( $k . '_' ) as $f ) {
				$name = $f['name'];
				unset( $f['name'] );
				$this->add_control( $name, $f );
			}
			$this->end();
		}
		$this->section( 'c_switch', __( 'Switch', 'terra-firma' ) );
		$this->select( 'look', __( 'Look', 'terra-firma' ), array( 'switch' => __( 'Switch between the labels', 'terra-firma' ), 'buttons' => __( 'Two buttons', 'terra-firma' ) ), 'switch' );
		$this->select( 'start', __( 'Show first', 'terra-firma' ), array( 'a' => __( 'First', 'terra-firma' ), 'b' => __( 'Second', 'terra-firma' ) ), 'a' );
		$this->align_ctl( 'align', '{{WRAPPER}} .tf-tg-switch', 'center', 'justify-content' );
		$this->end();

		$this->section( 's_switch', __( 'Switch', 'terra-firma' ), 'style' );
		$this->color( 'accent', __( 'Accent', 'terra-firma' ), '{{WRAPPER}} .tf-tg', '--tf-tg-accent' );
		$this->color( 'label_color', __( 'Label color', 'terra-firma' ), '{{WRAPPER}} .tf-tg-label' );
		$this->color( 'label_acolor', __( 'Active label color', 'terra-firma' ), '{{WRAPPER}} .tf-tg-label[aria-pressed="true"]' );
		$this->typo( 'label_typo', '{{WRAPPER}} .tf-tg-label' );
		$this->slider( 'space', __( 'Space below the switch', 'terra-firma' ), '{{WRAPPER}} .tf-tg-switch', 'margin-bottom', 24, array( 'px' => array( 'min' => 0, 'max' => 100 ) ) );
		$this->end();
	}

	protected function render() {
		$s     = $this->s();
		$start = 'b' === $s['start'] ? 'b' : 'a';
		$id    = 'tf-tg-' . $this->get_id();
		echo '<div class="tf-tg tf-tg-look-' . esc_attr( 'buttons' === $s['look'] ? 'buttons' : 'switch' ) . '" data-tf-panels="toggle">';
		echo '<div class="tf-tg-switch" role="group">';
		foreach ( array( 'a', 'b' ) as $n => $k ) {
			if ( 1 === $n && 'switch' === $s['look'] ) {
				echo '<span class="tf-tg-track" aria-hidden="true"><span class="tf-tg-knob"></span></span>';
			}
			echo '<button type="button" class="tf-tg-label" data-k="' . $k . '" aria-controls="' . esc_attr( $id . '-' . $k ) . '" aria-pressed="' . ( $k === $start ? 'true' : 'false' ) . '">' . esc_html( $s[ $k . '_label' ] ) . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</div>';
		foreach ( array( 'a', 'b' ) as $k ) {
			echo '<div class="tf-tg-panel" id="' . esc_attr( $id . '-' . $k ) . '" data-k="' . $k . '"' . ( $k === $start ? '' : ' hidden' ) . '>' . self::panel_content( $s[ $k . '_source' ], $s[ $k . '_content' ], $s[ $k . '_template' ] ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</div>';
	}
}

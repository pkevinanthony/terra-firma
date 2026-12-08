<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;
use Elementor\Repeater;

class TF_El_Hotspots extends TF_El_Widget {

	const ID = 'hotspots';

	protected $scripts = array( 'tf-el-hotspots' );

	public function get_icon() {
		return 'eicon-image-hotspot';
	}

	public function get_keywords() {
		return array( 'hotspot', 'image', 'map', 'pins', 'markers', 'tour' );
	}

	protected function register_controls() {
		$this->section( 'c_image', __( 'Image', 'terra-firma' ) );
		$this->media( 'image', __( 'Image', 'terra-firma' ) );
		$this->end();

		$this->section( 'c_spots', __( 'Hotspots', 'terra-firma' ) );
		$r = new Repeater();
		$r->add_control( 'x', array( 'label' => __( 'Across (%)', 'terra-firma' ), 'type' => CM::SLIDER, 'range' => array( '%' => array( 'min' => 0, 'max' => 100 ) ), 'size_units' => array( '%' ), 'default' => array( 'size' => 50, 'unit' => '%' ) ) );
		$r->add_control( 'y', array( 'label' => __( 'Down (%)', 'terra-firma' ), 'type' => CM::SLIDER, 'range' => array( '%' => array( 'min' => 0, 'max' => 100 ) ), 'size_units' => array( '%' ), 'default' => array( 'size' => 50, 'unit' => '%' ) ) );
		$r->add_control( 'label', array( 'label' => __( 'Marker text (blank = number)', 'terra-firma' ), 'type' => CM::TEXT, 'default' => '' ) );
		$r->add_control( 'title', array( 'label' => __( 'Title', 'terra-firma' ), 'type' => CM::TEXT, 'default' => __( 'Hotspot', 'terra-firma' ) ) );
		$r->add_control( 'text', array( 'label' => __( 'Text', 'terra-firma' ), 'type' => CM::TEXTAREA, 'default' => __( 'Describe this part of the picture.', 'terra-firma' ) ) );
		$r->add_control( 'link', array( 'label' => __( 'Link', 'terra-firma' ), 'type' => CM::URL ) );
		$r->add_control( 'link_text', array( 'label' => __( 'Link text', 'terra-firma' ), 'type' => CM::TEXT, 'default' => __( 'Learn more', 'terra-firma' ) ) );
		$this->add_control(
			'spots',
			array(
				'type'        => CM::REPEATER,
				'fields'      => $r->get_controls(),
				'title_field' => '{{{ title }}}',
				'default'     => array(
					array( 'title' => __( 'First point', 'terra-firma' ), 'x' => array( 'size' => 30, 'unit' => '%' ), 'y' => array( 'size' => 40, 'unit' => '%' ) ),
					array( 'title' => __( 'Second point', 'terra-firma' ), 'x' => array( 'size' => 68, 'unit' => '%' ), 'y' => array( 'size' => 62, 'unit' => '%' ) ),
				),
			)
		);
		$this->select( 'trigger', __( 'Show details on', 'terra-firma' ), array( 'hover' => __( 'Hover or focus', 'terra-firma' ), 'click' => __( 'Click or tap', 'terra-firma' ) ), 'click' );
		$this->toggle( 'pulse', __( 'Pulse', 'terra-firma' ) );
		$this->end();

		$this->section( 's_spots', __( 'Markers', 'terra-firma' ), 'style' );
		$this->color( 'spot_bg', __( 'Marker color', 'terra-firma' ), '{{WRAPPER}} .tf-hs', '--tf-hs-bg' );
		$this->color( 'spot_color', __( 'Marker text color', 'terra-firma' ), '{{WRAPPER}} .tf-hs', '--tf-hs-color' );
		$this->slider( 'spot_size', __( 'Marker size', 'terra-firma' ), '{{WRAPPER}} .tf-hs', '--tf-hs-size', 30, array( 'px' => array( 'min' => 16, 'max' => 80 ) ) );
		$this->color( 'card_bg', __( 'Details background', 'terra-firma' ), '{{WRAPPER}} .tf-hs-card', 'background-color' );
		$this->color( 'card_color', __( 'Details text color', 'terra-firma' ), '{{WRAPPER}} .tf-hs-card' );
		$this->end();
	}

	protected function render() {
		$s   = $this->s();
		$id  = 'tf-hs-' . $this->get_id();
		$img = self::image( $s['image'], 'full', 'tf-hs-img' );
		echo '<div class="tf-hs' . ( self::on( $s, 'pulse' ) ? ' tf-hs-pulse' : '' ) . '" data-tf-hotspots="' . esc_attr( 'hover' === $s['trigger'] ? 'hover' : 'click' ) . '">';
		echo $img ? $img : '<span class="tf-hs-img tf-hs-ph"></span>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<ol class="tf-hs-list">';
		foreach ( array_values( (array) $s['spots'] ) as $i => $sp ) {
			$x  = max( 0, min( 100, (float) ( $sp['x']['size'] ?? 50 ) ) );
			$y  = max( 0, min( 100, (float) ( $sp['y']['size'] ?? 50 ) ) );
			$lb = '' !== (string) ( $sp['label'] ?? '' ) ? $sp['label'] : (string) ( $i + 1 );
			$side = ( $x > 60 ? ' tf-hs-left' : '' ) . ( $y < 30 ? ' tf-hs-below' : '' );
			echo '<li class="tf-hs-spot' . $side . '" style="left:' . esc_attr( $x ) . '%;top:' . esc_attr( $y ) . '%">'; // phpcs:ignore WordPress.Security.EscapeOutput
			echo '<button type="button" class="tf-hs-dot" aria-expanded="false" aria-controls="' . esc_attr( $id . '-' . $i ) . '"><span aria-hidden="true">' . esc_html( $lb ) . '</span><span class="screen-reader-text">' . esc_html( $sp['title'] ?? $lb ) . '</span></button>';
			echo '<div class="tf-hs-card" id="' . esc_attr( $id . '-' . $i ) . '" hidden>';
			if ( ! empty( $sp['title'] ) ) {
				echo '<strong class="tf-hs-title">' . esc_html( $sp['title'] ) . '</strong>';
			}
			if ( ! empty( $sp['text'] ) ) {
				echo '<div class="tf-hs-text">' . wp_kses_post( nl2br( $sp['text'] ) ) . '</div>';
			}
			if ( ! empty( $sp['link']['url'] ) ) {
				echo $this->a_open( 'l' . $i, $sp['link'], 'tf-hs-link' ) . esc_html( $sp['link_text'] ?? '' ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '</div></li>';
		}
		echo '</ol></div>';
	}
}

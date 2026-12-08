<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;
use Elementor\Repeater;

class TF_El_Circle extends TF_El_Widget {

	const ID = 'circle';

	protected $scripts = array( 'tf-el-circle' );

	public function get_icon() {
		return 'eicon-circle-o';
	}

	public function get_keywords() {
		return array( 'circle', 'interactive', 'process', 'cycle', 'infographic' );
	}

	protected function register_controls() {
		$this->section( 'c_items', __( 'Items', 'terra-firma' ) );
		$r = new Repeater();
		$r->add_control( 'icon', array( 'label' => __( 'Icon', 'terra-firma' ), 'type' => CM::ICONS, 'default' => array( 'value' => 'fas fa-leaf', 'library' => 'fa-solid' ) ) );
		$r->add_control( 'label', array( 'label' => __( 'Short label', 'terra-firma' ), 'type' => CM::TEXT, 'default' => __( 'Step', 'terra-firma' ) ) );
		$r->add_control( 'title', array( 'label' => __( 'Title', 'terra-firma' ), 'type' => CM::TEXT, 'default' => __( 'Step title', 'terra-firma' ) ) );
		$r->add_control( 'text', array( 'label' => __( 'Text', 'terra-firma' ), 'type' => CM::TEXTAREA, 'default' => __( 'What happens here, in a sentence or two.', 'terra-firma' ) ) );
		$this->add_control(
			'items',
			array(
				'type'        => CM::REPEATER,
				'fields'      => $r->get_controls(),
				'title_field' => '{{{ label }}}',
				'default'     => array(
					array( 'label' => __( 'Plan', 'terra-firma' ), 'title' => __( 'Plan', 'terra-firma' ) ),
					array( 'label' => __( 'Design', 'terra-firma' ), 'title' => __( 'Design', 'terra-firma' ) ),
					array( 'label' => __( 'Build', 'terra-firma' ), 'title' => __( 'Build', 'terra-firma' ) ),
					array( 'label' => __( 'Launch', 'terra-firma' ), 'title' => __( 'Launch', 'terra-firma' ) ),
					array( 'label' => __( 'Grow', 'terra-firma' ), 'title' => __( 'Grow', 'terra-firma' ) ),
				),
			)
		);
		$this->select( 'trigger', __( 'Change on', 'terra-firma' ), array( 'click' => __( 'Click', 'terra-firma' ), 'hover' => __( 'Hover', 'terra-firma' ) ), 'click' );
		$this->toggle( 'autoplay', __( 'Move through the items by itself', 'terra-firma' ), '' );
		$this->slider( 'size', __( 'Size', 'terra-firma' ), '{{WRAPPER}} .tf-circ', 'max-width', 520, array( 'px' => array( 'min' => 260, 'max' => 900 ) ) );
		$this->end();

		$this->section( 's_items', __( 'Circle', 'terra-firma' ), 'style' );
		$this->color( 'accent', __( 'Accent color', 'terra-firma' ), '{{WRAPPER}} .tf-circ', '--tf-circ-accent' );
		$this->color( 'ring', __( 'Ring color', 'terra-firma' ), '{{WRAPPER}} .tf-circ', '--tf-circ-ring' );
		$this->color( 'center_bg', __( 'Center background', 'terra-firma' ), '{{WRAPPER}} .tf-circ-center', 'background-color' );
		$this->typo( 'title_typo', '{{WRAPPER}} .tf-circ-panel h3', __( 'Title typography', 'terra-firma' ) );
		$this->end();
	}

	protected function render() {
		$s     = $this->s();
		$items = array_values( (array) $s['items'] );
		$n     = max( 1, count( $items ) );
		$id    = 'tf-circ-' . $this->get_id();
		echo '<div class="tf-circ" data-tf-circle="' . esc_attr( wp_json_encode( array( 'hover' => 'hover' === $s['trigger'], 'auto' => self::on( $s, 'autoplay' ) ) ) ) . '"><div class="tf-circ-ring" aria-hidden="true"></div>';
		echo '<div class="tf-circ-list" role="tablist" aria-label="' . esc_attr__( 'Steps', 'terra-firma' ) . '">';
		foreach ( $items as $i => $it ) {
			$a = deg2rad( -90 + 360 * $i / $n );
			$x = round( 50 + 42 * cos( $a ), 2 );
			$y = round( 50 + 42 * sin( $a ), 2 );
			echo '<button type="button" class="tf-circ-item" role="tab" id="' . esc_attr( $id . '-t' . $i ) . '" aria-controls="' . esc_attr( $id . '-p' . $i ) . '" aria-selected="' . ( 0 === $i ? 'true' : 'false' ) . '" tabindex="' . ( 0 === $i ? '0' : '-1' ) . '" style="left:' . esc_attr( $x ) . '%;top:' . esc_attr( $y ) . '%"><span class="tf-circ-icon">';
			self::icon( $it['icon'] ?? array() );
			echo '</span><span class="tf-circ-label">' . esc_html( $it['label'] ?? '' ) . '</span></button>';
		}
		echo '</div><div class="tf-circ-center">';
		foreach ( $items as $i => $it ) {
			echo '<div class="tf-circ-panel" role="tabpanel" id="' . esc_attr( $id . '-p' . $i ) . '" aria-labelledby="' . esc_attr( $id . '-t' . $i ) . '"' . ( 0 === $i ? '' : ' hidden' ) . '><h3>' . esc_html( $it['title'] ?? '' ) . '</h3><p>' . esc_html( $it['text'] ?? '' ) . '</p></div>';
		}
		echo '</div></div>';
	}
}

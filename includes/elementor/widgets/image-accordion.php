<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;
use Elementor\Repeater;

class TF_El_Image_Accordion extends TF_El_Widget {

	const ID = 'image-accordion';

	protected $scripts = array( 'tf-el-accordion-img' );

	public function get_icon() {
		return 'eicon-slides';
	}

	public function get_keywords() {
		return array( 'image', 'accordion', 'panels', 'expand', 'hover' );
	}

	protected function register_controls() {
		$this->section( 'c_items', __( 'Panels', 'terra-firma' ) );
		$r = new Repeater();
		$r->add_control( 'image', array( 'label' => __( 'Image', 'terra-firma' ), 'type' => CM::MEDIA, 'default' => array( 'url' => '' ) ) );
		$r->add_control( 'title', array( 'label' => __( 'Title', 'terra-firma' ), 'type' => CM::TEXT, 'default' => __( 'Panel title', 'terra-firma' ) ) );
		$r->add_control( 'text', array( 'label' => __( 'Text', 'terra-firma' ), 'type' => CM::TEXTAREA, 'default' => __( 'A short line that appears when the panel opens.', 'terra-firma' ) ) );
		$r->add_control( 'button', array( 'label' => __( 'Button text', 'terra-firma' ), 'type' => CM::TEXT, 'default' => '' ) );
		$r->add_control( 'link', array( 'label' => __( 'Link', 'terra-firma' ), 'type' => CM::URL ) );
		$this->add_control( 'items', array( 'type' => CM::REPEATER, 'fields' => $r->get_controls(), 'title_field' => '{{{ title }}}', 'default' => array( array( 'title' => __( 'Mountains', 'terra-firma' ) ), array( 'title' => __( 'Forest', 'terra-firma' ) ), array( 'title' => __( 'Coast', 'terra-firma' ) ), array( 'title' => __( 'Desert', 'terra-firma' ) ) ) ) );
		$this->select( 'direction', __( 'Direction', 'terra-firma' ), array( 'horizontal' => __( 'Side by side', 'terra-firma' ), 'vertical' => __( 'Stacked', 'terra-firma' ) ), 'horizontal' );
		$this->select( 'trigger', __( 'Open on', 'terra-firma' ), array( 'hover' => __( 'Hover', 'terra-firma' ), 'click' => __( 'Click', 'terra-firma' ) ), 'hover' );
		$this->number( 'active', __( 'Open first (0 = none)', 'terra-firma' ), 1, array( 'min' => 0 ) );
		$this->slider( 'height', __( 'Height', 'terra-firma' ), '{{WRAPPER}} .tf-ia', 'height', 420, array( 'px' => array( 'min' => 150, 'max' => 1000 ) ), array( 'px', 'vh' ) );
		$this->number( 'grow', __( 'How much wider the open panel gets', 'terra-firma' ), 4, array( 'min' => 1.5, 'max' => 10, 'step' => 0.5 ) );
		$this->end();

		$this->section( 's_items', __( 'Panels', 'terra-firma' ), 'style' );
		$this->slider( 'gap', __( 'Space between', 'terra-firma' ), '{{WRAPPER}} .tf-ia', 'gap', 8, array( 'px' => array( 'min' => 0, 'max' => 40 ) ) );
		$this->slider( 'radius', __( 'Corner radius', 'terra-firma' ), '{{WRAPPER}} .tf-ia-panel', 'border-radius', 10, array( 'px' => array( 'min' => 0, 'max' => 60 ) ) );
		$this->color( 'overlay', __( 'Overlay', 'terra-firma' ), '{{WRAPPER}} .tf-ia', '--tf-ia-overlay' );
		$this->color( 'title_color', __( 'Title color', 'terra-firma' ), '{{WRAPPER}} .tf-ia-title' );
		$this->typo( 'title_typo', '{{WRAPPER}} .tf-ia-title', __( 'Title typography', 'terra-firma' ) );
		$this->color( 'text_color', __( 'Text color', 'terra-firma' ), '{{WRAPPER}} .tf-ia-text' );
		$this->end();
	}

	protected function render() {
		$s      = $this->s();
		$items  = array_values( (array) $s['items'] );
		$active = (int) $s['active'] - 1;
		$id     = 'tf-ia-' . $this->get_id();
		echo '<div class="tf-ia tf-ia-' . esc_attr( 'vertical' === $s['direction'] ? 'vertical' : 'horizontal' ) . '" style="--tf-ia-grow:' . esc_attr( max( 1.5, (float) $s['grow'] ) ) . '" data-tf-ia="' . esc_attr( 'click' === $s['trigger'] ? 'click' : 'hover' ) . '">';
		foreach ( $items as $i => $it ) {
			$bg = self::image_url( $it['image'] ?? array(), 'large' );
			echo '<div class="tf-ia-panel' . ( $i === $active ? ' is-active' : '' ) . '"' . ( $bg ? ' style="background-image:url(' . esc_url( $bg ) . ')"' : '' ) . '>';
			echo '<button type="button" class="tf-ia-toggle" aria-expanded="' . ( $i === $active ? 'true' : 'false' ) . '" aria-controls="' . esc_attr( $id . '-' . $i ) . '"><span class="tf-ia-title">' . esc_html( $it['title'] ?? '' ) . '</span></button>';
			echo '<div class="tf-ia-content" id="' . esc_attr( $id . '-' . $i ) . '">';
			if ( ! empty( $it['text'] ) ) {
				echo '<div class="tf-ia-text">' . esc_html( $it['text'] ) . '</div>';
			}
			if ( ! empty( $it['button'] ) && ! empty( $it['link']['url'] ) ) {
				echo $this->a_open( 'l' . $i, $it['link'], 'tf-ia-btn' ) . esc_html( $it['button'] ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '</div></div>';
		}
		echo '</div>';
	}
}

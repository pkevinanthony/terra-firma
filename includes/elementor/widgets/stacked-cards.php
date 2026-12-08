<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;
use Elementor\Repeater;

class TF_El_Stacked_Cards extends TF_El_Widget {

	const ID = 'stacked-cards';

	protected $scripts = array( 'tf-el-stack' );

	public function get_icon() {
		return 'eicon-layout-settings';
	}

	public function get_keywords() {
		return array( 'stacked', 'cards', 'scroll', 'sticky', 'steps' );
	}

	protected function register_controls() {
		$this->section( 'c_items', __( 'Cards', 'terra-firma' ) );
		$r = new Repeater();
		$r->add_control( 'eyebrow', array( 'label' => __( 'Small line above', 'terra-firma' ), 'type' => CM::TEXT, 'default' => '' ) );
		$r->add_control( 'title', array( 'label' => __( 'Title', 'terra-firma' ), 'type' => CM::TEXT, 'default' => __( 'Step', 'terra-firma' ) ) );
		$r->add_control( 'text', array( 'label' => __( 'Text', 'terra-firma' ), 'type' => CM::TEXTAREA, 'default' => __( 'What happens at this step.', 'terra-firma' ) ) );
		$r->add_control( 'image', array( 'label' => __( 'Image', 'terra-firma' ), 'type' => CM::MEDIA, 'default' => array( 'url' => '' ) ) );
		$r->add_control( 'button', array( 'label' => __( 'Button text', 'terra-firma' ), 'type' => CM::TEXT, 'default' => '' ) );
		$r->add_control( 'link', array( 'label' => __( 'Link', 'terra-firma' ), 'type' => CM::URL ) );
		$r->add_control( 'bg', array( 'label' => __( 'Background', 'terra-firma' ), 'type' => CM::COLOR, 'selectors' => array( '{{WRAPPER}} {{CURRENT_ITEM}}' => 'background-color: {{VALUE}};' ) ) );
		$r->add_control( 'color', array( 'label' => __( 'Text color', 'terra-firma' ), 'type' => CM::COLOR, 'selectors' => array( '{{WRAPPER}} {{CURRENT_ITEM}}' => 'color: {{VALUE}};' ) ) );
		$this->add_control(
			'items',
			array(
				'type'        => CM::REPEATER,
				'fields'      => $r->get_controls(),
				'title_field' => '{{{ title }}}',
				'default'     => array(
					array( 'eyebrow' => '01', 'title' => __( 'Plan', 'terra-firma' ) ),
					array( 'eyebrow' => '02', 'title' => __( 'Build', 'terra-firma' ) ),
					array( 'eyebrow' => '03', 'title' => __( 'Launch', 'terra-firma' ) ),
				),
			)
		);
		$this->slider( 'top', __( 'Distance from the top of the screen', 'terra-firma' ), '{{WRAPPER}} .tf-sc', '--tf-sc-top', 100, array( 'px' => array( 'min' => 0, 'max' => 400 ) ) );
		$this->slider( 'offset', __( 'Visible edge of the card behind', 'terra-firma' ), '{{WRAPPER}} .tf-sc', '--tf-sc-step', 24, array( 'px' => array( 'min' => 0, 'max' => 80 ) ) );
		$this->toggle( 'shrink', __( 'Shrink the cards behind', 'terra-firma' ) );
		$this->end();

		$this->section( 's_cards', __( 'Cards', 'terra-firma' ), 'style' );
		$this->slider( 'min_h', __( 'Card height', 'terra-firma' ), '{{WRAPPER}} .tf-sc-card', 'min-height', 380, array( 'px' => array( 'min' => 150, 'max' => 900 ) ) );
		$this->box( 'card', '{{WRAPPER}} .tf-sc-card' );
		$this->typo( 'title_typo', '{{WRAPPER}} .tf-sc-title', __( 'Title typography', 'terra-firma' ) );
		$this->end();
	}

	protected function render() {
		$s     = $this->s();
		$items = array_values( (array) $s['items'] );
		echo '<ol class="tf-sc' . ( self::on( $s, 'shrink' ) ? ' tf-sc-shrink' : '' ) . '">';
		foreach ( $items as $i => $it ) {
			echo '<li class="tf-sc-card elementor-repeater-item-' . esc_attr( $it['_id'] ?? $i ) . '" style="--i:' . (int) $i . '"><div class="tf-sc-copy">'; // phpcs:ignore WordPress.Security.EscapeOutput
			if ( ! empty( $it['eyebrow'] ) ) {
				echo '<div class="tf-sc-eyebrow">' . esc_html( $it['eyebrow'] ) . '</div>';
			}
			echo '<h3 class="tf-sc-title">' . esc_html( $it['title'] ?? '' ) . '</h3>';
			if ( ! empty( $it['text'] ) ) {
				echo '<div class="tf-sc-text">' . wp_kses_post( nl2br( $it['text'] ) ) . '</div>';
			}
			if ( ! empty( $it['button'] ) && ! empty( $it['link']['url'] ) ) {
				echo $this->a_open( 'l' . $i, $it['link'], 'tf-sc-btn' ) . esc_html( $it['button'] ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '</div>';
			$img = self::image( $it['image'] ?? array(), 'large', 'tf-sc-img' );
			if ( $img ) {
				echo '<div class="tf-sc-media">' . $img . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '</li>';
		}
		echo '</ol>';
	}
}

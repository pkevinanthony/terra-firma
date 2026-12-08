<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;
use Elementor\Repeater;

class TF_El_Feature_List extends TF_El_Widget {

	const ID = 'feature-list';

	public function get_icon() {
		return 'eicon-bullet-list';
	}

	public function get_keywords() {
		return array( 'feature', 'list', 'icon', 'steps', 'benefits' );
	}

	protected function register_controls() {
		$this->section( 'c_items', __( 'Items', 'terra-firma' ) );
		$r = new Repeater();
		$r->add_control( 'icon', array( 'label' => __( 'Icon', 'terra-firma' ), 'type' => CM::ICONS, 'default' => array( 'value' => 'fas fa-check', 'library' => 'fa-solid' ) ) );
		$r->add_control( 'title', array( 'label' => __( 'Title', 'terra-firma' ), 'type' => CM::TEXT, 'default' => __( 'Feature', 'terra-firma' ), 'label_block' => true, 'dynamic' => array( 'active' => true ) ) );
		$r->add_control( 'text', array( 'label' => __( 'Text', 'terra-firma' ), 'type' => CM::TEXTAREA, 'default' => __( 'Say what it does for the reader.', 'terra-firma' ), 'dynamic' => array( 'active' => true ) ) );
		$r->add_control( 'link', array( 'label' => __( 'Link', 'terra-firma' ), 'type' => CM::URL, 'dynamic' => array( 'active' => true ) ) );
		$r->add_control( 'color', array( 'label' => __( 'Icon color (this item)', 'terra-firma' ), 'type' => CM::COLOR, 'selectors' => array( '{{WRAPPER}} {{CURRENT_ITEM}} .tf-fl-icon' => 'color: {{VALUE}};' ) ) );
		$this->add_control(
			'items',
			array(
				'type'        => CM::REPEATER,
				'fields'      => $r->get_controls(),
				'title_field' => '{{{ title }}}',
				'default'     => array(
					array( 'title' => __( 'Fast setup', 'terra-firma' ), 'text' => __( 'Up and running in minutes.', 'terra-firma' ) ),
					array( 'title' => __( 'Secure by default', 'terra-firma' ), 'text' => __( 'Protected from day one.', 'terra-firma' ) ),
					array( 'title' => __( 'Friendly support', 'terra-firma' ), 'text' => __( 'Real people who answer.', 'terra-firma' ) ),
				),
			)
		);
		$this->tag_ctl( 'title_tag', 'h4', __( 'Title tag', 'terra-firma' ) );
		$this->select( 'shape', __( 'Icon shape', 'terra-firma' ), array( 'circle' => __( 'Circle', 'terra-firma' ), 'square' => __( 'Rounded square', 'terra-firma' ), 'none' => __( 'None', 'terra-firma' ) ), 'circle' );
		$this->toggle( 'connector', __( 'Connect the icons with a line', 'terra-firma' ), 'yes' );
		$this->select( 'icon_side', __( 'Icon side', 'terra-firma' ), array( 'left' => __( 'Left', 'terra-firma' ), 'right' => __( 'Right', 'terra-firma' ) ), 'left' );
		$this->end();

		$this->section( 's_icon', __( 'Icons', 'terra-firma' ), 'style' );
		$this->color( 'icon_color', __( 'Color', 'terra-firma' ), '{{WRAPPER}} .tf-fl-icon' );
		$this->color( 'icon_bg', __( 'Background', 'terra-firma' ), '{{WRAPPER}} .tf-fl', '--tf-fl-bg' );
		$this->slider( 'icon_box', __( 'Box size', 'terra-firma' ), '{{WRAPPER}} .tf-fl', '--tf-fl-box', 44, array( 'px' => array( 'min' => 16, 'max' => 120 ) ) );
		$this->slider( 'icon_size', __( 'Icon size', 'terra-firma' ), '{{WRAPPER}} .tf-fl-icon', 'font-size', 18, array( 'px' => array( 'min' => 8, 'max' => 80 ) ) );
		$this->color( 'line_color', __( 'Connector color', 'terra-firma' ), '{{WRAPPER}} .tf-fl', '--tf-fl-line' );
		$this->slider( 'gap', __( 'Space between items', 'terra-firma' ), '{{WRAPPER}} .tf-fl', '--tf-fl-gap', 24, array( 'px' => array( 'min' => 0, 'max' => 80 ) ) );
		$this->end();

		$this->section( 's_text', __( 'Title & text', 'terra-firma' ), 'style' );
		$this->color( 'title_color', __( 'Title color', 'terra-firma' ), '{{WRAPPER}} .tf-fl-title, {{WRAPPER}} .tf-fl-title a' );
		$this->typo( 'title_typo', '{{WRAPPER}} .tf-fl-title', __( 'Title typography', 'terra-firma' ) );
		$this->color( 'text_color', __( 'Text color', 'terra-firma' ), '{{WRAPPER}} .tf-fl-text' );
		$this->typo( 'text_typo', '{{WRAPPER}} .tf-fl-text', __( 'Text typography', 'terra-firma' ) );
		$this->end();
	}

	protected function render() {
		$s   = $this->s();
		$tag = self::tag( $s['title_tag'] );
		$cls = 'tf-fl tf-fl-shape-' . esc_attr( in_array( $s['shape'], array( 'circle', 'square', 'none' ), true ) ? $s['shape'] : 'circle' ) . ( self::on( $s, 'connector' ) ? ' tf-fl-connect' : '' ) . ( 'right' === $s['icon_side'] ? ' tf-fl-right' : '' );
		echo '<ul class="' . $cls . '">'; // phpcs:ignore WordPress.Security.EscapeOutput
		foreach ( (array) $s['items'] as $i => $it ) {
			$title = esc_html( $it['title'] ?? '' );
			if ( ! empty( $it['link']['url'] ) ) {
				$title = $this->a_open( 'l' . $i, $it['link'] ) . $title . '</a>';
			}
			echo '<li class="tf-fl-item elementor-repeater-item-' . esc_attr( $it['_id'] ?? $i ) . '"><span class="tf-fl-icon">';
			self::icon( $it['icon'] ?? array() );
			echo '</span><div class="tf-fl-body">';
			if ( '' !== $title ) {
				echo '<' . $tag . ' class="tf-fl-title">' . $title . '</' . $tag . '>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			if ( ! empty( $it['text'] ) ) {
				echo '<div class="tf-fl-text">' . wp_kses_post( nl2br( $it['text'] ) ) . '</div>';
			}
			echo '</div></li>';
		}
		echo '</ul>';
	}
}

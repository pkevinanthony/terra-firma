<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;
use Elementor\Repeater;

class TF_El_Price_Menu extends TF_El_Widget {

	const ID = 'price-menu';

	public function get_icon() {
		return 'eicon-price-list';
	}

	public function get_keywords() {
		return array( 'price', 'menu', 'restaurant', 'list', 'services', 'food' );
	}

	protected function register_controls() {
		$this->section( 'c_items', __( 'Menu items', 'terra-firma' ) );
		$r = new Repeater();
		$r->add_control( 'title', array( 'label' => __( 'Name', 'terra-firma' ), 'type' => CM::TEXT, 'default' => __( 'Item', 'terra-firma' ) ) );
		$r->add_control( 'price', array( 'label' => __( 'Price', 'terra-firma' ), 'type' => CM::TEXT, 'default' => '$12' ) );
		$r->add_control( 'old', array( 'label' => __( 'Old price (shown struck through)', 'terra-firma' ), 'type' => CM::TEXT ) );
		$r->add_control( 'text', array( 'label' => __( 'Description', 'terra-firma' ), 'type' => CM::TEXTAREA, 'rows' => 3 ) );
		$r->add_control( 'badge', array( 'label' => __( 'Badge', 'terra-firma' ), 'type' => CM::TEXT, 'placeholder' => __( 'New, Vegan…', 'terra-firma' ) ) );
		$r->add_control( 'image', array( 'label' => __( 'Image', 'terra-firma' ), 'type' => CM::MEDIA, 'default' => array( 'url' => '' ) ) );
		$r->add_control( 'link', array( 'label' => __( 'Link', 'terra-firma' ), 'type' => CM::URL ) );
		$this->add_control(
			'items',
			array(
				'type'        => CM::REPEATER,
				'fields'      => $r->get_controls(),
				'title_field' => '{{{ title }}} – {{{ price }}}',
				'default'     => array(
					array( 'title' => __( 'Garden salad', 'terra-firma' ), 'price' => '$9', 'text' => __( 'Greens, radish, herbs, lemon dressing.', 'terra-firma' ), 'badge' => __( 'Vegan', 'terra-firma' ) ),
					array( 'title' => __( 'Roast chicken', 'terra-firma' ), 'price' => '$21', 'text' => __( 'Half bird, potatoes, pan jus.', 'terra-firma' ) ),
					array( 'title' => __( 'Lemon tart', 'terra-firma' ), 'price' => '$8', 'old' => '$10', 'text' => __( 'Shortbread crust, torched meringue.', 'terra-firma' ) ),
				),
			)
		);
		$this->select( 'style', __( 'Style', 'terra-firma' ), array( 'dots' => __( 'Dotted line to the price', 'terra-firma' ), 'line' => __( 'Solid line', 'terra-firma' ), 'plain' => __( 'No line', 'terra-firma' ) ), 'dots' );
		$this->select( 'cols', __( 'Columns', 'terra-firma' ), array( '1' => '1', '2' => '2' ), '1' );
		$this->tag_ctl( 'tag', 'h4' );
		$this->end();
		$this->section( 's_menu', __( 'Menu', 'terra-firma' ), 'style' );
		$this->typo( 'title_typo', '{{WRAPPER}} .tf-pm-title', __( 'Name typography', 'terra-firma' ) );
		$this->color( 'title_color', __( 'Name color', 'terra-firma' ), '{{WRAPPER}} .tf-pm-title' );
		$this->typo( 'price_typo', '{{WRAPPER}} .tf-pm-price', __( 'Price typography', 'terra-firma' ) );
		$this->color( 'price_color', __( 'Price color', 'terra-firma' ), '{{WRAPPER}} .tf-pm-price' );
		$this->color( 'leader', __( 'Line color', 'terra-firma' ), '{{WRAPPER}} .tf-pm', '--tf-pm-line' );
		$this->color( 'badge_bg', __( 'Badge color', 'terra-firma' ), '{{WRAPPER}} .tf-pm-badge', 'background-color' );
		$this->slider( 'img', __( 'Image size', 'terra-firma' ), '{{WRAPPER}} .tf-pm', '--tf-pm-img', array( 'size' => 72, 'unit' => 'px' ), array( 'px' => array( 'min' => 32, 'max' => 160 ) ) );
		$this->slider( 'gap', __( 'Space between items', 'terra-firma' ), '{{WRAPPER}} .tf-pm', 'row-gap', array( 'size' => 22, 'unit' => 'px' ), array( 'px' => array( 'min' => 0, 'max' => 80 ) ) );
		$this->end();
	}

	protected function render() {
		$s   = $this->s();
		$tag = self::tag( $s['tag'] );
		echo '<ul class="tf-pm tf-pm-' . esc_attr( in_array( $s['style'], array( 'dots', 'line', 'plain' ), true ) ? $s['style'] : 'dots' ) . ' tf-pm-cols-' . ( '2' === (string) $s['cols'] ? 2 : 1 ) . '">';
		foreach ( (array) $s['items'] as $i => $it ) {
			$img = self::image( $it['image'] ?? array(), 'thumbnail', 'tf-pm-img' );
			echo '<li class="tf-pm-item">' . $img; // phpcs:ignore WordPress.Security.EscapeOutput
			echo '<div class="tf-pm-body"><div class="tf-pm-row"><' . $tag . ' class="tf-pm-title">'; // phpcs:ignore WordPress.Security.EscapeOutput
			$a = $this->a_open( 'l' . $i, $it['link'] ?? array() );
			echo $a . esc_html( $it['title'] ?? '' ) . ( $a ? '</a>' : '' ); // phpcs:ignore WordPress.Security.EscapeOutput
			if ( ! empty( $it['badge'] ) ) {
				echo ' <span class="tf-pm-badge">' . esc_html( $it['badge'] ) . '</span>';
			}
			echo '</' . $tag . '><span class="tf-pm-leader" aria-hidden="true"></span><span class="tf-pm-price">'; // phpcs:ignore WordPress.Security.EscapeOutput
			if ( ! empty( $it['old'] ) ) {
				echo '<del><span class="screen-reader-text">' . esc_html__( 'Was', 'terra-firma' ) . ' </span>' . esc_html( $it['old'] ) . '</del> ';
			}
			echo esc_html( $it['price'] ?? '' ) . '</span></div>';
			if ( ! empty( $it['text'] ) ) {
				echo '<p class="tf-pm-text">' . esc_html( $it['text'] ) . '</p>';
			}
			echo '</div></li>';
		}
		echo '</ul>';
	}
}

<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;
use Elementor\Repeater;

class TF_El_Timeline extends TF_El_Widget {

	const ID = 'timeline';

	public function get_icon() {
		return 'eicon-time-line';
	}

	public function get_keywords() {
		return array( 'timeline', 'history', 'milestones', 'roadmap', 'story' );
	}

	protected function register_controls() {
		$this->section( 'c_items', __( 'Milestones', 'terra-firma' ) );
		$r = new Repeater();
		$r->add_control( 'date', array( 'label' => __( 'Date or label', 'terra-firma' ), 'type' => CM::TEXT, 'default' => '2026' ) );
		$r->add_control( 'title', array( 'label' => __( 'Title', 'terra-firma' ), 'type' => CM::TEXT, 'default' => __( 'Milestone', 'terra-firma' ) ) );
		$r->add_control( 'text', array( 'label' => __( 'Text', 'terra-firma' ), 'type' => CM::TEXTAREA, 'default' => __( 'What happened and why it mattered.', 'terra-firma' ) ) );
		$r->add_control( 'image', array( 'label' => __( 'Image', 'terra-firma' ), 'type' => CM::MEDIA, 'default' => array( 'url' => '' ) ) );
		$r->add_control( 'icon', array( 'label' => __( 'Icon in the dot', 'terra-firma' ), 'type' => CM::ICONS, 'default' => array( 'value' => '', 'library' => '' ) ) );
		$r->add_control( 'link', array( 'label' => __( 'Link', 'terra-firma' ), 'type' => CM::URL ) );
		$this->add_control(
			'items',
			array(
				'type'        => CM::REPEATER,
				'fields'      => $r->get_controls(),
				'title_field' => '{{{ date }}} – {{{ title }}}',
				'default'     => array(
					array( 'date' => '2019', 'title' => __( 'Founded', 'terra-firma' ) ),
					array( 'date' => '2022', 'title' => __( 'First 1,000 customers', 'terra-firma' ) ),
					array( 'date' => '2026', 'title' => __( 'Version 2 launches', 'terra-firma' ) ),
				),
			)
		);
		$this->select( 'side', __( 'Cards', 'terra-firma' ), array( 'alternate' => __( 'Alternate left and right', 'terra-firma' ), 'right' => __( 'All on the right', 'terra-firma' ) ), 'alternate' );
		$this->toggle( 'reveal', __( 'Fade cards in while scrolling', 'terra-firma' ) );
		$this->end();
		$this->section( 's_tl', __( 'Timeline', 'terra-firma' ), 'style' );
		$this->color( 'line', __( 'Line color', 'terra-firma' ), '{{WRAPPER}} .tf-tl', '--tf-tl-line' );
		$this->color( 'dot', __( 'Dot color', 'terra-firma' ), '{{WRAPPER}} .tf-tl', '--tf-tl-dot' );
		$this->box( 'card', '{{WRAPPER}} .tf-tl-box' );
		$this->color( 'date_color', __( 'Date color', 'terra-firma' ), '{{WRAPPER}} .tf-tl-date' );
		$this->typo( 'title_typo', '{{WRAPPER}} .tf-tl-title', __( 'Title typography', 'terra-firma' ) );
		$this->end();
	}

	protected function render() {
		$s = $this->s();
		echo '<ol class="tf-tl tf-tl-' . esc_attr( 'right' === $s['side'] ? 'right' : 'alternate' ) . ( self::on( $s, 'reveal' ) ? ' tf-tl-reveal' : '' ) . '">';
		foreach ( (array) $s['items'] as $i => $it ) {
			echo '<li class="tf-tl-item"><span class="tf-tl-date">' . esc_html( $it['date'] ?? '' ) . '</span><span class="tf-tl-dot" aria-hidden="true">';
			self::icon( $it['icon'] ?? array() );
			echo '</span><div class="tf-tl-card"><div class="tf-tl-box">';
			$img = self::image( $it['image'] ?? array(), 'medium_large', 'tf-tl-img' );
			echo $img; // phpcs:ignore WordPress.Security.EscapeOutput
			$t = esc_html( $it['title'] ?? '' );
			if ( ! empty( $it['link']['url'] ) ) {
				$t = $this->a_open( 'l' . $i, $it['link'] ) . $t . '</a>';
			}
			echo '<h3 class="tf-tl-title">' . $t . '</h3>'; // phpcs:ignore WordPress.Security.EscapeOutput
			if ( ! empty( $it['text'] ) ) {
				echo '<div class="tf-tl-text">' . wp_kses_post( nl2br( $it['text'] ) ) . '</div>';
			}
			echo '</div></div></li>';
		}
		echo '</ol>';
	}
}

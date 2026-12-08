<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;
use Elementor\Repeater;

class TF_El_Pricing_Slider extends TF_El_Widget {

	const ID = 'pricing-slider';

	protected $scripts = array( 'tf-el-pslider' );

	public function get_icon() {
		return 'eicon-slider-push';
	}

	public function get_keywords() {
		return array( 'pricing', 'slider', 'range', 'calculator', 'tiers', 'usage' );
	}

	protected function register_controls() {
		$this->section( 'c_tiers', __( 'Tiers', 'terra-firma' ) );
		$this->text( 'heading', __( 'Heading', 'terra-firma' ), __( 'How many contacts do you have?', 'terra-firma' ) );
		$r = new Repeater();
		$r->add_control( 'label', array( 'label' => __( 'Amount shown on the slider', 'terra-firma' ), 'type' => CM::TEXT, 'default' => '1,000' ) );
		$r->add_control( 'price', array( 'label' => __( 'Monthly price', 'terra-firma' ), 'type' => CM::TEXT, 'default' => '$19' ) );
		$r->add_control( 'yearly', array( 'label' => __( 'Price when paid yearly (per month)', 'terra-firma' ), 'type' => CM::TEXT ) );
		$r->add_control( 'note', array( 'label' => __( 'Note', 'terra-firma' ), 'type' => CM::TEXT ) );
		$r->add_control( 'link', array( 'label' => __( 'Button link for this tier', 'terra-firma' ), 'type' => CM::URL, 'default' => array( 'url' => '#' ) ) );
		$this->add_control(
			'tiers',
			array(
				'type'        => CM::REPEATER,
				'fields'      => $r->get_controls(),
				'title_field' => '{{{ label }}} – {{{ price }}}',
				'default'     => array(
					array( 'label' => '500', 'price' => '$9', 'yearly' => '$7' ),
					array( 'label' => '1,000', 'price' => '$19', 'yearly' => '$15' ),
					array( 'label' => '5,000', 'price' => '$49', 'yearly' => '$39' ),
					array( 'label' => '10,000', 'price' => '$89', 'yearly' => '$71' ),
					array( 'label' => '25,000+', 'price' => __( 'Let’s talk', 'terra-firma' ), 'note' => __( 'Custom pricing for large lists', 'terra-firma' ) ),
				),
			)
		);
		$this->text( 'unit', __( 'Unit after the amount', 'terra-firma' ), __( 'contacts', 'terra-firma' ) );
		$this->text( 'period', __( 'Period after the price', 'terra-firma' ), __( '/month', 'terra-firma' ) );
		$this->number( 'start', __( 'Tier selected at first (1 = first)', 'terra-firma' ), 2, array( 'min' => 1 ) );
		$this->toggle( 'billing', __( 'Monthly / yearly switch', 'terra-firma' ) );
		$this->text( 'monthly_label', __( 'Monthly label', 'terra-firma' ), __( 'Monthly', 'terra-firma' ), array( 'condition' => array( 'billing' => 'yes' ) ) );
		$this->text( 'yearly_label', __( 'Yearly label', 'terra-firma' ), __( 'Yearly (save 20%)', 'terra-firma' ), array( 'condition' => array( 'billing' => 'yes' ) ) );
		$this->text( 'button', __( 'Button text', 'terra-firma' ), __( 'Get started', 'terra-firma' ) );
		$this->end();
		$this->section( 's_ps', __( 'Slider', 'terra-firma' ), 'style' );
		$this->color( 'accent', __( 'Accent color', 'terra-firma' ), '{{WRAPPER}} .tf-ps', '--tf-ps-accent' );
		$this->box( 'card', '{{WRAPPER}} .tf-ps' );
		$this->typo( 'price_typo', '{{WRAPPER}} .tf-ps-price', __( 'Price typography', 'terra-firma' ) );
		$this->end();
		$this->section( 's_btn', __( 'Button', 'terra-firma' ), 'style' );
		$this->button_style( 'btn', '{{WRAPPER}} .tf-ps-btn' );
		$this->end();
	}

	protected function render() {
		$s     = $this->s();
		$tiers = array_values( (array) $s['tiers'] );
		$n     = count( $tiers );
		if ( ! $n ) {
			return;
		}
		$start = min( $n, max( 1, (int) $s['start'] ) ) - 1;
		$data  = array();
		foreach ( $tiers as $t ) {
			$data[] = array(
				'l' => (string) $t['label'],
				'm' => (string) $t['price'],
				'y' => '' !== (string) ( $t['yearly'] ?? '' ) ? (string) $t['yearly'] : (string) $t['price'],
				'n' => (string) ( $t['note'] ?? '' ),
				'u' => esc_url( $t['link']['url'] ?? '' ),
			);
		}
		$cur  = $data[ $start ];
		$uid  = 'tf-ps-' . $this->get_id();
		$link = $tiers[ $start ]['link'] ?? array();
		echo '<div class="tf-ps" data-tf-pslider="' . esc_attr( wp_json_encode( array( 't' => $data, 'unit' => (string) $s['unit'] ) ) ) . '">';
		if ( '' !== (string) $s['heading'] ) {
			echo '<p class="tf-ps-heading" id="' . esc_attr( $uid ) . '-h">' . esc_html( $s['heading'] ) . '</p>';
		}
		if ( self::on( $s, 'billing' ) ) {
			echo '<div class="tf-ps-billing" role="radiogroup" aria-label="' . esc_attr__( 'Billing', 'terra-firma' ) . '"><label><input type="radio" name="' . esc_attr( $uid ) . '-b" value="m" checked /> <span>' . esc_html( $s['monthly_label'] ) . '</span></label><label><input type="radio" name="' . esc_attr( $uid ) . '-b" value="y" /> <span>' . esc_html( $s['yearly_label'] ) . '</span></label></div>';
		}
		echo '<p class="tf-ps-amount"><output class="tf-ps-label" for="' . esc_attr( $uid ) . '">' . esc_html( $cur['l'] ) . '</output> <span>' . esc_html( $s['unit'] ) . '</span></p>';
		echo '<input type="range" class="tf-ps-range" id="' . esc_attr( $uid ) . '" min="0" max="' . (int) ( $n - 1 ) . '" step="1" value="' . (int) $start . '" aria-valuetext="' . esc_attr( $cur['l'] . ' ' . $s['unit'] ) . '"' . ( '' !== (string) $s['heading'] ? ' aria-labelledby="' . esc_attr( $uid ) . '-h"' : ' aria-label="' . esc_attr( $s['unit'] ) . '"' ) . ' style="--tf-ps-pct:' . ( $n > 1 ? round( $start / ( $n - 1 ) * 100, 2 ) : 0 ) . '%" />';
		echo '<div class="tf-ps-ticks" aria-hidden="true">';
		foreach ( $data as $d ) {
			echo '<span>' . esc_html( $d['l'] ) . '</span>';
		}
		echo '</div><p class="tf-ps-price" aria-live="polite"><span class="tf-ps-num">' . esc_html( $cur['m'] ) . '</span><small class="tf-ps-period">' . esc_html( $s['period'] ) . '</small></p>';
		echo '<p class="tf-ps-note"' . ( '' === $cur['n'] ? ' hidden' : '' ) . '>' . esc_html( $cur['n'] ) . '</p>';
		$a = $this->a_open( 'btn', $link, 'tf-ps-btn' );
		if ( $a && '' !== (string) $s['button'] ) {
			echo $a . esc_html( $s['button'] ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</div>';
	}
}

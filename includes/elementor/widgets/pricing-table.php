<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;
use Elementor\Repeater;

class TF_El_Pricing_Table extends TF_El_Widget {

	const ID = 'pricing-table';

	public function get_icon() {
		return 'eicon-price-table';
	}

	public function get_keywords() {
		return array( 'pricing', 'price', 'plan', 'table', 'package' );
	}

	protected function register_controls() {
		$this->section( 'c_head', __( 'Plan', 'terra-firma' ) );
		$this->text( 'title', __( 'Plan name', 'terra-firma' ), __( 'Pro', 'terra-firma' ) );
		$this->text( 'subtitle', __( 'Short description', 'terra-firma' ), __( 'For growing sites', 'terra-firma' ) );
		$this->icon_ctl( 'icon', __( 'Icon', 'terra-firma' ), '' );
		$this->end();

		$this->section( 'c_price', __( 'Price', 'terra-firma' ) );
		$this->text( 'currency', __( 'Currency symbol', 'terra-firma' ), '$' );
		$this->text( 'price', __( 'Price', 'terra-firma' ), '49' );
		$this->text( 'cents', __( 'Cents (optional)', 'terra-firma' ), '' );
		$this->text( 'period', __( 'Period', 'terra-firma' ), __( '/ year', 'terra-firma' ) );
		$this->text( 'was', __( 'Old price, shown struck through (optional)', 'terra-firma' ), '' );
		$this->text( 'note', __( 'Small print under the price', 'terra-firma' ), '' );
		$this->end();

		$this->section( 'c_features', __( 'Features', 'terra-firma' ) );
		$r = new Repeater();
		$r->add_control( 'text', array( 'label' => __( 'Feature', 'terra-firma' ), 'type' => CM::TEXT, 'default' => __( 'Feature', 'terra-firma' ), 'label_block' => true ) );
		$r->add_control( 'included', array( 'label' => __( 'Included', 'terra-firma' ), 'type' => CM::SWITCHER, 'default' => 'yes', 'return_value' => 'yes' ) );
		$r->add_control( 'tip', array( 'label' => __( 'Tooltip (optional)', 'terra-firma' ), 'type' => CM::TEXT, 'default' => '' ) );
		$this->add_control(
			'features',
			array(
				'type'        => CM::REPEATER,
				'fields'      => $r->get_controls(),
				'title_field' => '{{{ text }}}',
				'default'     => array(
					array( 'text' => __( 'Unlimited pages', 'terra-firma' ) ),
					array( 'text' => __( 'Daily backups', 'terra-firma' ) ),
					array( 'text' => __( 'Priority support', 'terra-firma' ) ),
					array( 'text' => __( 'White label', 'terra-firma' ), 'included' => '' ),
				),
			)
		);
		$this->end();

		$this->section( 'c_btn', __( 'Button', 'terra-firma' ) );
		$this->text( 'button', __( 'Button text', 'terra-firma' ), __( 'Choose Pro', 'terra-firma' ) );
		$this->link( 'link', '', array( 'default' => array( 'url' => '#' ) ) );
		$this->text( 'footnote', __( 'Line under the button', 'terra-firma' ), '' );
		$this->end();

		$this->section( 'c_ribbon', __( 'Highlight', 'terra-firma' ) );
		$this->toggle( 'featured', __( 'Highlight this plan', 'terra-firma' ), '' );
		$this->text( 'ribbon', __( 'Badge text', 'terra-firma' ), __( 'Most popular', 'terra-firma' ), array( 'condition' => array( 'featured' => 'yes' ) ) );
		$this->end();

		$this->section( 's_box', __( 'Card', 'terra-firma' ), 'style' );
		$this->box( 'card', '{{WRAPPER}} .tf-pt' );
		$this->color( 'accent', __( 'Accent color', 'terra-firma' ), '{{WRAPPER}} .tf-pt', '--tf-pt-accent' );
		$this->align_ctl( 'align', '{{WRAPPER}} .tf-pt-head, {{WRAPPER}} .tf-pt-foot', 'center', 'text-align', true );
		$this->end();

		$this->section( 's_text', __( 'Text', 'terra-firma' ), 'style' );
		$this->color( 'title_color', __( 'Plan name color', 'terra-firma' ), '{{WRAPPER}} .tf-pt-title' );
		$this->typo( 'title_typo', '{{WRAPPER}} .tf-pt-title', __( 'Plan name typography', 'terra-firma' ) );
		$this->color( 'price_color', __( 'Price color', 'terra-firma' ), '{{WRAPPER}} .tf-pt-price' );
		$this->typo( 'price_typo', '{{WRAPPER}} .tf-pt-amount', __( 'Price typography', 'terra-firma' ) );
		$this->color( 'feat_color', __( 'Feature color', 'terra-firma' ), '{{WRAPPER}} .tf-pt-features' );
		$this->typo( 'feat_typo', '{{WRAPPER}} .tf-pt-features', __( 'Feature typography', 'terra-firma' ) );
		$this->end();

		$this->section( 's_btn', __( 'Button', 'terra-firma' ), 'style' );
		$this->button_style( 'btn', '{{WRAPPER}} .tf-pt-btn' );
		$this->end();
	}

	protected function render() {
		$s = $this->s();
		echo '<div class="tf-pt' . ( self::on( $s, 'featured' ) ? ' is-featured' : '' ) . '">';
		if ( self::on( $s, 'featured' ) && '' !== (string) $s['ribbon'] ) {
			echo '<div class="tf-pt-badge">' . esc_html( $s['ribbon'] ) . '</div>';
		}
		echo '<div class="tf-pt-head">';
		if ( ! empty( $s['icon']['value'] ) ) {
			echo '<div class="tf-pt-icon">';
			self::icon( $s['icon'] );
			echo '</div>';
		}
		echo '<h3 class="tf-pt-title">' . esc_html( $s['title'] ) . '</h3>';
		if ( '' !== (string) $s['subtitle'] ) {
			echo '<div class="tf-pt-sub">' . esc_html( $s['subtitle'] ) . '</div>';
		}
		echo '<div class="tf-pt-price">';
		if ( '' !== (string) $s['was'] ) {
			/* translators: %s: old price */
			echo '<del class="tf-pt-was"><span class="screen-reader-text">' . esc_html__( 'Was', 'terra-firma' ) . ' </span>' . esc_html( $s['currency'] . $s['was'] ) . '</del> ';
		}
		echo '<span class="tf-pt-amount"><span class="tf-pt-cur">' . esc_html( $s['currency'] ) . '</span>' . esc_html( $s['price'] );
		if ( '' !== (string) $s['cents'] ) {
			echo '<sup class="tf-pt-cents">' . esc_html( $s['cents'] ) . '</sup>';
		}
		echo '</span>';
		if ( '' !== (string) $s['period'] ) {
			echo ' <span class="tf-pt-period">' . esc_html( $s['period'] ) . '</span>';
		}
		echo '</div>';
		if ( '' !== (string) $s['note'] ) {
			echo '<div class="tf-pt-note">' . esc_html( $s['note'] ) . '</div>';
		}
		echo '</div><ul class="tf-pt-features">';
		foreach ( (array) $s['features'] as $f ) {
			$yes = 'yes' === ( $f['included'] ?? '' );
			echo '<li class="' . ( $yes ? 'is-in' : 'is-out' ) . '"><span class="tf-pt-mark" aria-hidden="true">' . ( $yes ? '✓' : '✕' ) . '</span>';
			echo '<span class="screen-reader-text">' . ( $yes ? esc_html__( 'Included:', 'terra-firma' ) : esc_html__( 'Not included:', 'terra-firma' ) ) . ' </span>';
			echo '<span class="tf-pt-ftext"' . ( ! empty( $f['tip'] ) ? ' title="' . esc_attr( $f['tip'] ) . '"' : '' ) . '>' . esc_html( $f['text'] ?? '' ) . '</span></li>';
		}
		echo '</ul><div class="tf-pt-foot">';
		if ( '' !== (string) $s['button'] && ! empty( $s['link']['url'] ) ) {
			echo $this->a_open( 'link', $s['link'], 'tf-pt-btn' ) . esc_html( $s['button'] ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		if ( '' !== (string) $s['footnote'] ) {
			echo '<div class="tf-pt-footnote">' . esc_html( $s['footnote'] ) . '</div>';
		}
		echo '</div></div>';
	}
}

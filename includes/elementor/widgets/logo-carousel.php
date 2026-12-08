<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;
use Elementor\Repeater;

class TF_El_Logo_Carousel extends TF_El_Widget {

	const ID = 'logo-carousel';

	protected $scripts = array( 'tf-el-carousel' );
	protected $styles  = array( 'tf-el-carousel' );

	public function get_icon() {
		return 'eicon-logo';
	}

	public function get_keywords() {
		return array( 'logo', 'clients', 'brands', 'partners', 'carousel', 'marquee' );
	}

	protected function register_controls() {
		$this->section( 'c_items', __( 'Logos', 'terra-firma' ) );
		$r = new Repeater();
		$r->add_control( 'logo', array( 'label' => __( 'Logo', 'terra-firma' ), 'type' => CM::MEDIA, 'default' => array( 'url' => '' ) ) );
		$r->add_control( 'name', array( 'label' => __( 'Company name (used as alt text)', 'terra-firma' ), 'type' => CM::TEXT, 'default' => __( 'Company', 'terra-firma' ) ) );
		$r->add_control( 'link', array( 'label' => __( 'Link', 'terra-firma' ), 'type' => CM::URL ) );
		$this->add_control( 'items', array( 'type' => CM::REPEATER, 'fields' => $r->get_controls(), 'title_field' => '{{{ name }}}', 'default' => array_fill( 0, 6, array( 'name' => __( 'Company', 'terra-firma' ) ) ) ) );
		$this->select( 'mode', __( 'Movement', 'terra-firma' ), array( 'marquee' => __( 'Continuous scroll', 'terra-firma' ), 'slider' => __( 'Slider with arrows', 'terra-firma' ), 'grid' => __( 'Still grid', 'terra-firma' ) ), 'marquee' );
		$this->number( 'marquee_speed', __( 'Seconds for one full loop', 'terra-firma' ), 30, array( 'min' => 5, 'max' => 200, 'condition' => array( 'mode' => 'marquee' ) ) );
		$this->toggle( 'grayscale', __( 'Gray until hovered', 'terra-firma' ) );
		$this->slider( 'logo_h', __( 'Logo height', 'terra-firma' ), '{{WRAPPER}} .tf-lc-logo img', 'max-height', 48, array( 'px' => array( 'min' => 16, 'max' => 200 ) ) );
		$this->add_responsive_control( 'grid_cols', array( 'label' => __( 'Columns', 'terra-firma' ), 'type' => CM::NUMBER, 'min' => 1, 'max' => 10, 'default' => 6, 'tablet_default' => 4, 'mobile_default' => 3, 'condition' => array( 'mode' => 'grid' ), 'selectors' => array( '{{WRAPPER}} .tf-lc-grid' => 'grid-template-columns: repeat({{VALUE}}, minmax(0, 1fr));' ) ) );
		$this->end();
		$this->carousel_controls( 5 );
	}

	private function logo( $it, $i, $dup = false ) {
		$img = self::image( $it['logo'] ?? array(), 'medium' );
		if ( ! $img ) {
			$img = '<span class="tf-lc-name">' . esc_html( $it['name'] ?? '' ) . '</span>';
		} elseif ( ! empty( $it['name'] ) ) {
			$img = preg_replace( '/alt="[^"]*"/', 'alt="' . esc_attr( $it['name'] ) . '"', $img, 1 );
		}
		if ( ! empty( $it['link']['url'] ) && ! $dup ) {
			return $this->a_open( 'l' . $i, $it['link'], 'tf-lc-logo' ) . $img . '</a>';
		}
		return '<span class="tf-lc-logo">' . $img . '</span>';
	}

	protected function render() {
		$s     = $this->s();
		$items = array_values( (array) $s['items'] );
		$gray  = self::on( $s, 'grayscale' ) ? ' tf-lc-gray' : '';
		if ( 'grid' === $s['mode'] ) {
			echo '<ul class="tf-lc-grid' . $gray . '">'; // phpcs:ignore WordPress.Security.EscapeOutput
			foreach ( $items as $i => $it ) {
				echo '<li>' . $this->logo( $it, $i ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '</ul>';
			return;
		}
		if ( 'slider' === $s['mode'] ) {
			$n = count( $items );
			echo $this->carousel_open( $s, __( 'Logos', 'terra-firma' ), 'slide', trim( $gray ) ); // phpcs:ignore WordPress.Security.EscapeOutput
			foreach ( $items as $i => $it ) {
				echo self::carousel_slide_open( $i, $n ) . $this->logo( $it, $i ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo self::carousel_close( $s ); // phpcs:ignore WordPress.Security.EscapeOutput
			return;
		}
		// Marquee: the list once for everyone, then a copy for the seamless loop that screen readers skip.
		$speed = max( 5, (int) $s['marquee_speed'] );
		echo '<div class="tf-lc-marquee' . $gray . '" style="--tf-lc-speed:' . $speed . 's"><ul class="tf-lc-row">'; // phpcs:ignore WordPress.Security.EscapeOutput
		foreach ( $items as $i => $it ) {
			echo '<li>' . $this->logo( $it, $i ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</ul><ul class="tf-lc-row" aria-hidden="true">';
		foreach ( $items as $i => $it ) {
			echo '<li>' . $this->logo( $it, $i, true ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</ul></div>';
	}
}

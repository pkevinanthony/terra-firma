<?php
defined( 'ABSPATH' ) || exit;

class TF_El_Counter extends TF_El_Widget {

	const ID = 'counter';

	protected $scripts = array( 'tf-el-counter' );

	public function get_icon() {
		return 'eicon-counter';
	}

	public function get_keywords() {
		return array( 'counter', 'number', 'stats', 'count up', 'facts' );
	}

	protected function register_controls() {
		$this->section( 'c_num', __( 'Counter', 'terra-firma' ) );
		$this->number( 'start', __( 'Start at', 'terra-firma' ), 0 );
		$this->number( 'end', __( 'End at', 'terra-firma' ), 1250 );
		$this->number( 'decimals', __( 'Decimal places', 'terra-firma' ), 0, array( 'min' => 0, 'max' => 4 ) );
		$this->text( 'prefix', __( 'Before the number', 'terra-firma' ), '' );
		$this->text( 'suffix', __( 'After the number', 'terra-firma' ), '+' );
		$this->toggle( 'separator', __( 'Thousands separator', 'terra-firma' ) );
		$this->number( 'duration', __( 'Animation length (seconds)', 'terra-firma' ), 2, array( 'min' => 0, 'max' => 10, 'step' => 0.1 ) );
		$this->text( 'title', __( 'Title', 'terra-firma' ), __( 'Happy customers', 'terra-firma' ) );
		$this->icon_ctl( 'icon', __( 'Icon', 'terra-firma' ), '' );
		$this->align_ctl( 'align', '{{WRAPPER}} .tf-ct', 'center', 'text-align', true );
		$this->end();

		$this->section( 's_num', __( 'Number', 'terra-firma' ), 'style' );
		$this->color( 'num_color', __( 'Color', 'terra-firma' ), '{{WRAPPER}} .tf-ct-number' );
		$this->typo( 'num_typo', '{{WRAPPER}} .tf-ct-number' );
		$this->color( 'title_color', __( 'Title color', 'terra-firma' ), '{{WRAPPER}} .tf-ct-title' );
		$this->typo( 'title_typo', '{{WRAPPER}} .tf-ct-title', __( 'Title typography', 'terra-firma' ) );
		$this->color( 'icon_color', __( 'Icon color', 'terra-firma' ), '{{WRAPPER}} .tf-ct-icon' );
		$this->slider( 'icon_size', __( 'Icon size', 'terra-firma' ), '{{WRAPPER}} .tf-ct-icon', 'font-size', 36, array( 'px' => array( 'min' => 10, 'max' => 120 ) ) );
		$this->end();
	}

	protected function render() {
		$s   = $this->s();
		$dec = max( 0, min( 4, (int) $s['decimals'] ) );
		$end = (float) $s['end'];
		$fmt = number_format( $end, $dec, '.', self::on( $s, 'separator' ) ? ',' : '' );
		$cfg = array( 'start' => (float) $s['start'], 'end' => $end, 'dec' => $dec, 'sep' => self::on( $s, 'separator' ), 'ms' => max( 0, (float) $s['duration'] ) * 1000, 'locale' => str_replace( '_', '-', get_locale() ) );
		echo '<div class="tf-ct">';
		if ( ! empty( $s['icon']['value'] ) ) {
			echo '<div class="tf-ct-icon">';
			self::icon( $s['icon'] );
			echo '</div>';
		}
		// The final number is in the page (for search engines and screen readers); the animation only plays it in.
		echo '<div class="tf-ct-number"><span class="tf-ct-prefix">' . esc_html( $s['prefix'] ) . '</span><span class="tf-ct-value" data-tf-counter="' . esc_attr( wp_json_encode( $cfg ) ) . '">' . esc_html( $fmt ) . '</span><span class="tf-ct-suffix">' . esc_html( $s['suffix'] ) . '</span></div>';
		if ( '' !== (string) $s['title'] ) {
			echo '<div class="tf-ct-title">' . esc_html( $s['title'] ) . '</div>';
		}
		echo '</div>';
	}
}

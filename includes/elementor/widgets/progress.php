<?php
defined( 'ABSPATH' ) || exit;

class TF_El_Progress extends TF_El_Widget {

	const ID = 'progress';

	protected $scripts = array( 'tf-el-progress' );

	public function get_icon() {
		return 'eicon-skill-bar';
	}

	public function get_keywords() {
		return array( 'progress', 'bar', 'skill', 'circle', 'percent' );
	}

	protected function register_controls() {
		$this->section( 'c_bar', __( 'Progress', 'terra-firma' ) );
		$this->text( 'title', __( 'Title', 'terra-firma' ), __( 'Design', 'terra-firma' ) );
		$this->number( 'value', __( 'Percent', 'terra-firma' ), 80, array( 'min' => 0, 'max' => 100 ) );
		$this->select( 'layout', __( 'Shape', 'terra-firma' ), array( 'line' => __( 'Line', 'terra-firma' ), 'circle' => __( 'Circle', 'terra-firma' ), 'half' => __( 'Half circle', 'terra-firma' ) ), 'line' );
		$this->toggle( 'show_value', __( 'Show the percent', 'terra-firma' ) );
		$this->toggle( 'stripes', __( 'Stripes', 'terra-firma' ), '', array( 'condition' => array( 'layout' => 'line' ) ) );
		$this->number( 'duration', __( 'Animation length (seconds)', 'terra-firma' ), 1.5, array( 'min' => 0, 'max' => 10, 'step' => 0.1 ) );
		$this->align_ctl( 'align', '{{WRAPPER}} .tf-pg-circle, {{WRAPPER}} .tf-pg-half', 'center', 'text-align', true );
		$this->end();

		$this->section( 's_bar', __( 'Bar', 'terra-firma' ), 'style' );
		$this->color( 'fill', __( 'Fill color', 'terra-firma' ), '{{WRAPPER}} .tf-pg', '--tf-pg-fill' );
		$this->color( 'track', __( 'Track color', 'terra-firma' ), '{{WRAPPER}} .tf-pg', '--tf-pg-track' );
		$this->slider( 'thick', __( 'Bar thickness', 'terra-firma' ), '{{WRAPPER}} .tf-pg', '--tf-pg-h', 10, array( 'px' => array( 'min' => 2, 'max' => 40 ) ) );
		$this->add_control( 'ring', array( 'label' => __( 'Ring thickness', 'terra-firma' ), 'type' => \Elementor\Controls_Manager::SLIDER, 'range' => array( 'px' => array( 'min' => 1, 'max' => 20 ) ), 'default' => array( 'size' => 8 ), 'condition' => array( 'layout!' => 'line' ), 'selectors' => array( '{{WRAPPER}} .tf-pg' => '--tf-pg-sw: {{SIZE}};' ) ) );
		$this->slider( 'size', __( 'Circle size', 'terra-firma' ), '{{WRAPPER}} .tf-pg', '--tf-pg-size', 160, array( 'px' => array( 'min' => 60, 'max' => 400 ) ) );
		$this->color( 'title_color', __( 'Title color', 'terra-firma' ), '{{WRAPPER}} .tf-pg-title' );
		$this->typo( 'title_typo', '{{WRAPPER}} .tf-pg-title', __( 'Title typography', 'terra-firma' ) );
		$this->color( 'value_color', __( 'Percent color', 'terra-firma' ), '{{WRAPPER}} .tf-pg-value' );
		$this->typo( 'value_typo', '{{WRAPPER}} .tf-pg-value', __( 'Percent typography', 'terra-firma' ) );
		$this->end();
	}

	protected function render() {
		$s      = $this->s();
		$v      = max( 0, min( 100, (float) $s['value'] ) );
		$layout = in_array( $s['layout'], array( 'line', 'circle', 'half' ), true ) ? $s['layout'] : 'line';
		$ms     = max( 0, (float) $s['duration'] ) * 1000;
		$title  = (string) $s['title'];
		$attrs  = 'class="tf-pg tf-pg-' . esc_attr( $layout ) . ( self::on( $s, 'stripes' ) ? ' tf-pg-stripes' : '' ) . '" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . esc_attr( $v ) . '"' . ( '' !== $title ? ' aria-label="' . esc_attr( $title ) . '"' : '' ) . ' data-tf-progress="' . esc_attr( wp_json_encode( array( 'v' => $v, 'ms' => $ms ) ) ) . '" style="--tf-pg-v:' . esc_attr( $v ) . '"';
		$value  = self::on( $s, 'show_value' ) ? '<span class="tf-pg-value"><span class="tf-pg-n">' . esc_html( round( $v ) ) . '</span>%</span>' : '';
		echo '<div ' . $attrs . '>'; // phpcs:ignore WordPress.Security.EscapeOutput
		if ( 'line' === $layout ) {
			echo '<div class="tf-pg-head"><span class="tf-pg-title">' . esc_html( $title ) . '</span>' . $value . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
			echo '<div class="tf-pg-track"><div class="tf-pg-bar"></div></div>';
		} else {
			// Circle: r=45 in a 100×100 box, so the full path is 2πr ≈ 282.74; a half circle uses half of that.
			$len = 'half' === $layout ? 141.37 : 282.74;
			$d   = 'half' === $layout ? 'M5,50 A45,45 0 0 1 95,50' : 'M50,5 a45,45 0 1 1 0,90 a45,45 0 1 1 0,-90';
			echo '<div class="tf-pg-ring"><svg viewBox="0 0 100 ' . ( 'half' === $layout ? '55' : '100' ) . '" aria-hidden="true"><path class="tf-pg-trk" d="' . $d . '"/><path class="tf-pg-arc" d="' . $d . '" style="stroke-dasharray:' . $len . ';stroke-dashoffset:' . round( $len * ( 1 - $v / 100 ), 2 ) . '" data-len="' . $len . '"/></svg><div class="tf-pg-center">' . $value . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
			if ( '' !== $title ) {
				echo '<div class="tf-pg-title">' . esc_html( $title ) . '</div>';
			}
		}
		echo '</div>';
	}
}

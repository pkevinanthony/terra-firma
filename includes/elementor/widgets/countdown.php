<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;

class TF_El_Countdown extends TF_El_Widget {

	const ID = 'countdown';

	protected $scripts = array( 'tf-el-countdown' );

	public function get_icon() {
		return 'eicon-countdown';
	}

	public function get_keywords() {
		return array( 'countdown', 'timer', 'launch', 'sale', 'deadline' );
	}

	protected function register_controls() {
		$this->section( 'c_timer', __( 'Countdown', 'terra-firma' ) );
		$this->select( 'mode', __( 'Count down to', 'terra-firma' ), array( 'date' => __( 'A date and time', 'terra-firma' ), 'evergreen' => __( 'A time after each visitor arrives', 'terra-firma' ) ), 'date' );
		$this->add_control( 'due', array( 'label' => __( 'Ends at (site time)', 'terra-firma' ), 'type' => CM::DATE_TIME, 'default' => gmdate( 'Y-m-d H:i', strtotime( '+7 days' ) ), 'condition' => array( 'mode' => 'date' ) ) );
		$this->number( 'hours', __( 'Hours', 'terra-firma' ), 24, array( 'min' => 0, 'condition' => array( 'mode' => 'evergreen' ) ) );
		$this->number( 'minutes', __( 'Minutes', 'terra-firma' ), 0, array( 'min' => 0, 'max' => 59, 'condition' => array( 'mode' => 'evergreen' ) ) );
		$this->number( 'restart', __( 'Start again for returning visitors after (hours, 0 = never)', 'terra-firma' ), 0, array( 'min' => 0, 'condition' => array( 'mode' => 'evergreen' ) ) );
		$this->toggle( 'show_days', __( 'Days', 'terra-firma' ) );
		$this->toggle( 'show_hours', __( 'Hours', 'terra-firma' ) );
		$this->toggle( 'show_minutes', __( 'Minutes', 'terra-firma' ) );
		$this->toggle( 'show_seconds', __( 'Seconds', 'terra-firma' ) );
		$this->toggle( 'labels', __( 'Show labels', 'terra-firma' ) );
		$this->select( 'style', __( 'Look', 'terra-firma' ), array( 'boxes' => __( 'Boxes', 'terra-firma' ), 'inline' => __( 'Inline with colons', 'terra-firma' ) ), 'boxes' );
		$this->align_ctl( 'align', '{{WRAPPER}} .tf-cd', 'center', 'justify-content' );
		$this->end();

		$this->section( 'c_end', __( 'When it ends', 'terra-firma' ) );
		$this->select( 'expire', __( 'Then', 'terra-firma' ), array( 'zero' => __( 'Show zeros', 'terra-firma' ), 'hide' => __( 'Hide the countdown', 'terra-firma' ), 'message' => __( 'Show a message', 'terra-firma' ), 'redirect' => __( 'Go to another page', 'terra-firma' ) ), 'message' );
		$this->textarea( 'message', __( 'Message', 'terra-firma' ), __( 'This offer has ended.', 'terra-firma' ), array( 'condition' => array( 'expire' => 'message' ) ) );
		$this->link( 'redirect', __( 'Page', 'terra-firma' ), array( 'condition' => array( 'expire' => 'redirect' ) ) );
		$this->end();

		$this->section( 's_box', __( 'Boxes', 'terra-firma' ), 'style' );
		$this->color( 'box_bg', __( 'Background', 'terra-firma' ), '{{WRAPPER}} .tf-cd-unit', 'background-color' );
		$this->color( 'num_color', __( 'Number color', 'terra-firma' ), '{{WRAPPER}} .tf-cd-num' );
		$this->typo( 'num_typo', '{{WRAPPER}} .tf-cd-num', __( 'Number typography', 'terra-firma' ) );
		$this->color( 'label_color', __( 'Label color', 'terra-firma' ), '{{WRAPPER}} .tf-cd-label' );
		$this->typo( 'label_typo', '{{WRAPPER}} .tf-cd-label', __( 'Label typography', 'terra-firma' ) );
		$this->slider( 'gap', __( 'Space between', 'terra-firma' ), '{{WRAPPER}} .tf-cd', 'gap', 12, array( 'px' => array( 'min' => 0, 'max' => 60 ) ) );
		$this->slider( 'radius', __( 'Corner radius', 'terra-firma' ), '{{WRAPPER}} .tf-cd-unit', 'border-radius', 8, array( 'px' => array( 'min' => 0, 'max' => 60 ) ) );
		$this->slider( 'min_w', __( 'Box width', 'terra-firma' ), '{{WRAPPER}} .tf-cd-unit', 'min-width', 80, array( 'px' => array( 'min' => 30, 'max' => 240 ) ) );
		$this->color( 'msg_color', __( 'Message color', 'terra-firma' ), '{{WRAPPER}} .tf-cd-msg' );
		$this->end();
	}

	protected function render() {
		$s     = $this->s();
		$units = array();
		$names = array( 'days' => __( 'Days', 'terra-firma' ), 'hours' => __( 'Hours', 'terra-firma' ), 'minutes' => __( 'Minutes', 'terra-firma' ), 'seconds' => __( 'Seconds', 'terra-firma' ) );
		foreach ( $names as $k => $label ) {
			if ( self::on( $s, 'show_' . $k ) ) {
				$units[ $k ] = $label;
			}
		}
		if ( 'evergreen' === $s['mode'] ) {
			$cfg = array( 'mode' => 'evergreen', 'span' => max( 1, (int) $s['hours'] * 3600 + (int) $s['minutes'] * 60 ), 'restart' => max( 0, (int) $s['restart'] ) * 3600, 'key' => 'tfcd_' . $this->get_id() );
		} else {
			// The editor stores site-local time; convert it to a real moment once, here.
			try {
				$ts = ( new DateTime( (string) $s['due'], wp_timezone() ) )->getTimestamp();
			} catch ( Exception $e ) {
				$ts = 0;
			}
			$cfg = array( 'mode' => 'date', 'end' => $ts * 1000 );
		}
		$cfg['expire'] = in_array( $s['expire'], array( 'zero', 'hide', 'message', 'redirect' ), true ) ? $s['expire'] : 'zero';
		if ( 'redirect' === $cfg['expire'] && ! empty( $s['redirect']['url'] ) ) {
			$cfg['url'] = esc_url_raw( $s['redirect']['url'] );
		}
		$cfg['edit'] = \Elementor\Plugin::$instance->editor->is_edit_mode();

		echo '<div class="tf-cd tf-cd-' . esc_attr( 'inline' === $s['style'] ? 'inline' : 'boxes' ) . '" data-tf-countdown="' . esc_attr( wp_json_encode( $cfg ) ) . '" role="timer" aria-live="off">';
		foreach ( $units as $k => $label ) {
			echo '<div class="tf-cd-unit tf-cd-' . esc_attr( $k ) . '"><span class="tf-cd-num" data-u="' . esc_attr( $k ) . '">00</span>';
			if ( self::on( $s, 'labels' ) ) {
				echo '<span class="tf-cd-label">' . esc_html( $label ) . '</span>';
			}
			echo '</div>';
		}
		echo '</div>';
		if ( 'message' === $cfg['expire'] ) {
			echo '<div class="tf-cd-msg" hidden>' . wp_kses_post( nl2br( $s['message'] ) ) . '</div>';
		}
	}
}

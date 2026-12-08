<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;

class TF_El_Viewer_360 extends TF_El_Widget {

	const ID = 'viewer-360';

	protected $scripts = array( 'tf-el-360' );

	public function get_icon() {
		return 'eicon-sync';
	}

	public function get_keywords() {
		return array( '360', 'spin', 'rotate', 'product', 'viewer' );
	}

	protected function register_controls() {
		$this->section( 'c_frames', __( 'Photos', 'terra-firma' ) );
		$this->add_control( 'frames', array( 'label' => __( 'Photos taken all the way around, in order', 'terra-firma' ), 'type' => CM::GALLERY, 'default' => array(), 'description' => __( 'Usually 24–72 photos taken at even steps around the object. The order in the gallery is the order of rotation.', 'terra-firma' ) ) );
		$this->text( 'label', __( 'What it shows', 'terra-firma' ), __( 'Product, 360° view', 'terra-firma' ) );
		$this->toggle( 'autoplay', __( 'Spin slowly until someone touches it', 'terra-firma' ) );
		$this->number( 'speed', __( 'Seconds per full turn', 'terra-firma' ), 6, array( 'min' => 1, 'max' => 60 ) );
		$this->toggle( 'reverse', __( 'Reverse the drag direction', 'terra-firma' ), '' );
		$this->toggle( 'hint', __( 'Show a “drag to rotate” hint', 'terra-firma' ) );
		$this->end();
		$this->section( 's_box', __( 'Viewer', 'terra-firma' ), 'style' );
		$this->slider( 'max_w', __( 'Maximum width', 'terra-firma' ), '{{WRAPPER}} .tf-360', 'max-width', null, array( 'px' => array( 'min' => 150, 'max' => 1400 ) ) );
		$this->box( 'box', '{{WRAPPER}} .tf-360' );
		$this->end();
	}

	protected function render() {
		$s    = $this->s();
		$urls = array();
		foreach ( (array) $s['frames'] as $f ) {
			$u = ! empty( $f['id'] ) ? wp_get_attachment_image_url( (int) $f['id'], 'large' ) : ( $f['url'] ?? '' );
			if ( $u ) {
				$urls[] = esc_url_raw( $u );
			}
		}
		if ( ! $urls ) {
			if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
				echo '<p class="tf-360-empty">' . esc_html__( 'Add the photos (in order) to see the 360° view.', 'terra-firma' ) . '</p>';
			}
			return;
		}
		$cfg = array( 'frames' => $urls, 'auto' => self::on( $s, 'autoplay' ), 'turn' => max( 1, (float) $s['speed'] ) * 1000, 'rev' => self::on( $s, 'reverse' ) );
		echo '<div class="tf-360" data-tf-360="' . esc_attr( wp_json_encode( $cfg ) ) . '" tabindex="0" role="slider" aria-label="' . esc_attr( $s['label'] ) . '" aria-valuemin="0" aria-valuemax="359" aria-valuenow="0" aria-valuetext="0°">';
		echo '<img class="tf-360-img" src="' . esc_url( $urls[0] ) . '" alt="' . esc_attr( $s['label'] ) . '" draggable="false" />';
		if ( self::on( $s, 'hint' ) ) {
			echo '<span class="tf-360-hint" aria-hidden="true">⟲ ' . esc_html__( 'Drag to rotate', 'terra-firma' ) . '</span>';
		}
		echo '</div>';
	}
}

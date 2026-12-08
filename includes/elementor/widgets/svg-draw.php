<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;

class TF_El_SVG_Draw extends TF_El_Widget {

	const ID = 'svg-draw';

	protected $scripts = array( 'tf-el-draw' );

	public function get_icon() {
		return 'eicon-animation';
	}

	public function get_keywords() {
		return array( 'svg', 'draw', 'line', 'animation', 'stroke', 'signature' );
	}

	protected function register_controls() {
		$this->section( 'c_svg', __( 'Drawing', 'terra-firma' ) );
		$this->select( 'source', __( 'SVG from', 'terra-firma' ), array( 'file' => __( 'An SVG file in the Media Library', 'terra-firma' ), 'code' => __( 'Pasted SVG code', 'terra-firma' ), 'sample' => __( 'Sample (a leaf)', 'terra-firma' ) ), 'sample' );
		$this->add_control( 'file', array( 'label' => __( 'SVG file', 'terra-firma' ), 'type' => CM::MEDIA, 'media_types' => array( 'svg' ), 'default' => array( 'url' => '' ), 'condition' => array( 'source' => 'file' ) ) );
		$this->add_control( 'code', array( 'label' => __( 'SVG code', 'terra-firma' ), 'type' => CM::TEXTAREA, 'rows' => 8, 'default' => '', 'condition' => array( 'source' => 'code' ), 'description' => __( 'Scripts, event handlers and outside links are removed.', 'terra-firma' ) ) );
		$this->text( 'label', __( 'What it shows (for screen readers; blank = decorative)', 'terra-firma' ), '' );
		$this->select( 'when', __( 'Draw', 'terra-firma' ), array( 'view' => __( 'When scrolled into view', 'terra-firma' ), 'scroll' => __( 'Along with scrolling', 'terra-firma' ), 'hover' => __( 'On hover', 'terra-firma' ), 'loop' => __( 'Over and over', 'terra-firma' ) ), 'view' );
		$this->number( 'duration', __( 'Seconds', 'terra-firma' ), 2.5, array( 'min' => 0.2, 'max' => 20, 'step' => 0.1 ) );
		$this->toggle( 'fill_after', __( 'Fill in after drawing', 'terra-firma' ), '' );
		$this->slider( 'width', __( 'Width', 'terra-firma' ), '{{WRAPPER}} .tf-draw svg', 'width', 240, array( 'px' => array( 'min' => 20, 'max' => 1200 ), '%' => array( 'min' => 5, 'max' => 100 ) ), array( 'px', '%' ) );
		$this->align_ctl( 'align', '{{WRAPPER}} .tf-draw', 'center' );
		$this->end();
		$this->section( 's_svg', __( 'Lines', 'terra-firma' ), 'style' );
		$this->color( 'stroke', __( 'Line color', 'terra-firma' ), '{{WRAPPER}} .tf-draw', '--tf-draw-stroke', '#5b7f6a' );
		$this->color( 'fill', __( 'Fill color', 'terra-firma' ), '{{WRAPPER}} .tf-draw', '--tf-draw-fill', '#5b7f6a' );
		$this->add_control( 'stroke_w', array( 'label' => __( 'Line width', 'terra-firma' ), 'type' => CM::NUMBER, 'min' => 0.1, 'max' => 40, 'step' => 0.1, 'default' => 2, 'selectors' => array( '{{WRAPPER}} .tf-draw' => '--tf-draw-w: {{VALUE}};' ) ) );
		$this->end();
	}

	/** Keep only drawing elements and attributes: no scripts, handlers, foreignObject or outside links. */
	public static function clean( $svg ) {
		$attrs = array_fill_keys( array( 'viewbox', 'xmlns', 'width', 'height', 'd', 'points', 'x', 'y', 'x1', 'x2', 'y1', 'y2', 'cx', 'cy', 'r', 'rx', 'ry', 'transform', 'fill', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'stroke-miterlimit', 'fill-rule', 'clip-rule', 'opacity', 'class', 'id', 'preserveaspectratio', 'pathlength', 'vector-effect' ), true );
		$tags  = array();
		foreach ( array( 'svg', 'g', 'path', 'line', 'polyline', 'polygon', 'circle', 'ellipse', 'rect', 'title', 'desc', 'defs', 'clippath', 'mask', 'lineargradient', 'radialgradient', 'stop' ) as $t ) {
			$tags[ $t ] = $attrs + array( 'offset' => true, 'stop-color' => true, 'stop-opacity' => true, 'gradientunits' => true, 'clip-path' => true, 'mask' => true );
		}
		$svg = preg_replace( '/<\?xml.*?\?>|<!DOCTYPE[^>]*>|<!--.*?-->/s', '', (string) $svg );
		$out = wp_kses( $svg, $tags );
		// url(#id) references only; nothing that points outside the page.
		$out = preg_replace( '/url\((?!\s*#)[^)]*\)/i', 'none', $out );
		return false !== stripos( $out, '<svg' ) ? $out : '';
	}

	protected function render() {
		$s   = $this->s();
		$svg = '';
		if ( 'file' === $s['source'] && ! empty( $s['file']['id'] ) ) {
			$path = get_attached_file( (int) $s['file']['id'] );
			if ( $path && 'svg' === strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ) && is_readable( $path ) && filesize( $path ) < 512000 ) {
				$svg = self::clean( file_get_contents( $path ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			}
		} elseif ( 'code' === $s['source'] ) {
			$svg = self::clean( $s['code'] );
		} else {
			$svg = '<svg viewBox="0 0 100 100" xmlns="http://www.w3.org/2000/svg"><path d="M50 92C50 70 50 48 50 30"/><path d="M50 30C26 32 14 52 18 74c22 4 34-12 32-44z"/><path d="M50 30c24 2 36 22 32 44-22 4-34-12-32-44z"/><path d="M50 52 34 40M50 52l16-12M50 70 30 58M50 70l20-12"/></svg>';
		}
		if ( ! $svg ) {
			return;
		}
		$label = trim( (string) $s['label'] );
		$svg   = preg_replace( '/<svg\b/i', '<svg focusable="false" ' . ( '' !== $label ? 'role="img" aria-label="' . esc_attr( $label ) . '"' : 'aria-hidden="true"' ), $svg, 1 );
		$cfg   = array( 'when' => in_array( $s['when'], array( 'view', 'scroll', 'hover', 'loop' ), true ) ? $s['when'] : 'view', 'ms' => max( 0.2, (float) $s['duration'] ) * 1000, 'fill' => self::on( $s, 'fill_after' ) );
		echo '<div class="tf-draw" data-tf-draw="' . esc_attr( wp_json_encode( $cfg ) ) . '">' . $svg . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- sanitised by clean().
	}
}

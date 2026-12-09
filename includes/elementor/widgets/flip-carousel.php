<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;
use Elementor\Repeater;

class TF_El_Flip_Carousel extends TF_El_Widget {

	const ID = 'flip-carousel';

	protected $scripts = array( 'tf-el-carousel', 'tf-el-lightbox' );
	protected $styles  = array( 'tf-el-carousel', 'tf-el-lightbox' );

	public function get_icon() {
		return 'eicon-media-carousel';
	}

	public function get_keywords() {
		return array( 'coverflow', 'flip', 'carousel', '3d', 'images' );
	}

	protected function register_controls() {
		$this->section( 'c_items', __( 'Images', 'terra-firma' ) );
		$r = new Repeater();
		$r->add_control( 'image', array( 'label' => __( 'Image', 'terra-firma' ), 'type' => CM::MEDIA, 'default' => array( 'url' => '' ) ) );
		$r->add_control( 'caption', array( 'label' => __( 'Caption', 'terra-firma' ), 'type' => CM::TEXT, 'default' => '' ) );
		$r->add_control( 'link', array( 'label' => __( 'Link (instead of the lightbox)', 'terra-firma' ), 'type' => CM::URL ) );
		$this->add_control( 'items', array( 'type' => CM::REPEATER, 'fields' => $r->get_controls(), 'title_field' => '{{{ caption }}}', 'default' => array_fill( 0, 5, array( 'caption' => '' ) ) ) );
		$this->slider( 'slide_w', __( 'Slide width', 'terra-firma' ), '{{WRAPPER}} .tf-car', '--tf-cf-w', 280, array( 'px' => array( 'min' => 120, 'max' => 800 ) ) );
		$this->add_control( 'ratio', array( 'label' => __( 'Image shape', 'terra-firma' ), 'type' => CM::SELECT, 'options' => array( '1/1' => __( 'Square', 'terra-firma' ), '4/3' => '4:3', '3/4' => '3:4', '16/9' => '16:9' ), 'default' => '3/4', 'selectors' => array( '{{WRAPPER}} .tf-fc-img' => 'aspect-ratio: {{VALUE}};' ) ) );
		$this->toggle( 'lightbox', __( 'Open images in a lightbox', 'terra-firma' ) );
		$this->toggle( 'start_mid', __( 'Start with the middle picture in front', 'terra-firma' ), 'yes' );
		$this->end();
		$this->carousel_controls( 1, true );
	}

	protected function render() {
		$s     = $this->s();
		$items = array_values( (array) $s['items'] );
		$n     = count( $items );
		$group = 'fc-' . $this->get_id();
		echo $this->carousel_open( $s, __( 'Image carousel', 'terra-firma' ), 'coverflow' ); // phpcs:ignore WordPress.Security.EscapeOutput
		foreach ( $items as $i => $it ) {
			$img = self::image( $it['image'] ?? array(), 'large', 'tf-fc-img' );
			if ( ! $img ) {
				$img = '<span class="tf-fc-img tf-fc-empty"></span>';
			}
			if ( ! empty( $it['link']['url'] ) ) {
				$img = $this->a_open( 'l' . $i, $it['link'] ) . $img . '</a>';
			} elseif ( self::on( $s, 'lightbox' ) && self::image_url( $it['image'] ?? array() ) ) {
				$img = '<a href="' . esc_url( self::image_url( $it['image'] ) ) . '"' . self::lightbox_attrs( $group, $it['caption'] ?? '' ) . '>' . $img . '</a>';
			}
			echo self::carousel_slide_open( $i, $n ) . '<figure class="tf-fc">' . $img . ( ! empty( $it['caption'] ) ? '<figcaption>' . esc_html( $it['caption'] ) . '</figcaption>' : '' ) . '</figure></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo self::carousel_close( $s ); // phpcs:ignore WordPress.Security.EscapeOutput
	}
}

<?php
defined( 'ABSPATH' ) || exit;

class TF_El_Promo extends TF_El_Widget {

	const ID = 'promo';

	public function get_icon() {
		return 'eicon-image-rollover';
	}

	public function get_keywords() {
		return array( 'promo', 'banner', 'image', 'hover', 'effect' );
	}

	public static function effects() {
		return array(
			'rise'   => __( 'Text rises', 'terra-firma' ),
			'zoom'   => __( 'Image zooms, text appears', 'terra-firma' ),
			'frame'  => __( 'Frame draws in', 'terra-firma' ),
			'split'  => __( 'Curtains open', 'terra-firma' ),
			'tilt'   => __( 'Tilt & shine', 'terra-firma' ),
			'shade'  => __( 'Shade slides away', 'terra-firma' ),
		);
	}

	protected function register_controls() {
		$this->section( 'c_promo', __( 'Promo', 'terra-firma' ) );
		$this->media( 'image', __( 'Image', 'terra-firma' ) );
		$this->text( 'title', __( 'Title', 'terra-firma' ), __( 'New season', 'terra-firma' ) );
		$this->textarea( 'text', __( 'Text', 'terra-firma' ), __( 'Fresh picks, just in.', 'terra-firma' ) );
		$this->link( 'link' );
		$this->select( 'effect', __( 'Hover effect', 'terra-firma' ), self::effects(), 'rise' );
		$this->slider( 'height', __( 'Height', 'terra-firma' ), '{{WRAPPER}} .tf-promo', 'height', 360, array( 'px' => array( 'min' => 150, 'max' => 900 ) ) );
		$this->align_ctl( 'align', '{{WRAPPER}} .tf-promo-body', 'left', 'text-align', true );
		$this->end();

		$this->section( 's_promo', __( 'Promo', 'terra-firma' ), 'style' );
		$this->color( 'overlay', __( 'Overlay', 'terra-firma' ), '{{WRAPPER}} .tf-promo', '--tf-promo-overlay' );
		$this->color( 'accent', __( 'Frame / accent color', 'terra-firma' ), '{{WRAPPER}} .tf-promo', '--tf-promo-accent' );
		$this->color( 'title_color', __( 'Title color', 'terra-firma' ), '{{WRAPPER}} .tf-promo-title' );
		$this->typo( 'title_typo', '{{WRAPPER}} .tf-promo-title', __( 'Title typography', 'terra-firma' ) );
		$this->color( 'text_color', __( 'Text color', 'terra-firma' ), '{{WRAPPER}} .tf-promo-text' );
		$this->slider( 'radius', __( 'Corner radius', 'terra-firma' ), '{{WRAPPER}} .tf-promo', 'border-radius', 10, array( 'px' => array( 'min' => 0, 'max' => 60 ) ) );
		$this->end();
	}

	protected function render() {
		$s   = $this->s();
		$eff = array_key_exists( $s['effect'], self::effects() ) ? $s['effect'] : 'rise';
		$bg  = self::image_url( $s['image'], 'large' );
		$tag = ! empty( $s['link']['url'] ) ? 'a' : 'div';
		$att = 'a' === $tag ? ' ' . substr( $this->a_open( 'link', $s['link'] ), 3, -1 ) : '';
		echo '<' . $tag . $att . ' class="tf-promo tf-promo-fx-' . esc_attr( $eff ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<span class="tf-promo-bg"' . ( $bg ? ' style="background-image:url(' . esc_url( $bg ) . ')"' : '' ) . '></span><span class="tf-promo-shade" aria-hidden="true"></span><span class="tf-promo-frame" aria-hidden="true"></span>';
		echo '<span class="tf-promo-body"><span class="tf-promo-title">' . esc_html( $s['title'] ) . '</span>';
		if ( '' !== (string) $s['text'] ) {
			echo '<span class="tf-promo-text">' . esc_html( $s['text'] ) . '</span>';
		}
		echo '</span></' . $tag . '>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
}

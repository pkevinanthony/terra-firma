<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;

class TF_El_Interactive_Card extends TF_El_Widget {

	const ID = 'interactive-card';

	protected $scripts = array( 'tf-el-card' );

	public function get_icon() {
		return 'eicon-image-box';
	}

	public function get_keywords() {
		return array( 'card', 'interactive', 'expand', 'reveal', 'details' );
	}

	protected function register_controls() {
		$this->section( 'c_front', __( 'Card', 'terra-firma' ) );
		$this->media( 'image', __( 'Image', 'terra-firma' ) );
		$this->text( 'title', __( 'Title', 'terra-firma' ), __( 'Our approach', 'terra-firma' ) );
		$this->textarea( 'text', __( 'Teaser', 'terra-firma' ), __( 'A short teaser. Open the card for the full story.', 'terra-firma' ) );
		$this->text( 'open_label', __( 'Open button text', 'terra-firma' ), __( 'Read more', 'terra-firma' ) );
		$this->end();
		$this->section( 'c_back', __( 'Opened card', 'terra-firma' ) );
		$this->select( 'type', __( 'Content', 'terra-firma' ), array( 'text' => __( 'Text', 'terra-firma' ), 'video' => __( 'A video', 'terra-firma' ), 'template' => __( 'A saved template', 'terra-firma' ) ), 'text' );
		$this->editor( 'content', __( 'Text', 'terra-firma' ), __( 'Everything else: details, a list, a link to act on.', 'terra-firma' ), array( 'condition' => array( 'type' => 'text' ) ) );
		$this->text( 'video', __( 'Video URL', 'terra-firma' ), '', array( 'condition' => array( 'type' => 'video' ) ) );
		$this->add_control( 'template', array( 'label' => __( 'Template', 'terra-firma' ), 'type' => CM::SELECT, 'options' => self::templates(), 'default' => '', 'condition' => array( 'type' => 'template' ) ) );
		$this->select( 'reveal', __( 'Opening effect', 'terra-firma' ), array( 'circle' => __( 'Grow from the button', 'terra-firma' ), 'slide' => __( 'Slide up', 'terra-firma' ), 'fade' => __( 'Fade', 'terra-firma' ) ), 'circle' );
		$this->end();

		$this->section( 's_card', __( 'Card', 'terra-firma' ), 'style' );
		$this->slider( 'height', __( 'Height', 'terra-firma' ), '{{WRAPPER}} .tf-ic', 'min-height', 420, array( 'px' => array( 'min' => 200, 'max' => 1000 ) ) );
		$this->box( 'card', '{{WRAPPER}} .tf-ic' );
		$this->color( 'back_bg', __( 'Opened background', 'terra-firma' ), '{{WRAPPER}} .tf-ic-back', 'background-color' );
		$this->color( 'back_color', __( 'Opened text color', 'terra-firma' ), '{{WRAPPER}} .tf-ic-back' );
		$this->end();
		$this->section( 's_btn', __( 'Button', 'terra-firma' ), 'style' );
		$this->button_style( 'btn', '{{WRAPPER}} .tf-ic-open' );
		$this->end();
	}

	protected function render() {
		$s  = $this->s();
		$id = 'tf-ic-' . $this->get_id();
		echo '<div class="tf-ic tf-ic-' . esc_attr( $s['reveal'] ) . '" data-tf-card>';
		echo '<div class="tf-ic-front">';
		$img = self::image( $s['image'], 'large', 'tf-ic-img' );
		echo $img ? $img : ''; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<div class="tf-ic-body"><h3 class="tf-ic-title">' . esc_html( $s['title'] ) . '</h3>';
		if ( '' !== (string) $s['text'] ) {
			echo '<div class="tf-ic-text">' . esc_html( $s['text'] ) . '</div>';
		}
		echo '<button type="button" class="tf-ic-open" aria-expanded="false" aria-controls="' . esc_attr( $id ) . '">' . esc_html( $s['open_label'] ) . '</button></div></div>';
		echo '<div class="tf-ic-back" id="' . esc_attr( $id ) . '" role="region" aria-label="' . esc_attr( $s['title'] ) . '" hidden><div class="tf-ic-back-inner">';
		if ( 'video' === $s['type'] ) {
			$v = self::video_embed( $s['video'], false );
			if ( $v && 'iframe' === $v['type'] ) {
				echo '<div class="tf-ic-video"><iframe data-src="' . esc_url( $v['src'] ) . '" allow="autoplay; fullscreen" allowfullscreen title="' . esc_attr( $s['title'] ) . '"></iframe></div>';
			} elseif ( $v ) {
				echo '<div class="tf-ic-video"><video data-src="' . esc_url( $v['src'] ) . '" controls playsinline preload="none"></video></div>';
			}
		} else {
			echo self::panel_content( $s['type'], $s['content'], $s['template'] ); // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</div><button type="button" class="tf-ic-close" aria-label="' . esc_attr__( 'Close', 'terra-firma' ) . '"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 6.4 17.6 5 12 10.6 6.4 5 5 6.4 10.6 12 5 17.6 6.4 19 12 13.4 17.6 19 19 17.6 13.4 12z"/></svg></button></div></div>';
	}
}

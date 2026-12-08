<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;

class TF_El_Info_Box extends TF_El_Widget {

	const ID = 'info-box';

	public function get_icon() {
		return 'eicon-info-box';
	}

	public function get_keywords() {
		return array( 'info', 'box', 'icon', 'feature', 'service' );
	}

	protected function register_controls() {
		$this->section( 'c_media', __( 'Icon or image', 'terra-firma' ) );
		$this->select( 'media_type', __( 'Show', 'terra-firma' ), array( 'icon' => __( 'Icon', 'terra-firma' ), 'image' => __( 'Image', 'terra-firma' ), 'number' => __( 'Number', 'terra-firma' ), 'none' => __( 'Nothing', 'terra-firma' ) ), 'icon' );
		$this->icon_ctl( 'icon', __( 'Icon', 'terra-firma' ), 'fas fa-leaf', array( 'condition' => array( 'media_type' => 'icon' ) ) );
		$this->media( 'image', __( 'Image', 'terra-firma' ), array( 'condition' => array( 'media_type' => 'image' ) ) );
		$this->text( 'number', __( 'Number', 'terra-firma' ), '01', array( 'condition' => array( 'media_type' => 'number' ) ) );
		$this->select( 'position', __( 'Position', 'terra-firma' ), array( 'top' => __( 'Above', 'terra-firma' ), 'left' => __( 'Left', 'terra-firma' ), 'right' => __( 'Right', 'terra-firma' ) ), 'top', array( 'prefix_class' => 'tf-ib-pos-' ) );
		$this->end();

		$this->section( 'c_text', __( 'Text', 'terra-firma' ) );
		$this->text( 'title', __( 'Title', 'terra-firma' ), __( 'A clear benefit', 'terra-firma' ) );
		$this->tag_ctl( 'title_tag', 'h3' );
		$this->textarea( 'text', __( 'Description', 'terra-firma' ), __( 'One or two sentences that explain it in plain words.', 'terra-firma' ) );
		$this->align_ctl( 'align', '{{WRAPPER}}.tf-ib-pos-top .tf-ib, {{WRAPPER}} .tf-ib-body', 'center', 'text-align', true );
		$this->end();

		$this->section( 'c_link', __( 'Button & link', 'terra-firma' ) );
		$this->link( 'link' );
		$this->select( 'link_on', __( 'Link on', 'terra-firma' ), array( 'button' => __( 'A button', 'terra-firma' ), 'title' => __( 'The title', 'terra-firma' ), 'box' => __( 'The whole box', 'terra-firma' ) ), 'button' );
		$this->text( 'button', __( 'Button text', 'terra-firma' ), __( 'Learn more', 'terra-firma' ), array( 'condition' => array( 'link_on' => 'button' ) ) );
		$this->end();

		$this->section( 's_box', __( 'Box', 'terra-firma' ), 'style' );
		$this->box( 'box', '{{WRAPPER}} .tf-ib' );
		$this->end();

		$this->section( 's_media', __( 'Icon or image', 'terra-firma' ), 'style', array( 'media_type!' => 'none' ) );
		$this->color( 'icon_color', __( 'Color', 'terra-firma' ), '{{WRAPPER}} .tf-ib-media', 'color' );
		$this->color( 'icon_bg', __( 'Background', 'terra-firma' ), '{{WRAPPER}} .tf-ib-media', 'background-color' );
		$this->slider( 'icon_size', __( 'Size', 'terra-firma' ), '{{WRAPPER}} .tf-ib-media', '--tf-ib-size', 40, array( 'px' => array( 'min' => 12, 'max' => 300 ) ) );
		$this->slider( 'icon_pad', __( 'Padding', 'terra-firma' ), '{{WRAPPER}} .tf-ib-media', 'padding', null, array( 'px' => array( 'min' => 0, 'max' => 80 ) ) );
		$this->add_responsive_control( 'icon_radius', array( 'label' => __( 'Corner radius', 'terra-firma' ), 'type' => CM::SLIDER, 'size_units' => array( 'px', '%' ), 'selectors' => array( '{{WRAPPER}} .tf-ib-media, {{WRAPPER}} .tf-ib-media img' => 'border-radius: {{SIZE}}{{UNIT}};' ) ) );
		$this->slider( 'icon_gap', __( 'Space after', 'terra-firma' ), '{{WRAPPER}} .tf-ib', '--tf-ib-gap', 16, array( 'px' => array( 'min' => 0, 'max' => 100 ) ) );
		$this->color( 'icon_hcolor', __( 'Hover color', 'terra-firma' ), '{{WRAPPER}} .tf-ib:hover .tf-ib-media', 'color' );
		$this->end();

		$this->section( 's_text', __( 'Title & text', 'terra-firma' ), 'style' );
		$this->color( 'title_color', __( 'Title color', 'terra-firma' ), '{{WRAPPER}} .tf-ib-title, {{WRAPPER}} .tf-ib-title a' );
		$this->typo( 'title_typo', '{{WRAPPER}} .tf-ib-title', __( 'Title typography', 'terra-firma' ) );
		$this->color( 'text_color', __( 'Text color', 'terra-firma' ), '{{WRAPPER}} .tf-ib-text' );
		$this->typo( 'text_typo', '{{WRAPPER}} .tf-ib-text', __( 'Text typography', 'terra-firma' ) );
		$this->end();

		$this->section( 's_button', __( 'Button', 'terra-firma' ), 'style', array( 'link_on' => 'button' ) );
		$this->button_style( 'btn', '{{WRAPPER}} .tf-ib-btn' );
		$this->end();
	}

	protected function render() {
		$s   = $this->s();
		$tag = self::tag( $s['title_tag'] );
		$on  = $s['link_on'] ?? 'button';
		$a   = empty( $s['link']['url'] ) ? '' : $s['link'];

		echo '<div class="tf-ib">';
		if ( $a && 'box' === $on ) {
			echo $this->a_open( 'box_link', $a, 'tf-ib-cover' ) . '<span class="screen-reader-text">' . esc_html( $s['title'] ) . '</span></a>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		if ( 'none' !== $s['media_type'] ) {
			echo '<div class="tf-ib-media tf-ib-media-' . esc_attr( $s['media_type'] ) . '">';
			if ( 'icon' === $s['media_type'] ) {
				self::icon( $s['icon'] );
			} elseif ( 'image' === $s['media_type'] ) {
				echo self::image( $s['image'], 'medium_large' ); // phpcs:ignore WordPress.Security.EscapeOutput
			} else {
				echo '<span>' . esc_html( $s['number'] ) . '</span>';
			}
			echo '</div>';
		}
		echo '<div class="tf-ib-body">';
		if ( '' !== (string) $s['title'] ) {
			$t = esc_html( $s['title'] );
			if ( $a && 'title' === $on ) {
				$t = $this->a_open( 'title_link', $a ) . $t . '</a>';
			}
			echo '<' . $tag . ' class="tf-ib-title">' . $t . '</' . $tag . '>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		if ( '' !== (string) $s['text'] ) {
			echo '<div class="tf-ib-text">' . wp_kses_post( nl2br( $s['text'] ) ) . '</div>';
		}
		if ( $a && 'button' === $on && '' !== (string) $s['button'] ) {
			echo $this->a_open( 'btn_link', $a, 'tf-ib-btn' ) . esc_html( $s['button'] ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</div></div>';
	}
}

<?php
defined( 'ABSPATH' ) || exit;

class TF_El_CTA extends TF_El_Widget {

	const ID = 'cta';

	public function get_icon() {
		return 'eicon-call-to-action';
	}

	public function get_keywords() {
		return array( 'cta', 'call to action', 'banner', 'button', 'promo' );
	}

	protected function register_controls() {
		$this->section( 'c_text', __( 'Content', 'terra-firma' ) );
		$this->text( 'eyebrow', __( 'Small line above', 'terra-firma' ), '' );
		$this->text( 'title', __( 'Title', 'terra-firma' ), __( 'Ready to get started?', 'terra-firma' ) );
		$this->tag_ctl( 'tag', 'h2' );
		$this->textarea( 'text', __( 'Text', 'terra-firma' ), __( 'Tell people what happens next and why it’s worth it.', 'terra-firma' ) );
		$this->select( 'layout', __( 'Layout', 'terra-firma' ), array( 'stacked' => __( 'Stacked', 'terra-firma' ), 'inline' => __( 'Text left, buttons right', 'terra-firma' ) ), 'stacked', array( 'prefix_class' => 'tf-cta-' ) );
		$this->align_ctl( 'align', '{{WRAPPER}}.tf-cta-stacked .tf-cta, {{WRAPPER}}.tf-cta-stacked .tf-cta-buttons', 'center', 'text-align', true );
		$this->end();

		$this->section( 'c_buttons', __( 'Buttons', 'terra-firma' ) );
		$this->text( 'b1', __( 'Main button', 'terra-firma' ), __( 'Start now', 'terra-firma' ) );
		$this->link( 'b1_link', '', array( 'default' => array( 'url' => '#' ) ) );
		$this->text( 'b2', __( 'Second button', 'terra-firma' ), '' );
		$this->link( 'b2_link' );
		$this->end();

		$this->section( 's_box', __( 'Box', 'terra-firma' ), 'style' );
		$this->box( 'box', '{{WRAPPER}} .tf-cta' );
		$this->end();

		$this->section( 's_text', __( 'Text', 'terra-firma' ), 'style' );
		$this->color( 'eb_color', __( 'Small line color', 'terra-firma' ), '{{WRAPPER}} .tf-cta-eyebrow' );
		$this->typo( 'eb_typo', '{{WRAPPER}} .tf-cta-eyebrow', __( 'Small line typography', 'terra-firma' ) );
		$this->color( 'title_color', __( 'Title color', 'terra-firma' ), '{{WRAPPER}} .tf-cta-title' );
		$this->typo( 'title_typo', '{{WRAPPER}} .tf-cta-title', __( 'Title typography', 'terra-firma' ) );
		$this->color( 'text_color', __( 'Text color', 'terra-firma' ), '{{WRAPPER}} .tf-cta-text' );
		$this->typo( 'text_typo', '{{WRAPPER}} .tf-cta-text', __( 'Text typography', 'terra-firma' ) );
		$this->end();

		$this->section( 's_b1', __( 'Main button', 'terra-firma' ), 'style' );
		$this->button_style( 'b1s', '{{WRAPPER}} .tf-cta-b1' );
		$this->end();
		$this->section( 's_b2', __( 'Second button', 'terra-firma' ), 'style' );
		$this->button_style( 'b2s', '{{WRAPPER}} .tf-cta-b2' );
		$this->end();
	}

	protected function render() {
		$s   = $this->s();
		$tag = self::tag( $s['tag'] );
		echo '<div class="tf-cta"><div class="tf-cta-copy">';
		if ( '' !== (string) $s['eyebrow'] ) {
			echo '<div class="tf-cta-eyebrow">' . esc_html( $s['eyebrow'] ) . '</div>';
		}
		if ( '' !== (string) $s['title'] ) {
			echo '<' . $tag . ' class="tf-cta-title">' . esc_html( $s['title'] ) . '</' . $tag . '>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		if ( '' !== (string) $s['text'] ) {
			echo '<div class="tf-cta-text">' . wp_kses_post( nl2br( $s['text'] ) ) . '</div>';
		}
		echo '</div>';
		$b = '';
		foreach ( array( 'b1', 'b2' ) as $k ) {
			if ( '' !== (string) $s[ $k ] && ! empty( $s[ $k . '_link' ]['url'] ) ) {
				$b .= $this->a_open( $k, $s[ $k . '_link' ], 'tf-cta-btn tf-cta-' . $k ) . esc_html( $s[ $k ] ) . '</a>';
			}
		}
		if ( $b ) {
			echo '<div class="tf-cta-buttons">' . $b . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</div>';
	}
}

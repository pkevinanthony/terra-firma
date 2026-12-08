<?php
defined( 'ABSPATH' ) || exit;

class TF_El_Fancy_Text extends TF_El_Widget {

	const ID = 'fancy-text';

	protected $scripts = array( 'tf-el-fancy' );

	public function get_icon() {
		return 'eicon-animated-headline';
	}

	public function get_keywords() {
		return array( 'fancy', 'animated', 'typing', 'rotating', 'headline' );
	}

	protected function register_controls() {
		$this->section( 'c_text', __( 'Text', 'terra-firma' ) );
		$this->text( 'before', __( 'Before', 'terra-firma' ), __( 'We build sites that are', 'terra-firma' ) );
		$this->textarea( 'words', __( 'Changing words (one per line)', 'terra-firma' ), "fast\nsecure\nbeautiful", array( 'rows' => 4, 'dynamic' => array( 'active' => false ) ) );
		$this->text( 'after', __( 'After', 'terra-firma' ), '' );
		$this->tag_ctl( 'tag', 'h2' );
		$this->select( 'effect', __( 'Effect', 'terra-firma' ), array( 'typing' => __( 'Typing', 'terra-firma' ), 'fade' => __( 'Fade', 'terra-firma' ), 'slide' => __( 'Slide up', 'terra-firma' ), 'zoom' => __( 'Zoom', 'terra-firma' ) ), 'typing' );
		$this->number( 'pause', __( 'Pause on each word (seconds)', 'terra-firma' ), 2, array( 'min' => 0.5, 'max' => 20, 'step' => 0.5 ) );
		$this->toggle( 'loop', __( 'Loop', 'terra-firma' ) );
		$this->toggle( 'cursor', __( 'Show typing cursor', 'terra-firma' ), 'yes', array( 'condition' => array( 'effect' => 'typing' ) ) );
		$this->align_ctl( 'align', '{{WRAPPER}} .tf-ft', 'center' );
		$this->end();

		$this->section( 's_text', __( 'Text', 'terra-firma' ), 'style' );
		$this->color( 'color', __( 'Color', 'terra-firma' ), '{{WRAPPER}} .tf-ft' );
		$this->typo( 'typo', '{{WRAPPER}} .tf-ft' );
		$this->color( 'w_color', __( 'Changing word color', 'terra-firma' ), '{{WRAPPER}} .tf-ft-words' );
		$this->color( 'w_bg', __( 'Changing word background', 'terra-firma' ), '{{WRAPPER}} .tf-ft-words', 'background-color' );
		$this->typo( 'w_typo', '{{WRAPPER}} .tf-ft-words', __( 'Changing word typography', 'terra-firma' ) );
		$this->end();
	}

	protected function render() {
		$s     = $this->s();
		$tag   = self::tag( $s['tag'] );
		$words = array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) $s['words'] ) ), 'strlen' ) );
		if ( ! $words ) {
			$words = array( '' );
		}
		$eff = in_array( $s['effect'], array( 'typing', 'fade', 'slide', 'zoom' ), true ) ? $s['effect'] : 'typing';
		$cfg = array( 'words' => $words, 'effect' => $eff, 'pause' => max( 0.5, (float) $s['pause'] ) * 1000, 'loop' => self::on( $s, 'loop' ) );
		// Screen readers get the whole sentence once, with every word, instead of a stream of changes.
		$all = trim( $s['before'] . ' ' . implode( ', ', $words ) . ' ' . $s['after'] );
		echo '<' . $tag . ' class="tf-ft tf-ft-' . esc_attr( $eff ) . '"><span class="screen-reader-text">' . esc_html( $all ) . '</span><span aria-hidden="true">'; // phpcs:ignore WordPress.Security.EscapeOutput
		if ( '' !== (string) $s['before'] ) {
			echo '<span class="tf-ft-before">' . esc_html( $s['before'] ) . '</span> ';
		}
		echo '<span class="tf-ft-words' . ( 'typing' === $eff && self::on( $s, 'cursor' ) ? ' has-cursor' : '' ) . '" data-tf-fancy="' . esc_attr( wp_json_encode( $cfg ) ) . '">' . esc_html( $words[0] ) . '</span>';
		if ( '' !== (string) $s['after'] ) {
			echo ' <span class="tf-ft-after">' . esc_html( $s['after'] ) . '</span>';
		}
		echo '</span></' . $tag . '>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
}

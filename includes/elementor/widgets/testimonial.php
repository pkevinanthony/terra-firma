<?php
defined( 'ABSPATH' ) || exit;

class TF_El_Testimonial extends TF_El_Widget {

	const ID = 'testimonial';

	public function get_icon() {
		return 'eicon-testimonial';
	}

	public function get_keywords() {
		return array( 'testimonial', 'review', 'quote', 'customer', 'rating' );
	}

	protected function register_controls() {
		$this->section( 'c_quote', __( 'Testimonial', 'terra-firma' ) );
		$this->textarea( 'quote', __( 'Quote', 'terra-firma' ), __( 'Exactly what a real customer said about working with you.', 'terra-firma' ), array( 'rows' => 5 ) );
		$this->media( 'photo', __( 'Photo', 'terra-firma' ) );
		$this->text( 'name', __( 'Name', 'terra-firma' ), __( 'Sam Rivera', 'terra-firma' ) );
		$this->text( 'role', __( 'Role or company', 'terra-firma' ), __( 'Owner, Rivera Bakery', 'terra-firma' ) );
		$this->number( 'rating', __( 'Stars (0 for none)', 'terra-firma' ), 5, array( 'min' => 0, 'max' => 5, 'step' => 0.5 ) );
		$this->select( 'layout', __( 'Layout', 'terra-firma' ), array( 'classic' => __( 'Classic', 'terra-firma' ), 'bubble' => __( 'Speech bubble', 'terra-firma' ), 'side' => __( 'Photo on the side', 'terra-firma' ) ), 'classic' );
		$this->toggle( 'quote_mark', __( 'Show a large quote mark', 'terra-firma' ), 'yes' );
		$this->align_ctl( 'align', '{{WRAPPER}} .tf-tq', 'center', 'text-align', true );
		$this->end();

		$this->section( 's_box', __( 'Box', 'terra-firma' ), 'style' );
		$this->box( 'box', '{{WRAPPER}} .tf-tq-quote' );
		$this->color( 'mark_color', __( 'Quote mark color', 'terra-firma' ), '{{WRAPPER}} .tf-tq-mark' );
		$this->color( 'star_color', __( 'Star color', 'terra-firma' ), '{{WRAPPER}} .tf-tq-stars', '--tf-star' );
		$this->slider( 'photo_size', __( 'Photo size', 'terra-firma' ), '{{WRAPPER}} .tf-tq-photo', '--tf-tq-photo', 56, array( 'px' => array( 'min' => 24, 'max' => 200 ) ) );
		$this->end();

		$this->section( 's_text', __( 'Text', 'terra-firma' ), 'style' );
		$this->color( 'q_color', __( 'Quote color', 'terra-firma' ), '{{WRAPPER}} .tf-tq-text' );
		$this->typo( 'q_typo', '{{WRAPPER}} .tf-tq-text', __( 'Quote typography', 'terra-firma' ) );
		$this->color( 'n_color', __( 'Name color', 'terra-firma' ), '{{WRAPPER}} .tf-tq-name' );
		$this->typo( 'n_typo', '{{WRAPPER}} .tf-tq-name', __( 'Name typography', 'terra-firma' ) );
		$this->color( 'r_color', __( 'Role color', 'terra-firma' ), '{{WRAPPER}} .tf-tq-role' );
		$this->typo( 'r_typo', '{{WRAPPER}} .tf-tq-role', __( 'Role typography', 'terra-firma' ) );
		$this->end();
	}

	/** Stars as one accessible element: "Rated 4.5 out of 5". */
	public static function stars( $rating ) {
		$rating = max( 0, min( 5, round( (float) $rating * 2 ) / 2 ) );
		if ( ! $rating ) {
			return '';
		}
		/* translators: %s: rating */
		$out = '<div class="tf-tq-stars" role="img" aria-label="' . esc_attr( sprintf( __( 'Rated %s out of 5', 'terra-firma' ), $rating ) ) . '">';
		for ( $i = 1; $i <= 5; $i++ ) {
			$fill = $rating >= $i ? 'full' : ( $rating >= $i - 0.5 ? 'half' : 'empty' );
			$out .= '<span class="tf-star tf-star-' . $fill . '" aria-hidden="true">★</span>';
		}
		return $out . '</div>';
	}

	protected function render() {
		$s      = $this->s();
		$layout = in_array( $s['layout'], array( 'classic', 'bubble', 'side' ), true ) ? $s['layout'] : 'classic';
		$img    = self::image( $s['photo'], 'thumbnail' );
		echo '<figure class="tf-tq tf-tq-' . esc_attr( $layout ) . '">';
		echo '<blockquote class="tf-tq-quote">';
		if ( self::on( $s, 'quote_mark' ) ) {
			echo '<span class="tf-tq-mark" aria-hidden="true">“</span>';
		}
		echo self::stars( $s['rating'] ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<div class="tf-tq-text">' . wp_kses_post( nl2br( $s['quote'] ) ) . '</div></blockquote>';
		echo '<figcaption class="tf-tq-who">';
		if ( $img ) {
			echo '<span class="tf-tq-photo">' . $img . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '<span class="tf-tq-id"><cite class="tf-tq-name">' . esc_html( $s['name'] ) . '</cite>';
		if ( '' !== (string) $s['role'] ) {
			echo '<span class="tf-tq-role">' . esc_html( $s['role'] ) . '</span>';
		}
		echo '</span></figcaption></figure>';
	}
}

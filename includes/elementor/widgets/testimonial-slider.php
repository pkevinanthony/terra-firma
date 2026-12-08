<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;
use Elementor\Repeater;

class TF_El_Testimonial_Slider extends TF_El_Widget {

	const ID = 'testimonial-slider';

	protected $scripts = array( 'tf-el-carousel' );
	protected $styles  = array( 'tf-el-carousel' );

	public function get_icon() {
		return 'eicon-testimonial-carousel';
	}

	public function get_keywords() {
		return array( 'testimonial', 'slider', 'carousel', 'reviews', 'quotes' );
	}

	protected function register_controls() {
		$this->section( 'c_items', __( 'Testimonials', 'terra-firma' ) );
		$r = new Repeater();
		$r->add_control( 'quote', array( 'label' => __( 'Quote', 'terra-firma' ), 'type' => CM::TEXTAREA, 'default' => __( 'What a real customer said about you.', 'terra-firma' ) ) );
		$r->add_control( 'name', array( 'label' => __( 'Name', 'terra-firma' ), 'type' => CM::TEXT, 'default' => __( 'Customer name', 'terra-firma' ) ) );
		$r->add_control( 'role', array( 'label' => __( 'Role or company', 'terra-firma' ), 'type' => CM::TEXT, 'default' => '' ) );
		$r->add_control( 'photo', array( 'label' => __( 'Photo', 'terra-firma' ), 'type' => CM::MEDIA, 'default' => array( 'url' => '' ) ) );
		$r->add_control( 'rating', array( 'label' => __( 'Stars (0 for none)', 'terra-firma' ), 'type' => CM::NUMBER, 'min' => 0, 'max' => 5, 'step' => 0.5, 'default' => 5 ) );
		$this->add_control(
			'items',
			array(
				'type'        => CM::REPEATER,
				'fields'      => $r->get_controls(),
				'title_field' => '{{{ name }}}',
				'default'     => array(
					array( 'name' => 'Sam Rivera', 'role' => __( 'Owner, Rivera Bakery', 'terra-firma' ), 'quote' => __( 'Our site has never been faster, and support answers the same day.', 'terra-firma' ) ),
					array( 'name' => 'Priya Shah', 'role' => __( 'Marketing lead', 'terra-firma' ), 'quote' => __( 'Setting it up took minutes. Everything just works.', 'terra-firma' ) ),
					array( 'name' => 'Lee Moreno', 'role' => __( 'Freelance designer', 'terra-firma' ), 'quote' => __( 'I install it on every client site now.', 'terra-firma' ) ),
					array( 'name' => 'Ana Costa', 'role' => __( 'Shop owner', 'terra-firma' ), 'quote' => __( 'Sales went up after the speed fixes.', 'terra-firma' ) ),
				),
			)
		);
		$this->select( 'layout', __( 'Card style', 'terra-firma' ), array( 'card' => __( 'Card', 'terra-firma' ), 'plain' => __( 'Plain', 'terra-firma' ), 'bubble' => __( 'Speech bubble', 'terra-firma' ) ), 'card' );
		$this->align_ctl( 'align', '{{WRAPPER}} .tf-ts', 'left', 'text-align', true );
		$this->end();
		$this->carousel_controls( 3 );

		$this->section( 's_card', __( 'Cards', 'terra-firma' ), 'style' );
		$this->box( 'card', '{{WRAPPER}} .tf-ts-quote' );
		$this->color( 'star_color', __( 'Star color', 'terra-firma' ), '{{WRAPPER}} .tf-tq-stars', '--tf-star' );
		$this->color( 'q_color', __( 'Quote color', 'terra-firma' ), '{{WRAPPER}} .tf-ts-text' );
		$this->typo( 'q_typo', '{{WRAPPER}} .tf-ts-text', __( 'Quote typography', 'terra-firma' ) );
		$this->color( 'n_color', __( 'Name color', 'terra-firma' ), '{{WRAPPER}} .tf-ts-name' );
		$this->typo( 'n_typo', '{{WRAPPER}} .tf-ts-name', __( 'Name typography', 'terra-firma' ) );
		$this->end();
	}

	protected function render() {
		$s     = $this->s();
		$items = array_values( (array) $s['items'] );
		$n     = count( $items );
		echo $this->carousel_open( $s, __( 'Testimonials', 'terra-firma' ), 'slide', 'tf-ts-' . ( in_array( $s['layout'], array( 'card', 'plain', 'bubble' ), true ) ? $s['layout'] : 'card' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
		foreach ( $items as $i => $it ) {
			echo self::carousel_slide_open( $i, $n ); // phpcs:ignore WordPress.Security.EscapeOutput
			echo '<figure class="tf-ts"><blockquote class="tf-ts-quote">' . self::stars( $it['rating'] ?? 0 ) . '<div class="tf-ts-text">' . wp_kses_post( nl2br( (string) ( $it['quote'] ?? '' ) ) ) . '</div></blockquote>'; // phpcs:ignore WordPress.Security.EscapeOutput
			echo '<figcaption class="tf-ts-who">';
			$img = self::image( $it['photo'] ?? array(), 'thumbnail' );
			if ( $img ) {
				echo '<span class="tf-ts-photo">' . $img . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '<span class="tf-ts-id"><cite class="tf-ts-name">' . esc_html( $it['name'] ?? '' ) . '</cite>' . ( ! empty( $it['role'] ) ? '<span class="tf-ts-role">' . esc_html( $it['role'] ) . '</span>' : '' ) . '</span></figcaption></figure></div>';
		}
		echo self::carousel_close( $s ); // phpcs:ignore WordPress.Security.EscapeOutput
	}
}

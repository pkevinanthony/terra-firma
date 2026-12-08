<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;
use Elementor\Repeater;

class TF_El_Team_Carousel extends TF_El_Widget {

	const ID = 'team-carousel';

	protected $scripts = array( 'tf-el-carousel' );
	protected $styles  = array( 'tf-el-carousel' );

	public function get_icon() {
		return 'eicon-person';
	}

	public function get_keywords() {
		return array( 'team', 'carousel', 'slider', 'staff', 'people' );
	}

	/** Small built-in icons so no icon font is needed. */
	private static function social_svg( $k ) {
		$p = array(
			'linkedin' => 'M4.98 3.5a2.5 2.5 0 1 1 0 5 2.5 2.5 0 0 1 0-5zM3 9h4v12H3zM9 9h3.8v1.7h.05c.53-1 1.83-2.05 3.77-2.05C20.6 8.65 21 11.3 21 14.7V21h-4v-5.6c0-1.34-.03-3.06-1.87-3.06-1.87 0-2.15 1.46-2.15 2.96V21H9z',
			'x'        => 'M17.7 3h3.3l-7.2 8.2L22 21h-6.6l-5.2-6.8L4.3 21H1l7.7-8.8L1 3h6.8l4.7 6.2zM16.6 19h1.8L7.5 4.9H5.5z',
			'email'    => 'M20 4H4a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2zm0 4-8 5-8-5V6l8 5 8-5z',
			'website'  => 'M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20zm6.9 6h-3a15.7 15.7 0 0 0-1.4-3.6A8 8 0 0 1 18.9 8zM12 4a14 14 0 0 1 1.9 4h-3.8A14 14 0 0 1 12 4zM4.3 14a8 8 0 0 1 0-4h3.4a16.5 16.5 0 0 0 0 4zm.8 2h3a15.7 15.7 0 0 0 1.4 3.6A8 8 0 0 1 5.1 16zm3-8h-3a8 8 0 0 1 4.3-3.6A15.7 15.7 0 0 0 8.1 8zM12 20a14 14 0 0 1-1.9-4h3.8A14 14 0 0 1 12 20zm2.3-6H9.7a14.7 14.7 0 0 1 0-4h4.6a14.7 14.7 0 0 1 0 4zm.3 5.6a15.7 15.7 0 0 0 1.4-3.6h3a8 8 0 0 1-4.4 3.6zM16.3 14a16.5 16.5 0 0 0 0-4h3.4a8 8 0 0 1 0 4z',
		);
		return '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="' . $p[ $k ] . '"/></svg>';
	}

	protected function register_controls() {
		$this->section( 'c_items', __( 'People', 'terra-firma' ) );
		$r = new Repeater();
		$r->add_control( 'photo', array( 'label' => __( 'Photo', 'terra-firma' ), 'type' => CM::MEDIA, 'default' => array( 'url' => '' ) ) );
		$r->add_control( 'name', array( 'label' => __( 'Name', 'terra-firma' ), 'type' => CM::TEXT, 'default' => __( 'Name', 'terra-firma' ) ) );
		$r->add_control( 'role', array( 'label' => __( 'Role', 'terra-firma' ), 'type' => CM::TEXT, 'default' => __( 'Role', 'terra-firma' ) ) );
		$r->add_control( 'bio', array( 'label' => __( 'Short bio', 'terra-firma' ), 'type' => CM::TEXTAREA, 'default' => '' ) );
		$r->add_control( 'link', array( 'label' => __( 'Profile page', 'terra-firma' ), 'type' => CM::URL ) );
		$r->add_control( 'linkedin', array( 'label' => 'LinkedIn', 'type' => CM::TEXT, 'default' => '', 'placeholder' => 'https://linkedin.com/in/…' ) );
		$r->add_control( 'x', array( 'label' => 'X', 'type' => CM::TEXT, 'default' => '' ) );
		$r->add_control( 'email', array( 'label' => __( 'Email', 'terra-firma' ), 'type' => CM::TEXT, 'default' => '' ) );
		$r->add_control( 'website', array( 'label' => __( 'Website', 'terra-firma' ), 'type' => CM::TEXT, 'default' => '' ) );
		$this->add_control(
			'items',
			array(
				'type'        => CM::REPEATER,
				'fields'      => $r->get_controls(),
				'title_field' => '{{{ name }}}',
				'default'     => array(
					array( 'name' => 'Jordan Lee', 'role' => __( 'Founder', 'terra-firma' ) ),
					array( 'name' => 'Casey Park', 'role' => __( 'Lead developer', 'terra-firma' ) ),
					array( 'name' => 'Riley Adams', 'role' => __( 'Designer', 'terra-firma' ) ),
					array( 'name' => 'Morgan Diaz', 'role' => __( 'Support', 'terra-firma' ) ),
				),
			)
		);
		$this->select( 'photo_shape', __( 'Photo shape', 'terra-firma' ), array( 'square' => __( 'As uploaded', 'terra-firma' ), 'rounded' => __( 'Rounded', 'terra-firma' ), 'circle' => __( 'Circle', 'terra-firma' ) ), 'rounded' );
		$this->align_ctl( 'align', '{{WRAPPER}} .tf-tc-body', 'center', 'text-align', true );
		$this->end();
		$this->carousel_controls( 3 );

		$this->section( 's_card', __( 'Cards', 'terra-firma' ), 'style' );
		$this->box( 'card', '{{WRAPPER}} .tf-tc' );
		$this->color( 'name_color', __( 'Name color', 'terra-firma' ), '{{WRAPPER}} .tf-tc-name, {{WRAPPER}} .tf-tc-name a' );
		$this->typo( 'name_typo', '{{WRAPPER}} .tf-tc-name', __( 'Name typography', 'terra-firma' ) );
		$this->color( 'role_color', __( 'Role color', 'terra-firma' ), '{{WRAPPER}} .tf-tc-role' );
		$this->color( 'soc_color', __( 'Social icon color', 'terra-firma' ), '{{WRAPPER}} .tf-tc-social a' );
		$this->end();
	}

	protected function render() {
		$s     = $this->s();
		$items = array_values( (array) $s['items'] );
		$n     = count( $items );
		echo $this->carousel_open( $s, __( 'Team', 'terra-firma' ), 'slide', 'tf-tc-shape-' . esc_attr( $s['photo_shape'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput
		foreach ( $items as $i => $it ) {
			echo self::carousel_slide_open( $i, $n ) . '<div class="tf-tc">'; // phpcs:ignore WordPress.Security.EscapeOutput
			$img = self::image( $it['photo'] ?? array(), 'medium_large' );
			if ( $img ) {
				echo '<div class="tf-tc-photo">' . $img . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			$name = esc_html( $it['name'] ?? '' );
			if ( ! empty( $it['link']['url'] ) ) {
				$name = $this->a_open( 'l' . $i, $it['link'] ) . $name . '</a>';
			}
			echo '<div class="tf-tc-body"><h3 class="tf-tc-name">' . $name . '</h3>'; // phpcs:ignore WordPress.Security.EscapeOutput
			if ( ! empty( $it['role'] ) ) {
				echo '<div class="tf-tc-role">' . esc_html( $it['role'] ) . '</div>';
			}
			if ( ! empty( $it['bio'] ) ) {
				echo '<div class="tf-tc-bio">' . esc_html( $it['bio'] ) . '</div>';
			}
			$soc = '';
			foreach ( array( 'linkedin' => 'LinkedIn', 'x' => 'X', 'email' => __( 'Email', 'terra-firma' ), 'website' => __( 'Website', 'terra-firma' ) ) as $k => $label ) {
				$v = trim( (string) ( $it[ $k ] ?? '' ) );
				if ( '' === $v ) {
					continue;
				}
				$url  = 'email' === $k ? ( is_email( $v ) ? 'mailto:' . antispambot( $v ) : '' ) : esc_url( $v );
				$soc .= $url ? '<li><a href="' . esc_attr( $url ) . '"' . ( 'email' === $k ? '' : ' target="_blank" rel="noopener"' ) . ' aria-label="' . esc_attr( $label . ' – ' . ( $it['name'] ?? '' ) ) . '">' . self::social_svg( $k ) . '</a></li>' : '';
			}
			if ( $soc ) {
				echo '<ul class="tf-tc-social">' . $soc . '</ul>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '</div></div></div>';
		}
		echo self::carousel_close( $s ); // phpcs:ignore WordPress.Security.EscapeOutput
	}
}

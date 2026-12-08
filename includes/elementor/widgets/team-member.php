<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;
use Elementor\Repeater;

class TF_El_Team_Member extends TF_El_Widget {

	const ID = 'team-member';

	public function get_icon() {
		return 'eicon-person';
	}

	public function get_keywords() {
		return array( 'team', 'member', 'person', 'staff', 'profile', 'bio' );
	}

	protected function register_controls() {
		$this->section( 'c_person', __( 'Person', 'terra-firma' ) );
		$this->media( 'photo', __( 'Photo', 'terra-firma' ) );
		$this->text( 'name', __( 'Name', 'terra-firma' ), __( 'Jordan Lee', 'terra-firma' ) );
		$this->text( 'role', __( 'Role', 'terra-firma' ), __( 'Founder', 'terra-firma' ) );
		$this->textarea( 'bio', __( 'Short bio', 'terra-firma' ), __( 'A sentence or two about what they do and why they love it.', 'terra-firma' ) );
		$this->link( 'link', __( 'Profile page (optional)', 'terra-firma' ) );
		$this->select( 'layout', __( 'Layout', 'terra-firma' ), array( 'card' => __( 'Card', 'terra-firma' ), 'overlay' => __( 'Details over photo on hover', 'terra-firma' ), 'side' => __( 'Photo beside text', 'terra-firma' ) ), 'card' );
		$this->select( 'photo_shape', __( 'Photo shape', 'terra-firma' ), array( 'square' => __( 'As uploaded', 'terra-firma' ), 'circle' => __( 'Circle', 'terra-firma' ), 'rounded' => __( 'Rounded', 'terra-firma' ) ), 'square', array( 'condition' => array( 'layout!' => 'overlay' ) ) );
		$this->align_ctl( 'align', '{{WRAPPER}} .tf-tm-body', 'center', 'text-align', true );
		$this->end();

		$this->section( 'c_social', __( 'Social links', 'terra-firma' ) );
		$r = new Repeater();
		$r->add_control( 'icon', array( 'label' => __( 'Icon', 'terra-firma' ), 'type' => CM::ICONS, 'default' => array( 'value' => 'fab fa-linkedin-in', 'library' => 'fa-brands' ) ) );
		$r->add_control( 'label', array( 'label' => __( 'Name (for screen readers)', 'terra-firma' ), 'type' => CM::TEXT, 'default' => 'LinkedIn' ) );
		$r->add_control( 'link', array( 'label' => __( 'Link', 'terra-firma' ), 'type' => CM::URL, 'default' => array( 'url' => '#' ) ) );
		$this->add_control( 'social', array( 'type' => CM::REPEATER, 'fields' => $r->get_controls(), 'title_field' => '{{{ label }}}', 'default' => array( array( 'label' => 'LinkedIn' ) ) ) );
		$this->end();

		$this->section( 's_card', __( 'Card', 'terra-firma' ), 'style' );
		$this->box( 'card', '{{WRAPPER}} .tf-tm' );
		$this->slider( 'photo_w', __( 'Photo width', 'terra-firma' ), '{{WRAPPER}} .tf-tm-photo', 'width', null, array( 'px' => array( 'min' => 40, 'max' => 600 ), '%' => array( 'min' => 10, 'max' => 100 ) ), array( '%', 'px' ) );
		$this->color( 'overlay_bg', __( 'Overlay color', 'terra-firma' ), '{{WRAPPER}} .tf-tm-overlay .tf-tm-body', 'background-color' );
		$this->end();

		$this->section( 's_text', __( 'Text', 'terra-firma' ), 'style' );
		$this->color( 'name_color', __( 'Name color', 'terra-firma' ), '{{WRAPPER}} .tf-tm-name, {{WRAPPER}} .tf-tm-name a' );
		$this->typo( 'name_typo', '{{WRAPPER}} .tf-tm-name', __( 'Name typography', 'terra-firma' ) );
		$this->color( 'role_color', __( 'Role color', 'terra-firma' ), '{{WRAPPER}} .tf-tm-role' );
		$this->typo( 'role_typo', '{{WRAPPER}} .tf-tm-role', __( 'Role typography', 'terra-firma' ) );
		$this->color( 'bio_color', __( 'Bio color', 'terra-firma' ), '{{WRAPPER}} .tf-tm-bio' );
		$this->typo( 'bio_typo', '{{WRAPPER}} .tf-tm-bio', __( 'Bio typography', 'terra-firma' ) );
		$this->end();

		$this->section( 's_social', __( 'Social icons', 'terra-firma' ), 'style' );
		$this->color( 'soc_color', __( 'Color', 'terra-firma' ), '{{WRAPPER}} .tf-tm-social a' );
		$this->color( 'soc_bg', __( 'Background', 'terra-firma' ), '{{WRAPPER}} .tf-tm-social a', 'background-color' );
		$this->color( 'soc_hcolor', __( 'Hover color', 'terra-firma' ), '{{WRAPPER}} .tf-tm-social a:hover, {{WRAPPER}} .tf-tm-social a:focus-visible' );
		$this->color( 'soc_hbg', __( 'Hover background', 'terra-firma' ), '{{WRAPPER}} .tf-tm-social a:hover, {{WRAPPER}} .tf-tm-social a:focus-visible', 'background-color' );
		$this->slider( 'soc_size', __( 'Size', 'terra-firma' ), '{{WRAPPER}} .tf-tm-social a', '--tf-tm-soc', 34, array( 'px' => array( 'min' => 20, 'max' => 80 ) ) );
		$this->end();
	}

	protected function render() {
		$s      = $this->s();
		$layout = in_array( $s['layout'], array( 'card', 'overlay', 'side' ), true ) ? $s['layout'] : 'card';
		$name   = esc_html( $s['name'] );
		if ( ! empty( $s['link']['url'] ) ) {
			$name = $this->a_open( 'link', $s['link'] ) . $name . '</a>';
		}
		echo '<div class="tf-tm tf-tm-' . esc_attr( $layout ) . ' tf-tm-shape-' . esc_attr( $s['photo_shape'] ?? 'square' ) . '">';
		$img = self::image( $s['photo'], 'medium_large' );
		if ( $img ) {
			echo '<div class="tf-tm-photo">' . $img . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '<div class="tf-tm-body">';
		if ( '' !== (string) $s['name'] ) {
			echo '<h3 class="tf-tm-name">' . $name . '</h3>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		if ( '' !== (string) $s['role'] ) {
			echo '<div class="tf-tm-role">' . esc_html( $s['role'] ) . '</div>';
		}
		if ( '' !== (string) $s['bio'] ) {
			echo '<div class="tf-tm-bio">' . wp_kses_post( nl2br( $s['bio'] ) ) . '</div>';
		}
		$social = array_filter( (array) $s['social'], function ( $x ) { return ! empty( $x['link']['url'] ); } );
		if ( $social ) {
			echo '<ul class="tf-tm-social">';
			foreach ( $social as $i => $x ) {
				$this->add_render_attribute( 's' . $i, 'aria-label', sprintf( /* translators: 1: network 2: person */ __( '%1$s – %2$s', 'terra-firma' ), $x['label'] ?? '', $s['name'] ) );
				echo '<li>' . $this->a_open( 's' . $i, $x['link'] ); // phpcs:ignore WordPress.Security.EscapeOutput
				self::icon( $x['icon'] ?? array() );
				echo '</a></li>';
			}
			echo '</ul>';
		}
		echo '</div></div>';
	}
}

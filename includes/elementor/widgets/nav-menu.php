<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;

class TF_El_Nav_Menu extends TF_El_Widget {

	const ID = 'nav-menu';

	protected $scripts = array( 'tf-el-menu' );

	public function get_icon() {
		return 'eicon-nav-menu';
	}

	public function get_keywords() {
		return array( 'menu', 'nav', 'navigation', 'header', 'dropdown', 'burger', 'mobile' );
	}

	protected function register_controls() {
		$menus = array( '' => __( '— Choose a menu —', 'terra-firma' ) );
		foreach ( wp_get_nav_menus() as $m ) {
			$menus[ (string) $m->term_id ] = $m->name;
		}
		$this->section( 'c_menu', __( 'Menu', 'terra-firma' ) );
		$this->select( 'menu', __( 'Menu', 'terra-firma' ), $menus, count( $menus ) > 1 ? (string) array_keys( $menus )[1] : '', array( 'description' => __( 'Menus are edited under Appearance › Menus.', 'terra-firma' ) ) );
		$this->select( 'layout', __( 'Layout', 'terra-firma' ), array( 'horizontal' => __( 'Across', 'terra-firma' ), 'vertical' => __( 'Down', 'terra-firma' ) ), 'horizontal' );
		$this->add_responsive_control( 'align', array( 'label' => __( 'Alignment', 'terra-firma' ), 'type' => CM::CHOOSE, 'options' => array( 'flex-start' => array( 'title' => __( 'Left', 'terra-firma' ), 'icon' => 'eicon-h-align-left' ), 'center' => array( 'title' => __( 'Center', 'terra-firma' ), 'icon' => 'eicon-h-align-center' ), 'flex-end' => array( 'title' => __( 'Right', 'terra-firma' ), 'icon' => 'eicon-h-align-right' ), 'space-between' => array( 'title' => __( 'Spread out', 'terra-firma' ), 'icon' => 'eicon-h-align-stretch' ) ), 'default' => 'flex-start', 'selectors' => array( '{{WRAPPER}} .tf-nm:not(.is-mobile) > .tf-nm-list' => 'justify-content: {{VALUE}};' ) ) );
		$this->select( 'submenu', __( 'Open sub-menus on', 'terra-firma' ), array( 'hover' => __( 'Hover or click', 'terra-firma' ), 'click' => __( 'Click only', 'terra-firma' ) ), 'hover' );
		$this->select( 'bp', __( 'Switch to a menu button below', 'terra-firma' ), array( '1024' => __( 'Tablet width', 'terra-firma' ), '767' => __( 'Phone width', 'terra-firma' ), '0' => __( 'Never', 'terra-firma' ) ), '1024' );
		$this->text( 'toggle_label', __( 'Menu button text', 'terra-firma' ), __( 'Menu', 'terra-firma' ) );
		$this->select( 'mobile_style', __( 'Menu on small screens', 'terra-firma' ), array( 'drop' => __( 'Drops down below', 'terra-firma' ), 'panel' => __( 'Slides in from the side', 'terra-firma' ) ), 'drop' );
		$this->end();
		$this->style_controls();
	}

	protected function style_controls() {
		$this->section( 's_items', __( 'Menu items', 'terra-firma' ), 'style' );
		$this->typo( 'item_typo', '{{WRAPPER}} .tf-nm-list > li > a, {{WRAPPER}} .tf-nm-list > li > .tf-nm-top', __( 'Typography', 'terra-firma' ) );
		$this->color( 'item_color', __( 'Text color', 'terra-firma' ), '{{WRAPPER}} .tf-nm', '--tf-nm-fg' );
		$this->color( 'item_hover', __( 'Hover and current color', 'terra-firma' ), '{{WRAPPER}} .tf-nm', '--tf-nm-accent' );
		$this->select( 'pointer', __( 'Hover mark', 'terra-firma' ), array( 'underline' => __( 'Underline', 'terra-firma' ), 'pill' => __( 'Pill background', 'terra-firma' ), 'none' => __( 'None', 'terra-firma' ) ), 'underline' );
		$this->slider( 'gap', __( 'Space between items', 'terra-firma' ), '{{WRAPPER}} .tf-nm', '--tf-nm-gap', array( 'size' => 6, 'unit' => 'px' ), array( 'px' => array( 'min' => 0, 'max' => 60 ) ) );
		$this->end();
		$this->section( 's_drop', __( 'Drop-downs', 'terra-firma' ), 'style' );
		$this->color( 'drop_bg', __( 'Background', 'terra-firma' ), '{{WRAPPER}} .tf-nm', '--tf-nm-drop' );
		$this->color( 'drop_fg', __( 'Text color', 'terra-firma' ), '{{WRAPPER}} .tf-nm', '--tf-nm-drop-fg' );
		$this->typo( 'drop_typo', '{{WRAPPER}} .tf-nm .sub-menu a', __( 'Typography', 'terra-firma' ) );
		$this->end();
	}

	/** The burger button and the classes shared with the mega menu. */
	protected function open_nav( $s, $label, $extra = '' ) {
		$uid = 'tf-nm-' . $this->get_id();
		$cfg = array( 'bp' => (int) $s['bp'], 'hover' => 'hover' === $s['submenu'], 'open' => __( 'Open sub-menu', 'terra-firma' ), 'close' => __( 'Close sub-menu', 'terra-firma' ) );
		echo '<nav class="tf-nm tf-nm-' . esc_attr( 'vertical' === ( $s['layout'] ?? '' ) ? 'vertical' : 'horizontal' ) . ' tf-nm-ptr-' . esc_attr( in_array( $s['pointer'], array( 'pill', 'none' ), true ) ? $s['pointer'] : 'underline' ) . ' tf-nm-m-' . esc_attr( 'panel' === $s['mobile_style'] ? 'panel' : 'drop' ) . ( $extra ? ' ' . esc_attr( $extra ) : '' ) . '" aria-label="' . esc_attr( $label ) . '" data-tf-menu="' . esc_attr( wp_json_encode( $cfg ) ) . '">';
		echo '<button type="button" class="tf-nm-burger" aria-expanded="false" aria-controls="' . esc_attr( $uid ) . '" hidden><span class="tf-nm-bars" aria-hidden="true"><i></i><i></i><i></i></span><span class="tf-nm-burger-text">' . esc_html( $s['toggle_label'] ) . '</span></button>';
		return $uid;
	}

	protected function render() {
		$s = $this->s();
		if ( empty( $s['menu'] ) ) {
			if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
				echo '<p class="tf-el-empty">' . esc_html__( 'Choose a menu, or make one under Appearance › Menus.', 'terra-firma' ) . '</p>';
			}
			return;
		}
		$menu = wp_get_nav_menu_object( (int) $s['menu'] );
		$uid  = $this->open_nav( $s, $menu ? $menu->name : __( 'Menu', 'terra-firma' ) );
		$html = wp_nav_menu(
			array(
				'menu'        => (int) $s['menu'],
				'container'   => false,
				'menu_class'  => 'tf-nm-list',
				'menu_id'     => $uid,
				'echo'        => false,
				'fallback_cb' => false,
				'depth'       => 4,
			)
		);
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput -- Core menu markup.
		echo '</nav>';
	}
}

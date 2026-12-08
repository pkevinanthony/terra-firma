<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;

class TF_El_Offcanvas extends TF_El_Widget {

	const ID = 'offcanvas';

	protected $scripts = array( 'tf-el-dialog' );

	public function get_style_depends() {
		return array( 'tf-el-popup', 'tf-el-offcanvas' );
	}

	public function get_icon() {
		return 'eicon-sidebar';
	}

	public function get_keywords() {
		return array( 'offcanvas', 'off-canvas', 'sidebar', 'drawer', 'menu', 'panel' );
	}

	protected function register_controls() {
		$this->section( 'c_trigger', __( 'Button', 'terra-firma' ) );
		$this->text( 'trigger_text', __( 'Button text', 'terra-firma' ), __( 'Menu', 'terra-firma' ) );
		$this->icon_ctl( 'trigger_icon', __( 'Icon', 'terra-firma' ), 'fas fa-bars' );
		$this->toggle( 'icon_only', __( 'Show only the icon', 'terra-firma' ), '' );
		$this->align_ctl( 'align', '{{WRAPPER}} .tf-oc-trigger-wrap', 'left' );
		$this->end();

		$menus = array( '' => __( '— Choose a menu —', 'terra-firma' ) );
		foreach ( wp_get_nav_menus() as $m ) {
			$menus[ (string) $m->term_id ] = $m->name;
		}
		$this->section( 'c_panel', __( 'Panel', 'terra-firma' ) );
		$this->text( 'title', __( 'Panel title', 'terra-firma' ), __( 'Menu', 'terra-firma' ) );
		$this->select( 'type', __( 'Content', 'terra-firma' ), array( 'menu' => __( 'A WordPress menu', 'terra-firma' ), 'text' => __( 'Text', 'terra-firma' ), 'template' => __( 'A saved template', 'terra-firma' ) ), 'menu' );
		$this->select( 'menu', __( 'Menu', 'terra-firma' ), $menus, '', array( 'condition' => array( 'type' => 'menu' ) ) );
		$this->editor( 'text', __( 'Text', 'terra-firma' ), __( 'Anything you like.', 'terra-firma' ), array( 'condition' => array( 'type' => 'text' ) ) );
		$this->add_control( 'template', array( 'label' => __( 'Template', 'terra-firma' ), 'type' => CM::SELECT, 'options' => self::templates(), 'default' => '', 'condition' => array( 'type' => 'template' ) ) );
		$this->select( 'side', __( 'Slides in from', 'terra-firma' ), array( 'right' => __( 'Right', 'terra-firma' ), 'left' => __( 'Left', 'terra-firma' ), 'top' => __( 'Top', 'terra-firma' ), 'bottom' => __( 'Bottom', 'terra-firma' ) ), 'right' );
		$this->end();

		$this->section( 's_trigger', __( 'Button', 'terra-firma' ), 'style' );
		$this->button_style( 'btn', '{{WRAPPER}} .tf-oc-btn' );
		$this->end();
		$this->section( 's_panel', __( 'Panel', 'terra-firma' ), 'style' );
		$this->slider( 'width', __( 'Width (left/right)', 'terra-firma' ), '{{WRAPPER}} .tf-oc', '--tf-oc-w', 360, array( 'px' => array( 'min' => 200, 'max' => 900 ) ) );
		$this->color( 'panel_bg', __( 'Background', 'terra-firma' ), '{{WRAPPER}} .tf-oc', '--tf-oc-bg' );
		$this->color( 'panel_color', __( 'Text color', 'terra-firma' ), '{{WRAPPER}} .tf-oc', '--tf-oc-color' );
		$this->color( 'overlay', __( 'Overlay', 'terra-firma' ), '{{WRAPPER}} .tf-oc', '--tf-pop-overlay' );
		$this->typo( 'menu_typo', '{{WRAPPER}} .tf-oc-menu a', __( 'Menu typography', 'terra-firma' ) );
		$this->end();
	}

	protected function render() {
		$s    = $this->s();
		$id   = 'tf-oc-' . $this->get_id();
		$side = in_array( $s['side'], array( 'right', 'left', 'top', 'bottom' ), true ) ? $s['side'] : 'right';
		echo '<div class="tf-pop-root" data-tf-dialog="' . esc_attr( wp_json_encode( array( 'outside' => true ) ) ) . '"><div class="tf-oc-trigger-wrap"><button type="button" class="tf-oc-btn" data-tf-open aria-haspopup="dialog" aria-controls="' . esc_attr( $id ) . '"' . ( self::on( $s, 'icon_only' ) ? ' aria-label="' . esc_attr( $s['trigger_text'] ) . '"' : '' ) . '>';
		self::icon( $s['trigger_icon'] );
		if ( ! self::on( $s, 'icon_only' ) ) {
			echo '<span>' . esc_html( $s['trigger_text'] ) . '</span>';
		}
		echo '</button></div>';
		echo '<dialog class="tf-pop tf-oc tf-oc-' . esc_attr( $side ) . '" id="' . esc_attr( $id ) . '" aria-labelledby="' . esc_attr( $id . '-t' ) . '"><div class="tf-oc-head"><h2 class="tf-oc-title" id="' . esc_attr( $id . '-t' ) . '">' . esc_html( $s['title'] ) . '</h2><button type="button" class="tf-oc-close" data-tf-close aria-label="' . esc_attr__( 'Close', 'terra-firma' ) . '"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 6.4 17.6 5 12 10.6 6.4 5 5 6.4 10.6 12 5 17.6 6.4 19 12 13.4 17.6 19 19 17.6 13.4 12z"/></svg></button></div><div class="tf-oc-body">';
		if ( 'menu' === $s['type'] ) {
			if ( (int) $s['menu'] ) {
				wp_nav_menu( array( 'menu' => (int) $s['menu'], 'container' => 'nav', 'container_class' => 'tf-oc-menu', 'container_aria_label' => $s['title'], 'depth' => 3, 'fallback_cb' => false ) );
			} else {
				echo '<p>' . esc_html__( 'Choose a menu in the widget settings.', 'terra-firma' ) . '</p>';
			}
		} else {
			echo self::panel_content( $s['type'], $s['text'], $s['template'] ); // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</div></dialog></div>';
	}
}

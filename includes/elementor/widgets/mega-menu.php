<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;
use Elementor\Repeater;

require_once __DIR__ . '/nav-menu.php';

class TF_El_Mega_Menu extends TF_El_Nav_Menu {

	const ID = 'mega-menu';

	protected $styles  = array( 'tf-el-nav-menu' );
	protected $scripts = array( 'tf-el-menu' );

	public function get_style_depends() {
		return $this->styles;
	}

	public function get_icon() {
		return 'eicon-mega-menu';
	}

	public function get_keywords() {
		return array( 'mega menu', 'menu', 'navigation', 'header', 'dropdown', 'panel' );
	}

	protected function register_controls() {
		$this->section( 'c_items', __( 'Menu items', 'terra-firma' ) );
		$r = new Repeater();
		$r->add_control( 'label', array( 'label' => __( 'Label', 'terra-firma' ), 'type' => CM::TEXT, 'default' => __( 'Item', 'terra-firma' ) ) );
		$r->add_control( 'link', array( 'label' => __( 'Link', 'terra-firma' ), 'type' => CM::URL ) );
		$r->add_control( 'panel', array( 'label' => __( 'Drop-down panel', 'terra-firma' ), 'type' => CM::SELECT, 'options' => array( '' => __( 'None', 'terra-firma' ), 'text' => __( 'Text', 'terra-firma' ), 'template' => __( 'Saved template', 'terra-firma' ) ), 'default' => '' ) );
		$r->add_control( 'text', array( 'label' => __( 'Text', 'terra-firma' ), 'type' => CM::WYSIWYG, 'condition' => array( 'panel' => 'text' ) ) );
		$r->add_control( 'template', array( 'label' => __( 'Template', 'terra-firma' ), 'type' => CM::SELECT, 'options' => self::templates(), 'default' => '', 'condition' => array( 'panel' => 'template' ), 'description' => __( 'Design the panel as a saved section under Templates, then pick it here.', 'terra-firma' ) ) );
		$r->add_control( 'width', array( 'label' => __( 'Panel width', 'terra-firma' ), 'type' => CM::SELECT, 'options' => array( 'full' => __( 'Full width of the menu bar', 'terra-firma' ), 'auto' => __( 'Fit the content', 'terra-firma' ) ), 'default' => 'full', 'condition' => array( 'panel!' => '' ) ) );
		$this->add_control(
			'items',
			array(
				'type'        => CM::REPEATER,
				'fields'      => $r->get_controls(),
				'title_field' => '{{{ label }}}',
				'default'     => array(
					array( 'label' => __( 'Products', 'terra-firma' ), 'panel' => 'text', 'text' => '<p><strong>' . __( 'Pick a saved template here to build a full panel.', 'terra-firma' ) . '</strong></p>' ),
					array( 'label' => __( 'Pricing', 'terra-firma' ), 'link' => array( 'url' => '#' ) ),
					array( 'label' => __( 'About', 'terra-firma' ), 'link' => array( 'url' => '#' ) ),
				),
			)
		);
		$this->text( 'nav_label', __( 'Name for screen readers', 'terra-firma' ), __( 'Main', 'terra-firma' ) );
		$this->add_responsive_control( 'align', array( 'label' => __( 'Alignment', 'terra-firma' ), 'type' => CM::CHOOSE, 'options' => array( 'flex-start' => array( 'title' => __( 'Left', 'terra-firma' ), 'icon' => 'eicon-h-align-left' ), 'center' => array( 'title' => __( 'Center', 'terra-firma' ), 'icon' => 'eicon-h-align-center' ), 'flex-end' => array( 'title' => __( 'Right', 'terra-firma' ), 'icon' => 'eicon-h-align-right' ), 'space-between' => array( 'title' => __( 'Spread out', 'terra-firma' ), 'icon' => 'eicon-h-align-stretch' ) ), 'default' => 'flex-start', 'selectors' => array( '{{WRAPPER}} .tf-nm:not(.is-mobile) > .tf-nm-list' => 'justify-content: {{VALUE}};' ) ) );
		$this->select( 'submenu', __( 'Open panels on', 'terra-firma' ), array( 'hover' => __( 'Hover or click', 'terra-firma' ), 'click' => __( 'Click only', 'terra-firma' ) ), 'hover' );
		$this->select( 'bp', __( 'Switch to a menu button below', 'terra-firma' ), array( '1024' => __( 'Tablet width', 'terra-firma' ), '767' => __( 'Phone width', 'terra-firma' ), '0' => __( 'Never', 'terra-firma' ) ), '1024' );
		$this->text( 'toggle_label', __( 'Menu button text', 'terra-firma' ), __( 'Menu', 'terra-firma' ) );
		$this->select( 'mobile_style', __( 'Menu on small screens', 'terra-firma' ), array( 'drop' => __( 'Drops down below', 'terra-firma' ), 'panel' => __( 'Slides in from the side', 'terra-firma' ) ), 'drop' );
		$this->end();
		$this->style_controls();
		$this->section( 's_panel', __( 'Panels', 'terra-firma' ), 'style' );
		$this->box( 'panel', '{{WRAPPER}} .tf-mm-panel' );
		$this->spacing( 'panel_inner', __( 'Padding', 'terra-firma' ), '{{WRAPPER}} .tf-mm-panel' );
		$this->end();
	}

	protected function render() {
		$s   = $this->s();
		$uid = $this->open_nav( $s, (string) $s['nav_label'], 'tf-mm' );
		echo '<ul class="tf-nm-list" id="' . esc_attr( $uid ) . '">';
		foreach ( (array) $s['items'] as $i => $it ) {
			$has = in_array( $it['panel'] ?? '', array( 'text', 'template' ), true );
			$pid = $uid . '-p' . $i;
			echo '<li class="menu-item' . ( $has ? ' menu-item-has-children tf-mm-item tf-mm-' . esc_attr( 'auto' === ( $it['width'] ?? '' ) ? 'auto' : 'full' ) : '' ) . '">';
			$a = $this->a_open( 'm' . $i, $it['link'] ?? array() );
			if ( $a ) {
				echo $a . esc_html( $it['label'] ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput
			} elseif ( $has ) {
				echo '<button type="button" class="tf-nm-top" aria-expanded="false" aria-controls="' . esc_attr( $pid ) . '">' . esc_html( $it['label'] ) . '</button>';
			} else {
				echo '<span class="tf-nm-top">' . esc_html( $it['label'] ) . '</span>';
			}
			if ( $has ) {
				echo '<div class="sub-menu tf-mm-panel" id="' . esc_attr( $pid ) . '">' . self::panel_content( 'template' === $it['panel'] ? 'template' : 'text', $it['text'] ?? '', $it['template'] ?? '' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '</li>';
		}
		echo '</ul></nav>';
	}
}

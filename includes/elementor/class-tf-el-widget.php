<?php
/**
 * Base class for Terra Firma's Elementor widgets: the category, per-widget assets and
 * short helpers for the controls every widget repeats.
 *
 * @package TerraFirma
 */

defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;
use Elementor\Group_Control_Typography;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Group_Control_Background;
use Elementor\Icons_Manager;

abstract class TF_El_Widget extends \Elementor\Widget_Base {

	/** Short id, e.g. "info-box": the widget is "tf-info-box" and its stylesheet "tf-el-info-box". */
	const ID = '';

	/** Script handles this widget needs. */
	protected $scripts = array();

	public function get_name() {
		return 'tf-' . static::ID;
	}

	public function get_title() {
		$w = TF_El::widgets();
		return $w[ static::ID ][1] ?? static::ID;
	}

	public function get_categories() {
		return array( 'terra-firma' );
	}

	public function get_style_depends() {
		return array( 'tf-el-' . static::ID );
	}

	public function get_script_depends() {
		return $this->scripts;
	}

	public function get_keywords() {
		return array( 'terra firma', 'tf' );
	}

	/** Render without a wrapping div of Elementor's when the widget allows it (lighter pages). */
	public function has_widget_inner_wrapper(): bool {
		return false;
	}

	/* ------------------------------------------------------------------ control helpers */

	protected function section( $id, $label, $tab = 'content', $condition = array() ) {
		$tabs = array( 'content' => CM::TAB_CONTENT, 'style' => CM::TAB_STYLE );
		$args = array( 'label' => $label, 'tab' => $tabs[ $tab ] ?? $tab );
		if ( $condition ) {
			$args['condition'] = $condition;
		}
		$this->start_controls_section( $id, $args );
	}

	protected function end() {
		$this->end_controls_section();
	}

	protected function text( $id, $label, $default = '', $extra = array() ) {
		$this->add_control( $id, array_merge( array( 'label' => $label, 'type' => CM::TEXT, 'default' => $default, 'label_block' => true, 'dynamic' => array( 'active' => true ) ), $extra ) );
	}

	protected function textarea( $id, $label, $default = '', $extra = array() ) {
		$this->add_control( $id, array_merge( array( 'label' => $label, 'type' => CM::TEXTAREA, 'default' => $default, 'dynamic' => array( 'active' => true ) ), $extra ) );
	}

	protected function editor( $id, $label, $default = '', $extra = array() ) {
		$this->add_control( $id, array_merge( array( 'label' => $label, 'type' => CM::WYSIWYG, 'default' => $default ), $extra ) );
	}

	protected function link( $id, $label = '', $extra = array() ) {
		$this->add_control( $id, array_merge( array( 'label' => $label ? $label : __( 'Link', 'terra-firma' ), 'type' => CM::URL, 'dynamic' => array( 'active' => true ), 'placeholder' => 'https://' ), $extra ) );
	}

	protected function select( $id, $label, $options, $default, $extra = array() ) {
		$this->add_control( $id, array_merge( array( 'label' => $label, 'type' => CM::SELECT, 'options' => $options, 'default' => $default ), $extra ) );
	}

	protected function toggle( $id, $label, $default = 'yes', $extra = array() ) {
		$this->add_control( $id, array_merge( array( 'label' => $label, 'type' => CM::SWITCHER, 'default' => $default, 'return_value' => 'yes' ), $extra ) );
	}

	protected function number( $id, $label, $default, $extra = array() ) {
		$this->add_control( $id, array_merge( array( 'label' => $label, 'type' => CM::NUMBER, 'default' => $default ), $extra ) );
	}

	protected function icon_ctl( $id, $label, $default = 'fas fa-star', $extra = array() ) {
		$this->add_control( $id, array_merge( array( 'label' => $label, 'type' => CM::ICONS, 'default' => $default ? array( 'value' => $default, 'library' => 'fa-solid' ) : array( 'value' => '', 'library' => '' ) ), $extra ) );
	}

	protected function media( $id, $label, $extra = array() ) {
		$this->add_control( $id, array_merge( array( 'label' => $label, 'type' => CM::MEDIA, 'dynamic' => array( 'active' => true ), 'default' => array( 'url' => '' ) ), $extra ) );
	}

	protected function tag_ctl( $id = 'tag', $default = 'h3', $label = '' ) {
		$this->select( $id, $label ? $label : __( 'HTML tag', 'terra-firma' ), array_combine( array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'div', 'p', 'span' ), array( 'H1', 'H2', 'H3', 'H4', 'H5', 'H6', 'div', 'p', 'span' ) ), $default );
	}

	protected function align_ctl( $id, $selector, $default = '', $prop = 'text-align', $flex = false ) {
		$extra = array();
		if ( $flex ) {
			// Text alignment and the flex alignment of icons, images and buttons move together.
			$extra = array( 'selectors_dictionary' => array( 'left' => 'text-align:left;align-items:flex-start', 'center' => 'text-align:center;align-items:center', 'right' => 'text-align:right;align-items:flex-end' ) );
		}
		$this->add_responsive_control(
			$id,
			$extra + array(
				'label'     => __( 'Alignment', 'terra-firma' ),
				'type'      => CM::CHOOSE,
				'options'   => array(
					'left'   => array( 'title' => __( 'Left', 'terra-firma' ), 'icon' => 'eicon-text-align-left' ),
					'center' => array( 'title' => __( 'Center', 'terra-firma' ), 'icon' => 'eicon-text-align-center' ),
					'right'  => array( 'title' => __( 'Right', 'terra-firma' ), 'icon' => 'eicon-text-align-right' ),
				),
				'default'   => $default,
				'selectors' => array( $selector => $flex ? '{{VALUE}};' : $prop . ': {{VALUE}};' ),
			)
		);
	}

	/** A color control that writes one CSS property (or variable) on a selector. */
	protected function color( $id, $label, $selector, $prop = 'color', $default = '' ) {
		$this->add_control( $id, array( 'label' => $label, 'type' => CM::COLOR, 'default' => $default, 'selectors' => array( $selector => $prop . ': {{VALUE}};' ) ) );
	}

	protected function typo( $id, $selector, $label = '' ) {
		$this->add_group_control( Group_Control_Typography::get_type(), array( 'name' => $id, 'label' => $label ? $label : __( 'Typography', 'terra-firma' ), 'selector' => $selector ) );
	}

	protected function slider( $id, $label, $selector, $prop, $default = null, $range = array( 'px' => array( 'min' => 0, 'max' => 200 ) ), $units = array( 'px' ) ) {
		$args = array(
			'label'      => $label,
			'type'       => CM::SLIDER,
			'size_units' => $units,
			'range'      => $range,
			'selectors'  => array( $selector => $prop . ': {{SIZE}}{{UNIT}};' ),
		);
		if ( null !== $default ) {
			$args['default'] = array( 'size' => $default, 'unit' => $units[0] );
		}
		$this->add_responsive_control( $id, $args );
	}

	protected function spacing( $id, $label, $selector, $prop = 'padding' ) {
		$this->add_responsive_control( $id, array( 'label' => $label, 'type' => CM::DIMENSIONS, 'size_units' => array( 'px', 'em', '%' ), 'selectors' => array( $selector => $prop . ': {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ) ) );
	}

	/** Background, border, radius, shadow and padding for a box. */
	protected function box( $prefix, $selector, $with_bg = true ) {
		if ( $with_bg ) {
			$this->add_group_control( Group_Control_Background::get_type(), array( 'name' => $prefix . '_bg', 'types' => array( 'classic', 'gradient' ), 'selector' => $selector ) );
		}
		$this->add_group_control( Group_Control_Border::get_type(), array( 'name' => $prefix . '_border', 'selector' => $selector ) );
		$this->add_responsive_control( $prefix . '_radius', array( 'label' => __( 'Corner radius', 'terra-firma' ), 'type' => CM::DIMENSIONS, 'size_units' => array( 'px', '%' ), 'selectors' => array( $selector => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ) ) );
		$this->add_group_control( Group_Control_Box_Shadow::get_type(), array( 'name' => $prefix . '_shadow', 'selector' => $selector ) );
		$this->spacing( $prefix . '_pad', __( 'Padding', 'terra-firma' ), $selector );
	}

	/** Normal / hover colors for a button-like element. */
	protected function button_style( $prefix, $selector ) {
		$this->typo( $prefix . '_typo', $selector );
		$this->start_controls_tabs( $prefix . '_tabs' );
		$this->start_controls_tab( $prefix . '_normal', array( 'label' => __( 'Normal', 'terra-firma' ) ) );
		$this->color( $prefix . '_color', __( 'Text color', 'terra-firma' ), $selector );
		$this->color( $prefix . '_bgc', __( 'Background', 'terra-firma' ), $selector, 'background-color' );
		$this->end_controls_tab();
		$this->start_controls_tab( $prefix . '_hover', array( 'label' => __( 'Hover', 'terra-firma' ) ) );
		$this->color( $prefix . '_hcolor', __( 'Text color', 'terra-firma' ), $selector . ':hover,' . $selector . ':focus-visible' );
		$this->color( $prefix . '_hbgc', __( 'Background', 'terra-firma' ), $selector . ':hover,' . $selector . ':focus-visible', 'background-color' );
		$this->color( $prefix . '_hborder', __( 'Border color', 'terra-firma' ), $selector . ':hover,' . $selector . ':focus-visible', 'border-color' );
		$this->end_controls_tab();
		$this->end_controls_tabs();
		$this->add_group_control( Group_Control_Border::get_type(), array( 'name' => $prefix . '_border', 'selector' => $selector, 'separator' => 'before' ) );
		$this->add_responsive_control( $prefix . '_radius', array( 'label' => __( 'Corner radius', 'terra-firma' ), 'type' => CM::DIMENSIONS, 'size_units' => array( 'px', '%' ), 'selectors' => array( $selector => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ) ) );
		$this->spacing( $prefix . '_pad', __( 'Padding', 'terra-firma' ), $selector );
	}

	/* ------------------------------------------------------------------ render helpers */

	protected function s() {
		return $this->get_settings_for_display();
	}

	protected static function on( $s, $key ) {
		return isset( $s[ $key ] ) && 'yes' === $s[ $key ];
	}

	protected static function tag( $tag, $allowed = array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'div', 'p', 'span' ), $fallback = 'div' ) {
		return in_array( $tag, $allowed, true ) ? $tag : $fallback;
	}

	/** Echo an Elementor icon (or nothing). */
	protected static function icon( $icon, $attrs = array( 'aria-hidden' => 'true' ) ) {
		if ( ! empty( $icon['value'] ) ) {
			Icons_Manager::render_icon( $icon, $attrs );
		}
	}

	/** Opening <a …> for a URL control, or '' when it has no address. */
	protected function a_open( $key, $link, $class = '' ) {
		if ( empty( $link['url'] ) ) {
			return '';
		}
		$this->add_link_attributes( $key, $link );
		if ( $class ) {
			$this->add_render_attribute( $key, 'class', $class );
		}
		return '<a ' . $this->get_render_attribute_string( $key ) . '>';
	}

	/** An image from a media control, with its alt text. */
	protected static function image( $media, $size = 'large', $class = '' ) {
		if ( ! empty( $media['id'] ) ) {
			return wp_get_attachment_image( (int) $media['id'], $size, false, $class ? array( 'class' => $class ) : array() );
		}
		if ( ! empty( $media['url'] ) ) {
			return '<img src="' . esc_url( $media['url'] ) . '" alt="' . esc_attr( $media['alt'] ?? '' ) . '"' . ( $class ? ' class="' . esc_attr( $class ) . '"' : '' ) . ' loading="lazy" decoding="async" />';
		}
		return '';
	}

	/** Saved Elementor templates, for widgets that can show one as content. */
	protected static function templates() {
		$out   = array( '' => __( '— Choose a template —', 'terra-firma' ) );
		$posts = get_posts( array( 'post_type' => 'elementor_library', 'posts_per_page' => 200, 'post_status' => 'publish', 'orderby' => 'title', 'order' => 'ASC', 'no_found_rows' => true ) );
		foreach ( $posts as $p ) {
			$out[ (string) $p->ID ] = $p->post_title ? $p->post_title : '#' . $p->ID;
		}
		return $out;
	}

	/** Content of one panel: text from the editor, or a saved template. */
	protected static function panel_content( $type, $text, $template ) {
		if ( 'template' === $type && (int) $template ) {
			static $depth = 0;
			if ( $depth > 2 || get_the_ID() === (int) $template ) {
				return ''; // A template that contains itself would never stop.
			}
			$depth++;
			$html = \Elementor\Plugin::$instance->frontend->get_builder_content_for_display( (int) $template, true );
			$depth--;
			return $html;
		}
		return wp_kses_post( wpautop( (string) $text ) );
	}

	/** Controls for a panel whose content is text or a saved template (inside a repeater or not). */
	protected static function content_source_fields( $prefix = '' ) {
		return array(
			array(
				'name'    => $prefix . 'source',
				'label'   => __( 'Content', 'terra-firma' ),
				'type'    => CM::SELECT,
				'options' => array( 'text' => __( 'Text', 'terra-firma' ), 'template' => __( 'Saved template', 'terra-firma' ) ),
				'default' => 'text',
			),
			array(
				'name'      => $prefix . 'content',
				'label'     => __( 'Text', 'terra-firma' ),
				'type'      => CM::WYSIWYG,
				'default'   => __( 'Write something helpful here.', 'terra-firma' ),
				'condition' => array( $prefix . 'source' => 'text' ),
			),
			array(
				'name'      => $prefix . 'template',
				'label'     => __( 'Template', 'terra-firma' ),
				'type'      => CM::SELECT,
				'options'   => self::templates(),
				'default'   => '',
				'condition' => array( $prefix . 'source' => 'template' ),
			),
		);
	}
}

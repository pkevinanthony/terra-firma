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

	/** Shared stylesheets this widget needs besides its own. */
	protected $styles = array();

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
		return array_merge( $this->styles, array( 'tf-el-' . static::ID ) );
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
			$args['default'] = is_array( $default ) ? $default + array( 'unit' => $units[0] ) : array( 'size' => $default, 'unit' => $units[0] );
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

	/* ------------------------------------------------------------------ carousels */

	/** Slider settings shared by every carousel widget. */
	protected function carousel_controls( $per_view = 3, $coverflow = false ) {
		$this->section( 'c_carousel', __( 'Slider settings', 'terra-firma' ) );
		if ( ! $coverflow ) {
			$this->add_responsive_control( 'per_view', array( 'label' => __( 'Slides in view', 'terra-firma' ), 'type' => CM::NUMBER, 'min' => 1, 'max' => 8, 'default' => $per_view, 'tablet_default' => min( 2, $per_view ), 'mobile_default' => 1, 'selectors' => array( '{{WRAPPER}} .tf-car' => '--tf-car-pv: {{VALUE}};' ) ) );
			$this->slider( 'car_gap', __( 'Space between slides', 'terra-firma' ), '{{WRAPPER}} .tf-car', '--tf-car-gap', 24, array( 'px' => array( 'min' => 0, 'max' => 80 ) ) );
		}
		$this->toggle( 'autoplay', __( 'Play automatically', 'terra-firma' ), '' );
		$this->number( 'autoplay_speed', __( 'Seconds per slide', 'terra-firma' ), 5, array( 'min' => 1, 'max' => 30, 'step' => 0.5, 'condition' => array( 'autoplay' => 'yes' ) ) );
		$this->toggle( 'loop', __( 'Go back to the start after the last slide', 'terra-firma' ) );
		$this->toggle( 'arrows', __( 'Arrows', 'terra-firma' ) );
		$this->toggle( 'dots', __( 'Dots', 'terra-firma' ) );
		$this->end();

		$this->section( 's_carousel', __( 'Arrows & dots', 'terra-firma' ), 'style' );
		$this->color( 'arrow_color', __( 'Arrow color', 'terra-firma' ), '{{WRAPPER}} .tf-car', '--tf-car-arrow' );
		$this->color( 'arrow_bg', __( 'Arrow background', 'terra-firma' ), '{{WRAPPER}} .tf-car', '--tf-car-arrow-bg' );
		$this->color( 'dot_color', __( 'Dot color', 'terra-firma' ), '{{WRAPPER}} .tf-car', '--tf-car-dot' );
		$this->color( 'dot_active', __( 'Active dot color', 'terra-firma' ), '{{WRAPPER}} .tf-car', '--tf-car-dot-on' );
		$this->end();
	}

	/** Opening markup of a carousel; slides go in between, then carousel_close(). */
	protected function carousel_open( $s, $label, $effect = 'slide', $class = '' ) {
		$cfg = array(
			'effect'   => $effect,
			'autoplay' => self::on( $s, 'autoplay' ) ? max( 1, (float) ( $s['autoplay_speed'] ?? 5 ) ) * 1000 : 0,
			'loop'     => self::on( $s, 'loop' ),
		);
		if ( 'coverflow' === $effect && self::on( $s, 'start_mid' ) ) {
			$cfg['start'] = 'mid';
		}
		return '<div class="tf-car tf-car-' . esc_attr( $effect ) . ( $class ? ' ' . esc_attr( $class ) : '' ) . '" data-tf-carousel="' . esc_attr( wp_json_encode( $cfg ) ) . '" role="region" aria-roledescription="' . esc_attr__( 'carousel', 'terra-firma' ) . '" aria-label="' . esc_attr( $label ) . '"><div class="tf-car-track" tabindex="0">';
	}

	protected static function carousel_slide_open( $i, $n, $class = '' ) {
		/* translators: 1: slide number 2: total */
		return '<div class="tf-car-slide' . ( $class ? ' ' . esc_attr( $class ) : '' ) . '" role="group" aria-roledescription="' . esc_attr__( 'slide', 'terra-firma' ) . '" aria-label="' . esc_attr( sprintf( __( '%1$d of %2$d', 'terra-firma' ), $i + 1, $n ) ) . '">';
	}

	protected static function carousel_close( $s ) {
		$o = '</div>';
		if ( self::on( $s, 'arrows' ) ) {
			$o .= '<button type="button" class="tf-car-prev" aria-label="' . esc_attr__( 'Previous slide', 'terra-firma' ) . '"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15.4 7.4 14 6l-6 6 6 6 1.4-1.4L10.8 12z"/></svg></button>';
			$o .= '<button type="button" class="tf-car-next" aria-label="' . esc_attr__( 'Next slide', 'terra-firma' ) . '"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8.6 16.6 10 18l6-6-6-6-1.4 1.4 4.6 4.6z"/></svg></button>';
		}
		if ( self::on( $s, 'dots' ) ) {
			$o .= '<div class="tf-car-dots" role="group" aria-label="' . esc_attr__( 'Choose slide', 'terra-firma' ) . '"></div>';
		}
		if ( self::on( $s, 'autoplay' ) ) {
			$o .= '<button type="button" class="tf-car-pause" aria-label="' . esc_attr__( 'Pause', 'terra-firma' ) . '" data-play="' . esc_attr__( 'Play', 'terra-firma' ) . '" data-pause="' . esc_attr__( 'Pause', 'terra-firma' ) . '"><svg viewBox="0 0 24 24" aria-hidden="true"><path class="i-pause" d="M7 5h4v14H7zm6 0h4v14h-4z"/><path class="i-play" d="M8 5v14l11-7z"/></svg></button>';
		}
		return $o . '</div>';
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

	/** Attributes that open a link in Terra Firma's lightbox. */
	protected static function lightbox_attrs( $group, $caption = '', $type = 'image' ) {
		return ' data-tf-lb="' . esc_attr( $type ) . '" data-tf-lb-group="' . esc_attr( $group ) . '"' . ( '' !== (string) $caption ? ' data-tf-lb-caption="' . esc_attr( $caption ) . '"' : '' );
	}

	/** Full-size URL for a media control. */
	protected static function image_url( $media, $size = 'full' ) {
		if ( ! empty( $media['id'] ) ) {
			$u = wp_get_attachment_image_url( (int) $media['id'], $size );
			if ( $u ) {
				return $u;
			}
		}
		return (string) ( $media['url'] ?? '' );
	}

	/** Embed URL for YouTube / Vimeo, or the file URL for self-hosted video. */
	public static function video_embed( $url, $autoplay = true ) {
		$url = trim( (string) $url );
		if ( preg_match( '~(?:youtube\.com/(?:watch\?v=|embed/|shorts/)|youtu\.be/)([\w-]{11})~', $url, $m ) ) {
			return array( 'type' => 'iframe', 'src' => 'https://www.youtube-nocookie.com/embed/' . $m[1] . '?rel=0&playsinline=1' . ( $autoplay ? '&autoplay=1' : '' ), 'thumb' => 'https://i.ytimg.com/vi/' . $m[1] . '/hqdefault.jpg' );
		}
		if ( preg_match( '~vimeo\.com/(?:video/)?(\d+)~', $url, $m ) ) {
			return array( 'type' => 'iframe', 'src' => 'https://player.vimeo.com/video/' . $m[1] . '?dnt=1' . ( $autoplay ? '&autoplay=1' : '' ), 'thumb' => '' );
		}
		if ( preg_match( '~^https?://.+\.(mp4|webm|ogg|mov)(\?.*)?$~i', $url ) ) {
			return array( 'type' => 'video', 'src' => $url, 'thumb' => '' );
		}
		return null;
	}

	/* ------------------------------------------------------------------ posts */

	/** Query controls shared by the post widgets. */
	protected function posts_query_controls( $count = 6 ) {
		$types = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $t ) {
			if ( ! in_array( $t->name, array( 'attachment', 'elementor_library', 'e-landing-page' ), true ) ) {
				$types[ $t->name ] = $t->labels->name;
			}
		}
		$taxes = array( '' => __( 'Any', 'terra-firma' ) );
		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $t ) {
			$taxes[ $t->name ] = $t->labels->name . ' (' . $t->name . ')';
		}
		$this->section( 'c_query', __( 'Which posts', 'terra-firma' ) );
		$this->select( 'post_type', __( 'Show', 'terra-firma' ), $types ? $types : array( 'post' => __( 'Posts', 'terra-firma' ) ), 'post' );
		$this->select( 'tax', __( 'Limit to a category, tag or term in', 'terra-firma' ), $taxes, '' );
		$this->text( 'terms', __( 'Terms (slugs, comma separated)', 'terra-firma' ), '', array( 'condition' => array( 'tax!' => '' ), 'dynamic' => array( 'active' => false ) ) );
		$this->number( 'count', __( 'How many', 'terra-firma' ), $count, array( 'min' => 1, 'max' => 60 ) );
		$this->number( 'offset', __( 'Skip the first', 'terra-firma' ), 0, array( 'min' => 0, 'max' => 50 ) );
		$this->select( 'orderby', __( 'Order', 'terra-firma' ), array( 'date' => __( 'Newest first', 'terra-firma' ), 'modified' => __( 'Recently updated', 'terra-firma' ), 'title' => __( 'Title A–Z', 'terra-firma' ), 'comment_count' => __( 'Most comments', 'terra-firma' ), 'menu_order' => __( 'Page order', 'terra-firma' ), 'rand' => __( 'Random', 'terra-firma' ) ), 'date' );
		$this->toggle( 'exclude_current', __( 'Leave out the page being viewed', 'terra-firma' ) );
		$this->toggle( 'sticky', __( 'Put sticky posts first', 'terra-firma' ), '' );
		$this->end();
	}

	/** What each card shows. */
	protected function posts_card_controls( $defaults = array() ) {
		$d = $defaults + array( 'image' => 'yes', 'excerpt' => 'yes', 'meta' => 'yes', 'more' => 'yes' );
		$this->section( 'c_card', __( 'Card', 'terra-firma' ) );
		$this->toggle( 'show_image', __( 'Featured image', 'terra-firma' ), $d['image'] );
		$this->add_control( 'ratio', array( 'label' => __( 'Image shape', 'terra-firma' ), 'type' => \Elementor\Controls_Manager::SELECT, 'options' => array( '16/9' => '16:9', '3/2' => '3:2', '4/3' => '4:3', '1/1' => __( 'Square', 'terra-firma' ), 'auto' => __( 'As uploaded', 'terra-firma' ) ), 'default' => '3/2', 'condition' => array( 'show_image' => 'yes' ), 'selectors' => array( '{{WRAPPER}} .tf-pc-img img' => 'aspect-ratio: {{VALUE}};' ) ) );
		$this->toggle( 'show_cat', __( 'Category label', 'terra-firma' ), 'yes' );
		$this->tag_ctl( 'title_tag', 'h3', __( 'Title tag', 'terra-firma' ) );
		$this->toggle( 'show_meta', __( 'Date and author', 'terra-firma' ), $d['meta'] );
		$this->toggle( 'show_excerpt', __( 'Excerpt', 'terra-firma' ), $d['excerpt'] );
		$this->number( 'excerpt_words', __( 'Excerpt length (words)', 'terra-firma' ), 20, array( 'min' => 5, 'max' => 100, 'condition' => array( 'show_excerpt' => 'yes' ) ) );
		$this->toggle( 'show_more', __( '“Read more” link', 'terra-firma' ), $d['more'] );
		$this->text( 'more_text', __( '“Read more” text', 'terra-firma' ), __( 'Read more', 'terra-firma' ), array( 'condition' => array( 'show_more' => 'yes' ) ) );
		$this->end();

		$this->section( 's_cards', __( 'Cards', 'terra-firma' ), 'style' );
		$this->box( 'card', '{{WRAPPER}} .tf-pc' );
		$this->color( 'pc_title', __( 'Title color', 'terra-firma' ), '{{WRAPPER}} .tf-pc-title a' );
		$this->typo( 'pc_title_typo', '{{WRAPPER}} .tf-pc-title', __( 'Title typography', 'terra-firma' ) );
		$this->color( 'pc_meta', __( 'Date and author color', 'terra-firma' ), '{{WRAPPER}} .tf-pc-meta' );
		$this->color( 'pc_text', __( 'Excerpt color', 'terra-firma' ), '{{WRAPPER}} .tf-pc-excerpt' );
		$this->color( 'pc_accent', __( 'Accent (labels, links)', 'terra-firma' ), '{{WRAPPER}}', '--tf-pc-accent' );
		$this->slider( 'pc_img_radius', __( 'Image corner radius', 'terra-firma' ), '{{WRAPPER}} .tf-pc-img img', 'border-radius', null, array( 'px' => array( 'min' => 0, 'max' => 40 ) ) );
		$this->end();
	}

	/** Run the query from posts_query_controls(). */
	protected static function posts_query( $s, $extra = array() ) {
		$args = array(
			'post_type'           => sanitize_key( (string) ( $s['post_type'] ?? 'post' ) ),
			'posts_per_page'      => max( 1, min( 60, (int) ( $s['count'] ?? 6 ) ) ),
			'offset'              => max( 0, (int) ( $s['offset'] ?? 0 ) ),
			'orderby'             => in_array( $s['orderby'] ?? 'date', array( 'date', 'modified', 'title', 'comment_count', 'menu_order', 'rand' ), true ) ? $s['orderby'] : 'date',
			'post_status'         => 'publish',
			'ignore_sticky_posts' => ! self::on( $s, 'sticky' ),
			'no_found_rows'       => true,
		);
		$args['order'] = in_array( $args['orderby'], array( 'title', 'menu_order' ), true ) ? 'ASC' : 'DESC';
		$tax           = sanitize_key( (string) ( $s['tax'] ?? '' ) );
		$terms         = array_filter( array_map( 'sanitize_title', explode( ',', (string) ( $s['terms'] ?? '' ) ) ) );
		if ( $tax && $terms && taxonomy_exists( $tax ) ) {
			$args['tax_query'] = array( array( 'taxonomy' => $tax, 'field' => 'slug', 'terms' => $terms ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		}
		if ( self::on( $s, 'exclude_current' ) && is_singular() ) {
			$args['post__not_in'] = array( get_queried_object_id() );
		}
		return ( new WP_Query( array_merge( $args, $extra ) ) )->posts;
	}

	/** First category-like term of a post: [name, slug, url] or null. */
	protected static function post_term( $p ) {
		foreach ( get_object_taxonomies( $p->post_type, 'objects' ) as $tx ) {
			if ( empty( $tx->hierarchical ) || empty( $tx->public ) ) {
				continue;
			}
			$t = get_the_terms( $p, $tx->name );
			if ( $t && ! is_wp_error( $t ) ) {
				return array( $t[0]->name, $t[0]->slug, get_term_link( $t[0] ) );
			}
		}
		return null;
	}

	/** One post card. $size: image size; $layout adds a class. */
	protected static function post_card( $p, $s, $size = 'medium_large', $layout = '' ) {
		$url   = get_permalink( $p );
		$title = get_the_title( $p );
		$tag   = self::tag( $s['title_tag'] ?? 'h3', array( 'h2', 'h3', 'h4', 'h5', 'h6', 'div', 'p' ), 'h3' );
		$o     = '<article class="tf-pc' . ( $layout ? ' ' . esc_attr( $layout ) : '' ) . '">';
		if ( self::on( $s, 'show_image' ) && has_post_thumbnail( $p ) ) {
			// The title link is the one link for screen readers; the image link is a mouse convenience.
			$o .= '<a class="tf-pc-img" href="' . esc_url( $url ) . '" tabindex="-1" aria-hidden="true">' . get_the_post_thumbnail( $p, $size, array( 'alt' => '', 'loading' => 'lazy' ) ) . '</a>';
		}
		$o .= '<div class="tf-pc-body">';
		if ( self::on( $s, 'show_cat' ) ) {
			$t = self::post_term( $p );
			if ( $t ) {
				$o .= '<span class="tf-pc-cat">' . esc_html( $t[0] ) . '</span>';
			}
		}
		$o .= '<' . $tag . ' class="tf-pc-title"><a href="' . esc_url( $url ) . '">' . esc_html( $title ) . '</a></' . $tag . '>';
		if ( self::on( $s, 'show_meta' ) ) {
			$o .= '<div class="tf-pc-meta"><time datetime="' . esc_attr( get_the_date( 'c', $p ) ) . '">' . esc_html( get_the_date( '', $p ) ) . '</time><span class="tf-pc-author">' . esc_html( get_the_author_meta( 'display_name', (int) $p->post_author ) ) . '</span></div>';
		}
		if ( self::on( $s, 'show_excerpt' ) ) {
			$ex = has_excerpt( $p ) ? $p->post_excerpt : wp_strip_all_tags( strip_shortcodes( $p->post_content ) );
			$o .= '<div class="tf-pc-excerpt">' . esc_html( wp_trim_words( $ex, max( 5, (int) ( $s['excerpt_words'] ?? 20 ) ), '…' ) ) . '</div>';
		}
		if ( self::on( $s, 'show_more' ) ) {
			/* translators: %s: post title */
			$o .= '<a class="tf-pc-more" href="' . esc_url( $url ) . '" aria-label="' . esc_attr( sprintf( __( 'Read more about %s', 'terra-firma' ), $title ) ) . '">' . esc_html( $s['more_text'] ?? __( 'Read more', 'terra-firma' ) ) . ' <span aria-hidden="true">→</span></a>';
		}
		return $o . '</div></article>';
	}

	/** Friendly placeholder in the editor when a query finds nothing. */
	protected static function nothing_found() {
		if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
			echo '<p class="tf-pc-none">' . esc_html__( 'No posts match these settings yet.', 'terra-firma' ) . '</p>';
		}
	}

	/* ------------------------------------------------------------------ WooCommerce products */

	/** Which products: source, categories, order, count. */
	protected function product_query_controls( $count = 8 ) {
		$cats = array();
		foreach ( get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false, 'number' => 300 ) ) as $t ) {
			if ( is_object( $t ) ) {
				$cats[ $t->slug ] = $t->name;
			}
		}
		$this->section( 'c_products', __( 'Which products', 'terra-firma' ) );
		$this->select(
			'source',
			__( 'Show', 'terra-firma' ),
			array(
				'recent'   => __( 'Newest', 'terra-firma' ),
				'featured' => __( 'Featured', 'terra-firma' ),
				'sale'     => __( 'On sale', 'terra-firma' ),
				'best'     => __( 'Best sellers', 'terra-firma' ),
				'rated'    => __( 'Top rated', 'terra-firma' ),
				'ids'      => __( 'Products I choose', 'terra-firma' ),
				'related'  => __( 'Related to the product being viewed', 'terra-firma' ),
			),
			'recent'
		);
		$this->text( 'ids', __( 'Product IDs (comma separated)', 'terra-firma' ), '', array( 'condition' => array( 'source' => 'ids' ), 'description' => __( 'Shown in this order. The ID is in the product list when you point at a product.', 'terra-firma' ) ) );
		$this->add_control( 'cats', array( 'label' => __( 'Only these categories', 'terra-firma' ), 'type' => CM::SELECT2, 'multiple' => true, 'options' => $cats, 'default' => array(), 'condition' => array( 'source!' => array( 'ids', 'related' ) ) ) );
		$this->number( 'count', __( 'How many', 'terra-firma' ), $count, array( 'min' => 1, 'max' => 60 ) );
		$this->toggle( 'hide_out', __( 'Leave out products that are out of stock', 'terra-firma' ), '' );
		$this->end();
	}

	/** Products for product_query_controls(), as WC_Product objects. */
	protected static function products_query( $s ) {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return array();
		}
		$n    = max( 1, min( 60, (int) ( $s['count'] ?? 8 ) ) );
		$args = array( 'status' => 'publish', 'limit' => $n, 'visibility' => 'catalog', 'return' => 'objects' );
		$src  = $s['source'] ?? 'recent';
		if ( self::on( $s, 'hide_out' ) ) {
			$args['stock_status'] = 'instock';
		}
		if ( ! empty( $s['cats'] ) && ! in_array( $src, array( 'ids', 'related' ), true ) ) {
			$args['category'] = array_map( 'sanitize_title', (array) $s['cats'] );
		}
		switch ( $src ) {
			case 'featured':
				$args['featured'] = true;
				break;
			case 'sale':
				$ids = wc_get_product_ids_on_sale();
				if ( ! $ids ) {
					return array();
				}
				$args['include'] = $ids;
				break;
			case 'best':
				$args['orderby']  = 'meta_value_num';
				$args['meta_key'] = 'total_sales'; // phpcs:ignore WordPress.DB.SlowDBQuery
				$args['order']    = 'DESC';
				break;
			case 'rated':
				$args['orderby']  = 'meta_value_num';
				$args['meta_key'] = '_wc_average_rating'; // phpcs:ignore WordPress.DB.SlowDBQuery
				$args['order']    = 'DESC';
				break;
			case 'ids':
				$ids = array_values( array_filter( array_map( 'absint', explode( ',', (string) ( $s['ids'] ?? '' ) ) ) ) );
				if ( ! $ids ) {
					return array();
				}
				$args['include'] = $ids;
				$args['orderby'] = 'include';
				$args['limit']   = count( $ids );
				break;
			case 'related':
				$cur = is_singular( 'product' ) ? get_queried_object_id() : 0;
				if ( ! $cur ) {
					return array();
				}
				$ids = wc_get_related_products( $cur, $n );
				if ( ! $ids ) {
					return array();
				}
				$args['include'] = $ids;
				break;
			default:
				$args['orderby'] = 'date';
				$args['order']   = 'DESC';
		}
		return wc_get_products( $args );
	}

	/** What each product card shows. */
	protected function product_card_controls() {
		$this->section( 'c_pcard', __( 'Card', 'terra-firma' ) );
		$this->add_control( 'ratio', array( 'label' => __( 'Image shape', 'terra-firma' ), 'type' => CM::SELECT, 'options' => array( '1/1' => __( 'Square', 'terra-firma' ), '4/5' => '4:5', '3/4' => '3:4', '4/3' => '4:3', 'auto' => __( 'As uploaded', 'terra-firma' ) ), 'default' => '1/1', 'selectors' => array( '{{WRAPPER}} .tf-wc-img img' => 'aspect-ratio: {{VALUE}};' ) ) );
		$this->toggle( 'hover_image', __( 'Show the second gallery image on hover', 'terra-firma' ) );
		$this->toggle( 'show_cat', __( 'Category', 'terra-firma' ) );
		$this->tag_ctl( 'title_tag', 'h3', __( 'Name tag', 'terra-firma' ) );
		$this->toggle( 'show_rating', __( 'Star rating', 'terra-firma' ) );
		$this->toggle( 'show_excerpt', __( 'Short description', 'terra-firma' ), '' );
		$this->toggle( 'show_badge', __( '“Sale” and “Sold out” badges', 'terra-firma' ) );
		$this->toggle( 'show_button', __( 'Add to cart button', 'terra-firma' ) );
		$this->end();
		$this->section( 's_pcards', __( 'Cards', 'terra-firma' ), 'style' );
		$this->box( 'wcard', '{{WRAPPER}} .tf-wc' );
		$this->typo( 'wc_title_typo', '{{WRAPPER}} .tf-wc-title', __( 'Name typography', 'terra-firma' ) );
		$this->color( 'wc_title', __( 'Name color', 'terra-firma' ), '{{WRAPPER}} .tf-wc-title a' );
		$this->color( 'wc_price', __( 'Price color', 'terra-firma' ), '{{WRAPPER}} .tf-wc-price' );
		$this->color( 'wc_badge', __( 'Sale badge color', 'terra-firma' ), '{{WRAPPER}} .tf-wc-sale', 'background-color' );
		$this->color( 'wc_star', __( 'Star color', 'terra-firma' ), '{{WRAPPER}} .tf-tq-stars', '--tf-star' );
		$this->end();
		$this->section( 's_pbtn', __( 'Add to cart button', 'terra-firma' ), 'style' );
		$this->button_style( 'wcbtn', '{{WRAPPER}} .tf-wc-btn' );
		$this->end();
	}

	/** The add-to-cart link WooCommerce's own script turns into a button that adds without reloading. */
	protected static function add_to_cart( $p, $class = 'tf-wc-btn' ) {
		$ajax = $p->supports( 'ajax_add_to_cart' ) && $p->is_purchasable() && $p->is_in_stock();
		if ( $ajax && wp_script_is( 'wc-add-to-cart', 'registered' ) ) {
			wp_enqueue_script( 'wc-add-to-cart' );
		}
		return '<a href="' . esc_url( $p->add_to_cart_url() ) . '" data-quantity="1" data-product_id="' . (int) $p->get_id() . '" data-product_sku="' . esc_attr( $p->get_sku() ) . '" class="button ' . esc_attr( $class ) . ' product_type_' . esc_attr( $p->get_type() ) . ( $ajax ? ' add_to_cart_button ajax_add_to_cart' : '' ) . '" aria-label="' . esc_attr( wp_strip_all_tags( $p->add_to_cart_description() ) ) . '" rel="nofollow">' . esc_html( $p->add_to_cart_text() ) . '</a>';
	}

	/** One product card. */
	protected static function product_card( $p, $s, $layout = '' ) {
		$url  = $p->get_permalink();
		$img  = $p->get_image( 'woocommerce_thumbnail', array( 'class' => 'tf-wc-main' ) );
		$alt  = '';
		$gal  = $p->get_gallery_image_ids();
		if ( self::on( $s, 'hover_image' ) && $gal ) {
			$alt = wp_get_attachment_image( (int) $gal[0], 'woocommerce_thumbnail', false, array( 'class' => 'tf-wc-alt', 'alt' => '', 'loading' => 'lazy' ) );
		}
		$tag  = self::tag( $s['title_tag'] ?? 'h3' );
		$h    = '<article class="tf-wc' . ( $layout ? ' ' . esc_attr( $layout ) : '' ) . ( $alt ? ' tf-wc-has-alt' : '' ) . '">';
		$h   .= '<a class="tf-wc-img" href="' . esc_url( $url ) . '" tabindex="-1" aria-hidden="true">' . $img . $alt;
		if ( self::on( $s, 'show_badge' ) ) {
			if ( ! $p->is_in_stock() ) {
				$h .= '<span class="tf-wc-badge tf-wc-out">' . esc_html__( 'Sold out', 'terra-firma' ) . '</span>';
			} elseif ( $p->is_on_sale() ) {
				$h .= '<span class="tf-wc-badge tf-wc-sale">' . esc_html__( 'Sale', 'terra-firma' ) . '</span>';
			}
		}
		$h .= '</a><div class="tf-wc-body">';
		if ( self::on( $s, 'show_cat' ) ) {
			$terms = get_the_terms( $p->get_id(), 'product_cat' );
			if ( $terms && ! is_wp_error( $terms ) ) {
				$h .= '<p class="tf-wc-cat">' . esc_html( $terms[0]->name ) . '</p>';
			}
		}
		$h .= '<' . $tag . ' class="tf-wc-title"><a href="' . esc_url( $url ) . '">' . esc_html( $p->get_name() ) . '</a></' . $tag . '>';
		if ( self::on( $s, 'show_rating' ) && $p->get_average_rating() > 0 ) {
			$h .= self::stars( $p->get_average_rating() );
		}
		$h .= '<div class="tf-wc-price">' . wp_kses_post( $p->get_price_html() ) . '</div>';
		if ( self::on( $s, 'show_excerpt' ) && $p->get_short_description() ) {
			$h .= '<div class="tf-wc-excerpt">' . wp_kses_post( wp_trim_words( wp_strip_all_tags( $p->get_short_description() ), 20 ) ) . '</div>';
		}
		if ( self::on( $s, 'show_button' ) ) {
			$h .= '<div class="tf-wc-actions">' . self::add_to_cart( $p ) . '</div>';
		}
		return $h . '</div></article>';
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

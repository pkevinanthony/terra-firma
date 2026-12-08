<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;

class TF_El_TOC extends TF_El_Widget {

	const ID = 'toc';

	protected $scripts = array( 'tf-el-toc' );

	public function get_icon() {
		return 'eicon-table-of-contents';
	}

	public function get_keywords() {
		return array( 'table of contents', 'toc', 'contents', 'headings', 'navigation', 'jump' );
	}

	protected function register_controls() {
		$this->section( 'c_toc', __( 'Table of contents', 'terra-firma' ) );
		$this->text( 'title', __( 'Title', 'terra-firma' ), __( 'On this page', 'terra-firma' ) );
		$this->add_control(
			'levels',
			array(
				'label'    => __( 'Headings to list', 'terra-firma' ),
				'type'     => CM::SELECT2,
				'multiple' => true,
				'options'  => array( 'h1' => 'H1', 'h2' => 'H2', 'h3' => 'H3', 'h4' => 'H4', 'h5' => 'H5', 'h6' => 'H6' ),
				'default'  => array( 'h2', 'h3' ),
			)
		);
		$this->text( 'scope', __( 'Look for headings inside', 'terra-firma' ), '', array( 'placeholder' => 'main', 'description' => __( 'A CSS selector. Leave empty to use the page content (headers and footers are skipped).', 'terra-firma' ) ) );
		$this->text( 'exclude', __( 'Skip headings matching', 'terra-firma' ), '', array( 'placeholder' => '.no-toc', 'description' => __( 'A CSS selector for headings to leave out.', 'terra-firma' ) ) );
		$this->select( 'marker', __( 'List style', 'terra-firma' ), array( 'none' => __( 'Plain', 'terra-firma' ), 'num' => __( 'Numbers (1, 1.1, 1.2…)', 'terra-firma' ), 'bullet' => __( 'Bullets', 'terra-firma' ) ), 'none' );
		$this->toggle( 'collapsible', __( 'Can be collapsed', 'terra-firma' ) );
		$this->toggle( 'collapsed_mobile', __( 'Start collapsed on phones', 'terra-firma' ), 'yes', array( 'condition' => array( 'collapsible' => 'yes' ) ) );
		$this->toggle( 'spy', __( 'Highlight the section being read', 'terra-firma' ) );
		$this->toggle( 'sticky', __( 'Stay in view while scrolling', 'terra-firma' ), '' );
		$this->number( 'offset', __( 'Space above a heading after jumping (px)', 'terra-firma' ), 90, array( 'min' => 0, 'max' => 400 ) );
		$this->end();
		$this->section( 's_toc', __( 'Box', 'terra-firma' ), 'style' );
		$this->box( 'box', '{{WRAPPER}} .tf-toc' );
		$this->typo( 'title_typo', '{{WRAPPER}} .tf-toc-title', __( 'Title typography', 'terra-firma' ) );
		$this->typo( 'link_typo', '{{WRAPPER}} .tf-toc-list a', __( 'Link typography', 'terra-firma' ) );
		$this->color( 'link_color', __( 'Link color', 'terra-firma' ), '{{WRAPPER}} .tf-toc-list a' );
		$this->color( 'active', __( 'Current section color', 'terra-firma' ), '{{WRAPPER}} .tf-toc', '--tf-toc-active' );
		$this->end();
	}

	protected function render() {
		$s      = $this->s();
		$levels = array_values( array_intersect( (array) $s['levels'], array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ) ) );
		$cfg    = array(
			'levels'  => $levels ? $levels : array( 'h2', 'h3' ),
			'scope'   => (string) $s['scope'],
			'exclude' => (string) $s['exclude'],
			'spy'     => self::on( $s, 'spy' ),
			'offset'  => max( 0, (int) $s['offset'] ),
			'fold'    => self::on( $s, 'collapsible' ) && self::on( $s, 'collapsed_mobile' ),
			'empty'   => __( 'No headings found on this page.', 'terra-firma' ),
		);
		$uid    = 'tf-toc-' . $this->get_id();
		$marker = in_array( $s['marker'], array( 'num', 'bullet' ), true ) ? $s['marker'] : 'none';
		echo '<nav class="tf-toc tf-toc-' . esc_attr( $marker ) . ( self::on( $s, 'sticky' ) ? ' tf-toc-sticky' : '' ) . '" aria-label="' . esc_attr( '' !== (string) $s['title'] ? $s['title'] : __( 'Table of contents', 'terra-firma' ) ) . '" data-tf-toc="' . esc_attr( wp_json_encode( $cfg ) ) . '">';
		if ( self::on( $s, 'collapsible' ) ) {
			echo '<button type="button" class="tf-toc-title tf-toc-toggle" aria-expanded="true" aria-controls="' . esc_attr( $uid ) . '"><span>' . esc_html( $s['title'] ) . '</span><svg viewBox="0 0 20 20" aria-hidden="true"><path d="M5 8l5 5 5-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></button>';
		} elseif ( '' !== (string) $s['title'] ) {
			echo '<p class="tf-toc-title">' . esc_html( $s['title'] ) . '</p>';
		}
		echo '<div class="tf-toc-body" id="' . esc_attr( $uid ) . '"><p class="tf-toc-wait">…</p></div></nav>';
	}
}

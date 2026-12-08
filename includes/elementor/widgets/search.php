<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;

class TF_El_Search extends TF_El_Widget {

	const ID = 'search';

	protected $scripts = array( 'tf-el-search' );

	public function get_icon() {
		return 'eicon-search';
	}

	public function get_keywords() {
		return array( 'search', 'live', 'ajax', 'find', 'instant' );
	}

	protected function register_controls() {
		$types = array();
		foreach ( get_post_types( array( 'public' => true, 'show_in_rest' => true ), 'objects' ) as $k => $o ) {
			if ( 'attachment' !== $k ) {
				$types[ $k ] = $o->labels->name;
			}
		}
		$this->section( 'c_search', __( 'Search', 'terra-firma' ) );
		$this->text( 'placeholder', __( 'Placeholder', 'terra-firma' ), __( 'Search…', 'terra-firma' ) );
		$this->text( 'label', __( 'Label for screen readers', 'terra-firma' ), __( 'Search this site', 'terra-firma' ) );
		$this->add_control(
			'types',
			array(
				'label'       => __( 'Search in', 'terra-firma' ),
				'type'        => CM::SELECT2,
				'multiple'    => true,
				'options'     => $types,
				'default'     => array(),
				'description' => __( 'Leave empty to search everything public.', 'terra-firma' ),
			)
		);
		$this->toggle( 'live', __( 'Show results while typing', 'terra-firma' ) );
		$this->number( 'count', __( 'Results to show', 'terra-firma' ), 6, array( 'min' => 1, 'max' => 20, 'condition' => array( 'live' => 'yes' ) ) );
		$this->toggle( 'button', __( 'Search button', 'terra-firma' ) );
		$this->text( 'button_text', __( 'Button text (empty shows an icon)', 'terra-firma' ), '', array( 'condition' => array( 'button' => 'yes' ) ) );
		$this->text( 'all_text', __( '“See all results” text', 'terra-firma' ), __( 'See all results', 'terra-firma' ), array( 'condition' => array( 'live' => 'yes' ) ) );
		$this->text( 'none_text', __( 'No results text', 'terra-firma' ), __( 'Nothing found. Try other words.', 'terra-firma' ), array( 'condition' => array( 'live' => 'yes' ) ) );
		$this->end();
		$this->section( 's_search', __( 'Box', 'terra-firma' ), 'style' );
		$this->color( 'accent', __( 'Accent color', 'terra-firma' ), '{{WRAPPER}} .tf-search', '--tf-se-accent' );
		$this->color( 'bg', __( 'Field background', 'terra-firma' ), '{{WRAPPER}} .tf-search-field', 'background-color' );
		$this->slider( 'radius', __( 'Corner radius', 'terra-firma' ), '{{WRAPPER}} .tf-search', '--tf-se-r', array( 'size' => 10, 'unit' => 'px' ), array( 'px' => array( 'min' => 0, 'max' => 40 ) ) );
		$this->typo( 'typo', '{{WRAPPER}} .tf-search-input', __( 'Text', 'terra-firma' ) );
		$this->end();
	}

	protected function render() {
		$s     = $this->s();
		$uid   = 'tf-se-' . $this->get_id();
		$types = array_values( array_filter( array_map( 'sanitize_key', (array) $s['types'] ) ) );
		$live  = self::on( $s, 'live' );
		$cfg   = array(
			'api'   => rest_url( 'wp/v2/search' ),
			'types' => $types,
			'n'     => max( 1, min( 20, (int) $s['count'] ) ),
			'none'  => (string) $s['none_text'],
			'all'   => (string) $s['all_text'],
			/* translators: %d: number of results */
			'found' => __( '%d results. Use the up and down arrows to pick one.', 'terra-firma' ),
		);
		echo '<form role="search" method="get" class="tf-search" action="' . esc_url( home_url( '/' ) ) . '"' . ( $live ? ' data-tf-search="' . esc_attr( wp_json_encode( $cfg ) ) . '"' : '' ) . '>';
		echo '<div class="tf-search-field"><svg class="tf-search-icon" viewBox="0 0 20 20" aria-hidden="true"><circle cx="8.5" cy="8.5" r="5.5" fill="none" stroke="currentColor" stroke-width="2"/><path d="M13 13l4.5 4.5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>';
		echo '<label class="screen-reader-text" for="' . esc_attr( $uid ) . '">' . esc_html( $s['label'] ) . '</label>';
		echo '<input type="search" class="tf-search-input" id="' . esc_attr( $uid ) . '" name="s" value="' . esc_attr( get_search_query() ) . '" placeholder="' . esc_attr( $s['placeholder'] ) . '" autocomplete="off"' . ( $live ? ' role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="' . esc_attr( $uid ) . '-list"' : '' ) . ' />';
		if ( 1 === count( $types ) ) {
			echo '<input type="hidden" name="post_type" value="' . esc_attr( $types[0] ) . '" />';
		}
		if ( self::on( $s, 'button' ) ) {
			echo '<button type="submit" class="tf-search-btn">' . ( '' !== (string) $s['button_text'] ? esc_html( $s['button_text'] ) : '<svg viewBox="0 0 20 20" aria-hidden="true"><path d="M4 10h11m-4-4l4 4-4 4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg><span class="screen-reader-text">' . esc_html__( 'Search', 'terra-firma' ) . '</span>' ) . '</button>';
		}
		echo '</div>';
		if ( $live ) {
			echo '<div class="tf-search-pop" hidden><ul class="tf-search-list" id="' . esc_attr( $uid ) . '-list" role="listbox" aria-label="' . esc_attr( $s['label'] ) . '"></ul><a class="tf-search-all" href="#">' . esc_html( $s['all_text'] ) . '</a></div><p class="screen-reader-text tf-search-said" aria-live="polite"></p>';
		}
		echo '</form>';
	}
}

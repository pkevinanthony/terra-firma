<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;
use Elementor\Repeater;

class TF_El_One_Page_Nav extends TF_El_Widget {

	const ID = 'one-page-nav';

	protected $scripts = array( 'tf-el-opn' );

	public function get_icon() {
		return 'eicon-navigation-vertical';
	}

	public function get_keywords() {
		return array( 'one page', 'dots', 'scroll', 'sections', 'navigation', 'scrollspy' );
	}

	protected function register_controls() {
		$this->section( 'c_opn', __( 'Sections', 'terra-firma' ) );
		$r = new Repeater();
		$r->add_control( 'target', array( 'label' => __( 'Section ID', 'terra-firma' ), 'type' => CM::TEXT, 'default' => 'section', 'description' => __( 'Set the same ID under Advanced › CSS ID on the section.', 'terra-firma' ) ) );
		$r->add_control( 'label', array( 'label' => __( 'Label', 'terra-firma' ), 'type' => CM::TEXT, 'default' => __( 'Section', 'terra-firma' ) ) );
		$this->add_control(
			'items',
			array(
				'type'        => CM::REPEATER,
				'fields'      => $r->get_controls(),
				'title_field' => '#{{{ target }}} – {{{ label }}}',
				'default'     => array(
					array( 'target' => 'intro', 'label' => __( 'Intro', 'terra-firma' ) ),
					array( 'target' => 'features', 'label' => __( 'Features', 'terra-firma' ) ),
					array( 'target' => 'pricing', 'label' => __( 'Pricing', 'terra-firma' ) ),
					array( 'target' => 'contact', 'label' => __( 'Contact', 'terra-firma' ) ),
				),
			)
		);
		$this->select( 'side', __( 'Side of the screen', 'terra-firma' ), array( 'right' => __( 'Right', 'terra-firma' ), 'left' => __( 'Left', 'terra-firma' ) ), 'right' );
		$this->select( 'labels', __( 'Labels', 'terra-firma' ), array( 'hover' => __( 'Show on hover', 'terra-firma' ), 'always' => __( 'Always show', 'terra-firma' ), 'active' => __( 'Show for the current section', 'terra-firma' ) ), 'hover' );
		$this->toggle( 'hide_mobile', __( 'Hide on phones', 'terra-firma' ) );
		$this->number( 'offset', __( 'Space above a section after jumping (px)', 'terra-firma' ), 0, array( 'min' => 0, 'max' => 400 ) );
		$this->end();
		$this->section( 's_opn', __( 'Dots', 'terra-firma' ), 'style' );
		$this->color( 'dot', __( 'Dot color', 'terra-firma' ), '{{WRAPPER}} .tf-opn', '--tf-opn-dot' );
		$this->color( 'dot_active', __( 'Current dot color', 'terra-firma' ), '{{WRAPPER}} .tf-opn', '--tf-opn-active' );
		$this->slider( 'size', __( 'Dot size', 'terra-firma' ), '{{WRAPPER}} .tf-opn', '--tf-opn-size', array( 'size' => 12, 'unit' => 'px' ), array( 'px' => array( 'min' => 6, 'max' => 30 ) ) );
		$this->color( 'track_bg', __( 'Background behind the dots', 'terra-firma' ), '{{WRAPPER}} .tf-opn', '--tf-opn-bg' );
		$this->color( 'label_bg', __( 'Label background', 'terra-firma' ), '{{WRAPPER}} .tf-opn-label', 'background-color' );
		$this->end();
	}

	protected function render() {
		$s = $this->s();
		echo '<nav class="tf-opn tf-opn-' . esc_attr( 'left' === $s['side'] ? 'left' : 'right' ) . ' tf-opn-lab-' . esc_attr( in_array( $s['labels'], array( 'always', 'active' ), true ) ? $s['labels'] : 'hover' ) . ( self::on( $s, 'hide_mobile' ) ? ' tf-opn-hide-m' : '' ) . '" aria-label="' . esc_attr__( 'Page sections', 'terra-firma' ) . '" data-tf-opn="' . esc_attr( wp_json_encode( array( 'offset' => max( 0, (int) $s['offset'] ) ) ) ) . '"><ul>';
		foreach ( (array) $s['items'] as $it ) {
			$id = sanitize_html_class( ltrim( (string) ( $it['target'] ?? '' ), '#' ) );
			if ( '' === $id ) {
				continue;
			}
			echo '<li><a href="#' . esc_attr( $id ) . '"><span class="tf-opn-dot" aria-hidden="true"></span><span class="tf-opn-label">' . esc_html( $it['label'] ?? $id ) . '</span></a></li>';
		}
		echo '</ul></nav>';
	}
}

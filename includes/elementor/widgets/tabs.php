<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;
use Elementor\Repeater;

class TF_El_Tabs extends TF_El_Widget {

	const ID = 'tabs';

	protected $scripts = array( 'tf-el-panels' );

	public function get_icon() {
		return 'eicon-tabs';
	}

	public function get_keywords() {
		return array( 'tabs', 'tab', 'panels', 'switch' );
	}

	protected function register_controls() {
		$this->section( 'c_tabs', __( 'Tabs', 'terra-firma' ) );
		$r = new Repeater();
		$r->add_control( 'title', array( 'label' => __( 'Tab name', 'terra-firma' ), 'type' => CM::TEXT, 'default' => __( 'Tab', 'terra-firma' ), 'label_block' => true ) );
		$r->add_control( 'icon', array( 'label' => __( 'Icon', 'terra-firma' ), 'type' => CM::ICONS, 'default' => array( 'value' => '', 'library' => '' ) ) );
		foreach ( self::content_source_fields() as $f ) {
			$name = $f['name'];
			unset( $f['name'] );
			$r->add_control( $name, $f );
		}
		$this->add_control(
			'items',
			array(
				'type'        => CM::REPEATER,
				'fields'      => $r->get_controls(),
				'title_field' => '{{{ title }}}',
				'default'     => array(
					array( 'title' => __( 'Overview', 'terra-firma' ), 'content' => __( 'What it is, in a sentence or two.', 'terra-firma' ) ),
					array( 'title' => __( 'Features', 'terra-firma' ), 'content' => __( 'The things people care about most.', 'terra-firma' ) ),
					array( 'title' => __( 'Pricing', 'terra-firma' ), 'content' => __( 'What it costs and what’s included.', 'terra-firma' ) ),
				),
			)
		);
		$this->number( 'active', __( 'Tab open first', 'terra-firma' ), 1, array( 'min' => 1 ) );
		$this->select( 'layout', __( 'Layout', 'terra-firma' ), array( 'top' => __( 'Tabs on top', 'terra-firma' ), 'left' => __( 'Tabs on the left', 'terra-firma' ) ), 'top' );
		$this->select( 'look', __( 'Look', 'terra-firma' ), array( 'underline' => __( 'Underline', 'terra-firma' ), 'pills' => __( 'Pills', 'terra-firma' ), 'boxed' => __( 'Boxed', 'terra-firma' ) ), 'underline' );
		$this->select( 'tab_align', __( 'Tab alignment', 'terra-firma' ), array( 'start' => __( 'Start', 'terra-firma' ), 'center' => __( 'Center', 'terra-firma' ), 'stretch' => __( 'Fill the width', 'terra-firma' ) ), 'start', array( 'condition' => array( 'layout' => 'top' ) ) );
		$this->end();

		$this->section( 's_tabs', __( 'Tabs', 'terra-firma' ), 'style' );
		$this->typo( 'tab_typo', '{{WRAPPER}} .tf-tabs-tab' );
		$this->color( 'tab_color', __( 'Color', 'terra-firma' ), '{{WRAPPER}} .tf-tabs-tab' );
		$this->color( 'tab_bg', __( 'Background', 'terra-firma' ), '{{WRAPPER}} .tf-tabs-tab', 'background-color' );
		$this->color( 'tab_acolor', __( 'Active color', 'terra-firma' ), '{{WRAPPER}} .tf-tabs-tab[aria-selected="true"]' );
		$this->color( 'tab_abg', __( 'Active background', 'terra-firma' ), '{{WRAPPER}} .tf-tabs-tab[aria-selected="true"]', 'background-color' );
		$this->color( 'accent', __( 'Accent (underline, pill)', 'terra-firma' ), '{{WRAPPER}} .tf-tabs', '--tf-tabs-accent' );
		$this->spacing( 'tab_pad', __( 'Padding', 'terra-firma' ), '{{WRAPPER}} .tf-tabs-tab' );
		$this->end();

		$this->section( 's_panel', __( 'Content', 'terra-firma' ), 'style' );
		$this->typo( 'panel_typo', '{{WRAPPER}} .tf-tabs-panel' );
		$this->color( 'panel_color', __( 'Color', 'terra-firma' ), '{{WRAPPER}} .tf-tabs-panel' );
		$this->box( 'panel', '{{WRAPPER}} .tf-tabs-panel' );
		$this->end();
	}

	protected function render() {
		$s      = $this->s();
		$items  = array_values( (array) $s['items'] );
		$active = max( 0, min( count( $items ) - 1, (int) $s['active'] - 1 ) );
		$id     = 'tf-tabs-' . $this->get_id();
		$cls    = 'tf-tabs tf-tabs-' . ( 'left' === $s['layout'] ? 'left' : 'top' ) . ' tf-tabs-' . esc_attr( in_array( $s['look'], array( 'underline', 'pills', 'boxed' ), true ) ? $s['look'] : 'underline' ) . ' tf-tabs-align-' . esc_attr( $s['tab_align'] ?? 'start' );
		echo '<div class="' . $cls . '" data-tf-panels="tabs">'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<div class="tf-tabs-list" role="tablist"' . ( 'left' === $s['layout'] ? ' aria-orientation="vertical"' : '' ) . '>';
		foreach ( $items as $i => $it ) {
			$on = $i === $active;
			echo '<button type="button" class="tf-tabs-tab" role="tab" id="' . esc_attr( $id . '-t' . $i ) . '" aria-controls="' . esc_attr( $id . '-p' . $i ) . '" aria-selected="' . ( $on ? 'true' : 'false' ) . '" tabindex="' . ( $on ? '0' : '-1' ) . '">';
			if ( ! empty( $it['icon']['value'] ) ) {
				echo '<span class="tf-tabs-icon">';
				self::icon( $it['icon'] );
				echo '</span>';
			}
			echo '<span>' . esc_html( $it['title'] ?? '' ) . '</span></button>';
		}
		echo '</div><div class="tf-tabs-panels">';
		foreach ( $items as $i => $it ) {
			echo '<div class="tf-tabs-panel" role="tabpanel" id="' . esc_attr( $id . '-p' . $i ) . '" aria-labelledby="' . esc_attr( $id . '-t' . $i ) . '" tabindex="0"' . ( $i === $active ? '' : ' hidden' ) . '>' . self::panel_content( $it['source'] ?? 'text', $it['content'] ?? '', $it['template'] ?? '' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</div></div>';
	}
}

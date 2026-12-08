<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;
use Elementor\Repeater;

class TF_El_Accordion extends TF_El_Widget {

	const ID = 'accordion';

	protected $scripts = array( 'tf-el-panels' );

	public function get_icon() {
		return 'eicon-accordion';
	}

	public function get_keywords() {
		return array( 'accordion', 'faq', 'toggle', 'collapse', 'questions' );
	}

	protected function register_controls() {
		$this->section( 'c_items', __( 'Items', 'terra-firma' ) );
		$r = new Repeater();
		$r->add_control( 'title', array( 'label' => __( 'Question or title', 'terra-firma' ), 'type' => CM::TEXT, 'default' => __( 'A question people ask', 'terra-firma' ), 'label_block' => true, 'dynamic' => array( 'active' => true ) ) );
		foreach ( self::content_source_fields() as $f ) {
			$name = $f['name'];
			unset( $f['name'] );
			$r->add_control( $name, $f );
		}
		$r->add_control( 'open', array( 'label' => __( 'Open when the page loads', 'terra-firma' ), 'type' => CM::SWITCHER, 'default' => '', 'return_value' => 'yes' ) );
		$this->add_control(
			'items',
			array(
				'type'        => CM::REPEATER,
				'fields'      => $r->get_controls(),
				'title_field' => '{{{ title }}}',
				'default'     => array(
					array( 'title' => __( 'How long does setup take?', 'terra-firma' ), 'content' => __( 'Most sites are ready in a few minutes.', 'terra-firma' ), 'open' => 'yes' ),
					array( 'title' => __( 'Can I cancel at any time?', 'terra-firma' ), 'content' => __( 'Yes. There’s no contract.', 'terra-firma' ) ),
					array( 'title' => __( 'Do you offer support?', 'terra-firma' ), 'content' => __( 'Real people answer within one business day.', 'terra-firma' ) ),
				),
			)
		);
		$this->toggle( 'multi', __( 'Allow several open at once', 'terra-firma' ), '' );
		$this->toggle( 'faq', __( 'Add FAQ schema for search engines', 'terra-firma' ), '', array( 'description' => __( 'Only for genuine questions and answers. Text answers only; template content is skipped.', 'terra-firma' ) ) );
		$this->tag_ctl( 'title_tag', 'h3', __( 'Title tag', 'terra-firma' ) );
		$this->icon_ctl( 'icon_closed', __( 'Icon (closed)', 'terra-firma' ), 'fas fa-plus' );
		$this->icon_ctl( 'icon_open', __( 'Icon (open)', 'terra-firma' ), 'fas fa-minus' );
		$this->select( 'icon_side', __( 'Icon side', 'terra-firma' ), array( 'right' => __( 'Right', 'terra-firma' ), 'left' => __( 'Left', 'terra-firma' ) ), 'right' );
		$this->end();

		$this->section( 's_item', __( 'Items', 'terra-firma' ), 'style' );
		$this->slider( 'gap', __( 'Space between items', 'terra-firma' ), '{{WRAPPER}} .tf-acc', 'gap', 10, array( 'px' => array( 'min' => 0, 'max' => 60 ) ) );
		$this->box( 'item', '{{WRAPPER}} .tf-acc-item' );
		$this->end();

		$this->section( 's_title', __( 'Title', 'terra-firma' ), 'style' );
		$this->typo( 'title_typo', '{{WRAPPER}} .tf-acc-btn' );
		$this->color( 'title_color', __( 'Color', 'terra-firma' ), '{{WRAPPER}} .tf-acc-btn' );
		$this->color( 'title_bg', __( 'Background', 'terra-firma' ), '{{WRAPPER}} .tf-acc-btn', 'background-color' );
		$this->color( 'title_acolor', __( 'Open color', 'terra-firma' ), '{{WRAPPER}} .tf-acc-btn[aria-expanded="true"]' );
		$this->color( 'title_abg', __( 'Open background', 'terra-firma' ), '{{WRAPPER}} .tf-acc-btn[aria-expanded="true"]', 'background-color' );
		$this->color( 'icon_color', __( 'Icon color', 'terra-firma' ), '{{WRAPPER}} .tf-acc-icon' );
		$this->spacing( 'title_pad', __( 'Padding', 'terra-firma' ), '{{WRAPPER}} .tf-acc-btn' );
		$this->end();

		$this->section( 's_body', __( 'Content', 'terra-firma' ), 'style' );
		$this->typo( 'body_typo', '{{WRAPPER}} .tf-acc-body' );
		$this->color( 'body_color', __( 'Color', 'terra-firma' ), '{{WRAPPER}} .tf-acc-body' );
		$this->color( 'body_bg', __( 'Background', 'terra-firma' ), '{{WRAPPER}} .tf-acc-panel', 'background-color' );
		$this->spacing( 'body_pad', __( 'Padding', 'terra-firma' ), '{{WRAPPER}} .tf-acc-body' );
		$this->end();
	}

	protected function render() {
		$s     = $this->s();
		$tag   = self::tag( $s['title_tag'], array( 'h2', 'h3', 'h4', 'h5', 'h6', 'div' ), 'h3' );
		$id    = 'tf-acc-' . $this->get_id();
		$faq   = array();
		$icons = '';
		ob_start();
		echo '<span class="tf-acc-icon" aria-hidden="true"><span class="tf-acc-closed">';
		self::icon( $s['icon_closed'] );
		echo '</span><span class="tf-acc-opened">';
		self::icon( $s['icon_open'] );
		echo '</span></span>';
		$icons = ob_get_clean();

		echo '<div class="tf-acc tf-acc-icon-' . esc_attr( 'left' === $s['icon_side'] ? 'left' : 'right' ) . '" data-tf-panels="accordion" data-multi="' . ( self::on( $s, 'multi' ) ? '1' : '0' ) . '">';
		foreach ( (array) $s['items'] as $i => $it ) {
			$open = 'yes' === ( $it['open'] ?? '' );
			$body = self::panel_content( $it['source'] ?? 'text', $it['content'] ?? '', $it['template'] ?? '' );
			if ( self::on( $s, 'faq' ) && 'template' !== ( $it['source'] ?? 'text' ) && '' !== trim( (string) ( $it['title'] ?? '' ) ) ) {
				$faq[] = array( '@type' => 'Question', 'name' => wp_strip_all_tags( $it['title'] ), 'acceptedAnswer' => array( '@type' => 'Answer', 'text' => wp_kses( $body, array( 'p' => array(), 'br' => array(), 'a' => array( 'href' => array() ), 'strong' => array(), 'em' => array(), 'ul' => array(), 'ol' => array(), 'li' => array() ) ) ) );
			}
			echo '<div class="tf-acc-item elementor-repeater-item-' . esc_attr( $it['_id'] ?? $i ) . ( $open ? ' is-open' : '' ) . '">';
			echo '<' . $tag . ' class="tf-acc-head"><button type="button" class="tf-acc-btn" id="' . esc_attr( $id . '-b' . $i ) . '" aria-expanded="' . ( $open ? 'true' : 'false' ) . '" aria-controls="' . esc_attr( $id . '-p' . $i ) . '"><span class="tf-acc-title">' . esc_html( $it['title'] ?? '' ) . '</span>' . $icons . '</button></' . $tag . '>'; // phpcs:ignore WordPress.Security.EscapeOutput
			echo '<div class="tf-acc-panel" id="' . esc_attr( $id . '-p' . $i ) . '" role="region" aria-labelledby="' . esc_attr( $id . '-b' . $i ) . '"' . ( $open ? '' : ' hidden' ) . '><div class="tf-acc-body">' . $body . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
			echo '</div>';
		}
		echo '</div>';
		if ( $faq ) {
			echo '<script type="application/ld+json">' . wp_json_encode( array( '@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $faq ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
	}
}

<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_External_Links extends TF_Module {

	public $id       = 'external_links_new_tab';
	public $category = 'content';

	public function title() {
		return __( 'Open External Links in New Tab', 'terra-firma' );
	}

	public function description() {
		return __( 'Links in post content that point to other sites open in a new tab, with rel="noopener noreferrer" added.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array(
				'key'     => 'nofollow',
				'type'    => 'checkbox',
				'label'   => __( 'Also add rel="nofollow" to external links', 'terra-firma' ),
				'default' => false,
			),
		);
	}

	public function init() {
		add_filter( 'the_content', array( $this, 'filter' ), 999 );
	}

	public function filter( $content ) {
		if ( ! class_exists( 'WP_HTML_Tag_Processor' ) || false === stripos( $content, '<a' ) ) {
			return $content;
		}
		$home = wp_parse_url( home_url(), PHP_URL_HOST );
		$p    = new WP_HTML_Tag_Processor( $content );

		while ( $p->next_tag( 'a' ) ) {
			$href = (string) $p->get_attribute( 'href' );
			if ( ! preg_match( '#^(https?:)?//#i', $href ) ) {
				continue;
			}
			$host = wp_parse_url( ( 0 === strpos( $href, '//' ) ? 'http:' : '' ) . $href, PHP_URL_HOST );
			if ( ! $host || strtolower( $host ) === strtolower( (string) $home ) ) {
				continue;
			}
			$p->set_attribute( 'target', '_blank' );
			$rel   = preg_split( '/\s+/', strtolower( (string) $p->get_attribute( 'rel' ) ), -1, PREG_SPLIT_NO_EMPTY );
			$rel[] = 'noopener';
			$rel[] = 'noreferrer';
			if ( $this->get( 'nofollow', false ) ) {
				$rel[] = 'nofollow';
			}
			$p->set_attribute( 'rel', implode( ' ', array_unique( $rel ) ) );
		}
		return $p->get_updated_html();
	}
}

return new TF_Mod_External_Links();

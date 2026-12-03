<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Disable_Feeds extends TF_Module {

	public $id       = 'disable_feeds';
	public $category = 'disable';

	public function title() {
		return __( 'Disable RSS Feeds', 'terra-firma' );
	}

	public function description() {
		return __( 'Removes feed links and redirects every feed URL (RSS, Atom, RDF, comment feeds) to the matching page.', 'terra-firma' );
	}

	public function init() {
		foreach ( array( 'do_feed', 'do_feed_rdf', 'do_feed_rss', 'do_feed_rss2', 'do_feed_atom', 'do_feed_rss2_comments', 'do_feed_atom_comments' ) as $hook ) {
			add_action( $hook, array( $this, 'redirect' ), 1 );
		}
		remove_action( 'wp_head', 'feed_links', 2 );
		remove_action( 'wp_head', 'feed_links_extra', 3 );
	}

	public function redirect() {
		$url = home_url( '/' );
		if ( is_singular() ) {
			$url = get_permalink();
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$link = get_term_link( get_queried_object() );
			$url  = is_wp_error( $link ) ? $url : $link;
		}
		wp_safe_redirect( $url, 301 );
		exit;
	}
}

return new TF_Mod_Disable_Feeds();

<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Disable_Author_Archives extends TF_Module {

	public $id       = 'disable_author_archives';
	public $category = 'disable';

	public function title() {
		return __( 'Disable Author Archives', 'terra-firma' );
	}

	public function description() {
		return __( 'Author pages (/author/name/) return a 404, author links point to the home page, and authors are left out of the sitemap. Useful for single-author sites.', 'terra-firma' );
	}

	public function init() {
		add_action( 'template_redirect', array( $this, 'block' ), 1 );
		add_filter( 'author_link', array( $this, 'link' ), 99 );
		add_filter( 'wp_sitemaps_add_provider', array( $this, 'sitemap' ), 10, 2 );
	}

	public function block() {
		if ( is_author() ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
		}
	}

	public function link() {
		return home_url( '/' );
	}

	public function sitemap( $provider, $name ) {
		return 'users' === $name ? false : $provider;
	}
}

return new TF_Mod_Disable_Author_Archives();

<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Redirect_404 extends TF_Module {

	public $id       = 'redirect_404';
	public $category = 'utilities';

	public function title() {
		return __( 'Redirect 404s', 'terra-firma' );
	}

	public function description() {
		return __( 'Send visitors who hit a missing page to the home page (or another page) instead of a 404 screen.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array(
				'key'     => 'target',
				'type'    => 'text',
				'label'   => __( 'Redirect to', 'terra-firma' ),
				'prefix'  => trailingslashit( home_url() ),
				'default' => '',
				'description' => __( 'Blank = home page.', 'terra-firma' ),
			),
			array(
				'key'     => 'code',
				'type'    => 'select',
				'label'   => __( 'Redirect type', 'terra-firma' ),
				'options' => array(
					'301' => '301 (permanent)',
					'302' => '302 (temporary)',
				),
				'default' => '301',
			),
		);
	}

	public function init() {
		add_action( 'template_redirect', array( $this, 'redirect' ), 99 );
	}

	public function redirect() {
		if ( ! is_404() || is_admin() || wp_doing_ajax() ) {
			return;
		}
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore
		// Don't redirect missing static assets.
		if ( preg_match( '/\.(css|js|map|png|jpe?g|gif|webp|avif|svg|ico|woff2?|ttf|xml|txt)$/i', (string) wp_parse_url( $uri, PHP_URL_PATH ) ) ) {
			return;
		}
		$target = home_url( '/' . ltrim( (string) $this->get( 'target', '' ), '/' ) );
		wp_safe_redirect( $target, (int) $this->get( 'code', '301' ) );
		exit;
	}
}

return new TF_Mod_Redirect_404();

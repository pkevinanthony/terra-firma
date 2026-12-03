<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Block_User_Enumeration extends TF_Module {

	public $id       = 'block_user_enumeration';
	public $category = 'security';

	public function title() {
		return __( 'Block Username Discovery', 'terra-firma' );
	}

	public function description() {
		return __( 'Stops bots from finding login names through <code>?author=1</code> URLs, the REST users endpoint, the user sitemap and login error messages.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array(
				'key'     => 'generic_login_errors',
				'type'    => 'checkbox',
				'label'   => __( 'Use one generic message for wrong username or wrong password', 'terra-firma' ),
				'default' => true,
			),
		);
	}

	public function init() {
		add_action( 'template_redirect', array( $this, 'author_query' ), 1 );
		add_filter( 'rest_endpoints', array( $this, 'rest' ) );
		add_filter( 'wp_sitemaps_add_provider', array( $this, 'sitemap' ), 10, 2 );
		add_filter( 'oembed_response_data', array( $this, 'oembed' ) );
		if ( $this->get( 'generic_login_errors', true ) ) {
			add_filter( 'authenticate', array( $this, 'generic_error' ), 99 );
		}
	}

	public function author_query() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! is_user_logged_in() && isset( $_GET['author'] ) ) {
			wp_safe_redirect( home_url( '/' ), 301 );
			exit;
		}
	}

	public function rest( $endpoints ) {
		if ( is_user_logged_in() ) {
			return $endpoints;
		}
		foreach ( array_keys( $endpoints ) as $route ) {
			if ( 0 === strpos( $route, '/wp/v2/users' ) ) {
				unset( $endpoints[ $route ] );
			}
		}
		return $endpoints;
	}

	public function sitemap( $provider, $name ) {
		return 'users' === $name ? false : $provider;
	}

	public function oembed( $data ) {
		unset( $data['author_name'], $data['author_url'] );
		return $data;
	}

	public function generic_error( $user ) {
		if ( is_wp_error( $user ) && array_intersect( $user->get_error_codes(), array( 'invalid_username', 'invalid_email', 'incorrect_password' ) ) ) {
			return new WP_Error( 'tf_invalid_login', __( '<strong>Error:</strong> The username, email address or password is incorrect.', 'terra-firma' ) );
		}
		return $user;
	}
}

return new TF_Mod_Block_User_Enumeration();

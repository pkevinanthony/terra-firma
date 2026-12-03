<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Disable_REST_API extends TF_Module {

	public $id       = 'disable_rest_api';
	public $category = 'disable';

	public function title() {
		return __( 'Restrict REST API to Logged-in Users', 'terra-firma' );
	}

	public function description() {
		return __( 'Logged-out visitors get a 401 from the REST API, which stops user enumeration and content scraping. Forms or plugins that call the API for visitors must be allowed below.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array(
				'key'         => 'allow',
				'type'        => 'textarea',
				'rows'        => 4,
				'label'       => __( 'Always allow routes starting with (one per line)', 'terra-firma' ),
				'placeholder' => "/contact-form-7/\n/wc/store/\n/oembed/",
				'default'     => "/oembed/\n/contact-form-7/\n/wc/store/",
			),
		);
	}

	public function init() {
		add_filter( 'rest_pre_dispatch', array( $this, 'guard' ), 10, 3 );
	}

	public function guard( $result, $server, $request ) {
		if ( null !== $result || is_user_logged_in() ) {
			return $result;
		}
		$route = (string) $request->get_route();
		$allow = array_filter( array_map( 'trim', explode( "\n", (string) $this->get( 'allow', '' ) ) ) );
		foreach ( $allow as $prefix ) {
			if ( 0 === strpos( $route, '/' . ltrim( $prefix, '/' ) ) ) {
				return $result;
			}
		}
		return new WP_Error( 'rest_login_required', __( 'The REST API is only available to logged-in users.', 'terra-firma' ), array( 'status' => 401 ) );
	}
}

return new TF_Mod_Disable_REST_API();

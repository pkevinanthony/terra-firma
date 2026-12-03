<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Login_Redirects extends TF_Module {

	public $id       = 'login_redirects';
	public $category = 'login';

	public function title() {
		return __( 'Redirect After Login / Logout', 'terra-firma' );
	}

	public function description() {
		return __( 'Send users to a page of your choice after they log in or out, based on their role.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array(
				'key'         => 'login_path',
				'type'        => 'text',
				'label'       => __( 'After login, go to', 'terra-firma' ),
				'prefix'      => trailingslashit( home_url() ),
				'placeholder' => 'wp-admin/',
				'default'     => '',
				'description' => __( 'Leave blank to keep the WordPress default.', 'terra-firma' ),
			),
			array(
				'key'     => 'login_roles',
				'type'    => 'multicheck',
				'label'   => __( 'Apply login redirect to', 'terra-firma' ),
				'options' => $this->role_options(),
				'default' => array( 'subscriber' ),
			),
			array(
				'key'         => 'logout_path',
				'type'        => 'text',
				'label'       => __( 'After logout, go to', 'terra-firma' ),
				'prefix'      => trailingslashit( home_url() ),
				'placeholder' => '',
				'default'     => '',
				'description' => __( 'Leave blank to keep the WordPress default. Use “/” for the home page.', 'terra-firma' ),
			),
			array(
				'key'     => 'logout_roles',
				'type'    => 'multicheck',
				'label'   => __( 'Apply logout redirect to', 'terra-firma' ),
				'options' => $this->role_options(),
				'default' => array_keys( $this->role_options() ),
			),
		);
	}

	public function init() {
		add_filter( 'login_redirect', array( $this, 'login' ), 99, 3 );
		add_filter( 'logout_redirect', array( $this, 'logout' ), 99, 3 );
	}

	private function to_url( $path ) {
		return home_url( '/' . ltrim( (string) $path, '/' ) );
	}

	public function login( $redirect_to, $requested, $user ) {
		$path = (string) $this->get( 'login_path', '' );
		if ( '' === $path || ! ( $user instanceof WP_User ) ) {
			return $redirect_to;
		}
		return $this->user_has_role( $this->get( 'login_roles', array() ), $user ) ? $this->to_url( $path ) : $redirect_to;
	}

	public function logout( $redirect_to, $requested, $user ) {
		$path = (string) $this->get( 'logout_path', '' );
		if ( '' === $path || ! ( $user instanceof WP_User ) ) {
			return $redirect_to;
		}
		return $this->user_has_role( $this->get( 'logout_roles', array() ), $user ) ? $this->to_url( $path ) : $redirect_to;
	}
}

return new TF_Mod_Login_Redirects();

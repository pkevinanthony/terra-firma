<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Login_ID_Type extends TF_Module {

	public $id       = 'login_id_type';
	public $category = 'login';

	public function title() {
		return __( 'Login ID Type', 'terra-firma' );
	}

	public function description() {
		return __( 'Choose whether people log in with their username, their email address, or either.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array(
				'key'     => 'type',
				'type'    => 'select',
				'label'   => __( 'Log in with', 'terra-firma' ),
				'options' => array(
					'both'     => __( 'Username or email (WordPress default)', 'terra-firma' ),
					'username' => __( 'Username only', 'terra-firma' ),
					'email'    => __( 'Email address only', 'terra-firma' ),
				),
				'default' => 'email',
			),
		);
	}

	public function init() {
		$type = (string) $this->get( 'type', 'email' );
		if ( 'username' === $type ) {
			remove_filter( 'authenticate', 'wp_authenticate_email_password', 20 );
		} elseif ( 'email' === $type ) {
			remove_filter( 'authenticate', 'wp_authenticate_username_password', 20 );
		}
		if ( 'both' !== $type ) {
			add_filter( 'gettext', array( $this, 'label' ), 20, 3 );
		}
	}

	public function label( $translation, $text, $domain ) {
		if ( 'default' !== $domain || 'Username or Email Address' !== $text ) {
			return $translation;
		}
		global $pagenow;
		if ( 'wp-login.php' !== $pagenow && ! did_action( 'login_init' ) ) {
			return $translation;
		}
		return 'email' === $this->get( 'type', 'email' ) ? __( 'Email Address', 'terra-firma' ) : __( 'Username', 'terra-firma' );
	}
}

return new TF_Mod_Login_ID_Type();

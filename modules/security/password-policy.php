<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Password_Policy extends TF_Module {

	public $id       = 'password_policy';
	public $category = 'security';

	public function title() {
		return __( 'Password Policy', 'terra-firma' );
	}

	public function description() {
		return __( 'Require strong passwords whenever users set or change one (profile, registration and password reset). Existing passwords keep working.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 'min', 'type' => 'number', 'label' => __( 'Minimum length', 'terra-firma' ), 'default' => 12, 'min' => 6, 'max' => 64 ),
			array(
				'key'     => 'rules',
				'type'    => 'multicheck',
				'label'   => __( 'Must include', 'terra-firma' ),
				'options' => array(
					'lower'   => __( 'Lowercase letter', 'terra-firma' ),
					'upper'   => __( 'Uppercase letter', 'terra-firma' ),
					'number'  => __( 'Number', 'terra-firma' ),
					'special' => __( 'Symbol', 'terra-firma' ),
				),
				'default' => array( 'lower', 'upper', 'number' ),
			),
			array(
				'key'     => 'roles',
				'type'    => 'multicheck',
				'label'   => __( 'Apply to', 'terra-firma' ),
				'options' => $this->role_options(),
				'default' => array_keys( $this->role_options() ),
			),
		);
	}

	public function init() {
		add_action( 'user_profile_update_errors', array( $this, 'profile' ), 10, 3 );
		add_action( 'validate_password_reset', array( $this, 'reset' ), 10, 2 );
		add_filter( 'registration_errors', array( $this, 'register' ), 10, 3 );
		add_action( 'login_enqueue_scripts', array( $this, 'hint' ) );
		add_action( 'admin_print_footer_scripts-profile.php', array( $this, 'hint_admin' ) );
		add_action( 'admin_print_footer_scripts-user-edit.php', array( $this, 'hint_admin' ) );
		add_action( 'admin_print_footer_scripts-user-new.php', array( $this, 'hint_admin' ) );
	}

	/** @return string[] Problems with the password. */
	public function problems( $pass ) {
		$out   = array();
		$min   = (int) $this->get( 'min', 12 );
		$rules = (array) $this->get( 'rules', array() );
		if ( strlen( $pass ) < $min ) {
			/* translators: %d: characters */
			$out[] = sprintf( __( 'at least %d characters', 'terra-firma' ), $min );
		}
		if ( in_array( 'lower', $rules, true ) && ! preg_match( '/[a-z]/', $pass ) ) {
			$out[] = __( 'a lowercase letter', 'terra-firma' );
		}
		if ( in_array( 'upper', $rules, true ) && ! preg_match( '/[A-Z]/', $pass ) ) {
			$out[] = __( 'an uppercase letter', 'terra-firma' );
		}
		if ( in_array( 'number', $rules, true ) && ! preg_match( '/[0-9]/', $pass ) ) {
			$out[] = __( 'a number', 'terra-firma' );
		}
		if ( in_array( 'special', $rules, true ) && ! preg_match( '/[^a-zA-Z0-9]/', $pass ) ) {
			$out[] = __( 'a symbol', 'terra-firma' );
		}
		return $out;
	}

	private function applies( $roles ) {
		$apply = (array) $this->get( 'roles', array() );
		return ! $apply || array_intersect( (array) $roles, $apply );
	}

	private function add_error( $errors, $problems ) {
		/* translators: %s: list of requirements */
		$errors->add( 'tf_weak_password', sprintf( __( '<strong>Error:</strong> The password needs %s.', 'terra-firma' ), esc_html( implode( ', ', $problems ) ) ) );
	}

	public function profile( $errors, $update, $user ) {
		if ( empty( $user->user_pass ) ) {
			return;
		}
		$roles = ! empty( $user->role ) ? array( $user->role ) : ( $update ? get_userdata( $user->ID )->roles : array( get_option( 'default_role' ) ) );
		if ( $this->applies( $roles ) ) {
			$p = $this->problems( (string) $user->user_pass );
			if ( $p ) {
				$this->add_error( $errors, $p );
			}
		}
	}

	public function reset( $errors, $user ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- core verifies the reset key.
		$pass = isset( $_POST['pass1'] ) ? (string) wp_unslash( $_POST['pass1'] ) : '';
		if ( '' === $pass || ! ( $user instanceof WP_User ) || ! $this->applies( $user->roles ) ) {
			return;
		}
		$p = $this->problems( $pass );
		if ( $p ) {
			$this->add_error( $errors, $p );
		}
	}

	public function register( $errors, $login, $email ) {
		// Only relevant when a registration form collects a password.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$pass = isset( $_POST['user_pass'] ) ? (string) wp_unslash( $_POST['user_pass'] ) : '';
		if ( '' !== $pass && $this->applies( array( get_option( 'default_role' ) ) ) ) {
			$p = $this->problems( $pass );
			if ( $p ) {
				$this->add_error( $errors, $p );
			}
		}
		return $errors;
	}

	private function hint_text() {
		$min = (int) $this->get( 'min', 12 );
		$req = array();
		$map = array(
			'lower'   => __( 'a lowercase letter', 'terra-firma' ),
			'upper'   => __( 'an uppercase letter', 'terra-firma' ),
			'number'  => __( 'a number', 'terra-firma' ),
			'special' => __( 'a symbol', 'terra-firma' ),
		);
		foreach ( (array) $this->get( 'rules', array() ) as $r ) {
			if ( isset( $map[ $r ] ) ) {
				$req[] = $map[ $r ];
			}
		}
		/* translators: 1: length, 2: requirements */
		return sprintf( __( 'Passwords need at least %1$d characters%2$s.', 'terra-firma' ), $min, $req ? ', ' . implode( ', ', $req ) : '' );
	}

	public function hint() {
		wp_add_inline_script( 'user-profile', 'jQuery(function($){$(".pw-weak").after(' . wp_json_encode( '<p class="description">' . esc_html( $this->hint_text() ) . '</p>' ) . ');$(".pw-weak").remove();});' );
	}

	public function hint_admin() {
		echo '<script>jQuery(function($){$(".pw-weak").remove();$("#pass1").closest("td").append(' . wp_json_encode( '<p class="description">' . esc_html( $this->hint_text() ) . '</p>' ) . ');});</script>';
	}
}

return new TF_Mod_Password_Policy();

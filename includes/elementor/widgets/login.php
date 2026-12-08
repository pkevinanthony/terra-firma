<?php
defined( 'ABSPATH' ) || exit;

class TF_El_Login extends TF_El_Widget {

	const ID = 'login';

	public function get_icon() {
		return 'eicon-lock-user';
	}

	public function get_keywords() {
		return array( 'login', 'sign in', 'account', 'register', 'member', 'form' );
	}

	protected function register_controls() {
		$this->section( 'c_login', __( 'Sign-in form', 'terra-firma' ) );
		$this->text( 'heading', __( 'Heading', 'terra-firma' ), __( 'Sign in', 'terra-firma' ) );
		$this->text( 'user_label', __( 'Username label', 'terra-firma' ), __( 'Email or username', 'terra-firma' ) );
		$this->text( 'pass_label', __( 'Password label', 'terra-firma' ), __( 'Password', 'terra-firma' ) );
		$this->toggle( 'remember', __( '“Remember me” box', 'terra-firma' ) );
		$this->text( 'button', __( 'Button text', 'terra-firma' ), __( 'Sign in', 'terra-firma' ) );
		$this->link( 'redirect', __( 'After signing in, go to (empty stays on this page)', 'terra-firma' ) );
		$this->toggle( 'lost', __( '“Forgot your password?” link', 'terra-firma' ) );
		$this->toggle( 'register', __( '“Create an account” link (when registration is open)', 'terra-firma' ) );
		$this->end();
		$this->section( 'c_in', __( 'When already signed in', 'terra-firma' ) );
		$this->select( 'logged_in', __( 'Show', 'terra-firma' ), array( 'message' => __( 'A message and a sign-out link', 'terra-firma' ), 'nothing' => __( 'Nothing', 'terra-firma' ) ), 'message' );
		$this->text( 'welcome', __( 'Message (%s is the name)', 'terra-firma' ), __( 'You are signed in as %s.', 'terra-firma' ) );
		$this->toggle( 'preview_out', __( 'Show the sign-in form while editing', 'terra-firma' ) );
		$this->end();
		$this->section( 's_login', __( 'Form', 'terra-firma' ), 'style' );
		$this->box( 'box', '{{WRAPPER}} .tf-login' );
		$this->color( 'accent', __( 'Accent color', 'terra-firma' ), '{{WRAPPER}} .tf-login', '--tf-lg-accent' );
		$this->typo( 'label_typo', '{{WRAPPER}} .tf-login label', __( 'Label typography', 'terra-firma' ) );
		$this->end();
		$this->section( 's_btn', __( 'Button', 'terra-firma' ), 'style' );
		$this->button_style( 'btn', '{{WRAPPER}} .tf-login .button-primary' );
		$this->end();
	}

	private static function here() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		return home_url( $uri );
	}

	protected function render() {
		$s    = $this->s();
		$edit = \Elementor\Plugin::$instance->editor->is_edit_mode();
		if ( is_user_logged_in() && ! ( $edit && self::on( $s, 'preview_out' ) ) ) {
			if ( 'nothing' === $s['logged_in'] ) {
				return;
			}
			$u = wp_get_current_user();
			echo '<div class="tf-login tf-login-in"><p>' . esc_html( str_replace( '%s', $u->display_name, (string) $s['welcome'] ) ) . '</p><a class="tf-login-out" href="' . esc_url( wp_logout_url( self::here() ) ) . '">' . esc_html__( 'Sign out', 'terra-firma' ) . '</a></div>';
			return;
		}
		$to  = ! empty( $s['redirect']['url'] ) ? wp_validate_redirect( $s['redirect']['url'], self::here() ) : self::here();
		$uid = 'tf-lg-' . $this->get_id();
		echo '<div class="tf-login">';
		if ( '' !== (string) $s['heading'] ) {
			echo '<h2 class="tf-login-title">' . esc_html( $s['heading'] ) . '</h2>';
		}
		echo wp_login_form( // phpcs:ignore WordPress.Security.EscapeOutput
			array(
				'echo'           => false,
				'redirect'       => $to,
				'form_id'        => $uid,
				'id_username'    => $uid . '-user',
				'id_password'    => $uid . '-pass',
				'id_remember'    => $uid . '-remember',
				'id_submit'      => $uid . '-submit',
				'label_username' => $s['user_label'],
				'label_password' => $s['pass_label'],
				'label_log_in'   => $s['button'],
				'remember'       => self::on( $s, 'remember' ),
			)
		);
		$links = array();
		if ( self::on( $s, 'lost' ) ) {
			$links[] = '<a href="' . esc_url( wp_lostpassword_url( $to ) ) . '">' . esc_html__( 'Forgot your password?', 'terra-firma' ) . '</a>';
		}
		if ( self::on( $s, 'register' ) && get_option( 'users_can_register' ) ) {
			$links[] = '<a href="' . esc_url( wp_registration_url() ) . '">' . esc_html__( 'Create an account', 'terra-firma' ) . '</a>';
		}
		if ( $links ) {
			echo '<p class="tf-login-links">' . implode( '<span aria-hidden="true"> · </span>', $links ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</div>';
	}
}

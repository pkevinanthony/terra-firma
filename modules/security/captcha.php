<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Captcha extends TF_Module {

	public $id       = 'captcha';
	public $category = 'security';

	public function title() {
		return __( 'CAPTCHA Protection', 'terra-firma' );
	}

	public function description() {
		return __( 'Stop bots on the login, registration, lost-password and comment forms. Use Cloudflare Turnstile, Google reCAPTCHA v2, hCaptcha, or a built-in math question that needs no outside service.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array(
				'key'     => 'provider',
				'type'    => 'select',
				'label'   => __( 'Provider', 'terra-firma' ),
				'options' => array(
					'math'      => __( 'Built-in math question (no account needed)', 'terra-firma' ),
					'turnstile' => 'Cloudflare Turnstile',
					'recaptcha' => 'Google reCAPTCHA v2 (checkbox)',
					'hcaptcha'  => 'hCaptcha',
				),
				'default' => 'math',
			),
			array( 'key' => 'site_key', 'type' => 'text', 'label' => __( 'Site key', 'terra-firma' ), 'default' => '', 'description' => __( 'Not needed for the math question.', 'terra-firma' ) ),
			array( 'key' => 'secret_key', 'type' => 'password', 'label' => __( 'Secret key', 'terra-firma' ), 'default' => '' ),
			array(
				'key'     => 'forms',
				'type'    => 'multicheck',
				'label'   => __( 'Protect', 'terra-firma' ),
				'options' => array(
					'login'    => __( 'Login', 'terra-firma' ),
					'register' => __( 'Registration', 'terra-firma' ),
					'lostpass' => __( 'Lost password', 'terra-firma' ),
					'comments' => __( 'Comments (logged-out visitors)', 'terra-firma' ),
				),
				'default' => array( 'login', 'register', 'lostpass' ),
			),
		);
	}

	private function provider() {
		$p = (string) $this->get( 'provider', 'math' );
		if ( 'math' !== $p && ( '' === (string) $this->get( 'site_key', '' ) || '' === (string) $this->get( 'secret_key', '' ) ) ) {
			return 'math'; // Fall back rather than lock everyone out.
		}
		return $p;
	}

	private function on( $form ) {
		return in_array( $form, (array) $this->get( 'forms', array() ), true );
	}

	public function card_extra() {
		if ( TF_Settings::is_enabled( $this->id ) && 'math' !== $this->get( 'provider', 'math' ) && 'math' === $this->provider() ) {
			echo '<p class="description tf-warn">' . esc_html__( 'Keys are missing, so the math question is being used for now.', 'terra-firma' ) . '</p>';
		}
	}

	public function init() {
		if ( $this->on( 'login' ) ) {
			add_action( 'login_form', array( $this, 'render' ) );
			add_filter( 'authenticate', array( $this, 'check_login' ), 25, 3 );
		}
		if ( $this->on( 'register' ) ) {
			add_action( 'register_form', array( $this, 'render' ) );
			add_filter( 'registration_errors', array( $this, 'check_errors' ), 10, 1 );
		}
		if ( $this->on( 'lostpass' ) ) {
			add_action( 'lostpassword_form', array( $this, 'render' ) );
			add_action( 'lostpassword_post', array( $this, 'check_errors' ), 10, 1 );
		}
		if ( $this->on( 'comments' ) ) {
			add_action( 'comment_form_after_fields', array( $this, 'render' ) );
			add_filter( 'preprocess_comment', array( $this, 'check_comment' ), 1 );
		}
		add_action( 'login_enqueue_scripts', array( $this, 'login_css' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Rendering                                                           */
	/* ------------------------------------------------------------------ */

	private static $script_done = false;

	public function render() {
		$p   = $this->provider();
		$key = (string) $this->get( 'site_key', '' );

		if ( 'math' === $p ) {
			$a     = random_int( 1, 9 );
			$b     = random_int( 1, 9 );
			$t     = time();
			$token = $t . '|' . hash_hmac( 'sha256', ( $a + $b ) . '|' . $t, wp_salt( 'nonce' ) );
			?>
			<p class="tf-captcha tf-captcha-math">
				<label for="tf_captcha_answer">
					<?php
					/* translators: 1, 2: numbers to add */
					echo esc_html( sprintf( __( 'Quick check: what is %1$d + %2$d?', 'terra-firma' ), $a, $b ) );
					?>
				</label>
				<input type="text" name="tf_captcha_answer" id="tf_captcha_answer" class="input" inputmode="numeric" autocomplete="off" required size="4" />
				<input type="hidden" name="tf_captcha_token" value="<?php echo esc_attr( $token ); ?>" />
			</p>
			<?php
			return;
		}

		$map = array(
			'turnstile' => array( 'https://challenges.cloudflare.com/turnstile/v0/api.js', 'cf-turnstile' ),
			'recaptcha' => array( 'https://www.google.com/recaptcha/api.js', 'g-recaptcha' ),
			'hcaptcha'  => array( 'https://js.hcaptcha.com/1/api.js', 'h-captcha' ),
		);
		if ( ! self::$script_done ) {
			// Printed inline because login/register forms render after enqueue time.
			echo '<script src="' . esc_url( $map[ $p ][0] ) . '" async defer></script>'; // phpcs:ignore WordPress.WP.EnqueuedResources
			self::$script_done = true;
		}
		echo '<div class="tf-captcha ' . esc_attr( $map[ $p ][1] ) . '" data-sitekey="' . esc_attr( $key ) . '" style="margin:0 0 16px"></div>';
	}

	public function login_css() {
		echo '<style>#login{width:340px}.login .tf-captcha{transform-origin:0 0}.login .g-recaptcha{transform:scale(.97)}.tf-captcha-math input{width:80px !important}</style>';
	}

	/* ------------------------------------------------------------------ */
	/* Verification                                                        */
	/* ------------------------------------------------------------------ */

	/** @return true|string True when passed, or an error message. */
	private function verify() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- the CAPTCHA token is the check.
		$p = $this->provider();
		if ( 'math' === $p ) {
			$answer = isset( $_POST['tf_captcha_answer'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['tf_captcha_answer'] ) ) ) : '';
			$token  = isset( $_POST['tf_captcha_token'] ) ? sanitize_text_field( wp_unslash( $_POST['tf_captcha_token'] ) ) : '';
			$parts  = explode( '|', $token );
			if ( 2 !== count( $parts ) || ! ctype_digit( $answer ) ) {
				return __( 'Please answer the math question.', 'terra-firma' );
			}
			$t = (int) $parts[0];
			if ( $t < time() - HOUR_IN_SECONDS || $t > time() + 60 ) {
				return __( 'The form expired. Please try again.', 'terra-firma' );
			}
			$expected = hash_hmac( 'sha256', (int) $answer . '|' . $t, wp_salt( 'nonce' ) );
			if ( ! hash_equals( $expected, $parts[1] ) ) {
				return __( 'The math answer is not correct.', 'terra-firma' );
			}
			// Each solved question works once.
			$used = 'tf_cap_' . md5( $token );
			if ( get_transient( $used ) ) {
				return __( 'The form expired. Please try again.', 'terra-firma' );
			}
			set_transient( $used, 1, HOUR_IN_SECONDS );
			return true;
		}

		$fields = array(
			'turnstile' => array( 'cf-turnstile-response', 'https://challenges.cloudflare.com/turnstile/v0/siteverify' ),
			'recaptcha' => array( 'g-recaptcha-response', 'https://www.google.com/recaptcha/api/siteverify' ),
			'hcaptcha'  => array( 'h-captcha-response', 'https://hcaptcha.com/siteverify' ),
		);
		$response = isset( $_POST[ $fields[ $p ][0] ] ) ? sanitize_text_field( wp_unslash( $_POST[ $fields[ $p ][0] ] ) ) : '';
		// phpcs:enable
		if ( '' === $response ) {
			return __( 'Please complete the CAPTCHA.', 'terra-firma' );
		}
		$res = wp_remote_post(
			$fields[ $p ][1],
			array(
				'timeout' => 10,
				'body'    => array(
					'secret'   => (string) $this->get( 'secret_key', '' ),
					'response' => $response,
					'remoteip' => isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '',
				),
			)
		);
		if ( is_wp_error( $res ) ) {
			// Fail open on network trouble so admins aren't locked out; it's logged for debugging.
			error_log( 'Terra Firma CAPTCHA verify failed: ' . $res->get_error_message() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
			return true;
		}
		$body = json_decode( wp_remote_retrieve_body( $res ), true );
		return ! empty( $body['success'] ) ? true : __( 'CAPTCHA verification failed. Please try again.', 'terra-firma' );
	}

	private function error_text( $msg ) {
		/* translators: %s: reason */
		return sprintf( __( '<strong>Error:</strong> %s', 'terra-firma' ), esc_html( $msg ) );
	}

	public function check_login( $user, $username, $password ) {
		// Only the interactive login form; leaves XML-RPC, REST and app passwords alone.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! isset( $_POST['log'], $_POST['pwd'] ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) ) {
			return $user;
		}
		global $pagenow;
		if ( 'wp-login.php' !== $pagenow ) {
			return $user;
		}
		$ok = $this->verify();
		return true === $ok ? $user : new WP_Error( 'tf_captcha', $this->error_text( $ok ) );
	}

	public function check_errors( $errors ) {
		$ok = $this->verify();
		if ( true !== $ok && $errors instanceof WP_Error ) {
			$errors->add( 'tf_captcha', $this->error_text( $ok ) );
		}
		return $errors;
	}

	public function check_comment( $data ) {
		if ( is_user_logged_in() || ( isset( $data['comment_type'] ) && in_array( $data['comment_type'], array( 'pingback', 'trackback' ), true ) ) ) {
			return $data;
		}
		$ok = $this->verify();
		if ( true !== $ok ) {
			wp_die( esc_html( $ok ), esc_html__( 'Comment not posted', 'terra-firma' ), array( 'response' => 403, 'back_link' => true ) );
		}
		return $data;
	}
}

return new TF_Mod_Captcha();

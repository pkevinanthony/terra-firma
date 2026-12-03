<?php
defined( 'ABSPATH' ) || exit;

/**
 * Time-based one-time passwords (RFC 6238) with backup codes.
 * Works with Google Authenticator, Microsoft Authenticator, 1Password, Authy, Bitwarden, etc.
 */
class TF_Mod_Two_Factor extends TF_Module {

	public $id       = 'two_factor';
	public $category = 'security';

	const SECRET  = 'tf_2fa_secret';
	const PENDING = 'tf_2fa_pending';
	const BACKUP  = 'tf_2fa_backup';
	const LAST    = 'tf_2fa_last_step';
	const LOGIN   = 'tf_2fa_login';

	private $session_token = '';

	public function title() {
		return __( 'Two-Factor Authentication (2FA)', 'terra-firma' );
	}

	public function description() {
		return __( 'Users can protect their account with a code from an authenticator app, set up from their profile with a QR code. Includes one-time backup codes. You can require it for chosen roles.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array(
				'key'     => 'roles_allowed',
				'type'    => 'multicheck',
				'label'   => __( 'Roles that can use 2FA', 'terra-firma' ),
				'options' => $this->role_options(),
				'default' => array_keys( $this->role_options() ),
			),
			array(
				'key'         => 'roles_required',
				'type'        => 'multicheck',
				'label'       => __( 'Roles that must set it up', 'terra-firma' ),
				'options'     => $this->role_options(),
				'default'     => array(),
				'description' => __( 'These users are sent to their profile until 2FA is on.', 'terra-firma' ),
			),
			array(
				'key'         => 'issuer',
				'type'        => 'text',
				'label'       => __( 'Name shown in the authenticator app', 'terra-firma' ),
				'default'     => '',
				'placeholder' => get_bloginfo( 'name' ),
			),
		);
	}

	public function init() {
		require_once TF_DIR . 'includes/class-tf-qr.php';

		add_action( 'set_logged_in_cookie', array( $this, 'remember_token' ), 10, 6 );
		add_action( 'wp_login', array( $this, 'intercept' ), 0, 2 );
		add_action( 'login_form_tf_2fa', array( $this, 'login_step' ) );
		add_filter( 'authenticate', array( $this, 'block_xmlrpc' ), 999 );
		add_filter( 'wp_login_errors', array( $this, 'failed_notice' ) );

		add_action( 'show_user_profile', array( $this, 'profile' ) );
		add_action( 'edit_user_profile', array( $this, 'profile_other' ) );
		add_action( 'user_profile_update_errors', array( $this, 'save_own' ), 10, 3 );
		add_action( 'edit_user_profile_update', array( $this, 'save_other' ) );
		add_action( 'admin_init', array( $this, 'enforce' ) );
		add_action( 'admin_notices', array( $this, 'enforce_notice' ) );
		add_filter( 'manage_users_columns', array( $this, 'column' ) );
		add_filter( 'manage_users_custom_column', array( $this, 'cell' ), 10, 3 );
	}

	/* ------------------------------------------------------------------ */
	/* TOTP                                                                */
	/* ------------------------------------------------------------------ */

	public static function base32_encode( $bin ) {
		$alpha = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
		$bits  = '';
		foreach ( str_split( $bin ) as $c ) {
			$bits .= str_pad( decbin( ord( $c ) ), 8, '0', STR_PAD_LEFT );
		}
		$out = '';
		foreach ( str_split( $bits, 5 ) as $chunk ) {
			$out .= $alpha[ bindec( str_pad( $chunk, 5, '0' ) ) ];
		}
		return $out;
	}

	public static function base32_decode( $str ) {
		$alpha = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
		$str   = strtoupper( preg_replace( '/[^A-Za-z2-7]/', '', (string) $str ) );
		$bits  = '';
		foreach ( str_split( $str ) as $c ) {
			$bits .= str_pad( decbin( strpos( $alpha, $c ) ), 5, '0', STR_PAD_LEFT );
		}
		$out = '';
		foreach ( str_split( $bits, 8 ) as $byte ) {
			if ( 8 === strlen( $byte ) ) {
				$out .= chr( bindec( $byte ) );
			}
		}
		return $out;
	}

	public static function hotp( $key, $counter, $digits = 6 ) {
		$bin  = pack( 'N2', ( $counter >> 32 ) & 0xFFFFFFFF, $counter & 0xFFFFFFFF );
		$hash = hash_hmac( 'sha1', $bin, $key, true );
		$off  = ord( $hash[19] ) & 0x0F;
		$num  = ( ( ord( $hash[ $off ] ) & 0x7F ) << 24 ) | ( ord( $hash[ $off + 1 ] ) << 16 ) | ( ord( $hash[ $off + 2 ] ) << 8 ) | ord( $hash[ $off + 3 ] );
		return str_pad( (string) ( $num % ( 10 ** $digits ) ), $digits, '0', STR_PAD_LEFT );
	}

	/**
	 * @return int|false Matching time step, or false.
	 */
	public static function verify_totp( $secret_b32, $code, $time = null, $window = 1 ) {
		$code = preg_replace( '/\D/', '', (string) $code );
		if ( 6 !== strlen( $code ) ) {
			return false;
		}
		$key  = self::base32_decode( $secret_b32 );
		$step = (int) floor( ( null === $time ? time() : $time ) / 30 );
		for ( $i = -$window; $i <= $window; $i++ ) {
			if ( hash_equals( self::hotp( $key, $step + $i ), $code ) ) {
				return $step + $i;
			}
		}
		return false;
	}

	private function is_enabled_for( $user_id ) {
		return '' !== (string) get_user_meta( $user_id, self::SECRET, true );
	}

	private function can_use( $user ) {
		return $this->user_has_role( $this->get( 'roles_allowed', array() ), $user );
	}

	private function required_for( $user ) {
		return $this->user_has_role( $this->get( 'roles_required', array() ), $user );
	}

	private function check_code( $user_id, $code ) {
		$step = self::verify_totp( (string) get_user_meta( $user_id, self::SECRET, true ), $code );
		if ( false !== $step ) {
			if ( $step <= (int) get_user_meta( $user_id, self::LAST, true ) ) {
				return false; // Code already used.
			}
			update_user_meta( $user_id, self::LAST, $step );
			return true;
		}
		// Backup codes.
		$clean  = preg_replace( '/\D/', '', (string) $code );
		$hashes = (array) get_user_meta( $user_id, self::BACKUP, true );
		foreach ( $hashes as $i => $hash ) {
			if ( 10 === strlen( $clean ) && wp_check_password( $clean, $hash ) ) {
				unset( $hashes[ $i ] );
				update_user_meta( $user_id, self::BACKUP, array_values( $hashes ) );
				return true;
			}
		}
		return false;
	}

	private function new_backup_codes( $user_id ) {
		$codes  = array();
		$hashes = array();
		for ( $i = 0; $i < 10; $i++ ) {
			$c        = str_pad( (string) random_int( 0, 9999999999 ), 10, '0', STR_PAD_LEFT );
			$codes[]  = substr( $c, 0, 5 ) . '-' . substr( $c, 5 );
			$hashes[] = wp_hash_password( $c );
		}
		update_user_meta( $user_id, self::BACKUP, $hashes );
		return $codes;
	}

	/* ------------------------------------------------------------------ */
	/* Login                                                               */
	/* ------------------------------------------------------------------ */

	public function remember_token( $cookie, $expire, $expiration, $user_id, $scheme, $token = '' ) {
		$this->session_token = (string) $token;
	}

	public function intercept( $login, $user ) {
		if ( ! ( $user instanceof WP_User ) || ! $this->is_enabled_for( $user->ID ) ) {
			return;
		}
		// Undo the session WordPress just started.
		if ( $this->session_token ) {
			WP_Session_Tokens::get_instance( $user->ID )->destroy( $this->session_token );
		}
		wp_clear_auth_cookie();
		wp_set_current_user( 0 );

		$token = wp_generate_password( 40, false );
		// phpcs:disable WordPress.Security.NonceVerification
		update_user_meta(
			$user->ID,
			self::LOGIN,
			array(
				'hash'     => wp_hash( $token ),
				'exp'      => time() + 10 * MINUTE_IN_SECONDS,
				'tries'    => 0,
				'remember' => ! empty( $_POST['rememberme'] ),
				'redirect' => isset( $_REQUEST['redirect_to'] ) ? esc_url_raw( wp_unslash( $_REQUEST['redirect_to'] ) ) : '',
			)
		);
		// phpcs:enable
		$url = add_query_arg(
			array(
				'action' => 'tf_2fa',
				'tf_u'   => $user->ID,
				'tf_t'   => $token,
			),
			site_url( 'wp-login.php', 'login' )
		);
		wp_safe_redirect( $url );
		exit;
	}

	public function login_step() {
		// phpcs:disable WordPress.Security.NonceVerification -- the one-time login token is the CSRF protection here.
		$uid   = isset( $_REQUEST['tf_u'] ) ? (int) $_REQUEST['tf_u'] : 0;
		$token = isset( $_REQUEST['tf_t'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['tf_t'] ) ) : '';
		$state = $uid ? get_user_meta( $uid, self::LOGIN, true ) : null;

		if ( ! is_array( $state ) || ! hash_equals( $state['hash'], wp_hash( $token ) ) || $state['exp'] < time() ) {
			wp_safe_redirect( wp_login_url() );
			exit;
		}

		$error = '';
		if ( 'POST' === ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '' ) && isset( $_POST['tf_code'] ) ) {
			$code = sanitize_text_field( wp_unslash( $_POST['tf_code'] ) );
			if ( $this->check_code( $uid, $code ) ) {
				delete_user_meta( $uid, self::LOGIN );
				wp_set_auth_cookie( $uid, (bool) $state['remember'], is_ssl() );
				$user = get_userdata( $uid );
				wp_set_current_user( $uid );
				$to = $state['redirect'] ? $state['redirect'] : admin_url();
				$to = apply_filters( 'login_redirect', $to, $state['redirect'], $user );
				if ( ( empty( $to ) || admin_url() === $to ) && ! $user->has_cap( 'edit_posts' ) ) {
					$to = $user->has_cap( 'read' ) ? admin_url( 'profile.php' ) : home_url();
				}
				wp_safe_redirect( $to );
				exit;
			}
			$state['tries']++;
			if ( $state['tries'] >= 5 ) {
				delete_user_meta( $uid, self::LOGIN );
				wp_safe_redirect( add_query_arg( 'tf_2fa_failed', 1, wp_login_url() ) );
				exit;
			}
			update_user_meta( $uid, self::LOGIN, $state );
			$error = __( 'That code is not valid. Try again.', 'terra-firma' );
		}
		// phpcs:enable

		$err = new WP_Error();
		if ( $error ) {
			$err->add( 'tf_2fa', $error );
		}
		login_header( __( 'Two-factor authentication', 'terra-firma' ), '', $err );
		?>
		<form name="tf2faform" id="loginform" method="post" action="<?php echo esc_url( site_url( 'wp-login.php?action=tf_2fa', 'login_post' ) ); ?>">
			<input type="hidden" name="tf_u" value="<?php echo (int) $uid; ?>" />
			<input type="hidden" name="tf_t" value="<?php echo esc_attr( $token ); ?>" />
			<p><?php esc_html_e( 'Enter the 6-digit code from your authenticator app, or one of your backup codes.', 'terra-firma' ); ?></p>
			<p>
				<label for="tf_code"><?php esc_html_e( 'Code', 'terra-firma' ); ?></label>
				<input type="text" name="tf_code" id="tf_code" class="input" inputmode="numeric" autocomplete="one-time-code" autofocus required size="20" />
			</p>
			<p class="submit"><input type="submit" class="button button-primary button-large" value="<?php esc_attr_e( 'Verify', 'terra-firma' ); ?>" /></p>
		</form>
		<?php
		login_footer( 'tf_code' );
		exit;
	}

	public function failed_notice( $errors ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['tf_2fa_failed'] ) && $errors instanceof WP_Error ) {
			$errors->add( 'tf_2fa_failed', __( 'Too many wrong two-factor codes. Please log in again.', 'terra-firma' ) );
		}
		return $errors;
	}

	public function block_xmlrpc( $user ) {
		if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST && $user instanceof WP_User && $this->is_enabled_for( $user->ID ) && ! did_action( 'application_password_did_authenticate' ) ) {
			return new WP_Error( 'tf_2fa_required', __( 'Two-factor authentication is on for this account. Use an application password.', 'terra-firma' ) );
		}
		return $user;
	}

	/* ------------------------------------------------------------------ */
	/* Profile                                                             */
	/* ------------------------------------------------------------------ */

	private function issuer() {
		$i = (string) $this->get( 'issuer', '' );
		return '' !== $i ? $i : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	}

	public function profile( $user ) {
		if ( ! $this->can_use( $user ) && ! $this->is_enabled_for( $user->ID ) ) {
			return;
		}
		wp_nonce_field( 'tf_2fa_profile', 'tf_2fa_nonce' );
		echo '<h2 id="tf-2fa">' . esc_html__( 'Two-factor authentication', 'terra-firma' ) . '</h2>';
		echo '<table class="form-table" role="presentation"><tr><th>' . esc_html__( 'Status', 'terra-firma' ) . '</th><td>';

		$codes = get_transient( 'tf_2fa_codes_' . $user->ID );
		if ( $codes ) {
			delete_transient( 'tf_2fa_codes_' . $user->ID );
			echo '<div class="notice notice-success inline tf-keep"><p><strong>' . esc_html__( 'Save these backup codes somewhere safe. Each works once, and they won’t be shown again.', 'terra-firma' ) . '</strong></p>';
			echo '<pre style="font-size:15px;line-height:1.7">' . esc_html( implode( "\n", $codes ) ) . '</pre></div>';
		}

		if ( $this->is_enabled_for( $user->ID ) ) {
			$left = count( (array) get_user_meta( $user->ID, self::BACKUP, true ) );
			echo '<p><strong style="color:#00a32a">' . esc_html__( 'On', 'terra-firma' ) . '</strong> — ';
			/* translators: %d: number of codes */
			echo esc_html( sprintf( _n( '%d backup code left.', '%d backup codes left.', $left, 'terra-firma' ), $left ) ) . '</p>';
			echo '<p><label><input type="checkbox" name="tf_2fa_regen" value="1" /> ' . esc_html__( 'Make new backup codes', 'terra-firma' ) . '</label></p>';
			if ( ! $this->required_for( $user ) ) {
				echo '<p><label><input type="checkbox" name="tf_2fa_disable" value="1" /> ' . esc_html__( 'Turn off two-factor authentication', 'terra-firma' ) . '</label></p>';
			}
			echo '<p><label for="tf_2fa_confirm">' . esc_html__( 'To make either change, enter a current code:', 'terra-firma' ) . '</label><br /><input type="text" id="tf_2fa_confirm" name="tf_2fa_confirm" inputmode="numeric" autocomplete="one-time-code" class="regular-text" /></p>';
		} else {
			$secret = (string) get_user_meta( $user->ID, self::PENDING, true );
			if ( '' === $secret ) {
				$secret = self::base32_encode( random_bytes( 20 ) );
				update_user_meta( $user->ID, self::PENDING, $secret );
			}
			$issuer = $this->issuer();
			$uri    = 'otpauth://totp/' . rawurlencode( $issuer ) . ':' . rawurlencode( $user->user_email ) . '?secret=' . $secret . '&issuer=' . rawurlencode( $issuer ) . '&algorithm=SHA1&digits=6&period=30';
			echo '<p><strong style="color:#b32d2e">' . esc_html__( 'Off', 'terra-firma' ) . '</strong></p>';
			echo '<ol><li>' . esc_html__( 'Scan this QR code with your authenticator app:', 'terra-firma' ) . '<br />';
			echo TF_QR::svg( $uri, 4, __( 'QR code for your authenticator app', 'terra-firma' ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- generated SVG with escaped label.
			echo '<br />' . esc_html__( 'Or enter this key by hand:', 'terra-firma' ) . ' <code style="font-size:14px;letter-spacing:1px">' . esc_html( trim( chunk_split( $secret, 4, ' ' ) ) ) . '</code></li>';
			echo '<li><label for="tf_2fa_code">' . esc_html__( 'Enter the 6-digit code it shows, then click Update Profile:', 'terra-firma' ) . '</label><br /><input type="text" id="tf_2fa_code" name="tf_2fa_code" inputmode="numeric" autocomplete="one-time-code" class="regular-text" /></li></ol>';
		}
		echo '</td></tr></table>';
	}

	public function profile_other( $user ) {
		if ( ! current_user_can( 'edit_users' ) ) {
			return;
		}
		wp_nonce_field( 'tf_2fa_other_' . $user->ID, 'tf_2fa_other_nonce' );
		echo '<h2>' . esc_html__( 'Two-factor authentication', 'terra-firma' ) . '</h2><table class="form-table" role="presentation"><tr><th>' . esc_html__( 'Status', 'terra-firma' ) . '</th><td>';
		if ( $this->is_enabled_for( $user->ID ) ) {
			echo '<p><strong style="color:#00a32a">' . esc_html__( 'On', 'terra-firma' ) . '</strong></p>';
			echo '<p><label><input type="checkbox" name="tf_2fa_reset" value="1" /> ' . esc_html__( 'Reset (turn off) two-factor for this user, e.g. if they lost their phone', 'terra-firma' ) . '</label></p>';
		} else {
			echo '<p>' . esc_html__( 'Off. Users set this up from their own profile.', 'terra-firma' ) . '</p>';
		}
		echo '</td></tr></table>';
	}

	public function save_own( $errors, $update, $user ) {
		if ( ! $update || get_current_user_id() !== (int) $user->ID || ! isset( $_POST['tf_2fa_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tf_2fa_nonce'] ) ), 'tf_2fa_profile' ) ) {
			return;
		}
		$uid = (int) $user->ID;

		if ( $this->is_enabled_for( $uid ) ) {
			$regen   = ! empty( $_POST['tf_2fa_regen'] );
			$disable = ! empty( $_POST['tf_2fa_disable'] ) && ! $this->required_for( get_userdata( $uid ) );
			if ( ! $regen && ! $disable ) {
				return;
			}
			$confirm = isset( $_POST['tf_2fa_confirm'] ) ? sanitize_text_field( wp_unslash( $_POST['tf_2fa_confirm'] ) ) : '';
			if ( ! $this->check_code( $uid, $confirm ) ) {
				$errors->add( 'tf_2fa', __( '<strong>Error:</strong> Enter a valid two-factor code to change those settings.', 'terra-firma' ) );
				return;
			}
			if ( $disable ) {
				foreach ( array( self::SECRET, self::BACKUP, self::LAST, self::PENDING ) as $k ) {
					delete_user_meta( $uid, $k );
				}
			} elseif ( $regen ) {
				set_transient( 'tf_2fa_codes_' . $uid, $this->new_backup_codes( $uid ), 10 * MINUTE_IN_SECONDS );
			}
			return;
		}

		$code = isset( $_POST['tf_2fa_code'] ) ? sanitize_text_field( wp_unslash( $_POST['tf_2fa_code'] ) ) : '';
		if ( '' === $code ) {
			return;
		}
		$pending = (string) get_user_meta( $uid, self::PENDING, true );
		$step    = self::verify_totp( $pending, $code );
		if ( false === $step ) {
			$errors->add( 'tf_2fa', __( '<strong>Error:</strong> That two-factor code didn’t match. Check your phone’s clock and try the newest code.', 'terra-firma' ) );
			return;
		}
		update_user_meta( $uid, self::SECRET, $pending );
		update_user_meta( $uid, self::LAST, $step );
		delete_user_meta( $uid, self::PENDING );
		set_transient( 'tf_2fa_codes_' . $uid, $this->new_backup_codes( $uid ), 10 * MINUTE_IN_SECONDS );
	}

	public function save_other( $user_id ) {
		if ( ! current_user_can( 'edit_users' ) || ! isset( $_POST['tf_2fa_other_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tf_2fa_other_nonce'] ) ), 'tf_2fa_other_' . $user_id ) ) {
			return;
		}
		if ( ! empty( $_POST['tf_2fa_reset'] ) ) {
			foreach ( array( self::SECRET, self::BACKUP, self::LAST, self::PENDING, self::LOGIN ) as $k ) {
				delete_user_meta( $user_id, $k );
			}
		}
	}

	public function enforce() {
		if ( wp_doing_ajax() || ! is_user_logged_in() ) {
			return;
		}
		$user = wp_get_current_user();
		if ( ! $this->required_for( $user ) || $this->is_enabled_for( $user->ID ) ) {
			return;
		}
		global $pagenow;
		if ( in_array( $pagenow, array( 'profile.php', 'admin-post.php' ), true ) ) {
			return;
		}
		wp_safe_redirect( admin_url( 'profile.php#tf-2fa' ) );
		exit;
	}

	public function enforce_notice() {
		global $pagenow;
		$user = wp_get_current_user();
		if ( 'profile.php' === $pagenow && $this->required_for( $user ) && ! $this->is_enabled_for( $user->ID ) ) {
			echo '<div class="notice notice-warning tf-keep"><p><strong>' . esc_html__( 'Please set up two-factor authentication below to continue using the dashboard.', 'terra-firma' ) . '</strong></p></div>';
		}
	}

	public function column( $cols ) {
		$cols['tf_2fa'] = '2FA';
		return $cols;
	}

	public function cell( $out, $col, $user_id ) {
		if ( 'tf_2fa' === $col ) {
			return $this->is_enabled_for( $user_id ) ? '<span style="color:#00a32a">' . esc_html__( 'On', 'terra-firma' ) . '</span>' : '—';
		}
		return $out;
	}
}

return new TF_Mod_Two_Factor();

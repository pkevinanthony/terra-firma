<?php
defined( 'ABSPATH' ) || exit;

/**
 * Two-factor sign-in for the people who work on the site: an authenticator app (RFC 6238),
 * text-message codes through Twilio Verify, email codes, and one-time backup codes.
 * Member roles never get it. The rollout wizard (Terra Firma → Two-factor) sets who must use it,
 * by when, and with which methods; after the deadline an administrator can give a 24-hour pass.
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

	/** Set while a passkey sign-in finishes, so the password step's second factor isn't asked for. */
	private $passkey_done = false;

	public function title() {
		return __( 'Two-Factor Authentication (2FA)', 'terra-firma' );
	}

	public function description() {
		return __( 'A second sign-in step for the people who work on your site: a passkey, an authenticator app, a text message (Twilio) or an email code, plus backup codes. Passkeys can also sign people in without a password. A setup wizard rolls it out with a deadline, reminders and a 24-hour pass for anyone locked out. Members never see it.', 'terra-firma' );
	}

	public function fields() {
		$staff = TF_2FA::staff_roles();
		return array(
			array( 'key' => 'roles_allowed', 'type' => 'multicheck', 'label' => __( 'Staff roles that can use 2FA', 'terra-firma' ), 'options' => $staff, 'default' => array_keys( $staff ), 'description' => __( 'Only roles that can write or manage content are listed. Members and customers never get 2FA.', 'terra-firma' ) ),
			array( 'key' => 'roles_required', 'type' => 'multicheck', 'label' => __( 'Roles that must set it up', 'terra-firma' ), 'options' => $staff, 'default' => array() ),
			array( 'key' => 'allow_passkey', 'type' => 'checkbox', 'label' => __( 'Allow passkeys (Face ID, Touch ID, Windows Hello, security keys)', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'passkey_login', 'type' => 'checkbox', 'label' => __( 'Show “Sign in with a passkey” on the login screen (no password needed)', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'allow_sms', 'type' => 'checkbox', 'label' => __( 'Allow text-message codes (Twilio Verify)', 'terra-firma' ), 'default' => false ),
			array( 'key' => 'allow_email', 'type' => 'checkbox', 'label' => __( 'Allow email codes', 'terra-firma' ), 'default' => false ),
			array( 'key' => 'admins_app_only', 'type' => 'checkbox', 'label' => __( 'Administrators must use a passkey or the authenticator app (no text or email codes)', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'twilio_sid', 'type' => 'text', 'label' => __( 'Twilio Account SID', 'terra-firma' ), 'default' => '', 'placeholder' => 'AC…', 'secret' => true ),
			array( 'key' => 'twilio_token', 'type' => 'password', 'label' => __( 'Twilio Auth Token', 'terra-firma' ), 'default' => '' ),
			array( 'key' => 'twilio_service', 'type' => 'text', 'label' => __( 'Twilio Verify Service SID', 'terra-firma' ), 'default' => '', 'placeholder' => 'VA…', 'secret' => true ),
			array( 'key' => 'start', 'type' => 'text', 'label' => __( 'Required from (YYYY-MM-DD)', 'terra-firma' ), 'default' => '', 'placeholder' => wp_date( 'Y-m-d' ) ),
			array( 'key' => 'grace', 'type' => 'number', 'label' => __( 'Days each person has to set it up', 'terra-firma' ), 'default' => 14, 'min' => 0, 'max' => 90 ),
			array( 'key' => 'remember_days', 'type' => 'number', 'label' => __( 'Remember a trusted device for (days, 0 = always ask)', 'terra-firma' ), 'default' => 30, 'min' => 0, 'max' => 90 ),
			array( 'key' => 'reminders', 'type' => 'checkbox', 'label' => __( 'Email reminders 7, 3 and 1 days before the deadline', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'issuer', 'type' => 'text', 'label' => __( 'Name shown in the authenticator app', 'terra-firma' ), 'default' => '', 'placeholder' => get_bloginfo( 'name' ) ),
		);
	}

	public function card_extra() {
		echo '<p><a class="tf-btn tf-btn-primary" href="' . esc_url( TF_2FA::dashboard_url() ) . '">' . esc_html__( 'Open the 2FA rollout wizard', 'terra-firma' ) . '</a></p>';
	}

	public function init() {
		require_once TF_DIR . 'includes/class-tf-qr.php';

		add_action( 'set_logged_in_cookie', array( $this, 'remember_token' ), 10, 6 );
		add_action( 'wp_login', array( $this, 'intercept' ), 0, 2 );
		add_action( 'login_form_tf_2fa', array( $this, 'login_step' ) );
		add_filter( 'authenticate', array( $this, 'block_xmlrpc' ), 999 );
		add_filter( 'wp_login_errors', array( $this, 'failed_notice' ) );

		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_post_tf_2fa_user', array( $this, 'user_action' ) );
		add_action( 'show_user_profile', array( $this, 'profile' ) );
		add_action( 'edit_user_profile', array( $this, 'profile_other' ) );
		add_action( 'edit_user_profile_update', array( $this, 'save_other' ) );
		add_action( 'admin_init', array( $this, 'enforce' ), 1 );
		add_action( 'admin_notices', array( $this, 'banner' ) );
		add_filter( 'manage_users_columns', array( $this, 'column' ) );
		add_filter( 'manage_users_custom_column', array( $this, 'cell' ), 10, 3 );
		add_action( 'wp_ajax_tf_pk_reg_options', array( $this, 'ajax_reg_options' ) );
		if ( $this->get( 'allow_passkey', true ) && $this->get( 'passkey_login', true ) && TF_Passkey::available() ) {
			add_action( 'login_form', array( $this, 'passkey_button' ) );
			add_action( 'wp_ajax_nopriv_tf_pk_login_options', array( $this, 'ajax_login_options' ) );
			add_action( 'wp_ajax_tf_pk_login_options', array( $this, 'ajax_login_options' ) );
			add_action( 'login_form_tf_passkey', array( $this, 'passkey_login' ) );
			add_filter( 'wp_login_errors', array( $this, 'passkey_failed_notice' ) );
		}
		add_action( 'tf_2fa_daily', array( 'TF_2FA', 'cron' ) );
		if ( ! wp_next_scheduled( 'tf_2fa_daily' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'tf_2fa_daily' );
		}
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
		return (bool) TF_2FA::enrolled( $user_id );
	}

	private function issuer() {
		$i = (string) $this->get( 'issuer', '' );
		return '' !== $i ? $i : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	}

	private function check_app( $user_id, $code ) {
		$step = self::verify_totp( (string) get_user_meta( $user_id, self::SECRET, true ), $code );
		if ( false === $step || $step <= (int) get_user_meta( $user_id, self::LAST, true ) ) {
			return false; // Wrong, or already used.
		}
		update_user_meta( $user_id, self::LAST, $step );
		return true;
	}

	private function check_backup( $user_id, $code ) {
		$clean  = preg_replace( '/\D/', '', (string) $code );
		$hashes = (array) get_user_meta( $user_id, self::BACKUP, true );
		if ( 10 !== strlen( $clean ) ) {
			return false;
		}
		foreach ( $hashes as $i => $hash ) {
			if ( $hash && wp_check_password( $clean, $hash ) ) {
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

	/** Methods offered at sign-in. If a policy change left none usable, fall back to what still works. */
	private function login_methods( $user ) {
		$m = TF_2FA::usable( $user );
		if ( ! $m ) {
			foreach ( TF_2FA::enrolled( $user->ID ) as $e ) {
				if ( 'sms' !== $e || TF_2FA::twilio_ready() ) {
					$m[] = $e;
				}
			}
		}
		if ( TF_2FA::backup_left( $user->ID ) ) {
			$m[] = 'backup';
		}
		return $m;
	}

	/* ------------------------------------------------------------------ */
	/* Sign-in                                                             */
	/* ------------------------------------------------------------------ */

	public function remember_token( $cookie, $expire, $expiration, $user_id, $scheme, $token = '' ) {
		$this->session_token = (string) $token;
	}

	public function intercept( $login, $user ) {
		if ( $this->passkey_done || ! ( $user instanceof WP_User ) || ! $this->is_enabled_for( $user->ID ) || TF_2FA::is_trusted( $user->ID ) ) {
			return;
		}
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
				'exp'      => time() + 15 * MINUTE_IN_SECONDS,
				'tries'    => 0,
				'remember' => ! empty( $_POST['rememberme'] ),
				'redirect' => isset( $_REQUEST['redirect_to'] ) ? esc_url_raw( wp_unslash( $_REQUEST['redirect_to'] ) ) : '',
			)
		);
		// phpcs:enable
		wp_safe_redirect( $this->step_url( $user->ID, $token ) );
		exit;
	}

	private function step_url( $uid, $token, $args = array() ) {
		return add_query_arg( array_merge( array( 'action' => 'tf_2fa', 'tf_u' => $uid, 'tf_t' => $token ), $args ), site_url( 'wp-login.php', 'login' ) );
	}

	public function login_step() {
		// phpcs:disable WordPress.Security.NonceVerification -- the one-time login token is the CSRF protection here.
		$uid   = isset( $_REQUEST['tf_u'] ) ? (int) $_REQUEST['tf_u'] : 0;
		$token = isset( $_REQUEST['tf_t'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['tf_t'] ) ) : '';
		$state = $uid ? get_user_meta( $uid, self::LOGIN, true ) : null;
		$user  = $uid ? get_userdata( $uid ) : null;
		if ( ! $user || ! is_array( $state ) || ! hash_equals( $state['hash'], wp_hash( $token ) ) || $state['exp'] < time() ) {
			wp_safe_redirect( wp_login_url() );
			exit;
		}

		$methods = $this->login_methods( $user );
		$m       = isset( $_REQUEST['m'] ) ? sanitize_key( wp_unslash( $_REQUEST['m'] ) ) : '';
		if ( ! in_array( $m, $methods, true ) ) {
			$p = TF_2FA::primary( $user );
			$m = in_array( $p, $methods, true ) ? $p : ( $methods ? $methods[0] : 'app' );
		}
		$error  = '';
		$notice = '';
		$post   = 'POST' === ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '' );

		if ( $post && isset( $_POST['tf_code'] ) ) {
			$code = sanitize_text_field( wp_unslash( $_POST['tf_code'] ) );
			$ok   = false;
			switch ( $m ) {
				case 'passkey':
					$ok = is_int( TF_Passkey::verify( (array) json_decode( (string) wp_unslash( $_POST['tf_code'] ), true ), $uid, 'l' . $uid, false ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- JSON checked cryptographically.
					break;
				case 'app':
					$ok = $this->check_app( $uid, $code );
					break;
				case 'sms':
					$ok = TF_2FA::sms_check( (string) get_user_meta( $uid, TF_2FA::PHONE, true ), $code );
					break;
				case 'email':
					$ok = TF_2FA::email_check( $state['email'] ?? null, $uid, $code );
					break;
				case 'backup':
					$ok = $this->check_backup( $uid, $code );
					break;
			}
			if ( $ok ) {
				delete_user_meta( $uid, self::LOGIN );
				if ( ! empty( $_POST['tf_trust'] ) ) {
					TF_2FA::trust_device( $uid );
				}
				wp_set_auth_cookie( $uid, (bool) $state['remember'], is_ssl() );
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

		// Text and email codes are sent when that method is shown (and again on “Send a new code”).
		if ( in_array( $m, array( 'sms', 'email' ), true ) && ! $post ) {
			$key  = 'sent_' . $m;
			$want = empty( $state[ $key ] ) || ( ! empty( $_GET['resend'] ) && time() - (int) $state[ $key ] >= 30 );
			if ( $want ) {
				$res = 'sms' === $m ? TF_2FA::sms_send( (string) get_user_meta( $uid, TF_2FA::PHONE, true ) ) : TF_2FA::email_send( $user );
				if ( is_wp_error( $res ) ) {
					$error = $res->get_error_message();
				} else {
					$state[ $key ] = time();
					if ( 'email' === $m ) {
						$state['email'] = $res;
					}
					update_user_meta( $uid, self::LOGIN, $state );
					$notice = ! empty( $_GET['resend'] ) ? __( 'A new code is on its way.', 'terra-firma' ) : '';
				}
			}
		}
		// phpcs:enable

		$labels = TF_2FA::labels();
		$err    = new WP_Error();
		if ( $error ) {
			$err->add( 'tf_2fa', $error );
		}
		if ( $notice ) {
			$err->add( 'tf_2fa_sent', $notice, 'message' );
		}
		$pk_opts = 'passkey' === $m ? TF_Passkey::get_options( $user, 'l' . $uid ) : null;
		switch ( $m ) {
			case 'passkey':
				$help = __( 'Use the passkey on this device, your phone or your security key.', 'terra-firma' );
				break;
			case 'sms':
				/* translators: %s: masked phone */
				$help = sprintf( __( 'We texted a code to %s. Enter it below.', 'terra-firma' ), TF_2FA::mask_phone( get_user_meta( $uid, TF_2FA::PHONE, true ) ) );
				break;
			case 'email':
				/* translators: %s: masked email */
				$help = sprintf( __( 'We emailed a 6-digit code to %s. Enter it below.', 'terra-firma' ), TF_2FA::mask_email( $user->user_email ) );
				break;
			case 'backup':
				$help = __( 'Enter one of the 10-digit backup codes you saved when you set this up. Each works once.', 'terra-firma' );
				break;
			default:
				$help = __( 'Open your authenticator app and enter the 6-digit code it shows.', 'terra-firma' );
		}
		login_header( __( 'Two-step sign-in', 'terra-firma' ), '', $err );
		?>
		<form name="tf2faform" id="loginform" method="post" action="<?php echo esc_url( site_url( 'wp-login.php?action=tf_2fa', 'login_post' ) ); ?>">
			<input type="hidden" name="tf_u" value="<?php echo (int) $uid; ?>" />
			<input type="hidden" name="tf_t" value="<?php echo esc_attr( $token ); ?>" />
			<input type="hidden" name="m" value="<?php echo esc_attr( $m ); ?>" />
			<p style="margin-bottom:14px"><?php echo esc_html( $help ); ?></p>
			<?php if ( 'passkey' === $m ) : ?>
				<input type="hidden" name="tf_code" id="tf_code" value="" />
				<p><button type="button" class="button button-primary button-large tf-pk-go" style="width:100%;float:none;min-height:46px"><?php esc_html_e( 'Use my passkey', 'terra-firma' ); ?></button></p>
				<p class="tf-pk-msg" style="color:#b32d2e;margin-top:10px" aria-live="polite"></p>
				<script><?php echo TF_Passkey::js(); // phpcs:ignore WordPress.Security.EscapeOutput -- static script. ?>
				( function () {
					var opts = <?php echo wp_json_encode( $pk_opts ); ?>, f = document.getElementById( 'loginform' ), btn = f.querySelector( '.tf-pk-go' ), msg = f.querySelector( '.tf-pk-msg' );
					f.querySelector( '.submit' ).style.display = 'none';
					function go() {
						if ( ! tfPasskey.ok() ) { msg.textContent = <?php echo wp_json_encode( __( 'This browser can’t use passkeys. Choose another way below.', 'terra-firma' ) ); ?>; return; }
						msg.textContent = '';
						tfPasskey.get( JSON.parse( JSON.stringify( opts ) ) ).then( function ( r ) { f.querySelector( '#tf_code' ).value = JSON.stringify( r ); f.submit(); } )
							.catch( function () { msg.textContent = <?php echo wp_json_encode( __( 'The passkey wasn’t used. Try again, or choose another way below.', 'terra-firma' ) ); ?>; } );
					}
					btn.addEventListener( 'click', go );
				} )();
				</script>
			<?php else : ?>
			<p>
				<label for="tf_code"><?php echo esc_html( $labels[ $m ] ?? __( 'Code', 'terra-firma' ) ); ?></label>
				<input type="text" name="tf_code" id="tf_code" class="input" inputmode="numeric" autocomplete="one-time-code" autofocus required size="20" />
			</p>
			<?php endif; ?>
			<?php if ( (int) $this->get( 'remember_days', 30 ) > 0 ) : ?>
				<p class="forgetmenot"><label><input type="checkbox" name="tf_trust" value="1" />
				<?php
				/* translators: %d: days */
				echo esc_html( sprintf( __( 'Don’t ask again on this device for %d days', 'terra-firma' ), (int) $this->get( 'remember_days', 30 ) ) );
				?>
				</label></p>
			<?php endif; ?>
			<p class="submit"><input type="submit" class="button button-primary button-large" value="<?php esc_attr_e( 'Verify', 'terra-firma' ); ?>" /></p>
		</form>
		<p id="nav" class="tf-2fa-other">
			<?php
			$links = array();
			if ( in_array( $m, array( 'sms', 'email' ), true ) ) {
				$links[] = '<a href="' . esc_url( $this->step_url( $uid, $token, array( 'm' => $m, 'resend' => 1 ) ) ) . '">' . esc_html__( 'Send a new code', 'terra-firma' ) . '</a>';
			}
			foreach ( $methods as $o ) {
				if ( $o !== $m ) {
					/* translators: %s: method */
					$links[] = '<a href="' . esc_url( $this->step_url( $uid, $token, array( 'm' => $o ) ) ) . '">' . esc_html( sprintf( __( 'Use %s instead', 'terra-firma' ), strtolower( $labels[ $o ] ) ) ) . '</a>';
				}
			}
			echo implode( '<br>', $links ); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
			?>
		</p>
		<?php
		login_footer( 'passkey' === $m ? '' : 'tf_code' );
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Passkeys: sign in without a password, and the setup ceremony         */
	/* ------------------------------------------------------------------ */

	public function ajax_reg_options() {
		check_ajax_referer( 'tf_2fa_user' );
		$user = wp_get_current_user();
		if ( ! $user->ID || ! in_array( 'passkey', TF_2FA::allowed_methods( $user ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Passkeys aren’t available for your account.', 'terra-firma' ) ) );
		}
		wp_send_json_success( TF_Passkey::create_options( $user ) );
	}

	public function ajax_login_options() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$k  = 'tf_pk_ip_' . md5( $ip );
		if ( (int) get_transient( $k ) > 40 ) {
			wp_send_json_error( array(), 429 );
		}
		set_transient( $k, (int) get_transient( $k ) + 1, 10 * MINUTE_IN_SECONDS );
		$tok = wp_generate_password( 24, false );
		wp_send_json_success( array( 'token' => $tok, 'options' => TF_Passkey::get_options( null, 'p' . $tok ) ) );
	}

	public function passkey_button() {
		$url = esc_url( site_url( 'wp-login.php?action=tf_passkey', 'login_post' ) );
		?>
		<div class="tf-pk-login" hidden>
			<button type="button" class="button button-large tf-pk-btn"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="8" cy="15" r="4"/><path d="M10.85 12.15 19 4"/><path d="m18 5 2 2"/><path d="m15 8 2 2"/></svg> <?php esc_html_e( 'Sign in with a passkey', 'terra-firma' ); ?></button>
			<p class="tf-pk-or"><span><?php esc_html_e( 'or use your password', 'terra-firma' ); ?></span></p>
			<p class="tf-pk-err" aria-live="polite"></p>
		</div>
		<style>
			.tf-pk-login .tf-pk-btn{width:100%;min-height:46px;display:flex;align-items:center;justify-content:center;gap:8px;font-weight:600;margin:0}
			.tf-pk-or{display:flex;align-items:center;gap:10px;margin:16px 0 14px!important;font-size:12px;opacity:.7;text-transform:uppercase;letter-spacing:.06em}.tf-pk-or::before,.tf-pk-or::after{content:"";flex:1;height:1px;background:currentColor;opacity:.25}
			.tf-pk-err{color:#d63638;font-size:13px;margin:-6px 0 10px!important}.tf-pk-err:empty{display:none}
		</style>
		<script><?php echo TF_Passkey::js(); // phpcs:ignore WordPress.Security.EscapeOutput -- static script. ?>
		( function () {
			var box = document.querySelector( '.tf-pk-login' ), form = document.getElementById( 'loginform' );
			if ( ! box || ! form || ! tfPasskey.ok() ) { return; }
			form.insertBefore( box, form.firstChild ); box.hidden = false;
			var err = box.querySelector( '.tf-pk-err' ), ajax = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, ctl = null;
			function opts() {
				var fd = new FormData(); fd.append( 'action', 'tf_pk_login_options' );
				return fetch( ajax, { method: 'POST', body: fd, credentials: 'same-origin' } ).then( function ( r ) { return r.json(); } ).then( function ( r ) { if ( ! r.success ) { throw new Error(); } return r.data; } );
			}
			function finish( tok, res ) {
				var f = document.createElement( 'form' ); f.method = 'post'; f.action = <?php echo wp_json_encode( $url ); ?>;
				var red = form.querySelector( '[name="redirect_to"]' ), rem = form.querySelector( '[name="rememberme"]' );
				[ [ 'tf_pk_tok', tok ], [ 'tf_pk', JSON.stringify( res ) ], [ 'redirect_to', red ? red.value : '' ], [ 'rememberme', rem && rem.checked ? '1' : '' ] ].forEach( function ( p ) { var i = document.createElement( 'input' ); i.type = 'hidden'; i.name = p[0]; i.value = p[1]; f.appendChild( i ); } );
				document.body.appendChild( f ); f.submit();
			}
			// Offer saved passkeys in the username box's autofill list, where the browser supports it.
			if ( PublicKeyCredential.isConditionalMediationAvailable ) {
				PublicKeyCredential.isConditionalMediationAvailable().then( function ( yes ) {
					if ( ! yes ) { return; }
					var u = document.getElementById( 'user_login' ); if ( u ) { u.setAttribute( 'autocomplete', 'username webauthn' ); }
					opts().then( function ( d ) { ctl = new AbortController(); return tfPasskey.get( d.options, { mediation: 'conditional', signal: ctl.signal } ).then( function ( r ) { finish( d.token, r ); } ); } ).catch( function () {} );
				} );
			}
			box.querySelector( '.tf-pk-btn' ).addEventListener( 'click', function () {
				err.textContent = '';
				if ( ctl ) { ctl.abort(); ctl = null; }
				opts().then( function ( d ) { return tfPasskey.get( d.options ).then( function ( r ) { finish( d.token, r ); } ); } )
					.catch( function () { err.textContent = <?php echo wp_json_encode( __( 'No passkey was used. Try again, or sign in with your password.', 'terra-firma' ) ); ?>; } );
			} );
		} )();
		</script>
		<?php
	}

	public function passkey_login() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- the signed one-time challenge is the CSRF protection.
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['tf_pk_tok'] ) || empty( $_POST['tf_pk'] ) ) {
			wp_safe_redirect( wp_login_url() );
			exit;
		}
		$tok = preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_POST['tf_pk_tok'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$in  = (array) json_decode( (string) wp_unslash( $_POST['tf_pk'] ), true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- checked cryptographically.
		$uid = TF_Passkey::verify( $in, 0, 'p' . $tok, true );
		$user = is_int( $uid ) ? get_userdata( $uid ) : null;
		if ( ! $user || ( ! TF_2FA::can_use( $user ) && ! user_can( $user, 'edit_posts' ) ) ) {
			wp_safe_redirect( add_query_arg( 'tf_pk_failed', 1, wp_login_url() ) );
			exit;
		}
		$remember = ! empty( $_POST['rememberme'] );
		$redirect = isset( $_POST['redirect_to'] ) ? esc_url_raw( wp_unslash( $_POST['redirect_to'] ) ) : '';
		// phpcs:enable
		$this->passkey_done = true;
		wp_set_auth_cookie( $user->ID, $remember, is_ssl() );
		wp_set_current_user( $user->ID );
		do_action( 'wp_login', $user->user_login, $user );
		$to = $redirect ? $redirect : admin_url();
		$to = apply_filters( 'login_redirect', $to, $redirect, $user );
		wp_safe_redirect( $to ? $to : admin_url() );
		exit;
	}

	public function passkey_failed_notice( $errors ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['tf_pk_failed'] ) && $errors instanceof WP_Error ) {
			$errors->add( 'tf_pk_failed', __( 'That passkey couldn’t sign you in. Use your password, or set up a passkey from your account first.', 'terra-firma' ) );
		}
		return $errors;
	}

	public function failed_notice( $errors ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['tf_2fa_failed'] ) && $errors instanceof WP_Error ) {
			$errors->add( 'tf_2fa_failed', __( 'Too many wrong two-step codes. Please sign in again.', 'terra-firma' ) );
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
	/* The user's own setup page                                           */
	/* ------------------------------------------------------------------ */

	public function menu() {
		$user = wp_get_current_user();
		if ( ! TF_2FA::can_use( $user ) && ! $this->is_enabled_for( $user->ID ) ) {
			return;
		}
		$parent = current_user_can( 'list_users' ) ? 'users.php' : 'profile.php';
		add_submenu_page( $parent, __( 'Two-step sign-in', 'terra-firma' ), __( 'Two-step sign-in', 'terra-firma' ), 'read', 'tf-2fa', array( $this, 'setup_page' ) );
	}

	private function back( $msg, $bad = false, $extra = array() ) {
		wp_safe_redirect( add_query_arg( array_merge( array( 'tf_msg' => rawurlencode( $msg ), 'tf_bad' => $bad ? 1 : null ), $extra ), TF_2FA::setup_url() ) );
		exit;
	}

	/** First method set up: make backup codes and pick it as the main way to sign in. */
	private function after_enroll( $uid, $method ) {
		if ( ! TF_2FA::backup_left( $uid ) ) {
			set_transient( 'tf_2fa_codes_' . $uid, $this->new_backup_codes( $uid ), 15 * MINUTE_IN_SECONDS );
		}
		if ( ! get_user_meta( $uid, TF_2FA::PRIMARY, true ) ) {
			update_user_meta( $uid, TF_2FA::PRIMARY, $method );
		}
		delete_user_meta( $uid, TF_2FA::PASS );
	}

	public function user_action() {
		check_admin_referer( 'tf_2fa_user' );
		$user = wp_get_current_user();
		$uid  = (int) $user->ID;
		if ( ! $uid ) {
			wp_die( esc_html__( 'Please sign in.', 'terra-firma' ) );
		}
		$do      = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$allowed = TF_2FA::allowed_methods( $user );
		$code    = isset( $_POST['code'] ) ? sanitize_text_field( wp_unslash( $_POST['code'] ) ) : '';

		switch ( $do ) {
			case 'enroll_app':
				$pending = (string) get_user_meta( $uid, self::PENDING, true );
				$step    = self::verify_totp( $pending, $code );
				if ( false === $step ) {
					$this->back( __( 'That code didn’t match. Check your phone’s clock is set automatically, then try the newest code.', 'terra-firma' ), true );
				}
				update_user_meta( $uid, self::SECRET, $pending );
				update_user_meta( $uid, self::LAST, $step );
				delete_user_meta( $uid, self::PENDING );
				$this->after_enroll( $uid, 'app' );
				$this->back( __( 'Authenticator app is on.', 'terra-firma' ) );
				break;

			case 'add_passkey':
				if ( ! in_array( 'passkey', $allowed, true ) ) {
					$this->back( __( 'Passkeys aren’t available for your account.', 'terra-firma' ), true );
				}
				$res = TF_Passkey::register( $user, (array) json_decode( (string) wp_unslash( $_POST['credential'] ?? '' ), true ), isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- checked cryptographically.
				if ( is_wp_error( $res ) ) {
					$this->back( $res->get_error_message(), true );
				}
				$this->after_enroll( $uid, 'passkey' );
				$this->back( __( 'Passkey added. Next time, just use it to sign in.', 'terra-firma' ) );
				break;

			case 'remove_passkey':
				$pass = isset( $_POST['password'] ) ? (string) wp_unslash( $_POST['password'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared, not stored.
				$kid  = isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';
				if ( ! wp_check_password( $pass, $user->user_pass, $uid ) ) {
					$this->back( __( 'Enter your account password to remove a sign-in method.', 'terra-firma' ), true );
				}
				$keys = TF_Passkey::keys( $uid );
				if ( 1 === count( $keys ) && isset( $keys[ $kid ] ) && TF_2FA::required( $user ) && ! array_diff( TF_2FA::usable( $user ), array( 'passkey' ) ) ) {
					$this->back( __( 'Two-step sign-in is required for your account, so add another method before removing your last passkey.', 'terra-firma' ), true );
				}
				TF_Passkey::remove( $uid, $kid );
				if ( ! TF_2FA::enrolled( $uid ) ) {
					TF_2FA::reset( $uid );
				}
				$this->back( __( 'Passkey removed. Also delete it from your device’s password manager.', 'terra-firma' ) );
				break;

			case 'send_sms':
				if ( ! in_array( 'sms', $allowed, true ) ) {
					$this->back( __( 'Text messages aren’t available for your account.', 'terra-firma' ), true );
				}
				$phone = TF_2FA::normalize_phone( isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '' );
				if ( ! $phone ) {
					$this->back( __( 'Enter a mobile number with its country code, for example +1 555 123 4567.', 'terra-firma' ), true );
				}
				$r = TF_2FA::sms_send( $phone );
				if ( is_wp_error( $r ) ) {
					$this->back( $r->get_error_message(), true );
				}
				update_user_meta( $uid, TF_2FA::PHONE_P, $phone );
				$this->back( __( 'We sent you a text. Enter the code below.', 'terra-firma' ) );
				break;

			case 'verify_sms':
				$phone = (string) get_user_meta( $uid, TF_2FA::PHONE_P, true );
				if ( ! $phone || ! TF_2FA::sms_check( $phone, $code ) ) {
					$this->back( __( 'That code didn’t match. Try again or send a new one.', 'terra-firma' ), true );
				}
				update_user_meta( $uid, TF_2FA::PHONE, $phone );
				delete_user_meta( $uid, TF_2FA::PHONE_P );
				$this->after_enroll( $uid, 'sms' );
				$this->back( __( 'Text-message codes are on.', 'terra-firma' ) );
				break;

			case 'cancel_sms':
				delete_user_meta( $uid, TF_2FA::PHONE_P );
				$this->back( __( 'Cancelled.', 'terra-firma' ) );
				break;

			case 'send_email':
				if ( ! in_array( 'email', $allowed, true ) ) {
					$this->back( __( 'Email codes aren’t available for your account.', 'terra-firma' ), true );
				}
				$r = TF_2FA::email_send( $user );
				if ( is_wp_error( $r ) ) {
					$this->back( $r->get_error_message(), true );
				}
				update_user_meta( $uid, TF_2FA::EMAIL_P, $r );
				$this->back( __( 'We emailed you a code. Enter it below.', 'terra-firma' ) );
				break;

			case 'verify_email':
				if ( ! TF_2FA::email_check( get_user_meta( $uid, TF_2FA::EMAIL_P, true ), $uid, $code ) ) {
					$this->back( __( 'That code didn’t match or has expired. Send a new one.', 'terra-firma' ), true );
				}
				update_user_meta( $uid, TF_2FA::EMAIL_ON, 1 );
				delete_user_meta( $uid, TF_2FA::EMAIL_P );
				$this->after_enroll( $uid, 'email' );
				$this->back( __( 'Email codes are on.', 'terra-firma' ) );
				break;

			case 'remove':
				$method = isset( $_POST['method'] ) ? sanitize_key( wp_unslash( $_POST['method'] ) ) : '';
				$pass   = isset( $_POST['password'] ) ? (string) wp_unslash( $_POST['password'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- passwords are compared, not stored.
				if ( ! wp_check_password( $pass, $user->user_pass, $uid ) ) {
					$this->back( __( 'Enter your account password to remove a sign-in method.', 'terra-firma' ), true );
				}
				$left = array_diff( TF_2FA::usable( $user ), array( $method ) );
				if ( ! $left && TF_2FA::required( $user ) ) {
					$this->back( __( 'Two-step sign-in is required for your account, so add another method before removing this one.', 'terra-firma' ), true );
				}
				if ( 'app' === $method ) {
					delete_user_meta( $uid, self::SECRET );
					delete_user_meta( $uid, self::LAST );
				} elseif ( 'sms' === $method ) {
					delete_user_meta( $uid, TF_2FA::PHONE );
				} elseif ( 'email' === $method ) {
					delete_user_meta( $uid, TF_2FA::EMAIL_ON );
				}
				if ( ! TF_2FA::enrolled( $uid ) ) {
					TF_2FA::reset( $uid );
				}
				$this->back( __( 'Removed.', 'terra-firma' ) );
				break;

			case 'primary':
				$method = isset( $_POST['method'] ) ? sanitize_key( wp_unslash( $_POST['method'] ) ) : '';
				if ( in_array( $method, TF_2FA::usable( $user ), true ) ) {
					update_user_meta( $uid, TF_2FA::PRIMARY, $method );
				}
				$this->back( __( 'Saved.', 'terra-firma' ) );
				break;

			case 'regen':
				if ( ! TF_2FA::enrolled( $uid ) ) {
					$this->back( __( 'Set up a sign-in method first.', 'terra-firma' ), true );
				}
				set_transient( 'tf_2fa_codes_' . $uid, $this->new_backup_codes( $uid ), 15 * MINUTE_IN_SECONDS );
				$this->back( __( 'New backup codes made. The old ones no longer work.', 'terra-firma' ) );
				break;

			case 'forget_devices':
				delete_user_meta( $uid, TF_2FA::TRUSTED );
				$this->back( __( 'Every device will ask for a code again.', 'terra-firma' ) );
				break;

			case 'request_pass':
				if ( time() - (int) get_user_meta( $uid, TF_2FA::PASS_REQ, true ) < 12 * HOUR_IN_SECONDS ) {
					$this->back( __( 'Your request has already been sent to the administrators.', 'terra-firma' ) );
				}
				update_user_meta( $uid, TF_2FA::PASS_REQ, time() );
				$admins = get_users( array( 'role' => 'administrator', 'fields' => array( 'user_email' ) ) );
				$site   = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
				foreach ( $admins as $a ) {
					/* translators: 1: name 2: site */
					wp_mail( $a->user_email, sprintf( __( '%1$s is asking for a 24-hour pass on %2$s', 'terra-firma' ), $user->display_name, $site ), sprintf( /* translators: 1: name 2: email 3: link */ __( "%1\$s (%2\$s) missed the deadline for two-step sign-in and is locked out of the dashboard.\n\nTo let them in for 24 hours so they can set it up, open:\n\n%3\$s\n", 'terra-firma' ), $user->display_name, $user->user_email, TF_2FA::dashboard_url() ) );
				}
				$this->back( __( 'Your request was sent. You’ll get an email when an administrator lets you in.', 'terra-firma' ) );
				break;
		}
		$this->back( '' );
	}

	public function setup_page() {
		$user    = wp_get_current_user();
		$uid     = (int) $user->ID;
		$allowed = TF_2FA::allowed_methods( $user );
		$usable  = TF_2FA::usable( $user );
		$status  = TF_2FA::status( $user );
		$labels  = TF_2FA::labels();
		$nonce   = wp_nonce_field( 'tf_2fa_user', '_wpnonce', true, false );
		$post    = esc_url( admin_url( 'admin-post.php' ) );
		$form    = function ( $do, $inner, $extra = '' ) use ( $nonce, $post ) {
			return '<form method="post" action="' . $post . '" ' . $extra . '>' . $nonce . '<input type="hidden" name="action" value="tf_2fa_user" /><input type="hidden" name="do" value="' . esc_attr( $do ) . '" />' . $inner . '</form>';
		};
		$pw = '<input type="password" name="password" placeholder="' . esc_attr__( 'Your password', 'terra-firma' ) . '" autocomplete="current-password" required class="tf2-in tf2-pw" />';
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$msg = isset( $_GET['tf_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['tf_msg'] ) ) : '';
		$bad = ! empty( $_GET['tf_bad'] );
		// phpcs:enable
		?>
		<div class="wrap tf2">
			<style>
				.tf2{max-width:880px}.tf2 h1{font-size:28px;font-weight:600;margin:10px 0 4px}.tf2-lead{color:#50575e;font-size:15px;margin:0 0 20px;max-width:640px}
				.tf2-card{background:#fff;border:1px solid #dcdcde;border-radius:12px;padding:20px 22px;margin:0 0 14px}
				.tf2-card h2{display:flex;align-items:center;gap:10px;font-size:17px;margin:0 0 6px}.tf2-card p{margin:6px 0;color:#3c434a}
				.tf2-on{font-size:12px;font-weight:600;background:#e7f6ec;color:#116329;border-radius:999px;padding:2px 9px}.tf2-off{font-size:12px;font-weight:600;background:#f0f0f1;color:#50575e;border-radius:999px;padding:2px 9px}
				.tf2-row{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-top:10px}.tf2-in{min-height:38px;border-radius:8px!important;padding:4px 10px!important;font-size:15px}.tf2-code{width:150px;letter-spacing:2px;font-size:18px}
				.tf2-qr{display:flex;gap:22px;align-items:center;flex-wrap:wrap;margin-top:8px}.tf2-qr svg{width:180px;height:180px;border:1px solid #eee;border-radius:8px;padding:6px;background:#fff}
				.tf2-key{font:15px/1.4 ui-monospace,Menlo,monospace;letter-spacing:1px;background:#f6f7f7;border-radius:6px;padding:4px 8px}
				.tf2-codes{display:grid;grid-template-columns:repeat(2,max-content);gap:6px 28px;font:17px/1.5 ui-monospace,Menlo,monospace;background:#f6f7f7;border-radius:8px;padding:14px 18px;margin:10px 0}
				.tf2-alert{border-radius:10px;padding:14px 16px;margin:0 0 16px;font-size:14px}.tf2-alert.is-bad{background:#fcf0f1;border:1px solid #f0b8bd}.tf2-alert.is-ok{background:#edf7ee;border:1px solid #b6dcbc}.tf2-alert.is-warn{background:#fcf9e8;border:1px solid #f0d98c}
				.tf2 details summary{cursor:pointer;color:#2271b1;margin-top:8px}.tf2-pw{width:200px}
			</style>
			<h1><?php esc_html_e( 'Two-step sign-in', 'terra-firma' ); ?></h1>
			<p class="tf2-lead"><?php esc_html_e( 'After your password, you’ll confirm it’s you with a code. Set up at least one way below; adding a second gives you a backup if you lose your phone.', 'terra-firma' ); ?></p>

			<?php if ( $msg ) : ?>
				<div class="tf2-alert <?php echo $bad ? 'is-bad' : 'is-ok'; ?>"><?php echo esc_html( $msg ); ?></div>
			<?php endif; ?>

			<?php if ( 'overdue' === $status ) : ?>
				<div class="tf2-alert is-bad"><strong><?php esc_html_e( 'Two-step sign-in is now required for your account.', 'terra-firma' ); ?></strong> <?php esc_html_e( 'Set it up below to use the dashboard again.', 'terra-firma' ); ?>
					<?php echo $form( 'request_pass', '<button class="button" style="margin-top:8px">' . esc_html__( 'Stuck? Ask an administrator for a 24-hour pass', 'terra-firma' ) . '</button>' ); // phpcs:ignore ?>
				</div>
			<?php elseif ( 'grace' === $status || 'pass' === $status ) : ?>
				<div class="tf2-alert is-warn">
					<?php
					/* translators: %s: date */
					echo esc_html( sprintf( __( 'Required for your account by %s.', 'terra-firma' ), wp_date( get_option( 'date_format' ), TF_2FA::due( $user ) ) ) );
					?>
				</div>
			<?php endif; ?>

			<?php
			$codes = get_transient( 'tf_2fa_codes_' . $uid );
			if ( $codes ) :
				delete_transient( 'tf_2fa_codes_' . $uid );
				?>
				<div class="tf2-card" style="border-color:#b6dcbc;background:#f6fbf7">
					<h2><?php esc_html_e( 'Save your backup codes', 'terra-firma' ); ?></h2>
					<p><?php esc_html_e( 'If you lose your phone, each of these codes lets you sign in once. Print them or keep them in a password manager. They won’t be shown again.', 'terra-firma' ); ?></p>
					<div class="tf2-codes"><?php foreach ( (array) $codes as $c ) { echo '<span>' . esc_html( $c ) . '</span>'; } ?></div>
					<button type="button" class="button" onclick="navigator.clipboard&&navigator.clipboard.writeText(<?php echo esc_attr( wp_json_encode( implode( "\n", (array) $codes ) ) ); ?>);this.textContent='<?php echo esc_js( __( 'Copied', 'terra-firma' ) ); ?>'"><?php esc_html_e( 'Copy codes', 'terra-firma' ); ?></button>
				</div>
			<?php endif; ?>

			<?php // Passkeys. ?>
			<?php if ( in_array( 'passkey', $allowed, true ) || TF_Passkey::keys( $uid ) ) : ?>
				<div class="tf2-card tf2-pk">
					<h2><?php echo esc_html( $labels['passkey'] ); ?> <?php echo in_array( 'passkey', $usable, true ) ? '<span class="tf2-on">' . esc_html__( 'On', 'terra-firma' ) . '</span>' : '<span class="tf2-off">' . esc_html__( 'Easiest', 'terra-firma' ) . '</span>'; ?></h2>
					<p><?php esc_html_e( 'Sign in with Face ID, Touch ID, Windows Hello, your phone or a security key. Nothing to type, and it can’t be phished.', 'terra-firma' ); ?></p>
					<?php
					foreach ( TF_Passkey::keys( $uid ) as $kid => $k ) :
						?>
						<div class="tf2-row" style="justify-content:space-between;border-top:1px solid #f0f0f1;padding-top:10px">
							<div><strong><?php echo esc_html( $k['name'] ); ?></strong><br><span class="description">
							<?php
							/* translators: 1: date 2: date or "never" */
							echo esc_html( sprintf( __( 'Added %1$s · last used %2$s', 'terra-firma' ), wp_date( get_option( 'date_format' ), (int) $k['created'] ), $k['used'] ? wp_date( get_option( 'date_format' ), (int) $k['used'] ) : __( 'never', 'terra-firma' ) ) );
							echo ! empty( $k['synced'] ) ? ' · ' . esc_html__( 'synced across your devices', 'terra-firma' ) : '';
							?>
							</span></div>
							<details><summary><?php esc_html_e( 'Remove', 'terra-firma' ); ?></summary><?php echo $form( 'remove_passkey', '<div class="tf2-row"><input type="hidden" name="key" value="' . esc_attr( $kid ) . '" />' . $pw . '<button class="button">' . esc_html__( 'Remove passkey', 'terra-firma' ) . '</button></div>' ); // phpcs:ignore ?></details>
						</div>
					<?php endforeach; ?>
					<?php if ( in_array( 'passkey', $allowed, true ) ) : ?>
						<?php echo $form( 'add_passkey', '<input type="hidden" name="credential" value="" /><div class="tf2-row"><input name="name" class="tf2-in" placeholder="' . esc_attr__( 'Name (optional), e.g. Work laptop', 'terra-firma' ) . '" maxlength="60" /><button type="button" class="button button-primary tf2-pk-add">' . esc_html( TF_Passkey::keys( $uid ) ? __( 'Add another passkey', 'terra-firma' ) : __( 'Create a passkey', 'terra-firma' ) ) . '</button></div><p class="tf2-pk-msg" style="color:#b32d2e" aria-live="polite"></p>', 'class="tf2-pk-form"' ); // phpcs:ignore ?>
						<script><?php echo TF_Passkey::js(); // phpcs:ignore WordPress.Security.EscapeOutput -- static script. ?>
						( function () {
							var f = document.querySelector( '.tf2-pk-form' ); if ( ! f ) { return; }
							var msg = f.querySelector( '.tf2-pk-msg' );
							if ( ! tfPasskey.ok() ) { msg.textContent = <?php echo wp_json_encode( __( 'This browser can’t create passkeys. Try Safari, Chrome, Edge or Firefox on an up-to-date device.', 'terra-firma' ) ); ?>; f.querySelector( 'button' ).disabled = true; return; }
							f.querySelector( '.tf2-pk-add' ).addEventListener( 'click', function () {
								msg.textContent = '';
								var fd = new FormData(); fd.append( 'action', 'tf_pk_reg_options' ); fd.append( '_wpnonce', f.querySelector( '[name="_wpnonce"]' ).value );
								fetch( ajaxurl, { method: 'POST', body: fd, credentials: 'same-origin' } ).then( function ( r ) { return r.json(); } ).then( function ( r ) {
									if ( ! r.success ) { throw new Error( r.data && r.data.message ); }
									return tfPasskey.create( r.data );
								} ).then( function ( cred ) { f.querySelector( '[name="credential"]' ).value = JSON.stringify( cred ); f.submit(); } )
									.catch( function ( e ) { msg.textContent = ( e && e.name === 'InvalidStateError' ) ? <?php echo wp_json_encode( __( 'This device already has a passkey for your account.', 'terra-firma' ) ); ?> : ( e && e.message && e.name === 'Error' ? e.message : <?php echo wp_json_encode( __( 'No passkey was created. Try again when you’re ready.', 'terra-firma' ) ); ?> ); } );
							} );
						} )();
						</script>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<?php // Authenticator app. ?>
			<div class="tf2-card">
				<h2><?php echo esc_html( $labels['app'] ); ?> <?php echo in_array( 'app', $usable, true ) ? '<span class="tf2-on">' . esc_html__( 'On', 'terra-firma' ) . '</span>' : ''; ?></h2>
				<?php if ( in_array( 'app', TF_2FA::enrolled( $uid ), true ) ) : ?>
					<p><?php esc_html_e( 'Codes come from the app on your phone, even without signal.', 'terra-firma' ); ?></p>
					<details><summary><?php esc_html_e( 'Remove', 'terra-firma' ); ?></summary><?php echo $form( 'remove', '<div class="tf2-row"><input type="hidden" name="method" value="app" />' . $pw . '<button class="button">' . esc_html__( 'Remove the app', 'terra-firma' ) . '</button></div>' ); // phpcs:ignore ?></details>
				<?php
				else :
					$secret = (string) get_user_meta( $uid, self::PENDING, true );
					if ( '' === $secret ) {
						$secret = self::base32_encode( random_bytes( 20 ) );
						update_user_meta( $uid, self::PENDING, $secret );
					}
					$issuer = $this->issuer();
					$uri    = 'otpauth://totp/' . rawurlencode( $issuer ) . ':' . rawurlencode( $user->user_email ) . '?secret=' . $secret . '&issuer=' . rawurlencode( $issuer ) . '&algorithm=SHA1&digits=6&period=30';
					?>
					<p><?php esc_html_e( 'Use Google Authenticator, Microsoft Authenticator, 1Password, Authy or any similar app.', 'terra-firma' ); ?></p>
					<div class="tf2-qr">
						<?php echo TF_QR::svg( $uri, 4, __( 'QR code for your authenticator app', 'terra-firma' ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- generated SVG with escaped label. ?>
						<div>
							<p><strong>1.</strong> <?php esc_html_e( 'In the app, add an account and scan this code.', 'terra-firma' ); ?></p>
							<p style="margin-left:18px" class="description"><?php esc_html_e( 'Can’t scan? Enter this key:', 'terra-firma' ); ?> <span class="tf2-key"><?php echo esc_html( trim( chunk_split( $secret, 4, ' ' ) ) ); ?></span></p>
							<p><strong>2.</strong> <?php esc_html_e( 'Enter the 6-digit code it shows:', 'terra-firma' ); ?></p>
							<?php echo $form( 'enroll_app', '<div class="tf2-row" style="margin-left:18px"><input name="code" class="tf2-in tf2-code" inputmode="numeric" autocomplete="one-time-code" required /><button class="button button-primary">' . esc_html__( 'Turn on', 'terra-firma' ) . '</button></div>' ); // phpcs:ignore ?>
						</div>
					</div>
				<?php endif; ?>
			</div>

			<?php // Text message. ?>
			<?php if ( in_array( 'sms', $allowed, true ) || in_array( 'sms', TF_2FA::enrolled( $uid ), true ) ) : ?>
				<div class="tf2-card">
					<h2><?php echo esc_html( $labels['sms'] ); ?> <?php echo in_array( 'sms', $usable, true ) ? '<span class="tf2-on">' . esc_html__( 'On', 'terra-firma' ) . '</span>' : ''; ?></h2>
					<?php
					$phone   = (string) get_user_meta( $uid, TF_2FA::PHONE, true );
					$pending = (string) get_user_meta( $uid, TF_2FA::PHONE_P, true );
					if ( $phone ) :
						?>
						<p>
							<?php
							/* translators: %s: masked phone */
							echo esc_html( sprintf( __( 'Codes are texted to %s.', 'terra-firma' ), TF_2FA::mask_phone( $phone ) ) );
							?>
						</p>
						<details><summary><?php esc_html_e( 'Remove', 'terra-firma' ); ?></summary><?php echo $form( 'remove', '<div class="tf2-row"><input type="hidden" name="method" value="sms" />' . $pw . '<button class="button">' . esc_html__( 'Remove text messages', 'terra-firma' ) . '</button></div>' ); // phpcs:ignore ?></details>
					<?php elseif ( $pending && in_array( 'sms', $allowed, true ) ) : ?>
						<p>
							<?php
							/* translators: %s: masked phone */
							echo esc_html( sprintf( __( 'Enter the code we texted to %s.', 'terra-firma' ), TF_2FA::mask_phone( $pending ) ) );
							?>
						</p>
						<?php echo $form( 'verify_sms', '<div class="tf2-row"><input name="code" class="tf2-in tf2-code" inputmode="numeric" autocomplete="one-time-code" required /><button class="button button-primary">' . esc_html__( 'Confirm', 'terra-firma' ) . '</button></div>' ); // phpcs:ignore ?>
						<?php echo $form( 'cancel_sms', '<button class="button-link" style="margin-top:8px">' . esc_html__( 'Use a different number', 'terra-firma' ) . '</button>' ); // phpcs:ignore ?>
					<?php elseif ( in_array( 'sms', $allowed, true ) ) : ?>
						<p><?php esc_html_e( 'Get a code by text message. Handy as a backup if you change phones.', 'terra-firma' ); ?></p>
						<?php echo $form( 'send_sms', '<div class="tf2-row"><input name="phone" type="tel" class="tf2-in" placeholder="+1 555 123 4567" autocomplete="tel" required /><button class="button button-primary">' . esc_html__( 'Text me a code', 'terra-firma' ) . '</button></div>' ); // phpcs:ignore ?>
					<?php else : ?>
						<p class="description"><?php esc_html_e( 'Text messages are no longer allowed for your account. Set up another method.', 'terra-firma' ); ?></p>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<?php // Email. ?>
			<?php if ( in_array( 'email', $allowed, true ) || in_array( 'email', TF_2FA::enrolled( $uid ), true ) ) : ?>
				<div class="tf2-card">
					<h2><?php echo esc_html( $labels['email'] ); ?> <?php echo in_array( 'email', $usable, true ) ? '<span class="tf2-on">' . esc_html__( 'On', 'terra-firma' ) . '</span>' : ''; ?></h2>
					<?php if ( get_user_meta( $uid, TF_2FA::EMAIL_ON, true ) ) : ?>
						<p>
							<?php
							/* translators: %s: masked email */
							echo esc_html( sprintf( __( 'Codes are emailed to %s.', 'terra-firma' ), TF_2FA::mask_email( $user->user_email ) ) );
							?>
						</p>
						<details><summary><?php esc_html_e( 'Remove', 'terra-firma' ); ?></summary><?php echo $form( 'remove', '<div class="tf2-row"><input type="hidden" name="method" value="email" />' . $pw . '<button class="button">' . esc_html__( 'Remove email codes', 'terra-firma' ) . '</button></div>' ); // phpcs:ignore ?></details>
					<?php elseif ( get_user_meta( $uid, TF_2FA::EMAIL_P, true ) && in_array( 'email', $allowed, true ) ) : ?>
						<p><?php esc_html_e( 'Enter the code we just emailed you.', 'terra-firma' ); ?></p>
						<?php echo $form( 'verify_email', '<div class="tf2-row"><input name="code" class="tf2-in tf2-code" inputmode="numeric" autocomplete="one-time-code" required /><button class="button button-primary">' . esc_html__( 'Confirm', 'terra-firma' ) . '</button></div>' ); // phpcs:ignore ?>
					<?php elseif ( in_array( 'email', $allowed, true ) ) : ?>
						<p>
							<?php
							/* translators: %s: masked email */
							echo esc_html( sprintf( __( 'Get a code at %s.', 'terra-firma' ), TF_2FA::mask_email( $user->user_email ) ) );
							?>
						</p>
						<?php echo $form( 'send_email', '<button class="button button-primary" style="margin-top:6px">' . esc_html__( 'Email me a code', 'terra-firma' ) . '</button>' ); // phpcs:ignore ?>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<?php if ( $usable ) : ?>
				<div class="tf2-card">
					<h2><?php esc_html_e( 'Backup and devices', 'terra-firma' ); ?></h2>
					<?php if ( count( $usable ) > 1 ) : ?>
						<?php
						$opts = '';
						foreach ( $usable as $u ) {
							$opts .= '<option value="' . esc_attr( $u ) . '" ' . selected( TF_2FA::primary( $user ), $u, false ) . '>' . esc_html( $labels[ $u ] ) . '</option>';
						}
						echo $form( 'primary', '<div class="tf2-row"><label>' . esc_html__( 'Ask me first for:', 'terra-firma' ) . '</label><select name="method" class="tf2-in">' . $opts . '</select><button class="button">' . esc_html__( 'Save', 'terra-firma' ) . '</button></div>' ); // phpcs:ignore
						?>
					<?php endif; ?>
					<p style="margin-top:12px">
						<?php
						$left = TF_2FA::backup_left( $uid );
						/* translators: %d: count */
						echo esc_html( sprintf( _n( '%d backup code left.', '%d backup codes left.', $left, 'terra-firma' ), $left ) );
						?>
					</p>
					<?php echo $form( 'regen', '<button class="button">' . esc_html__( 'Make new backup codes', 'terra-firma' ) . '</button>' ); // phpcs:ignore ?>
					<?php
					$trusted = count(
						array_filter(
							(array) get_user_meta( $uid, TF_2FA::TRUSTED, true ),
							function ( $e ) {
								return (int) $e > time();
							}
						)
					);
					if ( $trusted ) :
						?>
						<p style="margin-top:12px">
							<?php
							/* translators: %d: count */
							echo esc_html( sprintf( _n( '%d device remembered.', '%d devices remembered.', $trusted, 'terra-firma' ), $trusted ) );
							?>
						</p>
						<?php echo $form( 'forget_devices', '<button class="button">' . esc_html__( 'Ask for a code on every device again', 'terra-firma' ) . '</button>' ); // phpcs:ignore ?>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Profile screens                                                     */
	/* ------------------------------------------------------------------ */

	public function profile( $user ) {
		if ( ! TF_2FA::can_use( $user ) && ! $this->is_enabled_for( $user->ID ) ) {
			return;
		}
		$usable = TF_2FA::usable( $user );
		$labels = TF_2FA::labels();
		echo '<h2 id="tf-2fa">' . esc_html__( 'Two-step sign-in', 'terra-firma' ) . '</h2><table class="form-table" role="presentation"><tr><th>' . esc_html__( 'Status', 'terra-firma' ) . '</th><td>';
		if ( $usable ) {
			echo '<p><strong style="color:#00a32a">' . esc_html__( 'On', 'terra-firma' ) . '</strong> — ' . esc_html( implode( ', ', array_map( function ( $m ) use ( $labels ) { return $labels[ $m ]; }, $usable ) ) ) . '</p>';
		} else {
			echo '<p><strong style="color:#b32d2e">' . esc_html__( 'Off', 'terra-firma' ) . '</strong></p>';
		}
		echo '<p><a class="button" href="' . esc_url( TF_2FA::setup_url() ) . '">' . esc_html__( 'Manage two-step sign-in', 'terra-firma' ) . '</a></p></td></tr></table>';
	}

	public function profile_other( $user ) {
		if ( ! current_user_can( 'edit_users' ) ) {
			return;
		}
		$labels = TF_2FA::labels();
		$status = TF_2FA::status( $user );
		wp_nonce_field( 'tf_2fa_other_' . $user->ID, 'tf_2fa_other_nonce' );
		echo '<h2>' . esc_html__( 'Two-step sign-in', 'terra-firma' ) . '</h2><table class="form-table" role="presentation"><tr><th>' . esc_html__( 'Status', 'terra-firma' ) . '</th><td>';
		$enrolled = TF_2FA::enrolled( $user->ID );
		if ( $enrolled ) {
			echo '<p><strong style="color:#00a32a">' . esc_html__( 'On', 'terra-firma' ) . '</strong> — ' . esc_html( implode( ', ', array_map( function ( $m ) use ( $labels ) { return $labels[ $m ]; }, $enrolled ) ) ) . '</p>';
			echo '<p><label><input type="checkbox" name="tf_2fa_reset" value="1" /> ' . esc_html__( 'Reset two-step sign-in for this user (lost phone). They’ll set it up again next time.', 'terra-firma' ) . '</label></p>';
		} else {
			echo '<p>' . esc_html__( 'Off.', 'terra-firma' ) . '</p>';
		}
		if ( in_array( $status, array( 'overdue', 'pass' ), true ) ) {
			echo '<p><label><input type="checkbox" name="tf_2fa_pass" value="1" /> ' . esc_html__( 'Give a 24-hour pass so they can get back into the dashboard and set it up', 'terra-firma' ) . '</label></p>';
		}
		echo '</td></tr></table>';
	}

	public function save_other( $user_id ) {
		if ( ! current_user_can( 'edit_users' ) || ! isset( $_POST['tf_2fa_other_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tf_2fa_other_nonce'] ) ), 'tf_2fa_other_' . $user_id ) ) {
			return;
		}
		if ( ! empty( $_POST['tf_2fa_reset'] ) ) {
			TF_2FA::reset( $user_id );
		}
		if ( ! empty( $_POST['tf_2fa_pass'] ) ) {
			TF_2FA::grant_pass( $user_id );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Deadline enforcement                                                */
	/* ------------------------------------------------------------------ */

	private static function on_setup_page() {
		global $pagenow;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return 'admin.php' === $pagenow && isset( $_GET['page'] ) && 'tf-2fa' === $_GET['page'];
	}

	public function enforce() {
		if ( wp_doing_ajax() || wp_doing_cron() || ! is_user_logged_in() ) {
			return;
		}
		global $pagenow;
		if ( 'admin-post.php' === $pagenow || self::on_setup_page() ) {
			return;
		}
		$user = wp_get_current_user();
		if ( 'overdue' === TF_2FA::status( $user ) ) {
			wp_safe_redirect( TF_2FA::setup_url() );
			exit;
		}
	}

	public function banner() {
		$user = wp_get_current_user();
		if ( ! TF_2FA::required( $user ) || self::on_setup_page() ) {
			return;
		}
		$status = TF_2FA::status( $user );
		$link   = ' <a class="button button-primary" style="margin-left:8px" href="' . esc_url( TF_2FA::setup_url() ) . '">' . esc_html__( 'Set it up now', 'terra-firma' ) . '</a>';
		if ( 'upcoming' === $status ) {
			/* translators: %s: date */
			echo '<div class="notice notice-info tf-keep"><p>' . esc_html( sprintf( __( 'Two-step sign-in will be required for your account from %s. It takes about two minutes.', 'terra-firma' ), wp_date( get_option( 'date_format' ), TF_2FA::start_ts() ) ) ) . $link . '</p></div>'; // phpcs:ignore
		} elseif ( 'grace' === $status ) {
			$days = max( 1, (int) ceil( ( TF_2FA::due( $user ) - time() ) / DAY_IN_SECONDS ) );
			/* translators: 1: days 2: date */
			echo '<div class="notice notice-warning tf-keep"><p><strong>' . esc_html( sprintf( _n( '%1$d day left to set up two-step sign-in (by %2$s).', '%1$d days left to set up two-step sign-in (by %2$s).', $days, 'terra-firma' ), $days, wp_date( get_option( 'date_format' ), TF_2FA::due( $user ) ) ) ) . '</strong> ' . esc_html__( 'After that you won’t be able to use the dashboard until it’s on.', 'terra-firma' ) . $link . '</p></div>'; // phpcs:ignore
		} elseif ( 'pass' === $status ) {
			$hours = max( 1, (int) ceil( TF_2FA::pass_left( $user->ID ) / HOUR_IN_SECONDS ) );
			/* translators: %d: hours */
			echo '<div class="notice notice-error tf-keep"><p><strong>' . esc_html( sprintf( _n( 'Your pass ends in %d hour.', 'Your pass ends in %d hours.', $hours, 'terra-firma' ), $hours ) ) . '</strong> ' . esc_html__( 'Set up two-step sign-in before then to keep using the dashboard.', 'terra-firma' ) . $link . '</p></div>'; // phpcs:ignore
		}
	}

	public function column( $cols ) {
		$cols['tf_2fa'] = '2FA';
		return $cols;
	}

	public function cell( $out, $col, $user_id ) {
		if ( 'tf_2fa' !== $col ) {
			return $out;
		}
		$user = get_userdata( $user_id );
		switch ( $user ? TF_2FA::status( $user ) : 'off' ) {
			case 'done':
				return '<span style="color:#00a32a">' . esc_html__( 'On', 'terra-firma' ) . '</span>';
			case 'grace':
			case 'upcoming':
				return '<span style="color:#996800">' . esc_html__( 'Pending', 'terra-firma' ) . '</span>';
			case 'overdue':
				return '<span style="color:#b32d2e">' . esc_html__( 'Overdue', 'terra-firma' ) . '</span>';
			case 'pass':
				return '<span style="color:#b32d2e">' . esc_html__( '24-hour pass', 'terra-firma' ) . '</span>';
		}
		return '—';
	}
}

return new TF_Mod_Two_Factor();

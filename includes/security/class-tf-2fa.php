<?php
/**
 * Two-factor helpers shared by the login step, the user's setup page and the rollout wizard:
 * which methods a user may use and has set up, text-message codes through Twilio Verify,
 * email codes, trusted devices, and the rollout deadline / one-time pass rules.
 */

defined( 'ABSPATH' ) || exit;

class TF_2FA {

	const MOD      = 'two_factor';
	const ROLLOUT  = 'tf_2fa_rollout';
	const PHONE    = 'tf_2fa_phone';
	const PHONE_P  = 'tf_2fa_phone_pending';
	const EMAIL_ON = 'tf_2fa_email_on';
	const EMAIL_P  = 'tf_2fa_email_pending';
	const PRIMARY  = 'tf_2fa_primary';
	const TRUSTED  = 'tf_2fa_trusted';
	const PASS     = 'tf_2fa_pass';
	const PASS_REQ = 'tf_2fa_pass_requested';
	const REMINDED = 'tf_2fa_reminded';
	const COOKIE   = 'tf_2fa_trust';

	/* ------------------------------------------------------------------ */
	/* Settings                                                            */
	/* ------------------------------------------------------------------ */

	public static function opt( $key, $default = null ) {
		return TF_Settings::get_value( self::MOD, $key, $default );
	}

	/** Roles that sign in to work on the site (can edit posts). Member roles never get 2FA. */
	public static function staff_roles() {
		$out = array();
		if ( ! function_exists( 'wp_roles' ) ) {
			return $out;
		}
		foreach ( wp_roles()->roles as $slug => $r ) {
			$caps = isset( $r['capabilities'] ) ? (array) $r['capabilities'] : array();
			if ( ! empty( $caps['edit_posts'] ) || ! empty( $caps['manage_options'] ) ) {
				$out[ $slug ] = translate_user_role( $r['name'] );
			}
		}
		return $out;
	}

	public static function member_roles() {
		$staff = self::staff_roles();
		$out   = array();
		if ( function_exists( 'wp_roles' ) ) {
			foreach ( wp_roles()->get_names() as $slug => $name ) {
				if ( ! isset( $staff[ $slug ] ) ) {
					$out[ $slug ] = translate_user_role( $name );
				}
			}
		}
		return $out;
	}

	private static function has_role( $user, $roles ) {
		return $user && ! empty( $user->roles ) && array_intersect( (array) $user->roles, (array) $roles );
	}

	/** May this user use 2FA at all? Only staff roles that are switched on. */
	public static function can_use( $user ) {
		$staff   = array_keys( self::staff_roles() );
		$allowed = array_intersect( (array) self::opt( 'roles_allowed', $staff ), $staff );
		return (bool) self::has_role( $user, $allowed );
	}

	public static function required( $user ) {
		$staff = array_keys( self::staff_roles() );
		return (bool) self::has_role( $user, array_intersect( (array) self::opt( 'roles_required', array() ), $staff ) );
	}

	public static function twilio_ready() {
		return '' !== self::secret( 'twilio_sid' ) && '' !== self::secret( 'twilio_token' ) && '' !== self::secret( 'twilio_service' );
	}

	/** Settings that may also come from wp-config.php (TF_2FA_TWILIO_SID and so on). */
	/** Credentials to try instead of the saved ones (the wizard's “Test” button). */
	public static $override = array();

	public static function secret( $key ) {
		if ( isset( self::$override[ $key ] ) && '' !== self::$override[ $key ] ) {
			return trim( (string) self::$override[ $key ] );
		}
		$const = 'TF_2FA_' . strtoupper( $key );
		return defined( $const ) ? (string) constant( $const ) : trim( (string) self::opt( $key, '' ) );
	}

	/** Methods this user is allowed to sign in with, in display order. */
	public static function allowed_methods( $user ) {
		$m      = array();
		if ( self::opt( 'allow_passkey', true ) && TF_Passkey::available() ) {
			$m[] = 'passkey';
		}
		$m[]    = 'app';
		$strict = self::opt( 'admins_app_only', true ) && self::has_role( $user, array( 'administrator' ) );
		if ( ! $strict && self::opt( 'allow_sms', false ) && self::twilio_ready() ) {
			$m[] = 'sms';
		}
		if ( ! $strict && self::opt( 'allow_email', false ) ) {
			$m[] = 'email';
		}
		return $m;
	}

	public static function labels() {
		return array(
			'passkey' => __( 'Passkey', 'terra-firma' ),
			'app'    => __( 'Authenticator app', 'terra-firma' ),
			'sms'    => __( 'Text message', 'terra-firma' ),
			'email'  => __( 'Email', 'terra-firma' ),
			'backup' => __( 'Backup code', 'terra-firma' ),
		);
	}

	/** Methods the user has set up, whatever today's policy says. */
	public static function enrolled( $user_id ) {
		$out = array();
		if ( TF_Passkey::keys( $user_id ) ) {
			$out[] = 'passkey';
		}
		if ( '' !== (string) get_user_meta( $user_id, TF_Mod_Two_Factor::SECRET, true ) ) {
			$out[] = 'app';
		}
		if ( '' !== (string) get_user_meta( $user_id, self::PHONE, true ) ) {
			$out[] = 'sms';
		}
		if ( get_user_meta( $user_id, self::EMAIL_ON, true ) ) {
			$out[] = 'email';
		}
		return $out;
	}

	/** Set-up methods the user may use right now. */
	public static function usable( $user ) {
		return array_values( array_intersect( self::allowed_methods( $user ), self::enrolled( $user->ID ) ) );
	}

	public static function primary( $user ) {
		$usable = self::usable( $user );
		$p      = (string) get_user_meta( $user->ID, self::PRIMARY, true );
		return in_array( $p, $usable, true ) ? $p : ( $usable ? $usable[0] : '' );
	}

	public static function backup_left( $user_id ) {
		return count( array_filter( (array) get_user_meta( $user_id, TF_Mod_Two_Factor::BACKUP, true ) ) );
	}

	/** Remove every trace of 2FA for a user (lost phone, admin reset). */
	public static function reset( $user_id ) {
		foreach ( array( TF_Mod_Two_Factor::SECRET, TF_Mod_Two_Factor::BACKUP, TF_Mod_Two_Factor::LAST, TF_Mod_Two_Factor::PENDING, TF_Mod_Two_Factor::LOGIN, self::PHONE, self::PHONE_P, self::EMAIL_ON, self::EMAIL_P, self::PRIMARY, self::TRUSTED ) as $k ) {
			delete_user_meta( $user_id, $k );
		}
		TF_Passkey::remove_all( $user_id );
	}

	public static function mask_phone( $p ) {
		$p = (string) $p;
		return strlen( $p ) > 4 ? str_repeat( '•', max( 0, strlen( $p ) - 6 ) ) . ' ' . substr( $p, -4 ) : $p;
	}

	public static function mask_email( $e ) {
		$parts = explode( '@', (string) $e );
		if ( 2 !== count( $parts ) ) {
			return $e;
		}
		return substr( $parts[0], 0, 2 ) . str_repeat( '•', max( 1, strlen( $parts[0] ) - 2 ) ) . '@' . $parts[1];
	}

	/** +15551234567 from what people type. US numbers without a country code get +1. */
	public static function normalize_phone( $raw ) {
		$raw    = trim( (string) $raw );
		$plus   = 0 === strpos( $raw, '+' );
		$digits = preg_replace( '/\D/', '', $raw );
		if ( ! $plus ) {
			if ( 10 === strlen( $digits ) ) {
				$digits = '1' . $digits;
			} elseif ( 0 === strpos( $digits, '00' ) ) {
				$digits = substr( $digits, 2 );
			}
		}
		$e164 = '+' . $digits;
		return preg_match( '/^\+[1-9]\d{7,14}$/', $e164 ) ? $e164 : '';
	}

	/* ------------------------------------------------------------------ */
	/* Twilio Verify                                                       */
	/* ------------------------------------------------------------------ */

	private static function twilio( $path, $body = null ) {
		$url  = 'https://verify.twilio.com/v2/Services/' . rawurlencode( self::secret( 'twilio_service' ) ) . $path;
		$args = array(
			'timeout' => 15,
			'method'  => null === $body ? 'GET' : 'POST',
			'headers' => array( 'Authorization' => 'Basic ' . base64_encode( self::secret( 'twilio_sid' ) . ':' . self::secret( 'twilio_token' ) ) ),
		);
		if ( null !== $body ) {
			$args['body'] = $body;
		}
		$r = wp_remote_request( $url, $args );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		return array( (int) wp_remote_retrieve_response_code( $r ), (array) json_decode( (string) wp_remote_retrieve_body( $r ), true ) );
	}

	/** Check the Twilio settings without sending anything. */
	public static function twilio_test() {
		if ( ! self::twilio_ready() ) {
			return new WP_Error( 'tf_2fa', __( 'Fill in the Account SID, Auth Token and Verify Service SID first.', 'terra-firma' ) );
		}
		$r = self::twilio( '' );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		if ( 200 === $r[0] ) {
			/* translators: %s: Twilio service name */
			return sprintf( __( 'Connected to Twilio Verify service “%s”.', 'terra-firma' ), (string) ( $r[1]['friendly_name'] ?? '' ) );
		}
		if ( 401 === $r[0] ) {
			return new WP_Error( 'tf_2fa', __( 'Twilio rejected the Account SID or Auth Token.', 'terra-firma' ) );
		}
		if ( 404 === $r[0] ) {
			return new WP_Error( 'tf_2fa', __( 'Twilio accepted the account but can’t find that Verify Service SID (it starts with VA).', 'terra-firma' ) );
		}
		/* translators: 1: HTTP code 2: message */
		return new WP_Error( 'tf_2fa', sprintf( __( 'Twilio answered %1$d: %2$s', 'terra-firma' ), $r[0], (string) ( $r[1]['message'] ?? '' ) ) );
	}

	/** Limit texts: 5 per number per hour and 10 per visitor address per hour, to stop SMS abuse. */
	private static function sms_allowed( $phone ) {
		$ip   = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$keys = array( 'tf_2fa_sms_n_' . md5( $phone ) => 5, 'tf_2fa_sms_i_' . md5( $ip ) => 10 );
		foreach ( $keys as $k => $max ) {
			if ( (int) get_transient( $k ) >= $max ) {
				return false;
			}
		}
		foreach ( $keys as $k => $max ) {
			set_transient( $k, (int) get_transient( $k ) + 1, HOUR_IN_SECONDS );
		}
		return true;
	}

	public static function sms_send( $phone ) {
		if ( ! self::twilio_ready() ) {
			return new WP_Error( 'tf_2fa', __( 'Text messages aren’t set up on this site.', 'terra-firma' ) );
		}
		if ( ! self::sms_allowed( $phone ) ) {
			return new WP_Error( 'tf_2fa', __( 'Too many codes sent. Wait an hour or use another way to sign in.', 'terra-firma' ) );
		}
		$r = self::twilio( '/Verifications', array( 'To' => $phone, 'Channel' => 'sms' ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		if ( $r[0] >= 200 && $r[0] < 300 ) {
			return true;
		}
		/* translators: %s: error */
		return new WP_Error( 'tf_2fa', sprintf( __( 'The text couldn’t be sent: %s', 'terra-firma' ), (string) ( $r[1]['message'] ?? $r[0] ) ) );
	}

	public static function sms_check( $phone, $code ) {
		$code = preg_replace( '/\D/', '', (string) $code );
		if ( strlen( $code ) < 4 || strlen( $code ) > 10 || ! self::twilio_ready() ) {
			return false;
		}
		$r = self::twilio( '/VerificationCheck', array( 'To' => $phone, 'Code' => $code ) );
		return ! is_wp_error( $r ) && 200 === $r[0] && 'approved' === ( $r[1]['status'] ?? '' );
	}

	/* ------------------------------------------------------------------ */
	/* Email codes                                                         */
	/* ------------------------------------------------------------------ */

	/** Make a 6-digit code, email it, and return what to store (hash + expiry). */
	public static function email_send( $user ) {
		$k = 'tf_2fa_mail_' . $user->ID;
		if ( (int) get_transient( $k ) >= 6 ) {
			return new WP_Error( 'tf_2fa', __( 'Too many codes sent. Wait an hour or use another way to sign in.', 'terra-firma' ) );
		}
		set_transient( $k, (int) get_transient( $k ) + 1, HOUR_IN_SECONDS );
		$code = str_pad( (string) random_int( 0, 999999 ), 6, '0', STR_PAD_LEFT );
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		/* translators: 1: code 2: site */
		$subject = sprintf( __( '%1$s is your %2$s sign-in code', 'terra-firma' ), $code, $site );
		/* translators: 1: name 2: code 3: site */
		$body = sprintf( __( "Hi %1\$s,\n\nYour sign-in code is: %2\$s\n\nIt works for 10 minutes. If you didn’t just try to sign in to %3\$s, change your password.\n", 'terra-firma' ), $user->display_name, $code, $site );
		if ( ! wp_mail( $user->user_email, $subject, $body ) ) {
			return new WP_Error( 'tf_2fa', __( 'The email couldn’t be sent.', 'terra-firma' ) );
		}
		return array( 'hash' => wp_hash( $code . '|' . $user->ID ), 'exp' => time() + 10 * MINUTE_IN_SECONDS );
	}

	public static function email_check( $stored, $user_id, $code ) {
		$code = preg_replace( '/\D/', '', (string) $code );
		return is_array( $stored ) && 6 === strlen( $code ) && (int) $stored['exp'] >= time() && hash_equals( (string) $stored['hash'], wp_hash( $code . '|' . $user_id ) );
	}

	/* ------------------------------------------------------------------ */
	/* Trusted devices                                                     */
	/* ------------------------------------------------------------------ */

	public static function trust_device( $user_id ) {
		$days = (int) self::opt( 'remember_days', 30 );
		if ( $days <= 0 ) {
			return;
		}
		$token = wp_generate_password( 32, false );
		$exp   = time() + $days * DAY_IN_SECONDS;
		$list  = array_filter(
			(array) get_user_meta( $user_id, self::TRUSTED, true ),
			function ( $e ) {
				return (int) $e > time();
			}
		);
		$list[ wp_hash( $token ) ] = $exp;
		arsort( $list );
		update_user_meta( $user_id, self::TRUSTED, array_slice( $list, 0, 10, true ) );
		setcookie( self::COOKIE . '_' . $user_id, $token, array( 'expires' => $exp, 'path' => COOKIEPATH ? COOKIEPATH : '/', 'domain' => COOKIE_DOMAIN, 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ) );
	}

	public static function is_trusted( $user_id ) {
		if ( (int) self::opt( 'remember_days', 30 ) <= 0 ) {
			return false;
		}
		$name = self::COOKIE . '_' . $user_id;
		if ( empty( $_COOKIE[ $name ] ) ) {
			return false;
		}
		$list = (array) get_user_meta( $user_id, self::TRUSTED, true );
		$h    = wp_hash( sanitize_text_field( wp_unslash( $_COOKIE[ $name ] ) ) );
		return isset( $list[ $h ] ) && (int) $list[ $h ] > time();
	}

	/* ------------------------------------------------------------------ */
	/* Rollout: deadlines, passes, reminders                               */
	/* ------------------------------------------------------------------ */

	public static function rollout() {
		$r = get_option( self::ROLLOUT, array() );
		return is_array( $r ) ? $r : array();
	}

	/** When the requirement starts (site time, midnight). 0 = immediately. */
	public static function start_ts() {
		$d = (string) self::opt( 'start', '' );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) ) {
			return (int) ( self::rollout()['launched'] ?? 0 ); // No date picked: the day it was launched.
		}
		try {
			$dt = new DateTimeImmutable( $d . ' 00:00:00', wp_timezone() );
			return $dt->getTimestamp();
		} catch ( Exception $e ) {
			return 0;
		}
	}

	/** This user's deadline: the start date (or the day they joined, if later) plus the grace days. */
	public static function due( $user ) {
		$start  = self::start_ts();
		$joined = strtotime( $user->user_registered . ' UTC' );
		$from   = max( $start, $joined ? $joined : 0 );
		return $from + max( 0, (int) self::opt( 'grace', 14 ) ) * DAY_IN_SECONDS;
	}

	/**
	 * Where a user stands: off | done | upcoming (before the start) | grace | overdue | pass.
	 */
	public static function status( $user ) {
		if ( ! TF_Settings::is_enabled( self::MOD ) || ! self::required( $user ) ) {
			return self::usable( $user ) ? 'done' : 'off';
		}
		if ( self::usable( $user ) ) {
			return 'done';
		}
		if ( time() < self::start_ts() ) {
			return 'upcoming';
		}
		if ( time() < self::due( $user ) ) {
			return 'grace';
		}
		return self::pass_left( $user->ID ) > 0 ? 'pass' : 'overdue';
	}

	public static function pass_left( $user_id ) {
		return max( 0, (int) get_user_meta( $user_id, self::PASS, true ) - time() );
	}

	public static function grant_pass( $user_id ) {
		update_user_meta( $user_id, self::PASS, time() + DAY_IN_SECONDS );
		delete_user_meta( $user_id, self::PASS_REQ );
		$u = get_userdata( $user_id );
		if ( $u ) {
			$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
			/* translators: %s: site */
			wp_mail( $u->user_email, sprintf( __( 'You have a 24-hour pass for %s', 'terra-firma' ), $site ), sprintf( /* translators: 1: name 2: link */ __( "Hi %1\$s,\n\nAn administrator has given you 24 hours to use the dashboard without two-factor sign-in. Please set it up now so you don’t get locked out again:\n\n%2\$s\n", 'terra-firma' ), $u->display_name, self::setup_url() ) );
		}
	}

	public static function setup_url() {
		return admin_url( 'admin.php?page=tf-2fa' );
	}

	public static function dashboard_url( $args = array() ) {
		return add_query_arg( $args, admin_url( 'admin.php?page=terra-firma-2fa' ) );
	}

	/** Users the rule applies to (only staff roles exist in the list). */
	public static function required_users() {
		$roles = array_values( array_intersect( (array) self::opt( 'roles_required', array() ), array_keys( self::staff_roles() ) ) );
		if ( ! $roles ) {
			return array();
		}
		return get_users( array( 'role__in' => $roles, 'orderby' => 'display_name', 'number' => 2000 ) );
	}

	public static function fill( $text, $user ) {
		$deadline = wp_date( get_option( 'date_format' ), self::due( $user ) );
		return strtr(
			(string) $text,
			array(
				'{name}'       => $user->display_name,
				'{site}'       => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
				'{deadline}'   => $deadline,
				'{setup_link}' => self::setup_url(),
				'{login_link}' => wp_login_url( self::setup_url() ),
			)
		);
	}

	public static function default_announcement() {
		return array(
			'subject' => __( 'Action needed: turn on two-step sign-in for {site} by {deadline}', 'terra-firma' ),
			'body'    => __( "Hi {name},\n\nTo keep {site} safe, everyone who works on the site will sign in with a second step: a code from an app on your phone or a text message, as well as your password.\n\nIt takes about two minutes. Please set it up before {deadline}:\n\n{login_link}\n\nAfter that date you won’t be able to use the dashboard until it’s on. If you get stuck, reply to this email.\n\nThank you!", 'terra-firma' ),
		);
	}

	public static function send_announcement( $user ) {
		$r   = self::rollout();
		$def = self::default_announcement();
		$sub = '' !== trim( (string) ( $r['subject'] ?? '' ) ) ? $r['subject'] : $def['subject'];
		$bod = '' !== trim( (string) ( $r['body'] ?? '' ) ) ? $r['body'] : $def['body'];
		return wp_mail( $user->user_email, self::fill( $sub, $user ), self::fill( $bod, $user ) );
	}

	public static function send_reminder( $user, $days_left = null ) {
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$days = null === $days_left ? (int) ceil( ( self::due( $user ) - time() ) / DAY_IN_SECONDS ) : (int) $days_left;
		if ( $days > 0 ) {
			/* translators: 1: days 2: site */
			$subject = sprintf( _n( 'Reminder: %1$d day left to turn on two-step sign-in for %2$s', 'Reminder: %1$d days left to turn on two-step sign-in for %2$s', $days, 'terra-firma' ), $days, $site );
		} else {
			/* translators: %s: site */
			$subject = sprintf( __( 'Two-step sign-in is now required for %s', 'terra-firma' ), $site );
		}
		$body = self::fill( __( "Hi {name},\n\nThis is a reminder to set up two-step sign-in for {site}. The deadline is {deadline}.\n\nIt takes about two minutes:\n\n{login_link}\n", 'terra-firma' ), $user );
		return wp_mail( $user->user_email, $subject, $body );
	}

	/** Daily: remind people 7, 3 and 1 days before their deadline. */
	public static function cron() {
		if ( ! TF_Settings::is_enabled( self::MOD ) || ! self::opt( 'reminders', true ) || empty( self::rollout()['launched'] ) ) {
			return;
		}
		foreach ( self::required_users() as $u ) {
			if ( 'grace' !== self::status( $u ) ) {
				continue;
			}
			$left = (int) ceil( ( self::due( $u ) - time() ) / DAY_IN_SECONDS );
			$sent = (array) get_user_meta( $u->ID, self::REMINDED, true );
			foreach ( array( 7, 3, 1 ) as $b ) {
				if ( $left <= $b && ! in_array( $b, $sent, true ) ) {
					self::send_reminder( $u, $left );
					$sent = array_merge( $sent, array_filter( array( 7, 3, 1 ), function ( $x ) use ( $left ) { return $left <= $x; } ) );
					update_user_meta( $u->ID, self::REMINDED, array_values( array_unique( $sent ) ) );
					break;
				}
			}
		}
	}
}

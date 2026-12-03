<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Limit_Login_Attempts extends TF_Module {

	public $id       = 'limit_login_attempts';
	public $category = 'security';

	const LOG = 'tf_lla_log';

	public function title() {
		return __( 'Limit Login Attempts', 'terra-firma' );
	}

	public function description() {
		return __( 'Locks out an IP address after too many failed logins. Applies to the login form, XML-RPC and anything else that authenticates.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array(
				'key'     => 'max',
				'type'    => 'number',
				'label'   => __( 'Failed attempts allowed', 'terra-firma' ),
				'default' => 5,
				'min'     => 1,
				'max'     => 50,
			),
			array(
				'key'     => 'minutes',
				'type'    => 'number',
				'label'   => __( 'Lockout length (minutes)', 'terra-firma' ),
				'default' => 20,
				'min'     => 1,
				'max'     => 10080,
			),
			array(
				'key'         => 'ip_header',
				'type'        => 'select',
				'label'       => __( 'Visitor IP comes from', 'terra-firma' ),
				'options'     => array(
					'REMOTE_ADDR'           => 'REMOTE_ADDR (default, safest)',
					'HTTP_CF_CONNECTING_IP' => 'CF-Connecting-IP (Cloudflare)',
					'HTTP_X_FORWARDED_FOR'  => 'X-Forwarded-For (behind a trusted proxy)',
					'HTTP_X_REAL_IP'        => 'X-Real-IP',
				),
				'default'     => 'REMOTE_ADDR',
				'description' => __( 'Only change this if your site sits behind a proxy or CDN; otherwise attackers could fake their IP.', 'terra-firma' ),
			),
			array(
				'key'         => 'allowlist',
				'type'        => 'textarea',
				'rows'        => 3,
				'label'       => __( 'Never lock out these IPs (one per line)', 'terra-firma' ),
				'default'     => '',
			),
		);
	}

	public function card_extra() {
		$log = get_option( self::LOG, array() );
		if ( ! $log ) {
			return;
		}
		echo '<div class="tf-status"><strong>' . esc_html__( 'Recent lockouts', 'terra-firma' ) . '</strong><br />';
		foreach ( array_slice( array_reverse( $log ), 0, 10 ) as $row ) {
			echo esc_html( wp_date( 'Y-m-d H:i', (int) $row['t'] ) . ' — ' . $row['ip'] . ( $row['user'] ? ' (' . $row['user'] . ')' : '' ) ) . '<br />';
		}
		echo '</div>';
	}

	public function init() {
		add_filter( 'authenticate', array( $this, 'check' ), 30, 3 );
		add_action( 'wp_login_failed', array( $this, 'failed' ) );
		add_action( 'wp_login', array( $this, 'success' ) );
		add_filter( 'login_errors', array( $this, 'message' ) );
	}

	private function ip() {
		$key = (string) $this->get( 'ip_header', 'REMOTE_ADDR' );
		$raw = isset( $_SERVER[ $key ] ) ? sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) : '';
		if ( '' === $raw && isset( $_SERVER['REMOTE_ADDR'] ) ) {
			$raw = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
		}
		$ip = trim( explode( ',', $raw )[0] );
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '0.0.0.0';
	}

	private function key() {
		return 'tf_lla_' . md5( $this->ip() );
	}

	private function allowlisted() {
		$list = array_filter( array_map( 'trim', explode( "\n", (string) $this->get( 'allowlist', '' ) ) ) );
		return in_array( $this->ip(), $list, true );
	}

	private function state() {
		$s = get_transient( $this->key() );
		return is_array( $s ) ? $s : array( 'count' => 0, 'until' => 0 );
	}

	public function check( $user, $username, $password ) {
		if ( $this->allowlisted() ) {
			return $user;
		}
		$s = $this->state();
		if ( $s['until'] > time() ) {
			$mins = max( 1, (int) ceil( ( $s['until'] - time() ) / 60 ) );
			remove_action( 'wp_login_failed', array( $this, 'failed' ) );
			return new WP_Error(
				'tf_locked_out',
				sprintf(
					/* translators: %d: minutes */
					_n( 'Too many failed login attempts. Try again in %d minute.', 'Too many failed login attempts. Try again in %d minutes.', $mins, 'terra-firma' ),
					$mins
				)
			);
		}
		return $user;
	}

	public function failed( $username ) {
		if ( $this->allowlisted() ) {
			return;
		}
		$max     = (int) $this->get( 'max', 5 );
		$minutes = (int) $this->get( 'minutes', 20 );
		$s       = $this->state();
		$s['count']++;

		if ( $s['count'] >= $max ) {
			$s['until'] = time() + $minutes * MINUTE_IN_SECONDS;
			$log        = get_option( self::LOG, array() );
			$log[]      = array(
				't'    => time(),
				'ip'   => $this->ip(),
				'user' => sanitize_user( (string) $username ),
			);
			update_option( self::LOG, array_slice( $log, -50 ), false );
			do_action( 'terra_firma_login_lockout', $this->ip(), sanitize_user( (string) $username ) );
		}
		set_transient( $this->key(), $s, $minutes * MINUTE_IN_SECONDS );
	}

	public function success() {
		delete_transient( $this->key() );
	}

	public function message( $error ) {
		$s = $this->state();
		if ( $s['until'] > time() && false === strpos( $error, __( 'Too many failed login attempts', 'terra-firma' ) ) ) {
			$mins = max( 1, (int) ceil( ( $s['until'] - time() ) / 60 ) );
			/* translators: %d: minutes */
			$error .= '<br />' . esc_html( sprintf( _n( 'You are now locked out for %d minute.', 'You are now locked out for %d minutes.', $mins, 'terra-firma' ), $mins ) );
		} elseif ( $s['count'] > 0 && $s['until'] <= time() ) {
			$left = max( 0, (int) $this->get( 'max', 5 ) - $s['count'] );
			/* translators: %d: attempts remaining */
			$error .= '<br />' . esc_html( sprintf( _n( '%d attempt remaining.', '%d attempts remaining.', $left, 'terra-firma' ), $left ) );
		}
		return $error;
	}
}

return new TF_Mod_Limit_Login_Attempts();

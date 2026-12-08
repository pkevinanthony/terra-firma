<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Security_Alerts extends TF_Module {

	public $id       = 'security_alerts';
	public $category = 'security';

	public function title() {
		return __( 'Security Alerts', 'terra-firma' );
	}

	public function description() {
		return __( 'Emails you (and optionally posts to Slack or another webhook) when something important happens: an administrator signs in from a new IP, a new admin is created, plugins or themes change, the scanner finds a serious problem, or the firewall sees an attack wave.', 'terra-firma' );
	}

	public static function events() {
		return array(
			'admin_login'  => __( 'Administrator signs in from a new IP', 'terra-firma' ),
			'new_admin'    => __( 'A user becomes an administrator', 'terra-firma' ),
			'plugins'      => __( 'Plugins or themes are installed, activated, deactivated or deleted', 'terra-firma' ),
			'scan'         => __( 'The scanner finds critical or high issues', 'terra-firma' ),
			'attacks'      => __( 'Daily firewall summary when attacks were blocked', 'terra-firma' ),
			'lockout'      => __( 'Someone is locked out for failed logins', 'terra-firma' ),
			'files'        => __( 'PHP files are added or changed outside an update', 'terra-firma' ),
			'tamper'       => __( 'Code snippets or settings are changed behind WordPress’s back', 'terra-firma' ),
			'ai'           => __( 'An AI key is used from a new IP address', 'terra-firma' ),
		);
	}

	public function fields() {
		return array(
			array( 'key' => 'email', 'type' => 'email', 'label' => __( 'Send alerts to', 'terra-firma' ), 'default' => '', 'placeholder' => get_option( 'admin_email' ), 'description' => __( 'Blank uses the site admin email.', 'terra-firma' ) ),
			array( 'key' => 'webhook', 'type' => 'url', 'label' => __( 'Also post to a webhook (Slack, Discord, Teams…)', 'terra-firma' ), 'default' => '' ),
			array( 'key' => 'events', 'type' => 'multicheck', 'label' => __( 'Alert me when', 'terra-firma' ), 'options' => self::events(), 'default' => array( 'admin_login', 'new_admin', 'plugins', 'scan', 'lockout', 'files', 'tamper', 'ai' ) ),
		);
	}

	public function init() {
		add_action( 'wp_login', array( $this, 'on_login' ), 10, 2 );
		add_action( 'set_user_role', array( $this, 'on_role' ), 10, 3 );
		add_action( 'user_register', array( $this, 'on_register' ) );
		foreach ( array( 'activated_plugin' => 'activated', 'deactivated_plugin' => 'deactivated', 'deleted_plugin' => 'deleted' ) as $hook => $verb ) {
			add_action(
				$hook,
				function ( $plugin ) use ( $verb ) {
					$this->send( 'plugins', sprintf( /* translators: 1: plugin 2: verb */ __( 'Plugin %2$s: %1$s', 'terra-firma' ), $plugin, $verb ) );
				}
			);
		}
		add_action( 'upgrader_process_complete', array( $this, 'on_upgrade' ), 10, 2 );
		add_action( 'switch_theme', function ( $name ) { $this->send( 'plugins', sprintf( /* translators: %s: theme */ __( 'Theme switched to %s', 'terra-firma' ), $name ) ); } );
		add_action( 'terra_firma_scan_finished', array( $this, 'on_scan' ) );
		add_action( 'terra_firma_login_lockout', function ( $ip ) { $this->send( 'lockout', sprintf( /* translators: %s: IP */ __( '%s was locked out after too many failed logins.', 'terra-firma' ), $ip ) ); } );
		add_action( 'tf_security_digest', array( $this, 'digest' ) );
		add_action( 'terra_firma_security_alert', array( $this, 'send' ), 10, 3 );
		if ( ! wp_next_scheduled( 'tf_security_digest' ) ) {
			wp_schedule_event( strtotime( 'tomorrow 07:41' ) ?: time() + DAY_IN_SECONDS, 'daily', 'tf_security_digest' );
		}
	}

	/** Send one alert; the same text isn't repeated within an hour. */
	public function send( $event, $text, $detail = '' ) {
		if ( ! in_array( $event, (array) $this->get( 'events', array() ), true ) ) {
			return false;
		}
		$key = 'tf_alert_' . md5( $event . $text );
		if ( get_transient( $key ) ) {
			return false;
		}
		set_transient( $key, 1, HOUR_IN_SECONDS );
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$to   = $this->get( 'email', '' ) ? $this->get( 'email', '' ) : get_option( 'admin_email' );
		$body = $text . ( $detail ? "\n\n" . $detail : '' ) . "\n\n— " . home_url() . "\n" . admin_url( 'admin.php?page=terra-firma-security' );
		wp_mail( $to, sprintf( '[%s] %s', $site, $text ), $body );
		$hook = (string) $this->get( 'webhook', '' );
		if ( $hook ) {
			wp_remote_post( $hook, array( 'timeout' => 5, 'blocking' => false, 'headers' => array( 'Content-Type' => 'application/json' ), 'body' => wp_json_encode( array( 'text' => '*' . $site . '* — ' . $text . ( $detail ? "\n" . $detail : '' ), 'content' => $site . ' — ' . $text ) ) ) );
		}
		return true;
	}

	public function on_login( $login, $user ) {
		if ( ! user_can( $user, 'manage_options' ) ) {
			return;
		}
		$ip    = function_exists( 'tf_waf_ip' ) ? tf_waf_ip() : ( isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '' );
		$known = (array) get_user_meta( $user->ID, 'tf_known_ips', true );
		if ( in_array( $ip, $known, true ) ) {
			return;
		}
		$known[] = $ip;
		update_user_meta( $user->ID, 'tf_known_ips', array_slice( array_values( array_unique( $known ) ), -20 ) );
		if ( count( $known ) > 1 ) {
			$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
			$this->send( 'admin_login', sprintf( /* translators: 1: user 2: IP */ __( 'Administrator %1$s signed in from a new IP (%2$s)', 'terra-firma' ), $login, $ip ), $ua );
		}
	}

	public function on_role( $user_id, $role, $old ) {
		if ( 'administrator' === $role && ! in_array( 'administrator', (array) $old, true ) ) {
			$u = get_userdata( $user_id );
			$this->send( 'new_admin', sprintf( /* translators: %s: login */ __( '%s is now an administrator', 'terra-firma' ), $u ? $u->user_login : $user_id ) );
		}
	}

	public function on_register( $user_id ) {
		if ( user_can( $user_id, 'manage_options' ) ) {
			$u = get_userdata( $user_id );
			$this->send( 'new_admin', sprintf( /* translators: %s: login */ __( 'New administrator account created: %s', 'terra-firma' ), $u ? $u->user_login : $user_id ) );
		}
	}

	public function on_upgrade( $upgrader, $extra ) {
		if ( isset( $extra['action'] ) && 'install' === $extra['action'] ) {
			$this->send( 'plugins', sprintf( /* translators: %s: type */ __( 'A new %s was installed', 'terra-firma' ), $extra['type'] ?? 'plugin' ) );
		}
	}

	public function on_scan( $result ) {
		$bad = array_filter( (array) $result['issues'], function ( $i ) { return empty( $i['ignored'] ) && in_array( $i['sev'], array( 'critical', 'high' ), true ); } );
		if ( $bad ) {
			$lines = array();
			foreach ( array_slice( $bad, 0, 10 ) as $i ) {
				$lines[] = '• [' . strtoupper( $i['sev'] ) . '] ' . $i['title'];
			}
			/* translators: %d: count */
			$this->send( 'scan', sprintf( _n( 'Security scan found %d serious issue', 'Security scan found %d serious issues', count( $bad ), 'terra-firma' ), count( $bad ) ), implode( "\n", $lines ) );
		}
	}

	public function digest() {
		if ( ! class_exists( 'TF_Firewall' ) ) {
			return;
		}
		$st = TF_Firewall::stats( 1 );
		if ( $st['blocked'] ) {
			$lines = array();
			foreach ( array_slice( $st['by_rule'], 0, 5, true ) as $r => $n ) {
				$lines[] = '• ' . $r . ': ' . $n;
			}
			/* translators: %d: count */
			$this->send( 'attacks', sprintf( __( 'Firewall blocked %d attacks in the last day', 'terra-firma' ), $st['blocked'] ), implode( "\n", $lines ) );
		}
	}
}

return new TF_Mod_Security_Alerts();

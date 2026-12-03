<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Security_Headers extends TF_Module {

	public $id       = 'security_headers';
	public $category = 'security';

	public function title() {
		return __( 'Security Headers', 'terra-firma' );
	}

	public function description() {
		return __( 'Sends the browser security headers that scanners look for: clickjacking protection, MIME sniffing protection, a referrer policy, a permissions policy and optional HSTS. Also applied to cached pages.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 'frame', 'type' => 'select', 'label' => __( 'Allow the site inside frames', 'terra-firma' ), 'options' => array( 'SAMEORIGIN' => __( 'Only on this site (recommended)', 'terra-firma' ), 'DENY' => __( 'Never', 'terra-firma' ), '' => __( 'Anywhere (no header)', 'terra-firma' ) ), 'default' => 'SAMEORIGIN' ),
			array( 'key' => 'nosniff', 'type' => 'checkbox', 'label' => 'X-Content-Type-Options: nosniff', 'default' => true ),
			array( 'key' => 'referrer', 'type' => 'select', 'label' => 'Referrer-Policy', 'options' => array( 'strict-origin-when-cross-origin' => 'strict-origin-when-cross-origin', 'same-origin' => 'same-origin', 'no-referrer' => 'no-referrer', '' => __( 'Don’t send', 'terra-firma' ) ), 'default' => 'strict-origin-when-cross-origin' ),
			array( 'key' => 'permissions', 'type' => 'text', 'label' => 'Permissions-Policy', 'default' => 'camera=(), microphone=(), geolocation=(), interest-cohort=()' ),
			array( 'key' => 'hsts', 'type' => 'select', 'label' => __( 'HTTPS only (HSTS)', 'terra-firma' ), 'options' => array( '' => __( 'Off', 'terra-firma' ), '15552000' => __( '6 months', 'terra-firma' ), '31536000' => __( '1 year', 'terra-firma' ), '31536000_sub' => __( '1 year, including subdomains', 'terra-firma' ) ), 'default' => '', 'description' => __( 'Only turn on when the whole site (and subdomains, if chosen) works on HTTPS — browsers will refuse plain HTTP.', 'terra-firma' ) ),
			array( 'key' => 'hide_php', 'type' => 'checkbox', 'label' => __( 'Hide the PHP version (X-Powered-By)', 'terra-firma' ), 'default' => true ),
		);
	}

	/** Header name => value, also used by the page cache. */
	public static function headers() {
		$g   = function ( $k, $d ) {
			return TF_Settings::get_value( 'security_headers', $k, $d );
		};
		$out = array();
		if ( $g( 'frame', 'SAMEORIGIN' ) ) {
			$out['X-Frame-Options'] = $g( 'frame', 'SAMEORIGIN' );
		}
		if ( $g( 'nosniff', true ) ) {
			$out['X-Content-Type-Options'] = 'nosniff';
		}
		if ( $g( 'referrer', 'strict-origin-when-cross-origin' ) ) {
			$out['Referrer-Policy'] = $g( 'referrer', 'strict-origin-when-cross-origin' );
		}
		if ( trim( (string) $g( 'permissions', '' ) ) ) {
			$out['Permissions-Policy'] = trim( (string) $g( 'permissions', '' ) );
		}
		$hsts = (string) $g( 'hsts', '' );
		if ( $hsts && is_ssl() ) {
			$out['Strict-Transport-Security'] = 'max-age=' . (int) $hsts . ( false !== strpos( $hsts, '_sub' ) ? '; includeSubDomains' : '' );
		}
		return $out;
	}

	public function init() {
		add_action( 'send_headers', array( $this, 'send' ) );
		add_action( 'admin_init', array( $this, 'send' ) );
		add_action( 'login_init', array( $this, 'send' ) );
	}

	public function send() {
		if ( headers_sent() ) {
			return;
		}
		foreach ( self::headers() as $k => $v ) {
			header( $k . ': ' . $v );
		}
		if ( $this->get( 'hide_php', true ) ) {
			header_remove( 'X-Powered-By' );
		}
	}
}

return new TF_Mod_Security_Headers();

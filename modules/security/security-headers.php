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
			array( 'key' => 'csp', 'type' => 'select', 'label' => __( 'Content Security Policy', 'terra-firma' ), 'options' => array( 'off' => __( 'Off', 'terra-firma' ), 'report' => __( 'Learn (report only, blocks nothing)', 'terra-firma' ), 'enforce' => __( 'Enforce', 'terra-firma' ) ), 'default' => 'off', 'description' => __( 'Stops injected scripts from loading or sending data elsewhere. Start with Learn for a week or two, build the policy in Security › Content policy, then enforce. Front end only.', 'terra-firma' ) ),
			array( 'key' => 'csp_policy', 'type' => 'textarea', 'rows' => 4, 'label' => __( 'Policy', 'terra-firma' ), 'default' => '', 'placeholder' => __( 'Blank while learning. Use “Build policy” in Security › Content policy to fill this in.', 'terra-firma' ) ),
			array( 'key' => 'csp_keep_reporting', 'type' => 'checkbox', 'label' => __( 'Keep collecting reports while enforcing', 'terra-firma' ), 'default' => true ),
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
		// The policy is for visitors' pages; the dashboard, sign-in and page builders stay as they are.
		$login = isset( $GLOBALS['pagenow'] ) && 'wp-login.php' === $GLOBALS['pagenow'];
		if ( ! is_admin() && ! $login && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) && ! isset( $_GET['elementor-preview'] ) && ! isset( $_GET['fl_builder'] ) && ! isset( $_GET['et_fb'] ) && ! ( function_exists( 'is_customize_preview' ) && is_customize_preview() ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$csp = class_exists( 'TF_CSP' ) ? TF_CSP::header() : null;
			if ( $csp ) {
				$out[ $csp[0] ] = $csp[1];
			}
		}
		return $out;
	}

	public function init() {
		TF_CSP::init();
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

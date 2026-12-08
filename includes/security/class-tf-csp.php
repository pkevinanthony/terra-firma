<?php
/**
 * Content Security Policy builder.
 *
 * 1. "Learn" mode sends a strict policy as Content-Security-Policy-Report-Only: nothing is blocked,
 *    but browsers report every script, style, font, frame… source the site really uses.
 * 2. Build: turn those reports into a policy that allows exactly those sources.
 * 3. Enforce once the reports go quiet.
 *
 * Only the origin of each blocked source is kept (no paths or query strings), so reports
 * can't fill the database with visitors' URLs.
 *
 * @package TerraFirma
 */

defined( 'ABSPATH' ) || exit;

class TF_CSP {

	const SEEN = 'tf_csp_seen';

	/** Directives the builder writes, in order, with the sources every WordPress site needs. */
	public static function base() {
		return array(
			'default-src'     => array( "'self'" ),
			'script-src'      => array( "'self'", "'unsafe-inline'" ),
			'style-src'       => array( "'self'", "'unsafe-inline'" ),
			'img-src'         => array( "'self'", 'data:' ),
			'font-src'        => array( "'self'", 'data:' ),
			'connect-src'     => array( "'self'" ),
			'media-src'       => array( "'self'" ),
			'frame-src'       => array( "'self'" ),
			'worker-src'      => array( "'self'", 'blob:' ),
			'manifest-src'    => array( "'self'" ),
			'form-action'     => array( "'self'" ),
			'object-src'      => array( "'none'" ),
			'base-uri'        => array( "'self'" ),
			'frame-ancestors' => array( "'self'" ),
		);
	}

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function report_url() {
		return rest_url( 'terra-firma/v1/csp-report' );
	}

	public static function routes() {
		register_rest_route(
			'terra-firma/v1',
			'/csp-report',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'receive' ),
				'permission_callback' => '__return_true', // Browsers send these anonymously.
			)
		);
	}

	/** Accepts both report formats: report-uri ({"csp-report":{…}}) and Reporting API ([{type, body}]). */
	public static function receive( WP_REST_Request $r ) {
		$mode = (string) TF_Settings::get_value( 'security_headers', 'csp', 'off' );
		if ( 'off' === $mode || ! TF_Settings::is_enabled( 'security_headers' ) ) {
			return new WP_REST_Response( null, 204 );
		}
		$body = (string) $r->get_body();
		if ( strlen( $body ) > 16384 ) {
			return new WP_REST_Response( null, 204 );
		}
		// 60 reports a minute per address is plenty for learning; more is noise or abuse.
		$ip = function_exists( 'tf_waf_ip' ) ? tf_waf_ip() : (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ); // phpcs:ignore
		$rl = 'tf_csp_rl_' . md5( $ip . floor( time() / 60 ) );
		$n  = (int) get_transient( $rl );
		if ( $n >= 60 ) {
			return new WP_REST_Response( null, 204 );
		}
		set_transient( $rl, $n + 1, 120 );

		$data    = json_decode( $body, true );
		$reports = array();
		if ( isset( $data['csp-report'] ) && is_array( $data['csp-report'] ) ) {
			$reports[] = $data['csp-report'];
		} elseif ( is_array( $data ) ) {
			foreach ( array_slice( $data, 0, 20 ) as $item ) {
				if ( is_array( $item ) && 'csp-violation' === ( $item['type'] ?? '' ) && is_array( $item['body'] ?? null ) ) {
					$b         = $item['body'];
					$reports[] = array(
						'effective-directive' => $b['effectiveDirective'] ?? '',
						'violated-directive'  => $b['effectiveDirective'] ?? '',
						'blocked-uri'         => $b['blockedURL'] ?? '',
					);
				}
			}
		}
		$seen    = self::seen();
		$changed = false;
		foreach ( $reports as $rep ) {
			$dir = strtolower( trim( (string) ( $rep['effective-directive'] ?? $rep['violated-directive'] ?? '' ) ) );
			$dir = preg_replace( '/\s.*$/', '', $dir );
			$dir = preg_replace( '/-(elem|attr)$/', '', $dir ); // script-src-elem → script-src.
			if ( ! isset( self::base()[ $dir ] ) ) {
				continue;
			}
			$src = self::source( (string) ( $rep['blocked-uri'] ?? '' ) );
			if ( null === $src ) {
				continue;
			}
			$k = $dir . ' ' . $src;
			if ( ! isset( $seen[ $k ] ) ) {
				if ( count( $seen ) >= 400 ) {
					continue;
				}
				$seen[ $k ] = array( 'n' => 0, 'first' => time() );
			}
			$seen[ $k ]['n']++;
			$seen[ $k ]['last'] = time();
			$changed            = true;
		}
		if ( $changed ) {
			update_option( self::SEEN, $seen, false );
		}
		return new WP_REST_Response( null, 204 );
	}

	/** Reduce a blocked URL to what a policy needs: an origin, a scheme keyword, or a CSP keyword. */
	public static function source( $uri ) {
		$uri = trim( $uri );
		if ( '' === $uri ) {
			return null;
		}
		if ( in_array( $uri, array( 'inline', 'eval', 'wasm-eval', 'trusted-types-policy', 'trusted-types-sink' ), true ) ) {
			return "'unsafe-" . ( 'inline' === $uri ? 'inline' : 'eval' ) . "'";
		}
		if ( preg_match( '/^(data|blob|mediastream|filesystem):?$/i', $uri, $m ) || preg_match( '/^(data|blob):/i', $uri, $m ) ) {
			return strtolower( $m[1] ) . ':';
		}
		$p = wp_parse_url( $uri );
		if ( empty( $p['scheme'] ) || empty( $p['host'] ) ) {
			return null;
		}
		$scheme = strtolower( $p['scheme'] );
		if ( ! in_array( $scheme, array( 'http', 'https', 'wss', 'ws' ), true ) ) {
			return null; // Browser extensions (chrome-extension:, moz-extension:…) aren't the site's business.
		}
		$host = strtolower( $p['host'] );
		$self = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		if ( $host === $self && 'https' === $scheme ) {
			return "'self'";
		}
		return $scheme . '://' . $host . ( ! empty( $p['port'] ) ? ':' . (int) $p['port'] : '' );
	}

	public static function seen() {
		$s = get_option( self::SEEN, array() );
		return is_array( $s ) ? $s : array();
	}

	public static function clear() {
		delete_option( self::SEEN );
	}

	/** The policy to send: the owner's, or the strict learning policy while there is none. */
	public static function policy() {
		$p = trim( (string) TF_Settings::get_value( 'security_headers', 'csp_policy', '' ) );
		return '' !== $p ? preg_replace( '/\s*[\r\n]+\s*/', ' ', $p ) : self::render( self::base() );
	}

	public static function render( $dirs ) {
		$out = array();
		foreach ( $dirs as $d => $srcs ) {
			$out[] = $d . ' ' . implode( ' ', array_unique( $srcs ) ) . ';';
		}
		return implode( ' ', $out );
	}

	/** A policy allowing what the reports showed, on top of the WordPress basics. */
	public static function build() {
		$dirs = self::base();
		$frame = (string) TF_Settings::get_value( 'security_headers', 'frame', 'SAMEORIGIN' );
		$dirs['frame-ancestors'] = array( 'DENY' === $frame ? "'none'" : ( '' === $frame ? '*' : "'self'" ) );
		foreach ( self::seen() as $k => $v ) {
			list( $d, $src ) = explode( ' ', $k, 2 );
			if ( isset( $dirs[ $d ] ) && "'none'" !== $dirs[ $d ][0] ) {
				$dirs[ $d ][] = $src;
			}
		}
		if ( is_ssl() ) {
			$dirs['upgrade-insecure-requests'] = array();
		}
		return trim( str_replace( ' ;', ';', self::render( $dirs ) ) );
	}

	/** Header name and value for the current mode, or null. */
	public static function header() {
		$mode = (string) TF_Settings::get_value( 'security_headers', 'csp', 'off' );
		if ( 'off' === $mode ) {
			return null;
		}
		$policy = self::policy();
		if ( 'report' === $mode ) {
			return array( 'Content-Security-Policy-Report-Only', $policy . ' report-uri ' . self::report_url() . ';' );
		}
		return array( 'Content-Security-Policy', $policy . ( TF_Settings::get_value( 'security_headers', 'csp_keep_reporting', true ) ? ' report-uri ' . self::report_url() . ';' : '' ) );
	}
}

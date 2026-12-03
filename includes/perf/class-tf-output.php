<?php
/**
 * One output buffer for the whole front end. Optimization modules change the
 * finished HTML through the terra_firma_optimize_html filter; then, if the
 * page may be cached, it is stored.
 */

defined( 'ABSPATH' ) || exit;

class TF_Output {

	private static $started = false;

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'start' ), PHP_INT_MAX - 10 );
	}

	/** Should optimizations run on this request? */
	public static function optimizing() {
		if ( defined( 'TF_DISABLE_OPTIMIZE' ) && TF_DISABLE_OPTIMIZE ) {
			return false;
		}
		if ( is_admin() || wp_doing_ajax() || is_feed() || is_robots() || is_trackback() || is_customize_preview() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return false;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- debug switch.
		if ( isset( $_GET['tf_nooptimize'] ) || isset( $_GET['elementor-preview'] ) || isset( $_GET['et_fb'] ) || isset( $_GET['fl_builder'] ) || isset( $_GET['ct_builder'] ) || isset( $_GET['bricks'] ) ) {
			return false;
		}
		if ( is_user_logged_in() && ! apply_filters( 'terra_firma_optimize_for_logged_in', false ) ) {
			return false;
		}
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ) : '/'; // phpcs:ignore
		$ex  = array_filter( array_map( 'trim', preg_split( '/\r?\n/', (string) TF_Settings::get_value( 'file_optimization', 'exclude_urls', '' ) ) ) );
		if ( $ex && function_exists( 'tf_cache_match' ) && tf_cache_match( $uri, $ex ) ) {
			return false;
		}
		return true;
	}

	public static function start() {
		if ( self::$started || is_admin() ) {
			return;
		}
		$cache    = ! empty( $GLOBALS['tf_cache_request'] ) && TF_Cache::enabled();
		$optimize = has_filter( 'terra_firma_optimize_html' ) && self::optimizing();
		if ( ! $cache && ! $optimize ) {
			return;
		}
		self::$started = true;
		ob_start( array( __CLASS__, 'finish' ) );
	}

	public static function finish( $html ) {
		if ( ! is_string( $html ) || '' === $html || false === stripos( $html, '<html' ) ) {
			return $html;
		}
		if ( has_filter( 'terra_firma_optimize_html' ) && self::optimizing() ) {
			$optimized = apply_filters( 'terra_firma_optimize_html', $html );
			if ( is_string( $optimized ) && '' !== $optimized ) {
				$html = $optimized;
			}
		}
		if ( TF_Cache::can_store( $html ) ) {
			TF_Cache::store( $html );
			if ( ! headers_sent() ) {
				header( 'X-TF-Cache: MISS' );
			}
		}
		return $html;
	}
}

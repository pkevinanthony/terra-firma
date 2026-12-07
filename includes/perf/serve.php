<?php
/**
 * Terra Firma page cache — the fast path.
 *
 * Loaded by wp-content/advanced-cache.php before WordPress itself (only core's
 * bootstrap constants exist here), or by the plugin as a fallback. Pure PHP:
 * no WordPress functions may be used in this file.
 *
 * Decides whether this request may be served from cache, and if a cached copy
 * exists, sends it and stops. Otherwise it records the cache key in
 * $GLOBALS['tf_cache_request'] so the plugin can save the generated page.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'tf_cache_dir' ) ) {

	function tf_cache_dir() {
		$base = defined( 'WP_CONTENT_DIR' ) ? WP_CONTENT_DIR : ABSPATH . 'wp-content';
		return $base . '/cache/terra-firma';
	}

	function tf_cache_config() {
		static $cfg = null;
		if ( null === $cfg ) {
			$file = tf_cache_dir() . '/config.php';
			$cfg  = is_file( $file ) ? include $file : array();
			$cfg  = is_array( $cfg ) ? $cfg : array();
		}
		return $cfg;
	}

	/** Does a path or URL match any pattern? Patterns use * as a wildcard. */
	function tf_cache_match( $subject, $patterns ) {
		foreach ( (array) $patterns as $p ) {
			$p = trim( (string) $p );
			if ( '' === $p ) {
				continue;
			}
			$re = '#^' . str_replace( '\*', '.*', preg_quote( $p, '#' ) ) . '$#i';
			if ( preg_match( $re, $subject ) || ( false === strpos( $p, '*' ) && 0 === stripos( $subject, rtrim( $p, '/' ) . '/' ) ) || rtrim( $subject, '/' ) === rtrim( $p, '/' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Work out the cache key for the current request.
	 *
	 * @return array|false array( 'dir', 'file', 'path' ) or false when the request must not be cached.
	 */
	function tf_cache_request_key() {
		$cfg = tf_cache_config();
		if ( empty( $cfg['enabled'] ) ) {
			return false;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( $_SERVER['REQUEST_METHOD'] ) : 'GET';
		if ( 'GET' !== $method && 'HEAD' !== $method ) {
			return false;
		}
		if ( PHP_SAPI === 'cli' || ( defined( 'DOING_CRON' ) && DOING_CRON ) || ( defined( 'DOING_AJAX' ) && DOING_AJAX ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) ) {
			return false;
		}
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '/';
		$path = (string) parse_url( $uri, PHP_URL_PATH );
		$path = '' === $path ? '/' : rawurldecode( $path );

		// Never cache WordPress internals or direct PHP files.
		if ( preg_match( '#/(wp-admin|wp-includes|wp-json)(/|$)|/wp-(login|signup|activate|cron|comments-post|trackback|mail)\.php|xmlrpc\.php|/feed/?$|\.(php|xml|txt|xsl|json)$#i', $path ) && ! preg_match( '#/index\.php$#', $path ) ) {
			return false;
		}
		if ( false !== strpos( $path, '..' ) || false !== strpos( $path, "\0" ) ) {
			return false;
		}

		// Cookies that mean "this visitor sees something personal".
		$cookie_prefixes = array_merge(
			array( 'wordpress_logged_in', 'wp-postpass_', 'comment_author_', 'woocommerce_items_in_cart', 'wp_woocommerce_session_', 'woocommerce_cart_hash', 'edd_items_in_cart', 'tf_site_pass', 'tf_currency', 'tf_gate_', 'tf_ep_', 'wordpress_no_cache' ),
			isset( $cfg['cookies'] ) ? (array) $cfg['cookies'] : array()
		);
		foreach ( array_keys( $_COOKIE ) as $name ) {
			foreach ( $cookie_prefixes as $prefix ) {
				if ( '' !== $prefix && 0 === stripos( (string) $name, $prefix ) ) {
					return false;
				}
			}
		}

		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) $_SERVER['HTTP_USER_AGENT'] : '';
		if ( ! empty( $cfg['agents'] ) ) {
			foreach ( (array) $cfg['agents'] as $a ) {
				if ( '' !== trim( $a ) && false !== stripos( $ua, trim( $a ) ) ) {
					return false;
				}
			}
		}

		if ( ! empty( $cfg['exclude'] ) && tf_cache_match( $path, $cfg['exclude'] ) ) {
			return false;
		}

		// Query strings: tracking params are ignored, allowed params get their own copy, anything else skips the cache.
		$suffix = '';
		$query  = (string) parse_url( $uri, PHP_URL_QUERY );
		if ( '' !== $query ) {
			parse_str( $query, $params );
			$ignore = isset( $cfg['ignore_qs'] ) ? (array) $cfg['ignore_qs'] : array();
			$allow  = isset( $cfg['allow_qs'] ) ? (array) $cfg['allow_qs'] : array();
			$keep   = array();
			foreach ( $params as $k => $v ) {
				if ( tf_cache_match( (string) $k, $ignore ) ) {
					continue;
				}
				if ( in_array( (string) $k, $allow, true ) && is_scalar( $v ) ) {
					$keep[ $k ] = (string) $v;
					continue;
				}
				return false;
			}
			if ( $keep ) {
				ksort( $keep );
				$suffix = '-q' . substr( md5( http_build_query( $keep ) ), 0, 12 );
			}
		}

		$host = isset( $_SERVER['HTTP_HOST'] ) ? strtolower( (string) $_SERVER['HTTP_HOST'] ) : 'default';
		$host = preg_replace( '/[^a-z0-9.\-:]/', '', $host );
		$host = str_replace( ':', '_', $host );
		if ( ! empty( $cfg['hosts'] ) && ! in_array( $host, (array) $cfg['hosts'], true ) ) {
			return false; // Unknown Host header: don't let it create cache folders.
		}

		$https = ( ! empty( $_SERVER['HTTPS'] ) && 'off' !== strtolower( (string) $_SERVER['HTTPS'] ) )
			|| ( isset( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) && 'https' === strtolower( (string) $_SERVER['HTTP_X_FORWARDED_PROTO'] ) )
			|| ( isset( $_SERVER['SERVER_PORT'] ) && '443' === (string) $_SERVER['SERVER_PORT'] );
		$mobile = ! empty( $cfg['mobile'] ) && preg_match( '/Mobile|Android|Silk\/|Kindle|BlackBerry|Opera Mini|Opera Mobi|iPhone|iPod/i', $ua );

		$clean = '/' . trim( preg_replace( '#/+#', '/', $path ), '/' );
		$clean = preg_replace( '#[^\pL\pN/_.\-~%@]#u', '_', $clean );
		$dir   = tf_cache_dir() . '/pages/' . $host . ( '/' === $clean ? '' : $clean );
		$file  = 'index' . ( $mobile ? '-mobile' : '' ) . ( $https ? '-https' : '' ) . $suffix . '.html';

		return array(
			'dir'  => $dir,
			'file' => $file,
			'path' => $path,
		);
	}

	function tf_cache_count_hit() {
		// Sample 1 in 10 hits to keep disk writes low.
		if ( 0 !== mt_rand( 0, 9 ) ) {
			return;
		}
		$f = tf_cache_dir() . '/stats-hits.txt';
		$n = is_file( $f ) ? (int) @file_get_contents( $f ) : 0; // phpcs:ignore
		@file_put_contents( $f, (string) ( $n + 10 ), LOCK_EX ); // phpcs:ignore
	}

	/** Send a cached page and stop, or return so WordPress builds it. */
	function tf_cache_serve() {
		if ( defined( 'TF_DISABLE_CACHE' ) && TF_DISABLE_CACHE ) {
			return;
		}
		if ( isset( $_GET['tf_nocache'] ) ) {
			return; // Debug bypass: build the page fresh and don't store it.
		}
		$key = tf_cache_request_key();
		if ( ! $key ) {
			return;
		}
		$GLOBALS['tf_cache_request'] = $key;

		$cfg = tf_cache_config();
		// The preloader refreshes pages: skip the stored copy so WordPress rebuilds and re-saves it.
		$token = isset( $_SERVER['HTTP_X_TF_PRELOAD'] ) ? (string) $_SERVER['HTTP_X_TF_PRELOAD'] : '';
		if ( '' !== $token && ! empty( $cfg['token'] ) && hash_equals( (string) $cfg['token'], $token ) ) {
			return;
		}

		$file = $key['dir'] . '/' . $key['file'];
		if ( ! is_file( $file ) || filesize( $file ) < 64 ) {
			return; // Missing or truncated: rebuild.
		}
		$age      = time() - (int) filemtime( $file );
		$lifespan = isset( $cfg['lifespan'] ) ? (int) $cfg['lifespan'] : 36000;
		if ( $lifespan > 0 && $age > $lifespan ) {
			return; // Stale: let WordPress rebuild it.
		}

		$mtime = (int) filemtime( $file );
		$etag  = '"' . dechex( $mtime ) . '-' . dechex( (int) filesize( $file ) ) . '"';
		header( 'Content-Type: text/html; charset=' . ( isset( $cfg['charset'] ) ? $cfg['charset'] : 'UTF-8' ) );
		header( 'X-TF-Cache: HIT' );
		foreach ( (array) ( isset( $cfg['headers'] ) ? $cfg['headers'] : array() ) as $hk => $hv ) {
			header( $hk . ': ' . $hv );
		}
		header( 'Last-Modified: ' . gmdate( 'D, d M Y H:i:s', $mtime ) . ' GMT' );
		header( 'ETag: ' . $etag );
		header( 'Vary: Accept-Encoding' . ( ! empty( $cfg['mobile'] ) ? ', User-Agent' : '' ) );
		header( 'Cache-Control: public, max-age=0, must-revalidate' );

		$inm = isset( $_SERVER['HTTP_IF_NONE_MATCH'] ) ? trim( (string) $_SERVER['HTTP_IF_NONE_MATCH'] ) : '';
		$ims = isset( $_SERVER['HTTP_IF_MODIFIED_SINCE'] ) ? strtotime( (string) $_SERVER['HTTP_IF_MODIFIED_SINCE'] ) : 0;
		if ( ( '' !== $inm && $inm === $etag ) || ( $ims && $ims >= $mtime && '' === $inm ) ) {
			http_response_code( 304 );
			tf_cache_count_hit();
			exit;
		}

		$accept = isset( $_SERVER['HTTP_ACCEPT_ENCODING'] ) ? (string) $_SERVER['HTTP_ACCEPT_ENCODING'] : '';
		$gz     = $file . '.gz';
		$send   = $file;
		if ( false !== stripos( $accept, 'gzip' ) && is_file( $gz ) && ! ini_get( 'zlib.output_compression' ) ) {
			header( 'Content-Encoding: gzip' );
			$send = $gz;
		}
		header( 'Content-Length: ' . filesize( $send ) );
		tf_cache_count_hit();
		if ( 'HEAD' !== strtoupper( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : 'GET' ) ) {
			readfile( $send );
		}
		exit;
	}
}

if ( defined( 'TF_CACHE_DROPIN' ) && ! defined( 'TF_CACHE_SERVED_CHECK' ) ) {
	define( 'TF_CACHE_SERVED_CHECK', true );
	tf_cache_serve();
}

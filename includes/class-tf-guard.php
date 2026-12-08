<?php
/**
 * Crash guard: an error in Terra Firma must never take the whole site down.
 *
 * If a request dies with a fatal error inside Terra Firma's own files, the next request:
 *   - skips just that module, if the error was in a module's file, or
 *   - starts in safe mode (nothing but the updater loads), if it was in shared code,
 * and administrators see what happened, with a "Try again" button, plus one email.
 * Installing a different version clears it, so a fixed update always gets a fresh start.
 *
 * Loaded first and kept to plain PHP and the options API, which exist while plugins load.
 */

defined( 'ABSPATH' ) || exit;

class TF_Guard {

	const OPT = 'tf_guard';

	private static $current = '';
	private static $state   = null;

	public static function start() {
		register_shutdown_function( array( __CLASS__, 'shutdown' ) );
		$g = self::get();
		if ( $g && ( $g['version'] ?? '' ) !== TF_VERSION ) {
			delete_option( self::OPT ); // A different version: give it a clean start.
			self::$state = array();
		}
		add_action( 'admin_post_tf_guard_reset', array( __CLASS__, 'reset' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'network_admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'init', array( __CLASS__, 'alert' ), 20 );
	}

	public static function get() {
		if ( null === self::$state ) {
			$g           = get_option( self::OPT );
			self::$state = is_array( $g ) ? $g : array();
		}
		return self::$state;
	}

	public static function safe_mode() {
		return ! empty( self::get()['safe'] );
	}

	/** @param string $rel Module file, relative to the plugin folder (modules/x/y.php). */
	public static function file_off( $rel ) {
		return ! empty( self::get()['files'][ $rel ] );
	}

	public static function rel( $file ) {
		$file = str_replace( '\\', '/', (string) $file );
		$dir  = str_replace( '\\', '/', TF_DIR );
		return 0 === strpos( $file, $dir ) ? substr( $file, strlen( $dir ) ) : '';
	}

	/** Run a module's start-up; an exception switches just that module off. */
	public static function run( $rel, $fn ) {
		self::$current = $rel;
		try {
			$fn();
		} catch ( \Throwable $e ) {
			self::trip( $rel, $e->getMessage(), $e->getFile(), $e->getLine(), false );
		}
		self::$current = '';
	}

	/** Requests where a crash doesn't affect visitors: Terra Firma's own screens, cron, WP-CLI. */
	private static function harmless() {
		if ( ( defined( 'WP_CLI' ) && WP_CLI ) || ( defined( 'DOING_CRON' ) && DOING_CRON ) ) {
			return true;
		}
		// phpcs:disable WordPress.Security.NonceVerification
		$page   = isset( $_GET['page'] ) ? (string) $_GET['page'] : '';
		$action = isset( $_REQUEST['action'] ) ? (string) $_REQUEST['action'] : '';
		// phpcs:enable
		$admin = function_exists( 'is_admin' ) && is_admin();
		return $admin && ( 0 === strpos( $page, 'terra-firma' ) || 0 === strpos( $page, 'tf-' ) || ( defined( 'DOING_AJAX' ) && DOING_AJAX && 0 === strpos( $action, 'tf_' ) ) );
	}

	public static function shutdown() {
		$e = error_get_last();
		if ( ! $e || ! in_array( (int) $e['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR ), true ) ) {
			return;
		}
		$rel = self::rel( $e['file'] );
		if ( '' === $rel || self::harmless() ) {
			return;
		}
		$msg  = (string) $e['message'];
		$soft = false !== stripos( $msg, 'Maximum execution time' ) || false !== stripos( $msg, 'Allowed memory size' );
		try {
			self::trip( self::$current ? self::$current : $rel, $msg, $e['file'], (int) $e['line'], $soft );
		} catch ( \Throwable $x ) {
			unset( $x ); // Never make a bad request worse.
		}
	}

	/**
	 * Record a crash. A module's own file switches that module off; anything else means safe mode.
	 * Time-outs and memory errors only count when they repeat (3 within 10 minutes).
	 */
	private static function trip( $rel, $msg, $file, $line, $soft ) {
		$g            = self::get();
		$g['version'] = TF_VERSION;
		$key          = md5( $file . ':' . $line );
		$now          = time();
		$hits         = array_values(
			array_filter(
				(array) ( $g['hits'][ $key ] ?? array() ),
				function ( $t ) use ( $now ) {
					return $t > $now - 600;
				}
			)
		);
		$hits[]            = $now;
		$g['hits'][ $key ] = $hits;
		if ( $soft && count( $hits ) < 3 ) {
			self::save( $g );
			return;
		}
		// First line only: no stack traces (they can include file paths and values).
		$clean = preg_split( '/\s+in\s+\/|\nStack trace:|\n/', (string) $msg )[0];
		$entry = array(
			'message' => substr( trim( $clean ), 0, 300 ),
			'file'    => self::rel( $file ),
			'line'    => (int) $line,
			'time'    => $now,
		);
		if ( 0 === strpos( $rel, 'modules/' ) ) {
			$g['files'][ $rel ] = $entry;
		} else {
			$g['safe'] = $entry;
		}
		$g['notified'] = false;
		self::save( $g );
		if ( class_exists( 'TF_Activity' ) ) {
			try {
				TF_Activity::log( 'security', 0 === strpos( $rel, 'modules/' ) ? self::module_name( $rel ) : 'Terra Firma', sprintf( /* translators: %s: error */ __( 'Switched off after an error: %s', 'terra-firma' ), $entry['message'] ), 'critical', 0 );
			} catch ( Throwable $e ) {
				unset( $e ); // Logging must never make a crash worse.
			}
		}
	}

	private static function save( $g ) {
		self::$state = $g;
		update_option( self::OPT, $g, true );
	}

	/* ------------------------------------------------------------------ */
	/* Telling people                                                      */
	/* ------------------------------------------------------------------ */

	private static function module_name( $rel ) {
		if ( class_exists( 'TF_Plugin' ) ) {
			foreach ( TF_Plugin::instance()->modules() as $m ) {
				if ( isset( $m->file ) && $m->file === $rel ) {
					return $m->title();
				}
			}
		}
		return ucwords( str_replace( array( '-', '_' ), ' ', basename( $rel, '.php' ) ) );
	}

	public static function notice() {
		$g = self::get();
		if ( ( empty( $g['safe'] ) && empty( $g['files'] ) ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=tf_guard_reset' ), 'tf_guard_reset' );
		if ( ! empty( $g['safe'] ) ) {
			$e = $g['safe'];
			echo '<div class="notice notice-error"><p><strong>Terra Firma is in safe mode.</strong> '
				. esc_html__( 'It stopped itself after an error so the rest of your site keeps working. Its modules (including the page cache and firewall) are off until it’s fixed; your settings are kept.', 'terra-firma' )
				. '</p><p><code>' . esc_html( $e['message'] . ' — ' . $e['file'] . ':' . $e['line'] ) . '</code></p><p>'
				. esc_html__( 'Installing a Terra Firma update turns it back on automatically.', 'terra-firma' )
				. ' <a class="button button-small" href="' . esc_url( $url ) . '">' . esc_html__( 'Try again now', 'terra-firma' ) . '</a></p></div>';
			return;
		}
		$names = array();
		foreach ( $g['files'] as $rel => $e ) {
			$names[] = self::module_name( $rel ) . ' (' . $e['message'] . ')';
		}
		echo '<div class="notice notice-warning"><p><strong>Terra Firma:</strong> '
			. esc_html( sprintf( /* translators: %s: modules and errors */ __( 'these modules hit an error and were switched off so the rest of your site keeps working: %s.', 'terra-firma' ), implode( '; ', $names ) ) )
			. ' <a class="button button-small" href="' . esc_url( $url ) . '">' . esc_html__( 'Try again', 'terra-firma' ) . '</a></p></div>';
	}

	/** One email per trip, once WordPress can send mail. */
	public static function alert() {
		$g = self::get();
		if ( ! empty( $g['notified'] ) || ( empty( $g['safe'] ) && empty( $g['files'] ) ) || ! function_exists( 'wp_mail' ) ) {
			return;
		}
		$g['notified'] = true;
		self::save( $g );
		$site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$lines = array();
		if ( ! empty( $g['safe'] ) ) {
			$lines[] = __( 'Terra Firma hit an error and switched itself into safe mode, so your site keeps working without it.', 'terra-firma' );
			$lines[] = $g['safe']['message'] . ' — ' . $g['safe']['file'] . ':' . $g['safe']['line'];
		}
		foreach ( (array) ( $g['files'] ?? array() ) as $rel => $e ) {
			$lines[] = sprintf( /* translators: 1: module, 2: error */ __( 'Switched off %1$s: %2$s', 'terra-firma' ), self::module_name( $rel ), $e['message'] . ' — ' . $e['file'] . ':' . $e['line'] );
		}
		$lines[] = '';
		$lines[] = __( 'Your settings are kept. Installing a Terra Firma update turns it back on, or use “Try again” in your WordPress admin:', 'terra-firma' );
		$lines[] = admin_url();
		/* translators: %s: site name */
		wp_mail( get_option( 'admin_email' ), sprintf( __( '[%s] Terra Firma switched itself off after an error', 'terra-firma' ), $site ), implode( "\n", $lines ) );
	}

	public static function reset() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ) );
		}
		check_admin_referer( 'tf_guard_reset' );
		delete_option( self::OPT );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}
}

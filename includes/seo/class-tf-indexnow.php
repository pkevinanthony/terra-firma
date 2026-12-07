<?php
/**
 * IndexNow: tells Bing, Yandex, Seznam, Naver and other IndexNow engines
 * the moment a page is published, updated or removed.
 */

defined( 'ABSPATH' ) || exit;

class TF_IndexNow {

	const KEY_OPTION = 'tf_indexnow_key';
	const LOG_OPTION = 'tf_indexnow_log';
	const ENDPOINT   = 'https://api.indexnow.org/indexnow';

	/** @var string[] */
	private static $queue = array();

	public static function init() {
		add_action( 'init', array( __CLASS__, 'serve_key' ), 0 );
		add_action( 'transition_post_status', array( __CLASS__, 'on_status' ), 20, 3 );
		add_action( 'shutdown', array( __CLASS__, 'flush' ) );
	}

	public static function key() {
		$k = (string) get_option( self::KEY_OPTION, '' );
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $k ) ) {
			$k = bin2hex( random_bytes( 16 ) );
			update_option( self::KEY_OPTION, $k, true );
		}
		return $k;
	}

	public static function key_url() {
		return home_url( '/' . self::key() . '.txt' );
	}

	/** Serve /{key}.txt so engines can verify the site. */
	public static function serve_key() {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$key  = (string) get_option( self::KEY_OPTION, '' );
		$base = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
		if ( '' === $key || $path !== $base . '/' . $key . '.txt' ) {
			return;
		}
		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Robots-Tag: noindex' );
		echo esc_html( $key );
		exit;
	}

	/** Only real sites that allow indexing. */
	public static function allowed() {
		if ( '1' !== (string) get_option( 'blog_public' ) ) {
			return false;
		}
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		if ( preg_match( '/(^localhost$|\.local$|\.test$|\.localhost$|^127\.|^10\.|^192\.168\.)/', $host ) ) {
			return false;
		}
		return ! function_exists( 'wp_get_environment_type' ) || 'local' !== wp_get_environment_type();
	}

	public static function on_status( $new, $old, $post ) {
		if ( wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) ) {
			return;
		}
		if ( ! array_key_exists( $post->post_type, TF_SEO::post_types() ) ) {
			return;
		}
		$published_now = 'publish' === $new;
		$removed_now   = 'publish' === $old && 'publish' !== $new;
		if ( ! $published_now && ! $removed_now ) {
			return;
		}
		if ( $published_now && TF_SEO::is_noindex( $post ) ) {
			return;
		}
		$url = get_permalink( $post );
		if ( $url && false === strpos( $url, '?p=' ) && false === strpos( $url, '__trashed' ) ) {
			self::$queue[] = $url;
		}
	}

	/** Send queued URLs once, at the end of the request. */
	public static function flush() {
		if ( ! self::$queue ) {
			return;
		}
		$urls        = array_values( array_unique( self::$queue ) );
		self::$queue = array();
		self::submit( $urls, false );
	}

	/**
	 * @param string[] $urls
	 * @param bool     $wait Wait for the answer (manual submissions) or fire and forget.
	 * @return array{ok:bool,code:int,message:string}
	 */
	public static function submit( $urls, $wait = true ) {
		$urls = array_slice( array_values( array_filter( array_map( 'esc_url_raw', (array) $urls ) ) ), 0, 10000 );
		if ( ! $urls ) {
			return array( 'ok' => false, 'code' => 0, 'message' => __( 'No URLs to submit.', 'terra-firma' ) );
		}
		if ( ! self::allowed() ) {
			return array( 'ok' => false, 'code' => 0, 'message' => __( 'Skipped: this site isn’t public (search engines are discouraged, or it’s a local or staging address).', 'terra-firma' ) );
		}
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$r    = wp_remote_post(
			(string) apply_filters( 'terra_firma_indexnow_endpoint', self::ENDPOINT ),
			array(
				'timeout'  => $wait ? 15 : 3,
				'blocking' => $wait,
				'headers'  => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'body'     => wp_json_encode( array( 'host' => $host, 'key' => self::key(), 'keyLocation' => self::key_url(), 'urlList' => $urls ) ),
			)
		);
		$code = $wait && ! is_wp_error( $r ) ? (int) wp_remote_retrieve_response_code( $r ) : 0;
		$ok   = ! is_wp_error( $r ) && ( ! $wait || in_array( $code, array( 200, 202 ), true ) );
		$msg  = is_wp_error( $r ) ? $r->get_error_message() : self::explain( $code, $wait );
		$log  = (array) get_option( self::LOG_OPTION, array() );
		array_unshift( $log, array( 'time' => time(), 'urls' => array_slice( $urls, 0, 5 ), 'count' => count( $urls ), 'ok' => $ok, 'code' => $code, 'message' => $msg ) );
		update_option( self::LOG_OPTION, array_slice( $log, 0, 30 ), false );
		return array( 'ok' => $ok, 'code' => $code, 'message' => $msg );
	}

	private static function explain( $code, $wait ) {
		if ( ! $wait ) {
			return __( 'Sent', 'terra-firma' );
		}
		switch ( $code ) {
			case 200:
				return __( 'Accepted', 'terra-firma' );
			case 202:
				return __( 'Accepted — the key is still being verified', 'terra-firma' );
			case 400:
				return __( 'Rejected: bad request', 'terra-firma' );
			case 403:
				return __( 'Rejected: the key file couldn’t be verified', 'terra-firma' );
			case 422:
				return __( 'Rejected: URLs don’t belong to this site', 'terra-firma' );
			case 429:
				return __( 'Too many requests — try again later', 'terra-firma' );
			default:
				/* translators: %d: HTTP status */
				return sprintf( __( 'HTTP %d', 'terra-firma' ), $code );
		}
	}

	public static function log() {
		return (array) get_option( self::LOG_OPTION, array() );
	}
}

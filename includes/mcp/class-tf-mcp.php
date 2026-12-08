<?php
/**
 * Native MCP server (Model Context Protocol, Streamable HTTP transport).
 *
 * Endpoint: POST /wp-json/terra-firma/v1/mcp  (JSON-RPC 2.0)
 * Auth:     Authorization: Bearer tfk_…  (or X-TF-Key header, an Application
 *           Password, or — when allowed per key — the key in the URL:
 *           /wp-json/terra-firma/v1/mcp/k/tfk_… for apps that can't send headers).
 *
 * Every tool runs as the WordPress user the key belongs to, so normal
 * capabilities apply on top of the key's scope (read, write or full).
 */

defined( 'ABSPATH' ) || exit;

class TF_MCP {

	const NS        = 'terra-firma/v1';
	const KEYS      = 'tf_mcp_keys';
	const LOG       = 'tf_mcp_log';
	const VERSIONS  = array( '2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05' );

	/** @var array|null Key used for this request. */
	private static $key = null;

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_filter( 'determine_current_user', array( __CLASS__, 'authenticate' ), 30 );
	}

	public static function endpoint() {
		return rest_url( self::NS . '/mcp' );
	}

	public static function routes() {
		$args = array(
			array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'handle' ), 'permission_callback' => array( __CLASS__, 'permission' ) ),
			array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'no_stream' ), 'permission_callback' => '__return_true' ),
			array( 'methods' => 'DELETE', 'callback' => array( __CLASS__, 'end_session' ), 'permission_callback' => '__return_true' ),
		);
		register_rest_route( self::NS, '/mcp', $args );
		register_rest_route( self::NS, '/mcp/k/(?P<key>tfk_[A-Za-z0-9_]+)', $args );
	}

	/* ------------------------------------------------------------------ */
	/* Keys                                                                */
	/* ------------------------------------------------------------------ */

	public static function keys() {
		$k = get_option( self::KEYS, array() );
		return is_array( $k ) ? $k : array();
	}

	/* Each key record is sealed with a key from wp-config.php, so a key can't be planted or loosened in the database. */

	private static function key_data( $id, $k ) {
		return implode( '|', array( 'tfk', $id, $k['hash'], (int) $k['user'], $k['scope'], (int) ! empty( $k['url_ok'] ), (int) ( $k['expires'] ?? 0 ), implode( ',', (array) ( $k['ips'] ?? array() ) ), (int) ! empty( $k['approve'] ) ) );
	}

	private static function seal_key( $id, &$k ) {
		$k['mac'] = TF_Secrets::mac( self::key_data( $id, $k ) );
	}

	private static function key_sealed( $id, $k ) {
		return TF_Secrets::mac_ok( self::key_data( $id, $k ), (string) ( $k['mac'] ?? '' ) );
	}

	private static function sealing_done() {
		return TF_Secrets::mac_ok( 'tf_mcp_keys_sealed|' . home_url(), (string) get_option( 'tf_mcp_keys_sealed', '' ) );
	}

	/** Once, after updating: seal the keys that already exist. From then on unsealed keys are refused. */
	public static function seal_existing() {
		if ( self::sealing_done() ) {
			return;
		}
		$keys = self::keys();
		foreach ( $keys as $id => &$k ) {
			if ( is_array( $k ) && ! empty( $k['hash'] ) ) {
				self::seal_key( $id, $k );
			}
		}
		unset( $k );
		update_option( self::KEYS, $keys, false );
		update_option( 'tf_mcp_keys_sealed', TF_Secrets::mac( 'tf_mcp_keys_sealed|' . home_url() ), false );
	}

	/**
	 * Create a key. Returns the full key once; only a hash is stored.
	 *
	 * @param string $scope read | write | full
	 * @param array  $opts  expires (timestamp, 0 = never), ips (allowed addresses/ranges), approve (risky actions wait for the owner).
	 */
	public static function create_key( $name, $user_id, $scope = 'write', $url_ok = false, $opts = array() ) {
		self::seal_existing();
		$id     = strtolower( wp_generate_password( 8, false ) );
		$secret = wp_generate_password( 32, false );
		$keys   = self::keys();
		$scope  = in_array( $scope, array( 'read', 'write', 'full' ), true ) ? $scope : 'write';
		$k      = array(
			'name'    => sanitize_text_field( $name ),
			'user'    => (int) $user_id,
			'hash'    => hash( 'sha256', $secret ),
			'scope'   => $scope,
			'url_ok'  => (bool) $url_ok,
			'created' => time(),
			'used'    => 0,
			'ip'      => '',
			'expires' => max( 0, (int) ( $opts['expires'] ?? 0 ) ),
			'ips'     => self::clean_ips( $opts['ips'] ?? array() ),
			'approve' => array_key_exists( 'approve', $opts ) ? (bool) $opts['approve'] : 'full' === $scope,
			'seen'    => array(),
		);
		self::seal_key( $id, $k );
		$keys[ $id ] = $k;
		update_option( self::KEYS, $keys, false );
		if ( class_exists( 'TF_Activity' ) ) {
			TF_Activity::log( 'ai', $k['name'], sprintf( 'Access: %s', $scope ), 'full' === $scope ? 'warning' : 'info' );
		}
		return 'tfk_' . $id . '_' . $secret;
	}

	/** Change a key's limits (owner only, from the admin screen). */
	public static function set_limits( $id, $expires, $ips, $approve ) {
		self::seal_existing();
		$keys = self::keys();
		if ( ! isset( $keys[ $id ] ) ) {
			return false;
		}
		$keys[ $id ]['expires'] = max( 0, (int) $expires );
		$keys[ $id ]['ips']     = self::clean_ips( $ips );
		$keys[ $id ]['approve'] = (bool) $approve;
		self::seal_key( $id, $keys[ $id ] );
		update_option( self::KEYS, $keys, false );
		if ( class_exists( 'TF_Activity' ) ) {
			TF_Activity::log( 'ai', $keys[ $id ]['name'], sprintf( 'Expires: %s · IPs: %s · Ask first: %s', $expires ? gmdate( 'Y-m-d', (int) $expires ) : 'never', $keys[ $id ]['ips'] ? implode( ', ', $keys[ $id ]['ips'] ) : 'any', $approve ? 'yes' : 'no' ) );
		}
		return true;
	}

	public static function clean_ips( $ips ) {
		$ips = is_array( $ips ) ? $ips : preg_split( '/[\s,]+/', (string) $ips );
		$out = array();
		foreach ( $ips as $ip ) {
			$ip = trim( (string) $ip );
			$net = explode( '/', $ip )[0];
			if ( '' !== $ip && filter_var( $net, FILTER_VALIDATE_IP ) ) {
				$out[] = $ip;
			}
		}
		return array_values( array_unique( $out ) );
	}

	public static function revoke_key( $id ) {
		$keys = self::keys();
		if ( isset( $keys[ $id ] ) && class_exists( 'TF_Activity' ) ) {
			TF_Activity::log( 'ai', $keys[ $id ]['name'] );
		}
		unset( $keys[ $id ] );
		update_option( self::KEYS, $keys, false );
	}

	/** @return array|null Key record with 'id'. */
	public static function find_key( $raw ) {
		if ( ! preg_match( '/^tfk_([a-z0-9]{8})_([A-Za-z0-9]{32})$/', (string) $raw, $m ) ) {
			return null;
		}
		$keys = self::keys();
		if ( ! isset( $keys[ $m[1] ] ) || ! hash_equals( $keys[ $m[1] ]['hash'], hash( 'sha256', $m[2] ) ) ) {
			return null;
		}
		$k = $keys[ $m[1] ];
		if ( self::sealing_done() && ! self::key_sealed( $m[1], $k ) ) {
			self::once( 'tamper' . $m[1], function () use ( $k ) {
				TF_Activity::log( 'ai', $k['name'] ?? '?', __( 'This key’s record was changed in the database, so it was refused.', 'terra-firma' ), 'critical', 0 );
				TF_Activity::alert( 'tamper', __( 'An AI key was refused: its record was changed in the database', 'terra-firma' ), __( 'Someone edited or planted an AI key directly in the database. Check Terra Firma › AI › Connect, disconnect keys you don’t recognise, and run a security scan.', 'terra-firma' ) );
			} );
			return null;
		}
		if ( ! empty( $k['expires'] ) && time() > (int) $k['expires'] ) {
			return null;
		}
		return array_merge( $k, array( 'id' => $m[1] ) );
	}

	/** Run $fn at most once an hour for $what. */
	private static function once( $what, $fn ) {
		$t = 'tf_mcp_once_' . md5( $what );
		if ( ! get_transient( $t ) ) {
			set_transient( $t, 1, HOUR_IN_SECONDS );
			if ( class_exists( 'TF_Activity' ) ) {
				$fn();
			}
		}
	}

	private static function ip() {
		return function_exists( 'tf_waf_ip' ) ? tf_waf_ip() : ( isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '' ); // phpcs:ignore
	}

	/** IP lock and new-IP alert. Returns false when the key may not be used from here. */
	private static function check_ip( $key ) {
		$ip = self::ip();
		if ( ! empty( $key['ips'] ) && ( ! function_exists( 'tf_waf_ip_in' ) || ! tf_waf_ip_in( $ip, $key['ips'] ) ) ) {
			self::once( 'ipblock' . $key['id'] . $ip, function () use ( $key, $ip ) {
				/* translators: %s: IP */
				TF_Activity::log( 'ai', $key['name'], sprintf( __( 'Used from %s, which isn’t on its allowed list, so it was refused.', 'terra-firma' ), $ip ), 'warning', 0 );
			} );
			return false;
		}
		$keys = self::keys();
		if ( ! isset( $keys[ $key['id'] ] ) ) {
			return true;
		}
		$seen = (array) ( $keys[ $key['id'] ]['seen'] ?? array() );
		if ( ! in_array( $ip, $seen, true ) ) {
			if ( $seen ) {
				/* translators: 1: key 2: IP */
				$text = sprintf( __( 'AI key “%1$s” was used from a new IP address: %2$s', 'terra-firma' ), $key['name'], $ip );
				TF_Activity::log( 'ai', $key['name'], $text, 'warning', (int) $key['user'] );
				TF_Activity::alert( 'ai', $text, __( 'If this wasn’t you or your AI app (apps sometimes move between servers), disconnect the key in Terra Firma › AI › Connect. You can also lock a key to fixed addresses there.', 'terra-firma' ) );
			}
			$seen[] = $ip;
			$keys[ $key['id'] ]['seen'] = array_slice( $seen, -20 );
			update_option( self::KEYS, $keys, false ); // "seen" isn't sealed: it only decides when to warn.
		}
		return true;
	}

	private static function is_mcp_request() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore
		return false !== strpos( $uri, 'terra-firma/v1/mcp' ) || false !== strpos( $uri, 'terra-firma%2Fv1%2Fmcp' );
	}

	private static function raw_key() {
		$h = '';
		foreach ( array( 'HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION' ) as $s ) {
			if ( ! empty( $_SERVER[ $s ] ) && 0 === stripos( (string) $_SERVER[ $s ], 'bearer ' ) ) {
				$h = trim( substr( (string) wp_unslash( $_SERVER[ $s ] ), 7 ) ); // phpcs:ignore
			}
		}
		if ( ! $h && function_exists( 'getallheaders' ) ) {
			foreach ( (array) getallheaders() as $k => $v ) {
				if ( 'authorization' === strtolower( $k ) && 0 === stripos( (string) $v, 'bearer ' ) ) {
					$h = trim( substr( (string) $v, 7 ) );
				}
			}
		}
		if ( ! $h && ! empty( $_SERVER['HTTP_X_TF_KEY'] ) ) {
			$h = trim( (string) wp_unslash( $_SERVER['HTTP_X_TF_KEY'] ) ); // phpcs:ignore
		}
		if ( ! $h ) {
			$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore
			if ( preg_match( '#/mcp/k/(tfk_[A-Za-z0-9_]+)#', $uri, $m ) ) {
				$h = $m[1];
				$GLOBALS['tf_mcp_url_key'] = true;
			}
		}
		return $h;
	}

	public static function authenticate( $user_id ) {
		if ( $user_id || ! self::is_mcp_request() || ! TF_Settings::is_enabled( 'mcp_server' ) ) {
			return $user_id;
		}
		$raw = self::raw_key();
		if ( ! $raw ) {
			return $user_id;
		}
		self::seal_existing();
		$key = self::find_key( $raw );
		if ( ! $key || ( ! empty( $GLOBALS['tf_mcp_url_key'] ) && empty( $key['url_ok'] ) ) || ! self::check_ip( $key ) ) {
			return $user_id;
		}
		$user = get_userdata( (int) $key['user'] );
		if ( ! $user ) {
			return $user_id;
		}
		self::$key = $key;
		return (int) $user->ID;
	}

	/** Was this request signed in with an AI key (rather than a browser session)? */
	public static function current_key_is_token() {
		return (bool) self::$key;
	}

	/** Key in use, or a pseudo-key for Application Password logins. */
	public static function current_key() {
		if ( self::$key ) {
			return self::$key;
		}
		if ( is_user_logged_in() && TF_Settings::get_value( 'mcp_server', 'app_passwords', true ) ) {
			return array( 'id' => 'app', 'name' => __( 'Application password', 'terra-firma' ), 'user' => get_current_user_id(), 'scope' => 'write' );
		}
		return null;
	}

	public static function permission() {
		if ( ! TF_Settings::is_enabled( 'mcp_server' ) ) {
			return new WP_Error( 'tf_mcp_off', __( 'The MCP server is turned off.', 'terra-firma' ), array( 'status' => 404 ) );
		}
		if ( ! self::current_key() ) {
			return new WP_Error( 'tf_mcp_auth', __( 'Missing or invalid Terra Firma MCP key.', 'terra-firma' ), array( 'status' => 401 ) );
		}
		// 120 calls a minute per key.
		$k = 'tf_mcp_rl_' . self::current_key()['id'] . '_' . (int) floor( time() / 60 );
		$n = (int) get_transient( $k ) + 1;
		set_transient( $k, $n, 120 );
		if ( $n > (int) apply_filters( 'terra_firma_mcp_rate_limit', 120 ) ) {
			return new WP_Error( 'tf_mcp_rate', __( 'Too many requests. Slow down.', 'terra-firma' ), array( 'status' => 429 ) );
		}
		return true;
	}

	public static function no_stream() {
		$r = new WP_REST_Response( array( 'error' => 'This MCP server answers POST requests only (no SSE stream).' ), 405 );
		$r->header( 'Allow', 'POST, DELETE' );
		return $r;
	}

	public static function end_session() {
		return new WP_REST_Response( null, 204 );
	}

	/* ------------------------------------------------------------------ */
	/* JSON-RPC                                                            */
	/* ------------------------------------------------------------------ */

	public static function handle( WP_REST_Request $request ) {
		$body = json_decode( $request->get_body(), true );
		if ( null === $body && JSON_ERROR_NONE !== json_last_error() ) {
			return self::respond( self::error( null, -32700, 'Parse error' ) );
		}
		$batch = is_array( $body ) && array_keys( $body ) === range( 0, count( $body ) - 1 ) && $body;
		$msgs  = $batch ? $body : array( $body );
		$out   = array();
		$sid   = '';
		foreach ( $msgs as $m ) {
			$r = self::dispatch( $m, $request, $sid );
			if ( null !== $r ) {
				$out[] = $r;
			}
		}
		if ( ! $out ) {
			// Only notifications or responses: 202 with no body.
			status_header( 202 );
			exit;
		}
		$resp = self::respond( $batch ? $out : $out[0] );
		if ( $sid ) {
			$resp->header( 'Mcp-Session-Id', $sid );
		}
		return $resp;
	}

	private static function respond( $data ) {
		$r = new WP_REST_Response( $data, 200 );
		$r->header( 'Cache-Control', 'no-store' );
		$r->header( 'Access-Control-Expose-Headers', 'Mcp-Session-Id' );
		return $r;
	}

	private static function error( $id, $code, $message, $data = null ) {
		$e = array( 'code' => $code, 'message' => $message );
		if ( null !== $data ) {
			$e['data'] = $data;
		}
		return array( 'jsonrpc' => '2.0', 'id' => $id, 'error' => $e );
	}

	private static function result( $id, $result ) {
		return array( 'jsonrpc' => '2.0', 'id' => $id, 'result' => $result );
	}

	private static function dispatch( $m, $request, &$sid ) {
		if ( ! is_array( $m ) || ( $m['jsonrpc'] ?? '' ) !== '2.0' ) {
			return self::error( null, -32600, 'Invalid Request' );
		}
		$has_id = array_key_exists( 'id', $m );
		$id     = $has_id ? $m['id'] : null;
		if ( ! isset( $m['method'] ) ) {
			return null; // A response from the client (e.g. to a ping); nothing to do.
		}
		$method = (string) $m['method'];
		$params = isset( $m['params'] ) && is_array( $m['params'] ) ? $m['params'] : array();
		if ( ! $has_id ) {
			return null; // Notifications (initialized, cancelled…) need no reply.
		}
		switch ( $method ) {
			case 'initialize':
				$want = (string) ( $params['protocolVersion'] ?? '' );
				$sid  = wp_generate_uuid4();
				return self::result(
					$id,
					array(
						'protocolVersion' => in_array( $want, self::VERSIONS, true ) ? $want : self::VERSIONS[0],
						'capabilities'    => array( 'tools' => array( 'listChanged' => false ) ),
						'serverInfo'      => array(
							'name'    => 'terra-firma',
							'title'   => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) . ' — WordPress (Terra Firma)',
							'version' => TF_VERSION,
						),
						'instructions'    => self::instructions(),
					)
				);
			case 'ping':
				return self::result( $id, new stdClass() );
			case 'tools/list':
				return self::result( $id, array( 'tools' => TF_MCP_Tools::listing( self::current_key() ) ) );
			case 'tools/call':
				return self::result( $id, self::call( (string) ( $params['name'] ?? '' ), (array) ( $params['arguments'] ?? array() ) ) );
			case 'resources/list':
				return self::result( $id, array( 'resources' => array() ) );
			case 'resources/templates/list':
				return self::result( $id, array( 'resourceTemplates' => array() ) );
			case 'prompts/list':
				return self::result( $id, array( 'prompts' => array() ) );
			case 'logging/setLevel':
				return self::result( $id, new stdClass() );
		}
		return self::error( $id, -32601, 'Method not found: ' . $method );
	}

	private static function instructions() {
		$u = wp_get_current_user();
		return sprintf(
			"You are connected to the WordPress site %s (%s) through Terra Firma, signed in as %s (%s). Key scope: %s.\n"
			. "PRIORITY: site speed. Start with tf_perf_overview. Improve performance by proposing settings with tf_perf_propose (the owner approves each change in WordPress), then report the measured before/after with tf_perf_impact. For SEO use tf_seo_overview, iterate with tf_seo_check (instant scoring, nothing saved) and submit with tf_seo_propose.\n"
			. "Tips: call wp_site_info for general context. Prefer creating posts as drafts unless asked to publish. Use wp_rest_request for anything a dedicated tool doesn't cover (e.g. WooCommerce at /wc/v3/…). Confirm with the user before deleting or deactivating anything. Terra Firma tools (tf_*) manage the plugin's modules, security, backups and performance.",
			wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			home_url(),
			$u ? $u->user_login : '?',
			$u && $u->roles ? implode( ', ', $u->roles ) : '',
			self::current_key()['scope'] ?? 'write'
		);
	}

	/** Run a tool and shape the MCP result. */
	public static function call( $name, $args ) {
		$start = microtime( true );
		$key   = self::current_key();
		$tool  = TF_MCP_Tools::get( $name, $key );
		if ( ! $tool ) {
			$res = new WP_Error( 'tf_mcp_tool', sprintf( 'Unknown or unavailable tool: %s', $name ) );
		} else {
			$args    = is_array( $args ) ? $args : array();
			$missing = array();
			foreach ( (array) $tool['schema'] as $k => $p ) {
				if ( ! empty( $p['required'] ) && ( ! array_key_exists( $k, $args ) || '' === $args[ $k ] || null === $args[ $k ] ) ) {
					$missing[] = $k;
				}
			}
			$gate = $missing ? true : self::gate( $name, $tool, $args, $key );
			try {
				$res = $missing
					? new WP_Error( 'tf_mcp_args', sprintf( 'Missing required argument: %s', implode( ', ', $missing ) ) )
					: ( true === $gate ? call_user_func( $tool['run'], $args ) : $gate );
			} catch ( Throwable $e ) {
				$res = new WP_Error( 'tf_mcp_exception', $e->getMessage() );
			}
		}
		self::log( $name, $args, ! is_wp_error( $res ), (int) round( ( microtime( true ) - $start ) * 1000 ), is_wp_error( $res ) ? $res->get_error_message() : '' );
		if ( is_wp_error( $res ) ) {
			return array( 'content' => array( array( 'type' => 'text', 'text' => 'Error: ' . $res->get_error_message() ) ), 'isError' => true );
		}
		$json = wp_json_encode( $res, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );
		$out  = array( 'content' => array( array( 'type' => 'text', 'text' => (string) $json ) ) );
		if ( is_array( $res ) && array_keys( $res ) !== range( 0, count( $res ) - 1 ) ) {
			$out['structuredContent'] = $res;
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* Approval for risky actions                                          */
	/* ------------------------------------------------------------------ */

	const APPROVALS = 'tf_mcp_approvals';

	/** Could this call hand over the site, lock the owner out or destroy data? */
	public static function risky( $name, $tool, $args ) {
		if ( 'destructive' === ( $tool['mode'] ?? '' ) ) {
			return true;
		}
		if ( in_array( $name, array( 'wp_create_user', 'wp_update_user', 'wp_update_settings', 'wp_manage_plugin', 'wp_install_plugin', 'wp_switch_theme', 'wp_run_ability', 'tf_restore_history', 'tf_security_fix', 'tf_firewall_ip' ), true ) ) {
			return true;
		}
		if ( 'wp_rest_request' === $name ) {
			return 'GET' !== strtoupper( (string) ( $args['method'] ?? 'GET' ) );
		}
		if ( 'tf_update_module' === $name ) {
			$m = TF_Plugin::instance()->module( sanitize_key( (string) ( $args['id'] ?? '' ) ) );
			return ! $m || 'security' === $m->category || in_array( $m->id, array( 'mcp_server', 'code_snippets', 'backup_migration', 'file_manager' ), true );
		}
		return false;
	}

	private static function args_hash( $args ) {
		unset( $args['approval_id'] );
		ksort( $args );
		return hash( 'sha256', (string) wp_json_encode( $args ) );
	}

	public static function approvals() {
		$a   = get_option( self::APPROVALS, array() );
		$a   = is_array( $a ) ? $a : array();
		$now = time();
		return array_filter( $a, function ( $r ) use ( $now ) { return (int) $r['expires'] > $now || 'pending' !== $r['status']; } );
	}

	public static function pending_count() {
		$n = 0;
		foreach ( self::approvals() as $r ) {
			$n += 'pending' === $r['status'] && (int) $r['expires'] > time() ? 1 : 0;
		}
		return $n;
	}

	/**
	 * True when the call may run now; otherwise a WP_Error explaining how to get it approved.
	 */
	private static function gate( $name, $tool, &$args, $key ) {
		if ( empty( $key['approve'] ) || 'app' === ( $key['id'] ?? '' ) || ! self::risky( $name, $tool, $args ) ) {
			unset( $args['approval_id'] );
			return true;
		}
		$all  = self::approvals();
		$hash = self::args_hash( $args );
		$aid  = sanitize_key( (string) ( $args['approval_id'] ?? '' ) );
		unset( $args['approval_id'] );
		if ( $aid && isset( $all[ $aid ] ) ) {
			$r = $all[ $aid ];
			if ( $r['kid'] !== $key['id'] || $r['tool'] !== $name || ! hash_equals( $r['hash'], $hash ) ) {
				return new WP_Error( 'tf_mcp_approval', 'That approval was for a different action. Ask again with the exact same arguments.' );
			}
			if ( 'approved' === $r['status'] && (int) $r['expires'] > time() ) {
				$all[ $aid ]['status'] = 'used';
				$all[ $aid ]['used']   = time();
				update_option( self::APPROVALS, $all, false );
				return true;
			}
			if ( 'denied' === $r['status'] ) {
				return new WP_Error( 'tf_mcp_denied', 'The site owner declined this action. Don’t retry it; ask them what they’d like instead.' );
			}
			if ( 'used' === $r['status'] ) {
				return new WP_Error( 'tf_mcp_approval', 'That approval was already used. Each approval covers one call.' );
			}
			return new WP_Error( 'tf_mcp_pending', sprintf( 'Still waiting for the site owner to approve request %s. Ask them to approve it at %s, then call again with approval_id "%s".', $aid, admin_url( 'admin.php?page=terra-firma-ai&tab=approvals' ), $aid ) );
		}
		// Reuse an open request for the same action instead of piling up duplicates.
		foreach ( $all as $id => $r ) {
			if ( 'pending' === $r['status'] && $r['kid'] === $key['id'] && $r['tool'] === $name && hash_equals( $r['hash'], $hash ) && (int) $r['expires'] > time() ) {
				$aid = $id;
			}
		}
		if ( ! $aid ) {
			$aid         = strtolower( wp_generate_password( 10, false ) );
			$shown       = $args;
			array_walk_recursive(
				$shown,
				function ( &$v, $k ) {
					if ( is_string( $k ) && preg_match( '/pass|secret|token|key/i', $k ) ) {
						$v = '•••';
					} elseif ( is_string( $v ) && strlen( $v ) > 400 ) {
						$v = substr( $v, 0, 397 ) . '…';
					}
				}
			);
			$all[ $aid ] = array(
				'kid'     => $key['id'],
				'key'     => $key['name'],
				'tool'    => $name,
				'title'   => $tool['title'],
				'args'    => $shown,
				'hash'    => $hash,
				'created' => time(),
				'expires' => time() + DAY_IN_SECONDS,
				'status'  => 'pending',
				'ip'      => self::ip(),
			);
			uasort( $all, function ( $a, $b ) { return $a['created'] <=> $b['created']; } );
			update_option( self::APPROVALS, array_slice( $all, -100, null, true ), false );
			if ( class_exists( 'TF_Activity' ) ) {
				/* translators: 1: key 2: action */
				TF_Activity::log( 'ai', $key['name'], sprintf( __( 'Asked to: %s', 'terra-firma' ), $tool['title'] ), 'info', (int) $key['user'] );
			}
		}
		return new WP_Error(
			'tf_mcp_needs_approval',
			sprintf(
				'This is a high-impact action, so the site owner must approve it first. Tell them: "Please approve request %1$s (%2$s) at %3$s". Once they have, call %4$s again with exactly the same arguments plus approval_id: "%1$s". The request expires in 24 hours.',
				$aid,
				$tool['title'],
				admin_url( 'admin.php?page=terra-firma-ai&tab=approvals' ),
				$name
			)
		);
	}

	/** Owner's decision (admin screen only — never through an AI key). */
	public static function decide( $id, $approve ) {
		$all = self::approvals();
		if ( ! isset( $all[ $id ] ) || 'pending' !== $all[ $id ]['status'] || self::$key ) {
			return false;
		}
		$all[ $id ]['status']  = $approve ? 'approved' : 'denied';
		$all[ $id ]['by']      = get_current_user_id();
		$all[ $id ]['decided'] = time();
		$all[ $id ]['expires'] = time() + HOUR_IN_SECONDS; // An approval must be used within the hour.
		update_option( self::APPROVALS, $all, false );
		if ( class_exists( 'TF_Activity' ) ) {
			TF_Activity::log( 'ai', $all[ $id ]['key'], sprintf( $approve ? __( 'Approved: %s', 'terra-firma' ) : __( 'Declined: %s', 'terra-firma' ), $all[ $id ]['title'] ), $approve ? 'warning' : 'info' );
		}
		return true;
	}

	/* ------------------------------------------------------------------ */
	/* Activity log                                                        */
	/* ------------------------------------------------------------------ */

	private static function log( $tool, $args, $ok, $ms, $error ) {
		$key = self::current_key();
		// Long text (post content etc.) is cut down; secret-looking fields are hidden.
		array_walk_recursive(
			$args,
			function ( &$v, $k ) {
				if ( is_string( $k ) && preg_match( '/pass|secret|token|key/i', $k ) ) {
					$v = '•••';
				} elseif ( is_string( $v ) && strlen( $v ) > 120 ) {
					$v = substr( $v, 0, 117 ) . '…';
				}
			}
		);
		$tool_def = class_exists( 'TF_MCP_Tools' ) ? TF_MCP_Tools::get( $tool, $key ) : null;
		if ( class_exists( 'TF_Activity' ) && ( ! $tool_def || 'read' !== $tool_def['mode'] ) ) {
			TF_Activity::log( 'ai', $key['name'] ?? '?', $tool . ( $ok ? '' : ' — ' . __( 'failed', 'terra-firma' ) . ': ' . $error ) . ' ' . wp_json_encode( $args, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ), $ok ? 'info' : 'warning' );
		}
		if ( ! TF_Settings::get_value( 'mcp_server', 'log', true ) ) {
			return;
		}
		$log   = get_option( self::LOG, array() );
		$log   = is_array( $log ) ? $log : array();
		$log[] = array(
			't'     => time(),
			'key'   => $key['name'] ?? '?',
			'kid'   => $key['id'] ?? '',
			'user'  => get_current_user_id(),
			'tool'  => $tool,
			'args'  => $args,
			'ok'    => $ok,
			'ms'    => $ms,
			'error' => $error,
		);
		update_option( self::LOG, array_slice( $log, -300 ), false );
		if ( $key && isset( $key['id'] ) && 'app' !== $key['id'] ) {
			$keys = self::keys();
			if ( isset( $keys[ $key['id'] ] ) ) {
				$keys[ $key['id'] ]['used'] = time();
				$keys[ $key['id'] ]['ip']   = function_exists( 'tf_waf_ip' ) ? tf_waf_ip() : '';
				update_option( self::KEYS, $keys, false );
			}
		}
	}

	public static function read_log() {
		$l = get_option( self::LOG, array() );
		return is_array( $l ) ? array_reverse( $l ) : array();
	}
}

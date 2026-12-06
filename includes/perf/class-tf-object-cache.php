<?php
/**
 * Terra Firma object cache: finds out whether this server can run a Redis
 * object cache, installs and removes wp-content/object-cache.php, and reports
 * what's happening.
 *
 * Detection checks, in order: the PhpRedis extension, connection settings in
 * wp-config.php or the environment, the usual Unix sockets and ports, whether
 * Redis wants a password, how Redis is configured (memory limit, eviction),
 * and whether another plugin or the host already owns object-cache.php. When
 * something is missing it gives setup steps for this server's system.
 */

defined( 'ABSPATH' ) || exit;

class TF_Object_Cache {

	const MOD       = 'object_cache';
	const MARK      = 'Terra Firma object cache drop-in';
	const DETECT    = 'tf_oc_detect';
	const CRON      = 'tf_oc_check';

	public static function init() {
		add_action( 'update_option_' . TF_OPTION, array( __CLASS__, 'sync' ), 20 );
		add_action( 'add_option_' . TF_OPTION, array( __CLASS__, 'sync' ), 20 );
		add_action( self::CRON, array( __CLASS__, 'cron' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_repair' ) );
		add_action( 'admin_post_tf_oc', array( __CLASS__, 'handle' ) );
	}

	/** Buttons in the module's server check. */
	public static function handle() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ) );
		}
		check_admin_referer( 'tf_oc' );
		$do = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';
		switch ( $do ) {
			case 'enable':
				TF_Settings::save_module( self::MOD, null, true ); // Saving runs sync().
				break;
			case 'recheck':
				delete_transient( self::DETECT );
				if ( self::enabled() ) {
					self::sync();
				} else {
					self::detect( true );
				}
				break;
			case 'flush':
				self::flush();
				break;
			case 'reset':
				self::reset_stats();
				break;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=terra-firma-modules&tf_oc=' . $do . '#module-' . self::MOD ) );
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Drop-in file                                                        */
	/* ------------------------------------------------------------------ */

	public static function dropin() {
		return WP_CONTENT_DIR . '/object-cache.php';
	}

	public static function engine() {
		return TF_DIR . 'includes/perf/object-cache-engine.php';
	}

	private static function head() {
		$f = self::dropin();
		if ( ! is_file( $f ) ) {
			return '';
		}
		$h = @fopen( $f, 'rb' ); // phpcs:ignore
		if ( ! $h ) {
			return '';
		}
		$s = (string) fread( $h, 8192 ); // phpcs:ignore
		fclose( $h ); // phpcs:ignore
		return $s;
	}

	public static function ours() {
		return false !== strpos( self::head(), self::MARK );
	}

	/** Who owns object-cache.php: '' (nobody), 'terra-firma', or a readable name. */
	public static function owner() {
		$h = self::head();
		if ( '' === $h ) {
			return is_file( self::dropin() ) ? __( 'an unreadable object-cache.php', 'terra-firma' ) : '';
		}
		if ( false !== strpos( $h, self::MARK ) ) {
			return 'terra-firma';
		}
		$known = array(
			'Object Cache Pro'      => 'Object Cache Pro',
			'RedisCachePro'         => 'Object Cache Pro',
			'Redis Object Cache'    => 'Redis Object Cache',
			'WP Redis'              => 'WP Redis',
			'W3 Total Cache'        => 'W3 Total Cache',
			'LiteSpeed'             => 'LiteSpeed Cache',
			'Docket Cache'          => 'Docket Cache',
			'SG Optimizer'          => 'SiteGround',
			'SiteGround'            => 'SiteGround',
			'WP Engine'             => 'WP Engine',
			'WPE'                   => 'WP Engine',
			'Atomic'                => 'WordPress.com',
			'Pressable'             => 'Pressable',
			'Kinsta'                => 'Kinsta',
			'Memcached'             => __( 'a Memcached drop-in', 'terra-firma' ),
			'APCu'                  => __( 'an APCu drop-in', 'terra-firma' ),
			'Breeze'                => 'Breeze',
			'WP-Optimize'           => 'WP-Optimize',
		);
		foreach ( $known as $needle => $name ) {
			if ( false !== stripos( $h, $needle ) ) {
				return $name;
			}
		}
		return __( 'another plugin or your host', 'terra-firma' );
	}

	/** Plugins whose own object cache should be switched off before Terra Firma takes over. */
	private static function owner_plugin( $owner ) {
		$map = array(
			'Redis Object Cache' => array( 'redis-cache/redis-cache.php', __( 'Settings → Redis → Disable Object Cache, then deactivate the Redis Object Cache plugin', 'terra-firma' ) ),
			'Object Cache Pro'   => array( 'object-cache-pro/object-cache-pro.php', __( 'Settings → Object Cache → Disable, then deactivate Object Cache Pro', 'terra-firma' ) ),
			'W3 Total Cache'     => array( 'w3-total-cache/w3-total-cache.php', __( 'Performance → General Settings → Object Cache: off', 'terra-firma' ) ),
			'LiteSpeed Cache'    => array( 'litespeed-cache/litespeed-cache.php', __( 'LiteSpeed Cache → Cache → Object: off', 'terra-firma' ) ),
			'Docket Cache'       => array( 'docket-cache/docket-cache.php', __( 'Docket Cache → Overview → Disable object cache', 'terra-firma' ) ),
			'WP Redis'           => array( 'wp-redis/wp-redis.php', __( 'delete wp-content/object-cache.php and deactivate WP Redis', 'terra-firma' ) ),
		);
		return $map[ $owner ] ?? null;
	}

	/** Whether a persistent object cache is running right now (anyone's). */
	public static function active() {
		return ( function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache() ) || is_file( self::dropin() );
	}

	/** Terra Firma's engine object when it's the one running. */
	public static function engine_instance() {
		$c = $GLOBALS['wp_object_cache'] ?? null;
		return ( $c instanceof TF_Redis_Object_Cache ) ? $c : null;
	}

	public static function enabled() {
		return TF_Settings::is_enabled( self::MOD );
	}

	private static function opt( $key, $default = null ) {
		return TF_Settings::get_value( self::MOD, $key, $default );
	}

	/** A stable key prefix for this site, so several sites can share one Redis. */
	public static function prefix() {
		global $wpdb;
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		return 'tf' . substr( md5( ( defined( 'DB_NAME' ) ? DB_NAME : '' ) . '|' . ( $wpdb ? $wpdb->base_prefix : '' ) . '|' . $host ), 0, 8 );
	}

	/* ------------------------------------------------------------------ */
	/* Finding Redis                                                       */
	/* ------------------------------------------------------------------ */

	/** Places Redis might be, most specific first. */
	public static function candidates() {
		$out  = array();
		$add  = function ( $source, $ep ) use ( &$out ) {
			$ep  += array( 'host' => '', 'port' => 6379, 'socket' => '', 'username' => '', 'password' => '', 'database' => 0 );
			$sig  = $ep['socket'] ? 'unix:' . $ep['socket'] : $ep['host'] . ':' . (int) $ep['port'];
			foreach ( $out as $o ) {
				if ( $o['sig'] === $sig && $o['password'] === $ep['password'] && (int) $o['database'] === (int) $ep['database'] ) {
					return;
				}
			}
			$out[] = $ep + array( 'source' => $source, 'sig' => $sig );
		};

		if ( 'manual' === self::opt( 'connection', 'auto' ) ) {
			$sock = trim( (string) self::opt( 'socket', '' ) );
			$add(
				__( 'Your settings', 'terra-firma' ),
				array(
					'host'     => trim( (string) self::opt( 'host', '127.0.0.1' ) ),
					'port'     => (int) self::opt( 'port', 6379 ),
					'socket'   => $sock,
					'password' => (string) self::opt( 'password', '' ),
					'database' => (int) self::opt( 'database', 0 ),
				)
			);
			return $out;
		}

		// wp-config.php: Terra Firma's own constants, then the common WP_REDIS_* ones.
		foreach ( array( 'TF_REDIS', 'WP_REDIS' ) as $p ) {
			if ( defined( $p . '_HOST' ) || defined( $p . '_PATH' ) || defined( $p . '_SOCKET' ) || defined( $p . '_PASSWORD' ) ) {
				$pw   = defined( $p . '_PASSWORD' ) ? constant( $p . '_PASSWORD' ) : '';
				$user = '';
				if ( is_array( $pw ) ) {
					$user = (string) ( $pw[0] ?? '' );
					$pw   = (string) ( $pw[1] ?? '' );
				}
				$sock = defined( $p . '_PATH' ) ? constant( $p . '_PATH' ) : ( defined( $p . '_SOCKET' ) ? constant( $p . '_SOCKET' ) : '' );
				if ( defined( $p . '_SCHEME' ) && 'unix' !== constant( $p . '_SCHEME' ) && ! defined( $p . '_SOCKET' ) ) {
					$sock = '';
				}
				$add(
					'wp-config.php (' . $p . '_*)',
					array(
						'host'     => defined( $p . '_HOST' ) ? (string) constant( $p . '_HOST' ) : '127.0.0.1',
						'port'     => defined( $p . '_PORT' ) ? (int) constant( $p . '_PORT' ) : 6379,
						'socket'   => (string) $sock,
						'username' => defined( $p . '_USERNAME' ) ? (string) constant( $p . '_USERNAME' ) : $user,
						'password' => (string) $pw,
						'database' => defined( $p . '_DATABASE' ) ? (int) constant( $p . '_DATABASE' ) : 0,
					)
				);
			}
		}

		// Environment variables hosts and containers set.
		$url = getenv( 'REDIS_URL' ) ? getenv( 'REDIS_URL' ) : getenv( 'REDIS_TLS_URL' );
		if ( $url ) {
			$u = wp_parse_url( $url );
			if ( ! empty( $u['host'] ) ) {
				$add(
					__( 'REDIS_URL environment variable', 'terra-firma' ),
					array(
						'host'     => ( isset( $u['scheme'] ) && 'rediss' === $u['scheme'] ? 'tls://' : '' ) . $u['host'],
						'port'     => (int) ( $u['port'] ?? 6379 ),
						'username' => isset( $u['user'] ) && 'default' !== $u['user'] ? rawurldecode( $u['user'] ) : '',
						'password' => isset( $u['pass'] ) ? rawurldecode( $u['pass'] ) : '',
						'database' => isset( $u['path'] ) ? (int) trim( $u['path'], '/' ) : 0,
					)
				);
			}
		}
		foreach ( array( 'REDIS', 'CACHE' ) as $p ) {
			if ( getenv( $p . '_HOST' ) ) {
				$add(
					$p . '_HOST ' . __( 'environment variable', 'terra-firma' ),
					array(
						'host'     => (string) getenv( $p . '_HOST' ),
						'port'     => (int) ( getenv( $p . '_PORT' ) ? getenv( $p . '_PORT' ) : 6379 ),
						'password' => (string) getenv( $p . '_PASSWORD' ),
					)
				);
			}
		}

		// The usual Unix sockets (faster than TCP), then the standard port.
		$home  = getenv( 'HOME' ) ? rtrim( (string) getenv( 'HOME' ), '/' ) : '';
		$socks = array( '/var/run/redis/redis-server.sock', '/run/redis/redis-server.sock', '/var/run/redis/redis.sock', '/run/redis/redis.sock', '/tmp/redis.sock' );
		if ( $home ) {
			$socks[] = $home . '/.redis/redis.sock';
		}
		foreach ( $socks as $s ) {
			if ( @file_exists( $s ) ) { // phpcs:ignore -- open_basedir may hide it.
				$add( __( 'Unix socket', 'terra-firma' ), array( 'socket' => $s ) );
			}
		}
		$add( __( 'Standard port on this server', 'terra-firma' ), array( 'host' => '127.0.0.1', 'port' => 6379 ) );
		if ( @file_exists( '/.dockerenv' ) ) { // phpcs:ignore
			$add( __( 'Docker service named “redis”', 'terra-firma' ), array( 'host' => 'redis', 'port' => 6379 ) );
		}
		return $out;
	}

	/** Try one endpoint. */
	public static function probe( array $ep, $timeout = 0.4 ) {
		$res = array( 'ok' => false, 'auth' => false, 'error' => '', 'ms' => null );
		if ( ! class_exists( 'Redis' ) ) {
			$res['error'] = 'PhpRedis missing';
			return $res;
		}
		$t = microtime( true );
		try {
			$r  = new Redis();
			$ok = $ep['socket'] ? @$r->connect( $ep['socket'], 0, $timeout ) : @$r->connect( $ep['host'], (int) $ep['port'], $timeout ); // phpcs:ignore
			if ( ! $ok ) {
				throw new RedisException( 'Connection refused' );
			}
			$r->setOption( Redis::OPT_READ_TIMEOUT, $timeout );
			if ( '' !== (string) $ep['password'] ) {
				if ( ! $r->auth( '' !== (string) $ep['username'] ? array( $ep['username'], $ep['password'] ) : $ep['password'] ) ) {
					$res['auth']  = true;
					$res['error'] = __( 'Redis refused the password', 'terra-firma' );
					return $res;
				}
			}
			if ( (int) $ep['database'] > 0 && ! $r->select( (int) $ep['database'] ) ) {
				throw new RedisException( 'Database ' . (int) $ep['database'] . ' not available' );
			}
			$r->ping();
			$res['ok']  = true;
			$res['ms']  = round( ( microtime( true ) - $t ) * 1000, 1 );
			$res['red'] = $r;
		} catch ( Throwable $e ) {
			$m = $e->getMessage();
			if ( false !== stripos( $m, 'NOAUTH' ) || false !== stripos( $m, 'WRONGPASS' ) || false !== stripos( $m, 'invalid password' ) ) {
				$res['auth']  = true;
				$res['error'] = __( 'Redis needs a password', 'terra-firma' );
			} else {
				$res['error'] = $m ? $m : __( 'Connection refused', 'terra-firma' );
			}
		}
		return $res;
	}

	/** Read Redis's own settings and health, with friendly warnings. */
	private static function inspect( $r ) {
		$out = array( 'warnings' => array() );
		try {
			$info = (array) $r->info();
			$cfg  = array();
			try {
				$cfg = (array) $r->config( 'GET', 'maxmemory*' );
			} catch ( Throwable $e ) { // phpcs:ignore -- CONFIG is often disabled on managed Redis.
			}
			$max    = (int) ( $cfg['maxmemory'] ?? ( $info['maxmemory'] ?? 0 ) );
			$policy = (string) ( $cfg['maxmemory-policy'] ?? ( $info['maxmemory_policy'] ?? '' ) );
			$pings  = array();
			for ( $i = 0; $i < 5; $i++ ) {
				$t = microtime( true );
				$r->ping();
				$pings[] = ( microtime( true ) - $t ) * 1000;
			}
			sort( $pings );
			$hits   = (int) ( $info['keyspace_hits'] ?? 0 );
			$misses = (int) ( $info['keyspace_misses'] ?? 0 );
			$out   += array(
				'version'  => (string) ( $info['redis_version'] ?? ( $info['valkey_version'] ?? '' ) ),
				'server'   => isset( $info['valkey_version'] ) ? 'Valkey' : 'Redis',
				'mode'     => (string) ( $info['redis_mode'] ?? 'standalone' ),
				'used'     => (int) ( $info['used_memory'] ?? 0 ),
				'maxmemory'=> $max,
				'policy'   => $policy,
				'evicted'  => (int) ( $info['evicted_keys'] ?? 0 ),
				'keys'     => (int) $r->dbSize(),
				'uptime'   => (int) ( $info['uptime_in_seconds'] ?? 0 ),
				'latency'  => round( $pings[2], 2 ),
				'hit_rate' => ( $hits + $misses ) ? round( $hits / ( $hits + $misses ) * 100, 1 ) : null,
				'persist'  => ! empty( $info['aof_enabled'] ) || ( isset( $info['rdb_last_save_time'] ) && ! empty( $info['rdb_changes_since_last_save'] ) ),
			);
			if ( $out['version'] && version_compare( $out['version'], '4.0', '<' ) ) {
				$out['warnings'][] = sprintf( __( 'Redis %s is old. Version 6 or newer is recommended.', 'terra-firma' ), $out['version'] );
			}
			if ( 'cluster' === $out['mode'] ) {
				$out['warnings'][] = __( 'This Redis runs as a cluster. Terra Firma connects to a single Redis server; use Object Cache Pro for clusters.', 'terra-firma' );
			}
			if ( ! $max ) {
				$out['warnings'][] = __( 'Redis has no memory limit, so it can keep growing. Set maxmemory 256mb and maxmemory-policy allkeys-lru in redis.conf.', 'terra-firma' );
			} elseif ( 'noeviction' === $policy ) {
				$out['warnings'][] = __( 'Redis is set to refuse new data when full (noeviction). Use maxmemory-policy allkeys-lru so old items make room for new ones.', 'terra-firma' );
			} elseif ( $out['used'] > 0.9 * $max ) {
				$out['warnings'][] = __( 'Redis is over 90% full. Give it more memory (maxmemory).', 'terra-firma' );
			}
			if ( $out['latency'] > 2 ) {
				$out['warnings'][] = sprintf( __( 'Each Redis request takes %s ms, which suggests Redis is on another machine. It works, but Redis on the same server is much faster.', 'terra-firma' ), $out['latency'] );
			}
		} catch ( Throwable $e ) {
			$out['warnings'][] = __( 'Couldn’t read Redis’s settings: ', 'terra-firma' ) . $e->getMessage();
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* The readiness report                                                */
	/* ------------------------------------------------------------------ */

	/**
	 * Everything about this server's object cache readiness.
	 *
	 * verdict: running | ready | foreign | needs_extension | needs_server |
	 *          needs_password | not_writable | disabled
	 */
	public static function detect( $fresh = false ) {
		if ( ! $fresh ) {
			$c = get_transient( self::DETECT );
			if ( is_array( $c ) ) {
				return $c;
			}
		}
		$rep = array(
			'checked'   => time(),
			'verdict'   => '',
			'extension' => array(
				'phpredis'  => class_exists( 'Redis' ) ? (string) phpversion( 'redis' ) : '',
				'relay'     => extension_loaded( 'relay' ) ? (string) phpversion( 'relay' ) : '',
				'memcached' => class_exists( 'Memcached' ),
				'igbinary'  => extension_loaded( 'igbinary' ),
			),
			'owner'     => self::owner(),
			'writable'  => wp_is_writable( WP_CONTENT_DIR ) || ( is_file( self::dropin() ) && wp_is_writable( self::dropin() ) ),
			'endpoint'  => null,
			'tried'     => array(),
			'server'    => null,
			'warnings'  => array(),
			'env'       => self::environment(),
		);

		if ( defined( 'TF_DISABLE_OBJECT_CACHE' ) && TF_DISABLE_OBJECT_CACHE ) {
			$rep['verdict'] = 'disabled';
		}

		if ( $rep['extension']['phpredis'] ) {
			$need_pw = false;
			foreach ( self::candidates() as $ep ) {
				$p               = self::probe( $ep );
				$rep['tried'][]  = array(
					'where'  => $ep['socket'] ? $ep['socket'] : $ep['host'] . ':' . $ep['port'],
					'source' => $ep['source'],
					'ok'     => $p['ok'],
					'error'  => $p['error'],
					'ms'     => $p['ms'],
				);
				if ( $p['auth'] ) {
					$need_pw = true;
				}
				if ( $p['ok'] ) {
					unset( $ep['sig'] );
					$rep['endpoint'] = $ep;
					$rep['server']   = self::inspect( $p['red'] );
					$rep['warnings'] = $rep['server']['warnings'];
					unset( $rep['server']['warnings'] );
					try {
						$p['red']->close();
					} catch ( Throwable $e ) { // phpcs:ignore
					}
					break;
				}
			}
			if ( ! $rep['endpoint'] && $need_pw ) {
				$rep['need_password'] = true;
			}
		}

		if ( ! $rep['verdict'] ) {
			if ( 'terra-firma' === $rep['owner'] ) {
				$rep['verdict'] = 'running';
			} elseif ( '' !== $rep['owner'] ) {
				$rep['verdict'] = 'foreign';
			} elseif ( ! $rep['extension']['phpredis'] ) {
				$rep['verdict'] = 'needs_extension';
			} elseif ( ! $rep['endpoint'] ) {
				$rep['verdict'] = ! empty( $rep['need_password'] ) ? 'needs_password' : 'needs_server';
			} elseif ( ! $rep['writable'] ) {
				$rep['verdict'] = 'not_writable';
			} else {
				$rep['verdict'] = 'ready';
			}
		}
		$rep['steps'] = self::steps( $rep );

		// Never keep passwords in the stored report.
		$store = $rep;
		if ( $store['endpoint'] ) {
			$store['endpoint']['password'] = '' !== (string) $store['endpoint']['password'] ? '(set)' : '';
		}
		set_transient( self::DETECT, $store, 10 * MINUTE_IN_SECONDS );
		return $fresh ? $rep : $store;
	}

	/** What kind of server this is, for setup instructions. */
	public static function environment() {
		$os = array();
		if ( @is_readable( '/etc/os-release' ) ) { // phpcs:ignore
			foreach ( (array) @file( '/etc/os-release', FILE_IGNORE_NEW_LINES ) as $line ) { // phpcs:ignore
				if ( preg_match( '/^(ID|ID_LIKE|PRETTY_NAME)=(.*)$/', $line, $m ) ) {
					$os[ strtolower( $m[1] ) ] = trim( $m[2], '"\'' );
				}
			}
		}
		$family = '';
		$ids    = strtolower( ( $os['id'] ?? '' ) . ' ' . ( $os['id_like'] ?? '' ) );
		if ( preg_match( '/debian|ubuntu/', $ids ) ) {
			$family = 'debian';
		} elseif ( preg_match( '/rhel|centos|fedora|rocky|alma|amzn/', $ids ) ) {
			$family = 'rhel';
		} elseif ( false !== strpos( $ids, 'alpine' ) ) {
			$family = 'alpine';
		}
		$panel = '';
		$paths = array(
			'/usr/local/cpanel' => 'cPanel',
			'/usr/local/psa'    => 'Plesk',
			'/opt/bitnami'      => 'Bitnami',
			'/etc/runcloud'     => 'RunCloud',
			'/opt/gridpane'     => 'GridPane',
			'/home/master'      => 'Cloudways',
			'/etc/cyberpanel'   => 'CyberPanel',
			'/usr/local/CyberCP'=> 'CyberPanel',
		);
		foreach ( $paths as $p => $name ) {
			if ( @file_exists( $p ) ) { // phpcs:ignore
				$panel = $name;
				break;
			}
		}
		$host = class_exists( 'TF_Cache' ) ? TF_Cache::host_cache() : '';
		$sapi = PHP_SAPI;
		return array(
			'os'     => $os['pretty_name'] ?? PHP_OS,
			'family' => $family,
			'panel'  => $panel,
			'host'   => 'Varnish' === $host ? '' : $host,
			'php'    => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
			'sapi'   => $sapi,
			'docker' => @file_exists( '/.dockerenv' ), // phpcs:ignore
			'server' => isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '',
		);
	}

	/** Setup steps for whatever is missing, written for this server. */
	public static function steps( array $rep ) {
		$e     = $rep['env'];
		$php   = $e['php'];
		$steps = array();
		$restart = function () use ( $e, $php ) {
			if ( false !== strpos( $e['sapi'], 'fpm' ) ) {
				return 'rhel' === $e['family'] ? 'sudo systemctl restart php-fpm' : 'sudo systemctl restart php' . $php . '-fpm';
			}
			if ( false !== stripos( $e['server'], 'litespeed' ) ) {
				return 'sudo systemctl restart lsws';
			}
			return 'rhel' === $e['family'] ? 'sudo systemctl restart httpd' : 'sudo systemctl restart apache2';
		};

		switch ( $rep['verdict'] ) {
			case 'foreign':
				$own = self::owner_plugin( $rep['owner'] );
				if ( $own ) {
					$steps[] = array( 'text' => sprintf( __( '%1$s is already handling the object cache. That’s fine — you don’t need Terra Firma’s too. To switch to Terra Firma: %2$s, then press “Check again”.', 'terra-firma' ), $rep['owner'], $own[1] ) );
				} else {
					$steps[] = array( 'text' => sprintf( __( 'The object cache is already handled by %s. Leave it as it is; Terra Firma won’t replace it.', 'terra-firma' ), $rep['owner'] ) );
				}
				break;

			case 'needs_extension':
			case 'needs_server':
				if ( $e['host'] ) {
					$steps[] = array( 'text' => sprintf( __( 'You’re on %s. Turn on Redis in your hosting dashboard, or ask their support to enable Redis with the PhpRedis extension.', 'terra-firma' ), $e['host'] ) );
					break;
				}
				if ( 'cPanel' === $e['panel'] ) {
					$steps[] = array( 'text' => __( 'In cPanel look for “Redis” (often under Software). If it isn’t there, ask your host to enable Redis and the PHP “redis” extension (WHM → Module Installers → PHP PECL → redis).', 'terra-firma' ) );
					break;
				}
				if ( 'Plesk' === $e['panel'] ) {
					$steps[] = array( 'text' => __( 'In Plesk, install Redis (Extensions → Docker → redis, or your host’s Redis option), then enable the PHP “redis” extension under PHP Settings.', 'terra-firma' ) );
					break;
				}
				if ( in_array( $e['panel'], array( 'Cloudways', 'RunCloud', 'GridPane', 'CyberPanel' ), true ) ) {
					$steps[] = array( 'text' => sprintf( __( 'In your %s dashboard, open this server’s settings and switch Redis on. It installs Redis and the PHP extension for you.', 'terra-firma' ), $e['panel'] ) );
					break;
				}
				if ( 'Bitnami' === $e['panel'] ) {
					$steps[] = array( 'text' => __( 'This is a Bitnami server. Install Redis with your system’s package manager (below) and add extension=redis.so to /opt/bitnami/php/etc/php.ini.', 'terra-firma' ) );
				}
				$install = 'needs_extension' === $rep['verdict'] ? 'both' : 'server';
				if ( 'debian' === $e['family'] ) {
					$pk = 'both' === $install ? 'redis-server php' . $php . '-redis' : 'redis-server';
					$steps[] = array( 'text' => __( 'Connect to the server by SSH (on AWS Lightsail, for example: the instance → Connect using SSH) and run:', 'terra-firma' ), 'cmd' => 'sudo apt update && sudo apt install -y ' . $pk );
				} elseif ( 'rhel' === $e['family'] ) {
					$pk = 'both' === $install ? 'redis php-pecl-redis' : 'redis';
					$steps[] = array( 'text' => __( 'Connect to the server by SSH and run:', 'terra-firma' ), 'cmd' => 'sudo dnf install -y ' . $pk );
				} elseif ( 'alpine' === $e['family'] || $e['docker'] ) {
					$steps[] = array( 'text' => __( 'This looks like a container. Add a Redis service next to WordPress (for example image redis:7 named “redis”) and install the PHP extension in the WordPress image:', 'terra-firma' ), 'cmd' => 'pecl install redis && docker-php-ext-enable redis' );
				} else {
					$steps[] = array( 'text' => __( 'Install the Redis server and the PhpRedis extension for PHP ', 'terra-firma' ) . $php . __( ', or ask your host to.', 'terra-firma' ) );
				}
				if ( in_array( $e['family'], array( 'debian', 'rhel' ), true ) ) {
					$steps[] = array( 'text' => __( 'Start Redis now and on every boot, then restart PHP so it loads the extension:', 'terra-firma' ), 'cmd' => ( 'rhel' === $e['family'] ? 'sudo systemctl enable --now redis' : 'sudo systemctl enable --now redis-server' ) . ' && ' . $restart() );
					$steps[] = array( 'text' => __( 'Recommended: limit Redis’s memory so it removes old items instead of growing:', 'terra-firma' ), 'cmd' => 'sudo redis-cli CONFIG SET maxmemory 256mb && sudo redis-cli CONFIG SET maxmemory-policy allkeys-lru && sudo redis-cli CONFIG REWRITE' );
				}
				$steps[] = array( 'text' => __( 'Keep Redis private: don’t open port 6379 in your firewall. Then press “Check again” — Terra Firma connects automatically.', 'terra-firma' ) );
				break;

			case 'needs_password':
				$steps[] = array( 'text' => __( 'Redis is running but needs a password. Either choose “I’ll enter the details” below and type it in, or add it to wp-config.php:', 'terra-firma' ), 'cmd' => "define( 'TF_REDIS_PASSWORD', 'your-redis-password' );" );
				break;

			case 'not_writable':
				$steps[] = array( 'text' => __( 'Redis is ready, but WordPress can’t write wp-content/object-cache.php. Make the wp-content folder writable by the web server, or copy the drop-in there yourself.', 'terra-firma' ) );
				break;

			case 'ready':
				$steps[] = array( 'text' => __( 'Everything’s in place. Turn the module on and Terra Firma connects to Redis automatically.', 'terra-firma' ) );
				break;

			case 'disabled':
				$steps[] = array( 'text' => __( 'TF_DISABLE_OBJECT_CACHE is set in wp-config.php, so the object cache is switched off. Remove that line to use it.', 'terra-firma' ) );
				break;
		}
		return $steps;
	}

	/* ------------------------------------------------------------------ */
	/* Install, remove, keep in step                                       */
	/* ------------------------------------------------------------------ */

	/** The full connection settings for the drop-in (password included). */
	private static function config_for( array $ep ) {
		$ignored = array_values( array_filter( array_map( 'trim', preg_split( '/[\r\n,]+/', (string) self::opt( 'ignored_groups', '' ) ) ) ) );
		return array(
			'host'         => (string) $ep['host'],
			'port'         => (int) $ep['port'],
			'socket'       => (string) $ep['socket'],
			'username'     => (string) ( $ep['username'] ?? '' ),
			'password'     => (string) $ep['password'],
			'database'     => (int) $ep['database'],
			'timeout'      => 1.0,
			'read_timeout' => 1.0,
			'prefix'       => self::prefix(),
			'maxttl'       => max( 0, (int) self::opt( 'maxttl', 24 ) ) * HOUR_IN_SECONDS,
			'ignored'      => $ignored,
		);
	}

	/** Find Redis and write object-cache.php. Returns true or a WP_Error explaining why not. */
	public static function install() {
		$rep = self::detect( true );
		if ( ! in_array( $rep['verdict'], array( 'ready', 'running' ), true ) ) {
			return new WP_Error( 'tf_oc_' . $rep['verdict'], self::verdict_text( $rep['verdict'], $rep ) );
		}
		$cfg  = self::config_for( $rep['endpoint'] );
		$code = "<?php\n/**\n * " . self::MARK . ".\n * Generated by Terra Firma — removed when its Object Cache module or the plugin is turned off.\n * Emergency off: add define( 'TF_DISABLE_OBJECT_CACHE', true ); to wp-config.php.\n */\n"
			. "defined( 'ABSPATH' ) || exit;\n"
			. "\$tf_oc_engine = " . var_export( self::engine(), true ) . ";\n"
			. "if ( ! ( defined( 'TF_DISABLE_OBJECT_CACHE' ) && TF_DISABLE_OBJECT_CACHE ) && class_exists( 'Redis' ) && is_file( \$tf_oc_engine ) ) {\n"
			. "\t\$GLOBALS['tf_object_cache_config'] = " . var_export( $cfg, true ) . ";\n"
			. "\trequire_once \$tf_oc_engine;\n"
			. "}\n"
			. "// Otherwise WordPress quietly uses its normal (per-request) cache.\n";
		if ( is_file( self::dropin() ) && (string) @file_get_contents( self::dropin() ) === $code ) { // phpcs:ignore
			delete_transient( self::DETECT );
			return true; // Already up to date: don't rewrite or empty the cache.
		}
		$tmp = self::dropin() . '.' . wp_generate_password( 6, false ) . '.tmp';
		if ( false === @file_put_contents( $tmp, $code, LOCK_EX ) ) { // phpcs:ignore
			return new WP_Error( 'tf_oc_write', __( 'Couldn’t write wp-content/object-cache.php.', 'terra-firma' ) );
		}
		@chmod( $tmp, 0640 ); // phpcs:ignore -- it can hold the Redis password.
		@rename( $tmp, self::dropin() ); // phpcs:ignore
		if ( function_exists( 'opcache_invalidate' ) ) {
			@opcache_invalidate( self::dropin(), true ); // phpcs:ignore
		}
		self::flush_redis( $rep['endpoint'] );
		update_option( 'tf_oc_installed', array( 'time' => time(), 'where' => $rep['endpoint']['socket'] ? $rep['endpoint']['socket'] : $rep['endpoint']['host'] . ':' . $rep['endpoint']['port'], 'source' => $rep['endpoint']['source'], 'engine' => self::engine() ), false );
		delete_transient( self::DETECT );
		return true;
	}

	public static function remove() {
		if ( ! self::ours() ) {
			return false;
		}
		$eng = self::engine_instance();
		if ( $eng && $eng->is_connected() ) {
			$eng->flush();
		}
		wp_delete_file( self::dropin() );
		if ( function_exists( 'opcache_invalidate' ) ) {
			@opcache_invalidate( self::dropin(), true ); // phpcs:ignore
		}
		delete_option( 'tf_oc_installed' );
		delete_transient( self::DETECT );
		return true;
	}

	/** Empty this site's keys in Redis without loading the drop-in. */
	private static function flush_redis( array $ep ) {
		$p = self::probe( $ep );
		if ( empty( $p['red'] ) ) {
			return;
		}
		try {
			$r = $p['red'];
			$r->setOption( Redis::OPT_SCAN, Redis::SCAN_RETRY );
			$it = null;
			while ( false !== ( $keys = $r->scan( $it, self::prefix() . ':*', 1000 ) ) ) { // phpcs:ignore
				if ( $keys ) {
					$r->del( $keys );
				}
			}
			$r->close();
		} catch ( Throwable $e ) { // phpcs:ignore
		}
	}

	/** Keep object-cache.php matching the module switch and settings. */
	public static function sync() {
		static $running = false;
		if ( $running ) {
			return;
		}
		$running = true;
		if ( self::enabled() && ! ( defined( 'TF_DISABLE_OBJECT_CACHE' ) && TF_DISABLE_OBJECT_CACHE ) ) {
			$owner = self::owner();
			if ( '' === $owner || 'terra-firma' === $owner ) {
				$r = self::install();
				update_option( 'tf_oc_last_error', is_wp_error( $r ) ? $r->get_error_message() : '', false );
			}
		} else {
			self::remove();
		}
		$running = false;
	}

	/** Twice daily: switch on by itself once the server is ready; repair if the plugin moved. */
	public static function cron() {
		if ( ! self::enabled() ) {
			return;
		}
		if ( '' === self::owner() || ( self::ours() && ! self::engine_matches() ) ) {
			self::sync();
		}
	}

	private static function engine_matches() {
		return false !== strpos( self::head(), var_export( self::engine(), true ) );
	}

	/** After a migration or plugin folder change, rewrite the drop-in (at most every 10 minutes). */
	public static function maybe_repair() {
		if ( ! self::ours() || self::engine_matches() || get_transient( 'tf_oc_repair' ) ) {
			return;
		}
		set_transient( 'tf_oc_repair', 1, 10 * MINUTE_IN_SECONDS );
		self::enabled() ? self::sync() : self::remove();
	}

	public static function teardown() {
		self::remove();
		wp_clear_scheduled_hook( self::CRON );
	}

	/** Empty the object cache, whoever runs it. */
	public static function flush() {
		return function_exists( 'wp_cache_flush' ) ? (bool) wp_cache_flush() : false;
	}

	/* ------------------------------------------------------------------ */
	/* Reporting                                                           */
	/* ------------------------------------------------------------------ */

	public static function verdict_text( $verdict, array $rep = array() ) {
		$map = array(
			'running'         => __( 'Running — Redis is caching this site.', 'terra-firma' ),
			'ready'           => __( 'Server is ready. Turn the module on to use it.', 'terra-firma' ),
			'foreign'         => sprintf( __( 'Already handled by %s.', 'terra-firma' ), $rep['owner'] ?? __( 'another plugin', 'terra-firma' ) ),
			'needs_extension' => __( 'PHP can’t talk to Redis yet: the PhpRedis extension isn’t installed.', 'terra-firma' ),
			'needs_server'    => __( 'The PhpRedis extension is installed, but no Redis server answered.', 'terra-firma' ),
			'needs_password'  => __( 'Redis is running but needs a password.', 'terra-firma' ),
			'not_writable'    => __( 'Redis is ready, but wp-content isn’t writable.', 'terra-firma' ),
			'disabled'        => __( 'Switched off in wp-config.php (TF_DISABLE_OBJECT_CACHE).', 'terra-firma' ),
		);
		return $map[ $verdict ] ?? '';
	}

	/** Running totals from Terra Firma's engine. */
	public static function stats() {
		$eng = self::engine_instance();
		$r   = $eng ? $eng->redis() : null;
		if ( ! $r ) {
			return null;
		}
		try {
			$h = (array) $r->hGetAll( rtrim( $eng->key_prefix(), ':' ) . '-stats' );
		} catch ( Throwable $e ) {
			return null;
		}
		$hits   = (int) ( $h['hits'] ?? 0 );
		$misses = (int) ( $h['misses'] ?? 0 );
		$reqs   = (int) ( $h['requests'] ?? 0 );
		return array(
			'hit_rate'     => ( $hits + $misses ) ? round( $hits / ( $hits + $misses ) * 100, 1 ) : null,
			'requests'     => $reqs,
			'avg_ms'       => $reqs ? round( (int) ( $h['us'] ?? 0 ) / $reqs / 1000, 2 ) : null,
			'calls_per_req'=> $reqs ? round( (int) ( $h['calls'] ?? 0 ) / $reqs, 1 ) : null,
			'since'        => (int) ( $h['since'] ?? 0 ),
		);
	}

	public static function reset_stats() {
		$eng = self::engine_instance();
		$r   = $eng ? $eng->redis() : null;
		if ( $r ) {
			try {
				$r->del( rtrim( $eng->key_prefix(), ':' ) . '-stats' );
			} catch ( Throwable $e ) { // phpcs:ignore
			}
		}
	}

	/** A short summary for the Performance screen and AI agents. */
	public static function summary() {
		$owner = self::owner();
		$eng   = self::engine_instance();
		$out   = array(
			'active'  => self::active(),
			'by'      => '' === $owner ? null : ( 'terra-firma' === $owner ? 'Terra Firma' : $owner ),
			'module'  => self::enabled(),
		);
		if ( $eng ) {
			$out['connected'] = $eng->is_connected();
			$out['error']     = $eng->error;
			$out['stats']     = self::stats();
		}
		$err = (string) get_option( 'tf_oc_last_error', '' );
		if ( $out['module'] && ! $eng && $err ) {
			$out['problem'] = $err;
		}
		return $out;
	}
}

<?php
/**
 * Terra Firma object cache engine (Redis through the PhpRedis extension).
 *
 * Loaded by wp-content/object-cache.php, which Terra Firma writes when the
 * Object Cache module is on. Everything here runs before plugins load, so it
 * only uses what WordPress has at that point.
 *
 * If Redis can't be reached, the cache keeps working for the current request
 * only (like WordPress without a persistent cache), stops trying for 20
 * seconds, and empties its own keys once Redis is back so nothing stale is
 * served.
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'TF_Redis_Object_Cache' ) ) :

	class TF_Redis_Object_Cache {

		/** @var array Request cache: [group][id] => value. */
		public $cache = array();

		public $cache_hits   = 0;
		public $cache_misses = 0;
		public $redis_calls  = 0;
		public $redis_time   = 0.0;

		/** @var string Why Redis isn't connected ('' when it is). */
		public $error = '';

		protected $global_groups  = array();
		protected $non_persistent = array();
		protected $blog_prefix    = '';
		protected $multisite      = false;

		/** @var Redis|null */
		protected $redis     = null;
		protected $connected = false;
		protected $cfg       = array();
		protected $prefix    = '';
		protected $maxttl    = 0;

		public function __construct( array $cfg ) {
			$this->cfg = $cfg + array(
				'host'         => '127.0.0.1',
				'port'         => 6379,
				'socket'       => '',
				'username'     => '',
				'password'     => '',
				'database'     => 0,
				'timeout'      => 1.0,
				'read_timeout' => 1.0,
				'prefix'       => 'tf',
				'maxttl'       => 0,
				'ignored'      => array(),
			);
			$this->multisite   = function_exists( 'is_multisite' ) && is_multisite();
			$this->blog_prefix = $this->multisite ? get_current_blog_id() . ':' : '';
			$this->prefix      = (string) $this->cfg['prefix'] . ':';
			$this->maxttl      = max( 0, (int) $this->cfg['maxttl'] );
			foreach ( (array) $this->cfg['ignored'] as $g ) {
				$this->non_persistent[ (string) $g ] = true;
			}
			$this->connect();
		}

		/* -------------------------------------------------------------- */
		/* Connection                                                      */
		/* -------------------------------------------------------------- */

		protected function down_file() {
			return WP_CONTENT_DIR . '/cache/tf-object-cache.down';
		}

		protected function connect() {
			$down     = $this->down_file();
			$was_down = @is_file( $down ); // phpcs:ignore
			if ( $was_down && ( time() - (int) @filemtime( $down ) ) < 20 ) { // phpcs:ignore
				$this->error = 'Redis could not be reached a moment ago; Terra Firma will try again shortly.';
				return;
			}
			try {
				$r = new Redis();
				$c = $this->cfg;
				if ( '' !== (string) $c['socket'] ) {
					$ok = $r->connect( (string) $c['socket'], 0, (float) $c['timeout'] );
				} else {
					$ok = $r->connect( (string) $c['host'], (int) $c['port'], (float) $c['timeout'] );
				}
				if ( ! $ok ) {
					throw new RedisException( 'Connection failed' );
				}
				if ( (float) $c['read_timeout'] > 0 ) {
					$r->setOption( Redis::OPT_READ_TIMEOUT, (float) $c['read_timeout'] );
				}
				if ( '' !== (string) $c['password'] ) {
					$auth = '' !== (string) $c['username'] ? array( (string) $c['username'], (string) $c['password'] ) : (string) $c['password'];
					if ( ! $r->auth( $auth ) ) {
						throw new RedisException( 'Redis refused the password' );
					}
				}
				if ( (int) $c['database'] > 0 && ! $r->select( (int) $c['database'] ) ) {
					throw new RedisException( 'Redis refused database ' . (int) $c['database'] );
				}
				$this->redis     = $r;
				$this->connected = true;
				if ( $was_down ) {
					// Anything written to the database while Redis was away may be stale in Redis.
					@unlink( $down ); // phpcs:ignore
					$this->flush_keys( $this->escape( $this->prefix ) . '*' );
				}
			} catch ( Throwable $e ) {
				$this->fail( $e );
			}
		}

		/** A connection-level error: stop using Redis for this request and remember it briefly. */
		protected function fail( $e ) {
			$this->error     = $e instanceof Throwable ? $e->getMessage() : (string) $e;
			$this->connected = false;
			$this->redis     = null;
			$dir             = dirname( $this->down_file() );
			if ( ! @is_dir( $dir ) ) { // phpcs:ignore
				@mkdir( $dir, 0755, true ); // phpcs:ignore
			}
			@touch( $this->down_file() ); // phpcs:ignore
		}

		/** Run a Redis command. Command errors return false; connection errors switch Redis off. */
		protected function call( $method, array $args ) {
			if ( ! $this->connected ) {
				return false;
			}
			$t = microtime( true );
			try {
				$r = $this->redis->$method( ...$args );
			} catch ( Throwable $e ) {
				$this->fail( $e );
				$r = false;
			}
			++$this->redis_calls;
			$this->redis_time += microtime( true ) - $t;
			return $r;
		}

		public function is_connected() {
			return $this->connected;
		}

		/** The live connection, for Terra Firma's admin screens. */
		public function redis() {
			return $this->connected ? $this->redis : null;
		}

		public function key_prefix() {
			return $this->prefix;
		}

		/* -------------------------------------------------------------- */
		/* Keys and values                                                 */
		/* -------------------------------------------------------------- */

		protected function g( $group ) {
			$group = (string) $group;
			return '' === $group ? 'default' : $group;
		}

		protected function valid( $key ) {
			return is_int( $key ) || ( is_string( $key ) && '' !== trim( $key ) );
		}

		/** The id used in the request cache. */
		protected function id( $key, $group ) {
			return ( isset( $this->global_groups[ $group ] ) ? '' : $this->blog_prefix ) . $key;
		}

		/** The Redis key. */
		protected function rkey( $key, $group ) {
			return $this->prefix . ( isset( $this->global_groups[ $group ] ) ? '' : $this->blog_prefix ) . $group . ':' . $key;
		}

		protected function persistent( $group ) {
			return $this->connected && ! isset( $this->non_persistent[ $group ] );
		}

		/** Integers are stored as plain numbers so INCRBY works; everything else is serialized. */
		protected function encode( $v ) {
			return is_int( $v ) ? (string) $v : serialize( $v ); // phpcs:ignore
		}

		protected function decode( $s ) {
			if ( ! is_string( $s ) ) {
				return $s;
			}
			if ( strlen( $s ) < 20 && preg_match( '/^-?\d+$/', $s ) ) {
				return (int) $s;
			}
			$v = @unserialize( $s ); // phpcs:ignore
			return ( false === $v && 'b:0;' !== $s ) ? $s : $v;
		}

		protected function ttl( $expire ) {
			$e = max( 0, (int) $expire );
			if ( $this->maxttl && ( 0 === $e || $e > $this->maxttl ) ) {
				$e = $this->maxttl;
			}
			return $e;
		}

		protected function remember( $group, $id, $data ) {
			$this->cache[ $group ][ $id ] = is_object( $data ) ? clone $data : $data;
		}

		protected function has_local( $group, $id ) {
			return isset( $this->cache[ $group ] ) && array_key_exists( $id, $this->cache[ $group ] );
		}

		/** Escape glob characters for SCAN MATCH. */
		protected function escape( $s ) {
			return preg_replace( '/([\\\\*?\[\]])/', '\\\\$1', (string) $s );
		}

		/* -------------------------------------------------------------- */
		/* WordPress object cache API                                      */
		/* -------------------------------------------------------------- */

		public function get( $key, $group = 'default', $force = false, &$found = null ) {
			if ( ! $this->valid( $key ) ) {
				$found = false;
				return false;
			}
			$group = $this->g( $group );
			$id    = $this->id( $key, $group );
			if ( ( ! $force || ! $this->persistent( $group ) ) && $this->has_local( $group, $id ) ) {
				$found = true;
				++$this->cache_hits;
				$v = $this->cache[ $group ][ $id ];
				return is_object( $v ) ? clone $v : $v;
			}
			if ( ! $this->persistent( $group ) ) {
				$found = false;
				++$this->cache_misses;
				return false;
			}
			$raw = $this->call( 'get', array( $this->rkey( $key, $group ) ) );
			if ( false === $raw || null === $raw ) {
				$found = false;
				++$this->cache_misses;
				return false;
			}
			$v = $this->decode( $raw );
			$this->remember( $group, $id, $v );
			$found = true;
			++$this->cache_hits;
			return is_object( $v ) ? clone $v : $v;
		}

		public function get_multiple( $keys, $group = 'default', $force = false ) {
			$group = $this->g( $group );
			$out   = array();
			$need  = array();
			foreach ( (array) $keys as $key ) {
				$out[ $key ] = false;
				if ( ! $this->valid( $key ) ) {
					continue;
				}
				$id = $this->id( $key, $group );
				if ( ( ! $force || ! $this->persistent( $group ) ) && $this->has_local( $group, $id ) ) {
					$v           = $this->cache[ $group ][ $id ];
					$out[ $key ] = is_object( $v ) ? clone $v : $v;
					++$this->cache_hits;
				} else {
					$need[] = $key;
				}
			}
			if ( ! $need ) {
				return $out;
			}
			$vals = $this->persistent( $group ) ? $this->call( 'mget', array( array_map( function ( $k ) use ( $group ) {
				return $this->rkey( $k, $group );
			}, $need ) ) ) : false;
			foreach ( $need as $i => $key ) {
				$raw = is_array( $vals ) && isset( $vals[ $i ] ) ? $vals[ $i ] : false;
				if ( false === $raw || null === $raw ) {
					++$this->cache_misses;
					continue;
				}
				$v = $this->decode( $raw );
				$this->remember( $group, $this->id( $key, $group ), $v );
				$out[ $key ] = is_object( $v ) ? clone $v : $v;
				++$this->cache_hits;
			}
			return $out;
		}

		public function set( $key, $data, $group = 'default', $expire = 0 ) {
			if ( ! $this->valid( $key ) ) {
				return false;
			}
			$group = $this->g( $group );
			$this->remember( $group, $this->id( $key, $group ), $data );
			if ( ! $this->persistent( $group ) ) {
				return true;
			}
			$ttl = $this->ttl( $expire );
			$k   = $this->rkey( $key, $group );
			$v   = $this->encode( $data );
			$ok  = $ttl ? $this->call( 'setex', array( $k, $ttl, $v ) ) : $this->call( 'set', array( $k, $v ) );
			return $this->connected ? (bool) $ok : true;
		}

		public function set_multiple( array $data, $group = 'default', $expire = 0 ) {
			$group = $this->g( $group );
			$out   = array();
			$ttl   = $this->ttl( $expire );
			$batch = array();
			foreach ( $data as $key => $value ) {
				if ( ! $this->valid( $key ) ) {
					$out[ $key ] = false;
					continue;
				}
				$this->remember( $group, $this->id( $key, $group ), $value );
				$out[ $key ] = true;
				if ( $this->persistent( $group ) ) {
					$batch[ $this->rkey( $key, $group ) ] = $this->encode( $value );
				}
			}
			if ( $batch && $this->connected ) {
				$t = microtime( true );
				try {
					$p = $this->redis->multi( Redis::PIPELINE );
					foreach ( $batch as $k => $v ) {
						$ttl ? $p->setex( $k, $ttl, $v ) : $p->set( $k, $v );
					}
					$p->exec();
				} catch ( Throwable $e ) {
					$this->fail( $e );
				}
				++$this->redis_calls;
				$this->redis_time += microtime( true ) - $t;
			}
			return $out;
		}

		public function add( $key, $data, $group = 'default', $expire = 0 ) {
			if ( function_exists( 'wp_suspend_cache_addition' ) && wp_suspend_cache_addition() ) {
				return false;
			}
			if ( ! $this->valid( $key ) ) {
				return false;
			}
			$group = $this->g( $group );
			$id    = $this->id( $key, $group );
			if ( $this->has_local( $group, $id ) ) {
				return false;
			}
			if ( $this->persistent( $group ) ) {
				$opts = array( 'nx' );
				$ttl  = $this->ttl( $expire );
				if ( $ttl ) {
					$opts['ex'] = $ttl;
				}
				$ok = $this->call( 'set', array( $this->rkey( $key, $group ), $this->encode( $data ), $opts ) );
				if ( ! $ok && $this->connected ) {
					return false; // Already in Redis.
				}
			}
			$this->remember( $group, $id, $data );
			return true;
		}

		public function add_multiple( array $data, $group = '', $expire = 0 ) {
			$out = array();
			foreach ( $data as $key => $value ) {
				$out[ $key ] = $this->add( $key, $value, $group, $expire );
			}
			return $out;
		}

		public function replace( $key, $data, $group = 'default', $expire = 0 ) {
			if ( ! $this->valid( $key ) ) {
				return false;
			}
			$group = $this->g( $group );
			$id    = $this->id( $key, $group );
			if ( $this->persistent( $group ) ) {
				$opts = array( 'xx' );
				$ttl  = $this->ttl( $expire );
				if ( $ttl ) {
					$opts['ex'] = $ttl;
				}
				$ok = $this->call( 'set', array( $this->rkey( $key, $group ), $this->encode( $data ), $opts ) );
				if ( ! $ok ) {
					if ( $this->connected || ! $this->has_local( $group, $id ) ) {
						return false;
					}
				}
			} elseif ( ! $this->has_local( $group, $id ) ) {
				return false;
			}
			$this->remember( $group, $id, $data );
			return true;
		}

		public function delete( $key, $group = 'default', $deprecated = false ) {
			if ( ! $this->valid( $key ) ) {
				return false;
			}
			$group   = $this->g( $group );
			$id      = $this->id( $key, $group );
			$existed = $this->has_local( $group, $id );
			unset( $this->cache[ $group ][ $id ] );
			if ( $this->persistent( $group ) ) {
				$n = $this->call( 'del', array( $this->rkey( $key, $group ) ) );
				return $existed || ( is_int( $n ) && $n > 0 );
			}
			return $existed;
		}

		public function delete_multiple( array $keys, $group = '' ) {
			$out = array();
			foreach ( $keys as $key ) {
				$out[ $key ] = $this->delete( $key, $group );
			}
			return $out;
		}

		public function incr( $key, $offset = 1, $group = 'default' ) {
			return $this->step( $key, (int) $offset, $group );
		}

		public function decr( $key, $offset = 1, $group = 'default' ) {
			return $this->step( $key, -(int) $offset, $group );
		}

		protected function step( $key, $offset, $group ) {
			if ( ! $this->valid( $key ) ) {
				return false;
			}
			$group = $this->g( $group );
			$id    = $this->id( $key, $group );
			$found = false;
			$cur   = $this->get( $key, $group, false, $found );
			if ( ! $found ) {
				return false;
			}
			$new = max( 0, ( is_numeric( $cur ) ? (int) $cur : 0 ) + $offset );
			if ( $this->persistent( $group ) ) {
				$k = $this->rkey( $key, $group );
				$n = $this->call( 'incrBy', array( $k, $offset ) );
				if ( is_int( $n ) ) {
					if ( $n < 0 ) {
						$this->call( 'incrBy', array( $k, -$n ) );
						$n = 0;
					}
					$new = $n;
				} elseif ( $this->connected ) {
					// Stored as something other than a plain number: rewrite it, keeping its expiry.
					$ttl = $this->call( 'ttl', array( $k ) );
					is_int( $ttl ) && $ttl > 0 ? $this->call( 'setex', array( $k, $ttl, (string) $new ) ) : $this->call( 'set', array( $k, (string) $new ) );
				}
			}
			$this->cache[ $group ][ $id ] = $new;
			return $new;
		}

		public function flush() {
			$this->cache = array();
			if ( ! $this->connected ) {
				return true;
			}
			return $this->flush_keys( $this->escape( $this->prefix ) . '*' );
		}

		public function flush_runtime() {
			$this->cache = array();
			return true;
		}

		public function flush_group( $group ) {
			$group = $this->g( $group );
			unset( $this->cache[ $group ] );
			if ( ! $this->connected ) {
				return true;
			}
			$p = $this->escape( $this->prefix );
			$g = $this->escape( $group ) . ':*';
			if ( isset( $this->global_groups[ $group ] ) ) {
				return $this->flush_keys( $p . $g );
			}
			return $this->multisite ? $this->flush_keys( $p . '[0-9]*:' . $g ) : $this->flush_keys( $p . $g );
		}

		/** Delete keys matching a pattern in batches (never FLUSHDB: Redis may be shared). */
		protected function flush_keys( $pattern ) {
			if ( ! $this->connected ) {
				return false;
			}
			$t = microtime( true );
			try {
				$this->redis->setOption( Redis::OPT_SCAN, Redis::SCAN_RETRY );
				$it = null;
				while ( false !== ( $keys = $this->redis->scan( $it, $pattern, 1000 ) ) ) { // phpcs:ignore
					if ( $keys ) {
						if ( false === $this->redis->unlink( $keys ) ) {
							$this->redis->del( $keys );
						}
					}
				}
				$ok = true;
			} catch ( Throwable $e ) {
				$this->fail( $e );
				$ok = false;
			}
			++$this->redis_calls;
			$this->redis_time += microtime( true ) - $t;
			return $ok;
		}

		public function add_global_groups( $groups ) {
			foreach ( (array) $groups as $g ) {
				$this->global_groups[ (string) $g ] = true;
			}
		}

		public function add_non_persistent_groups( $groups ) {
			foreach ( (array) $groups as $g ) {
				$this->non_persistent[ (string) $g ] = true;
			}
		}

		public function switch_to_blog( $blog_id ) {
			$this->blog_prefix = $this->multisite ? (int) $blog_id . ':' : '';
		}

		/** Deprecated in WordPress; clears this site's request cache. */
		public function reset() {
			foreach ( array_keys( $this->cache ) as $group ) {
				if ( ! isset( $this->global_groups[ $group ] ) ) {
					unset( $this->cache[ $group ] );
				}
			}
		}

		/** Add this request's counts to the running totals Terra Firma shows. */
		public function close() {
			if ( $this->connected && ( $this->cache_hits || $this->cache_misses ) ) {
				try {
					$k = rtrim( $this->prefix, ':' ) . '-stats';
					$p = $this->redis->multi( Redis::PIPELINE );
					$p->hIncrBy( $k, 'hits', $this->cache_hits );
					$p->hIncrBy( $k, 'misses', $this->cache_misses );
					$p->hIncrBy( $k, 'requests', 1 );
					$p->hIncrBy( $k, 'calls', $this->redis_calls );
					$p->hIncrBy( $k, 'us', (int) round( $this->redis_time * 1000000 ) );
					$p->hSetNx( $k, 'since', (string) time() );
					$p->exec();
				} catch ( Throwable $e ) {
					$this->fail( $e );
				}
			}
			if ( $this->redis ) {
				try {
					$this->redis->close();
				} catch ( Throwable $e ) { // phpcs:ignore
				}
			}
			$this->redis     = null;
			$this->connected = false;
			return true;
		}

		/** For Query Monitor and debug bars. */
		public function stats() {
			$total = $this->cache_hits + $this->cache_misses;
			echo '<p><strong>Terra Firma object cache</strong> — ' . ( $this->connected ? 'Redis connected' : 'Redis not connected' ) . '<br />';
			echo 'Hits: ' . (int) $this->cache_hits . ' · Misses: ' . (int) $this->cache_misses;
			echo ' · Hit rate: ' . ( $total ? round( $this->cache_hits / $total * 100, 1 ) : 0 ) . '%';
			echo ' · Redis calls: ' . (int) $this->redis_calls . ' (' . round( $this->redis_time * 1000, 2 ) . ' ms)</p>';
		}
	}

endif;

/* ------------------------------------------------------------------ */
/* The wp_cache_* functions WordPress calls                            */
/* ------------------------------------------------------------------ */

function wp_cache_init() {
	$GLOBALS['wp_object_cache'] = new TF_Redis_Object_Cache( isset( $GLOBALS['tf_object_cache_config'] ) && is_array( $GLOBALS['tf_object_cache_config'] ) ? $GLOBALS['tf_object_cache_config'] : array() );
}

function wp_cache_add( $key, $data, $group = '', $expire = 0 ) {
	global $wp_object_cache;
	return $wp_object_cache->add( $key, $data, $group, (int) $expire );
}

function wp_cache_add_multiple( array $data, $group = '', $expire = 0 ) {
	global $wp_object_cache;
	return $wp_object_cache->add_multiple( $data, $group, (int) $expire );
}

function wp_cache_replace( $key, $data, $group = '', $expire = 0 ) {
	global $wp_object_cache;
	return $wp_object_cache->replace( $key, $data, $group, (int) $expire );
}

function wp_cache_set( $key, $data, $group = '', $expire = 0 ) {
	global $wp_object_cache;
	return $wp_object_cache->set( $key, $data, $group, (int) $expire );
}

function wp_cache_set_multiple( array $data, $group = '', $expire = 0 ) {
	global $wp_object_cache;
	return $wp_object_cache->set_multiple( $data, $group, (int) $expire );
}

function wp_cache_get( $key, $group = '', $force = false, &$found = null ) {
	global $wp_object_cache;
	return $wp_object_cache->get( $key, $group, $force, $found );
}

function wp_cache_get_multiple( $keys, $group = '', $force = false ) {
	global $wp_object_cache;
	return $wp_object_cache->get_multiple( $keys, $group, $force );
}

function wp_cache_delete( $key, $group = '' ) {
	global $wp_object_cache;
	return $wp_object_cache->delete( $key, $group );
}

function wp_cache_delete_multiple( array $keys, $group = '' ) {
	global $wp_object_cache;
	return $wp_object_cache->delete_multiple( $keys, $group );
}

function wp_cache_incr( $key, $offset = 1, $group = '' ) {
	global $wp_object_cache;
	return $wp_object_cache->incr( $key, $offset, $group );
}

function wp_cache_decr( $key, $offset = 1, $group = '' ) {
	global $wp_object_cache;
	return $wp_object_cache->decr( $key, $offset, $group );
}

function wp_cache_flush() {
	global $wp_object_cache;
	return $wp_object_cache->flush();
}

function wp_cache_flush_runtime() {
	global $wp_object_cache;
	return $wp_object_cache->flush_runtime();
}

function wp_cache_flush_group( $group ) {
	global $wp_object_cache;
	return $wp_object_cache->flush_group( $group );
}

function wp_cache_supports( $feature ) {
	return in_array( $feature, array( 'add_multiple', 'set_multiple', 'get_multiple', 'delete_multiple', 'flush_runtime', 'flush_group' ), true );
}

function wp_cache_close() {
	global $wp_object_cache;
	return $wp_object_cache->close();
}

function wp_cache_add_global_groups( $groups ) {
	global $wp_object_cache;
	$wp_object_cache->add_global_groups( $groups );
}

function wp_cache_add_non_persistent_groups( $groups ) {
	global $wp_object_cache;
	$wp_object_cache->add_non_persistent_groups( $groups );
}

function wp_cache_switch_to_blog( $blog_id ) {
	global $wp_object_cache;
	$wp_object_cache->switch_to_blog( $blog_id );
}

function wp_cache_reset() {
	global $wp_object_cache;
	$wp_object_cache->reset();
}

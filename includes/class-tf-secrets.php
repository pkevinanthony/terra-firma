<?php
/**
 * Passwords and API keys at rest.
 *
 * Every secret Terra Firma stores (email provider keys, SMTP and FTP passwords, CAPTCHA and Cloudflare
 * secrets, cloud backup tokens…) is encrypted the moment it's written to the database and decrypted only
 * when Terra Firma needs it. A copy of the database – a backup, a leaked dump, a SQL injection in another
 * plugin – shows only "tfenc:…" without the key, which lives in wp-config.php:
 *
 *   1. TF_SECRET_KEY, if defined (recommended: independent of WordPress's own keys), else
 *   2. WordPress's AUTH_KEY + SECURE_AUTH_KEY from wp-config.php, else
 *   3. WordPress's fallback salt (kept in the database when wp-config.php has no keys – weakest).
 *
 * Older keys are still tried when reading, so adding TF_SECRET_KEY later re-encrypts everything with it
 * instead of losing anything. Secrets are never included in settings exports, history or presets.
 */

defined( 'ABSPATH' ) || exit;

class TF_Secrets {

	const PREFIX  = 'tfenc:';
	const VERSION = 'tf_secrets_version';
	const RESEAL  = 'tf_secrets_reseal';

	/** Cloud backup settings (option tf_backup_remote): the keys inside each destination that are secret. */
	const REMOTE_KEYS = array( 'client_secret', 'refresh_token', 'access_token', 'pass', 'key' );

	private static $keys       = null;
	private static $old_used   = false;
	private static $early_miss = false;

	public static function init() {
		add_filter( 'pre_update_option_' . TF_OPTION, array( __CLASS__, 'seal_settings_filter' ), 5, 2 );
		add_filter( 'pre_update_option_tf_backup_remote', array( __CLASS__, 'seal_remote_filter' ), 5, 2 );
		add_action( 'admin_init', array( __CLASS__, 'migrate' ), 99 );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'shutdown', array( __CLASS__, 'flag_reseal' ) );
		// pluggable.php (wp_salt) is loaded by now: if a value couldn't be read earlier, read settings again.
		add_action( 'plugins_loaded', array( __CLASS__, 'retry_early' ), 0 );
	}

	/* ------------------------------------------------------------------ */
	/* Keys and ciphers                                                    */
	/* ------------------------------------------------------------------ */

	private static function phrase_ok( $c ) {
		return defined( $c ) && is_string( constant( $c ) ) && strlen( constant( $c ) ) >= 16 && 'put your unique phrase here' !== constant( $c );
	}

	/** Where the key comes from: 'constant', 'wp-config' or 'database'. */
	public static function source() {
		if ( self::phrase_ok( 'TF_SECRET_KEY' ) ) {
			return 'constant';
		}
		if ( self::phrase_ok( 'AUTH_KEY' ) && self::phrase_ok( 'SECURE_AUTH_KEY' ) ) {
			return 'wp-config';
		}
		return 'database';
	}

	/**
	 * Current key first, then older ones (still readable, re-encrypted on the next save).
	 *
	 * Settings are read while plugins are still loading, before WordPress's pluggable functions such as
	 * wp_salt() exist, so the keys can't depend on them. wp_salt() is only used as a last, read-only
	 * fallback once it's available.
	 */
	private static function keys() {
		if ( null !== self::$keys ) {
			return self::$keys;
		}
		$k = array();
		if ( self::phrase_ok( 'TF_SECRET_KEY' ) ) {
			$k[] = hash( 'sha256', 'tf-secrets|' . TF_SECRET_KEY, true );
		}
		if ( self::phrase_ok( 'AUTH_KEY' ) && self::phrase_ok( 'SECURE_AUTH_KEY' ) ) {
			$k[] = hash( 'sha256', 'tf-secrets|' . AUTH_KEY . SECURE_AUTH_KEY, true );
		}
		// No keys in wp-config.php: a random key of our own, kept in the database (the weakest option).
		$db = get_option( 'tf_secrets_dbkey' );
		if ( ! is_string( $db ) || strlen( $db ) < 32 ) {
			$db = bin2hex( random_bytes( 32 ) );
			add_option( 'tf_secrets_dbkey', $db, '', true );
		}
		$k[] = hash( 'sha256', 'tf-secrets|' . $db, true );
		$late = function_exists( 'wp_salt' );
		if ( $late ) {
			$k[] = hash( 'sha256', 'tf-secrets|' . wp_salt( 'auth' ), true );
		}
		$k = array_values( array_unique( $k ) );
		if ( $late ) {
			self::$keys = $k; // Complete: cache it. Before then, work it out again next time.
		}
		return $k;
	}

	public static function retry_early() {
		if ( self::$early_miss && class_exists( 'TF_Settings' ) ) {
			self::$early_miss = false;
			TF_Settings::flush();
		}
	}

	/** Keyed fingerprint (HMAC-SHA256) with the current key: tamper evidence for data kept in the database. */
	public static function mac( $data ) {
		return hash_hmac( 'sha256', (string) $data, self::keys()[0] );
	}

	/** Does $mac match $data under the current or an older key? */
	public static function mac_ok( $data, $mac ) {
		if ( ! is_string( $mac ) || 64 !== strlen( $mac ) ) {
			return false;
		}
		foreach ( self::keys() as $k ) {
			if ( hash_equals( hash_hmac( 'sha256', (string) $data, $k ), $mac ) ) {
				return true;
			}
		}
		return false;
	}

	public static function cipher() {
		if ( function_exists( 'sodium_crypto_secretbox' ) ) {
			return 's';
		}
		if ( function_exists( 'openssl_encrypt' ) && in_array( 'aes-256-gcm', array_map( 'strtolower', openssl_get_cipher_methods() ), true ) ) {
			return 'g';
		}
		return '';
	}

	public static function is_sealed( $v ) {
		return is_string( $v ) && 0 === strpos( $v, self::PREFIX );
	}

	public static function seal( $plain ) {
		if ( ! is_string( $plain ) || '' === $plain || self::is_sealed( $plain ) ) {
			return $plain;
		}
		$key = self::keys()[0];
		switch ( self::cipher() ) {
			case 's':
				$n = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
				return self::PREFIX . 's:' . base64_encode( $n . sodium_crypto_secretbox( $plain, $n, $key ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
			case 'g':
				$iv  = random_bytes( 12 );
				$tag = '';
				$ct  = openssl_encrypt( $plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );
				return false === $ct ? $plain : self::PREFIX . 'g:' . base64_encode( $iv . $tag . $ct ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		}
		return $plain; // No cipher on this server: stored as before.
	}

	/** Plain text back, '' if it can't be read (wrong key). Unsealed values pass straight through. */
	public static function open( $v ) {
		if ( ! self::is_sealed( $v ) ) {
			return $v;
		}
		$r = self::try_open( $v );
		return null === $r ? '' : $r;
	}

	/** @return string|null */
	private static function try_open( $v ) {
		$type = substr( $v, strlen( self::PREFIX ), 1 );
		$raw  = base64_decode( substr( $v, strlen( self::PREFIX ) + 2 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		if ( false === $raw ) {
			return null;
		}
		foreach ( self::keys() as $i => $key ) {
			$out = false;
			if ( 's' === $type && function_exists( 'sodium_crypto_secretbox_open' ) && strlen( $raw ) > SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
				$out = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), $key );
			} elseif ( 'g' === $type && function_exists( 'openssl_decrypt' ) && strlen( $raw ) > 28 ) {
				$out = openssl_decrypt( substr( $raw, 28 ), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr( $raw, 0, 12 ), substr( $raw, 12, 16 ) );
			}
			if ( false !== $out ) {
				if ( $i > 0 ) {
					self::$old_used = true;
				}
				return $out;
			}
		}
		if ( ! function_exists( 'wp_salt' ) ) {
			self::$early_miss = true;
		}
		return null;
	}

	/** Decrypt every sealed string inside an array (any depth). */
	public static function open_deep( $data ) {
		if ( is_array( $data ) ) {
			foreach ( $data as $k => $v ) {
				$data[ $k ] = self::open_deep( $v );
			}
			return $data;
		}
		return self::open( $data );
	}

	/* ------------------------------------------------------------------ */
	/* Which settings are secret                                           */
	/* ------------------------------------------------------------------ */

	/** Password and key settings, by module. A fixed list: building every module's field list at start-up isn't safe. */
	const FIELDS = array(
		'ai_connection'        => array( 'api_key' ),
		'google_analytics'     => array( 'service_account' ),
		'object_cache'         => array( 'password' ),
		'cdn_cloudflare'       => array( 'cf_token' ),
		'performance_insights' => array( 'psi_key' ),
		'two_factor'           => array( 'twilio_token' ),
		'password_protection'  => array( 'password' ),
		'backup_migration'     => array( 'password' ),
		'captcha'              => array( 'secret_key' ),
		'email_smtp'           => array( 'password' ), // Pre-0.7.1 SMTP password, if still there.
	);

	private static $paths = null;

	/** Paths inside TF_OPTION's modules, each array( module id, key, [sub keys…] ). */
	public static function paths() {
		if ( null !== self::$paths ) {
			return self::$paths;
		}
		$out = array();
		foreach ( self::FIELDS as $id => $keys ) {
			foreach ( $keys as $k ) {
				$out[] = array( $id, $k );
			}
		}
		// Every email provider's password and key fields, nested under "creds".
		try {
			if ( class_exists( 'TF_Mail' ) ) {
				foreach ( TF_Mail::providers() as $pid => $p ) {
					foreach ( $p['fields'] ?? array() as $f ) {
						if ( 'password' === ( $f['type'] ?? '' ) ) {
							$out[] = array( 'email_smtp', 'creds', $pid, $f['key'] );
						}
					}
				}
			}
		} catch ( \Throwable $e ) {
			unset( $e );
		}
		self::$paths = (array) apply_filters( 'terra_firma_secret_paths', $out );
		return self::$paths;
	}

	private static function &ref( array &$arr, array $path, $create = false ) {
		$null = null;
		$cur  = &$arr;
		foreach ( $path as $seg ) {
			if ( ! is_array( $cur ) || ! array_key_exists( $seg, $cur ) ) {
				return $null;
			}
			$cur = &$cur[ $seg ];
		}
		return $cur;
	}

	private static function get_path( $arr, $path ) {
		foreach ( $path as $seg ) {
			if ( ! is_array( $arr ) || ! array_key_exists( $seg, $arr ) ) {
				return null;
			}
			$arr = $arr[ $seg ];
		}
		return $arr;
	}

	/** Remove every secret (exports, history, presets). Imports and restores then keep the site's current ones. */
	public static function strip_settings( $all ) {
		if ( ! is_array( $all ) || empty( $all['modules'] ) ) {
			return $all;
		}
		foreach ( self::paths() as $p ) {
			$last   = array_pop( $p );
			$parent = &self::ref( $all['modules'], $p );
			if ( is_array( $parent ) && array_key_exists( $last, $parent ) ) {
				unset( $parent[ $last ] );
			}
			unset( $parent );
		}
		return $all;
	}

	/** Strip one module's values (presets keep values per module). */
	public static function strip_module( $id, $vals ) {
		$wrapped = self::strip_settings( array( 'modules' => array( $id => $vals ) ) );
		return $wrapped['modules'][ $id ];
	}

	/** pre_update_option filter: encrypt every secret before it reaches the database. */
	public static function seal_settings_filter( $new, $old ) {
		try {
			return self::seal_settings( $new, $old );
		} catch ( \Throwable $e ) {
			return $new;
		}
	}

	private static function seal_settings( $new, $old ) {
		if ( ! is_array( $new ) || empty( $new['modules'] ) ) {
			return $new;
		}
		$old = is_array( $old ) ? $old : array();
		foreach ( self::paths() as $p ) {
			$ref = &self::ref( $new['modules'], $p );
			if ( is_string( $ref ) && '' !== $ref && ! self::is_sealed( $ref ) ) {
				// Unchanged secret: keep the stored ciphertext, so a re-save isn't recorded as a change.
				$prev = self::get_path( isset( $old['modules'] ) ? $old['modules'] : array(), $p );
				$ref  = ( self::is_sealed( $prev ) && self::open( $prev ) === $ref ) ? $prev : self::seal( $ref );
			}
			unset( $ref );
		}
		return $new;
	}

	public static function seal_remote_filter( $new, $old ) {
		if ( ! is_array( $new ) ) {
			return $new;
		}
		foreach ( $new as $dest => $cfg ) {
			if ( ! is_array( $cfg ) ) {
				continue;
			}
			foreach ( self::REMOTE_KEYS as $k ) {
				if ( isset( $cfg[ $k ] ) && is_string( $cfg[ $k ] ) && '' !== $cfg[ $k ] && ! self::is_sealed( $cfg[ $k ] ) ) {
					$prev               = is_array( $old ) && isset( $old[ $dest ][ $k ] ) ? $old[ $dest ][ $k ] : null;
					$new[ $dest ][ $k ] = ( self::is_sealed( $prev ) && self::open( $prev ) === $cfg[ $k ] ) ? $prev : self::seal( $cfg[ $k ] );
				}
			}
		}
		return $new;
	}

	/* ------------------------------------------------------------------ */
	/* Upgrade: encrypt what's already stored and clear old copies        */
	/* ------------------------------------------------------------------ */

	public static function migrate() {
		$done = (int) get_option( self::VERSION, 0 );
		$redo = (bool) get_option( self::RESEAL, false );
		if ( $done >= 1 && ! $redo ) {
			return;
		}
		if ( ! self::cipher() ) {
			return;
		}
		// Marked done first: if anything below ever fails, it fails once, not on every page.
		update_option( self::VERSION, 1, true );
		delete_option( self::RESEAL );
		try {
			self::run_migration();
		} catch ( \Throwable $e ) {
			update_option( 'tf_secrets_error', substr( $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ')', 0, 300 ), false );
		}
	}

	private static function run_migration() {
		// 1. Settings: re-save so every secret is encrypted (with the newest key).
		$raw = get_option( TF_OPTION, array() );
		if ( is_array( $raw ) && ! empty( $raw['modules'] ) ) {
			$plain = self::open_deep( $raw );
			if ( class_exists( 'TF_History' ) ) {
				TF_History::$context = __( 'Encrypted saved passwords and API keys', 'terra-firma' );
			}
			// Re-encrypt from plain text so anything under an older key moves to the current one.
			foreach ( self::paths() as $p ) {
				$ref = &self::ref( $plain['modules'], $p );
				if ( is_string( $ref ) && '' !== $ref ) {
					$ref = self::seal( $ref );
				}
				unset( $ref );
			}
			update_option( TF_OPTION, $plain );
			if ( class_exists( 'TF_History' ) ) {
				TF_History::$context = '';
			}
			if ( class_exists( 'TF_Settings' ) ) {
				TF_Settings::flush();
			}
		}

		// 2. Cloud backup credentials.
		$remote = get_option( 'tf_backup_remote', null );
		if ( is_array( $remote ) ) {
			$plain = self::open_deep( $remote );
			foreach ( $plain as $dest => $cfg ) {
				if ( is_array( $cfg ) ) {
					foreach ( self::REMOTE_KEYS as $k ) {
						if ( isset( $cfg[ $k ] ) && is_string( $cfg[ $k ] ) && '' !== $cfg[ $k ] ) {
							$plain[ $dest ][ $k ] = self::seal( $cfg[ $k ] );
						}
					}
				}
			}
			update_option( 'tf_backup_remote', $plain, false );
		}

		// 3. History snapshots and saved presets: drop the secrets they copied.
		$hist = get_option( 'tf_history', array() );
		if ( is_array( $hist ) && $hist ) {
			foreach ( $hist as $i => $e ) {
				if ( isset( $e['before'] ) ) {
					$hist[ $i ]['before'] = self::strip_settings( $e['before'] );
				}
			}
			update_option( 'tf_history', $hist, false );
		}
		$presets = get_option( 'tf_custom_presets', array() );
		if ( is_array( $presets ) && $presets ) {
			foreach ( $presets as $k => $p ) {
				foreach ( (array) ( $p['modules'] ?? array() ) as $id => $vals ) {
					if ( is_array( $vals ) ) {
						$presets[ $k ]['modules'][ $id ] = self::strip_module( $id, $vals );
					}
				}
			}
			update_option( 'tf_custom_presets', $presets, false );
		}
	}

	/** A secret was read with an older key (e.g. TF_SECRET_KEY was just added): re-encrypt on the next request. */
	public static function flag_reseal() {
		if ( self::$old_used && ! get_option( self::RESEAL ) ) {
			update_option( self::RESEAL, 1, true );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Status and warnings                                                 */
	/* ------------------------------------------------------------------ */

	/** Module titles whose saved secrets can't be decrypted (keys changed). */
	public static function unreadable() {
		$bad = array();
		$raw = get_option( TF_OPTION, array() );
		if ( is_array( $raw ) && ! empty( $raw['modules'] ) ) {
			foreach ( self::paths() as $p ) {
				$v = self::get_path( $raw['modules'], $p );
				if ( self::is_sealed( $v ) && null === self::try_open( $v ) ) {
					$m           = TF_Plugin::instance()->module( $p[0] );
					$bad[ $p[0] ] = $m ? $m->title() : $p[0];
				}
			}
		}
		$remote = get_option( 'tf_backup_remote', array() );
		foreach ( is_array( $remote ) ? $remote : array() as $cfg ) {
			foreach ( is_array( $cfg ) ? self::REMOTE_KEYS : array() as $k ) {
				if ( isset( $cfg[ $k ] ) && self::is_sealed( $cfg[ $k ] ) && null === self::try_open( $cfg[ $k ] ) ) {
					$bad['backup'] = __( 'Cloud backups', 'terra-firma' );
				}
			}
		}
		return $bad;
	}

	public static function notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		try {
			self::notice_inner();
		} catch ( \Throwable $e ) {
			unset( $e );
		}
	}

	private static function notice_inner() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$page   = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( 0 !== strpos( $page, 'terra-firma' ) && ! ( $screen && in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) ) ) {
			return;
		}
		$bad = self::unreadable();
		if ( ! $bad ) {
			return;
		}
		echo '<div class="notice notice-error"><p><strong>Terra Firma:</strong> '
			. esc_html( sprintf( /* translators: %s: module names */ __( 'some saved passwords and API keys can’t be read, so these won’t work until you enter them again: %s.', 'terra-firma' ), implode( ', ', $bad ) ) )
			. ' ' . esc_html__( 'This happens when the security keys in wp-config.php change, or after moving the site to a server with different keys. Defining TF_SECRET_KEY in wp-config.php (see Terra Firma › Tools) prevents it in future.', 'terra-firma' )
			. '</p></div>';
	}

	/** For Terra Firma › Tools. */
	public static function status() {
		$labels = array(
			'constant'  => __( 'Encrypted with your TF_SECRET_KEY from wp-config.php. Best: a copy of the database alone can’t be read, and changing WordPress’s own keys won’t affect it.', 'terra-firma' ),
			'wp-config' => __( 'Encrypted with WordPress’s security keys from wp-config.php. A copy of the database alone can’t be read. Adding your own TF_SECRET_KEY keeps them readable even if those keys are ever changed (some security plugins rotate them).', 'terra-firma' ),
			'database'  => __( 'Encrypted, but WordPress’s security keys aren’t in wp-config.php, so the encryption key is in the database too. Add TF_SECRET_KEY to wp-config.php so a copy of the database can’t be read.', 'terra-firma' ),
		);
		return array(
			'cipher' => self::cipher(),
			'source' => self::source(),
			'text'   => self::cipher() ? $labels[ self::source() ] : __( 'This server’s PHP has neither sodium nor OpenSSL, so passwords and keys are stored unencrypted. Ask your host to enable the sodium extension.', 'terra-firma' ),
		);
	}
}

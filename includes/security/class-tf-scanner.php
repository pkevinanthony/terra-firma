<?php
/**
 * Security scanner: core and plugin file integrity against WordPress.org
 * checksums, malware signatures, suspicious database content, known
 * vulnerabilities (WPVulnerability database) and hardening checks.
 *
 * Runs in short steps (AJAX, WP-Cron or an AI agent) so big sites never
 * time out. State lives in the tf_scan_state option, results in tf_scan_results.
 */

defined( 'ABSPATH' ) || exit;

class TF_Scanner {

	const STATE   = 'tf_scan_state';
	const RESULTS = 'tf_scan_results';
	const IGNORED = 'tf_scan_ignored';

	public static function stages() {
		return array(
			'core'     => __( 'Checking WordPress core files', 'terra-firma' ),
			'plugins'  => __( 'Checking plugin files', 'terra-firma' ),
			'malware'  => __( 'Scanning for malware', 'terra-firma' ),
			'database' => __( 'Checking the database', 'terra-firma' ),
			'vulns'    => __( 'Looking up known vulnerabilities', 'terra-firma' ),
			'config'   => __( 'Checking security settings', 'terra-firma' ),
		);
	}

	public static function state() {
		$s = get_option( self::STATE, array() );
		return is_array( $s ) ? $s : array();
	}

	private static function save_state( $s ) {
		update_option( self::STATE, $s, false );
	}

	public static function running() {
		$s = self::state();
		return ! empty( $s['running'] ) && ( time() - (int) ( $s['touched'] ?? 0 ) ) < 15 * MINUTE_IN_SECONDS;
	}

	public static function work_dir() {
		$d = WP_CONTENT_DIR . '/terra-firma-waf/scan';
		if ( ! is_dir( $d ) ) {
			wp_mkdir_p( $d );
		}
		return $d;
	}

	public static function start( $via = 'manual' ) {
		self::save_state(
			array(
				'running' => true,
				'stage'   => 'core',
				'cursor'  => 0,
				'started' => time(),
				'touched' => time(),
				'via'     => $via,
				'issues'  => array(),
				'known'   => 0,
				'files'   => 0,
			)
		);
		@unlink( self::work_dir() . '/known.txt' ); // phpcs:ignore
		@unlink( self::work_dir() . '/files.txt' ); // phpcs:ignore
		return self::state();
	}

	/**
	 * Do as much work as fits in $budget seconds.
	 *
	 * @return array State (running false when finished).
	 */
	public static function step( $budget = 8 ) {
		$s = self::state();
		if ( empty( $s['running'] ) ) {
			return $s;
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 60 ); // phpcs:ignore
		}
		$end   = microtime( true ) + $budget;
		$order = array_keys( self::stages() );
		while ( microtime( true ) < $end && ! empty( $s['running'] ) ) {
			$method = 'stage_' . $s['stage'];
			$done   = self::$method( $s, $end );
			if ( $done ) {
				$i = array_search( $s['stage'], $order, true );
				if ( false === $i || ! isset( $order[ $i + 1 ] ) ) {
					self::finish( $s );
					return self::state();
				}
				$s['stage']  = $order[ $i + 1 ];
				$s['cursor'] = 0;
			}
		}
		$s['touched'] = time();
		self::save_state( $s );
		return $s;
	}

	/** Run to the end (cron / agents). */
	public static function run_all( $max_seconds = 120 ) {
		$end = microtime( true ) + $max_seconds;
		if ( ! self::running() ) {
			self::start( 'scheduled' );
		}
		do {
			$s = self::step( 10 );
		} while ( ! empty( $s['running'] ) && microtime( true ) < $end );
		return $s;
	}

	private static function finish( $s ) {
		$ignored = (array) get_option( self::IGNORED, array() );
		$issues  = array();
		foreach ( $s['issues'] as $i ) {
			$i['ignored']        = isset( $ignored[ $i['id'] ] );
			$issues[ $i['id'] ]  = $i;
		}
		uasort( $issues, function ( $a, $b ) { return self::sev_rank( $b['sev'] ) <=> self::sev_rank( $a['sev'] ); } );
		$result = array(
			'time'     => time(),
			'duration' => time() - (int) $s['started'],
			'issues'   => array_values( $issues ),
			'files'    => (int) $s['files'],
			'known'    => (int) $s['known'],
			'via'      => $s['via'],
		);
		update_option( self::RESULTS, $result, false );
		self::save_state( array( 'running' => false, 'finished' => time() ) );
		do_action( 'terra_firma_scan_finished', $result );
	}

	public static function sev_rank( $s ) {
		return array( 'critical' => 4, 'high' => 3, 'medium' => 2, 'low' => 1, 'info' => 0 )[ $s ] ?? 0;
	}

	public static function results() {
		$r = get_option( self::RESULTS, array() );
		return is_array( $r ) ? $r : array();
	}

	/** Open issues (not ignored), newest scan. */
	public static function open_issues() {
		$r = self::results();
		return array_values( array_filter( (array) ( $r['issues'] ?? array() ), function ( $i ) { return empty( $i['ignored'] ); } ) );
	}

	private static function issue( &$s, $type, $sev, $title, $detail, $extra = array() ) {
		$id                = substr( md5( $type . '|' . ( $extra['file'] ?? '' ) . '|' . ( $extra['key'] ?? $title ) ), 0, 12 );
		$s['issues'][ $id ] = array_merge( array( 'id' => $id, 'type' => $type, 'sev' => $sev, 'title' => $title, 'detail' => $detail ), $extra );
	}

	private static function known_add( $rel ) {
		@file_put_contents( self::work_dir() . '/known.txt', $rel . "\n", FILE_APPEND ); // phpcs:ignore
	}

	private static function known_set() {
		static $set = null;
		if ( null === $set ) {
			$f   = self::work_dir() . '/known.txt';
			$set = is_file( $f ) ? array_flip( file( $f, FILE_IGNORE_NEW_LINES ) ) : array();
		}
		return $set;
	}

	private static function rel( $abs ) {
		return ltrim( str_replace( wp_normalize_path( ABSPATH ), '', wp_normalize_path( $abs ) ), '/' );
	}

	/* ------------------------------------------------------------------ */
	/* Stage: core                                                         */
	/* ------------------------------------------------------------------ */

	public static function core_checksums() {
		global $wp_version, $wp_local_package;
		$locale = isset( $wp_local_package ) ? $wp_local_package : 'en_US';
		$key    = 'tf_core_sums_' . md5( $wp_version . $locale );
		$sums   = get_transient( $key );
		if ( false === $sums ) {
			$res  = wp_remote_get( 'https://api.wordpress.org/core/checksums/1.0/?' . http_build_query( array( 'version' => $wp_version, 'locale' => $locale ) ), array( 'timeout' => 20 ) );
			$data = is_wp_error( $res ) ? null : json_decode( (string) wp_remote_retrieve_body( $res ), true );
			$sums = isset( $data['checksums'][ $wp_version ] ) ? $data['checksums'][ $wp_version ] : ( isset( $data['checksums'] ) && is_array( $data['checksums'] ) && ! isset( $data['checksums'][0] ) ? $data['checksums'] : array() );
			if ( ! $sums && 'en_US' !== $locale ) {
				$res  = wp_remote_get( 'https://api.wordpress.org/core/checksums/1.0/?' . http_build_query( array( 'version' => $wp_version, 'locale' => 'en_US' ) ), array( 'timeout' => 20 ) );
				$data = is_wp_error( $res ) ? null : json_decode( (string) wp_remote_retrieve_body( $res ), true );
				$sums = isset( $data['checksums'] ) && is_array( $data['checksums'] ) ? $data['checksums'] : array();
			}
			set_transient( $key, $sums, $sums ? DAY_IN_SECONDS : HOUR_IN_SECONDS );
		}
		return is_array( $sums ) ? $sums : array();
	}

	private static function stage_core( &$s, $end ) {
		$sums = self::core_checksums();
		if ( ! $sums ) {
			self::issue( $s, 'scan', 'info', __( 'Couldn’t check WordPress core files', 'terra-firma' ), __( 'WordPress.org didn’t return checksums for this version. Try again later.', 'terra-firma' ) );
			return true;
		}
		foreach ( $sums as $file => $md5 ) {
			if ( 0 === strpos( $file, 'wp-content/' ) ) {
				continue; // Default themes and plugins may be edited or removed.
			}
			$abs = ABSPATH . $file;
			if ( ! is_file( $abs ) ) {
				if ( 0 !== strpos( $file, 'wp-admin/' ) && 0 !== strpos( $file, 'wp-includes/' ) ) {
					continue; // readme.html, license.txt etc. are often removed on purpose.
				}
				self::issue( $s, 'core_missing', 'medium', sprintf( /* translators: %s: file */ __( 'Core file missing: %s', 'terra-firma' ), $file ), __( 'A WordPress file is missing. Reinstall WordPress from Dashboard → Updates.', 'terra-firma' ), array( 'file' => $file ) );
				continue;
			}
			$s['files']++;
			if ( md5_file( $abs ) === $md5 ) {
				self::known_add( $file );
				$s['known']++;
			} else {
				$php = (bool) preg_match( '/\.php$/', $file );
				self::issue( $s, 'core_modified', $php ? 'high' : 'medium', sprintf( /* translators: %s: file */ __( 'Core file changed: %s', 'terra-firma' ), $file ), __( 'This WordPress file doesn’t match the official copy. Hackers often hide code in core files. Restore the original unless you changed it on purpose.', 'terra-firma' ), array( 'file' => $file, 'fix' => 'restore_core' ) );
			}
		}
		// Files that shouldn't be there.
		foreach ( array( 'wp-admin', 'wp-includes' ) as $root ) {
			$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( ABSPATH . $root, FilesystemIterator::SKIP_DOTS ) );
			foreach ( $it as $f ) {
				$rel = self::rel( $f->getPathname() );
				if ( ! isset( $sums[ $rel ] ) && preg_match( '/\.(php\d?|phtml|phar|js|ico|suspected)$/i', $rel ) ) {
					self::issue( $s, 'core_unknown', 'high', sprintf( /* translators: %s: file */ __( 'Unknown file in WordPress core: %s', 'terra-firma' ), $rel ), __( 'This file isn’t part of WordPress. Files added to wp-admin or wp-includes are almost always malware. Delete it after checking.', 'terra-firma' ), array( 'file' => $rel, 'fix' => 'delete' ) );
				}
			}
		}
		foreach ( glob( ABSPATH . '*.php' ) as $f ) {
			$rel = basename( $f );
			if ( ! isset( $sums[ $rel ] ) && 'wp-config.php' !== $rel ) {
				self::issue( $s, 'root_unknown', 'medium', sprintf( /* translators: %s: file */ __( 'Unknown PHP file in the site root: %s', 'terra-firma' ), $rel ), __( 'Not a WordPress file. It may belong to your host or another tool — or be a backdoor. Check what it does.', 'terra-firma' ), array( 'file' => $rel, 'fix' => 'delete' ) );
			}
		}
		return true;
	}

	/* ------------------------------------------------------------------ */
	/* Stage: plugins                                                      */
	/* ------------------------------------------------------------------ */

	private static function stage_plugins( &$s, $end ) {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$plugins = array_keys( get_plugins() );
		for ( $i = (int) $s['cursor']; $i < count( $plugins ); $i++ ) {
			if ( microtime( true ) > $end ) {
				$s['cursor'] = $i;
				return false;
			}
			$file = $plugins[ $i ];
			$slug = dirname( $file );
			if ( '.' === $slug ) {
				continue; // Single-file plugins have no checksums.
			}
			$data = get_plugin_data( WP_PLUGIN_DIR . '/' . $file, false, false );
			$ver  = (string) $data['Version'];
			$res  = wp_remote_get( 'https://downloads.wordpress.org/plugin-checksums/' . rawurlencode( $slug ) . '/' . rawurlencode( $ver ) . '.json', array( 'timeout' => 15 ) );
			if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
				continue; // Premium or custom plugin, or this version isn't on WordPress.org.
			}
			$sums = json_decode( (string) wp_remote_retrieve_body( $res ), true );
			$sums = isset( $sums['files'] ) ? $sums['files'] : array();
			$dir  = WP_PLUGIN_DIR . '/' . $slug;
			$changed = 0;
			foreach ( $sums as $rel => $h ) {
				$abs = $dir . '/' . $rel;
				if ( ! is_file( $abs ) ) {
					continue;
				}
				$md5s = (array) ( $h['md5'] ?? array() );
				if ( in_array( md5_file( $abs ), $md5s, true ) ) {
					self::known_add( self::rel( $abs ) );
					$s['known']++;
				} elseif ( preg_match( '/\.php$/', $rel ) ) {
					$changed++;
					self::issue( $s, 'plugin_modified', 'high', sprintf( /* translators: 1: file 2: plugin */ __( 'Plugin file changed: %1$s (%2$s)', 'terra-firma' ), $rel, $data['Name'] ), __( 'This file doesn’t match the copy on WordPress.org. Reinstall the plugin to restore it unless you edited it on purpose.', 'terra-firma' ), array( 'file' => self::rel( $abs ), 'key' => $slug . '/' . $rel ) );
				}
			}
			// PHP files the official package doesn't have.
			$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
			foreach ( $it as $f ) {
				$rel = ltrim( str_replace( wp_normalize_path( $dir ), '', wp_normalize_path( $f->getPathname() ) ), '/' );
				if ( ! isset( $sums[ $rel ] ) && preg_match( '/\.(php\d?|phtml|phar)$/i', $rel ) ) {
					self::issue( $s, 'plugin_unknown', 'high', sprintf( /* translators: 1: file 2: plugin */ __( 'Extra file in plugin: %1$s (%2$s)', 'terra-firma' ), $rel, $data['Name'] ), __( 'The official plugin doesn’t include this PHP file. It may have been planted.', 'terra-firma' ), array( 'file' => self::rel( $f->getPathname() ), 'fix' => 'delete' ) );
				}
			}
		}
		return true;
	}

	/* ------------------------------------------------------------------ */
	/* Stage: malware                                                      */
	/* ------------------------------------------------------------------ */

	/**
	 * Malware signatures: id => array( regex, severity, title ).
	 *
	 * Literal names are written with one letter in brackets (Files[M]an) so the
	 * pattern still matches the real thing but this file never matches itself.
	 */
	public static function signatures() {
		return array(
			'eval-decode'  => array( '/\b(?:eval|assert)\s*\(\s*(?:@?\s*)?(?:base64_decode|gzinflate|gzuncompress|gzdecode|str_rot13|strrev|hex2bin|convert_uudecode)\s*\(/i', 'critical', __( 'Runs hidden (encoded) code', 'terra-firma' ) ),
			'eval-input'   => array( '/\b(?:eval|assert|system|passthru|shell_exec|exec|popen|proc_open)\s*\(\s*@?\$_(?:GET|POST|REQUEST|COOKIE|SERVER|FILES)\b/i', 'critical', __( 'Runs code sent by visitors (backdoor)', 'terra-firma' ) ),
			'var-func'     => array( '/\$_(?:GET|POST|REQUEST|COOKIE)\s*\[[^\]]{1,40}\]\s*\(\s*\$_(?:GET|POST|REQUEST|COOKIE)/i', 'critical', __( 'Calls a function named by the visitor (backdoor)', 'terra-firma' ) ),
			'preg-e'       => array( '/preg_replace\s*\(\s*[\'"]([^\w\s]).*\1[a-z]*e[a-z]*[\'"]\s*,/i', 'high', __( 'preg_replace with /e (runs code)', 'terra-firma' ) ),
			'create-func'  => array( '/create_function\s*\([^)]*\$_(?:GET|POST|REQUEST|COOKIE)/i', 'critical', __( 'Builds code from visitor input', 'terra-firma' ) ),
			'shell-names'  => array( '/(?:Files[M]an|W[S]O\s*\d|c99[s]hell|r57[s]hell|b374[k]|Indo[X]ploit|Alfa\s*[S]hell|Anonymous[F]ox|[u]name\s*-a.*passwd|Mini\s*[S]hell|\$auth_[p]ass\s*=)/i', 'critical', __( 'Known web shell', 'terra-firma' ) ),
			'remote-incl'  => array( '/\b(?:include|require)(?:_once)?\s*\(?\s*[\'"]https?:\/\//i', 'high', __( 'Loads PHP from another website', 'terra-firma' ) ),
			'hex-eval'     => array( '/\\\\x65\\\\x76\\\\x61\\\\x6c|\\\\145\\\\166\\\\141\\\\154|chr\(101\)\s*\.\s*chr\(118\)\s*\.\s*chr\(97\)/i', 'high', __( 'Obfuscated “eval”', 'terra-firma' ) ),
			'long-b64'     => array( '/[\'"][A-Za-z0-9+\/]{3000,}={0,2}[\'"]/', 'medium', __( 'Very long encoded text (often hidden malware)', 'terra-firma' ) ),
			'js-inject'    => array( '/(?:eval\s*\(\s*String\.fromCharCode|document\.write\s*\(\s*unescape\s*\(|eval\s*\(\s*atob\s*\(|\bvar\s+_0x[a-f0-9]{4,}\s*=\s*\[)/i', 'high', __( 'Obfuscated JavaScript injection', 'terra-firma' ) ),
			'miner'        => array( '/(?:coin[h]ive\.min\.js|Coin[H]ive\.Anonymous|crypto[n]ight|webmine[p]ool|coin-[h]ive\.com)/i', 'high', __( 'Cryptocurrency miner', 'terra-firma' ) ),
			'mailer'       => array( '/(?:Leaf\s*PHPMailer|\$_POST\s*\[\s*[\'"]emailList[\'"]\s*\]|PHP\s*Mailer\s*Inbox)/i', 'high', __( 'Spam mailer script', 'terra-firma' ) ),
			'file-put'     => array( '/file_put_contents\s*\([^;]{0,120}\$_(?:GET|POST|REQUEST)[^;]{0,200}(?:base64_decode|\$_(?:GET|POST|REQUEST))/i', 'critical', __( 'Writes files from visitor input (uploader backdoor)', 'terra-firma' ) ),
		);
	}

	/**
	 * A tiny PHP file holding nothing but a comment ("Silence is golden"), which
	 * Terra Firma, WooCommerce and others drop into upload folders to stop
	 * directory listings. Anything with code in it is not a placeholder.
	 */
	public static function is_placeholder( $path ) {
		if ( ! is_file( $path ) || filesize( $path ) > 200 ) {
			return false;
		}
		$c = trim( (string) @file_get_contents( $path ) ); // phpcs:ignore
		return (bool) preg_match( '#^<\?php(?:\s*(?://[^\n]*|\#[^\n]*|/\*.*?\*/))*\s*(?:\?>)?$#s', $c );
	}

	private static function list_files( &$s ) {
		$list = self::work_dir() . '/files.txt';
		$h    = fopen( $list, 'w' );
		$skip = '#/(?:cache|terra-firma-waf|terra-firma-backups|ai1wm-backups|updraft|upgrade|node_modules|\.git)(?:/|$)#';
		$it   = new RecursiveIteratorIterator( new RecursiveCallbackFilterIterator( new RecursiveDirectoryIterator( WP_CONTENT_DIR, FilesystemIterator::SKIP_DOTS ), function ( $f ) use ( $skip ) { return ! ( $f->isDir() && preg_match( $skip, wp_normalize_path( $f->getPathname() ) ) ); } ) );
		$n    = 0;
		foreach ( $it as $f ) {
			$p = $f->getPathname();
			if ( preg_match( '/\.(php\d?|phtml|phar|pht|inc|js|html?|ico|svg|suspected|jpe?g|png|gif)$/i', $p ) && $f->getSize() < 4 * 1024 * 1024 ) {
				fwrite( $h, $p . "\n" );
				$n++;
			}
		}
		fclose( $h );
		$s['to_scan'] = $n;
	}

	private static function stage_malware( &$s, $end ) {
		if ( 0 === (int) $s['cursor'] ) {
			self::list_files( $s );
		}
		$known   = self::known_set();
		$uploads = wp_normalize_path( wp_get_upload_dir()['basedir'] );
		$h       = fopen( self::work_dir() . '/files.txt', 'r' );
		$line    = 0;
		$sigs    = self::signatures();
		while ( ( $path = fgets( $h ) ) !== false ) {
			$line++;
			if ( $line <= (int) $s['cursor'] ) {
				continue;
			}
			if ( microtime( true ) > $end ) {
				fclose( $h );
				$s['cursor'] = $line - 1;
				return false;
			}
			$path = rtrim( $path, "\n" );
			$rel  = self::rel( $path );
			if ( isset( $known[ $rel ] ) || ! is_file( $path ) ) {
				continue;
			}
			$s['files']++;
			$norm   = wp_normalize_path( $path );
			$is_php = (bool) preg_match( '/\.(php\d?|phtml|phar|pht|inc|suspected)$/i', $path );
			$is_img = (bool) preg_match( '/\.(jpe?g|png|gif|ico)$/i', $path );
			if ( $is_php && 0 === strpos( $norm, $uploads . '/' ) && ! self::is_placeholder( $path ) ) {
				self::issue( $s, 'php_in_uploads', 'critical', sprintf( /* translators: %s: file */ __( 'PHP file in uploads: %s', 'terra-firma' ), $rel ), __( 'The uploads folder should only hold media. A PHP file here is usually a backdoor.', 'terra-firma' ), array( 'file' => $rel, 'fix' => 'delete' ) );
			}
			$content = (string) @file_get_contents( $path, false, null, 0, $is_img ? 4096 : 2 * 1024 * 1024 ); // phpcs:ignore
			if ( $is_img ) {
				if ( preg_match( '/<\?php|eval\s*\(/i', $content ) ) {
					self::issue( $s, 'php_in_image', 'critical', sprintf( /* translators: %s: file */ __( 'PHP code hidden in an image: %s', 'terra-firma' ), $rel ), __( 'Attackers hide code in image files and load it from elsewhere.', 'terra-firma' ), array( 'file' => $rel, 'fix' => 'delete' ) );
				}
				continue;
			}
			foreach ( $sigs as $sid => $sig ) {
				if ( 'long-b64' === $sid && ! $is_php ) {
					continue;
				}
				if ( preg_match( $sig[0], $content, $m, PREG_OFFSET_CAPTURE ) ) {
					$lineno = substr_count( substr( $content, 0, $m[0][1] ), "\n" ) + 1;
					self::issue( $s, 'malware', $sig[1], $sig[2] . ': ' . $rel, __( 'Suspicious code was found. Compare it with a fresh copy of the plugin or theme; if you don’t recognise it, replace or delete the file.', 'terra-firma' ), array( 'file' => $rel, 'line' => $lineno, 'sig' => $sid, 'match' => substr( $m[0][0], 0, 120 ), 'fix' => 0 === strpos( $norm, $uploads . '/' ) ? 'delete' : '' ) );
					break;
				}
			}
		}
		fclose( $h );
		return true;
	}

	/* ------------------------------------------------------------------ */
	/* Stage: database                                                     */
	/* ------------------------------------------------------------------ */

	private static function stage_database( &$s, $end ) {
		global $wpdb;
		$home = wp_parse_url( home_url(), PHP_URL_HOST );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results( "SELECT ID, post_title, post_content FROM {$wpdb->posts} WHERE post_status IN ('publish','draft','private','future') AND post_type NOT IN ('revision','tf_snippet') AND (post_content LIKE '%<script%' OR post_content LIKE '%<iframe%' OR post_content LIKE '%eval(%') LIMIT 500" );
		foreach ( $rows as $r ) {
			if ( preg_match_all( '#<(?:script|iframe)[^>]+src=["\']?(?:https?:)?//([^/"\'\s>]+)#i', $r->post_content, $mm ) ) {
				foreach ( $mm[1] as $host ) {
					if ( $host === $home || preg_match( '/(?:youtube(?:-nocookie)?\.com|vimeo\.com|google\.com|googletagmanager\.com|gstatic\.com|twitter\.com|x\.com|instagram\.com|facebook\.(?:com|net)|spotify\.com|soundcloud\.com|calendly\.com|typeform\.com|wistia\.(?:com|net)|loom\.com|maps\.google)$/i', $host ) ) {
						continue;
					}
					self::issue( $s, 'db_script', 'medium', sprintf( /* translators: 1: post 2: host */ __( '“%1$s” loads a script from %2$s', 'terra-firma' ), $r->post_title, $host ), __( 'Injected scripts in posts are a common hack. If you didn’t add this embed, edit the post and remove it.', 'terra-firma' ), array( 'post_id' => (int) $r->ID, 'key' => $r->ID . $host ) );
				}
			}
			if ( preg_match( '/eval\s*\(\s*(?:atob|String\.fromCharCode|unescape)/i', $r->post_content ) ) {
				self::issue( $s, 'db_script', 'high', sprintf( /* translators: %s: post */ __( 'Obfuscated script in “%s”', 'terra-firma' ), $r->post_title ), __( 'This post contains hidden JavaScript. Edit it and remove the code.', 'terra-firma' ), array( 'post_id' => (int) $r->ID, 'key' => 'eval' . $r->ID ) );
			}
		}
		$opts = $wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options} WHERE (option_name LIKE 'widget\\_%' OR option_name IN ('blogdescription','blogname')) AND (option_value LIKE '%<script%' OR option_value LIKE '%eval(%')" );
		foreach ( $opts as $o ) {
			self::issue( $s, 'db_option', 'medium', sprintf( /* translators: %s: option */ __( 'Script found in setting “%s”', 'terra-firma' ), $o->option_name ), __( 'Check the widget or setting and remove anything you didn’t add.', 'terra-firma' ), array( 'key' => $o->option_name ) );
		}
		// phpcs:enable
		// Administrators created in the last 7 days, except the account that
		// installed WordPress (on a new site that's the owner, not an intruder).
		$first     = get_users( array( 'orderby' => 'registered', 'order' => 'ASC', 'number' => 1, 'fields' => array( 'user_registered' ) ) );
		$installed = $first ? strtotime( $first[0]->user_registered ) : 0;
		foreach ( get_users( array( 'role' => 'administrator' ) ) as $u ) {
			$made = strtotime( $u->user_registered );
			if ( $installed && $made - $installed < 10 * MINUTE_IN_SECONDS ) {
				continue;
			}
			if ( $made > time() - 7 * DAY_IN_SECONDS ) {
				self::issue( $s, 'new_admin', 'medium', sprintf( /* translators: %s: login */ __( 'New administrator account: %s', 'terra-firma' ), $u->user_login ), __( 'Created in the last week. Hackers often add admin accounts — make sure you know who this is.', 'terra-firma' ), array( 'key' => 'admin' . $u->ID, 'user_id' => $u->ID ) );
			}
		}
		$siteurl = get_option( 'siteurl' );
		$homeurl = get_option( 'home' );
		if ( wp_parse_url( $siteurl, PHP_URL_HOST ) !== wp_parse_url( $homeurl, PHP_URL_HOST ) ) {
			self::issue( $s, 'db_url', 'high', __( 'Site address and WordPress address point to different domains', 'terra-firma' ), sprintf( /* translators: 1: url 2: url */ __( 'WordPress address is %1$s and Site address is %2$s. Redirect hacks change these. Fix them in Settings → General if you didn’t do this.', 'terra-firma' ), $siteurl, $homeurl ) );
		}
		return true;
	}

	/* ------------------------------------------------------------------ */
	/* Stage: vulnerabilities                                              */
	/* ------------------------------------------------------------------ */

	private static function vuln_lookup( $type, $slug ) {
		$key  = 'tf_vuln_' . md5( $type . $slug );
		$data = get_transient( $key );
		if ( false === $data ) {
			$url  = 'core' === $type ? 'https://www.wpvulnerability.net/core/' . rawurlencode( $slug ) . '/' : 'https://www.wpvulnerability.net/' . $type . '/' . rawurlencode( $slug ) . '/';
			$res  = wp_remote_get( $url, array( 'timeout' => 15 ) );
			$body = is_wp_error( $res ) ? null : json_decode( (string) wp_remote_retrieve_body( $res ), true );
			$data = is_array( $body ) && isset( $body['data'] ) && is_array( $body['data'] ) ? (array) ( $body['data']['vulnerability'] ?? array() ) : array();
			set_transient( $key, $data, 12 * HOUR_IN_SECONDS );
		}
		return is_array( $data ) ? $data : array();
	}

	/** Does $version fall inside a WPVulnerability operator range? */
	public static function affected( $version, $op ) {
		$ops = array( 'lt' => '<', 'le' => '<=', 'gt' => '>', 'ge' => '>=', 'eq' => '==' );
		if ( ! empty( $op['min_version'] ) && ! empty( $op['min_operator'] ) && isset( $ops[ $op['min_operator'] ] ) && ! version_compare( $version, $op['min_version'], $ops[ $op['min_operator'] ] ) ) {
			return false;
		}
		if ( ! empty( $op['max_version'] ) && ! empty( $op['max_operator'] ) && isset( $ops[ $op['max_operator'] ] ) && ! version_compare( $version, $op['max_version'], $ops[ $op['max_operator'] ] ) ) {
			return false;
		}
		return ! empty( $op['max_version'] ) || ! empty( $op['min_version'] );
	}

	private static function vuln_sev( $v ) {
		$score = 0;
		foreach ( (array) ( $v['impact']['cvss'] ?? array() ) as $c ) {
			$score = max( $score, (float) ( is_array( $c ) ? ( $c['score'] ?? 0 ) : $c ) );
		}
		if ( isset( $v['impact']['cvss']['score'] ) ) {
			$score = (float) $v['impact']['cvss']['score'];
		}
		if ( $score >= 9 ) {
			return 'critical';
		}
		if ( $score >= 7 ) {
			return 'high';
		}
		if ( ! $score ) {
			return 'high'; // Unknown severity: treat as serious.
		}
		return $score >= 4 ? 'medium' : 'low';
	}

	private static function stage_vulns( &$s, $end ) {
		global $wp_version;
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$items = array( array( 'core', $wp_version, 'WordPress', $wp_version ) );
		foreach ( get_plugins() as $file => $p ) {
			$slug = dirname( $file );
			$items[] = array( 'plugin', '.' === $slug ? basename( $file, '.php' ) : $slug, $p['Name'], $p['Version'] );
		}
		foreach ( wp_get_themes() as $slug => $t ) {
			$items[] = array( 'theme', $slug, $t->get( 'Name' ), $t->get( 'Version' ) );
		}
		for ( $i = (int) $s['cursor']; $i < count( $items ); $i++ ) {
			if ( microtime( true ) > $end ) {
				$s['cursor'] = $i;
				return false;
			}
			list( $type, $slug, $name, $ver ) = $items[ $i ];
			foreach ( self::vuln_lookup( $type, $slug ) as $v ) {
				if ( ! self::affected( (string) $ver, (array) ( $v['operator'] ?? array() ) ) ) {
					continue;
				}
				$fixed = ( $v['operator']['max_operator'] ?? '' ) === 'lt' ? (string) $v['operator']['max_version'] : '';
				$title = wp_strip_all_tags( (string) ( $v['name'] ?? $name ) );
				self::issue(
					$s,
					'vuln',
					self::vuln_sev( $v ),
					sprintf( /* translators: 1: name 2: version */ __( 'Known vulnerability in %1$s %2$s', 'terra-firma' ), $name, $ver ),
					$title . ( $fixed ? ' — ' . sprintf( /* translators: %s: version */ __( 'fixed in %s. Update now.', 'terra-firma' ), $fixed ) : ' — ' . __( 'no fix released yet. Consider removing it.', 'terra-firma' ) ),
					array( 'key' => $type . $slug . ( $v['uuid'] ?? $title ), 'component' => $type, 'slug' => $slug, 'fixed' => $fixed, 'link' => (string) ( $v['source'][0]['link'] ?? '' ) )
				);
			}
		}
		return true;
	}

	/* ------------------------------------------------------------------ */
	/* Stage: config                                                       */
	/* ------------------------------------------------------------------ */

	private static function stage_config( &$s, $end ) {
		if ( ! defined( 'DISALLOW_FILE_EDIT' ) || ! DISALLOW_FILE_EDIT ) {
			self::issue( $s, 'config', 'low', __( 'The plugin and theme file editor is on', 'terra-firma' ), __( 'Anyone who gets into an admin account can edit PHP from the dashboard. Add define( \'DISALLOW_FILE_EDIT\', true ); to wp-config.php.', 'terra-firma' ), array( 'key' => 'file_edit' ) );
		}
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && ( ! defined( 'WP_DEBUG_DISPLAY' ) || WP_DEBUG_DISPLAY ) ) {
			self::issue( $s, 'config', 'medium', __( 'PHP errors are shown to visitors', 'terra-firma' ), __( 'Error messages reveal file paths. Set WP_DEBUG_DISPLAY to false in wp-config.php.', 'terra-firma' ), array( 'key' => 'debug_display' ) );
		}
		if ( is_file( WP_CONTENT_DIR . '/debug.log' ) && filesize( WP_CONTENT_DIR . '/debug.log' ) > 0 ) {
			self::issue( $s, 'config', 'medium', __( 'debug.log can be downloaded', 'terra-firma' ), __( 'wp-content/debug.log is usually public and can leak sensitive details. Delete it, or set WP_DEBUG_LOG to a path outside the web root.', 'terra-firma' ), array( 'key' => 'debug_log', 'file' => self::rel( WP_CONTENT_DIR . '/debug.log' ), 'fix' => 'delete' ) );
		}
		if ( get_user_by( 'login', 'admin' ) ) {
			self::issue( $s, 'config', 'low', __( 'A user named “admin” exists', 'terra-firma' ), __( 'It’s the first username attackers guess. Create a new administrator and delete this one.', 'terra-firma' ), array( 'key' => 'admin_user' ) );
		}
		if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
			self::issue( $s, 'config', 'medium', sprintf( /* translators: %s: version */ __( 'PHP %s no longer gets security fixes', 'terra-firma' ), PHP_VERSION ), __( 'Ask your host to switch the site to PHP 8.2 or newer.', 'terra-firma' ), array( 'key' => 'php' ) );
		}
		$cfg = ABSPATH . 'wp-config.php';
		$cfg = is_file( $cfg ) ? $cfg : dirname( ABSPATH ) . '/wp-config.php';
		if ( is_file( $cfg ) && ( fileperms( $cfg ) & 0x0004 ) && DIRECTORY_SEPARATOR === '/' ) {
			self::issue( $s, 'config', 'low', __( 'wp-config.php can be read by other accounts on the server', 'terra-firma' ), __( 'Set its permissions to 600 or 640 (ask your host if unsure).', 'terra-firma' ), array( 'key' => 'config_perms' ) );
		}
		$updates = get_site_transient( 'update_plugins' );
		foreach ( (array) ( $updates->response ?? array() ) as $file => $u ) {
			self::issue( $s, 'update', 'low', sprintf( /* translators: %s: plugin */ __( 'Update available: %s', 'terra-firma' ), $u->slug ?? $file ), sprintf( /* translators: %s: version */ __( 'Version %s is out. Updates often include security fixes.', 'terra-firma' ), $u->new_version ?? '' ), array( 'key' => 'upd' . $file, 'fix' => 'update', 'plugin' => $file ) );
		}
		$core = get_site_transient( 'update_core' );
		if ( isset( $core->updates[0]->response ) && 'upgrade' === $core->updates[0]->response ) {
			self::issue( $s, 'update', 'medium', __( 'WordPress update available', 'terra-firma' ), sprintf( /* translators: %s: version */ __( 'WordPress %s is out.', 'terra-firma' ), $core->updates[0]->current ), array( 'key' => 'core_update' ) );
		}
		if ( ! TF_Settings::is_enabled( 'limit_login_attempts' ) ) {
			self::issue( $s, 'config', 'medium', __( 'Login attempts aren’t limited', 'terra-firma' ), __( 'Turn on Limit Login Attempts to stop password guessing.', 'terra-firma' ), array( 'key' => 'lla', 'fix' => 'module:limit_login_attempts' ) );
		}
		if ( ! TF_Settings::is_enabled( 'two_factor' ) ) {
			self::issue( $s, 'config', 'low', __( 'Two-factor login is off', 'terra-firma' ), __( 'Turn on Two-Factor Authentication for administrators.', 'terra-firma' ), array( 'key' => '2fa', 'fix' => 'module:two_factor' ) );
		}
		return true;
	}

	/* ------------------------------------------------------------------ */
	/* Actions on issues                                                   */
	/* ------------------------------------------------------------------ */

	public static function find( $id ) {
		foreach ( (array) ( self::results()['issues'] ?? array() ) as $i ) {
			if ( $i['id'] === $id ) {
				return $i;
			}
		}
		return null;
	}

	private static function set_flag( $id, $changes ) {
		$r = self::results();
		foreach ( $r['issues'] as $k => $i ) {
			if ( $i['id'] === $id ) {
				$r['issues'][ $k ] = array_merge( $i, $changes );
			}
		}
		update_option( self::RESULTS, $r, false );
	}

	public static function ignore( $id, $on = true ) {
		$ignored = (array) get_option( self::IGNORED, array() );
		if ( $on ) {
			$ignored[ $id ] = time();
		} else {
			unset( $ignored[ $id ] );
		}
		update_option( self::IGNORED, $ignored, false );
		self::set_flag( $id, array( 'ignored' => $on ) );
	}

	/** Absolute path for an issue's file, only inside the WordPress folder. */
	private static function safe_path( $rel ) {
		$abs  = wp_normalize_path( ABSPATH . ltrim( (string) $rel, '/' ) );
		$real = realpath( $abs );
		if ( ! $real || 0 !== strpos( wp_normalize_path( $real ), wp_normalize_path( realpath( ABSPATH ) ) ) ) {
			return '';
		}
		return $real;
	}

	/** Lines around the match, for the “view” button. */
	public static function excerpt( $id ) {
		$i = self::find( $id );
		if ( ! $i || empty( $i['file'] ) ) {
			return '';
		}
		$path = self::safe_path( $i['file'] );
		if ( ! $path || ! is_file( $path ) ) {
			return '';
		}
		$lines = file( $path, FILE_IGNORE_NEW_LINES );
		$at    = max( 1, (int) ( $i['line'] ?? 1 ) );
		$out   = array();
		for ( $n = max( 1, $at - 4 ); $n <= min( count( $lines ), $at + 6 ); $n++ ) {
			$out[] = str_pad( (string) $n, 5, ' ', STR_PAD_LEFT ) . ( $n === $at ? ' ▸ ' : '   ' ) . mb_substr( (string) $lines[ $n - 1 ], 0, 300 );
		}
		return implode( "\n", $out );
	}

	/** Replace a core file with the official copy. */
	public static function restore_core( $id ) {
		global $wp_version;
		$i = self::find( $id );
		if ( ! $i || 'core_modified' !== $i['type'] ) {
			return new WP_Error( 'tf_scan', __( 'Only changed core files can be restored.', 'terra-firma' ) );
		}
		$sums = self::core_checksums();
		$file = $i['file'];
		if ( ! isset( $sums[ $file ] ) ) {
			return new WP_Error( 'tf_scan', __( 'No official copy found.', 'terra-firma' ) );
		}
		$res = wp_remote_get( 'https://core.svn.wordpress.org/tags/' . rawurlencode( $wp_version ) . '/' . str_replace( '%2F', '/', rawurlencode( $file ) ), array( 'timeout' => 20 ) );
		$body = is_wp_error( $res ) ? '' : (string) wp_remote_retrieve_body( $res );
		if ( '' === $body || md5( $body ) !== $sums[ $file ] ) {
			return new WP_Error( 'tf_scan', __( 'Couldn’t download a verified copy from WordPress.org. Reinstall WordPress from Dashboard → Updates instead.', 'terra-firma' ) );
		}
		$path = ABSPATH . $file;
		@copy( $path, self::work_dir() . '/' . str_replace( '/', '__', $file ) . '.' . time() . '.bak' ); // phpcs:ignore
		if ( false === @file_put_contents( $path, $body ) ) { // phpcs:ignore
			return new WP_Error( 'tf_scan', __( 'The file isn’t writable.', 'terra-firma' ) );
		}
		self::set_flag( $id, array( 'fixed' => time() ) );
		return true;
	}

	/** Delete a flagged file (a copy is kept in the scan folder for 30 days). */
	public static function delete_file( $id ) {
		$i = self::find( $id );
		if ( ! $i || empty( $i['file'] ) || 'delete' !== ( $i['fix'] ?? '' ) ) {
			return new WP_Error( 'tf_scan', __( 'This file can’t be deleted from here.', 'terra-firma' ) );
		}
		$path = self::safe_path( $i['file'] );
		if ( ! $path || ! is_file( $path ) || preg_match( '#/wp-config\.php$#', $path ) ) {
			return new WP_Error( 'tf_scan', __( 'File not found.', 'terra-firma' ) );
		}
		$q = self::work_dir() . '/quarantine';
		wp_mkdir_p( $q );
		@file_put_contents( $q . '/.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore
		@copy( $path, $q . '/' . str_replace( '/', '__', $i['file'] ) . '.' . time() . '.txt' ); // phpcs:ignore
		wp_delete_file( $path );
		if ( is_file( $path ) ) {
			return new WP_Error( 'tf_scan', __( 'The file couldn’t be deleted (permissions).', 'terra-firma' ) );
		}
		self::set_flag( $id, array( 'fixed' => time() ) );
		return true;
	}

	public static function summary() {
		$r      = self::results();
		$counts = array( 'critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0, 'info' => 0 );
		foreach ( self::open_issues() as $i ) {
			if ( empty( $i['fixed'] ) ) {
				$counts[ $i['sev'] ] = ( $counts[ $i['sev'] ] ?? 0 ) + 1;
			}
		}
		return array(
			'last'   => (int) ( $r['time'] ?? 0 ),
			'counts' => $counts,
			'files'  => (int) ( $r['files'] ?? 0 ),
		);
	}
}

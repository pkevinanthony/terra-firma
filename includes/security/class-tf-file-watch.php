<?php
/**
 * File watch: notices PHP (and server-config) files that appear or change outside a normal update,
 * and keeps PHP from running in the uploads folder.
 *
 * The fingerprint list is kept in the database and sealed with a key from wp-config.php, so someone
 * who can write to the database can't quietly bless their own files.
 *
 * @package TerraFirma
 */

defined( 'ABSPATH' ) || exit;

class TF_File_Watch {

	const BASE    = 'tf_fw_base';     // { files: {rel: "size:md5"}, time, mac }.
	const CHANGES = 'tf_fw_changes';  // Unaccepted changes: [ {rel, what, sev, time} ].
	const STATE   = 'tf_fw_state';    // { last, files, took, partial, rebase }.
	const MARK    = 'Terra Firma: no PHP in uploads';

	/** Files worth watching: anything a web server might run or obey. */
	const EXT = '/\.(php\d?|phtml|phar|pht|inc)$|(^|\/)(\.htaccess|\.user\.ini|php\.ini)$/i';

	/** Folders that change constantly and never hold code that should run. */
	const SKIP = '#/(?:cache|terra-firma-waf|terra-firma-backups|ai1wm-backups|updraft|upgrade|upgrade-temp-backup|node_modules|\.git|wflogs)(?:/|$)#';

	/* ------------------------------------------------------------------ fingerprints */

	private static function roots() {
		$abs = untrailingslashit( wp_normalize_path( ABSPATH ) );
		return array(
			array( $abs, false ),                                       // Site root: only its own files.
			array( $abs . '/wp-admin', true ),
			array( $abs . '/' . WPINC, true ),
			array( untrailingslashit( wp_normalize_path( WP_CONTENT_DIR ) ), true ),
		);
	}

	private static function rel( $abs ) {
		$root = untrailingslashit( wp_normalize_path( ABSPATH ) );
		$abs  = wp_normalize_path( $abs );
		return 0 === strpos( $abs, $root . '/' ) ? substr( $abs, strlen( $root ) + 1 ) : $abs;
	}

	/** Walk the watched folders. Returns [ files => {rel: "size:md5"}, partial => bool ]. */
	public static function snapshot( $budget = 40 ) {
		$end   = microtime( true ) + $budget;
		$files = array();
		$seen  = array();
		foreach ( self::roots() as $r ) {
			list( $dir, $deep ) = $r;
			if ( ! is_dir( $dir ) ) {
				continue;
			}
			if ( $deep ) {
				$it = new RecursiveIteratorIterator(
					new RecursiveCallbackFilterIterator(
						new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
						function ( $f ) {
							return ! ( $f->isDir() && preg_match( self::SKIP, wp_normalize_path( $f->getPathname() ) ) );
						}
					),
					RecursiveIteratorIterator::LEAVES_ONLY,
					RecursiveIteratorIterator::CATCH_GET_CHILD
				);
			} else {
				$it = new FilesystemIterator( $dir, FilesystemIterator::SKIP_DOTS );
			}
			foreach ( $it as $f ) {
				if ( microtime( true ) > $end ) {
					return array( 'files' => $files, 'partial' => true );
				}
				if ( ! $f->isFile() ) {
					continue;
				}
				$p = wp_normalize_path( $f->getPathname() );
				if ( ! preg_match( self::EXT, $p ) || isset( $seen[ $p ] ) ) {
					continue;
				}
				$seen[ $p ] = 1;
				$size       = (int) $f->getSize();
				$hash       = $size < 8 * 1024 * 1024 ? (string) @md5_file( $p ) : 'big' . $f->getMTime(); // phpcs:ignore WordPress.PHP.NoSilencedErrors
				$files[ self::rel( $p ) ] = $size . ':' . $hash;
			}
		}
		ksort( $files );
		return array( 'files' => $files, 'partial' => false );
	}

	private static function seal( $files ) {
		return TF_Secrets::mac( 'tf_fw|' . md5( wp_json_encode( $files ) ) );
	}

	public static function base() {
		$b = get_option( self::BASE, array() );
		if ( ! is_array( $b ) || empty( $b['files'] ) || ! is_array( $b['files'] ) ) {
			return null;
		}
		$b['trusted'] = TF_Secrets::mac_ok( 'tf_fw|' . md5( wp_json_encode( $b['files'] ) ), (string) ( $b['mac'] ?? '' ) );
		return $b;
	}

	private static function save_base( $files ) {
		update_option( self::BASE, array( 'files' => $files, 'time' => time(), 'mac' => self::seal( $files ) ), false );
	}

	public static function state() {
		return wp_parse_args( (array) get_option( self::STATE, array() ), array( 'last' => 0, 'files' => 0, 'took' => 0, 'partial' => false, 'rebase' => array() ) );
	}

	public static function changes() {
		return array_values( (array) get_option( self::CHANGES, array() ) );
	}

	/* ------------------------------------------------------------------ checking */

	/** Severity of a change, by where it is. */
	private static function sev( $rel, $what ) {
		$up = self::rel( wp_get_upload_dir()['basedir'] );
		if ( 0 === strpos( $rel, $up . '/' ) && 'removed' !== $what ) {
			return 'critical';
		}
		if ( preg_match( '#^(wp-admin|' . preg_quote( WPINC, '#' ) . ')/|^[^/]+\.php$#', $rel ) || preg_match( '#(^|/)(\.htaccess|\.user\.ini|php\.ini)$#', $rel ) ) {
			return 'removed' === $what ? 'warning' : 'critical';
		}
		return 'removed' === $what ? 'info' : 'warning';
	}

	/**
	 * Compare the site with the last fingerprints, record what changed, and tell someone.
	 *
	 * @param bool $quiet Don't alert (used right after the owner accepts changes).
	 */
	public static function check( $quiet = false ) {
		$t0   = microtime( true );
		$snap = self::snapshot();
		$st   = self::state();
		$st['last']    = time();
		$st['files']   = count( $snap['files'] );
		$st['took']    = round( microtime( true ) - $t0, 1 );
		$st['partial'] = $snap['partial'];
		if ( $snap['partial'] ) {
			update_option( self::STATE, $st, false ); // Too slow to finish: keep the old fingerprints rather than half of them.
			return $st;
		}
		$base = self::base();
		if ( ! $base ) {
			self::save_base( $snap['files'] );
			$st['rebase'] = array();
			update_option( self::STATE, $st, false );
			return $st;
		}

		// Folders a WordPress update just replaced are expected to change: accept them silently.
		$expected = (array) $st['rebase'];
		$is_expected = function ( $rel ) use ( $expected ) {
			foreach ( $expected as $prefix ) {
				if ( '' !== $prefix && 0 === strpos( $rel, $prefix ) ) {
					return true;
				}
			}
			return false;
		};

		$found = array();
		$old   = $base['files'];
		$new   = $snap['files'];
		if ( empty( $base['trusted'] ) ) {
			// The fingerprint list itself was edited in the database: report it and start over from what's there now.
			$found[] = array( 'rel' => __( '(fingerprint list)', 'terra-firma' ), 'what' => 'tampered', 'sev' => 'critical', 'time' => time() );
		} else {
			foreach ( $new as $rel => $sig ) {
				if ( ! isset( $old[ $rel ] ) ) {
					$what = 'added';
				} elseif ( $old[ $rel ] !== $sig ) {
					$what = 'changed';
				} else {
					continue;
				}
				if ( ! $is_expected( $rel ) ) {
					$found[] = array( 'rel' => $rel, 'what' => $what, 'sev' => self::sev( $rel, $what ), 'time' => time() );
				}
			}
			foreach ( array_diff_key( $old, $new ) as $rel => $sig ) {
				if ( ! $is_expected( $rel ) ) {
					$found[] = array( 'rel' => $rel, 'what' => 'removed', 'sev' => self::sev( $rel, 'removed' ), 'time' => time() );
				}
			}
		}

		self::save_base( $new );
		$st['rebase'] = array();
		update_option( self::STATE, $st, false );

		if ( ! $found ) {
			return $st;
		}
		$all = array();
		foreach ( array_merge( self::changes(), $found ) as $c ) {
			$all[ $c['rel'] ] = $c; // Latest change per file.
		}
		update_option( self::CHANGES, array_slice( array_values( $all ), -300 ), false );

		$serious = array_filter( $found, function ( $c ) { return 'info' !== $c['sev']; } );
		$crit    = array_filter( $found, function ( $c ) { return 'critical' === $c['sev']; } );
		$lines   = array();
		foreach ( array_slice( $found, 0, 25 ) as $c ) {
			$lines[] = self::verb( $c['what'] ) . ': ' . $c['rel'];
		}
		if ( count( $found ) > 25 ) {
			/* translators: %d: number */
			$lines[] = sprintf( __( '…and %d more', 'terra-firma' ), count( $found ) - 25 );
		}
		TF_Activity::log( 'security', sprintf( /* translators: %d: files */ _n( '%d file changed outside an update', '%d files changed outside an update', count( $found ), 'terra-firma' ), count( $found ) ), implode( "\n", $lines ), $crit ? 'critical' : ( $serious ? 'warning' : 'info' ), 0 );
		if ( $serious && ! $quiet ) {
			TF_Activity::alert(
				'files',
				$crit ? __( 'Unexpected PHP files appeared or changed – please check now', 'terra-firma' ) : __( 'Code files changed outside a normal update', 'terra-firma' ),
				implode( "\n", $lines ) . "\n\n" . __( 'If you or your developer made these changes, open Terra Firma › Security › Files and click “These changes are mine”. If not, run a security scan.', 'terra-firma' )
			);
		}
		return $st;
	}

	public static function verb( $what ) {
		$v = array(
			'added'    => __( 'New', 'terra-firma' ),
			'changed'  => __( 'Changed', 'terra-firma' ),
			'removed'  => __( 'Removed', 'terra-firma' ),
			'tampered' => __( 'Edited in the database', 'terra-firma' ),
		);
		return $v[ $what ] ?? $what;
	}

	/** The owner says the listed changes are theirs: forget them and fingerprint the site as it is now. */
	public static function accept() {
		delete_option( self::CHANGES );
		$st   = self::state();
		$snap = self::snapshot();
		if ( ! $snap['partial'] ) {
			self::save_base( $snap['files'] );
		}
		$st['rebase'] = array();
		update_option( self::STATE, $st, false );
		TF_Activity::log( 'security', __( 'File changes accepted', 'terra-firma' ), __( 'The current files were recorded as the new normal.', 'terra-firma' ), 'warning' );
	}

	/** After WordPress installs or updates something, expect its folder to change. */
	public static function expect_update( $upgrader, $extra ) {
		$st     = self::state();
		$expect = (array) $st['rebase'];
		$type   = $extra['type'] ?? '';
		$items  = array();
		if ( 'core' === $type ) {
			$expect[] = 'wp-admin/';
			$expect[] = WPINC . '/';
			foreach ( glob( ABSPATH . '*.php' ) ?: array() as $f ) {
				$expect[] = self::rel( $f );
			}
		} elseif ( 'plugin' === $type ) {
			$items = isset( $extra['plugins'] ) ? (array) $extra['plugins'] : ( isset( $extra['plugin'] ) ? array( $extra['plugin'] ) : array() );
			if ( ! $items && ! empty( $upgrader->result['destination_name'] ) ) {
				$items = array( $upgrader->result['destination_name'] . '/' );
			}
			foreach ( $items as $p ) {
				$dir      = dirname( $p );
				$expect[] = self::rel( WP_PLUGIN_DIR ) . '/' . ( '.' === $dir ? $p : $dir . '/' );
			}
		} elseif ( 'theme' === $type ) {
			$items = isset( $extra['themes'] ) ? (array) $extra['themes'] : ( isset( $extra['theme'] ) ? array( $extra['theme'] ) : array() );
			if ( ! $items && ! empty( $upgrader->result['destination_name'] ) ) {
				$items = array( $upgrader->result['destination_name'] );
			}
			foreach ( $items as $t ) {
				$expect[] = self::rel( get_theme_root() ) . '/' . $t . '/';
			}
		} elseif ( 'translation' === $type ) {
			$expect[] = self::rel( WP_CONTENT_DIR ) . '/languages/';
		}
		$st['rebase'] = array_values( array_unique( $expect ) );
		update_option( self::STATE, $st, false );
	}

	/** Deleting a plugin from the Plugins screen is expected too. */
	public static function expect_delete( $file ) {
		$st             = self::state();
		$dir            = dirname( (string) $file );
		$st['rebase'][] = self::rel( WP_PLUGIN_DIR ) . '/' . ( '.' === $dir ? $file : $dir . '/' );
		update_option( self::STATE, $st, false );
	}

	/* ------------------------------------------------------------------ PHP in uploads */

	private static function uploads() {
		$u = wp_get_upload_dir();
		return untrailingslashit( (string) ( $u['basedir'] ?? '' ) );
	}

	/** Apache / LiteSpeed rule that refuses to run or serve PHP from uploads. */
	public static function block_uploads( $on ) {
		$file = self::uploads() . '/.htaccess';
		if ( ! function_exists( 'insert_with_markers' ) ) {
			require_once ABSPATH . 'wp-admin/includes/misc.php';
		}
		if ( ! $on ) {
			if ( is_file( $file ) ) {
				insert_with_markers( $file, self::MARK, array() );
			}
			return true;
		}
		return (bool) insert_with_markers(
			$file,
			self::MARK,
			array(
				'<FilesMatch "\.(?i:php\d?|phtml|phar|pht|inc)$">',
				'  <IfModule mod_authz_core.c>',
				'    Require all denied',
				'  </IfModule>',
				'  <IfModule !mod_authz_core.c>',
				'    Order allow,deny',
				'    Deny from all',
				'  </IfModule>',
				'</FilesMatch>',
				'<IfModule mod_php.c>',
				'  php_flag engine off',
				'</IfModule>',
				'<IfModule mod_php7.c>',
				'  php_flag engine off',
				'</IfModule>',
			)
		);
	}

	/** Keep the uploads rule in line with the setting (runs on admin pages, also when the module is off). */
	public static function sync() {
		if ( ! current_user_can( 'manage_options' ) || wp_doing_ajax() ) {
			return;
		}
		if ( '' === self::uploads() ) {
			return;
		}
		$want = TF_Settings::is_enabled( 'file_watch' ) && TF_Settings::get_value( 'file_watch', 'block_uploads', true );
		if ( (bool) $want !== self::block_rule_present() ) {
			self::block_uploads( (bool) $want );
		}
	}

	public static function block_rule_present() {
		$file = self::uploads() . '/.htaccess';
		return is_file( $file ) && false !== strpos( (string) file_get_contents( $file ), self::MARK ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/**
	 * Prove it: drop a harmless PHP file in uploads, ask the site for it over the web, and see if it ran.
	 *
	 * @return array { ok: bool|null, how: blocked|ran|served|unknown, detail }
	 */
	public static function self_test() {
		$token = wp_generate_password( 24, false );
		$name  = 'tf-selftest-' . strtolower( wp_generate_password( 10, false ) ) . '.php';
		$path  = self::uploads() . '/' . $name;
		// The file prints a random token only if PHP actually executes it.
		if ( false === @file_put_contents( $path, '<?php echo strrev(' . var_export( strrev( $token ), true ) . ');' ) ) { // phpcs:ignore
			return array( 'ok' => null, 'how' => 'unknown', 'detail' => __( 'Couldn’t write a test file to the uploads folder.', 'terra-firma' ) );
		}
		$url = trailingslashit( wp_get_upload_dir()['baseurl'] ) . $name;
		$res = wp_remote_get( $url, array( 'timeout' => 10, 'sslverify' => false, 'redirection' => 0 ) );
		@unlink( $path ); // phpcs:ignore
		if ( is_wp_error( $res ) ) {
			$out = array( 'ok' => null, 'how' => 'unknown', 'detail' => $res->get_error_message() );
		} else {
			$code = (int) wp_remote_retrieve_response_code( $res );
			$body = (string) wp_remote_retrieve_body( $res );
			if ( false !== strpos( $body, $token ) ) {
				$out = array( 'ok' => false, 'how' => 'ran', 'detail' => __( 'PHP files in uploads can run. Anyone who sneaks one in could take over the site.', 'terra-firma' ) );
			} elseif ( false !== strpos( $body, strrev( $token ) ) ) {
				$out = array( 'ok' => true, 'how' => 'served', 'detail' => __( 'PHP doesn’t run in uploads (the file was sent as plain text).', 'terra-firma' ) );
			} else {
				/* translators: %d: HTTP status */
				$out = array( 'ok' => true, 'how' => 'blocked', 'detail' => sprintf( __( 'PHP files in uploads are refused (HTTP %d).', 'terra-firma' ), $code ) );
			}
		}
		$out['time'] = time();
		update_option( 'tf_fw_selftest', $out, false );
		TF_Activity::log( 'security', __( 'Uploads PHP test', 'terra-firma' ), $out['detail'], false === $out['ok'] ? 'warning' : 'info' );
		return $out;
	}

	/** Server type, for instructions when the .htaccess rule can't help (Nginx). */
	public static function server() {
		$s = strtolower( (string) ( $_SERVER['SERVER_SOFTWARE'] ?? '' ) ); // phpcs:ignore
		if ( false !== strpos( $s, 'nginx' ) ) {
			return 'nginx';
		}
		if ( false !== strpos( $s, 'litespeed' ) ) {
			return 'litespeed';
		}
		if ( false !== strpos( $s, 'apache' ) ) {
			return 'apache';
		}
		return 'other';
	}

	public static function nginx_rule() {
		$rel = '/' . trim( (string) wp_parse_url( wp_get_upload_dir()['baseurl'], PHP_URL_PATH ), '/' ) . '/';
		return 'location ~* ^' . $rel . '.*\.(php\d?|phtml|phar|pht|inc)$ { deny all; }';
	}
}

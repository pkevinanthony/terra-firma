<?php
/**
 * Backup & Migration engine.
 *
 * Export and import run as resumable jobs: each request does a few seconds
 * of work and saves its place, so sites of any size finish without
 * timeouts. Job state is kept in files (not the database), because an import
 * replaces the database while it runs.
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-tf-archive.php';

class TF_Backup {

	/**
	 * Placeholder written in place of the table prefix. This exact string is
	 * part of the .wpress file format, so it must match for backups to move
	 * between tools.
	 */
	const PREFIX   = 'SERVMASK_PREFIX_';
	const BUDGET   = 10;
	const ROWS     = 1000;

	/* ------------------------------------------------------------------ */
	/* Storage                                                             */
	/* ------------------------------------------------------------------ */

	public static function dir() {
		$d = WP_CONTENT_DIR . '/terra-firma-backups';
		if ( ! is_dir( $d ) ) {
			wp_mkdir_p( $d );
		}
		if ( ! is_file( $d . '/index.php' ) ) {
			@file_put_contents( $d . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore
			@file_put_contents( $d . '/.htaccess', "Require all denied\nDeny from all\nOptions -Indexes\n" ); // phpcs:ignore
			@file_put_contents( $d . '/web.config', '<configuration><system.webServer><authorization><deny users="*" /></authorization></system.webServer></configuration>' ); // phpcs:ignore
		}
		return $d;
	}

	/**
	 * Can strangers download backups? Put a decoy file in the backup folder, ask for it over the web,
	 * and see whether the server hands it out (and whether the folder can be listed).
	 *
	 * @return array { ok: bool|null, listing: bool, detail, time }
	 */
	public static function exposure_test() {
		$dir   = self::dir();
		$token = wp_generate_password( 32, false );
		$name  = 'tf-exposure-test-' . strtolower( wp_generate_password( 12, false ) ) . '.wpress';
		if ( false === @file_put_contents( $dir . '/' . $name, $token ) ) { // phpcs:ignore
			return array( 'ok' => null, 'listing' => false, 'detail' => __( 'Couldn’t write a test file to the backup folder.', 'terra-firma' ), 'time' => time() );
		}
		$base    = trailingslashit( content_url( 'terra-firma-backups' ) );
		$args    = array( 'timeout' => 10, 'sslverify' => false, 'redirection' => 0 );
		$file    = wp_remote_get( $base . $name, $args );
		$list    = wp_remote_get( $base, $args );
		@unlink( $dir . '/' . $name ); // phpcs:ignore
		$listing = ! is_wp_error( $list ) && 200 === (int) wp_remote_retrieve_response_code( $list ) && false !== strpos( (string) wp_remote_retrieve_body( $list ), $name );
		if ( is_wp_error( $file ) ) {
			$out = array( 'ok' => null, 'listing' => $listing, 'detail' => sprintf( /* translators: %s: error */ __( 'Couldn’t test from outside: %s', 'terra-firma' ), $file->get_error_message() ) );
		} elseif ( false !== strpos( (string) wp_remote_retrieve_body( $file ), $token ) ) {
			$out = array( 'ok' => false, 'listing' => $listing, 'detail' => $listing ? __( 'Backups can be downloaded by anyone, and the folder can be listed, so their names aren’t even secret.', 'terra-firma' ) : __( 'Backups can be downloaded by anyone who knows or guesses a file name. The long random names make that hard, but the server should refuse.', 'terra-firma' ) );
		} else {
			/* translators: %d: HTTP status */
			$out = array( 'ok' => true, 'listing' => false, 'detail' => sprintf( __( 'Backups can’t be downloaded from the web (the server answered %d).', 'terra-firma' ), (int) wp_remote_retrieve_response_code( $file ) ) );
		}
		$out['time'] = time();
		update_option( 'tf_backup_exposure', $out, false );
		if ( false === $out['ok'] && class_exists( 'TF_Activity' ) ) {
			TF_Activity::log( 'security', __( 'Backup folder', 'terra-firma' ), $out['detail'], 'critical', 0 );
			TF_Activity::alert( 'scan', __( 'Your backups can be downloaded from the web', 'terra-firma' ), $out['detail'] . "\n\n" . __( 'On Nginx, ask your host to add:', 'terra-firma' ) . "\n" . self::nginx_rule() );
		}
		return $out;
	}

	public static function nginx_rule() {
		$rel = '/' . trim( (string) wp_parse_url( content_url( 'terra-firma-backups' ), PHP_URL_PATH ), '/' ) . '/';
		return 'location ^~ ' . $rel . ' { deny all; }';
	}

	public static function jobs_dir() {
		$d = self::dir() . '/jobs';
		if ( ! is_dir( $d ) ) {
			wp_mkdir_p( $d );
			@file_put_contents( $d . '/index.php', "<?php\n" ); // phpcs:ignore
		}
		return $d;
	}

	/** @return array[] name, size, time (newest first). */
	public static function backups() {
		$out = array();
		foreach ( (array) glob( self::dir() . '/*.wpress' ) as $f ) {
			$out[] = array( 'name' => basename( $f ), 'size' => (int) filesize( $f ), 'time' => (int) filemtime( $f ) );
		}
		usort( $out, function ( $a, $b ) { return $b['time'] <=> $a['time']; } );
		return $out;
	}

	/** Absolute path of a backup by name, or '' if it isn't one of ours. */
	public static function path( $name ) {
		$name = basename( (string) $name );
		if ( ! preg_match( '/^[\w.\-]+\.wpress$/', $name ) ) {
			return '';
		}
		$p = self::dir() . '/' . $name;
		return is_file( $p ) ? $p : '';
	}

	public static function delete( $name ) {
		$p = self::path( $name );
		return $p ? wp_delete_file( $p ) || ! is_file( $p ) : false;
	}

	public static function apply_retention( $keep ) {
		$keep = (int) $keep;
		if ( $keep < 1 ) {
			return;
		}
		$auto = array_values( array_filter( self::backups(), function ( $b ) { return false !== strpos( $b['name'], '-auto-' ); } ) );
		foreach ( array_slice( $auto, $keep ) as $b ) {
			self::delete( $b['name'] );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Jobs                                                                */
	/* ------------------------------------------------------------------ */

	public static function job( $id ) {
		$id = preg_replace( '/[^a-z0-9]/', '', (string) $id );
		$f  = self::jobs_dir() . '/' . $id . '.json';
		$j  = is_file( $f ) ? json_decode( (string) file_get_contents( $f ), true ) : null;
		return is_array( $j ) ? $j : null;
	}

	private static function save( $job ) {
		$job['touched'] = time();
		file_put_contents( self::jobs_dir() . '/' . $job['id'] . '.json', wp_json_encode( $job ), LOCK_EX );
		return $job;
	}

	private static function tmp( $job ) {
		$d = self::jobs_dir() . '/' . $job['id'];
		if ( ! is_dir( $d ) ) {
			wp_mkdir_p( $d );
		}
		return $d;
	}

	public static function verify( $id, $secret ) {
		$j = self::job( $id );
		return $j && hash_equals( (string) $j['secret'], (string) $secret ) ? $j : null;
	}

	public static function new_job( $type, $params ) {
		$job = array(
			'id'       => strtolower( wp_generate_password( 16, false ) ),
			'secret'   => wp_generate_password( 32, false ),
			'type'     => $type,
			'status'   => 'running',
			'step'     => 'init',
			'progress' => 0,
			'message'  => '',
			'params'   => $params,
			'created'  => time(),
			'user'     => get_current_user_id(),
			'c'        => array(),
		);
		return self::save( $job );
	}

	/**
	 * Start an export.
	 *
	 * @param array $p no_media, no_plugins, no_themes, no_inactive_plugins, no_inactive_themes,
	 *                 no_cache, no_spam, no_revisions, no_database, no_files, replace (old=>new), label, auto.
	 */
	public static function start_export( $p = array() ) {
		return self::new_job( 'export', $p );
	}

	public static function start_import( $archive_name, $p = array() ) {
		$p['archive'] = basename( $archive_name );
		if ( isset( $p['password'] ) && '' === (string) $p['password'] ) {
			unset( $p['password'] );
		}
		return self::new_job( 'import', $p );
	}

	/** Do up to $budget seconds of work. */
	public static function step( $id, $budget = self::BUDGET ) {
		$job = self::job( $id );
		if ( ! $job || 'running' !== $job['status'] ) {
			return $job;
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore
		}
		@ignore_user_abort( true ); // phpcs:ignore
		// One worker per job: the browser and cron may both try to move an upload along.
		$lock = fopen( self::jobs_dir() . '/' . $job['id'] . '.lock', 'c' );
		if ( $lock && ! flock( $lock, LOCK_EX | LOCK_NB ) ) {
			fclose( $lock );
			sleep( 2 );
			return self::job( $id );
		}
		$deadline = microtime( true ) + $budget;
		try {
			do {
				$method = $job['type'] . '_' . $job['step'];
				$job    = method_exists( __CLASS__, $method ) ? self::$method( $job, $deadline ) : call_user_func( array( 'TF_Remote', $method ), $job, $deadline );
				$job    = self::save( $job );
			} while ( 'running' === $job['status'] && microtime( true ) < $deadline );
		} catch ( Throwable $e ) {
			$job['status']  = 'error';
			$job['message'] = $e->getMessage();
			self::save( $job );
			self::cleanup( $job );
		}
		if ( $lock ) {
			flock( $lock, LOCK_UN );
			fclose( $lock );
			if ( 'running' !== $job['status'] ) {
				@unlink( self::jobs_dir() . '/' . $job['id'] . '.lock' ); // phpcs:ignore
			}
		}
		return $job;
	}

	/** Run a job to the end (cron, agents). */
	public static function run( $id, $max_seconds = 300 ) {
		$end = microtime( true ) + $max_seconds;
		do {
			$job = self::step( $id, 20 );
		} while ( $job && 'running' === $job['status'] && microtime( true ) < $end );
		return $job;
	}

	private static function cleanup( $job ) {
		self::rrmdir( self::jobs_dir() . '/' . $job['id'] );
	}

	public static function purge_old_jobs() {
		foreach ( (array) glob( self::jobs_dir() . '/*.json' ) as $f ) {
			if ( filemtime( $f ) < time() - 2 * DAY_IN_SECONDS ) {
				self::rrmdir( substr( $f, 0, -5 ) );
				wp_delete_file( $f );
				if ( is_file( substr( $f, 0, -5 ) . '.lock' ) ) {
					wp_delete_file( substr( $f, 0, -5 ) . '.lock' );
				}
			}
		}
		foreach ( (array) glob( self::dir() . '/*.part' ) as $f ) {
			if ( filemtime( $f ) < time() - DAY_IN_SECONDS ) {
				wp_delete_file( $f );
			}
		}
	}

	private static function rrmdir( $dir ) {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $it as $f ) {
			$f->isDir() ? @rmdir( $f->getPathname() ) : @unlink( $f->getPathname() ); // phpcs:ignore
		}
		@rmdir( $dir ); // phpcs:ignore
	}

	/* ------------------------------------------------------------------ */
	/* Export                                                              */
	/* ------------------------------------------------------------------ */

	private static function export_init( $job, $deadline ) {
		global $wp_version, $wpdb;
		$p    = $job['params'];
		$host = preg_replace( '/[^a-z0-9.\-]/', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
		$job['c']['archive'] = sanitize_file_name( $host . '-' . gmdate( 'Ymd-His' ) . ( ! empty( $p['auto'] ) ? '-auto' : '' ) . ( ! empty( $p['safety'] ) ? '-before-restore' : '' ) . '-' . strtolower( wp_generate_password( 24, false ) ) . '.wpress' );

		$package = array(
			'SiteURL'         => site_url(),
			'HomeURL'         => home_url(),
			'InternalSiteURL' => untrailingslashit( (string) get_option( 'siteurl' ) ),
			'InternalHomeURL' => untrailingslashit( (string) get_option( 'home' ) ),
			'Generator'       => 'Terra Firma ' . TF_VERSION,
			'WordPress'       => array( 'Version' => $wp_version, 'Content' => WP_CONTENT_DIR, 'Uploads' => (string) wp_get_upload_dir()['basedir'], 'UploadsURL' => (string) wp_get_upload_dir()['baseurl'] ),
			'Database'        => array( 'Version' => $wpdb->db_version(), 'Prefix' => $wpdb->prefix ),
			'PHP'             => array( 'Version' => PHP_VERSION ),
			'Plugins'         => array_values( (array) get_option( 'active_plugins', array() ) ),
			'Template'        => get_template(),
			'Stylesheet'      => get_stylesheet(),
			'TerraFirma'      => array( 'Label' => (string) ( $p['label'] ?? '' ), 'Options' => $p ),
		);
		foreach ( array( 'no_spam' => 'NoSpamComments', 'no_revisions' => 'NoPostRevisions', 'no_media' => 'NoMedia', 'no_themes' => 'NoThemes', 'no_inactive_themes' => 'NoInactiveThemes', 'no_plugins' => 'NoPlugins', 'no_inactive_plugins' => 'NoInactivePlugins', 'no_cache' => 'NoCache', 'no_database' => 'NoDatabase' ) as $k => $aio ) {
			if ( ! empty( $p[ $k ] ) ) {
				$package[ $aio ] = true;
			}
		}
		if ( ! empty( $p['replace'] ) ) {
			foreach ( (array) $p['replace'] as $old => $new ) {
				$package['Replace']['OldValues'][] = $old;
				$package['Replace']['NewValues'][] = $new;
			}
		}
		file_put_contents( self::tmp( $job ) . '/package.json', wp_json_encode( $package, JSON_UNESCAPED_SLASHES ) );
		$job['step']    = 'enumerate';
		$job['message'] = __( 'Preparing…', 'terra-firma' );
		return $job;
	}

	/** Folders and files under wp-content that never go into a backup. */
	public static function excluded( $p ) {
		$ex = array( 'terra-firma-backups', 'terra-firma-waf', 'ai1wm-backups', 'updraft', 'backups-dup-lite', 'backup-db', 'upgrade', 'upgrade-temp-backup', 'wflogs', 'debug.log', 'advanced-cache.php', 'object-cache.php', 'db.php', 'mu-plugins/terra-firma-waf.php', 'cache', 'et-cache', 'litespeed', 'w3tc-config', 'wp-rocket-config', 'node_modules', '.git' );
		if ( ! empty( $p['no_media'] ) ) {
			$ex[] = ltrim( str_replace( wp_normalize_path( WP_CONTENT_DIR ), '', wp_normalize_path( wp_get_upload_dir()['basedir'] ) ), '/' );
		}
		if ( ! empty( $p['no_plugins'] ) ) {
			$ex[] = 'plugins';
		} elseif ( ! empty( $p['no_inactive_plugins'] ) ) {
			if ( ! function_exists( 'get_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			$active = (array) get_option( 'active_plugins', array() );
			foreach ( array_keys( get_plugins() ) as $f ) {
				if ( ! in_array( $f, $active, true ) ) {
					$ex[] = 'plugins/' . ( false !== strpos( $f, '/' ) ? dirname( $f ) : $f );
				}
			}
		}
		if ( ! empty( $p['no_themes'] ) ) {
			$ex[] = 'themes';
		} elseif ( ! empty( $p['no_inactive_themes'] ) ) {
			foreach ( array_keys( wp_get_themes() ) as $t ) {
				if ( get_template() !== $t && get_stylesheet() !== $t ) {
					$ex[] = 'themes/' . $t;
				}
			}
		}
		foreach ( array_filter( array_map( 'trim', preg_split( '/\r?\n/', (string) ( $p['exclude'] ?? '' ) ) ) ) as $x ) {
			$ex[] = trim( $x, '/' );
		}
		return array_values( array_unique( apply_filters( 'terra_firma_backup_exclude', $ex, $p ) ) );
	}

	private static function export_enumerate( $job, $deadline ) {
		$p = $job['params'];
		if ( ! empty( $p['no_files'] ) ) {
			file_put_contents( self::tmp( $job ) . '/files.txt', '' );
			$job['c']['files'] = 0;
			$job['c']['bytes'] = 0;
			$job['step']       = 'database';
			return $job;
		}
		$ex    = self::excluded( $p );
		$root  = wp_normalize_path( WP_CONTENT_DIR );
		$list  = fopen( self::tmp( $job ) . '/files.txt', 'w' );
		$count = 0;
		$bytes = 0;
		$it    = new RecursiveIteratorIterator(
			new RecursiveCallbackFilterIterator(
				new RecursiveDirectoryIterator( WP_CONTENT_DIR, FilesystemIterator::SKIP_DOTS ),
				function ( $f ) use ( $root, $ex ) {
					$rel = ltrim( substr( wp_normalize_path( $f->getPathname() ), strlen( $root ) ), '/' );
					foreach ( $ex as $x ) {
						if ( $rel === $x || 0 === strpos( $rel, $x . '/' ) ) {
							return false;
						}
					}
					return ! $f->isLink();
				}
			),
			RecursiveIteratorIterator::LEAVES_ONLY,
			RecursiveIteratorIterator::CATCH_GET_CHILD
		);
		foreach ( $it as $f ) {
			if ( ! $f->isFile() || ! $f->isReadable() ) {
				continue;
			}
			$rel = ltrim( substr( wp_normalize_path( $f->getPathname() ), strlen( $root ) ), '/' );
			fwrite( $list, $rel . "\n" );
			$count++;
			$bytes += $f->getSize();
		}
		fclose( $list );
		$job['c']['files'] = $count;
		$job['c']['bytes'] = $bytes;
		$job['step']       = ! empty( $p['no_database'] ) ? 'archive_meta' : 'database';
		/* translators: 1: files 2: size */
		$job['message']    = sprintf( __( 'Found %1$s files (%2$s).', 'terra-firma' ), number_format_i18n( $count ), size_format( $bytes ) );
		$job['progress']   = 5;
		return $job;
	}

	/** Tables of this site (current prefix only). */
	public static function tables() {
		global $wpdb;
		$like = $wpdb->esc_like( $wpdb->prefix ) . '%';
		return (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $like ) ); // phpcs:ignore WordPress.DB
	}

	private static function placeholder_prefix( $s ) {
		global $wpdb;
		return 0 === strpos( (string) $s, $wpdb->prefix ) ? self::PREFIX . substr( $s, strlen( $wpdb->prefix ) ) : $s;
	}

	private static function export_database( $job, $deadline ) {
		global $wpdb;
		$p      = $job['params'];
		$sql    = self::tmp( $job ) . '/database.sql';
		$tables = self::tables();
		$ti     = (int) ( $job['c']['ti'] ?? 0 );
		$off    = (int) ( $job['c']['off'] ?? 0 );
		$out    = fopen( $sql, $ti || $off ? 'a' : 'w' );
		// phpcs:disable WordPress.DB
		$wpdb->query( "SET SESSION sql_mode = ''" );
		while ( $ti < count( $tables ) ) {
			$table = $tables[ $ti ];
			$new   = self::placeholder_prefix( $table );
			if ( 0 === $off ) {
				$create = $wpdb->get_row( "SHOW CREATE TABLE `{$table}`", ARRAY_N );
				if ( empty( $create[1] ) ) {
					$ti++;
					continue;
				}
				$ddl = str_replace( 'CREATE TABLE `' . $table . '`', 'CREATE TABLE `' . $new . '`', $create[1] );
				if ( 0 === stripos( $ddl, 'CREATE ALGORITHM' ) || false !== stripos( $ddl, 'CREATE VIEW' ) ) {
					$ti++;
					continue; // Views are skipped.
				}
				fwrite( $out, "\nDROP TABLE IF EXISTS `{$new}`;\n" . preg_replace( '/\s+AUTO_INCREMENT=\d+/', '', $ddl ) . ";\n\n" );
			}
			$where = '1=1';
			$short = substr( $table, strlen( $wpdb->prefix ) );
			if ( 'options' === $short ) {
				$where = "option_name NOT LIKE '\\_transient\\_%' AND option_name NOT LIKE '\\_site\\_transient\\_%'";
			} elseif ( 'posts' === $short && ! empty( $p['no_revisions'] ) ) {
				$where = "post_type <> 'revision'";
			} elseif ( 'comments' === $short && ! empty( $p['no_spam'] ) ) {
				$where = "comment_approved <> 'spam'";
			}
			$keys  = $wpdb->get_col( "SHOW KEYS FROM `{$table}` WHERE Key_name = 'PRIMARY'", 4 );
			$order = $keys ? 'ORDER BY `' . implode( '`, `', $keys ) . '`' : '';
			$prefix_cols = array( 'options' => 'option_name', 'usermeta' => 'meta_key' );
			while ( true ) {
				$rows = $wpdb->get_results( "SELECT * FROM `{$table}` WHERE {$where} {$order} LIMIT {$off}, " . self::ROWS, ARRAY_A );
				if ( ! $rows ) {
					break;
				}
				fwrite( $out, "START TRANSACTION;\n" );
				foreach ( $rows as $row ) {
					$vals = array();
					foreach ( $row as $col => $v ) {
						if ( null === $v ) {
							$vals[] = 'NULL';
							continue;
						}
						if ( isset( $prefix_cols[ $short ] ) && $prefix_cols[ $short ] === $col ) {
							$v = self::placeholder_prefix( $v );
						}
						$vals[] = "'" . $wpdb->_real_escape( $v ) . "'";
					}
					fwrite( $out, "INSERT INTO `{$new}` VALUES (" . implode( ',', $vals ) . ");\n" );
				}
				fwrite( $out, "COMMIT;\n" );
				$off += count( $rows );
				if ( microtime( true ) > $deadline ) {
					fclose( $out );
					$job['c']['ti']  = $ti;
					$job['c']['off'] = $off;
					/* translators: %s: table */
					$job['message']  = sprintf( __( 'Backing up database: %s', 'terra-firma' ), $table );
					$job['progress'] = 5 + (int) round( $ti / max( 1, count( $tables ) ) * 25 );
					return $job;
				}
			}
			$ti++;
			$off = 0;
		}
		// phpcs:enable
		fclose( $out );
		$job['c']['ti']  = $ti;
		$job['c']['off'] = 0;
		$job['step']     = 'archive_meta';
		$job['progress'] = 30;
		return $job;
	}

	private static function export_archive_meta( $job, $deadline ) {
		$tmp  = self::tmp( $job );
		$file = self::dir() . '/' . $job['c']['archive'] . '.part';
		@unlink( $file ); // phpcs:ignore
		$a    = new TF_Archive( $file, 'a' );
		$off  = 0;
		$a->add_file( $tmp . '/package.json', 'package.json', $off, PHP_INT_MAX );
		$job['c']['line']  = 0;
		$job['c']['foff']  = 0;
		$job['c']['done']  = 0;
		$job['c']['apos']  = $a->tell();
		$job['step']       = is_file( $tmp . '/database.sql' ) ? 'archive_db' : 'archive_files';
		$job['message']    = __( 'Adding the database…', 'terra-firma' );
		return $job;
	}

	private static function export_archive_db( $job, $deadline ) {
		$file = self::dir() . '/' . $job['c']['archive'] . '.part';
		$a    = new TF_Archive( $file, 'a' );
		$foff = (int) $job['c']['foff'];
		if ( $a->tell() !== (int) $job['c']['apos'] + ( $foff ? TF_Archive::HEADER + $foff : 0 ) ) {
			$a->truncate( (int) $job['c']['apos'] );
			$foff = 0;
		}
		$done             = $a->add_file( self::tmp( $job ) . '/database.sql', 'database.sql', $foff, $deadline );
		$job['c']['foff'] = $foff;
		if ( $done ) {
			$job['c']['apos'] = $a->tell();
			$job['step']      = 'archive_files';
			$job['message']   = __( 'Adding files…', 'terra-firma' );
		}
		return $job;
	}

	private static function export_archive_files( $job, $deadline ) {
		$file = self::dir() . '/' . $job['c']['archive'] . '.part';
		$a    = new TF_Archive( $file, 'a' );
		// If the last request died mid-write, drop the partial entry and redo it.
		$expect = (int) $job['c']['apos'] + ( $job['c']['foff'] ? TF_Archive::HEADER + (int) $job['c']['foff'] : 0 );
		if ( $a->tell() !== $expect ) {
			$a->truncate( (int) $job['c']['apos'] );
			$job['c']['foff'] = 0;
		}
		$list = new SplFileObject( self::tmp( $job ) . '/files.txt' );
		$list->seek( (int) $job['c']['line'] );
		$root = WP_CONTENT_DIR . '/';
		while ( ! $list->eof() ) {
			$rel = rtrim( (string) $list->current(), "\n" );
			if ( '' === $rel ) {
				$list->next();
				continue;
			}
			$foff = (int) $job['c']['foff'];
			$done = $a->add_file( $root . $rel, $rel, $foff, $deadline );
			$job['c']['foff'] = $foff;
			if ( $done ) {
				$job['c']['done']++;
				$list->next();
				$job['c']['line'] = $list->key();
				$job['c']['apos'] = $a->tell(); // Start of the next entry.
			}
			if ( microtime( true ) > $deadline ) {
				$job['progress'] = 30 + (int) round( $job['c']['done'] / max( 1, $job['c']['files'] ) * 68 );
				/* translators: 1: done 2: total */
				$job['message']  = sprintf( __( 'Adding files: %1$s of %2$s', 'terra-firma' ), number_format_i18n( $job['c']['done'] ), number_format_i18n( $job['c']['files'] ) );
				return $job;
			}
		}
		$a->close();
		unset( $a );
		if ( TF_Backup_Crypt::site_password() ) {
			$job['step']      = 'encrypt';
			$job['c']['enc']  = array();
			$job['progress']  = 98;
			$job['message']   = __( 'Encrypting the backup…', 'terra-firma' );
			return $job;
		}
		rename( $file, self::dir() . '/' . $job['c']['archive'] );
		return self::export_done( $job );
	}

	/** Stream the finished archive through encryption, then swap it in. */
	private static function export_encrypt( $job, $deadline ) {
		$part = self::dir() . '/' . $job['c']['archive'] . '.part';
		$enc  = $part . '.enc';
		$c    = (array) $job['c']['enc'];
		$done = TF_Backup_Crypt::encrypt_step( $c, $part, $enc, TF_Backup_Crypt::site_password(), $deadline );
		$job['c']['enc'] = $c;
		if ( ! $done ) {
			/* translators: %d: percent */
			$job['message'] = sprintf( __( 'Encrypting the backup… %d%%', 'terra-firma' ), (int) round( $c['pos'] / max( 1, filesize( $part ) ) * 100 ) );
			return $job;
		}
		wp_delete_file( $part );
		rename( $enc, self::dir() . '/' . $job['c']['archive'] );
		$job['c']['enc'] = array();
		$job['encrypted'] = true;
		return self::export_done( $job );
	}

	private static function export_done( $job ) {
		$final = self::dir() . '/' . $job['c']['archive'];
		self::cleanup( $job );
		$exp = get_option( 'tf_backup_exposure', array() );
		if ( empty( $exp['time'] ) || $exp['time'] < time() - WEEK_IN_SECONDS ) {
			self::exposure_test(); // Re-check now and then: a host move can quietly drop the protection.
		}
		$job['status']   = 'done';
		$job['progress'] = 100;
		$job['result']   = array( 'name' => $job['c']['archive'], 'size' => (int) filesize( $final ) );
		/* translators: %s: size */
		$job['message']  = sprintf( __( 'Backup ready (%s).', 'terra-firma' ), size_format( filesize( $final ) ) );
		if ( ! empty( $job['params']['auto'] ) ) {
			self::apply_retention( (int) TF_Settings::get_value( 'backup_migration', 'keep', 5 ) );
		}
		update_option( 'tf_backup_last', array( 'time' => time(), 'name' => $job['c']['archive'], 'ok' => true ), false );
		do_action( 'terra_firma_backup_done', $job );
		if ( class_exists( 'TF_Remote' ) && empty( $job['params']['safety'] ) ) {
			$push = TF_Remote::queue_push( $job['c']['archive'] );
			if ( $push ) {
				$job['result']['push'] = array( 'id' => $push['id'], 'secret' => $push['secret'] );
			}
		}
		return $job;
	}

	/* ------------------------------------------------------------------ */
	/* Import                                                              */
	/* ------------------------------------------------------------------ */

	/** Never overwrite these from a backup: they belong to this server. */
	private static function import_skip( $rel ) {
		$skip = array( 'package.json', 'database.sql', 'multisite.json', 'blogs.json', 'settings.json', 'advanced-cache.php', 'object-cache.php', 'db.php', 'db-error.php', 'install.php', 'maintenance.php', 'sunrise.php', 'mu-plugins/terra-firma-waf.php', 'mu-plugins/0-worker.php' );
		if ( in_array( $rel, $skip, true ) ) {
			return true;
		}
		foreach ( array( 'plugins/terra-firma/', 'terra-firma-backups/', 'terra-firma-waf/', 'ai1wm-backups/', 'cache/', 'plugins/all-in-one-wp-migration', 'mu-plugins/endurance', 'mu-plugins/wpengine', 'mu-plugins/kinsta' ) as $p ) {
			if ( 0 === strpos( $rel, $p ) ) {
				return true;
			}
		}
		return false;
	}

	/** The archive to read: the decrypted copy for an encrypted backup, otherwise the backup itself. */
	private static function src( $job ) {
		return ! empty( $job['c']['plain'] ) ? $job['c']['plain'] : self::path( $job['params']['archive'] );
	}

	/** Decrypt an encrypted backup into the job's work folder (removed when the job ends). */
	private static function import_decrypt( $job, $deadline ) {
		$file = self::path( $job['params']['archive'] );
		$pw   = (string) ( $job['params']['password'] ?? '' );
		$pw   = '' !== $pw ? $pw : (string) TF_Settings::get_value( 'backup_migration', 'password', '' );
		if ( '' === $pw ) {
			throw new RuntimeException( __( 'This backup is encrypted. Enter its password to restore it.', 'terra-firma' ) );
		}
		$dst = self::tmp( $job ) . '/archive.wpress';
		$c   = (array) ( $job['c']['dec'] ?? array() );
		$done = TF_Backup_Crypt::decrypt_step( $c, $file, $dst, $pw, $deadline );
		$job['c']['dec'] = $c;
		if ( ! $done ) {
			/* translators: %d: percent */
			$job['message']  = sprintf( __( 'Decrypting the backup… %d%%', 'terra-firma' ), (int) round( $c['pos'] / max( 1, filesize( $file ) ) * 100 ) );
			$job['progress'] = (int) round( $c['pos'] / max( 1, filesize( $file ) ) * 10 );
			return $job;
		}
		unset( $job['params']['password'], $job['c']['dec'] );
		$job['c']['plain'] = $dst;
		$job['step']       = 'init';
		return $job;
	}

	private static function import_init( $job, $deadline ) {
		$file = self::path( $job['params']['archive'] );
		if ( ! $file ) {
			throw new RuntimeException( __( 'Backup file not found.', 'terra-firma' ) );
		}
		if ( empty( $job['c']['plain'] ) && TF_Backup_Crypt::is_encrypted( $file ) ) {
			if ( ! TF_Backup_Crypt::available() ) {
				throw new RuntimeException( __( 'This backup is encrypted, and this server’s PHP lacks the libsodium functions needed to open it.', 'terra-firma' ) );
			}
			$job['step']    = 'decrypt';
			$job['message'] = __( 'Decrypting the backup…', 'terra-firma' );
			return $job;
		}
		$file = self::src( $job );
		$a = new TF_Archive( $file );
		if ( ! $a->complete() ) {
			throw new RuntimeException( __( 'This backup file is incomplete or not a .wpress archive. Download it again and retry.', 'terra-firma' ) );
		}
		$found = $a->locate( array( 'package.json', 'database.sql' ) );
		if ( empty( $found['package.json'] ) ) {
			throw new RuntimeException( __( 'This file has no package.json — it isn’t a site backup.', 'terra-firma' ) );
		}
		$package = json_decode( $a->read( $found['package.json'] ), true );
		if ( ! is_array( $package ) ) {
			throw new RuntimeException( __( 'The backup’s package.json can’t be read.', 'terra-firma' ) );
		}
		if ( ! empty( $package['Encrypted'] ) ) {
			throw new RuntimeException( __( 'This backup is encrypted with a password (an All-in-One WP Migration premium feature). Export it again without encryption.', 'terra-firma' ) );
		}
		if ( ! empty( $package['Compression']['Enabled'] ) ) {
			throw new RuntimeException( __( 'This backup is compressed with an All-in-One WP Migration premium feature. Export it again without compression.', 'terra-firma' ) );
		}
		$tmp = self::tmp( $job );
		file_put_contents( $tmp . '/package.json', wp_json_encode( $package ) );
		$job['c']['db_entry'] = $found['database.sql'] ?? null;
		$job['c']['dbdone']   = 0;
		$job['c']['package'] = array(
			'home'    => (string) ( $package['HomeURL'] ?? '' ),
			'site'    => (string) ( $package['SiteURL'] ?? '' ),
			'ihome'   => (string) ( $package['InternalHomeURL'] ?? '' ),
			'isite'   => (string) ( $package['InternalSiteURL'] ?? '' ),
			'content' => (string) ( $package['WordPress']['Content'] ?? '' ),
			'uploads' => (string) ( $package['WordPress']['Uploads'] ?? '' ),
			'uurl'    => (string) ( $package['WordPress']['UploadsURL'] ?? '' ),
			'plugins' => (array) ( $package['Plugins'] ?? array() ),
			'replace' => (array) ( $package['Replace'] ?? array() ),
			'from'    => self::source_name( $package ),
		);
		$job['c']['apos']  = 0;
		$job['c']['wdone'] = 0;
		$job['c']['size']  = $a->size();
		$job['c']['have_db'] = ! empty( $found['database.sql'] );
		// Remember who is running this, so they can sign straight back in.
		$job['c']['site_now'] = array( 'home' => untrailingslashit( home_url() ), 'site' => untrailingslashit( site_url() ), 'content' => WP_CONTENT_DIR, 'uploads' => (string) wp_get_upload_dir()['basedir'], 'uurl' => (string) wp_get_upload_dir()['baseurl'] );
		// This server's cloud connections stay with this server, not the backup's.
		$job['c']['keep_opts'] = array();
		foreach ( array( 'tf_backup_remote', 'tf_backup_remote_index', 'tf_backup_remote_last' ) as $o ) {
			$job['c']['keep_opts'][ $o ] = get_option( $o, null );
		}
		$job['step']     = $job['c']['have_db'] ? 'extract_db' : 'files';
		$job['progress'] = 2;
		$job['message']  = __( 'Reading the backup…', 'terra-firma' );
		return $job;
	}

	private static function import_extract_db( $job, $deadline ) {
		$a    = new TF_Archive( self::src( $job ) );
		$done = (int) $job['c']['dbdone'];
		$fin  = $a->extract( $job['c']['db_entry'], self::tmp( $job ) . '/database.sql', $done, $deadline );
		$job['c']['dbdone'] = $done;
		if ( $fin ) {
			$job['step']    = 'files';
			$job['message'] = __( 'Restoring files…', 'terra-firma' );
		}
		return $job;
	}

	private static function import_files( $job, $deadline ) {
		$a = new TF_Archive( self::src( $job ) );
		$a->seek( (int) $job['c']['apos'] );
		$root = wp_normalize_path( WP_CONTENT_DIR );
		while ( ( $e = $a->next() ) ) {
			$rel = ltrim( wp_normalize_path( $e['path'] ), '/' );
			if ( self::import_skip( $rel ) || false !== strpos( $rel, '..' ) || preg_match( '#^[a-z]:#i', $rel ) ) {
				$a->skip( $e );
				$job['c']['apos'] = $a->tell();
				continue;
			}
			$done = (int) $job['c']['wdone'];
			$fin  = $a->extract( $e, $root . '/' . $rel, $done, $deadline );
			if ( ! $fin ) {
				$job['c']['wdone'] = $done;
				$job['c']['apos']  = $e['offset'] - TF_Archive::HEADER;
				break;
			}
			$job['c']['wdone'] = 0;
			$job['c']['apos']  = $a->tell();
			if ( microtime( true ) > $deadline ) {
				break;
			}
		}
		if ( ! $e ) {
			$job['step']     = $job['c']['have_db'] ? 'database' : 'finish';
			$job['c']['qoff'] = 0;
			$job['message']  = __( 'Restoring database…', 'terra-firma' );
			$job['progress'] = 50;
			return $job;
		}
		$job['progress'] = 3 + (int) round( $job['c']['apos'] / max( 1, $job['c']['size'] ) * 47 );
		/* translators: %s: percent */
		$job['message']  = sprintf( __( 'Restoring files… %s%%', 'terra-firma' ), $job['progress'] * 2 );
		return $job;
	}

	/** Statements in the dump end with “;” at the end of a line. */
	private static function import_database( $job, $deadline ) {
		global $wpdb;
		$sql  = self::tmp( $job ) . '/database.sql';
		$h    = fopen( $sql, 'rb' );
		$size = (int) filesize( $sql );
		fseek( $h, (int) $job['c']['qoff'] );
		$wpdb->suppress_errors( true );
		// phpcs:disable WordPress.DB
		$wpdb->query( "SET SESSION sql_mode = ''" );
		$wpdb->query( 'SET FOREIGN_KEY_CHECKS = 0' );
		$fix_collation = ! $wpdb->has_cap( 'utf8mb4_520' ) || false !== stripos( (string) $wpdb->db_server_info(), 'mariadb' ) || version_compare( $wpdb->db_version(), '8.0', '<' );
		$query  = '';
		$atomic = false;
		$errors = (array) ( $job['c']['errors'] ?? array() );
		while ( ( $line = fgets( $h ) ) !== false ) {
			$query .= $line;
			if ( ! preg_match( '/;\s*$/', $query ) ) {
				continue;
			}
			$q = trim( $query );
			$query = '';
			if ( '' === $q || 0 === strpos( $q, '--' ) || 0 === strpos( $q, '/*' ) ) {
				continue;
			}
			$q = str_replace( self::PREFIX, $wpdb->prefix, $q );
			if ( $fix_collation ) {
				$q = preg_replace( '/utf8mb4_0900_[a-z_]+/', 'utf8mb4_unicode_520_ci', $q );
				if ( ! $wpdb->has_cap( 'utf8mb4_520' ) ) {
					$q = str_replace( 'utf8mb4_unicode_520_ci', 'utf8mb4_unicode_ci', $q );
				}
			}
			if ( preg_match( '/^(?:START TRANSACTION|COMMIT)/i', $q ) ) {
				$wpdb->query( $q );
				continue;
			}
			$r = $wpdb->query( $q );
			if ( false === $r && count( $errors ) < 20 ) {
				$errors[] = substr( $wpdb->last_error, 0, 200 );
			}
			// Don't stop half way through the options table: the next request needs it whole.
			$atomic = (bool) preg_match( '/^(?:DROP TABLE IF EXISTS|CREATE TABLE|INSERT INTO) `' . preg_quote( $wpdb->prefix, '/' ) . 'options`/i', $q );
			if ( ! $atomic && microtime( true ) > $deadline ) {
				break;
			}
		}
		$eof = feof( $h ) || false === $line;
		$job['c']['qoff']   = ftell( $h );
		$job['c']['errors'] = $errors;
		fclose( $h );
		$wpdb->query( 'COMMIT' );
		$wpdb->query( 'SET FOREIGN_KEY_CHECKS = 1' );
		// phpcs:enable
		self::keep_us_active();
		if ( $eof ) {
			$job['step']      = 'replace';
			$job['c']['rt']   = 0;
			$job['c']['roff'] = 0;
			$job['c']['pairs'] = self::replace_pairs( $job );
			$job['c']['needles'] = self::needles( $job['c']['pairs'] );
			$job['message']   = __( 'Updating addresses…', 'terra-firma' );
			$job['progress']  = 80;
			return $job;
		}
		$job['progress'] = 50 + (int) round( $job['c']['qoff'] / max( 1, $size ) * 30 );
		/* translators: %s: percent */
		$job['message']  = sprintf( __( 'Restoring database… %s%%', 'terra-firma' ), (int) round( $job['c']['qoff'] / max( 1, $size ) * 100 ) );
		return $job;
	}

	/** Terra Firma must stay on after the database is replaced, or the import can't finish. */
	public static function keep_us_active() {
		global $wpdb;
		$me  = plugin_basename( TF_FILE );
		// phpcs:disable WordPress.DB
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'active_plugins' ) );
		if ( null === $raw ) {
			return;
		}
		$list = maybe_unserialize( $raw );
		$list = is_array( $list ) ? $list : array();
		if ( ! in_array( $me, $list, true ) ) {
			$list[] = $me;
			$wpdb->update( $wpdb->options, array( 'option_value' => serialize( array_values( $list ) ) ), array( 'option_name' => 'active_plugins' ) );
		}
		// phpcs:enable
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'active_plugins', 'options' );
	}

	/** Old value => new value, longest first. */
	public static function replace_pairs( $job ) {
		$pk    = $job['c']['package'];
		$now   = $job['c']['site_now'];
		$pairs = array();
		$add   = function ( $old, $new ) use ( &$pairs ) {
			$old = untrailingslashit( (string) $old );
			$new = untrailingslashit( (string) $new );
			if ( '' === $old || $old === $new || isset( $pairs[ $old ] ) ) {
				return;
			}
			$pairs[ $old ] = $new;
		};
		$urls = array( array( $pk['home'], $now['home'] ), array( $pk['site'], $now['site'] ), array( $pk['ihome'], $now['home'] ), array( $pk['isite'], $now['site'] ) );
		if ( $pk['uurl'] ) {
			$urls[] = array( $pk['uurl'], $now['uurl'] );
		}
		foreach ( $urls as $u ) {
			if ( ! $u[0] ) {
				continue;
			}
			$old_host = preg_replace( '#^https?:#', '', $u[0] );
			$new_host = preg_replace( '#^https?:#', '', $u[1] );
			// Both schemes of the old address, and protocol-relative.
			foreach ( array( 'http:' . $old_host, 'https:' . $old_host ) as $o ) {
				$add( $o, $u[1] );
				$add( str_replace( '/', '\/', $o ), str_replace( '/', '\/', $u[1] ) );
				$add( rawurlencode( $o ), rawurlencode( $u[1] ) );
			}
			$add( $old_host, $new_host );
		}
		if ( $pk['content'] ) {
			$add( $pk['content'], $now['content'] );
		}
		if ( $pk['uploads'] ) {
			$add( $pk['uploads'], $now['uploads'] );
		}
		$old_vals = (array) ( $pk['replace']['OldValues'] ?? array() );
		foreach ( $old_vals as $i => $o ) {
			$add( $o, $pk['replace']['NewValues'][ $i ] ?? '' );
		}
		uksort( $pairs, function ( $a, $b ) { return strlen( $b ) <=> strlen( $a ); } );
		return $pairs;
	}

	/**
	 * Short strings every old value contains (bare host names, paths), so
	 * rows can be found with LIKE whatever the escaping (JSON \/, %2F…).
	 */
	public static function needles( $pairs ) {
		$n = array();
		foreach ( array_keys( $pairs ) as $old ) {
			$host = wp_parse_url( str_replace( '\\/', '/', rawurldecode( $old ) ), PHP_URL_HOST );
			if ( ! $host && 0 === strpos( $old, '//' ) ) {
				$host = wp_parse_url( 'http:' . $old, PHP_URL_HOST );
			}
			$n[] = $host ? $host : $old;
		}
		$n = array_values( array_unique( array_filter( $n ) ) );
		// Drop needles that contain another needle.
		return array_values( array_filter( $n, function ( $x ) use ( $n ) { foreach ( $n as $y ) { if ( $y !== $x && false !== strpos( $x, $y ) ) { return false; } } return true; } ) );
	}

	private static function import_replace( $job, $deadline ) {
		global $wpdb;
		$pairs = (array) $job['c']['pairs'];
		if ( ! $pairs ) {
			$job['step'] = 'finish';
			return $job;
		}
		$tables  = self::tables();
		$from    = array_keys( $pairs );
		$to      = array_values( $pairs );
		$needles = (array) $job['c']['needles'];
		// phpcs:disable WordPress.DB
		while ( $job['c']['rt'] < count( $tables ) ) {
			$table = $tables[ $job['c']['rt'] ];
			$cols  = $wpdb->get_results( "SHOW COLUMNS FROM `{$table}`", ARRAY_A );
			$pk    = array();
			$text  = array();
			foreach ( $cols as $c ) {
				if ( 'PRI' === $c['Key'] ) {
					$pk[] = $c['Field'];
				}
				if ( preg_match( '/char|text|blob|json/i', $c['Type'] ) ) {
					$text[] = $c['Field'];
				}
			}
			if ( ! $pk || ! $text ) {
				$job['c']['rt']++;
				$job['c']['roff'] = 0;
				continue;
			}
			$conds = array();
			foreach ( $text as $c ) {
				foreach ( $needles as $needle ) {
					$conds[] = $wpdb->prepare( "`{$c}` LIKE %s", '%' . $wpdb->esc_like( $needle ) . '%' );
				}
			}
			$rows = $wpdb->get_results( 'SELECT `' . implode( '`,`', array_unique( array_merge( $pk, $text ) ) ) . "` FROM `{$table}` WHERE " . implode( ' OR ', $conds ) . ' ORDER BY `' . implode( '`,`', $pk ) . '` LIMIT ' . (int) $job['c']['roff'] . ', 500', ARRAY_A );
			foreach ( $rows as $row ) {
				$set = array();
				foreach ( $text as $c ) {
					if ( null === $row[ $c ] ) {
						continue;
					}
					$hit = false;
					foreach ( $needles as $needle ) {
						if ( false !== strpos( $row[ $c ], $needle ) ) {
							$hit = true;
							break;
						}
					}
					if ( ! $hit ) {
						continue;
					}
					$new = self::replace_value( $row[ $c ], $from, $to );
					if ( $new !== $row[ $c ] ) {
						$set[ $c ] = $new;
					}
				}
				if ( $set ) {
					$where = array();
					foreach ( $pk as $k ) {
						$where[ $k ] = $row[ $k ];
					}
					$wpdb->update( $table, $set, $where );
				}
			}
			if ( count( $rows ) < 500 ) {
				$job['c']['rt']++;
				$job['c']['roff'] = 0;
			} else {
				$job['c']['roff'] += 500;
			}
			if ( microtime( true ) > $deadline ) {
				$job['progress'] = 80 + (int) round( $job['c']['rt'] / max( 1, count( $tables ) ) * 17 );
				return $job;
			}
		}
		// phpcs:enable
		$job['step'] = 'finish';
		return $job;
	}

	/** Replace in a value, keeping serialized data valid. */
	public static function replace_value( $value, $from, $to ) {
		if ( is_serialized( $value ) ) {
			$out = self::replace_serialized( $value, $from, $to );
			if ( null !== $out ) {
				return $out;
			}
		}
		return str_replace( $from, $to, $value );
	}

	/**
	 * Walk a serialized string with its own lengths (so objects never need
	 * unserializing) and rewrite every string with corrected lengths.
	 *
	 * @return string|null Null when the input isn't valid serialized data.
	 */
	public static function replace_serialized( $s, $from, $to ) {
		$pos = 0;
		$out = self::ser_walk( $s, $pos, $from, $to, 0 );
		return ( null !== $out && $pos === strlen( $s ) ) ? $out : null;
	}

	private static function ser_walk( $s, &$i, $from, $to, $depth ) {
		if ( $depth > 64 || ! isset( $s[ $i ] ) ) {
			return null;
		}
		$t = $s[ $i ];
		switch ( $t ) {
			case 'N':
				if ( 'N;' !== substr( $s, $i, 2 ) ) {
					return null;
				}
				$i += 2;
				return 'N;';
			case 'b':
			case 'i':
			case 'd':
			case 'r':
			case 'R':
				$end = strpos( $s, ';', $i );
				if ( false === $end ) {
					return null;
				}
				$tok = substr( $s, $i, $end - $i + 1 );
				$i   = $end + 1;
				return $tok;
			case 's':
			case 'E':
				if ( ! preg_match( '/\G' . $t . ':(\d+):"/', $s, $m, 0, $i ) ) {
					return null;
				}
				$len   = (int) $m[1];
				$start = $i + strlen( $m[0] );
				if ( substr( $s, $start + $len, 2 ) !== '";' ) {
					return null;
				}
				$str = substr( $s, $start, $len );
				$i   = $start + $len + 2;
				if ( 's' === $t ) {
					$str = ( is_serialized( $str ) && null !== ( $inner = self::replace_serialized( $str, $from, $to ) ) ) ? $inner : str_replace( $from, $to, $str );
				}
				return $t . ':' . strlen( $str ) . ':"' . $str . '";';
			case 'a':
				if ( ! preg_match( '/\Ga:(\d+):\{/', $s, $m, 0, $i ) ) {
					return null;
				}
				$i  += strlen( $m[0] );
				$out = $m[0];
				for ( $n = 0; $n < (int) $m[1] * 2; $n++ ) {
					$part = self::ser_walk( $s, $i, $from, $to, $depth + 1 );
					if ( null === $part ) {
						return null;
					}
					$out .= $part;
				}
				if ( ! isset( $s[ $i ] ) || '}' !== $s[ $i ] ) {
					return null;
				}
				$i++;
				return $out . '}';
			case 'O':
				if ( ! preg_match( '/\GO:(\d+):"([^"]*)":(\d+):\{/', $s, $m, 0, $i ) ) {
					return null;
				}
				$i  += strlen( $m[0] );
				$out = $m[0];
				for ( $n = 0; $n < (int) $m[3] * 2; $n++ ) {
					$part = self::ser_walk( $s, $i, $from, $to, $depth + 1 );
					if ( null === $part ) {
						return null;
					}
					$out .= $part;
				}
				if ( ! isset( $s[ $i ] ) || '}' !== $s[ $i ] ) {
					return null;
				}
				$i++;
				return $out . '}';
			case 'C':
				if ( ! preg_match( '/\GC:(\d+):"([^"]*)":(\d+):\{/', $s, $m, 0, $i ) ) {
					return null;
				}
				$i  += strlen( $m[0] );
				$raw = substr( $s, $i, (int) $m[3] );
				$i  += (int) $m[3];
				if ( ! isset( $s[ $i ] ) || '}' !== $s[ $i ] ) {
					return null;
				}
				$i++;
				return $m[0] . $raw . '}'; // Custom-serialized objects are left exactly as they were.
		}
		return null;
	}

	private static function import_finish( $job, $deadline ) {
		global $wpdb;
		$now = $job['c']['site_now'];
		// Make sure this server's addresses win.
		// phpcs:disable WordPress.DB
		$wpdb->update( $wpdb->options, array( 'option_value' => $now['home'] ), array( 'option_name' => 'home' ) );
		$wpdb->update( $wpdb->options, array( 'option_value' => $now['site'] ), array( 'option_name' => 'siteurl' ) );
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name = 'rewrite_rules' OR option_name LIKE '\\_transient\\_%' OR option_name LIKE '\\_site\\_transient\\_%'" );
		// phpcs:enable
		self::keep_us_active();
		wp_cache_flush();
		foreach ( (array) ( $job['c']['keep_opts'] ?? array() ) as $o => $v ) {
			if ( null === $v ) {
				delete_option( $o );
			} else {
				update_option( $o, $v, false );
			}
		}
		TF_Settings::flush();
		// The database was replaced underneath the object cache: everything in it is stale.
		if ( function_exists( 'wp_cache_flush' ) ) {
			wp_cache_flush();
		}
		if ( class_exists( 'TF_Object_Cache' ) ) {
			TF_Object_Cache::sync();
		}
		// Rebuild this server's cache and firewall files from the imported settings.
		if ( class_exists( 'TF_Cache' ) ) {
			TF_Cache::sync();
			TF_Cache::purge_all( 'restore' );
		}
		if ( class_exists( 'TF_Firewall' ) ) {
			TF_Firewall::sync();
		}
		self::cleanup( $job );
		$job['status']   = 'done';
		$job['progress'] = 100;
		$job['message']  = __( 'Restore complete. Sign in with a username and password from the restored site.', 'terra-firma' );
		$job['result']   = array( 'login' => wp_login_url(), 'from' => $job['c']['package']['from'], 'errors' => count( (array) ( $job['c']['errors'] ?? array() ) ) );
		return $job;
	}

	/* ------------------------------------------------------------------ */
	/* Chunked uploads                                                     */
	/* ------------------------------------------------------------------ */

	/**
	 * Append one uploaded chunk.
	 *
	 * @return array|WP_Error array( received, done, name ).
	 */
	public static function receive_chunk( $token, $name, $offset, $total, $tmp_file ) {
		$token = preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $token ) );
		$name  = sanitize_file_name( preg_replace( '/\.wpress$/i', '', basename( (string) $name ) ) );
		if ( strlen( $token ) < 12 || '' === $name ) {
			return new WP_Error( 'tf_bk', __( 'Bad upload.', 'terra-firma' ) );
		}
		$part = self::dir() . '/upload-' . $token . '.part';
		$have = is_file( $part ) ? (int) filesize( $part ) : 0;
		if ( (int) $offset !== $have ) {
			return array( 'received' => $have, 'done' => false, 'resync' => true );
		}
		$in  = fopen( $tmp_file, 'rb' );
		$out = fopen( $part, 'ab' );
		if ( ! $in || ! $out ) {
			return new WP_Error( 'tf_bk', __( 'The server couldn’t save the upload. Check free disk space.', 'terra-firma' ) );
		}
		stream_copy_to_stream( $in, $out );
		fclose( $in );
		fclose( $out );
		clearstatcache( true, $part );
		$have = (int) filesize( $part );
		if ( $have >= (int) $total ) {
			$final = $name . '-' . strtolower( wp_generate_password( 16, false ) ) . '.wpress';
			rename( $part, self::dir() . '/' . $final );
			return array( 'received' => $have, 'done' => true, 'name' => $final );
		}
		return array( 'received' => $have, 'done' => false );
	}

	/** Which tool made a backup, for display. */
	private static function source_name( $pkg ) {
		if ( ! empty( $pkg['Generator'] ) ) {
			return (string) $pkg['Generator'];
		}
		return isset( $pkg['Plugin']['Version'] ) ? 'All-in-One WP Migration ' . $pkg['Plugin']['Version'] : '';
	}

	/** What's inside a backup, for the restore confirmation. */
	public static function inspect( $name ) {
		$p = self::path( $name );
		if ( ! $p ) {
			return null;
		}
		if ( TF_Backup_Crypt::is_encrypted( $p ) ) {
			$pw = (string) TF_Settings::get_value( 'backup_migration', 'password', '' );
			return array( 'site' => '', 'wp' => '', 'php' => '', 'from' => 'Terra Firma', 'plugins' => 0, 'complete' => true, 'database' => true, 'media' => true, 'label' => '', 'encrypted' => true, 'unlocks' => '' !== $pw && TF_Backup_Crypt::available() && TF_Backup_Crypt::check_password( $p, $pw ) );
		}
		try {
			$a     = new TF_Archive( $p );
			$found = $a->locate( array( 'package.json' ) );
			$pkg   = empty( $found['package.json'] ) ? array() : (array) json_decode( $a->read( $found['package.json'] ), true );
			return array(
				'site'     => (string) ( $pkg['HomeURL'] ?? '' ),
				'wp'       => (string) ( $pkg['WordPress']['Version'] ?? '' ),
				'php'      => (string) ( $pkg['PHP']['Version'] ?? '' ),
				'from'     => self::source_name( $pkg ),
				'plugins'  => count( (array) ( $pkg['Plugins'] ?? array() ) ),
				'complete' => $a->complete(),
				'database' => empty( $pkg['NoDatabase'] ),
				'media'    => empty( $pkg['NoMedia'] ),
				'label'    => (string) ( $pkg['TerraFirma']['Label'] ?? '' ),
			);
		} catch ( Throwable $e ) {
			return null;
		}
	}
}

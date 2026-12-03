<?php
defined( 'ABSPATH' ) || exit;

/**
 * SQL backups of the WordPress database.
 * Files live in a randomly named, web-blocked folder inside uploads and are
 * only downloadable by administrators through admin-post.php.
 */
class TF_Mod_Database_Backup extends TF_Module {

	public $id       = 'database_backup';
	public $category = 'utilities';

	const HOOK = 'tf_scheduled_backup';
	const DIR  = 'tf_backup_dir';

	public function title() {
		return __( 'Database Backup', 'terra-firma' );
	}

	public function description() {
		return __( 'Make compressed SQL backups of your database on demand or on a schedule, and download them. Restore with phpMyAdmin, Adminer or <code>wp db import</code>. Files (themes, plugins, uploads) are not included — your host’s backups should cover those.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array(
				'key'     => 'schedule',
				'type'    => 'select',
				'label'   => __( 'Automatic backups', 'terra-firma' ),
				'options' => array(
					'off'    => __( 'Off', 'terra-firma' ),
					'daily'  => __( 'Daily', 'terra-firma' ),
					'weekly' => __( 'Weekly', 'terra-firma' ),
				),
				'default' => 'off',
			),
			array( 'key' => 'keep', 'type' => 'number', 'label' => __( 'Backups to keep', 'terra-firma' ), 'default' => 5, 'min' => 1, 'max' => 50 ),
			array(
				'key'     => 'scope',
				'type'    => 'select',
				'label'   => __( 'Tables', 'terra-firma' ),
				'options' => array(
					'prefix' => __( 'This site’s tables only (matching the table prefix)', 'terra-firma' ),
					'all'    => __( 'Every table in the database', 'terra-firma' ),
				),
				'default' => 'prefix',
			),
		);
	}

	public function init() {
		add_action( self::HOOK, array( $this, 'run_scheduled' ) );
		add_filter( 'cron_schedules', array( $this, 'schedules' ) );
		add_action( 'admin_init', array( $this, 'sync_schedule' ) );
		add_action( 'admin_post_tf_backup_now', array( $this, 'backup_now' ) );
		add_action( 'admin_post_tf_backup_download', array( $this, 'download' ) );
		add_action( 'admin_post_tf_backup_delete', array( $this, 'delete' ) );
		add_action( 'terra_firma_settings_notices', array( $this, 'notice' ) );
	}

	public function schedules( $s ) {
		if ( ! isset( $s['weekly'] ) ) {
			$s['weekly'] = array( 'interval' => WEEK_IN_SECONDS, 'display' => __( 'Once Weekly', 'terra-firma' ) );
		}
		return $s;
	}

	public function sync_schedule() {
		$want = (string) $this->get( 'schedule', 'off' );
		$next = wp_next_scheduled( self::HOOK );
		$have = $next ? wp_get_schedule( self::HOOK ) : 'off';
		if ( $want === $have ) {
			return;
		}
		wp_clear_scheduled_hook( self::HOOK );
		if ( 'off' !== $want ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, $want, self::HOOK );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Storage                                                             */
	/* ------------------------------------------------------------------ */

	private function dir() {
		$uploads = wp_upload_dir( null, false );
		$name    = (string) get_option( self::DIR, '' );
		if ( '' === $name ) {
			$name = 'tf-backups-' . wp_generate_password( 16, false );
			update_option( self::DIR, $name, false );
		}
		$dir = trailingslashit( $uploads['basedir'] ) . $name;
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		if ( ! is_dir( $dir ) ) {
			return $dir; // Not writable; create() reports the error.
		}
		// Block direct web access on Apache/LiteSpeed; random name covers Nginx.
		if ( ! file_exists( $dir . '/.htaccess' ) ) {
			file_put_contents( $dir . '/.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore
		}
		if ( ! file_exists( $dir . '/index.php' ) ) {
			file_put_contents( $dir . '/index.php', "<?php // Silence is golden.\n" ); // phpcs:ignore
		}
		return $dir;
	}

	private function list_backups() {
		$files = glob( $this->dir() . '/*.sql*' );
		$files = $files ? $files : array();
		usort(
			$files,
			function ( $a, $b ) {
				return filemtime( $b ) <=> filemtime( $a );
			}
		);
		return $files;
	}

	private function prune() {
		$keep = (int) $this->get( 'keep', 5 );
		foreach ( array_slice( $this->list_backups(), $keep ) as $f ) {
			wp_delete_file( $f );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Dump                                                                */
	/* ------------------------------------------------------------------ */

	/**
	 * @return string|WP_Error Path to the backup.
	 */
	public function create() {
		global $wpdb;
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		wp_raise_memory_limit( 'admin' );

		$gz   = function_exists( 'gzopen' );
		$file = $this->dir() . '/' . sanitize_file_name( DB_NAME ) . '-' . gmdate( 'Y-m-d-His' ) . '-' . wp_generate_password( 6, false ) . ( $gz ? '.sql.gz' : '.sql' );
		$fh   = $gz ? gzopen( $file, 'wb6' ) : fopen( $file, 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! $fh ) {
			return new WP_Error( 'tf_backup', __( 'Could not create the backup file. Check that the uploads folder is writable.', 'terra-firma' ) );
		}
		$write = function ( $s ) use ( $fh, $gz ) {
			return $gz ? gzwrite( $fh, $s ) : fwrite( $fh, $s ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		};

		$write( "-- Terra Firma database backup\n-- Site: " . home_url() . "\n-- Date: " . gmdate( 'c' ) . "\n-- Table prefix: {$wpdb->prefix}\n\n" );
		$write( "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n" );

		$tables = $wpdb->get_col( 'SHOW TABLES' ); // phpcs:ignore WordPress.DB
		if ( 'prefix' === $this->get( 'scope', 'prefix' ) ) {
			$tables = array_filter(
				$tables,
				function ( $t ) use ( $wpdb ) {
					return 0 === strpos( $t, $wpdb->prefix );
				}
			);
		}

		foreach ( $tables as $table ) {
			$t      = '`' . str_replace( '`', '``', $table ) . '`';
			$create = $wpdb->get_row( "SHOW CREATE TABLE {$t}", ARRAY_N ); // phpcs:ignore WordPress.DB
			if ( ! $create ) {
				continue;
			}
			$write( "DROP TABLE IF EXISTS {$t};\n" . $create[1] . ";\n\n" );

			$offset = 0;
			$chunk  = 500;
			do {
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} LIMIT %d OFFSET %d", $chunk, $offset ), ARRAY_A ); // phpcs:ignore WordPress.DB
				if ( $rows ) {
					$cols   = '`' . implode( '`,`', array_map( function ( $c ) { return str_replace( '`', '``', $c ); }, array_keys( $rows[0] ) ) ) . '`';
					$values = array();
					foreach ( $rows as $row ) {
						$vals = array();
						foreach ( $row as $v ) {
							if ( null === $v ) {
								$vals[] = 'NULL';
							} else {
								$vals[] = "'" . $wpdb->remove_placeholder_escape( $wpdb->_real_escape( $v ) ) . "'";
							}
						}
						$values[] = '(' . implode( ',', $vals ) . ')';
					}
					$write( "INSERT INTO {$t} ({$cols}) VALUES\n" . implode( ",\n", $values ) . ";\n" );
				}
				$offset += $chunk;
			} while ( $rows && count( $rows ) === $chunk );
			$write( "\n" );
		}

		$write( "SET FOREIGN_KEY_CHECKS=1;\n" );
		if ( $gz ) {
			gzclose( $fh );
		} else {
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		$this->prune();
		return $file;
	}

	public function run_scheduled() {
		$this->create();
	}

	/* ------------------------------------------------------------------ */
	/* UI                                                                  */
	/* ------------------------------------------------------------------ */

	public function card_extra() {
		if ( ! TF_Settings::is_enabled( $this->id ) ) {
			return;
		}
		$now = wp_nonce_url( admin_url( 'admin-post.php?action=tf_backup_now' ), 'tf_backup_now' );
		echo '<p><a class="button button-primary" href="' . esc_url( $now ) . '">' . esc_html__( 'Back up now', 'terra-firma' ) . '</a>';
		$next = wp_next_scheduled( self::HOOK );
		if ( $next ) {
			/* translators: %s: date */
			echo ' <span class="description">' . esc_html( sprintf( __( 'Next automatic backup: %s', 'terra-firma' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $next ) ) ) . '</span>';
		}
		echo '</p>';
		$files = $this->list_backups();
		if ( ! $files ) {
			echo '<p class="description">' . esc_html__( 'No backups yet.', 'terra-firma' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped"><tbody>';
		foreach ( $files as $f ) {
			$base = wp_basename( $f );
			$dl   = wp_nonce_url( admin_url( 'admin-post.php?action=tf_backup_download&file=' . rawurlencode( $base ) ), 'tf_backup_' . $base );
			$del  = wp_nonce_url( admin_url( 'admin-post.php?action=tf_backup_delete&file=' . rawurlencode( $base ) ), 'tf_backup_' . $base );
			echo '<tr><td>' . esc_html( wp_date( 'Y-m-d H:i', filemtime( $f ) ) ) . '</td><td>' . esc_html( size_format( filesize( $f ) ) ) . '</td><td style="text-align:right"><a href="' . esc_url( $dl ) . '">' . esc_html__( 'Download', 'terra-firma' ) . '</a> · <a href="' . esc_url( $del ) . '" class="button-link-delete" onclick="return confirm(' . esc_attr( wp_json_encode( __( 'Delete this backup?', 'terra-firma' ) ) ) . ')">' . esc_html__( 'Delete', 'terra-firma' ) . '</a></td></tr>';
		}
		echo '</tbody></table>';
	}

	private function resolve( $nonce_required = true ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ) );
		}
		$base = isset( $_GET['file'] ) ? sanitize_file_name( wp_unslash( $_GET['file'] ) ) : '';
		check_admin_referer( 'tf_backup_' . $base );
		$path = $this->dir() . '/' . $base;
		if ( '' === $base || ! preg_match( '/\.sql(\.gz)?$/', $base ) || ! is_file( $path ) ) {
			wp_die( esc_html__( 'Backup not found.', 'terra-firma' ) );
		}
		return $path;
	}

	private function back( $msg ) {
		wp_safe_redirect( add_query_arg( 'tf_backup', $msg, admin_url( 'admin.php?page=terra-firma-modules#module-database_backup' ) ) );
		exit;
	}

	public function backup_now() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ) );
		}
		check_admin_referer( 'tf_backup_now' );
		$res = $this->create();
		$this->back( is_wp_error( $res ) ? 'failed' : 'done' );
	}

	public function download() {
		$path = $this->resolve();
		nocache_headers();
		header( 'Content-Type: application/octet-stream' );
		header( 'Content-Disposition: attachment; filename="' . wp_basename( $path ) . '"' );
		header( 'Content-Length: ' . filesize( $path ) );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	public function delete() {
		wp_delete_file( $this->resolve() );
		$this->back( 'deleted' );
	}

	public function notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$m   = isset( $_GET['tf_backup'] ) ? sanitize_key( wp_unslash( $_GET['tf_backup'] ) ) : '';
		$map = array(
			'done'    => array( 'success', __( 'Backup created.', 'terra-firma' ) ),
			'deleted' => array( 'success', __( 'Backup deleted.', 'terra-firma' ) ),
			'failed'  => array( 'error', __( 'Backup failed. Check that the uploads folder is writable.', 'terra-firma' ) ),
		);
		if ( isset( $map[ $m ] ) ) {
			printf( '<div class="notice notice-%1$s is-dismissible tf-keep"><p>%2$s</p></div>', esc_attr( $map[ $m ][0] ), esc_html( $map[ $m ][1] ) );
		}
	}
}

return new TF_Mod_Database_Backup();

<?php
/**
 * Email log: one row per email WordPress sends, in its own table so a busy
 * site's tens of thousands of emails never weigh on wp_options.
 *
 * Emails sent through a Terra Firma mailer are logged by TF_Mail itself (with
 * the mailer, failover and exact error). Emails WordPress sends on its own
 * (no mailer chosen) are caught through wp_mail_succeeded / wp_mail_failed.
 */

defined( 'ABSPATH' ) || exit;

class TF_Mail_Log {

	const DB_VERSION = 1;
	const DB_OPTION  = 'tf_mail_log_db';
	const CRON       = 'tf_mail_log_prune';
	const MAX_BODY   = 262144; // 256 KB of content per email is plenty.

	/** wp_mail() arguments of the email being sent right now. */
	private static $current = null;
	/** Set while TF_Mail logs an email itself, so the generic hooks skip it. */
	public static $handled = false;
	/** Log id being resent, recorded on the new row. */
	public static $resending = 0;
	/** Set by callers that know better than the backtrace (the test tool). */
	public static $source = '';

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'maybe_install' ) );
		add_action( self::CRON, array( __CLASS__, 'prune' ) );
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
		if ( ! self::enabled() ) {
			return;
		}
		add_filter( 'wp_mail', array( __CLASS__, 'remember' ), 999 );
		add_action( 'wp_mail_succeeded', array( __CLASS__, 'on_sent' ) );
		add_action( 'wp_mail_failed', array( __CLASS__, 'on_failed' ) );
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( self::CRON );
	}

	public static function enabled() {
		return TF_Settings::is_enabled( 'email_smtp' ) && (bool) TF_Settings::get_value( 'email_smtp', 'log', true );
	}

	private static function keep_content( $headers = '' ) {
		// Emails carrying one-time codes are never stored: anyone who can read the
		// log would otherwise be able to read the code.
		$h = is_array( $headers ) ? implode( "\n", $headers ) : (string) $headers;
		if ( false !== stripos( $h, 'X-TF-Sensitive' ) ) {
			return false;
		}
		return (bool) TF_Settings::get_value( 'email_smtp', 'log_content', true );
	}

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'tf_mail_log';
	}

	/* ------------------------------------------------------------------ */
	/* Table                                                               */
	/* ------------------------------------------------------------------ */

	public static function maybe_install() {
		if ( (int) get_option( self::DB_OPTION, 0 ) >= self::DB_VERSION ) {
			return;
		}
		self::install();
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$t       = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$t} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created datetime NOT NULL,
			status varchar(10) NOT NULL DEFAULT 'sent',
			to_email text NOT NULL,
			from_email varchar(255) NOT NULL DEFAULT '',
			from_name varchar(255) NOT NULL DEFAULT '',
			subject text NOT NULL,
			body longtext NOT NULL,
			content_type varchar(40) NOT NULL DEFAULT '',
			headers text NOT NULL,
			attachments smallint(5) unsigned NOT NULL DEFAULT 0,
			via varchar(40) NOT NULL DEFAULT '',
			failover tinyint(1) NOT NULL DEFAULT 0,
			error text NOT NULL,
			source varchar(190) NOT NULL DEFAULT '',
			resent_of bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY created (created),
			KEY status (status)
			) {$charset};"
		);
		update_option( self::DB_OPTION, self::DB_VERSION, false );
		self::import_old_log();
	}

	/** Before 0.9.9 the last 50 sends lived in an option: move them over. */
	private static function import_old_log() {
		$old = get_option( 'tf_mail_log', null );
		if ( ! is_array( $old ) ) {
			return;
		}
		foreach ( $old as $r ) {
			self::insert(
				array(
					'created'  => gmdate( 'Y-m-d H:i:s', (int) ( $r['t'] ?? time() ) ),
					'status'   => ! empty( $r['ok'] ) ? 'sent' : 'failed',
					'to_email' => (string) ( $r['to'] ?? '' ),
					'subject'  => (string) ( $r['subject'] ?? '' ),
					'via'      => (string) ( $r['via'] ?? '' ),
					'failover' => ! empty( $r['failover'] ) ? 1 : 0,
					'error'    => (string) ( $r['error'] ?? '' ),
				)
			);
		}
		delete_option( 'tf_mail_log' );
	}

	public static function table_exists() {
		global $wpdb;
		static $yes = false;
		if ( ! $yes ) {
			// Only "yes" is remembered: the table may be created later in this request.
			$yes = (int) get_option( self::DB_OPTION, 0 ) >= self::DB_VERSION
				|| self::table() === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( self::table() ) ) ); // phpcs:ignore
		}
		return $yes;
	}

	/* ------------------------------------------------------------------ */
	/* Writing                                                             */
	/* ------------------------------------------------------------------ */

	private static function insert( $row ) {
		global $wpdb;
		if ( ! self::table_exists() ) {
			self::install();
		}
		$row = array_merge(
			array(
				'created'      => gmdate( 'Y-m-d H:i:s' ),
				'status'       => 'sent',
				'to_email'     => '',
				'from_email'   => '',
				'from_name'    => '',
				'subject'      => '',
				'body'         => '',
				'content_type' => '',
				'headers'      => '',
				'attachments'  => 0,
				'via'          => '',
				'failover'     => 0,
				'error'        => '',
				'source'       => '',
				'resent_of'    => 0,
			),
			$row
		);
		$wpdb->insert( self::table(), $row ); // phpcs:ignore
		return (int) $wpdb->insert_id;
	}

	/** Logged by TF_Mail for emails it sent itself. */
	public static function add_from_message( $msg, $via, $ok, $error, $failover ) {
		if ( ! self::enabled() ) {
			return 0;
		}
		self::$handled = true;
		$to = array();
		foreach ( (array) $msg['to'] as $a ) {
			$to[] = $a['email'];
		}
		$headers = $msg['headers_raw'];
		$headers = is_array( $headers ) ? implode( "\n", $headers ) : (string) $headers;
		return self::insert(
			array(
				'status'       => $ok ? 'sent' : 'failed',
				'to_email'     => implode( ', ', $to ? $to : array( is_array( $msg['to_raw'] ) ? implode( ', ', $msg['to_raw'] ) : (string) $msg['to_raw'] ) ),
				'from_email'   => (string) $msg['from_email'],
				'from_name'    => (string) $msg['from_name'],
				'subject'      => (string) $msg['subject'],
				'body'         => self::keep_content( $headers ) ? substr( (string) $msg['body'], 0, self::MAX_BODY ) : '',
				'content_type' => (string) $msg['content_type'],
				'headers'      => self::keep_content( $headers ) ? substr( $headers, 0, 8000 ) : '',
				'attachments'  => count( (array) $msg['attachments'] ),
				'via'          => (string) $via,
				'failover'     => $failover ? 1 : 0,
				'error'        => substr( (string) $error, 0, 2000 ),
				'source'       => '' !== self::$source ? self::$source : self::source(),
				'resent_of'    => (int) self::$resending,
			)
		);
	}

	/** Remember the arguments of the email WordPress is about to send. */
	public static function remember( $atts ) {
		self::$current = $atts;
		self::$handled = false;
		return $atts;
	}

	public static function on_sent( $data ) {
		self::from_wp( (array) $data, true, '' );
	}

	public static function on_failed( $error ) {
		$data = is_wp_error( $error ) ? (array) $error->get_error_data() : array();
		self::from_wp( $data, false, is_wp_error( $error ) ? $error->get_error_message() : '' );
	}

	/** An email WordPress (or another mail plugin) sent without Terra Firma's mailer. */
	private static function from_wp( $data, $ok, $error ) {
		if ( self::$handled ) {
			self::$handled = false;
			return; // TF_Mail already logged it, with more detail.
		}
		$atts    = self::$current ? self::$current : $data;
		$to      = $atts['to'] ?? ( $data['to'] ?? '' );
		$headers = $atts['headers'] ?? '';
		$lines   = is_array( $headers ) ? $headers : explode( "\n", str_replace( "\r\n", "\n", (string) $headers ) );
		$from    = '';
		$ctype   = '';
		foreach ( $lines as $line ) {
			if ( preg_match( '/^\s*from\s*:\s*(.+)$/i', (string) $line, $m ) ) {
				$from = trim( $m[1] );
			} elseif ( preg_match( '/^\s*content-type\s*:\s*([^;]+)/i', (string) $line, $m ) ) {
				$ctype = trim( $m[1] );
			}
		}
		$addr = $from ? TF_Mail::addr( $from ) : array( 'email' => '', 'name' => '' );
		if ( '' === $addr['email'] ) {
			$addr['email'] = (string) apply_filters( 'wp_mail_from', 'wordpress@' . preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( network_home_url(), PHP_URL_HOST ) ) ) );
		}
		$attach = $atts['attachments'] ?? array();
		$attach = is_array( $attach ) ? $attach : array_filter( explode( "\n", (string) $attach ) );
		self::insert(
			array(
				'status'       => $ok ? 'sent' : 'failed',
				'to_email'     => is_array( $to ) ? implode( ', ', $to ) : (string) $to,
				'from_email'   => (string) $addr['email'],
				'from_name'    => (string) ( $addr['name'] ? $addr['name'] : apply_filters( 'wp_mail_from_name', 'WordPress' ) ),
				'subject'      => (string) ( $atts['subject'] ?? '' ),
				'body'         => self::keep_content( $lines ) ? substr( (string) ( $atts['message'] ?? '' ), 0, self::MAX_BODY ) : '',
				'content_type' => $ctype ? $ctype : (string) apply_filters( 'wp_mail_content_type', 'text/plain' ),
				'headers'      => self::keep_content( $lines ) ? substr( implode( "\n", array_map( 'strval', $lines ) ), 0, 8000 ) : '',
				'attachments'  => count( $attach ),
				'via'          => 'wordpress',
				'error'        => substr( (string) $error, 0, 2000 ),
				'source'       => '' !== self::$source ? self::$source : self::source(),
				'resent_of'    => (int) self::$resending,
			)
		);
		self::$current = null;
	}

	/** Which plugin, theme or part of WordPress called wp_mail(). */
	public static function source() {
		$trace   = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 40 ); // phpcs:ignore
		$plugins = wp_normalize_path( WP_PLUGIN_DIR ) . '/';
		$mu      = defined( 'WPMU_PLUGIN_DIR' ) ? wp_normalize_path( WPMU_PLUGIN_DIR ) . '/' : '';
		$themes  = wp_normalize_path( get_theme_root() ) . '/';
		$seen    = false;
		foreach ( $trace as $f ) {
			// Start at the wp_mail() call: its frame's file is the code that called it.
			if ( ! $seen && isset( $f['function'] ) && 'wp_mail' === $f['function'] ) {
				$seen = true;
			}
			if ( ! $seen || empty( $f['file'] ) ) {
				continue;
			}
			$file = wp_normalize_path( $f['file'] );
			if ( 0 === strpos( $file, $plugins ) ) {
				$slug = strtok( substr( $file, strlen( $plugins ) ), '/' );
				if ( 'terra-firma' === $slug && self::$resending ) {
					return __( 'Terra Firma (resend)', 'terra-firma' );
				}
				return self::plugin_name( $slug );
			}
			if ( $mu && 0 === strpos( $file, $mu ) ) {
				return __( 'Must-use plugin', 'terra-firma' ) . ': ' . basename( $file, '.php' );
			}
			if ( 0 === strpos( $file, $themes ) ) {
				$slug  = strtok( substr( $file, strlen( $themes ) ), '/' );
				$theme = wp_get_theme( $slug );
				return __( 'Theme', 'terra-firma' ) . ': ' . ( $theme->exists() ? $theme->get( 'Name' ) : $slug );
			}
		}
		return 'WordPress';
	}

	private static function plugin_name( $slug ) {
		static $names = null;
		if ( null === $names ) {
			$names = array();
			if ( ! function_exists( 'get_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			foreach ( get_plugins() as $file => $p ) {
				$names[ dirname( $file ) ] = $p['Name'];
			}
		}
		return isset( $names[ $slug ] ) ? $names[ $slug ] : $slug;
	}

	/* ------------------------------------------------------------------ */
	/* Reading                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * @param array $a status (sent|failed|''), search, from (Y-m-d), to (Y-m-d), page, per_page, orderby (created|subject), order.
	 * @return array( 'items' => rows, 'total' => int )
	 */
	public static function query( $a = array() ) {
		global $wpdb;
		if ( ! self::table_exists() ) {
			return array( 'items' => array(), 'total' => 0 );
		}
		list( $where, $args ) = self::where( $a );
		$t        = self::table();
		$per      = max( 1, min( 500, (int) ( $a['per_page'] ?? 20 ) ) );
		$page     = max( 1, (int) ( $a['page'] ?? 1 ) );
		$orderby  = in_array( $a['orderby'] ?? '', array( 'subject', 'created' ), true ) ? $a['orderby'] : 'created';
		$order    = 'asc' === strtolower( (string) ( $a['order'] ?? '' ) ) ? 'ASC' : 'DESC';
		$cols     = ! empty( $a['with_body'] ) ? '*' : 'id, created, status, to_email, from_email, from_name, subject, content_type, attachments, via, failover, error, source, resent_of';
		$total    = (int) $wpdb->get_var( $args ? $wpdb->prepare( "SELECT COUNT(*) FROM {$t} {$where}", $args ) : "SELECT COUNT(*) FROM {$t} {$where}" ); // phpcs:ignore
		$sql      = "SELECT {$cols} FROM {$t} {$where} ORDER BY {$orderby} {$order}, id {$order} LIMIT %d OFFSET %d";
		$items    = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $args, array( $per, ( $page - 1 ) * $per ) ) ), ARRAY_A ); // phpcs:ignore
		return array( 'items' => (array) $items, 'total' => $total );
	}

	private static function where( $a ) {
		global $wpdb;
		$w    = array();
		$args = array();
		if ( in_array( $a['status'] ?? '', array( 'sent', 'failed' ), true ) ) {
			$w[]    = 'status = %s';
			$args[] = $a['status'];
		}
		$s = trim( (string) ( $a['search'] ?? '' ) );
		if ( '' !== $s ) {
			$like   = '%' . $wpdb->esc_like( $s ) . '%';
			$field  = $a['search_in'] ?? 'all';
			$map    = array( 'to' => array( 'to_email' ), 'from' => array( 'from_email', 'from_name' ), 'subject' => array( 'subject' ), 'all' => array( 'to_email', 'from_email', 'subject' ) );
			$parts  = array();
			foreach ( $map[ $field ] ?? $map['all'] as $col ) {
				$parts[] = "{$col} LIKE %s";
				$args[]  = $like;
			}
			$w[] = '(' . implode( ' OR ', $parts ) . ')';
		}
		foreach ( array( 'from' => '>=', 'to' => '<' ) as $k => $op ) {
			$d = (string) ( $a[ $k ] ?? '' );
			if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) ) {
				// Dates are in the site's time zone; rows are stored in UTC.
				$local  = 'to' === $k ? gmdate( 'Y-m-d', strtotime( $d . ' +1 day' ) ) : $d;
				$w[]    = "created {$op} %s";
				$args[] = get_gmt_from_date( $local . ' 00:00:00' );
			}
		}
		return array( $w ? 'WHERE ' . implode( ' AND ', $w ) : '', $args );
	}

	public static function counts() {
		global $wpdb;
		$out = array( 'all' => 0, 'sent' => 0, 'failed' => 0 );
		if ( ! self::table_exists() ) {
			return $out;
		}
		$t = self::table();
		foreach ( (array) $wpdb->get_results( "SELECT status, COUNT(*) n FROM {$t} GROUP BY status", ARRAY_A ) as $r ) { // phpcs:ignore
			$out[ $r['status'] ] = (int) $r['n'];
			$out['all']         += (int) $r['n'];
		}
		return $out;
	}

	public static function get( $id ) {
		global $wpdb;
		if ( ! self::table_exists() ) {
			return null;
		}
		$t = self::table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", (int) $id ), ARRAY_A ); // phpcs:ignore
	}

	public static function delete( $ids ) {
		global $wpdb;
		$ids = array_filter( array_map( 'absint', (array) $ids ) );
		if ( ! $ids || ! self::table_exists() ) {
			return 0;
		}
		$t = self::table();
		return (int) $wpdb->query( "DELETE FROM {$t} WHERE id IN (" . implode( ',', $ids ) . ')' ); // phpcs:ignore
	}

	public static function delete_all() {
		global $wpdb;
		if ( self::table_exists() ) {
			$wpdb->query( 'TRUNCATE TABLE ' . self::table() ); // phpcs:ignore
		}
	}

	/** Daily: drop rows older than the retention setting. */
	public static function prune() {
		global $wpdb;
		$days = (int) TF_Settings::get_value( 'email_smtp', 'log_days', 90 );
		if ( $days <= 0 || ! self::table_exists() ) {
			return;
		}
		$t = self::table();
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE created < %s", gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) ); // phpcs:ignore
	}

	/* ------------------------------------------------------------------ */
	/* Resend                                                              */
	/* ------------------------------------------------------------------ */

	/** @return true|WP_Error */
	public static function resend( $id ) {
		$r = self::get( $id );
		if ( ! $r ) {
			return new WP_Error( 'tf_mail', __( 'That email isn’t in the log any more.', 'terra-firma' ) );
		}
		if ( '' === $r['body'] && '' === $r['headers'] ) {
			return new WP_Error( 'tf_mail', __( 'Its content wasn’t saved, so it can’t be sent again. Turn on “Save email content” to resend future emails.', 'terra-firma' ) );
		}
		$headers = array_values( array_filter( explode( "\n", (string) $r['headers'] ) ) );
		if ( ! preg_grep( '/^\s*content-type\s*:/i', $headers ) && $r['content_type'] ) {
			$headers[] = 'Content-Type: ' . $r['content_type'] . '; charset=UTF-8';
		}
		$err  = '';
		$fail = function ( $e ) use ( &$err ) {
			$err = $e->get_error_message();
		};
		add_action( 'wp_mail_failed', $fail );
		self::$resending = (int) $r['id'];
		$ok              = wp_mail( $r['to_email'], $r['subject'], $r['body'], $headers );
		self::$resending = 0;
		remove_action( 'wp_mail_failed', $fail );
		return $ok ? true : new WP_Error( 'tf_mail', $err ? $err : __( 'Sending failed.', 'terra-firma' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Export                                                              */
	/* ------------------------------------------------------------------ */

	/** Stream matching rows as CSV (no email content: it can be large and private). */
	public static function export_csv( $a ) {
		$a['per_page'] = 500;
		$name          = 'email-log-' . preg_replace( '/[^a-z0-9.-]/', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) . '-' . gmdate( 'Y-m-d' ) . '.csv';
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" ); // Excel reads UTF-8 with a BOM.
		fputcsv( $out, array( 'Date (site time)', 'Status', 'Subject', 'To', 'From', 'From name', 'Source', 'Mailer', 'Failover', 'Attachments', 'Error' ) );
		$page = 1;
		do {
			$a['page'] = $page++;
			$res       = self::query( $a );
			foreach ( $res['items'] as $r ) {
				$row = array( get_date_from_gmt( $r['created'], 'Y-m-d H:i:s' ), $r['status'], $r['subject'], $r['to_email'], $r['from_email'], $r['from_name'], $r['source'], TF_Mail::name( $r['via'] ), $r['failover'] ? 'yes' : '', (int) $r['attachments'], $r['error'] );
				// Stop spreadsheet apps running a cell as a formula.
				$row = array_map( function ( $v ) { return preg_match( '/^[=+\-@\t\r]/', (string) $v ) ? "'" . $v : $v; }, $row );
				fputcsv( $out, $row );
			}
		} while ( count( $res['items'] ) === 500 );
		fclose( $out );
	}
}

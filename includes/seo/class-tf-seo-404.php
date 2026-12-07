<?php
/**
 * 404 log: one row per missing URL with a hit count, first and last time
 * seen and the last referrer.
 */

defined( 'ABSPATH' ) || exit;

class TF_SEO_404 {

	const DB_OPTION  = 'tf_404_db';
	const DB_VERSION = 1;
	const MAX_ROWS   = 5000;

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'tf_404_log';
	}

	public static function maybe_install() {
		if ( (int) get_option( self::DB_OPTION, 0 ) >= self::DB_VERSION ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$t = self::table();
		dbDelta(
			"CREATE TABLE {$t} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			url_hash char(32) NOT NULL,
			url varchar(2000) NOT NULL,
			hits int(10) unsigned NOT NULL DEFAULT 1,
			first_seen datetime NOT NULL,
			last_seen datetime NOT NULL,
			referrer varchar(2000) NOT NULL DEFAULT '',
			agent varchar(255) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			UNIQUE KEY url_hash (url_hash),
			KEY last_seen (last_seen),
			KEY hits (hits)
			) {$wpdb->get_charset_collate()};"
		);
		update_option( self::DB_OPTION, self::DB_VERSION, false );
	}

	/** Record a hit. */
	public static function log( $url, $referrer = '', $agent = '' ) {
		global $wpdb;
		$url  = mb_substr( $url, 0, 2000 );
		$now  = current_time( 'mysql', true );
		$hash = md5( $url );
		$t    = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$t} (url_hash, url, hits, first_seen, last_seen, referrer, agent) VALUES (%s, %s, 1, %s, %s, %s, %s)
				ON DUPLICATE KEY UPDATE hits = hits + 1, last_seen = VALUES(last_seen), referrer = IF(VALUES(referrer) <> '', VALUES(referrer), referrer), agent = VALUES(agent)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$hash,
				$url,
				$now,
				$now,
				mb_substr( $referrer, 0, 2000 ),
				mb_substr( $agent, 0, 255 )
			)
		);
	}

	/**
	 * @param array $args orderby (hits|last_seen), search, limit, offset.
	 * @return array{total:int,rows:array}
	 */
	public static function rows( $args = array() ) {
		global $wpdb;
		$a     = wp_parse_args( $args, array( 'orderby' => 'last_seen', 'search' => '', 'limit' => 50, 'offset' => 0 ) );
		$order = 'hits' === $a['orderby'] ? 'hits DESC, last_seen DESC' : 'last_seen DESC';
		$t     = self::table();
		$where = '1=1';
		$vals  = array();
		if ( '' !== (string) $a['search'] ) {
			$where .= ' AND url LIKE %s';
			$vals[] = '%' . $wpdb->esc_like( (string) $a['search'] ) . '%';
		}
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$total = (int) ( $vals ? $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE {$where}", $vals ) ) : $wpdb->get_var( "SELECT COUNT(*) FROM {$t}" ) );
		$sql   = "SELECT id, url, hits, first_seen, last_seen, referrer, agent FROM {$t} WHERE {$where} ORDER BY {$order} LIMIT %d OFFSET %d";
		$rows  = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $vals, array( (int) $a['limit'], (int) $a['offset'] ) ) ), ARRAY_A );
		// phpcs:enable
		return array( 'total' => $total, 'rows' => (array) $rows );
	}

	public static function delete( $ids ) {
		global $wpdb;
		$ids = array_filter( array_map( 'absint', (array) $ids ) );
		if ( ! $ids ) {
			return 0;
		}
		$t = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		return (int) $wpdb->query( "DELETE FROM {$t} WHERE id IN (" . implode( ',', $ids ) . ')' );
	}

	public static function delete_url( $url ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (int) $wpdb->delete( self::table(), array( 'url_hash' => md5( $url ) ) );
	}

	public static function clear() {
		global $wpdb;
		$t = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "TRUNCATE TABLE {$t}" );
	}

	public static function get_row( $id ) {
		global $wpdb;
		$t = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ), ARRAY_A );
	}

	/** Drop rows not seen for $days, and keep the table under MAX_ROWS. */
	public static function prune( $days ) {
		global $wpdb;
		$t = self::table();
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		if ( $days > 0 ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE last_seen < %s", gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) );
		}
		$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t}" );
		if ( $count > self::MAX_ROWS ) {
			$cut = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} ORDER BY last_seen DESC LIMIT 1 OFFSET %d", self::MAX_ROWS ) );
			$min = $wpdb->get_var( $wpdb->prepare( "SELECT last_seen FROM {$t} WHERE id = %d", $cut ) );
			if ( $min ) {
				$wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE last_seen <= %s", $min ) );
			}
		}
		// phpcs:enable
	}

	/** Totals for the dashboard. */
	public static function stats() {
		global $wpdb;
		$t = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$r = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS urls, COALESCE(SUM(hits),0) AS hits, SUM(last_seen >= %s) AS recent FROM {$t}", gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ) ), ARRAY_A );
		return array( 'urls' => (int) ( $r['urls'] ?? 0 ), 'hits' => (int) ( $r['hits'] ?? 0 ), 'recent' => (int) ( $r['recent'] ?? 0 ) );
	}

	/**
	 * Best guess at where a missing URL should go: a published post whose slug
	 * matches the last part of the path.
	 */
	public static function suggest( $url ) {
		$path = trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );
		$slug = sanitize_title( basename( $path ) );
		if ( '' === $slug ) {
			return '';
		}
		$q = get_posts( array( 'name' => $slug, 'post_type' => array_keys( TF_SEO::post_types() ), 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids' ) );
		if ( ! $q ) {
			$q = get_posts( array( 's' => str_replace( '-', ' ', $slug ), 'post_type' => array_keys( TF_SEO::post_types() ), 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids' ) );
		}
		return $q ? (string) wp_make_link_relative( get_permalink( $q[0] ) ) : '';
	}

	/** Add a rule to the Redirect Manager (switching it on) and forget the 404. */
	public static function redirect( $from, $to, $code = '301' ) {
		$from = '/' . ltrim( (string) wp_parse_url( $from, PHP_URL_PATH ), '/' );
		$to   = trim( (string) $to );
		if ( '' === $to || $from === $to ) {
			return new WP_Error( 'tf_404_target', __( 'Choose where the redirect should go.', 'terra-firma' ) );
		}
		$rules = (array) TF_Settings::get_value( 'redirect_manager', 'rules', array() );
		foreach ( $rules as $r ) {
			if ( isset( $r['from'] ) && untrailingslashit( strtolower( $r['from'] ) ) === untrailingslashit( strtolower( $from ) ) ) {
				return new WP_Error( 'tf_404_exists', __( 'A redirect for this address already exists in the Redirect Manager.', 'terra-firma' ) );
			}
		}
		$rules[] = array( 'from' => $from, 'to' => $to, 'code' => in_array( (string) $code, array( '301', '302', '307', '410' ), true ) ? (string) $code : '301', 'enabled' => '1' );
		/* translators: %s: path */
		TF_History::$context = sprintf( __( 'Redirected a missing page (%s) from the 404 log', 'terra-firma' ), $from );
		TF_Settings::save_module( 'redirect_manager', array( 'rules' => $rules, 'ignore_case' => TF_Settings::get_value( 'redirect_manager', 'ignore_case', true ) ), true );
		self::delete_url( $from );
		return true;
	}
}

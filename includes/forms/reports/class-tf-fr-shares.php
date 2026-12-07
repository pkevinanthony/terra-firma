<?php
defined( 'ABSPATH' ) || exit;

/**
 * Public read-only share links.
 *
 * A share is a frozen copy of a view (columns, filters, sort) reachable at a
 * long random URL without signing in. It can optionally show the same summary
 * charts as the dashboard, worked out from the link's own filters. Its 50 / 100 / all setting is the page
 * size visitors start with; they can page through every matching entry and
 * switch page size themselves. Tokens are 48 random characters (288 bits), so
 * links can't be guessed; they can expire and be turned off at any time.
 *
 * Public URLs never touch the REST API, so security plugins that block REST
 * for logged-out visitors don't break them:
 *
 *   /live-report/{token}/                 the page (first page embedded)
 *   /live-report/{token}/?json=1&page=2   a page of data (also per, q, sort, dir)
 *   /live-report/{token}/?pulse=1         cheap "anything changed?" check
 *   /live-report/{token}/?sheet=1&after=N entries newer than N, for Google Sheets
 *   /live-report/{token}/?download=csv    CSV, if the link allows it
 */
class TF_FR_Shares {

	const QUERY_VAR       = 'tf_fr_share';
	const REWRITE_VERSION = '1';
	const PAGE_SIZES      = array( 50, 100, 0 ); // 0 = all on one page.
	const EXPIRY_DAYS     = array( 0, 1, 7, 30, 90 );

	public static function init() {
		add_action( 'init', array( __CLASS__, 'rewrite' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'parse_request', array( __CLASS__, 'maybe_serve' ), 1 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function slug() {
		return trim( (string) apply_filters( 'tf_fr_share_slug', TF_FR::opt( 'share_slug', 'live-report' ) ), '/' );
	}

	/** Most rows shown on one "All" page. */
	public static function max_rows() {
		return max( 1, (int) apply_filters( 'tf_fr_share_max_rows', (int) TF_FR::opt( 'share_max_rows', 5000 ) ) );
	}

	/** Most rows sent to Google Sheets or a CSV download. */
	public static function max_export_rows() {
		return max( 1, (int) apply_filters( 'tf_fr_share_max_export_rows', (int) TF_FR::opt( 'share_max_export', 20000 ) ) );
	}

	/* ---------- Routing ---------- */

	public static function rewrite() {
		add_rewrite_rule( '^' . preg_quote( self::slug(), '/' ) . '/([A-Za-z0-9_-]{40,64})/?$', 'index.php?' . self::QUERY_VAR . '=$matches[1]', 'top' );
		if ( get_option( 'tf_fr_rewrite_version' ) !== self::REWRITE_VERSION . '|' . self::slug() ) {
			flush_rewrite_rules( false );
			update_option( 'tf_fr_rewrite_version', self::REWRITE_VERSION . '|' . self::slug(), false );
		}
	}

	public static function query_vars( $vars ) {
		$vars[] = self::QUERY_VAR;
		return $vars;
	}

	public static function url( $token ) {
		if ( get_option( 'permalink_structure' ) ) {
			return home_url( user_trailingslashit( self::slug() . '/' . $token ) );
		}
		return add_query_arg( self::QUERY_VAR, $token, home_url( '/' ) );
	}

	public static function sheet_url( $token ) {
		return add_query_arg( 'sheet', '1', self::url( $token ) );
	}

	/* ---------- Model ---------- */

	public static function new_token() {
		// 36 random bytes -> 48 URL-safe characters.
		return rtrim( strtr( base64_encode( random_bytes( 36 ) ), '+/', '-_' ), '=' );
	}

	public static function create( $form_id, $user_id, $args ) {
		global $wpdb;
		$limit  = isset( $args['limit'] ) && in_array( (int) $args['limit'], self::PAGE_SIZES, true ) ? (int) $args['limit'] : 100;
		$days   = isset( $args['expires_days'] ) && in_array( (int) $args['expires_days'], self::EXPIRY_DAYS, true ) ? (int) $args['expires_days'] : 0;
		$name   = sanitize_text_field( isset( $args['name'] ) ? (string) $args['name'] : '' );
		$name   = '' === $name ? __( 'Shared report', 'terra-firma' ) : ( function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 120 ) : substr( $name, 0, 120 ) );
		$config = TF_FR_Views::sanitize_config( isset( $args['config'] ) ? $args['config'] : array() );

		$wpdb->insert( TF_FR_Installer::table( 'shares' ), array(
			'token'          => self::new_token(),
			'form_id'        => (int) $form_id,
			'user_id'        => (int) $user_id,
			'name'           => $name,
			'config'         => wp_json_encode( $config ),
			'row_limit'      => $limit,
			'allow_download' => ! empty( $args['allow_download'] ) ? 1 : 0,
			'show_logo'      => ! isset( $args['show_logo'] ) || ! empty( $args['show_logo'] ) ? 1 : 0,
			'show_charts'    => ! isset( $args['show_charts'] ) || ! empty( $args['show_charts'] ) ? 1 : 0,
			'expires_at'     => $days ? gmdate( 'Y-m-d H:i:s', time() + $days * DAY_IN_SECONDS ) : null,
			'views'          => 0,
			'created_at'     => current_time( 'mysql', true ),
		) );
		return self::get( $wpdb->insert_id );
	}

	public static function get( $id ) {
		global $wpdb;
		$t = TF_FR_Installer::table( 'shares' );
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore
	}

	public static function get_by_token( $token ) {
		global $wpdb;
		if ( ! is_string( $token ) || ! preg_match( '/^[A-Za-z0-9_-]{40,64}$/', $token ) ) {
			return null;
		}
		$t   = TF_FR_Installer::table( 'shares' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE token = %s", $token ), ARRAY_A ); // phpcs:ignore
		// Compare in constant time so response timing says nothing about near-misses.
		return ( $row && hash_equals( $row['token'], $token ) ) ? $row : null;
	}

	public static function list_for_form( $form_id, $user_id, $all_users ) {
		global $wpdb;
		$t   = TF_FR_Installer::table( 'shares' );
		$sql = $all_users
			? $wpdb->prepare( "SELECT * FROM {$t} WHERE form_id = %d ORDER BY id DESC", $form_id )
			: $wpdb->prepare( "SELECT * FROM {$t} WHERE form_id = %d AND user_id = %d ORDER BY id DESC", $form_id, $user_id );
		return $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore
	}

	/** Change a share's name, config or download setting (used by the report hub). */
	public static function update( $id, $fields ) {
		global $wpdb;
		$data = array();
		if ( isset( $fields['name'] ) ) {
			$data['name'] = function_exists( 'mb_substr' ) ? mb_substr( sanitize_text_field( $fields['name'] ), 0, 120 ) : substr( sanitize_text_field( $fields['name'] ), 0, 120 );
		}
		if ( isset( $fields['config'] ) ) {
			$data['config'] = wp_json_encode( TF_FR_Views::sanitize_config( $fields['config'] ) );
		}
		if ( isset( $fields['allow_download'] ) ) {
			$data['allow_download'] = $fields['allow_download'] ? 1 : 0;
		}
		if ( ! $data ) {
			return false;
		}
		return false !== $wpdb->update( TF_FR_Installer::table( 'shares' ), $data, array( 'id' => (int) $id ) );
	}

	public static function delete( $id ) {
		global $wpdb;
		return (bool) $wpdb->delete( TF_FR_Installer::table( 'shares' ), array( 'id' => (int) $id ), array( '%d' ) );
	}

	public static function is_live( $share ) {
		return $share && ( empty( $share['expires_at'] ) || strtotime( $share['expires_at'] . ' UTC' ) > time() );
	}

	protected static function record_view( $share ) {
		global $wpdb;
		$t = TF_FR_Installer::table( 'shares' );
		$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET views = views + 1, last_viewed_at = %s WHERE id = %d", current_time( 'mysql', true ), $share['id'] ) ); // phpcs:ignore
	}

	/**
	 * What the dashboard shows about a link.
	 */
	public static function shape( $s ) {
		$config = json_decode( (string) $s['config'], true );
		return array(
			'id'             => (int) $s['id'],
			'name'           => $s['name'],
			'url'            => self::url( $s['token'] ),
			'sheet_url'      => self::sheet_url( $s['token'] ),
			'limit'          => (int) $s['row_limit'],
			'allow_download' => (bool) $s['allow_download'],
			'show_logo'      => ! isset( $s['show_logo'] ) || (bool) $s['show_logo'],
			'show_charts'    => ! empty( $s['show_charts'] ),
			'expires_at'     => $s['expires_at'] ? get_date_from_gmt( $s['expires_at'], 'Y-m-d H:i:s' ) : '',
			'expired'        => ! self::is_live( $s ),
			'views'          => (int) $s['views'],
			'last_viewed_at' => $s['last_viewed_at'] ? get_date_from_gmt( $s['last_viewed_at'], 'Y-m-d H:i:s' ) : '',
			'created_at'     => get_date_from_gmt( $s['created_at'], 'Y-m-d H:i:s' ),
			'columns'        => is_array( $config ) && ! empty( $config['columns'] ) ? count( $config['columns'] ) : 0,
			'mine'           => (int) $s['user_id'] === get_current_user_id(),
		);
	}

	/* ---------- Branding ---------- */

	/**
	 * The logo shown on share pages, or null.
	 *
	 * @return array{id:int,url:string,url2x:string,width:int,height:int,plate:bool}|null
	 */
	public static function branding() {
		$b  = get_option( 'tf_fr_branding', array() );
		$id = isset( $b['logo_id'] ) ? (int) $b['logo_id'] : 0;
		if ( ! $id ) {
			// No logo chosen in the Share panel: the logo set in Terra Firma, else the site's own logo.
			$id = (int) TF_FR::opt( 'logo_id', 0 );
			if ( ! $id ) {
				$id = (int) get_option( 'site_logo' );
			}
			if ( ! $id ) {
				$id = (int) get_theme_mod( 'custom_logo' );
			}
			$id = (int) apply_filters( 'tf_fr_default_logo_id', $id );
		}
		if ( ! $id || ! function_exists( 'wp_get_attachment_image_src' ) ) {
			return null;
		}
		$one = wp_get_attachment_image_src( $id, 'medium' );
		$two = wp_get_attachment_image_src( $id, 'large' );
		if ( ! $one ) {
			return null;
		}
		return array(
			'id'     => $id,
			'url'    => $one[0],
			'url2x'  => $two ? $two[0] : $one[0],
			'width'  => (int) $one[1],
			'height' => (int) $one[2],
			'plate'  => ! isset( $b['plate'] ) || (bool) $b['plate'],
		);
	}

	/* ---------- Data ---------- */

	protected static function base_config( $share ) {
		$config = json_decode( (string) $share['config'], true );
		return is_array( $config ) ? $config : array();
	}

	/**
	 * One page of a share, shaped for the public page.
	 *
	 * @param array $params page, per (50|100|0), q (search), sort, dir
	 */
	public static function payload( $share, $params = array() ) {
		$form = GFAPI::get_form( (int) $share['form_id'] );
		if ( ! $form ) {
			return null;
		}
		$base_config = self::base_config( $share );
		$base        = new TF_FR_Query( $form, $base_config );
		$cols        = $base->columns();
		$keys        = $base->config()['columns'];

		// Page size: the visitor's choice if valid, else the link's setting.
		$per = isset( $params['per'] ) && '' !== $params['per'] && in_array( (int) $params['per'], self::PAGE_SIZES, true ) ? (int) $params['per'] : (int) $share['row_limit'];
		$size = $per > 0 ? $per : self::max_rows();

		// Sorting is limited to shared columns.
		$sort = $base->config()['sort'];
		if ( ! empty( $params['sort'] ) && in_array( (string) $params['sort'], $keys, true ) ) {
			$sort = array(
				'key' => (string) $params['sort'],
				'dir' => isset( $params['dir'] ) && 'asc' === $params['dir'] ? 'asc' : 'desc',
			);
		}

		// Visitor search only looks in shared columns.
		$q = isset( $params['q'] ) ? trim( wp_strip_all_tags( (string) $params['q'] ) ) : '';
		$q = function_exists( 'mb_substr' ) ? mb_substr( $q, 0, 200 ) : substr( $q, 0, 200 );

		$config                  = $base_config;
		$config['sort']          = $sort;
		$config['scoped_search'] = $q;
		$config['scope_keys']    = $keys;
		$query                   = new TF_FR_Query( $form, $config );

		$total    = $base->count();
		$matching = '' === $q ? $total : $query->count();
		$pages    = max( 1, (int) ceil( $matching / $size ) );
		$page     = isset( $params['page'] ) ? max( 1, min( $pages, (int) $params['page'] ) ) : 1;

		$rows = array();
		foreach ( $query->fetch( ( $page - 1 ) * $size, $size ) as $r ) {
			$shaped = $query->shape( $r, $keys );
			$rows[] = array( 'id' => $shaped['id'], 'cells' => $shaped['cells'] );
		}

		$newest = '';
		if ( in_array( 'date_created', $keys, true ) && $total ) {
			$nq     = new TF_FR_Query( $form, array_merge( $base_config, array( 'sort' => array( 'key' => 'date_created', 'dir' => 'desc' ) ) ) );
			$first  = $nq->fetch( 0, 1 );
			$newest = $first ? $nq->cell( $first[0], array(), 'date_created' ) : '';
		}

		$columns = array();
		foreach ( $keys as $k ) {
			$columns[] = array( 'key' => $k, 'label' => $cols[ $k ]['label'], 'kind' => $cols[ $k ]['kind'], 'type' => $cols[ $k ]['type'] );
		}

		$logo  = ( ! isset( $share['show_logo'] ) || $share['show_logo'] ) ? self::branding() : null;
		$stats = self::stats( $share, $form, isset( $params['bd'] ) ? (string) $params['bd'] : '' );

		return apply_filters( 'tf_fr_share_payload', array(
			'title'       => $share['name'],
			'form'        => $form['title'],
			'site'        => get_bloginfo( 'name' ),
			'columns'     => $columns,
			'rows'        => $rows,
			'total'       => $total,
			'matching'    => $matching,
			'page'        => $page,
			'pages'       => $pages,
			'per'         => $per,
			'default_per' => (int) $share['row_limit'],
			'capped'      => 0 === $per && $matching > $size,
			'sort'        => $sort,
			'default_sort'=> $base->config()['sort'],
			'q'           => $q,
			'newest'      => $newest,
			'download'    => (bool) $share['allow_download'],
			'expires_at'  => $share['expires_at'] ? get_date_from_gmt( $share['expires_at'], 'Y-m-d H:i:s' ) : '',
			'pulse'       => TF_FR_Query::pulse( (int) $share['form_id'] ),
			'stats'       => $stats,
			'logo'        => $logo ? array( 'url' => $logo['url'], 'url2x' => $logo['url2x'], 'width' => $logo['width'], 'height' => $logo['height'], 'plate' => $logo['plate'] ) : null,
		), $share, $form );
	}

	/**
	 * Fields that can be broken down on a share page: shared choice fields
	 * (and short text, hidden and number fields), never unshared ones.
	 */
	protected static function breakdown_options( $cols, $keys ) {
		$out = array();
		foreach ( $keys as $k ) {
			$c = $cols[ $k ];
			if ( 'field' === $c['group'] && ( 'choice' === $c['kind'] || in_array( $c['type'], array( 'text', 'hidden', 'number' ), true ) ) ) {
				$out[] = array( 'key' => $k, 'label' => $c['label'] );
			}
		}
		return $out;
	}

	/**
	 * Headline numbers, entries per day and an answer breakdown for a share,
	 * using the link's own filters. Null when the link doesn't show charts.
	 */
	public static function stats( $share, $form, $breakdown = '' ) {
		if ( empty( $share['show_charts'] ) ) {
			return null;
		}
		$config  = self::base_config( $share );
		$q       = new TF_FR_Query( $form, $config );
		$keys    = $q->config()['columns'];
		$options = self::breakdown_options( $q->columns(), $keys );
		$allowed = wp_list_pluck( $options, 'key' );

		// The visitor's choice, else the view's breakdown, else the first shared choice field.
		if ( ! in_array( $breakdown, $allowed, true ) ) {
			$breakdown = isset( $config['breakdown'] ) && in_array( $config['breakdown'], $allowed, true ) ? $config['breakdown'] : '';
		}
		if ( '' === $breakdown ) {
			foreach ( $options as $o ) {
				if ( 'choice' === $q->columns()[ $o['key'] ]['kind'] ) {
					$breakdown = $o['key'];
					break;
				}
			}
		}

		$st                      = $q->stats( $breakdown );
		$st['breakdown_options'] = $options;
		return $st;
	}

	/**
	 * Matching entries newer than $after, oldest first, for the Google Sheets
	 * script to add as new rows. The script remembers the last entry ID it
	 * added, so it never rewrites or duplicates rows people have edited.
	 * $limit 0 returns no rows, just latest_id (used to start from "now").
	 */
	public static function sheet_append_payload( $share, $after, $limit ) {
		$form = GFAPI::get_form( (int) $share['form_id'] );
		if ( ! $form ) {
			return null;
		}
		$after  = max( 0, (int) $after );
		$limit  = max( 0, min( 1000, (int) $limit ) );
		$config = self::base_config( $share );
		$base   = new TF_FR_Query( $form, $config );
		$cols   = $base->columns();
		$keys   = $base->config()['columns'];

		$latest_q = new TF_FR_Query( $form, array_merge( $config, array( 'sort' => array( 'key' => 'entry_id', 'dir' => 'desc' ) ) ) );
		$latest   = $latest_q->fetch( 0, 1 );

		$config['sort']      = array( 'key' => 'entry_id', 'dir' => 'asc' );
		$config['filters']   = isset( $config['filters'] ) && is_array( $config['filters'] ) ? array_slice( $config['filters'], 0, 19 ) : array();
		$config['filters'][] = array( 'key' => 'entry_id', 'op' => 'gt', 'value' => (string) $after );
		$q                   = new TF_FR_Query( $form, $config );

		$rows = array();
		if ( $limit ) {
			foreach ( $q->fetch( 0, $limit + 1 ) as $r ) {
				$shaped = $q->shape( $r, $keys );
				$values = array();
				foreach ( $keys as $k ) {
					$v        = $shaped['cells'][ $k ];
					$values[] = is_bool( $v ) ? ( $v ? 'Yes' : 'No' ) : $v;
				}
				$rows[] = array( 'id' => $shaped['id'], 'values' => $values );
			}
		}
		$has_more = count( $rows ) > $limit;
		if ( $has_more ) {
			array_pop( $rows );
		}

		$columns = array();
		foreach ( $keys as $k ) {
			$columns[] = array( 'key' => $k, 'label' => $cols[ $k ]['label'], 'kind' => $cols[ $k ]['kind'] );
		}
		return array(
			'mode'      => 'append',
			'columns'   => $columns,
			'rows'      => $rows,
			'has_more'  => $has_more,
			'latest_id' => $latest ? (int) $latest[0]['entry_id'] : 0,
		);
	}

	/**
	 * Every matching row as plain arrays. Kept for sheets still running the
	 * first version of the script, which rewrote the whole tab.
	 */
	public static function sheet_payload( $share ) {
		$form = GFAPI::get_form( (int) $share['form_id'] );
		if ( ! $form ) {
			return null;
		}
		$q    = new TF_FR_Query( $form, self::base_config( $share ) );
		$cols = $q->columns();
		$keys = $q->config()['columns'];
		$max  = self::max_export_rows();
		$rows = array();
		$q->each_batch( function ( $batch ) use ( $q, $keys, &$rows ) {
			foreach ( $batch as $r ) {
				$shaped = $q->shape( $r, $keys );
				$line   = array();
				foreach ( $keys as $k ) {
					$v      = $shaped['cells'][ $k ];
					$line[] = is_bool( $v ) ? ( $v ? 'Yes' : 'No' ) : $v;
				}
				$rows[] = $line;
			}
		}, 1000, $max );

		$columns = array();
		foreach ( $keys as $k ) {
			$columns[] = array( 'label' => $cols[ $k ]['label'], 'kind' => $cols[ $k ]['kind'] );
		}
		$total = $q->count();
		return array(
			'title'     => $share['name'],
			'form'      => $form['title'],
			'columns'   => $columns,
			'rows'      => $rows,
			'matching'  => $total,
			'capped'    => $total > count( $rows ),
			'synced_at' => current_time( 'mysql' ),
		);
	}

	/* ---------- Public responses ---------- */

	public static function maybe_serve( $wp ) {
		if ( empty( $wp->query_vars[ self::QUERY_VAR ] ) ) {
			return;
		}
		$token = (string) $wp->query_vars[ self::QUERY_VAR ];

		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // Page caches must never store these.
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow, noarchive' );
		header( 'Referrer-Policy: no-referrer' ); // Keep the token out of Referer headers.
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Frame-Options: SAMEORIGIN' );

		$share = self::get_by_token( $token );
		if ( ! self::is_live( $share ) || TF_FR_Hub::token_blocked( (int) $share['id'] ) ) {
			self::gone();
		}
		self::serve( $share, self::url( $share['token'] ), array( 'sheet' => true ) );
	}

	/**
	 * Answer a request for a share: the page, a page of JSON, the pulse, a CSV
	 * or (token links only) the Google Sheets feed. Used by token links and by
	 * the password-protected report hub.
	 *
	 * @param array  $share    The share row.
	 * @param string $endpoint URL the page should call back to.
	 * @param array  $ctx      sheet (bool) allow the Sheets feed; hub (array) hub bar data.
	 */
	public static function serve( $share, $endpoint, $ctx = array() ) {

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- public, token-authorised, read-only.
		$params = array(
			'page' => isset( $_GET['page'] ) ? (int) $_GET['page'] : 1,
			'per'  => isset( $_GET['per'] ) ? (string) $_GET['per'] : '',
			'q'    => isset( $_GET['q'] ) ? wp_unslash( (string) $_GET['q'] ) : '',
			'sort' => isset( $_GET['sort'] ) ? (string) $_GET['sort'] : '',
			'dir'  => isset( $_GET['dir'] ) ? (string) $_GET['dir'] : '',
			'bd'   => isset( $_GET['bd'] ) ? (string) $_GET['bd'] : '',
		);
		if ( isset( $_GET['pulse'] ) ) {
			wp_send_json( TF_FR_Query::pulse( (int) $share['form_id'] ) );
		}
		if ( isset( $_GET['sheet'] ) && ! empty( $ctx['sheet'] ) ) {
			$sheet = isset( $_GET['after'] )
				? self::sheet_append_payload( $share, (int) $_GET['after'], isset( $_GET['limit'] ) ? (int) $_GET['limit'] : 500 )
				: self::sheet_payload( $share );
			$sheet ? wp_send_json( $sheet ) : self::gone();
		}
		if ( isset( $_GET['json'] ) ) {
			$payload = self::payload( $share, $params );
			$payload ? wp_send_json( $payload ) : self::gone();
		}
		if ( isset( $_GET['download'] ) ) {
			self::download( $share );
		}
		// phpcs:enable

		$payload = self::payload( $share, $params );
		if ( ! $payload ) {
			self::gone();
		}
		self::record_view( $share );
		self::render_page( $payload, $share, $endpoint, $ctx );
		exit;
	}

	protected static function download( $share ) {
		if ( empty( $share['allow_download'] ) ) {
			self::gone();
		}
		$form = GFAPI::get_form( (int) $share['form_id'] );
		if ( ! $form ) {
			self::gone();
		}
		$q    = new TF_FR_Query( $form, self::base_config( $share ) );
		$cols = $q->columns();
		$keys = $q->config()['columns'];
		$defs = array();
		foreach ( $keys as $k ) {
			$defs[] = array( 'label' => $cols[ $k ]['label'], 'kind' => $cols[ $k ]['kind'] );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore
		}
		TF_FR_Exporter::csv( $q, $keys, $defs, sanitize_file_name( sanitize_title( $share['name'] ) . '-' . wp_date( 'Y-m-d-Hi' ) ) . '.csv', self::max_export_rows() );
		exit;
	}

	/**
	 * Same answer for unknown, expired and turned-off links, so nothing can be learned by probing.
	 */
	public static function gone() {
		$wants_json = isset( $_GET['json'] ) || isset( $_GET['pulse'] ) || isset( $_GET['sheet'] ); // phpcs:ignore
		status_header( 404 );
		if ( $wants_json ) {
			wp_send_json( array( 'gone' => true ), 404 );
		}
		header( 'Content-Type: text/html; charset=utf-8' );
		echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">'
			. '<title>' . esc_html__( 'Link not available', 'terra-firma' ) . '</title>'
			. '<link rel="stylesheet" href="' . esc_url( TF_URL . 'assets/reports/share.css?ver=' . TF_VERSION ) . '">' . TF_FR::theme_style( ':root' ) . '</head>'
			. '<body class="tffrs-body"><main class="tffrs-gone"><h1>' . esc_html__( 'This link isn’t available', 'terra-firma' ) . '</h1>'
			. '<p>' . esc_html__( 'It may have expired or been turned off. Ask the person who sent it for a new one.', 'terra-firma' ) . '</p></main></body></html>';
		exit;
	}

	protected static function render_page( $payload, $share, $endpoint = '', $ctx = array() ) {
		header( 'Content-Type: text/html; charset=utf-8' );
		$ver    = TF_VERSION . '-' . filemtime( TF_DIR . 'assets/reports/share.js' );
		$hub    = isset( $ctx['hub'] ) ? $ctx['hub'] : null;
		$config = array(
			'endpoint'    => $endpoint ? $endpoint : self::url( $share['token'] ),
			'credentials' => $hub ? 'same-origin' : 'omit',
			'pollSeconds' => max( 5, (int) apply_filters( 'tf_fr_share_poll_seconds', (int) TF_FR::opt( 'share_poll', 15 ) ) ),
			'locale'      => str_replace( '_', '-', get_locale() ),
			'currency'    => class_exists( 'GFCommon' ) ? GFCommon::get_currency() : 'USD',
		);
		$json_flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;
		?><!doctype html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow, noarchive">
<meta name="referrer" content="no-referrer">
<title><?php echo esc_html( $payload['title'] . ' – ' . $payload['site'] ); ?></title>
<link rel="stylesheet" href="<?php echo esc_url( TF_URL . 'assets/reports/share.css?ver=' . $ver ); ?>">
<?php echo TF_FR::theme_style( ':root' ); // phpcs:ignore WordPress.Security.EscapeOutput -- colours are validated hex. ?>
</head>
<body class="tffrs-body<?php echo $hub ? ' is-hub' : ''; ?>">
<?php if ( $hub ) { TF_FR_Hub::render_bar( $hub ); } ?>
<div id="tffrs-app" class="tffrs"><noscript><?php esc_html_e( 'This report needs JavaScript turned on.', 'terra-firma' ); ?></noscript></div>
<script type="application/json" id="tffrs-data"><?php echo wp_json_encode( $payload, $json_flags ); ?></script>
<script type="application/json" id="tffrs-config"><?php echo wp_json_encode( $config, $json_flags ); ?></script>
<script src="<?php echo esc_url( TF_URL . 'assets/reports/share.js?ver=' . $ver ); ?>"></script>
</body>
</html>
		<?php
	}

	/* ---------- Admin REST ---------- */

	public static function routes() {
		register_rest_route( TF_FR_Rest::NS, '/forms/(?P<id>\d+)/shares', array(
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_list' ),
				'permission_callback' => array( __CLASS__, 'can_share_form' ),
			),
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_create' ),
				'permission_callback' => array( __CLASS__, 'can_share_form' ),
			),
		) );
		register_rest_route( TF_FR_Rest::NS, '/shares/(?P<id>\d+)', array(
			'methods'             => 'DELETE',
			'callback'            => array( __CLASS__, 'rest_delete' ),
			'permission_callback' => 'tf_fr_user_can_share',
		) );
		register_rest_route( TF_FR_Rest::NS, '/branding', array(
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_branding' ),
				'permission_callback' => 'tf_fr_user_can_share',
			),
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_branding_save' ),
				'permission_callback' => function () {
					return tf_fr_user_can_share() && current_user_can( 'upload_files' );
				},
			),
		) );
	}

	public static function can_share_form( $req ) {
		return tf_fr_user_can_share() && tf_fr_user_can_view_form( (int) $req['id'] );
	}

	public static function rest_list( $req ) {
		$rows = self::list_for_form( (int) $req['id'], get_current_user_id(), current_user_can( 'manage_options' ) );
		// Links the report hub made for itself are managed under Form Reports > Report hub.
		$rows = array_values( array_filter( $rows, function ( $r ) {
			return ! TF_FR_Hub::is_managed_share( (int) $r['id'] );
		} ) );
		return rest_ensure_response( array_map( array( __CLASS__, 'shape' ), $rows ) );
	}

	public static function rest_create( $req ) {
		if ( ! GFAPI::get_form( (int) $req['id'] ) ) {
			return new WP_Error( 'tf_fr_no_form', __( 'That form no longer exists.', 'terra-firma' ), array( 'status' => 404 ) );
		}
		$body = $req->get_json_params();
		$s    = self::create( (int) $req['id'], get_current_user_id(), is_array( $body ) ? $body : array() );
		return rest_ensure_response( self::shape( $s ) );
	}

	public static function rest_delete( $req ) {
		$s = self::get( (int) $req['id'] );
		if ( ! $s || ( (int) $s['user_id'] !== get_current_user_id() && ! current_user_can( 'manage_options' ) ) ) {
			return new WP_Error( 'tf_fr_forbidden', __( 'Only the person who created this link, or an administrator, can turn it off.', 'terra-firma' ), array( 'status' => 403 ) );
		}
		return rest_ensure_response( array( 'deleted' => self::delete( $s['id'] ) ) );
	}

	public static function rest_branding() {
		$b = self::branding();
		$o = get_option( 'tf_fr_branding', array() );
		return rest_ensure_response( array(
			'logo'  => $b ? array( 'id' => $b['id'], 'url' => $b['url'] ) : null,
			'plate' => ! isset( $o['plate'] ) || (bool) $o['plate'],
		) );
	}

	public static function rest_branding_save( $req ) {
		$body = $req->get_json_params();
		$o    = get_option( 'tf_fr_branding', array() );
		if ( isset( $body['logo_id'] ) ) {
			$id = (int) $body['logo_id'];
			if ( $id && ! ( function_exists( 'wp_attachment_is_image' ) && wp_attachment_is_image( $id ) ) ) {
				return new WP_Error( 'tf_fr_not_image', __( 'Choose an image file for the logo.', 'terra-firma' ), array( 'status' => 400 ) );
			}
			$o['logo_id'] = $id;
		}
		if ( isset( $body['plate'] ) ) {
			$o['plate'] = (bool) $body['plate'];
		}
		update_option( 'tf_fr_branding', $o, false );
		return self::rest_branding();
	}
}

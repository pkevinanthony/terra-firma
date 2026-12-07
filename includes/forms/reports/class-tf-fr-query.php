<?php
defined( 'ABSPATH' ) || exit;

/**
 * Turns a report config (columns, sort, filters) into SQL against the
 * reporting tables. Every value goes through $wpdb->prepare; every column
 * name is checked against a whitelist.
 */
class TF_FR_Query {

	const MAX_PER_PAGE = 500;

	const OPS = array( 'contains', 'not_contains', 'is', 'is_not', 'empty', 'not_empty', 'gt', 'lt' );

	/** Entry properties that map to real columns on tf_fr_rows. */
	const ROW_COLUMNS = array( 'entry_id', 'date_created', 'date_updated', 'status', 'is_read', 'is_starred', 'created_by', 'ip', 'source_url', 'payment_status', 'payment_amount' );

	/** @var array */
	protected $form;
	/** @var array */
	protected $config;
	/** @var array key => column definition */
	protected $columns = array();

	public function __construct( $form, $config ) {
		$this->form = $form;
		foreach ( TF_FR_Fields::columns( $form ) as $col ) {
			$this->columns[ $col['key'] ] = $col;
		}
		$this->config = $this->normalize( $config );
	}

	public function config() {
		return $this->config;
	}

	public function columns() {
		return $this->columns;
	}

	/**
	 * Default columns: entry id, submitted date and the first five fields.
	 */
	public static function default_columns( $columns ) {
		$keys   = array( 'entry_id', 'date_created' );
		$fields = 0;
		foreach ( $columns as $col ) {
			if ( 'field' === $col['group'] && $fields < 5 ) {
				$keys[] = $col['key'];
				$fields++;
			}
		}
		return $keys;
	}

	/**
	 * Validate and fill defaults for an incoming config.
	 */
	public function normalize( $c ) {
		$c   = is_array( $c ) ? $c : array();
		$out = array();

		$cols = isset( $c['columns'] ) && is_array( $c['columns'] ) ? $c['columns'] : array();
		$cols = array_values( array_unique( array_filter( array_map( 'strval', $cols ), function ( $k ) {
			return isset( $this->columns[ $k ] );
		} ) ) );
		$out['columns'] = $cols ? $cols : self::default_columns( $this->columns );

		$sort_key = isset( $c['sort']['key'] ) ? (string) $c['sort']['key'] : 'date_created';
		$sort_dir = isset( $c['sort']['dir'] ) && 'asc' === strtolower( $c['sort']['dir'] ) ? 'asc' : 'desc';
		$out['sort'] = array(
			'key' => isset( $this->columns[ $sort_key ] ) ? $sort_key : 'date_created',
			'dir' => $sort_dir,
		);

		$out['search'] = isset( $c['search'] ) ? trim( (string) $c['search'] ) : '';
		$out['status'] = isset( $c['status'] ) && in_array( $c['status'], array( 'active', 'spam', 'trash', 'all' ), true ) ? $c['status'] : 'active';
		$out['starred'] = ! empty( $c['starred'] );
		$out['unread']  = ! empty( $c['unread'] );

		$out['date_from'] = self::valid_date( isset( $c['date_from'] ) ? $c['date_from'] : '' );
		$out['date_to']   = self::valid_date( isset( $c['date_to'] ) ? $c['date_to'] : '' );

		$out['filters'] = array();
		if ( ! empty( $c['filters'] ) && is_array( $c['filters'] ) ) {
			foreach ( array_slice( $c['filters'], 0, 20 ) as $f ) {
				$key = isset( $f['key'] ) ? (string) $f['key'] : '';
				$op  = isset( $f['op'] ) ? (string) $f['op'] : 'contains';
				if ( ! isset( $this->columns[ $key ] ) || ! in_array( $op, self::OPS, true ) ) {
					continue;
				}
				$value = isset( $f['value'] ) ? trim( (string) $f['value'] ) : '';
				if ( '' === $value && ! in_array( $op, array( 'empty', 'not_empty' ), true ) ) {
					continue;
				}
				$out['filters'][] = array( 'key' => $key, 'op' => $op, 'value' => $value );
			}
		}

		// A search limited to certain columns. Public share pages use this so visitors
		// can't find entries by text in columns that weren't shared with them.
		$out['scoped_search'] = isset( $c['scoped_search'] ) ? trim( (string) $c['scoped_search'] ) : '';
		$out['scope_keys']    = array();
		if ( ! empty( $c['scope_keys'] ) && is_array( $c['scope_keys'] ) ) {
			$out['scope_keys'] = array_values( array_filter( array_map( 'strval', $c['scope_keys'] ), function ( $k ) {
				return isset( $this->columns[ $k ] );
			} ) );
		}

		$out['per_page'] = isset( $c['per_page'] ) ? max( 1, min( self::MAX_PER_PAGE, (int) $c['per_page'] ) ) : 50;
		$out['page']     = isset( $c['page'] ) ? max( 1, (int) $c['page'] ) : 1;

		return $out;
	}

	protected static function valid_date( $d ) {
		$d = (string) $d;
		return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) ? $d : '';
	}

	/* ---------- SQL building ---------- */

	/**
	 * WHERE clause (with leading "WHERE") shared by results, counts, stats and exports.
	 *
	 * @param array $skip parts to leave out, e.g. array( 'date' )
	 */
	public function where( $skip = array() ) {
		global $wpdb;
		$c      = $this->config;
		$vt     = TF_FR_Installer::table( 'values' );
		$parts  = array( $wpdb->prepare( 'r.form_id = %d', $this->form['id'] ) );

		if ( 'all' !== $c['status'] ) {
			$parts[] = $wpdb->prepare( 'r.status = %s', $c['status'] );
		} else {
			$parts[] = "r.status <> 'trash'";
		}
		if ( $c['starred'] ) {
			$parts[] = 'r.is_starred = 1';
		}
		if ( $c['unread'] ) {
			$parts[] = 'r.is_read = 0';
		}

		if ( ! in_array( 'date', $skip, true ) ) {
			if ( $c['date_from'] ) {
				$parts[] = $wpdb->prepare( 'r.date_created >= %s', get_gmt_from_date( $c['date_from'] . ' 00:00:00' ) );
			}
			if ( $c['date_to'] ) {
				$parts[] = $wpdb->prepare( 'r.date_created <= %s', get_gmt_from_date( $c['date_to'] . ' 23:59:59' ) );
			}
		}

		if ( '' !== $c['search'] ) {
			$needle  = function_exists( 'mb_strtolower' ) ? mb_strtolower( $c['search'], 'UTF-8' ) : strtolower( $c['search'] );
			$parts[] = $wpdb->prepare( 'r.search_text LIKE %s', '%' . $wpdb->esc_like( $needle ) . '%' );
		}

		if ( '' !== $c['scoped_search'] ) {
			$parts[] = $this->scoped_search_condition( $c['scoped_search'], $c['scope_keys'], $vt );
		}

		foreach ( $c['filters'] as $f ) {
			$col = $this->columns[ $f['key'] ];
			if ( 'entry' === $col['group'] ) {
				$sql = $this->meta_condition( $f, $col );
			} else {
				$sql = $this->field_condition( $f, $col, $vt );
			}
			if ( $sql ) {
				$parts[] = $sql;
			}
		}

		$parts = apply_filters( 'tf_fr_where_parts', $parts, $this->config, $this->form );
		return 'WHERE ' . implode( ' AND ', $parts );
	}

	/**
	 * Match $text in any of $keys only. No keys means nothing can match.
	 */
	protected function scoped_search_condition( $text, $keys, $vt ) {
		global $wpdb;
		$like = '%' . $wpdb->esc_like( $text ) . '%';
		$ors  = array();
		foreach ( $keys as $key ) {
			$col = $this->columns[ $key ];
			if ( 'field' === $col['group'] ) {
				$ors[] = $wpdb->prepare( "EXISTS (SELECT 1 FROM {$vt} v WHERE v.entry_id = r.entry_id AND v.field_key = %s AND v.val_text LIKE %s)", $key, $like );
			} elseif ( 'created_by' === $key ) {
				$ors[] = $wpdb->prepare( 'r.data LIKE %s', '%"created_by":"%' . $wpdb->esc_like( $text ) . '%' );
			} elseif ( in_array( $key, array( 'entry_id', 'status', 'ip', 'source_url', 'payment_status', 'payment_amount' ), true ) ) {
				$ors[] = $wpdb->prepare( "r.{$key} LIKE %s", $like );
			}
		}
		return $ors ? '(' . implode( ' OR ', $ors ) . ')' : '1 = 0';
	}

	protected function meta_condition( $f, $col ) {
		global $wpdb;
		$key = $f['key'];
		if ( ! in_array( $key, self::ROW_COLUMNS, true ) ) {
			return '';
		}
		$c   = 'r.' . $key;
		$val = $f['value'];

		if ( 'created_by' === $key ) {
			// Match against the stored display name inside the JSON blob's search text is unreliable; use the data column.
			$c = 'r.data';
			if ( in_array( $f['op'], array( 'contains', 'is' ), true ) ) {
				return $wpdb->prepare( 'r.data LIKE %s', '%"created_by":"%' . $wpdb->esc_like( $val ) . '%' );
			}
			if ( in_array( $f['op'], array( 'not_contains', 'is_not' ), true ) ) {
				return $wpdb->prepare( 'r.data NOT LIKE %s', '%"created_by":"%' . $wpdb->esc_like( $val ) . '%' );
			}
			return 'empty' === $f['op'] ? 'r.created_by IS NULL' : ( 'not_empty' === $f['op'] ? 'r.created_by IS NOT NULL' : '' );
		}

		if ( in_array( $col['kind'], array( 'datetime' ), true ) && in_array( $f['op'], array( 'gt', 'lt', 'is' ), true ) && self::valid_date( $val ) ) {
			if ( 'gt' === $f['op'] ) {
				return $wpdb->prepare( "{$c} > %s", get_gmt_from_date( $val . ' 23:59:59' ) );
			}
			if ( 'lt' === $f['op'] ) {
				return $wpdb->prepare( "{$c} < %s", get_gmt_from_date( $val . ' 00:00:00' ) );
			}
			return $wpdb->prepare( "{$c} BETWEEN %s AND %s", get_gmt_from_date( $val . ' 00:00:00' ), get_gmt_from_date( $val . ' 23:59:59' ) );
		}

		if ( 'bool' === $col['kind'] ) {
			$truthy = in_array( strtolower( $val ), array( '1', 'yes', 'true', 'y' ), true );
			if ( 'is' === $f['op'] ) {
				return "{$c} = " . ( $truthy ? 1 : 0 );
			}
			if ( 'is_not' === $f['op'] ) {
				return "{$c} <> " . ( $truthy ? 1 : 0 );
			}
		}

		switch ( $f['op'] ) {
			case 'contains':
				return $wpdb->prepare( "{$c} LIKE %s", '%' . $wpdb->esc_like( $val ) . '%' );
			case 'not_contains':
				return $wpdb->prepare( "({$c} IS NULL OR {$c} NOT LIKE %s)", '%' . $wpdb->esc_like( $val ) . '%' );
			case 'is':
				return $wpdb->prepare( "{$c} = %s", $val );
			case 'is_not':
				return $wpdb->prepare( "({$c} IS NULL OR {$c} <> %s)", $val );
			case 'empty':
				return "({$c} IS NULL OR {$c} = '')";
			case 'not_empty':
				return "({$c} IS NOT NULL AND {$c} <> '')";
			case 'gt':
				return is_numeric( $val ) ? $wpdb->prepare( "{$c} > %f", $val ) : $wpdb->prepare( "{$c} > %s", $val );
			case 'lt':
				return is_numeric( $val ) ? $wpdb->prepare( "{$c} < %f", $val ) : $wpdb->prepare( "{$c} < %s", $val );
		}
		return '';
	}

	protected function field_condition( $f, $col, $vt ) {
		global $wpdb;
		$base = $wpdb->prepare( "SELECT 1 FROM {$vt} v WHERE v.entry_id = r.entry_id AND v.field_key = %s", $f['key'] );
		$val  = $f['value'];
		$low  = TF_FR_Fields::sort_key( $val );

		switch ( $f['op'] ) {
			case 'contains':
				return "EXISTS ({$base} AND " . $wpdb->prepare( 'v.val_text LIKE %s', '%' . $wpdb->esc_like( $val ) . '%' ) . ')';
			case 'not_contains':
				return "NOT EXISTS ({$base} AND " . $wpdb->prepare( 'v.val_text LIKE %s', '%' . $wpdb->esc_like( $val ) . '%' ) . ')';
			case 'is':
				if ( 'number' === $col['kind'] && is_numeric( $val ) ) {
					return "EXISTS ({$base} AND " . $wpdb->prepare( 'v.val_num = %f', $val ) . ')';
				}
				return "EXISTS ({$base} AND " . $wpdb->prepare( 'v.val_sort = %s', 'date' === $col['kind'] ? $val : $low ) . ')';
			case 'is_not':
				if ( 'number' === $col['kind'] && is_numeric( $val ) ) {
					return "NOT EXISTS ({$base} AND " . $wpdb->prepare( 'v.val_num = %f', $val ) . ')';
				}
				return "NOT EXISTS ({$base} AND " . $wpdb->prepare( 'v.val_sort = %s', 'date' === $col['kind'] ? $val : $low ) . ')';
			case 'empty':
				return "NOT EXISTS ({$base})";
			case 'not_empty':
				return "EXISTS ({$base})";
			case 'gt':
			case 'lt':
				$cmp = 'gt' === $f['op'] ? '>' : '<';
				if ( is_numeric( $val ) && 'date' !== $col['kind'] ) {
					return "EXISTS ({$base} AND " . $wpdb->prepare( "v.val_num {$cmp} %f", $val ) . ')';
				}
				return "EXISTS ({$base} AND " . $wpdb->prepare( "v.val_sort {$cmp} %s", 'date' === $col['kind'] ? $val : $low ) . ')';
		}
		return '';
	}

	/**
	 * JOIN + ORDER BY for the active sort. Empty values always sort last.
	 *
	 * @return array{0:string,1:string}
	 */
	protected function order() {
		global $wpdb;
		$key = $this->config['sort']['key'];
		$dir = 'asc' === $this->config['sort']['dir'] ? 'ASC' : 'DESC';
		$col = $this->columns[ $key ];

		if ( 'entry' === $col['group'] && in_array( $key, self::ROW_COLUMNS, true ) ) {
			if ( 'entry_id' === $key ) {
				return array( '', "ORDER BY r.entry_id {$dir}" );
			}
			return array( '', "ORDER BY (r.{$key} IS NULL) ASC, r.{$key} {$dir}, r.entry_id {$dir}" );
		}

		$vt   = TF_FR_Installer::table( 'values' );
		$join = $wpdb->prepare( "LEFT JOIN {$vt} s ON s.entry_id = r.entry_id AND s.field_key = %s", $key );
		if ( 'number' === $col['kind'] ) {
			return array( $join, "ORDER BY (s.val_num IS NULL) ASC, s.val_num {$dir}, r.entry_id {$dir}" );
		}
		return array( $join, "ORDER BY (s.val_sort IS NULL) ASC, s.val_sort {$dir}, r.entry_id {$dir}" );
	}

	/* ---------- Reading ---------- */

	public function count() {
		global $wpdb;
		$rt = TF_FR_Installer::table( 'rows' );
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$rt} r " . $this->where() ); // phpcs:ignore
	}

	/**
	 * Raw rows for a page (or an arbitrary offset/limit for exports).
	 */
	public function fetch( $offset = null, $limit = null ) {
		global $wpdb;
		$rt = TF_FR_Installer::table( 'rows' );
		list( $join, $order ) = $this->order();

		$limit  = null === $limit ? $this->config['per_page'] : (int) $limit;
		$offset = null === $offset ? ( $this->config['page'] - 1 ) * $this->config['per_page'] : (int) $offset;

		$sql = "SELECT r.* FROM {$rt} r {$join} " . $this->where() . " {$order} " . $wpdb->prepare( 'LIMIT %d OFFSET %d', $limit, $offset );
		return $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore
	}

	/**
	 * One page of results, shaped for the dashboard.
	 */
	public function results() {
		$rows = array();
		foreach ( $this->fetch() as $r ) {
			$rows[] = $this->shape( $r, $this->config['columns'] );
		}
		return array(
			'rows'     => $rows,
			'total'    => $this->count(),
			'page'     => $this->config['page'],
			'per_page' => $this->config['per_page'],
			'config'   => $this->config,
		);
	}

	/**
	 * Convert a raw row to { id, cells{key:value}, flags }.
	 */
	public function shape( $r, $keys ) {
		$data  = json_decode( (string) $r['data'], true );
		$data  = is_array( $data ) ? $data : array();
		$cells = array();
		foreach ( $keys as $key ) {
			$cells[ $key ] = $this->cell( $r, $data, $key );
		}
		return array(
			'id'      => (int) $r['entry_id'],
			'cells'   => $cells,
			'starred' => (bool) $r['is_starred'],
			'read'    => (bool) $r['is_read'],
			'status'  => $r['status'],
		);
	}

	/**
	 * The display value of one column for one raw row.
	 */
	public function cell( $r, $data, $key ) {
		switch ( $key ) {
			case 'entry_id':
				return (int) $r['entry_id'];
			case 'date_created':
			case 'date_updated':
				return empty( $r[ $key ] ) ? '' : get_date_from_gmt( $r[ $key ], 'Y-m-d H:i:s' );
			case 'is_starred':
			case 'is_read':
				return (bool) $r[ $key ];
			case 'created_by':
				return isset( $data['created_by'] ) ? $data['created_by'] : '';
			case 'payment_amount':
				return null === $r[ $key ] || '' === $r[ $key ] ? '' : (float) $r[ $key ];
			case 'status':
			case 'ip':
			case 'source_url':
			case 'payment_status':
				return (string) $r[ $key ];
		}
		return isset( $data[ $key ] ) ? $data[ $key ] : '';
	}

	/**
	 * Run $callback( array $raw_rows ) over matching rows in batches (all of them, or the first $max). Used by exports.
	 */
	public function each_batch( $callback, $batch = 500, $max = 0 ) {
		$offset = 0;
		do {
			$take = $max ? min( $batch, $max - $offset ) : $batch;
			if ( $take <= 0 ) {
				break;
			}
			$rows = $this->fetch( $offset, $take );
			if ( $rows ) {
				call_user_func( $callback, $rows );
			}
			$offset += $take;
		} while ( count( $rows ) === $take );
	}

	/* ---------- Stats ---------- */

	/**
	 * Headline numbers, a per-day series and an optional breakdown by one field.
	 */
	public function stats( $breakdown_key = '' ) {
		global $wpdb;
		$rt     = TF_FR_Installer::table( 'rows' );
		$vt     = TF_FR_Installer::table( 'values' );
		$offset = (int) round( (float) get_option( 'gmt_offset' ) * HOUR_IN_SECONDS );
		$tz     = wp_timezone();
		$today  = new DateTimeImmutable( 'today', $tz );

		$c = $this->config;
		if ( $c['date_from'] && $c['date_to'] ) {
			$start = new DateTimeImmutable( $c['date_from'], $tz );
			$end   = new DateTimeImmutable( $c['date_to'], $tz );
			if ( $end < $start ) {
				list( $start, $end ) = array( $end, $start );
			}
			if ( $start->diff( $end )->days > 365 ) {
				$start = $end->modify( '-365 days' );
			}
		} else {
			$end   = $today;
			$start = $today->modify( '-29 days' );
		}

		$where_nodate = $this->where( array( 'date' ) );
		$day_expr     = self::day_expression( 'r.date_created', $offset );

		$from_gmt = get_gmt_from_date( $start->format( 'Y-m-d' ) . ' 00:00:00' );
		$to_gmt   = get_gmt_from_date( $end->format( 'Y-m-d' ) . ' 23:59:59' );

		$series_rows = $wpdb->get_results( // phpcs:ignore
			"SELECT {$day_expr} AS d, COUNT(*) AS c FROM {$rt} r {$where_nodate} AND " .
			$wpdb->prepare( 'r.date_created BETWEEN %s AND %s', $from_gmt, $to_gmt ) .
			' GROUP BY d ORDER BY d',
			ARRAY_A
		);
		$by_day = array();
		foreach ( $series_rows as $s ) {
			$by_day[ $s['d'] ] = (int) $s['c'];
		}
		$series = array();
		for ( $d = $start; $d <= $end; $d = $d->modify( '+1 day' ) ) {
			$k        = $d->format( 'Y-m-d' );
			$series[] = array( 'date' => $k, 'count' => isset( $by_day[ $k ] ) ? $by_day[ $k ] : 0 );
		}

		$count_since = function ( DateTimeImmutable $from, DateTimeImmutable $to = null ) use ( $wpdb, $rt, $where_nodate ) {
			$sql = "SELECT COUNT(*) FROM {$rt} r {$where_nodate} AND " . $wpdb->prepare( 'r.date_created >= %s', get_gmt_from_date( $from->format( 'Y-m-d H:i:s' ) ) );
			if ( $to ) {
				$sql .= $wpdb->prepare( ' AND r.date_created < %s', get_gmt_from_date( $to->format( 'Y-m-d H:i:s' ) ) );
			}
			return (int) $wpdb->get_var( $sql ); // phpcs:ignore
		};

		$out = array(
			'matching'   => $this->count(),
			'today'      => $count_since( $today ),
			'yesterday'  => $count_since( $today->modify( '-1 day' ), $today ),
			'last7'      => $count_since( $today->modify( '-6 days' ) ),
			'prev7'      => $count_since( $today->modify( '-13 days' ), $today->modify( '-6 days' ) ),
			'series'     => $series,
			'breakdown'  => null,
		);

		if ( $breakdown_key && isset( $this->columns[ $breakdown_key ] ) && 'field' === $this->columns[ $breakdown_key ]['group'] ) {
			$col   = $this->columns[ $breakdown_key ];
			$where = $this->where();
			$items = array();

			if ( in_array( $col['type'], array( 'checkbox', 'multiselect' ), true ) && $col['choices'] ) {
				// Multi-value fields: count each choice separately.
				foreach ( array_slice( $col['choices'], 0, 30 ) as $choice ) {
					$n = (int) $wpdb->get_var( // phpcs:ignore
						"SELECT COUNT(*) FROM {$rt} r JOIN {$vt} bv ON bv.entry_id = r.entry_id AND " .
						$wpdb->prepare( 'bv.field_key = %s AND bv.val_text LIKE %s', $breakdown_key, '%' . $wpdb->esc_like( $choice ) . '%' ) .
						" {$where}"
					);
					$items[] = array( 'label' => $choice, 'count' => $n );
				}
				usort( $items, function ( $a, $b ) {
					return $b['count'] - $a['count'];
				} );
			} else {
				$res = $wpdb->get_results( // phpcs:ignore
					"SELECT bv.val_text AS label, COUNT(*) AS c FROM {$rt} r JOIN {$vt} bv ON bv.entry_id = r.entry_id AND " .
					$wpdb->prepare( 'bv.field_key = %s', $breakdown_key ) .
					" {$where} GROUP BY bv.val_text ORDER BY c DESC LIMIT 15",
					ARRAY_A
				);
				foreach ( $res as $row ) {
					$items[] = array( 'label' => $row['label'], 'count' => (int) $row['c'] );
				}
			}

			$answered = (int) $wpdb->get_var( // phpcs:ignore
				"SELECT COUNT(*) FROM {$rt} r JOIN {$vt} bv ON bv.entry_id = r.entry_id AND " .
				$wpdb->prepare( 'bv.field_key = %s', $breakdown_key ) . " {$where}"
			);

			$out['breakdown'] = array(
				'key'      => $breakdown_key,
				'label'    => $col['label'],
				'answered' => $answered,
				'items'    => $items,
			);
		}

		return $out;
	}

	/**
	 * SQL for "local calendar day of a UTC datetime column".
	 * Uses a fixed offset so it works without MySQL time zone tables.
	 */
	public static function day_expression( $column, $offset_seconds ) {
		return 'DATE(DATE_ADD(' . $column . ', INTERVAL ' . (int) $offset_seconds . ' SECOND))';
	}

	/* ---------- Live pulse ---------- */

	/**
	 * Cheap "has anything changed?" probe for a form.
	 */
	public static function pulse( $form_id ) {
		global $wpdb;
		$rt  = TF_FR_Installer::table( 'rows' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT MAX(entry_id) AS max_id, MAX(indexed_at) AS changed_at, COUNT(*) AS total FROM {$rt} WHERE form_id = %d", $form_id ), ARRAY_A ); // phpcs:ignore
		return array(
			'max_id'     => (int) ( $row ? $row['max_id'] : 0 ),
			'changed_at' => $row && $row['changed_at'] ? $row['changed_at'] : '',
			'total'      => (int) ( $row ? $row['total'] : 0 ),
		);
	}
}

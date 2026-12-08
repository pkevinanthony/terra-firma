<?php
defined( 'ABSPATH' ) || exit;

/**
 * Extras built on the Form Reports index:
 *  - Search across every form (admin screen).
 *  - [tf_form_math] totals, averages and counts for pages.
 *  - [tf_form_chart] entries-per-day and answer charts for pages (no JavaScript).
 *  - Scheduled CSV/Excel exports by email.
 */
class TF_FR_Extras {

	const PAGE_SEARCH = 'tf-fr-search';
	const CRON        = 'tf_fr_scheduled_exports';
	const SENT_OPT    = 'tf_fr_export_sent';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 10002 );
		add_action( 'admin_post_tf_fr_prepare_all', array( __CLASS__, 'prepare_all' ) );
		add_shortcode( 'tf_form_math', array( __CLASS__, 'math' ) );
		add_shortcode( 'tf_form_chart', array( __CLASS__, 'chart' ) );
		add_action( self::CRON, array( __CLASS__, 'run_exports' ) );
		if ( TF_FR::opt( 'exports', array() ) ) {
			if ( ! wp_next_scheduled( self::CRON ) ) {
				wp_schedule_event( time() + 300, 'hourly', self::CRON );
			}
		} elseif ( wp_next_scheduled( self::CRON ) ) {
			wp_clear_scheduled_hook( self::CRON );
		}
	}

	/* =================== Search across forms =================== */

	public static function menu() {
		add_submenu_page( TF_FR_Admin::parent(), __( 'Search all forms', 'terra-firma' ), __( 'Search all forms', 'terra-firma' ), tf_fr_user_can_view() ? 'read' : 'do_not_allow', self::PAGE_SEARCH, array( __CLASS__, 'search_page' ) );
	}

	private static function visible_forms() {
		$out = array();
		foreach ( GFAPI::get_forms( null, false ) as $f ) {
			if ( tf_fr_user_can_view_form( $f['id'] ) ) {
				$out[ (int) $f['id'] ] = $f;
			}
		}
		return $out;
	}

	public static function search_page() {
		if ( ! tf_fr_user_can_view() ) {
			wp_die( esc_html__( 'You do not have permission to view reports.', 'terra-firma' ) );
		}
		global $wpdb;
		$q       = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$status  = isset( $_GET['status'] ) && in_array( $_GET['status'], array( 'active', 'spam', 'trash' ), true ) ? sanitize_key( $_GET['status'] ) : 'active'; // phpcs:ignore WordPress.Security.NonceVerification
		$forms   = self::visible_forms();
		$missing = array();
		foreach ( $forms as $id => $f ) {
			$st = TF_FR_Indexer::form_state( $id );
			if ( empty( $st['indexed'] ) ) {
				$missing[ $id ] = $f['title'];
			}
		}
		echo '<div class="wrap"><h1>' . esc_html__( 'Search all forms', 'terra-firma' ) . '</h1>';
		if ( isset( $_GET['prepared'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Forms prepared for searching.', 'terra-firma' ) . '</p></div>';
		}
		if ( $missing ) {
			echo '<div class="notice notice-warning"><p>' . esc_html( sprintf( /* translators: %s: form names */ __( 'Not searchable yet: %s.', 'terra-firma' ), implode( ', ', $missing ) ) ) . '</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="tf_fr_prepare_all">' . wp_nonce_field( 'tf_fr_prepare_all', '_wpnonce', true, false ) . '<p><button class="button">' . esc_html__( 'Prepare them now', 'terra-firma' ) . '</button></p></form></div>';
		}
		echo '<form method="get"><input type="hidden" name="page" value="' . esc_attr( self::PAGE_SEARCH ) . '"><p><input type="search" name="q" class="regular-text" value="' . esc_attr( $q ) . '" placeholder="' . esc_attr__( 'Name, email, phone, order number…', 'terra-firma' ) . '" autofocus> ';
		echo '<select name="status"><option value="active"' . selected( $status, 'active', false ) . '>' . esc_html__( 'Active', 'terra-firma' ) . '</option><option value="spam"' . selected( $status, 'spam', false ) . '>' . esc_html__( 'Spam', 'terra-firma' ) . '</option><option value="trash"' . selected( $status, 'trash', false ) . '>' . esc_html__( 'Trash', 'terra-firma' ) . '</option></select> ';
		echo '<button class="button button-primary">' . esc_html__( 'Search', 'terra-firma' ) . '</button></p></form>';

		if ( mb_strlen( $q ) < 2 || ! $forms ) {
			echo '</div>';
			return;
		}
		$rt     = TF_FR_Installer::table( 'rows' );
		$ids    = implode( ',', array_map( 'intval', array_keys( $forms ) ) );
		$needle = '%' . $wpdb->esc_like( mb_strtolower( $q, 'UTF-8' ) ) . '%';
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT entry_id, form_id, date_created, data FROM {$rt} WHERE form_id IN ({$ids}) AND status = %s AND search_text LIKE %s ORDER BY date_created DESC LIMIT 200", $status, $needle ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		/* translators: %d: number of entries */
		echo '<p>' . esc_html( sprintf( _n( '%d entry found.', '%d entries found.', count( $rows ), 'terra-firma' ), count( $rows ) ) . ( 200 === count( $rows ) ? ' ' . __( 'Showing the newest 200.', 'terra-firma' ) : '' ) ) . '</p>';
		if ( ! $rows ) {
			echo '</div>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Form', 'terra-firma' ) . '</th><th>' . esc_html__( 'Entry', 'terra-firma' ) . '</th><th>' . esc_html__( 'Submitted', 'terra-firma' ) . '</th><th>' . esc_html__( 'Matching answers', 'terra-firma' ) . '</th></tr></thead><tbody>';
		$plain = mb_strtolower( $q, 'UTF-8' );
		foreach ( $rows as $r ) {
			$data  = json_decode( (string) $r['data'], true );
			$bits  = array();
			$cols  = array();
			foreach ( TF_FR_Fields::columns( $forms[ $r['form_id'] ] ) as $c ) {
				$cols[ $c['key'] ] = $c['label'];
			}
			foreach ( is_array( $data ) ? $data : array() as $k => $v ) {
				if ( 0 !== strpos( (string) $k, 'f' ) || ! is_scalar( $v ) || '' === (string) $v ) {
					continue;
				}
				$hit = false !== mb_stripos( (string) $v, $plain );
				if ( $hit || count( $bits ) < 2 ) {
					$label  = isset( $cols[ $k ] ) ? $cols[ $k ] : $k;
					$text   = mb_strimwidth( wp_strip_all_tags( (string) $v ), 0, 80, '…' );
					$bits[] = '<span' . ( $hit ? ' style="background:#fff4d1"' : '' ) . '><b>' . esc_html( $label ) . ':</b> ' . esc_html( $text ) . '</span>';
				}
				if ( count( $bits ) >= 4 ) {
					break;
				}
			}
			$entry_url  = admin_url( 'admin.php?page=gf_entries&view=entry&id=' . (int) $r['form_id'] . '&lid=' . (int) $r['entry_id'] );
			$report_url = admin_url( 'admin.php?page=' . TF_FR_Admin::SLUG . '&form=' . (int) $r['form_id'] );
			echo '<tr><td><a href="' . esc_url( $report_url ) . '">' . esc_html( $forms[ $r['form_id'] ]['title'] ) . '</a></td><td><a href="' . esc_url( $entry_url ) . '">#' . (int) $r['entry_id'] . '</a></td><td>' . esc_html( get_date_from_gmt( $r['date_created'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ) . '</td><td>' . implode( ' &middot; ', $bits ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput -- parts escaped above.
		}
		echo '</tbody></table></div>';
	}

	public static function prepare_all() {
		if ( ! tf_fr_user_can_view() || ! check_admin_referer( 'tf_fr_prepare_all' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'terra-firma' ) );
		}
		$start = microtime( true );
		foreach ( array_keys( self::visible_forms() ) as $id ) {
			if ( microtime( true ) - $start > 40 ) {
				break; // Run again for the rest.
			}
			TF_FR_Hub::ensure_indexed( $id );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_SEARCH . '&prepared=1' ) );
		exit;
	}

	/* =================== Shortcodes =================== */

	/** Can this page show numbers from this form? */
	private static function allowed( $form_id ) {
		$list = array_filter( array_map( 'intval', preg_split( '/[\s,]+/', (string) TF_FR::opt( 'public_forms', '' ) ) ) );
		return in_array( (int) $form_id, $list, true ) || tf_fr_user_can_view_form( $form_id );
	}

	/** A TF_FR_Query for shortcode attributes, or null. */
	private static function query( $a ) {
		$fid = absint( $a['form'] );
		if ( ! $fid || ! self::allowed( $fid ) ) {
			return null;
		}
		$form = GFAPI::get_form( $fid );
		if ( ! $form ) {
			return null;
		}
		if ( empty( TF_FR_Indexer::form_state( $fid )['indexed'] ) && ! TF_FR_Hub::ensure_indexed( $fid ) ) {
			return null;
		}
		$config = array(
			'status'  => in_array( $a['status'], array( 'active', 'all' ), true ) ? $a['status'] : 'active',
			'filters' => array(),
		);
		if ( (int) $a['days'] > 0 ) {
			$config['date_from'] = wp_date( 'Y-m-d', time() - ( (int) $a['days'] - 1 ) * DAY_IN_SECONDS );
			$config['date_to']   = wp_date( 'Y-m-d' );
		}
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $a['from'] ) ) {
			$config['date_from'] = $a['from'];
		}
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $a['to'] ) ) {
			$config['date_to'] = $a['to'];
		}
		// filter="4=Yes; 6!=No; 7>10"
		foreach ( array_filter( array_map( 'trim', explode( ';', (string) $a['filter'] ) ) ) as $f ) {
			if ( preg_match( '/^(\d+)\s*(!=|>=|<=|=|>|<|~)\s*(.*)$/', $f, $m ) ) {
				$ops                 = array(
					'='  => 'is',
					'!=' => 'is_not',
					'>'  => 'gt',
					'<'  => 'lt',
					'>=' => 'gt',
					'<=' => 'lt',
					'~'  => 'contains',
				);
				$config['filters'][] = array(
					'key'   => 'f' . $m[1],
					'op'    => $ops[ $m[2] ],
					'value' => trim( $m[3] ),
				);
			}
		}
		return new TF_FR_Query( $form, $config );
	}

	private static function atts( $atts, $tag, $extra ) {
		return shortcode_atts(
			array_merge(
				array(
					'form'   => 0,
					'field'  => '',
					'filter' => '',
					'status' => 'active',
					'days'   => 0,
					'from'   => '',
					'to'     => '',
				),
				$extra
			),
			$atts,
			$tag
		);
	}

	public static function math( $atts ) {
		$a = self::atts(
			$atts,
			'tf_form_math',
			array(
				'op'       => 'count',
				'decimals' => 0,
				'format'   => 'number',
				'prefix'   => '',
				'suffix'   => '',
			)
		);
		$q = self::query( $a );
		if ( ! $q ) {
			return '';
		}
		global $wpdb;
		$op    = strtolower( $a['op'] );
		$rt    = TF_FR_Installer::table( 'rows' );
		$vt    = TF_FR_Installer::table( 'values' );
		$where = $q->where();
		$key   = 'f' . preg_replace( '/[^0-9.]/', '', (string) $a['field'] );
		if ( 'count' === $op || 'f' === $key ) {
			$n = $q->count();
		} else {
			$fn = array(
				'sum'     => 'SUM',
				'avg'     => 'AVG',
				'average' => 'AVG',
				'min'     => 'MIN',
				'max'     => 'MAX',
				'answered' => 'COUNT',
			);
			if ( ! isset( $fn[ $op ] ) ) {
				return '';
			}
			$col = 'answered' === $op ? 'v.entry_id' : 'v.val_num';
			$n   = $wpdb->get_var( "SELECT {$fn[ $op ]}({$col}) FROM {$rt} r JOIN {$vt} v ON v.entry_id = r.entry_id AND " . $wpdb->prepare( 'v.field_key = %s', $key ) . " {$where}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$n   = null === $n ? 0 : (float) $n;
		}
		$dec = max( 0, min( 6, (int) $a['decimals'] ) );
		$out = 'money' === $a['format'] && class_exists( 'GFCommon' ) ? GFCommon::to_money( $n ) : number_format_i18n( (float) $n, $dec );
		return '<span class="tf-form-math">' . esc_html( $a['prefix'] . $out . $a['suffix'] ) . '</span>';
	}

	public static function chart( $atts ) {
		$a = self::atts(
			$atts,
			'tf_form_chart',
			array(
				'type'  => '',
				'title' => '',
				'color' => '',
			)
		);
		if ( ! $a['days'] && ! $a['from'] ) {
			$a['days'] = 30;
		}
		$q = self::query( $a );
		if ( ! $q ) {
			return '';
		}
		$key   = '' !== $a['field'] ? 'f' . preg_replace( '/[^0-9.]/', '', (string) $a['field'] ) : '';
		$type  = $a['type'] ? $a['type'] : ( $key ? 'answers' : 'daily' );
		$stats = $q->stats( 'answers' === $type ? $key : '' );
		$color = sanitize_hex_color( $a['color'] ) ? sanitize_hex_color( $a['color'] ) : (string) TF_FR::opt( 'color_accent', '#2b44c4' );
		$id    = 'tf-fc-' . wp_rand( 1000, 999999 );
		$html  = '<figure class="tf-form-chart" id="' . esc_attr( $id ) . '" style="margin:1em 0">';
		if ( '' !== $a['title'] ) {
			$html .= '<figcaption style="font-weight:600;margin-bottom:.5em">' . esc_html( $a['title'] ) . '</figcaption>';
		}
		if ( 'answers' === $type ) {
			$b = $stats['breakdown'];
			if ( ! $b || ! $b['items'] ) {
				return $html . '<p>' . esc_html__( 'No answers yet.', 'terra-firma' ) . '</p></figure>';
			}
			$max  = max( 1, max( wp_list_pluck( $b['items'], 'count' ) ) );
			$html .= '<table style="width:100%;border-collapse:collapse" role="table"><caption class="screen-reader-text">' . esc_html( $b['label'] ) . '</caption><tbody>';
			foreach ( $b['items'] as $it ) {
				$pct   = $b['answered'] ? round( $it['count'] / $b['answered'] * 100 ) : 0;
				$html .= '<tr><th scope="row" style="text-align:left;font-weight:400;padding:4px 10px 4px 0;width:34%">' . esc_html( '' !== $it['label'] ? $it['label'] : __( '(blank)', 'terra-firma' ) ) . '</th><td style="padding:4px 0"><span style="display:block;height:10px;border-radius:5px;background:' . esc_attr( $color ) . ';width:' . max( 2, round( $it['count'] / $max * 100 ) ) . '%"></span></td><td style="text-align:right;padding:4px 0 4px 10px;white-space:nowrap;font-variant-numeric:tabular-nums">' . esc_html( number_format_i18n( $it['count'] ) . ' · ' . $pct . '%' ) . '</td></tr>';
			}
			return $html . '</tbody></table></figure>';
		}
		$series = $stats['series'];
		$max    = max( 1, max( wp_list_pluck( $series, 'count' ) ) );
		$total  = array_sum( wp_list_pluck( $series, 'count' ) );
		/* translators: 1: number of entries, 2: number of days */
		$label = sprintf( __( '%1$s entries over %2$d days', 'terra-firma' ), number_format_i18n( $total ), count( $series ) );
		$html .= '<div role="img" aria-label="' . esc_attr( $label ) . '" style="display:flex;align-items:flex-end;gap:2px;height:120px">';
		foreach ( $series as $s ) {
			$h     = $s['count'] ? max( 3, round( $s['count'] / $max * 100 ) ) : 1;
			$html .= '<span title="' . esc_attr( wp_date( get_option( 'date_format' ), strtotime( $s['date'] . ' 12:00:00' ) ) . ': ' . $s['count'] ) . '" style="flex:1 1 0;min-width:2px;height:' . $h . '%;border-radius:2px 2px 0 0;background:' . esc_attr( $s['count'] ? $color : '#dcdfe6' ) . '"></span>';
		}
		$first = reset( $series );
		$last  = end( $series );
		$html .= '</div><div style="display:flex;justify-content:space-between;font-size:.85em;opacity:.7;margin-top:4px"><span>' . esc_html( wp_date( 'M j', strtotime( $first['date'] . ' 12:00:00' ) ) ) . '</span><span>' . esc_html( $label ) . '</span><span>' . esc_html( wp_date( 'M j', strtotime( $last['date'] . ' 12:00:00' ) ) ) . '</span></div>';
		return $html . '</figure>';
	}

	/* =================== Scheduled exports =================== */

	/** The start of the period a schedule covers, or null when it isn't due. */
	private static function due( $row, $last ) {
		$tz   = wp_timezone();
		$now  = new DateTimeImmutable( 'now', $tz );
		$hour = (int) ( isset( $row['hour'] ) && '' !== $row['hour'] ? $row['hour'] : 7 );
		switch ( $row['every'] ) {
			case 'weekly':
				$slot = $now->modify( 'monday this week' )->setTime( $hour, 0 );
				$from = $slot->modify( '-7 days' );
				break;
			case 'monthly':
				$slot = $now->modify( 'first day of this month' )->setTime( $hour, 0 );
				$from = $slot->modify( 'first day of last month' )->setTime( 0, 0 );
				break;
			default:
				$slot = $now->setTime( $hour, 0 );
				$from = $slot->modify( '-1 day' )->setTime( 0, 0 );
		}
		if ( $now < $slot || $last >= $slot->getTimestamp() ) {
			return null;
		}
		return array( $from, $slot->modify( '-1 day' ) );
	}

	public static function run_exports() {
		if ( ! class_exists( 'GFAPI' ) ) {
			return;
		}
		$sent = (array) get_option( self::SENT_OPT, array() );
		foreach ( (array) TF_FR::opt( 'exports', array() ) as $i => $row ) {
			$key  = md5( wp_json_encode( $row ) );
			if ( ! isset( $sent[ $key ] ) ) {
				// A new (or changed) schedule starts from its next send time, not by sending the period just gone.
				$sent[ $key ] = time();
				update_option( self::SENT_OPT, $sent, false );
				continue;
			}
			$last = (int) $sent[ $key ];
			$span = self::due( $row, $last );
			if ( ! $span || empty( $row['form'] ) || empty( $row['to'] ) ) {
				continue;
			}
			$sent[ $key ] = time();
			update_option( self::SENT_OPT, $sent, false ); // Mark first, so a failure never sends twice in a loop.
			self::send_export( $row, $span[0], $span[1] );
		}
	}

	private static function send_export( $row, $from, $to ) {
		$form = GFAPI::get_form( (int) $row['form'] );
		if ( ! $form ) {
			return;
		}
		TF_FR_Hub::ensure_indexed( $form['id'] );
		$config = array( 'status' => 'active' );
		if ( 'all' !== ( isset( $row['range'] ) ? $row['range'] : 'period' ) ) {
			$config['date_from'] = $from->format( 'Y-m-d' );
			$config['date_to']   = $to->format( 'Y-m-d' );
		}
		$q    = new TF_FR_Query( $form, $config );
		$cols = $q->columns();
		$keys = array( 'entry_id', 'date_created' );
		foreach ( $cols as $k => $c ) {
			if ( 'field' === $c['group'] ) {
				$keys[] = $k;
			}
		}
		$defs = array();
		foreach ( $keys as $k ) {
			$defs[] = array(
				'label' => $cols[ $k ]['label'],
				'kind'  => $cols[ $k ]['kind'],
			);
		}
		$count = $q->count();
		if ( ! $count && empty( $row['empty'] ) ) {
			return; // Nothing new: don't send an empty file unless asked to.
		}
		$name = sanitize_file_name( sanitize_title( $form['title'] ) . '-' . $from->format( 'Y-m-d' ) . ( $from->format( 'Y-m-d' ) !== $to->format( 'Y-m-d' ) ? '-to-' . $to->format( 'Y-m-d' ) : '' ) );
		$dir  = trailingslashit( get_temp_dir() ) . 'tf-fr-' . wp_generate_password( 12, false );
		wp_mkdir_p( $dir );
		$xlsx = 'xlsx' === ( isset( $row['format'] ) ? $row['format'] : 'csv' ) && TF_FR_XLSX_Writer::supported();
		$path = $dir . '/' . $name . ( $xlsx ? '.xlsx' : '.csv' );
		if ( $xlsx ) {
			$w = new TF_FR_XLSX_Writer( $form['title'] );
			$w->set_columns( $defs );
			$q->each_batch(
				function ( $rows ) use ( $q, $keys, $w ) {
					foreach ( $rows as $r ) {
						$s = $q->shape( $r, $keys );
						$w->add_row( array_values( $s['cells'] ) );
					}
				}
			);
			$w->save( $path );
		} else {
			$fh = fopen( $path, 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			fwrite( $fh, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			fputcsv( $fh, wp_list_pluck( $defs, 'label' ) );
			$q->each_batch(
				function ( $rows ) use ( $q, $keys, $fh ) {
					foreach ( $rows as $r ) {
						$s = $q->shape( $r, $keys );
						fputcsv( $fh, array_map( array( 'TF_FR_Exporter', 'csv_cell' ), array_values( $s['cells'] ) ) );
					}
				}
			);
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		$to_list = array_filter( array_map( 'trim', preg_split( '/[,;\s]+/', (string) $row['to'] ) ), 'is_email' );
		/* translators: 1: form title, 2: number of entries */
		$subject = sprintf( __( '%1$s: %2$d entries', 'terra-firma' ), $form['title'], $count );
		/* translators: 1: number of entries, 2: form title, 3: start date, 4: end date */
		$body = sprintf( __( "Attached: %1\$d entries from “%2\$s” (%3\$s to %4\$s).\n\nSent by Terra Firma Form Reports. Change or stop this under Terra Firma → Form Reports → Scheduled exports.", 'terra-firma' ), $count, $form['title'], wp_date( get_option( 'date_format' ), $from->getTimestamp() ), wp_date( get_option( 'date_format' ), $to->getTimestamp() ) );
		if ( $to_list && file_exists( $path ) ) {
			wp_mail( $to_list, $subject, $body, array(), array( $path ) );
		}
		wp_delete_file( $path );
		@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
	}
}

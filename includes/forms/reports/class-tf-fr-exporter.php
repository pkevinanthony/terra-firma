<?php
defined( 'ABSPATH' ) || exit;

/**
 * Exports the current view (same columns, filters and sort) as CSV or Excel.
 *
 * Runs through admin-post.php rather than REST so the response can be a
 * streamed file download.
 */
class TF_FR_Exporter {

	const BATCH = 500;

	public static function init() {
		add_action( 'admin_post_tf_fr_export', array( __CLASS__, 'handle' ) );
	}

	public static function handle() {
		if ( ! tf_fr_user_can_export() ) {
			wp_die( esc_html__( 'You do not have permission to export entries.', 'terra-firma' ), 403 );
		}
		check_admin_referer( 'tf_fr_export' );

		$form_id = isset( $_POST['form_id'] ) ? absint( $_POST['form_id'] ) : 0;
		$format  = isset( $_POST['format'] ) && 'xlsx' === $_POST['format'] ? 'xlsx' : 'csv';
		$scope   = isset( $_POST['scope'] ) && 'all' === $_POST['scope'] ? 'all' : 'visible';
		$config  = isset( $_POST['config'] ) ? json_decode( wp_unslash( $_POST['config'] ), true ) : array(); // phpcs:ignore

		if ( ! $form_id || ! tf_fr_user_can_view_form( $form_id ) ) {
			wp_die( esc_html__( 'Choose a form you have access to.', 'terra-firma' ), 403 );
		}
		$form = GFAPI::get_form( $form_id );
		if ( ! $form ) {
			wp_die( esc_html__( 'That form no longer exists.', 'terra-firma' ), 404 );
		}

		$query   = new TF_FR_Query( $form, is_array( $config ) ? $config : array() );
		$columns = $query->columns();
		$keys    = 'all' === $scope ? array_keys( $columns ) : $query->config()['columns'];
		$keys    = apply_filters( 'tf_fr_export_columns', $keys, $form, $format );

		$col_defs = array();
		foreach ( $keys as $k ) {
			$col_defs[] = array( 'label' => $columns[ $k ]['label'], 'kind' => $columns[ $k ]['kind'] );
		}

		$filename = sanitize_file_name( sanitize_title( $form['title'] ) . '-' . wp_date( 'Y-m-d-Hi' ) ) . '.' . $format;

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore
		}
		do_action( 'tf_fr_before_export', $form, $query->config(), $format );

		if ( 'xlsx' === $format && TF_FR_XLSX_Writer::supported() ) {
			self::xlsx( $query, $keys, $col_defs, $form, $filename );
		} else {
			if ( 'xlsx' === $format ) {
				$filename = preg_replace( '/\.xlsx$/', '.csv', $filename );
			}
			self::csv( $query, $keys, $col_defs, $filename );
		}
		exit;
	}

	/**
	 * Stream a CSV download. $max limits rows (0 = all). Also used by public share links.
	 */
	public static function csv( TF_FR_Query $query, $keys, $col_defs, $filename, $max = 0 ) {
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'X-Accel-Buffering: no' );

		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" ); // BOM so Excel reads UTF-8.
		fputcsv( $out, wp_list_pluck( $col_defs, 'label' ) );

		$query->each_batch( function ( $rows ) use ( $query, $keys, $out ) {
			foreach ( $rows as $r ) {
				$shaped = $query->shape( $r, $keys );
				$line   = array();
				foreach ( $keys as $k ) {
					$line[] = self::csv_cell( $shaped['cells'][ $k ] );
				}
				fputcsv( $out, $line );
			}
			fflush( $out );
			flush();
		}, self::BATCH, $max );

		fclose( $out );
	}

	/**
	 * Booleans as Yes/No, and neutralise spreadsheet formula injection.
	 */
	public static function csv_cell( $v ) {
		if ( is_bool( $v ) ) {
			return $v ? 'Yes' : 'No';
		}
		$v = (string) $v;
		if ( '' !== $v && in_array( $v[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) && ! is_numeric( $v ) ) {
			$v = "'" . $v;
		}
		return $v;
	}

	protected static function xlsx( TF_FR_Query $query, $keys, $col_defs, $form, $filename ) {
		$writer = new TF_FR_XLSX_Writer( $form['title'] );
		$writer->set_columns( $col_defs );

		$query->each_batch( function ( $rows ) use ( $query, $keys, $writer ) {
			foreach ( $rows as $r ) {
				$shaped = $query->shape( $r, $keys );
				$line   = array();
				foreach ( $keys as $k ) {
					$line[] = $shaped['cells'][ $k ];
				}
				$writer->add_row( $line );
			}
		}, self::BATCH );

		$path = wp_tempnam( $filename );
		if ( ! $writer->save( $path ) ) {
			wp_die( esc_html__( 'The Excel file could not be built on this server. Try CSV instead.', 'terra-firma' ), 500 );
		}

		while ( ob_get_level() ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Content-Length: ' . filesize( $path ) );
		readfile( $path ); // phpcs:ignore
		@unlink( $path ); // phpcs:ignore
	}
}

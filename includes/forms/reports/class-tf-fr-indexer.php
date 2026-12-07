<?php
defined( 'ABSPATH' ) || exit;

/**
 * Keeps the reporting tables in step with Gravity Forms.
 */
class TF_FR_Indexer {

	const BATCH_SIZE = 200;

	public static function init() {
		// entry_created fires for every saved entry (including spam); after_submission re-indexes once add-ons have run.
		add_action( 'gform_entry_created', array( __CLASS__, 'on_entry' ), 99, 2 );
		add_action( 'gform_after_submission', array( __CLASS__, 'on_entry' ), 99, 2 );
		add_action( 'gform_post_add_entry', array( __CLASS__, 'on_entry' ), 99, 2 );
		add_action( 'gform_post_update_entry', array( __CLASS__, 'on_api_update' ), 99, 2 );
		add_action( 'gform_after_update_entry', array( __CLASS__, 'on_admin_update' ), 99, 2 );
		add_action( 'gform_post_update_entry_property', array( __CLASS__, 'on_property' ), 99, 4 );
		add_action( 'gform_delete_entry', array( __CLASS__, 'delete_entry' ), 10, 1 );
		add_action( 'gform_after_delete_form', array( __CLASS__, 'delete_form' ), 10, 1 );
		add_action( 'gform_after_save_form', array( __CLASS__, 'on_form_saved' ), 10, 2 );

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			WP_CLI::add_command( 'tf reports reindex', array( __CLASS__, 'cli_reindex' ) );
		}
	}

	/* ---------- Hooks ---------- */

	public static function on_entry( $entry, $form ) {
		self::index_entry( $entry, $form );
	}

	public static function on_api_update( $entry, $original = null ) {
		self::index_entry( $entry );
	}

	public static function on_admin_update( $form, $entry_id ) {
		self::reindex_entry_id( $entry_id, $form );
	}

	public static function on_property( $entry_id, $property, $value = null, $previous = null ) {
		self::reindex_entry_id( $entry_id );
	}

	public static function on_form_saved( $form, $is_new ) {
		if ( $is_new ) {
			self::mark_indexed( $form['id'] );
			return;
		}
		// Field definitions changed: existing rows still work, but formatting may be stale.
		$state = get_option( 'tf_fr_indexed_forms', array() );
		if ( isset( $state[ $form['id'] ] ) ) {
			$state[ $form['id'] ]['stale'] = true;
			update_option( 'tf_fr_indexed_forms', $state, false );
		}
	}

	/* ---------- Writing ---------- */

	public static function reindex_entry_id( $entry_id, $form = null ) {
		$entry = GFAPI::get_entry( (int) $entry_id );
		if ( is_wp_error( $entry ) || empty( $entry ) ) {
			self::delete_entry( $entry_id );
			return;
		}
		self::index_entry( $entry, $form );
	}

	/**
	 * Build and store the flat row + sortable values for one entry.
	 */
	public static function index_entry( $entry, $form = null ) {
		global $wpdb;

		if ( empty( $entry['id'] ) || empty( $entry['form_id'] ) ) {
			return false;
		}
		if ( ! $form || empty( $form['fields'] ) || (int) $form['id'] !== (int) $entry['form_id'] ) {
			$form = GFAPI::get_form( (int) $entry['form_id'] );
		}
		if ( ! $form ) {
			return false;
		}

		$entry_id = (int) $entry['id'];
		$form_id  = (int) $entry['form_id'];
		$data     = array();
		$search   = array();
		$values   = array();

		foreach ( TF_FR_Fields::reportable_fields( $form ) as $field ) {
			$v   = TF_FR_Fields::field_value( $field, $entry );
			$key = 'f' . $field->id;
			if ( '' === $v['text'] ) {
				continue;
			}
			$data[ $key ] = $v['text'];
			$search[]     = $v['text'];
			$values[]     = array( $key, $v['text'], $v['sort'], $v['num'] );
		}

		$created_by = ! empty( $entry['created_by'] ) ? (int) $entry['created_by'] : null;
		if ( $created_by ) {
			$user = get_userdata( $created_by );
			$data['created_by'] = $user ? $user->display_name : '#' . $created_by;
		}

		$payment_amount = ( isset( $entry['payment_amount'] ) && '' !== $entry['payment_amount'] && null !== $entry['payment_amount'] )
			? (float) $entry['payment_amount'] : null;

		$search_text = function_exists( 'mb_strtolower' ) ? mb_strtolower( implode( ' | ', $search ) . ' | #' . $entry_id, 'UTF-8' ) : strtolower( implode( ' | ', $search ) . ' | #' . $entry_id );

		$row = array(
			'entry_id'       => $entry_id,
			'form_id'        => $form_id,
			'date_created'   => ! empty( $entry['date_created'] ) ? $entry['date_created'] : current_time( 'mysql', true ),
			'date_updated'   => ! empty( $entry['date_updated'] ) ? $entry['date_updated'] : null,
			'status'         => ! empty( $entry['status'] ) ? $entry['status'] : 'active',
			'is_read'        => ! empty( $entry['is_read'] ) ? 1 : 0,
			'is_starred'     => ! empty( $entry['is_starred'] ) ? 1 : 0,
			'created_by'     => $created_by,
			'ip'             => isset( $entry['ip'] ) ? substr( (string) $entry['ip'], 0, 45 ) : null,
			'source_url'     => isset( $entry['source_url'] ) ? (string) $entry['source_url'] : null,
			'payment_status' => ! empty( $entry['payment_status'] ) ? substr( (string) $entry['payment_status'], 0, 30 ) : null,
			'payment_amount' => $payment_amount,
			'data'           => wp_json_encode( (object) $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
			'search_text'    => $search_text,
			'indexed_at'     => current_time( 'mysql', true ),
		);

		$row = apply_filters( 'tf_fr_index_row', $row, $entry, $form );

		$wpdb->replace( TF_FR_Installer::table( 'rows' ), $row );

		$values_table = TF_FR_Installer::table( 'values' );
		$wpdb->delete( $values_table, array( 'entry_id' => $entry_id ), array( '%d' ) );

		if ( $values ) {
			$placeholders = array();
			$args         = array();
			foreach ( $values as $v ) {
				$placeholders[] = '(%d,%d,%s,%s,' . ( null === $v[2] ? 'NULL' : '%s' ) . ',' . ( null === $v[3] ? 'NULL' : '%f' ) . ')';
				$args[]         = $entry_id;
				$args[]         = $form_id;
				$args[]         = $v[0];
				$args[]         = $v[1];
				if ( null !== $v[2] ) {
					$args[] = $v[2];
				}
				if ( null !== $v[3] ) {
					$args[] = $v[3];
				}
			}
			$sql = "INSERT INTO {$values_table} (entry_id, form_id, field_key, val_text, val_sort, val_num) VALUES " . implode( ',', $placeholders );
			$wpdb->query( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore
		}

		do_action( 'tf_fr_entry_indexed', $entry_id, $form_id );
		return true;
	}

	public static function delete_entry( $entry_id ) {
		global $wpdb;
		$wpdb->delete( TF_FR_Installer::table( 'rows' ), array( 'entry_id' => (int) $entry_id ), array( '%d' ) );
		$wpdb->delete( TF_FR_Installer::table( 'values' ), array( 'entry_id' => (int) $entry_id ), array( '%d' ) );
	}

	public static function delete_form( $form_id ) {
		global $wpdb;
		$form_id = (int) $form_id;
		$wpdb->delete( TF_FR_Installer::table( 'rows' ), array( 'form_id' => $form_id ), array( '%d' ) );
		$wpdb->delete( TF_FR_Installer::table( 'values' ), array( 'form_id' => $form_id ), array( '%d' ) );
		$wpdb->delete( TF_FR_Installer::table( 'views' ), array( 'form_id' => $form_id ), array( '%d' ) );
		$state = get_option( 'tf_fr_indexed_forms', array() );
		unset( $state[ $form_id ] );
		update_option( 'tf_fr_indexed_forms', $state, false );
	}

	/* ---------- Backfill ---------- */

	/**
	 * Index one batch of a form's existing entries, oldest first.
	 * Page 0 clears the form's rows so the rebuild starts clean.
	 *
	 * @return array{processed:int,total:int,done:bool,next_page:int}
	 */
	public static function reindex_batch( $form_id, $page = 0, $size = self::BATCH_SIZE ) {
		global $wpdb;
		$form_id = (int) $form_id;
		$page    = max( 0, (int) $page );
		$form    = GFAPI::get_form( $form_id );
		if ( ! $form ) {
			return new WP_Error( 'tf_fr_no_form', __( 'Form not found.', 'terra-firma' ), array( 'status' => 404 ) );
		}

		if ( 0 === $page ) {
			$wpdb->delete( TF_FR_Installer::table( 'rows' ), array( 'form_id' => $form_id ), array( '%d' ) );
			$wpdb->delete( TF_FR_Installer::table( 'values' ), array( 'form_id' => $form_id ), array( '%d' ) );
		}

		$criteria = array();
		$total    = (int) GFAPI::count_entries( $form_id, $criteria );
		$entries  = GFAPI::get_entries(
			$form_id,
			$criteria,
			array( 'key' => 'id', 'direction' => 'ASC' ),
			array( 'offset' => $page * $size, 'page_size' => $size )
		);
		if ( is_wp_error( $entries ) ) {
			return $entries;
		}

		foreach ( $entries as $entry ) {
			self::index_entry( $entry, $form );
		}

		$processed = min( $total, $page * $size + count( $entries ) );
		$done      = count( $entries ) < $size || $processed >= $total;
		if ( $done ) {
			self::mark_indexed( $form_id );
		}

		return array(
			'processed' => $processed,
			'total'     => $total,
			'done'      => $done,
			'next_page' => $page + 1,
		);
	}

	public static function mark_indexed( $form_id ) {
		$state                    = get_option( 'tf_fr_indexed_forms', array() );
		$state[ (int) $form_id ] = array( 'at' => time(), 'stale' => false );
		update_option( 'tf_fr_indexed_forms', $state, false );
	}

	public static function form_state( $form_id ) {
		$state = get_option( 'tf_fr_indexed_forms', array() );
		if ( ! isset( $state[ (int) $form_id ] ) ) {
			return array( 'indexed' => false, 'stale' => false, 'at' => null );
		}
		return array(
			'indexed' => true,
			'stale'   => ! empty( $state[ (int) $form_id ]['stale'] ),
			'at'      => $state[ (int) $form_id ]['at'],
		);
	}

	/**
	 * wp tf reports reindex [--form=<id>]
	 */
	public static function cli_reindex( $args, $assoc ) {
		$forms = ! empty( $assoc['form'] ) ? array( array( 'id' => (int) $assoc['form'] ) ) : GFAPI::get_forms();
		foreach ( $forms as $form ) {
			$page = 0;
			do {
				$r = self::reindex_batch( $form['id'], $page );
				if ( is_wp_error( $r ) ) {
					WP_CLI::warning( "Form {$form['id']}: " . $r->get_error_message() );
					break;
				}
				WP_CLI::log( sprintf( 'Form %d: %d / %d', $form['id'], $r['processed'], $r['total'] ) );
				$page = $r['next_page'];
			} while ( ! $r['done'] );
		}
		WP_CLI::success( 'Reporting index rebuilt.' );
	}
}

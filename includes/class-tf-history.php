<?php
/**
 * Keeps the last 20 settings changes, each with a full snapshot of the
 * settings before it, so any change can be undone.
 */

defined( 'ABSPATH' ) || exit;

class TF_History {

	const OPTION = 'tf_history';
	const KEEP   = 20;

	/** Optional label for the next recorded change (presets, restores, imports). */
	public static $context = '';

	public static function init() {
		add_action( 'update_option_' . TF_OPTION, array( __CLASS__, 'on_update' ), 10, 2 );
		add_action( 'add_option_' . TF_OPTION, array( __CLASS__, 'on_add' ), 10, 2 );
	}

	public static function on_add( $option, $value ) {
		self::record( array(), $value );
	}

	public static function on_update( $old, $new ) {
		self::record( is_array( $old ) ? $old : array(), is_array( $new ) ? $new : array() );
	}

	/** @return array List of changed module ids and a readable summary. */
	public static function diff( $old, $new ) {
		$om = isset( $old['modules'] ) ? (array) $old['modules'] : array();
		$nm = isset( $new['modules'] ) ? (array) $new['modules'] : array();
		$on = array();
		$off = array();
		$changed = array();
		foreach ( array_unique( array_merge( array_keys( $om ), array_keys( $nm ) ) ) as $id ) {
			$a  = isset( $om[ $id ] ) ? (array) $om[ $id ] : array();
			$b  = isset( $nm[ $id ] ) ? (array) $nm[ $id ] : array();
			$ae = ! empty( $a['enabled'] );
			$be = ! empty( $b['enabled'] );
			if ( ! $ae && $be ) {
				$on[] = $id;
			} elseif ( $ae && ! $be ) {
				$off[] = $id;
			}
			unset( $a['enabled'], $b['enabled'] );
			if ( $a && $b && $a != $b && ( $ae || $be ) ) { // phpcs:ignore Universal.Operators.StrictComparisons -- array equality.
				$changed[] = $id;
			}
		}
		$name = function ( $id ) {
			$m = TF_Plugin::instance()->module( $id );
			return $m ? $m->title() : $id;
		};
		$parts = array();
		$list  = function ( $ids ) use ( $name ) {
			$names = array_map( $name, array_slice( $ids, 0, 3 ) );
			$more  = count( $ids ) - 3;
			/* translators: %d: number of other modules */
			return implode( ', ', $names ) . ( $more > 0 ? ' ' . sprintf( __( 'and %d more', 'terra-firma' ), $more ) : '' );
		};
		if ( $on ) {
			/* translators: %s: module names */
			$parts[] = sprintf( __( 'Turned on %s', 'terra-firma' ), $list( $on ) );
		}
		if ( $off ) {
			/* translators: %s: module names */
			$parts[] = sprintf( __( 'Turned off %s', 'terra-firma' ), $list( $off ) );
		}
		if ( $changed ) {
			/* translators: %s: module names */
			$parts[] = sprintf( __( 'Changed settings for %s', 'terra-firma' ), $list( $changed ) );
		}
		return array(
			'modules' => array_values( array_unique( array_merge( $on, $off, $changed ) ) ),
			'summary' => implode( ' · ', $parts ),
		);
	}

	public static function record( $old, $new ) {
		$d       = self::diff( $old, $new );
		$summary = self::$context ? self::$context : $d['summary'];
		self::$context = '';
		if ( '' === $summary ) {
			return;
		}
		$entries = self::all();
		array_unshift(
			$entries,
			array(
				'id'      => wp_generate_password( 10, false ),
				'time'    => time(),
				'user'    => get_current_user_id(),
				'summary' => $summary,
				'modules' => $d['modules'],
				// Secrets are left out; restoring keeps the site's current ones.
				'before'  => class_exists( 'TF_Secrets' ) ? TF_Secrets::strip_settings( $old ) : $old,
			)
		);
		update_option( self::OPTION, array_slice( $entries, 0, self::KEEP ), false );
	}

	public static function all() {
		$h = get_option( self::OPTION, array() );
		return is_array( $h ) ? $h : array();
	}

	/** Module ids changed within the last $days days. */
	public static function recently_changed( $days = 7 ) {
		$ids = array();
		foreach ( self::all() as $e ) {
			if ( $e['time'] >= time() - $days * DAY_IN_SECONDS ) {
				$ids = array_merge( $ids, (array) $e['modules'] );
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/** @return bool */
	public static function restore( $entry_id ) {
		foreach ( self::all() as $e ) {
			if ( $e['id'] === $entry_id ) {
				/* translators: %s: date and time */
				self::$context = sprintf( __( 'Restored settings from before %s', 'terra-firma' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $e['time'] ) );
				update_option( TF_OPTION, $e['before'] );
				TF_Settings::flush();
				return true;
			}
		}
		return false;
	}
}

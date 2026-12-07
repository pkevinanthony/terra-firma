<?php
defined( 'ABSPATH' ) || exit;

/**
 * Saved report views: a named set of columns, sort and filters.
 * Private to their creator unless shared with everyone who can see reports.
 */
class TF_FR_Views {

	/** Config keys a view may store. */
	const KEYS = array( 'columns', 'sort', 'search', 'status', 'starred', 'unread', 'date_from', 'date_to', 'range', 'filters', 'per_page', 'breakdown' );

	public static function sanitize_config( $config ) {
		$config = is_array( $config ) ? array_intersect_key( $config, array_flip( self::KEYS ) ) : array();
		// Round-trip through JSON so only plain data is stored.
		$json = wp_json_encode( $config );
		return strlen( $json ) > 20000 ? array() : json_decode( $json, true );
	}

	public static function list_for( $form_id, $user_id ) {
		global $wpdb;
		$t    = TF_FR_Installer::table( 'views' );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE form_id = %d AND (user_id = %d OR is_shared = 1) ORDER BY name ASC", $form_id, $user_id ), ARRAY_A ); // phpcs:ignore
		return array_map( array( __CLASS__, 'shape' ), $rows );
	}

	public static function get( $id ) {
		global $wpdb;
		$t   = TF_FR_Installer::table( 'views' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore
		return $row ? self::shape( $row ) : null;
	}

	public static function create( $form_id, $user_id, $name, $config, $shared ) {
		global $wpdb;
		$now = current_time( 'mysql', true );
		$wpdb->insert(
			TF_FR_Installer::table( 'views' ),
			array(
				'form_id'    => (int) $form_id,
				'user_id'    => (int) $user_id,
				'name'       => self::clean_name( $name ),
				'config'     => wp_json_encode( self::sanitize_config( $config ) ),
				'is_shared'  => $shared ? 1 : 0,
				'created_at' => $now,
				'updated_at' => $now,
			)
		);
		return self::get( $wpdb->insert_id );
	}

	public static function update( $id, $fields ) {
		global $wpdb;
		$data = array( 'updated_at' => current_time( 'mysql', true ) );
		if ( isset( $fields['name'] ) ) {
			$data['name'] = self::clean_name( $fields['name'] );
		}
		if ( isset( $fields['config'] ) ) {
			$data['config'] = wp_json_encode( self::sanitize_config( $fields['config'] ) );
		}
		if ( isset( $fields['shared'] ) ) {
			$data['is_shared'] = $fields['shared'] ? 1 : 0;
		}
		$wpdb->update( TF_FR_Installer::table( 'views' ), $data, array( 'id' => (int) $id ) );
		return self::get( $id );
	}

	public static function delete( $id ) {
		global $wpdb;
		return (bool) $wpdb->delete( TF_FR_Installer::table( 'views' ), array( 'id' => (int) $id ), array( '%d' ) );
	}

	public static function can_edit( $view, $user_id ) {
		return $view && ( (int) $view['user_id'] === (int) $user_id || current_user_can( 'manage_options' ) );
	}

	protected static function clean_name( $name ) {
		$name = sanitize_text_field( (string) $name );
		$name = '' === $name ? __( 'Untitled view', 'terra-firma' ) : $name;
		return function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 120 ) : substr( $name, 0, 120 );
	}

	protected static function shape( $row ) {
		$config = json_decode( (string) $row['config'], true );
		return array(
			'id'      => (int) $row['id'],
			'form_id' => (int) $row['form_id'],
			'user_id' => (int) $row['user_id'],
			'name'    => $row['name'],
			'config'  => is_array( $config ) ? $config : array(),
			'shared'  => (bool) $row['is_shared'],
			'mine'    => (int) $row['user_id'] === get_current_user_id(),
		);
	}
}

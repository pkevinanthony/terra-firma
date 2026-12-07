<?php
defined( 'ABSPATH' ) || exit;

/**
 * REST API used by the dashboard. Namespace: tf-fr/v1
 * Cookie-authenticated (wp_rest nonce) like the rest of wp-admin.
 */
class TF_FR_Rest {

	const NS = 'tf-fr/v1';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes() {
		$form_id = array(
			'id' => array( 'validate_callback' => function ( $v ) { return is_numeric( $v ); } ),
		);

		register_rest_route( self::NS, '/forms', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'forms' ),
			'permission_callback' => 'tf_fr_user_can_view',
		) );

		register_rest_route( self::NS, '/forms/(?P<id>\d+)/columns', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'columns' ),
			'permission_callback' => array( __CLASS__, 'can_view_form' ),
			'args'                => $form_id,
		) );

		register_rest_route( self::NS, '/forms/(?P<id>\d+)/query', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'query' ),
			'permission_callback' => array( __CLASS__, 'can_view_form' ),
			'args'                => $form_id,
		) );

		register_rest_route( self::NS, '/forms/(?P<id>\d+)/stats', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'stats' ),
			'permission_callback' => array( __CLASS__, 'can_view_form' ),
			'args'                => $form_id,
		) );

		register_rest_route( self::NS, '/forms/(?P<id>\d+)/pulse', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'pulse' ),
			'permission_callback' => array( __CLASS__, 'can_view_form' ),
			'args'                => $form_id,
		) );

		register_rest_route( self::NS, '/forms/(?P<id>\d+)/reindex', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'reindex' ),
			'permission_callback' => array( __CLASS__, 'can_view_form' ),
			'args'                => $form_id,
		) );

		register_rest_route( self::NS, '/forms/(?P<id>\d+)/views', array(
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'views_list' ),
				'permission_callback' => array( __CLASS__, 'can_view_form' ),
				'args'                => $form_id,
			),
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'views_create' ),
				'permission_callback' => array( __CLASS__, 'can_view_form' ),
				'args'                => $form_id,
			),
		) );

		register_rest_route( self::NS, '/views/(?P<id>\d+)', array(
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'views_update' ),
				'permission_callback' => 'tf_fr_user_can_view',
			),
			array(
				'methods'             => 'DELETE',
				'callback'            => array( __CLASS__, 'views_delete' ),
				'permission_callback' => 'tf_fr_user_can_view',
			),
		) );

		register_rest_route( self::NS, '/entries/(?P<id>\d+)', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'entry' ),
			'permission_callback' => 'tf_fr_user_can_view',
		) );

		register_rest_route( self::NS, '/entries/(?P<id>\d+)/flags', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'entry_flags' ),
			'permission_callback' => function () {
				return current_user_can( 'gravityforms_edit_entries' ) || current_user_can( 'manage_options' );
			},
		) );

		register_rest_route( self::NS, '/prefs', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'prefs' ),
			'permission_callback' => 'tf_fr_user_can_view',
		) );
	}

	/* ---------- Permissions & helpers ---------- */

	public static function can_view_form( WP_REST_Request $req ) {
		return tf_fr_user_can_view_form( (int) $req['id'] );
	}

	protected static function form_or_error( $id ) {
		$form = GFAPI::get_form( (int) $id );
		if ( ! $form ) {
			return new WP_Error( 'tf_fr_no_form', __( 'That form no longer exists.', 'terra-firma' ), array( 'status' => 404 ) );
		}
		return $form;
	}

	protected static function body( WP_REST_Request $req ) {
		$body = $req->get_json_params();
		return is_array( $body ) ? $body : array();
	}

	/* ---------- Forms & columns ---------- */

	public static function forms() {
		global $wpdb;
		$rt     = TF_FR_Installer::table( 'rows' );
		$counts = array();
		foreach ( $wpdb->get_results( "SELECT form_id, COUNT(*) AS c FROM {$rt} WHERE status = 'active' GROUP BY form_id", ARRAY_A ) as $r ) { // phpcs:ignore
			$counts[ (int) $r['form_id'] ] = (int) $r['c'];
		}

		$out = array();
		foreach ( GFAPI::get_forms( true, false, 'title' ) as $form ) {
			if ( ! tf_fr_user_can_view_form( $form['id'] ) ) {
				continue;
			}
			$state = TF_FR_Indexer::form_state( $form['id'] );
			$out[] = array(
				'id'      => (int) $form['id'],
				'title'   => $form['title'],
				'entries' => isset( $counts[ $form['id'] ] ) ? $counts[ $form['id'] ] : 0,
				'indexed' => $state['indexed'],
				'stale'   => $state['stale'],
			);
		}
		return rest_ensure_response( $out );
	}

	public static function columns( WP_REST_Request $req ) {
		$form = self::form_or_error( $req['id'] );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		$cols = TF_FR_Fields::columns( $form );
		return rest_ensure_response( array(
			'form'     => array( 'id' => (int) $form['id'], 'title' => $form['title'] ),
			'columns'  => $cols,
			'defaults' => TF_FR_Query::default_columns( $cols ),
			'state'    => TF_FR_Indexer::form_state( $form['id'] ),
		) );
	}

	/* ---------- Data ---------- */

	public static function query( WP_REST_Request $req ) {
		$form = self::form_or_error( $req['id'] );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		$q = new TF_FR_Query( $form, self::body( $req ) );
		return rest_ensure_response( $q->results() );
	}

	public static function stats( WP_REST_Request $req ) {
		$form = self::form_or_error( $req['id'] );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		$body = self::body( $req );
		$q    = new TF_FR_Query( $form, $body );
		return rest_ensure_response( $q->stats( isset( $body['breakdown'] ) ? (string) $body['breakdown'] : '' ) );
	}

	public static function pulse( WP_REST_Request $req ) {
		$res = rest_ensure_response( TF_FR_Query::pulse( (int) $req['id'] ) );
		$res->header( 'Cache-Control', 'no-store' );
		return $res;
	}

	public static function reindex( WP_REST_Request $req ) {
		$body = self::body( $req );
		$page = isset( $body['page'] ) ? (int) $body['page'] : 0;
		return rest_ensure_response( TF_FR_Indexer::reindex_batch( (int) $req['id'], $page ) );
	}

	/**
	 * Every column for one entry, for the detail drawer.
	 */
	public static function entry( WP_REST_Request $req ) {
		global $wpdb;
		$rt  = TF_FR_Installer::table( 'rows' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$rt} WHERE entry_id = %d", (int) $req['id'] ), ARRAY_A ); // phpcs:ignore
		if ( ! $row || ! tf_fr_user_can_view_form( $row['form_id'] ) ) {
			return new WP_Error( 'tf_fr_no_entry', __( 'Entry not found.', 'terra-firma' ), array( 'status' => 404 ) );
		}
		$form = self::form_or_error( $row['form_id'] );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		$q     = new TF_FR_Query( $form, array() );
		$keys  = array_keys( $q->columns() );
		$shape = $q->shape( $row, $keys );

		$shape['admin_url'] = admin_url( sprintf( 'admin.php?page=gf_entries&view=entry&id=%d&lid=%d', $row['form_id'], $row['entry_id'] ) );
		return rest_ensure_response( $shape );
	}

	public static function entry_flags( WP_REST_Request $req ) {
		$id    = (int) $req['id'];
		$entry = GFAPI::get_entry( $id );
		if ( is_wp_error( $entry ) || ! tf_fr_user_can_view_form( $entry['form_id'] ) ) {
			return new WP_Error( 'tf_fr_no_entry', __( 'Entry not found.', 'terra-firma' ), array( 'status' => 404 ) );
		}
		$body = self::body( $req );
		foreach ( array( 'is_starred', 'is_read' ) as $prop ) {
			if ( isset( $body[ $prop ] ) ) {
				GFAPI::update_entry_property( $id, $prop, $body[ $prop ] ? 1 : 0 );
			}
		}
		TF_FR_Indexer::reindex_entry_id( $id );
		return rest_ensure_response( array( 'ok' => true ) );
	}

	/* ---------- Views & preferences ---------- */

	public static function views_list( WP_REST_Request $req ) {
		return rest_ensure_response( TF_FR_Views::list_for( (int) $req['id'], get_current_user_id() ) );
	}

	public static function views_create( WP_REST_Request $req ) {
		$b = self::body( $req );
		return rest_ensure_response( TF_FR_Views::create(
			(int) $req['id'],
			get_current_user_id(),
			isset( $b['name'] ) ? $b['name'] : '',
			isset( $b['config'] ) ? $b['config'] : array(),
			! empty( $b['shared'] )
		) );
	}

	public static function views_update( WP_REST_Request $req ) {
		$view = TF_FR_Views::get( (int) $req['id'] );
		if ( ! TF_FR_Views::can_edit( $view, get_current_user_id() ) ) {
			return new WP_Error( 'tf_fr_forbidden', __( 'Only the person who saved this view can change it.', 'terra-firma' ), array( 'status' => 403 ) );
		}
		return rest_ensure_response( TF_FR_Views::update( $view['id'], self::body( $req ) ) );
	}

	public static function views_delete( WP_REST_Request $req ) {
		$view = TF_FR_Views::get( (int) $req['id'] );
		if ( ! TF_FR_Views::can_edit( $view, get_current_user_id() ) ) {
			return new WP_Error( 'tf_fr_forbidden', __( 'Only the person who saved this view can delete it.', 'terra-firma' ), array( 'status' => 403 ) );
		}
		return rest_ensure_response( array( 'deleted' => TF_FR_Views::delete( $view['id'] ) ) );
	}

	/**
	 * Remember the last form + working config per user so the page reopens where they left off.
	 */
	public static function prefs( WP_REST_Request $req ) {
		$b       = self::body( $req );
		$form_id = isset( $b['form_id'] ) ? (int) $b['form_id'] : 0;
		$prefs   = get_user_meta( get_current_user_id(), 'tf_fr_last_view', true );
		$prefs   = is_array( $prefs ) ? $prefs : array();

		$prefs['form_id'] = $form_id;
		if ( $form_id && isset( $b['config'] ) ) {
			$prefs['configs'][ $form_id ] = TF_FR_Views::sanitize_config( $b['config'] );
		}
		update_user_meta( get_current_user_id(), 'tf_fr_last_view', $prefs );
		return rest_ensure_response( array( 'ok' => true ) );
	}
}

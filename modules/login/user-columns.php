<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_User_Columns extends TF_Module {

	public $id       = 'user_columns';
	public $category = 'login';

	const META = 'tf_last_login';

	public function title() {
		return __( 'Registration & Last Login Columns', 'terra-firma' );
	}

	public function description() {
		return __( 'Adds sortable “Registered” and “Last login” columns to the Users list. Last login is recorded from the moment this module is on.', 'terra-firma' );
	}

	public function init() {
		add_action( 'wp_login', array( $this, 'record' ), 10, 2 );
		add_filter( 'manage_users_columns', array( $this, 'columns' ) );
		add_filter( 'manage_users_custom_column', array( $this, 'cell' ), 10, 3 );
		add_filter( 'manage_users_sortable_columns', array( $this, 'sortable' ) );
		add_action( 'pre_get_users', array( $this, 'sort' ) );
	}

	public function record( $login, $user ) {
		update_user_meta( $user->ID, self::META, time() );
	}

	public function columns( $cols ) {
		$cols['tf_registered'] = __( 'Registered', 'terra-firma' );
		$cols['tf_last_login'] = __( 'Last login', 'terra-firma' );
		return $cols;
	}

	public function cell( $out, $col, $user_id ) {
		$fmt = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		if ( 'tf_registered' === $col ) {
			$u = get_userdata( $user_id );
			return $u ? esc_html( wp_date( $fmt, strtotime( $u->user_registered . ' UTC' ) ) ) : '';
		}
		if ( 'tf_last_login' === $col ) {
			$t = (int) get_user_meta( $user_id, self::META, true );
			return $t ? esc_html( wp_date( $fmt, $t ) ) : '<span aria-hidden="true">—</span>';
		}
		return $out;
	}

	public function sortable( $cols ) {
		$cols['tf_registered'] = 'registered';
		$cols['tf_last_login'] = 'tf_last_login';
		return $cols;
	}

	public function sort( $query ) {
		if ( is_admin() && 'tf_last_login' === $query->get( 'orderby' ) ) {
			$query->set( 'meta_key', self::META );
			$query->set( 'orderby', 'meta_value_num' );
		}
	}
}

return new TF_Mod_User_Columns();

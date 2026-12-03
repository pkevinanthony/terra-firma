<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Multiple_User_Roles extends TF_Module {

	public $id       = 'multiple_user_roles';
	public $category = 'login';

	public function title() {
		return __( 'Multiple User Roles', 'terra-firma' );
	}

	public function description() {
		return __( 'Give a user more than one role (for example Author and Shop Manager). The single Role dropdown on user profiles becomes a set of checkboxes.', 'terra-firma' );
	}

	public function init() {
		add_action( 'edit_user_profile', array( $this, 'field' ), 1 );
		add_action( 'user_new_form', array( $this, 'field_new' ) );
		add_action( 'profile_update', array( $this, 'save' ), 20 );
		add_action( 'user_register', array( $this, 'save' ), 20 );
		add_filter( 'manage_users_columns', array( $this, 'columns' ) );
		add_filter( 'manage_users_custom_column', array( $this, 'cell' ), 10, 3 );
	}

	private function checkboxes( $current ) {
		wp_nonce_field( 'tf_multi_roles', 'tf_multi_roles_nonce' );
		echo '<table class="form-table" role="presentation"><tr><th>' . esc_html__( 'Roles', 'terra-firma' ) . '</th><td>';
		foreach ( get_editable_roles() as $key => $r ) {
			echo '<label style="display:block"><input type="checkbox" name="tf_roles[]" value="' . esc_attr( $key ) . '"' . checked( in_array( $key, $current, true ), true, false ) . ' /> ' . esc_html( translate_user_role( $r['name'] ) ) . '</label>';
		}
		echo '</td></tr></table>';
		// Hide the core single-role dropdown; ours takes over.
		echo '<script>document.addEventListener("DOMContentLoaded",function(){var r=document.querySelector("tr.user-role-wrap, select#role");if(r){(r.closest("tr")||r).style.display="none";}});</script>';
	}

	public function field( $user ) {
		if ( current_user_can( 'promote_user', $user->ID ) && get_current_user_id() !== $user->ID ) {
			echo '<h2>' . esc_html__( 'Roles', 'terra-firma' ) . '</h2>';
			$this->checkboxes( (array) $user->roles );
		}
	}

	public function field_new() {
		if ( current_user_can( 'promote_users' ) ) {
			$this->checkboxes( array( get_option( 'default_role' ) ) );
		}
	}

	public function save( $user_id ) {
		if ( ! isset( $_POST['tf_multi_roles_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tf_multi_roles_nonce'] ) ), 'tf_multi_roles' ) ) {
			return;
		}
		if ( ! current_user_can( 'promote_user', $user_id ) || get_current_user_id() === (int) $user_id ) {
			return;
		}
		$editable = array_keys( get_editable_roles() );
		$wanted   = isset( $_POST['tf_roles'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['tf_roles'] ) ) : array();
		$wanted   = array_values( array_intersect( $wanted, $editable ) );
		if ( ! $wanted ) {
			return; // Never leave someone with no role by accident.
		}
		$user = get_userdata( $user_id );
		// Keep roles the editor isn't allowed to manage.
		$keep = array_diff( (array) $user->roles, $editable );
		remove_action( 'profile_update', array( $this, 'save' ), 20 );
		$user->set_role( array_shift( $wanted ) );
		foreach ( array_merge( $wanted, $keep ) as $r ) {
			$user->add_role( $r );
		}
		add_action( 'profile_update', array( $this, 'save' ), 20 );
	}

	public function columns( $cols ) {
		if ( isset( $cols['role'] ) ) {
			$cols['role'] = __( 'Roles', 'terra-firma' );
		}
		return $cols;
	}

	public function cell( $out, $col, $user_id ) {
		return $out;
	}
}

return new TF_Mod_Multiple_User_Roles();

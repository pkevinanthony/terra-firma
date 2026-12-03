<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Disable_User_Account extends TF_Module {

	public $id       = 'disable_user_account';
	public $category = 'login';

	const META = 'tf_account_disabled';

	public function title() {
		return __( 'Disable User Accounts', 'terra-firma' );
	}

	public function description() {
		return __( 'Adds a “Disable this account” checkbox to user profiles. Disabled users are logged out everywhere and can’t log in, but their content stays. You can’t disable your own account.', 'terra-firma' );
	}

	public function init() {
		add_action( 'edit_user_profile', array( $this, 'field' ) );
		add_action( 'edit_user_profile_update', array( $this, 'save' ) );
		add_filter( 'authenticate', array( $this, 'block' ), 100, 1 );
		add_filter( 'manage_users_columns', array( $this, 'column' ) );
		add_filter( 'manage_users_custom_column', array( $this, 'cell' ), 10, 3 );
	}

	public function field( $user ) {
		if ( ! current_user_can( 'edit_users' ) || get_current_user_id() === $user->ID ) {
			return;
		}
		wp_nonce_field( 'tf_disable_user_' . $user->ID, 'tf_disable_user_nonce' );
		?>
		<h2><?php esc_html_e( 'Account status', 'terra-firma' ); ?></h2>
		<table class="form-table" role="presentation"><tr>
			<th scope="row"><?php esc_html_e( 'Disable account', 'terra-firma' ); ?></th>
			<td><label><input type="checkbox" name="tf_account_disabled" value="1" <?php checked( (bool) get_user_meta( $user->ID, self::META, true ) ); ?> />
				<?php esc_html_e( 'Block this user from logging in and end their current sessions', 'terra-firma' ); ?></label></td>
		</tr></table>
		<?php
	}

	public function save( $user_id ) {
		if ( ! isset( $_POST['tf_disable_user_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tf_disable_user_nonce'] ) ), 'tf_disable_user_' . $user_id ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_user', $user_id ) || get_current_user_id() === (int) $user_id ) {
			return;
		}
		if ( ! empty( $_POST['tf_account_disabled'] ) ) {
			update_user_meta( $user_id, self::META, 1 );
			WP_Session_Tokens::get_instance( $user_id )->destroy_all();
		} else {
			delete_user_meta( $user_id, self::META );
		}
	}

	public function block( $user ) {
		if ( $user instanceof WP_User && get_user_meta( $user->ID, self::META, true ) ) {
			return new WP_Error( 'tf_account_disabled', __( '<strong>Error:</strong> This account has been disabled.', 'terra-firma' ) );
		}
		return $user;
	}

	public function column( $cols ) {
		$cols['tf_status'] = __( 'Status', 'terra-firma' );
		return $cols;
	}

	public function cell( $out, $col, $user_id ) {
		if ( 'tf_status' === $col ) {
			return get_user_meta( $user_id, self::META, true )
				? '<span style="color:#b32d2e">' . esc_html__( 'Disabled', 'terra-firma' ) . '</span>'
				: esc_html__( 'Active', 'terra-firma' );
		}
		return $out;
	}
}

return new TF_Mod_Disable_User_Account();

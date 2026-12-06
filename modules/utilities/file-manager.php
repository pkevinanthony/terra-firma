<?php
defined( 'ABSPATH' ) || exit;

/**
 * File Manager: browse and manage files in wp-content from the dashboard,
 * behind a second check (an authenticator code, or a code emailed to you).
 * The screen itself lives in includes/files/class-tf-files-admin.php.
 */
class TF_Mod_File_Manager extends TF_Module {

	public $id       = 'file_manager';
	public $category = 'utilities';

	const CRON = 'tf_fm_trash_cleanup';

	public function title() {
		return __( 'File Manager', 'terra-firma' );
	}

	public function description() {
		return __( 'Browse, edit, upload, zip and delete files in wp-content right from the dashboard — themes, plugins and uploads. Opening it needs a second check — a code emailed to you, your authenticator app, or a File Manager password you choose — deleted files go to Trash, and edits keep the previous version.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array(
				'key'         => 'users',
				'type'        => 'text',
				'label'       => __( 'Only these administrators (usernames)', 'terra-firma' ),
				'default'     => '',
				'placeholder' => 'kevin, sarah',
				'description' => __( 'Blank lets every administrator use it. Separate names with commas.', 'terra-firma' ),
			),
			array(
				'key'         => 'verify',
				'type'        => 'select',
				'label'       => __( 'Second check', 'terra-firma' ),
				'options'     => array(
					'auto'     => __( 'Authenticator app if set up, otherwise an emailed code', 'terra-firma' ),
					'email'    => __( 'Emailed code', 'terra-firma' ),
					'2fa'      => __( 'Authenticator app (two-factor) only', 'terra-firma' ),
					'password' => __( 'A File Manager password (set below)', 'terra-firma' ),
					'none'     => __( 'No extra check — any allowed administrator goes straight in (not recommended)', 'terra-firma' ),
				),
				'default'     => 'auto',
				'description' => __( 'The extra check protects you if someone gets into an administrator account (a stolen password or a left-open session). Without it, that person can change files right away.', 'terra-firma' ),
			),
			array(
				'key'         => 'password',
				'type'        => 'custom',
				'secret'      => true, // Masked as "(set)" for AI agents, who can't change it either.
				'label'       => __( 'File Manager password', 'terra-firma' ),
				'default'     => '',
				'description' => __( 'Used when the second check is “A File Manager password”. Use something different from your WordPress password. It’s stored scrambled (hashed), so it can’t be read back — leave blank to keep the current one.', 'terra-firma' ),
			),
			array(
				'key'     => 'minutes',
				'type'    => 'select',
				'label'   => __( 'Stay unlocked for', 'terra-firma' ),
				'options' => array( '10' => __( '10 minutes', 'terra-firma' ), '30' => __( '30 minutes', 'terra-firma' ), '60' => __( '1 hour', 'terra-firma' ) ),
				'default' => '30',
			),
			array( 'key' => 'read_only', 'type' => 'checkbox', 'label' => __( 'Read-only: browse, view and download, but change nothing', 'terra-firma' ), 'default' => false ),
			array( 'key' => 'notify', 'type' => 'checkbox', 'label' => __( 'Email me each time the file manager is unlocked', 'terra-firma' ), 'default' => true ),
			array(
				'key'     => 'trash_days',
				'type'    => 'select',
				'label'   => __( 'Keep deleted files in Trash for', 'terra-firma' ),
				'options' => array( '7' => __( '7 days', 'terra-firma' ), '30' => __( '30 days', 'terra-firma' ), '90' => __( '90 days', 'terra-firma' ) ),
				'default' => '30',
			),
		);
	}

	public function init() {
		if ( defined( 'TF_DISABLE_FILE_MANAGER' ) && TF_DISABLE_FILE_MANAGER ) {
			return;
		}
		add_action( self::CRON, array( $this, 'cleanup' ) );
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
	}

	public function cleanup() {
		TF_Files::empty_trash( null, max( 1, (int) $this->get( 'trash_days', 30 ) ) );
	}

	/** The password is never shown again: a box to set a new one, and whether one is set. */
	public function render_custom( $field, $name, $value ) {
		if ( 'password' !== $field['key'] ) {
			return;
		}
		$set = is_string( $value ) && '' !== $value;
		printf(
			'<input type="password" class="regular-text" name="%1$s" value="" autocomplete="new-password" placeholder="%2$s" />',
			esc_attr( $name ),
			esc_attr( $set ? __( '•••••••• (set — type to change)', 'terra-firma' ) : __( 'At least 8 characters', 'terra-firma' ) )
		);
		if ( $set ) {
			printf( ' <label class="tf-small" style="margin-left:8px"><input type="checkbox" name="%1$s" value="__clear__" /> %2$s</label>', esc_attr( $name ), esc_html__( 'Remove it', 'terra-firma' ) );
		}
	}

	/** Store a hash, keep the old one when the box is left blank, refuse changes from AI agents (REST). */
	public function sanitize_custom( $field, $value, $old_value ) {
		if ( 'password' !== $field['key'] ) {
			return $old_value;
		}
		$old = is_string( $old_value ) ? $old_value : '';
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return $old;
		}
		$vals = is_array( $value ) ? $value : array( $value );
		if ( in_array( '__clear__', $vals, true ) ) {
			return '';
		}
		$new = '';
		foreach ( $vals as $v ) {
			if ( is_string( $v ) && '' !== $v && '__clear__' !== $v ) {
				$new = $v;
			}
		}
		if ( '' === $new ) {
			return $old;
		}
		if ( strlen( $new ) < 8 ) {
			function_exists( 'add_settings_error' ) && add_settings_error( 'terra_firma', 'tf_fm_pw', __( 'The File Manager password must be at least 8 characters, so it wasn’t changed.', 'terra-firma' ) );
			return $old;
		}
		return wp_hash_password( $new );
	}

	public function card_extra() {
		if ( ! TF_Settings::is_enabled( $this->id ) ) {
			return;
		}
		echo '<div class="tf-field"><p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=terra-firma-files' ) ) . '">' . esc_html__( 'Open the file manager', 'terra-firma' ) . '</a></p>';
		if ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS ) {
			echo '<p class="tf-small tf-muted">' . esc_html__( 'DISALLOW_FILE_MODS is set in wp-config.php, so the file manager is read-only.', 'terra-firma' ) . '</p>';
		} elseif ( defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT ) {
			echo '<p class="tf-small tf-muted">' . esc_html__( 'DISALLOW_FILE_EDIT is set in wp-config.php, so files can’t be edited in the browser (other actions still work).', 'terra-firma' ) . '</p>';
		}
		echo '</div>';
	}
}

return new TF_Mod_File_Manager();

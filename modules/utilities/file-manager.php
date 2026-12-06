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
		return __( 'Browse, edit, upload, zip and delete files in wp-content right from the dashboard — themes, plugins and uploads. Opening it needs a second check (your authenticator code, or a code emailed to you), deleted files go to Trash, and edits keep the previous version.', 'terra-firma' );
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
					'auto'  => __( 'Authenticator app if set up, otherwise an emailed code', 'terra-firma' ),
					'email' => __( 'Always an emailed code', 'terra-firma' ),
					'2fa'   => __( 'Authenticator app only (people without it can’t open the file manager)', 'terra-firma' ),
				),
				'default'     => 'auto',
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

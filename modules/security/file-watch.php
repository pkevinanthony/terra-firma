<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_File_Watch extends TF_Module {

	public $id       = 'file_watch';
	public $category = 'security';

	const CRON = 'tf_file_watch';

	public function title() {
		return __( 'File Watch', 'terra-firma' );
	}

	public function description() {
		return __( 'Fingerprints every PHP file and server-config file and tells you when one appears or changes outside a normal WordPress update – the usual first sign of a break-in. Also stops PHP from running in the uploads folder, and tests that it really can’t.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 'schedule', 'type' => 'select', 'label' => __( 'Check files', 'terra-firma' ), 'options' => array( 'hourly' => __( 'Every hour', 'terra-firma' ), 'twicedaily' => __( 'Twice a day', 'terra-firma' ), 'daily' => __( 'Daily', 'terra-firma' ) ), 'default' => 'hourly' ),
			array( 'key' => 'block_uploads', 'type' => 'checkbox', 'label' => __( 'Don’t let PHP run in the uploads folder', 'terra-firma' ), 'default' => true, 'description' => __( 'Adds a rule to uploads/.htaccess (Apache and LiteSpeed). On Nginx, Security › Files shows the one line your host needs to add.', 'terra-firma' ) ),
		);
	}

	public function card_extra() {
		if ( TF_Settings::is_enabled( $this->id ) ) {
			$n = count( TF_File_Watch::changes() );
			echo '<p><a class="tf-btn tf-btn-sm" href="' . esc_url( admin_url( 'admin.php?page=terra-firma-security&tab=files' ) ) . '">' . ( $n ? esc_html( sprintf( /* translators: %d: changes */ _n( '%d change to review', '%d changes to review', $n, 'terra-firma' ), $n ) ) : esc_html__( 'Open file watch', 'terra-firma' ) ) . '</a></p>';
		}
	}

	public function init() {
		add_action( self::CRON, array( $this, 'run' ) );
		add_action( 'admin_init', array( $this, 'sync_schedule' ) );
		add_action( 'upgrader_process_complete', array( 'TF_File_Watch', 'expect_update' ), 5, 2 );
		add_action( 'deleted_plugin', array( 'TF_File_Watch', 'expect_delete' ) );
		// Check soon after an update so the expected changes are absorbed straight away.
		add_action( 'upgrader_process_complete', function () {
			if ( ! wp_next_scheduled( 'tf_file_watch_soon' ) ) {
				wp_schedule_single_event( time() + 60, 'tf_file_watch_soon' );
			}
		}, 20 );
		add_action( 'tf_file_watch_soon', array( $this, 'run' ) );
	}

	public function sync_schedule() {
		$want = (string) $this->get( 'schedule', 'hourly' );
		$have = wp_next_scheduled( self::CRON ) ? wp_get_schedule( self::CRON ) : '';
		if ( $want === $have ) {
			return;
		}
		wp_clear_scheduled_hook( self::CRON );
		wp_schedule_event( time() + 120, $want, self::CRON );
	}

	public function run() {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 90 ); // phpcs:ignore
		}
		TF_File_Watch::check();
	}
}

return new TF_Mod_File_Watch();

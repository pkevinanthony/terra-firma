<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Missed_Schedule extends TF_Module {

	public $id       = 'missed_schedule';
	public $category = 'content';

	public function title() {
		return __( 'Auto-Publish Missed Schedule', 'terra-firma' );
	}

	public function description() {
		return __( 'Publishes scheduled posts that WP-Cron missed. Checks at most every five minutes, on normal page loads.', 'terra-firma' );
	}

	public function init() {
		add_action( 'init', array( $this, 'check' ), 99 );
	}

	public function check() {
		if ( wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || get_transient( 'tf_missed_schedule_lock' ) ) {
			return;
		}
		set_transient( 'tf_missed_schedule_lock', 1, 5 * MINUTE_IN_SECONDS );

		global $wpdb;
		$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_status = 'future' AND post_date_gmt > '0000-00-00 00:00:00' AND post_date_gmt <= %s LIMIT 20",
				current_time( 'mysql', true )
			)
		);
		foreach ( (array) $ids as $id ) {
			wp_publish_post( (int) $id );
		}
	}
}

return new TF_Mod_Missed_Schedule();

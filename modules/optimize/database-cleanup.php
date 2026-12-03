<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Database_Cleanup extends TF_Module {

	public $id       = 'database_cleanup';
	public $category = 'optimize';

	const HOOK = 'tf_db_cleanup';

	public function title() {
		return __( 'Database Cleanup', 'terra-firma' );
	}

	public function description() {
		return __( 'Remove old revisions, auto-drafts, trashed posts, spam and trashed comments, expired transients and orphaned data, then optimize tables — on demand or on a schedule. Deleted items can’t be recovered, so keep backups on (Database Backup module).', 'terra-firma' );
	}

	public static function items() {
		return array(
			'revisions'  => __( 'Post revisions', 'terra-firma' ),
			'autodrafts' => __( 'Auto-drafts older than 7 days', 'terra-firma' ),
			'trash'      => __( 'Trashed posts older than 30 days', 'terra-firma' ),
			'spam'       => __( 'Spam comments', 'terra-firma' ),
			'trash_comments' => __( 'Trashed comments', 'terra-firma' ),
			'transients' => __( 'Expired transients', 'terra-firma' ),
			'orphan_meta' => __( 'Orphaned post data', 'terra-firma' ),
			'optimize'   => __( 'Optimize database tables', 'terra-firma' ),
		);
	}

	public function fields() {
		return array(
			array( 'key' => 'items', 'type' => 'multicheck', 'label' => __( 'Clean up', 'terra-firma' ), 'options' => self::items(), 'default' => array( 'autodrafts', 'spam', 'trash_comments', 'transients', 'orphan_meta' ) ),
			array( 'key' => 'keep_revisions', 'type' => 'number', 'label' => __( 'When cleaning revisions, keep the newest per post', 'terra-firma' ), 'default' => 3, 'min' => 0, 'max' => 50 ),
			array(
				'key'     => 'schedule',
				'type'    => 'select',
				'label'   => __( 'Run automatically', 'terra-firma' ),
				'options' => array( 'off' => __( 'Off', 'terra-firma' ), 'weekly' => __( 'Weekly', 'terra-firma' ), 'monthly' => __( 'Monthly', 'terra-firma' ) ),
				'default' => 'weekly',
			),
		);
	}

	public function card_extra() {
		if ( ! TF_Settings::is_enabled( $this->id ) ) {
			return;
		}
		$counts = self::counts();
		echo '<div class="tf-status"><strong>' . esc_html__( 'Found right now:', 'terra-firma' ) . '</strong><br />';
		foreach ( $counts as $k => $n ) {
			echo esc_html( self::items()[ $k ] . ': ' . number_format_i18n( $n ) ) . '<br />';
		}
		echo '</div><p><a class="tf-btn tf-btn-sm" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=tf_db_cleanup' ), 'tf_db_cleanup' ) ) . '" onclick="return confirm(' . esc_attr( wp_json_encode( __( 'Permanently delete the checked items now?', 'terra-firma' ) ) ) . ')">' . esc_html__( 'Clean now', 'terra-firma' ) . '</a></p>';
		$last = get_option( 'tf_db_cleanup_last' );
		if ( $last ) {
			/* translators: 1: time 2: count */
			echo '<p class="description">' . esc_html( sprintf( __( 'Last cleanup %1$s ago removed %2$s items.', 'terra-firma' ), human_time_diff( $last['time'] ), number_format_i18n( $last['removed'] ) ) ) . '</p>';
		}
	}

	public function init() {
		add_filter( 'cron_schedules', array( $this, 'schedules' ) );
		add_action( self::HOOK, array( $this, 'run' ) );
		add_action( 'admin_init', array( $this, 'sync_schedule' ) );
		add_action( 'admin_post_tf_db_cleanup', array( $this, 'manual' ) );
		add_action( 'terra_firma_settings_notices', array( $this, 'notice' ) );
	}

	public function schedules( $s ) {
		$s['tf_monthly'] = array( 'interval' => 30 * DAY_IN_SECONDS, 'display' => __( 'Monthly', 'terra-firma' ) );
		if ( ! isset( $s['weekly'] ) ) {
			$s['weekly'] = array( 'interval' => WEEK_IN_SECONDS, 'display' => __( 'Weekly', 'terra-firma' ) );
		}
		return $s;
	}

	public function sync_schedule() {
		$want = (string) $this->get( 'schedule', 'weekly' );
		$want = 'monthly' === $want ? 'tf_monthly' : $want;
		$have = wp_next_scheduled( self::HOOK ) ? wp_get_schedule( self::HOOK ) : 'off';
		if ( $want === $have ) {
			return;
		}
		wp_clear_scheduled_hook( self::HOOK );
		if ( 'off' !== $want ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, $want, self::HOOK );
		}
	}

	public static function counts() {
		global $wpdb;
		$keep = (int) TF_Settings::get_value( 'database_cleanup', 'keep_revisions', 3 );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		return array(
			'revisions'      => max( 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'revision'" ) - $keep * (int) $wpdb->get_var( "SELECT COUNT(DISTINCT post_parent) FROM {$wpdb->posts} WHERE post_type = 'revision'" ) ),
			'autodrafts'     => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'auto-draft' AND post_modified_gmt < %s", gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ) ) ),
			'trash'          => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'trash' AND post_modified_gmt < %s", gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ) ) ),
			'spam'           => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved = 'spam'" ),
			'trash_comments' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved = 'trash'" ),
			'transients'     => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %d", $wpdb->esc_like( '_transient_timeout_' ) . '%', time() ) ),
			'orphan_meta'    => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.ID IS NULL" ),
		);
		// phpcs:enable
	}

	/** @return int Items removed. */
	public function run() {
		global $wpdb;
		$items   = (array) $this->get( 'items', array() );
		$removed = 0;
		$limit   = 500;
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		if ( in_array( 'revisions', $items, true ) ) {
			$keep    = (int) $this->get( 'keep_revisions', 3 );
			$parents = $wpdb->get_col( "SELECT DISTINCT post_parent FROM {$wpdb->posts} WHERE post_type = 'revision'" );
			foreach ( $parents as $parent ) {
				$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'revision' AND post_parent = %d ORDER BY post_date DESC LIMIT %d, %d", $parent, $keep, $limit ) );
				foreach ( $ids as $id ) {
					$removed += wp_delete_post_revision( (int) $id ) ? 1 : 0;
				}
			}
		}
		if ( in_array( 'autodrafts', $items, true ) ) {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'auto-draft' AND post_modified_gmt < %s LIMIT %d", gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ), $limit ) );
			foreach ( $ids as $id ) {
				$removed += wp_delete_post( (int) $id, true ) ? 1 : 0;
			}
		}
		if ( in_array( 'trash', $items, true ) ) {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'trash' AND post_modified_gmt < %s LIMIT %d", gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ), $limit ) );
			foreach ( $ids as $id ) {
				$removed += wp_delete_post( (int) $id, true ) ? 1 : 0;
			}
		}
		foreach ( array( 'spam' => 'spam', 'trash_comments' => 'trash' ) as $item => $status ) {
			if ( in_array( $item, $items, true ) ) {
				$ids = $wpdb->get_col( $wpdb->prepare( "SELECT comment_ID FROM {$wpdb->comments} WHERE comment_approved = %s LIMIT %d", $status, $limit ) );
				foreach ( $ids as $id ) {
					$removed += wp_delete_comment( (int) $id, true ) ? 1 : 0;
				}
			}
		}
		if ( in_array( 'transients', $items, true ) ) {
			$before = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_%'" );
			delete_expired_transients( true );
			$removed += max( 0, $before - (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_%'" ) );
		}
		if ( in_array( 'orphan_meta', $items, true ) ) {
			$removed += (int) $wpdb->query( "DELETE pm FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.ID IS NULL" );
		}
		if ( in_array( 'optimize', $items, true ) ) {
			foreach ( $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix ) . '%' ) ) as $table ) {
				$wpdb->query( 'OPTIMIZE TABLE `' . str_replace( '`', '``', $table ) . '`' );
			}
		}
		// phpcs:enable
		update_option( 'tf_db_cleanup_last', array( 'time' => time(), 'removed' => $removed ), false );
		return $removed;
	}

	public function manual() {
		check_admin_referer( 'tf_db_cleanup' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ) );
		}
		$n = $this->run();
		wp_safe_redirect( add_query_arg( 'tf_db_cleaned', $n, admin_url( 'admin.php?page=terra-firma-modules#module-database_cleanup' ) ) );
		exit;
	}

	public function notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['tf_db_cleaned'] ) ) {
			/* translators: %s: number */
			echo '<div class="notice notice-success is-dismissible tf-keep"><p>' . esc_html( sprintf( __( 'Database cleanup removed %s items.', 'terra-firma' ), number_format_i18n( (int) $_GET['tf_db_cleaned'] ) ) ) . '</p></div>'; // phpcs:ignore
		}
	}
}

return new TF_Mod_Database_Cleanup();

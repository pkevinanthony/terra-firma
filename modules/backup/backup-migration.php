<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Backup_Migration extends TF_Module {

	public $id       = 'backup_migration';
	public $category = 'backup';

	const CRON = 'tf_backup_scheduled';

	public function title() {
		return __( 'Backup & Migration', 'terra-firma' );
	}

	public function description() {
		return __( 'Back up the whole site — database, plugins, themes and media — into one file, restore it in a click, or move the site to a new domain or host. Copies go to Google Drive, Dropbox or FTP / SFTP automatically. Uses the .wpress format, so it works with All-in-One WP Migration backups both ways. No upload size limit.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 'schedule', 'type' => 'select', 'label' => __( 'Automatic backups', 'terra-firma' ), 'options' => array( 'off' => __( 'Off', 'terra-firma' ), 'daily' => __( 'Daily', 'terra-firma' ), 'weekly' => __( 'Weekly', 'terra-firma' ), 'tf_monthly' => __( 'Monthly', 'terra-firma' ) ), 'default' => 'weekly' ),
			array( 'key' => 'keep', 'type' => 'number', 'label' => __( 'Keep this many automatic backups', 'terra-firma' ), 'default' => 5, 'min' => 1, 'max' => 100 ),
			array(
				'key'     => 'leave_out',
				'type'    => 'multicheck',
				'label'   => __( 'Automatic backups leave out', 'terra-firma' ),
				'options' => array(
					'no_media'            => __( 'Media (uploads)', 'terra-firma' ),
					'no_inactive_plugins' => __( 'Inactive plugins', 'terra-firma' ),
					'no_inactive_themes'  => __( 'Inactive themes', 'terra-firma' ),
					'no_spam'             => __( 'Spam comments', 'terra-firma' ),
					'no_revisions'        => __( 'Post revisions', 'terra-firma' ),
				),
				'default' => array( 'no_spam', 'no_inactive_themes' ),
			),
			array( 'key' => 'exclude', 'type' => 'textarea', 'rows' => 3, 'label' => __( 'Also leave out these folders (inside wp-content, one per line)', 'terra-firma' ), 'default' => '', 'placeholder' => "uploads/big-videos\nplugins/some-cache" ),
			array( 'key' => 'encrypt', 'type' => 'checkbox', 'label' => __( 'Encrypt backups with a password', 'terra-firma' ), 'default' => false, 'description' => function_exists( 'sodium_crypto_secretstream_xchacha20poly1305_init_push' ) ? __( 'Backups (including the copies sent to Google Drive, Dropbox or FTP) are useless to anyone without the password. Encrypted backups can only be restored with Terra Firma, not All-in-One WP Migration.', 'terra-firma' ) : __( 'Not available: this server’s PHP is missing libsodium.', 'terra-firma' ) ),
			array( 'key' => 'password', 'secret' => true, 'type' => 'password', 'label' => __( 'Backup password', 'terra-firma' ), 'default' => '', 'description' => __( 'At least 12 characters. Keep a copy somewhere safe (a password manager): without it, encrypted backups can’t be restored – not even by us. Changing it later doesn’t affect older backups; they still need the password they were made with.', 'terra-firma' ) ),
			array( 'key' => 'notify', 'type' => 'checkbox', 'label' => __( 'Email the site admin if an automatic backup fails', 'terra-firma' ), 'default' => true ),
		);
	}

	public function card_extra() {
		if ( TF_Settings::is_enabled( $this->id ) ) {
			echo '<p><a class="tf-btn tf-btn-sm" href="' . esc_url( admin_url( 'admin.php?page=terra-firma-backups' ) ) . '">' . esc_html__( 'Open Backups', 'terra-firma' ) . '</a></p>';
		}
	}

	public function init() {
		add_filter( 'cron_schedules', array( $this, 'schedules' ) );
		add_action( self::CRON, array( $this, 'scheduled' ) );
		add_action( 'tf_backup_continue', array( $this, 'continue_job' ) );
		add_action( 'admin_init', array( $this, 'sync_schedule' ) );
	}

	public function schedules( $s ) {
		$s['tf_monthly'] = array( 'interval' => 30 * DAY_IN_SECONDS, 'display' => __( 'Monthly', 'terra-firma' ) );
		return $s;
	}

	public function sync_schedule() {
		$want = (string) $this->get( 'schedule', 'weekly' );
		$have = wp_next_scheduled( self::CRON ) ? wp_get_schedule( self::CRON ) : 'off';
		if ( $want === $have ) {
			return;
		}
		wp_clear_scheduled_hook( self::CRON );
		if ( 'off' !== $want ) {
			wp_schedule_event( strtotime( 'tomorrow 02:23' ) ?: time() + DAY_IN_SECONDS, $want, self::CRON );
		}
	}

	public function scheduled() {
		$p = array( 'auto' => 1, 'exclude' => (string) $this->get( 'exclude', '' ) );
		foreach ( (array) $this->get( 'leave_out', array() ) as $k ) {
			$p[ sanitize_key( $k ) ] = 1;
		}
		$job = TF_Backup::start_export( $p );
		update_option( 'tf_backup_cron_job', $job['id'], false );
		$this->continue_job();
	}

	/** Each cron run works ~25 s, then queues the next run until the job ends. */
	public function continue_job() {
		$id = (string) get_option( 'tf_backup_cron_job', '' );
		if ( ! $id ) {
			return;
		}
		$job = TF_Backup::step( $id, 25 );
		if ( $job && 'running' === $job['status'] ) {
			wp_schedule_single_event( time() + 20, 'tf_backup_continue' );
			return;
		}
		delete_option( 'tf_backup_cron_job' );
		if ( $job && 'error' === $job['status'] ) {
			update_option( 'tf_backup_last', array( 'time' => time(), 'ok' => false, 'error' => $job['message'] ), false );
			if ( $this->get( 'notify', true ) ) {
				wp_mail( get_option( 'admin_email' ), sprintf( '[%s] %s', wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), __( 'Automatic backup failed', 'terra-firma' ) ), $job['message'] . "\n\n" . admin_url( 'admin.php?page=terra-firma-backups' ) );
			}
		}
	}
}

return new TF_Mod_Backup_Migration();

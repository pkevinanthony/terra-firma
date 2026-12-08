<?php
/**
 * Terra Firma → Backups: create, restore (guided, with clear warnings),
 * migrate, and keep copies in Google Drive, Dropbox or on an FTP / SFTP server.
 *
 * The AJAX handlers are always registered (even if the module is switched
 * off by an imported database) so a running restore can always finish.
 */

defined( 'ABSPATH' ) || exit;

class TF_Backup_Admin {

	const PAGE = 'terra-firma-backups';

	private $hook = '';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ), 23 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'wp_ajax_tf_bk_start', array( $this, 'ajax_start' ) );
		add_action( 'wp_ajax_tf_bk_step', array( $this, 'ajax_step' ) );
		add_action( 'wp_ajax_nopriv_tf_bk_step', array( $this, 'ajax_step' ) );
		add_action( 'wp_ajax_tf_bk_upload', array( $this, 'ajax_upload' ) );
		add_action( 'wp_ajax_tf_bk_inspect', array( $this, 'ajax_inspect' ) );
		add_action( 'admin_post_tf_bk_download', array( $this, 'download' ) );
		add_action( 'admin_post_tf_bk_delete', array( $this, 'delete' ) );
		add_action( 'admin_post_tf_bk_remote', array( $this, 'remote_action' ) );
		add_action( 'admin_post_tf_bk_exposure', array( $this, 'exposure' ) );
	}

	public function menu() {
		if ( ! TF_Settings::is_enabled( 'backup_migration' ) ) {
			return;
		}
		$this->hook = add_submenu_page( 'terra-firma', __( 'Backups ‹ Terra Firma', 'terra-firma' ), __( 'Backups', 'terra-firma' ), 'manage_options', self::PAGE, array( $this, 'render' ) );
	}

	public function assets( $hook ) {
		if ( $hook !== $this->hook ) {
			return;
		}
		TF_Admin::enqueue_shell();
		wp_enqueue_style( 'tf-seo', TF_URL . 'assets/seo.css', array( 'tf-admin' ), TF_VERSION );
		wp_enqueue_style( 'tf-perf', TF_URL . 'assets/perf.css', array( 'tf-admin' ), TF_VERSION );
		wp_enqueue_script( 'jquery' );
	}

	private function url( $args = array() ) {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . self::PAGE ) );
	}

	private function host() {
		return (string) wp_parse_url( home_url(), PHP_URL_HOST );
	}

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$admin = TF_Admin::$instance;
		if ( $admin ) {
			$admin->shell_start( self::PAGE );
		}
		TF_Backup::purge_old_jobs();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'backups';
		$msg = isset( $_GET['tf_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['tf_msg'] ) ) : '';
		// phpcs:enable
		$tabs = array(
			'backups' => __( 'Backups', 'terra-firma' ),
			'restore' => __( 'Restore', 'terra-firma' ),
			'cloud'   => __( 'Cloud sync', 'terra-firma' ) . ( ( $n = count( TF_Remote::connected() ) ) ? ' (' . $n . ')' : '' ),
		);
		$tab = isset( $tabs[ $tab ] ) ? $tab : 'backups';
		echo '<nav class="tf-seo-subnav">';
		foreach ( $tabs as $k => $l ) {
			printf( '<a class="tf-chip%1$s" href="%2$s" style="display:inline-flex;align-items:center;text-decoration:none">%3$s</a>', $k === $tab ? ' is-active' : '', esc_url( $this->url( array( 'tab' => $k ) ) ), esc_html( $l ) );
		}
		echo '</nav>';
		if ( $msg ) {
			echo '<div class="notice notice-info is-dismissible tf-keep"><p>' . esc_html( $msg ) . '</p></div>';
		}
		$problem = TF_Backup_Crypt::problem();
		if ( $problem ) {
			echo '<div class="notice notice-error tf-keep"><p>' . esc_html( $problem ) . '</p></div>';
		}
		$exp = get_option( 'tf_backup_exposure', array() );
		if ( isset( $exp['ok'] ) && false === $exp['ok'] ) {
			echo '<div class="notice notice-error tf-keep"><p><strong>' . esc_html__( 'Your backups can be downloaded from the web.', 'terra-firma' ) . '</strong> ' . esc_html( $exp['detail'] ) . '</p>';
			if ( 'nginx' === TF_File_Watch::server() ) {
				echo '<p>' . esc_html__( 'This server runs Nginx, which ignores .htaccess. Ask your host to add this line to the site’s Nginx configuration, then test again:', 'terra-firma' ) . '</p><pre class="tf-code" style="white-space:pre-wrap">' . esc_html( TF_Backup::nginx_rule() ) . '</pre>';
			}
			echo '</div>';
		}
		echo '<div class="tf-stack">';
		$this->{ 'view_' . $tab }();
		echo '</div>';
		$this->progress_panel();
		$this->script();
		if ( $admin ) {
			$admin->shell_end();
		}
	}

	private function progress_panel() {
		?>
		<section class="tf-panel" id="tf-bk-progress" hidden style="margin-top:16px">
			<div class="tf-row" style="justify-content:space-between"><strong id="tf-bk-title"></strong><span class="tf-muted tf-small" id="tf-bk-pct"></span></div>
			<div class="tf-meter"><span id="tf-bk-bar" style="width:0"></span></div>
			<p class="tf-small" id="tf-bk-msg" style="margin:10px 0 0"></p>
			<p class="tf-small tf-muted" id="tf-bk-keep" style="margin:4px 0 0"><?php esc_html_e( 'Keep this tab open until it finishes.', 'terra-firma' ); ?></p>
		</section>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Backups tab                                                         */
	/* ------------------------------------------------------------------ */

	private function view_backups() {
		$backups = TF_Backup::backups();
		$used    = array_sum( wp_list_pluck( $backups, 'size' ) );
		$free    = function_exists( 'disk_free_space' ) ? @disk_free_space( TF_Backup::dir() ) : false; // phpcs:ignore
		$last    = get_option( 'tf_backup_last', array() );
		$sched   = (string) TF_Settings::get_value( 'backup_migration', 'schedule', 'weekly' );
		$scheds  = array( 'off' => __( 'Off', 'terra-firma' ), 'daily' => __( 'Daily', 'terra-firma' ), 'weekly' => __( 'Weekly', 'terra-firma' ), 'tf_monthly' => __( 'Monthly', 'terra-firma' ) );
		$conn    = TF_Remote::connected();
		$names   = TF_Remote::dests();
		$opts    = array(
			'no_media'            => __( 'Leave out media (uploads)', 'terra-firma' ),
			'no_plugins'          => __( 'Leave out plugins', 'terra-firma' ),
			'no_inactive_plugins' => __( 'Leave out inactive plugins', 'terra-firma' ),
			'no_themes'           => __( 'Leave out themes', 'terra-firma' ),
			'no_inactive_themes'  => __( 'Leave out inactive themes', 'terra-firma' ),
			'no_spam'             => __( 'Leave out spam comments', 'terra-firma' ),
			'no_revisions'        => __( 'Leave out post revisions', 'terra-firma' ),
			'no_database'         => __( 'Leave out the database', 'terra-firma' ),
		);
		?>
		<div class="tf-grid-4" style="margin:0">
			<section class="tf-panel tf-stat">
				<div class="tf-eyebrow"><?php esc_html_e( 'Last backup', 'terra-firma' ); ?></div>
				<div class="tf-big" style="font-size:20px"><?php echo $backups ? esc_html( sprintf( /* translators: %s: time */ __( '%s ago', 'terra-firma' ), human_time_diff( $backups[0]['time'] ) ) ) : '—'; ?></div>
				<div class="tf-muted tf-small"><?php echo $backups ? esc_html( size_format( $backups[0]['size'] ) ) : esc_html__( 'None yet', 'terra-firma' ); ?><?php echo $last && empty( $last['ok'] ) ? ' · <span class="tf-perf-poor">' . esc_html__( 'last automatic backup failed', 'terra-firma' ) . '</span>' : ''; ?></div>
			</section>
			<section class="tf-panel tf-stat">
				<div class="tf-eyebrow"><?php esc_html_e( 'Automatic backups', 'terra-firma' ); ?></div>
				<div class="tf-big" style="font-size:20px"><?php echo esc_html( $scheds[ $sched ] ?? $sched ); ?></div>
				<div class="tf-muted tf-small"><?php echo 'off' !== $sched ? esc_html( sprintf( /* translators: %d: count */ __( 'Keeps the last %d', 'terra-firma' ), (int) TF_Settings::get_value( 'backup_migration', 'keep', 5 ) ) ) . ' · ' : ''; ?><a href="<?php echo esc_url( admin_url( 'admin.php?page=terra-firma-modules#module-backup_migration' ) ); ?>"><?php esc_html_e( 'change', 'terra-firma' ); ?></a></div>
			</section>
			<section class="tf-panel tf-stat">
				<div class="tf-eyebrow"><?php esc_html_e( 'Off-site copies', 'terra-firma' ); ?></div>
				<div class="tf-big" style="font-size:20px"><?php echo $conn ? esc_html( implode( ', ', array_map( function ( $d ) use ( $names ) { return $names[ $d ]; }, $conn ) ) ) : esc_html__( 'None', 'terra-firma' ); ?></div>
				<div class="tf-muted tf-small"><a href="<?php echo esc_url( $this->url( array( 'tab' => 'cloud' ) ) ); ?>"><?php echo $conn ? esc_html__( 'manage', 'terra-firma' ) : esc_html__( 'Set up Google Drive, Dropbox or FTP', 'terra-firma' ); ?></a></div>
			</section>
			<section class="tf-panel tf-stat">
				<div class="tf-eyebrow"><?php esc_html_e( 'On this server', 'terra-firma' ); ?></div>
				<div class="tf-big" style="font-size:20px"><?php echo esc_html( size_format( $used ) ? size_format( $used ) : '0 B' ); ?></div>
				<div class="tf-muted tf-small"><?php echo false !== $free ? esc_html( sprintf( /* translators: %s: size */ __( '%s free on disk', 'terra-firma' ), size_format( $free, 1 ) ) ) : ''; ?></div>
			</section>
		</div>

		<?php
		$exp = get_option( 'tf_backup_exposure', array() );
		$enc = '' !== TF_Backup_Crypt::site_password();
		?>
		<section class="tf-panel tf-row" style="justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
			<div class="tf-small">
				<div><?php echo $enc ? '<span class="tf-perf-good">✓</span> ' . esc_html__( 'New backups are encrypted with your backup password.', 'terra-firma' ) : '<span class="tf-muted">—</span> ' . esc_html__( 'Backups aren’t encrypted.', 'terra-firma' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=terra-firma-modules#module-backup_migration' ) ) . '">' . esc_html__( 'Turn on encryption', 'terra-firma' ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
				<div>
					<?php
					if ( empty( $exp['time'] ) ) {
						echo '<span class="tf-muted">?</span> ' . esc_html__( 'Not yet tested whether backups can be downloaded from the web.', 'terra-firma' );
					} else {
						$icon = false === $exp['ok'] ? '<span class="tf-perf-poor">✗</span> ' : ( null === $exp['ok'] ? '<span class="tf-muted">?</span> ' : '<span class="tf-perf-good">✓</span> ' );
						echo $icon . esc_html( $exp['detail'] ) . ' <span class="tf-muted">' . esc_html( sprintf( /* translators: %s: time */ __( 'Tested %s ago.', 'terra-firma' ), human_time_diff( (int) $exp['time'] ) ) ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput
					}
					?>
				</div>
			</div>
			<a class="tf-btn tf-btn-sm" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=tf_bk_exposure' ), 'tf_bk_exposure' ) ); ?>"><?php esc_html_e( 'Test download protection', 'terra-firma' ); ?></a>
		</section>

		<div class="tf-grid-2">
			<section class="tf-panel">
				<h2 class="tf-h3"><?php esc_html_e( 'Back up this site', 'terra-firma' ); ?></h2>
				<p class="tf-muted tf-small" style="margin-top:0"><?php esc_html_e( 'Everything in one .wpress file: database, plugins, themes and media. Works with All-in-One WP Migration too.', 'terra-firma' ); ?><?php echo $conn && ! empty( TF_Remote::settings()['auto'] ) ? ' ' . esc_html__( 'A copy goes to your cloud storage automatically.', 'terra-firma' ) : ''; ?></p>
				<details class="tf-small" style="margin:0 0 12px">
					<summary style="cursor:pointer"><?php esc_html_e( 'Options', 'terra-firma' ); ?></summary>
					<div style="display:grid;gap:6px;margin:10px 0">
						<?php foreach ( $opts as $k => $l ) : ?>
							<label><input type="checkbox" class="tf-bk-opt" value="<?php echo esc_attr( $k ); ?>" /> <?php echo esc_html( $l ); ?></label>
						<?php endforeach; ?>
						<label><?php esc_html_e( 'Find', 'terra-firma' ); ?> <input class="tf-input" id="tf-bk-find" placeholder="https://old-domain.com" style="width:46%" /> → <input class="tf-input" id="tf-bk-repl" placeholder="https://new-domain.com" style="width:40%" /></label>
						<span class="tf-muted"><?php esc_html_e( 'Find/replace is applied when this backup is restored somewhere.', 'terra-firma' ); ?></span>
					</div>
				</details>
				<button type="button" class="tf-btn tf-btn-primary" id="tf-bk-export"><?php esc_html_e( 'Create backup', 'terra-firma' ); ?></button>
			</section>
			<section class="tf-panel">
				<h2 class="tf-h3"><?php esc_html_e( 'Restore or migrate', 'terra-firma' ); ?></h2>
				<p class="tf-muted tf-small" style="margin-top:0"><?php esc_html_e( 'Put a backup back, or move another site here. You’ll see what’s in the backup and exactly what gets replaced before anything changes.', 'terra-firma' ); ?></p>
				<a class="tf-btn" href="<?php echo esc_url( $this->url( array( 'tab' => 'restore' ) ) ); ?>"><?php esc_html_e( 'Start a restore', 'terra-firma' ); ?> →</a>
			</section>
		</div>

		<section class="tf-panel tf-flush">
			<h2 class="tf-h3" style="margin:0;padding:18px 24px 8px"><?php esc_html_e( 'Backups on this server', 'terra-firma' ); ?></h2>
			<?php if ( ! $backups ) : ?>
				<p class="tf-muted tf-pad" style="margin:0"><?php esc_html_e( 'No backups yet.', 'terra-firma' ); ?></p>
			<?php else : ?>
				<div class="tf-scroll"><table class="tf-table">
					<thead><tr><th><?php esc_html_e( 'File', 'terra-firma' ); ?></th><th><?php esc_html_e( 'Size', 'terra-firma' ); ?></th><th><?php esc_html_e( 'Created', 'terra-firma' ); ?></th><th><?php esc_html_e( 'Copies', 'terra-firma' ); ?></th><th></th></tr></thead>
					<tbody>
						<?php foreach ( $backups as $b ) : ?>
							<?php $where = TF_Remote::where( $b['name'] ); $missing = array_diff( $conn, array_keys( $where ) ); ?>
							<tr>
								<td><code class="tf-small"><?php echo esc_html( $b['name'] ); ?></code><?php echo false !== strpos( $b['name'], '-auto-' ) ? ' <span class="tf-pill">' . esc_html__( 'automatic', 'terra-firma' ) . '</span>' : ''; ?><?php echo false !== strpos( $b['name'], '-before-restore' ) ? ' <span class="tf-pill is-medium">' . esc_html__( 'safety backup', 'terra-firma' ) . '</span>' : ''; ?></td>
								<td class="tf-nowrap"><?php echo esc_html( size_format( $b['size'], 1 ) ); ?></td>
								<td class="tf-nowrap tf-muted"><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $b['time'] ) ); ?></td>
								<td class="tf-nowrap">
									<?php foreach ( $where as $d => $w ) : ?>
										<span class="tf-pill is-approved" title="<?php echo esc_attr( sprintf( /* translators: %s: time */ __( 'Copied %s ago', 'terra-firma' ), human_time_diff( (int) $w['time'] ) ) ); ?>">✓ <?php echo esc_html( $names[ $d ] ?? $d ); ?></span>
									<?php endforeach; ?>
									<?php if ( $missing ) : ?>
										<button type="button" class="tf-btn tf-btn-xs tf-bk-push" data-name="<?php echo esc_attr( $b['name'] ); ?>" data-dests="<?php echo esc_attr( implode( ',', $missing ) ); ?>"><?php esc_html_e( 'Copy to cloud', 'terra-firma' ); ?></button>
									<?php elseif ( ! $where ) : ?>
										<span class="tf-muted tf-small"><?php esc_html_e( 'This server only', 'terra-firma' ); ?></span>
									<?php endif; ?>
								</td>
								<td class="tf-nowrap tf-right">
									<a class="tf-btn tf-btn-xs" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=tf_bk_download&file=' . rawurlencode( $b['name'] ) ), 'tf_bk_download' ) ); ?>"><?php esc_html_e( 'Download', 'terra-firma' ); ?></a>
									<a class="tf-btn tf-btn-xs" href="<?php echo esc_url( $this->url( array( 'tab' => 'restore', 'file' => $b['name'] ) ) ); ?>"><?php esc_html_e( 'Restore…', 'terra-firma' ); ?></a>
									<a class="tf-btn tf-btn-xs" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=tf_bk_delete&file=' . rawurlencode( $b['name'] ) ), 'tf_bk_delete' ) ); ?>" onclick="return confirm(<?php echo esc_attr( wp_json_encode( $where ? __( 'Delete this backup from this server? The copies in the cloud are kept.', 'terra-firma' ) : __( 'Delete this backup permanently? It is the only copy.', 'terra-firma' ) ) ); ?>)"><?php esc_html_e( 'Delete', 'terra-firma' ); ?></a>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table></div>
			<?php endif; ?>
		</section>
		<?php if ( 'nginx' === ( class_exists( 'TF_Cache' ) ? TF_Cache::server() : '' ) ) : ?>
			<p class="tf-muted tf-small" style="margin:0"><?php esc_html_e( 'Nginx ignores .htaccess, so backups rely on their random file names. To lock the folder completely, add to your server block:', 'terra-firma' ); ?> <code>location ^~ /wp-content/terra-firma-backups/ { deny all; }</code></p>
		<?php endif; ?>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Restore tab                                                         */
	/* ------------------------------------------------------------------ */

	private function steps( $at ) {
		$labels = array( 1 => __( 'Choose a backup', 'terra-firma' ), 2 => __( 'Review & confirm', 'terra-firma' ), 3 => __( 'Restore', 'terra-firma' ) );
		echo '<ol class="tf-steps" id="tf-rs-steps">';
		foreach ( $labels as $n => $l ) {
			$cls = $n < $at ? 'is-done' : ( $n === $at ? 'is-active' : '' );
			echo '<li class="' . esc_attr( $cls ) . '"><span class="tf-step-n">' . ( $n < $at ? '✓' : (int) $n ) . '</span><span>' . esc_html( $l ) . '</span></li>';
		}
		echo '</ol>';
	}

	private function view_restore() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$file = isset( $_GET['file'] ) ? sanitize_file_name( wp_unslash( $_GET['file'] ) ) : '';
		$path = $file ? TF_Backup::path( $file ) : '';
		?>
		<section class="tf-panel tf-onboard">
			<div class="tf-row" style="justify-content:space-between;align-items:flex-start">
				<div>
					<h2 class="tf-h3" style="margin:0"><?php esc_html_e( 'Restore a backup', 'terra-firma' ); ?></h2>
					<p class="tf-muted" style="margin:4px 0 0"><?php esc_html_e( 'Roll this site back, or move another site onto this one.', 'terra-firma' ); ?></p>
				</div>
				<?php if ( $path ) : ?>
					<a class="tf-btn tf-btn-xs" href="<?php echo esc_url( $this->url( array( 'tab' => 'restore' ) ) ); ?>"><?php esc_html_e( 'Choose a different backup', 'terra-firma' ); ?></a>
				<?php endif; ?>
			</div>
			<?php $this->steps( $path ? 2 : 1 ); ?>
			<?php $path ? $this->restore_review( $file, $path ) : $this->restore_choose(); ?>
		</section>
		<?php
	}

	private function restore_choose() {
		$backups = TF_Backup::backups();
		$conn    = TF_Remote::connected();
		$names   = TF_Remote::dests();
		?>
		<div class="tf-rs-sources">
			<div class="tf-rs-source">
				<h3 class="tf-strong" style="margin:0 0 4px"><?php esc_html_e( 'On this server', 'terra-firma' ); ?></h3>
				<?php if ( ! $backups ) : ?>
					<p class="tf-muted tf-small"><?php esc_html_e( 'No backups stored here yet.', 'terra-firma' ); ?></p>
				<?php else : ?>
					<div class="tf-rs-list">
						<?php foreach ( array_slice( $backups, 0, 12 ) as $b ) : ?>
							<a class="tf-rs-item" href="<?php echo esc_url( $this->url( array( 'tab' => 'restore', 'file' => $b['name'] ) ) ); ?>">
								<span><strong><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $b['time'] ) ); ?></strong><span class="tf-muted tf-small"><?php echo esc_html( $b['name'] ); ?></span></span>
								<span class="tf-muted tf-small tf-nowrap"><?php echo esc_html( size_format( $b['size'], 1 ) ); ?> →</span>
							</a>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</div>
			<div class="tf-rs-source">
				<h3 class="tf-strong" style="margin:0 0 4px"><?php esc_html_e( 'Upload a backup file', 'terra-firma' ); ?></h3>
				<p class="tf-muted tf-small" style="margin:0 0 10px"><?php esc_html_e( 'A .wpress file from Terra Firma or All-in-One WP Migration. Any size: it’s sent in small pieces.', 'terra-firma' ); ?></p>
				<label class="tf-drop" id="tf-bk-drop">
					<input type="file" id="tf-bk-file" accept=".wpress" hidden />
					<strong><?php esc_html_e( 'Drop a .wpress file here', 'terra-firma' ); ?></strong>
					<span class="tf-muted tf-small"><?php esc_html_e( 'or click to choose', 'terra-firma' ); ?></span>
				</label>
				<p class="tf-muted tf-small" style="margin:8px 0 0"><?php esc_html_e( 'Nothing is restored yet: you’ll review it first.', 'terra-firma' ); ?></p>
			</div>
			<div class="tf-rs-source">
				<h3 class="tf-strong" style="margin:0 0 4px"><?php esc_html_e( 'From the cloud', 'terra-firma' ); ?></h3>
				<?php if ( ! $conn ) : ?>
					<p class="tf-muted tf-small"><?php esc_html_e( 'Connect Google Drive, Dropbox or an FTP server to restore from there.', 'terra-firma' ); ?> <a href="<?php echo esc_url( $this->url( array( 'tab' => 'cloud' ) ) ); ?>"><?php esc_html_e( 'Set up cloud sync', 'terra-firma' ); ?></a></p>
				<?php else : ?>
					<p class="tf-muted tf-small" style="margin:0 0 10px"><?php esc_html_e( 'It’s downloaded to this server first, then you review it.', 'terra-firma' ); ?></p>
					<div class="tf-rs-list">
						<?php
						$any = false;
						foreach ( $conn as $d ) {
							$files = TF_Remote::files( $d );
							if ( is_wp_error( $files ) ) {
								echo '<p class="tf-small tf-perf-poor" style="margin:0">' . esc_html( $names[ $d ] . ': ' . $files->get_error_message() ) . '</p>';
								continue;
							}
							foreach ( array_slice( $files, 0, 8 ) as $f ) {
								$any = true;
								?>
								<button type="button" class="tf-rs-item tf-bk-pull" data-dest="<?php echo esc_attr( $d ); ?>" data-id="<?php echo esc_attr( $f['id'] ); ?>">
									<span><strong><?php echo $f['time'] ? esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $f['time'] ) ) : esc_html( $f['name'] ); ?></strong><span class="tf-muted tf-small"><?php echo esc_html( $names[ $d ] . ' · ' . $f['name'] ); ?></span></span>
									<span class="tf-muted tf-small tf-nowrap"><?php echo esc_html( size_format( $f['size'], 1 ) ); ?> ↓</span>
								</button>
								<?php
							}
						}
						if ( ! $any ) {
							echo '<p class="tf-muted tf-small" style="margin:0">' . esc_html__( 'No backups in the cloud yet.', 'terra-firma' ) . '</p>';
						}
						?>
					</div>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	private function restore_review( $file, $path ) {
		global $wp_version;
		$info    = TF_Backup::inspect( $file );
		$size    = (int) filesize( $path );
		$time    = (int) filemtime( $path );
		$free    = function_exists( 'disk_free_space' ) ? @disk_free_space( TF_Backup::dir() ) : false; // phpcs:ignore
		$here    = untrailingslashit( home_url() );
		$from    = $info ? untrailingslashit( $info['site'] ) : '';
		$migrate = $from && strtolower( preg_replace( '#^https?://#', '', $from ) ) !== strtolower( preg_replace( '#^https?://#', '', $here ) );
		$block   = ! $info || ! $info['complete'];
		$date    = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time );
		$yes     = '<span class="tf-perf-good">✓</span> ';
		$no      = '<span class="tf-muted">—</span> ';
		?>
		<div class="tf-rs-review">
			<div class="tf-rs-facts">
				<h3 class="tf-strong" style="margin:0 0 10px"><?php esc_html_e( 'What’s in this backup', 'terra-firma' ); ?></h3>
				<dl>
					<dt><?php esc_html_e( 'File', 'terra-firma' ); ?></dt><dd><code class="tf-small"><?php echo esc_html( $file ); ?></code></dd>
					<dt><?php esc_html_e( 'Size', 'terra-firma' ); ?></dt><dd><?php echo esc_html( size_format( $size, 1 ) ); ?></dd>
					<dt><?php esc_html_e( 'Saved', 'terra-firma' ); ?></dt><dd><?php echo esc_html( $date ); ?> <span class="tf-muted">(<?php echo esc_html( sprintf( /* translators: %s: time */ __( '%s ago', 'terra-firma' ), human_time_diff( $time ) ) ); ?>)</span></dd>
					<?php if ( $info ) : ?>
						<dt><?php esc_html_e( 'From site', 'terra-firma' ); ?></dt><dd><?php echo esc_html( $from ? $from : '—' ); ?></dd>
						<dt><?php esc_html_e( 'Made with', 'terra-firma' ); ?></dt><dd><?php echo esc_html( $info['from'] ? $info['from'] : '—' ); ?></dd>
						<dt><?php esc_html_e( 'WordPress', 'terra-firma' ); ?></dt><dd><?php echo esc_html( $info['wp'] ? $info['wp'] : '—' ); ?> <span class="tf-muted"><?php echo esc_html( sprintf( /* translators: %s: version */ __( '(this site: %s)', 'terra-firma' ), $wp_version ) ); ?></span></dd>
						<dt><?php esc_html_e( 'Contains', 'terra-firma' ); ?></dt>
						<dd>
							<?php echo $info['database'] ? $yes : $no; // phpcs:ignore WordPress.Security.EscapeOutput ?><?php esc_html_e( 'Database', 'terra-firma' ); ?> &nbsp;
							<?php echo $info['media'] ? $yes : $no; // phpcs:ignore WordPress.Security.EscapeOutput ?><?php esc_html_e( 'Media', 'terra-firma' ); ?> &nbsp;
							<?php echo $yes; // phpcs:ignore WordPress.Security.EscapeOutput ?><?php echo esc_html( sprintf( /* translators: %d: count */ _n( '%d active plugin', '%d active plugins', (int) $info['plugins'], 'terra-firma' ), (int) $info['plugins'] ) ); ?>
						</dd>
						<?php if ( $info['label'] ) : ?><dt><?php esc_html_e( 'Note', 'terra-firma' ); ?></dt><dd><?php echo esc_html( $info['label'] ); ?></dd><?php endif; ?>
					<?php endif; ?>
				</dl>
				<?php if ( ! empty( $info['encrypted'] ) ) : ?>
					<div class="tf-alert tf-alert-info" style="margin-top:12px"><?php echo $info['unlocks'] ? esc_html__( '🔒 Encrypted. Your current backup password opens it.', 'terra-firma' ) : esc_html__( '🔒 Encrypted with a password this site doesn’t have. Enter it below to restore. (Details like the source site show once it’s opened.)', 'terra-firma' ); ?></div>
				<?php endif; ?>
				<?php if ( $block ) : ?>
					<div class="tf-alert tf-alert-error" style="margin-top:12px"><?php esc_html_e( 'This file is incomplete or isn’t a site backup, so it can’t be restored. If it came from another server, download it again.', 'terra-firma' ); ?></div>
				<?php endif; ?>
				<?php if ( $migrate ) : ?>
					<div class="tf-alert tf-alert-info" style="margin-top:12px"><?php echo esc_html( sprintf( /* translators: 1: old address 2: new address */ __( 'This backup is from another address. Links and settings will be changed from %1$s to %2$s, so the site works here.', 'terra-firma' ), $from, $here ) ); ?></div>
				<?php endif; ?>
				<?php if ( $info && $info['wp'] && version_compare( $info['wp'], $wp_version, '>' ) ) : ?>
					<div class="tf-alert tf-alert-warn" style="margin-top:12px"><?php echo esc_html( sprintf( /* translators: 1: version 2: version */ __( 'The backup comes from a newer WordPress (%1$s) than this site (%2$s). Update WordPress here first to avoid database errors.', 'terra-firma' ), $info['wp'], $wp_version ) ); ?></div>
				<?php endif; ?>
				<?php if ( false !== $free && $free < $size * 2 ) : ?>
					<div class="tf-alert tf-alert-warn" style="margin-top:12px"><?php echo esc_html( sprintf( /* translators: %s: size */ __( 'Disk space is tight (%s free). A restore needs roughly twice the backup’s size; a full safety backup needs more.', 'terra-firma' ), size_format( $free, 1 ) ) ); ?></div>
				<?php endif; ?>
			</div>

			<div class="tf-danger">
				<h3><?php esc_html_e( 'This replaces your entire site', 'terra-firma' ); ?></h3>
				<p style="margin:0 0 8px"><?php echo esc_html( sprintf( /* translators: %s: domain */ __( 'Restoring overwrites %s with the contents of this backup:', 'terra-firma' ), $this->host() ) ); ?></p>
				<ul>
					<?php if ( ! $info || $info['database'] ) : ?>
						<li><strong><?php esc_html_e( 'The whole database is replaced.', 'terra-firma' ); ?></strong> <?php esc_html_e( 'Every post, page, product, order, comment, form entry and setting on this site is deleted and swapped for the backup’s.', 'terra-firma' ); ?></li>
						<li><strong><?php esc_html_e( 'All users and passwords are replaced.', 'terra-firma' ); ?></strong> <?php esc_html_e( 'You’ll be signed out and must sign in with a username and password that existed in the backup.', 'terra-firma' ); ?></li>
					<?php endif; ?>
					<li><strong><?php esc_html_e( 'Files are overwritten.', 'terra-firma' ); ?></strong> <?php esc_html_e( 'Plugins, themes and media are replaced by the backup’s copies. Files that only exist on this site are left in place.', 'terra-firma' ); ?></li>
					<li><strong><?php echo esc_html( sprintf( /* translators: %s: date */ __( 'Anything added after %s is lost', 'terra-firma' ), $date ) ); ?></strong> <?php esc_html_e( '— new orders, posts, comments, sign-ups and uploads — unless it’s also in the backup.', 'terra-firma' ); ?></li>
					<li><strong><?php esc_html_e( 'It can’t be undone', 'terra-firma' ); ?></strong> <?php esc_html_e( 'except by restoring the safety backup below.', 'terra-firma' ); ?></li>
					<li><?php esc_html_e( 'It usually takes a few minutes. Visitors may see errors meanwhile. Don’t close this tab.', 'terra-firma' ); ?></li>
				</ul>
			</div>

			<?php if ( ! $block ) : ?>
			<form id="tf-rs-form" class="tf-stack" style="gap:16px" data-file="<?php echo esc_attr( $file ); ?>" data-domain="<?php echo esc_attr( strtolower( $this->host() ) ); ?>">
				<fieldset class="tf-choice">
					<legend class="tf-strong"><?php esc_html_e( 'Safety backup of this site first', 'terra-firma' ); ?></legend>
					<label><input type="radio" name="tf_safety" value="full" checked /> <span><strong><?php esc_html_e( 'Whole site', 'terra-firma' ); ?></strong> <span class="tf-pill is-approved"><?php esc_html_e( 'recommended', 'terra-firma' ); ?></span><span class="tf-muted tf-small"><?php esc_html_e( 'Database and files, so you can undo the restore completely.', 'terra-firma' ); ?></span></span></label>
					<label><input type="radio" name="tf_safety" value="db" /> <span><strong><?php esc_html_e( 'Database only', 'terra-firma' ); ?></strong><span class="tf-muted tf-small"><?php esc_html_e( 'Faster. Keeps your content, users and settings, but not plugin, theme or media files.', 'terra-firma' ); ?></span></span></label>
					<label><input type="radio" name="tf_safety" value="none" /> <span><strong><?php esc_html_e( 'No safety backup', 'terra-firma' ); ?></strong><span class="tf-muted tf-small"><?php esc_html_e( 'Only if you already have a recent backup of this site somewhere else.', 'terra-firma' ); ?></span></span></label>
				</fieldset>
				<p class="tf-alert tf-alert-warn" id="tf-rs-nosafe" hidden style="margin:0"><?php esc_html_e( 'Without a safety backup there is no way back if something goes wrong.', 'terra-firma' ); ?></p>
				<?php if ( ! empty( $info['encrypted'] ) && empty( $info['unlocks'] ) ) : ?>
					<label class="tf-stack" style="gap:6px">
						<span class="tf-strong"><?php esc_html_e( 'Backup password', 'terra-firma' ); ?></span>
						<input type="password" class="tf-input" id="tf-rs-pass" autocomplete="off" style="max-width:360px" />
					</label>
				<?php endif; ?>
				<label class="tf-rs-agree"><input type="checkbox" id="tf-rs-agree" /> <span><?php esc_html_e( 'I understand this overwrites this site’s database and files, signs everyone out, and can’t be undone without a backup.', 'terra-firma' ); ?></span></label>
				<label class="tf-stack" style="gap:6px">
					<span><?php echo wp_kses( sprintf( /* translators: %s: domain */ __( 'To confirm, type %s below:', 'terra-firma' ), '<code>' . esc_html( strtolower( $this->host() ) ) . '</code>' ), array( 'code' => array() ) ); ?></span>
					<input class="tf-input" id="tf-rs-type" autocomplete="off" spellcheck="false" style="max-width:360px" />
				</label>
				<div class="tf-row">
					<button type="submit" class="tf-btn tf-btn-danger" id="tf-rs-go" disabled><?php esc_html_e( 'Replace this site with the backup', 'terra-firma' ); ?></button>
					<a class="tf-btn" href="<?php echo esc_url( $this->url( array( 'tab' => 'restore' ) ) ); ?>"><?php esc_html_e( 'Cancel', 'terra-firma' ); ?></a>
				</div>
			</form>
			<div id="tf-rs-done" hidden class="tf-rs-done">
				<h3 class="tf-h3" style="margin:0 0 6px">✓ <?php esc_html_e( 'Restore complete', 'terra-firma' ); ?></h3>
				<p id="tf-rs-done-msg" style="margin:0 0 6px"></p>
				<p class="tf-muted tf-small" id="tf-rs-done-safety" style="margin:0 0 12px"></p>
				<a class="tf-btn tf-btn-primary" id="tf-rs-login" href="<?php echo esc_url( wp_login_url() ); ?>"><?php esc_html_e( 'Sign in again', 'terra-firma' ); ?></a>
			</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Cloud tab                                                           */
	/* ------------------------------------------------------------------ */

	private function copy_field( $id, $value ) {
		return '<div class="tf-copy"><code id="' . esc_attr( $id ) . '">' . esc_html( $value ) . '</code><button type="button" class="tf-btn tf-btn-xs" data-copy="#' . esc_attr( $id ) . '">' . esc_html__( 'Copy', 'terra-firma' ) . '</button></div>';
	}

	private function form_open( $do, $dest = '' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="tf-stack" style="gap:10px">';
		echo '<input type="hidden" name="action" value="tf_bk_remote" /><input type="hidden" name="do" value="' . esc_attr( $do ) . '" /><input type="hidden" name="dest" value="' . esc_attr( $dest ) . '" />';
		wp_nonce_field( 'tf_bk_remote' );
	}

	private function view_cloud() {
		$s     = TF_Remote::settings();
		$names = TF_Remote::dests();
		$last  = (array) get_option( TF_Remote::LAST, array() );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$paste = isset( $_GET['paste'] ) ? sanitize_key( wp_unslash( $_GET['paste'] ) ) : '';
		$fresh = ! empty( $_GET['fresh'] );
		// phpcs:enable
		$https = 0 === strpos( TF_Remote::redirect_uri(), 'https://' ) || in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1' ), true );
		?>
		<section class="tf-panel">
			<h2 class="tf-h3" style="margin-top:0"><?php esc_html_e( 'Keep copies off this server', 'terra-firma' ); ?></h2>
			<p class="tf-muted" style="margin-top:0"><?php esc_html_e( 'If the server fails or the site is hacked, backups stored on it can be lost too. Connect one or more places below and every new backup is copied there.', 'terra-firma' ); ?></p>
			<?php $this->form_open( 'sync' ); ?>
				<label><input type="checkbox" name="auto" value="1" <?php checked( ! empty( $s['auto'] ) ); ?> /> <?php esc_html_e( 'Copy every new backup to all connected places automatically', 'terra-firma' ); ?></label>
				<label><?php esc_html_e( 'Keep the newest', 'terra-firma' ); ?> <input type="number" class="tf-input" name="keep" min="0" max="500" value="<?php echo (int) $s['keep']; ?>" style="width:80px;min-width:0" /> <?php esc_html_e( 'automatic backups in each place (0 = keep all). Backups you make by hand are never removed.', 'terra-firma' ); ?></label>
				<label><input type="checkbox" name="delete_local" value="1" <?php checked( ! empty( $s['delete_local'] ) ); ?> /> <?php esc_html_e( 'After a backup is copied everywhere, delete it from this server (saves disk space)', 'terra-firma' ); ?></label>
				<div><button class="tf-btn tf-btn-sm" type="submit"><?php esc_html_e( 'Save', 'terra-firma' ); ?></button></div>
			</form>
		</section>

		<div class="tf-cloud-grid">
			<?php foreach ( $names as $d => $label ) : ?>
				<?php
				$drv   = TF_Remote::driver( $d );
				$ready = $drv->ready();
				$cfg   = $s[ $d ];
				$l     = $last[ $d ] ?? null;
				?>
				<section class="tf-panel tf-cloud-card <?php echo $ready ? 'is-on' : ''; ?>" id="tf-cloud-<?php echo esc_attr( $d ); ?>">
					<div class="tf-row" style="justify-content:space-between">
						<strong style="font-size:17px"><?php echo esc_html( $label ); ?></strong>
						<span class="tf-pill <?php echo $ready ? 'is-approved' : ''; ?>"><?php echo $ready ? esc_html__( 'Connected', 'terra-firma' ) : esc_html__( 'Not set up', 'terra-firma' ); ?></span>
					</div>

					<?php if ( $ready ) : ?>
						<p class="tf-small" style="margin:12px 0 4px"><?php echo esc_html( (string) ( $cfg['account'] ?? '' ) ); ?></p>
						<?php if ( $l ) : ?>
							<p class="tf-small <?php echo $l['ok'] ? 'tf-muted' : 'tf-perf-poor'; ?>" style="margin:0 0 4px"><?php echo $l['ok'] ? esc_html( sprintf( /* translators: %s: time */ __( 'Last copy %s ago ✓', 'terra-firma' ), human_time_diff( (int) $l['time'] ) ) ) : esc_html( sprintf( /* translators: 1: time 2: error */ __( 'Last copy failed %1$s ago: %2$s', 'terra-firma' ), human_time_diff( (int) $l['time'] ), $l['error'] ) ); ?></p>
						<?php endif; ?>
						<?php $files = TF_Remote::files( $d, $fresh ); ?>
						<p class="tf-muted tf-small" style="margin:0 0 12px"><?php echo is_wp_error( $files ) ? '<span class="tf-perf-poor">' . esc_html( $files->get_error_message() ) . '</span>' : esc_html( sprintf( /* translators: 1: count 2: size */ _n( '%1$d backup stored (%2$s)', '%1$d backups stored (%2$s)', count( $files ), 'terra-firma' ), count( $files ), size_format( array_sum( wp_list_pluck( $files, 'size' ) ), 1 ) ? size_format( array_sum( wp_list_pluck( $files, 'size' ) ), 1 ) : '0 B' ) ); ?></p>
						<div class="tf-row" style="gap:6px">
							<?php $this->form_open( 'test', $d ); ?><button class="tf-btn tf-btn-xs" type="submit"><?php esc_html_e( 'Test connection', 'terra-firma' ); ?></button></form>
							<?php if ( 'ftp' === $d ) : ?><button type="button" class="tf-btn tf-btn-xs" onclick="this.closest('.tf-cloud-card').querySelector('details').open=true"><?php esc_html_e( 'Edit', 'terra-firma' ); ?></button><?php endif; ?>
							<?php $this->form_open( 'disconnect', $d ); ?><button class="tf-btn tf-btn-xs" type="submit" onclick="return confirm(<?php echo esc_attr( wp_json_encode( __( 'Disconnect? Backups already copied there stay where they are.', 'terra-firma' ) ) ); ?>)"><?php esc_html_e( 'Disconnect', 'terra-firma' ); ?></button></form>
						</div>
					<?php endif; ?>

					<?php if ( 'gdrive' === $d && ! $ready ) : ?>
						<ol class="tf-howto tf-small" style="margin-top:14px">
							<li><div><?php echo wp_kses( sprintf( /* translators: %s: link */ __( 'In %s, create a project (or pick one) and click <strong>Enable</strong> on the Google Drive API.', 'terra-firma' ), '<a href="https://console.cloud.google.com/apis/library/drive.googleapis.com" target="_blank" rel="noopener">Google Cloud Console</a>' ), array( 'a' => array( 'href' => array(), 'target' => array(), 'rel' => array() ), 'strong' => array() ) ); ?></div></li>
							<li><div><?php echo wp_kses( __( 'Open <strong>Google Auth Platform → Branding</strong>, fill in an app name and your email. Under <strong>Audience</strong>, choose External and click <strong>Publish app</strong>. (Apps left in “Testing” are signed out after 7 days.)', 'terra-firma' ), array( 'strong' => array() ) ); ?></div></li>
							<li><div><?php echo wp_kses( __( 'Under <strong>Clients</strong>, click <strong>Create client</strong>, pick <strong>Web application</strong>, and add this as an <strong>Authorized redirect URI</strong>:', 'terra-firma' ), array( 'strong' => array() ) ); ?></div><?php echo $this->copy_field( 'tf-gd-redirect', TF_Remote::redirect_uri() ); // phpcs:ignore WordPress.Security.EscapeOutput ?></li>
							<li><div><?php esc_html_e( 'Copy the Client ID and Client secret into the boxes below.', 'terra-firma' ); ?></div></li>
						</ol>
						<?php if ( ! $https ) : ?><p class="tf-alert tf-alert-warn tf-small"><?php esc_html_e( 'Google only accepts https addresses. Turn on HTTPS for this site first.', 'terra-firma' ); ?></p><?php endif; ?>
						<?php $this->form_open( 'connect', 'gdrive' ); ?>
							<input class="tf-input" name="client_id" placeholder="<?php esc_attr_e( 'Client ID', 'terra-firma' ); ?>" value="<?php echo esc_attr( $cfg['client_id'] ?? '' ); ?>" required autocomplete="off" data-1p-ignore data-lpignore="true" data-bwignore data-form-type="other" />
							<input class="tf-input" type="text" name="client_secret" spellcheck="false" style="-webkit-text-security:disc" placeholder="<?php echo ! empty( $cfg['client_secret'] ) ? esc_attr__( 'Client secret (saved, leave blank to keep)', 'terra-firma' ) : esc_attr__( 'Client secret', 'terra-firma' ); ?>" autocomplete="off" data-1p-ignore data-lpignore="true" data-bwignore data-form-type="other" />
							<div><button class="tf-btn tf-btn-primary" type="submit"><?php esc_html_e( 'Save and sign in with Google', 'terra-firma' ); ?></button></div>
							<p class="tf-muted tf-small" style="margin:0"><?php echo esc_html( sprintf( /* translators: %s: folder */ __( 'Terra Firma can only see files it creates. Backups go in a folder called “%s”.', 'terra-firma' ), TF_Remote::folder_name() ) ); ?></p>
						</form>
					<?php endif; ?>

					<?php if ( 'dropbox' === $d && ! $ready ) : ?>
						<?php if ( 'dropbox' === $paste && ! empty( $cfg['client_id'] ) ) : ?>
							<ol class="tf-howto tf-small" style="margin-top:14px">
								<li><div><a class="tf-btn tf-btn-sm" target="_blank" rel="noopener" href="<?php echo esc_url( TF_Remote::oauth_start( 'dropbox', true ) ); ?>"><?php esc_html_e( 'Open Dropbox and click Allow', 'terra-firma' ); ?> ↗</a></div></li>
								<li><div><?php esc_html_e( 'Dropbox shows a code. Paste it here:', 'terra-firma' ); ?></div>
									<?php $this->form_open( 'paste', 'dropbox' ); ?>
										<div class="tf-row"><input class="tf-input" name="code" required autocomplete="off" style="flex:1" /><button class="tf-btn tf-btn-primary" type="submit"><?php esc_html_e( 'Finish', 'terra-firma' ); ?></button></div>
									</form>
								</li>
							</ol>
						<?php else : ?>
							<ol class="tf-howto tf-small" style="margin-top:14px">
								<li><div><?php echo wp_kses( sprintf( /* translators: %s: link */ __( 'In the %s, click <strong>Create app</strong>: Scoped access, <strong>App folder</strong>, any name.', 'terra-firma' ), '<a href="https://www.dropbox.com/developers/apps" target="_blank" rel="noopener">Dropbox App Console</a>' ), array( 'a' => array( 'href' => array(), 'target' => array(), 'rel' => array() ), 'strong' => array() ) ); ?></div></li>
								<li><div><?php echo wp_kses( __( 'On the <strong>Permissions</strong> tab, tick <code>files.content.write</code> and <code>files.content.read</code>, then <strong>Submit</strong>.', 'terra-firma' ), array( 'strong' => array(), 'code' => array() ) ); ?></div></li>
								<?php if ( $https ) : ?>
									<li><div><?php echo wp_kses( __( 'On the <strong>Settings</strong> tab, add this under <strong>Redirect URIs</strong>:', 'terra-firma' ), array( 'strong' => array() ) ); ?></div><?php echo $this->copy_field( 'tf-db-redirect', TF_Remote::redirect_uri() ); // phpcs:ignore WordPress.Security.EscapeOutput ?></li>
								<?php endif; ?>
								<li><div><?php esc_html_e( 'Copy the App key and App secret from the Settings tab into the boxes below.', 'terra-firma' ); ?></div></li>
							</ol>
							<?php $this->form_open( 'connect', 'dropbox' ); ?>
								<input class="tf-input" name="client_id" placeholder="<?php esc_attr_e( 'App key', 'terra-firma' ); ?>" value="<?php echo esc_attr( $cfg['client_id'] ?? '' ); ?>" required autocomplete="off" data-1p-ignore data-lpignore="true" data-bwignore data-form-type="other" />
								<input class="tf-input" type="text" name="client_secret" spellcheck="false" style="-webkit-text-security:disc" placeholder="<?php echo ! empty( $cfg['client_secret'] ) ? esc_attr__( 'App secret (saved, leave blank to keep)', 'terra-firma' ) : esc_attr__( 'App secret', 'terra-firma' ); ?>" autocomplete="off" data-1p-ignore data-lpignore="true" data-bwignore data-form-type="other" />
								<?php if ( $https ) : ?>
									<label class="tf-small"><input type="checkbox" name="paste" value="1" /> <?php esc_html_e( 'Use a code instead of a redirect (if you skipped step 3)', 'terra-firma' ); ?></label>
								<?php else : ?>
									<input type="hidden" name="paste" value="1" />
								<?php endif; ?>
								<div><button class="tf-btn tf-btn-primary" type="submit"><?php esc_html_e( 'Save and sign in with Dropbox', 'terra-firma' ); ?></button></div>
								<p class="tf-muted tf-small" style="margin:0"><?php echo esc_html( sprintf( /* translators: %s: folder */ __( 'Backups go in Apps › your app › %s.', 'terra-firma' ), TF_Remote::folder_name() ) ); ?></p>
							</form>
						<?php endif; ?>
					<?php endif; ?>

					<?php if ( 'ftp' === $d ) : ?>
						<details <?php echo $ready ? '' : 'open'; ?> style="margin-top:<?php echo $ready ? '10px' : '14px'; ?>">
							<summary class="tf-small" style="cursor:pointer<?php echo $ready ? '' : ';display:none'; ?>"><?php esc_html_e( 'Server details', 'terra-firma' ); ?></summary>
							<?php $this->form_open( 'ftp', 'ftp' ); ?>
								<div class="tf-row" style="gap:8px">
									<select class="tf-input" name="proto" id="tf-ftp-proto" style="min-width:0;flex:1">
										<?php foreach ( array( 'sftp' => 'SFTP (SSH)', 'ftps' => __( 'FTPS (FTP over TLS)', 'terra-firma' ), 'ftp' => __( 'FTP (not encrypted)', 'terra-firma' ) ) as $k => $v ) : ?>
											<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $cfg['proto'], $k ); ?> <?php disabled( ! TF_Remote_FTP::supported( $k ) ); ?>><?php echo esc_html( $v . ( TF_Remote_FTP::supported( $k ) ? '' : ' — ' . __( 'not available on this server', 'terra-firma' ) ) ); ?></option>
										<?php endforeach; ?>
									</select>
								</div>
								<div class="tf-row" style="gap:8px">
									<input class="tf-input" name="host" placeholder="<?php esc_attr_e( 'Host, e.g. backup.example.com', 'terra-firma' ); ?>" value="<?php echo esc_attr( $cfg['host'] ); ?>" style="flex:3;min-width:0" required />
									<input class="tf-input" name="port" placeholder="<?php esc_attr_e( 'Port', 'terra-firma' ); ?>" value="<?php echo esc_attr( $cfg['port'] ); ?>" style="flex:1;min-width:0" inputmode="numeric" />
								</div>
								<input class="tf-input" name="user" placeholder="<?php esc_attr_e( 'Username', 'terra-firma' ); ?>" value="<?php echo esc_attr( $cfg['user'] ); ?>" required autocomplete="off" data-1p-ignore data-lpignore="true" data-bwignore data-form-type="other" />
								<input class="tf-input" type="text" name="pass" spellcheck="false" style="-webkit-text-security:disc" placeholder="<?php echo '' !== $cfg['pass'] ? esc_attr__( 'Password (saved, leave blank to keep)', 'terra-firma' ) : esc_attr__( 'Password', 'terra-firma' ); ?>" autocomplete="off" data-1p-ignore data-lpignore="true" data-bwignore data-form-type="other" />
								<details class="tf-small tf-ftp-sftp"><summary style="cursor:pointer"><?php esc_html_e( 'Sign in with an SSH key instead', 'terra-firma' ); ?><?php echo '' !== $cfg['key'] ? ' ✓' : ''; ?></summary>
									<textarea class="tf-input" name="key" rows="4" style="width:100%;height:auto;padding:8px;font-family:Menlo,Consolas,monospace;font-size:12px" placeholder="-----BEGIN OPENSSH PRIVATE KEY-----"></textarea>
									<span class="tf-muted"><?php esc_html_e( 'Paste a private key (leave blank to keep the saved one). The password box is then the key’s passphrase, if it has one.', 'terra-firma' ); ?></span>
									<?php if ( '' !== $cfg['key'] ) : ?><label><input type="checkbox" name="clear_key" value="1" /> <?php esc_html_e( 'Remove the saved key', 'terra-firma' ); ?></label><?php endif; ?>
								</details>
								<input class="tf-input" name="path" placeholder="<?php esc_attr_e( 'Folder, e.g. backups/my-site', 'terra-firma' ); ?>" value="<?php echo esc_attr( $cfg['path'] ); ?>" />
								<span class="tf-muted tf-small" style="margin-top:-6px"><?php esc_html_e( 'Inside your login folder, unless it starts with /. Created if it doesn’t exist.', 'terra-firma' ); ?></span>
								<label class="tf-small tf-ftp-ftps"><input type="checkbox" name="insecure" value="1" <?php checked( ! empty( $cfg['insecure'] ) ); ?> /> <?php esc_html_e( 'Accept a self-signed certificate', 'terra-firma' ); ?></label>
								<label class="tf-small tf-ftp-ftp"><input type="checkbox" name="active" value="1" <?php checked( ! empty( $cfg['active'] ) ); ?> /> <?php esc_html_e( 'Use active mode (only if passive mode fails)', 'terra-firma' ); ?></label>
								<div><button class="tf-btn tf-btn-primary" type="submit"><?php esc_html_e( 'Save and test', 'terra-firma' ); ?></button></div>
								<p class="tf-muted tf-small" style="margin:0"><?php esc_html_e( 'The test uploads a tiny file and deletes it again.', 'terra-firma' ); ?></p>
							</form>
						</details>
					<?php endif; ?>
				</section>
			<?php endforeach; ?>
		</div>

		<?php $this->cloud_files(); ?>
		<?php
	}

	private function cloud_files() {
		$conn  = TF_Remote::connected();
		$names = TF_Remote::dests();
		if ( ! $conn ) {
			return;
		}
		$rows = array();
		foreach ( $conn as $d ) {
			$files = TF_Remote::files( $d );
			if ( is_wp_error( $files ) ) {
				continue;
			}
			foreach ( $files as $f ) {
				$f['dest'] = $d;
				$rows[]    = $f;
			}
		}
		usort( $rows, function ( $a, $b ) { return $b['time'] <=> $a['time']; } );
		?>
		<section class="tf-panel tf-flush">
			<div class="tf-row" style="justify-content:space-between;padding:18px 24px 8px">
				<h2 class="tf-h3" style="margin:0"><?php esc_html_e( 'Backups in the cloud', 'terra-firma' ); ?></h2>
				<a class="tf-btn tf-btn-xs" href="<?php echo esc_url( $this->url( array( 'tab' => 'cloud', 'fresh' => 1 ) ) ); ?>"><?php esc_html_e( 'Refresh', 'terra-firma' ); ?></a>
			</div>
			<?php if ( ! $rows ) : ?>
				<p class="tf-muted tf-pad" style="margin:0"><?php esc_html_e( 'Nothing copied yet. New backups are copied automatically, or use “Copy to cloud” on the Backups tab.', 'terra-firma' ); ?></p>
			<?php else : ?>
				<div class="tf-scroll"><table class="tf-table">
					<thead><tr><th><?php esc_html_e( 'File', 'terra-firma' ); ?></th><th><?php esc_html_e( 'Where', 'terra-firma' ); ?></th><th><?php esc_html_e( 'Size', 'terra-firma' ); ?></th><th><?php esc_html_e( 'Copied', 'terra-firma' ); ?></th><th></th></tr></thead>
					<tbody>
						<?php foreach ( array_slice( $rows, 0, 100 ) as $f ) : ?>
							<tr>
								<td><code class="tf-small"><?php echo esc_html( $f['name'] ); ?></code></td>
								<td><?php echo esc_html( $names[ $f['dest'] ] ); ?></td>
								<td class="tf-nowrap"><?php echo esc_html( size_format( $f['size'], 1 ) ); ?></td>
								<td class="tf-nowrap tf-muted"><?php echo $f['time'] ? esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $f['time'] ) ) : '—'; ?></td>
								<td class="tf-nowrap tf-right">
									<button type="button" class="tf-btn tf-btn-xs tf-bk-pull" data-dest="<?php echo esc_attr( $f['dest'] ); ?>" data-id="<?php echo esc_attr( $f['id'] ); ?>"><?php esc_html_e( 'Restore…', 'terra-firma' ); ?></button>
									<button type="button" class="tf-btn tf-btn-xs tf-bk-pull" data-dest="<?php echo esc_attr( $f['dest'] ); ?>" data-id="<?php echo esc_attr( $f['id'] ); ?>" data-only="1"><?php esc_html_e( 'Download to server', 'terra-firma' ); ?></button>
									<?php $this->form_open( 'delete', $f['dest'] ); ?>
										<input type="hidden" name="id" value="<?php echo esc_attr( $f['id'] ); ?>" /><input type="hidden" name="name" value="<?php echo esc_attr( $f['name'] ); ?>" />
										<button class="tf-btn tf-btn-xs" type="submit" onclick="return confirm(<?php echo esc_attr( wp_json_encode( sprintf( /* translators: %s: service */ __( 'Delete this backup from %s permanently?', 'terra-firma' ), $names[ $f['dest'] ] ) ) ); ?>)"><?php esc_html_e( 'Delete', 'terra-firma' ); ?></button>
									</form>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table></div>
			<?php endif; ?>
		</section>
		<?php
	}

	public function remote_action() {
		check_admin_referer( 'tf_bk_remote' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$do   = sanitize_key( wp_unslash( $_POST['do'] ?? '' ) );
		$dest = sanitize_key( wp_unslash( $_POST['dest'] ?? '' ) );
		$msg  = '';
		$args = array( 'tab' => 'cloud' );
		$s    = TF_Remote::settings();
		switch ( $do ) {
			case 'sync':
				$s['auto']         = ! empty( $_POST['auto'] );
				$s['keep']         = max( 0, min( 500, (int) ( $_POST['keep'] ?? 10 ) ) );
				$s['delete_local'] = ! empty( $_POST['delete_local'] );
				TF_Remote::save( $s );
				$msg = __( 'Saved.', 'terra-firma' );
				break;
			case 'connect':
				if ( ! in_array( $dest, array( 'gdrive', 'dropbox' ), true ) ) {
					break;
				}
				$vals = array( 'client_id' => sanitize_text_field( wp_unslash( $_POST['client_id'] ?? '' ) ) );
				$sec  = trim( (string) wp_unslash( $_POST['client_secret'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- a secret, stored as given.
				if ( '' !== $sec ) {
					$vals['client_secret'] = $sec;
				}
				TF_Remote::update_dest( $dest, $vals );
				if ( empty( TF_Remote::settings()[ $dest ]['client_secret'] ) ) {
					$msg = __( 'Add the secret too.', 'terra-firma' );
					break;
				}
				if ( 'dropbox' === $dest && ! empty( $_POST['paste'] ) ) {
					$args['paste'] = 'dropbox';
					break;
				}
				wp_redirect( TF_Remote::oauth_start( $dest ) ); // phpcs:ignore WordPress.Security.SafeRedirect -- the provider's sign-in page.
				exit;
			case 'paste':
				$msg = TF_Remote::finish_oauth( 'dropbox', sanitize_text_field( wp_unslash( $_POST['code'] ?? '' ) ), '' );
				break;
			case 'ftp':
				$f = $s['ftp'];
				foreach ( array( 'proto', 'host', 'user', 'path' ) as $k ) {
					$f[ $k ] = sanitize_text_field( wp_unslash( $_POST[ $k ] ?? '' ) );
				}
				$f['proto']    = in_array( $f['proto'], array( 'ftp', 'ftps', 'sftp' ), true ) ? $f['proto'] : 'sftp';
				$f['port']     = (int) ( $_POST['port'] ?? 0 ) ? (string) (int) $_POST['port'] : '';
				$f['insecure'] = ! empty( $_POST['insecure'] );
				$f['active']   = ! empty( $_POST['active'] );
				$pass          = (string) wp_unslash( $_POST['pass'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- a password, stored as given.
				if ( '' !== $pass ) {
					$f['pass'] = $pass;
				}
				$key = trim( (string) wp_unslash( $_POST['key'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- a private key, stored as given.
				if ( '' !== $key ) {
					$f['key'] = $key;
				} elseif ( ! empty( $_POST['clear_key'] ) ) {
					$f['key'] = '';
				}
				$f['enabled'] = true;
				$s['ftp']     = $f;
				TF_Remote::save( $s );
				$do = 'test';
				// Fall through to the test.
			case 'test':
				$drv = TF_Remote::driver( $dest );
				try {
					$acct = $drv->account();
					TF_Remote::update_dest( $dest, array( 'account' => $acct ) );
					delete_transient( 'tf_bk_list_' . $dest );
					/* translators: %s: account */
					$msg = sprintf( __( 'Connection works: %s', 'terra-firma' ), $acct );
				} catch ( Throwable $e ) {
					/* translators: %s: error */
					$msg = sprintf( __( 'Connection failed: %s', 'terra-firma' ), $e->getMessage() );
					if ( 'ftp' === $dest ) {
						TF_Remote::update_dest( 'ftp', array( 'enabled' => false ) );
					}
				}
				break;
			case 'disconnect':
				TF_Remote::disconnect( $dest );
				$msg = __( 'Disconnected.', 'terra-firma' );
				break;
			case 'delete':
				$ok  = TF_Remote::delete_remote( $dest, sanitize_text_field( wp_unslash( $_POST['id'] ?? '' ) ), sanitize_file_name( wp_unslash( $_POST['name'] ?? '' ) ) );
				$msg = $ok ? __( 'Deleted from the cloud.', 'terra-firma' ) : __( 'Couldn’t delete it.', 'terra-firma' );
				break;
		}
		// phpcs:enable
		if ( $msg ) {
			$args['tf_msg'] = rawurlencode( $msg );
		}
		wp_safe_redirect( $this->url( $args ) . '#tf-cloud-' . $dest );
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Script                                                              */
	/* ------------------------------------------------------------------ */

	private function script() {
		$i18n = array(
			'export'   => __( 'Creating backup', 'terra-firma' ),
			'import'   => __( 'Restoring', 'terra-firma' ),
			'upload'   => __( 'Uploading', 'terra-firma' ),
			'push'     => __( 'Copying to the cloud', 'terra-firma' ),
			'pull'     => __( 'Downloading from the cloud', 'terra-firma' ),
			'safety'   => __( 'Step 1 of 2: safety backup of this site', 'terra-firma' ),
			'restore'  => __( 'Step 2 of 2: restoring the backup', 'terra-firma' ),
			'failed'   => __( 'Something went wrong:', 'terra-firma' ),
			'retry'    => __( 'Connection lost — retrying…', 'terra-firma' ),
			'notwp'    => __( 'Choose a .wpress file.', 'terra-firma' ),
			'leave'    => __( 'A backup job is still running. Leave anyway?', 'terra-firma' ),
			'last'     => __( 'Last chance: replace this entire site with the backup now?', 'terra-firma' ),
			/* translators: %s: file name */
			'safetyok' => __( 'Your safety backup is saved on the Backups tab as %s.', 'terra-firma' ),
			'nosafety' => __( 'No safety backup was made.', 'terra-firma' ),
		);
		?>
		<script>
		jQuery( function ( $ ) {
			var nonce = <?php echo wp_json_encode( wp_create_nonce( 'tf_bk' ) ); ?>, T = <?php echo wp_json_encode( $i18n ); ?>, busy = false, page = <?php echo wp_json_encode( $this->url() ); ?>;
			window.addEventListener( 'beforeunload', function ( e ) { if ( busy ) { e.preventDefault(); e.returnValue = T.leave; return T.leave; } } );
			function show( title ) { $( '#tf-bk-progress' ).prop( 'hidden', false )[0].scrollIntoView( { behavior: 'smooth', block: 'center' } ); $( '#tf-bk-title' ).text( title ); $( '#tf-bk-msg' ).text( '' ); $( '#tf-bk-keep' ).prop( 'hidden', false ); bar( 0 ); }
			function bar( p ) { $( '#tf-bk-bar' ).css( 'width', p + '%' ); $( '#tf-bk-pct' ).text( p + '%' ); }
			function fail( m ) { busy = false; $( '#tf-bk-msg' ).html( '' ).append( $( '<span class="tf-perf-poor">' ).text( T.failed + ' ' + m ) ); $( '#tf-bk-keep' ).prop( 'hidden', true ); $( '#tf-rs-go' ).prop( 'disabled', false ); }
			function start( type, params ) {
				return $.post( ajaxurl, { action: 'tf_bk_start', nonce: nonce, type: type, params: JSON.stringify( params ) } );
			}
			function run( job, done, tries ) {
				tries = tries || 0;
				$.ajax( { url: ajaxurl, method: 'POST', timeout: 120000, data: { action: 'tf_bk_step', id: job.id, secret: job.secret } } ).done( function ( r ) {
					if ( ! r || ! r.success ) { return fail( ( r && r.data && r.data.message ) || 'Error' ); }
					var j = r.data; bar( j.progress ); $( '#tf-bk-msg' ).text( j.message );
					if ( 'error' === j.status ) { return fail( j.message ); }
					if ( 'done' === j.status ) { return done( j ); }
					run( job, done, 0 );
				} ).fail( function ( x ) {
					if ( tries > 20 ) { return fail( x.status + ' ' + x.statusText ); }
					$( '#tf-bk-msg' ).text( T.retry ); setTimeout( function () { run( job, done, tries + 1 ); }, 3000 );
				} );
			}
			function job( type, params, title, done ) {
				show( title );
				start( type, params ).done( function ( r ) {
					if ( ! r || ! r.success ) { return fail( ( r && r.data && r.data.message ) || 'Error' ); }
					run( r.data, done );
				} ).fail( function ( x ) { fail( ( x.responseJSON && x.responseJSON.data && x.responseJSON.data.message ) || 'start' ); } );
			}

			/* Backups tab */
			$( '#tf-bk-export' ).on( 'click', function () {
				if ( busy ) { return; } busy = true;
				var p = {}; $( '.tf-bk-opt:checked' ).each( function () { p[ this.value ] = 1; } );
				if ( $( '#tf-bk-find' ).val() ) { p.replace = {}; p.replace[ $( '#tf-bk-find' ).val() ] = $( '#tf-bk-repl' ).val(); }
				job( 'export', p, T.export, function ( j ) {
					if ( j.result && j.result.push ) { show( T.push ); return run( j.result.push, function () { busy = false; window.location = page; } ); }
					busy = false; window.location = page;
				} );
			} );
			$( document ).on( 'click', '.tf-bk-push', function () {
				if ( busy ) { return; } busy = true;
				job( 'push', { archive: $( this ).data( 'name' ), dests: String( $( this ).data( 'dests' ) ).split( ',' ) }, T.push, function () { busy = false; window.location = page; } );
			} );

			/* Restore: choose */
			$( document ).on( 'click', '.tf-bk-pull', function () {
				if ( busy ) { return; } busy = true;
				var only = $( this ).data( 'only' );
				job( 'pull', { dest: $( this ).data( 'dest' ), id: String( $( this ).data( 'id' ) ) }, T.pull, function ( j ) {
					busy = false;
					window.location = only ? page : page + '&tab=restore&file=' + encodeURIComponent( j.result.name );
				} );
			} );
			function upload( file ) {
				if ( ! /\.wpress$/i.test( file.name ) ) { return alert( T.notwp ); }
				if ( busy ) { return; } busy = true;
				show( T.upload + ' ' + file.name );
				var size = 5 * 1024 * 1024, offset = 0, token = Math.random().toString( 36 ).slice( 2 ) + Date.now().toString( 36 ), tries = 0;
				function next() {
					var fd = new FormData();
					fd.append( 'action', 'tf_bk_upload' ); fd.append( 'nonce', nonce ); fd.append( 'token', token );
					fd.append( 'name', file.name ); fd.append( 'offset', offset ); fd.append( 'total', file.size );
					fd.append( 'chunk', file.slice( offset, offset + size ), 'chunk' );
					$.ajax( { url: ajaxurl, method: 'POST', data: fd, processData: false, contentType: false, timeout: 300000 } ).done( function ( r ) {
						if ( ! r || ! r.success ) { return fail( ( r && r.data && r.data.message ) || 'upload' ); }
						tries = 0; offset = r.data.received; bar( Math.floor( offset / file.size * 100 ) );
						if ( r.data.done ) { busy = false; window.location = page + '&tab=restore&file=' + encodeURIComponent( r.data.name ); return; }
						next();
					} ).fail( function ( x ) {
						if ( 413 === x.status && size > 262144 ) { size = Math.floor( size / 4 ); return next(); }
						if ( ++tries > 10 ) { return fail( x.status + ' ' + x.statusText ); }
						setTimeout( next, 2000 );
					} );
				}
				next();
			}
			$( '#tf-bk-file' ).on( 'change', function () { if ( this.files[0] ) { upload( this.files[0] ); } } );
			$( '#tf-bk-drop' ).on( 'dragover', function ( e ) { e.preventDefault(); $( this ).addClass( 'is-over' ); } ).on( 'dragleave', function () { $( this ).removeClass( 'is-over' ); } ).on( 'drop', function ( e ) {
				e.preventDefault(); $( this ).removeClass( 'is-over' );
				var f = e.originalEvent.dataTransfer.files[0]; if ( f ) { upload( f ); }
			} );

			/* Restore: confirm */
			var $f = $( '#tf-rs-form' );
			function gate() {
				var typed = $.trim( $( '#tf-rs-type' ).val() || '' ).toLowerCase().replace( /^https?:\/\//, '' ).replace( /\/$/, '' );
				$( '#tf-rs-go' ).prop( 'disabled', busy || ! $( '#tf-rs-agree' ).is( ':checked' ) || typed !== String( $f.data( 'domain' ) ) );
				$( '#tf-rs-nosafe' ).prop( 'hidden', 'none' !== $f.find( '[name=tf_safety]:checked' ).val() );
			}
			$f.on( 'input change', gate );
			$f.on( 'submit', function ( e ) {
				e.preventDefault(); gate();
				if ( busy || $( '#tf-rs-go' ).prop( 'disabled' ) || ! window.confirm( T.last ) ) { return; }
				busy = true; $( '#tf-rs-go' ).prop( 'disabled', true ); $f.find( 'input' ).prop( 'disabled', true );
				var safety = $f.find( '[name=tf_safety]:checked' ).val(), saved = '';
				var $s = $( '#tf-rs-steps li' ); $s.eq( 1 ).removeClass( 'is-active' ).addClass( 'is-done' ).find( '.tf-step-n' ).text( '✓' ); $s.eq( 2 ).addClass( 'is-active' );
				var restore = function () {
					job( 'import', { archive: $f.data( 'file' ), password: $( '#tf-rs-pass' ).length ? $( '#tf-rs-pass' ).val() : '' }, T.restore, function ( j ) {
						busy = false; $( '#tf-bk-progress' ).prop( 'hidden', true ); $f.prop( 'hidden', true );
						$s.eq( 2 ).removeClass( 'is-active' ).addClass( 'is-done' ).find( '.tf-step-n' ).text( '✓' );
						$( '#tf-rs-done-msg' ).text( j.message );
						$( '#tf-rs-done-safety' ).text( saved ? T.safetyok.replace( '%s', saved ) : T.nosafety );
						if ( j.result && j.result.login ) { $( '#tf-rs-login' ).attr( 'href', j.result.login ); }
						$( '#tf-rs-done' ).prop( 'hidden', false )[0].scrollIntoView( { behavior: 'smooth', block: 'center' } );
					} );
				};
				if ( 'none' === safety ) { return restore(); }
				job( 'export', 'db' === safety ? { safety: 1, no_files: 1, label: 'Before restore' } : { safety: 1, label: 'Before restore' }, T.safety, function ( j ) {
					saved = ( j.result && j.result.name ) || ''; restore();
				} );
			} );

			$( '#tf-ftp-proto' ).on( 'change', function () {
				var v = this.value; $( '.tf-ftp-sftp' ).toggle( 'sftp' === v ); $( '.tf-ftp-ftps' ).toggle( 'ftps' === v ); $( '.tf-ftp-ftp' ).toggle( 'sftp' !== v );
			} ).trigger( 'change' );
			$( '[data-copy]' ).on( 'click', function () {
				var $b = $( this ); navigator.clipboard && navigator.clipboard.writeText( $( $b.data( 'copy' ) ).text() ).then( function () { $b.text( <?php echo wp_json_encode( __( 'Copied', 'terra-firma' ) ); ?> ); } );
			} );
		} );
		</script>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* AJAX                                                                */
	/* ------------------------------------------------------------------ */

	public function exposure() {
		check_admin_referer( 'tf_bk_exposure' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ) );
		}
		$r = TF_Backup::exposure_test();
		wp_safe_redirect( $this->url( array( 'tf_msg' => rawurlencode( $r['detail'] ) ) ) );
		exit;
	}

	public function ajax_start() {
		check_ajax_referer( 'tf_bk', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'terra-firma' ) ), 403 );
		}
		$type   = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : '';
		$params = isset( $_POST['params'] ) ? json_decode( wp_unslash( $_POST['params'] ), true ) : array(); // phpcs:ignore
		$params = is_array( $params ) ? $params : array();
		if ( 'push' === $type ) {
			$job = TF_Remote::start_push( (string) ( $params['archive'] ?? '' ), array_map( 'sanitize_key', (array) ( $params['dests'] ?? array() ) ) );
			if ( ! $job ) {
				wp_send_json_error( array( 'message' => __( 'Nothing to copy, or no cloud storage connected.', 'terra-firma' ) ), 400 );
			}
			wp_send_json_success( array( 'id' => $job['id'], 'secret' => $job['secret'] ) );
		}
		if ( 'pull' === $type ) {
			$job = TF_Remote::start_pull( sanitize_key( $params['dest'] ?? '' ), sanitize_text_field( (string) ( $params['id'] ?? '' ) ) );
			if ( is_wp_error( $job ) ) {
				wp_send_json_error( array( 'message' => $job->get_error_message() ), 404 );
			}
			wp_send_json_success( array( 'id' => $job['id'], 'secret' => $job['secret'] ) );
		}
		$clean = array();
		foreach ( array( 'no_media', 'no_plugins', 'no_inactive_plugins', 'no_themes', 'no_inactive_themes', 'no_spam', 'no_revisions', 'no_database', 'no_files', 'safety' ) as $k ) {
			if ( ! empty( $params[ $k ] ) ) {
				$clean[ $k ] = 1;
			}
		}
		if ( ! empty( $params['replace'] ) && is_array( $params['replace'] ) ) {
			foreach ( $params['replace'] as $o => $n ) {
				if ( '' !== trim( (string) $o ) ) {
					$clean['replace'][ sanitize_text_field( $o ) ] = sanitize_text_field( (string) $n );
				}
			}
		}
		$clean['label'] = sanitize_text_field( (string) ( $params['label'] ?? '' ) );
		if ( 'import' === $type ) {
			if ( ! TF_Backup::path( (string) ( $params['archive'] ?? '' ) ) ) {
				wp_send_json_error( array( 'message' => __( 'Backup file not found.', 'terra-firma' ) ), 404 );
			}
			$pw = (string) ( $params['password'] ?? '' );
			if ( '' !== $pw ) {
				$file = TF_Backup::path( (string) $params['archive'] );
				if ( TF_Backup_Crypt::is_encrypted( $file ) && ! TF_Backup_Crypt::check_password( $file, $pw ) ) {
					wp_send_json_error( array( 'message' => __( 'Wrong backup password.', 'terra-firma' ) ), 400 );
				}
			}
			$job = TF_Backup::start_import( (string) $params['archive'], array( 'password' => $pw ) );
		} else {
			$job = TF_Backup::start_export( $clean );
		}
		wp_send_json_success( array( 'id' => $job['id'], 'secret' => $job['secret'] ) );
	}

	/** Authorised by the job's secret: after a restore the old login no longer exists. */
	public function ajax_step() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$id     = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
		$secret = isset( $_POST['secret'] ) ? sanitize_text_field( wp_unslash( $_POST['secret'] ) ) : '';
		// phpcs:enable
		if ( ! TF_Backup::verify( $id, $secret ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown or expired job.', 'terra-firma' ) ), 403 );
		}
		$job = TF_Backup::step( $id );
		wp_send_json_success(
			array(
				'status'   => $job['status'],
				'progress' => (int) $job['progress'],
				'message'  => (string) $job['message'],
				'result'   => $job['result'] ?? null,
			)
		);
	}

	public function ajax_upload() {
		check_ajax_referer( 'tf_bk', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'terra-firma' ) ), 403 );
		}
		if ( empty( $_FILES['chunk']['tmp_name'] ) || ! is_uploaded_file( $_FILES['chunk']['tmp_name'] ) ) { // phpcs:ignore
			wp_send_json_error( array( 'message' => __( 'No data received. The server may limit upload size.', 'terra-firma' ) ), 400 );
		}
		$r = TF_Backup::receive_chunk(
			sanitize_key( wp_unslash( $_POST['token'] ?? '' ) ),
			sanitize_file_name( wp_unslash( $_POST['name'] ?? '' ) ),
			(int) ( $_POST['offset'] ?? 0 ),
			(int) ( $_POST['total'] ?? 0 ),
			$_FILES['chunk']['tmp_name'] // phpcs:ignore
		);
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( array( 'message' => $r->get_error_message() ), 400 );
		}
		wp_send_json_success( $r );
	}

	public function ajax_inspect() {
		check_ajax_referer( 'tf_bk', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		wp_send_json_success( TF_Backup::inspect( sanitize_file_name( wp_unslash( $_POST['name'] ?? '' ) ) ) );
	}

	public function download() {
		check_admin_referer( 'tf_bk_download' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ) );
		}
		$path = TF_Backup::path( sanitize_file_name( wp_unslash( $_GET['file'] ?? '' ) ) );
		if ( ! $path ) {
			wp_die( esc_html__( 'Backup not found.', 'terra-firma' ) );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore
		}
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: application/octet-stream' );
		header( 'Content-Disposition: attachment; filename="' . basename( $path ) . '"' );
		header( 'Content-Length: ' . filesize( $path ) );
		header( 'X-Accel-Buffering: no' );
		$h = fopen( $path, 'rb' );
		while ( ! feof( $h ) ) {
			echo fread( $h, 1048576 ); // phpcs:ignore
			flush();
		}
		fclose( $h );
		exit;
	}

	public function delete() {
		check_admin_referer( 'tf_bk_delete' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ) );
		}
		$name = sanitize_file_name( wp_unslash( $_GET['file'] ?? '' ) );
		$ok   = TF_Backup::delete( $name );
		wp_safe_redirect( $this->url( array( 'tf_msg' => rawurlencode( $ok ? __( 'Backup deleted from this server.', 'terra-firma' ) : __( 'Couldn’t delete that backup.', 'terra-firma' ) ) ) ) );
		exit;
	}
}

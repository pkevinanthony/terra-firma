<?php
/**
 * Terra Firma → Email: the email log (every email, sent or failed, with
 * search, filters, details, resend and export) and the test tools (check the
 * connection without sending; send a test email through either mailer).
 */

defined( 'ABSPATH' ) || exit;

class TF_Mail_Admin {

	const PAGE = 'terra-firma-email';
	const PER  = 25;

	private $hook = '';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ), 24 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_tf_mail_test_send', array( $this, 'send_test' ) );
		add_action( 'admin_post_tf_mail_check', array( $this, 'check' ) );
		add_action( 'admin_post_tf_mail_bulk', array( $this, 'bulk' ) );
		add_action( 'admin_post_tf_mail_delete_all', array( $this, 'delete_all' ) );
		add_action( 'admin_post_tf_mail_export', array( $this, 'export' ) );
		add_action( 'admin_post_tf_mail_resend', array( $this, 'resend_one' ) );
	}

	public static function active() {
		return TF_Settings::is_enabled( 'email_smtp' );
	}

	public function menu() {
		if ( ! self::active() ) {
			return;
		}
		$this->hook = add_submenu_page( 'terra-firma', __( 'Email ‹ Terra Firma', 'terra-firma' ), __( 'Email', 'terra-firma' ), 'manage_options', self::PAGE, array( $this, 'render' ) );
	}

	public function assets( $hook ) {
		if ( $hook !== $this->hook ) {
			return;
		}
		TF_Admin::enqueue_shell();
		wp_enqueue_style( 'tf-seo', TF_URL . 'assets/seo.css', array( 'tf-admin' ), TF_VERSION );
		wp_enqueue_style( 'tf-perf', TF_URL . 'assets/perf.css', array( 'tf-admin' ), TF_VERSION );
	}

	public static function url( $args = array() ) {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . self::PAGE ) );
	}

	private function back( $args ) {
		wp_safe_redirect( self::url( $args ) );
		exit;
	}

	private function guard( $nonce ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ) );
		}
		check_admin_referer( $nonce );
	}

	/** Current list filters from the request (GET or the bulk form's POST). */
	private function filters( $src = null ) {
		$src = null === $src ? $_GET : $src; // phpcs:ignore
		$f   = array(
			'status'    => isset( $src['status'] ) ? sanitize_key( wp_unslash( $src['status'] ) ) : '',
			'search'    => isset( $src['s'] ) ? sanitize_text_field( wp_unslash( $src['s'] ) ) : '',
			'search_in' => isset( $src['in'] ) ? sanitize_key( wp_unslash( $src['in'] ) ) : 'all',
			'from'      => isset( $src['from'] ) ? sanitize_text_field( wp_unslash( $src['from'] ) ) : '',
			'to'        => isset( $src['to'] ) ? sanitize_text_field( wp_unslash( $src['to'] ) ) : '',
			'orderby'   => isset( $src['orderby'] ) ? sanitize_key( wp_unslash( $src['orderby'] ) ) : 'created',
			'order'     => isset( $src['order'] ) ? sanitize_key( wp_unslash( $src['order'] ) ) : 'desc',
		);
		$f['status']    = in_array( $f['status'], array( 'sent', 'failed' ), true ) ? $f['status'] : '';
		$f['search_in'] = in_array( $f['search_in'], array( 'all', 'to', 'from', 'subject' ), true ) ? $f['search_in'] : 'all';
		foreach ( array( 'from', 'to' ) as $k ) {
			$f[ $k ] = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $f[ $k ] ) ? $f[ $k ] : '';
		}
		return $f;
	}

	/** Filters as URL arguments, without empty ones. */
	private function args( $f ) {
		$a = array(
			'tab'     => 'log',
			'status'  => $f['status'],
			's'       => $f['search'],
			'in'      => 'all' !== $f['search_in'] ? $f['search_in'] : '',
			'from'    => $f['from'],
			'to'      => $f['to'],
			'orderby' => 'created' !== $f['orderby'] ? $f['orderby'] : '',
			'order'   => 'desc' !== $f['order'] ? $f['order'] : '',
		);
		return array_filter( $a, 'strlen' );
	}

	/* ------------------------------------------------------------------ */
	/* Page                                                                */
	/* ------------------------------------------------------------------ */

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$admin = TF_Admin::$instance;
		if ( $admin ) {
			$admin->shell_start( self::PAGE );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'log';
		$tab = in_array( $tab, array( 'log', 'test' ), true ) ? $tab : 'log';
		$msg = isset( $_GET['tf_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['tf_msg'] ) ) : '';
		$bad = ! empty( $_GET['tf_bad'] );
		// phpcs:enable
		echo '<nav class="tf-seo-subnav">';
		foreach ( array( 'log' => __( 'Email Log', 'terra-firma' ), 'test' => __( 'Email Test', 'terra-firma' ) ) as $k => $l ) {
			printf( '<a class="tf-chip%1$s" href="%2$s" style="display:inline-flex;align-items:center;text-decoration:none">%3$s</a>', $k === $tab ? ' is-active' : '', esc_url( self::url( array( 'tab' => $k ) ) ), esc_html( $l ) );
		}
		printf( '<a class="tf-chip" href="%s" style="display:inline-flex;align-items:center;text-decoration:none">%s</a>', esc_url( admin_url( 'admin.php?page=terra-firma-modules#module-email_smtp' ) ), esc_html__( 'Mailer settings', 'terra-firma' ) );
		echo '</nav>';
		if ( $msg ) {
			printf( '<div class="notice notice-%1$s is-dismissible tf-keep"><p>%2$s</p></div>', $bad ? 'error' : 'success', esc_html( $msg ) );
		}
		echo '<div class="tf-stack">';
		if ( TF_Settings::is_enabled( 'email_smtp' ) ) {
			echo '<section class="tf-panel"><h2 class="tf-h3" style="margin-top:0">' . esc_html__( 'Connection', 'terra-firma' ) . '</h2>' . TF_Mail_Status::html() . '</section>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in html().
		}
		'test' === $tab ? $this->view_test() : $this->view_log();
		echo '</div>';
		$this->styles();
		if ( $admin ) {
			$admin->shell_end();
		}
	}

	private function styles() {
		?>
		<style>
			.tf-mail-ok, .tf-mail-bad { display: inline-flex; align-items: center; justify-content: center; width: 22px; height: 22px; border-radius: 50%; color: #fff; font-size: 13px; font-weight: 700; flex: none; }
			.tf-mail-ok { background: #1F7A4D; }
			.tf-mail-bad { background: #B3261E; }
			.tf-mail-status { display: flex; gap: 4px 14px; flex-wrap: wrap; font-size: 14px; margin: 0; }
			.tf-mail-status a { text-decoration: none; }
			.tf-mail-status a.is-current { color: var(--tf-ink); font-weight: 700; }
			.tf-mail-table td { vertical-align: top; }
			.tf-mail-table .tf-mail-subj { font-weight: 600; text-decoration: none; }
			.tf-mail-table .tf-mail-err { color: #B3261E; font-size: 12px; margin-top: 4px; max-width: 420px; }
			.tf-mail-table .tf-mail-err.is-note { color: #8A5A00; }
			.tf-app select.tf-input { padding-right: 28px; }
			.tf-mail-table td.tf-mail-cb, .tf-mail-table th.tf-mail-cb { width: 28px; padding-right: 0; }
			.tf-mail-bar { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
			.tf-mail-bar .tf-input { min-width: 0; }
			.tf-mail-pages { display: flex; gap: 6px; align-items: center; justify-content: flex-end; }
			.tf-mail-meta { display: grid; grid-template-columns: 140px minmax(0, 1fr); gap: 8px 16px; margin: 0; }
			.tf-mail-meta dt { color: var(--tf-muted); }
			.tf-mail-meta dd { margin: 0; word-break: break-word; }
			.tf-mail-frame { width: 100%; min-height: 420px; border: 1px solid var(--tf-line); border-radius: 8px; background: #fff; }
			.tf-mail-pre { white-space: pre-wrap; word-break: break-word; background: #F6F7F6; border-radius: 8px; padding: 14px; max-height: 520px; overflow: auto; font-size: 13px; }
			.tf-mail-result { display: flex; gap: 12px; align-items: flex-start; }
			@media (max-width: 782px) { .tf-mail-table .tf-mail-hide { display: none; } .tf-mail-meta { grid-template-columns: 1fr; } }
		</style>
		<?php
	}

	private function status_icon( $ok ) {
		return $ok
			? '<span class="tf-mail-ok" title="' . esc_attr__( 'Sent', 'terra-firma' ) . '" aria-label="' . esc_attr__( 'Sent', 'terra-firma' ) . '">✓</span>'
			: '<span class="tf-mail-bad" title="' . esc_attr__( 'Failed', 'terra-firma' ) . '" aria-label="' . esc_attr__( 'Failed', 'terra-firma' ) . '">✕</span>';
	}

	/* ------------------------------------------------------------------ */
	/* Log tab                                                             */
	/* ------------------------------------------------------------------ */

	private function view_log() {
		if ( isset( $_GET['view'] ) ) { // phpcs:ignore
			$this->view_detail( absint( $_GET['view'] ) ); // phpcs:ignore
			return;
		}
		if ( ! TF_Mail_Log::enabled() ) {
			echo '<section class="tf-panel"><h2 class="tf-h3" style="margin-top:0">' . esc_html__( 'The email log is off', 'terra-firma' ) . '</h2><p class="tf-muted">' . esc_html__( 'Turn on “Keep a log of every email” in the mailer settings to record each email with a sent / failed mark.', 'terra-firma' ) . '</p><a class="tf-btn tf-btn-primary" href="' . esc_url( admin_url( 'admin.php?page=terra-firma-modules#module-email_smtp' ) ) . '">' . esc_html__( 'Open mailer settings', 'terra-firma' ) . '</a></section>';
			if ( ! TF_Mail_Log::table_exists() ) {
				return;
			}
		}
		$f      = $this->filters();
		$page   = max( 1, isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1 ); // phpcs:ignore
		$res    = TF_Mail_Log::query( $f + array( 'page' => $page, 'per_page' => self::PER ) );
		$counts = TF_Mail_Log::counts();
		$pages  = max( 1, (int) ceil( $res['total'] / self::PER ) );
		$base   = $this->args( $f );
		$days   = (int) TF_Settings::get_value( 'email_smtp', 'log_days', 90 );
		?>
		<section class="tf-panel tf-flush">
			<div class="tf-panel-head">
				<p class="tf-mail-status">
					<?php
					foreach ( array( '' => array( __( 'All', 'terra-firma' ), $counts['all'] ), 'sent' => array( __( 'Sent', 'terra-firma' ), $counts['sent'] ), 'failed' => array( __( 'Failed', 'terra-firma' ), $counts['failed'] ) ) as $k => $l ) {
						printf( '<a class="%1$s" href="%2$s">%3$s <span class="tf-muted">(%4$s)</span></a>', $f['status'] === $k ? 'is-current' : '', esc_url( self::url( array_merge( $base, array( 'status' => $k ) ) ) ), esc_html( $l[0] ), esc_html( number_format_i18n( $l[1] ) ) );
					}
					?>
				</p>
				<form method="get" class="tf-mail-bar">
					<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>" />
					<input type="hidden" name="tab" value="log" />
					<?php if ( $f['status'] ) : ?><input type="hidden" name="status" value="<?php echo esc_attr( $f['status'] ); ?>" /><?php endif; ?>
					<label class="screen-reader-text" for="tf-mail-in"><?php esc_html_e( 'Search in', 'terra-firma' ); ?></label>
					<select id="tf-mail-in" name="in" class="tf-input" style="height:34px">
						<?php foreach ( array( 'all' => __( 'Everything', 'terra-firma' ), 'to' => __( 'To address', 'terra-firma' ), 'from' => __( 'From', 'terra-firma' ), 'subject' => __( 'Subject', 'terra-firma' ) ) as $k => $l ) : ?>
							<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $f['search_in'], $k ); ?>><?php echo esc_html( $l ); ?></option>
						<?php endforeach; ?>
					</select>
					<label class="screen-reader-text" for="tf-mail-s"><?php esc_html_e( 'Search emails', 'terra-firma' ); ?></label>
					<input id="tf-mail-s" class="tf-input" style="height:34px;width:200px" type="search" name="s" value="<?php echo esc_attr( $f['search'] ); ?>" placeholder="<?php esc_attr_e( 'Search emails', 'terra-firma' ); ?>" />
					<label class="tf-small tf-muted" for="tf-mail-from"><?php esc_html_e( 'From', 'terra-firma' ); ?></label>
					<input id="tf-mail-from" class="tf-input" style="height:34px" type="date" name="from" value="<?php echo esc_attr( $f['from'] ); ?>" />
					<label class="tf-small tf-muted" for="tf-mail-to"><?php esc_html_e( 'to', 'terra-firma' ); ?></label>
					<input id="tf-mail-to" class="tf-input" style="height:34px" type="date" name="to" value="<?php echo esc_attr( $f['to'] ); ?>" />
					<button class="tf-btn tf-btn-sm" type="submit"><?php esc_html_e( 'Filter', 'terra-firma' ); ?></button>
					<?php if ( $f['search'] || $f['from'] || $f['to'] ) : ?>
						<a class="tf-small" href="<?php echo esc_url( self::url( array_filter( array( 'tab' => 'log', 'status' => $f['status'] ) ) ) ); ?>"><?php esc_html_e( 'Clear', 'terra-firma' ); ?></a>
					<?php endif; ?>
				</form>
			</div>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="tf-mail-list">
				<input type="hidden" name="action" value="tf_mail_bulk" />
				<?php wp_nonce_field( 'tf_mail_bulk' ); ?>
				<?php foreach ( $base as $k => $v ) : ?><input type="hidden" name="f[<?php echo esc_attr( $k ); ?>]" value="<?php echo esc_attr( $v ); ?>" /><?php endforeach; ?>
				<div class="tf-panel-head" style="border-bottom:0;padding-bottom:6px">
					<div class="tf-mail-bar">
						<label class="screen-reader-text" for="tf-mail-bulk"><?php esc_html_e( 'Bulk actions', 'terra-firma' ); ?></label>
						<select id="tf-mail-bulk" name="do" class="tf-input" style="height:34px">
							<option value=""><?php esc_html_e( 'Bulk actions', 'terra-firma' ); ?></option>
							<option value="resend"><?php esc_html_e( 'Resend', 'terra-firma' ); ?></option>
							<option value="delete"><?php esc_html_e( 'Delete', 'terra-firma' ); ?></option>
						</select>
						<button class="tf-btn tf-btn-sm" type="submit"><?php esc_html_e( 'Apply', 'terra-firma' ); ?></button>
						<a class="tf-btn tf-btn-sm" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?' . http_build_query( array_merge( array( 'action' => 'tf_mail_export' ), $base ) ) ), 'tf_mail_export' ) ); ?>"><?php esc_html_e( 'Export CSV', 'terra-firma' ); ?></a>
						<?php if ( $counts['all'] ) : ?>
							<button class="tf-btn tf-btn-sm" type="submit" form="tf-mail-wipe"><?php esc_html_e( 'Delete All Logs', 'terra-firma' ); ?></button>
						<?php endif; ?>
					</div>
					<div class="tf-mail-pages tf-small">
						<span class="tf-muted">
							<?php
							/* translators: %s: number */
							echo esc_html( sprintf( _n( '%s email', '%s emails', $res['total'], 'terra-firma' ), number_format_i18n( $res['total'] ) ) );
							?>
						</span>
						<?php $this->pager( $page, $pages, $base ); ?>
					</div>
				</div>
				<div style="overflow-x:auto">
				<table class="tf-table tf-mail-table">
					<thead><tr>
						<th class="tf-mail-cb"><input type="checkbox" aria-label="<?php esc_attr_e( 'Select all', 'terra-firma' ); ?>" onclick="document.querySelectorAll('#tf-mail-list input[name=&quot;ids[]&quot;]').forEach(function(c){c.checked=this.checked}.bind(this))" /></th>
						<th><?php $this->sort_link( __( 'Subject', 'terra-firma' ), 'subject', $f, $base ); ?></th>
						<th class="tf-mail-hide"><?php esc_html_e( 'From', 'terra-firma' ); ?></th>
						<th><?php esc_html_e( 'To', 'terra-firma' ); ?></th>
						<th class="tf-mail-hide"><?php esc_html_e( 'Source', 'terra-firma' ); ?></th>
						<th class="tf-mail-hide"><?php esc_html_e( 'Mailer', 'terra-firma' ); ?></th>
						<th><?php $this->sort_link( __( 'Date sent', 'terra-firma' ), 'created', $f, $base ); ?></th>
					</tr></thead>
					<tbody>
					<?php if ( ! $res['items'] ) : ?>
						<tr><td colspan="7" class="tf-muted" style="padding:28px 24px"><?php echo esc_html( $counts['all'] ? __( 'No emails match these filters.', 'terra-firma' ) : __( 'No emails logged yet. They’ll appear here as WordPress sends them.', 'terra-firma' ) ); ?></td></tr>
					<?php endif; ?>
					<?php foreach ( $res['items'] as $r ) : ?>
						<?php $view = self::url( array_merge( $base, array( 'view' => (int) $r['id'] ) ) ); ?>
						<tr>
							<td class="tf-mail-cb"><input type="checkbox" name="ids[]" value="<?php echo (int) $r['id']; ?>" aria-label="<?php esc_attr_e( 'Select', 'terra-firma' ); ?>" /></td>
							<td>
								<div class="tf-row" style="gap:10px;flex-wrap:nowrap;align-items:flex-start">
									<?php echo $this->status_icon( 'sent' === $r['status'] ); // phpcs:ignore ?>
									<div class="tf-grow">
										<a class="tf-mail-subj" href="<?php echo esc_url( $view ); ?>"><?php echo esc_html( '' !== $r['subject'] ? $r['subject'] : __( '(no subject)', 'terra-firma' ) ); ?></a>
										<?php if ( $r['resent_of'] ) : ?> <span class="tf-pill is-low"><?php esc_html_e( 'resent', 'terra-firma' ); ?></span><?php endif; ?>
										<?php if ( $r['error'] ) : ?><div class="tf-mail-err<?php echo 'sent' === $r['status'] ? ' is-note' : ''; ?>"><?php echo esc_html( ( 'sent' === $r['status'] ? __( 'Main mailer failed:', 'terra-firma' ) . ' ' : '' ) . wp_trim_words( $r['error'], 24 ) ); ?></div><?php endif; ?>
									</div>
								</div>
							</td>
							<td class="tf-mail-hide"><?php echo esc_html( $r['from_email'] ); ?></td>
							<td style="word-break:break-word;max-width:260px"><?php echo esc_html( $r['to_email'] ); ?></td>
							<td class="tf-mail-hide"><?php echo esc_html( $r['source'] ); ?></td>
							<td class="tf-mail-hide"><?php echo esc_html( TF_Mail::name( $r['via'] ) ); ?><?php echo $r['failover'] ? ' <span class="tf-pill is-medium">' . esc_html__( 'backup used', 'terra-firma' ) . '</span>' : ''; ?></td>
							<td style="white-space:nowrap"><?php echo esc_html( get_date_from_gmt( $r['created'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				</div>
				<?php if ( $pages > 1 ) : ?>
					<div class="tf-panel-head tf-mail-pages tf-small" style="border-bottom:0"><?php $this->pager( $page, $pages, $base ); ?></div>
				<?php endif; ?>
			</form>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="tf-mail-wipe" onsubmit="return confirm('<?php echo esc_js( __( 'Delete every email in the log? This can’t be undone.', 'terra-firma' ) ); ?>');">
				<input type="hidden" name="action" value="tf_mail_delete_all" />
				<?php wp_nonce_field( 'tf_mail_delete_all' ); ?>
			</form>
		</section>
		<p class="tf-small tf-muted" style="margin:0">
			<?php
			echo esc_html(
				$days > 0
					/* translators: %d: days */
					? sprintf( _n( 'Emails are kept for %d day.', 'Emails are kept for %d days.', $days, 'terra-firma' ), $days )
					: __( 'Emails are kept until you delete them.', 'terra-firma' )
			);
			echo ' ';
			echo esc_html( TF_Settings::get_value( 'email_smtp', 'log_content', true ) ? __( 'Each email’s content is saved, so you can read and resend it.', 'terra-firma' ) : __( 'Email content isn’t saved (only who, what and when).', 'terra-firma' ) );
			?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=terra-firma-modules#module-email_smtp' ) ); ?>"><?php esc_html_e( 'Change', 'terra-firma' ); ?></a>
		</p>
		<?php
	}

	private function sort_link( $label, $col, $f, $base ) {
		$cur  = $f['orderby'] === $col;
		$next = $cur && 'desc' === $f['order'] ? 'asc' : 'desc';
		printf(
			'<a href="%1$s" style="color:inherit;text-decoration:none">%2$s%3$s</a>',
			esc_url( self::url( array_merge( $base, array( 'orderby' => $col, 'order' => $next ) ) ) ),
			esc_html( $label ),
			$cur ? ( 'asc' === $f['order'] ? ' ▲' : ' ▼' ) : ''
		);
	}

	private function pager( $page, $pages, $base ) {
		if ( $pages <= 1 ) {
			return;
		}
		$link = function ( $p, $label, $aria ) use ( $page, $pages, $base ) {
			if ( $p < 1 || $p > $pages || $p === $page ) {
				return '<span class="tf-btn tf-btn-xs" aria-hidden="true" style="opacity:.4">' . $label . '</span>';
			}
			return '<a class="tf-btn tf-btn-xs" href="' . esc_url( self::url( array_merge( $base, array( 'paged' => $p ) ) ) ) . '" aria-label="' . esc_attr( $aria ) . '">' . $label . '</a>';
		};
		echo $link( 1, '«', __( 'First page', 'terra-firma' ) ) . $link( $page - 1, '‹', __( 'Previous page', 'terra-firma' ) ); // phpcs:ignore
		/* translators: 1: page 2: pages */
		echo '<span>' . esc_html( sprintf( __( '%1$s of %2$s', 'terra-firma' ), number_format_i18n( $page ), number_format_i18n( $pages ) ) ) . '</span>';
		echo $link( $page + 1, '›', __( 'Next page', 'terra-firma' ) ) . $link( $pages, '»', __( 'Last page', 'terra-firma' ) ); // phpcs:ignore
	}

	private function view_detail( $id ) {
		$r    = TF_Mail_Log::get( $id );
		$back = self::url( $this->args( $this->filters() ) );
		echo '<p style="margin:0"><a href="' . esc_url( $back ) . '">← ' . esc_html__( 'Back to the log', 'terra-firma' ) . '</a></p>';
		if ( ! $r ) {
			echo '<section class="tf-panel"><p>' . esc_html__( 'That email isn’t in the log any more.', 'terra-firma' ) . '</p></section>';
			return;
		}
		$ok  = 'sent' === $r['status'];
		$can = '' !== $r['body'] || '' !== $r['headers'];
		?>
		<section class="tf-panel">
			<div class="tf-row" style="justify-content:space-between;align-items:flex-start">
				<div class="tf-row" style="gap:12px;flex-wrap:nowrap;align-items:flex-start">
					<?php echo $this->status_icon( $ok ); // phpcs:ignore ?>
					<div>
						<h2 class="tf-h3" style="margin:0 0 4px"><?php echo esc_html( '' !== $r['subject'] ? $r['subject'] : __( '(no subject)', 'terra-firma' ) ); ?></h2>
						<div class="<?php echo $ok ? 'tf-perf-good' : 'tf-perf-poor'; ?>" style="font-weight:600"><?php echo esc_html( $ok ? ( $r['failover'] ? __( 'Sent through the backup mailer', 'terra-firma' ) : __( 'Sent', 'terra-firma' ) ) : __( 'Failed to send', 'terra-firma' ) ); ?></div>
					</div>
				</div>
				<div class="tf-row">
					<?php if ( $can ) : ?>
						<a class="tf-btn tf-btn-sm tf-btn-primary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=tf_mail_resend&id=' . (int) $r['id'] ), 'tf_mail_resend' ) ); ?>"><?php esc_html_e( 'Resend', 'terra-firma' ); ?></a>
					<?php endif; ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Delete this email from the log?', 'terra-firma' ) ); ?>');" style="margin:0">
						<input type="hidden" name="action" value="tf_mail_bulk" /><input type="hidden" name="do" value="delete" /><input type="hidden" name="ids[]" value="<?php echo (int) $r['id']; ?>" />
						<?php wp_nonce_field( 'tf_mail_bulk' ); ?>
						<button class="tf-btn tf-btn-sm" type="submit"><?php esc_html_e( 'Delete', 'terra-firma' ); ?></button>
					</form>
				</div>
			</div>
			<?php if ( $r['error'] ) : ?>
				<p class="tf-alert <?php echo $ok ? 'tf-alert-warn' : 'tf-alert-error'; ?>" style="margin:16px 0 0"><strong><?php echo esc_html( $ok ? __( 'Main mailer error:', 'terra-firma' ) : __( 'Error:', 'terra-firma' ) ); ?></strong> <?php echo esc_html( $r['error'] ); ?></p>
			<?php endif; ?>
			<dl class="tf-mail-meta" style="margin-top:18px">
				<dt><?php esc_html_e( 'Date sent', 'terra-firma' ); ?></dt><dd><?php echo esc_html( get_date_from_gmt( $r['created'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ); ?></dd>
				<dt><?php esc_html_e( 'To', 'terra-firma' ); ?></dt><dd><?php echo esc_html( $r['to_email'] ); ?></dd>
				<dt><?php esc_html_e( 'From', 'terra-firma' ); ?></dt><dd><?php echo esc_html( trim( $r['from_name'] . ' <' . $r['from_email'] . '>' ) ); ?></dd>
				<dt><?php esc_html_e( 'Mailer', 'terra-firma' ); ?></dt><dd><?php echo esc_html( TF_Mail::name( $r['via'] ) ); ?></dd>
				<dt><?php esc_html_e( 'Source', 'terra-firma' ); ?></dt><dd><?php echo esc_html( $r['source'] ); ?></dd>
				<dt><?php esc_html_e( 'Attachments', 'terra-firma' ); ?></dt><dd><?php echo (int) $r['attachments']; ?><?php echo $r['attachments'] ? ' <span class="tf-muted">' . esc_html__( '(files aren’t stored, so a resend goes without them)', 'terra-firma' ) . '</span>' : ''; ?></dd>
				<?php if ( $r['resent_of'] ) : ?>
					<dt><?php esc_html_e( 'Resend of', 'terra-firma' ); ?></dt><dd><a href="<?php echo esc_url( self::url( array( 'tab' => 'log', 'view' => (int) $r['resent_of'] ) ) ); ?>">#<?php echo (int) $r['resent_of']; ?></a></dd>
				<?php endif; ?>
			</dl>
		</section>
		<section class="tf-panel">
			<h3 class="tf-h3" style="margin-top:0"><?php esc_html_e( 'Message', 'terra-firma' ); ?></h3>
			<?php if ( '' === $r['body'] ) : ?>
				<p class="tf-muted"><?php esc_html_e( 'The content of this email wasn’t saved.', 'terra-firma' ); ?></p>
			<?php elseif ( false !== stripos( (string) $r['content_type'], 'html' ) ) : ?>
				<iframe class="tf-mail-frame" sandbox="" referrerpolicy="no-referrer" srcdoc="<?php echo esc_attr( '<base target="_blank"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; img-src https: data:; style-src \'unsafe-inline\'">' . $r['body'] ); ?>" title="<?php esc_attr_e( 'Email content', 'terra-firma' ); ?>"></iframe>
			<?php else : ?>
				<div class="tf-mail-pre"><?php echo esc_html( $r['body'] ); ?></div>
			<?php endif; ?>
			<?php if ( '' !== $r['headers'] ) : ?>
				<details style="margin-top:12px"><summary class="tf-small"><?php esc_html_e( 'Headers', 'terra-firma' ); ?></summary><div class="tf-mail-pre" style="margin-top:8px"><?php echo esc_html( $r['headers'] ); ?></div></details>
			<?php endif; ?>
		</section>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Test tab                                                            */
	/* ------------------------------------------------------------------ */

	private function view_test() {
		$primary = TF_Mail::primary();
		$backup  = TF_Mail::backup();
		$result  = get_transient( 'tf_mail_test_' . get_current_user_id() );
		if ( $result ) {
			delete_transient( 'tf_mail_test_' . get_current_user_id() );
		}
		$conns = array_filter( array( 'primary' => $primary, 'backup' => $backup ) );
		if ( $result ) {
			$this->result_panel( $result );
		}
		?>
		<section class="tf-panel">
			<h2 class="tf-h3" style="margin-top:0"><?php esc_html_e( 'Check the connection', 'terra-firma' ); ?></h2>
			<p class="tf-muted" style="margin-top:0"><?php esc_html_e( 'Signs in to your mail service with the saved settings. Nothing is sent.', 'terra-firma' ); ?></p>
			<?php if ( ! $conns ) : ?>
				<p class="tf-alert tf-alert-warn"><?php esc_html_e( 'No mailer is set up, so WordPress sends with PHP mail from this server.', 'terra-firma' ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=terra-firma-modules#module-email_smtp' ) ); ?>"><?php esc_html_e( 'Choose a mailer', 'terra-firma' ); ?></a></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0">
					<input type="hidden" name="action" value="tf_mail_check" /><input type="hidden" name="via" value="default" />
					<?php wp_nonce_field( 'tf_mail_check' ); ?>
					<button class="tf-btn tf-btn-sm" type="submit"><?php esc_html_e( 'Test PHP mail', 'terra-firma' ); ?></button>
				</form>
			<?php else : ?>
				<div class="tf-row">
					<?php foreach ( $conns as $role => $id ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0">
							<input type="hidden" name="action" value="tf_mail_check" /><input type="hidden" name="via" value="<?php echo esc_attr( $role ); ?>" />
							<?php wp_nonce_field( 'tf_mail_check' ); ?>
							<button class="tf-btn tf-btn-sm" type="submit">
								<?php
								/* translators: 1: Main/Backup 2: provider */
								echo esc_html( sprintf( __( 'Test %1$s: %2$s', 'terra-firma' ), 'primary' === $role ? __( 'main', 'terra-firma' ) : __( 'backup', 'terra-firma' ), TF_Mail::name( $id ) ) );
								?>
							</button>
						</form>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</section>
		<section class="tf-panel">
			<h2 class="tf-h3" style="margin-top:0"><?php esc_html_e( 'Send a test email', 'terra-firma' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="tf-stack" style="gap:18px;max-width:640px">
				<input type="hidden" name="action" value="tf_mail_test_send" />
				<?php wp_nonce_field( 'tf_mail_test_send' ); ?>
				<div>
					<label class="tf-strong" for="tf-mail-test-to"><?php esc_html_e( 'Send to', 'terra-firma' ); ?></label>
					<input id="tf-mail-test-to" class="tf-input" style="display:block;width:100%;max-width:420px;margin-top:6px" type="email" name="to" required value="<?php echo esc_attr( wp_get_current_user()->user_email ); ?>" />
					<p class="description"><?php esc_html_e( 'The address the test email goes to.', 'terra-firma' ); ?></p>
				</div>
				<fieldset>
					<legend class="tf-strong"><?php esc_html_e( 'Connection', 'terra-firma' ); ?></legend>
					<?php if ( $conns ) : ?>
						<?php foreach ( $conns as $role => $id ) : ?>
							<label style="display:block;margin-top:6px"><input type="radio" name="via" value="<?php echo esc_attr( $role ); ?>" <?php checked( 'primary', $role ); ?> /> <?php echo esc_html( ( 'primary' === $role ? __( 'Main', 'terra-firma' ) : __( 'Backup', 'terra-firma' ) ) . ' (' . TF_Mail::name( $id ) . ')' ); ?></label>
						<?php endforeach; ?>
						<label style="display:block;margin-top:6px"><input type="radio" name="via" value="auto" /> <?php esc_html_e( 'As WordPress sends it (main, then backup if it fails)', 'terra-firma' ); ?></label>
					<?php else : ?>
						<label style="display:block;margin-top:6px"><input type="radio" name="via" value="auto" checked /> <?php esc_html_e( 'WordPress default (PHP mail)', 'terra-firma' ); ?></label>
					<?php endif; ?>
				</fieldset>
				<label><input type="checkbox" name="html" value="1" checked /> <?php esc_html_e( 'Send as HTML (untick for plain text)', 'terra-firma' ); ?></label>
				<div><button class="tf-btn tf-btn-primary" type="submit"><?php esc_html_e( 'Send email', 'terra-firma' ); ?></button></div>
			</form>
		</section>
		<?php
	}

	private function result_panel( $res ) {
		$st = $res['status'];
		?>
		<section class="tf-panel" style="border-color:<?php echo 'ok' === $st ? '#1F7A4D' : ( 'warn' === $st ? '#B7791F' : '#B3261E' ); ?>">
			<div class="tf-mail-result">
				<?php echo 'fail' === $st ? $this->status_icon( false ) : ( 'ok' === $st ? $this->status_icon( true ) : '<span class="tf-mail-ok" style="background:#B7791F">!</span>' ); // phpcs:ignore ?>
				<div>
					<div style="font-weight:700"><?php echo esc_html( $res['message'] ); ?></div>
					<?php if ( ! empty( $res['hint'] ) ) : ?><p class="tf-muted" style="margin:6px 0 0"><?php echo esc_html( $res['hint'] ); ?></p><?php endif; ?>
					<p class="tf-small tf-muted" style="margin:6px 0 0">
						<?php
						/* translators: %s: milliseconds */
						echo esc_html( sprintf( __( 'Took %s ms.', 'terra-firma' ), number_format_i18n( (int) $res['ms'] ) ) );
						if ( ! empty( $res['log_id'] ) ) {
							echo ' <a href="' . esc_url( self::url( array( 'tab' => 'log', 'view' => (int) $res['log_id'] ) ) ) . '">' . esc_html__( 'See it in the email log', 'terra-firma' ) . '</a>';
						}
						?>
					</p>
				</div>
			</div>
		</section>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Actions                                                             */
	/* ------------------------------------------------------------------ */

	public function check() {
		$this->guard( 'tf_mail_check' );
		$role = isset( $_POST['via'] ) ? sanitize_key( wp_unslash( $_POST['via'] ) ) : 'primary';
		$id   = 'backup' === $role ? TF_Mail::backup() : ( 'default' === $role ? 'default' : TF_Mail::primary() );
		set_transient( 'tf_mail_test_' . get_current_user_id(), TF_Mail::check_connection( $id ), 120 );
		$this->back( array( 'tab' => 'test' ) );
	}

	public function send_test() {
		$this->guard( 'tf_mail_test_send' );
		$to   = isset( $_POST['to'] ) ? sanitize_email( wp_unslash( $_POST['to'] ) ) : '';
		$via  = isset( $_POST['via'] ) ? sanitize_key( wp_unslash( $_POST['via'] ) ) : 'primary';
		$html = ! empty( $_POST['html'] );
		set_transient( 'tf_mail_test_' . get_current_user_id(), self::send_test_email( $to, $via, $html ), 120 );
		$this->back( array( 'tab' => 'test' ) );
	}

	/**
	 * Send the test email (also used by the AI tool).
	 *
	 * @param string $via primary|backup|auto.
	 * @return array status, message, hint, ms, log_id
	 */
	public static function send_test_email( $to, $via = 'primary', $html = true ) {
		$start = microtime( true );
		$done  = function ( $status, $message, $hint = '', $log = 0 ) use ( $start ) {
			return array( 'status' => $status, 'message' => $message, 'hint' => $hint, 'ms' => (int) round( ( microtime( true ) - $start ) * 1000 ), 'log_id' => $log );
		};
		if ( ! is_email( $to ) ) {
			return $done( 'fail', __( 'Enter a valid email address.', 'terra-firma' ) );
		}
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$id   = 'backup' === $via ? TF_Mail::backup() : ( 'primary' === $via ? TF_Mail::primary() : '' );
		$name = $id ? TF_Mail::name( $id ) : ( TF_Mail::primary() ? __( 'your mail settings', 'terra-firma' ) : TF_Mail::name( 'wordpress' ) );
		/* translators: 1: site 2: provider */
		$subj = sprintf( __( '[%1$s] Test email via %2$s', 'terra-firma' ), $site, $name );
		/* translators: 1: provider 2: date */
		$line = sprintf( __( 'This test was sent through %1$s on %2$s. If you can read it, email from your site works.', 'terra-firma' ), $name, wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) );
		$body = $html
			? '<div style="font-family:-apple-system,Segoe UI,Roboto,sans-serif;max-width:520px;margin:0 auto;padding:24px;border:1px solid #e5e7e5;border-radius:12px"><h2 style="margin:0 0 12px;color:#02364B">' . esc_html__( 'It works!', 'terra-firma' ) . '</h2><p style="margin:0 0 12px;color:#1C1F1D;line-height:1.5">' . esc_html( $line ) . '</p><p style="margin:0;color:#7A807B;font-size:13px">— Terra Firma · ' . esc_html( home_url() ) . '</p></div>'
			: $line . "\n\n— Terra Firma · " . home_url();
		$headers = $html ? array( 'Content-Type: text/html; charset=UTF-8' ) : array( 'Content-Type: text/plain; charset=UTF-8' );
		$before  = self::last_log_id();
		if ( $id ) {
			// One specific mailer, no failover: build the message the same way wp_mail would.
			$msg = TF_Mail::message( array( 'to' => $to, 'subject' => $subj, 'message' => $body, 'headers' => $headers, 'attachments' => array() ) );
			$res = TF_Mail::send_via( $id, $msg );
			$ok  = ! is_wp_error( $res );
			TF_Mail_Log::$source = __( 'Terra Firma (test)', 'terra-firma' );
			TF_Mail_Log::add_from_message( $msg, $id, $ok, $ok ? '' : $res->get_error_message(), false );
			TF_Mail_Log::$source  = '';
			TF_Mail_Log::$handled = false;
			$err = $ok ? '' : $res->get_error_message();
		} else {
			$err  = '';
			$fail = function ( $e ) use ( &$err ) {
				$err = $e->get_error_message();
			};
			add_action( 'wp_mail_failed', $fail );
			TF_Mail_Log::$source = __( 'Terra Firma (test)', 'terra-firma' );
			$ok                  = wp_mail( $to, $subj, $body, $headers );
			TF_Mail_Log::$source = '';
			remove_action( 'wp_mail_failed', $fail );
		}
		$log = self::last_log_id();
		$log = $log > $before ? $log : 0;
		if ( $ok ) {
			/* translators: 1: email 2: provider */
			return $done( 'ok', sprintf( __( 'Test email sent to %1$s through %2$s.', 'terra-firma' ), $to, $name ), __( 'Check that inbox (and the spam folder). If it arrived, email from your site works.', 'terra-firma' ), $log );
		}
		return $done( 'fail', $err ? $err : __( 'The email couldn’t be sent.', 'terra-firma' ), __( 'Use “Check the connection” above to find out why.', 'terra-firma' ), $log );
	}

	private static function last_log_id() {
		global $wpdb;
		if ( ! TF_Mail_Log::table_exists() ) {
			return 0;
		}
		return (int) $wpdb->get_var( 'SELECT MAX(id) FROM ' . TF_Mail_Log::table() ); // phpcs:ignore
	}

	public function bulk() {
		$this->guard( 'tf_mail_bulk' );
		$ids  = isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : array();
		$do   = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$back = $this->args( $this->filters( isset( $_POST['f'] ) ? (array) wp_unslash( $_POST['f'] ) : array() ) ); // phpcs:ignore
		if ( ! $ids || ! in_array( $do, array( 'delete', 'resend' ), true ) ) {
			$this->back( $back + array( 'tf_msg' => __( 'Choose some emails and an action.', 'terra-firma' ), 'tf_bad' => 1 ) );
		}
		if ( 'delete' === $do ) {
			$n = TF_Mail_Log::delete( $ids );
			/* translators: %d: count */
			$this->back( $back + array( 'tf_msg' => sprintf( _n( 'Deleted %d email from the log.', 'Deleted %d emails from the log.', $n, 'terra-firma' ), $n ) ) );
		}
		$ok   = 0;
		$fail = 0;
		foreach ( array_slice( $ids, 0, 50 ) as $id ) {
			is_wp_error( TF_Mail_Log::resend( $id ) ) ? $fail++ : $ok++;
		}
		/* translators: 1: sent 2: failed */
		$this->back( $back + array( 'tf_msg' => sprintf( __( 'Resent %1$d, failed %2$d. The new attempts are at the top of the log.', 'terra-firma' ), $ok, $fail ), 'tf_bad' => $fail && ! $ok ? 1 : '' ) );
	}

	public function resend_one() {
		$this->guard( 'tf_mail_resend' );
		$id  = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		$res = TF_Mail_Log::resend( $id );
		$this->back(
			is_wp_error( $res )
				? array( 'tab' => 'log', 'view' => $id, 'tf_msg' => $res->get_error_message(), 'tf_bad' => 1 )
				: array( 'tab' => 'log', 'tf_msg' => __( 'Sent again. The new attempt is at the top of the log.', 'terra-firma' ) )
		);
	}

	public function delete_all() {
		$this->guard( 'tf_mail_delete_all' );
		TF_Mail_Log::delete_all();
		$this->back( array( 'tab' => 'log', 'tf_msg' => __( 'The email log is empty.', 'terra-firma' ) ) );
	}

	public function export() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ) );
		}
		check_admin_referer( 'tf_mail_export' );
		TF_Mail_Log::export_csv( $this->filters() );
		exit;
	}
}

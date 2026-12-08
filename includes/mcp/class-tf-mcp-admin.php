<?php
/**
 * Terra Firma → AI & MCP: keys, connection guide, tools and activity log.
 */

defined( 'ABSPATH' ) || exit;

class TF_MCP_Admin {

	const PAGE = 'terra-firma-mcp';

	private $hook = '';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ), 24 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_tf_mcp_key', array( $this, 'key_action' ) );
		add_action( 'admin_post_tf_ai_settings', array( $this, 'save_settings' ) );
		add_action( 'admin_post_tf_ai_apply', array( $this, 'apply_suggestion' ) );
		add_action( 'admin_post_tf_ai_measure', array( $this, 'measure_now' ) );
		add_action( 'admin_post_tf_ai_first_test', array( $this, 'first_test' ) );
		add_action( 'wp_ajax_tf_mcp_key_status', array( $this, 'key_status' ) );
		add_action( 'admin_init', array( $this, 'migrate_groups' ) );
		add_action( 'admin_post_tf_mcp_approve', array( $this, 'approve_action' ) );
		add_action( 'admin_notices', array( $this, 'approval_notice' ) );
	}

	/** Remind administrators anywhere in the dashboard that an AI is waiting for a yes/no. */
	public function approval_notice() {
		if ( ! current_user_can( 'manage_options' ) || ( isset( $_GET['tab'] ) && 'approvals' === $_GET['tab'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$n = TF_MCP::pending_count();
		if ( $n ) {
			/* translators: %d: requests */
			echo '<div class="notice notice-warning tf-keep"><p>' . esc_html( sprintf( _n( 'An AI app is waiting for your approval (%d request).', 'An AI app is waiting for your approval (%d requests).', $n, 'terra-firma' ), $n ) ) . ' <a href="' . esc_url( $this->url( array( 'tab' => 'approvals' ) ) ) . '">' . esc_html__( 'Review', 'terra-firma' ) . '</a></p></div>';
		}
	}

	private function view_approvals() {
		$all = array_reverse( TF_MCP::approvals(), true );
		$st  = array( 'pending' => __( 'Waiting', 'terra-firma' ), 'approved' => __( 'Approved', 'terra-firma' ), 'denied' => __( 'Declined', 'terra-firma' ), 'used' => __( 'Approved · done', 'terra-firma' ) );
		echo '<section class="tf-panel"><h2 class="tf-h3">' . esc_html__( 'High-impact actions waiting for you', 'terra-firma' ) . '</h2>';
		echo '<p class="tf-muted tf-small" style="margin-top:0">' . esc_html__( 'Keys set to “ask me first” can’t add users, change roles or settings, install, switch or remove plugins and themes, change security, undo history or delete anything until you say yes here. Each yes covers exactly one action with exactly these details, for one hour.', 'terra-firma' ) . '</p>';
		if ( ! $all ) {
			echo '<p class="tf-muted">' . esc_html__( 'Nothing yet.', 'terra-firma' ) . '</p></section>';
			return;
		}
		echo '<table class="tf-table"><thead><tr><th>' . esc_html__( 'Request', 'terra-firma' ) . '</th><th>' . esc_html__( 'Details', 'terra-firma' ) . '</th><th>' . esc_html__( 'Status', 'terra-firma' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( array_slice( $all, 0, 50, true ) as $id => $r ) {
			$live = 'pending' === $r['status'] && (int) $r['expires'] > time();
			echo '<tr><td><strong>' . esc_html( $r['title'] ) . '</strong><br><span class="tf-muted tf-small">' . esc_html( sprintf( /* translators: 1: key 2: time 3: IP 4: id */ __( '%1$s · %2$s ago · %3$s · #%4$s', 'terra-firma' ), $r['key'], human_time_diff( (int) $r['created'] ), $r['ip'], $id ) ) . '</span></td>';
			echo '<td><pre class="tf-code tf-small" style="white-space:pre-wrap;max-width:520px;max-height:220px;overflow:auto;margin:0">' . esc_html( (string) wp_json_encode( $r['args'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ) . '</pre></td>';
			echo '<td>' . esc_html( $live || 'pending' !== $r['status'] ? ( $st[ $r['status'] ] ?? $r['status'] ) : __( 'Expired', 'terra-firma' ) ) . '</td><td class="tf-right tf-nowrap">';
			if ( $live ) {
				foreach ( array( 'approve' => __( 'Approve', 'terra-firma' ), 'deny' => __( 'Decline', 'terra-firma' ) ) as $do => $label ) {
					echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline"><input type="hidden" name="action" value="tf_mcp_approve" /><input type="hidden" name="do" value="' . esc_attr( $do ) . '" /><input type="hidden" name="id" value="' . esc_attr( $id ) . '" />';
					wp_nonce_field( 'tf_mcp_approve' );
					echo '<button type="submit" class="tf-btn tf-btn-xs' . ( 'approve' === $do ? ' tf-btn-primary' : '' ) . '">' . esc_html( $label ) . '</button></form> ';
				}
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></section>';
	}

	public function approve_action() {
		check_admin_referer( 'tf_mcp_approve' );
		if ( ! current_user_can( 'manage_options' ) || TF_MCP::current_key_is_token() ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$ok = TF_MCP::decide( sanitize_key( wp_unslash( $_POST['id'] ?? '' ) ), 'approve' === ( $_POST['do'] ?? '' ) );
		// phpcs:enable
		wp_safe_redirect( $this->url( array( 'tab' => 'approvals', 'tf_msg' => rawurlencode( $ok ? __( 'Done. The AI app can go ahead once it tries again.', 'terra-firma' ) : __( 'That request is no longer waiting.', 'terra-firma' ) ) ) ) );
		exit;
	}

	/** Its own item in the WordPress admin menu, right under Terra Firma. */
	public function menu() {
		if ( TF_License::locked() ) {
			return;
		}
		$n = class_exists( 'TF_SEO_Proposals' ) ? TF_SEO_Proposals::count_pending_types( array( 'settings', 'post', 'redirect' ) ) : 0;
		$this->hook = add_menu_page(
			__( 'AI Site Tuneup ‹ Terra Firma', 'terra-firma' ),
			__( 'AI Site Tuneup', 'terra-firma' ) . ( $n ? ' <span class="awaiting-mod">' . (int) $n . '</span>' : '' ),
			'manage_options',
			self::PAGE,
			array( $this, 'render' ),
			'dashicons-performance',
			3
		);
		// Also listed in the Terra Firma menu, just above Backups.
		global $submenu;
		$pos = null;
		foreach ( array_values( (array) ( $submenu['terra-firma'] ?? array() ) ) as $i => $item ) {
			if ( isset( $item[2] ) && 'terra-firma-backups' === $item[2] ) {
				$pos = $i;
				break;
			}
		}
		add_submenu_page( 'terra-firma', __( 'AI Site Tuneup ‹ Terra Firma', 'terra-firma' ), __( 'AI Site Tuneup', 'terra-firma' ), 'manage_options', 'admin.php?page=' . self::PAGE, '', $pos );
	}

	/** Sites that saved MCP settings before SEO tools existed get the new group switched on once. */
	public function migrate_groups() {
		if ( get_option( 'tf_mcp_groups_v2' ) ) {
			return;
		}
		update_option( 'tf_mcp_groups_v2', 1, false );
		$m = TF_Settings::module( 'mcp_server' );
		if ( $m && isset( $m['groups'] ) && is_array( $m['groups'] ) && ! in_array( 'seo', $m['groups'], true ) ) {
			$m['groups'][] = 'seo';
			TF_Settings::save_module( 'mcp_server', array( 'groups' => $m['groups'] ) );
		}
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

	private function tabs() {
		$perf_n = TF_SEO_Proposals::count_pending_types( array( 'settings' ) );
		$seo_n  = TF_SEO_Proposals::count_pending_types( array( 'post', 'redirect' ) );
		return array(
			'performance' => __( 'Performance', 'terra-firma' ) . ( $perf_n ? ' (' . $perf_n . ')' : '' ),
			'seo'         => __( 'SEO', 'terra-firma' ) . ( $seo_n ? ' (' . $seo_n . ')' : '' ),
			'connect'     => __( 'Connect', 'terra-firma' ),
			'tools'       => __( 'Tools', 'terra-firma' ),
			'approvals'   => __( 'Approvals', 'terra-firma' ) . ( ( $ap = TF_MCP::pending_count() ) ? ' (' . $ap . ')' : '' ),
			'activity'    => __( 'Activity', 'terra-firma' ),
			'settings'    => __( 'Settings', 'terra-firma' ),
		);
	}

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab   = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'performance';
		$tabs  = $this->tabs();
		$tab   = isset( $tabs[ $tab ] ) ? $tab : 'performance';
		$admin = TF_Admin::$instance;
		if ( $admin ) {
			$admin->shell_start( self::PAGE );
		}
		echo '<div class="tf-ai-hero"><div><h2 class="tf-h2" style="margin:0">' . esc_html__( 'AI Site Tuneup', 'terra-firma' ) . '</h2><p class="tf-muted" style="margin:4px 0 0">' . esc_html__( 'Your AI assistant tunes speed and SEO. Every change waits for your approval, and every approved speed change is measured before and after.', 'terra-firma' ) . '</p></div>';
		echo TF_Settings::is_enabled( 'mcp_server' ) ? '<span class="tf-pill is-approved">' . esc_html__( 'MCP server on', 'terra-firma' ) . '</span>' : '<a class="tf-btn tf-btn-primary" href="' . esc_url( $this->url( array( 'tab' => 'settings' ) ) ) . '">' . esc_html__( 'Turn on the MCP server', 'terra-firma' ) . '</a>';
		echo '</div>';
		echo '<nav class="tf-seo-subnav">';
		foreach ( $tabs as $k => $l ) {
			printf( '<a class="tf-chip%1$s" href="%2$s" style="display:inline-flex;align-items:center;text-decoration:none">%3$s</a>', $k === $tab ? ' is-active' : '', esc_url( $this->url( array( 'tab' => $k ) ) ), esc_html( $l ) );
		}
		echo '</nav>';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$msg = isset( $_GET['tf_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['tf_msg'] ) ) : ( isset( $_GET['tf_seo_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['tf_seo_msg'] ) ) : '' );
		if ( $msg ) {
			echo '<div class="notice notice-info is-dismissible tf-keep"><p>' . esc_html( $msg ) . '</p></div>';
		}
		$this->{ 'view_' . $tab }();
		if ( $admin ) {
			$admin->shell_end();
		}
	}

	/* ------------------------------------------------------------------ */
	/* Performance                                                         */
	/* ------------------------------------------------------------------ */

	private function score_cls( $s ) {
		return null === $s ? '' : ( $s >= 90 ? 'good' : ( $s >= 50 ? 'ni' : 'poor' ) );
	}

	private function view_performance() {
		$latest  = TF_PSI::latest();
		$changes = TF_Perf_Impact::all();
		$sugg    = TF_Perf_Impact::suggestions();
		$pending = TF_SEO_Proposals::count_pending_types( array( 'settings' ) );
		$wins    = 0;
		$gained  = 0;
		foreach ( $changes as $c ) {
			$d = TF_Perf_Impact::deltas( $c );
			if ( isset( $d['score'] ) && 'better' === $d['score']['verdict'] ) {
				$wins++;
				$gained += $d['score']['change'];
			}
		}
		$stats = class_exists( 'TF_Cache' ) ? TF_Cache::stats() : array( 'hit_rate' => null );
		$home  = $latest[ home_url( '/' ) . '|mobile' ] ?? ( $latest ? reset( $latest ) : null );
		?>
		<div class="tf-grid-4">
			<section class="tf-panel tf-stat">
				<div class="tf-eyebrow"><?php esc_html_e( 'Speed score (phone)', 'terra-firma' ); ?></div>
				<div class="tf-big tf-perf-<?php echo esc_attr( $this->score_cls( $home['score'] ?? null ) ); ?>"><?php echo $home ? (int) $home['score'] : '—'; ?></div>
				<div class="tf-muted tf-small"><?php echo $home ? esc_html( wp_make_link_relative( $home['url'] ) . ' · ' . sprintf( /* translators: %s: time */ __( '%s ago', 'terra-firma' ), human_time_diff( (int) $home['time'] ) ) ) : esc_html__( 'No test yet', 'terra-firma' ); ?></div>
			</section>
			<section class="tf-panel tf-stat">
				<div class="tf-eyebrow"><?php esc_html_e( 'Largest Contentful Paint', 'terra-firma' ); ?></div>
				<div class="tf-big tf-perf-<?php echo esc_attr( $home ? TF_PSI::band( 'lcp', $home['lab']['lcp'] ?? null ) : '' ); ?>"><?php echo $home ? esc_html( TF_PSI::fmt( 'lcp', $home['lab']['lcp'] ?? null ) ) : '—'; ?></div>
				<div class="tf-muted tf-small"><?php esc_html_e( 'Good is under 2.5 s', 'terra-firma' ); ?></div>
			</section>
			<section class="tf-panel tf-stat">
				<div class="tf-eyebrow"><?php esc_html_e( 'Improvements measured', 'terra-firma' ); ?></div>
				<div class="tf-big <?php echo $gained > 0 ? 'tf-perf-good' : ''; ?>"><?php echo $gained > 0 ? '+' . (int) $gained : (int) $wins; ?></div>
				<div class="tf-muted tf-small"><?php echo esc_html( $gained > 0 ? sprintf( /* translators: %d: count */ _n( 'score points from %d change', 'score points from %d changes', $wins, 'terra-firma' ), $wins ) : __( 'Approve a change to start measuring', 'terra-firma' ) ); ?></div>
			</section>
			<section class="tf-panel tf-stat">
				<div class="tf-eyebrow"><?php esc_html_e( 'Served from cache', 'terra-firma' ); ?></div>
				<div class="tf-big"><?php echo null === $stats['hit_rate'] ? '—' : (int) $stats['hit_rate'] . '%'; ?></div>
				<div class="tf-muted tf-small"><a href="<?php echo esc_url( TF_Perf_Admin::active() ? admin_url( 'admin.php?page=terra-firma-performance' ) : $this->first_test_url() ); ?>"><?php echo TF_Perf_Admin::active() ? esc_html__( 'Cache & speed tests', 'terra-firma' ) : esc_html__( 'Run a speed test', 'terra-firma' ); ?></a></div>
			</section>
		</div>

		<?php if ( $pending ) : ?>
			<h2 class="tf-h3" style="margin:22px 0 8px"><?php esc_html_e( 'Waiting for your approval', 'terra-firma' ); ?></h2>
		<?php endif; ?>
		<?php
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $pending || isset( $_GET['status'] ) ) {
			TF_SEO_Admin::$instance->view_approvals( self::PAGE, array( 'settings' ), array( 'tab' => 'performance' ) );
		}
		?>

		<section class="tf-panel tf-flush">
			<div class="tf-row tf-pad" style="justify-content:space-between">
				<h2 class="tf-h3" style="margin:0"><?php esc_html_e( 'Changes and their measured impact', 'terra-firma' ); ?></h2>
				<span class="tf-muted tf-small"><?php esc_html_e( 'Phone lab tests; a few points of variation between runs is normal.', 'terra-firma' ); ?></span>
			</div>
			<?php if ( ! $changes ) : ?>
				<p class="tf-muted tf-pad" style="margin:0"><?php esc_html_e( 'No changes yet. When you approve an AI proposal or click “Apply” on a suggestion, the result shows up here.', 'terra-firma' ); ?></p>
			<?php else : ?>
				<div class="tf-scroll"><table class="tf-table">
					<thead><tr><th><?php esc_html_e( 'Change', 'terra-firma' ); ?></th><th><?php esc_html_e( 'Score', 'terra-firma' ); ?></th><th>LCP</th><th>TBT</th><th>CLS</th><th><?php esc_html_e( 'Server', 'terra-firma' ); ?></th><th></th></tr></thead>
					<tbody>
					<?php foreach ( array_slice( $changes, 0, 15 ) as $c ) : ?>
						<?php $d = TF_Perf_Impact::deltas( $c ); ?>
						<tr>
							<td style="min-width:240px">
								<strong><?php echo esc_html( $c['label'] ); ?></strong>
								<div class="tf-muted tf-small"><?php echo esc_html( ( 'agent' === $c['source'] ? __( 'AI proposal', 'terra-firma' ) : __( 'One-click fix', 'terra-firma' ) ) . ' · ' . sprintf( /* translators: %s: time */ __( '%s ago', 'terra-firma' ), human_time_diff( (int) $c['time'] ) ) ); ?><?php echo $c['expected'] ? ' · ' . esc_html__( 'expected:', 'terra-firma' ) . ' ' . esc_html( $c['expected'] ) : ''; ?></div>
							</td>
							<?php if ( 'waiting' === $c['status'] ) : ?>
								<td colspan="5" class="tf-muted"><?php echo esc_html( sprintf( /* translators: %s: time */ __( 'Re-testing in %s (after the cache re-warms)…', 'terra-firma' ), human_time_diff( time(), max( time() + 1, (int) $c['measure'] ) ) ) ); ?></td>
							<?php elseif ( 'reverted' === $c['status'] ) : ?>
								<td colspan="5" class="tf-muted"><?php esc_html_e( 'Reverted', 'terra-firma' ); ?></td>
							<?php elseif ( ! $d ) : ?>
								<td colspan="5" class="tf-muted"><?php echo 'failed' === $c['status'] ? esc_html( __( 'Couldn’t measure: ', 'terra-firma' ) . ( $c['error'] ?? '' ) ) : esc_html__( 'Measured — no earlier test to compare with.', 'terra-firma' ); ?></td>
							<?php else : ?>
								<?php foreach ( array( 'score', 'lcp', 'tbt', 'cls', 'ttfb' ) as $k ) : ?>
									<td class="tf-nowrap">
										<?php if ( isset( $d[ $k ] ) ) : ?>
											<?php $fmt = 'score' === $k ? (string) (int) $d[ $k ]['after'] : TF_PSI::fmt( $k, $d[ $k ]['after'] ); ?>
											<strong class="tf-perf-<?php echo esc_attr( 'better' === $d[ $k ]['verdict'] ? 'good' : ( 'worse' === $d[ $k ]['verdict'] ? 'poor' : '' ) ); ?>"><?php echo esc_html( $fmt ); ?></strong>
											<div class="tf-muted tf-small"><?php echo esc_html( __( 'was', 'terra-firma' ) . ' ' . ( 'score' === $k ? (int) $d[ $k ]['before'] : TF_PSI::fmt( $k, $d[ $k ]['before'] ) ) ); ?><?php echo 'same' !== $d[ $k ]['verdict'] && null !== $d[ $k ]['pct'] ? esc_html( sprintf( ' (%+d%%)', $d[ $k ]['pct'] ) ) : ''; ?></div>
										<?php else : ?>—<?php endif; ?>
									</td>
								<?php endforeach; ?>
							<?php endif; ?>
							<td class="tf-nowrap tf-right">
								<?php if ( in_array( $c['status'], array( 'waiting', 'measured', 'failed' ), true ) ) : ?>
									<a class="tf-btn tf-btn-xs" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=tf_ai_measure&id=' . $c['id'] ), 'tf_ai_measure' ) ); ?>" title="<?php esc_attr_e( 'Runs the speed test again now (about 30 seconds per page)', 'terra-firma' ); ?>"><?php echo 'waiting' === $c['status'] ? esc_html__( 'Measure now', 'terra-firma' ) : esc_html__( 'Re-test', 'terra-firma' ); ?></a>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table></div>
			<?php endif; ?>
		</section>

		<section class="tf-panel">
			<h2 class="tf-h3" style="margin-top:0"><?php esc_html_e( 'Suggestions', 'terra-firma' ); ?></h2>
			<?php if ( ! $sugg ) : ?>
				<p class="tf-muted"><?php esc_html_e( 'Nothing to suggest right now. Run a speed test to look deeper.', 'terra-firma' ); ?></p>
			<?php endif; ?>
			<?php foreach ( array_slice( $sugg, 0, 10 ) as $s ) : ?>
				<div class="tf-check" style="align-items:flex-start">
					<span class="tf-pill is-<?php echo esc_attr( $s['impact'] ); ?>" style="min-width:56px;text-align:center"><?php echo esc_html( 'high' === $s['impact'] ? __( 'High', 'terra-firma' ) : ( 'medium' === $s['impact'] ? __( 'Medium', 'terra-firma' ) : __( 'Low', 'terra-firma' ) ) ); ?></span>
					<div class="tf-grow"><div class="tf-strong"><?php echo esc_html( $s['title'] ); ?></div><div class="tf-muted tf-small"><?php echo esc_html( $s['why'] ); ?><?php echo $s['risky'] ? ' ' . esc_html__( 'Check sliders, menus and forms afterwards.', 'terra-firma' ) : ''; ?></div></div>
					<?php if ( $s['changes'] ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="tf_ai_apply" /><input type="hidden" name="id" value="<?php echo esc_attr( $s['id'] ); ?>" />
							<?php wp_nonce_field( 'tf_ai_apply' ); ?>
							<button class="tf-btn tf-btn-sm<?php echo $s['risky'] ? '' : ' tf-btn-primary'; ?>" type="submit"><?php esc_html_e( 'Apply & measure', 'terra-firma' ); ?></button>
						</form>
					<?php elseif ( 'test' === $s['id'] ) : ?>
						<a class="tf-btn tf-btn-sm tf-btn-primary" href="<?php echo esc_url( $this->first_test_url() ); ?>"><?php esc_html_e( 'Run a test', 'terra-firma' ); ?></a>
					<?php else : ?>
						<span class="tf-muted tf-small"><?php esc_html_e( 'Needs you or your host', 'terra-firma' ); ?></span>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
			<p class="tf-muted tf-small" style="margin:12px 0 0"><?php esc_html_e( 'Or ask your AI agent: “Check my site’s speed and propose the most valuable fix.” Its proposals appear above for approval.', 'terra-firma' ); ?></p>
		</section>
		<?php
	}

	public function apply_suggestion() {
		check_admin_referer( 'tf_ai_apply' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ) );
		}
		$id  = isset( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '';
		$msg = __( 'That suggestion is no longer available.', 'terra-firma' );
		foreach ( TF_Perf_Impact::suggestions() as $s ) {
			if ( $s['id'] !== $id || ! $s['changes'] ) {
				continue;
			}
			$base = TF_Perf_Impact::baseline();
			foreach ( $s['changes'] as $mid => $vals ) {
				$enabled = array_key_exists( 'enabled', $vals ) ? (bool) $vals['enabled'] : null;
				unset( $vals['enabled'] );
				TF_History::$context = sprintf( /* translators: %s: suggestion */ __( 'Applied suggestion: %s', 'terra-firma' ), $s['title'] );
				TF_Settings::save_module( $mid, $vals ? $vals : null, $enabled );
			}
			TF_Perf_Impact::record( $s['changes'], 'fix', $s['title'], '', $base, '' );
			$msg = $base ? __( 'Applied. The page is re-tested in about 4 minutes and the result appears below.', 'terra-firma' ) : __( 'Applied. Run a speed test to see the result (there was no earlier test to compare with).', 'terra-firma' );
		}
		wp_safe_redirect( $this->url( array( 'tab' => 'performance', 'tf_msg' => rawurlencode( $msg ) ) ) );
		exit;
	}

	/** Link that makes sure speed tests are available, then starts one. */
	private function first_test_url() {
		return wp_nonce_url( admin_url( 'admin-post.php?action=tf_ai_first_test' ), 'tf_ai_first_test' );
	}

	/**
	 * Speed tests live on the Performance page, which only exists while a
	 * performance module is on. Performance Insights only runs Google
	 * PageSpeed tests (it changes nothing on the site), so switch it on if
	 * needed and start the first test.
	 */
	public function first_test() {
		check_admin_referer( 'tf_ai_first_test' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ) );
		}
		if ( ! TF_Settings::is_enabled( 'performance_insights' ) ) {
			TF_History::$context = __( 'Turned on Performance Insights to run a speed test', 'terra-firma' );
			TF_Settings::save_module( 'performance_insights', null, true );
		}
		if ( ! TF_Settings::is_enabled( 'performance_insights' ) ) {
			wp_safe_redirect( $this->url( array( 'tab' => 'performance', 'tf_msg' => rawurlencode( __( 'Speed tests aren’t available right now.', 'terra-firma' ) ) ) ) );
			exit;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=' . TF_Perf_Admin::PAGE . '&tab=speed&autorun=1' ) );
		exit;
	}

	public function measure_now() {
		check_admin_referer( 'tf_ai_measure' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ) );
		}
		$c   = TF_Perf_Impact::measure( sanitize_key( wp_unslash( $_GET['id'] ?? '' ) ) );
		$msg = $c && 'measured' === $c['status'] ? wp_strip_all_tags( TF_Perf_Impact::impact_line( $c ) ) : __( 'The test didn’t finish. Try again in a minute.', 'terra-firma' );
		wp_safe_redirect( $this->url( array( 'tab' => 'performance', 'tf_msg' => rawurlencode( $msg ) ) ) );
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* SEO                                                                 */
	/* ------------------------------------------------------------------ */

	private function view_seo() {
		if ( ! TF_Settings::is_enabled( 'seo_core' ) ) {
			echo '<section class="tf-panel"><p style="margin:0">' . esc_html__( 'Turn on the SEO module to let your AI agent score and improve pages.', 'terra-firma' ) . ' <a class="tf-btn tf-btn-sm" href="' . esc_url( admin_url( 'admin.php?page=terra-firma-modules#module-seo_core' ) ) . '">' . esc_html__( 'Turn on SEO', 'terra-firma' ) . '</a></p></section>';
			return;
		}
		global $wpdb;
		$types = array_keys( TF_SEO::post_types() );
		$in    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$avg   = $types ? (int) round( (float) $wpdb->get_var( $wpdb->prepare( "SELECT AVG(CAST(pm.meta_value AS UNSIGNED)) FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = '_tf_seo_score' AND p.post_status = 'publish' AND p.post_type IN ($in)", $types ) ) ) : 0;
		$done  = TF_SEO_Proposals::list_by_status( 'approved', array( 'post' ) );
		$gain  = 0;
		foreach ( $done as $p ) {
			if ( isset( $p['score'] ) ) {
				$gain += (int) get_post_meta( (int) $p['post_id'], '_tf_seo_score', true ) - (int) $p['score']['before'];
			}
		}
		$q = new WP_Query( array( 'post_type' => $types, 'post_status' => 'publish', 'posts_per_page' => 8, 'meta_key' => '_tf_seo_score', 'orderby' => 'meta_value_num', 'order' => 'ASC', 'no_found_rows' => true ) ); // phpcs:ignore
		?>
		<div class="tf-grid-4">
			<section class="tf-panel tf-stat"><div class="tf-eyebrow"><?php esc_html_e( 'Average SEO score', 'terra-firma' ); ?></div><div class="tf-big tf-perf-<?php echo esc_attr( $avg >= 80 ? 'good' : ( $avg >= 50 ? 'ni' : 'poor' ) ); ?>"><?php echo $avg ? (int) $avg : '—'; ?></div><div class="tf-muted tf-small"><?php esc_html_e( 'Published pages', 'terra-firma' ); ?></div></section>
			<section class="tf-panel tf-stat"><div class="tf-eyebrow"><?php esc_html_e( 'Waiting for approval', 'terra-firma' ); ?></div><div class="tf-big"><?php echo (int) TF_SEO_Proposals::count_pending_types( array( 'post', 'redirect' ) ); ?></div><div class="tf-muted tf-small"><?php esc_html_e( 'SEO proposals', 'terra-firma' ); ?></div></section>
			<section class="tf-panel tf-stat"><div class="tf-eyebrow"><?php esc_html_e( 'Pages improved', 'terra-firma' ); ?></div><div class="tf-big"><?php echo (int) count( $done ); ?></div><div class="tf-muted tf-small"><?php esc_html_e( 'Approved AI changes', 'terra-firma' ); ?></div></section>
			<section class="tf-panel tf-stat"><div class="tf-eyebrow"><?php esc_html_e( 'Score points gained', 'terra-firma' ); ?></div><div class="tf-big <?php echo $gain > 0 ? 'tf-perf-good' : ''; ?>"><?php echo $gain > 0 ? '+' . (int) $gain : (int) $gain; ?></div><div class="tf-muted tf-small"><?php esc_html_e( 'Across improved pages', 'terra-firma' ); ?></div></section>
		</div>
		<?php TF_SEO_Admin::$instance->view_approvals( self::PAGE, array( 'post', 'redirect' ), array( 'tab' => 'seo' ) ); ?>
		<section class="tf-panel tf-flush">
			<h2 class="tf-h3 tf-pad" style="margin:0"><?php esc_html_e( 'Pages that need the most help', 'terra-firma' ); ?></h2>
			<table class="tf-table"><thead><tr><th><?php esc_html_e( 'Page', 'terra-firma' ); ?></th><th><?php esc_html_e( 'Focus keyword', 'terra-firma' ); ?></th><th><?php esc_html_e( 'Score', 'terra-firma' ); ?></th></tr></thead><tbody>
			<?php foreach ( $q->posts as $p ) : ?>
				<?php $sc = (int) get_post_meta( $p->ID, '_tf_seo_score', true ); ?>
				<tr><td><a href="<?php echo esc_url( (string) get_edit_post_link( $p->ID ) ); ?>"><?php echo esc_html( get_the_title( $p ) ); ?></a></td><td class="tf-muted"><?php echo esc_html( TF_SEO::get( $p->ID, 'focus_keyword' ) ? TF_SEO::get( $p->ID, 'focus_keyword' ) : '—' ); ?></td><td><strong class="tf-perf-<?php echo esc_attr( $sc >= 80 ? 'good' : ( $sc >= 50 ? 'ni' : 'poor' ) ); ?>"><?php echo (int) $sc; ?></strong></td></tr>
			<?php endforeach; ?>
			</tbody></table>
			<p class="tf-muted tf-small tf-pad" style="margin:0"><?php esc_html_e( 'Ask your AI agent: “Improve the SEO of my lowest-scoring pages.” It scores its ideas live with tf_seo_check before proposing them, so each proposal shows the score it will reach.', 'terra-firma' ); ?></p>
		</section>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Settings (on the page, not in a drawer)                             */
	/* ------------------------------------------------------------------ */

	private function view_settings() {
		$admin = TF_Admin::$instance;
		foreach ( array( 'mcp_server', 'performance_insights', 'ai_connection' ) as $id ) {
			$m = TF_Plugin::instance()->module( $id );
			if ( ! $m || ! $admin ) {
				continue;
			}
			?>
			<section class="tf-panel tf-ai-settings">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="tf-module-form">
					<input type="hidden" name="action" value="tf_ai_settings" /><input type="hidden" name="module" value="<?php echo esc_attr( $id ); ?>" />
					<?php wp_nonce_field( 'tf_ai_settings' ); ?>
					<div class="tf-row" style="justify-content:space-between;align-items:flex-start">
						<div><h2 class="tf-h3" style="margin:0"><?php echo esc_html( $m->title() ); ?></h2><p class="tf-muted tf-small" style="margin:4px 0 0;max-width:720px"><?php echo wp_kses_post( $m->description() ); ?></p></div>
						<label class="tf-small tf-strong" style="white-space:nowrap"><input type="hidden" name="enabled" value="0" /><input type="checkbox" name="enabled" value="1" <?php checked( TF_Settings::is_enabled( $id ) ); ?> /> <?php esc_html_e( 'On', 'terra-firma' ); ?></label>
					</div>
					<?php if ( 'mcp_server' === $id && TF_Meta::risk( $id ) && ! TF_Settings::is_enabled( $id ) ) : ?>
						<p class="tf-alert tf-alert-warn tf-small"><?php echo esc_html( TF_Meta::risk( $id )['text'] ); ?></p>
					<?php endif; ?>
					<div class="tf-ai-fields"><?php $admin->render_settings( $m ); ?></div>
					<?php if ( TF_Settings::is_enabled( $id ) ) : ?>
						<?php $m->card_extra(); ?>
					<?php endif; ?>
					<p style="margin:14px 0 0"><button type="submit" class="tf-btn tf-btn-primary"><?php esc_html_e( 'Save', 'terra-firma' ); ?></button></p>
				</form>
			</section>
			<?php
		}
	}

	public function save_settings() {
		check_admin_referer( 'tf_ai_settings' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ) );
		}
		$id = sanitize_key( wp_unslash( $_POST['module'] ?? '' ) );
		if ( in_array( $id, array( 'mcp_server', 'performance_insights', 'ai_connection' ), true ) ) {
			$raw = isset( $_POST[ TF_OPTION ]['modules'][ $id ] ) && is_array( $_POST[ TF_OPTION ]['modules'][ $id ] ) ? wp_unslash( $_POST[ TF_OPTION ]['modules'][ $id ] ) : array(); // phpcs:ignore -- sanitized per field.
			TF_Settings::save_module( $id, $raw, ! empty( $_POST['enabled'] ) );
		}
		wp_safe_redirect( $this->url( array( 'tab' => 'settings', 'tf_msg' => rawurlencode( __( 'Saved.', 'terra-firma' ) ) ) ) );
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Connect: a guided, step-by-step setup                                */
	/* ------------------------------------------------------------------ */

	/**
	 * The AI apps the guide knows how to walk through.
	 * 'url' = the app can't send headers, so the key goes in the address.
	 */
	private function apps() {
		return array(
			'claude'      => array( 'name' => 'Claude', 'sub' => __( 'Web, desktop & mobile app', 'terra-firma' ), 'badge' => 'C', 'color' => '#d97757', 'url' => true ),
			'chatgpt'     => array( 'name' => 'ChatGPT', 'sub' => __( 'Plus, Pro, Business & Enterprise', 'terra-firma' ), 'badge' => 'G', 'color' => '#10a37f', 'url' => true ),
			'claude-code' => array( 'name' => 'Claude Code', 'sub' => __( 'Terminal', 'terra-firma' ), 'badge' => '>_', 'color' => '#1f1e1d', 'url' => false ),
			'cursor'      => array( 'name' => 'Cursor', 'sub' => __( 'Code editor', 'terra-firma' ), 'badge' => 'Cu', 'color' => '#111111', 'url' => false ),
			'vscode'      => array( 'name' => 'VS Code', 'sub' => __( 'With GitHub Copilot', 'terra-firma' ), 'badge' => 'VS', 'color' => '#007acc', 'url' => false ),
			'other'       => array( 'name' => __( 'Another app', 'terra-firma' ), 'sub' => __( 'Any MCP-compatible client', 'terra-firma' ), 'badge' => '+', 'color' => '#646970', 'url' => false ),
		);
	}

	/** Logo for an app tile: a real file if one was dropped in, otherwise a coloured badge. */
	private function app_mark( $id, $app ) {
		$url = '';
		foreach ( array( array( WP_CONTENT_DIR . '/terra-firma-logos/', content_url( '/terra-firma-logos/' ) ), array( TF_DIR . 'assets/apps/', TF_URL . 'assets/apps/' ) ) as $d ) {
			foreach ( array( 'svg', 'png', 'webp' ) as $ext ) {
				if ( is_file( $d[0] . 'app-' . $id . '.' . $ext ) ) {
					$url = $d[1] . 'app-' . $id . '.' . $ext;
					break 2;
				}
			}
		}
		if ( $url ) {
			return '<span class="tf-app-logo"><img src="' . esc_url( $url ) . '" alt="" /></span>';
		}
		return '<span class="tf-app-badge" style="background:' . esc_attr( $app['color'] ) . '">' . esc_html( $app['badge'] ) . '</span>';
	}

	/** A value with a one-click Copy button. */
	private function copy_field( $id, $value, $block = false ) {
		$tag = $block ? 'pre' : 'code';
		return '<div class="tf-copy' . ( $block ? ' is-block' : '' ) . '"><' . $tag . ' id="' . esc_attr( $id ) . '">' . esc_html( $value ) . '</' . $tag . '><button type="button" class="tf-btn tf-btn-xs" data-copy="#' . esc_attr( $id ) . '">' . esc_html__( 'Copy', 'terra-firma' ) . '</button></div>';
	}

	/**
	 * Numbered, app-specific instructions. Each step is array( text, copy-field html or '' ).
	 */
	private function app_steps( $app_id, $key, $url_ok = false ) {
		$ep   = TF_MCP::endpoint();
		$site = wp_parse_url( home_url(), PHP_URL_HOST );
		$name = sanitize_title( $site );
		$url  = $ep . '/k/' . $key;
		$b    = '<strong>';
		$e    = '</strong>';
		switch ( $app_id ) {
			case 'claude':
				return array(
					array( sprintf( /* translators: %1$s %2$s: bold tags */ __( 'Open Claude and go to %1$sCustomize → Connectors%2$s (not Settings).', 'terra-firma' ), $b, $e ), '' ),
					array( sprintf( __( 'Click %1$s+ Add%2$s, then %1$sAdd custom connector%2$s.', 'terra-firma' ), $b, $e ), '' ),
					array( sprintf( __( 'For %1$sName%2$s, type anything you like, such as your site’s name:', 'terra-firma' ), $b, $e ), $this->copy_field( 'tf-c-name', $site ) ),
					array( sprintf( __( 'For %1$sURL%2$s, paste this address (it already contains your key), then click %1$sContinue%2$s:', 'terra-firma' ), $b, $e ), $this->copy_field( 'tf-c-url', $url ) ),
					array( sprintf( __( 'Click %1$sContinue%2$s on the authentication review. For %1$sAuthentication%2$s, choose %1$sNo sign in%2$s, leave %1$sRequest headers%2$s empty, and click %1$sAdd%2$s.', 'terra-firma' ), $b, $e ), '' ),
					array( sprintf( __( 'In a new chat, click %1$s+%2$s at the lower left, choose %1$sConnectors%2$s, and switch your site on.', 'terra-firma' ), $b, $e ), '' ),
				);
			case 'chatgpt':
				return array(
					array( sprintf( __( 'Open ChatGPT and go to %1$sSettings → Apps & Connectors → Advanced settings%2$s, then switch on %1$sDeveloper mode%2$s.', 'terra-firma' ), $b, $e ), '' ),
					array( sprintf( __( 'Back on %1$sApps & Connectors%2$s, click %1$sCreate%2$s.', 'terra-firma' ), $b, $e ), '' ),
					array( sprintf( __( 'For %1$sName%2$s, type your site’s name:', 'terra-firma' ), $b, $e ), $this->copy_field( 'tf-c-name', $site ) ),
					array( sprintf( __( 'For %1$sMCP Server URL%2$s, paste this address (it already contains your key):', 'terra-firma' ), $b, $e ), $this->copy_field( 'tf-c-url', $url ) ),
					array( sprintf( __( 'Set %1$sAuthentication%2$s to %1$sNo authentication%2$s, tick %1$sI trust this application%2$s and click %1$sCreate%2$s.', 'terra-firma' ), $b, $e ), '' ),
					array( sprintf( __( 'In a new chat, click %1$s+%2$s, choose %1$sDeveloper mode%2$s and pick your site.', 'terra-firma' ), $b, $e ), '' ),
				);
			case 'claude-code':
				return array(
					array( __( 'Open a terminal (in any folder).', 'terra-firma' ), '' ),
					array( __( 'Paste this command and press Enter:', 'terra-firma' ), $this->copy_field( 'tf-c-cmd', 'claude mcp add --transport http ' . $name . ' ' . $ep . ' --header "Authorization: Bearer ' . $key . '"', true ) ),
					array( sprintf( __( 'Start Claude Code with %1$sclaude%2$s and type %1$s/mcp%2$s to see it connected.', 'terra-firma' ), '<code>', '</code>' ), '' ),
				);
			case 'cursor':
				return array(
					array( sprintf( __( 'In Cursor, open %1$sSettings → Tools & MCP%2$s and click %1$sNew MCP server%2$s. This opens a file called mcp.json.', 'terra-firma' ), $b, $e ), '' ),
					array( __( 'Replace what’s in the file with this (or add the inner part if you already have servers), then save:', 'terra-firma' ), $this->copy_field( 'tf-c-json', wp_json_encode( array( 'mcpServers' => array( $name => array( 'url' => $ep, 'headers' => array( 'Authorization' => 'Bearer ' . $key ) ) ) ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ), true ) ),
					array( __( 'Back in settings, your site shows up with a green dot when it’s connected.', 'terra-firma' ), '' ),
				);
			case 'vscode':
				return array(
					array( sprintf( __( 'In VS Code, press %1$sCtrl/Cmd + Shift + P%2$s and run %1$sMCP: Open User Configuration%2$s.', 'terra-firma' ), $b, $e ), '' ),
					array( __( 'Replace what’s in the file with this (or add the inner part if you already have servers), then save:', 'terra-firma' ), $this->copy_field( 'tf-c-json', wp_json_encode( array( 'servers' => array( $name => array( 'type' => 'http', 'url' => $ep, 'headers' => array( 'Authorization' => 'Bearer ' . $key ) ) ) ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ), true ) ),
					array( sprintf( __( 'Click %1$sStart%2$s above the server in the file, then open Copilot Chat in %1$sAgent%2$s mode.', 'terra-firma' ), $b, $e ), '' ),
				);
			default:
				$steps = array(
					array( __( 'Add a remote (HTTP) MCP server in your app with this address:', 'terra-firma' ), $this->copy_field( 'tf-c-ep', $ep ) ),
					array( __( 'Send this header with every request:', 'terra-firma' ), $this->copy_field( 'tf-c-hdr', 'Authorization: Bearer ' . $key ) ),
					array( __( 'If the app can only run local servers, use this config instead (needs Node.js):', 'terra-firma' ), $this->copy_field( 'tf-c-json', wp_json_encode( array( 'mcpServers' => array( $name => array( 'command' => 'npx', 'args' => array( '-y', 'mcp-remote', $ep, '--header', 'Authorization:${TF_AUTH}' ), 'env' => array( 'TF_AUTH' => 'Bearer ' . $key ) ) ) ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ), true ) ),
				);
				$steps[] = $url_ok
					? array( __( 'If the app can’t send headers, use this address instead; it contains the key:', 'terra-firma' ), $this->copy_field( 'tf-c-url', $url ) )
					: array( __( 'If the app can’t send headers at all, create a key with “Allow this key in the address” (under Advanced below) and use the address it gives you.', 'terra-firma' ), '' );
				return $steps;
		}
	}

	private function stepper( $at ) {
		$labels = array( 1 => __( 'Pick your AI app', 'terra-firma' ), 2 => __( 'Create a key', 'terra-firma' ), 3 => __( 'Paste it into the app', 'terra-firma' ), 4 => __( 'Say hello', 'terra-firma' ) );
		echo '<ol class="tf-steps">';
		foreach ( $labels as $n => $l ) {
			$cls = $n < $at ? 'is-done' : ( $n === $at ? 'is-active' : '' );
			echo '<li class="' . esc_attr( $cls ) . '"><span class="tf-step-n">' . ( $n < $at ? '✓' : (int) $n ) . '</span><span>' . esc_html( $l ) . '</span></li>';
		}
		echo '</ol>';
	}

	private function view_connect() {
		$uid  = get_current_user_id();
		$apps = $this->apps();
		$new  = get_transient( 'tf_mcp_new_' . $uid );
		if ( $new ) {
			delete_transient( 'tf_mcp_new_' . $uid );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$app_id = isset( $_GET['app'] ) ? sanitize_key( wp_unslash( $_GET['app'] ) ) : '';
		$kid    = isset( $_GET['kid'] ) ? sanitize_key( wp_unslash( $_GET['kid'] ) ) : '';
		// phpcs:enable
		if ( $new && ! empty( $new['app'] ) ) {
			$app_id = $new['app'];
		}
		$app_id = isset( $apps[ $app_id ] ) ? $app_id : '';
		$keys   = TF_MCP::keys();
		$kid    = isset( $keys[ $kid ] ) ? $kid : '';
		$at     = ! $app_id ? 1 : ( $new ? 3 : ( $kid ? ( empty( $keys[ $kid ]['used'] ) ? 4 : 5 ) : 2 ) );
		?>
		<div class="tf-stack">
		<section class="tf-panel tf-onboard">
			<div class="tf-row" style="justify-content:space-between;align-items:flex-start">
				<div>
					<h2 class="tf-h3" style="margin:0"><?php esc_html_e( 'Connect an AI app to your site', 'terra-firma' ); ?></h2>
					<p class="tf-muted" style="margin:4px 0 0"><?php esc_html_e( 'About two minutes. Nothing to install on your site.', 'terra-firma' ); ?></p>
				</div>
				<?php if ( $at > 1 ) : ?>
					<a class="tf-btn tf-btn-xs" href="<?php echo esc_url( $this->url( array( 'tab' => 'connect' ) ) ); ?>"><?php esc_html_e( 'Start over', 'terra-firma' ); ?></a>
				<?php endif; ?>
			</div>
			<?php $this->stepper( $at ); ?>

			<?php if ( 1 === $at ) : ?>
				<p class="tf-strong" style="margin:0 0 10px"><?php esc_html_e( 'Which AI app do you use?', 'terra-firma' ); ?></p>
				<div class="tf-app-grid">
					<?php foreach ( $apps as $id => $a ) : ?>
						<a class="tf-app-tile" href="<?php echo esc_url( $this->url( array( 'tab' => 'connect', 'app' => $id ) ) ); ?>">
							<?php echo $this->app_mark( $id, $a ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in app_mark(). ?>
							<span><strong><?php echo esc_html( $a['name'] ); ?></strong><span class="tf-muted tf-small"><?php echo esc_html( $a['sub'] ); ?></span></span>
						</a>
					<?php endforeach; ?>
				</div>

			<?php elseif ( 2 === $at ) : ?>
				<?php $a = $apps[ $app_id ]; ?>
				<div class="tf-onboard-app"><?php echo $this->app_mark( $app_id, $a ); // phpcs:ignore WordPress.Security.EscapeOutput ?><strong><?php echo esc_html( $a['name'] ); ?></strong> <a class="tf-small" href="<?php echo esc_url( $this->url( array( 'tab' => 'connect' ) ) ); ?>"><?php esc_html_e( 'change', 'terra-firma' ); ?></a></div>
				<p style="margin:0 0 12px"><?php echo esc_html( sprintf( /* translators: %s: app */ __( 'A key is like a password that lets %s work on this site as you. You can switch it off at any time.', 'terra-firma' ), $a['name'] ) ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="tf-stack" style="gap:12px">
					<input type="hidden" name="action" value="tf_mcp_key" /><input type="hidden" name="do" value="create" />
					<input type="hidden" name="app" value="<?php echo esc_attr( $app_id ); ?>" />
					<input type="hidden" name="name" value="<?php echo esc_attr( $a['name'] ); ?>" />
					<input type="hidden" name="user" value="<?php echo (int) $uid; ?>" />
					<?php if ( $a['url'] ) : ?><input type="hidden" name="url_ok" value="1" /><?php endif; ?>
					<?php wp_nonce_field( 'tf_mcp_key' ); ?>
					<fieldset class="tf-choice">
						<legend class="tf-strong"><?php esc_html_e( 'What may it do?', 'terra-firma' ); ?></legend>
						<label><input type="radio" name="scope" value="read" /> <span><strong><?php esc_html_e( 'Look only', 'terra-firma' ); ?></strong><span class="tf-muted tf-small"><?php esc_html_e( 'Reads your site, runs speed and SEO checks, suggests fixes. Changes nothing.', 'terra-firma' ); ?></span></span></label>
						<label><input type="radio" name="scope" value="write" checked /> <span><strong><?php esc_html_e( 'Help out', 'terra-firma' ); ?></strong> <span class="tf-pill is-approved"><?php esc_html_e( 'recommended', 'terra-firma' ); ?></span><span class="tf-muted tf-small"><?php esc_html_e( 'Also drafts and edits posts and proposes speed and SEO changes for you to approve.', 'terra-firma' ); ?></span></span></label>
						<label><input type="radio" name="scope" value="full" /> <span><strong><?php esc_html_e( 'Full control', 'terra-firma' ); ?></strong><span class="tf-muted tf-small"><?php esc_html_e( 'Everything an administrator can do, including users and plugins.', 'terra-firma' ); ?></span></span></label>
					</fieldset>
					<label class="tf-small"><?php esc_html_e( 'Key stops working after', 'terra-firma' ); ?> <select class="tf-input" name="expires_in"><option value="0"><?php esc_html_e( 'Never', 'terra-firma' ); ?></option><option value="30"><?php esc_html_e( '30 days', 'terra-firma' ); ?></option><option value="90"><?php esc_html_e( '90 days', 'terra-firma' ); ?></option><option value="365"><?php esc_html_e( '1 year', 'terra-firma' ); ?></option></select></label>
					<p class="tf-muted tf-small" style="margin:0"><?php esc_html_e( 'Full control keys ask you first before high-impact actions (new users, plugins, security settings, deleting). You can change that, add an expiry date or lock a key to fixed IPs later.', 'terra-firma' ); ?></p>
					<?php if ( $a['url'] ) : ?>
						<p class="tf-muted tf-small" style="margin:0"><?php echo esc_html( sprintf( /* translators: %s: app */ __( '%s can’t send a separate password, so the key will be part of the address you paste. Keep that address private.', 'terra-firma' ), $a['name'] ) ); ?></p>
					<?php endif; ?>
					<?php if ( ! TF_Settings::is_enabled( 'mcp_server' ) ) : ?>
						<input type="hidden" name="enable" value="1" />
						<p class="tf-muted tf-small" style="margin:0"><?php esc_html_e( 'This also switches on the AI connection for your site.', 'terra-firma' ); ?></p>
					<?php endif; ?>
					<div><button type="submit" class="tf-btn tf-btn-primary"><?php esc_html_e( 'Create my key', 'terra-firma' ); ?> →</button></div>
				</form>

			<?php elseif ( 3 === $at ) : ?>
				<?php $a = $apps[ $app_id ]; ?>
				<div class="tf-onboard-app"><?php echo $this->app_mark( $app_id, $a ); // phpcs:ignore WordPress.Security.EscapeOutput ?><strong><?php echo esc_html( sprintf( /* translators: %s: app */ __( 'Add your site to %s', 'terra-firma' ), $a['name'] ) ); ?></strong></div>
				<p class="tf-warn-note"><?php esc_html_e( 'Your key is filled in below. It’s only shown on this screen, so finish these steps before you leave the page.', 'terra-firma' ); ?></p>
				<ol class="tf-howto">
					<?php foreach ( $this->app_steps( $app_id, $new['key'], ! empty( $new['url_ok'] ) ) as $s ) : ?>
						<li><div><?php echo wp_kses( $s[0], array( 'strong' => array(), 'code' => array() ) ); ?></div><?php echo $s[1]; // phpcs:ignore WordPress.Security.EscapeOutput -- built by copy_field(). ?></li>
					<?php endforeach; ?>
				</ol>
				<?php $this->hello( $app_id, $new['id'] ); ?>

			<?php else : ?>
				<?php $a = $apps[ $app_id ]; ?>
				<div class="tf-onboard-app"><?php echo $this->app_mark( $app_id, $a ); // phpcs:ignore WordPress.Security.EscapeOutput ?><strong><?php echo esc_html( $a['name'] ); ?></strong></div>
				<p class="tf-muted tf-small" style="margin:0 0 4px"><?php esc_html_e( 'For safety, the key isn’t shown again. If you didn’t finish pasting it, click Start over to make a new one.', 'terra-firma' ); ?></p>
				<?php $this->hello( $app_id, $kid ); ?>
			<?php endif; ?>
		</section>

		<?php if ( $keys ) : ?>
		<section class="tf-panel tf-flush">
			<h2 class="tf-h3" style="margin:0;padding:18px 24px 8px"><?php esc_html_e( 'Connected apps', 'terra-firma' ); ?></h2>
			<?php $this->keys_table( $keys ); ?>
		</section>
		<?php endif; ?>

		<details class="tf-panel tf-advanced">
			<summary class="tf-strong"><?php esc_html_e( 'Advanced: site address, custom keys', 'terra-firma' ); ?></summary>
			<p class="tf-strong" style="margin:16px 0 6px"><?php esc_html_e( 'Your site’s MCP address', 'terra-firma' ); ?></p>
			<?php echo $this->copy_field( 'tf-ep', TF_MCP::endpoint() ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<p class="tf-muted tf-small"><?php esc_html_e( 'Streamable HTTP transport. Apps sign in with a key sent as a Bearer token.', 'terra-firma' ); ?></p>
			<?php $this->manual_key_form(); ?>
		</details>
		</div>
		<?php $this->copy_script(); ?>
		<?php
	}

	/** Step 4: a first thing to ask, and a live check that the app has reached the site. */
	private function hello( $app_id, $kid ) {
		$apps = $this->apps();
		$name = $apps[ $app_id ]['name'];
		$keys = TF_MCP::keys();
		$used = ! empty( $keys[ $kid ]['used'] ) ? (int) $keys[ $kid ]['used'] : 0;
		$try  = __( 'How fast is my site, and what would make it faster?', 'terra-firma' );
		?>
		<div class="tf-hello">
			<p class="tf-strong" style="margin:0 0 6px"><?php esc_html_e( 'Last step: say hello', 'terra-firma' ); ?></p>
			<p style="margin:0 0 8px"><?php echo esc_html( sprintf( /* translators: %s: app */ __( 'Start a new chat in %s and ask:', 'terra-firma' ), $name ) ); ?></p>
			<?php echo $this->copy_field( 'tf-c-try', $try ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<div class="tf-live <?php echo $used ? 'is-ok' : ''; ?>" data-kid="<?php echo esc_attr( $kid ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'tf_mcp_status' ) ); ?>">
				<span class="tf-live-dot"></span>
				<span class="tf-live-text"><?php echo $used ? esc_html( sprintf( /* translators: 1: app 2: time */ __( 'Connected! %1$s last reached your site %2$s ago.', 'terra-firma' ), $name, human_time_diff( $used ) ) ) : esc_html( sprintf( /* translators: %s: app */ __( 'Waiting for %s to reach your site…', 'terra-firma' ), $name ) ); ?></span>
			</div>
			<div class="tf-hello-next" <?php echo $used ? '' : 'hidden'; ?>>
				<p class="tf-muted tf-small" style="margin:10px 0 6px"><?php esc_html_e( 'You’re set. Its suggestions show up here for your approval:', 'terra-firma' ); ?></p>
				<a class="tf-btn tf-btn-primary" href="<?php echo esc_url( $this->url( array( 'tab' => 'performance' ) ) ); ?>"><?php esc_html_e( 'Go to Performance', 'terra-firma' ); ?></a>
				<a class="tf-btn" href="<?php echo esc_url( $this->url( array( 'tab' => 'seo' ) ) ); ?>"><?php esc_html_e( 'Go to SEO', 'terra-firma' ); ?></a>
			</div>
			<details class="tf-small tf-trouble">
				<summary><?php esc_html_e( 'Not connecting?', 'terra-firma' ); ?></summary>
				<ul>
					<li><?php esc_html_e( 'Your site has to be reachable from the internet. Sites on localhost or behind a password (staging with basic auth) can only be reached by apps on the same computer, such as Claude Code, Cursor or VS Code.', 'terra-firma' ); ?></li>
					<li><?php esc_html_e( 'Some security plugins and hosts block the WordPress REST API or strip the Authorization header. Allow /wp-json/terra-firma/ or use the address-with-key option.', 'terra-firma' ); ?></li>
					<li><?php esc_html_e( 'Copied only part of the key? Click Start over and make a new one; the old one can be switched off under Connected apps.', 'terra-firma' ); ?></li>
				</ul>
			</details>
		</div>
		<script>
		jQuery( function ( $ ) {
			var $l = $( '.tf-live' ); if ( ! $l.length || $l.hasClass( 'is-ok' ) ) { return; }
			var n = 0, t = setInterval( function () {
				if ( ++n > 200 ) { clearInterval( t ); return; }
				$.post( ajaxurl, { action: 'tf_mcp_key_status', id: $l.data( 'kid' ), _wpnonce: $l.data( 'nonce' ) }, function ( r ) {
					if ( r && r.success && r.data.used ) {
						clearInterval( t ); $l.addClass( 'is-ok' );
						$l.find( '.tf-live-text' ).text( <?php echo wp_json_encode( sprintf( /* translators: %s: app */ __( 'Connected! %s just reached your site.', 'terra-firma' ), $name ) ); ?> );
						$( '.tf-hello-next' ).prop( 'hidden', false );
						$( '.tf-steps li' ).removeClass( 'is-active' ).addClass( 'is-done' ).find( '.tf-step-n' ).text( '✓' );
					}
				} );
			}, 3000 );
		} );
		</script>
		<?php
	}

	public function key_status() {
		check_ajax_referer( 'tf_mcp_status' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error();
		}
		$id   = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
		$keys = TF_MCP::keys();
		wp_send_json_success( array( 'used' => isset( $keys[ $id ] ) ? (int) $keys[ $id ]['used'] : 0 ) );
	}

	private function keys_table( $keys ) {
		$scopes = array( 'read' => __( 'Look only', 'terra-firma' ), 'write' => __( 'Help out', 'terra-firma' ), 'full' => __( 'Full control', 'terra-firma' ) );
		?>
		<table class="tf-table"><thead><tr><th><?php esc_html_e( 'Name', 'terra-firma' ); ?></th><th><?php esc_html_e( 'Access', 'terra-firma' ); ?></th><th><?php esc_html_e( 'Acts as', 'terra-firma' ); ?></th><th><?php esc_html_e( 'Last used', 'terra-firma' ); ?></th><th><?php esc_html_e( 'Limits', 'terra-firma' ); ?></th><th></th></tr></thead><tbody>
			<?php foreach ( $keys as $id => $k ) : ?>
				<?php $u = get_userdata( (int) $k['user'] ); ?>
				<tr>
					<td><strong><?php echo esc_html( $k['name'] ); ?></strong> <code class="tf-muted tf-small">tfk_<?php echo esc_html( $id ); ?>_…</code><?php echo ! empty( $k['url_ok'] ) ? ' <span class="tf-pill is-medium">' . esc_html__( 'key in address', 'terra-firma' ) . '</span>' : ''; ?></td>
					<td><?php echo esc_html( $scopes[ $k['scope'] ] ?? $k['scope'] ); ?></td>
					<td><?php echo esc_html( $u ? $u->display_name : '—' ); ?></td>
					<td class="tf-muted"><?php echo $k['used'] ? esc_html( sprintf( /* translators: 1: time 2: IP */ __( '%1$s ago · %2$s', 'terra-firma' ), human_time_diff( (int) $k['used'] ), $k['ip'] ) ) : esc_html__( 'Never', 'terra-firma' ); ?></td>
					<td class="tf-small">
						<?php
						$bits = array();
						if ( ! empty( $k['expires'] ) ) {
							$bits[] = time() > (int) $k['expires'] ? '<span class="tf-perf-poor">' . esc_html__( 'expired', 'terra-firma' ) . '</span>' : esc_html( sprintf( /* translators: %s: date */ __( 'until %s', 'terra-firma' ), wp_date( get_option( 'date_format' ), (int) $k['expires'] ) ) );
						}
						if ( ! empty( $k['ips'] ) ) {
							$bits[] = esc_html( sprintf( /* translators: %s: IPs */ __( 'only from %s', 'terra-firma' ), implode( ', ', $k['ips'] ) ) );
						}
						if ( ! empty( $k['approve'] ) ) {
							$bits[] = esc_html__( 'asks first', 'terra-firma' );
						}
						echo $bits ? implode( ' · ', $bits ) : '<span class="tf-muted">' . esc_html__( 'no limits', 'terra-firma' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput
						?>
						<details><summary style="cursor:pointer" class="tf-muted"><?php esc_html_e( 'edit limits', 'terra-firma' ); ?></summary>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="tf-stack" style="gap:6px;margin-top:6px">
								<input type="hidden" name="action" value="tf_mcp_key" /><input type="hidden" name="do" value="limits" /><input type="hidden" name="id" value="<?php echo esc_attr( $id ); ?>" />
								<?php wp_nonce_field( 'tf_mcp_key' ); ?>
								<label><?php esc_html_e( 'Stops working on', 'terra-firma' ); ?> <input type="date" class="tf-input" name="expires" value="<?php echo ! empty( $k['expires'] ) ? esc_attr( wp_date( 'Y-m-d', (int) $k['expires'] ) ) : ''; ?>" /> <span class="tf-muted"><?php esc_html_e( '(blank = never)', 'terra-firma' ); ?></span></label>
								<label><?php esc_html_e( 'Only from these IPs / ranges', 'terra-firma' ); ?><br><input class="tf-input" name="ips" value="<?php echo esc_attr( implode( ', ', (array) ( $k['ips'] ?? array() ) ) ); ?>" placeholder="<?php echo esc_attr( $k['ip'] ? $k['ip'] : '203.0.113.7, 198.51.100.0/24' ); ?>" style="width:100%" /></label>
								<?php if ( ! empty( $k['seen'] ) ) : ?><span class="tf-muted"><?php echo esc_html( sprintf( /* translators: %s: IPs */ __( 'Used from: %s', 'terra-firma' ), implode( ', ', array_slice( (array) $k['seen'], -5 ) ) ) ); ?></span><?php endif; ?>
								<label><input type="checkbox" name="approve" value="1" <?php checked( ! empty( $k['approve'] ) ); ?> /> <?php esc_html_e( 'Ask me first before high-impact actions', 'terra-firma' ); ?></label>
								<div><button type="submit" class="tf-btn tf-btn-xs"><?php esc_html_e( 'Save limits', 'terra-firma' ); ?></button></div>
							</form>
						</details>
					</td>
					<td class="tf-right"><a class="tf-btn tf-btn-xs" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=tf_mcp_key&do=revoke&id=' . $id ), 'tf_mcp_key' ) ); ?>" onclick="return confirm(<?php echo esc_attr( wp_json_encode( __( 'Disconnect this app? It stops working immediately.', 'terra-firma' ) ) ); ?>)"><?php esc_html_e( 'Disconnect', 'terra-firma' ); ?></a></td>
				</tr>
			<?php endforeach; ?>
		</tbody></table>
		<?php
	}

	private function manual_key_form() {
		$uid    = get_current_user_id();
		$scopes = array( 'read' => __( 'Look only', 'terra-firma' ), 'write' => __( 'Help out', 'terra-firma' ), 'full' => __( 'Full control', 'terra-firma' ) );
		?>
		<p class="tf-strong" style="margin:16px 0 6px"><?php esc_html_e( 'Create a custom key', 'terra-firma' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="tf-stack" style="gap:10px">
			<input type="hidden" name="action" value="tf_mcp_key" /><input type="hidden" name="do" value="create" /><input type="hidden" name="app" value="other" />
			<?php wp_nonce_field( 'tf_mcp_key' ); ?>
			<div class="tf-row">
				<input class="tf-input" name="name" required placeholder="<?php esc_attr_e( 'Name, e.g. Agent on my server', 'terra-firma' ); ?>" style="flex:2;min-width:220px" />
				<select class="tf-input" name="scope" style="flex:1;min-width:140px">
					<?php foreach ( $scopes as $k => $l ) : ?>
						<option value="<?php echo esc_attr( $k ); ?>" <?php selected( 'write', $k ); ?>><?php echo esc_html( $l ); ?></option>
					<?php endforeach; ?>
				</select>
				<select class="tf-input" name="user" style="flex:1;min-width:160px" title="<?php esc_attr_e( 'Act as', 'terra-firma' ); ?>">
					<?php foreach ( get_users( array( 'role__in' => array( 'administrator', 'editor', 'author', 'shop_manager' ), 'number' => 100 ) ) as $u ) : ?>
						<option value="<?php echo (int) $u->ID; ?>" <?php selected( $uid, $u->ID ); ?>><?php echo esc_html( sprintf( /* translators: 1: name 2: role */ __( 'Act as %1$s (%2$s)', 'terra-firma' ), $u->display_name, implode( ', ', $u->roles ) ) ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<label class="tf-small"><?php esc_html_e( 'Key stops working after', 'terra-firma' ); ?> <select class="tf-input" name="expires_in"><option value="0"><?php esc_html_e( 'Never', 'terra-firma' ); ?></option><option value="30"><?php esc_html_e( '30 days', 'terra-firma' ); ?></option><option value="90"><?php esc_html_e( '90 days', 'terra-firma' ); ?></option><option value="365"><?php esc_html_e( '1 year', 'terra-firma' ); ?></option></select></label>
			<label class="tf-small"><input type="checkbox" name="url_ok" value="1" /> <?php esc_html_e( 'Allow this key in the address (for apps that can’t send headers). Anyone who sees the address can use it.', 'terra-firma' ); ?></label>
			<div><button type="submit" class="tf-btn"><?php esc_html_e( 'Create key', 'terra-firma' ); ?></button></div>
		</form>
		<?php
	}

	private function copy_script() {
		?>
		<script>
		jQuery( function ( $ ) {
			$( '[data-copy]' ).on( 'click', function () {
				var $b = $( this ); navigator.clipboard && navigator.clipboard.writeText( $( $b.data( 'copy' ) ).text() ).then( function () { $b.text( <?php echo wp_json_encode( __( 'Copied', 'terra-firma' ) ); ?> ); } );
			} );
		} );
		</script>
		<?php
	}

	private function view_tools() {
		$groups = TF_MCP_Tools::groups();
		$on     = (array) TF_Settings::get_value( 'mcp_server', 'groups', array_keys( $groups ) );
		$by     = array();
		foreach ( TF_MCP_Tools::all() as $name => $t ) {
			$by[ $t['group'] ][ $name ] = $t;
		}
		$modes = array( 'read' => array( __( 'read', 'terra-firma' ), 'is-approved' ), 'write' => array( __( 'write', 'terra-firma' ), 'is-medium' ), 'destructive' => array( __( 'deletes', 'terra-firma' ), 'is-high' ) );
		?>
		<p class="tf-muted"><?php echo esc_html( sprintf( /* translators: %d: count */ __( '%d tools. Choose which groups AI apps can use in the module settings.', 'terra-firma' ), count( TF_MCP_Tools::all() ) ) ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=terra-firma-modules#module-mcp_server' ) ); ?>"><?php esc_html_e( 'Settings', 'terra-firma' ); ?></a></p>
		<?php foreach ( $groups as $g => $label ) : ?>
			<?php if ( empty( $by[ $g ] ) ) { continue; } ?>
			<section class="tf-panel">
				<div class="tf-row" style="justify-content:space-between"><h2 class="tf-h3" style="margin:0"><?php echo esc_html( $label ); ?></h2><span class="tf-pill <?php echo in_array( $g, $on, true ) ? 'is-approved' : ''; ?>"><?php echo in_array( $g, $on, true ) ? esc_html__( 'allowed', 'terra-firma' ) : esc_html__( 'off', 'terra-firma' ); ?></span></div>
				<?php foreach ( $by[ $g ] as $name => $t ) : ?>
					<div class="tf-check" style="align-items:flex-start"><code style="min-width:190px"><?php echo esc_html( $name ); ?></code><div class="tf-grow tf-small"><strong><?php echo esc_html( $t['title'] ); ?></strong> <span class="tf-pill <?php echo esc_attr( $modes[ $t['mode'] ][1] ); ?>"><?php echo esc_html( $modes[ $t['mode'] ][0] ); ?></span><div class="tf-muted"><?php echo esc_html( $t['description'] ); ?></div></div></div>
				<?php endforeach; ?>
			</section>
		<?php endforeach; ?>
		<?php
	}

	private function view_activity() {
		$log = TF_MCP::read_log();
		?>
		<section class="tf-panel tf-flush">
			<?php if ( ! $log ) : ?>
				<p class="tf-muted tf-pad" style="margin:0"><?php esc_html_e( 'No AI activity yet.', 'terra-firma' ); ?></p>
			<?php else : ?>
				<div class="tf-scroll"><table class="tf-table"><thead><tr><th><?php esc_html_e( 'When', 'terra-firma' ); ?></th><th><?php esc_html_e( 'Key', 'terra-firma' ); ?></th><th><?php esc_html_e( 'Tool', 'terra-firma' ); ?></th><th><?php esc_html_e( 'Details', 'terra-firma' ); ?></th><th></th></tr></thead><tbody>
					<?php foreach ( $log as $r ) : ?>
						<tr>
							<td class="tf-nowrap tf-muted"><?php echo esc_html( human_time_diff( (int) $r['t'] ) ); ?></td>
							<td class="tf-small"><?php echo esc_html( $r['key'] ); ?></td>
							<td><code><?php echo esc_html( $r['tool'] ); ?></code></td>
							<td class="tf-small" style="max-width:460px;word-break:break-word"><?php echo esc_html( $r['args'] ? wp_json_encode( $r['args'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) : '' ); ?><?php echo $r['error'] ? '<div class="tf-perf-poor">' . esc_html( $r['error'] ) . '</div>' : ''; ?></td>
							<td class="tf-nowrap"><span class="tf-pill <?php echo $r['ok'] ? 'is-approved' : 'is-high'; ?>"><?php echo $r['ok'] ? 'OK' : esc_html__( 'Error', 'terra-firma' ); ?></span> <span class="tf-muted tf-small"><?php echo (int) $r['ms']; ?> ms</span></td>
						</tr>
					<?php endforeach; ?>
				</tbody></table></div>
			<?php endif; ?>
		</section>
		<?php
	}

	public function key_action() {
		check_admin_referer( 'tf_mcp_key' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification
		$req = array_merge( $_GET, $_POST );
		if ( 'create' === ( $req['do'] ?? '' ) ) {
			$user = get_userdata( (int) ( $req['user'] ?? 0 ) );
			$user = $user ? $user : wp_get_current_user();
			$url  = ! empty( $req['url_ok'] );
			$app  = sanitize_key( $req['app'] ?? 'other' );
			$days = (int) ( $req['expires_in'] ?? 0 );
			$key  = TF_MCP::create_key( sanitize_text_field( wp_unslash( $req['name'] ?? 'AI app' ) ), $user->ID, sanitize_key( $req['scope'] ?? 'write' ), $url, $days > 0 ? array( 'expires' => time() + $days * DAY_IN_SECONDS ) : array() );
			$kid  = substr( $key, 4, 8 );
			set_transient( 'tf_mcp_new_' . get_current_user_id(), array( 'key' => $key, 'id' => $kid, 'url_ok' => $url, 'app' => $app ), 10 * MINUTE_IN_SECONDS );
			if ( ! empty( $req['enable'] ) && ! TF_Settings::is_enabled( 'mcp_server' ) ) {
				TF_Settings::save_module( 'mcp_server', null, true );
			}
			// phpcs:enable
			wp_safe_redirect( $this->url( array( 'tab' => 'connect', 'app' => $app, 'kid' => $kid ) ) );
			exit;
		} elseif ( 'limits' === ( $req['do'] ?? '' ) ) {
			$date = sanitize_text_field( wp_unslash( $req['expires'] ?? '' ) );
			$exp  = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ? (int) strtotime( $date . ' 23:59:59 ' . wp_timezone_string() ) : 0;
			TF_MCP::set_limits( sanitize_key( $req['id'] ?? '' ), $exp, sanitize_text_field( wp_unslash( $req['ips'] ?? '' ) ), ! empty( $req['approve'] ) );
		} elseif ( 'revoke' === ( $req['do'] ?? '' ) ) {
			TF_MCP::revoke_key( sanitize_key( $req['id'] ?? '' ) );
		}
		// phpcs:enable
		wp_safe_redirect( $this->url( array( 'tab' => 'connect' ) ) );
		exit;
	}
}

<?php
/**
 * Terra Firma → Security: overview, firewall, scanner, live traffic.
 */

defined( 'ABSPATH' ) || exit;

class TF_Sec_Admin {

	const PAGE = 'terra-firma-security';

	private $hook = '';

	public static function active() {
		foreach ( array( 'firewall', 'malware_scanner', 'file_watch', 'security_alerts', 'security_headers' ) as $id ) {
			if ( TF_Settings::is_enabled( $id ) ) {
				return true;
			}
		}
		return false;
	}

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ), 22 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_tf_sec', array( $this, 'action' ) );
		add_action( 'wp_ajax_tf_sec_scan', array( $this, 'ajax_scan' ) );
		add_action( 'wp_ajax_tf_sec_view', array( $this, 'ajax_view' ) );
		add_action( 'wp_ajax_tf_sec_traffic', array( $this, 'ajax_traffic' ) );
	}

	public function menu() {
		if ( ! self::active() ) {
			return;
		}
		$n          = 0;
		foreach ( TF_Scanner::open_issues() as $i ) {
			$n += empty( $i['fixed'] ) && in_array( $i['sev'], array( 'critical', 'high' ), true ) ? 1 : 0;
		}
		$label      = __( 'Security', 'terra-firma' ) . ( $n ? ' <span class="awaiting-mod">' . (int) $n . '</span>' : '' );
		$this->hook = add_submenu_page( 'terra-firma', __( 'Security ‹ Terra Firma', 'terra-firma' ), $label, 'manage_options', self::PAGE, array( $this, 'render' ) );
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

	private function tabs() {
		$t = array( 'overview' => __( 'Overview', 'terra-firma' ) );
		if ( TF_Settings::is_enabled( 'firewall' ) ) {
			$t['firewall'] = __( 'Firewall', 'terra-firma' );
		}
		if ( TF_Settings::is_enabled( 'malware_scanner' ) ) {
			$t['scan'] = __( 'Scan', 'terra-firma' );
		}
		if ( TF_Settings::is_enabled( 'file_watch' ) ) {
			$t['files'] = __( 'Files', 'terra-firma' );
		}
		if ( TF_Settings::is_enabled( 'security_headers' ) ) {
			$t['csp'] = __( 'Content policy', 'terra-firma' );
		}
		if ( TF_Settings::is_enabled( 'firewall' ) && TF_Settings::get_value( 'firewall', 'traffic', false ) ) {
			$t['traffic'] = __( 'Live traffic', 'terra-firma' );
		}
		return $t;
	}

	private function url( $args = array() ) {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . self::PAGE ) );
	}

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview';
		$tabs = $this->tabs();
		$tab  = isset( $tabs[ $tab ] ) ? $tab : 'overview';
		$admin = TF_Admin::$instance;
		if ( $admin ) {
			$admin->shell_start( self::PAGE );
		}
		echo '<nav class="tf-seo-subnav" aria-label="' . esc_attr__( 'Security sections', 'terra-firma' ) . '">';
		foreach ( $tabs as $k => $label ) {
			printf( '<a class="tf-chip%1$s" href="%2$s" style="display:inline-flex;align-items:center;text-decoration:none"%3$s>%4$s</a>', $k === $tab ? ' is-active' : '', esc_url( $this->url( array( 'tab' => $k ) ) ), $k === $tab ? ' aria-current="page"' : '', esc_html( $label ) );
		}
		echo '</nav>';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$msg = isset( $_GET['tf_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['tf_msg'] ) ) : '';
		if ( $msg ) {
			echo '<div class="notice notice-info is-dismissible tf-keep"><p>' . esc_html( $msg ) . '</p></div>';
		}
		$this->{ 'view_' . $tab }();
		if ( $admin ) {
			$admin->shell_end();
		}
	}

	private function action_url( $do, $args = array() ) {
		return wp_nonce_url( add_query_arg( array_merge( array( 'action' => 'tf_sec', 'do' => $do ), $args ), admin_url( 'admin-post.php' ) ), 'tf_sec' );
	}

	private function sev_pill( $sev ) {
		$map = array( 'critical' => 'is-high', 'high' => 'is-high', 'warning' => 'is-medium', 'medium' => 'is-medium', 'low' => 'is-low', 'info' => 'is-low' );
		return '<span class="tf-pill ' . esc_attr( $map[ $sev ] ?? 'is-low' ) . '">' . esc_html( ucfirst( $sev ) ) . '</span>';
	}

	/* ------------------------------------------------------------------ */
	/* Content Security Policy                                             */
	/* ------------------------------------------------------------------ */

	private function view_csp() {
		$mode   = (string) TF_Settings::get_value( 'security_headers', 'csp', 'off' );
		$seen   = TF_CSP::seen();
		$own    = trim( (string) TF_Settings::get_value( 'security_headers', 'csp_policy', '' ) );
		$labels = array( 'off' => __( 'Off', 'terra-firma' ), 'report' => __( 'Learning (blocks nothing)', 'terra-firma' ), 'enforce' => __( 'Enforced', 'terra-firma' ) );
		$first  = $seen ? min( wp_list_pluck( $seen, 'first' ) ) : 0;
		$recent = 0;
		foreach ( $seen as $v ) {
			$recent = max( $recent, (int) ( $v['last'] ?? 0 ) );
		}
		uasort( $seen, function ( $a, $b ) { return $b['n'] <=> $a['n']; } );
		?>
		<div class="tf-card">
			<h2><?php esc_html_e( 'Content Security Policy', 'terra-firma' ); ?></h2>
			<p class="tf-muted"><?php esc_html_e( 'A content policy tells browsers which sites your pages may load scripts, styles, fonts and frames from. If someone sneaks a script into a post or plugin, the browser refuses to run it or send data to the attacker. Because a wrong policy can break things, it starts in learning mode: it blocks nothing and just records what your site really uses.', 'terra-firma' ); ?></p>
			<p><strong><?php esc_html_e( 'Mode:', 'terra-firma' ); ?></strong> <?php echo esc_html( $labels[ $mode ] ?? $mode ); ?>
				<?php if ( $first ) : ?>
					<span class="tf-muted"> · <?php echo esc_html( sprintf( /* translators: 1: count 2: time 3: time */ __( '%1$d sources seen since %2$s ago, newest %3$s ago', 'terra-firma' ), count( $seen ), human_time_diff( $first ), human_time_diff( $recent ) ) ); ?></span>
				<?php endif; ?>
			</p>
			<p class="tf-row" style="gap:8px;flex-wrap:wrap">
				<?php if ( 'off' === $mode ) : ?>
					<a class="tf-btn tf-btn-primary" href="<?php echo esc_url( $this->action_url( 'csp_mode', array( 'mode' => 'report' ) ) ); ?>"><?php esc_html_e( 'Start learning', 'terra-firma' ); ?></a>
				<?php else : ?>
					<a class="tf-btn" href="<?php echo esc_url( $this->action_url( 'csp_build' ) ); ?>"><?php esc_html_e( 'Build policy from what was seen', 'terra-firma' ); ?></a>
					<?php if ( 'report' === $mode && $own ) : ?>
						<a class="tf-btn tf-btn-primary" href="<?php echo esc_url( $this->action_url( 'csp_mode', array( 'mode' => 'enforce' ) ) ); ?>" onclick="return confirm(<?php echo esc_attr( wp_json_encode( __( 'Enforce the policy? Anything it doesn’t list will be blocked for visitors. Check the site afterwards (forms, maps, videos, chat, analytics, checkout); switch back to learning if something breaks.', 'terra-firma' ) ) ); ?>)"><?php esc_html_e( 'Enforce it', 'terra-firma' ); ?></a>
					<?php elseif ( 'enforce' === $mode ) : ?>
						<a class="tf-btn" href="<?php echo esc_url( $this->action_url( 'csp_mode', array( 'mode' => 'report' ) ) ); ?>"><?php esc_html_e( 'Back to learning', 'terra-firma' ); ?></a>
					<?php endif; ?>
					<a class="tf-btn" href="<?php echo esc_url( $this->action_url( 'csp_clear' ) ); ?>"><?php esc_html_e( 'Clear reports', 'terra-firma' ); ?></a>
					<a class="tf-btn" href="<?php echo esc_url( $this->action_url( 'csp_mode', array( 'mode' => 'off' ) ) ); ?>"><?php esc_html_e( 'Turn off', 'terra-firma' ); ?></a>
				<?php endif; ?>
			</p>
			<?php if ( 'report' === $mode && ( ! $first || $first > time() - 7 * DAY_IN_SECONDS ) ) : ?>
				<p class="tf-muted tf-small"><?php esc_html_e( 'Tip: leave it learning for a week or two and click through the important pages yourself – forms, checkout, pages with maps, videos or chat – so every source shows up before you build.', 'terra-firma' ); ?></p>
			<?php endif; ?>
		</div>

		<div class="tf-card">
			<h2><?php echo $own ? esc_html__( 'Your policy', 'terra-firma' ) : esc_html__( 'Learning policy (strict, nothing blocked)', 'terra-firma' ); ?></h2>
			<pre class="tf-code tf-small" style="white-space:pre-wrap"><?php echo esc_html( str_replace( '; ', ";\n", TF_CSP::policy() ) ); ?></pre>
			<p class="tf-muted tf-small"><?php echo wp_kses( sprintf( /* translators: %s: link */ __( 'You can edit it by hand in the %s settings.', 'terra-firma' ), '<a href="' . esc_url( admin_url( 'admin.php?page=terra-firma-modules#module-security_headers' ) ) . '">' . esc_html__( 'Security Headers', 'terra-firma' ) . '</a>' ), array( 'a' => array( 'href' => array() ) ) ); ?></p>
		</div>

		<?php if ( $seen ) : ?>
		<div class="tf-card">
			<h2><?php esc_html_e( 'What browsers reported', 'terra-firma' ); ?></h2>
			<p class="tf-muted tf-small"><?php esc_html_e( 'Each line is a source your pages used that the current policy doesn’t list. Building the policy allows all of them – remove any you don’t recognise from the policy afterwards.', 'terra-firma' ); ?></p>
			<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Kind', 'terra-firma' ); ?></th><th><?php esc_html_e( 'Source', 'terra-firma' ); ?></th><th><?php esc_html_e( 'Reports', 'terra-firma' ); ?></th><th><?php esc_html_e( 'Last', 'terra-firma' ); ?></th></tr></thead><tbody>
			<?php foreach ( array_slice( $seen, 0, 200, true ) as $k => $v ) : ?>
				<?php list( $dir, $src ) = explode( ' ', $k, 2 ); ?>
				<tr><td><code><?php echo esc_html( $dir ); ?></code></td><td><code><?php echo esc_html( $src ); ?></code></td><td><?php echo (int) $v['n']; ?></td><td><?php echo esc_html( sprintf( /* translators: %s: time */ __( '%s ago', 'terra-firma' ), human_time_diff( (int) ( $v['last'] ?? $v['first'] ) ) ) ); ?></td></tr>
			<?php endforeach; ?>
			</tbody></table>
		</div>
		<?php endif; ?>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Files                                                               */
	/* ------------------------------------------------------------------ */

	private function view_files() {
		$st      = TF_File_Watch::state();
		$changes = array_reverse( TF_File_Watch::changes() );
		$test    = get_option( 'tf_fw_selftest', array() );
		$base    = TF_File_Watch::base();
		?>
		<div class="tf-head-row">
			<p class="tf-muted">
				<?php
				if ( $st['last'] ) {
					/* translators: 1: time 2: files 3: seconds */
					echo esc_html( sprintf( __( 'Last checked %1$s ago: %2$s code files in %3$s seconds.', 'terra-firma' ), human_time_diff( (int) $st['last'] ), number_format_i18n( (int) $st['files'] ), $st['took'] ) );
					if ( $st['partial'] ) {
						echo ' ' . esc_html__( 'The check ran out of time before finishing, so nothing was compared. It will try again.', 'terra-firma' );
					}
				} else {
					esc_html_e( 'Not checked yet. The first check records how your files look now; later checks report anything new or changed.', 'terra-firma' );
				}
				?>
			</p>
			<a class="tf-btn tf-btn-primary" href="<?php echo esc_url( $this->action_url( 'fw_check' ) ); ?>"><?php esc_html_e( 'Check now', 'terra-firma' ); ?></a>
		</div>

		<div class="tf-card">
			<h2><?php esc_html_e( 'Changes to review', 'terra-firma' ); ?></h2>
			<?php if ( ! $changes ) : ?>
				<p class="tf-muted"><?php echo $base ? esc_html__( '✓ No code files have been added or changed outside an update.', 'terra-firma' ) : esc_html__( 'Nothing to compare with yet.', 'terra-firma' ); ?></p>
			<?php else : ?>
				<p><?php esc_html_e( 'These files appeared or changed without a WordPress update. If you or your developer did this, accept them. If not, run a security scan and look at the files – anything new in uploads is almost always malicious.', 'terra-firma' ); ?></p>
				<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Severity', 'terra-firma' ); ?></th><th><?php esc_html_e( 'What', 'terra-firma' ); ?></th><th><?php esc_html_e( 'File', 'terra-firma' ); ?></th><th><?php esc_html_e( 'Noticed', 'terra-firma' ); ?></th></tr></thead><tbody>
				<?php foreach ( array_slice( $changes, 0, 200 ) as $c ) : ?>
					<tr><td><?php echo $this->sev_pill( 'warning' === $c['sev'] ? 'medium' : $c['sev'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td><td><?php echo esc_html( TF_File_Watch::verb( $c['what'] ) ); ?></td><td><code><?php echo esc_html( $c['rel'] ); ?></code></td><td><?php echo esc_html( sprintf( /* translators: %s: time */ __( '%s ago', 'terra-firma' ), human_time_diff( (int) $c['time'] ) ) ); ?></td></tr>
				<?php endforeach; ?>
				</tbody></table>
				<p style="margin-top:12px">
					<a class="tf-btn" href="<?php echo esc_url( $this->action_url( 'fw_accept' ) ); ?>" onclick="return confirm(<?php echo esc_attr( wp_json_encode( __( 'Record the files as they are now as normal? Only do this if you know where these changes came from.', 'terra-firma' ) ) ); ?>)"><?php esc_html_e( 'These changes are mine', 'terra-firma' ); ?></a>
					<?php if ( TF_Settings::is_enabled( 'malware_scanner' ) ) : ?>
						<a class="tf-btn" href="<?php echo esc_url( $this->url( array( 'tab' => 'scan' ) ) ); ?>"><?php esc_html_e( 'Run a security scan', 'terra-firma' ); ?></a>
					<?php endif; ?>
				</p>
			<?php endif; ?>
		</div>

		<div class="tf-card">
			<h2><?php esc_html_e( 'PHP in the uploads folder', 'terra-firma' ); ?></h2>
			<p class="tf-muted"><?php esc_html_e( 'Uploads should only ever hold media. Blocking PHP there means a sneaked-in file can’t be run, even if one gets through.', 'terra-firma' ); ?></p>
			<?php
			if ( $test ) {
				$icon = false === $test['ok'] ? '✗' : ( null === $test['ok'] ? '?' : '✓' );
				/* translators: 1: icon 2: result 3: time */
				echo '<p><strong>' . esc_html( sprintf( __( '%1$s %2$s', 'terra-firma' ), $icon, $test['detail'] ) ) . '</strong> <span class="tf-muted">' . esc_html( sprintf( /* translators: %s: time */ __( 'Tested %s ago.', 'terra-firma' ), human_time_diff( (int) $test['time'] ) ) ) . '</span></p>';
			}
			$srv = TF_File_Watch::server();
			if ( ( $test && false === $test['ok'] && 'nginx' === $srv ) || ( 'nginx' === $srv && ! $test ) ) {
				echo '<p>' . esc_html__( 'This server runs Nginx, which ignores .htaccess. Ask your host to add this line to the site’s Nginx configuration:', 'terra-firma' ) . '</p><pre class="tf-code" style="white-space:pre-wrap">' . esc_html( TF_File_Watch::nginx_rule() ) . '</pre>';
			} elseif ( $test && false === $test['ok'] && ! TF_Settings::get_value( 'file_watch', 'block_uploads', true ) ) {
				echo '<p>' . esc_html__( 'Turn on “Don’t let PHP run in the uploads folder” in the File Watch settings, then test again.', 'terra-firma' ) . '</p>';
			}
			?>
			<p><a class="tf-btn" href="<?php echo esc_url( $this->action_url( 'fw_test' ) ); ?>"><?php esc_html_e( 'Test it now', 'terra-firma' ); ?></a></p>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Overview                                                            */
	/* ------------------------------------------------------------------ */

	private function view_overview() {
		$fw    = TF_Settings::is_enabled( 'firewall' );
		$st    = $fw ? TF_Firewall::stats( 7 ) : null;
		$sum   = TF_Scanner::summary();
		$serious = $sum['counts']['critical'] + $sum['counts']['high'];
		$status = array( 'off' => __( 'Off', 'terra-firma' ), 'extended' => __( 'Extended', 'terra-firma' ), 'early' => __( 'On', 'terra-firma' ), 'starting' => __( 'Starting', 'terra-firma' ) );
		?>
		<div class="tf-grid-4">
			<section class="tf-panel tf-stat">
				<div class="tf-eyebrow"><?php esc_html_e( 'Firewall', 'terra-firma' ); ?></div>
				<div class="tf-big <?php echo $fw ? 'tf-perf-good' : 'tf-perf-poor'; ?>"><?php echo esc_html( $status[ TF_Firewall::status() ] ?? '' ); ?><?php echo $fw && 'learning' === TF_Settings::get_value( 'firewall', 'mode', 'protect' ) ? ' · ' . esc_html__( 'learning', 'terra-firma' ) : ''; ?></div>
				<div class="tf-muted tf-small"><?php echo 'extended' === TF_Firewall::status() ? esc_html__( 'Runs before WordPress loads.', 'terra-firma' ) : ( $fw ? esc_html__( 'Runs before regular plugins.', 'terra-firma' ) : esc_html__( 'Turn on Firewall in Modules → Security.', 'terra-firma' ) ); ?></div>
			</section>
			<section class="tf-panel tf-stat">
				<div class="tf-eyebrow"><?php esc_html_e( 'Attacks blocked (7 days)', 'terra-firma' ); ?></div>
				<div class="tf-big"><?php echo $st ? esc_html( number_format_i18n( $st['blocked'] ) ) : '—'; ?></div>
				<div class="tf-muted tf-small"><?php echo $st ? esc_html( sprintf( /* translators: %s: count */ __( '%s today', 'terra-firma' ), number_format_i18n( $st['today'] ) ) ) : ''; ?></div>
			</section>
			<section class="tf-panel tf-stat">
				<div class="tf-eyebrow"><?php esc_html_e( 'Serious issues', 'terra-firma' ); ?></div>
				<div class="tf-big <?php echo $serious ? 'tf-perf-poor' : ( $sum['last'] ? 'tf-perf-good' : '' ); ?>"><?php echo $sum['last'] ? (int) $serious : '—'; ?></div>
				<div class="tf-muted tf-small"><?php echo $sum['last'] ? esc_html( sprintf( /* translators: 1: medium 2: low */ __( '%1$d medium · %2$d low', 'terra-firma' ), $sum['counts']['medium'], $sum['counts']['low'] ) ) : esc_html__( 'No scan yet', 'terra-firma' ); ?></div>
			</section>
			<section class="tf-panel tf-stat">
				<div class="tf-eyebrow"><?php esc_html_e( 'Last scan', 'terra-firma' ); ?></div>
				<div class="tf-big" style="font-size:20px"><?php echo $sum['last'] ? esc_html( sprintf( /* translators: %s: time */ __( '%s ago', 'terra-firma' ), human_time_diff( $sum['last'] ) ) ) : '—'; ?></div>
				<div class="tf-muted tf-small"><?php echo $sum['last'] ? esc_html( sprintf( /* translators: %s: files */ __( '%s files checked', 'terra-firma' ), number_format_i18n( $sum['files'] ) ) ) : ''; ?></div>
			</section>
		</div>
		<section class="tf-panel">
			<h2 class="tf-h3"><?php esc_html_e( 'Protection checklist', 'terra-firma' ); ?></h2>
			<?php
			$checks = array(
				array( 'firewall', __( 'Firewall', 'terra-firma' ), __( 'Blocks attacks before they reach WordPress.', 'terra-firma' ) ),
				array( 'malware_scanner', __( 'Security Scanner', 'terra-firma' ), __( 'Finds malware, changed files and vulnerable plugins.', 'terra-firma' ) ),
				array( 'limit_login_attempts', __( 'Limit Login Attempts', 'terra-firma' ), __( 'Stops password guessing.', 'terra-firma' ) ),
				array( 'two_factor', __( 'Two-Factor Authentication', 'terra-firma' ), __( 'A code from a phone app on top of the password.', 'terra-firma' ) ),
				array( 'captcha', __( 'CAPTCHA', 'terra-firma' ), __( 'Keeps bots off login, registration and comment forms.', 'terra-firma' ) ),
				array( 'security_alerts', __( 'Security Alerts', 'terra-firma' ), __( 'Tells you when something important changes.', 'terra-firma' ) ),
				array( 'security_headers', __( 'Security Headers', 'terra-firma' ), __( 'Browser protections against clickjacking and sniffing.', 'terra-firma' ) ),
				array( 'block_user_enumeration', __( 'Block Username Discovery', 'terra-firma' ), __( 'Hides usernames from bots.', 'terra-firma' ) ),
			);
			foreach ( $checks as $c ) :
				$on = TF_Settings::is_enabled( $c[0] );
				?>
				<div class="tf-check">
					<span class="tf-dot <?php echo $on ? 'is-ok' : 'is-todo'; ?>" aria-hidden="true"><?php echo $on ? '✓' : '!'; ?></span>
					<div class="tf-grow"><div class="tf-strong"><?php echo esc_html( $c[1] ); ?></div><div class="tf-muted tf-small"><?php echo esc_html( $c[2] ); ?></div></div>
					<?php if ( $on ) : ?>
						<span class="tf-done"><?php esc_html_e( 'On', 'terra-firma' ); ?></span>
					<?php else : ?>
						<a class="tf-btn tf-btn-sm" href="<?php echo esc_url( admin_url( 'admin.php?page=terra-firma-modules#module-' . $c[0] ) ); ?>"><?php esc_html_e( 'Set up', 'terra-firma' ); ?></a>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		</section>
		<?php if ( $st && $st['by_rule'] ) : ?>
			<div class="tf-grid-2">
				<section class="tf-panel">
					<h2 class="tf-h3"><?php esc_html_e( 'What was blocked', 'terra-firma' ); ?></h2>
					<?php foreach ( array_slice( $st['by_rule'], 0, 8, true ) as $r => $n ) : ?>
						<div class="tf-check"><div class="tf-grow"><?php echo esc_html( $r ); ?></div><strong><?php echo esc_html( number_format_i18n( $n ) ); ?></strong></div>
					<?php endforeach; ?>
				</section>
				<section class="tf-panel">
					<h2 class="tf-h3"><?php esc_html_e( 'Top attacking IPs', 'terra-firma' ); ?></h2>
					<?php foreach ( array_slice( $st['by_ip'], 0, 8, true ) as $ip => $n ) : ?>
						<div class="tf-check"><code class="tf-grow"><?php echo esc_html( $ip ); ?></code><strong><?php echo esc_html( number_format_i18n( $n ) ); ?></strong> <a class="tf-btn tf-btn-xs" href="<?php echo esc_url( $this->action_url( 'block', array( 'ip' => $ip ) ) ); ?>"><?php esc_html_e( 'Block', 'terra-firma' ); ?></a></div>
					<?php endforeach; ?>
				</section>
			</div>
		<?php endif; ?>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Firewall                                                            */
	/* ------------------------------------------------------------------ */

	private function view_firewall() {
		$log    = TF_Firewall::read_log( 'blocked.log', 100 );
		$blocks = TF_Firewall::temp_blocks();
		$ex     = (array) get_option( 'tf_waf_exceptions', array() );
		$method = TF_Firewall::prepend_method();
		?>
		<?php if ( 'extended' !== TF_Firewall::status() ) : ?>
			<section class="tf-panel">
				<div class="tf-row" style="justify-content:space-between">
					<div class="tf-grow">
						<h2 class="tf-h3" style="margin:0 0 4px"><?php esc_html_e( 'Turn on extended protection', 'terra-firma' ); ?></h2>
						<p class="tf-muted tf-small" style="margin:0">
							<?php
							if ( TF_Firewall::prepend_foreign() ) {
								esc_html_e( 'Another tool already uses PHP’s auto_prepend_file, so Terra Firma runs early instead (before regular plugins).', 'terra-firma' );
							} elseif ( ! $method ) {
								esc_html_e( 'This server runs PHP in a way Terra Firma can’t configure. The firewall runs early instead (before regular plugins).', 'terra-firma' );
							} elseif ( TF_Settings::get_value( 'firewall', 'extended', false ) ) {
								esc_html_e( 'Set up — PHP picks up the change within 5 minutes. If it still shows as not active, your host may not allow .user.ini files.', 'terra-firma' );
							} else {
								/* translators: %s: .user.ini or .htaccess */
								echo esc_html( sprintf( __( 'Right now the firewall starts just before your plugins. Extended protection starts it before WordPress itself, so even vulnerable plugins are shielded. Terra Firma adds one line to %s.', 'terra-firma' ), 'htaccess' === $method ? '.htaccess' : '.user.ini' ) );
							}
							?>
						</p>
					</div>
					<?php if ( $method && ! TF_Firewall::prepend_foreign() && ! TF_Settings::get_value( 'firewall', 'extended', false ) ) : ?>
						<a class="tf-btn tf-btn-primary" href="<?php echo esc_url( $this->action_url( 'extended' ) ); ?>"><?php esc_html_e( 'Turn on', 'terra-firma' ); ?></a>
					<?php endif; ?>
				</div>
			</section>
		<?php endif; ?>

		<section class="tf-panel tf-flush">
			<div class="tf-row tf-pad" style="justify-content:space-between">
				<h2 class="tf-h3" style="margin:0"><?php esc_html_e( 'Blocked requests', 'terra-firma' ); ?></h2>
				<form class="tf-row" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="tf_sec" /><input type="hidden" name="do" value="block" />
					<?php wp_nonce_field( 'tf_sec' ); ?>
					<input class="tf-input" name="ip" placeholder="<?php esc_attr_e( 'IP or range to block', 'terra-firma' ); ?>" style="width:200px" />
					<button class="tf-btn tf-btn-sm" type="submit"><?php esc_html_e( 'Block', 'terra-firma' ); ?></button>
				</form>
			</div>
			<?php if ( ! $log ) : ?>
				<p class="tf-muted tf-pad" style="margin:0"><?php esc_html_e( 'Nothing blocked yet.', 'terra-firma' ); ?></p>
			<?php else : ?>
				<div class="tf-scroll">
				<table class="tf-table">
					<thead><tr><th><?php esc_html_e( 'When', 'terra-firma' ); ?></th><th>IP</th><th><?php esc_html_e( 'Why', 'terra-firma' ); ?></th><th><?php esc_html_e( 'Request', 'terra-firma' ); ?></th><th></th></tr></thead>
					<tbody>
						<?php foreach ( $log as $r ) : ?>
							<tr>
								<td class="tf-nowrap tf-muted"><?php echo esc_html( human_time_diff( (int) $r['t'] ) ); ?></td>
								<td><code><?php echo esc_html( $r['ip'] ?? '' ); ?></code></td>
								<td><?php echo $this->sev_pill( $r['sev'] ?? 'info' ); // phpcs:ignore ?> <?php echo esc_html( $r['title'] ?? $r['rule'] ?? '' ); ?><?php echo 'logged' === ( $r['action'] ?? '' ) ? ' <em class="tf-muted">(' . esc_html__( 'logged only', 'terra-firma' ) . ')</em>' : ''; ?>
									<?php if ( ! empty( $r['match'] ) ) : ?><div class="tf-muted tf-small"><?php echo esc_html( ( $r['where'] ?? '' ) . ': ' . $r['match'] ); ?></div><?php endif; ?>
								</td>
								<td class="tf-small" style="max-width:340px;word-break:break-all"><?php echo esc_html( ( $r['method'] ?? 'GET' ) . ' ' . ( $r['uri'] ?? '' ) ); ?></td>
								<td class="tf-nowrap">
									<?php if ( ! empty( $r['rule'] ) && ! in_array( $r['rule'], array( 'ip-blocklist', 'temp-block', 'country', 'agent', 'rate-limit', '404-flood' ), true ) ) : ?>
										<a class="tf-btn tf-btn-xs" title="<?php esc_attr_e( 'Stop this rule firing on this page', 'terra-firma' ); ?>" href="<?php echo esc_url( $this->action_url( 'allow', array( 'rule' => $r['rule'], 'path' => (string) wp_parse_url( (string) ( $r['uri'] ?? '/' ), PHP_URL_PATH ), 'param' => isset( $r['where'] ) ? (string) substr( strstr( $r['where'], ':' ), 1 ) : '' ) ) ); ?>"><?php esc_html_e( 'Allow', 'terra-firma' ); ?></a>
									<?php endif; ?>
									<a class="tf-btn tf-btn-xs" href="<?php echo esc_url( $this->action_url( 'block', array( 'ip' => $r['ip'] ?? '' ) ) ); ?>"><?php esc_html_e( 'Block IP', 'terra-firma' ); ?></a>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				</div>
			<?php endif; ?>
		</section>

		<div class="tf-grid-2">
			<section class="tf-panel">
				<h2 class="tf-h3"><?php esc_html_e( 'Temporarily blocked', 'terra-firma' ); ?></h2>
				<?php if ( ! $blocks ) : ?>
					<p class="tf-muted tf-small"><?php esc_html_e( 'No one right now.', 'terra-firma' ); ?></p>
				<?php endif; ?>
				<?php foreach ( $blocks as $ip => $b ) : ?>
					<div class="tf-check"><code><?php echo esc_html( $ip ); ?></code><div class="tf-grow tf-muted tf-small"><?php echo esc_html( $b['reason'] . ' · ' . sprintf( /* translators: %s: time */ __( '%s left', 'terra-firma' ), human_time_diff( time(), (int) $b['until'] ) ) ); ?></div><a class="tf-btn tf-btn-xs" href="<?php echo esc_url( $this->action_url( 'unblock', array( 'ip' => $ip ) ) ); ?>"><?php esc_html_e( 'Unblock', 'terra-firma' ); ?></a></div>
				<?php endforeach; ?>
			</section>
			<section class="tf-panel">
				<h2 class="tf-h3"><?php esc_html_e( 'Allowed exceptions', 'terra-firma' ); ?></h2>
				<?php if ( ! $ex ) : ?>
					<p class="tf-muted tf-small"><?php esc_html_e( 'When the firewall blocks something legitimate, click Allow next to it and it appears here.', 'terra-firma' ); ?></p>
				<?php endif; ?>
				<?php foreach ( $ex as $i => $e ) : ?>
					<div class="tf-check"><div class="tf-grow"><code><?php echo esc_html( $e['rule'] ); ?></code> <span class="tf-muted tf-small"><?php echo esc_html( sprintf( /* translators: 1: path 2: field */ __( 'on %1$s%2$s', 'terra-firma' ), $e['path'], $e['param'] ? ' · ' . $e['param'] : '' ) ); ?></span></div><a class="tf-btn tf-btn-xs" href="<?php echo esc_url( $this->action_url( 'unallow', array( 'i' => $i ) ) ); ?>"><?php esc_html_e( 'Remove', 'terra-firma' ); ?></a></div>
				<?php endforeach; ?>
			</section>
		</div>
		<p class="tf-muted tf-small"><a href="<?php echo esc_url( admin_url( 'admin.php?page=terra-firma-modules#module-firewall' ) ); ?>"><?php esc_html_e( 'Firewall settings', 'terra-firma' ); ?></a> · <?php esc_html_e( 'Emergency off:', 'terra-firma' ); ?> <code>define( 'TF_DISABLE_FIREWALL', true );</code></p>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Scan                                                                */
	/* ------------------------------------------------------------------ */

	private function view_scan() {
		$r       = TF_Scanner::results();
		$running = TF_Scanner::running();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$show    = isset( $_GET['show'] ) ? sanitize_key( wp_unslash( $_GET['show'] ) ) : 'open';
		$issues  = (array) ( $r['issues'] ?? array() );
		$list    = array_filter( $issues, function ( $i ) use ( $show ) { return 'ignored' === $show ? ! empty( $i['ignored'] ) : ( empty( $i['ignored'] ) && empty( $i['fixed'] ) ); } );
		?>
		<div class="tf-head-row">
			<p class="tf-muted" id="tf-scan-text">
				<?php
				if ( $running ) {
					esc_html_e( 'A scan is running…', 'terra-firma' );
				} elseif ( $r ) {
					/* translators: 1: time 2: files 3: seconds */
					echo esc_html( sprintf( __( 'Last scan %1$s ago checked %2$s files in %3$s seconds.', 'terra-firma' ), human_time_diff( (int) $r['time'] ), number_format_i18n( (int) $r['files'] ), number_format_i18n( (int) $r['duration'] ) ) );
				} else {
					esc_html_e( 'Check core and plugin files, look for malware and find vulnerable plugins. Takes a minute or two.', 'terra-firma' );
				}
				?>
			</p>
			<button type="button" class="tf-btn tf-btn-primary" id="tf-scan-run" data-running="<?php echo $running ? '1' : '0'; ?>"><?php echo $running ? esc_html__( 'Continue scan', 'terra-firma' ) : esc_html__( 'Scan now', 'terra-firma' ); ?></button>
		</div>
		<div class="tf-meter" id="tf-scan-meter" hidden><span style="width:0"></span></div>
		<?php if ( $r ) : ?>
			<div class="tf-chips" style="margin:14px 0">
				<a class="tf-chip<?php echo 'open' === $show ? ' is-active' : ''; ?>" style="display:inline-flex;align-items:center;text-decoration:none" href="<?php echo esc_url( $this->url( array( 'tab' => 'scan' ) ) ); ?>"><?php esc_html_e( 'Open issues', 'terra-firma' ); ?></a>
				<a class="tf-chip<?php echo 'ignored' === $show ? ' is-active' : ''; ?>" style="display:inline-flex;align-items:center;text-decoration:none" href="<?php echo esc_url( $this->url( array( 'tab' => 'scan', 'show' => 'ignored' ) ) ); ?>"><?php esc_html_e( 'Ignored', 'terra-firma' ); ?></a>
			</div>
			<section class="tf-panel">
				<?php if ( ! $list ) : ?>
					<p class="tf-muted" style="margin:0"><?php echo 'ignored' === $show ? esc_html__( 'Nothing ignored.', 'terra-firma' ) : esc_html__( 'No problems found. 🎉', 'terra-firma' ); ?></p>
				<?php endif; ?>
				<?php foreach ( $list as $i ) : ?>
					<div class="tf-check" style="align-items:flex-start">
						<div style="min-width:74px"><?php echo $this->sev_pill( $i['sev'] ); // phpcs:ignore ?></div>
						<div class="tf-grow">
							<div class="tf-strong"><?php echo esc_html( $i['title'] ); ?></div>
							<div class="tf-muted tf-small"><?php echo esc_html( $i['detail'] ); ?></div>
							<?php if ( ! empty( $i['match'] ) ) : ?><code class="tf-small"><?php echo esc_html( ( isset( $i['line'] ) ? 'line ' . $i['line'] . ': ' : '' ) . $i['match'] ); ?></code><?php endif; ?>
							<pre class="tf-code-block" id="tf-view-<?php echo esc_attr( $i['id'] ); ?>" hidden></pre>
						</div>
						<div class="tf-row tf-nowrap">
							<?php if ( ! empty( $i['file'] ) && 'core_missing' !== $i['type'] ) : ?>
								<button type="button" class="tf-btn tf-btn-xs tf-view" data-id="<?php echo esc_attr( $i['id'] ); ?>"><?php esc_html_e( 'View', 'terra-firma' ); ?></button>
							<?php endif; ?>
							<?php if ( 'restore_core' === ( $i['fix'] ?? '' ) ) : ?>
								<a class="tf-btn tf-btn-xs tf-btn-primary" href="<?php echo esc_url( $this->action_url( 'restore', array( 'id' => $i['id'] ) ) ); ?>"><?php esc_html_e( 'Restore original', 'terra-firma' ); ?></a>
							<?php elseif ( 'delete' === ( $i['fix'] ?? '' ) ) : ?>
								<a class="tf-btn tf-btn-xs" href="<?php echo esc_url( $this->action_url( 'delete', array( 'id' => $i['id'] ) ) ); ?>" onclick="return confirm(<?php echo esc_attr( wp_json_encode( __( 'Delete this file? A copy is kept in quarantine for safety.', 'terra-firma' ) ) ); ?>)"><?php esc_html_e( 'Delete file', 'terra-firma' ); ?></a>
							<?php elseif ( 'update' === ( $i['fix'] ?? '' ) ) : ?>
								<a class="tf-btn tf-btn-xs" href="<?php echo esc_url( admin_url( 'plugins.php?plugin_status=upgrade' ) ); ?>"><?php esc_html_e( 'Update', 'terra-firma' ); ?></a>
							<?php elseif ( 0 === strpos( (string) ( $i['fix'] ?? '' ), 'module:' ) ) : ?>
								<a class="tf-btn tf-btn-xs" href="<?php echo esc_url( admin_url( 'admin.php?page=terra-firma-modules#module-' . substr( $i['fix'], 7 ) ) ); ?>"><?php esc_html_e( 'Turn on', 'terra-firma' ); ?></a>
							<?php elseif ( ! empty( $i['post_id'] ) ) : ?>
								<a class="tf-btn tf-btn-xs" href="<?php echo esc_url( (string) get_edit_post_link( (int) $i['post_id'] ) ); ?>"><?php esc_html_e( 'Edit post', 'terra-firma' ); ?></a>
							<?php elseif ( ! empty( $i['link'] ) ) : ?>
								<a class="tf-btn tf-btn-xs" href="<?php echo esc_url( $i['link'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Details', 'terra-firma' ); ?></a>
							<?php endif; ?>
							<a class="tf-btn tf-btn-xs" href="<?php echo esc_url( $this->action_url( empty( $i['ignored'] ) ? 'ignore' : 'unignore', array( 'id' => $i['id'] ) ) ); ?>"><?php echo empty( $i['ignored'] ) ? esc_html__( 'Ignore', 'terra-firma' ) : esc_html__( 'Restore', 'terra-firma' ); ?></a>
						</div>
					</div>
				<?php endforeach; ?>
			</section>
		<?php endif; ?>
		<script>
		jQuery( function ( $ ) {
			var nonce = <?php echo wp_json_encode( wp_create_nonce( 'tf_sec_ajax' ) ); ?>, stages = <?php echo wp_json_encode( array_values( TF_Scanner::stages() ) ); ?>, keys = <?php echo wp_json_encode( array_keys( TF_Scanner::stages() ) ); ?>;
			function step( start ) {
				$.post( ajaxurl, { action: 'tf_sec_scan', nonce: nonce, start: start ? 1 : 0 } ).done( function ( r ) {
					if ( ! r || ! r.success ) { $( '#tf-scan-text' ).text( ( r && r.data && r.data.message ) || 'Error' ); $( '#tf-scan-run' ).prop( 'disabled', false ); return; }
					if ( ! r.data.running ) { window.location = <?php echo wp_json_encode( $this->url( array( 'tab' => 'scan' ) ) ); ?>; return; }
					var i = keys.indexOf( r.data.stage );
					$( '#tf-scan-text' ).text( ( stages[ i ] || '' ) + '…' );
					$( '#tf-scan-meter' ).prop( 'hidden', false ).find( 'span' ).css( 'width', Math.round( ( i + 0.5 ) / keys.length * 100 ) + '%' );
					step( false );
				} ).fail( function () { setTimeout( function () { step( false ); }, 3000 ); } );
			}
			$( '#tf-scan-run' ).on( 'click', function () { $( this ).prop( 'disabled', true ); step( '1' !== String( $( this ).data( 'running' ) ) ); } );
			$( '.tf-view' ).on( 'click', function () {
				var id = $( this ).data( 'id' ), $p = $( '#tf-view-' + id );
				if ( ! $p.prop( 'hidden' ) ) { $p.prop( 'hidden', true ); return; }
				$.post( ajaxurl, { action: 'tf_sec_view', nonce: nonce, id: id } ).done( function ( r ) { $p.text( r && r.success ? r.data.text : 'Not available' ).prop( 'hidden', false ); } );
			} );
		} );
		</script>
		<?php
	}

	public function ajax_scan() {
		check_ajax_referer( 'tf_sec_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'terra-firma' ) ), 403 );
		}
		if ( ! empty( $_POST['start'] ) || ! TF_Scanner::running() ) {
			TF_Scanner::start( 'manual' );
		}
		$s = TF_Scanner::step( 8 );
		wp_send_json_success( array( 'running' => ! empty( $s['running'] ), 'stage' => $s['stage'] ?? '' ) );
	}

	public function ajax_view() {
		check_ajax_referer( 'tf_sec_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		$id = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
		wp_send_json_success( array( 'text' => TF_Scanner::excerpt( $id ) ) );
	}

	/* ------------------------------------------------------------------ */
	/* Traffic                                                             */
	/* ------------------------------------------------------------------ */

	private function traffic_rows() {
		return TF_Firewall::read_log( 'traffic.log', 150 );
	}

	private function view_traffic() {
		?>
		<section class="tf-panel tf-flush">
			<div class="tf-row tf-pad" style="justify-content:space-between">
				<h2 class="tf-h3" style="margin:0"><?php esc_html_e( 'Live traffic', 'terra-firma' ); ?></h2>
				<label class="tf-small"><input type="checkbox" id="tf-live" checked /> <?php esc_html_e( 'Update every 10 seconds', 'terra-firma' ); ?></label>
			</div>
			<div class="tf-scroll"><table class="tf-table"><thead><tr><th><?php esc_html_e( 'When', 'terra-firma' ); ?></th><th>IP</th><th><?php esc_html_e( 'Request', 'terra-firma' ); ?></th><th><?php esc_html_e( 'Status', 'terra-firma' ); ?></th><th><?php esc_html_e( 'Visitor', 'terra-firma' ); ?></th></tr></thead><tbody id="tf-traffic"><?php echo $this->traffic_html(); // phpcs:ignore ?></tbody></table></div>
		</section>
		<script>
		jQuery( function ( $ ) {
			setInterval( function () {
				if ( ! $( '#tf-live' ).prop( 'checked' ) ) { return; }
				$.post( ajaxurl, { action: 'tf_sec_traffic', nonce: <?php echo wp_json_encode( wp_create_nonce( 'tf_sec_ajax' ) ); ?> } ).done( function ( r ) { if ( r && r.success ) { $( '#tf-traffic' ).html( r.data.html ); } } );
			}, 10000 );
		} );
		</script>
		<?php
	}

	private function traffic_html() {
		$out = '';
		foreach ( $this->traffic_rows() as $r ) {
			$st   = (int) ( $r['status'] ?? 0 );
			$cls  = $st >= 500 ? 'tf-perf-poor' : ( $st >= 400 ? 'tf-perf-ni' : '' );
			$bot  = preg_match( '/bot|crawl|spider|slurp|curl|wget|python|http/i', (string) ( $r['ua'] ?? '' ) );
			$out .= '<tr><td class="tf-nowrap tf-muted">' . esc_html( human_time_diff( (int) $r['t'] ) ) . '</td><td><code>' . esc_html( $r['ip'] ) . '</code></td><td class="tf-small" style="word-break:break-all;max-width:420px">' . esc_html( $r['method'] . ' ' . $r['uri'] ) . '</td><td class="' . esc_attr( $cls ) . '">' . esc_html( (string) $st ) . ' <span class="tf-muted tf-small">' . esc_html( (string) ( $r['ms'] ?? '' ) ) . ' ms</span></td><td class="tf-small">' . ( ! empty( $r['user'] ) ? '<strong>' . esc_html( $r['user'] ) . '</strong>' : ( $bot ? esc_html__( 'Bot', 'terra-firma' ) : esc_html__( 'Visitor', 'terra-firma' ) ) ) . '<div class="tf-muted" style="max-width:260px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">' . esc_html( (string) ( $r['ua'] ?? '' ) ) . '</div></td></tr>';
		}
		return $out ? $out : '<tr><td colspan="5" class="tf-muted">' . esc_html__( 'No requests recorded yet.', 'terra-firma' ) . '</td></tr>';
	}

	public function ajax_traffic() {
		check_ajax_referer( 'tf_sec_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		wp_send_json_success( array( 'html' => $this->traffic_html() ) );
	}

	/* ------------------------------------------------------------------ */
	/* Actions                                                             */
	/* ------------------------------------------------------------------ */

	public function action() {
		check_admin_referer( 'tf_sec' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification
		$req = array_merge( $_GET, $_POST );
		$do  = sanitize_key( $req['do'] ?? '' );
		$id  = sanitize_key( $req['id'] ?? '' );
		$ip  = trim( sanitize_text_field( wp_unslash( $req['ip'] ?? '' ) ) );
		// phpcs:enable
		$tab = 'firewall';
		$msg = '';
		switch ( $do ) {
			case 'block':
				$msg = TF_Firewall::block_permanently( $ip ) ? sprintf( /* translators: %s: IP */ __( '%s is blocked.', 'terra-firma' ), $ip ) : __( 'That isn’t a valid IP address or range.', 'terra-firma' );
				break;
			case 'unblock':
				TF_Firewall::unblock( $ip );
				$msg = sprintf( /* translators: %s: IP */ __( '%s is unblocked.', 'terra-firma' ), $ip );
				break;
			case 'allow':
				TF_Firewall::add_exception( sanitize_key( wp_unslash( $req['rule'] ?? '' ) ), sanitize_text_field( wp_unslash( $req['path'] ?? '/' ) ), sanitize_text_field( wp_unslash( $req['param'] ?? '' ) ) );
				$msg = __( 'Exception added. That request won’t be blocked again on this page.', 'terra-firma' );
				break;
			case 'unallow':
				TF_Firewall::remove_exception( (int) ( $req['i'] ?? -1 ) );
				$msg = __( 'Exception removed.', 'terra-firma' );
				break;
			case 'extended':
				TF_History::$context = __( 'Turned on extended firewall protection', 'terra-firma' );
				TF_Settings::save_module( 'firewall', array( 'extended' => '1' ) );
				$msg = __( 'Extended protection set up. It takes effect within 5 minutes.', 'terra-firma' );
				break;
			case 'ignore':
			case 'unignore':
				TF_Scanner::ignore( $id, 'ignore' === $do );
				$tab = 'scan';
				break;
			case 'restore':
				$r   = TF_Scanner::restore_core( $id );
				$msg = is_wp_error( $r ) ? $r->get_error_message() : __( 'The original file was restored. A copy of the changed file was kept.', 'terra-firma' );
				$tab = 'scan';
				break;
			case 'csp_mode':
				$m = sanitize_key( $req['mode'] ?? 'off' );
				if ( in_array( $m, array( 'off', 'report', 'enforce' ), true ) ) {
					TF_History::$context = __( 'Changed the content security policy mode', 'terra-firma' );
					TF_Settings::save_module( 'security_headers', array( 'csp' => $m ) );
					$msg = 'enforce' === $m ? __( 'The policy is now enforced. Check your key pages.', 'terra-firma' ) : ( 'report' === $m ? __( 'Learning. Browsers will report what your pages use.', 'terra-firma' ) : __( 'Content policy turned off.', 'terra-firma' ) );
				}
				$tab = 'csp';
				break;
			case 'csp_build':
				TF_History::$context = __( 'Built a content security policy', 'terra-firma' );
				TF_Settings::save_module( 'security_headers', array( 'csp_policy' => TF_CSP::build() ) );
				$msg = __( 'Policy built from the reports. Keep learning a little longer to confirm nothing new shows up, then enforce it.', 'terra-firma' );
				$tab = 'csp';
				break;
			case 'csp_clear':
				TF_CSP::clear();
				$msg = __( 'Reports cleared.', 'terra-firma' );
				$tab = 'csp';
				break;
			case 'fw_check':
				TF_File_Watch::check();
				$n   = count( TF_File_Watch::changes() );
				$msg = $n ? sprintf( /* translators: %d: changes */ _n( '%d change to review.', '%d changes to review.', $n, 'terra-firma' ), $n ) : __( 'Checked. Nothing unexpected.', 'terra-firma' );
				$tab = 'files';
				break;
			case 'fw_accept':
				TF_File_Watch::accept();
				$msg = __( 'Done. The files as they are now are the new normal.', 'terra-firma' );
				$tab = 'files';
				break;
			case 'fw_test':
				TF_File_Watch::sync();
				$r   = TF_File_Watch::self_test();
				$msg = $r['detail'];
				$tab = 'files';
				break;
			case 'delete':
				$r   = TF_Scanner::delete_file( $id );
				$msg = is_wp_error( $r ) ? $r->get_error_message() : __( 'File deleted. A copy is kept in quarantine.', 'terra-firma' );
				$tab = 'scan';
				break;
		}
		wp_safe_redirect( $this->url( array( 'tab' => $tab, 'tf_msg' => rawurlencode( $msg ) ) ) );
		exit;
	}
}

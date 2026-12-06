<?php
/**
 * Terra Firma → Performance: cache status and controls, speed tests with
 * one-click fixes and “Explain with AI”, server rules, AI approvals and the
 * agent guide.
 */

defined( 'ABSPATH' ) || exit;

class TF_Perf_Admin {

	const PAGE = 'terra-firma-performance';

	private static $booted = false;
	private $hook          = '';

	public static function boot() {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;
		new self();
	}

	/** True when any performance module is on, so the page is worth showing. */
	public static function active() {
		foreach ( array( 'page_cache', 'cache_preload', 'file_optimization', 'media_optimization', 'cdn_cloudflare', 'database_cleanup', 'performance_insights' ) as $id ) {
			if ( TF_Settings::is_enabled( $id ) ) {
				return true;
			}
		}
		return false;
	}

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ), 21 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_tf_perf_fix', array( $this, 'apply_fix' ) );
		add_action( 'admin_post_tf_perf_stats', array( $this, 'reset_stats' ) );
		add_action( 'wp_ajax_tf_perf_progress', array( $this, 'ajax_progress' ) );
		// Approve/reject buttons post to the SEO screen's handler; make sure it exists.
		add_action(
			'admin_init',
			function () {
				if ( ! class_exists( 'TF_SEO_Admin' ) ) {
					require_once TF_DIR . 'includes/seo/class-tf-seo.php';
					require_once TF_DIR . 'includes/seo/class-tf-seo-analyzer.php';
					require_once TF_DIR . 'includes/seo/class-tf-seo-proposals.php';
					require_once TF_DIR . 'includes/seo/class-tf-seo-admin.php';
				}
				if ( ! TF_SEO_Admin::$instance ) {
					new TF_SEO_Admin( false );
				}
			},
			1
		);
	}

	public function menu() {
		if ( ! self::active() ) {
			return;
		}
		$n          = class_exists( 'TF_SEO_Proposals' ) ? TF_SEO_Proposals::count_pending_types( array( 'settings' ) ) : 0;
		$label      = __( 'Performance', 'terra-firma' ) . ( $n ? ' <span class="awaiting-mod">' . (int) $n . '</span>' : '' );
		$this->hook = add_submenu_page( 'terra-firma', __( 'Performance ‹ Terra Firma', 'terra-firma' ), $label, 'manage_options', self::PAGE, array( $this, 'render' ) );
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
		$t = array( 'overview' => __( 'Cache', 'terra-firma' ) );
		if ( TF_Settings::is_enabled( 'performance_insights' ) ) {
			$t['speed'] = __( 'Speed tests', 'terra-firma' );
		}
		$t['server'] = __( 'Server setup', 'terra-firma' );
		if ( TF_Settings::is_enabled( 'performance_insights' ) ) {
			$n               = class_exists( 'TF_SEO_Proposals' ) ? TF_SEO_Proposals::count_pending_types( array( 'settings' ) ) : 0;
			$t['approvals']  = __( 'AI approvals', 'terra-firma' ) . ( $n ? ' (' . $n . ')' : '' );
			$t['agents']     = __( 'Connect an AI agent', 'terra-firma' );
		}
		return $t;
	}

	private function tab() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$t = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview';
		return isset( $this->tabs()[ $t ] ) ? $t : 'overview';
	}

	private function url( $args = array() ) {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . self::PAGE ) );
	}

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tab   = $this->tab();
		$admin = TF_Admin::$instance;
		if ( $admin ) {
			$admin->shell_start( self::PAGE );
		}
		echo '<nav class="tf-seo-subnav" aria-label="' . esc_attr__( 'Performance sections', 'terra-firma' ) . '">';
		foreach ( $this->tabs() as $k => $label ) {
			printf( '<a class="tf-chip%1$s" href="%2$s" style="display:inline-flex;align-items:center;text-decoration:none"%3$s>%4$s</a>', $k === $tab ? ' is-active' : '', esc_url( $this->url( array( 'tab' => $k ) ) ), $k === $tab ? ' aria-current="page"' : '', esc_html( $label ) );
		}
		echo '</nav>';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$msg = isset( $_GET['tf_seo_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['tf_seo_msg'] ) ) : ( isset( $_GET['tf_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['tf_msg'] ) ) : '' );
		if ( $msg ) {
			echo '<div class="notice notice-info is-dismissible tf-keep"><p>' . esc_html( $msg ) . '</p></div>';
		}
		switch ( $tab ) {
			case 'speed':
				$this->view_speed();
				break;
			case 'server':
				$this->view_server();
				break;
			case 'approvals':
				TF_SEO_Admin::$instance->view_approvals( self::PAGE, array( 'settings' ), array( 'tab' => 'approvals' ) );
				break;
			case 'agents':
				$this->view_agents();
				break;
			default:
				$this->view_overview();
		}
		if ( $admin ) {
			$admin->shell_end();
		}
	}

	private function cache_action_url( $what ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=tf_cache_clear&what=' . $what . '&back=' . rawurlencode( $this->url() ) ), 'tf_cache_clear' );
	}

	/* ------------------------------------------------------------------ */
	/* Cache overview                                                      */
	/* ------------------------------------------------------------------ */

	private function view_overview() {
		$on    = TF_Settings::is_enabled( 'page_cache' );
		$mode  = TF_Cache::mode();
		$stats = TF_Cache::stats();
		$modes = array(
			'dropin' => array( __( 'Fast mode', 'terra-firma' ), __( 'Pages are served before WordPress loads.', 'terra-firma' ), 'good' ),
			'plugin' => array( __( 'Compatible mode', 'terra-firma' ), __( 'Pages are served early in WordPress. Fast mode needs a writable wp-config.php and no other cache drop-in.', 'terra-firma' ), 'ni' ),
			'paused' => array( __( 'Paused', 'terra-firma' ), __( 'Maintenance mode or password protection is on, so nothing is cached.', 'terra-firma' ), 'ni' ),
			'off'    => array( __( 'Off', 'terra-firma' ), __( 'Turn on Page Cache in Modules → Performance & Cache.', 'terra-firma' ), 'poor' ),
		);
		$m     = $modes[ $mode ] ?? $modes['off'];
		$last  = $stats['last_purge'];
		?>
		<div class="tf-head-row">
			<p class="tf-muted"><?php esc_html_e( 'Your page cache, preload and what’s around it.', 'terra-firma' ); ?></p>
			<?php if ( $on ) : ?>
				<div class="tf-row">
					<a class="tf-btn" href="<?php echo esc_url( $this->cache_action_url( 'preload' ) ); ?>"><?php esc_html_e( 'Preload now', 'terra-firma' ); ?></a>
					<a class="tf-btn tf-btn-primary" href="<?php echo esc_url( $this->cache_action_url( 'all' ) ); ?>"><?php esc_html_e( 'Clear cache', 'terra-firma' ); ?></a>
				</div>
			<?php endif; ?>
		</div>

		<div class="tf-grid-4">
			<section class="tf-panel tf-stat">
				<div class="tf-eyebrow"><?php esc_html_e( 'Cache', 'terra-firma' ); ?></div>
				<div class="tf-big tf-perf-<?php echo esc_attr( $m[2] ); ?>"><?php echo esc_html( $m[0] ); ?></div>
				<div class="tf-muted tf-small"><?php echo esc_html( $m[1] ); ?></div>
			</section>
			<section class="tf-panel tf-stat">
				<div class="tf-eyebrow"><?php esc_html_e( 'Served from cache', 'terra-firma' ); ?></div>
				<div class="tf-big"><?php echo null === $stats['hit_rate'] ? '—' : (int) $stats['hit_rate'] . '%'; ?></div>
				<div class="tf-muted tf-small">
					<?php
					/* translators: 1: hits 2: misses */
					echo esc_html( sprintf( __( '≈%1$s hits · %2$s builds', 'terra-firma' ), number_format_i18n( $stats['hits'] ), number_format_i18n( $stats['misses'] ) ) );
					?>
					· <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=tf_perf_stats' ), 'tf_perf_stats' ) ); ?>"><?php esc_html_e( 'reset', 'terra-firma' ); ?></a>
				</div>
			</section>
			<section class="tf-panel tf-stat">
				<div class="tf-eyebrow"><?php esc_html_e( 'Cached pages', 'terra-firma' ); ?></div>
				<div class="tf-big"><?php echo esc_html( number_format_i18n( $stats['pages'] ) ); ?></div>
				<div class="tf-muted tf-small"><?php echo esc_html( size_format( $stats['bytes'] ) ? size_format( $stats['bytes'] ) : '0 B' ); ?></div>
			</section>
			<section class="tf-panel tf-stat">
				<div class="tf-eyebrow"><?php esc_html_e( 'Last cleared', 'terra-firma' ); ?></div>
				<div class="tf-big" style="font-size:20px">
					<?php
					/* translators: %s: time */
					echo $last ? esc_html( sprintf( __( '%s ago', 'terra-firma' ), human_time_diff( (int) $last['time'] ) ) ) : '—';
					?>
				</div>
				<div class="tf-muted tf-small"><?php echo $last ? esc_html( (string) $last['reason'] ) : ''; ?></div>
			</section>
		</div>

		<?php if ( TF_Settings::is_enabled( 'cache_preload' ) && class_exists( 'TF_Mod_Cache_Preload' ) ) : ?>
			<?php $p = TF_Mod_Cache_Preload::progress(); ?>
			<section class="tf-panel" id="tf-preload" data-running="<?php echo $p['running'] ? '1' : '0'; ?>">
				<div class="tf-row" style="justify-content:space-between">
					<h2 class="tf-h3" style="margin:0"><?php esc_html_e( 'Preload', 'terra-firma' ); ?></h2>
					<span class="tf-muted tf-small" id="tf-preload-text"><?php echo esc_html( $this->preload_text( $p ) ); ?></span>
				</div>
				<div class="tf-meter"><span id="tf-preload-bar" style="width:<?php echo (int) ( $p['total'] ? min( 100, round( $p['done'] / $p['total'] * 100 ) ) : 0 ); ?>%"></span></div>
			</section>
		<?php endif; ?>

		<section class="tf-panel">
			<h2 class="tf-h3"><?php esc_html_e( 'Environment', 'terra-firma' ); ?></h2>
			<?php
			$checks = $this->environment();
			foreach ( $checks as $c ) :
				?>
				<div class="tf-check">
					<span class="tf-dot <?php echo $c['ok'] ? 'is-ok' : 'is-todo'; ?>" aria-hidden="true"><?php echo $c['ok'] ? '✓' : '!'; ?></span>
					<div class="tf-grow">
						<div class="tf-strong"><?php echo esc_html( $c['label'] ); ?></div>
						<?php if ( $c['note'] ) : ?>
							<div class="tf-muted tf-small"><?php echo esc_html( $c['note'] ); ?></div>
						<?php endif; ?>
					</div>
					<span class="tf-muted tf-small"><?php echo esc_html( $c['value'] ); ?></span>
				</div>
			<?php endforeach; ?>
		</section>

		<section class="tf-panel">
			<h2 class="tf-h3"><?php esc_html_e( 'Performance modules', 'terra-firma' ); ?></h2>
			<div class="tf-perf-mods">
				<?php foreach ( array( 'page_cache', 'cache_preload', 'file_optimization', 'media_optimization', 'cdn_cloudflare', 'database_cleanup', 'performance_insights' ) as $id ) : ?>
					<?php $mod = TF_Plugin::instance()->module( $id ); ?>
					<?php if ( $mod ) : ?>
						<a class="tf-perf-mod" href="<?php echo esc_url( admin_url( 'admin.php?page=terra-firma-modules#module-' . $id ) ); ?>">
							<span class="tf-dot <?php echo TF_Settings::is_enabled( $id ) ? 'is-ok' : ''; ?>" aria-hidden="true"><?php echo TF_Settings::is_enabled( $id ) ? '✓' : ''; ?></span>
							<span class="tf-strong"><?php echo esc_html( $mod->title() ); ?></span>
							<span class="tf-muted tf-small"><?php echo TF_Settings::is_enabled( $id ) ? esc_html__( 'On', 'terra-firma' ) : esc_html__( 'Off', 'terra-firma' ); ?></span>
						</a>
					<?php endif; ?>
				<?php endforeach; ?>
			</div>
		</section>
		<script>
		jQuery( function ( $ ) {
			var $p = $( '#tf-preload' );
			if ( ! $p.length || '1' !== String( $p.data( 'running' ) ) ) { return; }
			var t = setInterval( function () {
				$.post( ajaxurl, { action: 'tf_perf_progress', nonce: <?php echo wp_json_encode( wp_create_nonce( 'tf_perf' ) ); ?> } ).done( function ( r ) {
					if ( ! r || ! r.success ) { return; }
					$( '#tf-preload-text' ).text( r.data.text );
					$( '#tf-preload-bar' ).css( 'width', r.data.pct + '%' );
					if ( ! r.data.running ) { clearInterval( t ); }
				} );
			}, 5000 );
		} );
		</script>
		<?php
	}

	private function preload_text( $p ) {
		if ( $p['running'] ) {
			/* translators: 1: done 2: total */
			return sprintf( __( 'Warming %1$s of %2$s pages…', 'terra-firma' ), number_format_i18n( $p['done'] ), number_format_i18n( $p['total'] ) );
		}
		if ( $p['finished'] ) {
			/* translators: 1: pages 2: time */
			return sprintf( __( 'Last run warmed %1$s pages, %2$s ago.', 'terra-firma' ), number_format_i18n( $p['done'] ), human_time_diff( $p['finished'] ) );
		}
		return __( 'Not run yet. It starts after the cache is cleared.', 'terra-firma' );
	}

	public function ajax_progress() {
		check_ajax_referer( 'tf_perf', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) || ! class_exists( 'TF_Mod_Cache_Preload' ) ) {
			wp_send_json_error();
		}
		$p = TF_Mod_Cache_Preload::progress();
		wp_send_json_success(
			array(
				'text'    => $this->preload_text( $p ),
				'pct'     => $p['total'] ? min( 100, (int) round( $p['done'] / $p['total'] * 100 ) ) : 0,
				'running' => $p['running'],
			)
		);
	}

	private function environment() {
		$out    = array();
		$server = TF_Cache::server();
		$names  = array( 'nginx' => 'Nginx', 'apache' => 'Apache', 'litespeed' => 'LiteSpeed', 'iis' => 'IIS' );
		$out[]  = array(
			'label' => __( 'Web server', 'terra-firma' ),
			'value' => $names[ $server ] ?? $server,
			'ok'    => true,
			'note'  => 'nginx' === $server ? __( 'Caching works as is. For the very fastest serving, add the Nginx rules under Server setup (optional).', 'terra-firma' ) : ( TF_Cache::is_apache() ? __( 'Server rules can be written to .htaccess automatically (Page Cache setting).', 'terra-firma' ) : '' ),
		);
		$dropin = TF_Cache::dropin_foreign();
		$out[]  = array(
			'label' => __( 'Cache drop-in (advanced-cache.php)', 'terra-firma' ),
			'value' => TF_Cache::dropin_is_ours() ? __( 'Terra Firma', 'terra-firma' ) : ( $dropin ? __( 'Another plugin', 'terra-firma' ) : __( 'None', 'terra-firma' ) ),
			'ok'    => ! $dropin && ( TF_Cache::dropin_is_ours() || ! TF_Settings::is_enabled( 'page_cache' ) || 'plugin' === TF_Settings::get_value( 'page_cache', 'mode', 'auto' ) ),
			'note'  => $dropin ? __( 'Another cache plugin owns it. Deactivate that plugin to switch Terra Firma to fast mode.', 'terra-firma' ) : ( TF_Settings::is_enabled( 'page_cache' ) && ! TF_Cache::dropin_is_ours() && 'plugin' !== TF_Settings::get_value( 'page_cache', 'mode', 'auto' ) ? __( 'Couldn’t install it — usually wp-content or wp-config.php isn’t writable. Compatible mode still caches.', 'terra-firma' ) : '' ),
		);
		$other = TF_Cache::other_cache_plugin();
		$out[] = array(
			'label' => __( 'Other cache plugins', 'terra-firma' ),
			'value' => $other ? $other : __( 'None', 'terra-firma' ),
			'ok'    => ! $other,
			'note'  => $other ? __( 'Two page caches fight each other. Keep one.', 'terra-firma' ) : '',
		);
		$host  = TF_Cache::host_cache();
		$out[] = array(
			'label' => __( 'Host cache', 'terra-firma' ),
			'value' => $host ? $host : __( 'None found', 'terra-firma' ),
			'ok'    => true,
			'note'  => $host ? __( 'Your host caches pages too. Terra Firma clears it when it clears its own; you can keep Page Cache off and use the other modules.', 'terra-firma' ) : '',
		);
		$oc    = TF_Object_Cache::summary();
		$ocv   = __( 'Not active', 'terra-firma' );
		$ocn   = '';
		if ( $oc['active'] ) {
			$ocv = $oc['by'] ? sprintf( __( 'Active (%s)', 'terra-firma' ), $oc['by'] ) : __( 'Active', 'terra-firma' );
			if ( isset( $oc['connected'] ) && ! $oc['connected'] ) {
				$ocv = __( 'Redis not answering', 'terra-firma' );
				$ocn = (string) $oc['error'];
			} elseif ( ! empty( $oc['stats']['hit_rate'] ) ) {
				$ocn = sprintf( __( '%s%% of lookups answered from Redis.', 'terra-firma' ), $oc['stats']['hit_rate'] );
			}
		} else {
			$rep = TF_Object_Cache::detect();
			$ocn = 'ready' === $rep['verdict']
				? __( 'Your server has Redis ready — turn on the Object Cache module to use it.', 'terra-firma' )
				: TF_Object_Cache::verdict_text( $rep['verdict'], $rep ) . ' ' . __( 'The Object Cache module shows what to install.', 'terra-firma' );
		}
		$out[] = array(
			'label' => __( 'Persistent object cache', 'terra-firma' ),
			'value' => $ocv,
			'ok'    => $oc['active'] && ! ( isset( $oc['connected'] ) && ! $oc['connected'] ),
			'note'  => $ocn,
		);
		$op    = function_exists( 'opcache_get_status' ) && is_array( @opcache_get_status( false ) ); // phpcs:ignore
		$out[] = array(
			'label' => 'PHP ' . PHP_VERSION . ' · OPcache',
			'value' => $op ? __( 'On', 'terra-firma' ) : __( 'Off', 'terra-firma' ),
			'ok'    => $op && version_compare( PHP_VERSION, '8.1', '>=' ),
			'note'  => ! $op ? __( 'OPcache keeps compiled PHP in memory — ask your host to turn it on.', 'terra-firma' ) : ( version_compare( PHP_VERSION, '8.1', '<' ) ? __( 'PHP 8.1 or newer is noticeably faster.', 'terra-firma' ) : '' ),
		);
		return $out;
	}

	public function reset_stats() {
		check_admin_referer( 'tf_perf_stats' );
		if ( current_user_can( 'manage_options' ) ) {
			TF_Cache::reset_stats();
		}
		wp_safe_redirect( $this->url() );
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Speed tests                                                         */
	/* ------------------------------------------------------------------ */

	private function view_speed() {
		$latest = TF_PSI::latest();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$show_id = isset( $_GET['test'] ) ? sanitize_key( wp_unslash( $_GET['test'] ) ) : '';
		$show    = $show_id ? TF_PSI::get( $show_id ) : ( $latest ? reset( $latest ) : null );
		?>
		<div class="tf-head-row">
			<form class="tf-row" id="tf-psi-form" onsubmit="return false">
				<select class="tf-input" id="tf-psi-url" style="max-width:420px">
					<?php foreach ( TF_Mod_Performance_Insights::watched() as $u ) : ?>
						<option value="<?php echo esc_attr( $u ); ?>"><?php echo esc_html( $u ); ?></option>
					<?php endforeach; ?>
				</select>
				<select class="tf-input" id="tf-psi-strategy" style="width:auto">
					<option value="mobile"><?php esc_html_e( 'Phone', 'terra-firma' ); ?></option>
					<option value="desktop"><?php esc_html_e( 'Desktop', 'terra-firma' ); ?></option>
				</select>
				<button type="button" class="tf-btn tf-btn-primary" id="tf-psi-run"><?php esc_html_e( 'Run speed test', 'terra-firma' ); ?></button>
			</form>
			<a class="tf-muted tf-small" href="<?php echo esc_url( admin_url( 'admin.php?page=terra-firma-modules#module-performance_insights' ) ); ?>"><?php esc_html_e( 'Choose pages to watch', 'terra-firma' ); ?></a>
		</div>
		<p class="tf-alert tf-alert-error" id="tf-psi-err" hidden></p>

		<?php if ( ! $show ) : ?>
			<section class="tf-panel"><p class="tf-muted" style="margin:0"><?php esc_html_e( 'No tests yet. Run one — Google loads the page like a visitor would and reports what slows it down. It takes about 30 seconds.', 'terra-firma' ); ?></p></section>
		<?php else : ?>
			<?php $this->result_view( $show ); ?>
		<?php endif; ?>

		<?php if ( count( TF_PSI::history() ) > 1 ) : ?>
			<section class="tf-panel tf-flush">
				<h2 class="tf-h3 tf-pad" style="margin:0"><?php esc_html_e( 'Test history', 'terra-firma' ); ?></h2>
				<table class="tf-table">
					<thead><tr><th><?php esc_html_e( 'Page', 'terra-firma' ); ?></th><th><?php esc_html_e( 'Device', 'terra-firma' ); ?></th><th><?php esc_html_e( 'Score', 'terra-firma' ); ?></th><th>LCP</th><th>CLS</th><th>TBT</th><th><?php esc_html_e( 'When', 'terra-firma' ); ?></th></tr></thead>
					<tbody>
						<?php foreach ( array_slice( TF_PSI::history(), 0, 20 ) as $r ) : ?>
							<tr<?php echo $show && $r['id'] === $show['id'] ? ' class="is-current"' : ''; ?>>
								<td><a href="<?php echo esc_url( $this->url( array( 'tab' => 'speed', 'test' => $r['id'] ) ) ); ?>"><?php echo esc_html( wp_make_link_relative( $r['url'] ) ); ?></a></td>
								<td><?php echo 'desktop' === $r['strategy'] ? esc_html__( 'Desktop', 'terra-firma' ) : esc_html__( 'Phone', 'terra-firma' ); ?></td>
								<td><span class="tf-score tf-perf-<?php echo esc_attr( $this->score_band( $r['score'] ) ); ?>"><?php echo null === $r['score'] ? '—' : (int) $r['score']; ?></span></td>
								<?php foreach ( array( 'lcp', 'cls', 'tbt' ) as $k ) : ?>
									<td class="tf-perf-<?php echo esc_attr( TF_PSI::band( $k, $r['lab'][ $k ] ?? null ) ); ?>"><?php echo esc_html( TF_PSI::fmt( $k, $r['lab'][ $k ] ?? null ) ); ?></td>
								<?php endforeach; ?>
								<td class="tf-muted"><?php echo esc_html( human_time_diff( (int) $r['time'] ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</section>
		<?php endif; ?>
		<script>
		jQuery( function ( $ ) {
			var nonce = <?php echo wp_json_encode( wp_create_nonce( 'tf_perf' ) ); ?>;
			$( '#tf-psi-run' ).on( 'click', function () {
				var $b = $( this ).prop( 'disabled', true ).text( <?php echo wp_json_encode( __( 'Testing… about 30 seconds', 'terra-firma' ) ); ?> );
				$( '#tf-psi-err' ).prop( 'hidden', true );
				$.ajax( { url: ajaxurl, method: 'POST', timeout: 120000, data: { action: 'tf_perf_test', nonce: nonce, url: $( '#tf-psi-url' ).val(), strategy: $( '#tf-psi-strategy' ).val() } } )
					.done( function ( r ) {
						if ( r && r.success ) { window.location = <?php echo wp_json_encode( $this->url( array( 'tab' => 'speed' ) ) ); ?> + '&test=' + r.data.id; return; }
						$( '#tf-psi-err' ).text( ( r && r.data && r.data.message ) || 'Error' ).prop( 'hidden', false );
						$b.prop( 'disabled', false ).text( <?php echo wp_json_encode( __( 'Run speed test', 'terra-firma' ) ); ?> );
					} )
					.fail( function ( x ) {
						$( '#tf-psi-err' ).text( ( x.responseJSON && x.responseJSON.data && x.responseJSON.data.message ) || <?php echo wp_json_encode( __( 'The test didn’t finish. Try again in a minute.', 'terra-firma' ) ); ?> ).prop( 'hidden', false );
						$b.prop( 'disabled', false ).text( <?php echo wp_json_encode( __( 'Run speed test', 'terra-firma' ) ); ?> );
					} );
			} );
			// Arrived from "Run a test": start right away, once.
			if ( /[?&]autorun=1/.test( window.location.search ) && $( '#tf-psi-run' ).length ) {
				if ( window.history && history.replaceState ) { history.replaceState( null, '', window.location.href.replace( /[?&]autorun=1/, '' ) ); }
				$( '#tf-psi-run' ).trigger( 'click' );
			}
			$( '#tf-ai-explain' ).on( 'click', function () {
				var $b = $( this ).prop( 'disabled', true ).text( <?php echo wp_json_encode( __( 'Thinking…', 'terra-firma' ) ); ?> ), $o = $( '#tf-ai-out' );
				$.post( ajaxurl, { action: 'tf_perf_explain', nonce: nonce, id: $b.data( 'id' ) } )
					.done( function ( r ) {
						$b.prop( 'disabled', false ).text( <?php echo wp_json_encode( __( 'Explain again', 'terra-firma' ) ); ?> );
						if ( ! r || ! r.success ) { $o.html( '' ).append( $( '<p class="tf-alert tf-alert-error">' ).text( ( r && r.data && r.data.message ) || 'Error' ) ); return; }
						$o.html( '' ).append( $( '<p class="tf-strong">' ).text( r.data.summary ) );
						var $ol = $( '<ol class="tf-ai-steps">' );
						$.each( r.data.steps, function ( i, s ) {
							$ol.append( $( '<li>' ).append( $( '<span class="tf-pill">' ).addClass( 'is-' + s.impact ).text( s.impact ), ' ', $( '<strong>' ).text( s.title ), $( '<div class="tf-muted tf-small">' ).text( s.detail ) ) );
						} );
						$o.append( $ol );
					} )
					.fail( function ( x ) {
						$b.prop( 'disabled', false ).text( <?php echo wp_json_encode( __( 'Explain with AI', 'terra-firma' ) ); ?> );
						$o.html( '' ).append( $( '<p class="tf-alert tf-alert-error">' ).text( ( x.responseJSON && x.responseJSON.data && x.responseJSON.data.message ) || 'Error' ) );
					} );
			} );
		} );
		</script>
		<?php
	}

	private function score_band( $s ) {
		if ( null === $s ) {
			return '';
		}
		return $s >= 90 ? 'good' : ( $s >= 50 ? 'ni' : 'poor' );
	}

	private function result_view( $r ) {
		$prev  = TF_PSI::previous( $r );
		$recs  = TF_PSI::recommendations( $r );
		$names = array( 'lcp' => __( 'Largest Contentful Paint', 'terra-firma' ), 'inp' => __( 'Interaction to Next Paint', 'terra-firma' ), 'cls' => __( 'Cumulative Layout Shift', 'terra-firma' ), 'fcp' => __( 'First Contentful Paint', 'terra-firma' ), 'tbt' => __( 'Total Blocking Time', 'terra-firma' ), 'ttfb' => __( 'Server response', 'terra-firma' ), 'si' => __( 'Speed Index', 'terra-firma' ) );
		?>
		<section class="tf-panel tf-psi">
			<div class="tf-psi-head">
				<div class="tf-gauge tf-perf-<?php echo esc_attr( $this->score_band( $r['score'] ) ); ?>" style="--v:<?php echo (int) $r['score']; ?>">
					<span><?php echo null === $r['score'] ? '—' : (int) $r['score']; ?></span>
				</div>
				<div class="tf-grow">
					<div class="tf-eyebrow"><?php echo 'desktop' === $r['strategy'] ? esc_html__( 'Desktop', 'terra-firma' ) : esc_html__( 'Phone', 'terra-firma' ); ?> · <?php echo esc_html( human_time_diff( (int) $r['time'] ) ); ?> <?php esc_html_e( 'ago', 'terra-firma' ); ?></div>
					<h2 class="tf-h2" style="margin:2px 0 4px"><a href="<?php echo esc_url( $r['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $r['url'] ); ?></a></h2>
					<?php if ( $prev && null !== $prev['score'] && null !== $r['score'] ) : ?>
						<?php $d = (int) $r['score'] - (int) $prev['score']; ?>
						<div class="tf-small <?php echo $d >= 0 ? 'tf-perf-good' : 'tf-perf-poor'; ?>">
							<?php
							/* translators: 1: change 2: time */
							echo esc_html( sprintf( __( '%1$s points since the test %2$s ago', 'terra-firma' ), ( $d >= 0 ? '+' : '' ) . $d, human_time_diff( (int) $prev['time'] ) ) );
							?>
						</div>
					<?php endif; ?>
				</div>
				<div>
					<button type="button" class="tf-btn" id="tf-ai-explain" data-id="<?php echo esc_attr( $r['id'] ); ?>" <?php disabled( ! TF_AI_Client::configured() ); ?>><?php esc_html_e( 'Explain with AI', 'terra-firma' ); ?></button>
					<?php if ( ! TF_AI_Client::configured() ) : ?>
						<div class="tf-muted tf-small"><a href="<?php echo esc_url( admin_url( 'admin.php?page=terra-firma-modules#module-ai_connection' ) ); ?>"><?php esc_html_e( 'Set up AI Connection', 'terra-firma' ); ?></a></div>
					<?php endif; ?>
				</div>
			</div>

			<div class="tf-vitals">
				<?php foreach ( array( 'lcp', 'cls', 'tbt', 'fcp', 'si', 'ttfb' ) as $k ) : ?>
					<?php $v = $r['lab'][ $k ] ?? null; ?>
					<div class="tf-vital tf-perf-<?php echo esc_attr( TF_PSI::band( $k, $v ) ); ?>">
						<div class="tf-muted tf-small"><?php echo esc_html( $names[ $k ] ); ?></div>
						<div class="tf-vital-n"><?php echo esc_html( TF_PSI::fmt( $k, $v ) ); ?></div>
					</div>
				<?php endforeach; ?>
			</div>
			<?php if ( $r['field'] ) : ?>
				<p class="tf-small tf-muted" style="margin:14px 0 6px"><strong><?php esc_html_e( 'Real visitors (Chrome, last 28 days):', 'terra-firma' ); ?></strong></p>
				<div class="tf-vitals">
					<?php foreach ( $r['field'] as $k => $f ) : ?>
						<div class="tf-vital tf-perf-<?php echo esc_attr( 'fast' === $f['category'] ? 'good' : ( 'average' === $f['category'] ? 'ni' : ( 'slow' === $f['category'] ? 'poor' : '' ) ) ); ?>">
							<div class="tf-muted tf-small"><?php echo esc_html( $names[ $k ] ?? strtoupper( $k ) ); ?></div>
							<div class="tf-vital-n"><?php echo esc_html( TF_PSI::fmt( $k, $f['value'] ) ); ?></div>
						</div>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
			<div id="tf-ai-out"></div>
		</section>

		<?php if ( $recs ) : ?>
			<section class="tf-panel">
				<h2 class="tf-h3"><?php esc_html_e( 'Fix with Terra Firma', 'terra-firma' ); ?></h2>
				<?php foreach ( $recs as $i => $rec ) : ?>
					<div class="tf-check">
						<span class="tf-dot is-todo" aria-hidden="true">!</span>
						<div class="tf-grow">
							<div class="tf-strong"><?php echo esc_html( $rec['title'] ); ?> <?php echo $rec['display'] ? '<span class="tf-muted tf-small">— ' . esc_html( $rec['display'] ) . '</span>' : ''; ?></div>
							<div class="tf-muted tf-small"><?php echo esc_html( $rec['label'] ); ?><?php echo $rec['risky'] ? ' · ' . esc_html__( 'Check sliders, menus and forms afterwards.', 'terra-firma' ) : ''; ?></div>
						</div>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="tf_perf_fix" />
							<input type="hidden" name="test" value="<?php echo esc_attr( $r['id'] ); ?>" />
							<input type="hidden" name="fix" value="<?php echo esc_attr( $rec['id'] ); ?>" />
							<?php wp_nonce_field( 'tf_perf_fix' ); ?>
							<button type="submit" class="tf-btn tf-btn-sm<?php echo $rec['risky'] ? '' : ' tf-btn-primary'; ?>"><?php esc_html_e( 'Turn on', 'terra-firma' ); ?></button>
						</form>
					</div>
				<?php endforeach; ?>
			</section>
		<?php endif; ?>

		<?php
		$fixes = TF_PSI::fixes();
		$other = array_filter( $r['issues'], function ( $i ) use ( $fixes ) { return ! isset( $fixes[ $i['id'] ] ); } );
		if ( $other ) :
			?>
			<section class="tf-panel">
				<h2 class="tf-h3"><?php esc_html_e( 'Other things Google flagged', 'terra-firma' ); ?></h2>
				<?php foreach ( array_slice( $other, 0, 10 ) as $i ) : ?>
					<div class="tf-check">
						<span class="tf-dot is-todo" aria-hidden="true">·</span>
						<div class="tf-grow"><div><?php echo esc_html( $i['title'] ); ?></div></div>
						<span class="tf-muted tf-small"><?php echo esc_html( $i['display'] ); ?></span>
					</div>
				<?php endforeach; ?>
				<p class="tf-muted tf-small" style="margin:10px 0 0"><?php esc_html_e( 'These usually come from the theme, page builder, images or other plugins. “Explain with AI” suggests where to start.', 'terra-firma' ); ?></p>
			</section>
		<?php endif; ?>
		<?php
	}

	public function apply_fix() {
		check_admin_referer( 'tf_perf_fix' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ) );
		}
		$test = isset( $_POST['test'] ) ? sanitize_key( wp_unslash( $_POST['test'] ) ) : '';
		$fix  = isset( $_POST['fix'] ) ? sanitize_text_field( wp_unslash( $_POST['fix'] ) ) : '';
		$r    = TF_PSI::get( $test );
		$msg  = __( 'Nothing to change.', 'terra-firma' );
		if ( $r ) {
			foreach ( TF_PSI::recommendations( $r ) as $rec ) {
				if ( $rec['id'] !== $fix ) {
					continue;
				}
				$base = array( $r['url'] => TF_Perf_Impact::snap( $r ) );
				foreach ( $rec['changes'] as $mid => $vals ) {
					$enabled = array_key_exists( 'enabled', $vals ) ? (bool) $vals['enabled'] : null;
					unset( $vals['enabled'] );
					/* translators: %s: Lighthouse audit title */
					TF_History::$context = sprintf( __( 'Speed test fix: %s', 'terra-firma' ), $rec['title'] );
					TF_Settings::save_module( $mid, $vals ? $vals : null, $enabled );
				}
				TF_Perf_Impact::record( $rec['changes'], 'fix', $rec['title'], '', 'mobile' === $r['strategy'] ? $base : null, $rec['label'] );
				$msg = __( 'Done. Clear the cache and run the test again to see the difference.', 'terra-firma' );
				if ( TF_Settings::is_enabled( 'page_cache' ) ) {
					$msg = __( 'Done — the cache was cleared. Run the test again in a minute to see the difference.', 'terra-firma' );
				}
			}
		}
		wp_safe_redirect( $this->url( array( 'tab' => 'speed', 'test' => $test, 'tf_msg' => rawurlencode( $msg ) ) ) );
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Server setup                                                        */
	/* ------------------------------------------------------------------ */

	private function view_server() {
		$server = TF_Cache::server();
		?>
		<section class="tf-panel">
			<h2 class="tf-h3"><?php esc_html_e( 'How Terra Firma serves cached pages', 'terra-firma' ); ?></h2>
			<ol class="tf-small" style="margin:0 0 0 18px;line-height:1.7">
				<li><?php esc_html_e( 'Any server: a small advanced-cache.php file sends cached pages before WordPress loads. Nothing to set up.', 'terra-firma' ); ?></li>
				<li><?php esc_html_e( 'If that file can’t be installed, Terra Firma serves from inside WordPress instead — slower, but it still works.', 'terra-firma' ); ?></li>
				<li><?php esc_html_e( 'Optional: let the web server send cached files itself, skipping PHP entirely. Use the rules below.', 'terra-firma' ); ?></li>
			</ol>
		</section>
		<section class="tf-panel">
			<div class="tf-row" style="justify-content:space-between">
				<h2 class="tf-h3" style="margin:0">Nginx <?php echo 'nginx' === $server ? '<span class="tf-pill is-approved">' . esc_html__( 'your server', 'terra-firma' ) . '</span>' : ''; ?></h2>
				<button type="button" class="tf-btn tf-btn-sm" data-copy="#tf-nginx"><?php esc_html_e( 'Copy', 'terra-firma' ); ?></button>
			</div>
			<p class="tf-muted tf-small"><?php esc_html_e( 'Add inside your site’s server { } block, replacing the existing “location / { try_files … }”, then reload Nginx (nginx -t && systemctl reload nginx). On managed hosts, send this to support.', 'terra-firma' ); ?></p>
			<pre class="tf-code-block" id="tf-nginx"><?php echo esc_html( TF_Cache::nginx_rules() ); ?></pre>
		</section>
		<section class="tf-panel">
			<div class="tf-row" style="justify-content:space-between">
				<h2 class="tf-h3" style="margin:0">Apache / LiteSpeed <?php echo TF_Cache::is_apache() ? '<span class="tf-pill is-approved">' . esc_html__( 'your server', 'terra-firma' ) . '</span>' : ''; ?></h2>
				<span class="tf-muted tf-small"><?php echo TF_Cache::htaccess_active() ? esc_html__( 'Written to .htaccess', 'terra-firma' ) : esc_html__( 'Not in .htaccess', 'terra-firma' ); ?></span>
			</div>
			<p class="tf-muted tf-small"><?php esc_html_e( 'Turn on “add .htaccess rules” in Page Cache and Terra Firma writes and removes these for you.', 'terra-firma' ); ?></p>
			<pre class="tf-code-block"><?php echo esc_html( implode( "\n", (array) TF_Cache::apache_rules() ) ); ?></pre>
		</section>
		<script>
		jQuery( function ( $ ) {
			$( '[data-copy]' ).on( 'click', function () {
				var $b = $( this ), t = $( $b.data( 'copy' ) ).text();
				( navigator.clipboard ? navigator.clipboard.writeText( t ) : Promise.reject() ).then( function () { $b.text( <?php echo wp_json_encode( __( 'Copied', 'terra-firma' ) ); ?> ); } );
			} );
		} );
		</script>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Agents                                                              */
	/* ------------------------------------------------------------------ */

	private function view_agents() {
		$abilities = array(
			'terra-firma/perf-status'           => __( 'Cache status, environment, settings, latest speed tests and recommended fixes. Read-only.', 'terra-firma' ),
			'terra-firma/perf-test-page'        => __( 'Runs a PageSpeed test on a page and returns scores, Core Web Vitals and fixes. Read-only.', 'terra-firma' ),
			'terra-firma/perf-clear-cache'      => __( 'Clears the whole cache or specific URLs (and Cloudflare); preload re-warms them.', 'terra-firma' ),
			'terra-firma/perf-propose-settings' => __( 'Suggests settings changes. They wait under AI approvals until you approve.', 'terra-firma' ),
		);
		?>
		<section class="tf-panel">
			<h2 class="tf-h3"><?php esc_html_e( 'What an agent can do', 'terra-firma' ); ?></h2>
			<?php foreach ( $abilities as $name => $desc ) : ?>
				<div class="tf-check">
					<code><?php echo esc_html( $name ); ?></code>
					<div class="tf-grow tf-muted tf-small"><?php echo esc_html( $desc ); ?></div>
				</div>
			<?php endforeach; ?>
			<p class="tf-muted tf-small" style="margin:12px 0 0"><?php esc_html_e( 'Agents act as the WordPress user they sign in as, and these tools need an administrator. API tokens and keys are never readable or settable by agents.', 'terra-firma' ); ?></p>
		</section>
		<section class="tf-panel">
			<h2 class="tf-h3"><?php esc_html_e( 'Connect', 'terra-firma' ); ?></h2>
			<?php if ( ! function_exists( 'wp_register_ability' ) ) : ?>
				<p class="tf-alert tf-alert-warn"><?php esc_html_e( 'Your WordPress doesn’t have the Abilities API yet. Update to WordPress 6.9 or newer.', 'terra-firma' ); ?></p>
			<?php endif; ?>
			<ol class="tf-small" style="margin:0 0 0 18px;line-height:1.7">
				<li><?php esc_html_e( 'Install and activate the official “MCP Adapter” plugin from WordPress.', 'terra-firma' ); ?></li>
				<li><?php esc_html_e( 'Create an application password for an administrator under Users → Profile.', 'terra-firma' ); ?></li>
				<li><?php esc_html_e( 'Add this to your AI app’s MCP settings (Claude Desktop, Cursor, VS Code…):', 'terra-firma' ); ?></li>
			</ol>
			<pre class="tf-code-block"><?php echo esc_html( wp_json_encode( array( 'mcpServers' => array( 'my-site' => array( 'command' => 'npx', 'args' => array( '-y', '@automattic/mcp-wordpress-remote@latest' ), 'env' => array( 'WP_API_URL' => rest_url( 'mcp/mcp-adapter-default-server' ), 'WP_API_USERNAME' => wp_get_current_user()->user_login, 'WP_API_PASSWORD' => 'your-application-password' ) ) ) ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ); ?></pre>
			<p class="tf-muted tf-small"><?php esc_html_e( 'Then ask something like: “Check my site’s speed and suggest Terra Firma settings to fix the biggest problem.”', 'terra-firma' ); ?></p>
		</section>
		<?php
	}
}

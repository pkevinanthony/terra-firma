<?php
/**
 * Terra Firma admin screens: Overview, Modules (with settings drawer), Presets,
 * History and Tools. Module switches and settings save over AJAX.
 */

defined( 'ABSPATH' ) || exit;

class TF_Admin {

	const SLUG = 'terra-firma';

	/** @var TF_Admin */
	public static $instance;

	private $pages = array();

	public function __construct() {
		self::$instance = $this;
		add_action( 'admin_menu', array( $this, 'menu' ), 9 );
		// Hide after WordPress has checked page access (removing during admin_menu
		// makes the pages unreachable), and keep the Terra Firma menu highlighted.
		add_action( 'admin_head', array( $this, 'hide_menus' ) );
		add_filter( 'submenu_file', array( $this, 'highlight' ), 10, 2 );
		add_action( 'admin_init', array( $this, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( TF_FILE ), array( $this, 'action_links' ) );

		add_action( 'wp_ajax_tf_toggle_module', array( $this, 'ajax_toggle' ) );
		add_action( 'wp_ajax_tf_save_module', array( $this, 'ajax_save' ) );
		add_action( 'wp_ajax_tf_upload_image', array( $this, 'ajax_upload_image' ) );
		add_action( 'wp_ajax_tf_quick_fix', array( $this, 'ajax_fix' ) );
		add_action( 'wp_ajax_tf_set_layout', array( $this, 'ajax_set_layout' ) );
		add_action( 'admin_post_tf_save_display', array( $this, 'save_display' ) );

		add_action( 'admin_post_tf_apply_preset', array( $this, 'apply_preset' ) );
		add_action( 'admin_post_tf_save_preset', array( $this, 'save_preset' ) );
		add_action( 'admin_post_tf_delete_preset', array( $this, 'delete_preset' ) );
		add_action( 'admin_post_tf_restore', array( $this, 'restore' ) );
		add_action( 'admin_post_tf_export', array( $this, 'export' ) );
		add_action( 'admin_post_tf_import', array( $this, 'import' ) );
	}

	private function tabs() {
		return array(
			self::SLUG              => __( 'Overview', 'terra-firma' ),
			self::SLUG . '-modules' => __( 'Modules', 'terra-firma' ),
			self::SLUG . '-presets' => __( 'Presets', 'terra-firma' ),
			self::SLUG . '-history' => __( 'History', 'terra-firma' ),
			self::SLUG . '-tools'   => __( 'Tools', 'terra-firma' ),
			self::SLUG . '-display' => __( 'Display', 'terra-firma' ),
		);
	}

	/** Monochrome mountain-and-horizon mark; WordPress recolours it to match the admin colour scheme. */
	public static function menu_icon() {
		return 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAyMCAyMCI+PHBhdGggZmlsbD0iYmxhY2siIGQ9Ik0xIDEuMDBIMTlWMS41MEgxWiBNMSAyLjA1SDE5VjIuNzVIMVogTTEgMy4zMEg5LjA1VjQuNDBMOS4xOSA0LjIwSDFaIE0xMC45NSAzLjMwVjQuNDBIMTlWNC4yMEgxMC44MVogTTEgNC44MEg4Ljc2TDcuOTMgNS45NUgxWiBNMTEuMjQgNC44MEgxOVY1Ljk1SDEyLjA3WiBNMSA2LjU1SDcuNTBMNi40OCA3Ljk1SDFaIE0xMi41MCA2LjU1SDE5VjcuOTVIMTMuNTJaIE0xIDguNjBINi4wMUw0LjgyIDEwLjI1SDFaIE0xMy45OSA4LjYwSDE5VjEwLjI1SDE1LjE4WiBNMSAxMC45MEg0LjM1TDIuOTggMTIuODBIMVogTTE1LjY1IDEwLjkwSDE5VjEyLjgwSDE3LjAyWiBNMTAuMDAgNC40MCBMNi43MSAxMS4wOCBMMTAuOTMgOC4xMSBMNS42NiAxNS4xMiBMMTEuOTQgOS43OCBMMTcuMzggMTQuNjAgTDE5LjQwIDE3LjQwIEgxOSBWMTkgSDEgVjE3LjQgSDAuNiBaIi8+PC9zdmc+';
	}

	public function menu() {
		$this->pages[] = add_menu_page( __( 'Terra Firma', 'terra-firma' ), __( 'Terra Firma', 'terra-firma' ), 'manage_options', self::SLUG, array( $this, 'render' ), self::menu_icon(), 81 );
		foreach ( $this->tabs() as $slug => $label ) {
			$this->pages[] = add_submenu_page( self::SLUG, $label . ' ‹ ' . __( 'Terra Firma', 'terra-firma' ), $label, 'manage_options', $slug, array( $this, 'render' ) );
		}
	}

	/** Keep "Overview" highlighted in the sidebar while on a hidden tab. */
	public function highlight( $submenu_file, $parent_file = '' ) {
		$page = $this->current_page();
		if ( self::SLUG === $parent_file && in_array( $page, array( self::SLUG . '-presets', self::SLUG . '-history', self::SLUG . '-tools', self::SLUG . '-display' ), true ) ) {
			return self::SLUG;
		}
		return $submenu_file;
	}

	/** Presets, History and Tools are reached through the tabs; keep the sidebar short. */
	public function hide_menus() {
		foreach ( array( '-presets', '-history', '-tools', '-display' ) as $s ) {
			remove_submenu_page( self::SLUG, self::SLUG . $s );
		}
	}

	public function register() {
		register_setting(
			'terra_firma_group',
			TF_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'TF_Settings', 'sanitize' ),
				'default'           => array( 'modules' => array() ),
			)
		);
	}

	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Overview', 'terra-firma' ) . '</a>' );
		return $links;
	}

	private function current_page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$p = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : self::SLUG;
		return isset( $this->tabs()[ $p ] ) ? $p : self::SLUG;
	}

	public function assets( $hook ) {
		if ( ! in_array( $hook, $this->pages, true ) ) {
			return;
		}
		self::enqueue_shell();
	}

	/* ------------------------------------------------------------------ */
	/* Page shell                                                          */
	/* ------------------------------------------------------------------ */

	/** Tab links shown in the header (SEO appears when its module is on). */
	public function nav_tabs() {
		$tabs = $this->tabs();
		$extra = array();
		if ( TF_Settings::is_enabled( 'seo_core' ) ) {
			$extra[ self::SLUG . '-seo' ] = __( 'SEO', 'terra-firma' );
		}
		if ( class_exists( 'TF_Perf_Admin' ) && TF_Perf_Admin::active() ) {
			$extra[ self::SLUG . '-performance' ] = __( 'Performance', 'terra-firma' );
		}
		if ( class_exists( 'TF_Sec_Admin' ) && TF_Sec_Admin::active() ) {
			$extra[ self::SLUG . '-security' ] = __( 'Security', 'terra-firma' );
		}
		if ( TF_Settings::is_enabled( 'backup_migration' ) ) {
			$extra[ self::SLUG . '-backups' ] = __( 'Backups', 'terra-firma' );
		}
		if ( TF_Settings::is_enabled( 'email_smtp' ) ) {
			$extra[ self::SLUG . '-email' ] = __( 'Email', 'terra-firma' );
		}
		if ( class_exists( 'TF_Files_Admin' ) && TF_Files_Admin::active() && TF_Files_Admin::allowed() ) {
			$extra[ self::SLUG . '-files' ] = __( 'Files', 'terra-firma' );
		}
		if ( ! TF_License::locked() ) {
			$extra[ self::SLUG . '-mcp' ] = __( 'AI Site Tuneup', 'terra-firma' );
		}
		if ( $extra ) {
			$tabs = array_slice( $tabs, 0, 2, true ) + $extra + array_slice( $tabs, 2, null, true );
		}
		if ( TF_License::enabled() ) {
			$tabs[ TF_License::PAGE ] = __( 'License', 'terra-firma' );
		}
		return $tabs;
	}

	/** Opening markup shared by every Terra Firma screen. */
	public function shell_start( $page ) {
		$modules = TF_Plugin::instance()->modules();
		$on      = 0;
		foreach ( $modules as $id => $m ) {
			$on += TF_Settings::is_enabled( $id ) ? 1 : 0;
		}
		?>
		<div class="wrap tf-app">
			<header class="tf-top">
				<div class="tf-brand">
					<span class="tf-logo" aria-hidden="true"><img src="<?php echo esc_url( TF_URL . 'assets/brand/mark.svg' ); ?>" alt="" width="44" height="44" /></span>
					<div>
						<h1 class="tf-h1"><?php esc_html_e( 'Terra Firma', 'terra-firma' ); ?></h1>
						<div class="tf-muted tf-small">
							<?php
							/* translators: 1: active modules 2: total 3: version */
							echo esc_html( sprintf( __( '%1$d of %2$d modules on · v%3$s', 'terra-firma' ), $on, count( $modules ), TF_VERSION ) );
							?>
						</div>
					</div>
				</div>
				<div class="tf-top-actions">
					<label class="tf-searchbox">
						<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
						<span class="screen-reader-text"><?php esc_html_e( 'Search modules', 'terra-firma' ); ?></span>
						<input type="search" class="tf-search" placeholder="<?php esc_attr_e( 'Search modules or settings…', 'terra-firma' ); ?>" data-target="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG . '-modules' ) ); ?>" />
						<kbd>/</kbd>
					</label>
					<a class="tf-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG . '-presets' ) ); ?>"><?php esc_html_e( 'Presets', 'terra-firma' ); ?></a>
				</div>
			</header>
			<hr class="wp-header-end" />

			<nav class="tf-tabs" aria-label="<?php esc_attr_e( 'Terra Firma sections', 'terra-firma' ); ?>">
				<?php foreach ( $this->nav_tabs() as $slug => $label ) : ?>
					<a class="tf-tab<?php echo $slug === $page ? ' is-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=' . $slug ) ); ?>" <?php echo $slug === $page ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>

			<?php if ( TF_License::locked() && TF_License::PAGE !== $page ) : ?>
				<div class="tf-locked">
					<span class="tf-locked-icon" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg></span>
					<div class="tf-grow"><strong><?php esc_html_e( 'Terra Firma is locked', 'terra-firma' ); ?></strong><br><?php esc_html_e( 'Every module is switched off until a license is activated. You can still change settings; they take effect on activation.', 'terra-firma' ); ?></div>
					<a class="tf-btn tf-btn-primary" href="<?php echo esc_url( TF_License::url() ); ?>"><?php esc_html_e( 'Activate license', 'terra-firma' ); ?></a>
				</div>
			<?php endif; ?>

			<?php $this->notices(); ?>
		<?php
	}

	public function shell_end() {
		?>
			<div class="tf-toast" role="status" aria-live="polite" hidden>
				<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#8FD1AE" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12l5 5 9-10"/></svg>
				<span class="tf-toast-text"></span>
				<button type="button" class="tf-toast-undo"><?php esc_html_e( 'Undo', 'terra-firma' ); ?></button>
			</div>
		</div>
		<?php
	}

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$page = $this->current_page();
		$this->shell_start( $page );
		switch ( $page ) {
			case self::SLUG . '-modules':
				$this->page_modules();
				break;
			case self::SLUG . '-presets':
				$this->page_presets();
				break;
			case self::SLUG . '-history':
				$this->page_history();
				break;
			case self::SLUG . '-tools':
				$this->page_tools();
				break;
			case self::SLUG . '-display':
				$this->page_display();
				break;
			default:
				$this->page_overview();
		}
		$this->shell_end();
	}

	/** Print a module's settings fields inside a normal page form (not the drawer). */
	public function render_settings( TF_Module $module ) {
		foreach ( $module->fields() as $field ) {
			$this->render_field( $module, $field, TF_OPTION . '[modules][' . $module->id . ']' );
		}
	}

	/** Is this URL in this site's media library folder? */
	private static function is_local_media( $url ) {
		$up = wp_get_upload_dir();
		return 0 === strpos( (string) $url, (string) $up['baseurl'] );
	}

	/** “Upload image” button on image fields: straight into the Media Library. */
	public function ajax_upload_image() {
		check_ajax_referer( 'tf_admin', 'nonce' );
		if ( ! current_user_can( 'upload_files' ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You can’t upload files.', 'terra-firma' ) ), 403 );
		}
		if ( empty( $_FILES['file']['name'] ) ) {
			wp_send_json_error( array( 'message' => __( 'No file received. It may be larger than the server allows.', 'terra-firma' ) ), 400 );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$check = wp_check_filetype_and_ext( $_FILES['file']['tmp_name'], sanitize_file_name( wp_unslash( $_FILES['file']['name'] ) ) ); // phpcs:ignore
		if ( empty( $check['type'] ) || 0 !== strpos( $check['type'], 'image/' ) ) {
			wp_send_json_error( array( 'message' => __( 'That isn’t an image WordPress accepts (JPG, PNG, GIF, WebP, AVIF or ICO; SVG only if your site allows it).', 'terra-firma' ) ), 400 );
		}
		$id = media_handle_upload( 'file', 0 );
		if ( is_wp_error( $id ) ) {
			wp_send_json_error( array( 'message' => $id->get_error_message() ), 400 );
		}
		wp_send_json_success( array( 'id' => $id, 'url' => wp_get_attachment_url( $id ) ) );
	}

	/** Enqueue the shared admin look on another screen (used by the SEO dashboard). */
	public static function enqueue_shell() {
		wp_enqueue_style( 'tf-admin', TF_URL . 'assets/admin.css', array(), TF_VERSION );
		if ( current_user_can( 'upload_files' ) ) {
			wp_enqueue_media(); // Media Library picker for image fields.
		}
		wp_enqueue_script( 'tf-admin', TF_URL . 'assets/admin.js', array( 'jquery', 'jquery-ui-sortable' ), TF_VERSION, true );
		wp_enqueue_script( 'tf-brand-studio', TF_URL . 'assets/brand-studio.js', array( 'jquery', 'tf-admin' ), TF_VERSION, true );
		wp_localize_script(
			'tf-admin',
			'TF',
			array(
				'ajax'   => admin_url( 'admin-ajax.php' ),
				'nonce'  => wp_create_nonce( 'tf_admin' ),
				'layout' => array(
					'mode'        => self::user_layout(),
					'allowSwitch' => (bool) self::ui()['allow_switch'],
					'bigPage'     => (bool) self::ui()['big_page'],
					'confirmOn'   => (bool) self::ui()['confirm_on'],
				),
				'i18n'   => array(
					'layoutSet' => __( 'Settings now open as: %s', 'terra-firma' ),
					'on'        => __( '%s is on', 'terra-firma' ),
					'off'       => __( '%s is off', 'terra-firma' ),
					'saved'     => __( '%s saved', 'terra-firma' ),
					'undo'      => __( 'Undo', 'terra-firma' ),
					'error'     => __( 'Something went wrong. Please reload and try again.', 'terra-firma' ),
					'unsaved'   => __( 'You have unsaved changes in this panel. Close anyway?', 'terra-firma' ),
					'copied'    => __( 'Copied', 'terra-firma' ),
					'saveOn'    => __( 'Save and turn on', 'terra-firma' ),
					'save'      => __( 'Save', 'terra-firma' ),
					'noMatch'   => __( 'No modules match.', 'terra-firma' ),
					'useImage'  => __( 'Use this image', 'terra-firma' ),
					'uploading' => __( 'Uploading…', 'terra-firma' ),
					'noImage'   => __( 'No image', 'terra-firma' ),
				),
			)
		);
	}

	private function notices() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$msg = isset( $_GET['tf_msg'] ) ? sanitize_key( wp_unslash( $_GET['tf_msg'] ) ) : '';
		$map = array(
			'imported'      => array( 'success', __( 'Settings imported.', 'terra-firma' ) ),
			'import_failed' => array( 'error', __( 'Import failed: that file is not a valid Terra Firma export.', 'terra-firma' ) ),
			'preset'        => array( 'success', __( 'Preset applied. Undo it any time from History.', 'terra-firma' ) ),
			'preset_saved'  => array( 'success', __( 'Your setup was saved as a preset.', 'terra-firma' ) ),
			'preset_gone'   => array( 'success', __( 'Preset deleted.', 'terra-firma' ) ),
			'restored'      => array( 'success', __( 'Settings restored.', 'terra-firma' ) ),
			'restore_fail'  => array( 'error', __( 'That history entry no longer exists.', 'terra-firma' ) ),
			'display'       => array( 'success', __( 'Display settings saved.', 'terra-firma' ) ),
			'display_mine'  => array( 'success', __( 'You’re back on the site default.', 'terra-firma' ) ),
		);
		if ( isset( $map[ $msg ] ) ) {
			printf( '<div class="notice notice-%1$s is-dismissible tf-keep"><p>%2$s</p></div>', esc_attr( $map[ $msg ][0] ), esc_html( $map[ $msg ][1] ) );
		}
		do_action( 'terra_firma_settings_notices' );
	}

	private function icon( $name, $color = 'currentColor', $size = 14 ) {
		$paths = array(
			'check' => '<path d="M5 12l5 5 9-10"/>',
			'alert' => '<path d="M12 7v6"/><path d="M12 17h.01"/>',
			'warn'  => '<path d="M12 3l10 18H2L12 3z"/><path d="M12 10v5"/><path d="M12 18h.01"/>',
			'close' => '<path d="M6 6l12 12M18 6L6 18"/>',
			'pen'   => '<path d="M4 20h16"/><path d="M6 16l9-9 3 3-9 9H6v-3z"/>',
			'briefcase' => '<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>',
			'people' => '<circle cx="9" cy="8" r="3.5"/><path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7"/><path d="M18 14c2 .6 3 2.8 3 6"/>',
			'shield' => '<path d="M12 3l8 3v6c0 4.5-3.4 8-8 9-4.6-1-8-4.5-8-9V6l8-3z"/><path d="M9 12l2 2 4-4"/>',
			'star'  => '<path d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1L3.2 9.5l6.1-.9z"/>',
		);
		return '<svg width="' . (int) $size . '" height="' . (int) $size . '" viewBox="0 0 24 24" fill="none" stroke="' . esc_attr( $color ) . '" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ( $paths[ $name ] ?? '' ) . '</svg>';
	}

	/* ------------------------------------------------------------------ */
	/* Overview                                                            */
	/* ------------------------------------------------------------------ */

	private function page_overview() {
		$checks = TF_Health::checks();
		$score  = TF_Health::score( $checks );
		$todo   = count( array_filter( $checks, function ( $c ) { return ! $c['ok']; } ) );
		$circ   = 2 * M_PI * 44;
		$dash   = round( $circ * $score / 100, 1 );
		$last   = TF_Health::last_backup();
		list( $locks, $ips ) = TF_Health::lockouts_week();
		?>
		<div class="tf-grid-4">
			<section class="tf-panel tf-span-2 tf-health">
				<svg width="104" height="104" viewBox="0 0 104 104" role="img" aria-label="<?php echo esc_attr( sprintf( /* translators: %d: score */ __( 'Site health %d out of 100', 'terra-firma' ), $score ) ); ?>">
					<circle cx="52" cy="52" r="44" fill="none" stroke="#E6EBE6" stroke-width="10"/>
					<circle cx="52" cy="52" r="44" fill="none" stroke="#EC6B29" stroke-width="10" stroke-linecap="round" stroke-dasharray="<?php echo esc_attr( $dash . ' ' . round( $circ, 1 ) ); ?>" transform="rotate(-90 52 52)"/>
					<text x="52" y="60" text-anchor="middle" font-size="26" font-weight="700" fill="#1C1F1D"><?php echo (int) $score; ?></text>
				</svg>
				<div>
					<div class="tf-eyebrow"><?php esc_html_e( 'Security health', 'terra-firma' ); ?></div>
					<div class="tf-h2">
						<?php
						echo esc_html( TF_Health::verdict( $score ) );
						if ( $todo ) {
							/* translators: %d: count */
							echo ' — ' . esc_html( sprintf( _n( '%d quick win left', '%d quick wins left', $todo, 'terra-firma' ), $todo ) );
						}
						?>
					</div>
					<div class="tf-muted"><?php echo $todo ? esc_html__( 'Most fixes are one click. Each one is recorded in History, so it can be undone.', 'terra-firma' ) : esc_html__( 'Every item on the checklist is done.', 'terra-firma' ); ?></div>
				</div>
			</section>
			<section class="tf-panel tf-stat">
				<div class="tf-eyebrow"><?php esc_html_e( 'Last backup', 'terra-firma' ); ?></div>
				<?php if ( $last ) : ?>
					<div class="tf-big"><?php echo esc_html( sprintf( /* translators: %s: time */ __( '%s ago', 'terra-firma' ), human_time_diff( $last ) ) ); ?></div>
					<div class="tf-muted tf-small"><?php echo esc_html( ucfirst( (string) TF_Settings::get_value( 'database_backup', 'schedule', 'off' ) ) ); ?> · <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG . '-modules#module-database_backup' ) ); ?>"><?php esc_html_e( 'Backups', 'terra-firma' ); ?></a></div>
				<?php else : ?>
					<div class="tf-big"><?php esc_html_e( 'None yet', 'terra-firma' ); ?></div>
					<div class="tf-muted tf-small"><a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG . '-modules#module-database_backup' ) ); ?>"><?php esc_html_e( 'Set up database backups', 'terra-firma' ); ?></a></div>
				<?php endif; ?>
			</section>
			<section class="tf-panel tf-stat">
				<div class="tf-eyebrow"><?php esc_html_e( 'Lockouts this week', 'terra-firma' ); ?></div>
				<?php if ( TF_Settings::is_enabled( 'limit_login_attempts' ) ) : ?>
					<div class="tf-big"><?php echo (int) $locks; ?></div>
					<div class="tf-muted tf-small">
						<?php
						/* translators: %d: IP count */
						echo esc_html( sprintf( _n( 'from %d IP address', 'from %d IP addresses', $ips, 'terra-firma' ), $ips ) );
						?>
					</div>
				<?php else : ?>
					<div class="tf-big">—</div>
					<div class="tf-muted tf-small"><?php esc_html_e( 'Limit Login Attempts is off', 'terra-firma' ); ?></div>
				<?php endif; ?>
			</section>
		</div>

		<div class="tf-grid-5">
			<section class="tf-panel tf-span-3">
				<h2 class="tf-h3"><?php esc_html_e( 'Security checklist', 'terra-firma' ); ?></h2>
				<?php foreach ( $checks as $c ) : ?>
					<div class="tf-check">
						<span class="tf-dot <?php echo $c['ok'] ? 'is-ok' : 'is-todo'; ?>"><?php echo $this->icon( $c['ok'] ? 'check' : 'alert', $c['ok'] ? '#2F7470' : '#9A5B0B' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
						<div class="tf-grow">
							<div class="tf-strong"><?php echo esc_html( $c['label'] ); ?></div>
							<div class="tf-muted tf-small"><?php echo esc_html( $c['detail'] ); ?></div>
						</div>
						<?php if ( $c['ok'] ) : ?>
							<span class="tf-done"><?php esc_html_e( 'Done', 'terra-firma' ); ?></span>
						<?php elseif ( 'link' === $c['action'] ) : ?>
							<a class="tf-btn tf-btn-primary tf-btn-sm" href="<?php echo esc_url( $c['href'] ); ?>"><?php echo esc_html( $c['button'] ); ?></a>
						<?php else : ?>
							<button type="button" class="tf-btn tf-btn-primary tf-btn-sm tf-fix" data-fix="<?php echo esc_attr( $c['id'] ); ?>" data-confirm="<?php echo esc_attr( $c['confirm'] ?? '' ); ?>"><?php echo esc_html( $c['button'] ); ?></button>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</section>

			<div class="tf-span-2 tf-stack">
				<section class="tf-panel">
					<h2 class="tf-h3"><?php esc_html_e( 'Needs attention', 'terra-firma' ); ?></h2>
					<?php
					$items = TF_Health::attention();
					if ( ! $items ) {
						echo '<p class="tf-muted">' . esc_html__( 'All clear. Nothing needs your attention.', 'terra-firma' ) . '</p>';
					}
					foreach ( $items as $a ) {
						printf(
							'<div class="tf-alert tf-alert-%1$s"><strong>%2$s</strong> %3$s <a href="%4$s">%5$s</a></div>',
							esc_attr( $a[0] ),
							esc_html( $a[1] ),
							esc_html( $a[2] ),
							esc_url( $a[3] ),
							esc_html( $a[4] )
						);
					}
					?>
				</section>
				<section class="tf-panel">
					<h2 class="tf-h3"><?php esc_html_e( 'Recent changes', 'terra-firma' ); ?></h2>
					<?php
					$hist = array_slice( TF_History::all(), 0, 4 );
					if ( ! $hist ) {
						echo '<p class="tf-muted">' . esc_html__( 'Changes you make will show up here.', 'terra-firma' ) . '</p>';
					}
					foreach ( $hist as $h ) {
						$u = get_userdata( (int) $h['user'] );
						printf(
							'<div class="tf-change"><span><strong>%1$s</strong> %2$s</span><span class="tf-muted">%3$s</span></div>',
							esc_html( $u ? $u->display_name : __( 'System', 'terra-firma' ) ),
							esc_html( preg_match( '/^\p{Lu}\p{Ll}/u', (string) $h['summary'] ) ? lcfirst( $h['summary'] ) : $h['summary'] ), // Keep acronyms like "AI".
							esc_html( sprintf( /* translators: %s: time */ __( '%s ago', 'terra-firma' ), human_time_diff( $h['time'] ) ) )
						);
					}
					?>
					<a class="tf-strong-link" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG . '-history' ) ); ?>"><?php esc_html_e( 'See full history and restore →', 'terra-firma' ); ?></a>
				</section>
			</div>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Modules                                                             */
	/* ------------------------------------------------------------------ */

	private function settings_html( TF_Module $module ) {
		ob_start();
		$base = TF_OPTION . '[modules][' . $module->id . ']';
		foreach ( $module->fields() as $field ) {
			$this->render_field( $module, $field, $base );
		}
		$fields = ob_get_clean();
		ob_start();
		$module->card_extra();
		$extra = trim( (string) ob_get_clean() );
		return array( $fields, $extra );
	}

	private function status_line( $id ) {
		switch ( $id ) {
			case 'limit_login_attempts':
				list( $n ) = TF_Health::lockouts_week();
				/* translators: %d: count */
				return sprintf( _n( '%d lockout this week', '%d lockouts this week', $n, 'terra-firma' ), $n );
			case 'database_backup':
				$t = TF_Health::last_backup();
				/* translators: %s: time */
				return $t ? sprintf( __( 'Last backup %s ago', 'terra-firma' ), human_time_diff( $t ) ) : __( 'No backups yet', 'terra-firma' );
			case 'change_login_url':
				$s = (string) TF_Settings::get_value( $id, 'slug', '' );
				/* translators: %s: slug */
				return $s ? sprintf( __( 'Login at /%s/', 'terra-firma' ), $s ) : '';
			case 'redirect_manager':
				$n = count( (array) TF_Settings::get_value( $id, 'rules', array() ) );
				/* translators: %d: count */
				return sprintf( _n( '%d rule', '%d rules', $n, 'terra-firma' ), $n );
			case 'code_snippets':
				$n = count( (array) get_option( 'tf_snippets_active', array() ) );
				/* translators: %d: count */
				return sprintf( _n( '%d active snippet', '%d active snippets', $n, 'terra-firma' ), $n );
		}
		return '';
	}

	private function page_modules() {
		$cats    = TF_Plugin::categories();
		$recent  = array_flip( TF_History::recently_changed() );
		$all     = TF_Plugin::instance()->modules();
		$counts  = array_fill_keys( array_keys( $cats ), 0 );
		foreach ( $all as $m ) {
			$counts[ isset( $counts[ $m->category ] ) ? $m->category : 'utilities' ]++;
			foreach ( (array) $m->also as $also ) {
				if ( isset( $counts[ $also ] ) && $also !== $m->category ) {
					$counts[ $also ]++;
				}
			}
		}
		uasort(
			$all,
			function ( $a, $b ) {
				return strcasecmp( $a->title(), $b->title() );
			}
		);
		?>
		<div class="tf-modules tf-layout-<?php echo esc_attr( self::user_layout() ); ?>">
			<nav class="tf-cats tf-panel" aria-label="<?php esc_attr_e( 'Categories', 'terra-firma' ); ?>">
				<button type="button" class="tf-cat is-active" data-cat=""><?php esc_html_e( 'All modules', 'terra-firma' ); ?> <span><?php echo (int) count( $all ); ?></span></button>
				<?php foreach ( $cats as $slug => $label ) : ?>
					<button type="button" class="tf-cat" data-cat="<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $label ); ?> <span><?php echo (int) $counts[ $slug ]; ?></span></button>
				<?php endforeach; ?>
			</nav>

			<div class="tf-modules-main">
				<div class="tf-chips" role="group" aria-label="<?php esc_attr_e( 'Filter', 'terra-firma' ); ?>">
					<button type="button" class="tf-chip is-active" data-filter="all" aria-pressed="true"><?php esc_html_e( 'All', 'terra-firma' ); ?> <span class="tf-chip-n"></span></button>
					<button type="button" class="tf-chip" data-filter="on" aria-pressed="false"><?php esc_html_e( 'On', 'terra-firma' ); ?> <span class="tf-chip-n"></span></button>
					<button type="button" class="tf-chip" data-filter="off" aria-pressed="false"><?php esc_html_e( 'Off', 'terra-firma' ); ?> <span class="tf-chip-n"></span></button>
					<button type="button" class="tf-chip" data-filter="risky" aria-pressed="false"><?php esc_html_e( 'Use with care', 'terra-firma' ); ?> <span class="tf-chip-n"></span></button>
					<button type="button" class="tf-chip" data-filter="recent" aria-pressed="false"><?php esc_html_e( 'Recently changed', 'terra-firma' ); ?> <span class="tf-chip-n"></span></button>
					<?php $this->layout_switcher(); ?>
				</div>

				<div class="tf-listwrap">
				<div class="tf-list tf-panel tf-flush">
					<?php
					foreach ( $all as $id => $m ) {
						$this->module_row( $m, isset( $recent[ $id ] ) );
					}
					?>
					<p class="tf-nomatch tf-muted" hidden><?php esc_html_e( 'No modules match.', 'terra-firma' ); ?></p>
				</div>
				<section class="tf-drawer tf-host tf-pane" hidden aria-labelledby="tf-pane-title">
					<p class="tf-pane-empty tf-muted"><?php esc_html_e( 'Pick a module to see its settings here. The up and down arrow keys move between modules.', 'terra-firma' ); ?></p>
					<?php $this->host_inner( 'tf-pane-title', false ); ?>
				</section>
				</div>
				<p class="tf-muted tf-small">
					<?php esc_html_e( 'Switches save instantly.', 'terra-firma' ); ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG . '-display' ) ); ?>"><?php esc_html_e( 'Change how settings open', 'terra-firma' ); ?></a>
				</p>
			</div>
		</div>

		<section class="tf-drawer tf-host tf-page" hidden aria-labelledby="tf-page-title">
			<button type="button" class="tf-link-btn tf-page-back">&larr; <?php esc_html_e( 'All modules', 'terra-firma' ); ?></button>
			<?php $this->host_inner( 'tf-page-title', false ); ?>
		</section>

		<template class="tf-host-tpl">
			<div class="tf-drawer tf-host tf-host-expand" role="region">
				<?php $this->host_inner( '', false ); ?>
			</div>
		</template>

		<div class="tf-overlay" hidden></div>
		<aside class="tf-drawer tf-side" hidden aria-labelledby="tf-drawer-title" role="dialog" aria-modal="true">
			<?php $this->host_inner( 'tf-drawer-title', true ); ?>
		</aside>
		<?php
	}
	/** Head, body and footer shared by every place settings can open. */
	private function host_inner( $title_id, $close ) {
		?>
		<div class="tf-drawer-head">
			<div class="tf-grow">
				<div class="tf-eyebrow tf-drawer-cat"></div>
				<h2 <?php echo $title_id ? 'id="' . esc_attr( $title_id ) . '"' : ''; ?> class="tf-h2 tf-drawer-title"></h2>
				<div class="tf-muted tf-drawer-desc"></div>
			</div>
			<?php if ( $close ) : ?>
				<button type="button" class="tf-icon-btn tf-drawer-close" aria-label="<?php esc_attr_e( 'Close', 'terra-firma' ); ?>"><?php echo $this->icon( 'close', '#1C1F1D', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput ?></button>
			<?php endif; ?>
		</div>
		<div class="tf-drawer-body"></div>
		<div class="tf-drawer-foot">
			<span class="tf-drawer-msg tf-small" aria-live="polite"></span>
			<div class="tf-row">
				<button type="button" class="tf-btn tf-drawer-cancel"><?php esc_html_e( 'Cancel', 'terra-firma' ); ?></button>
				<button type="button" class="tf-btn tf-btn-primary tf-drawer-save"><?php esc_html_e( 'Save', 'terra-firma' ); ?></button>
			</div>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Settings layout (Display)                                           */
	/* ------------------------------------------------------------------ */

	/** The ways module settings can open: name, description, short label. */
	public static function layouts() {
		return array(
			'expand' => array( __( 'Expand in place', 'terra-firma' ), __( 'Settings open inside the module’s row.', 'terra-firma' ), __( 'Expand', 'terra-firma' ) ),
			'cards'  => array( __( 'Cards', 'terra-firma' ), __( 'A grid of cards with the main setting on each. The rest opens as a full page.', 'terra-firma' ), __( 'Cards', 'terra-firma' ) ),
			'split'  => array( __( 'Split view', 'terra-firma' ), __( 'Modules on the left, settings on the right. Arrow keys move between modules.', 'terra-firma' ), __( 'Split', 'terra-firma' ) ),
			'page'   => array( __( 'Full page', 'terra-firma' ), __( 'Each module opens on its own page. The browser’s Back button returns to the list.', 'terra-firma' ), __( 'Full page', 'terra-firma' ) ),
			'popup'  => array( __( 'Pop-up', 'terra-firma' ), __( 'Settings open in a window in the middle of the screen.', 'terra-firma' ), __( 'Pop-up', 'terra-firma' ) ),
			'drawer' => array( __( 'Side panel (classic)', 'terra-firma' ), __( 'The original panel that slides in from the right.', 'terra-firma' ), __( 'Side panel', 'terra-firma' ) ),
		);
	}

	/** Site-wide Display settings. */
	public static function ui() {
		$ui = get_option( 'tf_ui', array() );
		$ui = wp_parse_args(
			is_array( $ui ) ? $ui : array(),
			array(
				'layout'       => 'split',
				'allow_switch' => 1,
				'big_page'     => 1,
				'confirm_on'   => 0,
			)
		);
		if ( ! isset( self::layouts()[ $ui['layout'] ] ) ) {
			$ui['layout'] = 'split';
		}
		return $ui;
	}

	/** The layout this person sees: their own pick when switching is allowed, else the site default. */
	public static function user_layout() {
		$ui = self::ui();
		if ( $ui['allow_switch'] ) {
			$mine = (string) get_user_meta( get_current_user_id(), 'tf_layout', true );
			if ( isset( self::layouts()[ $mine ] ) ) {
				return $mine;
			}
		}
		return $ui['layout'];
	}

	private function layout_switcher() {
		if ( ! self::ui()['allow_switch'] ) {
			return;
		}
		$mine = self::user_layout();
		?>
		<div class="tf-layouts" role="group" aria-label="<?php esc_attr_e( 'How settings open', 'terra-firma' ); ?>">
			<?php foreach ( self::layouts() as $key => $l ) : ?>
				<button type="button" class="tf-layout-btn<?php echo $key === $mine ? ' is-active' : ''; ?>" data-layout="<?php echo esc_attr( $key ); ?>" aria-pressed="<?php echo $key === $mine ? 'true' : 'false'; ?>" title="<?php echo esc_attr( $l[1] ); ?>"><?php echo esc_html( $l[2] ); ?></button>
			<?php endforeach; ?>
		</div>
		<?php
	}

	public function ajax_set_layout() {
		if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( 'tf_admin', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session expired. Please reload the page.', 'terra-firma' ) ), 403 );
		}
		$layout = isset( $_POST['layout'] ) ? sanitize_key( wp_unslash( $_POST['layout'] ) ) : '';
		if ( ! self::ui()['allow_switch'] || ! isset( self::layouts()[ $layout ] ) ) {
			wp_send_json_error( array( 'message' => __( 'That layout can’t be chosen here.', 'terra-firma' ) ), 400 );
		}
		update_user_meta( get_current_user_id(), 'tf_layout', $layout );
		wp_send_json_success( array( 'layout' => $layout ) );
	}

	public function save_display() {
		$this->guard( 'tf_save_display' );
		// phpcs:disable WordPress.Security.NonceVerification -- checked in guard().
		if ( ! empty( $_POST['reset_mine'] ) ) {
			delete_user_meta( get_current_user_id(), 'tf_layout' );
			$this->back( self::SLUG . '-display', 'display_mine' );
		}
		$layout = isset( $_POST['layout'] ) ? sanitize_key( wp_unslash( $_POST['layout'] ) ) : 'split';
		update_option(
			'tf_ui',
			array(
				'layout'       => isset( self::layouts()[ $layout ] ) ? $layout : 'split',
				'allow_switch' => empty( $_POST['allow_switch'] ) ? 0 : 1,
				'big_page'     => empty( $_POST['big_page'] ) ? 0 : 1,
				'confirm_on'   => empty( $_POST['confirm_on'] ) ? 0 : 1,
			),
			false
		);
		// phpcs:enable
		$this->back( self::SLUG . '-display', 'display' );
	}

	private function page_display() {
		$ui   = self::ui();
		$mine = (string) get_user_meta( get_current_user_id(), 'tf_layout', true );
		$all  = self::layouts();
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="tf-display">
			<input type="hidden" name="action" value="tf_save_display" />
			<?php wp_nonce_field( 'tf_save_display' ); ?>
			<section class="tf-panel">
				<h2 class="tf-h3"><?php esc_html_e( 'How module settings open', 'terra-firma' ); ?></h2>
				<p class="tf-muted"><?php esc_html_e( 'The default for everyone on this site.', 'terra-firma' ); ?></p>
				<fieldset class="tf-lay-grid">
					<legend class="screen-reader-text"><?php esc_html_e( 'Settings layout', 'terra-firma' ); ?></legend>
					<?php foreach ( $all as $key => $l ) : ?>
						<label class="tf-lay-opt">
							<span class="tf-lay-thumb tf-lay-thumb-<?php echo esc_attr( $key ); ?>" aria-hidden="true"><i></i><i></i><i></i><i></i></span>
							<span class="tf-lay-name"><input type="radio" name="layout" value="<?php echo esc_attr( $key ); ?>" <?php checked( $ui['layout'], $key ); ?> /> <?php echo esc_html( $l[0] ); ?></span>
							<?php if ( 'split' === $key ) : ?>
								<span><span class="tf-badge tf-badge-info"><?php esc_html_e( 'Recommended', 'terra-firma' ); ?></span></span>
							<?php endif; ?>
							<span class="tf-muted tf-small"><?php echo esc_html( $l[1] ); ?></span>
						</label>
					<?php endforeach; ?>
				</fieldset>
			</section>
			<section class="tf-panel">
				<h2 class="tf-h3"><?php esc_html_e( 'Rules', 'terra-firma' ); ?></h2>
				<label class="tf-check"><input type="checkbox" name="allow_switch" value="1" <?php checked( (bool) $ui['allow_switch'] ); ?> /><span><strong><?php esc_html_e( 'Let each person switch', 'terra-firma' ); ?></strong><br><span class="tf-muted tf-small"><?php esc_html_e( 'A layout control sits above the module list, and each person’s choice is remembered.', 'terra-firma' ); ?></span></span></label>
				<label class="tf-check"><input type="checkbox" name="big_page" value="1" <?php checked( (bool) $ui['big_page'] ); ?> /><span><strong><?php esc_html_e( 'Big modules always open as a full page', 'terra-firma' ); ?></strong><br><span class="tf-muted tf-small"><?php esc_html_e( 'Modules with large settings screens, such as the Store tools, Login & Admin Theme and Branded Emails, get the room they need whatever the layout.', 'terra-firma' ); ?></span></span></label>
				<label class="tf-check"><input type="checkbox" name="confirm_on" value="1" <?php checked( (bool) $ui['confirm_on'] ); ?> /><span><strong><?php esc_html_e( 'Confirm before turning a module on', 'terra-firma' ); ?></strong><br><span class="tf-muted tf-small"><?php esc_html_e( 'Switching on a module that has settings opens them in a pop-up first, with “Save and turn on”. Modules marked “Use with care” always ask.', 'terra-firma' ); ?></span></span></label>
				<p class="tf-muted tf-small"><?php esc_html_e( 'On phones and narrow windows, settings always expand in place.', 'terra-firma' ); ?></p>
			</section>
			<p><button type="submit" class="tf-btn tf-btn-primary"><?php esc_html_e( 'Save', 'terra-firma' ); ?></button></p>
		</form>
		<?php if ( $ui['allow_switch'] && isset( $all[ $mine ] ) && $mine !== $ui['layout'] ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="tf-panel tf-row tf-display-mine">
				<input type="hidden" name="action" value="tf_save_display" />
				<input type="hidden" name="reset_mine" value="1" />
				<?php wp_nonce_field( 'tf_save_display' ); ?>
				<span class="tf-grow">
					<?php
					/* translators: %s: layout name */
					echo esc_html( sprintf( __( 'You picked “%s” for yourself, so the default above doesn’t apply to you.', 'terra-firma' ), $all[ $mine ][0] ) );
					?>
				</span>
				<button type="submit" class="tf-btn"><?php esc_html_e( 'Use the site default', 'terra-firma' ); ?></button>
			</form>
		<?php endif; ?>
		<?php
	}

	private function module_row( TF_Module $m, $recent ) {
		$id       = $m->id;
		$on       = TF_Settings::is_on( $id );
		$risk     = TF_Meta::risk( $id );
		$conflict = TF_Meta::conflicts( $id );
		$cats     = TF_Plugin::categories();
		list( $fields, $extra ) = $this->settings_html( $m );
		$has      = '' !== trim( $fields ) || '' !== $extra;
		$status   = $on ? $this->status_line( $id ) : '';
		$search   = strtolower( $m->title() . ' ' . wp_strip_all_tags( $m->description() ) . ' ' . wp_strip_all_tags( $fields ) );
		?>
		<div class="tf-row-module" id="module-<?php echo esc_attr( $id ); ?>"
			data-id="<?php echo esc_attr( $id ); ?>"
			data-cat="<?php echo esc_attr( $m->category ); ?>"
			data-cats="<?php echo esc_attr( implode( ' ', array_unique( array_merge( array( $m->category ), (array) $m->also ) ) ) ); ?>"
			data-cat-label="<?php echo esc_attr( $cats[ $m->category ] ?? '' ); ?>"
			data-wide="<?php echo $m->wide ? '1' : '0'; ?>"
			data-on="<?php echo $on ? '1' : '0'; ?>"
			data-risky="<?php echo $risk ? '1' : '0'; ?>"
			data-recent="<?php echo $recent ? '1' : '0'; ?>"
			data-search="<?php echo esc_attr( $search ); ?>">
			<div class="tf-grow">
				<div class="tf-row-title">
					<span class="tf-strong tf-module-title"><?php echo esc_html( $m->title() ); ?></span>
					<?php if ( $risk ) : ?>
						<span class="tf-badge tf-badge-warn"><?php echo esc_html( $risk['label'] ); ?></span>
					<?php endif; ?>
					<?php if ( $conflict ) : ?>
						<span class="tf-badge tf-badge-info">
							<?php
							/* translators: %s: plugin name */
							echo esc_html( sprintf( __( '%s does this too', 'terra-firma' ), $conflict[0] ) );
							?>
						</span>
					<?php endif; ?>
				</div>
				<div class="tf-muted tf-small tf-module-desc"><?php echo wp_kses_post( $m->description() ); ?><?php echo $status ? ' · <span class="tf-status-line">' . esc_html( $status ) . '</span>' : ''; ?></div>
			</div>
			<?php $this->quick_field( $m ); ?>
			<?php if ( $has ) : ?>
				<button type="button" class="tf-link-btn tf-open" aria-label="<?php /* translators: %s: module */ echo esc_attr( sprintf( __( '%s settings', 'terra-firma' ), $m->title() ) ); ?>"><?php esc_html_e( 'Settings →', 'terra-firma' ); ?></button>
			<?php endif; ?>
			<button type="button" role="switch" class="tf-switch" aria-checked="<?php echo $on ? 'true' : 'false'; ?>" aria-label="<?php echo esc_attr( $m->title() ); ?>"><span></span></button>

			<div class="tf-settings-src" hidden>
				<?php if ( $risk ) : ?>
					<div class="tf-risk">
						<?php echo $this->icon( 'warn', '#7A4708', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
						<div>
							<strong><?php echo esc_html( $risk['label'] ); ?>.</strong> <?php echo esc_html( $risk['text'] ); ?>
							<?php if ( $risk['emergency'] ) : ?>
								<?php esc_html_e( 'If something goes wrong, add this line to wp-config.php:', 'terra-firma' ); ?>
								<div class="tf-code-line"><code><?php echo esc_html( $risk['emergency'] ); ?></code><button type="button" class="tf-btn tf-btn-xs tf-copy" data-copy="<?php echo esc_attr( $risk['emergency'] ); ?>"><?php esc_html_e( 'Copy', 'terra-firma' ); ?></button></div>
							<?php else : ?>
								<div class="tf-small" style="margin-top:6px"><?php echo esc_html( $risk['fallback'] ); ?></div>
							<?php endif; ?>
						</div>
					</div>
				<?php endif; ?>
				<?php if ( $conflict ) : ?>
					<div class="tf-alert tf-alert-info">
						<strong><?php esc_html_e( 'Heads up:', 'terra-firma' ); ?></strong>
						<?php
						/* translators: %s: plugin names */
						echo esc_html( sprintf( __( '%s is active and does the same job. Running both can cause odd behavior, so keep one.', 'terra-firma' ), implode( ', ', $conflict ) ) );
						?>
					</div>
				<?php endif; ?>
				<form class="tf-module-form" data-module="<?php echo esc_attr( $id ); ?>" onsubmit="return false">
					<?php echo $fields; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts. ?>
				</form>
				<?php if ( $extra ) : ?>
					<div class="tf-extra"><?php echo $extra; // phpcs:ignore WordPress.Security.EscapeOutput -- module output, escaped there. ?></div>
				<?php endif; ?>
				<?php if ( $risk ) : ?>
					<label class="tf-confirm"><input type="checkbox" class="tf-confirm-box" /> <?php esc_html_e( 'I understand the risk and know how to undo it', 'terra-firma' ); ?></label>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/** The one setting shown on a module's card in the Cards layout: its first simple field. */
	private function quick_field( TF_Module $m ) {
		if ( TF_Meta::risk( $m->id ) ) {
			return;
		}
		foreach ( $m->fields() as $field ) {
			$type = isset( $field['type'] ) ? $field['type'] : 'text';
			if ( 'section' === $type ) {
				continue;
			}
			if ( ! in_array( $type, array( 'checkbox', 'select', 'number', 'text', 'email', 'url' ), true ) ) {
				return;
			}
			echo '<form class="tf-quick" data-module="' . esc_attr( $m->id ) . '" onsubmit="return false">';
			$this->render_field( $m, $field, TF_OPTION . '[modules][' . $m->id . ']', 'tfq-' );
			echo '</form>';
			return;
		}
	}

	/* ------------------------------------------------------------------ */
	/* Presets                                                             */
	/* ------------------------------------------------------------------ */

	private function page_presets() {
		$builtin = TF_Presets::builtin();
		$custom  = TF_Presets::custom();
		$all     = $builtin + $custom;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$sel     = isset( $_GET['preset'] ) ? sanitize_key( wp_unslash( $_GET['preset'] ) ) : '';
		$sel     = isset( $all[ $sel ] ) ? $sel : '';
		?>
		<div class="tf-head-row">
			<p class="tf-muted"><?php esc_html_e( 'Start from a sensible setup instead of flipping switches one by one. Presets only turn things on — they never switch anything off — and you see every change before it happens.', 'terra-firma' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="tf-row">
				<input type="hidden" name="action" value="tf_save_preset" />
				<?php wp_nonce_field( 'tf_save_preset' ); ?>
				<label class="screen-reader-text" for="tf-preset-name"><?php esc_html_e( 'Preset name', 'terra-firma' ); ?></label>
				<input type="text" id="tf-preset-name" name="name" required placeholder="<?php esc_attr_e( 'Name, e.g. “Client sites”', 'terra-firma' ); ?>" class="tf-input" />
				<button type="submit" class="tf-btn"><?php esc_html_e( 'Save current setup as a preset', 'terra-firma' ); ?></button>
			</form>
		</div>

		<div class="tf-presets">
			<?php foreach ( $all as $key => $p ) : ?>
				<a class="tf-preset<?php echo $key === $sel ? ' is-selected' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG . '-presets&preset=' . $key ) ); ?>" <?php echo $key === $sel ? 'aria-current="true"' : ''; ?>>
					<?php echo $this->icon( $p['icon'] ?? 'star', $key === $sel ? '#EC6B29' : '#02364B', 28 ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<span class="tf-preset-title"><?php echo esc_html( $p['title'] ); ?></span>
					<span class="tf-muted tf-small"><?php echo esc_html( $p['description'] ); ?></span>
					<span class="tf-preset-n">
						<?php
						/* translators: %d: module count */
						echo esc_html( ( $key === $sel ? __( 'Selected · ', 'terra-firma' ) : '' ) . sprintf( _n( '%d module', '%d modules', count( $p['modules'] ), 'terra-firma' ), count( $p['modules'] ) ) );
						?>
					</span>
				</a>
			<?php endforeach; ?>
		</div>

		<?php if ( $sel ) : ?>
			<?php
			$p  = $all[ $sel ];
			$pv = TF_Presets::preview( $p );
			?>
			<section class="tf-panel tf-preview">
				<div class="tf-preview-main">
					<h2 class="tf-h3">
						<?php
						/* translators: %s: preset name */
						echo esc_html( sprintf( __( 'Before you apply “%s”', 'terra-firma' ), $p['title'] ) );
						?>
					</h2>
					<p class="tf-muted">
						<?php
						if ( ! $pv['changes'] ) {
							esc_html_e( 'Everything in this preset is already set up. Nothing would change.', 'terra-firma' );
						} else {
							$bits = array();
							if ( $pv['on'] ) {
								/* translators: %d: count */
								$bits[] = sprintf( _n( 'Turns on %d module', 'Turns on %d modules', count( $pv['on'] ), 'terra-firma' ), count( $pv['on'] ) );
							}
							if ( $pv['changed'] ) {
								/* translators: %d: count */
								$bits[] = sprintf( _n( 'updates settings in %d module', 'updates settings in %d modules', count( $pv['changed'] ), 'terra-firma' ), count( $pv['changed'] ) );
							}
							echo esc_html( ucfirst( implode( __( ' and ', 'terra-firma' ), $bits ) ) . '. ' . __( 'Everything else stays exactly as it is, and you can undo this from History.', 'terra-firma' ) );
						}
						?>
					</p>
					<?php foreach ( array_unique( $pv['notes'] ) as $note ) : ?>
						<div class="tf-alert tf-alert-warn"><?php echo esc_html( $note ); ?></div>
					<?php endforeach; ?>
					<div class="tf-row">
						<?php if ( $pv['changes'] ) : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<input type="hidden" name="action" value="tf_apply_preset" />
								<input type="hidden" name="preset" value="<?php echo esc_attr( $sel ); ?>" />
								<?php wp_nonce_field( 'tf_apply_preset' ); ?>
								<button type="submit" class="tf-btn tf-btn-primary"><?php esc_html_e( 'Apply preset', 'terra-firma' ); ?></button>
							</form>
						<?php endif; ?>
						<a class="tf-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG . '-modules' ) ); ?>"><?php esc_html_e( 'Customize by hand instead', 'terra-firma' ); ?></a>
						<?php if ( ! empty( $p['custom'] ) ) : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm(<?php echo esc_attr( wp_json_encode( __( 'Delete this preset?', 'terra-firma' ) ) ); ?>)">
								<input type="hidden" name="action" value="tf_delete_preset" />
								<input type="hidden" name="preset" value="<?php echo esc_attr( $sel ); ?>" />
								<?php wp_nonce_field( 'tf_delete_preset' ); ?>
								<button type="submit" class="tf-link-btn tf-danger"><?php esc_html_e( 'Delete preset', 'terra-firma' ); ?></button>
							</form>
						<?php endif; ?>
					</div>
				</div>
				<ul class="tf-diff">
					<?php foreach ( $pv['on'] as $t ) : ?>
						<li><span class="tf-plus">+</span><?php echo esc_html( $t ); ?></li>
					<?php endforeach; ?>
					<?php foreach ( $pv['changed'] as $t ) : ?>
						<li><span class="tf-tilde">~</span>
							<?php
							/* translators: %s: module */
							echo esc_html( sprintf( __( '%s settings', 'terra-firma' ), $t ) );
							?>
						</li>
					<?php endforeach; ?>
					<?php if ( $pv['same'] ) : ?>
						<li class="tf-muted"><span>=</span>
							<?php
							/* translators: %d: count */
							echo esc_html( sprintf( _n( '%d module already set up', '%d modules already set up', $pv['same'], 'terra-firma' ), $pv['same'] ) );
							?>
						</li>
					<?php endif; ?>
				</ul>
			</section>
		<?php else : ?>
			<p class="tf-muted"><?php esc_html_e( 'Pick a preset to see exactly what it would change.', 'terra-firma' ); ?></p>
		<?php endif; ?>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* History                                                             */
	/* ------------------------------------------------------------------ */

	private function page_history() {
		$entries = TF_History::all();
		$fmt     = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		?>
		<section class="tf-panel tf-flush">
			<div class="tf-panel-head">
				<h2 class="tf-h3"><?php esc_html_e( 'History', 'terra-firma' ); ?></h2>
				<span class="tf-muted tf-small">
					<?php
					/* translators: %d: count */
					echo esc_html( sprintf( __( 'The last %d changes are kept. Restoring is itself recorded, so you can undo a restore too.', 'terra-firma' ), TF_History::KEEP ) );
					?>
				</span>
			</div>
			<?php if ( ! $entries ) : ?>
				<p class="tf-muted tf-pad"><?php esc_html_e( 'No changes recorded yet.', 'terra-firma' ); ?></p>
			<?php else : ?>
				<div class="tf-scroll">
					<table class="tf-table">
						<thead><tr><th><?php esc_html_e( 'When', 'terra-firma' ); ?></th><th><?php esc_html_e( 'Who', 'terra-firma' ); ?></th><th><?php esc_html_e( 'What changed', 'terra-firma' ); ?></th><th><span class="screen-reader-text"><?php esc_html_e( 'Action', 'terra-firma' ); ?></span></th></tr></thead>
						<tbody>
						<?php foreach ( $entries as $e ) : ?>
							<?php $u = get_userdata( (int) $e['user'] ); ?>
							<tr>
								<td class="tf-muted tf-nowrap"><?php echo esc_html( wp_date( $fmt, (int) $e['time'] ) ); ?></td>
								<td><?php echo esc_html( $u ? $u->display_name : __( 'System', 'terra-firma' ) ); ?></td>
								<td><?php echo esc_html( $e['summary'] ); ?></td>
								<td class="tf-right">
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm(<?php echo esc_attr( wp_json_encode( __( 'Put every Terra Firma setting back to how it was just before this change?', 'terra-firma' ) ) ); ?>)">
										<input type="hidden" name="action" value="tf_restore" />
										<input type="hidden" name="entry" value="<?php echo esc_attr( $e['id'] ); ?>" />
										<?php wp_nonce_field( 'tf_restore' ); ?>
										<button type="submit" class="tf-btn tf-btn-sm"><?php esc_html_e( 'Restore before this', 'terra-firma' ); ?></button>
									</form>
								</td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</section>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Tools                                                               */
	/* ------------------------------------------------------------------ */

	private function page_tools() {
		?>
		<div class="tf-grid-2">
			<section class="tf-panel">
				<h2 class="tf-h3"><?php esc_html_e( 'Export settings', 'terra-firma' ); ?></h2>
				<p class="tf-muted"><?php esc_html_e( 'Download every Terra Firma setting as a JSON file to copy this setup to another site. Passwords and API keys are left out, so the file is safe to share; enter them again on the other site.', 'terra-firma' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="tf_export" />
					<?php wp_nonce_field( 'tf_export' ); ?>
					<button type="submit" class="tf-btn"><?php esc_html_e( 'Download JSON', 'terra-firma' ); ?></button>
				</form>
			</section>
			<section class="tf-panel">
				<h2 class="tf-h3"><?php esc_html_e( 'Import settings', 'terra-firma' ); ?></h2>
				<p class="tf-muted"><?php esc_html_e( 'Choose a file exported from Terra Firma. It replaces the current settings, and the old ones stay in History.', 'terra-firma' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="tf-row">
					<input type="hidden" name="action" value="tf_import" />
					<?php wp_nonce_field( 'tf_import' ); ?>
					<input type="file" name="tf_import_file" accept=".json,application/json" required />
					<button type="submit" class="tf-btn"><?php esc_html_e( 'Import', 'terra-firma' ); ?></button>
				</form>
			</section>
			<section class="tf-panel">
				<h2 class="tf-h3"><?php esc_html_e( 'Updates', 'terra-firma' ); ?></h2>
				<p><?php esc_html_e( 'Every Terra Firma update is signed. Before installing one, this site checks the signature against the key built into Terra Firma and refuses anything that doesn’t match – so a hijacked download source can’t push code here.', 'terra-firma' ); ?></p>
				<?php $sl = TF_Signature::last(); ?>
				<?php if ( $sl ) : ?>
					<p class="<?php echo $sl['ok'] ? 'tf-perf-good' : 'tf-perf-poor'; ?>"><?php echo esc_html( $sl['ok'] ? sprintf( /* translators: 1: version, 2: time */ __( '✓ Last update (%1$s) was signature-checked and installed %2$s ago.', 'terra-firma' ), $sl['version'] ? $sl['version'] : '—', human_time_diff( (int) $sl['time'] ) ) : sprintf( /* translators: 1: reason, 2: time */ __( '✗ An update was refused %2$s ago: %1$s', 'terra-firma' ), $sl['why'], human_time_diff( (int) $sl['time'] ) ) ); ?></p>
				<?php endif; ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="tf_update_channel" />
					<?php wp_nonce_field( 'tf_update_channel' ); ?>
					<?php $beta = TF_Updater::beta(); ?>
					<label style="display:block;margin:6px 0"><input type="radio" name="channel" value="stable" <?php checked( ! $beta ); ?>> <strong><?php esc_html_e( 'Stable', 'terra-firma' ); ?></strong> – <?php esc_html_e( 'versions that have already run on test sites first. Right for live sites.', 'terra-firma' ); ?></label>
					<label style="display:block;margin:6px 0"><input type="radio" name="channel" value="beta" <?php checked( $beta ); ?>> <strong><?php esc_html_e( 'Beta', 'terra-firma' ); ?></strong> – <?php esc_html_e( 'new versions as soon as they’re published, before everyone else. For test and staging sites.', 'terra-firma' ); ?></label>
					<button type="submit" class="tf-btn tf-btn-sm"><?php esc_html_e( 'Save', 'terra-firma' ); ?></button>
				</form>
			</section>
			<?php $sec = TF_Secrets::status(); ?>
			<section class="tf-panel">
				<h2 class="tf-h3"><?php esc_html_e( 'Passwords and API keys', 'terra-firma' ); ?></h2>
				<p class="<?php echo 'constant' === $sec['source'] && $sec['cipher'] ? '' : 'tf-muted'; ?>"><?php echo esc_html( $sec['text'] ); ?></p>
				<p class="tf-muted"><?php esc_html_e( 'They’re never shown on screen, never given to AI agents, and never included in exports, settings history or presets.', 'terra-firma' ); ?></p>
				<?php if ( 'constant' !== $sec['source'] && $sec['cipher'] ) : ?>
					<p><strong><?php esc_html_e( 'Recommended:', 'terra-firma' ); ?></strong> <?php esc_html_e( 'add this line to wp-config.php, above “That’s all, stop editing”. It was made just now, at random, for this site; nothing is saved until you add it. Terra Firma re-encrypts everything with it automatically.', 'terra-firma' ); ?></p>
					<p><input type="text" readonly class="large-text code" onclick="this.select()" value="<?php echo esc_attr( "define( 'TF_SECRET_KEY', '" . wp_generate_password( 64, false ) . "' );" ); ?>"></p>
					<p class="tf-muted"><?php esc_html_e( 'Keep a copy of wp-config.php with your backups: without this line, saved keys can’t be read and need entering again.', 'terra-firma' ); ?></p>
				<?php endif; ?>
				<p class="tf-muted"><?php esc_html_e( 'Strongest of all: put a key in wp-config.php itself (for example TF_MAIL_SENDGRID_API_KEY or TF_SMTP_PASSWORD), so it never enters the database.', 'terra-firma' ); ?></p>
			</section>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Field rendering (shared with the drawer)                            */
	/* ------------------------------------------------------------------ */

	private function render_field( TF_Module $module, $field, $base, $id_prefix = 'tf-' ) {
		$key     = $field['key'];
		$type    = isset( $field['type'] ) ? $field['type'] : 'text';
		$default = isset( $field['default'] ) ? $field['default'] : '';
		$value   = TF_Settings::get_value( $module->id, $key, $default );
		$name    = $base . '[' . $key . ']';
		$dom_id  = $id_prefix . $module->id . '-' . $key;
		$label   = isset( $field['label'] ) ? $field['label'] : '';
		$desc    = isset( $field['description'] ) ? $field['description'] : '';
		$ph      = isset( $field['placeholder'] ) ? $field['placeholder'] : '';
		$opts    = isset( $field['options'] ) ? $field['options'] : array();

		if ( 'section' === $type ) {
			echo '<div class="tf-field tf-field-section"><h3 class="tf-section-title">' . esc_html( $label ) . '</h3>' . ( $desc ? '<p class="tf-muted tf-small">' . esc_html( $desc ) . '</p>' : '' ) . '</div>';
			return;
		}
		echo '<div class="tf-field tf-field-' . esc_attr( $type ) . '">';

		switch ( $type ) {
			case 'checkbox':
				printf(
					'<input type="hidden" name="%1$s" value="" /><label><input type="checkbox" name="%1$s" value="1" %2$s /> %3$s</label>',
					esc_attr( $name ),
					checked( ! empty( $value ), true, false ),
					esc_html( $label )
				);
				break;

			case 'multicheck':
				echo '<span class="tf-label">' . esc_html( $label ) . '</span><input type="hidden" name="' . esc_attr( $name ) . '[]" value="" /><div class="tf-multi">';
				$value = (array) $value;
				foreach ( $opts as $ok => $ol ) {
					printf(
						'<label><input type="checkbox" name="%1$s[]" value="%2$s" %3$s /> %4$s</label>',
						esc_attr( $name ),
						esc_attr( $ok ),
						checked( in_array( (string) $ok, array_map( 'strval', $value ), true ), true, false ),
						esc_html( $ol )
					);
				}
				echo '</div>';
				break;

			case 'select':
				printf( '<label class="tf-label" for="%1$s">%2$s</label><select id="%1$s" name="%3$s">', esc_attr( $dom_id ), esc_html( $label ), esc_attr( $name ) );
				foreach ( $opts as $ok => $ol ) {
					printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $ok ), selected( (string) $value, (string) $ok, false ), esc_html( $ol ) );
				}
				echo '</select>';
				break;

			case 'textarea':
			case 'code':
			case 'html':
				$cls = 'code' === $type ? 'large-text code tf-code' : 'large-text';
				printf(
					'<label class="tf-label" for="%1$s">%2$s</label><textarea id="%1$s" name="%3$s" rows="%4$d" class="%5$s" placeholder="%6$s" spellcheck="false">%7$s</textarea>',
					esc_attr( $dom_id ),
					esc_html( $label ),
					esc_attr( $name ),
					isset( $field['rows'] ) ? (int) $field['rows'] : 5,
					esc_attr( $cls ),
					esc_attr( $ph ),
					esc_textarea( (string) $value )
				);
				if ( 'code' === $type && ! current_user_can( 'unfiltered_html' ) ) {
					echo '<p class="description tf-warn">' . esc_html__( 'Your account cannot save raw code, so changes here will be ignored.', 'terra-firma' ) . '</p>';
				}
				break;

			case 'custom':
				if ( $label ) {
					echo '<span class="tf-label">' . esc_html( $label ) . '</span>';
				}
				$module->render_custom( $field, $name, $value );
				break;

			case 'repeater':
				$subs = isset( $field['fields'] ) ? $field['fields'] : array();
				echo '<span class="tf-label">' . esc_html( $label ) . '</span>';
				echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="" />';
				echo '<table class="widefat striped tf-repeater"><thead><tr>';
				foreach ( $subs as $sub ) {
					echo '<th>' . esc_html( $sub['label'] ) . '</th>';
				}
				echo '<th class="tf-rep-x"></th></tr></thead><tbody>';
				$rows = is_array( $value ) ? array_values( $value ) : array();
				foreach ( $rows as $i => $row ) {
					$this->repeater_row( $subs, $name, (string) $i, $row );
				}
				echo '</tbody></table>';
				echo '<template class="tf-rep-tpl">';
				$this->repeater_row( $subs, $name, '__i__', array() );
				echo '</template>';
				echo '<p><button type="button" class="button tf-rep-add" data-next="' . esc_attr( (string) count( $rows ) ) . '">' . esc_html__( '+ Add row', 'terra-firma' ) . '</button></p>';
				break;

			case 'password':
				printf(
					'<label class="tf-label" for="%1$s">%2$s</label><input type="password" id="%1$s" name="%3$s" value="" class="regular-text" autocomplete="new-password" placeholder="%4$s" />',
					esc_attr( $dom_id ),
					esc_html( $label ),
					esc_attr( $name ),
					esc_attr( '' !== (string) $value ? __( 'Saved — leave blank to keep', 'terra-firma' ) : $ph )
				);
				break;

			case 'number':
				printf(
					'<label class="tf-label" for="%1$s">%2$s</label><input type="number" id="%1$s" name="%3$s" value="%4$s" class="small-text" %5$s %6$s />',
					esc_attr( $dom_id ),
					esc_html( $label ),
					esc_attr( $name ),
					esc_attr( (string) $value ),
					isset( $field['min'] ) ? 'min="' . esc_attr( $field['min'] ) . '"' : '',
					isset( $field['max'] ) ? 'max="' . esc_attr( $field['max'] ) . '"' : ''
				);
				break;

			case 'image':
				$src = (string) $value;
				printf(
					'<span class="tf-label">%1$s</span>
					<div class="tf-image" data-title="%2$s">
						<div class="tf-image-preview%3$s">%4$s</div>
						<div class="tf-image-actions">
							<button type="button" class="button tf-image-library">%5$s</button>
							<button type="button" class="button tf-image-upload">%6$s</button>
							<button type="button" class="button-link tf-image-remove"%7$s>%8$s</button>
							<input type="file" class="tf-image-file" accept="image/*" hidden />
							<span class="tf-image-status" aria-live="polite"></span>
						</div>
						<details class="tf-image-manual"%9$s><summary>%10$s</summary><input type="url" id="%11$s" name="%12$s" value="%13$s" class="regular-text tf-image-url" placeholder="https://" /></details>
					</div>',
					esc_html( $label ),
					esc_attr( $label ),
					$src ? '' : ' is-empty',
					$src ? '<img src="' . esc_url( $src ) . '" alt="" />' : esc_html__( 'No image', 'terra-firma' ),
					esc_html__( 'Choose from Media Library', 'terra-firma' ),
					esc_html__( 'Upload image', 'terra-firma' ),
					$src ? '' : ' hidden',
					esc_html__( 'Remove', 'terra-firma' ),
					$src && ! self::is_local_media( $src ) ? ' open' : '',
					esc_html__( 'Or paste an image address', 'terra-firma' ),
					esc_attr( $dom_id ),
					esc_attr( $name ),
					esc_attr( $src )
				);
				break;

			default: // text, email, url, color, slug
				$input_type = in_array( $type, array( 'email', 'url', 'color' ), true ) ? $type : ( 'datetime' === $type ? 'datetime-local' : 'text' );
				printf(
					'<label class="tf-label" for="%1$s">%2$s</label>' . ( isset( $field['prefix'] ) ? '<div class="tf-inputgroup">%7$s' : '%7$s' ) . '<input type="%3$s" id="%1$s" name="%4$s" value="%5$s" class="regular-text" placeholder="%6$s" />' . ( isset( $field['prefix'] ) ? '</div>' : '' ),
					esc_attr( $dom_id ),
					esc_html( $label ),
					esc_attr( $input_type ),
					esc_attr( $name ),
					esc_attr( (string) $value ),
					esc_attr( $ph ),
					isset( $field['prefix'] ) ? '<span class="tf-prefix">' . esc_html( preg_replace( '#^https?://#', '', $field['prefix'] ) ) . '</span>' : ''
				);
		}

		if ( $desc ) {
			echo '<p class="description">' . wp_kses_post( $desc ) . '</p>';
		}
		echo '</div>';
	}

	private function repeater_row( $subs, $name, $i, $row ) {
		echo '<tr>';
		foreach ( $subs as $sub ) {
			$n = $name . '[' . $i . '][' . $sub['key'] . ']';
			$v = isset( $row[ $sub['key'] ] ) ? $row[ $sub['key'] ] : ( isset( $sub['default'] ) ? $sub['default'] : '' );
			echo '<td>';
			if ( 'select' === ( isset( $sub['type'] ) ? $sub['type'] : 'text' ) ) {
				echo '<select name="' . esc_attr( $n ) . '">';
				foreach ( $sub['options'] as $ok => $ol ) {
					echo '<option value="' . esc_attr( $ok ) . '"' . selected( (string) $v, (string) $ok, false ) . '>' . esc_html( $ol ) . '</option>';
				}
				echo '</select>';
			} elseif ( 'checkbox' === $sub['type'] ) {
				echo '<input type="checkbox" name="' . esc_attr( $n ) . '" value="1"' . checked( ! empty( $v ), true, false ) . ' />';
			} else {
				echo '<input type="text" class="widefat" name="' . esc_attr( $n ) . '" value="' . esc_attr( (string) $v ) . '" placeholder="' . esc_attr( isset( $sub['placeholder'] ) ? $sub['placeholder'] : '' ) . '" />';
			}
			echo '</td>';
		}
		echo '<td class="tf-rep-x"><button type="button" class="button-link tf-rep-del" aria-label="' . esc_attr__( 'Remove row', 'terra-firma' ) . '">&times;</button></td></tr>';
	}

	/* ------------------------------------------------------------------ */
	/* AJAX                                                                */
	/* ------------------------------------------------------------------ */

	private function ajax_guard() {
		if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( 'tf_admin', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session expired. Please reload the page.', 'terra-firma' ) ), 403 );
		}
		$id = isset( $_POST['module'] ) ? sanitize_key( wp_unslash( $_POST['module'] ) ) : '';
		$m  = TF_Plugin::instance()->module( $id );
		if ( ! $m ) {
			wp_send_json_error( array( 'message' => __( 'Unknown module.', 'terra-firma' ) ), 400 );
		}
		return $m;
	}

	public function ajax_toggle() {
		$m  = $this->ajax_guard();
		// phpcs:disable WordPress.Security.NonceVerification -- checked in ajax_guard.
		$on = ! empty( $_POST['enabled'] ) && 'false' !== $_POST['enabled'];
		if ( $on && TF_Meta::risk( $m->id ) && empty( $_POST['confirmed'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Open the settings to switch this one on.', 'terra-firma' ) ), 400 );
		}
		// phpcs:enable
		TF_Settings::save_module( $m->id, null, $on );
		wp_send_json_success( array( 'enabled' => TF_Settings::is_on( $m->id ) ) );
	}

	public function ajax_save() {
		$m = $this->ajax_guard();
		// phpcs:disable WordPress.Security.NonceVerification -- checked in ajax_guard.
		$raw = isset( $_POST[ TF_OPTION ]['modules'][ $m->id ] ) && is_array( $_POST[ TF_OPTION ]['modules'][ $m->id ] )
			? wp_unslash( $_POST[ TF_OPTION ]['modules'][ $m->id ] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitized per field.
			: array();
		$enable = isset( $_POST['enable'] ) && '1' === $_POST['enable'] ? true : null;
		// phpcs:enable
		if ( $enable && TF_Meta::risk( $m->id ) && empty( $_POST['confirmed'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			wp_send_json_error( array( 'message' => __( 'Please tick the confirmation box first.', 'terra-firma' ) ), 400 );
		}
		TF_Settings::save_module( $m->id, $raw, $enable );
		wp_send_json_success( array( 'enabled' => TF_Settings::is_on( $m->id ) ) );
	}

	public function ajax_fix() {
		if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( 'tf_admin', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session expired. Please reload the page.', 'terra-firma' ) ), 403 );
		}
		$fix = isset( $_POST['fix'] ) ? sanitize_key( wp_unslash( $_POST['fix'] ) ) : '';
		$res = TF_Health::fix( $fix );
		if ( true === $res ) {
			wp_send_json_success();
		}
		wp_send_json_error( array( 'message' => $res ), 400 );
	}

	/* ------------------------------------------------------------------ */
	/* Form posts                                                          */
	/* ------------------------------------------------------------------ */

	private function guard( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ) );
		}
		check_admin_referer( $action );
	}

	private function back( $page, $msg, $args = array() ) {
		wp_safe_redirect( add_query_arg( array_merge( array( 'tf_msg' => $msg ), $args ), admin_url( 'admin.php?page=' . $page ) ) );
		exit;
	}

	public function apply_preset() {
		$this->guard( 'tf_apply_preset' );
		$id = isset( $_POST['preset'] ) ? sanitize_key( wp_unslash( $_POST['preset'] ) ) : '';
		TF_Presets::apply( $id );
		$this->back( self::SLUG, 'preset' );
	}

	public function save_preset() {
		$this->guard( 'tf_save_preset' );
		$name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		if ( '' === $name ) {
			$this->back( self::SLUG . '-presets', '' );
		}
		$key = TF_Presets::save_current( $name );
		$this->back( self::SLUG . '-presets', 'preset_saved', array( 'preset' => $key ) );
	}

	public function delete_preset() {
		$this->guard( 'tf_delete_preset' );
		$id = isset( $_POST['preset'] ) ? sanitize_key( wp_unslash( $_POST['preset'] ) ) : '';
		TF_Presets::delete_custom( $id );
		$this->back( self::SLUG . '-presets', 'preset_gone' );
	}

	public function restore() {
		$this->guard( 'tf_restore' );
		$id = isset( $_POST['entry'] ) ? sanitize_text_field( wp_unslash( $_POST['entry'] ) ) : '';
		$this->back( self::SLUG . '-history', TF_History::restore( $id ) ? 'restored' : 'restore_fail' );
	}

	public function export() {
		$this->guard( 'tf_export' );
		$data = array(
			'plugin'   => 'terra-firma',
			'version'  => TF_VERSION,
			'exported' => gmdate( 'c' ),
			// Passwords and API keys stay on this site. Importing keeps the importing site's own.
			'settings' => TF_Secrets::strip_settings( get_option( TF_OPTION, array() ) ),
			'secrets'  => 'removed',
		);
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=terra-firma-settings-' . gmdate( 'Y-m-d' ) . '.json' );
		echo wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		exit;
	}

	public function import() {
		$this->guard( 'tf_import' );
		$ok = false;
		if ( ! empty( $_FILES['tf_import_file']['tmp_name'] ) && is_uploaded_file( $_FILES['tf_import_file']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$data = json_decode( (string) file_get_contents( $_FILES['tf_import_file']['tmp_name'] ), true ); // phpcs:ignore
			if ( is_array( $data ) && isset( $data['plugin'], $data['settings'] ) && 'terra-firma' === $data['plugin'] && is_array( $data['settings'] ) ) {
				TF_History::$context = __( 'Imported settings from a file', 'terra-firma' );
				update_option( TF_OPTION, $data['settings'] );
				TF_Settings::flush();
				$ok = true;
			}
		}
		$this->back( self::SLUG . '-tools', $ok ? 'imported' : 'import_failed' );
	}
}

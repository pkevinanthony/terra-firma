<?php
/**
 * Bootstrap and module registry.
 */

defined( 'ABSPATH' ) || exit;

class TF_Plugin {

	/** @var TF_Plugin */
	private static $instance;

	/** @var TF_Module[] */
	private $modules = array();

	public static function categories() {
		return array(
			'content'   => __( 'Content', 'terra-firma' ),
			'elementor' => __( 'Elementor', 'terra-firma' ),
			'admin'     => __( 'Admin Interface', 'terra-firma' ),
			'login'     => __( 'Login & Logout', 'terra-firma' ),
			'code'      => __( 'Custom Code', 'terra-firma' ),
			'disable'   => __( 'Disable Components', 'terra-firma' ),
			'security'  => __( 'Security', 'terra-firma' ),
			'optimize'  => __( 'Performance & Cache', 'terra-firma' ),
			'utilities' => __( 'Utilities', 'terra-firma' ),
			'seo'       => __( 'SEO & Analytics', 'terra-firma' ),
			'backup'    => __( 'Backup & Migration', 'terra-firma' ),
			'ai'        => __( 'AI & Agents', 'terra-firma' ),
			'store'     => __( 'WooCommerce', 'terra-firma' ),
			'forms'     => __( 'Gravity Forms', 'terra-firma' ),
			'wpforms'   => __( 'WPForms', 'terra-firma' ),
		);
	}

	public static function instance() {
		if ( ! self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function boot() {
		$this->load_modules();

		foreach ( $this->modules as $id => $module ) {
			if ( TF_Settings::is_enabled( $id ) ) {
				// An exception here switches off just this module, not the site.
				TF_Guard::run(
					$module->file,
					function () use ( $module ) {
						$module->init();
					}
				);
			}
		}

		add_action( 'init', array( $this, 'load_textdomain' ) );

		// Modules can register post types, taxonomies and endpoints, so refresh
		// permalinks once after settings change.
		add_action( 'update_option_' . TF_OPTION, array( $this, 'schedule_flush' ) );
		add_action( 'add_option_' . TF_OPTION, array( $this, 'schedule_flush' ) );
		add_action( 'init', array( $this, 'maybe_flush' ), 999 );

		if ( is_admin() && class_exists( 'TF_Admin' ) ) {
			new TF_Admin();
		}
	}

	public function schedule_flush() {
		update_option( 'tf_flush_rewrites', 1, true );
	}

	public function maybe_flush() {
		if ( get_option( 'tf_flush_rewrites' ) ) {
			delete_option( 'tf_flush_rewrites' );
			flush_rewrite_rules( false );
		}
	}

	public function load_textdomain() {
		load_plugin_textdomain( 'terra-firma', false, dirname( plugin_basename( TF_FILE ) ) . '/languages' );
	}

	/**
	 * Each file in modules/<category>/ returns a TF_Module instance.
	 */
	private function load_modules() {
		$files = glob( TF_DIR . 'modules/*/*.php' );
		if ( ! $files ) {
			return;
		}
		sort( $files );
		foreach ( $files as $file ) {
			$rel = TF_Guard::rel( $file );
			if ( TF_Guard::file_off( $rel ) ) {
				continue; // Crashed last time: skipped until an update or "Try again".
			}
			$module = require_once $file;
			if ( $module instanceof TF_Module && $module->id ) {
				$module->file                 = $rel;
				$this->modules[ $module->id ] = $module;
			}
		}
		$this->modules = apply_filters( 'terra_firma_modules', $this->modules );
	}

	/** @return TF_Module[] */
	public function modules() {
		return $this->modules;
	}

	public function module( $id ) {
		return isset( $this->modules[ $id ] ) ? $this->modules[ $id ] : null;
	}
}

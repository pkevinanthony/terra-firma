<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Disable_Updates extends TF_Module {

	public $id       = 'disable_updates';
	public $category = 'disable';

	public function title() {
		return __( 'Disable Updates', 'terra-firma' );
	}

	public function description() {
		return __( 'Stop update checks and automatic updates for WordPress, plugins or themes. Only use this if you manage updates another way (Git, Composer, a host dashboard) — skipped updates can leave security holes open.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array(
				'key'     => 'what',
				'type'    => 'multicheck',
				'label'   => __( 'Disable for', 'terra-firma' ),
				'options' => array(
					'core'    => __( 'WordPress core', 'terra-firma' ),
					'plugins' => __( 'Plugins', 'terra-firma' ),
					'themes'  => __( 'Themes', 'terra-firma' ),
				),
				'default' => array(),
			),
			array(
				'key'     => 'auto_only',
				'type'    => 'checkbox',
				'label'   => __( 'Only turn off automatic updates — still show available updates', 'terra-firma' ),
				'default' => true,
			),
		);
	}

	public function init() {
		$what = (array) $this->get( 'what', array() );
		$auto = (bool) $this->get( 'auto_only', true );

		if ( in_array( 'core', $what, true ) ) {
			add_filter( 'auto_update_core', '__return_false' );
			add_filter( 'allow_major_auto_core_updates', '__return_false' );
			add_filter( 'allow_minor_auto_core_updates', '__return_false' );
			add_filter( 'send_core_update_notification_email', '__return_false' );
			if ( ! $auto ) {
				add_filter( 'pre_site_transient_update_core', array( $this, 'fake_core' ) );
				remove_action( 'admin_init', '_maybe_update_core' );
				remove_action( 'wp_version_check', 'wp_version_check' );
				add_action( 'admin_menu', array( $this, 'hide_nag' ) );
			}
		}
		if ( in_array( 'plugins', $what, true ) ) {
			add_filter( 'auto_update_plugin', '__return_false' );
			add_filter( 'plugins_auto_update_enabled', '__return_false' );
			if ( ! $auto ) {
				add_filter( 'pre_site_transient_update_plugins', array( $this, 'fake_ext' ) );
				remove_action( 'admin_init', '_maybe_update_plugins' );
				remove_action( 'load-plugins.php', 'wp_update_plugins' );
				remove_action( 'load-update.php', 'wp_update_plugins' );
				remove_action( 'load-update-core.php', 'wp_update_plugins' );
				remove_action( 'wp_update_plugins', 'wp_update_plugins' );
			}
		}
		if ( in_array( 'themes', $what, true ) ) {
			add_filter( 'auto_update_theme', '__return_false' );
			add_filter( 'themes_auto_update_enabled', '__return_false' );
			if ( ! $auto ) {
				add_filter( 'pre_site_transient_update_themes', array( $this, 'fake_ext' ) );
				remove_action( 'admin_init', '_maybe_update_themes' );
				remove_action( 'load-themes.php', 'wp_update_themes' );
				remove_action( 'load-update.php', 'wp_update_themes' );
				remove_action( 'load-update-core.php', 'wp_update_themes' );
				remove_action( 'wp_update_themes', 'wp_update_themes' );
			}
		}
	}

	public function fake_core() {
		global $wp_version;
		return (object) array(
			'last_checked'    => time(),
			'version_checked' => $wp_version,
			'updates'         => array(),
			'translations'    => array(),
		);
	}

	public function fake_ext() {
		return (object) array(
			'last_checked' => time(),
			'response'     => array(),
			'no_update'    => array(),
			'translations' => array(),
			'checked'      => array(),
		);
	}

	public function hide_nag() {
		remove_action( 'admin_notices', 'update_nag', 3 );
		remove_action( 'network_admin_notices', 'update_nag', 3 );
	}
}

return new TF_Mod_Disable_Updates();

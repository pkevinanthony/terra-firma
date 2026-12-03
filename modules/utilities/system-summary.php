<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_System_Summary extends TF_Module {

	public $id       = 'system_summary';
	public $category = 'utilities';

	public function title() {
		return __( 'System Summary Widget', 'terra-firma' );
	}

	public function description() {
		return __( 'A Dashboard widget for administrators with the essentials: WordPress, PHP and database versions, server, memory, upload limit, theme and plugin counts.', 'terra-firma' );
	}

	public function init() {
		add_action( 'wp_dashboard_setup', array( $this, 'widget' ) );
	}

	public function widget() {
		if ( current_user_can( 'manage_options' ) ) {
			wp_add_dashboard_widget( 'tf_system_summary', __( 'System Summary', 'terra-firma' ), array( $this, 'render' ) );
		}
	}

	public function render() {
		global $wpdb, $wp_version;
		$theme   = wp_get_theme();
		$plugins = (array) get_option( 'active_plugins', array() );
		$server  = isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '—';
		$db      = method_exists( $wpdb, 'db_server_info' ) ? $wpdb->db_server_info() : $wpdb->db_version();
		$rows    = array(
			__( 'Site', 'terra-firma' )          => home_url(),
			'WordPress'                          => $wp_version . ( is_multisite() ? ' (multisite)' : '' ),
			'PHP'                                => PHP_VERSION,
			__( 'Database', 'terra-firma' )      => $db,
			__( 'Web server', 'terra-firma' )    => $server,
			__( 'Server IP', 'terra-firma' )     => isset( $_SERVER['SERVER_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_ADDR'] ) ) : '—',
			__( 'PHP memory limit', 'terra-firma' ) => ini_get( 'memory_limit' ),
			__( 'WP memory limit', 'terra-firma' )  => WP_MEMORY_LIMIT,
			__( 'Max upload size', 'terra-firma' )  => size_format( wp_max_upload_size() ),
			__( 'Theme', 'terra-firma' )         => $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ) . ( $theme->parent() ? ' (child of ' . $theme->parent()->get( 'Name' ) . ')' : '' ),
			__( 'Active plugins', 'terra-firma' ) => (string) count( $plugins ),
			__( 'Debug mode', 'terra-firma' )    => ( defined( 'WP_DEBUG' ) && WP_DEBUG ) ? __( 'On', 'terra-firma' ) : __( 'Off', 'terra-firma' ),
			__( 'Timezone', 'terra-firma' )      => wp_timezone_string(),
		);
		echo '<table class="widefat striped"><tbody>';
		foreach ( $rows as $k => $v ) {
			echo '<tr><th style="width:40%">' . esc_html( $k ) . '</th><td>' . esc_html( (string) $v ) . '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<p><a href="' . esc_url( admin_url( 'site-health.php?tab=debug' ) ) . '">' . esc_html__( 'Full details in Site Health →', 'terra-firma' ) . '</a></p>';
	}
}

return new TF_Mod_System_Summary();

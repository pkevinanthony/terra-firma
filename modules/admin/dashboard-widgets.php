<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Dashboard_Widgets extends TF_Module {

	public $id       = 'disable_dashboard_widgets';
	public $category = 'admin';

	public function title() {
		return __( 'Disable Dashboard Widgets', 'terra-firma' );
	}

	public function description() {
		return __( 'Remove clutter from the Dashboard screen, including the Welcome panel.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array(
				'key'     => 'widgets',
				'type'    => 'multicheck',
				'label'   => __( 'Remove', 'terra-firma' ),
				'options' => array(
					'welcome_panel'         => __( 'Welcome panel', 'terra-firma' ),
					'dashboard_right_now'   => __( 'At a Glance', 'terra-firma' ),
					'dashboard_activity'    => __( 'Activity', 'terra-firma' ),
					'dashboard_quick_press' => __( 'Quick Draft', 'terra-firma' ),
					'dashboard_primary'     => __( 'WordPress Events and News', 'terra-firma' ),
					'dashboard_site_health' => __( 'Site Health Status', 'terra-firma' ),
				),
				'default' => array( 'welcome_panel', 'dashboard_primary', 'dashboard_quick_press' ),
			),
			array(
				'key'         => 'remove_all_others',
				'type'        => 'checkbox',
				'label'       => __( 'Also remove every widget added by plugins and themes', 'terra-firma' ),
				'default'     => false,
			),
		);
	}

	public function init() {
		add_action( 'wp_dashboard_setup', array( $this, 'remove' ), 9999 );
		add_action( 'admin_init', array( $this, 'welcome' ) );
	}

	public function welcome() {
		if ( in_array( 'welcome_panel', (array) $this->get( 'widgets', array() ), true ) ) {
			remove_action( 'welcome_panel', 'wp_welcome_panel' );
		}
	}

	public function remove() {
		global $wp_meta_boxes;
		$chosen  = (array) $this->get( 'widgets', array() );
		$all     = (bool) $this->get( 'remove_all_others', false );
		$core    = array( 'dashboard_right_now', 'dashboard_activity', 'dashboard_quick_press', 'dashboard_primary', 'dashboard_site_health' );

		if ( empty( $wp_meta_boxes['dashboard'] ) ) {
			return;
		}
		foreach ( $wp_meta_boxes['dashboard'] as $context => $priorities ) {
			foreach ( (array) $priorities as $priority => $boxes ) {
				foreach ( (array) $boxes as $box_id => $box ) {
					$is_core = in_array( $box_id, $core, true );
					if ( ( $is_core && in_array( $box_id, $chosen, true ) ) || ( ! $is_core && $all ) ) {
						remove_meta_box( $box_id, 'dashboard', $context );
					}
				}
			}
		}
	}
}

return new TF_Mod_Dashboard_Widgets();

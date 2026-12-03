<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Dashboard_Access extends TF_Module {

	public $id       = 'dashboard_access';
	public $category = 'admin';

	public function title() {
		return __( 'Dashboard Access Control', 'terra-firma' );
	}

	public function description() {
		return __( 'Keep chosen roles (like Subscribers or Customers) out of wp-admin entirely. They’re sent to the page you pick instead. Background requests that plugins rely on keep working.', 'terra-firma' );
	}

	public function fields() {
		$roles = $this->role_options();
		unset( $roles['administrator'] );
		return array(
			array(
				'key'     => 'roles',
				'type'    => 'multicheck',
				'label'   => __( 'Block these roles', 'terra-firma' ),
				'options' => $roles,
				'default' => array( 'subscriber' ),
			),
			array(
				'key'     => 'redirect',
				'type'    => 'text',
				'label'   => __( 'Send them to', 'terra-firma' ),
				'prefix'  => trailingslashit( home_url() ),
				'default' => '',
				'description' => __( 'Blank = home page.', 'terra-firma' ),
			),
			array( 'key' => 'allow_profile', 'type' => 'checkbox', 'label' => __( 'Still let them edit their profile', 'terra-firma' ), 'default' => false ),
		);
	}

	public function init() {
		add_action( 'admin_init', array( $this, 'gate' ), 1 );
	}

	public function gate() {
		if ( wp_doing_ajax() || wp_doing_cron() || ! is_user_logged_in() || current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! $this->user_has_role( $this->get( 'roles', array() ) ) ) {
			return;
		}
		global $pagenow;
		if ( 'admin-post.php' === $pagenow || ( 'profile.php' === $pagenow && $this->get( 'allow_profile', false ) ) ) {
			return;
		}
		wp_safe_redirect( home_url( '/' . ltrim( (string) $this->get( 'redirect', '' ), '/' ) ) );
		exit;
	}
}

return new TF_Mod_Dashboard_Access();

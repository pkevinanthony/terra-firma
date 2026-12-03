<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Hide_Admin_Bar extends TF_Module {

	public $id       = 'hide_admin_bar';
	public $category = 'admin';

	public function title() {
		return __( 'Hide Admin Bar', 'terra-firma' );
	}

	public function description() {
		return __( 'Hide the admin bar on the front end for the roles you pick.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array(
				'key'     => 'roles',
				'type'    => 'multicheck',
				'label'   => __( 'Hide for', 'terra-firma' ),
				'options' => $this->role_options(),
				'default' => array( 'subscriber' ),
			),
		);
	}

	public function init() {
		add_filter( 'show_admin_bar', array( $this, 'filter' ), 99 );
	}

	public function filter( $show ) {
		if ( $show && ! is_admin() && $this->user_has_role( $this->get( 'roles', array( 'subscriber' ) ) ) ) {
			return false;
		}
		return $show;
	}
}

return new TF_Mod_Hide_Admin_Bar();

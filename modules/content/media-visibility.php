<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Media_Visibility extends TF_Module {

	public $id       = 'media_visibility';
	public $category = 'content';

	public function title() {
		return __( 'Media Library: Own Files Only', 'terra-firma' );
	}

	public function description() {
		return __( 'Users in the chosen roles only see media they uploaded themselves in the Media Library and the media picker.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array(
				'key'     => 'roles',
				'type'    => 'multicheck',
				'label'   => __( 'Limit these roles', 'terra-firma' ),
				'options' => $this->role_options(),
				'default' => array( 'author', 'contributor' ),
			),
		);
	}

	public function init() {
		add_filter( 'ajax_query_attachments_args', array( $this, 'ajax' ) );
		add_action( 'pre_get_posts', array( $this, 'list_mode' ) );
	}

	private function limited() {
		return is_user_logged_in() && $this->user_has_role( $this->get( 'roles', array() ) ) && ! current_user_can( 'manage_options' );
	}

	public function ajax( $args ) {
		if ( $this->limited() ) {
			$args['author'] = get_current_user_id();
		}
		return $args;
	}

	public function list_mode( $q ) {
		global $pagenow;
		if ( is_admin() && 'upload.php' === $pagenow && $q->is_main_query() && $this->limited() ) {
			$q->set( 'author', get_current_user_id() );
		}
	}
}

return new TF_Mod_Media_Visibility();

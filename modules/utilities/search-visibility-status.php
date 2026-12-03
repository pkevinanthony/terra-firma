<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Search_Visibility_Status extends TF_Module {

	public $id       = 'search_visibility_status';
	public $category = 'utilities';

	public function title() {
		return __( 'Search Engine Visibility Warning', 'terra-firma' );
	}

	public function description() {
		return __( 'Shows a red flag in the admin bar while “Discourage search engines from indexing this site” is on, so a launched site isn’t accidentally left hidden from Google.', 'terra-firma' );
	}

	public function init() {
		add_action( 'admin_bar_menu', array( $this, 'flag' ), 100 );
	}

	public function flag( $bar ) {
		if ( '0' !== (string) get_option( 'blog_public' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$bar->add_node(
			array(
				'id'     => 'tf-noindex',
				'parent' => 'top-secondary',
				'title'  => '<span style="background:#d63638;color:#fff;padding:2px 8px;border-radius:3px">' . esc_html__( 'Search engines blocked', 'terra-firma' ) . '</span>',
				'href'   => admin_url( 'options-reading.php' ),
			)
		);
	}
}

return new TF_Mod_Search_Visibility_Status();

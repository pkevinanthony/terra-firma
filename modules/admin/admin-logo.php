<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Admin_Logo extends TF_Module {

	public $id       = 'admin_logo';
	public $category = 'admin';

	public function title() {
		return __( 'Admin Bar Logo', 'terra-firma' );
	}

	public function description() {
		return __( 'Replace the WordPress logo at the top-left of the admin bar with your own logo or Site Icon, linking to your home page.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 'url', 'type' => 'image', 'label' => __( 'Logo image', 'terra-firma' ), 'default' => '', 'description' => __( 'Blank uses the Site Icon. Square images look best.', 'terra-firma' ) ),
		);
	}

	public function init() {
		add_action( 'admin_bar_menu', array( $this, 'swap' ), 11 );
		add_action( 'wp_before_admin_bar_render', array( $this, 'css' ) );
	}

	private function src() {
		$u = (string) $this->get( 'url', '' );
		return $u ? $u : (string) get_site_icon_url( 64 );
	}

	public function swap( $bar ) {
		$src = $this->src();
		if ( ! $src ) {
			return;
		}
		$bar->remove_node( 'wp-logo' );
		$bar->add_node(
			array(
				'id'    => 'tf-logo',
				'title' => '<img src="' . esc_url( $src ) . '" alt="' . esc_attr( get_bloginfo( 'name' ) ) . '" />',
				'href'  => home_url( '/' ),
			)
		);
	}

	public function css() {
		echo '<style>#wpadminbar #wp-admin-bar-tf-logo>.ab-item{padding:0 7px;display:flex;align-items:center;height:32px}#wpadminbar #wp-admin-bar-tf-logo img{height:20px;width:auto;max-width:80px;border-radius:2px}@media screen and (max-width:782px){#wpadminbar #wp-admin-bar-tf-logo{display:block}#wpadminbar #wp-admin-bar-tf-logo>.ab-item{height:46px}#wpadminbar #wp-admin-bar-tf-logo img{height:28px}}</style>';
	}
}

return new TF_Mod_Admin_Logo();

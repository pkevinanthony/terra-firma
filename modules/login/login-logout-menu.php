<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Login_Logout_Menu extends TF_Module {

	public $id       = 'login_logout_menu';
	public $category = 'login';

	const PLACEHOLDER = '#tf-loginout';

	public function title() {
		return __( 'Log In/Out Menu Item', 'terra-firma' );
	}

	public function description() {
		return __( 'In Appearance → Menus, add a Custom Link with the URL <code>#tf-loginout</code>. It shows “Log in” to visitors and “Log out” to logged-in users. The shortcode <code>[tf_loginout]</code> does the same anywhere.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 'login_text', 'type' => 'text', 'label' => __( 'Log in text', 'terra-firma' ), 'default' => __( 'Log in', 'terra-firma' ) ),
			array( 'key' => 'logout_text', 'type' => 'text', 'label' => __( 'Log out text', 'terra-firma' ), 'default' => __( 'Log out', 'terra-firma' ) ),
			array( 'key' => 'login_return', 'type' => 'checkbox', 'label' => __( 'Return visitors to the page they were on after logging in', 'terra-firma' ), 'default' => true ),
		);
	}

	public function init() {
		add_filter( 'wp_nav_menu_objects', array( $this, 'menu' ) );
		add_shortcode( 'tf_loginout', array( $this, 'shortcode' ) );
	}

	private function current_url() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore
		return home_url( (string) $uri );
	}

	private function link() {
		if ( is_user_logged_in() ) {
			return array( wp_logout_url( $this->current_url() ), (string) $this->get( 'logout_text', __( 'Log out', 'terra-firma' ) ) );
		}
		$return = $this->get( 'login_return', true ) ? $this->current_url() : '';
		return array( wp_login_url( $return ), (string) $this->get( 'login_text', __( 'Log in', 'terra-firma' ) ) );
	}

	public function menu( $items ) {
		foreach ( $items as $item ) {
			if ( isset( $item->url ) && false !== strpos( $item->url, self::PLACEHOLDER ) ) {
				list( $url, $text ) = $this->link();
				$item->url   = $url;
				$item->title = esc_html( $text );
			}
		}
		return $items;
	}

	public function shortcode() {
		list( $url, $text ) = $this->link();
		return '<a class="tf-loginout" href="' . esc_url( $url ) . '">' . esc_html( $text ) . '</a>';
	}
}

return new TF_Mod_Login_Logout_Menu();

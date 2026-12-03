<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Login_Site_Identity extends TF_Module {

	public $id       = 'login_site_identity';
	public $category = 'login';

	public function title() {
		return __( 'Site Identity on Login Page', 'terra-firma' );
	}

	public function description() {
		return __( 'Swap the WordPress logo on the login screen for your site icon or logo, link it to your home page, and optionally recolor the page.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 'logo_url', 'type' => 'image', 'label' => __( 'Logo image', 'terra-firma' ), 'default' => '', 'description' => __( 'Blank uses the theme’s custom logo, then the Site Icon.', 'terra-firma' ) ),
			array( 'key' => 'logo_width', 'type' => 'number', 'label' => __( 'Logo width (px)', 'terra-firma' ), 'default' => 120, 'min' => 32, 'max' => 400 ),
			array( 'key' => 'bg', 'type' => 'color', 'label' => __( 'Page background', 'terra-firma' ), 'default' => '#f0f0f1' ),
			array( 'key' => 'button', 'type' => 'color', 'label' => __( 'Button color', 'terra-firma' ), 'default' => '#2271b1' ),
			array( 'key' => 'hide_language', 'type' => 'checkbox', 'label' => __( 'Hide the language switcher', 'terra-firma' ), 'default' => true ),
		);
	}

	public function init() {
		add_filter( 'login_headerurl', array( $this, 'url' ) );
		add_filter( 'login_headertext', array( $this, 'text' ) );
		add_action( 'login_enqueue_scripts', array( $this, 'css' ) );
		if ( $this->get( 'hide_language', true ) ) {
			add_filter( 'login_display_language_dropdown', '__return_false' );
		}
	}

	public function url() {
		return home_url( '/' );
	}

	public function text() {
		return get_bloginfo( 'name' );
	}

	private function logo() {
		$url = (string) $this->get( 'logo_url', '' );
		if ( $url ) {
			return $url;
		}
		$logo_id = (int) get_theme_mod( 'custom_logo' );
		if ( $logo_id ) {
			$src = wp_get_attachment_image_url( $logo_id, 'medium' );
			if ( $src ) {
				return $src;
			}
		}
		return (string) get_site_icon_url( 192 );
	}

	public function css() {
		$logo   = $this->logo();
		$width  = (int) $this->get( 'logo_width', 120 );
		$bg     = (string) $this->get( 'bg', '#f0f0f1' );
		$button = (string) $this->get( 'button', '#2271b1' );

		$css = 'body.login{background:' . $bg . '}'
			. '.wp-core-ui .button-primary{background:' . $button . ';border-color:' . $button . '}'
			. '.wp-core-ui .button-primary:hover,.wp-core-ui .button-primary:focus{background:' . $button . ';border-color:' . $button . ';filter:brightness(.9)}'
			. '.login a:focus{box-shadow:0 0 0 2px ' . $button . '}';
		if ( $logo ) {
			$css .= '.login h1 a{background-image:url("' . esc_url( $logo ) . '");background-size:contain;background-position:center;width:' . $width . 'px;height:' . $width . 'px}';
		} else {
			$css .= '.login h1 a{background:none;text-indent:0;width:auto;height:auto;font-size:24px;font-weight:600;color:#1d2327}';
		}
		echo '<style>' . wp_strip_all_tags( $css ) . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built from sanitized values.
	}
}

return new TF_Mod_Login_Site_Identity();

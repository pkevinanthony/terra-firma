<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Wider_Admin_Menu extends TF_Module {

	public $id       = 'wider_admin_menu';
	public $category = 'admin';

	public function title() {
		return __( 'Wider Admin Menu', 'terra-firma' );
	}

	public function description() {
		return __( 'Widen the admin sidebar so long menu labels fit on one line.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array(
				'key'     => 'width',
				'type'    => 'select',
				'label'   => __( 'Width', 'terra-firma' ),
				'options' => array(
					'180' => '180px',
					'200' => '200px',
					'220' => '220px',
					'240' => '240px',
					'260' => '260px',
				),
				'default' => '200',
			),
		);
	}

	public function init() {
		add_action( 'admin_head', array( $this, 'css' ), 99 );
	}

	public function css() {
		$w = (int) $this->get( 'width', '200' );
		if ( $w <= 160 ) {
			return;
		}
		$css = "@media screen and (min-width:961px){"
			. "body:not(.folded) #adminmenuback,body:not(.folded) #adminmenuwrap,body:not(.folded) #adminmenu,body:not(.folded) #adminmenu .wp-submenu{width:{$w}px}"
			. "body:not(.folded) #adminmenu .wp-submenu{left:{$w}px}"
			. "body:not(.folded) #wpcontent,body:not(.folded) #wpfooter{margin-left:{$w}px}"
			. "body:not(.folded) #adminmenu .wp-has-current-submenu .wp-submenu,body:not(.folded) #adminmenu .wp-has-current-submenu.opensub .wp-submenu{left:auto;width:auto}"
			. "body:not(.folded) .edit-post-layout .interface-interface-skeleton,body:not(.folded) .interface-interface-skeleton{left:{$w}px}"
			. "}";
		echo '<style id="tf-wider-menu">' . $css . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput -- integer width only.
	}
}

return new TF_Mod_Wider_Admin_Menu();

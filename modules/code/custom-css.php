<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Custom_CSS extends TF_Module {

	public $id       = 'custom_css';
	public $category = 'code';

	public function title() {
		return __( 'Custom Admin & Front-end CSS', 'terra-firma' );
	}

	public function description() {
		return __( 'Add your own CSS to the admin area, the public site, or both.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array(
				'key'         => 'frontend',
				'type'        => 'code',
				'rows'        => 8,
				'label'       => __( 'Front-end CSS', 'terra-firma' ),
				'placeholder' => '.site-header { … }',
				'default'     => '',
			),
			array(
				'key'     => 'admin',
				'type'    => 'code',
				'rows'    => 8,
				'label'   => __( 'Admin CSS', 'terra-firma' ),
				'default' => '',
			),
		);
	}

	public function init() {
		add_action( 'wp_head', array( $this, 'frontend' ), 999 );
		add_action( 'admin_head', array( $this, 'admin' ), 999 );
	}

	private function out( $css ) {
		$css = trim( preg_replace( "#</?style[^>]*>#i", "", (string) $css ) );
		if ( '' !== $css ) {
			echo "<style id=\"tf-custom-css\">\n" . $css . "\n</style>\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- style tags removed; CSS is admin-supplied.
		}
	}

	public function frontend() {
		$this->out( $this->get( 'frontend', '' ) );
	}

	public function admin() {
		$this->out( $this->get( 'admin', '' ) );
	}
}

return new TF_Mod_Custom_CSS();

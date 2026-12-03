<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Insert_Code extends TF_Module {

	public $id       = 'insert_code';
	public $category = 'code';

	public function title() {
		return __( 'Insert <head>, <body> and Footer Code', 'terra-firma' );
	}

	public function description() {
		return __( 'Add analytics tags, pixels, verification meta tags or scripts to every front-end page. Only administrators who can post unfiltered HTML can save this.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array(
				'key'         => 'head',
				'type'        => 'code',
				'rows'        => 6,
				'label'       => __( 'Inside <head>', 'terra-firma' ),
				'placeholder' => '<!-- e.g. Google tag -->',
				'default'     => '',
			),
			array(
				'key'     => 'body',
				'type'    => 'code',
				'rows'    => 4,
				'label'   => __( 'Right after <body> opens', 'terra-firma' ),
				'default' => '',
				'description' => __( 'Needs a theme that calls wp_body_open() (most do).', 'terra-firma' ),
			),
			array(
				'key'     => 'footer',
				'type'    => 'code',
				'rows'    => 4,
				'label'   => __( 'Before </body> closes', 'terra-firma' ),
				'default' => '',
			),
			array(
				'key'     => 'priority',
				'type'    => 'number',
				'label'   => __( 'Hook priority', 'terra-firma' ),
				'default' => 10,
				'min'     => 1,
				'max'     => 9999,
			),
		);
	}

	public function init() {
		$p = (int) $this->get( 'priority', 10 );
		add_action( 'wp_head', array( $this, 'head' ), $p );
		add_action( 'wp_body_open', array( $this, 'body' ), $p );
		add_action( 'wp_footer', array( $this, 'footer' ), $p );
	}

	public function head() {
		echo (string) $this->get( 'head', '' ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- admin-supplied raw code.
	}

	public function body() {
		echo (string) $this->get( 'body', '' ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	public function footer() {
		echo (string) $this->get( 'footer', '' ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput
	}
}

return new TF_Mod_Insert_Code();

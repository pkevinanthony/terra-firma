<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Admin_Footer_Text extends TF_Module {

	public $id       = 'admin_footer_text';
	public $category = 'admin';

	public function title() {
		return __( 'Custom Admin Footer Text', 'terra-firma' );
	}

	public function description() {
		return __( 'Replace the text at the bottom of every admin screen. Basic HTML (links, bold) is allowed.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array(
				'key'         => 'left',
				'type'        => 'html',
				'rows'        => 2,
				'label'       => __( 'Left side', 'terra-firma' ),
				'placeholder' => __( 'Built and maintained by …', 'terra-firma' ),
				'default'     => '',
			),
			array(
				'key'         => 'right',
				'type'        => 'html',
				'rows'        => 2,
				'label'       => __( 'Right side (replaces the WordPress version)', 'terra-firma' ),
				'default'     => '',
			),
		);
	}

	public function init() {
		add_filter( 'admin_footer_text', array( $this, 'left' ), 99 );
		add_filter( 'update_footer', array( $this, 'right' ), 99 );
	}

	public function left( $text ) {
		$v = (string) $this->get( 'left', '' );
		return '' !== $v ? wp_kses_post( $v ) : $text;
	}

	public function right( $text ) {
		$v = (string) $this->get( 'right', '' );
		return '' !== $v ? wp_kses_post( $v ) : $text;
	}
}

return new TF_Mod_Admin_Footer_Text();

<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Disable_Gutenberg extends TF_Module {

	public $id       = 'disable_gutenberg';
	public $category = 'disable';

	public function title() {
		return __( 'Disable Block Editor (Gutenberg)', 'terra-firma' );
	}

	public function description() {
		return __( 'Use the Classic Editor for the post types you choose, and optionally the classic Widgets screen.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array(
				'key'     => 'post_types',
				'type'    => 'multicheck',
				'label'   => __( 'Use the classic editor for', 'terra-firma' ),
				'options' => $this->post_type_options( array( 'show_ui' => true ) ),
				'default' => array( 'post', 'page' ),
			),
			array(
				'key'     => 'classic_widgets',
				'type'    => 'checkbox',
				'label'   => __( 'Restore the classic Widgets screen', 'terra-firma' ),
				'default' => true,
			),
			array(
				'key'         => 'remove_block_css',
				'type'        => 'checkbox',
				'label'       => __( 'Remove block library CSS from the front end', 'terra-firma' ),
				'description' => __( 'Only if no page uses blocks. Do not use with block themes.', 'terra-firma' ),
				'default'     => false,
			),
		);
	}

	public function init() {
		add_filter( 'use_block_editor_for_post_type', array( $this, 'editor' ), 99, 2 );
		if ( $this->get( 'classic_widgets', true ) ) {
			add_filter( 'use_widgets_block_editor', '__return_false' );
			add_filter( 'gutenberg_use_widgets_block_editor', '__return_false' );
		}
		if ( $this->get( 'remove_block_css', false ) ) {
			add_action( 'wp_enqueue_scripts', array( $this, 'css' ), 100 );
		}
	}

	public function editor( $use, $post_type ) {
		return in_array( $post_type, (array) $this->get( 'post_types', array( 'post', 'page' ) ), true ) ? false : $use;
	}

	public function css() {
		if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
			return;
		}
		foreach ( array( 'wp-block-library', 'wp-block-library-theme', 'global-styles', 'classic-theme-styles' ) as $h ) {
			wp_dequeue_style( $h );
		}
	}
}

return new TF_Mod_Disable_Gutenberg();

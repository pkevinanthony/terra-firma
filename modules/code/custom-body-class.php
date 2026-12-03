<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Custom_Body_Class extends TF_Module {

	public $id       = 'custom_body_class';
	public $category = 'code';

	const META = '_tf_body_class';

	public function title() {
		return __( 'Custom Body Class', 'terra-firma' );
	}

	public function description() {
		return __( 'Adds a “Body classes” box to the editor so you can give individual pages their own CSS classes.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array(
				'key'     => 'post_types',
				'type'    => 'multicheck',
				'label'   => __( 'Enable for', 'terra-firma' ),
				'options' => $this->post_type_options(),
				'default' => array( 'post', 'page' ),
			),
		);
	}

	public function init() {
		add_action( 'add_meta_boxes', array( $this, 'box' ) );
		add_action( 'save_post', array( $this, 'save' ) );
		add_filter( 'body_class', array( $this, 'classes' ) );
	}

	public function box( $post_type ) {
		if ( in_array( $post_type, (array) $this->get( 'post_types', array() ), true ) ) {
			add_meta_box( 'tf_body_class', __( 'Body classes', 'terra-firma' ), array( $this, 'render' ), $post_type, 'side', 'low' );
		}
	}

	public function render( $post ) {
		wp_nonce_field( 'tf_body_class', 'tf_body_class_nonce' );
		echo '<input type="text" class="widefat" name="tf_body_class" value="' . esc_attr( (string) get_post_meta( $post->ID, self::META, true ) ) . '" placeholder="landing dark-header" />';
		echo '<p class="description">' . esc_html__( 'Space-separated.', 'terra-firma' ) . '</p>';
	}

	public function save( $post_id ) {
		if ( ! isset( $_POST['tf_body_class_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tf_body_class_nonce'] ) ), 'tf_body_class' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$raw     = isset( $_POST['tf_body_class'] ) ? sanitize_text_field( wp_unslash( $_POST['tf_body_class'] ) ) : '';
		$classes = array_filter( array_map( 'sanitize_html_class', preg_split( '/\s+/', $raw ) ) );
		if ( $classes ) {
			update_post_meta( $post_id, self::META, implode( ' ', $classes ) );
		} else {
			delete_post_meta( $post_id, self::META );
		}
	}

	public function classes( $classes ) {
		if ( is_singular() ) {
			$extra = (string) get_post_meta( get_queried_object_id(), self::META, true );
			if ( $extra ) {
				$classes = array_merge( $classes, explode( ' ', $extra ) );
			}
		}
		return $classes;
	}
}

return new TF_Mod_Custom_Body_Class();

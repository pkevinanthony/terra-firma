<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Post_Type_Switcher extends TF_Module {

	public $id       = 'post_type_switcher';
	public $category = 'content';

	public function title() {
		return __( 'Post Type Switcher', 'terra-firma' );
	}

	public function description() {
		return __( 'Adds a “Post type” box to the editor so you can turn a post into a page (or any other type) without copying content.', 'terra-firma' );
	}

	public function init() {
		add_action( 'add_meta_boxes', array( $this, 'box' ), 10, 2 );
		add_filter( 'wp_insert_post_data', array( $this, 'switch_type' ), 10, 2 );
	}

	private function targets() {
		$out = array();
		foreach ( get_post_types( array( 'show_ui' => true ), 'objects' ) as $slug => $obj ) {
			if ( in_array( $slug, array( 'attachment', 'wp_block', 'wp_navigation', 'wp_template', 'wp_template_part', 'tf_snippet' ), true ) ) {
				continue;
			}
			if ( current_user_can( $obj->cap->create_posts ) ) {
				$out[ $slug ] = $obj->labels->singular_name;
			}
		}
		return $out;
	}

	public function box( $post_type, $post ) {
		$targets = $this->targets();
		if ( ! isset( $targets[ $post_type ] ) || count( $targets ) < 2 ) {
			return;
		}
		add_meta_box( 'tf_post_type_switcher', __( 'Post type', 'terra-firma' ), array( $this, 'render' ), $post_type, 'side', 'low' );
	}

	public function render( $post ) {
		wp_nonce_field( 'tf_switch_type', 'tf_switch_type_nonce' );
		echo '<select name="tf_post_type" class="widefat">';
		foreach ( $this->targets() as $slug => $label ) {
			echo '<option value="' . esc_attr( $slug ) . '"' . selected( $post->post_type, $slug, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select><p class="description">' . esc_html__( 'Takes effect when you save. Categories and tags that don’t exist on the new type are ignored.', 'terra-firma' ) . '</p>';
	}

	public function switch_type( $data, $postarr ) {
		if ( ! isset( $_POST['tf_switch_type_nonce'], $_POST['tf_post_type'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tf_switch_type_nonce'] ) ), 'tf_switch_type' ) ) {
			return $data;
		}
		if ( empty( $postarr['ID'] ) || in_array( $data['post_type'], array( 'revision', 'nav_menu_item' ), true ) ) {
			return $data;
		}
		$new     = sanitize_key( wp_unslash( $_POST['tf_post_type'] ) );
		$targets = $this->targets();
		if ( $new !== $data['post_type'] && isset( $targets[ $new ] ) && current_user_can( 'edit_post', (int) $postarr['ID'] ) ) {
			$data['post_type'] = $new;
			if ( ! is_post_type_hierarchical( $new ) ) {
				$data['post_parent'] = 0;
			}
		}
		return $data;
	}
}

return new TF_Mod_Post_Type_Switcher();

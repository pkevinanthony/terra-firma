<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Content_Duplication extends TF_Module {

	public $id          = 'content_duplication';
	public $category    = 'content';

	public function title() {
		return __( 'Content Duplication', 'terra-firma' );
	}

	public function description() {
		return __( 'Adds a “Duplicate” link to posts, pages and custom post types. The copy is saved as a draft with its taxonomies and custom fields.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array(
				'key'         => 'post_types',
				'type'        => 'multicheck',
				'label'       => __( 'Enable for', 'terra-firma' ),
				'options'     => $this->post_type_options( array( 'show_ui' => true ) ),
				'default'     => array( 'post', 'page' ),
			),
			array(
				'key'     => 'redirect',
				'type'    => 'select',
				'label'   => __( 'After duplicating', 'terra-firma' ),
				'options' => array(
					'edit' => __( 'Open the copy in the editor', 'terra-firma' ),
					'list' => __( 'Return to the list', 'terra-firma' ),
				),
				'default' => 'edit',
			),
		);
	}

	public function init() {
		add_filter( 'post_row_actions', array( $this, 'row_action' ), 10, 2 );
		add_filter( 'page_row_actions', array( $this, 'row_action' ), 10, 2 );
		add_action( 'admin_bar_menu', array( $this, 'admin_bar' ), 90 );
		add_action( 'admin_post_tf_duplicate', array( $this, 'handle' ) );
	}

	private function enabled_for( $type ) {
		return in_array( $type, (array) $this->get( 'post_types', array( 'post', 'page' ) ), true );
	}

	private function link( $post_id ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=tf_duplicate&post=' . (int) $post_id ), 'tf_duplicate_' . $post_id );
	}

	private function can_duplicate( $post ) {
		if ( ! $post || ! $this->enabled_for( $post->post_type ) ) {
			return false;
		}
		$pto = get_post_type_object( $post->post_type );
		return $pto && current_user_can( 'edit_post', $post->ID ) && current_user_can( $pto->cap->create_posts );
	}

	public function row_action( $actions, $post ) {
		if ( $this->can_duplicate( $post ) && 'trash' !== $post->post_status ) {
			$actions['tf_duplicate'] = '<a href="' . esc_url( $this->link( $post->ID ) ) . '">' . esc_html__( 'Duplicate', 'terra-firma' ) . '</a>';
		}
		return $actions;
	}

	public function admin_bar( $bar ) {
		if ( ! is_admin() ) {
			$post = is_singular() ? get_queried_object() : null;
		} else {
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$post = ( $screen && 'post' === $screen->base && isset( $_GET['post'] ) ) ? get_post( (int) $_GET['post'] ) : null;
		}
		if ( $post instanceof WP_Post && $this->can_duplicate( $post ) ) {
			$bar->add_node(
				array(
					'id'    => 'tf-duplicate',
					'title' => __( 'Duplicate', 'terra-firma' ),
					'href'  => $this->link( $post->ID ),
				)
			);
		}
	}

	public function handle() {
		$id = isset( $_GET['post'] ) ? (int) $_GET['post'] : 0;
		check_admin_referer( 'tf_duplicate_' . $id );

		$post = get_post( $id );
		if ( ! $this->can_duplicate( $post ) ) {
			wp_die( esc_html__( 'You are not allowed to duplicate this item.', 'terra-firma' ) );
		}

		$new_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'      => $post->post_type,
					'post_status'    => 'draft',
					/* translators: %s: original title */
					'post_title'     => sprintf( __( '%s (Copy)', 'terra-firma' ), $post->post_title ),
					'post_content'   => $post->post_content,
					'post_excerpt'   => $post->post_excerpt,
					'post_author'    => get_current_user_id(),
					'post_parent'    => $post->post_parent,
					'menu_order'     => $post->menu_order,
					'comment_status' => $post->comment_status,
					'ping_status'    => $post->ping_status,
					'post_password'  => $post->post_password,
				)
			),
			true
		);

		if ( is_wp_error( $new_id ) ) {
			wp_die( esc_html( $new_id->get_error_message() ) );
		}

		foreach ( get_object_taxonomies( $post->post_type ) as $tax ) {
			$terms = wp_get_object_terms( $post->ID, $tax, array( 'fields' => 'ids' ) );
			if ( ! is_wp_error( $terms ) && $terms ) {
				wp_set_object_terms( $new_id, $terms, $tax );
			}
		}

		$skip = array( '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_old_date' );
		foreach ( get_post_meta( $post->ID ) as $key => $values ) {
			if ( in_array( $key, $skip, true ) ) {
				continue;
			}
			foreach ( $values as $value ) {
				add_post_meta( $new_id, $key, wp_slash( maybe_unserialize( $value ) ) );
			}
		}

		$url = 'list' === $this->get( 'redirect', 'edit' )
			? admin_url( 'edit.php?post_type=' . $post->post_type )
			: get_edit_post_link( $new_id, 'raw' );

		wp_safe_redirect( $url );
		exit;
	}
}

return new TF_Mod_Content_Duplication();

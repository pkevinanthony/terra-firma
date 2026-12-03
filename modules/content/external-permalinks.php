<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_External_Permalinks extends TF_Module {

	public $id       = 'external_permalinks';
	public $category = 'content';

	const META = '_tf_external_url';

	public function title() {
		return __( 'External Permalinks', 'terra-firma' );
	}

	public function description() {
		return __( 'Let a post point somewhere else: set an external URL and every link to the post goes there, and visiting the post redirects to it. Great for listing articles you wrote on other sites.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array(
				'key'     => 'post_types',
				'type'    => 'multicheck',
				'label'   => __( 'Enable for', 'terra-firma' ),
				'options' => $this->post_type_options(),
				'default' => array( 'post' ),
			),
			array( 'key' => 'new_tab', 'type' => 'checkbox', 'label' => __( 'Open external permalinks in a new tab (in menus)', 'terra-firma' ), 'default' => false ),
		);
	}

	public function init() {
		add_action( 'add_meta_boxes', array( $this, 'box' ) );
		add_action( 'save_post', array( $this, 'save' ) );
		add_filter( 'post_link', array( $this, 'filter_link' ), 99, 2 );
		add_filter( 'page_link', array( $this, 'filter_page_link' ), 99, 2 );
		add_filter( 'post_type_link', array( $this, 'filter_link' ), 99, 2 );
		add_action( 'template_redirect', array( $this, 'redirect' ), 1 );
		if ( $this->get( 'new_tab', false ) ) {
			add_filter( 'nav_menu_link_attributes', array( $this, 'menu_attrs' ), 10, 2 );
		}
	}

	private function enabled_for( $type ) {
		return in_array( $type, (array) $this->get( 'post_types', array() ), true );
	}

	private function url_for( $post_id ) {
		return (string) get_post_meta( $post_id, self::META, true );
	}

	public function box( $post_type ) {
		if ( $this->enabled_for( $post_type ) ) {
			add_meta_box( 'tf_external_permalink', __( 'External permalink', 'terra-firma' ), array( $this, 'render' ), $post_type, 'side', 'low' );
		}
	}

	public function render( $post ) {
		wp_nonce_field( 'tf_external_permalink', 'tf_external_permalink_nonce' );
		echo '<input type="url" class="widefat" name="tf_external_url" value="' . esc_attr( $this->url_for( $post->ID ) ) . '" placeholder="https://" />';
		echo '<p class="description">' . esc_html__( 'Leave blank to use the normal permalink.', 'terra-firma' ) . '</p>';
	}

	public function save( $post_id ) {
		if ( ! isset( $_POST['tf_external_permalink_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tf_external_permalink_nonce'] ) ), 'tf_external_permalink' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$url = isset( $_POST['tf_external_url'] ) ? esc_url_raw( trim( wp_unslash( $_POST['tf_external_url'] ) ), array( 'http', 'https' ) ) : ''; // phpcs:ignore
		if ( $url ) {
			update_post_meta( $post_id, self::META, $url );
		} else {
			delete_post_meta( $post_id, self::META );
		}
	}

	public function filter_link( $link, $post ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $link; // Keep "View" links in the admin pointing at the real post.
		}
		$post = get_post( $post );
		if ( $post && $this->enabled_for( $post->post_type ) ) {
			$url = $this->url_for( $post->ID );
			return $url ? $url : $link;
		}
		return $link;
	}

	public function filter_page_link( $link, $post_id ) {
		return $this->filter_link( $link, $post_id );
	}

	public function redirect() {
		if ( ! is_singular() ) {
			return;
		}
		$post = get_queried_object();
		if ( $post instanceof WP_Post && $this->enabled_for( $post->post_type ) ) {
			$url = $this->url_for( $post->ID );
			if ( $url ) {
				wp_redirect( $url, 302, 'Terra Firma' ); // phpcs:ignore WordPress.Security.SafeRedirect -- editor-set external URL.
				exit;
			}
		}
	}

	public function menu_attrs( $atts, $item ) {
		if ( 'post_type' === $item->type && $this->url_for( (int) $item->object_id ) ) {
			$atts['target'] = '_blank';
			$atts['rel']    = 'noopener';
		}
		return $atts;
	}
}

return new TF_Mod_External_Permalinks();

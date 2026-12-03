<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Public_Preview extends TF_Module {

	public $id       = 'public_preview';
	public $category = 'content';

	const META = '_tf_preview_key';

	public function title() {
		return __( 'Public Preview for Drafts', 'terra-firma' );
	}

	public function description() {
		return __( 'Share a secret link to a draft with someone who doesn’t have an account. Turn it on in the “Public preview” box in the editor; links stop working when you turn it off or publish.', 'terra-firma' );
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
			array( 'key' => 'days', 'type' => 'number', 'label' => __( 'Links expire after (days)', 'terra-firma' ), 'default' => 14, 'min' => 0, 'max' => 365, 'description' => __( '0 = never.', 'terra-firma' ) ),
		);
	}

	public function init() {
		add_action( 'add_meta_boxes', array( $this, 'box' ) );
		add_action( 'save_post', array( $this, 'save' ) );
		add_action( 'transition_post_status', array( $this, 'on_publish' ), 10, 3 );
		add_filter( 'query_vars', array( $this, 'qv' ) );
		add_action( 'pre_get_posts', array( $this, 'maybe_show' ) );
	}

	public function qv( $vars ) {
		$vars[] = 'tf_preview';
		return $vars;
	}

	private function enabled_for( $type ) {
		return in_array( $type, (array) $this->get( 'post_types', array() ), true );
	}

	public function box( $post_type ) {
		if ( $this->enabled_for( $post_type ) ) {
			add_meta_box( 'tf_public_preview', __( 'Public preview', 'terra-firma' ), array( $this, 'render' ), $post_type, 'side', 'low' );
		}
	}

	private function link( $post ) {
		$data = get_post_meta( $post->ID, self::META, true );
		if ( ! is_array( $data ) || empty( $data['key'] ) ) {
			return '';
		}
		$args = array( 'tf_preview' => $data['key'] );
		if ( 'page' === $post->post_type ) {
			$args['page_id'] = $post->ID;
		} else {
			$args['p']         = $post->ID;
			$args['post_type'] = $post->post_type;
		}
		return add_query_arg( $args, home_url( '/' ) );
	}

	public function render( $post ) {
		wp_nonce_field( 'tf_public_preview', 'tf_public_preview_nonce' );
		if ( 'publish' === $post->post_status ) {
			echo '<p class="description">' . esc_html__( 'This item is already published.', 'terra-firma' ) . '</p>';
			return;
		}
		$link = $this->link( $post );
		echo '<label><input type="checkbox" name="tf_public_preview" value="1" ' . checked( (bool) $link, true, false ) . ' /> ' . esc_html__( 'Enable a public preview link', 'terra-firma' ) . '</label>';
		if ( $link ) {
			echo '<p><input type="text" class="widefat" readonly value="' . esc_attr( $link ) . '" onclick="this.select()" /></p>';
		} else {
			echo '<p class="description">' . esc_html__( 'Save the draft to get the link.', 'terra-firma' ) . '</p>';
		}
	}

	public function save( $post_id ) {
		if ( ! isset( $_POST['tf_public_preview_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tf_public_preview_nonce'] ) ), 'tf_public_preview' ) || ! current_user_can( 'edit_post', $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( ! empty( $_POST['tf_public_preview'] ) ) {
			$data = get_post_meta( $post_id, self::META, true );
			if ( ! is_array( $data ) || empty( $data['key'] ) ) {
				update_post_meta( $post_id, self::META, array( 'key' => wp_generate_password( 24, false ), 'created' => time() ) );
			}
		} else {
			delete_post_meta( $post_id, self::META );
		}
	}

	public function on_publish( $new, $old, $post ) {
		if ( 'publish' === $new && 'publish' !== $old ) {
			delete_post_meta( $post->ID, self::META );
		}
	}

	public function maybe_show( $q ) {
		if ( is_admin() || ! $q->is_main_query() ) {
			return;
		}
		$key = (string) $q->get( 'tf_preview' );
		$id  = (int) ( $q->get( 'p' ) ? $q->get( 'p' ) : $q->get( 'page_id' ) );
		if ( '' === $key || ! $id ) {
			return;
		}
		$data = get_post_meta( $id, self::META, true );
		if ( ! is_array( $data ) || empty( $data['key'] ) || ! hash_equals( $data['key'], $key ) || ! $this->enabled_for( (string) get_post_type( $id ) ) ) {
			return;
		}
		$days = (int) $this->get( 'days', 14 );
		if ( $days && ( (int) $data['created'] + $days * DAY_IN_SECONDS ) < time() ) {
			return;
		}
		$q->set( 'post_status', array( 'draft', 'pending', 'future', 'publish' ) );
		add_filter( 'posts_results', array( $this, 'as_published' ), 10, 2 );
		add_action( 'wp_head', array( $this, 'noindex' ), 1 );
		add_filter( 'comments_open', '__return_false' );
	}

	public function as_published( $posts, $q ) {
		if ( $q->is_main_query() && 1 === count( $posts ) ) {
			$posts[0]->post_status = 'publish';
		}
		remove_filter( 'posts_results', array( $this, 'as_published' ), 10 );
		return $posts;
	}

	public function noindex() {
		echo '<meta name="robots" content="noindex, nofollow" />' . "\n";
	}
}

return new TF_Mod_Public_Preview();

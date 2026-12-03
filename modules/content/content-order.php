<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Content_Order extends TF_Module {

	public $id       = 'content_order';
	public $category = 'content';

	const PAGE = 'tf-order';

	public function title() {
		return __( 'Content Order', 'terra-firma' );
	}

	public function description() {
		return __( 'Adds an “Order” screen under each chosen post type where you drag items into the order you want. That order is used in the admin list and on the site (unless a theme or block asks for a different sort).', 'terra-firma' );
	}

	public function fields() {
		return array(
			array(
				'key'     => 'post_types',
				'type'    => 'multicheck',
				'label'   => __( 'Enable for', 'terra-firma' ),
				'options' => $this->post_type_options( array( 'show_ui' => true ) ),
				'default' => array( 'page' ),
			),
			array(
				'key'     => 'frontend',
				'type'    => 'checkbox',
				'label'   => __( 'Use this order on the front end too', 'terra-firma' ),
				'default' => true,
			),
		);
	}

	private function types() {
		return (array) $this->get( 'post_types', array( 'page' ) );
	}

	public function init() {
		add_action( 'admin_menu', array( $this, 'menus' ) );
		add_action( 'wp_ajax_tf_save_order', array( $this, 'save' ) );
		add_action( 'pre_get_posts', array( $this, 'sort' ) );
	}

	public function menus() {
		foreach ( $this->types() as $type ) {
			$obj = get_post_type_object( $type );
			if ( ! $obj ) {
				continue;
			}
			$parent = 'post' === $type ? 'edit.php' : 'edit.php?post_type=' . $type;
			add_submenu_page( $parent, __( 'Order', 'terra-firma' ), __( 'Order', 'terra-firma' ), $obj->cap->edit_others_posts, self::PAGE . '-' . $type, array( $this, 'render' ) );
		}
	}

	public function render() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$type = substr( $page, strlen( self::PAGE ) + 1 );
		$obj  = get_post_type_object( $type );
		if ( ! $obj || ! in_array( $type, $this->types(), true ) || ! current_user_can( $obj->cap->edit_others_posts ) ) {
			return;
		}
		wp_enqueue_script( 'jquery-ui-sortable' );

		$hier  = is_post_type_hierarchical( $type );
		$posts = get_posts(
			array(
				'post_type'      => $type,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page' => 1000,
				'orderby'        => array( 'menu_order' => 'ASC', 'title' => 'ASC' ),
				'post_parent'    => $hier ? 0 : '',
				'no_found_rows'  => true,
			)
		);
		?>
		<div class="wrap">
			<h1>
				<?php
				/* translators: %s: post type name */
				echo esc_html( sprintf( __( 'Order %s', 'terra-firma' ), $obj->labels->name ) );
				?>
			</h1>
			<p><?php esc_html_e( 'Drag items into place. The order saves automatically.', 'terra-firma' ); ?><?php echo $hier ? ' ' . esc_html__( 'Child items are ordered within their parent.', 'terra-firma' ) : ''; ?></p>
			<p id="tf-order-status" aria-live="polite"></p>
			<?php $this->list_level( $posts, $type, $hier ); ?>
		</div>
		<style>
			.tf-order-list{max-width:720px;margin:0}
			.tf-order-list li{background:#fff;border:1px solid #dcdcde;border-radius:4px;margin:4px 0;padding:0}
			.tf-order-list .tf-order-row{display:flex;align-items:center;gap:10px;padding:8px 12px;cursor:move}
			.tf-order-list .tf-order-status{color:#646970;font-size:12px;margin-left:auto}
			.tf-order-list .tf-order-list{margin:4px 8px 8px 28px}
			.tf-order-ph{height:38px;border:1px dashed #2271b1;background:#f0f6fc;border-radius:4px;margin:4px 0}
		</style>
		<script>
		jQuery( function ( $ ) {
			var nonce = <?php echo wp_json_encode( wp_create_nonce( 'tf_save_order' ) ); ?>;
			$( '.tf-order-list' ).sortable( {
				items: '> li',
				handle: '> .tf-order-row',
				placeholder: 'tf-order-ph',
				update: function () {
					var ids = $( this ).children( 'li' ).map( function () { return $( this ).data( 'id' ); } ).get();
					$( '#tf-order-status' ).text( <?php echo wp_json_encode( __( 'Saving…', 'terra-firma' ) ); ?> );
					$.post( ajaxurl, { action: 'tf_save_order', nonce: nonce, type: <?php echo wp_json_encode( $type ); ?>, ids: ids } )
						.done( function ( r ) { $( '#tf-order-status' ).text( r && r.success ? <?php echo wp_json_encode( __( 'Order saved.', 'terra-firma' ) ); ?> : <?php echo wp_json_encode( __( 'Could not save.', 'terra-firma' ) ); ?> ); } )
						.fail( function () { $( '#tf-order-status' ).text( <?php echo wp_json_encode( __( 'Could not save.', 'terra-firma' ) ); ?> ); } );
				}
			} );
		} );
		</script>
		<?php
	}

	private function list_level( $posts, $type, $hier ) {
		if ( ! $posts ) {
			echo '<p>' . esc_html__( 'Nothing to order yet.', 'terra-firma' ) . '</p>';
			return;
		}
		echo '<ul class="tf-order-list">';
		foreach ( $posts as $p ) {
			echo '<li data-id="' . (int) $p->ID . '"><div class="tf-order-row"><span class="dashicons dashicons-menu" aria-hidden="true"></span>' . esc_html( get_the_title( $p ) ? get_the_title( $p ) : __( '(no title)', 'terra-firma' ) );
			if ( 'publish' !== $p->post_status ) {
				echo '<span class="tf-order-status">' . esc_html( get_post_status_object( $p->post_status )->label ?? $p->post_status ) . '</span>';
			}
			echo '</div>';
			if ( $hier ) {
				$children = get_posts(
					array(
						'post_type'      => $type,
						'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
						'posts_per_page' => 1000,
						'orderby'        => array( 'menu_order' => 'ASC', 'title' => 'ASC' ),
						'post_parent'    => $p->ID,
						'no_found_rows'  => true,
					)
				);
				if ( $children ) {
					$this->list_level( $children, $type, $hier );
				}
			}
			echo '</li>';
		}
		echo '</ul>';
	}

	public function save() {
		check_ajax_referer( 'tf_save_order', 'nonce' );
		$type = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : '';
		$obj  = get_post_type_object( $type );
		if ( ! $obj || ! in_array( $type, $this->types(), true ) || ! current_user_can( $obj->cap->edit_others_posts ) ) {
			wp_send_json_error( null, 403 );
		}
		$ids = isset( $_POST['ids'] ) ? array_map( 'intval', (array) wp_unslash( $_POST['ids'] ) ) : array();
		global $wpdb;
		foreach ( $ids as $i => $id ) {
			if ( get_post_type( $id ) !== $type || ! current_user_can( 'edit_post', $id ) ) {
				continue;
			}
			// Direct update avoids bumping modified dates and firing save hooks for every item.
			$wpdb->update( $wpdb->posts, array( 'menu_order' => $i ), array( 'ID' => $id ) ); // phpcs:ignore WordPress.DB
			clean_post_cache( $id );
		}
		wp_send_json_success();
	}

	public function sort( $q ) {
		$type = $q->get( 'post_type' );
		if ( ! is_string( $type ) || ! in_array( $type, $this->types(), true ) || $q->get( 'orderby' ) ) {
			// Front-end main queries for "post" have an empty post_type.
			if ( ! ( '' === $type && in_array( 'post', $this->types(), true ) && $q->is_main_query() && ( $q->is_home() || $q->is_archive() ) && ! $q->get( 'orderby' ) ) ) {
				return;
			}
		}
		if ( is_admin() ) {
			global $pagenow;
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( 'edit.php' !== $pagenow || isset( $_GET['orderby'] ) ) {
				return;
			}
		} elseif ( ! $this->get( 'frontend', true ) ) {
			return;
		}
		$q->set( 'orderby', array( 'menu_order' => 'ASC', 'date' => 'DESC' ) );
	}
}

return new TF_Mod_Content_Order();

<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Nav_Menu_Duplicator extends TF_Module {

	public $id       = 'nav_menu_duplicator';
	public $category = 'admin';

	public function title() {
		return __( 'Navigation Menu Duplicator', 'terra-firma' );
	}

	public function description() {
		return __( 'Adds a “Duplicate menu” link in Appearance → Menus that copies the selected menu with all its items and nesting.', 'terra-firma' );
	}

	public function init() {
		add_action( 'admin_footer-nav-menus.php', array( $this, 'link' ) );
		add_action( 'admin_post_tf_dup_menu', array( $this, 'handle' ) );
	}

	public function link() {
		global $nav_menu_selected_id;
		if ( empty( $nav_menu_selected_id ) || ! current_user_can( 'edit_theme_options' ) ) {
			return;
		}
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=tf_dup_menu&menu=' . (int) $nav_menu_selected_id ), 'tf_dup_menu_' . (int) $nav_menu_selected_id );
		?>
		<script>
		( function () {
			var box = document.querySelector( '#nav-menu-footer .major-publishing-actions' ) || document.querySelector( '.menu-management .major-publishing-actions' );
			if ( ! box ) { return; }
			var a = document.createElement( 'a' );
			a.href = <?php echo wp_json_encode( $url ); ?>;
			a.className = 'button';
			a.style.marginRight = '8px';
			a.textContent = <?php echo wp_json_encode( __( 'Duplicate menu', 'terra-firma' ) ); ?>;
			var save = box.querySelector( '.publishing-action' );
			( save || box ).insertBefore( a, ( save || box ).firstChild );
		} )();
		</script>
		<?php
	}

	public function handle() {
		$id = isset( $_GET['menu'] ) ? (int) $_GET['menu'] : 0;
		check_admin_referer( 'tf_dup_menu_' . $id );
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ) );
		}
		$menu = wp_get_nav_menu_object( $id );
		if ( ! $menu ) {
			wp_die( esc_html__( 'Menu not found.', 'terra-firma' ) );
		}

		$name = $menu->name . ' ' . __( '(Copy)', 'terra-firma' );
		$n    = 2;
		while ( wp_get_nav_menu_object( $name ) ) {
			/* translators: 1: menu name, 2: number */
			$name = sprintf( __( '%1$s (Copy %2$d)', 'terra-firma' ), $menu->name, $n++ );
		}
		$new_id = wp_create_nav_menu( $name );
		if ( is_wp_error( $new_id ) ) {
			wp_die( esc_html( $new_id->get_error_message() ) );
		}

		$items = wp_get_nav_menu_items( $id, array( 'post_status' => 'any' ) );
		$map   = array();
		usort(
			$items,
			function ( $a, $b ) {
				return $a->menu_order <=> $b->menu_order;
			}
		);
		foreach ( (array) $items as $item ) {
			$parent = (int) $item->menu_item_parent;
			$new    = wp_update_nav_menu_item(
				$new_id,
				0,
				array(
					'menu-item-object-id'   => $item->object_id,
					'menu-item-object'      => $item->object,
					'menu-item-type'        => $item->type,
					'menu-item-title'       => $item->title,
					'menu-item-url'         => $item->url,
					'menu-item-description' => $item->description,
					'menu-item-attr-title'  => $item->attr_title,
					'menu-item-target'      => $item->target,
					'menu-item-classes'     => implode( ' ', array_filter( (array) $item->classes ) ),
					'menu-item-xfn'         => $item->xfn,
					'menu-item-status'      => 'publish',
					'menu-item-position'    => $item->menu_order,
					'menu-item-parent-id'   => $parent && isset( $map[ $parent ] ) ? $map[ $parent ] : 0,
				)
			);
			if ( ! is_wp_error( $new ) ) {
				$map[ $item->ID ] = $new;
			}
		}

		wp_safe_redirect( admin_url( 'nav-menus.php?action=edit&menu=' . (int) $new_id ) );
		exit;
	}
}

return new TF_Mod_Nav_Menu_Duplicator();

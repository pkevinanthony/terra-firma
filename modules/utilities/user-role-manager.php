<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_User_Role_Manager extends TF_Module {

	public $id       = 'user_role_manager';
	public $category = 'utilities';

	const PAGE = 'tf-roles';

	public function title() {
		return __( 'User Role Manager', 'terra-firma' );
	}

	public function description() {
		return __( 'Adds Users → Roles, where you can create, copy, rename and delete roles and choose exactly what each role can do. The Administrator role is locked to keep you from locking yourself out.', 'terra-firma' );
	}

	public function card_extra() {
		if ( TF_Settings::is_enabled( $this->id ) ) {
			echo '<p><a class="button" href="' . esc_url( admin_url( 'users.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Manage roles', 'terra-firma' ) . '</a></p>';
		}
	}

	public function init() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_post_tf_role_add', array( $this, 'add' ) );
		add_action( 'admin_post_tf_role_save', array( $this, 'save' ) );
		add_action( 'admin_post_tf_role_delete', array( $this, 'delete' ) );
	}

	private function cap_check() {
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'promote_users' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ) );
		}
	}

	public function menu() {
		add_users_page( __( 'Roles', 'terra-firma' ), __( 'Roles', 'terra-firma' ), 'promote_users', self::PAGE, array( $this, 'render' ) );
	}

	private function url( $args = array() ) {
		return add_query_arg( $args, admin_url( 'users.php?page=' . self::PAGE ) );
	}

	/** Every capability known to any role, plus core ones. */
	private function all_caps() {
		$caps = array();
		foreach ( wp_roles()->roles as $role ) {
			foreach ( array_keys( (array) $role['capabilities'] ) as $c ) {
				if ( ! preg_match( '/^level_\d+$/', $c ) ) {
					$caps[ $c ] = true;
				}
			}
		}
		$caps = array_keys( $caps );
		sort( $caps );
		return $caps;
	}

	private function cap_group( $cap ) {
		$groups = array(
			'posts'    => '/(_posts?|_private_posts|_published_posts)$/',
			'pages'    => '/_pages?$|_private_pages|_published_pages/',
			'media'    => '/^upload_files$|^unfiltered_upload$/',
			'users'    => '/users?$|^promote_users|^list_users/',
			'themes'   => '/theme|customize|edit_theme_options/',
			'plugins'  => '/plugin/',
			'admin'    => '/^manage_|^update_|^install_|^export$|^import$|^edit_dashboard$|^unfiltered_html$|^moderate_comments$|^edit_files$|^delete_site$/',
		);
		foreach ( $groups as $g => $re ) {
			if ( preg_match( $re, $cap ) ) {
				return $g;
			}
		}
		return 'other';
	}

	public function render() {
		if ( ! current_user_can( 'promote_users' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$edit = isset( $_GET['role'] ) ? sanitize_key( wp_unslash( $_GET['role'] ) ) : '';
		$msg  = isset( $_GET['tf_msg'] ) ? sanitize_key( wp_unslash( $_GET['tf_msg'] ) ) : '';
		// phpcs:enable
		$roles  = wp_roles()->roles;
		$counts = count_users();
		$msgs   = array(
			'added'   => __( 'Role created.', 'terra-firma' ),
			'saved'   => __( 'Role saved.', 'terra-firma' ),
			'deleted' => __( 'Role deleted.', 'terra-firma' ),
			'exists'  => __( 'A role with that key already exists.', 'terra-firma' ),
			'inuse'   => __( 'Move users off this role before deleting it.', 'terra-firma' ),
			'locked'  => __( 'That role can’t be changed here.', 'terra-firma' ),
		);
		echo '<div class="wrap"><h1>' . esc_html__( 'Roles', 'terra-firma' ) . '</h1>';
		if ( isset( $msgs[ $msg ] ) ) {
			echo '<div class="notice notice-info is-dismissible tf-keep"><p>' . esc_html( $msgs[ $msg ] ) . '</p></div>';
		}

		if ( $edit && isset( $roles[ $edit ] ) ) {
			$this->render_edit( $edit, $roles[ $edit ] );
			echo '</div>';
			return;
		}

		echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th>' . esc_html__( 'Role', 'terra-firma' ) . '</th><th>' . esc_html__( 'Key', 'terra-firma' ) . '</th><th>' . esc_html__( 'Users', 'terra-firma' ) . '</th><th>' . esc_html__( 'Capabilities', 'terra-firma' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $roles as $key => $role ) {
			$n      = $counts['avail_roles'][ $key ] ?? 0;
			$caps   = count( array_filter( (array) $role['capabilities'] ) );
			$locked = 'administrator' === $key;
			echo '<tr><td><strong>' . esc_html( translate_user_role( $role['name'] ) ) . '</strong></td><td><code>' . esc_html( $key ) . '</code></td>';
			echo '<td><a href="' . esc_url( admin_url( 'users.php?role=' . $key ) ) . '">' . (int) $n . '</a></td><td>' . (int) $caps . '</td><td>';
			if ( ! $locked ) {
				echo '<a class="button button-small" href="' . esc_url( $this->url( array( 'role' => $key ) ) ) . '">' . esc_html__( 'Edit', 'terra-firma' ) . '</a> ';
				if ( ! $n && get_option( 'default_role' ) !== $key ) {
					echo '<a class="button button-small button-link-delete" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=tf_role_delete&role=' . $key ), 'tf_role_delete_' . $key ) ) . '" onclick="return confirm(' . esc_attr( wp_json_encode( __( 'Delete this role?', 'terra-firma' ) ) ) . ')">' . esc_html__( 'Delete', 'terra-firma' ) . '</a>';
				}
			} else {
				echo '<span class="description">' . esc_html__( 'Locked', 'terra-firma' ) . '</span>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';

		?>
		<h2><?php esc_html_e( 'Add a role', 'terra-firma' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="tf_role_add" />
			<?php wp_nonce_field( 'tf_role_add' ); ?>
			<table class="form-table" role="presentation">
				<tr><th><label for="tf_role_name"><?php esc_html_e( 'Name', 'terra-firma' ); ?></label></th><td><input type="text" id="tf_role_name" name="name" class="regular-text" required placeholder="Shop Manager" /></td></tr>
				<tr><th><label for="tf_role_key"><?php esc_html_e( 'Key', 'terra-firma' ); ?></label></th><td><input type="text" id="tf_role_key" name="key" class="regular-text" placeholder="shop_manager" /><p class="description"><?php esc_html_e( 'Optional. Made from the name if blank.', 'terra-firma' ); ?></p></td></tr>
				<tr><th><label for="tf_role_from"><?php esc_html_e( 'Copy capabilities from', 'terra-firma' ); ?></label></th><td><select id="tf_role_from" name="from"><option value=""><?php esc_html_e( '— Start empty (can only read) —', 'terra-firma' ); ?></option>
				<?php foreach ( $roles as $key => $role ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( translate_user_role( $role['name'] ) ); ?></option>
				<?php endforeach; ?>
				</select></td></tr>
			</table>
			<?php submit_button( __( 'Add role', 'terra-firma' ) ); ?>
		</form>
		</div>
		<?php
	}

	private function render_edit( $key, $role ) {
		$caps   = $this->all_caps();
		$groups = array();
		foreach ( $caps as $c ) {
			$groups[ $this->cap_group( $c ) ][] = $c;
		}
		$labels = array(
			'posts'   => __( 'Posts', 'terra-firma' ),
			'pages'   => __( 'Pages', 'terra-firma' ),
			'media'   => __( 'Media', 'terra-firma' ),
			'users'   => __( 'Users', 'terra-firma' ),
			'themes'  => __( 'Appearance', 'terra-firma' ),
			'plugins' => __( 'Plugins', 'terra-firma' ),
			'admin'   => __( 'Site administration', 'terra-firma' ),
			'other'   => __( 'Other (including plugin capabilities)', 'terra-firma' ),
		);
		$has = (array) $role['capabilities'];
		echo '<p><a href="' . esc_url( $this->url() ) . '">← ' . esc_html__( 'All roles', 'terra-firma' ) . '</a></p>';
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="tf_role_save" />
			<input type="hidden" name="role" value="<?php echo esc_attr( $key ); ?>" />
			<?php wp_nonce_field( 'tf_role_save_' . $key ); ?>
			<p><label><strong><?php esc_html_e( 'Name', 'terra-firma' ); ?></strong> <input type="text" name="name" value="<?php echo esc_attr( $role['name'] ); ?>" class="regular-text" /></label> <code><?php echo esc_html( $key ); ?></code></p>
			<p><input type="search" id="tf-cap-filter" placeholder="<?php esc_attr_e( 'Filter capabilities…', 'terra-firma' ); ?>" class="regular-text" /></p>
			<?php foreach ( $labels as $g => $label ) : ?>
				<?php if ( empty( $groups[ $g ] ) ) { continue; } ?>
				<h2><?php echo esc_html( $label ); ?></h2>
				<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:4px 16px">
					<?php foreach ( $groups[ $g ] as $c ) : ?>
						<label class="tf-cap"><input type="checkbox" name="caps[]" value="<?php echo esc_attr( $c ); ?>" <?php checked( ! empty( $has[ $c ] ) ); ?> /> <code><?php echo esc_html( $c ); ?></code></label>
					<?php endforeach; ?>
				</div>
			<?php endforeach; ?>
			<h2><?php esc_html_e( 'Add a custom capability', 'terra-firma' ); ?></h2>
			<p><input type="text" name="new_cap" class="regular-text" placeholder="manage_events" /></p>
			<?php submit_button( __( 'Save role', 'terra-firma' ) ); ?>
		</form>
		<script>
		document.getElementById('tf-cap-filter').addEventListener('input', function () {
			var q = this.value.toLowerCase();
			document.querySelectorAll('.tf-cap').forEach(function (l) { l.style.display = l.textContent.toLowerCase().indexOf(q) > -1 ? '' : 'none'; });
		});
		</script>
		<?php
	}

	public function add() {
		$this->cap_check();
		check_admin_referer( 'tf_role_add' );
		$name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$key  = isset( $_POST['key'] ) && '' !== $_POST['key'] ? sanitize_key( wp_unslash( $_POST['key'] ) ) : sanitize_key( str_replace( array( ' ', '-' ), '_', strtolower( $name ) ) );
		$from = isset( $_POST['from'] ) ? sanitize_key( wp_unslash( $_POST['from'] ) ) : '';
		if ( '' === $name || '' === $key ) {
			wp_safe_redirect( $this->url() );
			exit;
		}
		if ( get_role( $key ) ) {
			wp_safe_redirect( $this->url( array( 'tf_msg' => 'exists' ) ) );
			exit;
		}
		$caps = array( 'read' => true );
		if ( $from && get_role( $from ) ) {
			$caps = get_role( $from )->capabilities;
		}
		add_role( $key, $name, $caps );
		wp_safe_redirect( $this->url( array( 'role' => $key, 'tf_msg' => 'added' ) ) );
		exit;
	}

	public function save() {
		$this->cap_check();
		$key = isset( $_POST['role'] ) ? sanitize_key( wp_unslash( $_POST['role'] ) ) : '';
		check_admin_referer( 'tf_role_save_' . $key );
		$role = get_role( $key );
		if ( ! $role || 'administrator' === $key ) {
			wp_safe_redirect( $this->url( array( 'tf_msg' => 'locked' ) ) );
			exit;
		}
		$wanted = isset( $_POST['caps'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['caps'] ) ) : array();
		$new    = isset( $_POST['new_cap'] ) ? sanitize_key( wp_unslash( $_POST['new_cap'] ) ) : '';
		if ( $new ) {
			$wanted[] = $new;
		}
		$wanted = array_flip( $wanted );

		// Nobody can hand out a capability they don't have themselves.
		foreach ( array_keys( $wanted ) as $cap ) {
			if ( ! current_user_can( $cap ) && ! $role->has_cap( $cap ) && $cap !== $new ) {
				unset( $wanted[ $cap ] );
			}
		}
		foreach ( array_keys( (array) $role->capabilities ) as $cap ) {
			if ( ! isset( $wanted[ $cap ] ) ) {
				$role->remove_cap( $cap );
			}
		}
		foreach ( array_keys( $wanted ) as $cap ) {
			$role->add_cap( $cap );
		}

		$name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		if ( $name ) {
			$roles = wp_roles();
			if ( isset( $roles->roles[ $key ] ) && $roles->roles[ $key ]['name'] !== $name ) {
				$roles->roles[ $key ]['name'] = $name;
				$roles->role_names[ $key ]    = $name;
				update_option( $roles->role_key, $roles->roles );
			}
		}
		wp_safe_redirect( $this->url( array( 'role' => $key, 'tf_msg' => 'saved' ) ) );
		exit;
	}

	public function delete() {
		$this->cap_check();
		$key = isset( $_GET['role'] ) ? sanitize_key( wp_unslash( $_GET['role'] ) ) : '';
		check_admin_referer( 'tf_role_delete_' . $key );
		if ( 'administrator' === $key || get_option( 'default_role' ) === $key ) {
			wp_safe_redirect( $this->url( array( 'tf_msg' => 'locked' ) ) );
			exit;
		}
		$counts = count_users();
		if ( ! empty( $counts['avail_roles'][ $key ] ) ) {
			wp_safe_redirect( $this->url( array( 'tf_msg' => 'inuse' ) ) );
			exit;
		}
		remove_role( $key );
		wp_safe_redirect( $this->url( array( 'tf_msg' => 'deleted' ) ) );
		exit;
	}
}

return new TF_Mod_User_Role_Manager();

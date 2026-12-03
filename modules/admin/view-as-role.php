<?php
defined( 'ABSPATH' ) || exit;

/**
 * Lets an administrator browse the admin and site with a lower role's capabilities.
 * It only ever removes capabilities, and "Switch back" works without any capability.
 */
class TF_Mod_View_As_Role extends TF_Module {

	public $id       = 'view_as_role';
	public $category = 'admin';

	const META = 'tf_view_as_role';

	public function title() {
		return __( 'View Admin as Role', 'terra-firma' );
	}

	public function description() {
		return __( 'Adds a “View as” menu to the admin bar so administrators can see the dashboard and site exactly as an Editor, Author or any other role would. “Switch back” is always in the admin bar, and any page also offers a switch-back link.', 'terra-firma' );
	}

	public function init() {
		add_filter( 'user_has_cap', array( $this, 'limit' ), 9999, 4 );
		add_action( 'admin_bar_menu', array( $this, 'bar' ), 999 );
		add_action( 'init', array( $this, 'handle' ), 1 );
		add_action( 'admin_notices', array( $this, 'notice' ) );
		add_filter( 'wp_die_handler', array( $this, 'die_handler' ) );
	}

	private function viewing( $user_id = 0 ) {
		$user_id = $user_id ? $user_id : get_current_user_id();
		$role    = $user_id ? (string) get_user_meta( $user_id, self::META, true ) : '';
		return $role && get_role( $role ) ? $role : '';
	}

	public function limit( $allcaps, $caps, $args, $user ) {
		if ( ! ( $user instanceof WP_User ) || $user->ID !== get_current_user_id() ) {
			return $allcaps;
		}
		$role = $this->viewing( $user->ID );
		if ( ! $role ) {
			return $allcaps;
		}
		$role_caps = get_role( $role )->capabilities;
		// Only keep capabilities the chosen role has (never add any).
		foreach ( $allcaps as $cap => $grant ) {
			if ( empty( $role_caps[ $cap ] ) ) {
				$allcaps[ $cap ] = false;
			}
		}
		return $allcaps;
	}

	private function switch_url( $role ) {
		return wp_nonce_url( add_query_arg( 'tf_view_as', $role ? $role : '_reset', home_url( '/' ) ), 'tf_view_as' );
	}

	public function handle() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['tf_view_as'] ) || ! is_user_logged_in() ) {
			return;
		}
		check_admin_referer( 'tf_view_as' );
		$uid  = get_current_user_id();
		$role = sanitize_key( wp_unslash( $_GET['tf_view_as'] ) );

		if ( '_reset' === $role ) {
			delete_user_meta( $uid, self::META );
			wp_safe_redirect( admin_url() );
			exit;
		}
		// Starting requires real admin rights (we're not viewing yet at this point).
		if ( ! $this->viewing( $uid ) && current_user_can( 'manage_options' ) && get_role( $role ) && 'administrator' !== $role ) {
			update_user_meta( $uid, self::META, $role );
			$to = get_role( $role )->has_cap( 'edit_posts' ) || get_role( $role )->has_cap( 'read' ) ? admin_url() : home_url( '/' );
			wp_safe_redirect( $to );
			exit;
		}
		wp_safe_redirect( admin_url() );
		exit;
	}

	public function bar( $bar ) {
		$role = $this->viewing();
		if ( $role ) {
			$names = wp_roles()->get_names();
			$bar->add_node(
				array(
					'id'     => 'tf-view-as',
					'parent' => 'top-secondary',
					/* translators: %s: role name */
					'title'  => '<span style="background:#dba617;color:#1d2327;padding:2px 8px;border-radius:3px">' . esc_html( sprintf( __( 'Viewing as %s — switch back', 'terra-firma' ), translate_user_role( $names[ $role ] ) ) ) . '</span>',
					'href'   => $this->switch_url( '' ),
				)
			);
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$bar->add_node(
			array(
				'id'     => 'tf-view-as',
				'parent' => 'top-secondary',
				'title'  => esc_html__( 'View as', 'terra-firma' ),
				'href'   => '#',
			)
		);
		foreach ( wp_roles()->get_names() as $key => $name ) {
			if ( 'administrator' === $key ) {
				continue;
			}
			$bar->add_node(
				array(
					'id'     => 'tf-view-as-' . $key,
					'parent' => 'tf-view-as',
					'title'  => esc_html( translate_user_role( $name ) ),
					'href'   => $this->switch_url( $key ),
				)
			);
		}
	}

	public function notice() {
		$role = $this->viewing();
		if ( $role ) {
			echo '<div class="notice notice-warning tf-keep"><p>' . esc_html__( 'You are viewing the dashboard with another role’s permissions.', 'terra-firma' ) . ' <a href="' . esc_url( $this->switch_url( '' ) ) . '">' . esc_html__( 'Switch back', 'terra-firma' ) . '</a></p></div>';
		}
	}

	/** On "Sorry, you are not allowed…" screens there's no admin bar, so add a way out. */
	public function die_handler( $handler ) {
		if ( ! $this->viewing() ) {
			return $handler;
		}
		$self = $this;
		return function ( $message, $title = '', $args = array() ) use ( $handler, $self ) {
			if ( is_string( $message ) ) {
				$message .= '<p><a href="' . esc_url( $self->reset_url() ) . '">' . esc_html__( 'Switch back to your own role', 'terra-firma' ) . '</a></p>';
			}
			call_user_func( $handler, $message, $title, $args );
		};
	}

	public function reset_url() {
		return $this->switch_url( '' );
	}
}

return new TF_Mod_View_As_Role();

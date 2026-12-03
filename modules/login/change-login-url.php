<?php
defined( 'ABSPATH' ) || exit;

/**
 * Serves the login screen from a custom slug and blocks wp-login.php and
 * logged-out wp-admin access. Emergency off switch for wp-config.php:
 *   define( 'TF_DISABLE_CUSTOM_LOGIN_URL', true );
 */
class TF_Mod_Change_Login_URL extends TF_Module {

	public $id       = 'change_login_url';
	public $category = 'login';

	private $serve_login = false;

	private static $reserved = array( 'login', 'admin', 'dashboard', 'wp-admin', 'wp-login', 'wp-login-php', 'feed', 'wp-json' );

	public function title() {
		return __( 'Change Login URL', 'terra-firma' );
	}

	public function description() {
		return __( 'Move the login page to a custom address. wp-login.php and /wp-admin stop working for logged-out visitors, which cuts down bot traffic. Bookmark the new URL. If you get locked out, add <code>define( \'TF_DISABLE_CUSTOM_LOGIN_URL\', true );</code> to wp-config.php.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array(
				'key'         => 'slug',
				'type'        => 'slug',
				'label'       => __( 'New login slug', 'terra-firma' ),
				'prefix'      => trailingslashit( home_url() ),
				'placeholder' => 'my-login',
				'default'     => '',
				'description' => __( 'Letters, numbers and dashes. Avoid “login”, “admin” and “dashboard”.', 'terra-firma' ),
			),
			array(
				'key'         => 'redirect',
				'type'        => 'text',
				'label'       => __( 'Send blocked visitors to', 'terra-firma' ),
				'prefix'      => trailingslashit( home_url() ),
				'default'     => 'not_found',
				'description' => __( 'A path on this site. The default shows your 404 page.', 'terra-firma' ),
			),
		);
	}

	public function card_extra() {
		$slug = $this->slug();
		if ( $slug && TF_Settings::is_enabled( $this->id ) ) {
			echo '<p class="tf-status">' . esc_html__( 'Your login URL:', 'terra-firma' ) . ' <a href="' . esc_url( home_url( $slug . '/' ) ) . '"><code>' . esc_html( home_url( $slug . '/' ) ) . '</code></a></p>';
		}
	}

	private function slug() {
		$slug = (string) $this->get( 'slug', '' );
		return ( '' === $slug || in_array( $slug, self::$reserved, true ) ) ? '' : $slug;
	}

	public function init() {
		if ( defined( 'TF_DISABLE_CUSTOM_LOGIN_URL' ) && TF_DISABLE_CUSTOM_LOGIN_URL ) {
			return;
		}
		if ( ! $this->slug() || is_multisite() ) {
			return;
		}
		add_action( 'plugins_loaded', array( $this, 'route' ), 9999 );
		add_action( 'init', array( $this, 'guard_admin' ), 1 );
		add_action( 'wp_loaded', array( $this, 'serve' ) );
		add_filter( 'site_url', array( $this, 'rewrite_url' ), 10, 1 );
		add_filter( 'network_site_url', array( $this, 'rewrite_url' ), 10, 1 );
		add_filter( 'wp_redirect', array( $this, 'rewrite_url' ), 10, 1 );
		add_filter( 'login_url', array( $this, 'rewrite_url' ), 10, 1 );
		add_filter( 'logout_url', array( $this, 'rewrite_url' ), 10, 1 );
		add_filter( 'lostpassword_url', array( $this, 'rewrite_url' ), 10, 1 );
		add_filter( 'register_url', array( $this, 'rewrite_url' ), 10, 1 );
		remove_action( 'template_redirect', 'wp_redirect_admin_locations', 1000 );
	}

	private function request_path() {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		return untrailingslashit( rawurldecode( $path ) );
	}

	private function home_path() {
		return untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
	}

	private function blocked() {
		$target = ltrim( (string) $this->get( 'redirect', 'not_found' ), '/' );
		wp_safe_redirect( home_url( '/' . $target ), 302 );
		exit;
	}

	public function route() {
		$path       = $this->request_path();
		$login_path = $this->home_path() . '/' . $this->slug();

		if ( $path === $login_path ) {
			$this->serve_login = true;
			return;
		}

		// Direct wp-login.php hits are blocked, except password-protected post forms.
		if ( 'wp-login.php' === basename( $path ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
			if ( 'postpass' === $action ) {
				return;
			}
			$this->blocked();
		}

	}

	/** Runs on init so authentication plugins have set up the current user. */
	public function guard_admin() {
		if ( is_admin() && ! is_user_logged_in() && ! wp_doing_ajax() && ! wp_doing_cron() ) {
			$file = basename( $this->request_path() );
			if ( ! in_array( $file, array( 'admin-ajax.php', 'admin-post.php' ), true ) ) {
				$this->blocked();
			}
		}
	}

	public function serve() {
		if ( ! $this->serve_login ) {
			return;
		}
		// wp-login.php expects these in global scope.
		global $error, $interim_login, $action, $user_login, $user, $redirect_to;
		$GLOBALS['pagenow'] = 'wp-login.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		require_once ABSPATH . 'wp-login.php';
		exit;
	}

	public function rewrite_url( $url ) {
		if ( ! is_string( $url ) || false === strpos( $url, 'wp-login.php' ) ) {
			return $url;
		}
		// Leave the postpass form pointing at wp-login.php.
		if ( false !== strpos( $url, 'action=postpass' ) ) {
			return $url;
		}
		$parts = explode( '?', $url, 2 );
		$new   = trailingslashit( home_url( $this->slug() ) );
		if ( isset( $parts[1] ) && '' !== $parts[1] ) {
			$new .= '?' . $parts[1];
		}
		return $new;
	}
}

return new TF_Mod_Change_Login_URL();

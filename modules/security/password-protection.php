<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Password_Protection extends TF_Module {

	public $id       = 'password_protection';
	public $category = 'security';

	const COOKIE = 'tf_site_pass';

	public function title() {
		return __( 'Site-wide Password Protection', 'terra-firma' );
	}

	public function description() {
		return __( 'Put the whole front end behind one shared password — handy for staging sites and client previews. Logged-in users skip the prompt. The REST API is locked for visitors too.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 'password', 'type' => 'password', 'label' => __( 'Password', 'terra-firma' ), 'default' => '' ),
			array( 'key' => 'days', 'type' => 'number', 'label' => __( 'Remember visitors for (days)', 'terra-firma' ), 'default' => 7, 'min' => 0, 'max' => 365, 'description' => __( '0 = until the browser closes.', 'terra-firma' ) ),
			array( 'key' => 'heading', 'type' => 'text', 'label' => __( 'Prompt heading', 'terra-firma' ), 'default' => __( 'This site is password protected', 'terra-firma' ) ),
		);
	}

	public function init() {
		if ( '' === (string) $this->get( 'password', '' ) ) {
			return;
		}
		add_action( 'template_redirect', array( $this, 'gate' ), 0 );
		add_filter( 'rest_pre_dispatch', array( $this, 'rest' ), 5, 3 );
	}

	private function token() {
		return hash_hmac( 'sha256', (string) $this->get( 'password', '' ), wp_salt( 'auth' ) );
	}

	private function passed() {
		if ( is_user_logged_in() ) {
			return true;
		}
		$c = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';
		return $c && hash_equals( $this->token(), $c );
	}

	public function rest( $result, $server, $request ) {
		if ( null === $result && ! $this->passed() ) {
			return new WP_Error( 'tf_protected', __( 'This site is password protected.', 'terra-firma' ), array( 'status' => 401 ) );
		}
		return $result;
	}

	public function gate() {
		if ( $this->passed() || is_robots() ) {
			return;
		}
		$error = false;
		if ( isset( $_POST['tf_site_pass'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- logged-out password form.
			$try = (string) wp_unslash( $_POST['tf_site_pass'] ); // phpcs:ignore
			if ( hash_equals( (string) $this->get( 'password', '' ), $try ) ) {
				$days    = (int) $this->get( 'days', 7 );
				$expires = $days ? time() + $days * DAY_IN_SECONDS : 0;
				setcookie( self::COOKIE, $this->token(), $expires, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
				$uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore
				wp_safe_redirect( home_url( (string) $uri ) );
				exit;
			}
			$error = true;
			sleep( 1 ); // Slow down guessing.
		}

		status_header( 401 );
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		$heading = (string) $this->get( 'heading', '' );
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<meta name="robots" content="noindex, nofollow" />
<title><?php echo esc_html( get_bloginfo( 'name' ) ); ?></title>
<style>
body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#f0f0f1;font:16px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;color:#1d2327}
form{background:#fff;padding:32px;border-radius:8px;box-shadow:0 1px 3px rgba(0,0,0,.1);width:min(360px,90vw)}
h1{font-size:20px;margin:0 0 16px}
input[type=password]{width:100%;box-sizing:border-box;padding:10px;font-size:16px;border:1px solid #8c8f94;border-radius:4px}
button{margin-top:12px;width:100%;padding:10px;font-size:16px;background:#2271b1;color:#fff;border:0;border-radius:4px;cursor:pointer}
.err{color:#b32d2e;margin:0 0 12px}
</style>
</head>
<body>
<form method="post">
	<h1><?php echo esc_html( $heading ); ?></h1>
	<?php if ( $error ) : ?><p class="err"><?php esc_html_e( 'That password is not correct.', 'terra-firma' ); ?></p><?php endif; ?>
	<label for="tf_site_pass" class="screen-reader-text"><?php esc_html_e( 'Password', 'terra-firma' ); ?></label>
	<input type="password" id="tf_site_pass" name="tf_site_pass" autofocus autocomplete="current-password" placeholder="<?php esc_attr_e( 'Password', 'terra-firma' ); ?>" />
	<button type="submit"><?php esc_html_e( 'Enter', 'terra-firma' ); ?></button>
</form>
</body>
</html>
		<?php
		exit;
	}
}

return new TF_Mod_Password_Protection();

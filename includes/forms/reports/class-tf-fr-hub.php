<?php
defined( 'ABSPATH' ) || exit;

/**
 * Report hub: one easy address (e.g. /form-reports/) that shows chosen share
 * links as tabs, behind a password.
 *
 * Until the password is entered the page shows only a blurred placeholder:
 * no entry data, form names or report names are sent to the browser. After
 * the password is accepted, a signed, HttpOnly cookie (scoped to the hub's
 * path) keeps the visitor in for the hours set in Settings. Changing the
 * password, or "Sign everyone out", ends every session at once.
 *
 *   /form-reports/            first report (or the password screen)
 *   /form-reports/{key}/      one report; ?json=1, ?pulse=1, ?download=csv as on share links
 *   /form-reports/logout/     lock this device again
 */
class TF_FR_Hub {

	const OPTION    = 'tf_fr_hub';
	const QUERY_VAR = 'tf_fr_hub';
	const COOKIE    = 'tf_fr_hub';
	const PAGE      = 'tf-fr-hub';
	const MAX_FAILS = 8;   // Wrong passwords allowed per IP address…
	const FAIL_WIN  = 900; // …in this many seconds.
	const REMEMBER  = array( 1, 8, 24, 168, 720 ); // Hours.

	public static function init() {
		add_action( 'init', array( __CLASS__, 'rewrite' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'parse_request', array( __CLASS__, 'maybe_serve' ), 1 );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 10001 ); // After the reports page (and Gravity Forms' menu).
		add_action( 'admin_post_tf_fr_hub_save', array( __CLASS__, 'save' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/* ---------- Forms in the hub ---------- */

	/** Columns a new hub tab starts with: date submitted, then the form's fields in order. */
	public static function default_config( $form ) {
		$cols = array( 'date_created' );
		foreach ( TF_FR_Fields::columns( $form ) as $c ) {
			if ( 'field' === $c['group'] && count( $cols ) < (int) apply_filters( 'tf_fr_hub_default_columns', (int) TF_FR::opt( 'hub_columns', 13 ) ) ) {
				$cols[] = $c['key'];
			}
		}
		return array( 'columns' => $cols, 'sort' => array( 'key' => 'date_created', 'dir' => 'desc' ), 'status' => 'active' );
	}

	public static function is_managed_share( $share_id ) {
		foreach ( self::settings()['items'] as $it ) {
			if ( ! empty( $it['managed'] ) && (int) $it['share'] === (int) $share_id ) {
				return true;
			}
		}
		return false;
	}

	/** The hub item made for a form, if any. */
	public static function managed_item( $form_id ) {
		foreach ( self::settings()['items'] as $it ) {
			if ( ! empty( $it['managed'] ) && (int) $it['form'] === (int) $form_id ) {
				return $it;
			}
		}
		return null;
	}

	/**
	 * Copy a form's existing entries into the report tables, if that hasn't
	 * happened yet. Stops after ~20 seconds; the Reports screen finishes it.
	 *
	 * @return bool true when the form is ready.
	 */
	public static function ensure_indexed( $form_id ) {
		$state = TF_FR_Indexer::form_state( $form_id );
		if ( ! empty( $state['indexed'] ) ) {
			return true;
		}
		$start = microtime( true );
		$page  = 0;
		do {
			$r = TF_FR_Indexer::reindex_batch( $form_id, $page );
			if ( is_wp_error( $r ) ) {
				return false;
			}
			$page = $r['next_page'];
		} while ( ! $r['done'] && microtime( true ) - $start < 20 );
		return (bool) $r['done'];
	}

	public static function routes() {
		register_rest_route( TF_FR_Rest::NS, '/hub/tabs/(?P<id>\d+)', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'rest_save_tab' ),
			'permission_callback' => function () {
				return current_user_can( 'manage_options' );
			},
		) );
	}

	/** "Save to hub" from the Reports screen: store the current columns and filters on a hub tab. */
	public static function rest_save_tab( $req ) {
		$id = (int) $req['id'];
		$it = null;
		foreach ( self::settings()['items'] as $x ) {
			if ( (int) $x['share'] === $id ) {
				$it = $x;
			}
		}
		if ( ! $it || ! TF_FR_Shares::get( $id ) ) {
			return new WP_Error( 'tf_fr_no_tab', __( 'That tab is no longer in the report hub.', 'terra-firma' ), array( 'status' => 404 ) );
		}
		$body   = $req->get_json_params();
		$config = is_array( $body ) && isset( $body['config'] ) && is_array( $body['config'] ) ? $body['config'] : array();
		unset( $config['search'], $config['page'] ); // Visitors search and page for themselves.
		TF_FR_Shares::update( $id, array( 'config' => $config ) );
		return rest_ensure_response( array( 'saved' => true, 'url' => self::item_url( $it['key'] ) ) );
	}

	/**
	 * What the Reports screen needs to show the "editing a hub tab" bar,
	 * when opened from Report hub > Edit columns.
	 */
	public static function editor_context() {
		if ( empty( $_GET['hub_share'] ) || ! current_user_can( 'manage_options' ) ) { // phpcs:ignore
			return null;
		}
		$id = (int) $_GET['hub_share']; // phpcs:ignore
		foreach ( self::settings()['items'] as $it ) {
			if ( (int) $it['share'] === $id ) {
				$share = TF_FR_Shares::get( $id );
				if ( ! $share ) {
					return null;
				}
				$config = json_decode( (string) $share['config'], true );
				return array(
					'id'      => $id,
					'label'   => $it['label'],
					'form_id' => (int) $share['form_id'],
					'config'  => is_array( $config ) ? $config : new stdClass(),
					'url'     => self::item_url( $it['key'] ),
					'back'    => admin_url( 'admin.php?page=' . self::PAGE ),
				);
			}
		}
		return null;
	}

	/* ---------- Settings ---------- */

	public static function settings() {
		$o = get_option( self::OPTION, array() );
		$o = is_array( $o ) ? $o : array();
		return array_merge( array(
			'enabled'   => false,
			'slug'      => TF_FR::opt( 'hub_slug', 'form-reports' ),
			'title'     => TF_FR::opt( 'hub_title', __( 'Form Reports', 'terra-firma' ) ),
			'pass_hash' => '',
			'pass_ver'  => '',
			'remember'  => 8,
			'items'     => array(),
		), $o );
	}

	public static function slug() {
		$s = self::settings();
		return '' !== $s['slug'] ? $s['slug'] : TF_FR::opt( 'hub_slug', 'form-reports' );
	}

	public static function base_url() {
		if ( get_option( 'permalink_structure' ) ) {
			return home_url( user_trailingslashit( self::slug() ) );
		}
		return add_query_arg( self::QUERY_VAR, '_', home_url( '/' ) );
	}

	public static function item_url( $key ) {
		if ( get_option( 'permalink_structure' ) ) {
			return home_url( user_trailingslashit( self::slug() . '/' . $key ) );
		}
		return add_query_arg( self::QUERY_VAR, $key, home_url( '/' ) );
	}

	/** Hub items whose share link still exists and hasn't expired, in order. */
	public static function live_items() {
		$out = array();
		foreach ( self::settings()['items'] as $it ) {
			$share = TF_FR_Shares::get( (int) $it['share'] );
			if ( TF_FR_Shares::is_live( $share ) ) {
				$out[] = array_merge( $it, array( 'row' => $share ) );
			}
		}
		return $out;
	}

	/** True when a share is in the hub and set to be reachable only through it. */
	public static function token_blocked( $share_id ) {
		$s = self::settings();
		if ( empty( $s['enabled'] ) ) {
			return false;
		}
		foreach ( $s['items'] as $it ) {
			if ( (int) $it['share'] === (int) $share_id && ! empty( $it['lock_token'] ) ) {
				return true;
			}
		}
		return false;
	}

	/* ---------- Routing ---------- */

	public static function rewrite() {
		$slug = preg_quote( self::slug(), '/' );
		add_rewrite_rule( '^' . $slug . '/?$', 'index.php?' . self::QUERY_VAR . '=_', 'top' );
		add_rewrite_rule( '^' . $slug . '/([a-z0-9-]{1,40})/?$', 'index.php?' . self::QUERY_VAR . '=$matches[1]', 'top' );
		if ( get_option( 'tf_fr_hub_rewrite' ) !== self::slug() ) {
			flush_rewrite_rules( false );
			update_option( 'tf_fr_hub_rewrite', self::slug(), false );
		}
	}

	public static function query_vars( $vars ) {
		$vars[] = self::QUERY_VAR;
		return $vars;
	}

	public static function maybe_serve( $wp ) {
		if ( empty( $wp->query_vars[ self::QUERY_VAR ] ) ) {
			return;
		}
		$key = strtolower( (string) $wp->query_vars[ self::QUERY_VAR ] );

		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private' );
		header( 'X-Robots-Tag: noindex, nofollow, noarchive' );
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Frame-Options: SAMEORIGIN' );

		$s = self::settings();
		if ( empty( $s['enabled'] ) || ! class_exists( 'GFAPI' ) ) {
			TF_FR_Shares::gone();
		}

		if ( 'logout' === $key ) {
			self::set_cookie( '', time() - YEAR_IN_SECONDS );
			wp_safe_redirect( self::base_url(), 303 );
			exit;
		}

		// phpcs:disable WordPress.Security.NonceVerification -- password form for signed-out visitors; protected by rate limiting.
		$error = '';
		if ( 'POST' === ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '' ) && isset( $_POST['tf_fr_hub_pw'] ) ) {
			$error = self::try_login( wp_unslash( (string) $_POST['tf_fr_hub_pw'] ) );
			if ( '' === $error ) {
				wp_safe_redirect( '_' === $key ? self::base_url() : self::item_url( $key ), 303 );
				exit;
			}
		}

		if ( ! self::authed() ) {
			if ( isset( $_GET['json'] ) || isset( $_GET['pulse'] ) || isset( $_GET['download'] ) || isset( $_GET['sheet'] ) ) {
				wp_send_json( array( 'locked' => true ), 401 );
			}
			status_header( '' === $error ? 200 : 403 );
			self::render_lock( $error );
			exit;
		}
		// phpcs:enable

		$items = self::live_items();
		if ( ! $items ) {
			self::render_message( __( 'No reports yet', 'terra-firma' ), __( 'Reports added to the hub will appear here.', 'terra-firma' ) );
			exit;
		}
		$current = null;
		foreach ( $items as $it ) {
			if ( $it['key'] === $key ) {
				$current = $it;
				break;
			}
		}
		if ( ! $current ) {
			wp_safe_redirect( self::item_url( $items[0]['key'] ), 302 );
			exit;
		}

		$tabs = array();
		foreach ( $items as $it ) {
			$tabs[] = array(
				'label'   => $it['label'],
				'url'     => self::item_url( $it['key'] ),
				'current' => $it['key'] === $current['key'],
			);
		}
		TF_FR_Shares::serve( $current['row'], self::item_url( $current['key'] ), array(
			'hub' => array(
				'title'  => $s['title'],
				'tabs'   => $tabs,
				'logout' => self::item_url( 'logout' ),
			),
		) );
		exit;
	}

	/* ---------- Password and session ---------- */

	protected static function client_key() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '';
		return 'tf_fr_hub_fail_' . md5( $ip . '|' . wp_salt( 'nonce' ) );
	}

	/**
	 * @return string '' on success, otherwise a message for the visitor.
	 */
	protected static function try_login( $password ) {
		$s     = self::settings();
		$fails = (int) get_transient( self::client_key() );
		if ( $fails >= self::MAX_FAILS ) {
			return __( 'Too many tries. Please wait 15 minutes and try again.', 'terra-firma' );
		}
		if ( '' === $s['pass_hash'] ) {
			return __( 'Reports are locked until an administrator sets a password.', 'terra-firma' );
		}
		if ( '' !== $password && wp_check_password( $password, $s['pass_hash'] ) ) {
			delete_transient( self::client_key() );
			$hours = in_array( (int) $s['remember'], self::REMEMBER, true ) ? (int) $s['remember'] : 8;
			$exp   = time() + $hours * HOUR_IN_SECONDS;
			self::set_cookie( $exp . '.' . self::sign( $exp ), $exp );
			return '';
		}
		set_transient( self::client_key(), $fails + 1, self::FAIL_WIN );
		usleep( 400000 ); // Slow down guessing.
		return __( 'That password isn’t right.', 'terra-firma' );
	}

	protected static function sign( $exp ) {
		$s = self::settings();
		return hash_hmac( 'sha256', $exp . '|' . $s['pass_ver'] . '|' . $s['pass_hash'], wp_salt( 'secure_auth' ) );
	}

	public static function authed() {
		$s = self::settings();
		if ( '' === $s['pass_hash'] || empty( $_COOKIE[ self::COOKIE ] ) ) {
			return false;
		}
		$parts = explode( '.', (string) $_COOKIE[ self::COOKIE ], 2 );
		if ( 2 !== count( $parts ) || ! ctype_digit( $parts[0] ) || (int) $parts[0] < time() ) {
			return false;
		}
		return hash_equals( self::sign( (int) $parts[0] ), $parts[1] );
	}

	protected static function cookie_path() {
		$path = (string) wp_parse_url( home_url( '/' . self::slug() . '/' ), PHP_URL_PATH );
		return get_option( 'permalink_structure' ) ? $path : (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
	}

	protected static function set_cookie( $value, $exp ) {
		setcookie( self::COOKIE, $value, array(
			'expires'  => $exp,
			'path'     => self::cookie_path(),
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		) );
	}

	/* ---------- Pages ---------- */

	protected static function head( $title ) {
		$ver = TF_VERSION . '-' . filemtime( TF_DIR . 'assets/reports/share.css' );
		?><!doctype html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow, noarchive">
<meta name="referrer" content="no-referrer">
<title><?php echo esc_html( $title ); ?></title>
<link rel="stylesheet" href="<?php echo esc_url( TF_URL . 'assets/reports/share.css?ver=' . $ver ); ?>">
<?php echo TF_FR::theme_style( ':root' ); // phpcs:ignore WordPress.Security.EscapeOutput -- colours are validated hex. ?>
</head>
		<?php
	}

	/**
	 * Password screen over a blurred placeholder. Nothing in the placeholder
	 * comes from real entries.
	 */
	protected static function render_lock( $error ) {
		$s    = self::settings();
		$logo = TF_FR_Shares::branding();
		header( 'Content-Type: text/html; charset=utf-8' );
		self::head( $s['title'] );
		$widths = array( 62, 38, 80, 54, 44, 70, 30, 58, 76, 48, 66, 36 );
		?>
<body class="tffrs-body tffrh-locked">
<div class="tffrh-ghost" aria-hidden="true">
	<div class="tffrs">
		<div class="tffrs-head tffrh-ghost__head">
			<span class="tffrh-sk tffrh-sk--light" style="width:180px"></span>
			<span class="tffrh-sk tffrh-sk--title"></span>
			<div class="tffrh-ghost__kpis"><span></span><span></span><span></span></div>
		</div>
		<div class="tffrh-ghost__table">
			<?php for ( $r = 0; $r < 12; $r++ ) : ?>
				<div class="tffrh-ghost__row">
					<?php for ( $c = 0; $c < 5; $c++ ) : ?>
						<span class="tffrh-sk" style="width:<?php echo (int) $widths[ ( $r * 5 + $c * 3 ) % 12 ]; ?>%"></span>
					<?php endfor; ?>
				</div>
			<?php endfor; ?>
		</div>
	</div>
</div>
<main class="tffrh-gate">
	<form class="tffrh-card" method="post" action="">
		<?php if ( $logo ) : ?>
			<div class="tffrh-logo"><img src="<?php echo esc_url( $logo['url'] ); ?>" srcset="<?php echo esc_url( $logo['url2x'] ); ?> 2x" alt="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>"></div>
		<?php endif; ?>
		<div class="tffrh-lockicon" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22"><path fill="currentColor" d="M12 2a5 5 0 0 0-5 5v3H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8a2 2 0 0 0-2-2h-1V7a5 5 0 0 0-5-5Zm-3 8V7a3 3 0 0 1 6 0v3H9Z"/></svg></div>
		<h1><?php echo esc_html( $s['title'] ); ?></h1>
		<p class="tffrh-lead"><?php esc_html_e( 'These reports contain patient information. Enter the password to view them.', 'terra-firma' ); ?></p>
		<label class="tffrh-label" for="tffrh-pw"><?php esc_html_e( 'Password', 'terra-firma' ); ?></label>
		<input id="tffrh-pw" class="tffrh-input" type="password" name="tf_fr_hub_pw" autocomplete="current-password" required autofocus>
		<?php if ( $error ) : ?>
			<p class="tffrh-error" role="alert"><?php echo esc_html( $error ); ?></p>
		<?php endif; ?>
		<button type="submit" class="tffrs-btn tffrh-submit"><?php esc_html_e( 'Unlock reports', 'terra-firma' ); ?></button>
		<p class="tffrh-note"><?php
			/* translators: %s: how long, e.g. "8 hours" */
			printf( esc_html__( 'You’ll stay signed in on this device for %s. Use Lock when you’re done on a shared computer.', 'terra-firma' ), esc_html( self::remember_label( (int) $s['remember'] ) ) );
		?></p>
	</form>
</main>
</body>
</html>
		<?php
	}

	protected static function render_message( $title, $text ) {
		$s = self::settings();
		header( 'Content-Type: text/html; charset=utf-8' );
		self::head( $s['title'] );
		echo '<body class="tffrs-body is-hub">';
		self::render_bar( array( 'title' => $s['title'], 'tabs' => array(), 'logout' => self::item_url( 'logout' ) ) );
		echo '<main class="tffrs-gone"><h1>' . esc_html( $title ) . '</h1><p>' . esc_html( $text ) . '</p></main></body></html>';
	}

	/** The bar above a report: hub name, one tab per report, and Lock. */
	public static function render_bar( $hub ) {
		?>
<header class="tffrh-bar">
	<div class="tffrh-bar__in">
		<?php $logo = TF_FR_Shares::branding(); ?>
		<?php if ( $logo ) : ?>
			<span class="tffrh-bar__logo"><img src="<?php echo esc_url( $logo['url'] ); ?>" srcset="<?php echo esc_url( $logo['url2x'] ); ?> 2x" alt="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>"></span>
		<?php endif; ?>
		<span class="tffrh-bar__title"><?php echo esc_html( $hub['title'] ); ?></span>
		<nav class="tffrh-tabs" aria-label="<?php esc_attr_e( 'Reports', 'terra-firma' ); ?>">
			<?php foreach ( $hub['tabs'] as $t ) : ?>
				<a class="tffrh-tab<?php echo $t['current'] ? ' is-current' : ''; ?>" href="<?php echo esc_url( $t['url'] ); ?>"<?php echo $t['current'] ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $t['label'] ); ?></a>
			<?php endforeach; ?>
		</nav>
		<a class="tffrh-lockbtn" href="<?php echo esc_url( $hub['logout'] ); ?>"><svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true"><path fill="currentColor" d="M12 2a5 5 0 0 0-5 5v3H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8a2 2 0 0 0-2-2h-1V7a5 5 0 0 0-5-5Zm-3 8V7a3 3 0 0 1 6 0v3H9Z"/></svg><?php esc_html_e( 'Lock', 'terra-firma' ); ?></a>
	</div>
</header>
		<?php
	}

	public static function remember_label( $hours ) {
		$map = array(
			1   => __( '1 hour', 'terra-firma' ),
			8   => __( '8 hours', 'terra-firma' ),
			24  => __( '1 day', 'terra-firma' ),
			168 => __( '7 days', 'terra-firma' ),
			720 => __( '30 days', 'terra-firma' ),
		);
		return isset( $map[ $hours ] ) ? $map[ $hours ] : $map[8];
	}

	/* ---------- Admin ---------- */

	public static function menu() {
		add_submenu_page(
			TF_FR_Admin::parent(),
			__( 'Report hub', 'terra-firma' ),
			__( 'Report hub', 'terra-firma' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render_admin' )
		);
		// Keep the first submenu item named sensibly.
		global $submenu;
		if ( TF_FR_Admin::SLUG === TF_FR_Admin::parent() && isset( $submenu[ TF_FR_Admin::SLUG ][0][0] ) ) {
			$submenu[ TF_FR_Admin::SLUG ][0][0] = __( 'Reports', 'terra-firma' ); // phpcs:ignore
		}
	}

	protected static function all_shares() {
		global $wpdb;
		$t = TF_FR_Installer::table( 'shares' );
		return $wpdb->get_results( "SELECT * FROM {$t} ORDER BY form_id ASC, id DESC", ARRAY_A ); // phpcs:ignore
	}

	public static function render_admin() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to change the report hub.', 'terra-firma' ) );
		}
		$s         = self::settings();
		$by_id     = array();
		$managed   = array();
		$extra_on  = false;
		foreach ( $s['items'] as $i => $it ) {
			$by_id[ (int) $it['share'] ] = array_merge( $it, array( 'order' => $i + 1 ) );
			if ( ! empty( $it['managed'] ) ) {
				$managed[ (int) $it['share'] ] = true;
			} else {
				$extra_on = true;
			}
		}
		$shares = array_values( array_filter( self::all_shares(), function ( $sh ) use ( $managed ) {
			return ! isset( $managed[ (int) $sh['id'] ] );
		} ) );
		$all_forms = GFAPI::get_forms( null, false, 'title' );
		$all_forms = is_array( $all_forms ) ? $all_forms : array();
		$forms = array();
		foreach ( $shares as $sh ) {
			if ( ! isset( $forms[ $sh['form_id'] ] ) ) {
				$f                         = GFAPI::get_form( (int) $sh['form_id'] );
				$forms[ $sh['form_id'] ] = $f ? $f['title'] : sprintf( __( 'Form %d (deleted)', 'terra-firma' ), $sh['form_id'] );
			}
		}
		$notice = isset( $_GET['tf_fr_hub'] ) ? sanitize_key( $_GET['tf_fr_hub'] ) : ''; // phpcs:ignore
		?>
<div class="wrap">
	<h1><?php esc_html_e( 'Report hub', 'terra-firma' ); ?></h1>
	<p style="max-width:760px"><?php esc_html_e( 'One easy address for the form reports, protected by a password. Until the password is entered, visitors see only a blurred placeholder: no entries, form names or report names are sent to their browser. Tick the forms you want below and save; each becomes a tab.', 'terra-firma' ); ?></p>

	<?php if ( 'indexing' === $notice ) : ?>
		<div class="notice notice-warning"><p><?php esc_html_e( 'Saved. One form has a lot of entries and is still being prepared; open it once on the Reports screen to finish (a progress bar shows).', 'terra-firma' ); ?></p></div>
	<?php endif; ?>
	<?php if ( 'saved' === $notice ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Report hub saved.', 'terra-firma' ); ?></p></div>
	<?php elseif ( 'mismatch' === $notice ) : ?>
		<div class="notice notice-error"><p><?php esc_html_e( 'The two passwords didn’t match, so the password wasn’t changed. Everything else was saved.', 'terra-firma' ); ?></p></div>
	<?php elseif ( 'short' === $notice ) : ?>
		<div class="notice notice-error"><p><?php esc_html_e( 'Use at least 10 characters for the password. It wasn’t changed; everything else was saved.', 'terra-firma' ); ?></p></div>
	<?php endif; ?>

	<?php if ( $s['enabled'] && '' === $s['pass_hash'] ) : ?>
		<div class="notice notice-warning"><p><?php esc_html_e( 'The hub is on but has no password yet, so nobody can open it. Set a password below.', 'terra-firma' ); ?></p></div>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="tf_fr_hub_save">
		<?php wp_nonce_field( 'tf_fr_hub_save' ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Hub', 'terra-firma' ); ?></th>
				<td><label><input type="checkbox" name="enabled" value="1" <?php checked( $s['enabled'] ); ?>> <?php esc_html_e( 'Turn on the report hub', 'terra-firma' ); ?></label>
				<?php if ( $s['enabled'] ) : ?>
					<p><a href="<?php echo esc_url( self::base_url() ); ?>" target="_blank" rel="noopener"><strong><?php echo esc_html( self::base_url() ); ?></strong></a></p>
				<?php endif; ?></td>
			</tr>
			<tr>
				<th scope="row"><label for="tf-fr-hub-slug"><?php esc_html_e( 'Address', 'terra-firma' ); ?></label></th>
				<td><code><?php echo esc_html( trailingslashit( home_url() ) ); ?></code><input id="tf-fr-hub-slug" name="slug" type="text" class="regular-text" style="width:16em" value="<?php echo esc_attr( $s['slug'] ); ?>" pattern="[a-z0-9-]{2,40}"><code>/</code>
				<p class="description"><?php esc_html_e( 'Lowercase letters, numbers and dashes. Don’t reuse the address of an existing page.', 'terra-firma' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><label for="tf-fr-hub-title"><?php esc_html_e( 'Title', 'terra-firma' ); ?></label></th>
				<td><input id="tf-fr-hub-title" name="title" type="text" class="regular-text" value="<?php echo esc_attr( $s['title'] ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="tf-fr-hub-pw"><?php esc_html_e( 'Password', 'terra-firma' ); ?></label></th>
				<td>
					<p><?php echo '' === $s['pass_hash'] ? '<strong style="color:#b32d2e">' . esc_html__( 'No password set.', 'terra-firma' ) . '</strong>' : esc_html__( 'A password is set. Leave these blank to keep it.', 'terra-firma' ); ?></p>
					<input id="tf-fr-hub-pw" name="pw1" type="password" class="regular-text" autocomplete="new-password" placeholder="<?php esc_attr_e( 'New password (10+ characters)', 'terra-firma' ); ?>"><br>
					<input name="pw2" type="password" class="regular-text" autocomplete="new-password" placeholder="<?php esc_attr_e( 'Type it again', 'terra-firma' ); ?>" style="margin-top:6px">
					<p class="description"><?php esc_html_e( 'Changing the password signs everyone out. Share it with staff by phone or in person, not by email.', 'terra-firma' ); ?></p>
					<p><label><input type="checkbox" name="signout" value="1"> <?php esc_html_e( 'Sign everyone out now (keeps the same password)', 'terra-firma' ); ?></label></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="tf-fr-hub-remember"><?php esc_html_e( 'Stay signed in for', 'terra-firma' ); ?></label></th>
				<td><select id="tf-fr-hub-remember" name="remember">
					<?php foreach ( self::REMEMBER as $h ) : ?>
						<option value="<?php echo (int) $h; ?>" <?php selected( (int) $s['remember'], $h ); ?>><?php echo esc_html( self::remember_label( $h ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<p class="description"><?php esc_html_e( 'After this, the password is asked for again on that device.', 'terra-firma' ); ?></p></td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Forms in the hub', 'terra-firma' ); ?></h2>
		<p class="description" style="max-width:760px"><?php esc_html_e( 'Tick a form to add it as a tab. It starts with the date submitted and the form’s fields; use Edit columns to choose, reorder or filter them. New forms show up here unticked.', 'terra-firma' ); ?></p>
		<?php if ( ! $all_forms ) : ?>
			<p><?php esc_html_e( 'No Gravity Forms yet.', 'terra-firma' ); ?></p>
		<?php else : ?>
			<table class="widefat striped" style="max-width:1100px">
				<thead><tr>
					<th style="width:56px"><?php esc_html_e( 'Show', 'terra-firma' ); ?></th>
					<th><?php esc_html_e( 'Form', 'terra-firma' ); ?></th>
					<th><?php esc_html_e( 'Tab name', 'terra-firma' ); ?></th>
					<th><?php esc_html_e( 'Address', 'terra-firma' ); ?></th>
					<th style="width:64px"><?php esc_html_e( 'Order', 'terra-firma' ); ?></th>
					<th style="width:84px"><?php esc_html_e( 'CSV download', 'terra-firma' ); ?></th>
					<th style="width:120px"></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $all_forms as $n => $f ) :
					$fid   = (int) $f['id'];
					$mi    = self::managed_item( $fid );
					$msh   = $mi ? TF_FR_Shares::get( (int) $mi['share'] ) : null;
					$order = $mi && isset( $by_id[ (int) $mi['share'] ] ) ? $by_id[ (int) $mi['share'] ]['order'] : 10 + $n;
					?>
					<tr>
						<td><input type="checkbox" name="forms[<?php echo $fid; ?>][on]" value="1" <?php checked( (bool) $mi ); ?> aria-label="<?php esc_attr_e( 'Show in hub', 'terra-firma' ); ?>"></td>
						<td><strong><?php echo esc_html( $f['title'] ); ?></strong><?php echo empty( $f['is_active'] ) ? ' <span class="description">(' . esc_html__( 'inactive', 'terra-firma' ) . ')</span>' : ''; // phpcs:ignore ?></td>
						<td><input type="text" name="forms[<?php echo $fid; ?>][label]" value="<?php echo esc_attr( $mi ? $mi['label'] : $f['title'] ); ?>" style="width:100%"></td>
						<td><code>/<?php echo esc_html( self::slug() ); ?>/</code><input type="text" name="forms[<?php echo $fid; ?>][key]" value="<?php echo esc_attr( $mi ? $mi['key'] : sanitize_title( $f['title'] ) ); ?>" style="width:11em" pattern="[a-z0-9-]{1,40}"></td>
						<td><input type="number" name="forms[<?php echo $fid; ?>][order]" value="<?php echo (int) $order; ?>" min="1" max="999" style="width:60px"></td>
						<td><input type="checkbox" name="forms[<?php echo $fid; ?>][download]" value="1" <?php checked( $msh && ! empty( $msh['allow_download'] ) ); ?> aria-label="<?php esc_attr_e( 'Allow CSV download', 'terra-firma' ); ?>"></td>
						<td><?php if ( $mi ) : ?><a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=' . TF_FR_Admin::SLUG . '&form=' . $fid . '&hub_share=' . (int) $mi['share'] ) ); ?>"><?php esc_html_e( 'Edit columns', 'terra-firma' ); ?></a><?php endif; ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<?php if ( $shares ) : ?>
		<details style="margin-top:22px;max-width:1100px" <?php echo $extra_on ? 'open' : ''; ?>>
			<summary style="cursor:pointer;font-weight:600"><?php esc_html_e( 'Advanced: extra tabs from share links', 'terra-firma' ); ?></summary>
			<p class="description" style="max-width:760px"><?php esc_html_e( 'For a second tab of the same form with its own filters (say, only one location): make a share link on the Reports screen, then tick it here. “Hub only” turns off the link’s own private address, so it can only be opened here with the password.', 'terra-firma' ); ?></p>
			<table class="widefat striped">
				<thead><tr>
					<th style="width:56px"><?php esc_html_e( 'Show', 'terra-firma' ); ?></th>
					<th><?php esc_html_e( 'Share link', 'terra-firma' ); ?></th>
					<th><?php esc_html_e( 'Tab name', 'terra-firma' ); ?></th>
					<th><?php esc_html_e( 'Address', 'terra-firma' ); ?></th>
					<th style="width:64px"><?php esc_html_e( 'Order', 'terra-firma' ); ?></th>
					<th style="width:84px"><?php esc_html_e( 'Hub only', 'terra-firma' ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $shares as $n => $sh ) :
					$id   = (int) $sh['id'];
					$it   = isset( $by_id[ $id ] ) ? $by_id[ $id ] : null;
					$live = TF_FR_Shares::is_live( $sh );
					$fn   = $forms[ $sh['form_id'] ];
					?>
					<tr>
						<td><input type="checkbox" name="items[<?php echo $id; ?>][on]" value="1" <?php checked( (bool) $it ); ?> aria-label="<?php esc_attr_e( 'Show in hub', 'terra-firma' ); ?>"></td>
						<td><strong><?php echo esc_html( $sh['name'] ); ?></strong><br><span class="description"><?php echo esc_html( $fn ); ?><?php echo $live ? '' : ' · <span style="color:#b32d2e">' . esc_html__( 'expired', 'terra-firma' ) . '</span>'; // phpcs:ignore ?></span></td>
						<td><input type="text" name="items[<?php echo $id; ?>][label]" value="<?php echo esc_attr( $it ? $it['label'] : $sh['name'] ); ?>" style="width:100%"></td>
						<td><code>/<?php echo esc_html( self::slug() ); ?>/</code><input type="text" name="items[<?php echo $id; ?>][key]" value="<?php echo esc_attr( $it ? $it['key'] : sanitize_title( $sh['name'] ) ); ?>" style="width:11em" pattern="[a-z0-9-]{1,40}"></td>
						<td><input type="number" name="items[<?php echo $id; ?>][order]" value="<?php echo (int) ( $it ? $it['order'] : 50 + $n ); ?>" min="1" max="999" style="width:60px"></td>
						<td><input type="checkbox" name="items[<?php echo $id; ?>][lock_token]" value="1" <?php checked( $it ? ! empty( $it['lock_token'] ) : true ); ?> aria-label="<?php esc_attr_e( 'Hub only', 'terra-firma' ); ?>"></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</details>
		<?php endif; ?>

		<?php submit_button( __( 'Save report hub', 'terra-firma' ) ); ?>
	</form>
</div>
		<?php
	}

	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to change the report hub.', 'terra-firma' ) );
		}
		check_admin_referer( 'tf_fr_hub_save' );
		$s      = self::settings();
		$notice = 'saved';

		$s['enabled']  = ! empty( $_POST['enabled'] );
		$slug          = isset( $_POST['slug'] ) ? sanitize_title( wp_unslash( $_POST['slug'] ) ) : '';
		$s['slug']     = preg_match( '/^[a-z0-9-]{2,40}$/', $slug ) && ! in_array( $slug, array( 'wp-admin', 'wp-content', 'wp-includes', 'wp-json', TF_FR_Shares::slug() ), true ) ? $slug : TF_FR::opt( 'hub_slug', 'form-reports' );
		$title         = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$s['title']    = '' !== $title ? $title : TF_FR::opt( 'hub_title', __( 'Form Reports', 'terra-firma' ) );
		$s['remember'] = isset( $_POST['remember'] ) && in_array( (int) $_POST['remember'], self::REMEMBER, true ) ? (int) $_POST['remember'] : 8;

		$pw1 = isset( $_POST['pw1'] ) ? (string) wp_unslash( $_POST['pw1'] ) : ''; // phpcs:ignore -- passwords are not sanitized.
		$pw2 = isset( $_POST['pw2'] ) ? (string) wp_unslash( $_POST['pw2'] ) : ''; // phpcs:ignore
		if ( '' !== $pw1 || '' !== $pw2 ) {
			if ( $pw1 !== $pw2 ) {
				$notice = 'mismatch';
			} elseif ( strlen( $pw1 ) < 10 ) {
				$notice = 'short';
			} else {
				$s['pass_hash'] = wp_hash_password( $pw1 );
				$s['pass_ver']  = wp_generate_password( 20, false );
			}
		}
		if ( ! empty( $_POST['signout'] ) || '' === $s['pass_ver'] ) {
			$s['pass_ver'] = wp_generate_password( 20, false );
		}

		$items = array();
		$used  = array( 'logout' => true );

		// Forms ticked in "Forms in the hub": one managed share link each, made on first tick.
		$old_managed = array();
		foreach ( $s['items'] as $it ) {
			if ( ! empty( $it['managed'] ) ) {
				$old_managed[ (int) $it['form'] ] = $it;
			}
		}
		$forms_in = isset( $_POST['forms'] ) && is_array( $_POST['forms'] ) ? wp_unslash( $_POST['forms'] ) : array(); // phpcs:ignore
		$all_ok   = true;
		foreach ( $forms_in as $fid => $row ) {
			$fid  = (int) $fid;
			$form = GFAPI::get_form( $fid );
			if ( ! $form ) {
				continue;
			}
			$old = isset( $old_managed[ $fid ] ) ? $old_managed[ $fid ] : null;
			if ( empty( $row['on'] ) ) {
				if ( $old ) {
					TF_FR_Shares::delete( (int) $old['share'] ); // Unticked: its hidden link goes too.
				}
				continue;
			}
			$label = sanitize_text_field( isset( $row['label'] ) ? $row['label'] : '' );
			$label = '' !== $label ? $label : $form['title'];
			$share = $old ? TF_FR_Shares::get( (int) $old['share'] ) : null;
			if ( ! $share ) {
				$share = TF_FR_Shares::create( $fid, get_current_user_id(), array(
					'name'           => $label,
					'limit'          => 50,
					'show_charts'    => 1,
					'show_logo'      => 1,
					'allow_download' => ! empty( $row['download'] ),
					'config'         => self::default_config( $form ),
				) );
			} else {
				TF_FR_Shares::update( (int) $share['id'], array(
					'name'           => $label,
					'allow_download' => ! empty( $row['download'] ),
				) );
			}
			if ( ! $share ) {
				continue;
			}
			$all_ok = self::ensure_indexed( $fid ) && $all_ok;
			$key    = sanitize_title( isset( $row['key'] ) ? $row['key'] : '' );
			$key    = preg_match( '/^[a-z0-9-]{1,40}$/', $key ) ? $key : sanitize_title( $form['title'] );
			$key    = '' !== $key ? $key : 'form-' . $fid;
			while ( isset( $used[ $key ] ) ) {
				$key .= '-' . $fid;
			}
			$used[ $key ] = true;
			$items[]      = array(
				'share'      => (int) $share['id'],
				'form'       => $fid,
				'managed'    => true,
				'label'      => $label,
				'key'        => $key,
				'lock_token' => true,
				'order'      => isset( $row['order'] ) ? (int) $row['order'] : 999,
			);
		}
		if ( ! $all_ok && 'saved' === $notice ) {
			$notice = 'indexing';
		}

		$raw   = isset( $_POST['items'] ) && is_array( $_POST['items'] ) ? wp_unslash( $_POST['items'] ) : array(); // phpcs:ignore
		foreach ( $raw as $id => $row ) {
			$sh = TF_FR_Shares::get( (int) $id );
			if ( empty( $row['on'] ) || ! $sh ) {
				continue;
			}
			foreach ( $items as $have ) {
				if ( (int) $have['share'] === (int) $id ) {
					continue 2;
				}
			}
			$label = sanitize_text_field( isset( $row['label'] ) ? $row['label'] : '' );
			$key   = sanitize_title( isset( $row['key'] ) ? $row['key'] : '' );
			$key   = preg_match( '/^[a-z0-9-]{1,40}$/', $key ) ? $key : 'report-' . (int) $id;
			while ( isset( $used[ $key ] ) ) {
				$key .= '-' . (int) $id;
			}
			$used[ $key ] = true;
			$items[]      = array(
				'share'      => (int) $id,
				'form'       => (int) $sh['form_id'],
				'managed'    => false,
				'label'      => '' !== $label ? $label : __( 'Report', 'terra-firma' ),
				'key'        => $key,
				'lock_token' => ! empty( $row['lock_token'] ),
				'order'      => isset( $row['order'] ) ? (int) $row['order'] : 999,
			);
		}
		usort( $items, function ( $a, $b ) {
			return $a['order'] === $b['order'] ? $a['share'] - $b['share'] : $a['order'] - $b['order'];
		} );
		$s['items'] = array_map( function ( $it ) {
			unset( $it['order'] );
			return $it;
		}, $items );

		update_option( self::OPTION, $s, false );

		delete_option( 'tf_fr_hub_rewrite' ); // Re-register the address on the next request.

		wp_safe_redirect( add_query_arg( array( 'page' => self::PAGE, 'tf_fr_hub' => $notice ), admin_url( 'admin.php' ) ) );
		exit;
	}
}

<?php
/**
 * Terra Firma license: activation with Simple License Server, a daily check,
 * a grace period, free trials, and automatic updates for licensed sites.
 *
 * Without an active license every module is switched off (settings are kept
 * and come back on activation). The page cache, firewall and MCP server are
 * taken down too, because they run outside the normal module start-up.
 *
 * With no license server set (TF_LICENSE_SERVER empty), licensing is off and
 * everything works: that's for development and existing installs.
 */

defined( 'ABSPATH' ) || exit;

class TF_License {

	const PRODUCT    = 'terra-firma';
	const OPTION     = 'tf_license';
	const STATE      = 'tf_license_locked';
	const PAGE       = 'terra-firma-license';
	const CRON       = 'tf_license_check';
	const GRACE_DAYS = 14;
	const INFO_CACHE = 'tf_update_info';

	/** @var bool|null Per-request cache of locked(). */
	private static $locked = null;

	public static function init() {
		add_action( 'init', array( __CLASS__, 'settle' ), 0 );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
		add_action( self::CRON, array( __CLASS__, 'check' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 99 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_tf_license', array( __CLASS__, 'handle_post' ) );
		add_action( 'admin_notices', array( __CLASS__, 'admin_notice' ) );
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'update_check' ) );
		add_filter( 'plugins_api', array( __CLASS__, 'plugin_info' ), 20, 3 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'clear_info_cache' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( TF_FILE ), array( __CLASS__, 'action_link' ), 20 );
	}

	/* ------------------------------------------------------------------ */
	/* State                                                               */
	/* ------------------------------------------------------------------ */

	public static function server() {
		$url = defined( 'TF_LICENSE_SERVER' ) ? (string) TF_LICENSE_SERVER : '';
		return untrailingslashit( (string) apply_filters( 'terra_firma_license_server', $url ) );
	}

	public static function enabled() {
		return '' !== self::server();
	}

	public static function defaults() {
		return array(
			'key'        => '',
			'status'     => '',
			'message'    => '',
			'plan'       => '',
			'product'    => '',
			'term'       => '',
			'sites'      => 0,
			'used'       => 0,
			'expires'    => null,
			'renew_url'  => '',
			'checked_at' => 0,
			'on_expiry'  => 'lock', // From the license server: 'keep' (keeps working, no updates) or 'lock'.
			'last_error' => '',
		);
	}

	public static function data() {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	private static function save( $data ) {
		update_option( self::OPTION, array_merge( self::defaults(), $data ), true );
		self::$locked = null;
	}

	public static function is_trial( $data = null ) {
		$data = $data ? $data : self::data();
		return 'trial' === ( $data['term'] ?? '' );
	}

	/** When the grace period after expiry ends (0 = no expiry). Trials stop on their last day. */
	public static function grace_ends( $data = null ) {
		$data = $data ? $data : self::data();
		if ( empty( $data['expires'] ) || 'lifetime' === $data['term'] ) {
			return 0;
		}
		return strtotime( $data['expires'] . ' 23:59:59 UTC' ) + ( self::is_trial( $data ) ? 0 : self::GRACE_DAYS * DAY_IN_SECONDS );
	}

	/** Does an expired (non-trial) license keep everything running, with updates paused? Set on the license server. */
	public static function keeps_working( $data = null ) {
		$data = $data ? $data : self::data();
		return 'keep' === ( $data['on_expiry'] ?? 'lock' ) && ! self::is_trial( $data );
	}

	/** Past its expiry date (or reported expired by the server). */
	public static function is_expired( $data = null ) {
		$data = $data ? $data : self::data();
		if ( 'expired' === $data['status'] ) {
			return true;
		}
		return ! empty( $data['expires'] ) && 'lifetime' !== $data['term'] && strtotime( $data['expires'] . ' 23:59:59 UTC' ) < time();
	}

	public static function in_grace( $data = null ) {
		$data = $data ? $data : self::data();
		if ( self::keeps_working( $data ) ) {
			return false; // No countdown: nothing switches off.
		}
		if ( empty( $data['expires'] ) || 'lifetime' === $data['term'] || self::is_trial( $data ) || ! in_array( $data['status'], array( 'valid', 'expired' ), true ) ) {
			return false;
		}
		return strtotime( $data['expires'] . ' 23:59:59 UTC' ) < time() && time() <= self::grace_ends( $data );
	}

	public static function is_licensed( $data = null ) {
		if ( ! self::enabled() ) {
			return true;
		}
		$data = $data ? $data : self::data();
		if ( '' === $data['key'] || ! in_array( $data['status'], array( 'valid', 'expired' ), true ) ) {
			return false;
		}
		if ( self::keeps_working( $data ) ) {
			return true; // Expired keys keep working; only updates stop.
		}
		$ends = self::grace_ends( $data );
		if ( $ends && time() > $ends ) {
			return false;
		}
		return 'valid' === $data['status'] || self::in_grace( $data );
	}

	/** Are Terra Firma's modules switched off for lack of a license? */
	public static function locked() {
		if ( null === self::$locked ) {
			self::$locked = (bool) apply_filters( 'terra_firma_license_locked', ! self::is_licensed() );
		}
		return self::$locked;
	}

	/**
	 * When the lock changes (activation, a daily check, an expiry date passing),
	 * rewrite the cache drop-in and firewall files so they match.
	 */
	public static function settle() {
		self::$locked = null;
		$now  = self::locked() ? 1 : 0;
		$prev = (int) get_option( self::STATE, 0 );
		if ( $now === $prev ) {
			return;
		}
		update_option( self::STATE, $now, true );
		if ( class_exists( 'TF_Cache' ) ) {
			TF_Cache::sync();
			if ( $now ) {
				TF_Cache::purge_all( 'license' );
			}
		}
		if ( class_exists( 'TF_Firewall' ) ) {
			TF_Firewall::sync();
		}
		if ( class_exists( 'TF_Object_Cache' ) ) {
			TF_Object_Cache::sync();
		}
	}

	/* ------------------------------------------------------------------ */
	/* Server calls                                                        */
	/* ------------------------------------------------------------------ */

	public static function remote( $action, $key ) {
		if ( ! self::enabled() ) {
			return new WP_Error( 'tf_no_server', __( 'No license server is set up.', 'terra-firma' ) );
		}
		global $wp_version;
		$r = wp_remote_post(
			self::server() . '/wp-json/sls/v1/' . $action,
			array(
				'timeout' => 15,
				'body'    => array(
					'license'     => $key,
					'product'     => self::PRODUCT,
					'site'        => home_url( '/' ),
					'version'     => TF_VERSION,
					'wp_version'  => (string) $wp_version,
					'php_version' => PHP_VERSION,
				),
			)
		);
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$code = (int) wp_remote_retrieve_response_code( $r );
		$body = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		if ( $code >= 500 || ! is_array( $body ) || ! isset( $body['status'] ) ) {
			/* translators: %d: HTTP status */
			return new WP_Error( 'tf_bad_response', sprintf( __( 'The license server sent an unexpected answer (HTTP %d).', 'terra-firma' ), $code ) );
		}
		return $body;
	}

	private static function apply( $data, $res ) {
		$data['status']     = (string) $res['status'];
		$data['message']    = (string) ( $res['message'] ?? '' );
		$data['checked_at'] = time();
		$data['last_error'] = '';
		if ( ! empty( $res['license'] ) && is_array( $res['license'] ) ) {
			$l = $res['license'];
			foreach ( array( 'plan', 'product', 'term', 'renew_url' ) as $k ) {
				$data[ $k ] = (string) ( $l[ $k ] ?? '' );
			}
			$data['sites']   = (int) ( $l['sites'] ?? 0 );
			$data['used']    = (int) ( $l['used'] ?? 0 );
			$data['expires'] = ! empty( $l['expires'] ) ? (string) $l['expires'] : null;
			// Older license servers don't say; they always switched off.
			$data['on_expiry'] = 'keep' === ( $l['on_expiry'] ?? '' ) ? 'keep' : 'lock';
		}
		return $data;
	}

	/** @return array{ok: bool, message: string} */
	public static function activate( $key ) {
		$key = strtoupper( preg_replace( '/[^A-Za-z0-9-]/', '', (string) $key ) );
		if ( '' === $key ) {
			return array( 'ok' => false, 'message' => __( 'Enter your license key.', 'terra-firma' ) );
		}
		$res = self::remote( 'activate', $key );
		if ( is_wp_error( $res ) ) {
			return array( 'ok' => false, 'message' => __( 'Could not reach the license server:', 'terra-firma' ) . ' ' . $res->get_error_message() );
		}
		if ( 'rate_limited' === $res['status'] ) {
			return array( 'ok' => false, 'message' => (string) $res['message'] );
		}
		self::save( self::apply( array_merge( self::defaults(), array( 'key' => $key ) ), $res ) );
		self::clear_info_cache();
		self::settle();
		return array( 'ok' => 'valid' === $res['status'], 'message' => (string) $res['message'] );
	}

	public static function deactivate() {
		$data = self::data();
		if ( '' !== $data['key'] ) {
			self::remote( 'deactivate', $data['key'] ); // Frees the site even if the answer is ignored.
		}
		delete_option( self::OPTION );
		self::$locked = null;
		self::clear_info_cache();
		self::settle();
	}

	/** Daily check. A failed connection keeps the last answer. */
	public static function check() {
		$data = self::data();
		if ( '' === $data['key'] || ! self::enabled() ) {
			return $data;
		}
		$res = self::remote( 'check', $data['key'] );
		if ( is_wp_error( $res ) || 'rate_limited' === $res['status'] ) {
			$data['last_error'] = is_wp_error( $res ) ? $res->get_error_message() : (string) $res['message'];
			self::save( $data );
			return $data;
		}
		$data = self::apply( $data, $res );
		self::save( $data );
		self::settle();
		return $data;
	}

	public static function schedule() {
		if ( self::enabled() && ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( self::CRON );
	}

	/* ------------------------------------------------------------------ */
	/* Admin                                                               */
	/* ------------------------------------------------------------------ */

	public static function url( $args = array() ) {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . self::PAGE ) );
	}

	public static function menu() {
		if ( ! self::enabled() ) {
			return;
		}
		$GLOBALS['tf_license_hook'] = add_submenu_page( 'terra-firma', __( 'License ‹ Terra Firma', 'terra-firma' ), __( 'License', 'terra-firma' ), 'manage_options', self::PAGE, array( __CLASS__, 'render' ) );
	}

	public static function assets( $hook ) {
		if ( ! empty( $GLOBALS['tf_license_hook'] ) && $hook === $GLOBALS['tf_license_hook'] && class_exists( 'TF_Admin' ) ) {
			TF_Admin::enqueue_shell();
		}
	}

	public static function action_link( $links ) {
		if ( self::enabled() && ! self::is_licensed() && current_user_can( 'manage_options' ) ) {
			array_unshift( $links, '<a href="' . esc_url( self::url() ) . '" style="font-weight:600">' . esc_html__( 'Activate license', 'terra-firma' ) . '</a>' );
		}
		return $links;
	}

	public static function handle_post() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ), 403 );
		}
		check_admin_referer( 'tf_license' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked above.
		$action = sanitize_key( wp_unslash( $_POST['do'] ?? '' ) );
		$args   = array();
		if ( 'activate' === $action ) {
			$r             = self::activate( sanitize_text_field( wp_unslash( $_POST['license_key'] ?? '' ) ) );
			$args['lm']    = $r['ok'] ? 'activated' : 'error';
			$args['ltext'] = $r['ok'] ? '' : rawurlencode( $r['message'] );
		} elseif ( 'deactivate' === $action ) {
			self::deactivate();
			$args['lm'] = 'deactivated';
		} elseif ( 'check' === $action ) {
			$data          = self::check();
			$args['lm']    = '' !== $data['last_error'] ? 'error' : 'checked';
			$args['ltext'] = rawurlencode( $data['last_error'] );
		}
		// phpcs:enable
		wp_safe_redirect( self::url( array_filter( $args ) ) );
		exit;
	}

	private static function days_left( $data ) {
		if ( empty( $data['expires'] ) ) {
			return null;
		}
		return (int) floor( ( strtotime( $data['expires'] . ' 23:59:59 UTC' ) - time() ) / DAY_IN_SECONDS );
	}

	private static function buy_link( $data, $label ) {
		return $data['renew_url'] ? ' <a href="' . esc_url( $data['renew_url'] ) . '" target="_blank" rel="noopener">' . esc_html( $label ) . '</a>' : '';
	}

	/** Site-wide warnings: locked, trial ending, grace period, renewal due. */
	public static function admin_notice() {
		if ( ! self::enabled() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page   = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( self::PAGE === $page ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$ours   = 0 === strpos( $page, 'terra-firma' ) || ( $screen && in_array( $screen->id, array( 'plugins', 'dashboard' ), true ) );
		$data   = self::data();
		$open   = ' <a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Open License', 'terra-firma' ) . '</a>';
		if ( ! self::is_licensed( $data ) ) {
			// Shown everywhere in wp-admin: protection such as the firewall is off.
			if ( self::is_trial( $data ) && in_array( $data['status'], array( 'valid', 'expired' ), true ) ) {
				$why = __( 'your free trial has ended, so every module is switched off, including the page cache, firewall and login protection.', 'terra-firma' );
			} elseif ( '' !== $data['key'] && in_array( $data['status'], array( 'valid', 'expired' ), true ) ) {
				$why = __( 'your license has expired, so every module is switched off, including the page cache, firewall and login protection, until it’s renewed.', 'terra-firma' );
			} else {
				$why = __( 'every module is switched off until a license is activated, including the page cache, firewall and login protection.', 'terra-firma' );
			}
			echo '<div class="notice notice-error"><p><strong>Terra Firma:</strong> ' . esc_html( $why ) . ' ' . esc_html__( 'Your settings are kept and come back on activation.', 'terra-firma' ) . self::buy_link( $data, __( 'Buy a license', 'terra-firma' ) ) . $open . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
			return;
		}
		if ( self::in_grace( $data ) ) {
			$left = max( 0, (int) ceil( ( self::grace_ends( $data ) - time() ) / DAY_IN_SECONDS ) );
			/* translators: %d: days */
			echo '<div class="notice notice-warning"><p><strong>Terra Firma:</strong> ' . esc_html( sprintf( _n( 'your license has expired. Every module switches off in %d day unless it is renewed.', 'your license has expired. Every module switches off in %d days unless it is renewed.', $left, 'terra-firma' ), $left ) ) . self::buy_link( $data, __( 'Renew now', 'terra-firma' ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
			return;
		}
		if ( self::keeps_working( $data ) && self::is_expired( $data ) ) {
			if ( $ours ) {
				echo '<div class="notice notice-warning"><p><strong>Terra Firma:</strong> ' . esc_html__( 'your license has expired. Everything keeps working, but updates are paused until it’s renewed.', 'terra-firma' ) . self::buy_link( $data, __( 'Renew now', 'terra-firma' ) ) . $open . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			return;
		}
		$days = self::days_left( $data );
		if ( ! $ours || null === $days ) {
			return;
		}
		if ( self::is_trial( $data ) && $days <= 14 ) {
			/* translators: %d: days */
			echo '<div class="notice notice-warning"><p><strong>Terra Firma:</strong> ' . esc_html( 0 === $days ? __( 'your free trial ends today. Every module switches off tonight unless a license is activated.', 'terra-firma' ) : sprintf( _n( 'your free trial ends in %d day. Every module switches off then unless a license is activated.', 'your free trial ends in %d days. Every module switches off then unless a license is activated.', max( 0, $days ), 'terra-firma' ), max( 0, $days ) ) ) . self::buy_link( $data, __( 'Buy a license', 'terra-firma' ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		} elseif ( 'year' === $data['term'] && $days <= 30 ) {
			/* translators: %d: days */
			echo '<div class="notice notice-info"><p><strong>Terra Firma:</strong> ' . esc_html( sprintf( _n( 'your license renews or expires in %d day.', 'your license renews or expires in %d days.', max( 0, $days ), 'terra-firma' ), max( 0, $days ) ) ) . self::buy_link( $data, __( 'Renew now', 'terra-firma' ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
	}

	public static function mask( $key ) {
		$parts = explode( '-', $key );
		if ( count( $parts ) < 3 ) {
			return str_repeat( '•', max( 0, strlen( $key ) - 4 ) ) . substr( $key, -4 );
		}
		$last  = array_pop( $parts );
		$first = array_shift( $parts );
		return $first . '-' . implode( '-', array_map( function ( $p ) { return str_repeat( '•', strlen( $p ) ); }, $parts ) ) . '-' . $last;
	}

	/** @return array( tone, label ) */
	public static function status_view( $data ) {
		if ( ! self::enabled() ) {
			return array( '', __( 'Licensing off', 'terra-firma' ) );
		}
		if ( '' === $data['key'] ) {
			return array( 'is-high', __( 'Not activated', 'terra-firma' ) );
		}
		if ( self::in_grace( $data ) ) {
			return array( 'is-medium', __( 'Expired: grace period', 'terra-firma' ) );
		}
		if ( self::keeps_working( $data ) && self::is_expired( $data ) && in_array( $data['status'], array( 'valid', 'expired' ), true ) ) {
			return array( 'is-medium', __( 'Expired: updates paused', 'terra-firma' ) );
		}
		if ( self::is_trial( $data ) && in_array( $data['status'], array( 'valid', 'expired' ), true ) ) {
			if ( ! self::is_licensed( $data ) ) {
				return array( 'is-high', __( 'Trial ended', 'terra-firma' ) );
			}
			$days = self::days_left( $data );
			/* translators: %d: days */
			return array( null !== $days && $days <= 14 ? 'is-medium' : 'is-approved', null === $days ? __( 'Free trial', 'terra-firma' ) : sprintf( _n( 'Free trial: %d day left', 'Free trial: %d days left', max( 0, $days ), 'terra-firma' ), max( 0, $days ) ) );
		}
		if ( self::is_licensed( $data ) ) {
			return array( 'is-approved', __( 'Active', 'terra-firma' ) );
		}
		$labels = array(
			'expired'       => __( 'Expired', 'terra-firma' ),
			'disabled'      => __( 'Disabled', 'terra-firma' ),
			'invalid'       => __( 'Key not found', 'terra-firma' ),
			'wrong_product' => __( 'Wrong product', 'terra-firma' ),
			'limit'         => __( 'Site limit reached', 'terra-firma' ),
			'site_inactive' => __( 'Not active on this site', 'terra-firma' ),
			'valid'         => __( 'Expired', 'terra-firma' ),
		);
		return array( 'is-high', $labels[ $data['status'] ] ?? __( 'Not active', 'terra-firma' ) );
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ), 403 );
		}
		$data                 = self::data();
		list( $tone, $label ) = self::status_view( $data );
		$has                  = '' !== $data['key'];
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$lm    = isset( $_GET['lm'] ) ? sanitize_key( $_GET['lm'] ) : '';
		$ltext = isset( $_GET['ltext'] ) ? sanitize_text_field( wp_unslash( $_GET['ltext'] ) ) : '';
		// phpcs:enable
		$admin = class_exists( 'TF_Admin' ) ? TF_Admin::$instance : null;
		if ( $admin ) {
			$admin->shell_start( self::PAGE );
		}
		$notes = array(
			'activated'   => array( 'success', __( 'License activated. Every module you had switched on is running again.', 'terra-firma' ) ),
			'deactivated' => array( 'success', __( 'License deactivated on this site. You can now use it on another site.', 'terra-firma' ) ),
			'checked'     => array( 'success', __( 'License checked.', 'terra-firma' ) ),
		);
		if ( isset( $notes[ $lm ] ) ) {
			echo '<div class="notice notice-' . esc_attr( $notes[ $lm ][0] ) . ' is-dismissible tf-keep"><p>' . esc_html( $notes[ $lm ][1] ) . '</p></div>';
		} elseif ( 'error' === $lm ) {
			echo '<div class="notice notice-error is-dismissible tf-keep"><p>' . esc_html( $ltext ? $ltext : ( $data['message'] ? $data['message'] : __( 'Something went wrong. Please try again.', 'terra-firma' ) ) ) . '</p></div>';
		}
		?>
		<div class="tf-grid-2 tf-license">
			<section class="tf-panel">
				<div class="tf-row" style="justify-content:space-between">
					<h2 class="tf-h3" style="margin:0"><?php esc_html_e( 'Terra Firma license', 'terra-firma' ); ?></h2>
					<span class="tf-pill <?php echo esc_attr( $tone ); ?>"><?php echo esc_html( $label ); ?></span>
				</div>

				<?php if ( ! self::enabled() ) : ?>
					<p><?php esc_html_e( 'No license server is set, so licensing is off and every module works. This is meant for development.', 'terra-firma' ); ?></p>
					<p class="tf-muted tf-small"><?php esc_html_e( 'To turn licensing on, set TF_LICENSE_SERVER in Terra Firma’s main file (or in wp-config.php) to the address of the site running Simple License Server:', 'terra-firma' ); ?></p>
					<pre class="tf-code-block">define( 'TF_LICENSE_SERVER', 'https://your-store.com' );</pre>
				<?php else : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="tf-stack" style="gap:10px;margin-top:14px">
						<input type="hidden" name="action" value="tf_license" />
						<?php wp_nonce_field( 'tf_license' ); ?>
						<?php if ( $has ) : ?>
							<span class="tf-label"><?php esc_html_e( 'License key', 'terra-firma' ); ?></span>
							<div class="tf-row">
								<code class="tf-key" style="flex:1"><?php echo esc_html( self::mask( $data['key'] ) ); ?></code>
								<button class="tf-btn" name="do" value="check"><?php esc_html_e( 'Check now', 'terra-firma' ); ?></button>
								<button class="tf-btn" name="do" value="deactivate" onclick="return confirm(<?php echo esc_attr( wp_json_encode( __( 'Deactivate the license on this site? Every Terra Firma module will switch off until a license is activated again.', 'terra-firma' ) ) ); ?>)"><?php esc_html_e( 'Deactivate', 'terra-firma' ); ?></button>
							</div>
							<?php if ( ! self::is_licensed( $data ) ) : ?>
								<p class="tf-perf-poor" style="margin:0"><?php echo esc_html( $data['message'] ); ?></p>
								<label class="tf-label" for="tf-key"><?php esc_html_e( 'Try again or use a different key', 'terra-firma' ); ?></label>
								<div class="tf-row">
									<input id="tf-key" class="tf-input" style="flex:1" name="license_key" value="<?php echo esc_attr( $data['key'] ); ?>" autocomplete="off" spellcheck="false">
									<button class="tf-btn tf-btn-primary" name="do" value="activate"><?php esc_html_e( 'Activate', 'terra-firma' ); ?></button>
								</div>
							<?php endif; ?>
						<?php else : ?>
							<label class="tf-label" for="tf-key"><?php esc_html_e( 'License key', 'terra-firma' ); ?></label>
							<div class="tf-row">
								<input id="tf-key" class="tf-input" style="flex:1" name="license_key" placeholder="TF-XXXXX-XXXXX-XXXXX-XXXXX" autocomplete="off" spellcheck="false">
								<button class="tf-btn tf-btn-primary" name="do" value="activate"><?php esc_html_e( 'Activate', 'terra-firma' ); ?></button>
							</div>
							<p class="tf-muted tf-small" style="margin:0"><?php esc_html_e( 'Your key was emailed to you after purchase. Paste it here to switch Terra Firma on and get automatic updates.', 'terra-firma' ); ?></p>
						<?php endif; ?>
					</form>

					<?php if ( $has && $data['plan'] ) : ?>
						<dl class="tf-license-facts">
							<dt><?php esc_html_e( 'Plan', 'terra-firma' ); ?></dt><dd><?php echo esc_html( $data['plan'] ); ?></dd>
							<dt><?php esc_html_e( 'Sites', 'terra-firma' ); ?></dt><dd><?php echo esc_html( $data['sites'] > 0 ? sprintf( /* translators: 1: used 2: limit */ __( '%1$d of %2$d in use', 'terra-firma' ), $data['used'], $data['sites'] ) : sprintf( /* translators: %d: used */ __( '%d in use (unlimited)', 'terra-firma' ), $data['used'] ) ); ?></dd>
							<?php if ( self::is_trial( $data ) ) : ?>
								<dt><?php esc_html_e( 'Free trial ends', 'terra-firma' ); ?></dt>
								<dd><?php echo esc_html( $data['expires'] ? date_i18n( get_option( 'date_format' ), strtotime( $data['expires'] . ' 12:00:00 UTC' ) ) : '—' ); ?><?php echo self::buy_link( $data, __( 'Buy a license', 'terra-firma' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?><br><span class="tf-muted tf-small"><?php esc_html_e( 'Buy with this key and it keeps working: nothing to change here.', 'terra-firma' ); ?></span></dd>
							<?php else : ?>
								<dt><?php echo esc_html( 'lifetime' === $data['term'] ? __( 'Term', 'terra-firma' ) : __( 'Renews / expires', 'terra-firma' ) ); ?></dt>
								<dd><?php echo esc_html( 'lifetime' === $data['term'] || ! $data['expires'] ? __( 'Lifetime', 'terra-firma' ) : date_i18n( get_option( 'date_format' ), strtotime( $data['expires'] . ' 12:00:00 UTC' ) ) ); ?><?php echo 'year' === $data['term'] ? self::buy_link( $data, __( 'Renew', 'terra-firma' ) ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput ?></dd>
							<?php endif; ?>
							<dt><?php esc_html_e( 'Last checked', 'terra-firma' ); ?></dt>
							<dd><?php echo esc_html( $data['checked_at'] ? sprintf( /* translators: %s: time */ __( '%s ago', 'terra-firma' ), human_time_diff( (int) $data['checked_at'] ) ) : __( 'Never', 'terra-firma' ) ); ?><?php echo $data['last_error'] ? ' <span class="tf-perf-poor">(' . esc_html__( 'last try failed; keeping the previous result', 'terra-firma' ) . ')</span>' : ''; ?></dd>
						</dl>
					<?php endif; ?>
				<?php endif; ?>
			</section>

			<section class="tf-panel">
				<h2 class="tf-h3" style="margin-top:0"><?php esc_html_e( 'How licensing works', 'terra-firma' ); ?></h2>
				<ul class="tf-license-help">
					<li><strong><?php esc_html_e( 'With an active license:', 'terra-firma' ); ?></strong> <?php esc_html_e( 'every module you switch on works, and Terra Firma updates itself from Dashboard → Updates (you can turn on automatic updates on the Plugins page).', 'terra-firma' ); ?></li>
					<li><strong><?php esc_html_e( 'Without one:', 'terra-firma' ); ?></strong> <?php esc_html_e( 'every module is switched off, including the page cache, firewall, login protection and the AI connection. Your settings are kept and come back the moment a license is activated.', 'terra-firma' ); ?></li>
					<?php if ( self::keeps_working( $data ) ) : ?>
						<li><strong><?php esc_html_e( 'If an annual license expires:', 'terra-firma' ); ?></strong> <?php esc_html_e( 'everything keeps working, but Terra Firma stops updating until the license is renewed.', 'terra-firma' ); ?></li>
					<?php else : ?>
						<li><strong><?php echo esc_html( sprintf( /* translators: %d: days */ __( '%d-day grace period:', 'terra-firma' ), self::GRACE_DAYS ) ); ?></strong> <?php esc_html_e( 'when an annual license expires, everything keeps working for two more weeks so there’s time to renew.', 'terra-firma' ); ?></li>
					<?php endif; ?>
					<li><strong><?php esc_html_e( 'Free trials:', 'terra-firma' ); ?></strong> <?php esc_html_e( 'a trial key works from the day it’s activated until the trial ends, then modules switch off right away (no grace period).', 'terra-firma' ); ?></li>
					<li><strong><?php esc_html_e( 'If the license server can’t be reached:', 'terra-firma' ); ?></strong> <?php esc_html_e( 'the last answer is kept, so a brief outage never switches your site off.', 'terra-firma' ); ?></li>
					<li><strong><?php esc_html_e( 'Moving sites:', 'terra-firma' ); ?></strong> <?php esc_html_e( 'click Deactivate here first to free the site, then activate on the new one. Local and staging sites don’t count toward your limit.', 'terra-firma' ); ?></li>
				</ul>
			</section>
		</div>
		<?php
		if ( $admin ) {
			$admin->shell_end();
		}
	}

	/* ------------------------------------------------------------------ */
	/* Automatic updates                                                   */
	/* ------------------------------------------------------------------ */

	public static function remote_info( $force = false ) {
		if ( ! self::enabled() ) {
			return null;
		}
		$cached = get_transient( self::INFO_CACHE );
		if ( ! $force && is_array( $cached ) ) {
			return $cached;
		}
		$res = self::remote( 'info', self::data()['key'] );
		if ( is_wp_error( $res ) || empty( $res['version'] ) ) {
			set_transient( self::INFO_CACHE, array( 'version' => '' ), HOUR_IN_SECONDS ); // Back off for an hour.
			return null;
		}
		set_transient( self::INFO_CACHE, $res, 12 * HOUR_IN_SECONDS );
		return $res;
	}

	public static function clear_info_cache() {
		delete_transient( self::INFO_CACHE );
	}

	public static function update_check( $transient ) {
		if ( ! is_object( $transient ) || empty( $transient->checked ) || ( class_exists( 'TF_Updater' ) && TF_Updater::beta() ) ) {
			return $transient;
		}
		$info = self::remote_info();
		if ( ! $info || empty( $info['version'] ) ) {
			return $transient;
		}
		$file = plugin_basename( TF_FILE );
		$item = (object) array(
			'id'           => self::PRODUCT,
			'slug'         => dirname( $file ),
			'plugin'       => $file,
			'new_version'  => (string) $info['version'],
			'url'          => (string) ( $info['homepage'] ?? '' ),
			'package'      => (string) ( $info['package'] ?? '' ),
			'tested'       => (string) ( $info['tested'] ?? '' ),
			'requires'     => (string) ( $info['requires'] ?? '' ),
			'requires_php' => (string) ( $info['requires_php'] ?? '' ),
		);
		$paused = self::keeps_working() && self::is_expired();
		if ( version_compare( $item->new_version, TF_VERSION, '>' ) && ! $paused ) {
			if ( '' === $item->package ) {
				$item->upgrade_notice = __( 'Activate or renew your Terra Firma license to update.', 'terra-firma' );
			}
			$transient->response[ $file ] = $item;
		} else {
			$transient->no_update[ $file ] = $item;
		}
		return $transient;
	}

	public static function plugin_info( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || dirname( plugin_basename( TF_FILE ) ) !== $args->slug || ( class_exists( 'TF_Updater' ) && TF_Updater::beta() ) ) {
			return $result;
		}
		$info = self::remote_info( true );
		if ( ! $info ) {
			return $result;
		}
		return (object) array(
			'name'          => 'Terra Firma',
			'slug'          => $args->slug,
			'version'       => (string) $info['version'],
			'author'        => 'Terra Firma',
			'homepage'      => (string) ( $info['homepage'] ?? '' ),
			'requires'      => (string) ( $info['requires'] ?? '' ),
			'requires_php'  => (string) ( $info['requires_php'] ?? '' ),
			'tested'        => (string) ( $info['tested'] ?? '' ),
			'last_updated'  => (string) ( $info['last_updated'] ?? '' ),
			'download_link' => (string) ( $info['package'] ?? '' ),
			'sections'      => array(
				'description' => esc_html__( 'One modular toolkit for WordPress: speed, security, SEO, backups, email and an AI agent connection.', 'terra-firma' ),
				'changelog'   => wp_kses_post( (string) ( $info['changelog'] ?? '' ) ),
			),
		);
	}
}

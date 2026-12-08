<?php
/**
 * Signed updates: Terra Firma only installs an update whose zip carries a valid signature.
 *
 * Every release is signed on the developer's computer with an Ed25519 private key that never leaves it.
 * The matching public key(s) are built in below. Before WordPress unpacks an update of Terra Firma, the
 * downloaded zip is checked against its signature (terra-firma.zip.sig on GitHub, or the "signature"
 * the license server sends). If it doesn't match, the update is refused and the site administrator is
 * emailed – so a hijacked GitHub account or license server can't push code to sites.
 *
 * Only automatic updates are checked. Uploading a zip by hand (Plugins › Add New › Upload) is the
 * administrator's own choice and isn't affected.
 */

defined( 'ABSPATH' ) || exit;

class TF_Signature {

	/** Ed25519 public keys (base64). More than one lets a key be replaced without breaking updates. */
	const KEYS = array(
		'wa0JpVM6R8cTi4z8Mxhjqd4cxdI0j69ePsuTxM+t3PE=',
	);

	public static function init() {
		add_filter( 'upgrader_pre_download', array( __CLASS__, 'pre_download' ), 10, 4 );
	}

	private static function sodium() {
		if ( ! function_exists( 'sodium_crypto_sign_verify_detached' ) && is_readable( ABSPATH . WPINC . '/sodium_compat/autoload.php' ) ) {
			require_once ABSPATH . WPINC . '/sodium_compat/autoload.php'; // WordPress's own fallback.
		}
		return function_exists( 'sodium_crypto_sign_verify_detached' );
	}

	/** Does $sig_b64 sign $data with one of our keys? */
	public static function verify( $data, $sig_b64 ) {
		$sig = base64_decode( trim( (string) $sig_b64 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		if ( false === $sig || 64 !== strlen( $sig ) || ! self::sodium() ) {
			return false;
		}
		foreach ( self::KEYS as $k ) {
			$pk = base64_decode( $k, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
			try {
				if ( $pk && 32 === strlen( $pk ) && sodium_crypto_sign_verify_detached( $sig, $data, $pk ) ) {
					return true;
				}
			} catch ( \Throwable $e ) {
				unset( $e );
			}
		}
		return false;
	}

	/** Is this upgrader run an automatic update of Terra Firma itself? */
	private static function is_ours( $hook_extra ) {
		$mine = plugin_basename( TF_FILE );
		if ( isset( $hook_extra['plugin'] ) && $hook_extra['plugin'] === $mine ) {
			return true;
		}
		return isset( $hook_extra['plugins'] ) && in_array( $mine, (array) $hook_extra['plugins'], true );
	}

	/** Where this update's signature comes from: the license server's answer, or the .sig asset on GitHub. */
	private static function signature() {
		if ( class_exists( 'TF_Updater' ) && TF_Updater::active() ) {
			$rel = TF_Updater::release();
			if ( ! $rel || empty( $rel['sig_url'] ) ) {
				return new WP_Error( 'tf_unsigned', __( 'this release has no signature file', 'terra-firma' ) );
			}
			$r = wp_safe_remote_get( $rel['sig_url'], array( 'timeout' => 20, 'limit_response_size' => 4096 ) );
			if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
				return new WP_Error( 'tf_unsigned', __( 'the signature file couldn’t be downloaded', 'terra-firma' ) );
			}
			return (string) wp_remote_retrieve_body( $r );
		}
		if ( class_exists( 'TF_License' ) && TF_License::enabled() ) {
			$info = TF_License::remote_info();
			if ( empty( $info['signature'] ) ) {
				return new WP_Error( 'tf_unsigned', __( 'the license server didn’t send a signature for this version', 'terra-firma' ) );
			}
			return (string) $info['signature'];
		}
		return new WP_Error( 'tf_unsigned', __( 'no update source is set', 'terra-firma' ) );
	}

	/**
	 * upgrader_pre_download: download Terra Firma updates ourselves and check them before WordPress unpacks.
	 *
	 * @return mixed false to let WordPress download, a local file path, or WP_Error to stop.
	 */
	public static function pre_download( $reply, $package, $upgrader = null, $hook_extra = array() ) {
		if ( false !== $reply || ! self::is_ours( (array) $hook_extra ) ) {
			return $reply;
		}
		$sig = self::signature();
		if ( is_wp_error( $sig ) ) {
			return self::refuse( $sig->get_error_message() );
		}
		if ( ! function_exists( 'download_url' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$tmp = download_url( $package, 300 );
		if ( is_wp_error( $tmp ) ) {
			return $tmp;
		}
		$data = file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( false === $data || ! self::verify( $data, $sig ) ) {
			wp_delete_file( $tmp );
			return self::refuse( __( 'the download doesn’t match its signature', 'terra-firma' ) );
		}
		self::record( true, $package, '' );
		return $tmp; // Verified: WordPress installs this file.
	}

	/** Last result, shown under Terra Firma › Tools › Updates and written to the activity log. */
	private static function record( $ok, $package, $why ) {
		$ver = preg_match( '~/v?(\d+\.\d+\.\d+)/~', (string) $package, $m ) ? $m[1] : '';
		update_option( 'tf_sig_last', array( 'ok' => (bool) $ok, 'time' => time(), 'version' => $ver, 'why' => (string) $why ), false );
		if ( class_exists( 'TF_Activity' ) ) {
			TF_Activity::log( 'security', $ok ? sprintf( 'Terra Firma %s', $ver ) : __( 'Terra Firma update', 'terra-firma' ), $ok ? __( 'Update signature verified before installing.', 'terra-firma' ) : sprintf( /* translators: %s: reason */ __( 'Update refused: %s', 'terra-firma' ), $why ), $ok ? 'info' : 'critical' );
		}
	}

	public static function last() {
		$l = get_option( 'tf_sig_last' );
		return is_array( $l ) ? $l : null;
	}

	private static function refuse( $why ) {
		self::record( false, '', $why );
		/* translators: %s: reason */
		$msg = sprintf( __( 'Terra Firma blocked this update because %s. Nothing was changed. This protects your site if the update source was tampered with; please contact Terra Firma support.', 'terra-firma' ), $why );
		$last = (int) get_transient( 'tf_sig_alerted' );
		if ( ! $last && function_exists( 'wp_mail' ) ) {
			set_transient( 'tf_sig_alerted', time(), DAY_IN_SECONDS );
			/* translators: %s: site name */
			wp_mail( get_option( 'admin_email' ), sprintf( __( '[%s] Terra Firma blocked an unsigned update', 'terra-firma' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ), $msg . "\n\n" . admin_url( 'plugins.php' ) );
		}
		return new WP_Error( 'tf_unsigned', $msg );
	}
}

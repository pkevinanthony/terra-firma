<?php
/**
 * Is email working? A live indicator for the Email Delivery module.
 *
 * Remembers, per mailer: the last sign-in check (nothing is sent) and the last real email sent through it.
 * Fed by the "Check now" button, the daily background check, an automatic check whenever the mailer or
 * its keys change, the AI agents' tf_email_check tool, and every email the site sends.
 */

defined( 'ABSPATH' ) || exit;

class TF_Mail_Status {

	const OPTION = 'tf_mail_status';
	const CRON   = 'tf_mail_status_check';
	const STALE  = DAY_IN_SECONDS;

	public static function init() {
		add_action( self::CRON, array( __CLASS__, 'check_all' ) );
		add_action( 'wp_ajax_tf_mail_status', array( __CLASS__, 'ajax' ) );
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
	}

	public static function all() {
		$s = get_option( self::OPTION, array() );
		return is_array( $s ) ? $s : array();
	}

	private static function put( $provider, $vals ) {
		$s              = self::all();
		$s[ $provider ] = array_merge( $s[ $provider ] ?? array(), $vals );
		update_option( self::OPTION, $s, false );
	}

	/**
	 * Fingerprint of a mailer's settings (keys included), so a result from before they changed isn't trusted.
	 * Keyed hash: it can't be turned back into the keys.
	 */
	public static function fingerprint( $provider ) {
		$vals = array( $provider );
		foreach ( TF_Mail::providers()[ $provider ]['fields'] ?? array() as $f ) {
			$vals[] = TF_Mail::cred( $provider, $f['key'] );
		}
		$salt = function_exists( 'wp_salt' ) ? wp_salt( 'auth' ) : 'tf';
		return substr( hash_hmac( 'sha256', implode( "\0", $vals ), $salt ), 0, 20 );
	}

	/** Called by TF_Mail::check_connection(). */
	public static function checked( $provider, $res ) {
		if ( '' === (string) $provider ) {
			return;
		}
		self::put(
			$provider,
			array(
				'check'   => in_array( $res['status'] ?? '', array( 'ok', 'warn', 'fail' ), true ) ? $res['status'] : 'fail',
				'message' => (string) ( $res['message'] ?? '' ),
				'hint'    => (string) ( $res['hint'] ?? '' ),
				'checked' => time(),
				'fp'      => self::fingerprint( $provider ),
			)
		);
	}

	/** Called for every real send attempt through a mailer. */
	public static function sent( $provider, $ok, $error = '' ) {
		if ( '' === (string) $provider ) {
			return;
		}
		$prev = self::all()[ $provider ] ?? array();
		// Avoid a database write for every email: only on a change, or to refresh the time every 10 minutes.
		if ( ! empty( $prev['send_at'] ) && (bool) ( $prev['send_ok'] ?? false ) === (bool) $ok && $ok && time() - (int) $prev['send_at'] < 600 ) {
			return;
		}
		self::put(
			$provider,
			array(
				'send_ok'    => (bool) $ok,
				'send_at'    => time(),
				'send_error' => $ok ? '' : substr( wp_strip_all_tags( (string) $error ), 0, 300 ),
				'send_fp'    => self::fingerprint( $provider ),
			)
		);
	}

	public static function check_all() {
		foreach ( array_unique( array_filter( array( TF_Mail::primary(), TF_Mail::backup() ) ) ) as $p ) {
			TF_Mail::check_connection( $p );
		}
	}

	/**
	 * What to show for one mailer.
	 *
	 * @return array( state => ok|warn|fail|unknown, title, detail, hint, needs_check )
	 */
	public static function summary( $provider ) {
		$name = TF_Mail::name( $provider );
		if ( ! TF_Mail::ready( $provider ) ) {
			return array( 'state' => 'fail', 'title' => sprintf( /* translators: %s: mailer */ __( '%s is missing its credentials', 'terra-firma' ), $name ), 'detail' => '', 'hint' => __( 'Fill in every field for this mailer and save.', 'terra-firma' ), 'needs_check' => false );
		}
		$s     = self::all()[ $provider ] ?? array();
		$fp    = self::fingerprint( $provider );
		// Nothing sent since this was added: take the newest email through this mailer from the email log.
		if ( empty( $s['send_at'] ) && class_exists( 'TF_Mail_Log' ) && TF_Mail_Log::enabled() ) {
			foreach ( TF_Mail::read_log( 10 ) as $row ) {
				if ( $row['via'] === $provider && $row['t'] ) {
					$s += array( 'send_ok' => $row['ok'], 'send_at' => $row['t'], 'send_error' => (string) $row['error'], 'send_fp' => $fp );
					break;
				}
			}
		}
		$fresh = ! empty( $s['checked'] ) && ( $s['fp'] ?? '' ) === $fp;
		$ago   = function ( $t ) {
			return sprintf( /* translators: %s: time */ __( '%s ago', 'terra-firma' ), human_time_diff( (int) $t ) );
		};
		$bits = array();
		if ( $fresh ) {
			/* translators: %s: how long ago */
			$bits[] = sprintf( __( 'checked %s', 'terra-firma' ), $ago( $s['checked'] ) );
		}
		$send_valid = ! empty( $s['send_at'] ) && ( $s['send_fp'] ?? '' ) === $fp;
		if ( $send_valid && ! empty( $s['send_ok'] ) ) {
			/* translators: %s: how long ago */
			$bits[] = sprintf( __( 'last email sent %s', 'terra-firma' ), $ago( $s['send_at'] ) );
		}
		$detail = implode( ' · ', $bits );

		// A real email that failed, more recently than anything that worked, outranks a passing sign-in check.
		if ( $send_valid && empty( $s['send_ok'] ) && ( ! $fresh || (int) $s['send_at'] >= (int) $s['checked'] || 'ok' !== ( $s['check'] ?? '' ) ) ) {
			return array(
				'state'       => 'fail',
				/* translators: 1: mailer, 2: how long ago */
				'title'       => sprintf( __( 'The last email through %1$s failed (%2$s)', 'terra-firma' ), $name, $ago( $s['send_at'] ) ),
				'detail'      => (string) $s['send_error'],
				'hint'        => __( 'Click Check now, or open the email log to see what was refused.', 'terra-firma' ),
				'needs_check' => false,
			);
		}
		if ( ! $fresh ) {
			return array( 'state' => 'unknown', 'title' => sprintf( /* translators: %s: mailer */ __( 'Checking %s…', 'terra-firma' ), $name ), 'detail' => '', 'hint' => '', 'needs_check' => true );
		}
		$state = $s['check'];
		if ( 'ok' === $state ) {
			/* translators: %s: mailer */
			$title = sprintf( __( 'Connected to %s', 'terra-firma' ), $name );
		} elseif ( 'warn' === $state ) {
			$title = (string) $s['message'];
		} else {
			$title = (string) $s['message'];
		}
		return array(
			'state'       => $state,
			'title'       => $title,
			'detail'      => $detail,
			'hint'        => 'ok' === $state ? '' : (string) $s['hint'],
			'needs_check' => time() - (int) $s['checked'] > self::STALE,
		);
	}

	/**
	 * The indicator: one line per mailer in use, with a Check now button.
	 *
	 * @param string $only Just this mailer (inside its credentials panel), without the "Backup:" label.
	 */
	public static function html( $only = '' ) {
		$rows = array_filter( array( 'primary' => TF_Mail::primary(), 'backup' => TF_Mail::backup() ) );
		if ( '' !== $only ) {
			$rows = array_intersect( $rows, array( $only ) );
			if ( ! $rows ) {
				return ''; // Chosen but not saved yet: nothing to report.
			}
		}
		if ( ! $rows ) {
			return '<div class="tf-mail-status"><p class="tf-ms-row is-fail"><span class="tf-ms-dot"></span><span><strong>' . esc_html__( 'Email isn’t set up', 'terra-firma' ) . '</strong> <span class="tf-ms-detail">' . esc_html__( 'Choose a mailer and add its credentials, then save.', 'terra-firma' ) . '</span></span></p></div>';
		}
		$auto = false;
		$out  = '<div class="tf-mail-status" data-only="' . esc_attr( $only ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'tf_mail_status' ) ) . '">';
		foreach ( $rows as $role => $p ) {
			$s     = self::summary( $p );
			$auto  = $auto || $s['needs_check'];
			$label = 'backup' === $role && '' === $only ? __( 'Backup:', 'terra-firma' ) . ' ' : '';
			$out  .= '<p class="tf-ms-row is-' . esc_attr( $s['state'] ) . '"><span class="tf-ms-dot" aria-hidden="true"></span><span>'
				. '<strong>' . esc_html( $label . $s['title'] ) . '</strong>'
				. ( $s['detail'] ? ' <span class="tf-ms-detail">' . esc_html( $s['detail'] ) . '</span>' : '' )
				. ( $s['hint'] ? '<br><span class="tf-ms-hint">' . esc_html( $s['hint'] ) . '</span>' : '' )
				. '</span></p>';
		}
		$out .= '<p class="tf-ms-actions"><button type="button" class="button button-small tf-ms-check">' . esc_html__( 'Check now', 'terra-firma' ) . '</button> <span class="tf-ms-note">' . esc_html__( 'Signs in to your mail service without sending anything.', 'terra-firma' ) . '</span></p>';
		$out .= '</div>';
		if ( $auto ) {
			$out = str_replace( 'class="tf-mail-status"', 'class="tf-mail-status" data-auto="1"', $out );
		}
		if ( ! has_action( 'admin_footer', array( __CLASS__, 'print_assets' ) ) ) {
			add_action( 'admin_footer', array( __CLASS__, 'print_assets' ) );
		}
		return $out;
	}

	/** Once per page, in the footer (inline scripts inside settings drawers wouldn't run). */
	public static function print_assets() {
		$css = '.tf-mail-status{margin:4px 0 12px}.tf-mail-panel .tf-mail-status{margin:14px 0 0;padding-top:12px;border-top:1px solid rgba(0,0,0,.08)}.tf-ms-row{display:flex;gap:9px;align-items:flex-start;margin:0 0 6px;line-height:1.45}'
			. '.tf-ms-dot{flex:none;width:10px;height:10px;border-radius:50%;margin-top:5px;background:#8c8f94}'
			. '.tf-ms-row.is-ok .tf-ms-dot{background:#1F7A4D;box-shadow:0 0 0 3px rgba(31,122,77,.18)}.tf-ms-row.is-warn .tf-ms-dot{background:#B7791F;box-shadow:0 0 0 3px rgba(183,121,31,.18)}'
			. '.tf-ms-row.is-fail .tf-ms-dot{background:#B3261E;box-shadow:0 0 0 3px rgba(179,38,30,.18)}.tf-ms-row.is-unknown .tf-ms-dot{animation:tfms 1s ease-in-out infinite alternate}'
			. '@keyframes tfms{to{opacity:.3}}.tf-ms-detail,.tf-ms-note{color:#646970;font-size:12px}.tf-ms-hint{font-size:12px}.tf-ms-actions{margin:8px 0 0}.tf-mail-status.is-busy{opacity:.6}';
		$js = '(function(){function run(box){if(box.classList.contains("is-busy"))return;box.classList.add("is-busy");var b=new FormData();b.append("action","tf_mail_status");b.append("nonce",box.getAttribute("data-nonce"));b.append("only",box.getAttribute("data-only")||"");'
			. 'fetch(ajaxurl,{method:"POST",body:b,credentials:"same-origin"}).then(function(r){return r.json();}).then(function(j){if(j&&j.success){var t=document.createElement("div");t.innerHTML=j.data.html;var n=t.querySelector(".tf-mail-status");if(n){n.removeAttribute("data-auto");box.replaceWith(n);bind(n);}}else{box.classList.remove("is-busy");}}).catch(function(){box.classList.remove("is-busy");});}'
			. 'function bind(box){var c=box.querySelector(".tf-ms-check");if(c)c.addEventListener("click",function(){run(box);});}'
			. 'function all(){document.querySelectorAll(".tf-mail-status").forEach(function(box){if(box.__tf)return;box.__tf=1;bind(box);if(box.getAttribute("data-auto"))run(box);});}'
			. 'all();new MutationObserver(function(){all();}).observe(document.body,{childList:true,subtree:true});})();';
		echo '<style>' . $css . '</style><script>' . $js . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed markup.
	}

	public static function ajax() {
		check_ajax_referer( 'tf_mail_status', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		self::check_all();
		$only = isset( $_POST['only'] ) ? sanitize_key( wp_unslash( $_POST['only'] ) ) : '';
		wp_send_json_success( array( 'html' => self::html( $only ) ) );
	}
}

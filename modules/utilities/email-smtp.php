<?php
defined( 'ABSPATH' ) || exit;

/**
 * Email Delivery: pick a provider from tiles, enter its credentials, and
 * optionally pick a backup provider that takes over if the main one fails.
 * Sending itself lives in TF_Mail.
 */
class TF_Mod_Email_SMTP extends TF_Module {

	public $id       = 'email_smtp';
	public $category = 'utilities';

	public function title() {
		return __( 'Email Delivery (SMTP)', 'terra-firma' );
	}

	public function description() {
		return __( 'Send all site email through a real email service — SendGrid, Mailgun, Brevo, Postmark, Amazon SES, Microsoft 365, Gmail and more — so it stops landing in spam. Add a backup service and email keeps flowing even if the main one fails.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 'mailer', 'type' => 'custom', 'label' => __( 'Mailer', 'terra-firma' ), 'default' => '' ),
			array( 'key' => 'backup', 'type' => 'custom', 'label' => __( 'Backup mailer (failover)', 'terra-firma' ), 'default' => '', 'description' => __( 'If the main mailer fails (service down, key expired, quota reached), the email is sent again through this one. Each failover is shown in the delivery log.', 'terra-firma' ) ),
			array( 'key' => 'creds', 'type' => 'custom', 'label' => '', 'default' => array(), 'secret' => true ),
			array( 'key' => 'from_email', 'type' => 'email', 'label' => __( 'From email', 'terra-firma' ), 'default' => '', 'description' => __( 'Use an address on a domain your mail service has verified.', 'terra-firma' ) ),
			array( 'key' => 'force_from', 'type' => 'checkbox', 'label' => __( 'Force From email — use it even when a plugin sets its own', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'from_name', 'type' => 'text', 'label' => __( 'From name', 'terra-firma' ), 'default' => '' ),
			array( 'key' => 'force_name', 'type' => 'checkbox', 'label' => __( 'Force From name — use it even when a plugin sets its own', 'terra-firma' ), 'default' => false ),
		);
	}

	/* ------------------------------------------------------------------ */
	/* Fields                                                              */
	/* ------------------------------------------------------------------ */

	private function tile( $id, $p, $name, $checked, $role ) {
		$via  = array( 'api' => 'API', 'smtp' => 'SMTP', 'php' => 'PHP' )[ $p['via'] ] ?? '';
		$logo = '' !== $id ? TF_Mail::logo( $id ) : '';
		printf(
			'<label class="tf-mailer tf-mailer-%1$s%9$s" data-id="%2$s"><input type="radio" name="%3$s" value="%2$s" %4$s /><span class="tf-mailer-card">%5$s<span class="tf-mailer-name">%6$s</span><span class="tf-mailer-via">%7$s</span></span></label>',
			esc_attr( $role ),
			esc_attr( $id ),
			esc_attr( $name ),
			checked( $checked, true, false ),
			$this->mark( $p, $logo ), // Escaped in mark().
			esc_html( $p['name'] ),
			esc_html( $via ),
			'',
			$logo ? ' has-logo' : ''
		);
	}

	/** The provider's logo file if one was added, otherwise the coloured initials badge. */
	private function mark( $p, $logo ) {
		if ( $logo ) {
			return '<span class="tf-mailer-logo"><img src="' . esc_url( $logo ) . '" alt="" loading="lazy" /></span>';
		}
		return '<span class="tf-mailer-mark" style="--c:' . esc_attr( $p['color'] ) . '">' . esc_html( $p['short'] ) . '</span>';
	}

	public function render_custom( $field, $name, $value ) {
		$providers = TF_Mail::providers();
		if ( 'mailer' === $field['key'] ) {
			echo '<div class="tf-mailers tf-mail-primary" role="radiogroup">';
			foreach ( $providers as $id => $p ) {
				$this->tile( $id, $p, $name, (string) $value === $id, 'primary' );
			}
			echo '</div>';
			return;
		}
		if ( 'backup' === $field['key'] ) {
			echo '<div class="tf-mailers tf-mailers-sm tf-mail-backup" role="radiogroup">';
			$this->tile( '', array( 'name' => __( 'No backup', 'terra-firma' ), 'short' => '—', 'color' => '#B9BEB8', 'via' => '' ), $name, '' === (string) $value, 'backup' );
			foreach ( $providers as $id => $p ) {
				$this->tile( $id, $p, $name, (string) $value === $id, 'backup' );
			}
			echo '</div>';
			return;
		}
		if ( 'creds' === $field['key'] ) {
			$value = is_array( $value ) ? $value : array();
			// Show only the panels for the chosen mailers (pure CSS, works inside the settings drawer).
			$css = '';
			foreach ( array_keys( $providers ) as $id ) {
				$v    = esc_attr( $id );
				$css .= "form:has(.tf-mail-primary input[value=\"{$v}\"]:checked) .tf-mail-panel[data-provider=\"{$v}\"],form:has(.tf-mail-backup input[value=\"{$v}\"]:checked) .tf-mail-panel[data-provider=\"{$v}\"]{display:block}"
					. "form:has(.tf-mail-primary input[value=\"{$v}\"]:checked) .tf-mail-panel[data-provider=\"{$v}\"] .tf-role-primary,form:has(.tf-mail-backup input[value=\"{$v}\"]:checked) .tf-mail-panel[data-provider=\"{$v}\"] .tf-role-backup{display:inline}"
					. "form:has(.tf-mail-primary input[value=\"{$v}\"]:checked) .tf-mail-backup .tf-mailer[data-id=\"{$v}\"]{opacity:.35;pointer-events:none}";
			}
			echo '<style>' . $css . '</style>'; // phpcs:ignore -- built from provider ids only.
			foreach ( $providers as $id => $p ) {
				echo '<section class="tf-mail-panel" data-provider="' . esc_attr( $id ) . '">';
				echo '<h4>' . $this->mark( $p, TF_Mail::logo( $id ) ) . ' ' . esc_html( $p['name'] ) . ' <em class="tf-role-primary">' . esc_html__( 'main mailer', 'terra-firma' ) . '</em><em class="tf-role-backup">' . esc_html__( 'backup mailer', 'terra-firma' ) . '</em></h4>'; // phpcs:ignore -- mark() escapes.
				if ( ! empty( $p['note'] ) ) {
					echo '<p class="description">' . esc_html( $p['note'] ) . '</p>';
				}
				foreach ( $p['fields'] as $f ) {
					$fname = $name . '[' . $id . '][' . $f['key'] . ']';
					$fid   = 'tf-mail-' . $id . '-' . $f['key'];
					$cur   = isset( $value[ $id ][ $f['key'] ] ) ? (string) $value[ $id ][ $f['key'] ] : (string) ( $f['default'] ?? '' );
					$const = 'TF_MAIL_' . strtoupper( $id . '_' . $f['key'] );
					echo '<div class="tf-mail-row"><label for="' . esc_attr( $fid ) . '">' . esc_html( $f['label'] ) . '</label>';
					if ( defined( $const ) || ( 'smtp' === $id && 'pass' === $f['key'] && defined( 'TF_SMTP_PASSWORD' ) ) ) {
						/* translators: %s: constant name */
						echo '<span class="tf-muted tf-small">' . esc_html( sprintf( __( 'Set in wp-config.php (%s)', 'terra-firma' ), defined( $const ) ? $const : 'TF_SMTP_PASSWORD' ) ) . '</span>';
					} elseif ( 'select' === $f['type'] ) {
						echo '<select id="' . esc_attr( $fid ) . '" name="' . esc_attr( $fname ) . '">';
						foreach ( $f['options'] as $ok => $ol ) {
							echo '<option value="' . esc_attr( $ok ) . '" ' . selected( $cur, (string) $ok, false ) . '>' . esc_html( $ol ) . '</option>';
						}
						echo '</select>';
					} elseif ( 'password' === $f['type'] ) {
						echo '<input type="password" id="' . esc_attr( $fid ) . '" name="' . esc_attr( $fname ) . '" value="" autocomplete="new-password" placeholder="' . esc_attr( '' !== $cur ? __( 'Saved — leave blank to keep', 'terra-firma' ) : '' ) . '" />';
					} else {
						echo '<input type="' . esc_attr( 'number' === $f['type'] ? 'number' : ( 'email' === $f['type'] ? 'email' : 'text' ) ) . '" id="' . esc_attr( $fid ) . '" name="' . esc_attr( $fname ) . '" value="' . esc_attr( $cur ) . '" placeholder="' . esc_attr( $f['placeholder'] ?? '' ) . '" />';
					}
					echo '</div>';
				}
				if ( ! empty( $p['docs'] ) ) {
					echo '<p class="tf-small"><a href="' . esc_url( $p['docs'] ) . '" target="_blank" rel="noopener">' . esc_html( sprintf( /* translators: %s: provider */ __( 'Where to find your %s credentials ↗', 'terra-firma' ), $p['name'] ) ) . '</a></p>';
				}
				echo '</section>';
			}
		}
	}

	public function sanitize_custom( $field, $value, $old_value ) {
		$providers = TF_Mail::providers();
		if ( in_array( $field['key'], array( 'mailer', 'backup' ), true ) ) {
			$v = is_scalar( $value ) ? sanitize_key( (string) $value ) : '';
			return isset( $providers[ $v ] ) ? $v : '';
		}
		if ( 'creds' === $field['key'] ) {
			$old = is_array( $old_value ) ? $old_value : array();
			$in  = is_array( $value ) ? $value : array();
			$out = $old;
			foreach ( $providers as $id => $p ) {
				foreach ( $p['fields'] as $f ) {
					if ( ! isset( $in[ $id ][ $f['key'] ] ) ) {
						continue;
					}
					$v = is_scalar( $in[ $id ][ $f['key'] ] ) ? trim( (string) $in[ $id ][ $f['key'] ] ) : '';
					if ( 'password' === $f['type'] ) {
						if ( '' === $v ) {
							continue; // Blank keeps the saved secret.
						}
						$out[ $id ][ $f['key'] ] = $v;
					} elseif ( 'select' === $f['type'] ) {
						$out[ $id ][ $f['key'] ] = isset( $f['options'][ $v ] ) ? $v : (string) ( $f['default'] ?? '' );
					} elseif ( 'number' === $f['type'] ) {
						$out[ $id ][ $f['key'] ] = (string) max( 1, min( 65535, (int) $v ) );
					} elseif ( 'email' === $f['type'] ) {
						$out[ $id ][ $f['key'] ] = sanitize_email( $v );
					} else {
						$out[ $id ][ $f['key'] ] = sanitize_text_field( $v );
					}
				}
			}
			return $out;
		}
		return $old_value;
	}

	/* ------------------------------------------------------------------ */
	/* Card: status, tests, log                                            */
	/* ------------------------------------------------------------------ */

	public function card_extra() {
		if ( ! TF_Settings::is_enabled( $this->id ) ) {
			return;
		}
		$primary = TF_Mail::primary();
		$backup  = TF_Mail::backup();
		$user    = wp_get_current_user();
		echo '<div class="tf-field">';
		if ( ! $primary ) {
			echo '<p class="tf-alert tf-alert-warn">' . esc_html__( 'Choose a mailer and add its credentials, then save.', 'terra-firma' ) . '</p>';
		} else {
			foreach ( array_filter( array( 'primary' => $primary, 'backup' => $backup ) ) as $role => $id ) {
				$ready = TF_Mail::ready( $id );
				echo '<p class="tf-small" style="margin:0 0 6px"><strong>' . esc_html( 'primary' === $role ? __( 'Main:', 'terra-firma' ) : __( 'Backup:', 'terra-firma' ) ) . '</strong> ' . esc_html( TF_Mail::name( $id ) ) . ' — ' . ( $ready ? '<span class="tf-perf-good">' . esc_html__( 'ready', 'terra-firma' ) . '</span>' : '<span class="tf-perf-poor">' . esc_html__( 'missing credentials', 'terra-firma' ) . '</span>' ) . '</p>';
			}
			echo '<p>';
			printf( '<a class="button" href="%s">%s</a> ', esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=tf_smtp_test&via=primary' ), 'tf_smtp_test' ) ), esc_html__( 'Send a test email', 'terra-firma' ) );
			if ( $backup ) {
				printf( '<a class="button" href="%s">%s</a>', esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=tf_smtp_test&via=backup' ), 'tf_smtp_test' ) ), esc_html__( 'Test the backup', 'terra-firma' ) );
			}
			echo '</p>';
			/* translators: %s: email */
			echo '<p class="description">' . esc_html( sprintf( __( 'Sends to %s using the saved settings — save changes first.', 'terra-firma' ), $user->user_email ) ) . '</p>';
		}
		$log = array_slice( TF_Mail::read_log(), 0, 8 );
		if ( $log ) {
			echo '<details class="tf-small" style="margin-top:10px"><summary>' . esc_html__( 'Recent deliveries', 'terra-firma' ) . '</summary><table class="tf-maillog">';
			foreach ( $log as $r ) {
				echo '<tr><td class="tf-muted">' . esc_html( human_time_diff( (int) $r['t'] ) ) . '</td><td>' . esc_html( $r['to'] ) . '<div class="tf-muted">' . esc_html( $r['subject'] ) . '</div>' . ( $r['error'] ? '<div class="' . ( $r['ok'] ? 'tf-perf-ni' : 'tf-perf-poor' ) . '">' . esc_html( $r['error'] ) . '</div>' : '' ) . '</td><td>' . ( $r['ok'] ? '✓ ' : '✗ ' ) . esc_html( TF_Mail::name( $r['via'] ) ) . ( $r['failover'] ? ' <span class="tf-pill is-medium">' . esc_html__( 'failover', 'terra-firma' ) . '</span>' : '' ) . '</td></tr>';
			}
			echo '</table></details>';
		}
		echo '</div>';
	}

	/* ------------------------------------------------------------------ */
	/* Runtime                                                             */
	/* ------------------------------------------------------------------ */

	public function init() {
		TF_Mail::init();
		add_filter( 'wp_mail_from', array( $this, 'from' ), 99 );
		add_filter( 'wp_mail_from_name', array( $this, 'from_name' ), 99 );
		add_action( 'admin_post_tf_smtp_test', array( $this, 'test' ) );
		add_action( 'terra_firma_settings_notices', array( $this, 'test_notice' ) );
	}

	public function from( $email ) {
		$custom = (string) $this->get( 'from_email', '' );
		if ( '' === $custom ) {
			return $email;
		}
		$default = 'wordpress@' . preg_replace( '/^www\./', '', (string) wp_parse_url( network_home_url(), PHP_URL_HOST ) );
		return ( $this->get( 'force_from', true ) || $email === $default ) ? $custom : $email;
	}

	public function from_name( $name ) {
		$custom = (string) $this->get( 'from_name', '' );
		if ( '' === $custom ) {
			return $name;
		}
		return ( $this->get( 'force_name', false ) || 'WordPress' === $name ) ? $custom : $name;
	}

	public function test() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ) );
		}
		check_admin_referer( 'tf_smtp_test' );
		$role = isset( $_GET['via'] ) && 'backup' === $_GET['via'] ? 'backup' : 'primary'; // phpcs:ignore
		$id   = 'backup' === $role ? TF_Mail::backup() : TF_Mail::primary();
		$to   = wp_get_current_user()->user_email;
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		/* translators: 1: site 2: provider */
		$subj = sprintf( __( '[%1$s] Test email via %2$s', 'terra-firma' ), $site, TF_Mail::name( $id ) );
		/* translators: %s: provider */
		$body = '<p>' . esc_html( sprintf( __( 'This test was sent through %s. If you can read it, it works.', 'terra-firma' ), TF_Mail::name( $id ) ) ) . '</p><p style="color:#888">— Terra Firma</p>';
		$msg  = TF_Mail::message( array( 'to' => $to, 'subject' => $subj, 'message' => $body, 'headers' => array( 'Content-Type: text/html; charset=UTF-8' ), 'attachments' => array() ) );
		$res  = $id ? TF_Mail::send_via( $id, $msg ) : new WP_Error( 'tf_mail', __( 'No mailer chosen.', 'terra-firma' ) );
		set_transient(
			'tf_smtp_test_' . get_current_user_id(),
			array(
				'ok'  => ! is_wp_error( $res ),
				/* translators: 1: email 2: provider */
				'msg' => is_wp_error( $res ) ? $res->get_error_message() : sprintf( __( 'Test email sent to %1$s through %2$s.', 'terra-firma' ), $to, TF_Mail::name( $id ) ),
			),
			60
		);
		wp_safe_redirect( admin_url( 'admin.php?page=terra-firma-modules#module-email_smtp' ) );
		exit;
	}

	public function test_notice() {
		$key = 'tf_smtp_test_' . get_current_user_id();
		$res = get_transient( $key );
		if ( ! $res ) {
			return;
		}
		delete_transient( $key );
		printf(
			'<div class="notice notice-%1$s is-dismissible tf-keep"><p><strong>%2$s</strong> %3$s</p></div>',
			$res['ok'] ? 'success' : 'error',
			esc_html__( 'Email:', 'terra-firma' ),
			esc_html( $res['msg'] )
		);
	}

	/** Sites set up before 0.7.1 used plain SMTP fields: move them into “Other SMTP”. */
	public static function migrate() {
		$s = TF_Settings::module( 'email_smtp' );
		if ( ! $s || isset( $s['mailer'] ) || empty( $s['host'] ) ) {
			return;
		}
		$creds = array(
			'smtp' => array(
				'host'   => (string) $s['host'],
				'port'   => (string) ( $s['port'] ?? 587 ),
				'secure' => (string) ( $s['secure'] ?? 'tls' ),
				'user'   => ! isset( $s['auth'] ) || $s['auth'] ? (string) ( $s['username'] ?? '' ) : '',
				'pass'   => (string) ( $s['password'] ?? '' ),
			),
		);
		TF_History::$context = __( 'Moved SMTP settings to the new mailer picker', 'terra-firma' );
		TF_Settings::save_module( 'email_smtp', array( 'mailer' => 'smtp', 'creds' => $creds, 'force_name' => ! empty( $s['force_from'] ) ? '1' : '' ) );
	}
}

add_action( 'admin_init', array( 'TF_Mod_Email_SMTP', 'migrate' ) );

return new TF_Mod_Email_SMTP();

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
			array( 'key' => 'log', 'type' => 'checkbox', 'label' => __( 'Keep a log of every email (sent ✓ or failed ✗)', 'terra-firma' ), 'default' => true, 'description' => __( 'See every email WordPress sends under Terra Firma → Email, with search, resend and export.', 'terra-firma' ) ),
			array( 'key' => 'log_content', 'type' => 'checkbox', 'label' => __( 'Save each email’s content, so it can be read and resent', 'terra-firma' ), 'default' => true, 'description' => __( 'Untick to log only who, what and when — for sites that email private information.', 'terra-firma' ) ),
			array(
				'key'     => 'log_days',
				'type'    => 'select',
				'label'   => __( 'Keep logged emails for', 'terra-firma' ),
				'options' => array( '30' => __( '30 days', 'terra-firma' ), '90' => __( '90 days', 'terra-firma' ), '180' => __( '6 months', 'terra-firma' ), '365' => __( '1 year', 'terra-firma' ), '0' => __( 'Forever', 'terra-firma' ) ),
				'default' => '90',
			),
		);
	}

	/* ------------------------------------------------------------------ */
	/* Fields                                                              */
	/* ------------------------------------------------------------------ */

	/** The provider's logo file if one was added, otherwise the coloured initials badge. */
	private function mark( $p, $logo ) {
		if ( $logo ) {
			return '<span class="tf-mailer-logo"><img src="' . esc_url( $logo ) . '" alt="" loading="lazy" /></span>';
		}
		return '<span class="tf-mailer-mark" style="--c:' . esc_attr( $p['color'] ) . '">' . esc_html( $p['short'] ) . '</span>';
	}

	public function render_custom( $field, $name, $value ) {
		$providers = TF_Mail::providers();
		if ( 'mailer' === $field['key'] || 'backup' === $field['key'] ) {
			$is_main = 'mailer' === $field['key'];
			$fid     = 'tf-mail-' . ( $is_main ? 'primary' : 'backup' );
			$groups  = array(
				'api'  => __( 'Email service API (recommended)', 'terra-firma' ),
				'smtp' => __( 'SMTP', 'terra-firma' ),
				'php'  => __( 'This server', 'terra-firma' ),
			);
			echo '<div class="tf-mail-pick ' . esc_attr( $is_main ? 'tf-mail-primary' : 'tf-mail-backup' ) . '">';
			echo '<select id="' . esc_attr( $fid ) . '" name="' . esc_attr( $name ) . '" class="tf-mail-select">';
			echo '<option value="" ' . selected( (string) $value, '', false ) . '>' . esc_html( $is_main ? __( '— Choose a mailer —', 'terra-firma' ) : __( 'No backup', 'terra-firma' ) ) . '</option>';
			foreach ( $groups as $via => $label ) {
				echo '<optgroup label="' . esc_attr( $label ) . '">';
				foreach ( $providers as $id => $p ) {
					if ( $p['via'] !== $via ) {
						continue;
					}
					echo '<option value="' . esc_attr( $id ) . '" ' . selected( (string) $value, $id, false ) . '>' . esc_html( $p['name'] ) . '</option>';
				}
				echo '</optgroup>';
			}
			echo '</select>';
			if ( ! $is_main ) {
				// The backup can't be the main mailer: grey that choice out as the main one changes.
				echo "<script>(function(){var m=document.getElementById('tf-mail-primary'),b=document.getElementById('tf-mail-backup');if(!m||!b)return;function sync(){for(var i=0;i<b.options.length;i++){var o=b.options[i];o.disabled=!!o.value&&o.value===m.value;}if(b.value&&b.value===m.value){b.value='';}}m.addEventListener('change',sync);sync();})();</script>";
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
				$css .= "form:has(.tf-mail-primary option[value=\"{$v}\"]:checked) .tf-mail-panel[data-provider=\"{$v}\"],form:has(.tf-mail-backup option[value=\"{$v}\"]:checked) .tf-mail-panel[data-provider=\"{$v}\"]{display:block}"
					. "form:has(.tf-mail-primary option[value=\"{$v}\"]:checked) .tf-mail-panel[data-provider=\"{$v}\"] .tf-role-primary,form:has(.tf-mail-backup option[value=\"{$v}\"]:checked) .tf-mail-panel[data-provider=\"{$v}\"] .tf-role-backup{display:inline}";
			}
			$css .= '.tf-mail-pick .tf-mail-select{min-width:280px;max-width:100%;height:40px;border-radius:8px}';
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
			printf( '<a class="button" href="%s">%s</a> ', esc_url( TF_Mail_Admin::url( array( 'tab' => 'test' ) ) ), esc_html__( 'Test the connection or send a test email', 'terra-firma' ) );
			echo '</p>';
		}
		if ( TF_Mail_Log::enabled() ) {
			$c = TF_Mail_Log::counts();
			printf(
				'<p class="tf-small" style="margin-top:10px"><a href="%1$s">%2$s</a> — %3$s</p>',
				esc_url( TF_Mail_Admin::url( array( 'tab' => 'log' ) ) ),
				esc_html__( 'Email log', 'terra-firma' ),
				/* translators: 1: sent 2: failed */
				esc_html( sprintf( __( '%1$s sent, %2$s failed', 'terra-firma' ), number_format_i18n( $c['sent'] ), number_format_i18n( $c['failed'] ) ) )
			);
		}
		echo '</div>';
	}

	/* ------------------------------------------------------------------ */
	/* Runtime                                                             */
	/* ------------------------------------------------------------------ */

	public function init() {
		TF_Mail::init();
		TF_Mail_Log::init();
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

	/** Old one-click test link (kept for bookmarks): send to yourself, show the result on the Email Test tab. */
	public function test() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ) );
		}
		check_admin_referer( 'tf_smtp_test' );
		$role = isset( $_GET['via'] ) && 'backup' === $_GET['via'] ? 'backup' : 'primary'; // phpcs:ignore
		set_transient( 'tf_mail_test_' . get_current_user_id(), TF_Mail_Admin::send_test_email( wp_get_current_user()->user_email, $role, true ), 120 );
		wp_safe_redirect( TF_Mail_Admin::url( array( 'tab' => 'test' ) ) );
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

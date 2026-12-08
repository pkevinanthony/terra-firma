<?php
/**
 * WPForms Notifications: up to three extra notifications per form (free WPForms allows one),
 * each with its own recipients, CC, BCC, reply-to, subject, message and condition, plus a
 * condition and BCC for WPForms' own notification. Webhooks join in batch 2.
 */

defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/forms/wpf/class-tf-wpf-module.php';

class TF_Mod_Wpf_Notify extends TF_WPF_Module {

	public $id = 'forms_wpf_notify';

	const SLOTS = 3;
	const HOOKS = 2;

	public function title() {
		return __( 'WPForms Notifications', 'terra-firma' );
	}

	public function description() {
		return __( 'Up to three extra notifications per WPForms form — to the person who filled it in, your team, or anyone else — each with its own CC, BCC, reply-to, subject, message and condition. Also adds a condition and BCC to WPForms’ own notification, and webhooks that send each entry to another app (Zapier, Make, a CRM).', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 'from_name', 'type' => 'text', 'label' => __( 'From name for extra notifications', 'terra-firma' ), 'default' => '', 'placeholder' => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), 'description' => __( 'Blank uses the site name. The from address is the site’s usual one.', 'terra-firma' ) ),
		);
	}

	protected function card_note() {
		return __( 'Set them up in the form builder under Settings → Extra notifications and Settings → Webhooks. With Branded Emails on for WPForms, notifications use your email design too.', 'terra-firma' );
	}

	protected function hooks() {
		TF_WPF::section( 'tf_notify', __( 'Extra notifications', 'terra-firma' ), array( $this, 'builder' ) );
		TF_WPF::section( 'tf_webhooks', __( 'Webhooks', 'terra-firma' ), array( $this, 'builder_hooks' ) );
		add_action( 'wpforms_process_complete', array( $this, 'send' ), 30, 4 );
		add_action( 'wpforms_process_complete', array( $this, 'webhooks' ), 40, 4 );
		add_filter( 'wpforms_entry_email_process', array( $this, 'own_condition' ), 20, 5 );
		add_filter( 'wpforms_emails_mailer_get_headers', array( $this, 'own_bcc' ), 20, 2 );
	}

	public function builder( $form_data ) {
		TF_WPF::note( __( 'Conditions use field ids in curly brackets, for example <code>{3} = "Yes"</code> or <code>{5} > 100 AND {2} contains "@company.com"</code>. Leave blank to always send. Recipients, subject and message can use smart tags such as <code>{field_id="2"}</code>, <code>{admin_email}</code> and <code>{all_fields}</code>.', 'terra-firma' ) );
		TF_WPF::note( TF_WPF::field_help( $form_data ), __( 'Fields in this form', 'terra-firma' ) );

		TF_WPF::note( __( 'Applies to the notification set under Settings → Notifications.', 'terra-firma' ), __( 'WPForms’ own notification', 'terra-firma' ) );
		TF_WPF::field( 'text', 'tf_own_if', $form_data, __( 'Only send when', 'terra-firma' ), array( 'placeholder' => '{3} = "Yes"' ) );
		TF_WPF::field( 'text', 'tf_own_bcc', $form_data, __( 'BCC', 'terra-firma' ), array( 'placeholder' => 'records@example.com' ) );

		for ( $i = 1; $i <= self::SLOTS; $i++ ) {
			/* translators: %d: notification number */
			TF_WPF::note( '', sprintf( __( 'Extra notification %d', 'terra-firma' ), $i ) );
			TF_WPF::field( 'toggle', "tf_n{$i}_on", $form_data, __( 'Send this notification', 'terra-firma' ) );
			TF_WPF::field( 'text', "tf_n{$i}_to", $form_data, __( 'Send to', 'terra-firma' ), array( 'placeholder' => '{field_id="2"}, team@example.com' ) );
			TF_WPF::field( 'text', "tf_n{$i}_cc", $form_data, __( 'CC', 'terra-firma' ) );
			TF_WPF::field( 'text', "tf_n{$i}_bcc", $form_data, __( 'BCC', 'terra-firma' ) );
			TF_WPF::field( 'text', "tf_n{$i}_replyto", $form_data, __( 'Reply-to', 'terra-firma' ) );
			TF_WPF::field( 'text', "tf_n{$i}_subject", $form_data, __( 'Subject', 'terra-firma' ), array( 'default' => __( 'New entry: {form_name}', 'terra-firma' ) ) );
			TF_WPF::field( 'textarea', "tf_n{$i}_message", $form_data, __( 'Message', 'terra-firma' ), array( 'default' => '{all_fields}', 'rows' => 6 ) );
			TF_WPF::field( 'text', "tf_n{$i}_if", $form_data, __( 'Only send when', 'terra-firma' ), array( 'placeholder' => '{3} = "Yes"' ) );
		}
	}

	/* ------------------------------------------------------------------ */
	/* WPForms' own notification                                           */
	/* ------------------------------------------------------------------ */

	public function own_condition( $send, $fields, $form_data, $notification_id = 0, $context = '' ) {
		$if = (string) TF_WPF::setting( $form_data, 'tf_own_if', '' );
		if ( ! $send || '' === trim( $if ) ) {
			return $send;
		}
		return TF_WPF::passes( $if, $fields );
	}

	public function own_bcc( $headers, $mailer = null ) {
		if ( ! is_object( $mailer ) || ! isset( $mailer->form_data ) || ! is_array( $mailer->form_data ) ) {
			return $headers;
		}
		$fields = isset( $mailer->fields ) && is_array( $mailer->fields ) ? $mailer->fields : array();
		$bcc    = $this->addresses( (string) TF_WPF::setting( $mailer->form_data, 'tf_own_bcc', '' ), $mailer->form_data, $fields );
		if ( ! $bcc ) {
			return $headers;
		}
		return rtrim( (string) $headers, "\r\n" ) . "\r\nBcc: " . implode( ',', $bcc ) . "\r\n";
	}

	/* ------------------------------------------------------------------ */
	/* Extra notifications                                                 */
	/* ------------------------------------------------------------------ */

	/** Valid addresses from a comma list that may hold smart tags. */
	private function addresses( $list, $form_data, $fields ) {
		$list = trim( (string) $list );
		if ( '' === $list ) {
			return array();
		}
		if ( false !== strpos( $list, '{' ) && function_exists( 'wpforms_process_smart_tags' ) ) {
			$list = wpforms_process_smart_tags( $list, $form_data, $fields, '', 'notification' );
		}
		$out = array();
		foreach ( preg_split( '/[,;\s]+/', $list ) as $a ) {
			$a = sanitize_email( $a );
			if ( $a && is_email( $a ) ) {
				$out[] = $a;
			}
		}
		return array_values( array_unique( $out ) );
	}

	public function send( $fields, $entry, $form_data, $entry_id ) {
		if ( apply_filters( 'wpforms_disable_all_emails', false, $this ) ) {
			return;
		}
		$from_name = trim( (string) $this->get( 'from_name', '' ) );
		$from_name = '' !== $from_name ? $from_name : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		for ( $i = 1; $i <= self::SLOTS; $i++ ) {
			if ( ! TF_WPF::setting( $form_data, "tf_n{$i}_on", '' ) ) {
				continue;
			}
			if ( ! TF_WPF::passes( TF_WPF::setting( $form_data, "tf_n{$i}_if", '' ), $fields ) ) {
				continue;
			}
			$to = $this->addresses( TF_WPF::setting( $form_data, "tf_n{$i}_to", '' ), $form_data, $fields );
			if ( ! $to ) {
				continue;
			}
			$subject = (string) TF_WPF::setting( $form_data, "tf_n{$i}_subject", __( 'New entry: {form_name}', 'terra-firma' ) );
			$subject = wp_strip_all_tags( function_exists( 'wpforms_process_smart_tags' ) ? wpforms_process_smart_tags( $subject, $form_data, $fields, '', 'notification' ) : $subject );
			$subject = wp_specialchars_decode( $subject, ENT_QUOTES );
			$body    = (string) TF_WPF::setting( $form_data, "tf_n{$i}_message", '{all_fields}' );
			$token   = '%%TF_ALL_FIELDS%%';
			$body    = str_replace( '{all_fields}', $token, $body );
			if ( function_exists( 'wpforms_process_smart_tags' ) ) {
				$body = wpforms_process_smart_tags( $body, $form_data, $fields, '', 'notification' );
			}
			$body  = wpautop( wp_kses_post( $body ) );
			$body  = str_replace( array( '<p>' . $token . '</p>', $token ), TF_WPF::fields_html( $fields ), $body );
			$html  = TF_WPF::email_page( $body, $subject, $to );
			$heads = array( 'Content-Type: text/html; charset=UTF-8' );
			foreach ( array( 'cc' => 'Cc', 'bcc' => 'Bcc', 'replyto' => 'Reply-To' ) as $k => $h ) {
				$list = $this->addresses( TF_WPF::setting( $form_data, "tf_n{$i}_{$k}", '' ), $form_data, $fields );
				if ( $list ) {
					$heads[] = $h . ': ' . ( 'replyto' === $k ? $list[0] : implode( ',', $list ) );
				}
			}
			$name = function () use ( $from_name ) {
				return $from_name;
			};
			add_filter( 'wp_mail_from_name', $name, 999 );
			wp_mail( $to, $subject, $html, $heads );
			remove_filter( 'wp_mail_from_name', $name, 999 );
		}
	}


	/* ------------------------------------------------------------------ */
	/* Webhooks                                                            */
	/* ------------------------------------------------------------------ */

	public function builder_hooks( $form_data ) {
		TF_WPF::note( __( 'Each entry is sent to the address as JSON: the form, the time, and the answers by label and by field id. With a signing secret, the body’s HMAC-SHA256 is in the X-TF-Signature header so the other app can check it came from you. Addresses on this server or a private network are refused.', 'terra-firma' ) );
		for ( $i = 1; $i <= self::HOOKS; $i++ ) {
			/* translators: %d: webhook number */
			TF_WPF::note( '', sprintf( __( 'Webhook %d', 'terra-firma' ), $i ) );
			TF_WPF::field( 'toggle', "tf_w{$i}_on", $form_data, __( 'Send entries to this webhook', 'terra-firma' ) );
			TF_WPF::field( 'text', "tf_w{$i}_url", $form_data, __( 'Webhook URL', 'terra-firma' ), array( 'placeholder' => 'https://hooks.zapier.com/…' ) );
			TF_WPF::field(
				'select',
				"tf_w{$i}_format",
				$form_data,
				__( 'Send as', 'terra-firma' ),
				array(
					'default' => 'json',
					'options' => array(
						'json' => __( 'JSON', 'terra-firma' ),
						'form' => __( 'Form fields (application/x-www-form-urlencoded)', 'terra-firma' ),
					),
				)
			);
			TF_WPF::field( 'text', "tf_w{$i}_secret", $form_data, __( 'Signing secret (optional)', 'terra-firma' ) );
			TF_WPF::field( 'text', "tf_w{$i}_if", $form_data, __( 'Only send when', 'terra-firma' ), array( 'placeholder' => '{3} = "Yes"' ) );
		}
	}

	/** What a webhook sends for one entry. */
	public static function payload( $fields, $form_data ) {
		$by_label = array();
		$by_id    = array();
		foreach ( (array) $fields as $id => $f ) {
			if ( ! is_array( $f ) ) {
				continue;
			}
			$label = '' !== trim( (string) ( $f['name'] ?? '' ) ) ? (string) $f['name'] : 'field_' . $id;
			$key   = $label;
			$n     = 2;
			while ( isset( $by_label[ $key ] ) ) {
				$key = $label . ' (' . $n++ . ')';
			}
			$by_label[ $key ]      = (string) ( $f['value'] ?? '' );
			$by_id[ (string) $id ] = array(
				'label' => (string) ( $f['name'] ?? '' ),
				'type'  => (string) ( $f['type'] ?? '' ),
				'value' => (string) ( $f['value'] ?? '' ),
			);
		}
		$id = (int) ( $form_data['id'] ?? 0 );
		return array(
			'form_id'   => $id,
			'form_name' => (string) ( $form_data['settings']['form_title'] ?? get_the_title( $id ) ),
			'entry_id'  => isset( TF_WPF::$saved[ $id ] ) ? (int) TF_WPF::$saved[ $id ] : null,
			'submitted' => gmdate( 'c' ),
			'site'      => home_url( '/' ),
			'answers'   => $by_label,
			'fields'    => $by_id,
		);
	}

	public function webhooks( $fields, $entry, $form_data, $entry_id ) {
		for ( $i = 1; $i <= self::HOOKS; $i++ ) {
			if ( ! TF_WPF::setting( $form_data, "tf_w{$i}_on", '' ) ) {
				continue;
			}
			$url = esc_url_raw( trim( (string) TF_WPF::setting( $form_data, "tf_w{$i}_url", '' ) ), array( 'https', 'http' ) );
			if ( ! $url || ! wp_http_validate_url( $url ) || ! TF_WPF::passes( TF_WPF::setting( $form_data, "tf_w{$i}_if", '' ), $fields ) ) {
				continue;
			}
			$data   = self::payload( $fields, $form_data );
			$json   = 'form' !== TF_WPF::setting( $form_data, "tf_w{$i}_format", 'json' );
			$body   = $json ? wp_json_encode( $data ) : http_build_query( array_merge( array_diff_key( $data, array( 'answers' => 1, 'fields' => 1 ) ), $data['answers'] ) );
			$heads  = array(
				'Content-Type' => $json ? 'application/json' : 'application/x-www-form-urlencoded',
				'User-Agent'   => 'Terra Firma/' . ( defined( 'TF_VERSION' ) ? TF_VERSION : '' ) . '; ' . home_url( '/' ),
			);
			$secret = (string) TF_WPF::setting( $form_data, "tf_w{$i}_secret", '' );
			if ( '' !== $secret ) {
				$heads['X-TF-Signature'] = 'sha256=' . hash_hmac( 'sha256', (string) $body, $secret );
			}
			wp_safe_remote_post(
				$url,
				array(
					'body'     => $body,
					'headers'  => $heads,
					'timeout'  => 8,
					'blocking' => false,
				)
			);
		}
	}

}

return new TF_Mod_Wpf_Notify();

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

	public function title() {
		return __( 'WPForms Notifications', 'terra-firma' );
	}

	public function description() {
		return __( 'Up to three extra notifications per WPForms form — to the person who filled it in, your team, or anyone else — each with its own CC, BCC, reply-to, subject, message and condition. Also adds a condition and BCC to WPForms’ own notification.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 'from_name', 'type' => 'text', 'label' => __( 'From name for extra notifications', 'terra-firma' ), 'default' => '', 'placeholder' => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), 'description' => __( 'Blank uses the site name. The from address is the site’s usual one.', 'terra-firma' ) ),
		);
	}

	protected function card_note() {
		return __( 'Set them up in the form builder under Settings → Extra notifications. With Branded Emails on for WPForms, they use your email design too.', 'terra-firma' );
	}

	protected function hooks() {
		TF_WPF::section( 'tf_notify', __( 'Extra notifications', 'terra-firma' ), array( $this, 'builder' ) );
		add_action( 'wpforms_process_complete', array( $this, 'send' ), 30, 4 );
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

}

return new TF_Mod_Wpf_Notify();

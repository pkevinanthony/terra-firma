<?php
/**
 * Email delivery: provider registry, sending through each provider's API
 * or SMTP, and automatic failover to a backup provider.
 *
 * Every wp_mail() call is taken over through the pre_wp_mail filter: the
 * message is sent with the primary mailer and, if that fails, with the
 * backup. wp_mail_succeeded / wp_mail_failed fire as usual.
 */

defined( 'ABSPATH' ) || exit;

class TF_Mail {

	const MOD = 'email_smtp';
	const LOG = 'tf_mail_log';

	/* ------------------------------------------------------------------ */
	/* Providers                                                           */
	/* ------------------------------------------------------------------ */

	/**
	 * id => name, short (monogram), color, via (api|smtp|php), docs, fields, note.
	 * Each field: key, label, type (text|password|select|email|number), options, placeholder, default.
	 */
	public static function providers() {
		$key   = function ( $label = '' ) {
			return array( 'key' => 'api_key', 'label' => $label ? $label : __( 'API key', 'terra-firma' ), 'type' => 'password' );
		};
		$ses_regions = array();
		foreach ( array( 'us-east-1', 'us-east-2', 'us-west-1', 'us-west-2', 'ca-central-1', 'eu-west-1', 'eu-west-2', 'eu-west-3', 'eu-central-1', 'eu-central-2', 'eu-north-1', 'eu-south-1', 'ap-south-1', 'ap-southeast-1', 'ap-southeast-2', 'ap-northeast-1', 'ap-northeast-2', 'ap-northeast-3', 'sa-east-1', 'me-south-1', 'af-south-1', 'il-central-1' ) as $r ) {
			$ses_regions[ $r ] = $r;
		}
		$p = array(
			'default'      => array( 'name' => __( 'Default (PHP mail)', 'terra-firma' ), 'short' => 'PHP', 'color' => '#7A86B8', 'via' => 'php', 'fields' => array(), 'note' => __( 'Sends from your web server. Often lands in spam — fine as a last-resort backup.', 'terra-firma' ) ),
			'sendgrid'     => array( 'name' => 'SendGrid', 'short' => 'SG', 'color' => '#1A82E2', 'via' => 'api', 'docs' => 'https://app.sendgrid.com/settings/api_keys', 'fields' => array( $key() ) ),
			'mailgun'      => array(
				'name'   => 'Mailgun',
				'short'  => 'MG',
				'color'  => '#E8384F',
				'via'    => 'api',
				'docs'   => 'https://app.mailgun.com/settings/api_security',
				'fields' => array(
					$key( __( 'Private API key', 'terra-firma' ) ),
					array( 'key' => 'domain', 'label' => __( 'Sending domain', 'terra-firma' ), 'type' => 'text', 'placeholder' => 'mg.example.com' ),
					array( 'key' => 'region', 'label' => __( 'Region', 'terra-firma' ), 'type' => 'select', 'options' => array( 'us' => 'US', 'eu' => 'EU' ), 'default' => 'us' ),
				),
			),
			'brevo'        => array( 'name' => 'Brevo', 'short' => 'B', 'color' => '#0B996E', 'via' => 'api', 'docs' => 'https://app.brevo.com/settings/keys/api', 'fields' => array( $key() ) ),
			'postmark'     => array(
				'name'   => 'Postmark',
				'short'  => 'PM',
				'color'  => '#D4A017',
				'via'    => 'api',
				'docs'   => 'https://account.postmarkapp.com/servers',
				'fields' => array(
					$key( __( 'Server API token', 'terra-firma' ) ),
					array( 'key' => 'stream', 'label' => __( 'Message stream', 'terra-firma' ), 'type' => 'text', 'placeholder' => 'outbound', 'default' => 'outbound' ),
				),
			),
			'sendlayer_api' => array( 'name' => 'SendLayer', 'short' => 'SL', 'color' => '#3B37C9', 'via' => 'api', 'docs' => 'https://app.sendlayer.com/settings/api/', 'fields' => array( $key() ), 'note' => __( 'In SendLayer, open Settings → API Keys, copy the key and paste it here. Your From address must use a domain you’ve verified in SendLayer.', 'terra-firma' ) ),
			'resend'       => array( 'name' => 'Resend', 'short' => 'R', 'color' => '#111111', 'via' => 'api', 'docs' => 'https://resend.com/api-keys', 'fields' => array( $key() ) ),
			'amazonses'    => array(
				'name'   => 'Amazon SES',
				'short'  => 'SES',
				'color'  => '#E07B00',
				'via'    => 'smtp',
				'docs'   => 'https://console.aws.amazon.com/ses/home#/smtp',
				'fields' => array(
					array( 'key' => 'region', 'label' => __( 'Region', 'terra-firma' ), 'type' => 'select', 'options' => $ses_regions, 'default' => 'us-east-1' ),
					array( 'key' => 'user', 'label' => __( 'SMTP username', 'terra-firma' ), 'type' => 'text' ),
					array( 'key' => 'pass', 'label' => __( 'SMTP password', 'terra-firma' ), 'type' => 'password' ),
				),
				'note'   => __( 'Use SES SMTP credentials (not your AWS access keys). Create them under SES → SMTP settings.', 'terra-firma' ),
			),
			'sparkpost'    => array(
				'name'   => 'SparkPost',
				'short'  => 'SP',
				'color'  => '#FA6423',
				'via'    => 'api',
				'docs'   => 'https://app.sparkpost.com/account/api-keys',
				'fields' => array(
					$key(),
					array( 'key' => 'region', 'label' => __( 'Region', 'terra-firma' ), 'type' => 'select', 'options' => array( 'us' => 'US', 'eu' => 'EU' ), 'default' => 'us' ),
				),
			),
			'smtp2go'      => array( 'name' => 'SMTP2GO', 'short' => 'S2', 'color' => '#2B6CB0', 'via' => 'api', 'docs' => 'https://app.smtp2go.com/sending/apikeys/', 'fields' => array( $key() ) ),
			'mailjet'      => array(
				'name'   => 'Mailjet',
				'short'  => 'MJ',
				'color'  => '#9585F4',
				'via'    => 'api',
				'docs'   => 'https://app.mailjet.com/account/apikeys',
				'fields' => array(
					array( 'key' => 'api_key', 'label' => __( 'API key', 'terra-firma' ), 'type' => 'text' ),
					array( 'key' => 'secret', 'label' => __( 'Secret key', 'terra-firma' ), 'type' => 'password' ),
				),
			),
			'elasticemail' => array( 'name' => 'Elastic Email', 'short' => 'EE', 'color' => '#4A7CC4', 'via' => 'api', 'docs' => 'https://app.elasticemail.com/marketing/settings/new/manage-api', 'fields' => array( $key() ) ),
			'microsoft'    => array(
				'name'   => 'Microsoft 365',
				'short'  => 'M365',
				'color'  => '#0F6CBD',
				'via'    => 'api',
				'docs'   => 'https://entra.microsoft.com/#view/Microsoft_AAD_RegisteredApps/ApplicationsListBlade',
				'fields' => array(
					array( 'key' => 'tenant', 'label' => __( 'Directory (tenant) ID', 'terra-firma' ), 'type' => 'text' ),
					array( 'key' => 'client_id', 'label' => __( 'Application (client) ID', 'terra-firma' ), 'type' => 'text' ),
					array( 'key' => 'client_secret', 'label' => __( 'Client secret value', 'terra-firma' ), 'type' => 'password' ),
					array( 'key' => 'mailbox', 'label' => __( 'Send from mailbox', 'terra-firma' ), 'type' => 'email', 'placeholder' => 'noreply@yourcompany.com' ),
				),
				'note'   => __( 'Uses Microsoft Graph, not SMTP passwords (Microsoft is switching those off). In Entra ID: register an app, add the Mail.Send application permission, grant admin consent, and create a client secret.', 'terra-firma' ),
			),
			'gmail'        => array(
				'name'   => 'Gmail / Google Workspace',
				'short'  => 'G',
				'color'  => '#EA4335',
				'via'    => 'smtp',
				'docs'   => 'https://myaccount.google.com/apppasswords',
				'fields' => array(
					array( 'key' => 'user', 'label' => __( 'Gmail address', 'terra-firma' ), 'type' => 'email' ),
					array( 'key' => 'pass', 'label' => __( 'App password (16 letters)', 'terra-firma' ), 'type' => 'password' ),
				),
				'note'   => __( 'Needs 2-Step Verification on the Google account, then an App Password. Gmail sends at most ~500 emails a day (2,000 on Workspace).', 'terra-firma' ),
			),
			'zoho'         => array(
				'name'   => 'Zoho Mail',
				'short'  => 'Z',
				'color'  => '#E42527',
				'via'    => 'smtp',
				'docs'   => 'https://accounts.zoho.com/home#security/app_password',
				'fields' => array(
					array( 'key' => 'region', 'label' => __( 'Data center', 'terra-firma' ), 'type' => 'select', 'options' => array( 'com' => 'zoho.com (US)', 'eu' => 'zoho.eu', 'in' => 'zoho.in', 'com.au' => 'zoho.com.au', 'jp' => 'zoho.jp', 'ca' => 'zohocloud.ca', 'sa' => 'zoho.sa' ), 'default' => 'com' ),
					array( 'key' => 'user', 'label' => __( 'Zoho email address', 'terra-firma' ), 'type' => 'email' ),
					array( 'key' => 'pass', 'label' => __( 'App-specific password', 'terra-firma' ), 'type' => 'password' ),
				),
			),
			'sendlayer'    => array(
				'name'   => 'SendLayer (SMTP)',
				'short'  => 'SL',
				'color'  => '#3B37C9',
				'via'    => 'smtp',
				'docs'   => 'https://app.sendlayer.com/settings/smtp-credentials',
				'fields' => array(
					array( 'key' => 'user', 'label' => __( 'SMTP username', 'terra-firma' ), 'type' => 'text' ),
					array( 'key' => 'pass', 'label' => __( 'SMTP password', 'terra-firma' ), 'type' => 'password' ),
				),
			),
			'smtpcom'      => array(
				'name'   => 'SMTP.com',
				'short'  => 'SC',
				'color'  => '#1E9E6A',
				'via'    => 'smtp',
				'docs'   => 'https://my.smtp.com/settings/api',
				'fields' => array(
					array( 'key' => 'user', 'label' => __( 'Sender name / username', 'terra-firma' ), 'type' => 'text' ),
					array( 'key' => 'pass', 'label' => __( 'API key', 'terra-firma' ), 'type' => 'password' ),
				),
			),
			'smtp'         => array(
				'name'   => __( 'Other SMTP', 'terra-firma' ),
				'short'  => 'SMTP',
				'color'  => '#5B615D',
				'via'    => 'smtp',
				'fields' => array(
					array( 'key' => 'host', 'label' => __( 'SMTP host', 'terra-firma' ), 'type' => 'text', 'placeholder' => 'smtp.example.com' ),
					array( 'key' => 'port', 'label' => __( 'Port', 'terra-firma' ), 'type' => 'number', 'default' => 587 ),
					array( 'key' => 'secure', 'label' => __( 'Encryption', 'terra-firma' ), 'type' => 'select', 'options' => array( 'tls' => 'TLS / STARTTLS (587)', 'ssl' => 'SSL (465)', 'none' => __( 'None', 'terra-firma' ) ), 'default' => 'tls' ),
					array( 'key' => 'user', 'label' => __( 'Username (blank if none)', 'terra-firma' ), 'type' => 'text' ),
					array( 'key' => 'pass', 'label' => __( 'Password', 'terra-firma' ), 'type' => 'password' ),
				),
			),
		);
		return apply_filters( 'terra_firma_mail_providers', $p );
	}

	/**
	 * URL of a provider's logo, if one was added: a file named after the
	 * provider id (sendgrid.svg, mailgun.png…) in wp-content/terra-firma-logos/
	 * (survives plugin updates) or the plugin's assets/mailers/ folder.
	 * The terra_firma_mail_logo filter can supply one too.
	 */
	public static function logo( $id ) {
		static $cache = array();
		if ( ! array_key_exists( $id, $cache ) ) {
			$url = '';
			$dirs = array(
				array( WP_CONTENT_DIR . '/terra-firma-logos/', content_url( '/terra-firma-logos/' ) ),
				array( TF_DIR . 'assets/mailers/', TF_URL . 'assets/mailers/' ),
			);
			foreach ( $dirs as $d ) {
				foreach ( array( 'svg', 'png', 'webp', 'jpg' ) as $ext ) {
					if ( is_file( $d[0] . $id . '.' . $ext ) ) {
						$url = $d[1] . $id . '.' . $ext . '?v=' . filemtime( $d[0] . $id . '.' . $ext );
						break 2;
					}
				}
			}
			if ( '' === $url && false !== strpos( $id, '_' ) ) {
				$url = self::logo( strtok( $id, '_' ) ); // e.g. sendlayer_api shares the SendLayer logo.
			}
			$cache[ $id ] = (string) apply_filters( 'terra_firma_mail_logo', $url, $id );
		}
		return $cache[ $id ];
	}

	public static function name( $id ) {
		if ( 'wordpress' === $id ) {
			return __( 'WordPress (PHP mail)', 'terra-firma' );
		}
		$p = self::providers();
		return isset( $p[ $id ] ) ? $p[ $id ]['name'] : (string) $id;
	}

	/* ------------------------------------------------------------------ */
	/* Settings access                                                     */
	/* ------------------------------------------------------------------ */

	public static function primary() {
		$m = (string) TF_Settings::get_value( self::MOD, 'mailer', '' );
		return isset( self::providers()[ $m ] ) ? $m : '';
	}

	public static function backup() {
		$b = (string) TF_Settings::get_value( self::MOD, 'backup', '' );
		return ( isset( self::providers()[ $b ] ) && $b !== self::primary() ) ? $b : '';
	}

	/**
	 * A credential. wp-config.php constants win: TF_MAIL_{PROVIDER}_{KEY},
	 * e.g. TF_MAIL_SENDGRID_API_KEY (and TF_SMTP_PASSWORD for Other SMTP).
	 */
	public static function cred( $provider, $key ) {
		$const = 'TF_MAIL_' . strtoupper( $provider . '_' . $key );
		if ( defined( $const ) ) {
			return (string) constant( $const );
		}
		if ( 'smtp' === $provider && 'pass' === $key && defined( 'TF_SMTP_PASSWORD' ) ) {
			return (string) TF_SMTP_PASSWORD;
		}
		$all = (array) TF_Settings::get_value( self::MOD, 'creds', array() );
		if ( isset( $all[ $provider ][ $key ] ) && '' !== (string) $all[ $provider ][ $key ] ) {
			return (string) $all[ $provider ][ $key ];
		}
		foreach ( self::providers()[ $provider ]['fields'] ?? array() as $f ) {
			if ( $f['key'] === $key && isset( $f['default'] ) ) {
				return (string) $f['default'];
			}
		}
		return '';
	}

	/** Required credentials present? */
	public static function ready( $provider ) {
		foreach ( self::providers()[ $provider ]['fields'] ?? array() as $f ) {
			if ( in_array( $f['key'], array( 'stream', 'region', 'secure', 'port' ), true ) || ( 'smtp' === $provider && in_array( $f['key'], array( 'user', 'pass' ), true ) ) ) {
				continue;
			}
			if ( '' === self::cred( $provider, $f['key'] ) ) {
				return false;
			}
		}
		return true;
	}

	/* ------------------------------------------------------------------ */
	/* wp_mail takeover                                                    */
	/* ------------------------------------------------------------------ */

	public static function init() {
		add_filter( 'pre_wp_mail', array( __CLASS__, 'pre_wp_mail' ), 20, 2 );
	}

	public static function pre_wp_mail( $return, $atts ) {
		if ( null !== $return ) {
			return $return; // Another plugin already handled it.
		}
		$primary = self::primary();
		$backup  = self::backup();
		if ( '' === $primary || ( 'default' === $primary && '' === $backup ) ) {
			return null; // Let WordPress send it normally.
		}
		$msg = self::message( $atts );
		$res = self::send_via( $primary, $msg );
		$via = $primary;
		$err = '';
		TF_Mail_Status::sent( $primary, ! is_wp_error( $res ), is_wp_error( $res ) ? $res->get_error_message() : '' );
		if ( is_wp_error( $res ) ) {
			$err = $res->get_error_message();
			if ( $backup ) {
				$res2 = self::send_via( $backup, $msg );
				TF_Mail_Status::sent( $backup, ! is_wp_error( $res2 ), is_wp_error( $res2 ) ? $res2->get_error_message() : '' );
				if ( ! is_wp_error( $res2 ) ) {
					$via = $backup;
					$res = true;
					do_action( 'terra_firma_mail_failover', $primary, $backup, $err, $msg );
				} else {
					$err .= ' | ' . $res2->get_error_message();
				}
			}
		}
		$ok        = ! is_wp_error( $res );
		$mail_data = array( 'to' => $msg['to_raw'], 'subject' => $msg['subject'], 'message' => $msg['body'], 'headers' => $msg['headers_raw'], 'attachments' => $msg['attach_raw'] );
		self::log( $msg, $via, $ok, $ok ? ( $via !== $primary ? $err : '' ) : $err, $via !== $primary );
		if ( $ok ) {
			do_action( 'wp_mail_succeeded', $mail_data );
			return true;
		}
		$mail_data['phpmailer_exception_code'] = 0;
		do_action( 'wp_mail_failed', new WP_Error( 'wp_mail_failed', $err, $mail_data ) );
		return false;
	}

	/* ------------------------------------------------------------------ */
	/* Message                                                             */
	/* ------------------------------------------------------------------ */

	/** "Name <a@b.c>" or "a@b.c" → array( email, name ). */
	public static function addr( $s ) {
		$s = trim( (string) $s );
		if ( preg_match( '/^(.*)<\s*([^>]+)\s*>\s*$/', $s, $m ) ) {
			return array( 'email' => trim( $m[2] ), 'name' => trim( trim( $m[1] ), '"\' ' ) );
		}
		return array( 'email' => $s, 'name' => '' );
	}

	/** Comma-separated list (commas inside quotes kept) or array → addresses. */
	public static function addrs( $list ) {
		$parts = is_array( $list ) ? $list : preg_split( '/,(?=(?:[^"]*"[^"]*")*[^"]*$)/', (string) $list );
		$out   = array();
		foreach ( $parts as $p ) {
			$a = self::addr( $p );
			if ( is_email( $a['email'] ) ) {
				$out[] = $a;
			}
		}
		return $out;
	}

	/** Normalise wp_mail() arguments, applying the usual WordPress filters. */
	public static function message( $atts ) {
		$headers = $atts['headers'] ?? array();
		$lines   = is_array( $headers ) ? $headers : explode( "\n", str_replace( "\r\n", "\n", (string) $headers ) );
		$msg     = array(
			'to'          => self::addrs( $atts['to'] ?? '' ),
			'cc'          => array(),
			'bcc'         => array(),
			'reply_to'    => array(),
			'subject'     => (string) ( $atts['subject'] ?? '' ),
			'body'        => (string) ( $atts['message'] ?? '' ),
			'headers'     => array(),
			'attachments' => array(),
			'to_raw'      => $atts['to'] ?? '',
			'headers_raw' => $headers,
			'attach_raw'  => $atts['attachments'] ?? array(),
		);
		$from      = array( 'email' => '', 'name' => '' );
		$ctype     = '';
		$charset   = '';
		foreach ( $lines as $line ) {
			if ( false === strpos( (string) $line, ':' ) ) {
				continue;
			}
			list( $k, $v ) = array_map( 'trim', explode( ':', (string) $line, 2 ) );
			switch ( strtolower( $k ) ) {
				case 'from':
					$from = self::addr( $v );
					break;
				case 'content-type':
					$bits  = explode( ';', $v );
					$ctype = trim( $bits[0] );
					foreach ( $bits as $b ) {
						if ( preg_match( '/charset\s*=\s*"?([\w-]+)"?/i', $b, $m ) ) {
							$charset = $m[1];
						}
					}
					break;
				case 'cc':
					$msg['cc'] = array_merge( $msg['cc'], self::addrs( $v ) );
					break;
				case 'bcc':
					$msg['bcc'] = array_merge( $msg['bcc'], self::addrs( $v ) );
					break;
				case 'reply-to':
					$msg['reply_to'] = array_merge( $msg['reply_to'], self::addrs( $v ) );
					break;
				default:
					if ( preg_match( '/^[\w-]+$/', $k ) && ! in_array( strtolower( $k ), array( 'mime-version', 'content-transfer-encoding', 'to', 'subject', 'date' ), true ) ) {
						$msg['headers'][ $k ] = $v;
					}
			}
		}
		if ( '' === $from['email'] ) {
			$host          = strtolower( (string) wp_parse_url( network_home_url(), PHP_URL_HOST ) );
			$from['email'] = 'wordpress@' . preg_replace( '/^www\./', '', $host );
		}
		$msg['from_email']   = (string) apply_filters( 'wp_mail_from', $from['email'] );
		$msg['from_name']    = (string) apply_filters( 'wp_mail_from_name', '' !== $from['name'] ? $from['name'] : 'WordPress' );
		$msg['content_type'] = (string) apply_filters( 'wp_mail_content_type', $ctype ? $ctype : 'text/plain' );
		$msg['charset']      = (string) apply_filters( 'wp_mail_charset', $charset ? $charset : get_bloginfo( 'charset' ) );
		$msg['html']         = 'text/html' === strtolower( $msg['content_type'] );
		$atts_list           = $atts['attachments'] ?? array();
		$atts_list           = is_array( $atts_list ) ? $atts_list : explode( "\n", str_replace( "\r\n", "\n", (string) $atts_list ) );
		foreach ( $atts_list as $name => $path ) {
			$path = trim( (string) $path );
			if ( '' === $path || ! is_file( $path ) || ! is_readable( $path ) ) {
				continue;
			}
			$type                  = wp_check_filetype( $path );
			$msg['attachments'][] = array( 'path' => $path, 'name' => is_string( $name ) ? $name : basename( $path ), 'mime' => $type['type'] ? $type['type'] : 'application/octet-stream' );
		}
		$msg['text'] = $msg['html'] ? trim( html_entity_decode( wp_strip_all_tags( preg_replace( array( '#<br\s*/?>#i', '#</p>#i', '#<(style|script)[^>]*>.*?</\1>#is' ), array( "\n", "\n\n", '' ), $msg['body'] ) ), ENT_QUOTES, 'UTF-8' ) ) : $msg['body'];
		return $msg;
	}

	private static function fmt( $a ) {
		return '' !== $a['name'] ? sprintf( '"%s" <%s>', str_replace( '"', '', $a['name'] ), $a['email'] ) : $a['email'];
	}

	/* ------------------------------------------------------------------ */
	/* Sending                                                             */
	/* ------------------------------------------------------------------ */

	/** @return true|WP_Error */
	public static function send_via( $provider, $msg ) {
		$p = self::providers()[ $provider ] ?? null;
		if ( ! $p ) {
			return new WP_Error( 'tf_mail', 'Unknown mailer.' );
		}
		if ( ! $msg['to'] ) {
			return new WP_Error( 'tf_mail', __( 'No valid recipient.', 'terra-firma' ) );
		}
		if ( ! self::ready( $provider ) ) {
			/* translators: %s: provider */
			return new WP_Error( 'tf_mail', sprintf( __( '%s is missing its credentials.', 'terra-firma' ), $p['name'] ) );
		}
		$custom = apply_filters( 'terra_firma_mail_send_' . $provider, null, $msg );
		if ( null !== $custom ) {
			return $custom;
		}
		if ( 'api' === $p['via'] ) {
			$fn = 'api_' . $provider;
			return method_exists( __CLASS__, $fn ) ? self::$fn( $msg ) : new WP_Error( 'tf_mail', 'No sender for ' . $provider );
		}
		return self::phpmailer( $provider, $msg );
	}

	/** SMTP host settings for SMTP-based providers. */
	public static function smtp_settings( $provider ) {
		switch ( $provider ) {
			case 'amazonses':
				return array( 'host' => 'email-smtp.' . self::cred( $provider, 'region' ) . '.amazonaws.com', 'port' => 587, 'secure' => 'tls' );
			case 'gmail':
				return array( 'host' => 'smtp.gmail.com', 'port' => 587, 'secure' => 'tls' );
			case 'zoho':
				$r = self::cred( $provider, 'region' );
				return array( 'host' => 'ca' === $r ? 'smtp.zohocloud.ca' : 'smtp.zoho.' . $r, 'port' => 465, 'secure' => 'ssl' );
			case 'sendlayer':
				return array( 'host' => 'smtp.sendlayer.net', 'port' => 587, 'secure' => 'tls' );
			case 'smtpcom':
				return array( 'host' => 'send.smtp.com', 'port' => 587, 'secure' => 'tls' );
			case 'smtp':
				return array( 'host' => self::cred( $provider, 'host' ), 'port' => (int) self::cred( $provider, 'port' ), 'secure' => self::cred( $provider, 'secure' ) );
		}
		return array();
	}

	/** Send with PHPMailer: SMTP providers and the PHP mail() fallback. */
	private static function phpmailer( $provider, $msg ) {
		if ( ! class_exists( 'PHPMailer\\PHPMailer\\PHPMailer' ) ) {
			require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
			require_once ABSPATH . WPINC . '/PHPMailer/SMTP.php';
			require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';
		}
		$m = new PHPMailer\PHPMailer\PHPMailer( true );
		// phpcs:disable WordPress.NamingConventions.ValidVariableName
		try {
			$m->CharSet = $msg['charset'];
			$m->setFrom( $msg['from_email'], $msg['from_name'], false );
			foreach ( $msg['to'] as $a ) {
				$m->addAddress( $a['email'], $a['name'] );
			}
			foreach ( $msg['cc'] as $a ) {
				$m->addCC( $a['email'], $a['name'] );
			}
			foreach ( $msg['bcc'] as $a ) {
				$m->addBCC( $a['email'], $a['name'] );
			}
			foreach ( $msg['reply_to'] as $a ) {
				$m->addReplyTo( $a['email'], $a['name'] );
			}
			foreach ( $msg['headers'] as $k => $v ) {
				$m->addCustomHeader( $k, $v );
			}
			foreach ( $msg['attachments'] as $a ) {
				$m->addAttachment( $a['path'], $a['name'] );
			}
			$m->Subject = $msg['subject'];
			$m->Body    = $msg['body'];
			$m->isHTML( $msg['html'] );
			if ( $msg['html'] ) {
				$m->AltBody = $msg['text'];
			}
			$m->ContentType = $msg['content_type'];
			// Let other plugins add DKIM etc., then apply our transport so it wins.
			do_action_ref_array( 'phpmailer_init', array( &$m ) );
			if ( 'default' === $provider ) {
				$m->isMail();
			} else {
				$s = self::smtp_settings( $provider );
				$m->isSMTP();
				$m->Host        = $s['host'];
				$m->Port        = (int) $s['port'];
				$m->SMTPSecure  = 'none' === $s['secure'] ? '' : $s['secure'];
				$m->SMTPAutoTLS = 'none' !== $s['secure'];
				$m->Timeout     = 15;
				$user           = self::cred( $provider, 'user' );
				$m->SMTPAuth    = '' !== $user;
				if ( $m->SMTPAuth ) {
					$m->Username = $user;
					$m->Password = self::cred( $provider, 'pass' );
				}
			}
			$m->send();
			return true;
		} catch ( Throwable $e ) {
			return new WP_Error( 'tf_mail', self::name( $provider ) . ': ' . $e->getMessage() );
		}
		// phpcs:enable
	}

	/** POST helper; returns array( code, decoded body, raw ) or WP_Error. */
	private static function http( $url, $headers, $body, $json = true ) {
		$res = wp_remote_post(
			$url,
			array(
				'timeout' => 20,
				'headers' => $headers + ( $json ? array( 'Content-Type' => 'application/json' ) : array() ),
				'body'    => $json ? wp_json_encode( $body ) : $body,
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$raw = (string) wp_remote_retrieve_body( $res );
		return array( (int) wp_remote_retrieve_response_code( $res ), json_decode( $raw, true ), $raw );
	}

	private static function fail( $provider, $r, $msg_path = null ) {
		if ( is_wp_error( $r ) ) {
			return new WP_Error( 'tf_mail', self::name( $provider ) . ': ' . $r->get_error_message() );
		}
		$detail = '';
		if ( is_array( $r[1] ) ) {
			foreach ( (array) $msg_path as $path ) {
				$v = $r[1];
				foreach ( explode( '.', $path ) as $k ) {
					$v = is_array( $v ) && isset( $v[ $k ] ) ? $v[ $k ] : null;
				}
				if ( is_scalar( $v ) && '' !== (string) $v ) {
					$detail = (string) $v;
					break;
				}
			}
		}
		if ( '' === $detail ) {
			$detail = substr( wp_strip_all_tags( $r[2] ), 0, 200 );
		}
		return new WP_Error( 'tf_mail', sprintf( '%s (%d): %s', self::name( $provider ), $r[0], $detail ) );
	}

	private static function b64( $a ) {
		return base64_encode( (string) file_get_contents( $a['path'] ) ); // phpcs:ignore
	}

	private static function api_sendgrid( $msg ) {
		$list = function ( $as ) {
			return array_map( function ( $a ) { return array_filter( array( 'email' => $a['email'], 'name' => $a['name'] ) ); }, $as );
		};
		$p    = array_filter( array( 'to' => $list( $msg['to'] ), 'cc' => $list( $msg['cc'] ), 'bcc' => $list( $msg['bcc'] ) ) );
		$body = array(
			'personalizations' => array( $p ),
			'from'             => array_filter( array( 'email' => $msg['from_email'], 'name' => $msg['from_name'] ) ),
			'subject'          => $msg['subject'],
			'content'          => $msg['html'] ? array( array( 'type' => 'text/plain', 'value' => $msg['text'] ? $msg['text'] : ' ' ), array( 'type' => 'text/html', 'value' => $msg['body'] ) ) : array( array( 'type' => 'text/plain', 'value' => $msg['body'] ) ),
		);
		if ( $msg['reply_to'] ) {
			$body['reply_to'] = array_filter( array( 'email' => $msg['reply_to'][0]['email'], 'name' => $msg['reply_to'][0]['name'] ) );
		}
		if ( $msg['headers'] ) {
			$body['headers'] = $msg['headers'];
		}
		foreach ( $msg['attachments'] as $a ) {
			$body['attachments'][] = array( 'content' => self::b64( $a ), 'filename' => $a['name'], 'type' => $a['mime'], 'disposition' => 'attachment' );
		}
		$r = self::http( 'https://api.sendgrid.com/v3/mail/send', array( 'Authorization' => 'Bearer ' . self::cred( 'sendgrid', 'api_key' ) ), $body );
		return ! is_wp_error( $r ) && $r[0] >= 200 && $r[0] < 300 ? true : self::fail( 'sendgrid', $r, array( 'errors.0.message' ) );
	}

	private static function api_mailgun( $msg ) {
		$fields = array( array( 'from', self::fmt( array( 'email' => $msg['from_email'], 'name' => $msg['from_name'] ) ) ), array( 'subject', $msg['subject'] ) );
		foreach ( array( 'to', 'cc', 'bcc' ) as $k ) {
			if ( $msg[ $k ] ) {
				$fields[] = array( $k, implode( ',', array_map( array( __CLASS__, 'fmt' ), $msg[ $k ] ) ) );
			}
		}
		$fields[] = array( 'text', $msg['text'] );
		if ( $msg['html'] ) {
			$fields[] = array( 'html', $msg['body'] );
		}
		if ( $msg['reply_to'] ) {
			$fields[] = array( 'h:Reply-To', implode( ',', array_map( array( __CLASS__, 'fmt' ), $msg['reply_to'] ) ) );
		}
		foreach ( $msg['headers'] as $k => $v ) {
			$fields[] = array( 'h:' . $k, $v );
		}
		$boundary = 'tf' . md5( uniqid( '', true ) );
		$body     = '';
		foreach ( $fields as $f ) {
			$body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"{$f[0]}\"\r\n\r\n{$f[1]}\r\n";
		}
		foreach ( $msg['attachments'] as $a ) {
			$body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"attachment\"; filename=\"" . str_replace( '"', '', $a['name'] ) . "\"\r\nContent-Type: {$a['mime']}\r\n\r\n" . file_get_contents( $a['path'] ) . "\r\n"; // phpcs:ignore
		}
		$body  .= "--{$boundary}--\r\n";
		$base   = 'eu' === self::cred( 'mailgun', 'region' ) ? 'https://api.eu.mailgun.net' : 'https://api.mailgun.net';
		$r      = self::http( $base . '/v3/' . rawurlencode( self::cred( 'mailgun', 'domain' ) ) . '/messages', array( 'Authorization' => 'Basic ' . base64_encode( 'api:' . self::cred( 'mailgun', 'api_key' ) ), 'Content-Type' => 'multipart/form-data; boundary=' . $boundary ), $body, false );
		return ! is_wp_error( $r ) && 200 === $r[0] ? true : self::fail( 'mailgun', $r, array( 'message' ) );
	}

	private static function api_brevo( $msg ) {
		$list = function ( $as ) {
			return array_map( function ( $a ) { return array_filter( array( 'email' => $a['email'], 'name' => $a['name'] ) ); }, $as );
		};
		$body = array_filter(
			array(
				'sender'      => array_filter( array( 'email' => $msg['from_email'], 'name' => $msg['from_name'] ) ),
				'to'          => $list( $msg['to'] ),
				'cc'          => $list( $msg['cc'] ),
				'bcc'         => $list( $msg['bcc'] ),
				'replyTo'     => $msg['reply_to'] ? array_filter( array( 'email' => $msg['reply_to'][0]['email'], 'name' => $msg['reply_to'][0]['name'] ) ) : null,
				'subject'     => $msg['subject'],
				'htmlContent' => $msg['html'] ? $msg['body'] : null,
				'textContent' => $msg['text'],
				'headers'     => $msg['headers'] ? $msg['headers'] : null,
				'attachment'  => array_map( function ( $a ) { return array( 'content' => self::b64( $a ), 'name' => $a['name'] ); }, $msg['attachments'] ),
			)
		);
		$r = self::http( 'https://api.brevo.com/v3/smtp/email', array( 'api-key' => self::cred( 'brevo', 'api_key' ), 'Accept' => 'application/json' ), $body );
		return ! is_wp_error( $r ) && $r[0] >= 200 && $r[0] < 300 ? true : self::fail( 'brevo', $r, array( 'message' ) );
	}

	private static function api_postmark( $msg ) {
		$join = function ( $as ) {
			return implode( ',', array_map( array( __CLASS__, 'fmt' ), $as ) );
		};
		$body = array_filter(
			array(
				'From'          => self::fmt( array( 'email' => $msg['from_email'], 'name' => $msg['from_name'] ) ),
				'To'            => $join( $msg['to'] ),
				'Cc'            => $join( $msg['cc'] ),
				'Bcc'           => $join( $msg['bcc'] ),
				'ReplyTo'       => $join( $msg['reply_to'] ),
				'Subject'       => $msg['subject'],
				'HtmlBody'      => $msg['html'] ? $msg['body'] : '',
				'TextBody'      => $msg['text'],
				'MessageStream' => self::cred( 'postmark', 'stream' ),
				'Headers'       => array_map( function ( $k, $v ) { return array( 'Name' => $k, 'Value' => $v ); }, array_keys( $msg['headers'] ), $msg['headers'] ),
				'Attachments'   => array_map( function ( $a ) { return array( 'Name' => $a['name'], 'Content' => self::b64( $a ), 'ContentType' => $a['mime'] ); }, $msg['attachments'] ),
			)
		);
		$r = self::http( 'https://api.postmarkapp.com/email', array( 'X-Postmark-Server-Token' => self::cred( 'postmark', 'api_key' ), 'Accept' => 'application/json' ), $body );
		return ! is_wp_error( $r ) && 200 === $r[0] && 0 === (int) ( $r[1]['ErrorCode'] ?? 0 ) ? true : self::fail( 'postmark', $r, array( 'Message' ) );
	}

	private static function api_resend( $msg ) {
		$list = function ( $as ) {
			return array_map( array( __CLASS__, 'fmt' ), $as );
		};
		$body = array_filter(
			array(
				'from'        => self::fmt( array( 'email' => $msg['from_email'], 'name' => $msg['from_name'] ) ),
				'to'          => $list( $msg['to'] ),
				'cc'          => $list( $msg['cc'] ),
				'bcc'         => $list( $msg['bcc'] ),
				'reply_to'    => $list( $msg['reply_to'] ),
				'subject'     => $msg['subject'],
				'html'        => $msg['html'] ? $msg['body'] : null,
				'text'        => $msg['text'],
				'headers'     => $msg['headers'] ? $msg['headers'] : null,
				'attachments' => array_map( function ( $a ) { return array( 'filename' => $a['name'], 'content' => self::b64( $a ) ); }, $msg['attachments'] ),
			)
		);
		$r = self::http( 'https://api.resend.com/emails', array( 'Authorization' => 'Bearer ' . self::cred( 'resend', 'api_key' ) ), $body );
		return ! is_wp_error( $r ) && $r[0] >= 200 && $r[0] < 300 ? true : self::fail( 'resend', $r, array( 'message' ) );
	}

	private static function api_sendlayer_api( $msg ) {
		$list = function ( $as ) {
			return array_map( function ( $a ) { return array_filter( array( 'name' => (string) $a['name'], 'email' => $a['email'] ) ); }, $as );
		};
		// SendLayer accepts custom X- headers only.
		$headers = array();
		foreach ( $msg['headers'] as $k => $v ) {
			if ( 0 === stripos( (string) $k, 'X-' ) ) {
				$headers[ $k ] = (string) $v;
			}
		}
		$cid  = 0;
		$body = array_filter(
			array(
				'From'         => array_filter( array( 'name' => (string) $msg['from_name'], 'email' => $msg['from_email'] ) ),
				'To'           => $list( $msg['to'] ),
				'CC'           => $list( $msg['cc'] ),
				'BCC'          => $list( $msg['bcc'] ),
				'ReplyTo'      => $list( $msg['reply_to'] ),
				'Subject'      => $msg['subject'],
				'ContentType'  => $msg['html'] ? 'HTML' : 'Text',
				'HTMLContent'  => $msg['html'] ? $msg['body'] : null,
				'PlainContent' => (string) $msg['text'],
				'Headers'      => $headers ? $headers : null,
				'Attachments'  => array_map(
					function ( $a ) use ( &$cid ) {
						return array( 'Content' => self::b64( $a ), 'Type' => $a['mime'], 'Filename' => $a['name'], 'Disposition' => 'attachment', 'ContentId' => ++$cid );
					},
					$msg['attachments']
				),
			)
		);
		$r = self::http( 'https://console.sendlayer.com/api/v1/email', array( 'Authorization' => 'Bearer ' . self::cred( 'sendlayer_api', 'api_key' ), 'Accept' => 'application/json' ), $body );
		return ! is_wp_error( $r ) && $r[0] >= 200 && $r[0] < 300 ? true : self::fail( 'sendlayer_api', $r, array( 'Errors.0.Message', 'errors.0.message', 'Message', 'message', 'Error', 'error' ) );
	}

	private static function api_sparkpost( $msg ) {
		$header_to  = implode( ',', array_map( array( __CLASS__, 'fmt' ), $msg['to'] ) );
		$recipients = array();
		foreach ( $msg['to'] as $a ) {
			$recipients[] = array( 'address' => array_filter( array( 'email' => $a['email'], 'name' => $a['name'] ) ) );
		}
		foreach ( array_merge( $msg['cc'], $msg['bcc'] ) as $a ) {
			$recipients[] = array( 'address' => array( 'email' => $a['email'], 'header_to' => $header_to ) );
		}
		$headers = $msg['headers'];
		if ( $msg['cc'] ) {
			$headers['CC'] = implode( ',', array_map( array( __CLASS__, 'fmt' ), $msg['cc'] ) );
		}
		$content = array_filter(
			array(
				'from'        => array_filter( array( 'email' => $msg['from_email'], 'name' => $msg['from_name'] ) ),
				'subject'     => $msg['subject'],
				'html'        => $msg['html'] ? $msg['body'] : null,
				'text'        => $msg['text'],
				'reply_to'    => $msg['reply_to'] ? self::fmt( $msg['reply_to'][0] ) : null,
				'headers'     => $headers ? $headers : null,
				'attachments' => array_map( function ( $a ) { return array( 'name' => $a['name'], 'type' => $a['mime'], 'data' => self::b64( $a ) ); }, $msg['attachments'] ),
			)
		);
		$base = 'eu' === self::cred( 'sparkpost', 'region' ) ? 'https://api.eu.sparkpost.com' : 'https://api.sparkpost.com';
		$r    = self::http( $base . '/api/v1/transmissions', array( 'Authorization' => self::cred( 'sparkpost', 'api_key' ) ), array( 'content' => $content, 'recipients' => $recipients ) );
		return ! is_wp_error( $r ) && 200 === $r[0] ? true : self::fail( 'sparkpost', $r, array( 'errors.0.message', 'errors.0.description' ) );
	}

	private static function api_smtp2go( $msg ) {
		$list = function ( $as ) {
			return array_map( array( __CLASS__, 'fmt' ), $as );
		};
		$custom = array();
		foreach ( $msg['headers'] as $k => $v ) {
			$custom[] = array( 'header' => $k, 'value' => $v );
		}
		if ( $msg['reply_to'] ) {
			$custom[] = array( 'header' => 'Reply-To', 'value' => implode( ',', $list( $msg['reply_to'] ) ) );
		}
		$body = array_filter(
			array(
				'sender'         => self::fmt( array( 'email' => $msg['from_email'], 'name' => $msg['from_name'] ) ),
				'to'             => $list( $msg['to'] ),
				'cc'             => $list( $msg['cc'] ),
				'bcc'            => $list( $msg['bcc'] ),
				'subject'        => $msg['subject'],
				'html_body'      => $msg['html'] ? $msg['body'] : null,
				'text_body'      => $msg['text'],
				'custom_headers' => $custom,
				'attachments'    => array_map( function ( $a ) { return array( 'filename' => $a['name'], 'fileblob' => self::b64( $a ), 'mimetype' => $a['mime'] ); }, $msg['attachments'] ),
			)
		);
		$r = self::http( 'https://api.smtp2go.com/v3/email/send', array( 'X-Smtp2go-Api-Key' => self::cred( 'smtp2go', 'api_key' ), 'Accept' => 'application/json' ), $body );
		return ! is_wp_error( $r ) && 200 === $r[0] && ! empty( $r[1]['data']['succeeded'] ) ? true : self::fail( 'smtp2go', $r, array( 'data.error', 'data.failures.0' ) );
	}

	private static function api_mailjet( $msg ) {
		$list = function ( $as ) {
			return array_map( function ( $a ) { return array_filter( array( 'Email' => $a['email'], 'Name' => $a['name'] ) ); }, $as );
		};
		$m = array_filter(
			array(
				'From'        => array_filter( array( 'Email' => $msg['from_email'], 'Name' => $msg['from_name'] ) ),
				'To'          => $list( $msg['to'] ),
				'Cc'          => $list( $msg['cc'] ),
				'Bcc'         => $list( $msg['bcc'] ),
				'ReplyTo'     => $msg['reply_to'] ? array_filter( array( 'Email' => $msg['reply_to'][0]['email'], 'Name' => $msg['reply_to'][0]['name'] ) ) : null,
				'Subject'     => $msg['subject'],
				'TextPart'    => $msg['text'],
				'HTMLPart'    => $msg['html'] ? $msg['body'] : null,
				'Headers'     => $msg['headers'] ? $msg['headers'] : null,
				'Attachments' => array_map( function ( $a ) { return array( 'ContentType' => $a['mime'], 'Filename' => $a['name'], 'Base64Content' => self::b64( $a ) ); }, $msg['attachments'] ),
			)
		);
		$r = self::http( 'https://api.mailjet.com/v3.1/send', array( 'Authorization' => 'Basic ' . base64_encode( self::cred( 'mailjet', 'api_key' ) . ':' . self::cred( 'mailjet', 'secret' ) ) ), array( 'Messages' => array( $m ) ) );
		return ! is_wp_error( $r ) && 200 === $r[0] && 'success' === ( $r[1]['Messages'][0]['Status'] ?? '' ) ? true : self::fail( 'mailjet', $r, array( 'Messages.0.Errors.0.ErrorMessage', 'ErrorMessage' ) );
	}

	private static function api_elasticemail( $msg ) {
		$list = function ( $as ) {
			return array_map( array( __CLASS__, 'fmt' ), $as );
		};
		$bodies = array( array( 'ContentType' => 'PlainText', 'Content' => $msg['text'], 'Charset' => $msg['charset'] ) );
		if ( $msg['html'] ) {
			array_unshift( $bodies, array( 'ContentType' => 'HTML', 'Content' => $msg['body'], 'Charset' => $msg['charset'] ) );
		}
		$content = array_filter(
			array(
				'From'        => self::fmt( array( 'email' => $msg['from_email'], 'name' => $msg['from_name'] ) ),
				'ReplyTo'     => $msg['reply_to'] ? self::fmt( $msg['reply_to'][0] ) : null,
				'Subject'     => $msg['subject'],
				'Body'        => $bodies,
				'Headers'     => $msg['headers'] ? $msg['headers'] : null,
				'Attachments' => array_map( function ( $a ) { return array( 'BinaryContent' => self::b64( $a ), 'Name' => $a['name'], 'ContentType' => $a['mime'] ); }, $msg['attachments'] ),
			)
		);
		$body = array( 'Recipients' => array_filter( array( 'To' => $list( $msg['to'] ), 'CC' => $list( $msg['cc'] ), 'BCC' => $list( $msg['bcc'] ) ) ), 'Content' => $content );
		$r    = self::http( 'https://api.elasticemail.com/v4/emails/transactional', array( 'X-ElasticEmail-ApiKey' => self::cred( 'elasticemail', 'api_key' ) ), $body );
		return ! is_wp_error( $r ) && $r[0] >= 200 && $r[0] < 300 ? true : self::fail( 'elasticemail', $r, array( 'Error', 'message' ) );
	}

	/** Microsoft 365 through Microsoft Graph (app-only OAuth, no user passwords). */
	private static function api_microsoft( $msg ) {
		$tenant = self::cred( 'microsoft', 'tenant' );
		$cache  = 'tf_ms_token_' . md5( $tenant . self::cred( 'microsoft', 'client_id' ) );
		$token  = get_transient( $cache );
		if ( ! $token ) {
			$t = wp_remote_post(
				'https://login.microsoftonline.com/' . rawurlencode( $tenant ) . '/oauth2/v2.0/token',
				array(
					'timeout' => 15,
					'body'    => array( 'client_id' => self::cred( 'microsoft', 'client_id' ), 'client_secret' => self::cred( 'microsoft', 'client_secret' ), 'scope' => 'https://graph.microsoft.com/.default', 'grant_type' => 'client_credentials' ),
				)
			);
			$d = is_wp_error( $t ) ? array() : (array) json_decode( (string) wp_remote_retrieve_body( $t ), true );
			if ( empty( $d['access_token'] ) ) {
				return new WP_Error( 'tf_mail', 'Microsoft 365: ' . ( is_wp_error( $t ) ? $t->get_error_message() : (string) ( $d['error_description'] ?? __( 'Could not sign in. Check the tenant ID, client ID and secret.', 'terra-firma' ) ) ) );
			}
			$token = $d['access_token'];
			set_transient( $cache, $token, max( 60, (int) ( $d['expires_in'] ?? 3600 ) - 120 ) );
		}
		$list    = function ( $as ) {
			return array_map( function ( $a ) { return array( 'emailAddress' => array_filter( array( 'address' => $a['email'], 'name' => $a['name'] ) ) ); }, $as );
		};
		$mailbox = self::cred( 'microsoft', 'mailbox' );
		$message = array_filter(
			array(
				'subject'       => $msg['subject'],
				'body'          => array( 'contentType' => $msg['html'] ? 'HTML' : 'Text', 'content' => $msg['body'] ),
				'from'          => array( 'emailAddress' => array_filter( array( 'address' => $mailbox, 'name' => $msg['from_name'] ) ) ),
				'toRecipients'  => $list( $msg['to'] ),
				'ccRecipients'  => $list( $msg['cc'] ),
				'bccRecipients' => $list( $msg['bcc'] ),
				'replyTo'       => $msg['reply_to'] ? $list( $msg['reply_to'] ) : ( strcasecmp( $msg['from_email'], $mailbox ) ? $list( array( array( 'email' => $msg['from_email'], 'name' => $msg['from_name'] ) ) ) : array() ),
				'attachments'   => array_map( function ( $a ) { return array( '@odata.type' => '#microsoft.graph.fileAttachment', 'name' => $a['name'], 'contentType' => $a['mime'], 'contentBytes' => self::b64( $a ) ); }, $msg['attachments'] ),
			)
		);
		$r = self::http( 'https://graph.microsoft.com/v1.0/users/' . rawurlencode( $mailbox ) . '/sendMail', array( 'Authorization' => 'Bearer ' . $token ), array( 'message' => $message, 'saveToSentItems' => false ) );
		if ( ! is_wp_error( $r ) && 401 === $r[0] ) {
			delete_transient( $cache );
		}
		return ! is_wp_error( $r ) && 202 === $r[0] ? true : self::fail( 'microsoft', $r, array( 'error.message' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Log                                                                 */
	/* ------------------------------------------------------------------ */

	private static function log( $msg, $via, $ok, $error, $failover ) {
		TF_Mail_Log::add_from_message( $msg, $via, $ok, $error, $failover );
	}

	/** Newest log rows in the old array shape (module card). */
	public static function read_log( $n = 8 ) {
		$res = TF_Mail_Log::query( array( 'per_page' => $n ) );
		return array_map(
			function ( $r ) {
				return array( 't' => strtotime( $r['created'] . ' UTC' ), 'to' => $r['to_email'], 'subject' => $r['subject'], 'via' => $r['via'], 'ok' => 'sent' === $r['status'], 'error' => $r['error'], 'failover' => (bool) $r['failover'] );
			},
			$res['items']
		);
	}

	/* ------------------------------------------------------------------ */
	/* Connection check (nothing is sent)                                  */
	/* ------------------------------------------------------------------ */

	/**
	 * Sign in to the mail service without sending anything.
	 *
	 * @return array( 'status' => ok|warn|fail, 'message' => string, 'hint' => string, 'ms' => int )
	 */
	public static function check_connection( $provider ) {
		$res = self::check_connection_raw( $provider );
		if ( class_exists( 'TF_Mail_Status' ) ) {
			TF_Mail_Status::checked( $provider, $res ); // Feeds the status indicator.
		}
		return $res;
	}

	private static function check_connection_raw( $provider ) {
		$start = microtime( true );
		$p     = self::providers()[ $provider ] ?? null;
		$out   = function ( $status, $message, $hint = '' ) use ( $start ) {
			return array( 'status' => $status, 'message' => $message, 'hint' => $hint, 'ms' => (int) round( ( microtime( true ) - $start ) * 1000 ) );
		};
		if ( ! $p ) {
			return $out( 'fail', __( 'No mailer chosen.', 'terra-firma' ), __( 'Pick a mailer in the Email Delivery settings and save.', 'terra-firma' ) );
		}
		if ( ! self::ready( $provider ) ) {
			/* translators: %s: provider */
			return $out( 'fail', sprintf( __( '%s is missing its credentials.', 'terra-firma' ), $p['name'] ), __( 'Fill in every field for this mailer and save.', 'terra-firma' ) );
		}
		if ( 'default' === $provider ) {
			return function_exists( 'mail' )
				? $out( 'warn', __( 'PHP mail is available on this server.', 'terra-firma' ), __( 'It can’t be checked without sending, and it often lands in spam. Send a test email to be sure.', 'terra-firma' ) )
				: $out( 'fail', __( 'This server has PHP mail switched off.', 'terra-firma' ), __( 'Choose a mail service instead.', 'terra-firma' ) );
		}
		if ( 'smtp' === $p['via'] ) {
			return self::check_smtp( $provider, $out );
		}
		$key = self::cred( $provider, 'api_key' );
		$get = function ( $url, $headers, $method = 'GET', $body = null ) {
			return wp_remote_request( $url, array( 'method' => $method, 'timeout' => 15, 'headers' => $headers + array( 'Accept' => 'application/json' ), 'body' => null === $body ? null : wp_json_encode( $body ) ) );
		};
		switch ( $provider ) {
			case 'sendgrid':
				$r = $get( 'https://api.sendgrid.com/v3/scopes', array( 'Authorization' => 'Bearer ' . $key ) );
				break;
			case 'mailgun':
				$base = 'eu' === self::cred( 'mailgun', 'region' ) ? 'https://api.eu.mailgun.net' : 'https://api.mailgun.net';
				$r    = $get( $base . '/v3/domains/' . rawurlencode( self::cred( 'mailgun', 'domain' ) ), array( 'Authorization' => 'Basic ' . base64_encode( 'api:' . $key ) ) );
				break;
			case 'brevo':
				$r = $get( 'https://api.brevo.com/v3/account', array( 'api-key' => $key ) );
				break;
			case 'postmark':
				$r = $get( 'https://api.postmarkapp.com/server', array( 'X-Postmark-Server-Token' => $key ) );
				break;
			case 'resend':
				$r = $get( 'https://api.resend.com/domains', array( 'Authorization' => 'Bearer ' . $key ) );
				break;
			case 'sendlayer_api':
				$r = $get( 'https://console.sendlayer.com/api/v1/events?StartFrom=0&RetrieveCount=1', array( 'Authorization' => 'Bearer ' . $key ) );
				break;
			case 'sparkpost':
				$base = 'eu' === self::cred( 'sparkpost', 'region' ) ? 'https://api.eu.sparkpost.com' : 'https://api.sparkpost.com';
				$r    = $get( $base . '/api/v1/account', array( 'Authorization' => $key ) );
				break;
			case 'smtp2go':
				$r = $get( 'https://api.smtp2go.com/v3/stats/email_summary', array( 'X-Smtp2go-Api-Key' => $key, 'Content-Type' => 'application/json' ), 'POST', new stdClass() );
				break;
			case 'mailjet':
				$r = $get( 'https://api.mailjet.com/v3/REST/user', array( 'Authorization' => 'Basic ' . base64_encode( $key . ':' . self::cred( 'mailjet', 'secret' ) ) ) );
				break;
			case 'elasticemail':
				$r = $get( 'https://api.elasticemail.com/v4/domains', array( 'X-ElasticEmail-ApiKey' => $key ) );
				break;
			case 'microsoft':
				$t = wp_remote_post(
					'https://login.microsoftonline.com/' . rawurlencode( self::cred( 'microsoft', 'tenant' ) ) . '/oauth2/v2.0/token',
					array(
						'timeout' => 15,
						'body'    => array( 'client_id' => self::cred( 'microsoft', 'client_id' ), 'client_secret' => self::cred( 'microsoft', 'client_secret' ), 'scope' => 'https://graph.microsoft.com/.default', 'grant_type' => 'client_credentials' ),
					)
				);
				if ( is_wp_error( $t ) ) {
					return $out( 'fail', 'Microsoft 365: ' . $t->get_error_message(), __( 'Your server couldn’t reach Microsoft. Ask your host whether outgoing connections are blocked.', 'terra-firma' ) );
				}
				$d = (array) json_decode( (string) wp_remote_retrieve_body( $t ), true );
				if ( empty( $d['access_token'] ) ) {
					return $out( 'fail', 'Microsoft 365: ' . (string) ( $d['error_description'] ?? __( 'sign-in refused', 'terra-firma' ) ), __( 'Check the tenant ID, client ID and that the secret hasn’t expired.', 'terra-firma' ) );
				}
				return $out( 'warn', __( 'Signed in to Microsoft 365.', 'terra-firma' ), __( 'The app’s Mail.Send permission can only be confirmed by sending: send a test email.', 'terra-firma' ) );
			default:
				return $out( 'warn', __( 'This mailer can’t be checked without sending.', 'terra-firma' ), __( 'Send a test email instead.', 'terra-firma' ) );
		}
		if ( is_wp_error( $r ) ) {
			/* translators: 1: provider 2: error */
			return $out( 'fail', sprintf( __( '%1$s couldn’t be reached: %2$s', 'terra-firma' ), $p['name'], $r->get_error_message() ), __( 'Your server may block outgoing connections. Ask your host, or try again in a minute.', 'terra-firma' ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $r );
		$body = (array) json_decode( (string) wp_remote_retrieve_body( $r ), true );
		if ( $code >= 200 && $code < 300 ) {
			if ( 'sendgrid' === $provider && ! in_array( 'mail.send', (array) ( $body['scopes'] ?? array() ), true ) ) {
				return $out( 'fail', __( 'SendGrid accepted the key, but it isn’t allowed to send mail.', 'terra-firma' ), __( 'Edit the API key in SendGrid and give it “Mail Send” access.', 'terra-firma' ) );
			}
			/* translators: %s: provider */
			return $out( 'ok', sprintf( __( 'Connected to %s. The credentials work.', 'terra-firma' ), $p['name'] ) );
		}
		$detail = '';
		foreach ( array( 'message', 'Message', 'error', 'ErrorMessage', 'name' ) as $k ) {
			if ( isset( $body[ $k ] ) && is_scalar( $body[ $k ] ) ) {
				$detail = (string) $body[ $k ];
				break;
			}
		}
		if ( '' === $detail && isset( $body['Errors'][0]['Message'] ) && is_scalar( $body['Errors'][0]['Message'] ) ) {
			$detail = (string) $body['Errors'][0]['Message']; // SendLayer
		}
		if ( 'sendlayer_api' === $provider && 13 === (int) ( $body['Errors'][0]['Code'] ?? 0 ) ) {
			$code = 401;
		}
		if ( 'resend' === $provider && 401 === $code && false !== stripos( $detail, 'restricted' ) ) {
			return $out( 'ok', __( 'Connected to Resend with a sending-only key. The credentials work.', 'terra-firma' ) );
		}
		if ( 403 === $code && in_array( $provider, array( 'sparkpost', 'elasticemail', 'smtp2go' ), true ) ) {
			/* translators: %s: provider */
			return $out( 'warn', sprintf( __( '%s accepted the key, but it can only send (it can’t read account details).', 'terra-firma' ), $p['name'] ), __( 'That’s fine for sending. Send a test email to be sure.', 'terra-firma' ) );
		}
		if ( 'mailgun' === $provider && 404 === $code ) {
			return $out( 'fail', __( 'Mailgun accepted the key but doesn’t know that sending domain.', 'terra-firma' ), __( 'Check the domain spelling and the US/EU region.', 'terra-firma' ) );
		}
		$hint = in_array( $code, array( 401, 403 ), true )
			? __( 'The key was rejected. Copy a fresh API key from your mail service, paste it in and save.', 'terra-firma' )
			: ( 429 === $code ? __( 'Too many requests right now. Try again in a minute.', 'terra-firma' ) : __( 'The mail service answered with an error. Check its status page, or try again shortly.', 'terra-firma' ) );
		return $out( 'fail', sprintf( '%s (%d)%s', $p['name'], $code, $detail ? ': ' . wp_strip_all_tags( $detail ) : '' ), $hint );
	}

	/** Connect, start TLS and log in to an SMTP server, then hang up. */
	private static function check_smtp( $provider, $out ) {
		if ( ! class_exists( 'PHPMailer\\PHPMailer\\SMTP' ) ) {
			require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
			require_once ABSPATH . WPINC . '/PHPMailer/SMTP.php';
			require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';
		}
		$s    = self::smtp_settings( $provider );
		$name = self::name( $provider );
		$m    = new PHPMailer\PHPMailer\PHPMailer( true );
		// phpcs:disable WordPress.NamingConventions.ValidVariableName
		$m->isSMTP();
		$m->Host        = $s['host'];
		$m->Port        = (int) $s['port'];
		$m->SMTPSecure  = 'none' === $s['secure'] ? '' : $s['secure'];
		$m->SMTPAutoTLS = 'none' !== $s['secure'];
		$m->Timeout     = 12;
		$user           = self::cred( $provider, 'user' );
		$m->SMTPAuth    = '' !== $user;
		$m->Username    = $user;
		$m->Password    = self::cred( $provider, 'pass' );
		// phpcs:enable
		$where = $s['host'] . ':' . (int) $s['port'];
		try {
			$m->smtpConnect();
			$m->smtpClose();
			return $out(
				'ok',
				/* translators: 1: provider 2: host:port */
				$m->SMTPAuth ? sprintf( __( 'Connected to %1$s (%2$s) and signed in.', 'terra-firma' ), $name, $where ) : sprintf( __( 'Connected to %1$s (%2$s). No sign-in is set.', 'terra-firma' ), $name, $where )
			);
		} catch ( Throwable $e ) {
			$msg  = $e->getMessage();
			$hint = __( 'Check the host, port and encryption with your mail provider.', 'terra-firma' );
			if ( preg_match( '/authenticat|535|534|username|password/i', $msg ) ) {
				$hint = 'gmail' === $provider || 'zoho' === $provider
					? __( 'The sign-in was refused. Use an app password (not your normal password), and check two-step verification is on.', 'terra-firma' )
					: __( 'The sign-in was refused. Re-enter the SMTP username and password and save.', 'terra-firma' );
			} elseif ( preg_match( '/connect|timed out|timeout|refused|getaddrinfo|resolve/i', $msg ) ) {
				/* translators: %s: host:port */
				$hint = sprintf( __( 'Your server couldn’t open a connection to %s. Many hosts block outgoing mail ports: try port 587 with TLS or 465 with SSL, or use an API-based mailer.', 'terra-firma' ), $where );
			} elseif ( preg_match( '/tls|ssl|certificate|crypto/i', $msg ) ) {
				$hint = __( 'The secure connection failed. Try the other encryption setting (TLS on 587, SSL on 465).', 'terra-firma' );
			}
			return $out( 'fail', $name . ': ' . wp_strip_all_tags( $msg ), $hint );
		}
	}
}

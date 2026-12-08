<?php
/**
 * Branded Emails: one design for every email the site sends — MemberPress, WordPress's own emails
 * (password resets, new accounts, notices), WooCommerce and Gravity Forms. Each source can be switched
 * on separately. Member/customer emails and staff notices get slightly different looks.
 *
 * (The module id stays memberpress_emails so settings saved by earlier versions carry over.)
 */

defined( 'ABSPATH' ) || exit;

class TF_Mod_MemberPress_Emails extends TF_Module {

	public $id       = 'memberpress_emails';
	public $category = 'utilities';
	public $wide     = true;

	/** Class of the MemberPress email being sent (Admin… = staff notice). */
	private static $current = '';

	/** WooCommerce email being sent: true = to staff. */
	private static $wc_staff = null;

	/** Original plain text of a WordPress email we turned into HTML (kept as the text version). */
	private static $alt = null;

	/** WPForms: the processed message of each notification being sent, and the finished email, by mailer object. */
	private static $wpf     = array();
	private static $wpf_out = array();

	public function __construct() {
		// The preview and sample button must work before the module is switched on (admins only).
		add_action( 'admin_post_tf_mpe_test', array( $this, 'send_test' ) );
		add_action( 'wp_ajax_tf_mpe_preview', array( $this, 'ajax_preview' ) );
		add_action( 'terra_firma_settings_notices', array( $this, 'notice' ) );
	}

	public function title() {
		return __( 'Branded Emails', 'terra-firma' );
	}

	public function description() {
		return __( 'One modern design, with your logo and colours, for the emails your site sends: MemberPress, WordPress (password resets, new accounts), WooCommerce, Gravity Forms and WPForms. Switch each on separately. Works on phones and in Gmail, Outlook and Apple Mail.', 'terra-firma' );
	}

	public static function styles() {
		return array(
			'warm'      => __( 'Warm — cream background, card with a coloured top edge, elegant headings', 'terra-firma' ),
			'clean'     => __( 'Clean — white, minimal, left-aligned, like a note from a person', 'terra-firma' ),
			'banner'    => __( 'Banner — a dark header band with your light logo, bold and modern', 'terra-firma' ),
			'elegant'   => __( 'Elegant — framed letter with centred serif headings and a fine ornament', 'terra-firma' ),
			'spotlight' => __( 'Spotlight — the email’s title in a large colour block, eye-catching', 'terra-firma' ),
			'midnight'  => __( 'Midnight — dark mode: near-black page, charcoal card, light text', 'terra-firma' ),
			'minimal'   => __( 'Minimal — all white and centred, lots of space, no box', 'terra-firma' ),
			'sage'      => __( 'Sage — soft green-grey page, rounded card, calm serif headings', 'terra-firma' ),
			'editorial' => __( 'Editorial — a newspaper masthead with the date and a double rule', 'terra-firma' ),
			'bold'      => __( 'Bold — big uppercase headline, thick outline and a hard drop shadow', 'terra-firma' ),
			'gradient'  => __( 'Gradient — a vivid colour sweep behind the title', 'terra-firma' ),
			'receipt'   => __( 'Receipt — narrow, typewriter type, dashed tear lines', 'terra-firma' ),
			'duotone'   => __( 'Duotone — a band of your colour across the top, the card sitting over it', 'terra-firma' ),
			'pastel'    => __( 'Pastel — soft pink-to-lavender page, extra-round card', 'terra-firma' ),
			'corporate' => __( 'Corporate — cool grey, logo on the left, crisp and businesslike', 'terra-firma' ),
			'postcard'  => __( 'Postcard — warm paper with a dashed, stamp-style frame', 'terra-firma' ),
			'outline'   => __( 'Outline — white card edged in your colour, heading in your colour', 'terra-firma' ),
		);
	}

	public function fields() {
		$wc = class_exists( 'WooCommerce' );
		$gf = class_exists( 'GFCommon' );
		$mp = class_exists( 'MeprView' );
		$wf = function_exists( 'wpforms' );
		return array(
			array( 'key' => 'preview', 'type' => 'custom', 'label' => '', 'default' => '' ),

			array( 'key' => 's_design', 'type' => 'section', 'label' => __( 'Design', 'terra-firma' ), 'description' => __( 'Used by every kind of email below.', 'terra-firma' ) ),
			array( 'key' => 'style', 'type' => 'select', 'label' => __( 'Template', 'terra-firma' ), 'default' => 'warm', 'options' => self::styles() ),
			array( 'key' => 'logo', 'type' => 'image', 'label' => __( 'Logo', 'terra-firma' ), 'default' => '', 'description' => __( 'A wide logo looks best. Blank uses the Login & Admin Theme logo, then your theme’s logo.', 'terra-firma' ) ),
			array( 'key' => 'logo_light', 'type' => 'image', 'label' => __( 'Light logo for dark headers (Banner)', 'terra-firma' ), 'default' => '', 'description' => __( 'Blank uses the Login & Admin Theme’s dark-background logo, or puts your main logo on a white tile.', 'terra-firma' ) ),
			array( 'key' => 'logo_width', 'type' => 'number', 'label' => __( 'Logo width (px)', 'terra-firma' ), 'default' => 240, 'min' => 80, 'max' => 400 ),
			array( 'key' => 'accent', 'type' => 'color', 'label' => __( 'Accent colour (links, buttons, highlights)', 'terra-firma' ), 'default' => '#a15547' ),
			array( 'key' => 'background', 'type' => 'color', 'label' => __( 'Page colour (Warm template)', 'terra-firma' ), 'default' => '#f6f3ee' ),
			array( 'key' => 'staff_color', 'type' => 'color', 'label' => __( 'Staff notice colour', 'terra-firma' ), 'default' => '#7a6a5c' ),
			array( 'key' => 'heading_font', 'type' => 'select', 'label' => __( 'Headings', 'terra-firma' ), 'default' => 'serif', 'options' => array( 'serif' => __( 'Elegant serif (Cormorant Garamond, then Georgia)', 'terra-firma' ), 'sans' => __( 'Clean sans-serif', 'terra-firma' ) ) ),
			array( 'key' => 'staff_label', 'type' => 'text', 'label' => __( 'Label on staff notices', 'terra-firma' ), 'default' => __( 'Team notification', 'terra-firma' ) ),
			array( 'key' => 'footer', 'type' => 'textarea', 'rows' => 2, 'label' => __( 'Footer line', 'terra-firma' ), 'default' => '{tagline}', 'description' => __( 'You can use {site}, {tagline} and {url}.', 'terra-firma' ) ),
			array( 'key' => 'address', 'type' => 'text', 'label' => __( 'Postal address (optional)', 'terra-firma' ), 'default' => '', 'description' => __( 'Shown small in the footer. Required by law in some countries for marketing email.', 'terra-firma' ) ),
			array( 'key' => 'social', 'type' => 'textarea', 'rows' => 3, 'label' => __( 'Social links (optional, one per line: Name https://…)', 'terra-firma' ), 'default' => '', 'placeholder' => "Facebook https://facebook.com/…\nInstagram https://instagram.com/…" ),

			array( 'key' => 's_mp', 'type' => 'section', 'label' => 'MemberPress', 'description' => $mp ? __( 'Welcome, receipts, renewals, failed payments and staff notices — every MemberPress email that has “Use default template” ticked.', 'terra-firma' ) : __( 'MemberPress isn’t active on this site.', 'terra-firma' ) ),
			array( 'key' => 'mp_on', 'type' => 'checkbox', 'label' => __( 'Use this design for MemberPress emails', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'login_url', 'type' => 'url', 'label' => __( 'Member login page address', 'terra-firma' ), 'default' => '', 'placeholder' => self::mp_login_url(), 'description' => __( 'Blank uses the login page set in MemberPress → Settings → Pages. Fill this in to send members somewhere else; it replaces the login link in every MemberPress email.', 'terra-firma' ) ),

			array( 'key' => 's_wp', 'type' => 'section', 'label' => __( 'WordPress emails', 'terra-firma' ), 'description' => __( 'Password resets, new accounts, email-address changes, comment and update notices. These are plain text by default; the design turns links into buttons.', 'terra-firma' ) ),
			array( 'key' => 'wp_on', 'type' => 'checkbox', 'label' => __( 'Use this design for WordPress’s own emails', 'terra-firma' ), 'default' => false ),
			array( 'key' => 'wp_scope', 'type' => 'select', 'label' => __( 'Which plain-text emails', 'terra-firma' ), 'default' => 'core', 'options' => array( 'core' => __( 'Only WordPress’s own emails', 'terra-firma' ), 'all' => __( 'Every plain-text email any plugin sends', 'terra-firma' ) ) ),

			array( 'key' => 's_wc', 'type' => 'section', 'label' => 'WooCommerce', 'description' => $wc ? __( 'Order confirmations, invoices, shipping and account emails, and new-order notices for staff. Your order tables stay as WooCommerce makes them.', 'terra-firma' ) : __( 'WooCommerce isn’t active on this site.', 'terra-firma' ) ),
			array( 'key' => 'wc_on', 'type' => 'checkbox', 'label' => __( 'Use this design for WooCommerce emails', 'terra-firma' ), 'default' => false ),

			array( 'key' => 's_gf', 'type' => 'section', 'label' => 'Gravity Forms', 'description' => $gf ? __( 'Form notifications sent as HTML: the entry details get a tidy table, and the subject becomes the heading.', 'terra-firma' ) : __( 'Gravity Forms isn’t active on this site.', 'terra-firma' ) ),
			array( 'key' => 'gf_on', 'type' => 'checkbox', 'label' => __( 'Use this design for Gravity Forms notifications', 'terra-firma' ), 'default' => false ),

			array( 'key' => 's_wpf', 'type' => 'section', 'label' => 'WPForms', 'description' => $wf ? __( 'Form notifications: the answers get a tidy card and the subject becomes the heading. Each form can pick its own template, or keep WPForms’ own, under Settings → Email design in the form builder. Emails set to WPForms’ Plain Text or Legacy template are left alone.', 'terra-firma' ) : __( 'WPForms isn’t active on this site.', 'terra-firma' ) ),
			array( 'key' => 'wpf_on', 'type' => 'checkbox', 'label' => __( 'Use this design for WPForms notifications', 'terra-firma' ), 'default' => false ),
		);
	}

	public function init() {
		if ( $this->get( 'mp_on', true ) ) {
			add_filter( 'mepr_email_send_params', array( __CLASS__, 'remember' ), 10, 2 );
			add_filter( 'mepr_view_get_string_/emails/template', array( $this, 'wrap_mp' ), 20, 2 );
		}
		if ( $this->get( 'wp_on', false ) ) {
			add_filter( 'wp_mail', array( $this, 'wrap_wp' ), 30 );
			add_action( 'phpmailer_init', array( __CLASS__, 'alt_body' ), 30 );
		}
		if ( $this->get( 'wc_on', false ) ) {
			add_action( 'woocommerce_email_header', array( __CLASS__, 'wc_remember' ), 1, 2 );
			add_filter( 'woocommerce_mail_content', array( $this, 'wrap_wc' ), 50 );
		}
		if ( $this->get( 'gf_on', false ) ) {
			add_filter( 'gform_pre_send_email', array( $this, 'wrap_gf' ), 50, 4 );
			add_filter( 'gform_email_background_color_label', array( __CLASS__, 'gf_label_bg' ), 20 );
		}
		if ( $this->get( 'wpf_on', false ) ) {
			add_filter( 'wpforms_emails_notifications_processed_message', array( __CLASS__, 'wpf_capture' ), 50, 3 );
			add_filter( 'wpforms_emails_mailer_get_message', array( $this, 'wrap_wpf' ), 50, 2 );
			add_action( 'wpforms_email_send_after', array( __CLASS__, 'wpf_forget' ) );
			add_filter( 'wpforms_builder_settings_sections', array( __CLASS__, 'wpf_section' ), 20 );
			add_action( 'wpforms_form_settings_panel_content', array( __CLASS__, 'wpf_panel' ), 20 );
		}
	}

	/* ------------------------------------------------------------------ */
	/* MemberPress                                                         */
	/* ------------------------------------------------------------------ */

	public static function remember( $values, $email = null ) {
		self::$current = is_object( $email ) ? get_class( $email ) : '';
		$own           = trim( (string) TF_Settings::get_value( 'memberpress_emails', 'login_url', '' ) );
		if ( '' !== $own && is_array( $values ) && array_key_exists( 'login_page', $values ) ) {
			$values['login_page'] = esc_url_raw( $own );
		}
		return $values;
	}

	public function wrap_mp( $view, $vars ) {
		if ( ! isset( $vars['body'] ) ) {
			return $view;
		}
		return $this->render( (string) $vars['body'], 0 === strpos( self::$current, 'MeprAdmin' ) );
	}

	/** The member login page: the address set here, else MemberPress's (Settings → Pages), else WordPress's. */
	public static function login_url() {
		$own = trim( (string) TF_Settings::get_value( 'memberpress_emails', 'login_url', '' ) );
		return '' !== $own ? $own : self::mp_login_url();
	}

	public static function mp_login_url() {
		if ( class_exists( 'MeprOptions' ) ) {
			$o = MeprOptions::fetch();
			if ( ! empty( $o->login_page_id ) && method_exists( $o, 'login_page_url' ) ) {
				$u = (string) $o->login_page_url();
				if ( $u ) {
					return $u;
				}
			}
		}
		return wp_login_url();
	}

	/* ------------------------------------------------------------------ */
	/* WordPress's own (plain-text) emails                                 */
	/* ------------------------------------------------------------------ */

	private static function is_html( $headers ) {
		$h = is_array( $headers ) ? implode( "\n", $headers ) : (string) $headers;
		if ( preg_match( '#content-type:\s*text/html#i', $h ) ) {
			return true;
		}
		return 'text/html' === apply_filters( 'wp_mail_content_type', 'text/plain' );
	}

	private static function from_core() {
		$core = array( 'retrieve_password', 'wp_new_user_notification', 'wp_password_change_notification', 'send_confirmation_on_profile_email', 'wp_send_user_request', 'wp_notify_postauthor', 'wp_notify_moderator', 'wp_site_admin_email_change_notification', 'update_option_new_admin_email', 'wp_send_new_user_notifications', '_wp_privacy_send_request_confirmation_notification', 'wp_privacy_send_personal_data_export_email', 'wp_send_user_request', 'wp_new_blog_notification' );
		foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 25 ) as $f ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions
			if ( isset( $f['class'] ) && in_array( $f['class'], array( 'WP_Automatic_Updater', 'WP_Recovery_Mode_Email_Service', 'WP_User_Request' ), true ) ) {
				return true;
			}
			if ( empty( $f['class'] ) && in_array( $f['function'], $core, true ) ) {
				return true;
			}
		}
		return false;
	}

	private static function staff_recipient( $to ) {
		$admin = strtolower( (string) get_option( 'admin_email' ) );
		foreach ( is_array( $to ) ? $to : explode( ',', (string) $to ) as $addr ) {
			$addr = strtolower( trim( preg_replace( '/.*<([^>]+)>.*/', '$1', (string) $addr ) ) );
			if ( $addr === $admin ) {
				return true;
			}
			$u = $addr ? get_user_by( 'email', $addr ) : false;
			if ( $u && user_can( $u, 'edit_posts' ) ) {
				return true;
			}
		}
		return false;
	}

	public function wrap_wp( $args ) {
		if ( ! is_array( $args ) || empty( $args['message'] ) || self::is_html( $args['headers'] ?? '' ) || false !== stripos( (string) $args['message'], '<html' ) ) {
			return $args;
		}
		if ( 'core' === $this->get( 'wp_scope', 'core' ) && ! self::from_core() ) {
			return $args;
		}
		$staff           = self::staff_recipient( $args['to'] ?? '' );
		self::$alt       = (string) $args['message'];
		$args['message'] = $this->render( $this->text_to_html( (string) $args['message'], (string) ( $args['subject'] ?? '' ) ), $staff );
		$headers         = $args['headers'] ?? array();
		$headers         = is_array( $headers ) ? $headers : array_filter( explode( "\n", str_replace( "\r\n", "\n", (string) $headers ) ) );
		$headers         = array_values( array_filter( $headers, function ( $h ) { return 0 !== stripos( trim( $h ), 'content-type:' ); } ) );
		$headers[]       = 'Content-Type: text/html; charset=UTF-8';
		$args['headers'] = $headers;
		return $args;
	}

	public static function alt_body( $phpmailer ) {
		if ( null !== self::$alt ) {
			$phpmailer->AltBody = self::$alt; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
			self::$alt          = null;
		}
	}

	/** Plain text → paragraphs; a line that is only a link becomes a button. */
	private function text_to_html( $text, $subject ) {
		$site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$title = trim( preg_replace( '/^\[' . preg_quote( $site, '/' ) . '\]\s*/', '', $subject ) );
		$text  = str_replace( "\r\n", "\n", $text );
		$text  = preg_replace( '/<(https?:\/\/[^>\s]+)>/', '$1', $text ); // WordPress wraps reset links in <…>.
		$out   = $title ? '<h1>' . esc_html( $title ) . '</h1>' : '';
		foreach ( preg_split( "/\n{2,}/", trim( $text ) ) as $para ) {
			$para = trim( $para );
			if ( '' === $para ) {
				continue;
			}
			if ( preg_match( '#^https?://\S+$#', $para ) ) {
				$out .= '<p class="tfm-btn-row">' . self::button( $para, self::button_label( $para ) ) . '</p><p style="font-size:12px;color:#8a8a8a;word-break:break-all">' . esc_html( $para ) . '</p>';
				continue;
			}
			$lines = array_map( 'esc_html', explode( "\n", $para ) );
			$out  .= '<p>' . implode( '<br>', $lines ) . '</p>';
		}
		return $out;
	}

	private static function button_label( $url ) {
		if ( false !== strpos( $url, 'action=rp' ) || false !== strpos( $url, 'action=resetpass' ) ) {
			return __( 'Reset your password', 'terra-firma' );
		}
		if ( false !== strpos( $url, 'confirmaction' ) || false !== strpos( $url, 'newuseremail' ) || false !== strpos( $url, 'adminhash' ) ) {
			return __( 'Confirm', 'terra-firma' );
		}
		if ( false !== strpos( $url, 'wp-login.php' ) ) {
			return __( 'Sign in', 'terra-firma' );
		}
		if ( false !== strpos( $url, 'comment' ) || false !== strpos( $url, 'edit-comments' ) ) {
			return __( 'View comment', 'terra-firma' );
		}
		return __( 'Open', 'terra-firma' );
	}

	private static function button( $url, $label ) {
		return '<a href="' . esc_url( $url ) . '" class="tfm-btn" style="display:inline-block;background:{AC};color:#ffffff;text-decoration:none;font-weight:600;font-size:15px;line-height:1;padding:15px 28px;border-radius:999px">' . esc_html( $label ) . '</a>';
	}

	/* ------------------------------------------------------------------ */
	/* WooCommerce                                                         */
	/* ------------------------------------------------------------------ */

	public static function wc_remember( $heading = '', $email = null ) {
		self::$wc_staff = is_object( $email ) && method_exists( $email, 'is_customer_email' ) ? ! $email->is_customer_email() : null;
	}

	public function wrap_wc( $content ) {
		$inner = $this->wc_inner( (string) $content );
		if ( null === $inner ) {
			return $content;
		}
		$staff          = (bool) self::$wc_staff;
		self::$wc_staff = null;
		return $this->render( $inner, $staff );
	}

	/** The heading and main content out of WooCommerce's own wrapper. */
	private function wc_inner( $html ) {
		if ( ! class_exists( 'DOMDocument' ) || '' === trim( $html ) ) {
			return null;
		}
		$dom  = new DOMDocument();
		$prev = libxml_use_internal_errors( true );
		$dom->loadHTML( '<?xml encoding="utf-8" ?>' . $html );
		libxml_use_internal_errors( $prev );
		$xp   = new DOMXPath( $dom );
		$body = $xp->query( '//*[@id="body_content_inner"]' )->item( 0 );
		if ( ! $body ) {
			$body = $xp->query( '//*[@id="body_content"]' )->item( 0 );
		}
		if ( ! $body ) {
			return null;
		}
		$out = '';
		$h1  = $xp->query( '//*[@id="header_wrapper"]//h1' )->item( 0 );
		if ( $h1 ) {
			$out .= '<h1>' . esc_html( trim( $h1->textContent ) ) . '</h1>';
		}
		foreach ( $body->childNodes as $n ) {
			$out .= $dom->saveHTML( $n );
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* Gravity Forms                                                       */
	/* ------------------------------------------------------------------ */

	public static function gf_label_bg( $c ) {
		return '#f4efe8';
	}

	public function wrap_gf( $email, $format = 'html', $notification = array(), $entry = array() ) {
		if ( 'html' !== $format || ! is_array( $email ) || empty( $email['message'] ) || false !== stripos( (string) $email['message'], '<html' ) ) {
			return $email;
		}
		$msg              = (string) $email['message'];
		$msg              = preg_replace( '#<font style="font-family: ?sans-serif; ?font-size: ?12px;?">#i', '<font style="font-size:14px">', $msg );
		$msg              = str_replace( array( 'bgcolor="#EAEAEA"', 'bgcolor="#eaeaea"' ), 'bgcolor="#efe7dc" style="border-radius:10px"', $msg );
		$inner            = '<h1>' . esc_html( (string) ( $email['subject'] ?? '' ) ) . '</h1>' . ( false === stripos( $msg, '<p' ) && false === stripos( $msg, '<table' ) ? wpautop( $msg ) : $msg );
		$email['message'] = $this->render( $inner, self::staff_recipient( $email['to'] ?? '' ) );
		return $email;
	}


	/* ------------------------------------------------------------------ */
	/* WPForms                                                             */
	/* ------------------------------------------------------------------ */

	/** Keep the message WPForms built (smart tags and {all_fields} done). Plain-text emails never reach this filter. */
	public static function wpf_capture( $message, $raw = '', $notification = null ) {
		if ( is_object( $notification ) && is_string( $message ) ) {
			self::$wpf[ spl_object_id( $notification ) ] = $message;
			unset( self::$wpf_out[ spl_object_id( $notification ) ] );
		}
		return $message;
	}

	public static function wpf_forget( $notification = null ) {
		if ( is_object( $notification ) ) {
			unset( self::$wpf[ spl_object_id( $notification ) ], self::$wpf_out[ spl_object_id( $notification ) ] );
		}
	}

	/** Replace WPForms' finished email with ours, built from the message it captured. */
	public function wrap_wpf( $message, $mailer = null ) {
		if ( ! is_object( $mailer ) ) {
			return $message;
		}
		$id = spl_object_id( $mailer );
		if ( ! isset( self::$wpf[ $id ] ) ) {
			return $message;
		}
		if ( isset( self::$wpf_out[ $id ] ) ) {
			return self::$wpf_out[ $id ];
		}
		$form   = isset( $mailer->form_data ) && is_array( $mailer->form_data ) ? $mailer->form_data : array();
		$choice = isset( $form['settings']['tf_email_design'] ) ? sanitize_key( $form['settings']['tf_email_design'] ) : '';
		if ( 'wpforms' === $choice ) {
			return $message;
		}
		$subject = '';
		$to      = '';
		try {
			$subject = (string) $mailer->__get( 'subject' );
			$to      = $mailer->__get( 'to_email' );
		} catch ( \Throwable $e ) {
			unset( $e );
		}
		$style                = isset( self::styles()[ $choice ] ) ? $choice : null;
		self::$wpf_out[ $id ] = $this->render( self::wpf_inner( self::$wpf[ $id ], $subject ), self::staff_recipient( is_array( $to ) ? implode( ',', $to ) : (string) $to ), $style );
		return self::$wpf_out[ $id ];
	}

	/** WPForms' message is table rows ({all_fields}) mixed with text: group the rows into a card and keep the text as paragraphs. */
	public static function wpf_inner( $msg, $subject ) {
		$line  = '#ece4da';
		$parts = preg_split( '#(<tr\b.*?</tr>)#is', (string) $msg, -1, PREG_SPLIT_DELIM_CAPTURE );
		$out   = '' !== trim( $subject ) ? '<h1>' . esc_html( wp_specialchars_decode( $subject, ENT_QUOTES ) ) . '</h1>' : '';
		$rows  = '';
		$flush = function () use ( &$rows, &$out, $line ) {
			if ( '' === $rows ) {
				return;
			}
			$out .= '<table class="tfm-fields" role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;border-collapse:separate;border-spacing:0;background:#fbf8f4;border:1px solid ' . $line . ';border-radius:10px;margin:4px 0 22px">' . $rows . '</table>';
			$rows = '';
		};
		foreach ( (array) $parts as $p ) {
			if ( preg_match( '#^<tr\b#i', $p ) ) {
				$rows .= $p;
				continue;
			}
			$text = trim( preg_replace( '#^(\s|<br\s*/?>|&nbsp;)+|(\s|<br\s*/?>|&nbsp;)+$#i', '', $p ) );
			if ( '' === $text ) {
				continue;
			}
			$flush();
			$out .= '<div style="margin:0 0 16px">' . $text . '</div>';
		}
		$flush();
		$name  = 'padding:13px 16px 2px;font-size:12px;line-height:1.4;font-weight:600;letter-spacing:.06em;text-transform:uppercase;color:#8a7f76;text-align:left;vertical-align:top';
		$value = 'padding:2px 16px 13px;font-size:15px;line-height:1.55;color:#2b211b;border-bottom:1px solid ' . $line . ';text-align:left;vertical-align:top';
		$out   = preg_replace( '#<td([^>]*)\bclass="field-name"([^>]*)>#i', '<td$1class="field-name"$2 style="' . $name . '">', $out );
		$out   = preg_replace( '#<td([^>]*)\bclass="field-value"([^>]*)>#i', '<td$1class="field-value"$2 style="' . $value . '">', $out );
		// Totals stand out; section dividers become small headings.
		$out = preg_replace_callback(
			'#<tr class="field-(payment-total|divider)"[^>]*>.*?</tr>#is',
			function ( $m ) {
				return 'divider' === $m[1]
					? str_replace( 'color:#8a7f76', 'color:#2b211b;font-size:16px;text-transform:none;letter-spacing:0', $m[0] )
					: str_replace( 'color:#2b211b;', 'color:#2b211b;font-weight:700;', $m[0] );
			},
			$out
		);
		$out = str_replace( array( '<strong>', '</strong>' ), '', preg_replace( '#(<td[^>]*class="field-name"[^>]*>)\s*<strong>(.*?)</strong>#is', '$1$2', $out ) );
		return $out;
	}

	public static function wpf_section( $sections ) {
		$sections['tf_email_design'] = __( 'Email design', 'terra-firma' );
		return $sections;
	}

	public static function wpf_panel( $panel ) {
		if ( ! function_exists( 'wpforms_panel_field' ) || ! is_object( $panel ) ) {
			return;
		}
		$opts = array( '' => __( 'The site’s Branded Emails template', 'terra-firma' ) );
		foreach ( self::styles() as $k => $label ) {
			$opts[ $k ] = $label;
		}
		$opts['wpforms'] = __( 'WPForms’ own template (no Terra Firma design)', 'terra-firma' );
		echo '<div class="wpforms-panel-content-section wpforms-panel-content-section-tf_email_design">';
		echo '<div class="wpforms-panel-content-section-title">' . esc_html__( 'Email design', 'terra-firma' ) . '</div>';
		wpforms_panel_field(
			'select',
			'settings',
			'tf_email_design',
			isset( $panel->form_data ) ? $panel->form_data : array(),
			__( 'Notification template', 'terra-firma' ),
			array(
				'options' => $opts,
				'default' => '',
				'tooltip' => __( 'From Terra Firma’s Branded Emails. Logo, colours and footer are set there. Has no effect if WPForms is set to Plain Text.', 'terra-firma' ),
			)
		);
		echo '</div>';
	}

	/* ------------------------------------------------------------------ */
	/* Design                                                              */
	/* ------------------------------------------------------------------ */

	private function logo() {
		$l = (string) $this->get( 'logo', '' );
		if ( $l ) {
			return $l;
		}
		$b = (string) TF_Settings::get_value( 'brand_theme', 'logo', '' );
		if ( $b ) {
			return $b;
		}
		$id = (int) get_theme_mod( 'custom_logo' );
		return $id ? (string) wp_get_attachment_image_url( $id, 'medium' ) : '';
	}

	private function light_logo() {
		$l = (string) $this->get( 'logo_light', '' );
		return $l ? $l : (string) TF_Settings::get_value( 'brand_theme', 'logo_alt', '' );
	}

	private static function hex( $v, $d ) {
		$v = sanitize_hex_color( (string) $v );
		return $v ? $v : $d;
	}

	/** Mix a colour with white: $amt 0 = the colour, 1 = white. */
	private static function tint( $hex, $amt ) {
		$hex = ltrim( (string) $hex, '#' );
		$rgb = array( hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) );
		return '#' . implode(
			'',
			array_map(
				function ( $c ) use ( $amt ) {
					return str_pad( dechex( (int) round( $c + ( 255 - $c ) * $amt ) ), 2, '0', STR_PAD_LEFT );
				},
				$rgb
			)
		);
	}

	/** A partner colour for gradients: the hue turned about 40°. */
	private static function shift( $hex ) {
		$hex = ltrim( (string) $hex, '#' );
		list( $r, $g, $b ) = array( hexdec( substr( $hex, 0, 2 ) ) / 255, hexdec( substr( $hex, 2, 2 ) ) / 255, hexdec( substr( $hex, 4, 2 ) ) / 255 );
		$max = max( $r, $g, $b );
		$min = min( $r, $g, $b );
		$l   = ( $max + $min ) / 2;
		$d   = $max - $min;
		$h   = 0;
		$sat = 0;
		if ( $d > 0 ) {
			$sat = $d / ( 1 - abs( 2 * $l - 1 ) );
			if ( $max === $r ) {
				$h = fmod( ( $g - $b ) / $d, 6 );
			} elseif ( $max === $g ) {
				$h = ( $b - $r ) / $d + 2;
			} else {
				$h = ( $r - $g ) / $d + 4;
			}
			$h *= 60;
		}
		$h   = fmod( $h + 320 + 360, 360 ); // 40° the other way round the wheel.
		$sat = min( 1, $sat * 1.1 + .1 );
		$l   = max( .3, min( .55, $l ) );
		$c   = ( 1 - abs( 2 * $l - 1 ) ) * $sat;
		$x   = $c * ( 1 - abs( fmod( $h / 60, 2 ) - 1 ) );
		$m   = $l - $c / 2;
		$seg = array( array( $c, $x, 0 ), array( $x, $c, 0 ), array( 0, $c, $x ), array( 0, $x, $c ), array( $x, 0, $c ), array( $c, 0, $x ) );
		$p   = $seg[ (int) floor( $h / 60 ) % 6 ];
		return '#' . implode(
			'',
			array_map(
				function ( $v ) use ( $m ) {
					return str_pad( dechex( (int) round( ( $v + $m ) * 255 ) ), 2, '0', STR_PAD_LEFT );
				},
				$p
			)
		);
	}

	private static function darken( $hex, $amt ) {
		$hex = ltrim( $hex, '#' );
		$o   = '#';
		for ( $i = 0; $i < 3; $i++ ) {
			$o .= sprintf( '%02x', (int) round( hexdec( substr( $hex, $i * 2, 2 ) ) * ( 1 - $amt ) ) );
		}
		return $o;
	}

	private function socials( $color ) {
		$out = array();
		foreach ( preg_split( '/\r?\n/', (string) $this->get( 'social', '' ) ) as $line ) {
			if ( preg_match( '#^\s*(.+?)\s+(https?://\S+)\s*$#', $line, $m ) ) {
				$out[] = '<a href="' . esc_url( $m[2] ) . '" style="color:' . esc_attr( $color ) . ';text-decoration:none;font-weight:600">' . esc_html( $m[1] ) . '</a>';
			}
		}
		return implode( ' &nbsp;·&nbsp; ', $out );
	}

	/**
	 * The full email around $body (HTML for one message from any source).
	 */
	public function render( $body, $staff = false, $style = null ) {
		$style = $style ? $style : (string) $this->get( 'style', 'warm' );
		$style = isset( self::styles()[ $style ] ) ? $style : 'warm';
		$ac    = self::hex( $this->get( 'accent', '#a15547' ), '#a15547' );
		$sc    = self::hex( $this->get( 'staff_color', '#7a6a5c' ), '#7a6a5c' );
		$site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$tag   = wp_specialchars_decode( get_bloginfo( 'description' ), ENT_QUOTES );
		$sans  = "'Open Sans','Segoe UI',Roboto,Helvetica,Arial,sans-serif";
		$serif = 'serif' === $this->get( 'heading_font', 'serif' );
		$head  = $serif ? "'Cormorant Garamond','Cormorant',Georgia,'Times New Roman',serif" : $sans;
		$logo  = $this->logo();
		$lw    = max( 80, min( 400, (int) $this->get( 'logo_width', 240 ) ) );
		$s     = array(
			'bg'     => self::hex( $this->get( 'background', '#f6f3ee' ), '#f6f3ee' ),
			'ink'    => '#2b211b',
			'text'   => '#4a3f37',
			'muted'  => '#8a7a6d',
			'line'   => '#efe7dc',
			'tbl'    => '#faf7f2',
			'radius' => 16,
			'shadow' => '0 1px 2px rgba(60,40,20,.05),0 12px 32px -12px rgba(60,40,20,.15)',
			'border' => 'none',
			'h1'     => $serif ? 30 : 26,
			'align'  => 'center',
			'pad'    => '40px 46px 42px',
			// Shared by the newer templates.
			'card_bg' => '#ffffff',
			'page'    => '',
			'topbar'  => '',
			'width'   => 600,
			'body_f'  => '',
			'h1x'     => '',
			'h1c'     => '',
			'dark'    => false,
			'hero'    => array(),
			'mast'    => false,
			'logo_al' => '',
		);
		switch ( $style ) {
			case 'clean':
				$head = $sans;
				$s    = array_merge( $s, array( 'bg' => '#ffffff', 'ink' => '#111827', 'text' => '#374151', 'muted' => '#6b7280', 'line' => '#eceef1', 'tbl' => '#f8f9fa', 'radius' => 10, 'shadow' => 'none', 'border' => '1px solid #e5e7eb', 'h1' => 24, 'align' => 'left', 'pad' => '36px 40px 38px' ) );
				break;
			case 'banner':
				$s = array_merge( $s, array( 'bg' => '#efece8', 'tbl' => '#f7f4f0', 'radius' => 14, 'shadow' => '0 18px 40px -18px rgba(30,20,10,.35)', 'pad' => '40px 46px 44px' ) );
				break;
			case 'elegant':
				$s = array_merge( $s, array( 'bg' => '#f8f5f0', 'radius' => 4, 'shadow' => 'none', 'border' => '1px solid #e6dccd', 'h1' => $serif ? 32 : 26, 'pad' => '48px 52px 50px' ) );
				break;
			case 'spotlight':
				$s = array_merge( $s, array( 'bg' => '#f3f0ec', 'radius' => 18, 'shadow' => '0 18px 40px -20px rgba(30,20,10,.3)', 'pad' => '34px 46px 42px' ) );
				break;
			case 'midnight':
				$head = $sans;
				$s    = array_merge( $s, array( 'bg' => '#0b0c0e', 'card_bg' => '#16181d', 'ink' => '#f3f4f6', 'text' => '#d1d5db', 'muted' => '#9ca3af', 'line' => '#2a2f37', 'tbl' => '#1d2027', 'radius' => 14, 'shadow' => 'none', 'border' => '1px solid #23262d', 'h1' => 27, 'h1x' => ';font-weight:700;letter-spacing:-.02em', 'dark' => true, 'topbar' => $ac ) );
				break;
			case 'minimal':
				$head = $sans;
				$s    = array_merge( $s, array( 'bg' => '#ffffff', 'ink' => '#111111', 'text' => '#3d3d3d', 'muted' => '#8c8c8c', 'line' => '#eeeeee', 'tbl' => '#fafafa', 'radius' => 0, 'shadow' => 'none', 'border' => 'none', 'h1' => 28, 'h1x' => ';font-weight:300;letter-spacing:-.01em;text-align:center', 'pad' => '20px 40px 30px' ) );
				break;
			case 'sage':
				$s = array_merge( $s, array( 'bg' => '#e4e8df', 'ink' => '#28322a', 'text' => '#47524a', 'muted' => '#77847a', 'line' => '#e3e8df', 'tbl' => '#f5f7f2', 'radius' => 22, 'shadow' => '0 14px 34px -18px rgba(30,50,35,.3)', 'h1' => $serif ? 31 : 26 ) );
				break;
			case 'editorial':
				$head = "'Cormorant Garamond','Cormorant',Georgia,'Times New Roman',serif";
				$s    = array_merge( $s, array( 'bg' => '#fbfaf7', 'ink' => '#141414', 'text' => '#333333', 'muted' => '#7a7a7a', 'line' => '#e2dfd8', 'tbl' => '#f6f4ef', 'radius' => 0, 'shadow' => 'none', 'border' => 'none', 'h1' => 34, 'h1x' => ';font-weight:600;font-style:italic', 'align' => 'left', 'pad' => '8px 8px 30px', 'mast' => true, 'card_bg' => '#fbfaf7' ) );
				break;
			case 'bold':
				$head = "'Archivo Black','Arial Black','Helvetica Neue',Arial,sans-serif";
				$s    = array_merge( $s, array( 'bg' => self::tint( $ac, .86 ), 'ink' => '#111111', 'text' => '#222222', 'muted' => '#555555', 'line' => '#111111', 'tbl' => '#ffffff', 'radius' => 0, 'shadow' => '8px 8px 0 #111111', 'border' => '3px solid #111111', 'h1' => 34, 'h1x' => ';font-weight:900;text-transform:uppercase;letter-spacing:-.01em;line-height:1.05', 'align' => 'left' ) );
				break;
			case 'gradient':
				$head = $sans;
				$s    = array_merge( $s, array( 'bg' => '#f4f3f8', 'radius' => 20, 'shadow' => '0 20px 44px -22px rgba(40,20,80,.35)', 'pad' => '34px 46px 42px', 'hero' => array( $ac, self::shift( $ac ) ) ) );
				break;
			case 'receipt':
				$head = "'Courier New',Courier,ui-monospace,monospace";
				$s    = array_merge( $s, array( 'bg' => '#ecebe7', 'ink' => '#1c1c1c', 'text' => '#2e2e2e', 'muted' => '#6f6f6f', 'line' => '#d6d4cf', 'tbl' => '#ffffff', 'radius' => 2, 'shadow' => '0 10px 24px -14px rgba(0,0,0,.35)', 'border' => 'none', 'h1' => 22, 'h1x' => ';font-weight:700;text-transform:uppercase;letter-spacing:.04em', 'width' => 460, 'body_f' => "'Courier New',Courier,ui-monospace,monospace", 'pad' => '30px 32px 34px', 'topbar' => 'dashed' ) );
				break;
			case 'duotone':
				$s = array_merge( $s, array( 'bg' => '#f5f3f1', 'page' => 'linear-gradient(180deg,' . self::darken( $ac, .25 ) . ' 0,' . self::darken( $ac, .25 ) . ' 230px,#f5f3f1 230px)', 'radius' => 16, 'shadow' => '0 24px 48px -24px rgba(0,0,0,.4)', 'logo_al' => 'light' ) );
				break;
			case 'pastel':
				$head = $sans;
				$s    = array_merge( $s, array( 'bg' => '#f7e9f1', 'page' => 'linear-gradient(160deg,#fde7ef 0%,#ece6fb 100%)', 'ink' => '#3b2a4a', 'text' => '#5a4a66', 'muted' => '#8f7f9b', 'line' => '#efe4f3', 'tbl' => '#fbf7fd', 'radius' => 28, 'shadow' => '0 18px 40px -22px rgba(120,80,160,.35)', 'h1' => 28, 'h1x' => ';font-weight:700' ) );
				break;
			case 'corporate':
				$head = $sans;
				$s    = array_merge( $s, array( 'bg' => '#eef1f5', 'ink' => '#0f1f33', 'text' => '#34465c', 'muted' => '#6b7b8f', 'line' => '#e3e8ef', 'tbl' => '#f6f8fb', 'radius' => 6, 'shadow' => '0 1px 3px rgba(15,31,51,.08)', 'border' => '1px solid #dde3ea', 'h1' => 24, 'h1x' => ';font-weight:700', 'align' => 'left', 'topbar' => $ac ) );
				break;
			case 'postcard':
				$s = array_merge( $s, array( 'bg' => '#efe6d8', 'ink' => '#3a2c1e', 'text' => '#56432f', 'muted' => '#8c7760', 'line' => '#eadfcd', 'tbl' => '#fbf6ee', 'radius' => 8, 'shadow' => '0 10px 26px -16px rgba(80,55,25,.4)', 'border' => '2px dashed ' . $ac, 'card_bg' => '#fffaf2' ) );
				break;
			case 'outline':
				$head = $sans;
				$s    = array_merge( $s, array( 'bg' => '#ffffff', 'ink' => '#1f2328', 'text' => '#3f454c', 'muted' => '#7b828a', 'line' => '#eceef0', 'tbl' => '#fafbfc', 'radius' => 14, 'shadow' => 'none', 'border' => '2px solid ' . $ac, 'h1' => 26, 'h1x' => ';font-weight:700', 'h1c' => $ac, 'align' => 'left' ) );
				break;
		}
		if ( $s['body_f'] ) {
			$sans = $s['body_f'];
		}
		if ( $staff ) {
			$lw = (int) round( $lw * 0.8 );
		}
		$band  = $staff ? self::darken( $sc, .45 ) : '#2b211b';
		$hero  = $staff ? $sc : $ac;
		$light = $this->light_logo();
		$r     = (int) $s['radius'];

		// MemberPress footer links (privacy, unsubscribe) move into our footer.
		$mp_footer = '';
		if ( preg_match( '#<div id="footer"[^>]*>(.*?)</div>#is', $body, $m ) ) {
			$mp_footer = trim( $m[1] );
			$body      = str_replace( $m[0], '', $body );
		}
		$body = $this->tidy(
			$body,
			array(
				'ac'     => $ac,
				'head'   => $head,
				'ink'    => $s['ink'],
				'muted'  => $s['muted'],
				'line'   => $s['line'],
				'sans'   => $sans,
				'tbl'    => $s['tbl'],
				'h1'     => $s['h1'],
				'r'      => max( 6, $r - 4 ),
				'ruled'  => ! in_array( $style, array( 'clean', 'spotlight', 'gradient', 'minimal', 'bold', 'outline' ), true ),
				'center' => in_array( $style, array( 'elegant', 'minimal', 'pastel', 'postcard' ), true ),
				'h1x'    => $s['h1x'] . ( $s['h1c'] ? ';color:' . $s['h1c'] : '' ),
			)
		);
		// Answer cards and tables from form emails take the template's colours (dark mode especially).
		$body = str_replace(
			array( 'background:#fbf8f4', '#ece4da', 'color:#8a7f76', 'color:#2b211b' ),
			array( 'background:' . $s['tbl'], $s['line'], 'color:' . $s['muted'], 'color:' . $s['ink'] ),
			$body
		);
		if ( $s['dark'] ) {
			$body = str_ireplace(
				array( 'bgcolor="#FFFFFF"', 'bgcolor="#f4efe8"', 'bgcolor="#efe7dc"', 'color:#636363', 'background-color:#ffffff', 'background:#ffffff' ),
				array( 'bgcolor="' . $s['card_bg'] . '"', 'bgcolor="' . $s['tbl'] . '"', 'bgcolor="' . $s['line'] . '"', 'color:' . $s['text'], 'background-color:' . $s['card_bg'], 'background:' . $s['card_bg'] ),
				$body
			);
		}

		// Spotlight: lift the title (and the line under it) into the colour block.
		$hero_h = '';
		$hero_s = '';
		$is_hero = 'spotlight' === $style || ! empty( $s['hero'] );
		if ( $is_hero && preg_match( '#<h1[^>]*>(.*?)</h1>(\s*<h2[^>]*>(.*?)</h2>)?#is', $body, $m ) ) {
			$hero_h = $m[1];
			$hero_s = isset( $m[3] ) ? $m[3] : '';
			$body   = str_replace( $m[0], '', $body );
			$body   = preg_replace( '#<div id="header"[^>]*>\s*</div>#i', '', $body );
		}

		$pre = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( preg_replace( '#<(h1|h2|style)[^>]*>.*?</\1>#is', '', $body ) ) ) );
		$pre = function_exists( 'mb_substr' ) ? mb_substr( $pre, 0, 110 ) : substr( $pre, 0, 110 );

		$foot   = $staff
			/* translators: %s: site */
			? sprintf( __( 'Sent to the %s team.', 'terra-firma' ), $site )
			: strtr( (string) $this->get( 'footer', '{tagline}' ), array( '{site}' => $site, '{tagline}' => $tag, '{url}' => home_url( '/' ) ) );
		$foot   = nl2br( esc_html( $foot ) );
		$url    = home_url( '/' );
		$host   = wp_parse_url( $url, PHP_URL_HOST );
		$label  = (string) $this->get( 'staff_label', __( 'Team notification', 'terra-firma' ) );
		$bgc    = $s['bg'];
		$card   = 'background:' . $s['card_bg'] . ';padding:' . $s['pad'] . ';font-family:' . $sans . ';font-size:15px;line-height:1.65;color:' . $s['text'] . ';text-align:left';
		$social = $staff ? '' : $this->socials( 'clean' === $style ? $s['ink'] : $ac );
		$addr   = $staff ? '' : trim( (string) $this->get( 'address', '' ) );
		$logo_tag = function ( $src, $w, $center = true ) use ( $site, $url ) {
			return '<a href="' . esc_url( $url ) . '" target="_blank" style="text-decoration:none;display:inline-block"><img src="' . esc_url( $src ) . '" width="' . (int) $w . '" alt="' . esc_attr( $site ) . '" style="display:block;width:' . (int) $w . 'px;max-width:100%;height:auto' . ( $center ? ';margin:0 auto' : '' ) . '"></a>';
		};
		$pill = '<span style="display:inline-block;font-family:' . esc_attr( $sans ) . ';font-size:11px;font-weight:600;letter-spacing:.14em;text-transform:uppercase;color:#ffffff;background:' . esc_attr( $sc ) . ';border-radius:999px;padding:6px 14px">' . esc_html( $label ) . '</span>';

		ob_start();
		?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>" xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="x-apple-disable-message-reformatting">
<meta name="color-scheme" content="<?php echo $s['dark'] ? 'dark' : 'light'; ?>">
<meta name="supported-color-schemes" content="<?php echo $s['dark'] ? 'dark' : 'light'; ?>">
<title><?php echo esc_html( $site ); ?></title>
<style>
	@import url('https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600;1,600&family=Open+Sans:wght@300;400;600;700&family=Archivo+Black&display=swap');
	body{margin:0;padding:0;width:100%!important;-webkit-text-size-adjust:100%}
	table{border-collapse:collapse}img{border:0;line-height:100%;outline:none;text-decoration:none;max-width:100%;height:auto}
	a{color:<?php echo esc_html( $ac ); ?>}
	.tfm-card p{margin:0 0 16px}.tfm-card .tfm-btn-row{margin:26px 0 10px}
	.tfm-card table.td{border-color:<?php echo esc_html( $s['line'] ); ?>!important}
	@media (max-width:620px){.tfm-card{padding:28px 22px!important}.tfm-wrap{padding:18px 10px!important}.tfm-h1{font-size:25px!important}.tfm-band{padding:26px 20px!important}.tfm-hero-h{font-size:28px!important}}
</style>
<!--[if mso]><style>.tfm-card,.tfm-card td,.tfm-card th{font-family:Arial,sans-serif!important}</style><![endif]-->
</head>
<body style="margin:0;padding:0;background:<?php echo esc_attr( $bgc ); ?>" bgcolor="<?php echo esc_attr( $bgc ); ?>">
<?php $page_bg = $s['page'] ? 'background-color:' . $bgc . ';background-image:' . $s['page'] . ';background-repeat:no-repeat' : 'background:' . $bgc; ?>
<div style="display:none;max-height:0;overflow:hidden;mso-hide:all;font-size:1px;line-height:1px;color:<?php echo esc_attr( $bgc ); ?>"><?php echo esc_html( $pre ); ?>&#8202;&zwnj;&nbsp;&#8202;&zwnj;&nbsp;&#8202;&zwnj;&nbsp;</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="<?php echo esc_attr( $page_bg ); ?>" bgcolor="<?php echo esc_attr( $bgc ); ?>">
<tr><td align="center" class="tfm-wrap" style="padding:<?php echo 'clean' === $style ? '28px 16px' : '36px 16px'; ?>">
	<table role="presentation" width="<?php echo (int) $s['width']; ?>" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:<?php echo (int) $s['width']; ?>px">
	<?php if ( 'banner' === $style ) : ?>
		<tr><td align="center" class="tfm-band" bgcolor="<?php echo esc_attr( $band ); ?>" style="background:<?php echo esc_attr( $band ); ?>;border-radius:<?php echo (int) $r; ?>px <?php echo (int) $r; ?>px 0 0;padding:30px 40px <?php echo $staff ? '22' : '30'; ?>px">
			<?php
			if ( $light ) {
				echo $logo_tag( $light, $lw ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the closure.
			} elseif ( $logo ) {
				echo '<span style="display:inline-block;background:#ffffff;border-radius:10px;padding:10px 16px">' . $logo_tag( $logo, round( $lw * 0.85 ), false ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput
			} else {
				echo '<span style="font-family:' . esc_attr( $head ) . ';font-size:26px;color:#ffffff">' . esc_html( $site ) . '</span>';
			}
			?>
			<?php if ( $staff ) : ?>
				<div style="margin-top:14px;font-family:<?php echo esc_attr( $sans ); ?>;font-size:11px;font-weight:600;letter-spacing:.16em;text-transform:uppercase;color:rgba(255,255,255,.82)"><?php echo esc_html( $label ); ?></div>
			<?php endif; ?>
		</td></tr>
		<tr><td height="4" style="height:4px;line-height:4px;font-size:0;background:<?php echo esc_attr( $ac ); ?>" bgcolor="<?php echo esc_attr( $ac ); ?>">&nbsp;</td></tr>
		<tr><td class="tfm-card" bgcolor="#ffffff" style="<?php echo esc_attr( $card ); ?>;border-radius:0 0 <?php echo (int) $r; ?>px <?php echo (int) $r; ?>px;box-shadow:<?php echo esc_attr( $s['shadow'] ); ?>">
	<?php elseif ( $is_hero ) : ?>
		<tr><td align="center" style="padding:0 0 22px"><?php echo $logo ? $logo_tag( $logo, $lw ) : '<span style="font-family:' . esc_attr( $head ) . ';font-size:24px;color:' . esc_attr( $s['ink'] ) . '">' . esc_html( $site ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput ?></td></tr>
		<tr><td bgcolor="<?php echo esc_attr( $hero ); ?>" class="tfm-band" style="background:<?php echo esc_attr( $hero ); ?>;background-image:linear-gradient(135deg,<?php echo esc_attr( $s['hero'] ? $s['hero'][0] : $hero ); ?>,<?php echo esc_attr( $s['hero'] ? $s['hero'][1] : self::darken( $hero, .28 ) ); ?>);border-radius:<?php echo (int) $r; ?>px <?php echo (int) $r; ?>px 0 0;padding:38px 46px 36px;text-align:left">
			<?php if ( $staff ) : ?>
				<div style="font-family:<?php echo esc_attr( $sans ); ?>;font-size:11px;font-weight:600;letter-spacing:.16em;text-transform:uppercase;color:rgba(255,255,255,.8);margin:0 0 10px"><?php echo esc_html( $label ); ?></div>
			<?php endif; ?>
			<div class="tfm-hero-h" style="font-family:<?php echo esc_attr( $head ); ?>;font-size:<?php echo $serif ? 36 : 30; ?>px;line-height:1.12;font-weight:600;color:#ffffff;letter-spacing:-.01em"><?php echo wp_kses_post( $hero_h ? $hero_h : $site ); ?></div>
			<?php if ( $hero_s ) : ?>
				<div style="font-family:<?php echo esc_attr( $sans ); ?>;font-size:15px;line-height:1.5;color:rgba(255,255,255,.85);margin-top:8px"><?php echo wp_kses_post( $hero_s ); ?></div>
			<?php endif; ?>
		</td></tr>
		<tr><td class="tfm-card" bgcolor="#ffffff" style="<?php echo esc_attr( $card ); ?>;border-radius:0 0 <?php echo (int) $r; ?>px <?php echo (int) $r; ?>px;box-shadow:<?php echo esc_attr( $s['shadow'] ); ?>">
	<?php else : ?>
		<?php
		$left     = in_array( $style, array( 'clean', 'corporate' ), true );
		$on_dark  = $s['dark'] || 'light' === $s['logo_al'];
		$logo_out = '';
		if ( $on_dark && $light ) {
			$logo_out = $logo_tag( $light, $lw, ! $left );
		} elseif ( $on_dark && $logo ) {
			$logo_out = '<span style="display:inline-block;background:#ffffff;border-radius:10px;padding:10px 16px">' . $logo_tag( $logo, round( $lw * 0.85 ), false ) . '</span>';
		} elseif ( $logo ) {
			$logo_out = $logo_tag( $logo, $left ? round( $lw * 0.8 ) : $lw, ! $left );
		} else {
			$logo_out = '<span style="font-family:' . esc_attr( $head ) . ';font-size:24px;color:' . esc_attr( 'light' === $s['logo_al'] ? '#ffffff' : $s['ink'] ) . '">' . esc_html( $site ) . '</span>';
		}
		?>
		<?php if ( $s['mast'] ) : ?>
			<tr><td align="center" style="padding:0 0 6px;font-family:<?php echo esc_attr( $sans ); ?>;font-size:11px;letter-spacing:.18em;text-transform:uppercase;color:<?php echo esc_attr( $s['muted'] ); ?>"><?php echo esc_html( wp_date( 'l, F j, Y' ) ); ?></td></tr>
			<tr><td align="center" style="padding:4px 0 10px;border-top:3px double <?php echo esc_attr( $s['ink'] ); ?>;border-bottom:1px solid <?php echo esc_attr( $s['ink'] ); ?>">
				<?php echo $logo ? $logo_tag( $logo, round( $lw * 0.9 ) ) : '<span style="font-family:' . esc_attr( $head ) . ';font-size:40px;font-weight:600;color:' . esc_attr( $s['ink'] ) . '">' . esc_html( $site ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput ?>
			</td></tr>
			<tr><td style="height:22px;font-size:0;line-height:0">&nbsp;</td></tr>
		<?php else : ?>
		<tr><td align="<?php echo esc_attr( $left ? 'left' : 'center' ); ?>" style="padding:<?php echo 'duotone' === $style ? '8px' : '0'; ?> <?php echo $left ? '4px' : '0'; ?> <?php echo 'clean' === $style ? '22' : ( $staff ? '14' : ( 'elegant' === $style ? '18' : ( 'duotone' === $style ? '34' : '26' ) ) ); ?>px">
			<?php echo $logo_out; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts. ?>
		</td></tr>
		<?php endif; ?>
		<?php if ( 'elegant' === $style ) : ?>
			<tr><td align="center" style="padding:0 0 22px;font-size:0;line-height:0">
				<table role="presentation" cellpadding="0" cellspacing="0" border="0" align="center"><tr>
					<td width="70" style="border-top:1px solid <?php echo esc_attr( $staff ? $sc : $ac ); ?>;font-size:0">&nbsp;</td>
					<td style="padding:0 12px;font-family:Georgia,serif;font-size:12px;line-height:12px;color:<?php echo esc_attr( $staff ? $sc : $ac ); ?>">&#9670;</td>
					<td width="70" style="border-top:1px solid <?php echo esc_attr( $staff ? $sc : $ac ); ?>;font-size:0">&nbsp;</td>
				</tr></table>
				<?php if ( $staff ) : ?>
					<div style="margin-top:14px;font-family:<?php echo esc_attr( $sans ); ?>;font-size:11px;line-height:1.4;font-weight:600;letter-spacing:.16em;text-transform:uppercase;color:<?php echo esc_attr( $sc ); ?>"><?php echo esc_html( $label ); ?></div>
				<?php endif; ?>
			</td></tr>
		<?php endif; ?>
		<?php if ( $staff && 'warm' === $style ) : ?>
			<tr><td align="center" style="padding:0 0 16px"><?php echo $pill; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts. ?></td></tr>
		<?php endif; ?>
		<?php if ( 'warm' === $style || ( $s['topbar'] && 'dashed' !== $s['topbar'] ) ) : ?>
			<?php $bar = $staff ? $sc : ( 'warm' === $style ? $ac : $s['topbar'] ); ?>
			<tr><td height="5" style="height:5px;line-height:5px;font-size:0;background:<?php echo esc_attr( $bar ); ?>;border-radius:<?php echo (int) $r; ?>px <?php echo (int) $r; ?>px 0 0" bgcolor="<?php echo esc_attr( $bar ); ?>">&nbsp;</td></tr>
			<tr><td class="tfm-card" bgcolor="<?php echo esc_attr( $s['card_bg'] ); ?>" style="<?php echo esc_attr( $card ); ?>;border:<?php echo esc_attr( $s['border'] ); ?>;border-top:0;border-radius:0 0 <?php echo (int) $r; ?>px <?php echo (int) $r; ?>px;box-shadow:<?php echo esc_attr( $s['shadow'] ); ?>">
			<?php if ( $staff && 'warm' !== $style ) : ?>
				<div style="font-family:<?php echo esc_attr( $sans ); ?>;font-size:11px;font-weight:600;letter-spacing:.14em;text-transform:uppercase;color:<?php echo esc_attr( $sc ); ?>;margin:0 0 12px">&#9679; <?php echo esc_html( $label ); ?></div>
			<?php endif; ?>
		<?php else : ?>
			<?php $tear = 'dashed' === $s['topbar'] ? ';border-top:2px dashed ' . $s['muted'] . ';border-bottom:2px dashed ' . $s['muted'] : ''; ?>
			<tr><td class="tfm-card" bgcolor="<?php echo esc_attr( $s['card_bg'] ); ?>" style="<?php echo esc_attr( $card ); ?>;border:<?php echo esc_attr( $s['border'] ); ?>;border-radius:<?php echo (int) $r; ?>px;box-shadow:<?php echo esc_attr( $s['shadow'] ); ?><?php echo esc_attr( $tear ); ?><?php echo 'elegant' === $style ? ';outline:1px solid #efe7da;outline-offset:6px' : ''; ?>">
			<?php if ( $staff && 'clean' !== $style && 'elegant' !== $style ) : ?>
				<div style="font-family:<?php echo esc_attr( $sans ); ?>;font-size:11px;font-weight:600;letter-spacing:.14em;text-transform:uppercase;color:<?php echo esc_attr( $sc ); ?>;margin:0 0 12px">&#9679; <?php echo esc_html( $label ); ?></div>
			<?php endif; ?>
			<?php if ( $staff && 'clean' === $style ) : ?>
				<div style="font-family:<?php echo esc_attr( $sans ); ?>;font-size:11px;font-weight:600;letter-spacing:.14em;text-transform:uppercase;color:<?php echo esc_attr( $sc ); ?>;margin:0 0 12px">&#9679; <?php echo esc_html( $label ); ?></div>
			<?php endif; ?>
		<?php endif; ?>
	<?php endif; ?>
			<?php echo str_replace( '{AC}', esc_attr( $staff ? $sc : $ac ), $body ); // phpcs:ignore WordPress.Security.EscapeOutput -- built and escaped by the sending plugin and tidy(). ?>
		</td></tr>
		<tr><td align="<?php echo esc_attr( in_array( $style, array( 'clean', 'corporate' ), true ) ? 'left' : 'center' ); ?>" style="padding:26px <?php echo 'clean' === $style ? '4px' : '24px'; ?> 6px;font-family:<?php echo esc_attr( $sans ); ?>;font-size:12px;line-height:1.7;color:<?php echo esc_attr( $s['muted'] ); ?>">
			<?php if ( $social ) : ?>
				<div style="margin:0 0 14px;font-size:13px"><?php echo $social; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in socials(). ?></div>
			<?php endif; ?>
			<?php if ( ! $staff ) : ?>
				<div style="font-family:<?php echo esc_attr( $head ); ?>;font-size:<?php echo $serif && 'clean' !== $style ? '17' : '13'; ?>px;font-weight:600;color:<?php echo esc_attr( $s['ink'] ); ?>;margin:0 0 4px"><?php echo esc_html( $site ); ?></div>
			<?php endif; ?>
			<?php echo $foot; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above. ?>
			<?php if ( $addr ) : ?>
				<div style="margin-top:4px"><?php echo esc_html( $addr ); ?></div>
			<?php endif; ?>
			<div style="margin-top:8px"><a href="<?php echo esc_url( $url ); ?>" style="color:<?php echo esc_attr( $s['muted'] ); ?>;text-decoration:underline"><?php echo esc_html( $host ); ?></a></div>
			<?php if ( $mp_footer ) : ?>
				<div style="margin-top:10px;color:<?php echo esc_attr( $s['muted'] ); ?>"><?php echo wp_kses_post( preg_replace( '#<a\s#i', '<a style="color:' . esc_attr( $s['muted'] ) . ';text-decoration:underline" ', str_replace( '&#124;', ' &nbsp;·&nbsp; ', $mp_footer ) ) ); ?></div>
			<?php endif; ?>
		</td></tr>
	</table>
</td></tr>
</table>
</body>
</html>
		<?php
		return (string) ob_get_clean();
	}

	/** Restyle the pieces each plugin puts in its emails so they suit the card. */
	private function tidy( $body, $c ) {
		$h1  = 'font-family:' . $c['head'] . ';font-size:' . (int) $c['h1'] . 'px;line-height:1.2;font-weight:600;color:' . $c['ink'] . ';margin:0 0 10px;letter-spacing:-.01em' . ( $c['center'] ? ';text-align:center' : '' ) . ( $c['h1x'] ?? '' );
		$h2  = 'font-family:' . $c['sans'] . ';font-size:15px;line-height:1.5;font-weight:400;color:' . $c['muted'] . ';margin:0' . ( $c['center'] ? ';text-align:center' : '' );
		$h23 = 'font-family:' . $c['head'] . ';font-size:19px;line-height:1.3;font-weight:600;color:' . $c['ink'] . ';margin:26px 0 10px';
		$rep = array(
			'#<div id="header"[^>]*>#i'                                 => '<div id="header" style="margin:0 0 ' . ( $c['ruled'] ? '26px;padding:0 0 22px;border-bottom:1px solid ' . $c['line'] : '18px;padding:0' ) . ';text-align:' . ( $c['center'] ? 'center' : 'left' ) . '">',
			'#<div id="body"[^>]*>#i'                                   => '<div id="body" style="text-align:left">',
			'#<h1(\s[^>]*)?>#i'                                         => '<h1 class="tfm-h1" style="' . $h1 . '">',
			'#<h2(\s[^>]*)?>#i'                                         => '<h2 style="' . $h23 . '">',
			'#<h3(\s[^>]*)?>#i'                                         => '<h3 style="' . $h23 . ';font-size:17px">',
			'#<div class="section" style="[^"]*">#i'                    => '<div class="section" style="display:block;margin:0 0 18px">',
			'#<table(?:\s+style="[^"]*")?\s+class="transaction"\s*>#i' => '<table class="transaction" role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;border-collapse:separate;border-spacing:0;background:' . $c['tbl'] . ';border:1px solid ' . $c['line'] . ';border-radius:' . (int) $c['r'] . 'px;margin:4px 0 22px">',
			'#<th style="text-align: ?left;?">#i'                       => '<th style="text-align:left;vertical-align:top;padding:11px 16px;font-weight:600;font-size:13px;color:' . $c['muted'] . ';border-bottom:1px solid ' . $c['line'] . ';width:36%">',
			'#<fieldset style="[^"]*" class="billing">#i'               => '<fieldset class="billing" style="border:0;border-top:1px solid ' . $c['line'] . ';margin:18px 0 0;padding:14px 0 0">',
			'#<legend>#i'                                               => '<legend style="font-size:11px;font-weight:600;letter-spacing:.12em;text-transform:uppercase;color:' . $c['muted'] . ';padding:0 8px 0 0">',
		);
		// A line right under the title inside a header block (MemberPress) is a subtitle, not a section heading.
		$body = preg_replace( array_keys( $rep ), array_values( $rep ), $body );
		if ( preg_match( '#<h1[^>]*>.*?</h1>\s*<h2 style="' . preg_quote( $h23, '#' ) . '">#is', $body ) && preg_match( '#<div id="header"#', $body ) ) {
			$body = preg_replace( '#(<h1[^>]*>.*?</h1>\s*)<h2 style="' . preg_quote( $h23, '#' ) . '">#is', '$1<h2 style="' . $h2 . '">', $body, 1 );
		}
		$body = preg_replace_callback(
			'#<table class="transaction".*?</table>#is',
			function ( $m ) use ( $c ) {
				return preg_replace( '#<td>#i', '<td style="padding:11px 16px;border-bottom:1px solid ' . $c['line'] . ';color:' . $c['ink'] . ';font-weight:600">', $m[0] );
			},
			$body
		);
		// Links without their own style, and bare addresses, in the accent colour.
		$body = preg_replace( '#<a\s(?![^>]*\bstyle=)#i', '<a style="color:' . $c['ac'] . ';font-weight:600;text-decoration:underline" ', $body );
		$body = preg_replace_callback(
			'#(?<![="\'>/])\bhttps?://[^\s<"\']+#i',
			function ( $m ) use ( $c ) {
				$u = rtrim( $m[0], '.,;:!?)' );
				return '<a href="' . esc_url( $u ) . '" style="color:' . $c['ac'] . ';font-weight:600;text-decoration:underline;word-break:break-all">' . esc_html( $u ) . '</a>' . substr( $m[0], strlen( $u ) );
			},
			$body
		);
		return $body;
	}

	/* ------------------------------------------------------------------ */
	/* Samples, preview, test send                                         */
	/* ------------------------------------------------------------------ */

	public static function sources() {
		return array(
			'mp' => 'MemberPress',
			'wp' => 'WordPress',
			'wc' => 'WooCommerce',
			'gf' => 'Gravity Forms',
			'wpf' => 'WPForms',
		);
	}

	/** A realistic message from each source, already processed the way the live filters would. */
	private function sample( $source, $staff ) {
		$site  = esc_html( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
		$login = esc_url( self::login_url() );
		switch ( $source ) {
			case 'wp':
				if ( $staff ) {
					return $this->text_to_html( "New user registration on your site {$site}:\n\nUsername: jrivera\n\nEmail: jamie@example.com\n", '[' . $site . '] New User Registration' );
				}
				return $this->text_to_html( "Someone has requested a password reset for the following account:\n\nSite Name: {$site}\n\nUsername: jrivera\n\nIf this was a mistake, ignore this email and nothing will happen.\n\nTo reset your password, visit the following address:\n\n" . wp_login_url() . "?action=rp&key=Xk3pQ9sLm2&login=jrivera\n\nThis password reset request originated from the IP address 203.0.113.24.", '[' . $site . '] Password Reset' );
			case 'wc':
				$row   = function ( $a, $b ) {
					return '<tr><td class="td" style="color:#636363;border:1px solid #e5e5e5;padding:12px;text-align:left">' . $a . '</td><td class="td" style="color:#636363;border:1px solid #e5e5e5;padding:12px;text-align:left">' . $b . '</td></tr>';
				};
				$table = '<h2 style="color:#7f54b3;display:block;font-size:18px;font-weight:bold;margin:0 0 18px">[Order #1042] (December 6, 2026)</h2><div style="margin-bottom:40px"><table class="td" cellspacing="0" cellpadding="6" border="1" style="color:#636363;border:1px solid #e5e5e5;width:100%;border-collapse:collapse"><thead><tr><th class="td" style="color:#636363;border:1px solid #e5e5e5;padding:12px;text-align:left">Product</th><th class="td" style="color:#636363;border:1px solid #e5e5e5;padding:12px;text-align:left">Price</th></tr></thead><tbody>'
					. $row( 'Jumpstart Course × 1', '$197.00' ) . $row( 'Parent Coach Session × 1', '$95.00' ) . '</tbody><tfoot>' . $row( '<strong>Total:</strong>', '<strong>$292.00</strong>' ) . '</tfoot></table></div>';
				return $staff
					? '<h1>New order: #1042</h1><p>You’ve received the following order from Jamie Rivera:</p>' . $table
					: '<h1>Thank you for your order</h1><p>Hi Jamie,</p><p>We’ve received your order #1042 and it’s now being processed:</p>' . $table . '<p>Thanks for shopping with us.</p>';
			case 'gf':
				$f   = function ( $l, $v ) {
					return '<tr bgcolor="#f4efe8"><td colspan="2"><font style="font-size:14px"><strong>' . $l . '</strong></font></td></tr><tr bgcolor="#FFFFFF"><td width="20">&nbsp;</td><td><font style="font-size:14px">' . $v . '</font></td></tr>';
				};
				$tbl = '<table width="99%" border="0" cellpadding="1" cellspacing="0" bgcolor="#efe7dc" style="border-radius:10px"><tr><td><table width="100%" border="0" cellpadding="5" cellspacing="0" bgcolor="#FFFFFF">' . $f( 'Name', 'Jamie Rivera' ) . $f( 'Email', 'jamie@example.com' ) . $f( 'How can we help?', 'I’d like to know more about the Jumpstart course for my 9-year-old.' ) . '</table></td></tr></table>';
				return $staff ? '<h1>New submission: Contact us</h1>' . $tbl : '<h1>Thanks for getting in touch</h1><p>Hi Jamie, we’ve received your message and will reply within two working days. Here’s a copy:</p>' . $tbl;
			case 'wpf':
				$f   = function ( $l, $v, $t = 'text' ) {
					return '<tr><td class="field-name"><strong>' . $l . '</strong></td></tr><tr class="field-' . $t . '"><td class="field-value">' . $v . '</td></tr>';
				};
				$all = $f( 'Name', 'Jamie Rivera', 'name' ) . $f( 'Email', 'jamie@example.com', 'email' ) . $f( 'Which programme?', 'Jumpstart (ages 7–10)', 'select' ) . $f( 'Message', 'Could we start in January? Our son is 9.', 'textarea' );
				return self::wpf_inner( $staff ? $all : 'Hi Jamie,<br><br>Thanks for your enquiry. We’ll be in touch within two working days. Here’s a copy of what you sent:<br>' . $all, $staff ? 'New enquiry: Programme interest' : 'We’ve received your enquiry' );
		}
		if ( $staff ) {
			return '<div id="header" style="width: 680px; padding: 0px; margin: 0 auto; text-align: left;"><h1 style="font-size: 30px; margin-bottom: 0;">New Signup</h1><h2 style="margin-top: 0; color: #999; font-weight: normal;">Jamie Rivera (jrivera)</h2></div>'
				. '<div id="body" style="width: 600px; background: white; padding: 40px; margin: 0 auto; text-align: left;"><div class="section" style="display: block; margin-bottom: 24px;">A new user just signed up on ' . $site . ':</div>'
				. '<table style="clear: both;" class="transaction"><tr><th style="text-align: left;">ID:</th><td>1482</td></tr><tr><th style="text-align: left;">Name:</th><td>Jamie Rivera</td></tr><tr><th style="text-align: left;">Email:</th><td>jamie@example.com</td></tr><tr><th style="text-align: left;">Login:</th><td>jrivera</td></tr><tr><th style="text-align: left;">IP:</th><td>203.0.113.24</td></tr></table></div>';
		}
		return '<div id="header" style="width: 680px; padding: 0px; margin: 0 auto; text-align: left;"><h1 style="font-size: 30px; margin-bottom:4px;">Welcome Jamie!</h1></div>'
			. '<div id="body" style="width: 600px; background: white; padding: 40px; margin: 0 auto; text-align: left;"><div id="receipt">'
			. '<div class="section" style="display: block; margin-bottom: 24px;">You can login here: ' . $login . '</div>'
			. '<div class="section" style="display: block; margin-bottom: 24px;">Using this username and password:</div>'
			. '<div class="section" style="display: block; margin-bottom: 24px;"><table style="clear: both;" class="transaction"><tr><th style="text-align: left;">Username:</th><td>jrivera</td></tr><tr><th style="text-align: left;">Password:</th><td>*** Password you set during signup ***</td></tr></table></div>'
			. '<div class="section" style="display: block; margin-bottom: 24px;">Cheers!</div><div class="section" style="display: block; margin-bottom: 24px;">The ' . $site . ' Team</div></div></div>'
			. '<div id="footer" style="width: 680px; padding: 0; margin: 0 auto; text-align: center;"><a href="' . esc_url( home_url( '/privacy-policy/' ) ) . '">Privacy Policy</a></div>';
	}

	public function ajax_preview() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( '', 403 );
		}
		check_ajax_referer( 'tf_mpe_preview' );
		$style  = isset( $_GET['style'] ) ? sanitize_key( wp_unslash( $_GET['style'] ) ) : '';
		$source = isset( $_GET['source'] ) ? sanitize_key( wp_unslash( $_GET['source'] ) ) : 'mp';
		$staff  = ! empty( $_GET['staff'] );
		header( 'Content-Type: text/html; charset=utf-8' );
		echo $this->render( $this->sample( isset( self::sources()[ $source ] ) ? $source : 'mp', $staff ), $staff, isset( self::styles()[ $style ] ) ? $style : null ); // phpcs:ignore WordPress.Security.EscapeOutput -- a whole email page built from escaped parts.
		exit;
	}

	public function render_custom( $field, $name, $value ) {
		if ( 'preview' !== $field['key'] ) {
			return;
		}
		$base = add_query_arg( array( 'action' => 'tf_mpe_preview', '_wpnonce' => wp_create_nonce( 'tf_mpe_preview' ) ), admin_url( 'admin-ajax.php' ) );
		$test = wp_nonce_url( admin_url( 'admin-post.php?action=tf_mpe_test' ), 'tf_mpe_test' );
		?>
		<div class="tfb-preview tfm-preview" data-base="<?php echo esc_url( $base ); ?>">
			<div class="tfb-tabs" style="flex-wrap:wrap">
				<?php foreach ( self::sources() as $k => $l ) : ?>
					<button type="button" class="tfb-tab tfm-src<?php echo 'mp' === $k ? ' is-on' : ''; ?>" data-src="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $l ); ?></button>
				<?php endforeach; ?>
			</div>
			<div class="tfb-tabs">
				<button type="button" class="tfb-tab tfm-kind is-on" data-staff="0"><?php esc_html_e( 'Member / customer', 'terra-firma' ); ?></button>
				<button type="button" class="tfb-tab tfm-kind" data-staff="1"><?php esc_html_e( 'Staff notice', 'terra-firma' ); ?></button>
				<a class="tfb-live" style="text-decoration:none" href="<?php echo esc_url( $test ); ?>"><?php esc_html_e( 'Email me samples →', 'terra-firma' ); ?></a>
			</div>
			<div class="tfb-screen"><div class="tfb-chrome"><span></span><span></span><span></span></div>
				<iframe class="tfm-frame" title="<?php esc_attr_e( 'Email preview', 'terra-firma' ); ?>" style="width:100%;height:680px;border:0;display:block;background:#fff"></iframe>
			</div>
			<p class="tf-muted tf-small"><?php esc_html_e( 'Switch templates to compare them. Logo, colour and footer changes show after you save.', 'terra-firma' ); ?></p>
		</div>
		<script>
		( function () {
			function show( box ) {
				var form = box.closest( 'form' ), sel = form ? form.querySelector( 'select[name$="[style]"]' ) : null;
				var src = box.querySelector( '.tfm-src.is-on' ).getAttribute( 'data-src' ), st = box.querySelector( '.tfm-kind.is-on' ).getAttribute( 'data-staff' );
				box.querySelector( '.tfm-frame' ).src = box.getAttribute( 'data-base' ) + '&style=' + encodeURIComponent( sel ? sel.value : '' ) + '&source=' + src + '&staff=' + st;
			}
			function init() { document.querySelectorAll( '.tf-drawer .tfm-preview' ).forEach( function ( b ) { if ( ! b.dataset.ready ) { b.dataset.ready = 1; show( b ); } } ); }
			document.addEventListener( 'click', function ( e ) {
				var t = e.target.closest( '.tfm-preview .tfm-src, .tfm-preview .tfm-kind' );
				if ( t ) {
					var box = t.closest( '.tfm-preview' ), grp = t.classList.contains( 'tfm-src' ) ? '.tfm-src' : '.tfm-kind';
					box.querySelectorAll( grp ).forEach( function ( b ) { b.classList.toggle( 'is-on', b === t ); } );
					show( box );
					return;
				}
				if ( e.target.closest( '.tf-open, .tf-switch' ) ) { setTimeout( init, 80 ); }
			} );
			document.addEventListener( 'change', function ( e ) {
				if ( ! e.target.matches( 'select[name$="[style]"]' ) ) { return; }
				var box = e.target.closest( 'form' ) && e.target.closest( 'form' ).querySelector( '.tfm-preview' );
				if ( box ) { show( box ); }
			} );
			if ( window.jQuery ) { jQuery( document ).on( 'tf:drawer-open', function ( ev, id ) { if ( id === 'memberpress_emails' ) { setTimeout( init, 30 ); } } ); }
			setTimeout( init, 300 );
		} )();
		</script>
		<?php
	}

	public function notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$r = isset( $_GET['tf_mpe'] ) ? sanitize_key( wp_unslash( $_GET['tf_mpe'] ) ) : '';
		if ( 'sent' === $r ) {
			/* translators: %s: email */
			echo '<div class="notice notice-success is-dismissible tf-keep"><p>' . esc_html( sprintf( __( 'Sample emails were sent to %s, one for each kind of email that’s switched on, in the template you’ve saved.', 'terra-firma' ), wp_get_current_user()->user_email ) ) . '</p></div>';
		} elseif ( 'failed' === $r ) {
			echo '<div class="notice notice-error is-dismissible tf-keep"><p>' . esc_html__( 'The sample emails couldn’t be sent. Check Terra Firma → Email.', 'terra-firma' ) . '</p></div>';
		}
	}

	public function send_test() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ) );
		}
		check_admin_referer( 'tf_mpe_test' );
		$to      = wp_get_current_user()->user_email;
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		$ok      = true;
		$on      = array_filter(
			array(
				'mp' => (bool) $this->get( 'mp_on', true ),
				'wp' => (bool) $this->get( 'wp_on', false ),
				'wc' => (bool) $this->get( 'wc_on', false ),
				'gf' => (bool) $this->get( 'gf_on', false ),
				'wpf' => (bool) $this->get( 'wpf_on', false ),
			)
		);
		if ( ! $on ) {
			$on = array( 'mp' => true );
		}
		foreach ( array_keys( $on ) as $src ) {
			$label = self::sources()[ $src ];
			foreach ( array( false, true ) as $staff ) {
				/* translators: 1: source 2: kind */
				$subject = sprintf( __( '[Sample] %1$s — %2$s', 'terra-firma' ), $label, $staff ? __( 'staff notice', 'terra-firma' ) : __( 'member email', 'terra-firma' ) );
				$ok      = wp_mail( $to, $subject, $this->render( $this->sample( $src, $staff ), $staff ), $headers ) && $ok;
			}
		}
		wp_safe_redirect( add_query_arg( 'tf_mpe', $ok ? 'sent' : 'failed', admin_url( 'admin.php?page=terra-firma-modules' ) ) . '#module-memberpress_emails' );
		exit;
	}
}

return new TF_Mod_MemberPress_Emails();

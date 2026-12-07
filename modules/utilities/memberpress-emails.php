<?php
/**
 * Branded MemberPress emails: replaces MemberPress's plain grey wrapper (used by every email that has
 * "Use default template" ticked) with a modern, mobile-friendly design in the site's colours and logo.
 * Member emails and staff notices get slightly different looks so the team can tell them apart.
 */

defined( 'ABSPATH' ) || exit;

class TF_Mod_MemberPress_Emails extends TF_Module {

	public $id       = 'memberpress_emails';
	public $category = 'utilities';
	public $wide     = true;

	/** Class of the MemberPress email being sent (Admin… = staff notice). */
	private static $current = '';

	public function title() {
		return __( 'Branded MemberPress Emails', 'terra-firma' );
	}

	public function description() {
		return __( 'Gives every MemberPress email (welcome, receipts, renewals, staff notices) a modern design with your logo and colours. Works on phones and in Gmail, Outlook and Apple Mail.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 'preview', 'type' => 'custom', 'label' => '', 'default' => '' ),
			array( 'key' => 'style', 'type' => 'select', 'label' => __( 'Design', 'terra-firma' ), 'default' => 'warm', 'options' => self::styles() ),
			array( 'key' => 'logo', 'type' => 'image', 'label' => __( 'Logo', 'terra-firma' ), 'default' => '', 'description' => __( 'A wide logo looks best. Blank uses the Login & Admin Theme logo, then your theme’s logo.', 'terra-firma' ) ),
			array( 'key' => 'logo_light', 'type' => 'image', 'label' => __( 'Light logo for the Banner design', 'terra-firma' ), 'default' => '', 'description' => __( 'A white or light version of your logo for the dark header. Blank uses the Login & Admin Theme’s dark-background logo, or puts your main logo on a white tile.', 'terra-firma' ) ),
			array( 'key' => 'logo_width', 'type' => 'number', 'label' => __( 'Logo width (px)', 'terra-firma' ), 'default' => 240, 'min' => 80, 'max' => 400 ),
			array( 'key' => 'accent', 'type' => 'color', 'label' => __( 'Accent colour (links, buttons, top border)', 'terra-firma' ), 'default' => '#a15547' ),
			array( 'key' => 'background', 'type' => 'color', 'label' => __( 'Background colour (Warm design)', 'terra-firma' ), 'default' => '#f6f3ee' ),
			array( 'key' => 'staff_color', 'type' => 'color', 'label' => __( 'Staff notice colour', 'terra-firma' ), 'default' => '#7a6a5c' ),
			array( 'key' => 'heading_font', 'type' => 'select', 'label' => __( 'Headings', 'terra-firma' ), 'default' => 'serif', 'options' => array( 'serif' => __( 'Elegant serif (Cormorant Garamond, then Georgia)', 'terra-firma' ), 'sans' => __( 'Clean sans-serif', 'terra-firma' ) ) ),
			array( 'key' => 'login_url', 'type' => 'url', 'label' => __( 'Member login page address', 'terra-firma' ), 'default' => '', 'placeholder' => self::mp_login_url(), 'description' => __( 'Blank uses the login page set in MemberPress → Settings → Pages. Fill this in to send members somewhere else; it replaces the login link in every MemberPress email.', 'terra-firma' ) ),
			array( 'key' => 'staff_label', 'type' => 'text', 'label' => __( 'Label on staff notices', 'terra-firma' ), 'default' => __( 'Team notification', 'terra-firma' ) ),
			array( 'key' => 'footer', 'type' => 'textarea', 'rows' => 3, 'label' => __( 'Footer for member emails', 'terra-firma' ), 'default' => '{tagline}', 'description' => __( 'You can use {site}, {tagline} and {url}. MemberPress’s own links (privacy policy, unsubscribe) are added underneath.', 'terra-firma' ) ),
		);
	}

	public function __construct() {
		// The sample button must work before the module is switched on (it only emails the admin).
		add_action( 'admin_post_tf_mpe_test', array( $this, 'send_test' ) );
		add_action( 'terra_firma_settings_notices', array( $this, 'notice' ) );
	}

	public function notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$r = isset( $_GET['tf_mpe'] ) ? sanitize_key( wp_unslash( $_GET['tf_mpe'] ) ) : '';
		if ( 'sent' === $r ) {
			/* translators: %s: email */
			echo '<div class="notice notice-success is-dismissible tf-keep"><p>' . esc_html( sprintf( __( 'Two sample emails were sent to %s: a member email and a staff notice, in the design you’ve saved.', 'terra-firma' ), wp_get_current_user()->user_email ) ) . '</p></div>';
		} elseif ( 'failed' === $r ) {
			echo '<div class="notice notice-error is-dismissible tf-keep"><p>' . esc_html__( 'The sample emails couldn’t be sent. Check Terra Firma → Email.', 'terra-firma' ) . '</p></div>';
		}
	}

	public function init() {
		add_filter( 'mepr_email_send_params', array( __CLASS__, 'remember' ), 10, 2 );
		add_filter( 'mepr_view_get_string_/emails/template', array( $this, 'wrap' ), 20, 2 );
	}

	public static function remember( $values, $email = null ) {
		self::$current = is_object( $email ) ? get_class( $email ) : '';
		$own           = trim( (string) TF_Settings::get_value( 'memberpress_emails', 'login_url', '' ) );
		if ( '' !== $own && is_array( $values ) && array_key_exists( 'login_page', $values ) ) {
			$values['login_page'] = esc_url_raw( $own );
		}
		return $values;
	}

	public function wrap( $view, $vars ) {
		if ( ! isset( $vars['body'] ) ) {
			return $view;
		}
		$staff = 0 === strpos( self::$current, 'MeprAdmin' );
		return $this->render( (string) $vars['body'], $staff );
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

	private static function darken( $hex, $amt ) {
		$hex = ltrim( $hex, '#' );
		$o   = '#';
		for ( $i = 0; $i < 3; $i++ ) {
			$o .= sprintf( '%02x', (int) round( hexdec( substr( $hex, $i * 2, 2 ) ) * ( 1 - $amt ) ) );
		}
		return $o;
	}

	private static function hex( $v, $d ) {
		$v = sanitize_hex_color( (string) $v );
		return $v ? $v : $d;
	}

	public static function styles() {
		return array(
			'warm'   => __( 'Warm — cream background, card with a coloured top edge, elegant headings', 'terra-firma' ),
			'clean'  => __( 'Clean — white, minimal, left-aligned, like a note from a person', 'terra-firma' ),
			'banner' => __( 'Banner — a dark header band with your light logo, bold and modern', 'terra-firma' ),
		);
	}

	private function light_logo() {
		$l = (string) $this->get( 'logo_light', '' );
		if ( $l ) {
			return $l;
		}
		return (string) TF_Settings::get_value( 'brand_theme', 'logo_alt', '' );
	}

	/**
	 * The full email. $body is MemberPress's HTML for one email (its own inline styles are tidied up so
	 * they sit nicely in the card).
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

		// Each look: page colour, card, text colours, table and heading sizes.
		$s = array(
			'bg'      => self::hex( $this->get( 'background', '#f6f3ee' ), '#f6f3ee' ),
			'ink'     => '#2b211b',
			'text'    => '#4a3f37',
			'muted'   => '#8a7a6d',
			'line'    => '#efe7dc',
			'tbl'     => '#faf7f2',
			'radius'  => 16,
			'shadow'  => '0 1px 2px rgba(60,40,20,.05),0 12px 32px -12px rgba(60,40,20,.15)',
			'border'  => 'none',
			'h1'      => $serif ? 30 : 26,
			'align'   => 'center',
			'pad'     => '40px 46px 42px',
		);
		if ( 'clean' === $style ) {
			$head = $sans;
			$s    = array_merge( $s, array( 'bg' => '#ffffff', 'ink' => '#111827', 'text' => '#374151', 'muted' => '#6b7280', 'line' => '#eceef1', 'tbl' => '#f8f9fa', 'radius' => 10, 'shadow' => 'none', 'border' => '1px solid #e5e7eb', 'h1' => 24, 'align' => 'left', 'pad' => '36px 40px 38px' ) );
		} elseif ( 'banner' === $style ) {
			$s = array_merge( $s, array( 'bg' => '#efece8', 'tbl' => '#f7f4f0', 'radius' => 14, 'shadow' => '0 18px 40px -18px rgba(30,20,10,.35)', 'pad' => '40px 46px 44px' ) );
		}
		if ( $staff ) {
			$lw = (int) round( $lw * 0.8 );
		}
		$band  = $staff ? self::darken( $sc, .45 ) : '#2b211b';
		$light = $this->light_logo();

		// MemberPress footer links (privacy, unsubscribe) move into our footer.
		$mp_footer = '';
		if ( preg_match( '#<div id="footer"[^>]*>(.*?)</div>#is', $body, $m ) ) {
			$mp_footer = trim( $m[1] );
			$body      = str_replace( $m[0], '', $body );
		}
		$body = $this->tidy(
			$body,
			array(
				'ac'    => $ac,
				'head'  => $head,
				'ink'   => $s['ink'],
				'muted' => $s['muted'],
				'line'  => $s['line'],
				'sans'  => $sans,
				'tbl'   => $s['tbl'],
				'h1'    => $s['h1'],
				'r'     => max( 6, $s['radius'] - 4 ),
				'ruled' => 'clean' !== $style,
			)
		);

		$pre = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( preg_replace( '#<(h1|h2)[^>]*>.*?</\1>#is', '', $body ) ) ) );
		$pre = function_exists( 'mb_substr' ) ? mb_substr( $pre, 0, 110 ) : substr( $pre, 0, 110 );

		$foot = $staff
			/* translators: %s: site */
			? sprintf( __( 'Sent to the %s team by MemberPress.', 'terra-firma' ), $site )
			: strtr( (string) $this->get( 'footer', '{tagline}' ), array( '{site}' => $site, '{tagline}' => $tag, '{url}' => home_url( '/' ) ) );
		$foot  = nl2br( esc_html( $foot ) );
		$url   = home_url( '/' );
		$host  = wp_parse_url( $url, PHP_URL_HOST );
		$label = (string) $this->get( 'staff_label', __( 'Team notification', 'terra-firma' ) );
		$bgc   = $s['bg'];
		$r     = (int) $s['radius'];
		$card  = 'background:#ffffff;padding:' . $s['pad'] . ';font-family:' . $sans . ';font-size:15px;line-height:1.65;color:' . $s['text'] . ';text-align:left';

		ob_start();
		?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>" xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="x-apple-disable-message-reformatting">
<meta name="color-scheme" content="light">
<meta name="supported-color-schemes" content="light">
<title><?php echo esc_html( $site ); ?></title>
<style>
	@import url('https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600&family=Open+Sans:wght@400;600&display=swap');
	body{margin:0;padding:0;width:100%!important;-webkit-text-size-adjust:100%}
	table{border-collapse:collapse}img{border:0;line-height:100%;outline:none;text-decoration:none;max-width:100%;height:auto}
	a{color:<?php echo esc_html( $ac ); ?>}
	.tfm-card p{margin:0 0 16px}
	@media (max-width:620px){.tfm-card{padding:28px 22px!important}.tfm-wrap{padding:18px 10px!important}.tfm-h1{font-size:25px!important}.tfm-band{padding:26px 20px!important}}
</style>
<!--[if mso]><style>.tfm-card,.tfm-card td,.tfm-card th{font-family:Arial,sans-serif!important}</style><![endif]-->
</head>
<body style="margin:0;padding:0;background:<?php echo esc_attr( $bgc ); ?>" bgcolor="<?php echo esc_attr( $bgc ); ?>">
<div style="display:none;max-height:0;overflow:hidden;mso-hide:all;font-size:1px;line-height:1px;color:<?php echo esc_attr( $bgc ); ?>"><?php echo esc_html( $pre ); ?>&#8202;&zwnj;&nbsp;&#8202;&zwnj;&nbsp;&#8202;&zwnj;&nbsp;</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:<?php echo esc_attr( $bgc ); ?>" bgcolor="<?php echo esc_attr( $bgc ); ?>">
<tr><td align="center" class="tfm-wrap" style="padding:<?php echo 'clean' === $style ? '28px 16px' : '36px 16px'; ?>">
	<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px">
	<?php if ( 'banner' === $style ) : ?>
		<tr><td align="center" class="tfm-band" bgcolor="<?php echo esc_attr( $band ); ?>" style="background:<?php echo esc_attr( $band ); ?>;border-radius:<?php echo (int) $r; ?>px <?php echo (int) $r; ?>px 0 0;padding:30px 40px <?php echo $staff ? '22' : '30'; ?>px">
			<a href="<?php echo esc_url( $url ); ?>" target="_blank" style="text-decoration:none">
			<?php if ( $light ) : ?>
				<img src="<?php echo esc_url( $light ); ?>" width="<?php echo (int) $lw; ?>" alt="<?php echo esc_attr( $site ); ?>" style="display:block;width:<?php echo (int) $lw; ?>px;max-width:100%;height:auto;margin:0 auto">
			<?php elseif ( $logo ) : ?>
				<span style="display:inline-block;background:#ffffff;border-radius:10px;padding:10px 16px"><img src="<?php echo esc_url( $logo ); ?>" width="<?php echo (int) round( $lw * 0.85 ); ?>" alt="<?php echo esc_attr( $site ); ?>" style="display:block;width:<?php echo (int) round( $lw * 0.85 ); ?>px;max-width:100%;height:auto"></span>
			<?php else : ?>
				<span style="font-family:<?php echo esc_attr( $head ); ?>;font-size:26px;color:#ffffff"><?php echo esc_html( $site ); ?></span>
			<?php endif; ?>
			</a>
			<?php if ( $staff ) : ?>
				<div style="margin-top:14px;font-family:<?php echo esc_attr( $sans ); ?>;font-size:11px;font-weight:600;letter-spacing:.16em;text-transform:uppercase;color:rgba(255,255,255,.82)"><?php echo esc_html( $label ); ?></div>
			<?php endif; ?>
		</td></tr>
		<tr><td height="4" style="height:4px;line-height:4px;font-size:0;background:<?php echo esc_attr( $ac ); ?>" bgcolor="<?php echo esc_attr( $ac ); ?>">&nbsp;</td></tr>
		<tr><td class="tfm-card" bgcolor="#ffffff" style="<?php echo esc_attr( $card ); ?>;border-radius:0 0 <?php echo (int) $r; ?>px <?php echo (int) $r; ?>px;box-shadow:<?php echo esc_attr( $s['shadow'] ); ?>">
	<?php else : ?>
		<tr><td align="<?php echo esc_attr( $s['align'] ); ?>" style="padding:0 <?php echo 'clean' === $style ? '4px' : '0'; ?> <?php echo 'clean' === $style ? '22' : ( $staff ? '14' : '26' ); ?>px">
			<?php if ( $logo ) : ?>
				<a href="<?php echo esc_url( $url ); ?>" target="_blank" style="text-decoration:none;display:inline-block"><img src="<?php echo esc_url( $logo ); ?>" width="<?php echo (int) ( 'clean' === $style ? round( $lw * 0.8 ) : $lw ); ?>" alt="<?php echo esc_attr( $site ); ?>" style="display:block;width:<?php echo (int) ( 'clean' === $style ? round( $lw * 0.8 ) : $lw ); ?>px;max-width:100%;height:auto"></a>
			<?php else : ?>
				<a href="<?php echo esc_url( $url ); ?>" style="font-family:<?php echo esc_attr( $head ); ?>;font-size:24px;color:<?php echo esc_attr( $s['ink'] ); ?>;text-decoration:none"><?php echo esc_html( $site ); ?></a>
			<?php endif; ?>
		</td></tr>
		<?php if ( $staff && 'warm' === $style ) : ?>
			<tr><td align="center" style="padding:0 0 16px">
				<span style="display:inline-block;font-family:<?php echo esc_attr( $sans ); ?>;font-size:11px;font-weight:600;letter-spacing:.14em;text-transform:uppercase;color:#ffffff;background:<?php echo esc_attr( $sc ); ?>;border-radius:999px;padding:6px 14px"><?php echo esc_html( $label ); ?></span>
			</td></tr>
		<?php endif; ?>
		<?php if ( 'warm' === $style ) : ?>
			<tr><td height="5" style="height:5px;line-height:5px;font-size:0;background:<?php echo esc_attr( $staff ? $sc : $ac ); ?>;border-radius:<?php echo (int) $r; ?>px <?php echo (int) $r; ?>px 0 0" bgcolor="<?php echo esc_attr( $staff ? $sc : $ac ); ?>">&nbsp;</td></tr>
			<tr><td class="tfm-card" bgcolor="#ffffff" style="<?php echo esc_attr( $card ); ?>;border-radius:0 0 <?php echo (int) $r; ?>px <?php echo (int) $r; ?>px;box-shadow:<?php echo esc_attr( $s['shadow'] ); ?>">
		<?php else : ?>
			<tr><td class="tfm-card" bgcolor="#ffffff" style="<?php echo esc_attr( $card ); ?>;border:<?php echo esc_attr( $s['border'] ); ?>;border-radius:<?php echo (int) $r; ?>px">
			<?php if ( $staff ) : ?>
				<div style="font-family:<?php echo esc_attr( $sans ); ?>;font-size:11px;font-weight:600;letter-spacing:.14em;text-transform:uppercase;color:<?php echo esc_attr( $sc ); ?>;margin:0 0 12px">&#9679; <?php echo esc_html( $label ); ?></div>
			<?php endif; ?>
		<?php endif; ?>
	<?php endif; ?>
			<?php echo $body; // phpcs:ignore WordPress.Security.EscapeOutput -- MemberPress already built and escaped this content. ?>
		</td></tr>
		<tr><td align="<?php echo esc_attr( $s['align'] ); ?>" style="padding:26px <?php echo 'clean' === $style ? '4px' : '24px'; ?> 6px;font-family:<?php echo esc_attr( $sans ); ?>;font-size:12px;line-height:1.7;color:<?php echo esc_attr( $s['muted'] ); ?>">
			<?php if ( ! $staff ) : ?>
				<div style="font-family:<?php echo esc_attr( $head ); ?>;font-size:<?php echo $serif && 'clean' !== $style ? '17' : '13'; ?>px;font-weight:600;color:<?php echo esc_attr( $s['ink'] ); ?>;margin:0 0 4px"><?php echo esc_html( $site ); ?></div>
			<?php endif; ?>
			<?php echo $foot; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above. ?>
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

	/** Restyle the pieces MemberPress puts in every email so they suit the card. */
	private function tidy( $body, $c ) {
		$h1   = 'font-family:' . $c['head'] . ';font-size:' . (int) $c['h1'] . 'px;line-height:1.2;font-weight:600;color:' . $c['ink'] . ';margin:0 0 6px;letter-spacing:-.01em';
		$h2   = 'font-family:' . $c['sans'] . ';font-size:15px;line-height:1.5;font-weight:400;color:' . $c['muted'] . ';margin:0';
		$rep  = array(
			'#<div id="header"[^>]*>#i'                                   => '<div id="header" style="margin:0 0 ' . ( $c['ruled'] ? '26px;padding:0 0 22px;border-bottom:1px solid ' . $c['line'] : '18px;padding:0' ) . ';text-align:left">',
			'#<div id="body"[^>]*>#i'                                     => '<div id="body" style="text-align:left">',
			'#<h1(\s[^>]*)?>#i'                                           => '<h1 class="tfm-h1" style="' . $h1 . '">',
			'#<h2(\s[^>]*)?>#i'                                           => '<h2 style="' . $h2 . '">',
			'#<div class="section" style="[^"]*">#i'                      => '<div class="section" style="display:block;margin:0 0 18px">',
			'#<table(?:\s+style="[^"]*")?\s+class="transaction"\s*>#i'   => '<table class="transaction" role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;border-collapse:separate;border-spacing:0;background:' . $c['tbl'] . ';border:1px solid ' . $c['line'] . ';border-radius:' . (int) $c['r'] . 'px;margin:4px 0 22px">',
			'#<th style="text-align: ?left;?">#i'                         => '<th style="text-align:left;vertical-align:top;padding:11px 16px;font-weight:600;font-size:13px;color:' . $c['muted'] . ';border-bottom:1px solid ' . $c['line'] . ';width:36%">',
			'#<fieldset style="[^"]*" class="billing">#i'                 => '<fieldset class="billing" style="border:0;border-top:1px solid ' . $c['line'] . ';margin:18px 0 0;padding:14px 0 0">',
			'#<legend>#i'                                                 => '<legend style="font-size:11px;font-weight:600;letter-spacing:.12em;text-transform:uppercase;color:' . $c['muted'] . ';padding:0 8px 0 0">',
		);
		$body = preg_replace( array_keys( $rep ), array_values( $rep ), $body );
		// Bare cells inside the transaction tables.
		$body = preg_replace_callback(
			'#<table class="transaction".*?</table>#is',
			function ( $m ) use ( $c ) {
				return preg_replace( '#<td>#i', '<td style="padding:11px 16px;border-bottom:1px solid ' . $c['line'] . ';color:#2b211b;font-weight:600">', $m[0] );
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
	/* Preview + test send                                                 */
	/* ------------------------------------------------------------------ */

	/** The member login page: the address set here, else MemberPress's (Settings → Pages), else WordPress's. */
	public static function login_url() {
		$own = trim( (string) TF_Settings::get_value( 'memberpress_emails', 'login_url', '' ) );
		return '' !== $own ? $own : self::mp_login_url();
	}

	/** The login page MemberPress itself uses. */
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

	private function sample( $staff ) {
		$site = esc_html( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
		$url  = esc_url( self::login_url() );
		if ( $staff ) {
			return '<div id="header" style="width: 680px; padding: 0px; margin: 0 auto; text-align: left;"><h1 style="font-size: 30px; margin-bottom: 0;">New Signup</h1><h2 style="margin-top: 0; color: #999; font-weight: normal;">Jamie Rivera (jrivera)</h2></div>'
				. '<div id="body" style="width: 600px; background: white; padding: 40px; margin: 0 auto; text-align: left;"><div class="section" style="display: block; margin-bottom: 24px;">A new user just signed up on ' . $site . ':</div>'
				. '<table style="clear: both;" class="transaction"><tr><th style="text-align: left;">ID:</th><td>1482</td></tr><tr><th style="text-align: left;">Name:</th><td>Jamie Rivera</td></tr><tr><th style="text-align: left;">Email:</th><td>jamie@example.com</td></tr><tr><th style="text-align: left;">Login:</th><td>jrivera</td></tr><tr><th style="text-align: left;">IP:</th><td>203.0.113.24</td></tr></table></div>';
		}
		return '<div id="header" style="width: 680px; padding: 0px; margin: 0 auto; text-align: left;"><h1 style="font-size: 30px; margin-bottom:4px;">Welcome Jamie!</h1></div>'
			. '<div id="body" style="width: 600px; background: white; padding: 40px; margin: 0 auto; text-align: left;"><div id="receipt">'
			. '<div class="section" style="display: block; margin-bottom: 24px;">You can login here: ' . $url . '</div>'
			. '<div class="section" style="display: block; margin-bottom: 24px;">Using this username and password:</div>'
			. '<div class="section" style="display: block; margin-bottom: 24px;"><table style="clear: both;" class="transaction"><tr><th style="text-align: left;">Username:</th><td>jrivera</td></tr><tr><th style="text-align: left;">Password:</th><td>*** Password you set during signup ***</td></tr></table></div>'
			. '<div class="section" style="display: block; margin-bottom: 24px;">Cheers!</div><div class="section" style="display: block; margin-bottom: 24px;">The ' . $site . ' Team</div></div></div>'
			. '<div id="footer" style="width: 680px; padding: 0; margin: 0 auto; text-align: center;"><a href="' . esc_url( home_url( '/privacy-policy/' ) ) . '">Privacy Policy</a></div>';
	}

	public function render_custom( $field, $name, $value ) {
		if ( 'preview' !== $field['key'] ) {
			return;
		}
		if ( ! class_exists( 'MeprView' ) ) {
			echo '<div class="tf-alert tf-alert-info">' . esc_html__( 'MemberPress isn’t active on this site, so there’s nothing to restyle yet.', 'terra-firma' ) . '</div>';
		}
		$cur  = (string) $this->get( 'style', 'warm' );
		$docs = array();
		foreach ( array_keys( self::styles() ) as $st ) {
			$docs[ $st . '-member' ] = $this->render( $this->sample( false ), false, $st );
			$docs[ $st . '-staff' ]  = $this->render( $this->sample( true ), true, $st );
		}
		$test = wp_nonce_url( admin_url( 'admin-post.php?action=tf_mpe_test' ), 'tf_mpe_test' );
		?>
		<div class="tfb-preview tfm-preview">
			<div class="tfb-tabs">
				<button type="button" class="tfb-tab is-on" data-mpe="member"><?php esc_html_e( 'Member email', 'terra-firma' ); ?></button>
				<button type="button" class="tfb-tab" data-mpe="staff"><?php esc_html_e( 'Staff notice', 'terra-firma' ); ?></button>
				<a class="tfb-live" style="text-decoration:none" href="<?php echo esc_url( $test ); ?>"><?php esc_html_e( 'Email me both samples →', 'terra-firma' ); ?></a>
			</div>
			<div class="tfb-screen"><div class="tfb-chrome"><span></span><span></span><span></span></div>
				<iframe class="tfm-frame" title="<?php esc_attr_e( 'Email preview', 'terra-firma' ); ?>" style="width:100%;height:660px;border:0;display:block;background:#fff" srcdoc="<?php echo esc_attr( $docs[ ( isset( self::styles()[ $cur ] ) ? $cur : 'warm' ) . '-member' ] ); ?>"
				<?php
				foreach ( $docs as $k => $html ) {
					echo ' data-' . esc_attr( $k ) . '="' . esc_attr( $html ) . '"';
				}
				?>
				></iframe>
			</div>
			<p class="tf-muted tf-small"><?php esc_html_e( 'Switch designs to compare them. Logo, colour and footer changes show after you save; the samples use your saved settings.', 'terra-firma' ); ?></p>
		</div>
		<script>
		( function () {
			function show( box ) {
				var f = box.querySelector( '.tfm-frame' ), form = box.closest( 'form' );
				var sel = form ? form.querySelector( 'select[name$="[style]"]' ) : null;
				var kind = box.querySelector( '.tfb-tab.is-on' ).getAttribute( 'data-mpe' );
				var doc = f.getAttribute( 'data-' + ( sel ? sel.value : 'warm' ) + '-' + kind );
				if ( doc ) { f.srcdoc = doc; }
			}
			document.addEventListener( 'click', function ( e ) {
				var t = e.target.closest( '.tfm-preview .tfb-tab' ); if ( ! t ) { return; }
				var box = t.closest( '.tfm-preview' );
				box.querySelectorAll( '.tfb-tab' ).forEach( function ( b ) { b.classList.toggle( 'is-on', b === t ); } );
				show( box );
			} );
			document.addEventListener( 'change', function ( e ) {
				if ( ! e.target.matches( 'select[name$="[style]"]' ) ) { return; }
				var box = e.target.closest( 'form' ) && e.target.closest( 'form' ).querySelector( '.tfm-preview' );
				if ( box ) { show( box ); }
			} );
		} )();
		</script>
		<?php
	}

	public function send_test() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ) );
		}
		check_admin_referer( 'tf_mpe_test' );
		$to      = wp_get_current_user()->user_email;
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		$site    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		/* translators: %s: site */
		$a = wp_mail( $to, sprintf( __( '[Sample] Welcome to %s', 'terra-firma' ), $site ), $this->render( $this->sample( false ), false ), $headers );
		/* translators: %s: site */
		$b = wp_mail( $to, sprintf( __( '[Sample] New signup on %s', 'terra-firma' ), $site ), $this->render( $this->sample( true ), true ), $headers );
		wp_safe_redirect( add_query_arg( 'tf_mpe', $a && $b ? 'sent' : 'failed', admin_url( 'admin.php?page=terra-firma-modules' ) ) . '#module-memberpress_emails' );
		exit;
	}
}

return new TF_Mod_MemberPress_Emails();

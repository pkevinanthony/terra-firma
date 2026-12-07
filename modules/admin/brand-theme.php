<?php
/**
 * Login & Admin Theme: one template styles the login screen, the dashboard and the toolbar.
 *
 * Everything is plain CSS printed into the page (no web fonts, no extra requests), built from a
 * template palette plus the owner's accent colour, logo and background picture.
 */

defined( 'ABSPATH' ) || exit;

class TF_Mod_Brand_Theme extends TF_Module {

	public $id       = 'brand_theme';
	public $category = 'admin';
	public $wide     = true;

	/** @var array|null resolved settings for this request */
	private $conf = null;

	public function __construct() {
		// The live preview has to work before the module is switched on, so these hooks are
		// registered on every load; they only do anything for an administrator asking for a preview.
		if ( isset( $_GET['tfb_preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- read-only preview, capability checked in previewing().
			$this->hooks( true );
		}
	}

	public function title() {
		return __( 'Login & Admin Theme', 'terra-firma' );
	}

	public function description() {
		return __( 'Give the login screen and the dashboard a polished, branded look. Pick a template, add your logo and colour, and see it live before saving.', 'terra-firma' );
	}

	/* ------------------------------------------------------------------ */
	/* Templates                                                           */
	/* ------------------------------------------------------------------ */

	public static function templates() {
		return array(
			'aurora'   => array(
				'name'   => __( 'Aurora', 'terra-firma' ),
				'blurb'  => __( 'Slow-moving colour glow behind a glass card. Dark dashboard menu.', 'terra-firma' ),
				'accent' => '#7c5cff',
				'layout' => 'center',
				'font'   => 'system',
				'login'  => array( 'dark' => true, 'bg' => '#0b1020', 'card' => 'rgba(255,255,255,.07)', 'card_border' => 'rgba(255,255,255,.14)', 'text' => '#f4f4ff', 'muted' => '#a9acc9', 'input' => 'rgba(255,255,255,.06)', 'input_border' => 'rgba(255,255,255,.18)', 'blur' => 18, 'radius' => 18 ),
				'admin'  => array( 'dark' => true, 'menu' => '#0f1222', 'text' => '#c9cbe0', 'icon' => '#8b8fb3', 'hover' => 'rgba(255,255,255,.07)', 'sub' => '#161a30', 'bar' => '#0b0e1c', 'body' => '#f4f4fb', 'style' => 'pill', 'radius' => 10 ),
			),
			'split'    => array(
				'name'   => __( 'Split', 'terra-firma' ),
				'blurb'  => __( 'Your picture or colour on one side, a clean form on the other. Light, airy dashboard.', 'terra-firma' ),
				'accent' => '#2563eb',
				'layout' => 'split',
				'font'   => 'geometric',
				'login'  => array( 'dark' => false, 'bg' => '#ffffff', 'card' => 'transparent', 'card_border' => 'transparent', 'text' => '#111827', 'muted' => '#6b7280', 'input' => '#f9fafb', 'input_border' => '#d1d5db', 'blur' => 0, 'radius' => 10, 'flat' => true ),
				'admin'  => array( 'dark' => false, 'menu' => '#ffffff', 'text' => '#374151', 'icon' => '#9ca3af', 'hover' => '#f3f4f6', 'sub' => '#f9fafb', 'bar' => '#ffffff', 'body' => '#f6f7f9', 'style' => 'pill', 'radius' => 8 ),
			),
			'minimal'  => array(
				'name'   => __( 'Minimal', 'terra-firma' ),
				'blurb'  => __( 'Nothing but your logo and the form. Quiet greys, one strong colour.', 'terra-firma' ),
				'accent' => '#111827',
				'layout' => 'center',
				'font'   => 'system',
				'login'  => array( 'dark' => false, 'bg' => '#fafafa', 'card' => 'transparent', 'card_border' => 'transparent', 'text' => '#18181b', 'muted' => '#71717a', 'input' => '#f0f0f2', 'input_border' => '#f0f0f2', 'blur' => 0, 'radius' => 8, 'flat' => true ),
				'admin'  => array( 'dark' => false, 'menu' => '#fafafa', 'text' => '#3f3f46', 'icon' => '#a1a1aa', 'hover' => '#f0f0f2', 'sub' => '#f4f4f5', 'bar' => '#ffffff', 'body' => '#ffffff', 'style' => 'bar', 'radius' => 6 ),
			),
			'midnight' => array(
				'name'   => __( 'Midnight', 'terra-firma' ),
				'blurb'  => __( 'Dark mode from the login screen to the toolbar, with a bright accent.', 'terra-firma' ),
				'accent' => '#22c55e',
				'layout' => 'center',
				'font'   => 'system',
				'login'  => array( 'dark' => true, 'bg' => '#0a0a0a', 'card' => '#141414', 'card_border' => '#262626', 'text' => '#ededed', 'muted' => '#a3a3a3', 'input' => '#0f0f0f', 'input_border' => '#2e2e2e', 'blur' => 0, 'radius' => 12 ),
				'admin'  => array( 'dark' => true, 'menu' => '#0a0a0a', 'text' => '#d4d4d4', 'icon' => '#8a8a8a', 'hover' => '#1a1a1a', 'sub' => '#141414', 'bar' => '#0a0a0a', 'body' => '#f5f5f5', 'style' => 'bar', 'radius' => 8 ),
			),
			'photo'    => array(
				'name'   => __( 'Photo', 'terra-firma' ),
				'blurb'  => __( 'A full-screen picture with a frosted card on the left. Best with a background picture.', 'terra-firma' ),
				'accent' => '#f59e0b',
				'layout' => 'left',
				'font'   => 'humanist',
				'login'  => array( 'dark' => true, 'bg' => '#1c1917', 'card' => 'rgba(20,16,14,.55)', 'card_border' => 'rgba(255,255,255,.16)', 'text' => '#fafaf9', 'muted' => '#d6d3d1', 'input' => 'rgba(255,255,255,.08)', 'input_border' => 'rgba(255,255,255,.22)', 'blur' => 14, 'radius' => 16 ),
				'admin'  => array( 'dark' => true, 'menu' => '#1c1917', 'text' => '#e7e5e4', 'icon' => '#a8a29e', 'hover' => '#292524', 'sub' => '#292524', 'bar' => '#1c1917', 'body' => '#f5f5f4', 'style' => 'pill', 'radius' => 10 ),
			),
			'terra'    => array(
				'name'   => __( 'Terra', 'terra-firma' ),
				'blurb'  => __( 'Warm sand and clay with serif headings. Calm and grounded.', 'terra-firma' ),
				'accent' => '#b4532a',
				'layout' => 'center',
				'font'   => 'serif',
				'login'  => array( 'dark' => false, 'bg' => '#f5efe6', 'card' => '#fffdf9', 'card_border' => '#eadfce', 'text' => '#2b211b', 'muted' => '#7a6a5c', 'input' => '#fbf7f1', 'input_border' => '#dccdb8', 'blur' => 0, 'radius' => 14 ),
				'admin'  => array( 'dark' => true, 'menu' => '#2b211b', 'text' => '#e9dccd', 'icon' => '#b9a48f', 'hover' => '#3a2d25', 'sub' => '#34281f', 'bar' => '#2b211b', 'body' => '#f7f3ee', 'style' => 'pill', 'radius' => 10 ),
			),
		);
	}

	private static function fonts() {
		$sys = '-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Oxygen-Sans,Ubuntu,Cantarell,"Helvetica Neue",sans-serif';
		return array(
			'system'    => array( __( 'Clean (system)', 'terra-firma' ), $sys, $sys ),
			'geometric' => array( __( 'Geometric', 'terra-firma' ), '"Avenir Next",Avenir,Montserrat,Corbel,"URW Gothic",' . $sys, '"Avenir Next",Avenir,Montserrat,Corbel,"URW Gothic",' . $sys ),
			'humanist'  => array( __( 'Humanist', 'terra-firma' ), 'Seravek,"Gill Sans Nova",Ubuntu,Calibri,"DejaVu Sans",' . $sys, 'Seravek,"Gill Sans Nova",Ubuntu,Calibri,"DejaVu Sans",' . $sys ),
			'rounded'   => array( __( 'Rounded', 'terra-firma' ), 'ui-rounded,"SF Pro Rounded","Hiragino Maru Gothic ProN",Quicksand,Comfortaa,Manjari,"Arial Rounded MT Bold",Calibri,' . $sys, 'ui-rounded,"SF Pro Rounded","Hiragino Maru Gothic ProN",Quicksand,Comfortaa,Manjari,"Arial Rounded MT Bold",Calibri,' . $sys ),
			'serif'     => array( __( 'Serif headings', 'terra-firma' ), $sys, '"Iowan Old Style","Palatino Linotype","URW Palladio L",P052,Georgia,serif' ),
		);
	}

	/* ------------------------------------------------------------------ */
	/* Settings                                                            */
	/* ------------------------------------------------------------------ */

	public function fields() {
		$fonts = array( '' => __( 'Template’s choice', 'terra-firma' ) );
		foreach ( self::fonts() as $k => $f ) {
			$fonts[ $k ] = $f[0];
		}
		return array(
			array( 'key' => 'preview', 'type' => 'custom', 'label' => '', 'default' => '' ),
			array( 'key' => 'template', 'type' => 'custom', 'label' => __( 'Template', 'terra-firma' ), 'default' => 'aurora' ),
			array( 'key' => 'accent', 'type' => 'custom', 'label' => __( 'Accent colour', 'terra-firma' ), 'default' => '' ),
			array( 'key' => 'scope', 'type' => 'multicheck', 'label' => __( 'Apply to', 'terra-firma' ), 'default' => array( 'login', 'admin', 'toolbar' ), 'options' => array( 'login' => __( 'Login screen', 'terra-firma' ), 'admin' => __( 'Dashboard (menu, toolbar, buttons)', 'terra-firma' ), 'toolbar' => __( 'Toolbar on the website', 'terra-firma' ) ) ),
			array( 'key' => 'logo', 'type' => 'image', 'label' => __( 'Logo', 'terra-firma' ), 'default' => '', 'description' => __( 'Blank uses your theme’s logo, then the Site Icon.', 'terra-firma' ) ),
			array( 'key' => 'logo_alt', 'type' => 'image', 'label' => __( 'Logo for dark backgrounds (optional)', 'terra-firma' ), 'default' => '', 'description' => __( 'A light or white version of your logo. Used on dark menus and dark login screens instead of the main logo.', 'terra-firma' ) ),
			array( 'key' => 'logo_width', 'type' => 'number', 'label' => __( 'Logo width on the login screen (px)', 'terra-firma' ), 'default' => 180, 'min' => 40, 'max' => 400 ),
			array( 'key' => 'logo_dark', 'type' => 'select', 'label' => __( 'Logo on dark backgrounds', 'terra-firma' ), 'default' => 'auto', 'options' => array( 'auto' => __( 'Automatic (white if the logo has a see-through background)', 'terra-firma' ), 'white' => __( 'Always show it in white', 'terra-firma' ), 'original' => __( 'Keep its colours', 'terra-firma' ) ) ),
			array( 'key' => 'menu_logo', 'type' => 'checkbox', 'label' => __( 'Show the logo at the top of the dashboard menu', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'bg', 'type' => 'image', 'label' => __( 'Background picture (Split and Photo templates)', 'terra-firma' ), 'default' => '' ),
			array( 'key' => 'heading', 'type' => 'text', 'label' => __( 'Login heading', 'terra-firma' ), 'default' => __( 'Welcome back', 'terra-firma' ) ),
			array( 'key' => 'tagline', 'type' => 'text', 'label' => __( 'Line under the heading', 'terra-firma' ), 'default' => '', 'placeholder' => __( 'Blank uses your site tagline', 'terra-firma' ) ),
			array( 'key' => 'font', 'type' => 'select', 'label' => __( 'Typeface', 'terra-firma' ), 'default' => '', 'options' => $fonts, 'description' => __( 'Uses fonts already on the visitor’s device, so nothing extra downloads.', 'terra-firma' ) ),
			array( 'key' => 'admin_font', 'type' => 'checkbox', 'label' => __( 'Use the typeface in the dashboard too', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'hide_language', 'type' => 'checkbox', 'label' => __( 'Hide the language switcher on the login screen', 'terra-firma' ), 'default' => true ),
		);
	}

	public function sanitize_custom( $field, $value, $old_value ) {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		if ( 'template' === $field['key'] ) {
			return isset( self::templates()[ $value ] ) ? $value : ( $old_value ? $old_value : 'aurora' );
		}
		if ( 'accent' === $field['key'] ) {
			return '' === $value ? '' : (string) sanitize_hex_color( $value );
		}
		return '';
	}

	public function render_custom( $field, $name, $value ) {
		$tpls = self::templates();
		if ( 'preview' === $field['key'] ) {
			$login = add_query_arg( 'tfb_preview', '1', wp_login_url() );
			$admin = add_query_arg( 'tfb_preview', '1', admin_url( 'index.php' ) );
			echo '<div class="tfb-preview" data-login="' . esc_url( $login ) . '" data-admin="' . esc_url( $admin ) . '">'
				. '<div class="tfb-tabs" role="tablist">'
				. '<button type="button" class="tfb-tab is-on" data-view="login">' . esc_html__( 'Login screen', 'terra-firma' ) . '</button>'
				. '<button type="button" class="tfb-tab" data-view="admin">' . esc_html__( 'Dashboard', 'terra-firma' ) . '</button>'
				. '<span class="tfb-live"><i></i>' . esc_html__( 'Live preview', 'terra-firma' ) . '</span>'
				. '</div>'
				. '<div class="tfb-screen"><div class="tfb-chrome"><span></span><span></span><span></span></div><div class="tfb-frame"><iframe title="' . esc_attr__( 'Preview', 'terra-firma' ) . '" tabindex="-1" loading="lazy"></iframe><div class="tfb-loading">' . esc_html__( 'Loading preview…', 'terra-firma' ) . '</div></div></div>'
				. '<p class="tf-muted tf-small">' . esc_html__( 'Changes show here as you make them. Nothing changes for anyone else until you save.', 'terra-firma' ) . '</p>'
				. '</div>';
			return;
		}
		if ( 'template' === $field['key'] ) {
			$value = isset( $tpls[ $value ] ) ? $value : 'aurora';
			echo '<div class="tfb-gallery" role="radiogroup">';
			foreach ( $tpls as $slug => $t ) {
				$l = $t['login'];
				$a = $t['admin'];
				echo '<label class="tfb-card' . ( $slug === $value ? ' is-on' : '' ) . '" data-accent="' . esc_attr( $t['accent'] ) . '">'
					. '<input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $slug ) . '" ' . checked( $slug, $value, false ) . ' />'
					. '<span class="tfb-thumb tfb-thumb-' . esc_attr( $slug ) . '" style="--bg:' . esc_attr( $l['bg'] ) . ';--card:' . esc_attr( 'transparent' === $l['card'] ? ( $l['dark'] ? '#ffffff14' : '#ffffff' ) : $l['card'] ) . ';--ln:' . esc_attr( $l['input_border'] ) . ';--ac:' . esc_attr( $t['accent'] ) . ';--menu:' . esc_attr( $a['menu'] ) . ';--mt:' . esc_attr( $a['icon'] ) . '">'
					. '<span class="tfb-t-menu"><i></i><i class="on"></i><i></i><i></i></span>'
					. '<span class="tfb-t-side"></span>'
					. '<span class="tfb-t-card"><b></b><i></i><i></i><em></em></span>'
					. '</span>'
					. '<span class="tfb-card-name">' . esc_html( $t['name'] ) . '</span>'
					. '<span class="tfb-card-blurb">' . esc_html( $t['blurb'] ) . '</span>'
					. '</label>';
			}
			echo '</div>';
			return;
		}
		if ( 'accent' === $field['key'] ) {
			$swatches = array( '#7c5cff', '#2563eb', '#0d9488', '#22c55e', '#f59e0b', '#e11d48', '#b4532a', '#111827' );
			echo '<div class="tfb-accent"><input type="hidden" class="tfb-accent-val" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '" />'
				. '<button type="button" class="tfb-sw tfb-sw-auto' . ( '' === (string) $value ? ' is-on' : '' ) . '" data-c="" title="' . esc_attr__( 'Template colour', 'terra-firma' ) . '"><span></span>' . esc_html__( 'Template', 'terra-firma' ) . '</button>';
			foreach ( $swatches as $c ) {
				echo '<button type="button" class="tfb-sw' . ( strtolower( (string) $value ) === $c ? ' is-on' : '' ) . '" data-c="' . esc_attr( $c ) . '" style="--c:' . esc_attr( $c ) . '" aria-label="' . esc_attr( $c ) . '"></button>';
			}
			echo '<label class="tfb-sw tfb-sw-pick" title="' . esc_attr__( 'Pick any colour', 'terra-firma' ) . '"><input type="color" value="' . esc_attr( $value ? $value : '#7c5cff' ) . '" /><span>' . esc_html__( 'Custom', 'terra-firma' ) . '</span></label>'
				. '</div>';
		}
	}

	/* ------------------------------------------------------------------ */
	/* Hooks                                                               */
	/* ------------------------------------------------------------------ */

	public function init() {
		if ( isset( $_GET['tfb_preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return; // Already hooked by the constructor.
		}
		$this->hooks( false );
	}

	private function hooks( $preview ) {
		add_action( 'login_enqueue_scripts', array( $this, 'login_css' ), 30 );
		add_action( 'login_header', array( $this, 'login_side' ) );
		add_filter( 'login_message', array( $this, 'login_message' ), 30 );
		add_filter( 'login_body_class', array( $this, 'login_body_class' ) );
		add_filter( 'login_headerurl', array( $this, 'login_url' ), 30 );
		add_filter( 'login_headertext', array( $this, 'login_text' ), 30 );
		add_filter( 'login_display_language_dropdown', array( $this, 'language' ), 30 );
		add_action( 'admin_head', array( $this, 'admin_css' ), 30 );
		add_action( 'wp_head', array( $this, 'toolbar_css' ), 30 );
		add_filter( 'admin_body_class', array( $this, 'admin_body_class' ) );
		add_action( 'admin_init', array( $this, 'register_scheme' ) );
		add_filter( 'get_user_option_admin_color', array( $this, 'force_scheme' ), 30 );
		if ( $preview ) {
			add_action( 'admin_head', array( $this, 'preview_admin_tweaks' ), 31 );
		}
	}

	private function previewing() {
		return isset( $_GET['tfb_preview'] ) && is_user_logged_in() && current_user_can( 'manage_options' ); // phpcs:ignore WordPress.Security.NonceVerification
	}

	/** Settings for this request: saved values, or the unsaved values the preview passes in. */
	private function conf() {
		if ( null !== $this->conf ) {
			return $this->conf;
		}
		$c = array(
			'on'         => TF_Settings::is_on( $this->id ),
			'template'   => (string) $this->get( 'template', 'aurora' ),
			'accent'     => (string) $this->get( 'accent', '' ),
			'scope'      => (array) $this->get( 'scope', array( 'login', 'admin', 'toolbar' ) ),
			'logo'       => (string) $this->get( 'logo', '' ),
			'logo_alt'   => (string) $this->get( 'logo_alt', '' ),
			'logo_width' => (int) $this->get( 'logo_width', 180 ),
			'logo_dark'  => (string) $this->get( 'logo_dark', 'auto' ),
			'menu_logo'  => (bool) $this->get( 'menu_logo', true ),
			'bg'         => (string) $this->get( 'bg', '' ),
			'heading'    => (string) $this->get( 'heading', __( 'Welcome back', 'terra-firma' ) ),
			'tagline'    => (string) $this->get( 'tagline', '' ),
			'font'       => (string) $this->get( 'font', '' ),
			'admin_font' => (bool) $this->get( 'admin_font', true ),
			'hide_lang'  => (bool) $this->get( 'hide_language', true ),
		);
		if ( isset( $_GET['tfb_preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			if ( $this->previewing() ) {
				$g = wp_unslash( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification
				$c['on']    = true;
				$c['scope'] = array( 'login', 'admin', 'toolbar' );
				if ( isset( $g['tpl'] ) && isset( self::templates()[ $g['tpl'] ] ) ) {
					$c['template'] = $g['tpl'];
				}
				if ( isset( $g['accent'] ) ) {
					$c['accent'] = (string) sanitize_hex_color( $g['accent'] );
				}
				foreach ( array( 'logo', 'logo_alt', 'bg' ) as $k ) {
					if ( isset( $g[ $k ] ) ) {
						$c[ $k ] = esc_url_raw( $g[ $k ] );
					}
				}
				foreach ( array( 'heading', 'tagline' ) as $k ) {
					if ( isset( $g[ $k ] ) ) {
						$c[ $k ] = substr( sanitize_text_field( $g[ $k ] ), 0, 160 );
					}
				}
				if ( isset( $g['font'] ) && ( '' === $g['font'] || isset( self::fonts()[ $g['font'] ] ) ) ) {
					$c['font'] = $g['font'];
				}
				if ( isset( $g['lw'] ) ) {
					$c['logo_width'] = max( 40, min( 400, (int) $g['lw'] ) );
				}
				if ( isset( $g['ld'] ) ) {
					$c['logo_dark'] = in_array( $g['ld'], array( 'auto', 'white', 'original' ), true ) ? $g['ld'] : 'auto';
				}
				if ( isset( $g['ml'] ) ) {
					$c['menu_logo'] = '1' === (string) $g['ml'];
				}
				if ( isset( $g['af'] ) ) {
					$c['admin_font'] = '1' === (string) $g['af'];
				}
			}
		}
		$tpls = self::templates();
		if ( ! isset( $tpls[ $c['template'] ] ) ) {
			$c['template'] = 'aurora';
		}
		$c['t'] = $tpls[ $c['template'] ];
		if ( ! $c['accent'] ) {
			$c['accent'] = $c['t']['accent'];
		}
		if ( ! $c['font'] || ! isset( self::fonts()[ $c['font'] ] ) ) {
			$c['font'] = $c['t']['font'];
		}
		$this->conf = $c;
		return $c;
	}

	private function active( $where ) {
		$c = $this->conf();
		return $c['on'] && in_array( $where, $c['scope'], true );
	}

	private function logo_src() {
		$c = $this->conf();
		if ( $c['logo'] ) {
			return $c['logo'];
		}
		$identity = TF_Settings::get_value( 'login_site_identity', 'logo_url', '' );
		if ( $identity ) {
			return (string) $identity;
		}
		$logo_id = (int) get_theme_mod( 'custom_logo' );
		if ( $logo_id ) {
			$src = wp_get_attachment_image_url( $logo_id, 'medium' );
			if ( $src ) {
				return $src;
			}
		}
		return (string) get_site_icon_url( 192 );
	}

	/** Should the logo be shown as a white silhouette on a dark background? */
	private function whiten( $src ) {
		$mode = $this->conf()['logo_dark'];
		if ( 'white' === $mode || 'original' === $mode ) {
			return 'white' === $mode;
		}
		return self::see_through( $src );
	}

	/** Width ÷ height of a Media Library image, or 0 when unknown. */
	public static function ratio( $src ) {
		$up = wp_get_upload_dir();
		if ( 0 !== strpos( (string) $src, $up['baseurl'] ) ) {
			return 0;
		}
		$path = $up['basedir'] . substr( strtok( (string) $src, '?' ), strlen( $up['baseurl'] ) );
		$size = is_readable( $path ) ? @getimagesize( $path ) : false; // phpcs:ignore
		return $size && $size[1] ? $size[0] / $size[1] : 0;
	}

	/** True when the image's corners are transparent (a cut-out logo, not a picture on a box). */
	public static function see_through( $src ) {
		$key = 'tf_logo_alpha_' . md5( (string) $src );
		$hit = get_transient( $key );
		if ( false !== $hit ) {
			return '1' === $hit;
		}
		$result = false;
		$up     = wp_get_upload_dir();
		$path   = '';
		if ( 0 === strpos( (string) $src, $up['baseurl'] ) ) {
			$path = $up['basedir'] . substr( strtok( (string) $src, '?' ), strlen( $up['baseurl'] ) );
		}
		if ( $path && is_readable( $path ) && function_exists( 'imagecreatefromstring' ) && filesize( $path ) < 8 * MB_IN_BYTES ) {
			$ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
			if ( 'svg' === $ext ) {
				$result = true;
			} elseif ( in_array( $ext, array( 'png', 'webp', 'gif' ), true ) ) {
				$im = @imagecreatefromstring( (string) file_get_contents( $path ) ); // phpcs:ignore
				if ( $im ) {
					$w   = imagesx( $im );
					$h   = imagesy( $im );
					$see = 0;
					foreach ( array( array( 1, 1 ), array( $w - 2, 1 ), array( 1, $h - 2 ), array( $w - 2, $h - 2 ) ) as $pt ) {
						$rgba = imagecolorsforindex( $im, imagecolorat( $im, max( 0, $pt[0] ), max( 0, $pt[1] ) ) );
						if ( $rgba['alpha'] > 100 ) {
							++$see;
						}
					}
					$result = $see >= 3;
					imagedestroy( $im );
				}
			}
		}
		set_transient( $key, $result ? '1' : '0', WEEK_IN_SECONDS );
		return $result;
	}

	/* ------------------------------------------------------------------ */
	/* Colour helpers                                                      */
	/* ------------------------------------------------------------------ */

	private static function rgb( $hex ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( ! preg_match( '/^[0-9a-f]{6}$/i', $hex ) ) {
			return array( 0, 0, 0 );
		}
		return array( hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) );
	}

	private static function lum( $hex ) {
		$out = 0;
		foreach ( self::rgb( $hex ) as $i => $v ) {
			$v    = $v / 255;
			$v    = $v <= 0.03928 ? $v / 12.92 : pow( ( $v + 0.055 ) / 1.055, 2.4 );
			$out += $v * array( 0.2126, 0.7152, 0.0722 )[ $i ];
		}
		return $out;
	}

	private static function contrast( $a, $b ) {
		$x = self::lum( $a );
		$y = self::lum( $b );
		return ( max( $x, $y ) + 0.05 ) / ( min( $x, $y ) + 0.05 );
	}

	private static function mix( $hex, $with, $amount ) {
		$a = self::rgb( $hex );
		$b = self::rgb( $with );
		$o = '#';
		for ( $i = 0; $i < 3; $i++ ) {
			$o .= sprintf( '%02x', (int) round( $a[ $i ] + ( $b[ $i ] - $a[ $i ] ) * $amount ) );
		}
		return $o;
	}

	/** Text colour that reads on top of $hex. */
	private static function on( $hex ) {
		return self::contrast( $hex, '#ffffff' ) >= self::contrast( $hex, '#111111' ) ? '#ffffff' : '#111111';
	}

	/** $hex darkened or lightened until it reads as text on $bg (4.5:1). */
	private static function readable( $hex, $bg ) {
		$to = self::lum( $bg ) > 0.4 ? '#000000' : '#ffffff';
		for ( $i = 0; $i <= 10; $i++ ) {
			$c = self::mix( $hex, $to, $i / 10 );
			if ( self::contrast( $c, $bg ) >= 4.5 ) {
				return $c;
			}
		}
		return $to;
	}

	private static function strong( $bg ) {
		return self::lum( $bg ) > 0.4 ? '#111111' : '#ffffff';
	}

	/* ------------------------------------------------------------------ */
	/* Login screen                                                        */
	/* ------------------------------------------------------------------ */

	public function language( $show ) {
		return $this->active( 'login' ) && $this->conf()['hide_lang'] ? false : $show;
	}

	public function login_url( $url ) {
		return $this->active( 'login' ) ? home_url( '/' ) : $url;
	}

	public function login_text( $text ) {
		return $this->active( 'login' ) ? get_bloginfo( 'name' ) : $text;
	}

	public function login_body_class( $classes ) {
		if ( $this->active( 'login' ) ) {
			$c         = $this->conf();
			$classes[] = 'tfb';
			$classes[] = 'tfb-' . $c['template'];
			$classes[] = 'tfb-layout-' . $c['t']['layout'];
		}
		return $classes;
	}

	private function heading_parts() {
		$c   = $this->conf();
		$tag = '' !== trim( $c['tagline'] ) ? $c['tagline'] : get_bloginfo( 'description' );
		return array( $c['heading'], $tag );
	}

	private static function is_plain_login() {
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : 'login'; // phpcs:ignore WordPress.Security.NonceVerification
		return 'login' === $action && empty( $_GET['loggedout'] ) && empty( $_GET['checkemail'] ); // phpcs:ignore WordPress.Security.NonceVerification
	}

	public function login_side() {
		if ( ! $this->active( 'login' ) || 'split' !== $this->conf()['t']['layout'] ) {
			return;
		}
		list( $h, $p ) = $this->heading_parts();
		echo '<aside class="tfb-side" aria-hidden="true"><div class="tfb-side-in">'
			. '<div class="tfb-side-site">' . esc_html( get_bloginfo( 'name' ) ) . '</div>'
			. '<div class="tfb-side-h">' . esc_html( $h ) . '</div>'
			. ( $p ? '<div class="tfb-side-p">' . esc_html( $p ) . '</div>' : '' )
			. '</div></aside>';
	}

	public function login_message( $message ) {
		if ( ! $this->active( 'login' ) || ! self::is_plain_login() ) {
			return $message;
		}
		list( $h, $p ) = $this->heading_parts();
		if ( 'split' === $this->conf()['t']['layout'] ) {
			/* translators: %s: site name */
			$h = sprintf( __( 'Sign in to %s', 'terra-firma' ), get_bloginfo( 'name' ) );
			$p = '';
		}
		if ( '' === trim( $h ) && '' === trim( $p ) ) {
			return $message;
		}
		return '<div class="tfb-hello">' . ( $h ? '<h2>' . esc_html( $h ) . '</h2>' : '' ) . ( $p ? '<p>' . esc_html( $p ) . '</p>' : '' ) . '</div>' . $message;
	}

	public function login_css() {
		if ( ! $this->active( 'login' ) ) {
			return;
		}
		echo '<style id="tf-brand-login">' . $this->build_login_css() . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built from sanitized values.
	}

	public function build_login_css() {
		$c      = $this->conf();
		$t      = $c['t'];
		$l      = $t['login'];
		$ac     = $c['accent'];
		$fonts  = self::fonts()[ $c['font'] ];
		$logo   = $l['dark'] && $c['logo_alt'] ? $c['logo_alt'] : $this->logo_src();
		$lw     = (int) $c['logo_width'];
		$on     = self::on( $ac );
		$solid  = 0 === strpos( $l['card'], '#' ) ? $l['card'] : $l['bg'];
		$link   = self::readable( $ac, $l['dark'] ? '#111111' : $solid );
		$layout = $t['layout'];
		$bgimg  = $c['bg'] ? 'url("' . esc_url( $c['bg'] ) . '")' : '';

		$css  = 'body.login.tfb{--b-bg:' . $l['bg'] . ';--b-card:' . $l['card'] . ';--b-card-line:' . $l['card_border'] . ';--b-text:' . $l['text'] . ';--b-muted:' . $l['muted'] . ';--b-input:' . $l['input'] . ';--b-input-line:' . $l['input_border'] . ';--b-ac:' . $ac . ';--b-on:' . $on . ';--b-link:' . $link . ';--b-r:' . (int) $l['radius'] . 'px;--b-font:' . $fonts[1] . ';--b-head:' . $fonts[2] . ';';
		$css .= 'background:var(--b-bg);color:var(--b-text);font-family:var(--b-font);min-height:100vh;display:flex;flex-direction:column;justify-content:center;-webkit-font-smoothing:antialiased}';
		$css .= '.tfb #login{width:min(380px,calc(100vw - 32px));padding:40px 0;margin:0 auto;position:relative;z-index:2}';
		$css .= '.tfb #login h1{margin-bottom:22px}';
		if ( $logo ) {
			$filter = ( $l['dark'] && $logo !== $c['logo_alt'] && $this->whiten( $logo ) ) ? 'filter:brightness(0) invert(1);' : '';
			$ratio  = self::ratio( $logo );
			$lh     = $ratio ? (int) round( $lw / $ratio ) : (int) round( $lw * 0.45 );
			$css   .= '.tfb #login h1 a{background:url("' . esc_url( $logo ) . '") center/contain no-repeat;width:' . $lw . 'px;max-width:100%;height:' . max( 32, min( 200, $lh ) ) . 'px;margin:0 auto;' . $filter . '}';
		} else {
			$css .= '.tfb #login h1 a{background:none;text-indent:0;width:auto;height:auto;font:600 24px/1.2 var(--b-head);color:var(--b-text)}';
		}
		$css .= '.tfb .tfb-hello{text-align:center;margin:0 0 22px}.tfb .tfb-hello h2{font:650 27px/1.2 var(--b-head);letter-spacing:-.01em;color:var(--b-text);margin:0 0 6px}.tfb .tfb-hello p{margin:0;color:var(--b-muted);font-size:15px;line-height:1.5}';
		$css .= '.tfb #loginform,.tfb #lostpasswordform,.tfb #registerform,.tfb #resetpassform,.tfb .login-action-confirm_admin_email #login form{background:var(--b-card);border:1px solid var(--b-card-line);border-radius:calc(var(--b-r) + 4px);padding:28px 28px 24px;margin-top:0;color:var(--b-text);box-shadow:' . ( ! empty( $l['flat'] ) ? 'none' : '0 1px 2px rgba(0,0,0,.06),0 18px 48px -12px rgba(0,0,0,' . ( $l['dark'] ? '.55' : '.18' ) . ')' ) . ';' . ( $l['blur'] ? '-webkit-backdrop-filter:blur(' . (int) $l['blur'] . 'px) saturate(140%);backdrop-filter:blur(' . (int) $l['blur'] . 'px) saturate(140%);' : '' ) . '}';
		if ( ! empty( $l['flat'] ) ) {
			$css .= '.tfb #loginform,.tfb #lostpasswordform,.tfb #registerform,.tfb #resetpassform{padding-left:0;padding-right:0}';
		}
		$css .= '.tfb label,.tfb .forgetmenot label{color:var(--b-text);font-size:14px;font-weight:500}';
		$css .= '.tfb input[type=text],.tfb input[type=password],.tfb input[type=email],.tfb input[type=number]{background:var(--b-input);border:1px solid var(--b-input-line);border-radius:var(--b-r);color:var(--b-text);font-size:17px;line-height:1.4;padding:10px 14px;margin:4px 0 16px;box-shadow:none;min-height:46px}';
		$css .= '.tfb input[type=text]:focus,.tfb input[type=password]:focus,.tfb input[type=email]:focus{border-color:var(--b-ac);box-shadow:0 0 0 3px color-mix(in srgb,var(--b-ac) 28%,transparent);outline:0}';
		$fill = 0 === strpos( $l['input'], '#' ) ? $l['input'] : self::mix( $l['bg'], $l['dark'] ? '#ffffff' : '#000000', .06 );
		$css .= '.tfb input:-webkit-autofill,.tfb input:-webkit-autofill:hover,.tfb input:-webkit-autofill:focus{-webkit-box-shadow:0 0 0 1000px ' . $fill . ' inset;-webkit-text-fill-color:' . $l['text'] . ';caret-color:' . $l['text'] . ';transition:background-color 9999s}';
		$css .= '.tfb .wp-pwd{position:relative}.tfb .button.wp-hide-pw{top:4px;height:46px;color:var(--b-muted);background:transparent;border:0}.tfb .button.wp-hide-pw:focus{box-shadow:none}.tfb .button.wp-hide-pw .dashicons{color:var(--b-muted)}';
		$css .= '.tfb input[type=checkbox]{border-color:var(--b-input-line);background:var(--b-input);border-radius:5px}.tfb input[type=checkbox]:checked::before{filter:' . ( $l['dark'] ? 'invert(1)' : 'none' ) . '}.tfb input[type=checkbox]:focus{border-color:var(--b-ac);box-shadow:0 0 0 2px color-mix(in srgb,var(--b-ac) 35%,transparent)}';
		$css .= '.tfb .forgetmenot{float:none;margin:0 0 16px}.tfb p.submit{margin:0}';
		$css .= '.tfb .button-primary,.tfb #wp-submit{float:none;width:100%;min-height:48px;font-size:16px;font-weight:600;letter-spacing:.01em;background:var(--b-ac);border:0;border-radius:var(--b-r);color:var(--b-on);text-shadow:none;box-shadow:0 1px 2px rgba(0,0,0,.12),0 6px 18px -6px color-mix(in srgb,var(--b-ac) 70%,transparent);transition:transform .12s,filter .12s}';
		$css .= '.tfb .button-primary:hover,.tfb .button-primary:focus{background:var(--b-ac);color:var(--b-on);filter:brightness(1.08);transform:translateY(-1px)}.tfb .button-primary:focus{box-shadow:0 0 0 3px color-mix(in srgb,var(--b-ac) 35%,transparent)}';
		$css .= '.tfb #nav,.tfb #backtoblog{text-align:center;padding:0;margin:18px 0 0;font-size:14px}.tfb #nav a,.tfb #backtoblog a,.tfb .privacy-policy-page-link a{color:var(--b-muted);text-decoration:none}.tfb #nav a:hover,.tfb #backtoblog a:hover,.tfb .privacy-policy-page-link a:hover{color:var(--b-link)}';
		$css .= '.tfb .message,.tfb .notice,.tfb .success,.tfb #login_error{background:var(--b-card);color:var(--b-text);border:1px solid var(--b-card-line);border-left:4px solid var(--b-ac);border-radius:var(--b-r);box-shadow:none;' . ( $l['blur'] ? 'backdrop-filter:blur(10px);' : '' ) . '}.tfb #login_error{border-left-color:#e5484d}.tfb .message a,.tfb #login_error a{color:var(--b-link)}';
		$css .= '.tfb .privacy-policy-page-link{position:relative;z-index:2}.tfb .language-switcher{position:relative;z-index:2}';
		$css .= '.tfb a:focus{box-shadow:0 0 0 2px var(--b-ac);outline:0;border-radius:4px}';
		$css .= '.tfb .tf-pk-btn{background:' . ( $l['dark'] ? 'rgba(255,255,255,.06)' : '#fff' ) . ';border:1px solid var(--b-input-line);color:var(--b-text);border-radius:var(--b-r);box-shadow:none}.tfb .tf-pk-btn:hover,.tfb .tf-pk-btn:focus{background:' . ( $l['dark'] ? 'rgba(255,255,255,.1)' : '#fff' ) . ';border-color:var(--b-ac);color:var(--b-text);box-shadow:0 0 0 3px color-mix(in srgb,var(--b-ac) 22%,transparent)}.tfb .tf-pk-or{color:var(--b-muted)}';

		// Template extras.
		switch ( $c['template'] ) {
			case 'aurora':
				$css .= '.tfb-aurora::before{content:"";position:fixed;inset:-20%;z-index:0;pointer-events:none;background:radial-gradient(40% 45% at 20% 25%,' . $ac . 'cc,transparent 70%),radial-gradient(35% 40% at 80% 20%,#22d3eeaa,transparent 70%),radial-gradient(45% 45% at 65% 85%,#f472b699,transparent 70%),radial-gradient(30% 35% at 15% 85%,' . self::mix( $ac, '#22d3ee', .5 ) . '99,transparent 70%);filter:blur(40px) saturate(130%);animation:tfb-drift 22s ease-in-out infinite alternate}';
				$css .= '.tfb-aurora::after{content:"";position:fixed;inset:0;z-index:1;pointer-events:none;background:radial-gradient(rgba(255,255,255,.05) 1px,transparent 1px) 0 0/3px 3px;mix-blend-mode:overlay}';
				$css .= '@keyframes tfb-drift{0%{transform:translate3d(0,0,0) rotate(0) scale(1)}50%{transform:translate3d(3%,-2%,0) rotate(8deg) scale(1.08)}100%{transform:translate3d(-3%,3%,0) rotate(-6deg) scale(1.02)}}';
				break;
			case 'terra':
				$css .= 'body.login.tfb.tfb-terra{background-image:radial-gradient(rgba(120,80,50,.09) 1px,transparent 1px);background-size:18px 18px}';
				break;
			case 'minimal':
				$css .= '.tfb-minimal #login{width:min(340px,calc(100vw - 32px))}.tfb-minimal input[type=text],.tfb-minimal input[type=password]{border-color:transparent}.tfb-minimal .tfb-hello h2{font-size:24px}';
				break;
			case 'midnight':
				$css .= 'body.login.tfb.tfb-midnight{background:radial-gradient(60% 50% at 50% 0%,' . $ac . '22,transparent 70%),#0a0a0a}';
				break;
		}

		if ( 'split' === $layout ) {
			$side = $bgimg ? 'linear-gradient(180deg,rgba(0,0,0,.05) 30%,rgba(0,0,0,.6)),' . $bgimg . ' center/cover no-repeat' : 'radial-gradient(70% 60% at 80% 10%,' . self::mix( $ac, '#ffffff', .25 ) . ',transparent 70%),linear-gradient(150deg,' . $ac . ',' . self::mix( $ac, '#000000', .45 ) . ')';
			$css .= 'body.login.tfb.tfb-layout-split{padding-left:52vw;box-sizing:border-box}';
			$css .= '.tfb-layout-split .tfb-side{position:fixed;left:0;top:0;bottom:0;width:52vw;z-index:1;background:' . $side . ';color:#fff;display:flex;align-items:flex-end;overflow:hidden}';
			$css .= '.tfb-side-in{padding:56px clamp(32px,6vw,80px);max-width:620px}.tfb-side-site{font-size:13px;letter-spacing:.14em;text-transform:uppercase;opacity:.8;margin-bottom:18px;font-weight:600}.tfb-side-h{font:700 clamp(34px,4vw,54px)/1.05 var(--b-head);letter-spacing:-.02em;text-wrap:balance}.tfb-side-p{margin-top:14px;font-size:18px;line-height:1.5;opacity:.88;max-width:34em}';
			$css .= '.tfb-layout-split .tfb-hello{text-align:left}.tfb-layout-split .tfb-hello h2{font-size:24px}.tfb-layout-split #nav,.tfb-layout-split #backtoblog{text-align:left}.tfb-layout-split #login h1 a{margin:0;background-position:left center}';
			$css .= '@media (max-width:880px){body.login.tfb.tfb-layout-split{padding-left:0}.tfb-layout-split .tfb-side{display:none}}';
		} elseif ( 'left' === $layout ) {
			$bg   = $bgimg ? $bgimg . ' center/cover no-repeat fixed' : 'radial-gradient(60% 70% at 75% 30%,' . self::mix( $ac, '#000000', .25 ) . ',transparent 70%),linear-gradient(135deg,#292524,#0c0a09)';
			$css .= 'body.login.tfb.tfb-layout-left{background:' . $bg . ';align-items:flex-start}';
			$css .= 'body.tfb-layout-left::before{content:"";position:fixed;inset:0;z-index:0;background:linear-gradient(90deg,rgba(0,0,0,.6),rgba(0,0,0,.15) 60%,rgba(0,0,0,0))}';
			$css .= '@media (min-width:900px){.tfb-layout-left #login{margin-left:max(6vw,32px)}.tfb-layout-left .tfb-hello,.tfb-layout-left #nav,.tfb-layout-left #backtoblog{text-align:left}.tfb-layout-left #login h1 a{margin:0;background-position:left center}}';
		} elseif ( $bgimg && 'center' === $layout ) {
			$css .= 'body.login.tfb{background:linear-gradient(' . ( $l['dark'] ? 'rgba(0,0,0,.55),rgba(0,0,0,.55)' : 'rgba(255,255,255,.7),rgba(255,255,255,.7)' ) . '),' . $bgimg . ' center/cover no-repeat fixed}';
		}

		$css .= '@media (prefers-reduced-motion:reduce){.tfb::before{animation:none!important}.tfb .button-primary{transition:none}}';
		$css .= '@media (max-width:480px){.tfb #loginform,.tfb #lostpasswordform,.tfb #registerform{padding:22px 18px}}';
		return wp_strip_all_tags( $css );
	}

	/* ------------------------------------------------------------------ */
	/* Dashboard + toolbar                                                 */
	/* ------------------------------------------------------------------ */

	private function admin_palette() {
		$c  = $this->conf();
		$a  = $c['t']['admin'];
		$ac = $c['accent'];
		return array(
			'ac'       => $ac,
			'on'       => self::on( $ac ),
			'menu'     => $a['menu'],
			'text'     => $a['text'],
			'icon'     => $a['icon'],
			'hover'    => $a['hover'],
			'sub'      => $a['sub'],
			'bar'      => $a['bar'],
			'body'     => $a['body'],
			'strong'   => self::strong( $a['menu'] ),
			'barstr'   => self::strong( $a['bar'] ),
			'bartext'  => self::lum( $a['bar'] ) > 0.4 ? '#374151' : '#d4d4d8',
			'barsub'   => self::lum( $a['bar'] ) > 0.4 ? '#ffffff' : self::mix( $a['bar'], '#ffffff', .08 ),
			'subtext'  => self::lum( $a['sub'] ) > 0.4 ? '#4b5563' : self::mix( $a['text'], $a['sub'], .15 ),
			'link'     => self::readable( $ac, '#ffffff' ),
			'light'    => ! $a['dark'],
			'barlight' => self::lum( $a['bar'] ) > 0.4,
			'style'    => $a['style'],
			'r'        => (int) $a['radius'],
		);
	}

	public function register_scheme() {
		if ( ! $this->active( 'admin' ) ) {
			return;
		}
		$p = $this->admin_palette();
		wp_admin_css_color(
			'tf-brand',
			__( 'Terra Firma theme', 'terra-firma' ),
			TF_URL . 'assets/brand-scheme.css',
			array( $p['menu'], $p['sub'], $p['ac'], $p['text'] ),
			array( 'base' => $p['icon'], 'focus' => $p['strong'], 'current' => $p['on'] )
		);
	}

	public function force_scheme( $scheme ) {
		return $this->active( 'admin' ) && is_admin() ? 'tf-brand' : $scheme;
	}

	public function admin_body_class( $classes ) {
		if ( $this->active( 'admin' ) ) {
			$p        = $this->admin_palette();
			$classes .= ' tfb-admin tfb-admin-' . $this->conf()['template'] . ( 'pill' === $p['style'] ? ' tfb-pill' : '' ) . ( $p['light'] ? ' tfb-menu-light' : '' );
		}
		return $classes;
	}

	public function admin_css() {
		if ( ! $this->active( 'admin' ) ) {
			return;
		}
		echo '<style id="tf-brand-admin">' . $this->build_admin_css() . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built from sanitized values.
	}

	public function toolbar_css() {
		if ( is_admin() || ! is_admin_bar_showing() || ! $this->active( 'toolbar' ) ) {
			return;
		}
		echo '<style id="tf-brand-toolbar">' . $this->toolbar_rules( $this->admin_palette() ) . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built from sanitized values.
	}

	private function toolbar_rules( $p ) {
		$b    = '#wpadminbar';
		$css  = $b . '{background:' . $p['bar'] . ';' . ( $p['barlight'] ? 'border-bottom:1px solid #e5e7eb;box-sizing:border-box;' : '' ) . '}';
		$css .= $b . ' .ab-item,' . $b . ' a.ab-item,' . $b . '>#wp-toolbar span.ab-label,' . $b . '>#wp-toolbar span.noticon{color:' . $p['bartext'] . '}';
		$css .= $b . ' .ab-icon,' . $b . ' .ab-icon:before,' . $b . ' .ab-item:before,' . $b . ' .ab-item:after{color:' . ( $p['barlight'] ? '#6b7280' : '#a1a1aa' ) . '}';
		$css .= $b . ':not(.mobile) .ab-top-menu>li:hover>.ab-item,' . $b . ':not(.mobile) .ab-top-menu>li>.ab-item:focus,' . $b . '.nojq .quicklinks .ab-top-menu>li>.ab-item:focus,' . $b . ' .ab-top-menu>li.hover>.ab-item,' . $b . ' .ab-top-menu>li.menupop.hover>.ab-item{background:' . $p['barsub'] . ';color:' . $p['barstr'] . '}';
		$css .= $b . ':not(.mobile)>#wp-toolbar li:hover span.ab-label,' . $b . '>#wp-toolbar li.hover span.ab-label,' . $b . ':not(.mobile)>#wp-toolbar a:focus span.ab-label{color:' . $p['barstr'] . '}';
		$css .= $b . ':not(.mobile) li:hover .ab-icon:before,' . $b . ':not(.mobile) li:hover .ab-item:before,' . $b . ':not(.mobile) li:hover .ab-item:after,' . $b . ':not(.mobile) li:hover #adminbarsearch:before,' . $b . ' li.hover .ab-icon:before,' . $b . ' li.hover .ab-item:before{color:' . $p['ac'] . '}';
		$css .= $b . ' .menupop .ab-sub-wrapper,' . $b . ' .shortlink-input{background:' . $p['barsub'] . ';' . ( $p['barlight'] ? 'box-shadow:0 8px 24px rgba(0,0,0,.12);border:1px solid #e5e7eb;' : '' ) . 'border-radius:0 0 ' . $p['r'] . 'px ' . $p['r'] . 'px}';
		$css .= $b . ' .quicklinks .menupop ul.ab-sub-secondary,' . $b . ' .quicklinks .menupop ul.ab-sub-secondary .ab-submenu{background:' . ( $p['barlight'] ? '#f9fafb' : self::mix( $p['bar'], '#ffffff', .12 ) ) . '}';
		$css .= $b . ' .ab-submenu .ab-item,' . $b . ' .quicklinks .menupop ul li a,' . $b . ' .quicklinks .menupop.hover ul li a,' . $b . '.nojs .quicklinks .menupop:hover ul li a{color:' . $p['bartext'] . '}';
		$css .= $b . ' .quicklinks .menupop ul li a:hover,' . $b . ' .quicklinks .menupop ul li a:focus,' . $b . ' .quicklinks .menupop ul li a:hover strong,' . $b . ' .quicklinks .menupop.hover ul li a:hover,' . $b . ' .quicklinks .menupop.hover ul li a:focus,' . $b . '.nojs .quicklinks .menupop:hover ul li a:hover,' . $b . ' .quicklinks .ab-sub-wrapper .menupop.hover>a,' . $b . ' li #adminbarsearch.adminbar-focused:before,' . $b . ' .ab-submenu .ab-item:hover{color:' . self::readable( $p['ac'], $p['barsub'] ) . '}';
		$css .= $b . ' #wp-admin-bar-user-info .display-name{color:' . $p['barstr'] . '}' . $b . ' #wp-admin-bar-user-info .username{color:' . $p['bartext'] . '}';
		$css .= $b . ' .ab-top-menu>li>.ab-item .count,' . $b . ' #wp-admin-bar-updates .ab-label{border-radius:9px}';
		return $css;
	}

	public function build_admin_css() {
		$p  = $this->admin_palette();
		$c  = $this->conf();
		$m  = '#adminmenu';
		$r  = $p['r'];
		$css = 'body.tfb-admin{--tfb-ac:' . $p['ac'] . ';--tfb-on:' . $p['on'] . ';--tfb-link:' . $p['link'] . ';--tfb-r:' . $r . 'px}';

		// Typeface.
		if ( $c['admin_font'] ) {
			$f    = self::fonts()[ $c['font'] ];
			$css .= 'body.tfb-admin,body.tfb-admin #wpadminbar *:not(.ab-icon):not([class*=dashicons]){font-family:' . $f[1] . '}';
			if ( $f[1] !== $f[2] ) {
				$css .= 'body.tfb-admin .wrap>h1,body.tfb-admin .wrap>h2,body.tfb-admin #dashboard-widgets .postbox .hndle,body.tfb-admin .welcome-panel h2{font-family:' . $f[2] . ';font-weight:600}';
			}
		}

		// Page.
		$css .= 'html.wp-toolbar,body.tfb-admin{background:' . $p['body'] . '}';
		$css .= ':where(body.tfb-admin) a{color:var(--tfb-link)}:where(body.tfb-admin) a:hover,:where(body.tfb-admin) a:active{color:' . self::mix( $p['link'], '#000000', .2 ) . '}';

		// Menu.
		$css .= '#adminmenuback,#adminmenuwrap,' . $m . '{background:' . $p['menu'] . '}';
		if ( $p['light'] ) {
			$css .= '#adminmenuback{border-right:1px solid #e5e7eb;box-sizing:border-box}';
		}
		$css .= $m . ' a{color:' . $p['text'] . '}' . $m . ' div.wp-menu-image:before{color:' . $p['icon'] . '}';
		$css .= $m . ' li.menu-top:hover,' . $m . ' li.opensub>a.menu-top,' . $m . ' li>a.menu-top:focus{background:' . $p['hover'] . ';color:' . $p['strong'] . '}';
		$css .= $m . ' li.menu-top:hover>a,' . $m . ' li>a.menu-top:focus{color:' . $p['strong'] . '}';
		$css .= $m . ' li a:focus div.wp-menu-image:before,' . $m . ' li.opensub div.wp-menu-image:before,' . $m . ' li:hover div.wp-menu-image:before{color:' . ( $p['light'] ? $p['link'] : $p['strong'] ) . '}';
		$css .= $m . ' .wp-submenu,' . $m . ' .wp-has-current-submenu .wp-submenu,' . $m . ' .wp-has-current-submenu.opensub .wp-submenu,.folded ' . $m . ' .wp-has-current-submenu .wp-submenu,' . $m . ' a.wp-has-current-submenu:focus+.wp-submenu{background:' . $p['sub'] . '}';
		$css .= $m . ' .wp-submenu a,' . $m . ' .wp-has-current-submenu .wp-submenu a,.folded ' . $m . ' .wp-has-current-submenu .wp-submenu a,' . $m . ' a.wp-has-current-submenu:focus+.wp-submenu a,' . $m . ' .wp-submenu .wp-submenu-head{color:' . $p['subtext'] . '}';
		$css .= $m . ' .wp-submenu a:focus,' . $m . ' .wp-submenu a:hover,' . $m . ' .wp-has-current-submenu .wp-submenu a:focus,' . $m . ' .wp-has-current-submenu .wp-submenu a:hover,.folded ' . $m . ' .wp-has-current-submenu .wp-submenu a:hover{color:' . self::strong( $p['sub'] ) . ';background:transparent}';
		$css .= $m . ' .wp-submenu li.current a,' . $m . ' .wp-submenu li.current a:focus,' . $m . ' .wp-submenu li.current a:hover{color:' . self::strong( $p['sub'] ) . ';font-weight:600}';
		$css .= $m . ' .wp-has-current-submenu .wp-submenu li.current>a{box-shadow:inset 3px 0 ' . $p['ac'] . '}';
		$css .= $m . ' li.wp-has-submenu.wp-not-current-submenu.opensub:hover:after,' . $m . ' li.wp-has-submenu.wp-not-current-submenu:focus-within:after{border-right-color:' . $p['sub'] . '}';
		$css .= $m . ' .wp-submenu{border-radius:0 ' . $r . 'px ' . $r . 'px 0}';
		if ( $p['light'] ) {
			$css .= $m . ' .wp-not-current-submenu .wp-submenu{box-shadow:0 10px 28px rgba(0,0,0,.12);border:1px solid #e5e7eb}';
		}

		// Current item.
		$cur  = $m . ' li.wp-has-current-submenu a.wp-has-current-submenu,' . $m . ' li.current a.menu-top,.folded ' . $m . ' li.wp-has-current-submenu,.folded ' . $m . ' li.current.menu-top,' . $m . ' .wp-menu-arrow,' . $m . ' .wp-has-current-submenu .wp-submenu .wp-submenu-head,' . $m . ' .wp-menu-arrow div';
		$curi = $m . ' li.wp-has-current-submenu div.wp-menu-image:before,' . $m . ' a.current:hover div.wp-menu-image:before,' . $m . ' li.current div.wp-menu-image:before,' . $m . ' li.wp-has-current-submenu a:focus div.wp-menu-image:before,' . $m . ' li.wp-has-current-submenu.opensub div.wp-menu-image:before,' . $m . ' li:hover.wp-has-current-submenu div.wp-menu-image:before';
		if ( 'pill' === $p['style'] ) {
			$css .= '.tfb-pill ' . $m . ' li.menu-top,.tfb-pill ' . $m . ' li.menu-top:hover,.tfb-pill ' . $m . ' li.opensub>a.menu-top,.tfb-pill ' . $m . ' li>a.menu-top:focus,' . str_replace( $m, '.tfb-pill ' . $m, $cur ) . '{background:transparent}';
			$css .= '.tfb-pill ' . $m . ' li.menu-top>a.menu-top{position:relative;isolation:isolate}';
			$css .= '.tfb-pill ' . $m . ' li.menu-top>a.menu-top::before{content:"";position:absolute;inset:2px 8px;border-radius:' . $r . 'px;z-index:-1;background:transparent;transition:background .12s}';
			$css .= '.tfb-pill.folded ' . $m . ' li.menu-top>a.menu-top::before{inset:2px 4px}';
			$css .= '.tfb-pill ' . $m . ' li.menu-top:hover>a.menu-top::before,.tfb-pill ' . $m . ' li.opensub>a.menu-top::before,.tfb-pill ' . $m . ' li>a.menu-top:focus::before{background:' . $p['hover'] . '}';
			$css .= '.tfb-pill ' . $m . ' li.wp-has-current-submenu>a.wp-has-current-submenu::before,.tfb-pill ' . $m . ' li.current>a.menu-top::before{background:' . $p['ac'] . ';box-shadow:0 4px 14px -4px color-mix(in srgb,' . $p['ac'] . ' 60%,transparent)}';
			$css .= '.tfb-pill ' . $m . ' li.wp-has-current-submenu a.wp-has-current-submenu,.tfb-pill ' . $m . ' li.current a.menu-top{color:' . $p['on'] . '}';
			$css .= '.tfb-pill ul' . $m . ' a.wp-has-current-submenu:after,.tfb-pill ul' . $m . '>li.current>a.current:after{display:none}';
			$css .= '.tfb-pill ' . $m . ' .wp-has-current-submenu .wp-submenu,.tfb-pill ' . $m . ' .wp-has-current-submenu.opensub .wp-submenu{background:transparent;padding:4px 0 8px}';
			$css .= '.tfb-pill.folded ' . $m . ' .wp-has-current-submenu .wp-submenu,.tfb-pill.folded ' . $m . ' .wp-has-current-submenu.opensub .wp-submenu{background:' . $p['sub'] . '}';
			$css .= '.tfb-pill ' . $m . ' .wp-has-current-submenu .wp-submenu a{padding-left:44px;color:' . $p['text'] . '}.tfb-pill.folded ' . $m . ' .wp-has-current-submenu .wp-submenu a{padding-left:14px}';
			$css .= '.tfb-pill ' . $m . ' .wp-has-current-submenu .wp-submenu li.current>a{box-shadow:none;color:' . $p['strong'] . '}';
			$css .= '.tfb-pill ' . $m . ' .wp-has-current-submenu .wp-submenu li.current>a::before{content:"";position:absolute;left:30px;top:50%;width:6px;height:6px;margin-top:-3px;border-radius:50%;background:' . $p['ac'] . '}.tfb-pill ' . $m . ' .wp-has-current-submenu .wp-submenu li{position:relative}.tfb-pill.folded ' . $m . ' .wp-has-current-submenu .wp-submenu li.current>a::before{display:none}';
		} else {
			$css .= $cur . '{background:' . $p['ac'] . ';color:' . $p['on'] . '}';
			$css .= 'ul' . $m . ' a.wp-has-current-submenu:after,ul' . $m . '>li.current>a.current:after{border-right-color:' . $p['body'] . '}';
		}
		$css .= $curi . '{color:' . $p['on'] . '}';
		$css .= $m . ' .awaiting-mod,' . $m . ' .update-plugins{background:#e5484d;color:#fff}';
		$css .= '#collapse-button{color:' . $p['icon'] . '}#collapse-button:hover,#collapse-button:focus{color:' . $p['strong'] . '}';

		// Logo above the menu.
		$use_alt = ! $p['light'] && $c['logo_alt'];
		$logo    = $use_alt ? $c['logo_alt'] : $this->logo_src();
		if ( $c['menu_logo'] && $logo ) {
			$white = ! $p['light'] && ! $use_alt && $this->whiten( $logo );
			$wide  = self::ratio( $logo ) > 2;
			$css  .= 'body.tfb-admin #adminmenuwrap::before{content:"";display:block;height:' . ( $wide ? '40px;margin:18px 14px 12px' : '46px;margin:16px 18px 10px' ) . ';background:url("' . esc_url( $logo ) . '") left center/contain no-repeat;' . ( $white ? 'filter:brightness(0) invert(1);opacity:.92;' : '' ) . '}';
			$css  .= 'body.tfb-admin.folded #adminmenuwrap::before{height:26px;margin:12px 6px 6px;background-position:center}';
			$css  .= '@media (max-width:782px){body.tfb-admin #adminmenuwrap::before{display:none}}';
		}

		// Toolbar.
		$css .= $this->toolbar_rules( $p );

		// Buttons, fields, boxes.
		$css .= '.wp-core-ui .button,.wp-core-ui .button-secondary{color:' . $p['link'] . ';border-color:' . $p['link'] . ';border-radius:' . max( 4, $r - 2 ) . 'px}.wp-core-ui .button:hover,.wp-core-ui .button-secondary:hover{color:' . self::mix( $p['link'], '#000000', .2 ) . ';border-color:' . self::mix( $p['link'], '#000000', .2 ) . '}';
		$css .= '.wp-core-ui .button:focus,.wp-core-ui .button-secondary:focus{border-color:' . $p['link'] . ';box-shadow:0 0 0 1px ' . $p['link'] . ';color:' . $p['link'] . '}';
		$css .= '.wp-core-ui .button-primary{background:' . $p['ac'] . ';border-color:' . $p['ac'] . ';color:' . $p['on'] . ';border-radius:' . max( 4, $r - 2 ) . 'px;text-shadow:none;box-shadow:none}';
		$css .= '.wp-core-ui .button-primary:hover,.wp-core-ui .button-primary:focus{background:' . self::mix( $p['ac'], '#000000', .1 ) . ';border-color:' . self::mix( $p['ac'], '#000000', .1 ) . ';color:' . $p['on'] . '}';
		$css .= '.wp-core-ui .button-primary:focus{box-shadow:0 0 0 1px #fff,0 0 0 3px ' . $p['ac'] . '}';
		$css .= '.wp-core-ui .button-primary.active,.wp-core-ui .button-primary:active{background:' . self::mix( $p['ac'], '#000000', .18 ) . ';border-color:' . self::mix( $p['ac'], '#000000', .18 ) . ';color:' . $p['on'] . '}';
		$css .= 'input[type=checkbox]:checked::before{filter:none}input[type=radio]:checked::before{background:' . $p['link'] . '}';
		$css .= 'input[type=text]:focus,input[type=password]:focus,input[type=color]:focus,input[type=date]:focus,input[type=datetime]:focus,input[type=datetime-local]:focus,input[type=email]:focus,input[type=month]:focus,input[type=number]:focus,input[type=search]:focus,input[type=tel]:focus,input[type=time]:focus,input[type=url]:focus,input[type=week]:focus,input[type=checkbox]:focus,input[type=radio]:focus,select:focus,textarea:focus{border-color:' . $p['link'] . ';box-shadow:0 0 0 1px ' . $p['link'] . '}';
		$css .= '.wp-core-ui select:hover{color:' . $p['link'] . '}';
		$css .= '.postbox,.wrap .card,.welcome-panel{border-radius:' . $r . 'px}.postbox .postbox-header{border-radius:' . $r . 'px ' . $r . 'px 0 0}.notice,div.updated,div.error{border-radius:' . max( 4, $r - 4 ) . 'px}';
		$css .= '.wrap .page-title-action{border-radius:' . max( 4, $r - 2 ) . 'px;color:' . $p['link'] . ';border-color:' . $p['link'] . '}';
		$css .= '.view-switch a.current:before,.wp-filter .filter-links .current,.wp-filter .filter-links li>a:hover{color:' . $p['link'] . ';border-color:' . $p['ac'] . '}';
		$css .= '.wp-pointer .wp-pointer-content h3{background-color:' . $p['ac'] . ';border-color:' . $p['ac'] . '}.wp-pointer .wp-pointer-content h3:before{color:' . $p['ac'] . '}';
		$css .= '.wp-responsive-open div#wp-responsive-toggle a{background:' . $p['hover'] . '}';
		return wp_strip_all_tags( $css );
	}

	/** Inside the dashboard preview frame: hide notices so the look is what you see. */
	public function preview_admin_tweaks() {
		if ( ! $this->previewing() ) {
			return;
		}
		echo '<style>.notice,.update-nag,div.updated,div.error,#screen-meta-links{display:none!important}</style>';
	}
}

return new TF_Mod_Brand_Theme();

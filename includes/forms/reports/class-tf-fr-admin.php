<?php
defined( 'ABSPATH' ) || exit;

/**
 * The "Form Reports" admin page.
 */
class TF_FR_Admin {

	const SLUG = 'tf-form-reports';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 10000 ); // Gravity Forms builds its menu late.
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	public static function menu() {
		$cap   = tf_fr_user_can_view() ? 'read' : 'do_not_allow';
		$label = TF_FR::opt( 'menu_label', __( 'Form Reports', 'terra-firma' ) );
		if ( 'gf_edit_forms' === self::parent() ) {
			add_submenu_page( 'gf_edit_forms', $label, $label, $cap, self::SLUG, array( __CLASS__, 'render' ) );
			return;
		}
		add_menu_page( $label, $label, $cap, self::SLUG, array( __CLASS__, 'render' ), 'dashicons-chart-area', 17 );
	}

	/** Menu the reports live under: their own top-level item, or Gravity Forms' Forms menu. */
	public static function parent() {
		return 'forms' === TF_FR::opt( 'menu_place', 'top' ) && class_exists( 'GFForms' ) ? 'gf_edit_forms' : self::SLUG;
	}

	public static function is_screen( $hook ) {
		return (bool) preg_match( '/_page_' . preg_quote( self::SLUG, '/' ) . '$/', (string) $hook );
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Open reports', 'terra-firma' ) . '</a>' );
		return $links;
	}

	public static function assets( $hook ) {
		if ( ! self::is_screen( $hook ) ) {
			return;
		}
		$ver = TF_VERSION . '-' . filemtime( TF_DIR . 'assets/reports/app.js' );
		wp_enqueue_style( 'tf-fr-app', TF_URL . 'assets/reports/app.css', array(), $ver );
		wp_add_inline_style( 'tf-fr-app', TF_FR::theme_css( '.tffr' ) );
		if ( tf_fr_user_can_share() && current_user_can( 'upload_files' ) ) {
			wp_enqueue_media(); // Media library picker for the share-page logo.
		}
		wp_enqueue_script( 'tf-fr-app', TF_URL . 'assets/reports/app.js', array(), $ver, true );

		$prefs = get_user_meta( get_current_user_id(), 'tf_fr_last_view', true );

		wp_localize_script( 'tf-fr-app', 'TFFR', array(
			'rest'        => esc_url_raw( rest_url( TF_FR_Rest::NS ) ),
			'nonce'       => wp_create_nonce( 'wp_rest' ),
			'exportUrl'   => admin_url( 'admin-post.php' ),
			'exportNonce' => wp_create_nonce( 'tf_fr_export' ),
			'canExport'   => tf_fr_user_can_export(),
			'canShare'    => tf_fr_user_can_share(),
			'canBrand'    => tf_fr_user_can_share() && current_user_can( 'upload_files' ),
			'sheetScriptUrl' => TF_URL . 'assets/reports/sheet-sync.gs.txt?ver=' . TF_VERSION . '-' . filemtime( TF_DIR . 'assets/reports/sheet-sync.gs.txt' ),
			'canEdit'     => current_user_can( 'gravityforms_edit_entries' ) || current_user_can( 'manage_options' ),
			'xlsx'        => TF_FR_XLSX_Writer::supported(),
			'pollSeconds' => (int) apply_filters( 'tf_fr_poll_seconds', (int) TF_FR::opt( 'poll', 8 ) ),
			'prefs'       => is_array( $prefs ) ? $prefs : new stdClass(),
			'locale'      => str_replace( '_', '-', get_user_locale() ),
			'currency'    => class_exists( 'RGCurrency' ) ? GFCommon::get_currency() : 'USD',
			'hub'         => TF_FR_Hub::editor_context(),
		) );
	}

	public static function render() {
		if ( ! tf_fr_user_can_view() ) {
			wp_die( esc_html__( 'You do not have permission to view reports.', 'terra-firma' ) );
		}
		echo '<div class="wrap tf-fr-wrap"><h1 class="screen-reader-text">' . esc_html__( 'Form Reports', 'terra-firma' ) . '</h1>';
		echo '<div id="tf-fr-app" class="tffr" aria-live="polite"><p class="tf-fr-boot">' . esc_html__( 'Loading reports…', 'terra-firma' ) . '</p></div>';
		echo '<noscript>' . esc_html__( 'Form Reports needs JavaScript turned on.', 'terra-firma' ) . '</noscript></div>';
	}
}

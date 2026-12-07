<?php
defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/forms/class-tf-forms-module.php';

define( 'TF_FR_DB_VERSION', '1' );

/**
 * Settings and helpers shared by the Form Reports code in includes/forms/reports/.
 * Everything a site might want to change is a module setting here; developers
 * can also use the tf_fr_* filters listed in the module's description.
 */
class TF_FR {

	/** A Form Reports module setting. */
	public static function opt( $key, $default = '' ) {
		$v = TF_Settings::get_value( 'forms_reports', $key, $default );
		if ( 'logo_id' === $key ) {
			$url = (string) TF_Settings::get_value( 'forms_reports', 'logo', '' );
			return '' !== $url ? (int) attachment_url_to_postid( $url ) : 0;
		}
		return ( '' === $v || null === $v ) ? $default : $v;
	}

	/** The colour variables the report screens use, with the module's colours. */
	public static function theme_css( $selector ) {
		$map  = array(
			'color_header' => array( '--ink', '#1b2236' ),
			'color_accent' => array( '--cobalt', '#2b44c4' ),
			'color_mark'   => array( '--marigold', '#ffd45c' ),
			'color_bg'     => array( '--paper', '#f4f6f9' ),
		);
		$vars = '';
		foreach ( $map as $key => $def ) {
			$c = sanitize_hex_color( (string) self::opt( $key, $def[1] ) );
			if ( $c && strtolower( $c ) !== $def[1] ) {
				$vars .= $def[0] . ':' . $c . ';';
				if ( '--cobalt' === $def[0] ) {
					$vars .= '--cobalt-2:' . $c . ';';
				}
				if ( '--ink' === $def[0] ) {
					$vars .= '--ink-2:' . $c . ';';
				}
			}
		}
		return '' === $vars ? '' : $selector . '{' . $vars . '}';
	}

	public static function theme_style( $selector ) {
		$css = self::theme_css( $selector );
		return '' === $css ? '' : '<style>' . $css . '</style>';
	}
}

/* Permission checks used throughout the reports code (filterable). */

if ( ! function_exists( 'tf_fr_user_can_view' ) ) {
	function tf_fr_user_can_view() {
		$can = current_user_can( 'manage_options' ) || current_user_can( 'gravityforms_view_entries' ) || current_user_can( 'gform_full_access' );
		foreach ( (array) TF_FR::opt( 'view_roles', array() ) as $role ) {
			if ( $role && current_user_can( $role ) ) {
				$can = true;
			}
		}
		return (bool) apply_filters( 'tf_fr_user_can_view', $can );
	}
	function tf_fr_user_can_export() {
		$can = current_user_can( 'manage_options' ) || current_user_can( 'gravityforms_export_entries' ) || current_user_can( 'gform_full_access' );
		return (bool) apply_filters( 'tf_fr_user_can_export', $can );
	}
	function tf_fr_user_can_share() {
		return (bool) apply_filters( 'tf_fr_user_can_share', tf_fr_user_can_export() );
	}
	function tf_fr_user_can_view_form( $form_id ) {
		return (bool) apply_filters( 'tf_fr_user_can_view_form', tf_fr_user_can_view(), (int) $form_id );
	}
}

class TF_Mod_Forms_Reports extends TF_Forms_Module {

	public $id   = 'forms_reports';
	public $wide = true;

	public function title() {
		return __( 'Form Reports', 'terra-firma' );
	}

	public function description() {
		return __( 'Live reports for Gravity Forms entries: pick and reorder columns, sort, filter, save views, see charts and export to CSV or Excel. Share read-only links that update themselves (with optional Google Sheets sync), and give clients one password-protected report hub at an easy address such as /form-reports/.', 'terra-firma' );
	}

	public function fields() {
		$roles = array();
		foreach ( wp_roles()->roles as $slug => $r ) {
			if ( 'administrator' !== $slug ) {
				$roles[ $slug ] = translate_user_role( $r['name'] );
			}
		}
		return array(
			array( 'key' => 's_menu', 'type' => 'section', 'label' => __( 'Where the reports are', 'terra-firma' ) ),
			array( 'key' => 'menu_label', 'type' => 'text', 'label' => __( 'Menu name', 'terra-firma' ), 'default' => __( 'Form Reports', 'terra-firma' ) ),
			array(
				'key'     => 'menu_place',
				'type'    => 'select',
				'label'   => __( 'Show it', 'terra-firma' ),
				'options' => array(
					'top'   => __( 'As its own item in the admin menu', 'terra-firma' ),
					'forms' => __( 'Under Forms', 'terra-firma' ),
				),
				'default' => 'top',
			),
			array( 'key' => 'view_roles', 'type' => 'multicheck', 'label' => __( 'Also let these roles view reports (administrators and anyone who can view Gravity Forms entries always can)', 'terra-firma' ), 'options' => $roles, 'default' => array() ),

			array( 'key' => 's_look', 'type' => 'section', 'label' => __( 'Look', 'terra-firma' ), 'description' => __( 'Used on the Reports screen, share links and the report hub.', 'terra-firma' ) ),
			array( 'key' => 'logo', 'type' => 'image', 'label' => __( 'Logo for share links and the hub', 'terra-firma' ), 'default' => '', 'description' => __( 'A logo chosen in the Share panel wins; blank uses the site logo.', 'terra-firma' ) ),
			array( 'key' => 'color_header', 'type' => 'color', 'label' => __( 'Header and text colour', 'terra-firma' ), 'default' => '#1b2236' ),
			array( 'key' => 'color_accent', 'type' => 'color', 'label' => __( 'Accent colour (links, buttons, focus)', 'terra-firma' ), 'default' => '#2b44c4' ),
			array( 'key' => 'color_mark', 'type' => 'color', 'label' => __( 'Highlight colour (new entries, totals)', 'terra-firma' ), 'default' => '#ffd45c' ),
			array( 'key' => 'color_bg', 'type' => 'color', 'label' => __( 'Page background on share links and the hub', 'terra-firma' ), 'default' => '#f4f6f9' ),

			array( 'key' => 's_live', 'type' => 'section', 'label' => __( 'Live updates and limits', 'terra-firma' ) ),
			array( 'key' => 'poll', 'type' => 'number', 'label' => __( 'Reports screen checks for new entries every (seconds)', 'terra-firma' ), 'default' => 8 ),
			array( 'key' => 'share_poll', 'type' => 'number', 'label' => __( 'Share links and the hub check every (seconds)', 'terra-firma' ), 'default' => 15 ),
			array( 'key' => 'share_max_rows', 'type' => 'number', 'label' => __( 'Most entries a share link shows on one page (“All”)', 'terra-firma' ), 'default' => 5000 ),
			array( 'key' => 'share_max_export', 'type' => 'number', 'label' => __( 'Most entries in a share link’s CSV download', 'terra-firma' ), 'default' => 20000 ),

			array( 'key' => 's_addr', 'type' => 'section', 'label' => __( 'Addresses', 'terra-firma' ), 'description' => __( 'Changing an address breaks links already sent out.', 'terra-firma' ) ),
			array( 'key' => 'share_slug', 'type' => 'slug', 'label' => __( 'Share links start with', 'terra-firma' ), 'default' => 'live-report' ),
			array( 'key' => 'hub_slug', 'type' => 'slug', 'label' => __( 'Report hub address (until set on the Report hub screen)', 'terra-firma' ), 'default' => 'form-reports' ),
			array( 'key' => 'hub_title', 'type' => 'text', 'label' => __( 'Report hub title (until set on the Report hub screen)', 'terra-firma' ), 'default' => __( 'Form Reports', 'terra-firma' ) ),
			array( 'key' => 'hub_columns', 'type' => 'number', 'label' => __( 'Columns a new hub tab starts with', 'terra-firma' ), 'default' => 13 ),

			array(
				'key'         => 's_dev',
				'type'        => 'section',
				'label'       => __( 'For developers', 'terra-firma' ),
				'description' => __( 'Filters: tf_fr_user_can_view, tf_fr_user_can_view_form, tf_fr_user_can_export, tf_fr_user_can_share, tf_fr_columns, tf_fr_field_display_value, tf_fr_export_columns, tf_fr_where_parts, tf_fr_index_row, tf_fr_share_payload, tf_fr_poll_seconds, tf_fr_share_slug. WP-CLI: wp tf reports reindex [--form=ID].', 'terra-firma' ),
			),
		);
	}

	protected function card_note() {
		if ( class_exists( 'GFLR_Installer' ) ) {
			return __( 'The separate “Form Reports” plugin (Delta Form Reports / GF Live Reports) is active. Deactivate it before switching this on; this module stays off while it’s active.', 'terra-firma' );
		}
		return __( 'Open the reports from the admin menu. The Report hub screen sets the password-protected hub.', 'terra-firma' );
	}

	public function boot() {
		if ( class_exists( 'GFLR_Installer' ) ) {
			return; // The standalone plugin uses the same addresses; don't run both.
		}
		parent::boot();
	}

	protected function hooks() {
		$dir = TF_DIR . 'includes/forms/reports/';
		foreach ( array( 'installer', 'fields', 'indexer', 'query', 'views', 'rest', 'xlsx-writer', 'exporter', 'shares', 'hub', 'admin' ) as $f ) {
			require_once $dir . 'class-tf-fr-' . $f . '.php';
		}
		TF_FR_Installer::maybe_upgrade();
		TF_FR_Indexer::init();
		TF_FR_Rest::init();
		TF_FR_Exporter::init();
		TF_FR_Shares::init();
		TF_FR_Hub::init();
		TF_FR_Admin::init();
	}
}

return new TF_Mod_Forms_Reports();

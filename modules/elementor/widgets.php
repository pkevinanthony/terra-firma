<?php
defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/elementor/class-tf-el.php';
require_once TF_DIR . 'includes/elementor/class-tf-el-ext.php';

class TF_Mod_Elementor_Widgets extends TF_Module {

	public $id       = 'elementor_widgets';
	public $category = 'elementor';

	public function title() {
		return __( 'Elementor Widgets', 'terra-firma' );
	}

	public function description() {
		return __( 'Adds 77 Terra Firma widgets to Elementor – info boxes, pricing tables, countdowns, accordions with FAQ schema, tabs, carousels, galleries, popups, charts, post grids, tables, event calendars, maps, menus, live search, tables of contents, protected content, WooCommerce product grids, form styling, social feeds and more – plus extensions for every section and widget (conditional display, animations, parallax, particles, glass, tooltips, dynamic tags) and a site header and footer builder – in their own “Terra Firma” group. Each widget’s styles and scripts load only on pages that use it. Also: link a whole section, a back-to-top button and a reading progress bar.', 'terra-firma' );
	}

	public function fields() {
		$opts = array();
		foreach ( TF_El::widgets() as $id => $w ) {
			$need        = TF_El::needs_label( $w );
			$opts[ $id ] = $need ? $w[1] . ' (' . $need . ')' : $w[1];
		}
		$tpls = array( '0' => __( '— The theme’s own —', 'terra-firma' ) );
		if ( post_type_exists( 'elementor_library' ) ) {
			foreach ( get_posts( array( 'post_type' => 'elementor_library', 'posts_per_page' => 200, 'post_status' => 'publish', 'orderby' => 'title', 'order' => 'ASC', 'no_found_rows' => true ) ) as $t ) {
				$tpls[ (string) $t->ID ] = $t->post_title ? $t->post_title : '#' . $t->ID;
			}
		}
		if ( defined( 'ELEMENTOR_PRO_VERSION' ) ) {
			$tpls = array( '0' => __( '— Elementor Pro’s Theme Builder is active; use it instead —', 'terra-firma' ) );
		}
		return array(
			array( 'key' => 'widgets', 'type' => 'multicheck', 'label' => __( 'Widgets', 'terra-firma' ), 'options' => $opts, 'default' => array_keys( $opts ), 'description' => __( 'Switched-off widgets disappear from the Elementor panel. Pages that already use one show nothing in its place until it’s switched back on.', 'terra-firma' ) ),
			array( 'key' => 'extensions', 'type' => 'multicheck', 'label' => __( 'Extensions', 'terra-firma' ), 'options' => TF_El_Ext::all(), 'default' => array_keys( TF_El_Ext::all() ), 'description' => __( 'Settings added to Elementor’s own sections, containers and widgets (Advanced tab). Switch off any you don’t use to keep the editor tidy.', 'terra-firma' ) ),
			array( 'key' => 'header_tpl', 'type' => 'select', 'label' => __( 'Site header', 'terra-firma' ), 'options' => $tpls, 'default' => '0', 'description' => __( 'Design a header as an Elementor template (Templates › Saved Templates), then pick it here to use it on every page. Works with themes made for Elementor, such as Hello, Astra, GeneratePress, OceanWP and Kadence.', 'terra-firma' ) ),
			array( 'key' => 'footer_tpl', 'type' => 'select', 'label' => __( 'Site footer', 'terra-firma' ), 'options' => $tpls, 'default' => '0' ),
			array( 'key' => 'hf_exclude', 'type' => 'text', 'label' => __( 'Keep the theme’s own header and footer on these pages (IDs, comma separated)', 'terra-firma' ), 'default' => '' ),
			array( 'key' => 'wrapper_link', 'type' => 'checkbox', 'label' => __( 'Let sections, containers and columns be links (Advanced › Link)', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'scroll_top', 'type' => 'checkbox', 'label' => __( 'Show a back-to-top button', 'terra-firma' ), 'default' => false ),
			array( 'key' => 'scroll_top_side', 'type' => 'select', 'label' => __( 'Back-to-top button side', 'terra-firma' ), 'options' => array( 'right' => __( 'Right', 'terra-firma' ), 'left' => __( 'Left', 'terra-firma' ) ), 'default' => 'right' ),
			array( 'key' => 'reading_progress', 'type' => 'select', 'label' => __( 'Reading progress bar', 'terra-firma' ), 'options' => array( 'off' => __( 'Off', 'terra-firma' ), 'posts' => __( 'On blog posts', 'terra-firma' ), 'all' => __( 'On every single page and post', 'terra-firma' ) ), 'default' => 'off' ),
			array( 'key' => 'reading_position', 'type' => 'select', 'label' => __( 'Reading progress bar position', 'terra-firma' ), 'options' => array( 'top' => __( 'Top of the screen', 'terra-firma' ), 'bottom' => __( 'Bottom of the screen', 'terra-firma' ) ), 'default' => 'top' ),
			array( 'key' => 'accent', 'type' => 'color', 'label' => __( 'Button and bar color', 'terra-firma' ), 'default' => '#5b7f6a' ),
		);
	}

	public function card_extra() {
		if ( TF_Settings::is_enabled( $this->id ) && ! did_action( 'elementor/loaded' ) ) {
			echo '<p class="tf-muted tf-small">' . esc_html__( 'Elementor isn’t active on this site, so only the back-to-top button and reading progress bar do anything.', 'terra-firma' ) . '</p>';
		}
	}

	public function init() {
		// The back-to-top button and reading bar work with or without Elementor.
		add_action( 'wp_footer', array( 'TF_El', 'footer' ), 20 );
		if ( did_action( 'elementor/loaded' ) ) {
			TF_El::boot( $this );
		} else {
			add_action( 'elementor/loaded', function () { TF_El::boot( $this ); } );
			add_action( 'init', array( $this, 'boot_late' ), 0 );
		}
	}

	/** Without Elementor, still give the footer extras their settings. */
	public function boot_late() {
		if ( ! did_action( 'elementor/loaded' ) ) {
			TF_El::boot_extras( $this );
		}
	}
}

return new TF_Mod_Elementor_Widgets();

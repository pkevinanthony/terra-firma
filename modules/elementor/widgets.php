<?php
defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/elementor/class-tf-el.php';

class TF_Mod_Elementor_Widgets extends TF_Module {

	public $id       = 'elementor_widgets';
	public $category = 'elementor';

	public function title() {
		return __( 'Elementor Widgets', 'terra-firma' );
	}

	public function description() {
		return __( 'Adds 77 Terra Firma widgets to Elementor – info boxes, pricing tables, countdowns, accordions with FAQ schema, tabs, carousels, galleries, popups, charts, post grids, tables, event calendars, maps, menus, live search, tables of contents, protected content, WooCommerce product grids, form styling, social feeds and more – in their own “Terra Firma” group. Each widget’s styles and scripts load only on pages that use it. Also: link a whole section, a back-to-top button and a reading progress bar.', 'terra-firma' );
	}

	public function fields() {
		$opts = array();
		foreach ( TF_El::widgets() as $id => $w ) {
			$need        = TF_El::needs_label( $w );
			$opts[ $id ] = $need ? $w[1] . ' (' . $need . ')' : $w[1];
		}
		return array(
			array( 'key' => 'widgets', 'type' => 'multicheck', 'label' => __( 'Widgets', 'terra-firma' ), 'options' => $opts, 'default' => array_keys( $opts ), 'description' => __( 'Switched-off widgets disappear from the Elementor panel. Pages that already use one show nothing in its place until it’s switched back on.', 'terra-firma' ) ),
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

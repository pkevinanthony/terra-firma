<?php
/**
 * Hero headers: fast full-screen video or picture headers with text and buttons,
 * plus an importer that rebuilds a Slider Revolution slider as a hero.
 * This was the Terra Nova plugin; heroes made with it carry straight over.
 */

defined( 'ABSPATH' ) || exit;

class TF_Mod_Hero extends TF_Module {

	public $id       = 'content_hero';
	public $category = 'content';

	public function title() {
		return __( 'Hero Headers', 'terra-firma' );
	}

	public function description() {
		return __( 'Big video or picture headers with a headline and buttons, laid out for desktop, notebook, tablet and phone. The picture shows instantly and the video fades in once it plays, so they load many times faster than a slider plugin. Can rebuild a Slider Revolution slider for you.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array(
				'key'         => 'offset',
				'type'        => 'text',
				'label'       => __( 'Your site header (CSS selector)', 'terra-firma' ),
				'description' => __( 'Heroes set to fill the screen sit below this, so nothing hides under the header. Several can be separated by commas; whichever is showing counts. Each hero can override it.', 'terra-firma' ),
				'placeholder' => '#masthead, .site-header',
				'default'     => '',
			),
			array(
				'key'         => 'delay',
				'type'        => 'select',
				'label'       => __( 'Start background videos', 'terra-firma' ),
				'description' => __( 'The picture shows straight away either way. Waiting keeps the video’s download from slowing the first view of the page, which also helps your PageSpeed score. Scrolling or tapping starts it sooner.', 'terra-firma' ),
				'options'     => array(
					'1' => __( '1 second after the page loads', 'terra-firma' ),
					'3' => __( '3 seconds after the page loads (recommended)', 'terra-firma' ),
					'5' => __( '5 seconds after the page loads', 'terra-firma' ),
				),
				'default'     => '3',
			),
			array(
				'key'         => 'cap',
				'type'        => 'select',
				'label'       => __( 'Who can make and edit heroes', 'terra-firma' ),
				'options'     => array(
					'edit_pages'     => __( 'Editors and administrators', 'terra-firma' ),
					'manage_options' => __( 'Administrators only', 'terra-firma' ),
				),
				'default'     => 'edit_pages',
			),
		);
	}

	/** The Terra Nova plugin registers the same heroes; only one may run. */
	private function terra_nova_active() {
		return defined( 'TN_VERSION' ) || class_exists( 'TN_Hero', false );
	}

	public function init() {
		// Terra Nova loads after Terra Firma, so check for it once every plugin is in.
		add_action( 'plugins_loaded', array( $this, 'start' ), 5 );
	}

	public function start() {
		if ( $this->terra_nova_active() ) {
			add_action( 'admin_notices', array( $this, 'tn_notice' ) );
			return;
		}
		require_once TF_DIR . 'includes/hero/class-tf-hero.php';
		require_once TF_DIR . 'includes/hero/class-tf-hero-import.php';
		TF_Hero::init(
			array(
				'offset' => (string) $this->get( 'offset', '' ),
				'delay'  => (float) $this->get( 'delay', '3' ),
				'cap'    => (string) $this->get( 'cap', 'edit_pages' ),
			)
		);
		if ( is_admin() ) {
			require_once TF_DIR . 'includes/hero/class-tf-hero-admin.php';
			TF_Hero_Admin::init();
		}
	}

	public function tn_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Hero Headers is waiting for Terra Nova to be switched off.', 'terra-firma' ) . '</strong> '
			. esc_html__( 'Terra Nova is now part of Terra Firma. Deactivate the Terra Nova plugin and your heroes, shortcodes and WPBakery elements carry on working from Terra Firma, with nothing to redo.', 'terra-firma' )
			. ' <a href="' . esc_url( admin_url( 'plugins.php' ) ) . '">' . esc_html__( 'Go to Plugins', 'terra-firma' ) . '</a></p></div>';
	}

	public function card_extra() {
		$on = TF_Settings::is_on( $this->id );
		echo '<div class="tf-hero-how">';
		echo '<p><strong>' . esc_html__( 'How to use it', 'terra-firma' ) . '</strong></p><ol>';
		echo '<li>' . esc_html__( 'Switch this on, then go to Terra Firma › Heroes and add a hero — or import one from Slider Revolution.', 'terra-firma' ) . '</li>';
		echo '<li>' . esc_html__( 'Choose the video and picture, then add text, buttons and shapes. Each can be placed differently on desktop, notebook, tablet and phone.', 'terra-firma' ) . '</li>';
		echo '<li>' . esc_html__( 'Publish and check it in the preview at each screen size.', 'terra-firma' ) . '</li>';
		echo '<li>' . esc_html__( 'Put it at the top of a page with the Hero block, the WPBakery “Hero” element or its shortcode, e.g. [tf_hero id="123"].', 'terra-firma' ) . '</li></ol>';
		if ( $this->terra_nova_active() ) {
			echo '<div class="tf-alert tf-alert-warn">' . esc_html__( 'The Terra Nova plugin is still active. Deactivate it on the Plugins screen and your heroes carry on from here.', 'terra-firma' ) . '</div>';
		} elseif ( $on && post_type_exists( 'tn_hero' ) ) {
			$n = (int) ( wp_count_posts( 'tn_hero' )->publish ?? 0 );
			echo '<p class="tf-row">';
			echo '<a class="tf-btn tf-btn-sm" href="' . esc_url( admin_url( 'edit.php?post_type=tn_hero' ) ) . '">' . esc_html( sprintf( /* translators: %d: number of heroes */ _n( 'Open Heroes (%d)', 'Open Heroes (%d)', $n, 'terra-firma' ), $n ) ) . '</a> ';
			echo '<a class="tf-btn tf-btn-sm" href="' . esc_url( admin_url( 'post-new.php?post_type=tn_hero' ) ) . '">' . esc_html__( 'Add hero', 'terra-firma' ) . '</a> ';
			if ( shortcode_exists( 'rev_slider' ) ) {
				echo '<a class="tf-btn tf-btn-sm" href="' . esc_url( admin_url( 'admin.php?page=tf-hero-import' ) ) . '">' . esc_html__( 'Import from Slider Revolution', 'terra-firma' ) . '</a>';
			}
			echo '</p>';
		}
		echo '</div>';
	}
}

return new TF_Mod_Hero();

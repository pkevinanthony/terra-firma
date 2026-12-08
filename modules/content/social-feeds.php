<?php
/**
 * Social Feeds: Instagram, Facebook Page, YouTube and WooCommerce review feeds on your own pages,
 * as a grid, masonry, carousel or list, with a lightbox. Instagram and Facebook connect through
 * Terra Firma's approved app, so there's no developer app to make.
 */

defined( 'ABSPATH' ) || exit;

class TF_Mod_Social extends TF_Module {

	public $id       = 'content_social';
	public $category = 'content';
	public $also     = array( 'store' );

	public function title() {
		return __( 'Social Feeds', 'terra-firma' );
	}

	public function description() {
		return __( 'Show your Instagram, Facebook Page and YouTube posts, Google and WooCommerce reviews, and hand-picked TikTok, X or other posts, on any page – as a grid, masonry wall, carousel or list, with a lightbox. Connect with one click; pictures are kept on your own site so feeds load fast and keep working if a network is down.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array(
				'key'         => 'refresh',
				'type'        => 'select',
				'label'       => __( 'Check for new posts', 'terra-firma' ),
				'options'     => array(
					'hourly'     => __( 'Every hour', 'terra-firma' ),
					'twicedaily' => __( 'Twice a day', 'terra-firma' ),
					'daily'      => __( 'Once a day', 'terra-firma' ),
				),
				'default'     => 'hourly',
			),
			array(
				'key'         => 'alert',
				'type'        => 'checkbox',
				'label'       => __( 'Email me if an account stops updating', 'terra-firma' ),
				'description' => __( 'At most once a day per account – for example when a password change disconnects Instagram. Feeds keep showing the last posts meanwhile.', 'terra-firma' ),
				'default'     => true,
			),
			array(
				'key'         => 'alert_to',
				'type'        => 'email',
				'label'       => __( 'Send those emails to', 'terra-firma' ),
				'placeholder' => get_option( 'admin_email' ),
				'description' => __( 'Blank uses the site admin email.', 'terra-firma' ),
				'default'     => '',
			),
			array(
				'key'         => 'cap',
				'type'        => 'select',
				'label'       => __( 'Who can make and edit feeds', 'terra-firma' ),
				'options'     => array(
					'edit_pages'     => __( 'Editors and administrators', 'terra-firma' ),
					'manage_options' => __( 'Administrators only', 'terra-firma' ),
				),
				'default'     => 'edit_pages',
			),
		);
	}

	public function init() {
		require_once TF_DIR . 'includes/social/class-tf-social.php';
		require_once TF_DIR . 'includes/social/class-tf-social-render.php';
		TF_Social::init(
			array(
				'refresh'  => (string) $this->get( 'refresh', 'hourly' ),
				'alert'    => (bool) $this->get( 'alert', true ),
				'alert_to' => (string) $this->get( 'alert_to', '' ),
				'cap'      => (string) $this->get( 'cap', 'edit_pages' ),
			)
		);
		if ( is_admin() ) {
			require_once TF_DIR . 'includes/social/class-tf-social-admin.php';
			TF_Social_Admin::init();
		}
	}

	public function card_extra() {
		echo '<div class="tf-hero-how">';
		echo '<p><strong>' . esc_html__( 'How to use it', 'terra-firma' ) . '</strong></p><ol>';
		echo '<li>' . esc_html__( 'Switch this on, then go to Terra Firma › Social Accounts and connect Instagram or a Facebook Page, add a YouTube channel, your Google or WooCommerce reviews, or paste links to TikTok, X and other posts.', 'terra-firma' ) . '</li>';
		echo '<li>' . esc_html__( 'Under Terra Firma › Social Feeds, add a feed: pick one or more accounts, a layout and how many posts. The preview updates as you go. Hide any post, or link a post to a product.', 'terra-firma' ) . '</li>';
		echo '<li>' . esc_html__( 'Put it on a page with the Social Feed block or its shortcode, e.g. [tf_feed id="123"].', 'terra-firma' ) . '</li></ol>';
		echo '<p class="description">' . esc_html__( 'Instagram needs a Business or Creator account (free to switch in the Instagram app). Personal accounts can no longer be shown by any plugin.', 'terra-firma' ) . '</p>';
		if ( TF_Settings::is_on( $this->id ) && post_type_exists( 'tf_feed' ) ) {
			$n = (int) ( wp_count_posts( 'tf_feed' )->publish ?? 0 );
			echo '<p class="tf-row">';
			echo '<a class="tf-btn tf-btn-sm" href="' . esc_url( admin_url( 'admin.php?page=tf-social' ) ) . '">' . esc_html__( 'Social Accounts', 'terra-firma' ) . '</a> ';
			echo '<a class="tf-btn tf-btn-sm" href="' . esc_url( admin_url( 'edit.php?post_type=tf_feed' ) ) . '">' . esc_html( sprintf( /* translators: %d: number of feeds */ __( 'Open Feeds (%d)', 'terra-firma' ), $n ) ) . '</a> ';
			echo '<a class="tf-btn tf-btn-sm" href="' . esc_url( admin_url( 'post-new.php?post_type=tf_feed' ) ) . '">' . esc_html__( 'Add feed', 'terra-firma' ) . '</a>';
			echo '</p>';
		}
		echo '</div>';
	}
}

return new TF_Mod_Social();

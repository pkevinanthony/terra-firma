<?php
defined( 'ABSPATH' ) || exit;

class TF_El_Social_Feed extends TF_El_Widget {

	const ID = 'social-feed';

	public function get_style_depends() {
		return array( 'tf-social' );
	}

	public function get_script_depends() {
		return array( 'tf-social' );
	}

	public function get_icon() {
		return 'eicon-instagram-gallery';
	}

	public function get_keywords() {
		return array( 'social', 'instagram', 'facebook', 'reviews', 'google reviews', 'youtube', 'feed', 'business reviews' );
	}

	protected function register_controls() {
		$feeds = array( '' => __( '— Choose a feed —', 'terra-firma' ) );
		foreach ( get_posts( array( 'post_type' => TF_Social::CPT, 'posts_per_page' => 100, 'post_status' => 'publish', 'orderby' => 'title', 'order' => 'ASC', 'no_found_rows' => true ) ) as $p ) {
			$feeds[ (string) $p->ID ] = $p->post_title ? $p->post_title : '#' . $p->ID;
		}
		$this->section( 'c_feed', __( 'Feed', 'terra-firma' ) );
		$this->select( 'feed', __( 'Feed', 'terra-firma' ), $feeds, '', array( 'description' => __( 'Feeds are made under Terra Firma › Social Feeds: Instagram, Facebook, YouTube, Google reviews and your store’s reviews. Its layout and colors are set there.', 'terra-firma' ) ) );
		$this->end();
	}

	protected function render() {
		$s  = $this->s();
		$id = (int) $s['feed'];
		if ( ! $id ) {
			if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
				echo '<p class="tf-el-empty">' . esc_html__( 'Choose a feed. Make one first under Terra Firma › Social Feeds.', 'terra-firma' ) . '</p>';
			}
			return;
		}
		echo TF_Social_Render::shortcode( array( 'id' => $id ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- The feed renderer escapes its output.
	}
}

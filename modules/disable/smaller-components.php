<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Smaller_Components extends TF_Module {

	public $id       = 'smaller_components';
	public $category = 'disable';

	public function title() {
		return __( 'Disable Smaller Components', 'terra-firma' );
	}

	public function description() {
		return __( 'Trim WordPress extras that add requests or markup to every page.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array(
				'key'     => 'items',
				'type'    => 'multicheck',
				'label'   => __( 'Disable', 'terra-firma' ),
				'options' => array(
					'emojis'           => __( 'Emoji script and styles', 'terra-firma' ),
					'embeds'           => __( 'oEmbed (embedding this site elsewhere and the wp-embed script)', 'terra-firma' ),
					'generator'        => __( 'WordPress version meta tag', 'terra-firma' ),
					'rsd'              => __( 'Really Simple Discovery (RSD) link', 'terra-firma' ),
					'wlw'              => __( 'Windows Live Writer manifest link', 'terra-firma' ),
					'shortlink'        => __( 'Shortlink tag', 'terra-firma' ),
					'rest_link'        => __( 'REST API link tag and header', 'terra-firma' ),
					'jquery_migrate'   => __( 'jQuery Migrate on the front end', 'terra-firma' ),
					'dashicons'        => __( 'Dashicons on the front end for logged-out visitors', 'terra-firma' ),
					'self_pingbacks'   => __( 'Self-pingbacks', 'terra-firma' ),
					'app_passwords'    => __( 'Application Passwords', 'terra-firma' ),
					'remote_patterns'  => __( 'Remote block patterns from WordPress.org', 'terra-firma' ),
				),
				'default' => array( 'emojis', 'generator', 'rsd', 'wlw', 'shortlink', 'self_pingbacks' ),
			),
		);
	}

	private function on( $item ) {
		return in_array( $item, (array) $this->get( 'items', array() ), true );
	}

	public function init() {
		if ( $this->on( 'emojis' ) ) {
			remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
			remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
			remove_action( 'wp_print_styles', 'print_emoji_styles' );
			remove_action( 'admin_print_styles', 'print_emoji_styles' );
			remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
			remove_action( 'admin_enqueue_scripts', 'wp_enqueue_emoji_styles' );
			remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
			remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
			remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
			add_filter( 'emoji_svg_url', '__return_false' );
			add_filter( 'tiny_mce_plugins', array( $this, 'tinymce_emoji' ) );
			add_filter( 'wp_resource_hints', array( $this, 'emoji_hints' ), 10, 2 );
		}
		if ( $this->on( 'embeds' ) ) {
			remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
			remove_action( 'wp_head', 'wp_oembed_add_host_js' );
			remove_action( 'rest_api_init', 'wp_oembed_register_route' );
			add_filter( 'embed_oembed_discover', '__return_false' );
			add_action( 'wp_footer', array( $this, 'dequeue_embed' ) );
		}
		if ( $this->on( 'generator' ) ) {
			remove_action( 'wp_head', 'wp_generator' );
			add_filter( 'the_generator', '__return_empty_string' );
		}
		if ( $this->on( 'rsd' ) ) {
			remove_action( 'wp_head', 'rsd_link' );
		}
		if ( $this->on( 'wlw' ) ) {
			remove_action( 'wp_head', 'wlwmanifest_link' );
		}
		if ( $this->on( 'shortlink' ) ) {
			remove_action( 'wp_head', 'wp_shortlink_wp_head', 10 );
			remove_action( 'template_redirect', 'wp_shortlink_header', 11 );
		}
		if ( $this->on( 'rest_link' ) ) {
			remove_action( 'wp_head', 'rest_output_link_wp_head', 10 );
			remove_action( 'template_redirect', 'rest_output_link_header', 11 );
		}
		if ( $this->on( 'jquery_migrate' ) ) {
			add_action( 'wp_default_scripts', array( $this, 'jquery_migrate' ) );
		}
		if ( $this->on( 'dashicons' ) ) {
			add_action( 'wp_enqueue_scripts', array( $this, 'dashicons' ), 100 );
		}
		if ( $this->on( 'self_pingbacks' ) ) {
			add_action( 'pre_ping', array( $this, 'self_ping' ) );
		}
		if ( $this->on( 'app_passwords' ) ) {
			add_filter( 'wp_is_application_passwords_available', '__return_false' );
		}
		if ( $this->on( 'remote_patterns' ) ) {
			add_filter( 'should_load_remote_block_patterns', '__return_false' );
		}
	}

	public function tinymce_emoji( $plugins ) {
		return is_array( $plugins ) ? array_diff( $plugins, array( 'wpemoji' ) ) : array();
	}

	public function emoji_hints( $urls, $type ) {
		if ( 'dns-prefetch' === $type ) {
			$urls = array_filter(
				$urls,
				function ( $u ) {
					return false === strpos( is_array( $u ) ? (string) ( $u['href'] ?? '' ) : (string) $u, 's.w.org/images/core/emoji' );
				}
			);
		}
		return $urls;
	}

	public function dequeue_embed() {
		wp_dequeue_script( 'wp-embed' );
	}

	public function jquery_migrate( $scripts ) {
		if ( ! is_admin() && isset( $scripts->registered['jquery'] ) ) {
			$scripts->registered['jquery']->deps = array_diff( $scripts->registered['jquery']->deps, array( 'jquery-migrate' ) );
		}
	}

	public function dashicons() {
		if ( ! is_user_logged_in() ) {
			wp_dequeue_style( 'dashicons' );
		}
	}

	public function self_ping( &$links ) {
		$home = home_url();
		foreach ( $links as $i => $link ) {
			if ( 0 === strpos( $link, $home ) ) {
				unset( $links[ $i ] );
			}
		}
	}
}

return new TF_Mod_Smaller_Components();

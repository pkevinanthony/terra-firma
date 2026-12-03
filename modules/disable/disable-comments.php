<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Disable_Comments extends TF_Module {

	public $id       = 'disable_comments';
	public $category = 'disable';

	public function title() {
		return __( 'Disable Comments', 'terra-firma' );
	}

	public function description() {
		return __( 'Turn off comments and trackbacks. Choose “everywhere” to also remove the Comments menu, admin bar item, dashboard widget, REST endpoints and feeds.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array(
				'key'     => 'scope',
				'type'    => 'select',
				'label'   => __( 'Disable', 'terra-firma' ),
				'options' => array(
					'all'      => __( 'Everywhere', 'terra-firma' ),
					'selected' => __( 'Only on the post types below', 'terra-firma' ),
				),
				'default' => 'all',
			),
			array(
				'key'     => 'post_types',
				'type'    => 'multicheck',
				'label'   => __( 'Post types', 'terra-firma' ),
				'options' => $this->post_type_options( array() ),
				'default' => array( 'post' ),
			),
			array(
				'key'     => 'hide_existing',
				'type'    => 'checkbox',
				'label'   => __( 'Hide comments that already exist', 'terra-firma' ),
				'default' => true,
			),
		);
	}

	private function everywhere() {
		return 'all' === $this->get( 'scope', 'all' );
	}

	private function disabled_for( $post_type ) {
		return $this->everywhere() || in_array( $post_type, (array) $this->get( 'post_types', array() ), true );
	}

	public function init() {
		add_action( 'init', array( $this, 'remove_support' ), 100 );
		add_filter( 'comments_open', array( $this, 'closed' ), 99, 2 );
		add_filter( 'pings_open', array( $this, 'closed' ), 99, 2 );
		add_filter( 'comments_array', array( $this, 'hide' ), 99, 2 );
		add_filter( 'get_comments_number', array( $this, 'count' ), 99, 2 );

		if ( $this->everywhere() ) {
			add_action( 'admin_menu', array( $this, 'admin_menu' ), 999 );
			add_action( 'admin_init', array( $this, 'admin_redirect' ) );
			add_action( 'wp_dashboard_setup', array( $this, 'dashboard' ), 999 );
			add_action( 'admin_bar_menu', array( $this, 'admin_bar' ), 999 );
			add_filter( 'rest_endpoints', array( $this, 'rest' ) );
			add_filter( 'wp_headers', array( $this, 'headers' ) );
			add_filter( 'feed_links_show_comments_feed', '__return_false' );
			add_action( 'template_redirect', array( $this, 'comment_feed' ), 9 );
			add_filter( 'xmlrpc_methods', array( $this, 'xmlrpc' ) );
			add_action( 'wp_enqueue_scripts', array( $this, 'scripts' ), 100 );
			add_action( 'widgets_init', array( $this, 'widgets' ), 99 );
			add_filter( 'pre_option_default_pingback_flag', '__return_zero' );
		}
	}

	public function remove_support() {
		foreach ( get_post_types() as $type ) {
			if ( $this->disabled_for( $type ) ) {
				remove_post_type_support( $type, 'comments' );
				remove_post_type_support( $type, 'trackbacks' );
			}
		}
	}

	public function closed( $open, $post_id ) {
		$type = get_post_type( $post_id );
		return ( $type && $this->disabled_for( $type ) ) ? false : $open;
	}

	public function hide( $comments, $post_id ) {
		if ( $this->get( 'hide_existing', true ) && $this->disabled_for( (string) get_post_type( $post_id ) ) ) {
			return array();
		}
		return $comments;
	}

	public function count( $count, $post_id ) {
		if ( $this->get( 'hide_existing', true ) && $this->disabled_for( (string) get_post_type( $post_id ) ) ) {
			return 0;
		}
		return $count;
	}

	public function admin_menu() {
		remove_menu_page( 'edit-comments.php' );
		remove_submenu_page( 'options-general.php', 'options-discussion.php' );
	}

	public function admin_redirect() {
		global $pagenow;
		if ( in_array( $pagenow, array( 'edit-comments.php', 'comment.php', 'options-discussion.php' ), true ) ) {
			wp_safe_redirect( admin_url() );
			exit;
		}
	}

	public function dashboard() {
		remove_meta_box( 'dashboard_recent_comments', 'dashboard', 'normal' );
	}

	public function admin_bar( $bar ) {
		$bar->remove_node( 'comments' );
	}

	public function rest( $endpoints ) {
		foreach ( array_keys( $endpoints ) as $route ) {
			if ( 0 === strpos( $route, '/wp/v2/comments' ) ) {
				unset( $endpoints[ $route ] );
			}
		}
		return $endpoints;
	}

	public function headers( $headers ) {
		unset( $headers['X-Pingback'] );
		return $headers;
	}

	public function comment_feed() {
		if ( is_comment_feed() ) {
			wp_safe_redirect( home_url( '/' ), 301 );
			exit;
		}
	}

	public function xmlrpc( $methods ) {
		unset( $methods['pingback.ping'], $methods['pingback.extensions.getPingbacks'], $methods['wp.newComment'] );
		return $methods;
	}

	public function scripts() {
		wp_dequeue_script( 'comment-reply' );
	}

	public function widgets() {
		unregister_widget( 'WP_Widget_Recent_Comments' );
	}
}

return new TF_Mod_Disable_Comments();

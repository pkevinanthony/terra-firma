<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Page_Cache extends TF_Module {

	public $id       = 'page_cache';
	public $category = 'optimize';

	public function title() {
		return __( 'Page Cache', 'terra-firma' );
	}

	public function description() {
		return __( 'Saves each page as ready-made HTML and serves it to visitors before WordPress even loads — usually 5–20× faster. Works on Nginx, Apache, LiteSpeed and managed hosts. Logged-in users, carts, checkouts and anything personal are never cached. Emergency off: add <code>define( \'TF_DISABLE_CACHE\', true );</code> to wp-config.php.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 'lifespan', 'type' => 'number', 'label' => __( 'Rebuild cached pages after (hours)', 'terra-firma' ), 'default' => 10, 'min' => 0, 'max' => 720, 'description' => __( '10 hours keeps form security tokens valid. 0 = only when content changes.', 'terra-firma' ) ),
			array( 'key' => 'mobile', 'type' => 'checkbox', 'label' => __( 'Separate cache for phones', 'terra-firma' ), 'default' => false, 'description' => __( 'Only needed if your theme sends different HTML to phones. Most responsive themes don’t.', 'terra-firma' ) ),
			array( 'key' => 'exclude_urls', 'type' => 'textarea', 'rows' => 4, 'label' => __( 'Never cache these URLs (one per line, * as wildcard)', 'terra-firma' ), 'default' => "/cart/*\n/checkout/*\n/my-account/*", 'description' => __( 'WooCommerce cart, checkout and account pages are always excluded automatically.', 'terra-firma' ) ),
			array( 'key' => 'exclude_cookies', 'type' => 'textarea', 'rows' => 2, 'label' => __( 'Never cache for visitors with these cookies', 'terra-firma' ), 'default' => '', 'placeholder' => 'my_membership_' ),
			array( 'key' => 'exclude_agents', 'type' => 'textarea', 'rows' => 2, 'label' => __( 'Never cache for these user agents', 'terra-firma' ), 'default' => '' ),
			array( 'key' => 'ignore_qs', 'type' => 'textarea', 'rows' => 3, 'label' => __( 'Query strings to ignore (still served from cache)', 'terra-firma' ), 'default' => TF_Cache::default_ignored_qs() ),
			array( 'key' => 'allow_qs', 'type' => 'textarea', 'rows' => 2, 'label' => __( 'Query strings that get their own cached copy', 'terra-firma' ), 'default' => '', 'placeholder' => 'lang', 'description' => __( 'Any other query string skips the cache.', 'terra-firma' ) ),
			array(
				'key'     => 'mode',
				'type'    => 'select',
				'label'   => __( 'Serving method', 'terra-firma' ),
				'options' => array(
					'auto'   => __( 'Fastest available (advanced-cache.php drop-in)', 'terra-firma' ),
					'plugin' => __( 'Plugin only (no wp-config.php changes; slower)', 'terra-firma' ),
				),
				'default' => 'auto',
			),
			array( 'key' => 'server_rules', 'type' => 'checkbox', 'label' => __( 'On Apache/LiteSpeed, also add .htaccess rules so the web server serves cached pages directly', 'terra-firma' ), 'default' => true ),
		);
	}

	public function card_extra() {
		if ( ! TF_Settings::is_enabled( $this->id ) ) {
			return;
		}
		echo '<p><a class="tf-btn tf-btn-sm" href="' . esc_url( admin_url( 'admin.php?page=terra-firma-performance' ) ) . '">' . esc_html__( 'Open Performance dashboard', 'terra-firma' ) . '</a></p>';
	}

	public function init() {
		if ( defined( 'TF_DISABLE_CACHE' ) && TF_DISABLE_CACHE ) {
			return;
		}
		// Fallback: serve from the plugin when the drop-in isn't running.
		if ( ! defined( 'TF_CACHE_DROPIN' ) && ! is_admin() && function_exists( 'tf_cache_serve' ) ) {
			tf_cache_serve();
		}

		// Clear the right pages when content changes.
		add_action( 'save_post', array( $this, 'on_save' ), 99, 2 );
		add_action( 'deleted_post', array( 'TF_Cache', 'purge_post' ) );
		add_action( 'trashed_post', array( 'TF_Cache', 'purge_post' ) );
		add_action( 'transition_post_status', array( $this, 'on_status' ), 10, 3 );
		add_action( 'comment_post', array( $this, 'on_comment' ), 10, 2 );
		add_action( 'transition_comment_status', array( $this, 'on_comment_status' ), 10, 3 );
		add_action( 'edit_comment', array( $this, 'on_comment' ) );
		add_action( 'edited_term', array( $this, 'on_term' ), 10, 3 );
		add_action( 'delete_term', array( $this, 'purge_everything' ) );
		foreach ( array( 'switch_theme', 'customize_save_after', 'wp_update_nav_menu', 'update_option_sidebars_widgets', 'update_option_permalink_structure', 'update_option_blogname', 'update_option_blogdescription', 'update_option_page_on_front', 'update_option_show_on_front', 'upgrader_process_complete', 'activated_plugin', 'deactivated_plugin' ) as $hook ) {
			add_action( $hook, array( $this, 'purge_everything' ) );
		}
		add_action( 'updated_post_meta', array( $this, 'on_meta' ), 10, 3 );
		add_action( 'added_post_meta', array( $this, 'on_meta' ), 10, 3 );
		add_action( 'deleted_post_meta', array( $this, 'on_meta' ), 10, 3 );

		// Hourly sweep of expired pages (matters when the web server serves files directly).
		add_action( 'tf_cache_gc', array( 'TF_Cache', 'purge_expired' ) );
		if ( ! wp_next_scheduled( 'tf_cache_gc' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'tf_cache_gc' );
		}

		// Admin bar.
		add_action( 'admin_bar_menu', array( $this, 'admin_bar' ), 90 );
		add_action( 'admin_post_tf_cache_clear', array( $this, 'handle_clear' ) );
		add_action( 'admin_notices', array( $this, 'notices' ) );
		add_action( 'add_meta_boxes', array( $this, 'meta_box' ) );
		add_action( 'save_post', array( $this, 'save_meta' ) );
	}

	public function purge_everything() {
		TF_Cache::purge_all( current_action() );
	}

	public function on_save( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || 'publish' !== $post->post_status ) {
			return;
		}
		TF_Cache::purge_post( $post_id );
	}

	public function on_status( $new, $old, $post ) {
		if ( 'publish' === $old && 'publish' !== $new ) {
			TF_Cache::purge_post( $post->ID );
		}
	}

	public function on_comment( $comment_id, $approved = null ) {
		$c = get_comment( $comment_id );
		if ( $c && ( null === $approved || 1 === $approved || '1' === $approved ) ) {
			TF_Cache::purge_url( get_permalink( $c->comment_post_ID ) );
		}
	}

	public function on_comment_status( $new, $old, $comment ) {
		TF_Cache::purge_url( get_permalink( $comment->comment_post_ID ) );
	}

	public function on_term( $term_id, $tt_id, $taxonomy ) {
		$link = get_term_link( (int) $term_id, $taxonomy );
		if ( ! is_wp_error( $link ) ) {
			TF_Cache::purge_url( $link, true );
		}
	}

	/** SEO edits (including AI-approved ones) change the page head without a post save. */
	public function on_meta( $meta_id, $post_id, $key ) {
		if ( is_string( $key ) && 0 === strpos( $key, '_tf_seo_' ) && '_tf_seo_score' !== $key ) {
			$link = get_permalink( $post_id );
			if ( $link ) {
				TF_Cache::purge_url( $link );
			}
		}
	}

	public function admin_bar( $bar ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$req  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$back = is_admin() ? admin_url( 'admin.php?page=terra-firma-performance' ) : set_url_scheme( 'http://' . wp_parse_url( home_url(), PHP_URL_HOST ) . ( wp_parse_url( home_url(), PHP_URL_PORT ) ? ':' . wp_parse_url( home_url(), PHP_URL_PORT ) : '' ) . $req );
		$bar->add_node(
			array(
				'id'    => 'tf-cache',
				'title' => '<span class="ab-icon dashicons dashicons-performance" style="top:2px"></span><span class="ab-label">' . esc_html__( 'Cache', 'terra-firma' ) . '</span>',
				'href'  => admin_url( 'admin.php?page=terra-firma-performance' ),
			)
		);
		$bar->add_node(
			array(
				'id'     => 'tf-cache-all',
				'parent' => 'tf-cache',
				'title'  => esc_html__( 'Clear all cache', 'terra-firma' ),
				'href'   => wp_nonce_url( admin_url( 'admin-post.php?action=tf_cache_clear&what=all&back=' . rawurlencode( $back ) ), 'tf_cache_clear' ),
			)
		);
		if ( ! is_admin() ) {
			$bar->add_node(
				array(
					'id'     => 'tf-cache-page',
					'parent' => 'tf-cache',
					'title'  => esc_html__( 'Clear this page', 'terra-firma' ),
					'href'   => wp_nonce_url( admin_url( 'admin-post.php?action=tf_cache_clear&what=url&url=' . rawurlencode( $back ) . '&back=' . rawurlencode( $back ) ), 'tf_cache_clear' ),
				)
			);
		}
		if ( TF_Settings::is_enabled( 'cache_preload' ) ) {
			$bar->add_node(
				array(
					'id'     => 'tf-cache-preload',
					'parent' => 'tf-cache',
					'title'  => esc_html__( 'Preload cache now', 'terra-firma' ),
					'href'   => wp_nonce_url( admin_url( 'admin-post.php?action=tf_cache_clear&what=preload&back=' . rawurlencode( $back ) ), 'tf_cache_clear' ),
				)
			);
		}
	}

	public function handle_clear() {
		check_admin_referer( 'tf_cache_clear' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ) );
		}
		$what = isset( $_GET['what'] ) ? sanitize_key( wp_unslash( $_GET['what'] ) ) : 'all';
		if ( 'url' === $what && ! empty( $_GET['url'] ) ) {
			TF_Cache::purge_url( esc_url_raw( wp_unslash( $_GET['url'] ) ) );
			$msg = 'page';
		} elseif ( 'preload' === $what ) {
			do_action( 'terra_firma_preload_start' );
			$msg = 'preload';
		} else {
			TF_Cache::purge_all( 'admin bar' ); // Preload restarts on its own after a full purge.
			$msg = 'all';
		}
		$back = isset( $_GET['back'] ) ? esc_url_raw( wp_unslash( $_GET['back'] ) ) : admin_url();
		set_transient( 'tf_cache_msg_' . get_current_user_id(), $msg, 60 );
		wp_safe_redirect( $back );
		exit;
	}

	public function notices() {
		$k   = 'tf_cache_msg_' . get_current_user_id();
		$msg = get_transient( $k );
		if ( $msg ) {
			delete_transient( $k );
			$map = array(
				'all'     => __( 'All cached pages were cleared.', 'terra-firma' ),
				'page'    => __( 'That page was cleared from the cache.', 'terra-firma' ),
				'preload' => __( 'Preloading started. Pages will be cached in the background.', 'terra-firma' ),
			);
			echo '<div class="notice notice-success is-dismissible tf-keep"><p>' . esc_html( $map[ $msg ] ?? '' ) . '</p></div>';
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || false === strpos( (string) $screen->id, 'terra-firma' ) ) {
			return;
		}
		if ( TF_Cache::dropin_foreign() ) {
			echo '<div class="notice notice-warning tf-keep"><p>' . esc_html__( 'Another plugin’s advanced-cache.php is installed, so Terra Firma is serving cached pages the slower way. Deactivate the other cache plugin to use the fast drop-in.', 'terra-firma' ) . '</p></div>';
		}
	}

	/* Per-page opt-out. */

	public function meta_box( $post_type ) {
		if ( is_post_type_viewable( $post_type ) && current_user_can( 'manage_options' ) ) {
			add_meta_box( 'tf_cache_box', __( 'Page cache', 'terra-firma' ), array( $this, 'render_box' ), $post_type, 'side', 'low' );
		}
	}

	public function render_box( $post ) {
		wp_nonce_field( 'tf_cache_box', 'tf_cache_box_nonce' );
		echo '<label><input type="checkbox" name="tf_no_cache" value="1" ' . checked( (bool) get_post_meta( $post->ID, '_tf_no_cache', true ), true, false ) . ' /> ' . esc_html__( 'Never cache this page', 'terra-firma' ) . '</label>';
	}

	public function save_meta( $post_id ) {
		if ( ! isset( $_POST['tf_cache_box_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tf_cache_box_nonce'] ) ), 'tf_cache_box' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! empty( $_POST['tf_no_cache'] ) ) {
			update_post_meta( $post_id, '_tf_no_cache', 1 );
			TF_Cache::purge_url( get_permalink( $post_id ) );
		} else {
			delete_post_meta( $post_id, '_tf_no_cache' );
		}
	}
}

return new TF_Mod_Page_Cache();

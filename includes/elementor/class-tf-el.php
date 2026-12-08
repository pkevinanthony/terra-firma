<?php
/**
 * Terra Firma's own Elementor widgets: registry, panel category, assets and the extensions
 * that aren't widgets (wrapper links, scroll-to-top, reading progress).
 *
 * Every widget's CSS and JS is a separate file that Elementor loads only on pages using it.
 *
 * @package TerraFirma
 */

defined( 'ABSPATH' ) || exit;

class TF_El {

	/** id => array( class, title, file, phase ). */
	public static function widgets() {
		return array(
			'info-box'       => array( 'TF_El_Info_Box', __( 'Info Box', 'terra-firma' ) ),
			'flip-box'       => array( 'TF_El_Flip_Box', __( 'Flip Box', 'terra-firma' ) ),
			'dual-heading'   => array( 'TF_El_Dual_Heading', __( 'Dual Color Heading', 'terra-firma' ) ),
			'button'         => array( 'TF_El_Button', __( 'Creative Button', 'terra-firma' ) ),
			'feature-list'   => array( 'TF_El_Feature_List', __( 'Feature List', 'terra-firma' ) ),
			'team-member'    => array( 'TF_El_Team_Member', __( 'Team Member', 'terra-firma' ) ),
			'testimonial'    => array( 'TF_El_Testimonial', __( 'Testimonial', 'terra-firma' ) ),
			'cta'            => array( 'TF_El_CTA', __( 'Call to Action', 'terra-firma' ) ),
			'pricing-table'  => array( 'TF_El_Pricing_Table', __( 'Pricing Table', 'terra-firma' ) ),
			'countdown'      => array( 'TF_El_Countdown', __( 'Countdown', 'terra-firma' ) ),
			'counter'        => array( 'TF_El_Counter', __( 'Counter', 'terra-firma' ) ),
			'progress'       => array( 'TF_El_Progress', __( 'Progress Bar', 'terra-firma' ) ),
			'fancy-text'     => array( 'TF_El_Fancy_Text', __( 'Fancy Text', 'terra-firma' ) ),
			'divider'        => array( 'TF_El_Divider', __( 'Divider', 'terra-firma' ) ),
			'accordion'      => array( 'TF_El_Accordion', __( 'Accordion & FAQ', 'terra-firma' ) ),
			'tabs'           => array( 'TF_El_Tabs', __( 'Tabs', 'terra-firma' ) ),
			'content-toggle' => array( 'TF_El_Content_Toggle', __( 'Content Toggle', 'terra-firma' ) ),
			'tooltip'        => array( 'TF_El_Tooltip', __( 'Tooltip', 'terra-firma' ) ),
			'breadcrumbs'    => array( 'TF_El_Breadcrumbs', __( 'Breadcrumbs', 'terra-firma' ) ),
			// Phase 2: media & motion.
			'testimonial-slider' => array( 'TF_El_Testimonial_Slider', __( 'Testimonial Slider', 'terra-firma' ) ),
			'team-carousel'      => array( 'TF_El_Team_Carousel', __( 'Team Carousel', 'terra-firma' ) ),
			'logo-carousel'      => array( 'TF_El_Logo_Carousel', __( 'Logo Carousel', 'terra-firma' ) ),
			'flip-carousel'      => array( 'TF_El_Flip_Carousel', __( 'Flip Carousel', 'terra-firma' ) ),
			'filter-gallery'     => array( 'TF_El_Filter_Gallery', __( 'Filterable Gallery', 'terra-firma' ) ),
			'post-gallery'       => array( 'TF_El_Post_Gallery', __( 'Post Gallery', 'terra-firma' ) ),
			'image-compare'      => array( 'TF_El_Image_Compare', __( 'Before & After', 'terra-firma' ) ),
			'image-accordion'    => array( 'TF_El_Image_Accordion', __( 'Image Accordion', 'terra-firma' ) ),
			'hotspots'           => array( 'TF_El_Hotspots', __( 'Image Hotspots', 'terra-firma' ) ),
			'image-scroller'     => array( 'TF_El_Image_Scroller', __( 'Image Scroller', 'terra-firma' ) ),
			'popup'              => array( 'TF_El_Popup', __( 'Lightbox & Popup', 'terra-firma' ) ),
			'offcanvas'          => array( 'TF_El_Offcanvas', __( 'Off-canvas Panel', 'terra-firma' ) ),
			'sticky-video'       => array( 'TF_El_Sticky_Video', __( 'Sticky Video', 'terra-firma' ) ),
			'interactive-card'   => array( 'TF_El_Interactive_Card', __( 'Interactive Card', 'terra-firma' ) ),
			'promo'              => array( 'TF_El_Promo', __( 'Interactive Promo', 'terra-firma' ) ),
			'stacked-cards'      => array( 'TF_El_Stacked_Cards', __( 'Stacked Cards', 'terra-firma' ) ),
			'circle'             => array( 'TF_El_Circle', __( 'Interactive Circle', 'terra-firma' ) ),
			'svg-draw'           => array( 'TF_El_SVG_Draw', __( 'SVG Draw', 'terra-firma' ) ),
			'chart'              => array( 'TF_El_Chart', __( 'Chart', 'terra-firma' ) ),
			'viewer-360'         => array( 'TF_El_Viewer_360', __( '360° Viewer', 'terra-firma' ) ),
			// Phase 3: posts, data & menus.
			'post-grid'          => array( 'TF_El_Post_Grid', __( 'Post Grid', 'terra-firma' ) ),
			'post-block'         => array( 'TF_El_Post_Block', __( 'Post Block', 'terra-firma' ) ),
			'post-carousel'      => array( 'TF_El_Post_Carousel', __( 'Post Carousel', 'terra-firma' ) ),
			'post-timeline'      => array( 'TF_El_Post_Timeline', __( 'Post Timeline', 'terra-firma' ) ),
			'post-list'          => array( 'TF_El_Post_List', __( 'Smart Post List', 'terra-firma' ) ),
			'ticker'             => array( 'TF_El_Ticker', __( 'News Ticker', 'terra-firma' ) ),
			'timeline'           => array( 'TF_El_Timeline', __( 'Content Timeline', 'terra-firma' ) ),
			'table'              => array( 'TF_El_Table', __( 'Data Table', 'terra-firma' ) ),
			'adv-table'          => array( 'TF_El_Adv_Table', __( 'Advanced Data Table', 'terra-firma' ) ),
			'calendar'           => array( 'TF_El_Calendar', __( 'Event Calendar', 'terra-firma' ) ),
			'map'                => array( 'TF_El_Map', __( 'Map', 'terra-firma' ) ),
			'nav-menu'           => array( 'TF_El_Nav_Menu', __( 'Nav Menu', 'terra-firma' ) ),
			'mega-menu'          => array( 'TF_El_Mega_Menu', __( 'Mega Menu', 'terra-firma' ) ),
			'one-page-nav'       => array( 'TF_El_One_Page_Nav', __( 'One Page Navigation', 'terra-firma' ) ),
			'search'             => array( 'TF_El_Search', __( 'Live Search', 'terra-firma' ) ),
			'price-menu'         => array( 'TF_El_Price_Menu', __( 'Price Menu', 'terra-firma' ) ),
			'pricing-compare'    => array( 'TF_El_Pricing_Compare', __( 'Pricing Comparison', 'terra-firma' ) ),
			'pricing-slider'     => array( 'TF_El_Pricing_Slider', __( 'Pricing Slider', 'terra-firma' ) ),
			'code'               => array( 'TF_El_Code', __( 'Code Block', 'terra-firma' ) ),
			'product-card'       => array( 'TF_El_Product_Card', __( 'Product Card', 'terra-firma' ) ),
			'protected'          => array( 'TF_El_Protected', __( 'Protected Content', 'terra-firma' ) ),
			'login'              => array( 'TF_El_Login', __( 'Login & Register', 'terra-firma' ) ),
			'toc'                => array( 'TF_El_TOC', __( 'Table of Contents', 'terra-firma' ) ),
			// Phase 4: store and integrations. The third value names what the widget needs.
			'woo-products'       => array( 'TF_El_Woo_Products', __( 'Product Grid & List', 'terra-firma' ), 'woo' ),
			'woo-carousel'       => array( 'TF_El_Woo_Carousel', __( 'Product Carousel', 'terra-firma' ), 'woo' ),
			'woo-collections'    => array( 'TF_El_Woo_Collections', __( 'Product Collections', 'terra-firma' ), 'woo' ),
			'woo-compare'        => array( 'TF_El_Woo_Compare', __( 'Product Compare', 'terra-firma' ), 'woo' ),
			'woo-title'          => array( 'TF_El_Woo_Title', __( 'Product Title', 'terra-firma' ), 'woo' ),
			'woo-rating'         => array( 'TF_El_Woo_Rating', __( 'Product Rating', 'terra-firma' ), 'woo' ),
			'woo-thank-you'      => array( 'TF_El_Woo_Thank_You', __( 'Order Thank You', 'terra-firma' ), 'woo' ),
			'form-styler'        => array( 'TF_El_Form_Styler', __( 'Form Styler', 'terra-firma' ) ),
			'form-embed'         => array( 'TF_El_Form_Embed', __( 'Typeform & Formstack', 'terra-firma' ) ),
			'mailchimp'          => array( 'TF_El_Mailchimp', __( 'Mailchimp Signup', 'terra-firma' ) ),
			'social-feed'        => array( 'TF_El_Social_Feed', __( 'Social Feed & Reviews', 'terra-firma' ), 'social' ),
			'pinterest'          => array( 'TF_El_Pinterest', __( 'Pinterest Feed', 'terra-firma' ) ),
			'course-list'        => array( 'TF_El_Course_List', __( 'LearnDash Course List', 'terra-firma' ), 'learndash' ),
			'docs-categories'    => array( 'TF_El_Docs_Categories', __( 'Docs Categories', 'terra-firma' ), 'docs' ),
			'docs-search'        => array( 'TF_El_Docs_Search', __( 'Docs Search', 'terra-firma' ), 'docs' ),
		);
	}

	/** Scripts shared by several widgets: handle => file. */
	const SCRIPTS = array(
		'tf-el-countdown' => 'countdown',
		'tf-el-counter'   => 'counter',
		'tf-el-progress'  => 'progress',
		'tf-el-fancy'     => 'fancy-text',
		'tf-el-panels'    => 'panels',     // Accordion, tabs, content toggle.
		'tf-el-tooltip'   => 'tooltip',
		'tf-el-flip'      => 'flip-box',
		'tf-el-link'      => 'wrapper-link',
		'tf-el-carousel'  => 'carousel',
		'tf-el-lightbox'  => 'lightbox',
		'tf-el-gallery'   => 'gallery',     // Filtering, load more.
		'tf-el-compare'   => 'image-compare',
		'tf-el-hotspots'  => 'hotspots',
		'tf-el-dialog'    => 'dialog',      // Popup and off-canvas.
		'tf-el-video'     => 'sticky-video',
		'tf-el-card'      => 'interactive-card',
		'tf-el-circle'    => 'circle',
		'tf-el-draw'      => 'svg-draw',
		'tf-el-chart'     => 'chart',
		'tf-el-360'       => 'viewer-360',
		'tf-el-accordion-img' => 'image-accordion',
		'tf-el-stack'     => 'stacked-cards',
		'tf-el-posts'     => 'posts',        // Category tabs, load more.
		'tf-el-ticker'    => 'ticker',
		'tf-el-table'     => 'adv-table',
		'tf-el-calendar'  => 'calendar',
		'tf-el-map'       => 'map',
		'tf-el-menu'      => 'nav-menu',
		'tf-el-opn'       => 'one-page-nav',
		'tf-el-search'    => 'search',
		'tf-el-pslider'   => 'pricing-slider',
		'tf-el-code'      => 'code',
		'tf-el-toc'       => 'toc',
		'tf-el-compare'   => 'woo-compare',
		'tf-el-mailchimp' => 'mailchimp',
		'tf-el-fembed'    => 'form-embed',
	);

	/** Stylesheets shared by several widgets. */
	const STYLES = array( 'tf-el-carousel' => 'carousel', 'tf-el-lightbox' => 'lightbox', 'tf-el-cards' => 'post-cards', 'tf-el-wc' => 'woo-cards' );

	private static $module;

	public static function boot( $module ) {
		self::$module = $module;
		add_action( 'admin_init', array( __CLASS__, 'adopt_new_widgets' ) );
		add_action( 'init', array( __CLASS__, 'register_assets' ) );
		add_action( 'elementor/elements/categories_registered', array( __CLASS__, 'category' ) );
		add_action( 'elementor/widgets/register', array( __CLASS__, 'register' ) );
		add_action( 'elementor/editor/after_enqueue_styles', array( __CLASS__, 'editor_style' ) );
		add_action( 'template_redirect', array( __CLASS__, 'protected_unlock' ) );
		if ( $module->get( 'wrapper_link', true ) ) {
			self::wrapper_link_hooks();
		}
		require_once __DIR__ . '/class-tf-el-ext.php';
		TF_El_Ext::boot( $module );
	}

	/** Cookie value that unlocks one Protected Content widget (changes when its password does). */
	public static function protected_token( $eid, $password ) {
		$data = 'tf-prot|' . $eid . '|' . $password;
		return class_exists( 'TF_Secrets' ) ? TF_Secrets::mac( $data ) : hash_hmac( 'sha256', $data, wp_salt( 'auth' ) );
	}

	/** A widget's settings, found by its element id inside an Elementor document. */
	private static function find_element( $elements, $eid ) {
		foreach ( (array) $elements as $el ) {
			if ( isset( $el['id'] ) && (string) $el['id'] === $eid ) {
				return $el;
			}
			if ( ! empty( $el['elements'] ) ) {
				$hit = self::find_element( $el['elements'], $eid );
				if ( $hit ) {
					return $hit;
				}
			}
		}
		return null;
	}

	/** The Protected Content password form posts here; a right password sets a cookie and reloads the page. */
	public static function protected_unlock() {
		if ( empty( $_POST['tf_prot_eid'] ) || empty( $_POST['tf_prot_doc'] ) || ! isset( $_POST['tf_prot_pw'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- A public password form on cached pages; checked by rate limit and password.
			return;
		}
		$eid  = preg_replace( '/[^a-z0-9]/', '', strtolower( (string) wp_unslash( $_POST['tf_prot_eid'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput
		$doc  = absint( $_POST['tf_prot_doc'] ); // phpcs:ignore WordPress.Security.NonceVerification
		$pw   = (string) wp_unslash( $_POST['tf_prot_pw'] ); // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput
		$back = remove_query_arg( 'tf-prot', wp_get_referer() ? wp_get_referer() : home_url( '/' ) );
		if ( '' === $eid || ! $doc || ! class_exists( '\Elementor\Plugin' ) ) {
			return;
		}
		$ip   = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key  = 'tf_prot_' . md5( $ip . '|' . $eid );
		$hits = (int) get_transient( $key );
		if ( $hits >= 10 ) {
			wp_safe_redirect( add_query_arg( 'tf-prot', 'wait', $back ) . '#tf-prot-' . $eid );
			exit;
		}
		$document = \Elementor\Plugin::$instance->documents->get( $doc );
		$el       = $document ? self::find_element( $document->get_elements_data(), $eid ) : null;
		$set      = $el['settings'] ?? array();
		if ( ! $el || 'tf-protected' !== ( $el['widgetType'] ?? '' ) || 'password' !== ( $set['mode'] ?? 'password' ) || '' === (string) ( $set['password'] ?? '' ) ) {
			return;
		}
		if ( ! hash_equals( (string) $set['password'], $pw ) ) {
			set_transient( $key, $hits + 1, 15 * MINUTE_IN_SECONDS );
			wp_safe_redirect( add_query_arg( 'tf-prot', 'no', $back ) . '#tf-prot-' . $eid );
			exit;
		}
		delete_transient( $key );
		$days = max( 0, (int) ( $set['remember_days'] ?? 0 ) );
		setcookie(
			'tf_prot_' . $eid,
			self::protected_token( $eid, (string) $set['password'] ),
			array(
				'expires'  => $days ? time() + $days * DAY_IN_SECONDS : 0,
				'path'     => COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => COOKIE_DOMAIN,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
		wp_safe_redirect( $back . '#tf-prot-' . $eid );
		exit;
	}

	/** Only the footer extras (no Elementor on this site). */
	public static function boot_extras( $module ) {
		self::$module = $module;
	}

	/** Widgets the site owner has already seen in the settings (older versions had fewer). */
	const KNOWN = 'tf_el_known';

	/** What 0.45.0 had, for sites that updated from it before this list was kept. */
	const FIRST = array( 'info-box', 'flip-box', 'dual-heading', 'button', 'feature-list', 'team-member', 'testimonial', 'cta', 'pricing-table', 'countdown', 'counter', 'progress', 'fancy-text', 'divider', 'accordion', 'tabs', 'content-toggle', 'tooltip', 'breadcrumbs' );

	public static function enabled( $id ) {
		$on = self::$module ? self::$module->get( 'widgets', array_keys( self::widgets() ) ) : array();
		if ( in_array( $id, (array) $on, true ) ) {
			return true;
		}
		// A widget added in an update is on until the owner switches it off.
		return ! in_array( $id, (array) get_option( self::KNOWN, self::FIRST ), true );
	}

	/** After an update: tick the new widgets in the settings, so saving the form doesn't switch them off. */
	public static function adopt_new_widgets() {
		$all   = array_keys( self::widgets() );
		$known = (array) get_option( self::KNOWN, self::FIRST );
		if ( ! array_diff( $all, $known ) ) {
			return;
		}
		if ( self::$module && current_user_can( 'manage_options' ) ) {
			$on  = (array) self::$module->get( 'widgets', $all );
			$new = array_diff( $all, $known );
			TF_Settings::save_module( 'elementor_widgets', array( 'widgets' => array_values( array_unique( array_merge( $on, $new ) ) ) ) );
			update_option( self::KNOWN, $all, false );
		}
	}

	public static function register_assets() {
		$base = TF_URL . 'assets/elementor/';
		foreach ( array_keys( self::widgets() ) as $id ) {
			wp_register_style( 'tf-el-' . $id, $base . $id . '.css', array(), TF_VERSION );
		}
		foreach ( self::STYLES as $handle => $file ) {
			wp_register_style( $handle, $base . $file . '.css', array(), TF_VERSION );
		}
		foreach ( self::SCRIPTS as $handle => $file ) {
			wp_register_script( $handle, $base . $file . '.js', array(), TF_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		}
		wp_add_inline_script( 'tf-el-lightbox', 'window.tfLightboxText=' . wp_json_encode( array( 'close' => __( 'Close', 'terra-firma' ), 'prev' => __( 'Previous', 'terra-firma' ), 'next' => __( 'Next', 'terra-firma' ), 'label' => __( 'Media viewer', 'terra-firma' ) ) ) . ';', 'before' );
	}

	public static function category( $manager ) {
		$manager->add_category(
			'terra-firma',
			array(
				'title' => __( 'Terra Firma', 'terra-firma' ),
				'icon'  => 'eicon-favorite',
			)
		);
	}

	/** Whether what a widget needs (WooCommerce, LearnDash…) is on this site. */
	public static function available( $w ) {
		switch ( $w[2] ?? '' ) {
			case 'woo':
				return class_exists( 'WooCommerce' );
			case 'learndash':
				return defined( 'LEARNDASH_VERSION' ) || post_type_exists( 'sfwd-courses' );
			case 'docs':
				return post_type_exists( 'docs' ) && taxonomy_exists( 'doc_category' );
			case 'social':
				return class_exists( 'TF_Social' );
		}
		return true;
	}

	/** Words for the settings screen: what a widget needs. */
	public static function needs_label( $w ) {
		$n = array(
			'woo'       => __( 'needs WooCommerce', 'terra-firma' ),
			'learndash' => __( 'needs LearnDash', 'terra-firma' ),
			'docs'      => __( 'needs BetterDocs', 'terra-firma' ),
			'social'    => __( 'needs the Social Feeds module', 'terra-firma' ),
		);
		return $n[ $w[2] ?? '' ] ?? '';
	}

	public static function register( $manager ) {
		require_once __DIR__ . '/class-tf-el-widget.php';
		foreach ( self::widgets() as $id => $w ) {
			if ( ! self::enabled( $id ) || ! self::available( $w ) ) {
				continue;
			}
			$file = __DIR__ . '/widgets/' . $id . '.php';
			if ( ! is_file( $file ) ) {
				continue;
			}
			try {
				require_once $file;
				if ( class_exists( $w[0] ) ) {
					$manager->register( new $w[0]() );
				}
			} catch ( Throwable $e ) {
				// One broken widget must never take the editor down with it.
				if ( class_exists( 'TF_Activity' ) ) {
					TF_Activity::log( 'security', 'Elementor widget ' . $id, $e->getMessage(), 'warning', 0 );
				}
			}
		}
	}

	/** Our panel icons in Terra Firma's green. */
	public static function editor_style() {
		wp_add_inline_style( 'elementor-editor', '#elementor-panel-category-terra-firma .elementor-element .icon{color:#5b7f6a}' );
	}

	/* ------------------------------------------------------------------ Wrapper link */

	private static function wrapper_link_hooks() {
		$add = array( __CLASS__, 'wrapper_link_controls' );
		add_action( 'elementor/element/container/section_layout/after_section_end', $add );
		add_action( 'elementor/element/section/section_advanced/after_section_end', $add );
		add_action( 'elementor/element/column/section_advanced/after_section_end', $add );
		add_action( 'elementor/frontend/before_render', array( __CLASS__, 'wrapper_link_render' ) );
	}

	public static function wrapper_link_controls( $element ) {
		$element->start_controls_section(
			'tf_wrapper_link_section',
			array(
				'label' => __( 'Link (Terra Firma)', 'terra-firma' ),
				'tab'   => \Elementor\Controls_Manager::TAB_ADVANCED,
			)
		);
		$element->add_control(
			'tf_wrapper_link',
			array(
				'label'       => __( 'Make the whole box a link', 'terra-firma' ),
				'type'        => \Elementor\Controls_Manager::URL,
				'dynamic'     => array( 'active' => true ),
				'placeholder' => 'https://',
				'description' => __( 'Clicking anywhere in this box opens the link. Buttons and links inside it still go to their own address.', 'terra-firma' ),
			)
		);
		$element->end_controls_section();
	}

	public static function wrapper_link_render( $element ) {
		$link = $element->get_settings_for_display( 'tf_wrapper_link' );
		if ( empty( $link['url'] ) ) {
			return;
		}
		$url = esc_url( $link['url'] );
		if ( '' === $url ) {
			return;
		}
		$element->add_render_attribute(
			'_wrapper',
			array(
				'class'            => 'tf-linked',
				'data-tf-link'     => $url,
				'data-tf-link-new' => empty( $link['is_external'] ) ? '0' : '1',
			)
		);
		wp_enqueue_script( 'tf-el-link' );
	}

	/* ------------------------------------------------------------------ Scroll to top & reading progress */

	public static function footer() {
		$m = self::$module;
		if ( ! $m || is_admin() || ( function_exists( 'is_customize_preview' ) && is_customize_preview() ) ) {
			return;
		}
		$color = sanitize_hex_color( (string) $m->get( 'accent', '#5b7f6a' ) ) ?: '#5b7f6a';
		$css   = '';
		$html  = '';
		$js    = '';
		if ( $m->get( 'scroll_top', false ) ) {
			$side  = 'left' === $m->get( 'scroll_top_side', 'right' ) ? 'left' : 'right';
			$css  .= '.tf-totop{position:fixed;bottom:24px;' . $side . ':24px;z-index:9990;width:44px;height:44px;border:0;border-radius:50%;background:' . $color . ';color:#fff;cursor:pointer;display:flex;align-items:center;justify-content:center;box-shadow:0 4px 14px rgba(0,0,0,.18);opacity:0;transform:translateY(12px);pointer-events:none;transition:opacity .25s,transform .25s}.tf-totop.is-on{opacity:1;transform:none;pointer-events:auto}.tf-totop:focus-visible{outline:3px solid ' . $color . ';outline-offset:3px}@media (prefers-reduced-motion:reduce){.tf-totop{transition:none}}';
			$html .= '<button type="button" class="tf-totop" aria-label="' . esc_attr__( 'Back to top', 'terra-firma' ) . '"><svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 5l-7 7 1.4 1.4L11 8.8V20h2V8.8l4.6 4.6L19 12z"/></svg></button>';
			$js   .= 'var b=document.querySelector(".tf-totop");if(b){var f=function(){b.classList.toggle("is-on",window.scrollY>400)};addEventListener("scroll",f,{passive:true});f();b.addEventListener("click",function(){var r=matchMedia("(prefers-reduced-motion: reduce)").matches;scrollTo({top:0,behavior:r?"auto":"smooth"})})}';
		}
		$rp = (string) $m->get( 'reading_progress', 'off' );
		if ( 'off' !== $rp && is_singular() && ( 'all' === $rp || is_singular( 'post' ) ) ) {
			$pos   = 'bottom' === $m->get( 'reading_position', 'top' ) ? 'bottom:0' : 'top:0';
			$css  .= '.tf-readbar{position:fixed;left:0;' . $pos . ';height:4px;width:100%;z-index:99999;background:transparent;pointer-events:none}.tf-readbar span{display:block;height:100%;width:100%;background:' . $color . ';transform-origin:0 50%;transform:scaleX(0)}body.admin-bar .tf-readbar{' . ( 'top:0' === $pos ? 'top:32px' : '' ) . '}';
			$html .= '<div class="tf-readbar" role="progressbar" aria-label="' . esc_attr__( 'Reading progress', 'terra-firma' ) . '" aria-valuemin="0" aria-valuemax="100"><span></span></div>';
			$js   .= 'var r=document.querySelector(".tf-readbar");if(r){var s=r.firstChild,t=0,u=function(){t=0;var h=document.documentElement,m=h.scrollHeight-h.clientHeight,p=m>0?Math.min(1,Math.max(0,h.scrollTop/m)):0;s.style.transform="scaleX("+p+")";r.setAttribute("aria-valuenow",Math.round(p*100))};addEventListener("scroll",function(){if(!t){t=requestAnimationFrame(u)}},{passive:true});u()}';
		}
		if ( $html ) {
			echo '<style id="tf-el-extras">' . $css . '</style>' . $html . '<script>(function(){' . $js . '})();</script>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts above.
		}
	}
}

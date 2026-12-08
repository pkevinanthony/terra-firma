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
	);

	/** Stylesheets shared by several widgets. */
	const STYLES = array( 'tf-el-carousel' => 'carousel', 'tf-el-lightbox' => 'lightbox' );

	private static $module;

	public static function boot( $module ) {
		self::$module = $module;
		add_action( 'admin_init', array( __CLASS__, 'adopt_new_widgets' ) );
		add_action( 'init', array( __CLASS__, 'register_assets' ) );
		add_action( 'elementor/elements/categories_registered', array( __CLASS__, 'category' ) );
		add_action( 'elementor/widgets/register', array( __CLASS__, 'register' ) );
		add_action( 'elementor/editor/after_enqueue_styles', array( __CLASS__, 'editor_style' ) );
		if ( $module->get( 'wrapper_link', true ) ) {
			self::wrapper_link_hooks();
		}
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

	public static function register( $manager ) {
		require_once __DIR__ . '/class-tf-el-widget.php';
		foreach ( self::widgets() as $id => $w ) {
			if ( ! self::enabled( $id ) ) {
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

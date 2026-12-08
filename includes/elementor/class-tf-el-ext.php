<?php
/**
 * Terra Firma Elementor extensions: settings added to Elementor's own sections, containers and
 * widgets (Advanced tab, "Terra Firma" panels), plus dynamic tags and a header & footer builder.
 *
 * Every control id starts with tf_x_ so it can't clash with Elementor's or another add-on's.
 *
 * @package TerraFirma
 */

defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;

class TF_El_Ext {

	/** key => label, for the module's settings. */
	public static function all() {
		return array(
			'conditions' => __( 'Conditional display (who and when a section or widget shows)', 'terra-firma' ),
			'animations' => __( 'Entrance and looping animations', 'terra-firma' ),
			'hover'      => __( 'Hover effects (lift, grow, 3D tilt, glow)', 'terra-firma' ),
			'parallax'   => __( 'Parallax backgrounds', 'terra-firma' ),
			'particles'  => __( 'Particle backgrounds', 'terra-firma' ),
			'tooltip'    => __( 'Tooltips on any widget', 'terra-firma' ),
			'glass'      => __( 'Glass effect (frosted, see-through boxes)', 'terra-firma' ),
			'mask'       => __( 'Image masks (circle, blob, hexagon…)', 'terra-firma' ),
			'vertical'   => __( 'Vertical text', 'terra-firma' ),
			'cursor'     => __( 'Custom cursor', 'terra-firma' ),
			'slider'     => __( 'Container slider (turn the boxes inside a container into slides)', 'terra-firma' ),
			'custom_js'  => __( 'Custom JavaScript per page (administrators only)', 'terra-firma' ),
			'tags'       => __( 'Dynamic tags (post title, custom fields, user name, dates…)', 'terra-firma' ),
		);
	}

	private static $module;
	private static $used = false;

	public static function boot( $module ) {
		self::$module = $module;
		$on           = self::on_list();
		$box          = array( 'container/section_layout', 'section/section_advanced', 'column/section_advanced' );
		$any          = array_merge( $box, array( 'common/_section_style' ) );

		$add = function ( $where, $cb ) {
			foreach ( $where as $w ) {
				add_action( 'elementor/element/' . $w . '/after_section_end', $cb, 20 );
			}
		};
		if ( isset( $on['conditions'] ) ) {
			$add( $any, array( __CLASS__, 'controls_conditions' ) );
			foreach ( array( 'widget', 'section', 'column', 'container' ) as $t ) {
				add_filter( 'elementor/frontend/' . $t . '/should_render', array( __CLASS__, 'should_render' ), 10, 2 );
			}
		}
		if ( isset( $on['animations'] ) || isset( $on['hover'] ) ) {
			$add( $any, array( __CLASS__, 'controls_motion' ) );
		}
		if ( isset( $on['parallax'] ) || isset( $on['particles'] ) || isset( $on['slider'] ) || isset( $on['cursor'] ) ) {
			$add( $box, array( __CLASS__, 'controls_box' ) );
		}
		if ( isset( $on['tooltip'] ) || isset( $on['mask'] ) || isset( $on['vertical'] ) ) {
			$add( array( 'common/_section_style' ), array( __CLASS__, 'controls_widget' ) );
		}
		if ( isset( $on['glass'] ) ) {
			$add( $any, array( __CLASS__, 'controls_glass' ) );
		}
		if ( isset( $on['custom_js'] ) ) {
			foreach ( array( 'wp-page', 'wp-post', 'page', 'post' ) as $doc ) {
				add_action( 'elementor/element/' . $doc . '/document_settings/after_section_end', array( __CLASS__, 'controls_js' ) );
			}
			add_action( 'wp_footer', array( __CLASS__, 'print_js' ), 99 );
		}
		if ( isset( $on['tags'] ) ) {
			add_action( 'elementor/dynamic_tags/register', array( __CLASS__, 'register_tags' ) );
		}
		add_action( 'elementor/frontend/before_render', array( __CLASS__, 'before_render' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
		add_action( 'elementor/preview/enqueue_scripts', array( __CLASS__, 'preview_assets' ) );
		self::header_footer_boot();
	}

	private static function on_list() {
		$keys = array_keys( self::all() );
		$on   = self::$module ? (array) self::$module->get( 'extensions', $keys ) : $keys;
		return array_flip( array_intersect( $on, $keys ) );
	}

	public static function register_assets() {
		wp_register_style( 'tf-el-ext', TF_URL . 'assets/elementor/ext.css', array(), TF_VERSION );
		wp_register_script( 'tf-el-ext', TF_URL . 'assets/elementor/ext.js', array(), TF_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
	}

	/** In the editor's preview everything is loaded, so effects show while designing. */
	public static function preview_assets() {
		self::register_assets();
		wp_enqueue_style( 'tf-el-ext' );
		wp_enqueue_script( 'tf-el-ext' );
	}

	private static function use_assets() {
		if ( ! self::$used ) {
			self::$used = true;
			wp_enqueue_style( 'tf-el-ext' );
			wp_enqueue_script( 'tf-el-ext' );
		}
	}

	private static function start( $element, $id, $label ) {
		$element->start_controls_section( $id, array( 'label' => $label, 'tab' => CM::TAB_ADVANCED ) );
	}

	/* ------------------------------------------------------------------ Conditional display */

	public static function controls_conditions( $element ) {
		$roles = array();
		if ( function_exists( 'wp_roles' ) ) {
			foreach ( wp_roles()->get_names() as $k => $n ) {
				$roles[ $k ] = translate_user_role( $n );
			}
		}
		self::start( $element, 'tf_x_cond_section', __( 'Show only when… (Terra Firma)', 'terra-firma' ) );
		$element->add_control( 'tf_x_cond', array( 'label' => __( 'Use conditions', 'terra-firma' ), 'type' => CM::SWITCHER, 'description' => __( 'Checked on the server: hidden content is never sent to the browser. Always visible while editing.', 'terra-firma' ) ) );
		$c = array( 'tf_x_cond' => 'yes' );
		$element->add_control( 'tf_x_cond_login', array( 'label' => __( 'Visitor', 'terra-firma' ), 'type' => CM::SELECT, 'options' => array( '' => __( 'Anyone', 'terra-firma' ), 'in' => __( 'Signed in', 'terra-firma' ), 'out' => __( 'Not signed in', 'terra-firma' ) ), 'default' => '', 'condition' => $c ) );
		$element->add_control( 'tf_x_cond_roles', array( 'label' => __( 'With one of these roles', 'terra-firma' ), 'type' => CM::SELECT2, 'multiple' => true, 'options' => $roles, 'default' => array(), 'condition' => $c + array( 'tf_x_cond_login' => 'in' ) ) );
		$element->add_control( 'tf_x_cond_from', array( 'label' => __( 'From', 'terra-firma' ), 'type' => CM::DATE_TIME, 'condition' => $c, 'description' => __( 'In the site’s time zone. Leave empty for no start.', 'terra-firma' ) ) );
		$element->add_control( 'tf_x_cond_to', array( 'label' => __( 'Until', 'terra-firma' ), 'type' => CM::DATE_TIME, 'condition' => $c ) );
		$days = array();
		foreach ( array( 1, 2, 3, 4, 5, 6, 0 ) as $d ) {
			$days[ (string) $d ] = date_i18n( 'l', strtotime( 'Sunday +' . $d . ' days' ) );
		}
		$element->add_control( 'tf_x_cond_days', array( 'label' => __( 'On these days (empty: every day)', 'terra-firma' ), 'type' => CM::SELECT2, 'multiple' => true, 'options' => $days, 'default' => array(), 'condition' => $c ) );
		$element->add_control( 'tf_x_cond_hours', array( 'label' => __( 'Between these hours (empty: all day)', 'terra-firma' ), 'type' => CM::TEXT, 'placeholder' => '09:00-17:00', 'condition' => $c ) );
		$element->add_control( 'tf_x_cond_param', array( 'label' => __( 'Address contains (empty: any)', 'terra-firma' ), 'type' => CM::TEXT, 'placeholder' => 'utm_source=newsletter', 'description' => __( 'A part of the address, such as ?promo=spring.', 'terra-firma' ), 'condition' => $c ) );
		$element->add_control( 'tf_x_cond_device', array( 'label' => __( 'Device', 'terra-firma' ), 'type' => CM::SELECT, 'options' => array( '' => __( 'Any', 'terra-firma' ), 'mobile' => __( 'Phones and tablets', 'terra-firma' ), 'desktop' => __( 'Computers', 'terra-firma' ) ), 'default' => '', 'condition' => $c, 'description' => __( 'Guessed from the browser; for layout differences use Elementor’s Responsive settings.', 'terra-firma' ) ) );
		$element->add_control( 'tf_x_cond_invert', array( 'label' => __( 'Hide instead when all of this is true', 'terra-firma' ), 'type' => CM::SWITCHER, 'condition' => $c ) );
		$element->end_controls_section();
	}

	/** Whether the conditions of one element hold now. Public for tests. */
	public static function conditions_met( $s, $now = null ) {
		$tz  = wp_timezone();
		$now = $now ? $now : new DateTime( 'now', $tz );
		$ok  = true;
		$in  = is_user_logged_in();
		if ( 'in' === ( $s['tf_x_cond_login'] ?? '' ) ) {
			$ok = $ok && $in;
			$r  = array_filter( (array) ( $s['tf_x_cond_roles'] ?? array() ) );
			if ( $ok && $r ) {
				$ok = (bool) array_intersect( (array) wp_get_current_user()->roles, $r );
			}
		} elseif ( 'out' === ( $s['tf_x_cond_login'] ?? '' ) ) {
			$ok = $ok && ! $in;
		}
		foreach ( array( 'tf_x_cond_from' => 1, 'tf_x_cond_to' => -1 ) as $k => $dir ) {
			if ( $ok && ! empty( $s[ $k ] ) ) {
				try {
					$t  = new DateTime( $s[ $k ], $tz );
					$ok = $dir > 0 ? $now >= $t : $now <= $t;
				} catch ( Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement
				}
			}
		}
		$days = array_filter( (array) ( $s['tf_x_cond_days'] ?? array() ), 'strlen' );
		if ( $ok && $days ) {
			$ok = in_array( $now->format( 'w' ), array_map( 'strval', $days ), true );
		}
		if ( $ok && preg_match( '/^\s*(\d{1,2}):(\d{2})\s*-\s*(\d{1,2}):(\d{2})\s*$/', (string) ( $s['tf_x_cond_hours'] ?? '' ), $m ) ) {
			$cur  = (int) $now->format( 'G' ) * 60 + (int) $now->format( 'i' );
			$from = (int) $m[1] * 60 + (int) $m[2];
			$to   = (int) $m[3] * 60 + (int) $m[4];
			$ok   = $from <= $to ? ( $cur >= $from && $cur < $to ) : ( $cur >= $from || $cur < $to );
		}
		$p = trim( (string) ( $s['tf_x_cond_param'] ?? '' ) );
		if ( $ok && '' !== $p ) {
			$uri = isset( $_SERVER['REQUEST_URI'] ) ? rawurldecode( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$ok  = false !== stripos( $uri, ltrim( $p, '?&' ) );
		}
		$dev = (string) ( $s['tf_x_cond_device'] ?? '' );
		if ( $ok && '' !== $dev ) {
			$ok = ( 'mobile' === $dev ) === wp_is_mobile();
		}
		return ! empty( $s['tf_x_cond_invert'] ) && 'yes' === $s['tf_x_cond_invert'] ? ! $ok : $ok;
	}

	public static function should_render( $should, $element ) {
		if ( ! $should ) {
			return $should;
		}
		$s = $element->get_settings();
		if ( empty( $s['tf_x_cond'] ) || 'yes' !== $s['tf_x_cond'] ) {
			return $should;
		}
		if ( \Elementor\Plugin::$instance->editor->is_edit_mode() || \Elementor\Plugin::$instance->preview->is_preview_mode() ) {
			return $should;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // The page differs by visitor or by time.
		}
		return self::conditions_met( $s );
	}

	/* ------------------------------------------------------------------ Animations & hover */

	public static function controls_motion( $element ) {
		$on = self::on_list();
		self::start( $element, 'tf_x_motion_section', __( 'Motion (Terra Firma)', 'terra-firma' ) );
		if ( isset( $on['animations'] ) ) {
			$element->add_control( 'tf_x_enter', array( 'label' => __( 'Entrance', 'terra-firma' ), 'type' => CM::SELECT, 'options' => array( '' => __( 'None', 'terra-firma' ), 'fade' => __( 'Fade in', 'terra-firma' ), 'up' => __( 'Rise up', 'terra-firma' ), 'down' => __( 'Drop down', 'terra-firma' ), 'left' => __( 'Slide from the right', 'terra-firma' ), 'right' => __( 'Slide from the left', 'terra-firma' ), 'zoom' => __( 'Zoom in', 'terra-firma' ), 'blur' => __( 'Unblur', 'terra-firma' ), 'flip' => __( 'Flip up', 'terra-firma' ) ), 'default' => '', 'description' => __( 'Plays once, when it scrolls into view. Skipped for visitors who ask for less motion.', 'terra-firma' ) ) );
			$element->add_control( 'tf_x_enter_ms', array( 'label' => __( 'Duration (ms)', 'terra-firma' ), 'type' => CM::NUMBER, 'min' => 100, 'max' => 3000, 'step' => 50, 'default' => 700, 'condition' => array( 'tf_x_enter!' => '' ) ) );
			$element->add_control( 'tf_x_enter_delay', array( 'label' => __( 'Delay (ms)', 'terra-firma' ), 'type' => CM::NUMBER, 'min' => 0, 'max' => 3000, 'step' => 50, 'default' => 0, 'condition' => array( 'tf_x_enter!' => '' ) ) );
			$element->add_control( 'tf_x_loop', array( 'label' => __( 'Keeps moving', 'terra-firma' ), 'type' => CM::SELECT, 'options' => array( '' => __( 'No', 'terra-firma' ), 'float' => __( 'Float', 'terra-firma' ), 'pulse' => __( 'Pulse', 'terra-firma' ), 'sway' => __( 'Sway', 'terra-firma' ), 'spin' => __( 'Spin slowly', 'terra-firma' ) ), 'default' => '', 'separator' => 'before' ) );
			$element->add_control( 'tf_x_scroll', array( 'label' => __( 'Moves while scrolling', 'terra-firma' ), 'type' => CM::SELECT, 'options' => array( '' => __( 'No', 'terra-firma' ), 'up' => __( 'Drifts up', 'terra-firma' ), 'down' => __( 'Drifts down', 'terra-firma' ), 'rotate' => __( 'Turns', 'terra-firma' ), 'scale' => __( 'Grows', 'terra-firma' ), 'fade' => __( 'Fades out', 'terra-firma' ) ), 'default' => '' ) );
			$element->add_control( 'tf_x_scroll_amt', array( 'label' => __( 'How much', 'terra-firma' ), 'type' => CM::SLIDER, 'range' => array( 'px' => array( 'min' => 1, 'max' => 10 ) ), 'default' => array( 'size' => 4, 'unit' => 'px' ), 'condition' => array( 'tf_x_scroll!' => '' ) ) );
		}
		if ( isset( $on['hover'] ) ) {
			$element->add_control( 'tf_x_hover', array( 'label' => __( 'On hover', 'terra-firma' ), 'type' => CM::SELECT, 'options' => array( '' => __( 'Nothing', 'terra-firma' ), 'lift' => __( 'Lift with a shadow', 'terra-firma' ), 'grow' => __( 'Grow', 'terra-firma' ), 'shrink' => __( 'Shrink', 'terra-firma' ), 'tilt' => __( '3D tilt toward the pointer', 'terra-firma' ), 'glow' => __( 'Glow', 'terra-firma' ), 'shine' => __( 'Shine across', 'terra-firma' ) ), 'default' => '', 'separator' => 'before' ) );
			$element->add_control( 'tf_x_glow', array( 'label' => __( 'Glow color', 'terra-firma' ), 'type' => CM::COLOR, 'condition' => array( 'tf_x_hover' => 'glow' ), 'selectors' => array( '{{WRAPPER}}' => '--tf-x-glow: {{VALUE}};' ) ) );
		}
		$element->end_controls_section();
	}

	/* ------------------------------------------------------------------ Boxes: parallax, particles, slider, cursor */

	public static function controls_box( $element ) {
		$on = self::on_list();
		self::start( $element, 'tf_x_box_section', __( 'Background & slider (Terra Firma)', 'terra-firma' ) );
		if ( isset( $on['parallax'] ) ) {
			$element->add_control( 'tf_x_parallax', array( 'label' => __( 'Parallax background', 'terra-firma' ), 'type' => CM::SWITCHER, 'description' => __( 'The background image moves slower than the page. Set the image under Style › Background.', 'terra-firma' ) ) );
			$element->add_control( 'tf_x_parallax_speed', array( 'label' => __( 'Depth', 'terra-firma' ), 'type' => CM::SLIDER, 'range' => array( 'px' => array( 'min' => 1, 'max' => 9 ) ), 'default' => array( 'size' => 4, 'unit' => 'px' ), 'condition' => array( 'tf_x_parallax' => 'yes' ) ) );
		}
		if ( isset( $on['particles'] ) ) {
			$element->add_control( 'tf_x_particles', array( 'label' => __( 'Particles', 'terra-firma' ), 'type' => CM::SELECT, 'options' => array( '' => __( 'None', 'terra-firma' ), 'network' => __( 'Connected dots', 'terra-firma' ), 'dots' => __( 'Floating dots', 'terra-firma' ), 'snow' => __( 'Snow', 'terra-firma' ), 'bubbles' => __( 'Bubbles', 'terra-firma' ) ), 'default' => '', 'separator' => 'before' ) );
			$element->add_control( 'tf_x_particles_color', array( 'label' => __( 'Particle color', 'terra-firma' ), 'type' => CM::COLOR, 'default' => '#ffffff', 'condition' => array( 'tf_x_particles!' => '' ) ) );
			$element->add_control( 'tf_x_particles_n', array( 'label' => __( 'How many', 'terra-firma' ), 'type' => CM::NUMBER, 'min' => 5, 'max' => 200, 'default' => 60, 'condition' => array( 'tf_x_particles!' => '' ) ) );
		}
		if ( isset( $on['slider'] ) ) {
			$element->add_control( 'tf_x_slider', array( 'label' => __( 'Turn the boxes inside into slides', 'terra-firma' ), 'type' => CM::SWITCHER, 'separator' => 'before', 'description' => __( 'Each container directly inside this one becomes a slide.', 'terra-firma' ) ) );
			$c = array( 'tf_x_slider' => 'yes' );
			$element->add_responsive_control( 'tf_x_slider_pv', array( 'label' => __( 'Slides in view', 'terra-firma' ), 'type' => CM::NUMBER, 'min' => 1, 'max' => 6, 'default' => 1, 'condition' => $c, 'selectors' => array( '{{WRAPPER}}' => '--tf-xs-pv: {{VALUE}};' ) ) );
			$element->add_control( 'tf_x_slider_auto', array( 'label' => __( 'Seconds per slide (0: don’t play by itself)', 'terra-firma' ), 'type' => CM::NUMBER, 'min' => 0, 'max' => 30, 'default' => 0, 'condition' => $c ) );
			$element->add_control( 'tf_x_slider_dots', array( 'label' => __( 'Dots', 'terra-firma' ), 'type' => CM::SWITCHER, 'default' => 'yes', 'condition' => $c ) );
			$element->add_control( 'tf_x_slider_arrows', array( 'label' => __( 'Arrows', 'terra-firma' ), 'type' => CM::SWITCHER, 'default' => 'yes', 'condition' => $c ) );
		}
		if ( isset( $on['cursor'] ) ) {
			$element->add_control( 'tf_x_cursor', array( 'label' => __( 'Cursor inside this box', 'terra-firma' ), 'type' => CM::SELECT, 'options' => array( '' => __( 'Normal', 'terra-firma' ), 'ring' => __( 'Dot with a following ring', 'terra-firma' ), 'blend' => __( 'Big circle that inverts colors', 'terra-firma' ), 'image' => __( 'An image', 'terra-firma' ) ), 'default' => '', 'separator' => 'before', 'description' => __( 'Only for mouse users; touch screens keep the normal behavior.', 'terra-firma' ) ) );
			$element->add_control( 'tf_x_cursor_color', array( 'label' => __( 'Cursor color', 'terra-firma' ), 'type' => CM::COLOR, 'default' => '#2f4b3c', 'condition' => array( 'tf_x_cursor' => array( 'ring', 'blend' ) ) ) );
			$element->add_control( 'tf_x_cursor_img', array( 'label' => __( 'Cursor image (32×32 px works best)', 'terra-firma' ), 'type' => CM::MEDIA, 'condition' => array( 'tf_x_cursor' => 'image' ) ) );
		}
		$element->end_controls_section();
	}

	/* ------------------------------------------------------------------ Widgets: tooltip, mask, vertical text */

	public static function controls_widget( $element ) {
		$on = self::on_list();
		self::start( $element, 'tf_x_widget_section', __( 'Extras (Terra Firma)', 'terra-firma' ) );
		if ( isset( $on['tooltip'] ) ) {
			$element->add_control( 'tf_x_tip', array( 'label' => __( 'Tooltip text', 'terra-firma' ), 'type' => CM::TEXTAREA, 'rows' => 2, 'description' => __( 'Shown on hover and keyboard focus.', 'terra-firma' ) ) );
			$element->add_control( 'tf_x_tip_pos', array( 'label' => __( 'Tooltip side', 'terra-firma' ), 'type' => CM::SELECT, 'options' => array( 'top' => __( 'Above', 'terra-firma' ), 'bottom' => __( 'Below', 'terra-firma' ), 'left' => __( 'Left', 'terra-firma' ), 'right' => __( 'Right', 'terra-firma' ) ), 'default' => 'top', 'condition' => array( 'tf_x_tip!' => '' ) ) );
		}
		if ( isset( $on['mask'] ) ) {
			$element->add_control( 'tf_x_mask', array( 'label' => __( 'Image mask', 'terra-firma' ), 'type' => CM::SELECT, 'options' => array( '' => __( 'None', 'terra-firma' ), 'circle' => __( 'Circle', 'terra-firma' ), 'blob' => __( 'Blob', 'terra-firma' ), 'hexagon' => __( 'Hexagon', 'terra-firma' ), 'arch' => __( 'Arch', 'terra-firma' ), 'diamond' => __( 'Diamond', 'terra-firma' ), 'triangle' => __( 'Triangle', 'terra-firma' ), 'wave' => __( 'Wavy edge', 'terra-firma' ), 'custom' => __( 'My own shape (SVG or PNG)', 'terra-firma' ) ), 'default' => '', 'separator' => 'before', 'description' => __( 'Shapes the images and videos inside this widget.', 'terra-firma' ), 'prefix_class' => 'tf-x-mask-' ) );
			$element->add_control( 'tf_x_mask_img', array( 'label' => __( 'Shape image', 'terra-firma' ), 'type' => CM::MEDIA, 'condition' => array( 'tf_x_mask' => 'custom' ), 'selectors' => array( '{{WRAPPER}} img, {{WRAPPER}} video' => '-webkit-mask-image:url("{{URL}}");mask-image:url("{{URL}}");' ) ) );
		}
		if ( isset( $on['vertical'] ) ) {
			$element->add_control( 'tf_x_vertical', array( 'label' => __( 'Vertical text', 'terra-firma' ), 'type' => CM::SELECT, 'options' => array( '' => __( 'Off', 'terra-firma' ), 'down' => __( 'Reads top to bottom', 'terra-firma' ), 'up' => __( 'Reads bottom to top', 'terra-firma' ), 'upright' => __( 'Upright letters, stacked', 'terra-firma' ) ), 'default' => '', 'separator' => 'before', 'prefix_class' => 'tf-x-vt-' ) );
		}
		$element->end_controls_section();
	}

	/* ------------------------------------------------------------------ Glass */

	public static function controls_glass( $element ) {
		self::start( $element, 'tf_x_glass_section', __( 'Glass effect (Terra Firma)', 'terra-firma' ) );
		$element->add_control( 'tf_x_glass', array( 'label' => __( 'Frosted glass', 'terra-firma' ), 'type' => CM::SWITCHER, 'prefix_class' => 'tf-x-glass-', 'return_value' => 'on', 'description' => __( 'Blurs whatever is behind this box. Looks best over a photo or colorful background.', 'terra-firma' ) ) );
		$c = array( 'tf_x_glass' => 'on' );
		$element->add_control( 'tf_x_glass_blur', array( 'label' => __( 'Blur', 'terra-firma' ), 'type' => CM::SLIDER, 'range' => array( 'px' => array( 'min' => 0, 'max' => 40 ) ), 'default' => array( 'size' => 14, 'unit' => 'px' ), 'condition' => $c, 'selectors' => array( '{{WRAPPER}}' => '--tf-x-blur: {{SIZE}}px;' ) ) );
		$element->add_control( 'tf_x_glass_tint', array( 'label' => __( 'Tint', 'terra-firma' ), 'type' => CM::COLOR, 'default' => 'rgba(255,255,255,0.18)', 'condition' => $c, 'selectors' => array( '{{WRAPPER}}' => '--tf-x-tint: {{VALUE}};' ) ) );
		$element->add_control( 'tf_x_glass_edge', array( 'label' => __( 'Light edge', 'terra-firma' ), 'type' => CM::SWITCHER, 'default' => 'yes', 'condition' => $c, 'selectors' => array( '{{WRAPPER}}' => '--tf-x-edge: 1;' ) ) );
		$element->end_controls_section();
	}

	/* ------------------------------------------------------------------ Custom JS (page settings) */

	public static function controls_js( $document ) {
		if ( ! current_user_can( 'unfiltered_html' ) ) {
			return;
		}
		$document->start_controls_section( 'tf_x_js_section', array( 'label' => __( 'Custom JavaScript (Terra Firma)', 'terra-firma' ), 'tab' => CM::TAB_ADVANCED ) );
		$document->add_control( 'tf_x_js', array( 'label' => __( 'JavaScript for this page', 'terra-firma' ), 'type' => CM::CODE, 'language' => 'javascript', 'rows' => 14, 'description' => __( 'Runs at the end of this page, after everything has loaded. Leave out <script> tags. Only runs if the person who last saved the page may add scripts (administrators).', 'terra-firma' ) ) );
		$document->end_controls_section();
	}

	public static function print_js() {
		if ( ! is_singular() || ! class_exists( '\Elementor\Plugin' ) ) {
			return;
		}
		$id  = get_queried_object_id();
		$doc = \Elementor\Plugin::$instance->documents->get( $id );
		if ( ! $doc || ! $doc->is_built_with_elementor() ) {
			return;
		}
		$js = (string) $doc->get_settings( 'tf_x_js' );
		if ( '' === trim( $js ) ) {
			return;
		}
		// The code is only trusted if whoever last saved the page may post unfiltered HTML.
		$editor = (int) get_post_meta( $id, '_edit_last', true );
		if ( ! $editor || ! user_can( $editor, 'unfiltered_html' ) ) {
			return;
		}
		$js = preg_replace( '#</?script\b[^>]*>#i', '', $js );
		echo "<script id=\"tf-page-js\">document.addEventListener('DOMContentLoaded',function(){try{\n" . $js . "\n}catch(e){console.error('Page script:',e)}});</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- Administrator-authored script, by design.
	}

	/* ------------------------------------------------------------------ Applying the settings */

	public static function before_render( $element ) {
		$s    = $element->get_settings_for_display();
		$attr = array();
		$cls  = array();
		if ( ! empty( $s['tf_x_enter'] ) ) {
			$cls[]                    = 'tf-x-enter';
			$attr['data-tf-x-enter']  = sanitize_key( $s['tf_x_enter'] );
			$attr['style']            = '--tf-x-ms:' . max( 100, (int) ( $s['tf_x_enter_ms'] ?? 700 ) ) . 'ms;--tf-x-delay:' . max( 0, (int) ( $s['tf_x_enter_delay'] ?? 0 ) ) . 'ms';
		}
		if ( ! empty( $s['tf_x_loop'] ) ) {
			$cls[] = 'tf-x-loop-' . sanitize_key( $s['tf_x_loop'] );
		}
		if ( ! empty( $s['tf_x_scroll'] ) ) {
			$attr['data-tf-x-scroll'] = sanitize_key( $s['tf_x_scroll'] ) . ':' . max( 1, min( 10, (int) ( $s['tf_x_scroll_amt']['size'] ?? 4 ) ) );
		}
		if ( ! empty( $s['tf_x_hover'] ) ) {
			$cls[] = 'tf-x-hover-' . sanitize_key( $s['tf_x_hover'] );
		}
		if ( ! empty( $s['tf_x_parallax'] ) && 'yes' === $s['tf_x_parallax'] ) {
			$attr['data-tf-x-parallax'] = max( 1, min( 9, (int) ( $s['tf_x_parallax_speed']['size'] ?? 4 ) ) );
		}
		if ( ! empty( $s['tf_x_particles'] ) ) {
			$attr['data-tf-x-particles'] = wp_json_encode( array( 't' => sanitize_key( $s['tf_x_particles'] ), 'c' => sanitize_text_field( (string) ( $s['tf_x_particles_color'] ?? '#fff' ) ), 'n' => max( 5, min( 200, (int) ( $s['tf_x_particles_n'] ?? 60 ) ) ) ) );
		}
		if ( ! empty( $s['tf_x_slider'] ) && 'yes' === $s['tf_x_slider'] ) {
			$attr['data-tf-x-slider'] = wp_json_encode(
				array(
					'auto'   => max( 0, (float) ( $s['tf_x_slider_auto'] ?? 0 ) ),
					'dots'   => 'yes' === ( $s['tf_x_slider_dots'] ?? '' ),
					'arrows' => 'yes' === ( $s['tf_x_slider_arrows'] ?? '' ),
					'txt'    => array( 'prev' => __( 'Previous slide', 'terra-firma' ), 'next' => __( 'Next slide', 'terra-firma' ), 'go' => __( 'Go to slide %d', 'terra-firma' ), 'pause' => __( 'Pause', 'terra-firma' ), 'play' => __( 'Play', 'terra-firma' ) ),
				)
			);
		}
		if ( ! empty( $s['tf_x_cursor'] ) ) {
			$cur = array( 't' => sanitize_key( $s['tf_x_cursor'] ), 'c' => sanitize_text_field( (string) ( $s['tf_x_cursor_color'] ?? '' ) ) );
			if ( 'image' === $s['tf_x_cursor'] ) {
				$cur['u'] = esc_url_raw( $s['tf_x_cursor_img']['url'] ?? '' );
			}
			$attr['data-tf-x-cursor'] = wp_json_encode( $cur );
		}
		if ( ! empty( $s['tf_x_tip'] ) ) {
			$attr['data-tf-x-tip']     = wp_strip_all_tags( (string) $s['tf_x_tip'] );
			$pos                       = (string) ( $s['tf_x_tip_pos'] ?? 'top' );
			$attr['data-tf-x-tip-pos'] = in_array( $pos, array( 'top', 'bottom', 'left', 'right' ), true ) ? $pos : 'top';
		}
		$needs = $cls || $attr || ! empty( $s['tf_x_mask'] ) || ! empty( $s['tf_x_vertical'] ) || ( ! empty( $s['tf_x_glass'] ) && 'on' === $s['tf_x_glass'] );
		if ( ! $needs ) {
			return;
		}
		if ( $cls ) {
			$attr['class'] = $cls;
		}
		if ( isset( $attr['style'] ) ) {
			$element->add_render_attribute( '_wrapper', 'style', $attr['style'] );
			unset( $attr['style'] );
		}
		if ( $attr ) {
			$element->add_render_attribute( '_wrapper', $attr );
		}
		self::use_assets();
	}

	/* ------------------------------------------------------------------ Dynamic tags */

	public static function register_tags( $tags ) {
		if ( ! class_exists( '\Elementor\Core\DynamicTags\Tag' ) ) {
			return;
		}
		$tags->register_group( 'terra-firma', array( 'title' => 'Terra Firma' ) );
		require_once __DIR__ . '/class-tf-el-tags.php';
		foreach ( TF_El_Tags::classes() as $class ) {
			$tags->register( new $class() );
		}
	}

	/* ------------------------------------------------------------------ Header & footer */

	private static function header_footer_boot() {
		if ( ! self::$module ) {
			return;
		}
		$h = (int) self::$module->get( 'header_tpl', 0 );
		$f = (int) self::$module->get( 'footer_tpl', 0 );
		if ( ! $h && ! $f ) {
			return;
		}
		// Themes made for Elementor (Hello, Astra, GeneratePress, OceanWP, Kadence, Blocksy…) ask
		// elementor_theme_do_location() whether something else draws their header and footer. Elementor
		// Pro defines it when active; without Pro, Terra Firma answers.
		add_action(
			'after_setup_theme',
			function () {
				if ( ! function_exists( 'elementor_theme_do_location' ) ) {
					require_once __DIR__ . '/theme-location.php';
				}
			},
			1
		);
	}

	/** Draws the chosen header or footer template; false when this location isn't ours. */
	public static function do_location( $location ) {
		if ( ! self::$module || ! in_array( $location, array( 'header', 'footer' ), true ) || ! class_exists( '\Elementor\Plugin' ) ) {
			return false;
		}
		$tpl = (int) self::$module->get( $location . '_tpl', 0 );
		if ( ! $tpl || 'publish' !== get_post_status( $tpl ) ) {
			return false;
		}
		$skip = array_filter( array_map( 'absint', explode( ',', (string) self::$module->get( 'hf_exclude', '' ) ) ) );
		if ( $skip && is_singular() && in_array( get_queried_object_id(), $skip, true ) ) {
			return false;
		}
		$tag = 'header' === $location ? 'header' : 'footer';
		echo '<' . $tag . ' class="tf-site-' . $tag . '"' . ( 'header' === $location ? ' role="banner"' : ' role="contentinfo"' ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo \Elementor\Plugin::$instance->frontend->get_builder_content_for_display( $tpl, true ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '</' . $tag . '>'; // phpcs:ignore WordPress.Security.EscapeOutput
		return true;
	}
}

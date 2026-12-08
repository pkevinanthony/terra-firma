<?php
/**
 * Hero editing screen, the "how to use" guide, the Heroes list intro and the
 * Slider Revolution importer.
 */

defined( 'ABSPATH' ) || exit;

class TF_Hero_Admin {

	const IMPORT = 'tf-hero-import';

	/** Screen sizes, in the order every per-size list uses. */
	private static function sizes() {
		return array( __( 'Desktop', 'terra-firma' ), __( 'Notebook', 'terra-firma' ), __( 'Tablet', 'terra-firma' ), __( 'Phone', 'terra-firma' ) );
	}

	public static function init() {
		add_action( 'add_meta_boxes_' . TF_Hero::CPT, array( __CLASS__, 'boxes' ) );
		add_action( 'save_post_' . TF_Hero::CPT, array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_post_tf_hero_import', array( __CLASS__, 'import' ) );
		add_filter( 'manage_' . TF_Hero::CPT . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . TF_Hero::CPT . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_filter( 'views_edit-' . TF_Hero::CPT, array( __CLASS__, 'intro' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'enter_title_here', array( __CLASS__, 'title_hint' ), 10, 2 );
	}

	public static function title_hint( $text, $post ) {
		return TF_Hero::CPT === $post->post_type ? __( 'Name this hero (only you see it), e.g. “Home page”', 'terra-firma' ) : $text;
	}

	public static function assets( $hook ) {
		$screen = get_current_screen();
		if ( ! $screen || TF_Hero::CPT !== $screen->post_type ) {
			return;
		}
		wp_enqueue_style( 'tf-hero-admin', TF_URL . 'assets/hero-admin.css', array( 'wp-color-picker' ), TF_VERSION );
		if ( in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			wp_enqueue_media();
			wp_enqueue_script( 'tf-hero-admin', TF_URL . 'assets/hero-admin.js', array( 'jquery', 'wp-color-picker' ), TF_VERSION, true );
			wp_localize_script(
				'tf-hero-admin',
				'TFHero',
				array(
					'choose'  => __( 'Choose a picture', 'terra-firma' ),
					'use'     => __( 'Use this picture', 'terra-firma' ),
					'remove'  => __( 'Remove this layer?', 'terra-firma' ),
					'copied'  => __( 'Copied', 'terra-firma' ),
					'widths'  => array( 1300, 1100, 768, 375 ),
				)
			);
		}
	}

	/* ------------------------------------------------------------------ */
	/* Heroes list                                                         */
	/* ------------------------------------------------------------------ */

	public static function columns( $c ) {
		$out = array();
		foreach ( $c as $k => $v ) {
			$out[ $k ] = $v;
			if ( 'title' === $k ) {
				$out['tf_hero_pic']  = __( 'Picture', 'terra-firma' );
				$out['tf_hero_code'] = __( 'Shortcode', 'terra-firma' );
			}
		}
		return $out;
	}

	public static function column( $col, $id ) {
		if ( 'tf_hero_code' === $col ) {
			echo '<code class="tfh-code">[tf_hero id="' . (int) $id . '"]</code>';
		} elseif ( 'tf_hero_pic' === $col ) {
			$pa = TF_Hero::poster_attrs( TF_Hero::get( $id ) );
			if ( $pa ) {
				echo '<img src="' . esc_url( $pa['src'] ) . '" alt="" class="tfh-thumb" loading="lazy" />';
			}
		}
	}

	/** A short guide above the Heroes list. */
	public static function intro( $views ) {
		$rs = shortcode_exists( 'rev_slider' );
		?>
		<div class="tfh-intro">
			<div>
				<h2><?php esc_html_e( 'Heroes: fast video and picture headers', 'terra-firma' ); ?></h2>
				<p><?php esc_html_e( 'A hero is the big header at the top of a page: a picture or muted video with a headline, a line of text and a button. The picture shows the moment the page opens and the video fades in once it’s playing, so a hero loads many times faster than a slider plugin.', 'terra-firma' ); ?></p>
			</div>
			<ol>
				<li><?php echo wp_kses( __( '<strong>Add a hero</strong>, or import one from Slider Revolution.', 'terra-firma' ), array( 'strong' => array() ) ); ?></li>
				<li><?php echo wp_kses( __( '<strong>Choose the background</strong> and write the text and buttons.', 'terra-firma' ), array( 'strong' => array() ) ); ?></li>
				<li><?php echo wp_kses( __( '<strong>Publish</strong>, then check it at each screen size in the preview.', 'terra-firma' ), array( 'strong' => array() ) ); ?></li>
				<li><?php echo wp_kses( __( '<strong>Place it</strong> with the Hero block, the WPBakery “Hero” element, or its shortcode.', 'terra-firma' ), array( 'strong' => array() ) ); ?></li>
			</ol>
			<p class="tfh-intro-actions">
				<a class="button button-primary" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . TF_Hero::CPT ) ); ?>"><?php esc_html_e( 'Add hero', 'terra-firma' ); ?></a>
				<?php if ( $rs ) : ?>
					<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::IMPORT ) ); ?>"><?php esc_html_e( 'Import from Slider Revolution', 'terra-firma' ); ?></a>
				<?php endif; ?>
			</p>
		</div>
		<?php
		return $views;
	}

	/* ------------------------------------------------------------------ */
	/* Importer                                                            */
	/* ------------------------------------------------------------------ */

	public static function menu() {
		// Reached from the Heroes list and the module card, so it stays out of the sidebar.
		add_submenu_page( '', __( 'Import a hero from Slider Revolution', 'terra-firma' ), __( 'Import slider', 'terra-firma' ), TF_Hero::cap(), self::IMPORT, array( __CLASS__, 'import_page' ) );
	}

	public static function import_page() {
		$sliders = TF_Hero_Import::sliders();
		echo '<div class="wrap tfh-wrap"><h1>' . esc_html__( 'Import a hero from Slider Revolution', 'terra-firma' ) . '</h1>';
		echo '<p class="tfh-lead">' . esc_html__( 'Pick a slider and Terra Firma rebuilds it as a hero: the video, picture, photo filter, screen pattern, text, buttons, shapes, fonts, positions on each screen size and the fade-in timing. It reads the slider exactly as your site shows it today, and your slider isn’t changed.', 'terra-firma' ) . '</p>';
		echo '<ul class="tfh-list"><li>' . esc_html__( 'Only the first slide is imported. Picture layers aren’t brought across yet.', 'terra-firma' ) . '</li>';
		echo '<li>' . esc_html__( 'Afterwards, compare the two with “Preview on the site”, then put the hero where the slider was. Once you’re happy, Slider Revolution can be switched off.', 'terra-firma' ) . '</li></ul>';
		if ( ! shortcode_exists( 'rev_slider' ) ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Slider Revolution isn’t active. Switch it on to import, then you can switch it off again.', 'terra-firma' ) . '</p></div></div>';
			return;
		}
		if ( ! $sliders ) {
			echo '<p>' . esc_html__( 'No sliders found.', 'terra-firma' ) . '</p></div>';
			return;
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="tfh-import">';
		wp_nonce_field( 'tf_hero_import' );
		echo '<input type="hidden" name="action" value="tf_hero_import" /><label for="tfh-alias">' . esc_html__( 'Slider', 'terra-firma' ) . '</label> <select id="tfh-alias" name="alias">';
		foreach ( $sliders as $alias => $title ) {
			echo '<option value="' . esc_attr( $alias ) . '">' . esc_html( $title . ' (' . $alias . ')' ) . '</option>';
		}
		echo '</select> ';
		submit_button( __( 'Import', 'terra-firma' ), 'primary', 'submit', false );
		echo '</form></div>';
	}

	public static function import() {
		if ( ! current_user_can( TF_Hero::cap() ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ) );
		}
		check_admin_referer( 'tf_hero_import' );
		$alias = isset( $_POST['alias'] ) ? sanitize_title( wp_unslash( $_POST['alias'] ) ) : '';
		$model = TF_Hero_Import::from_alias( $alias );
		if ( is_wp_error( $model ) ) {
			wp_die( esc_html( $model->get_error_message() ), '', array( 'back_link' => true ) );
		}
		$sliders = TF_Hero_Import::sliders();
		$id      = wp_insert_post(
			array(
				'post_type'   => TF_Hero::CPT,
				'post_status' => 'publish',
				'post_title'  => $sliders[ $alias ] ?? $alias,
			)
		);
		if ( ! $id || is_wp_error( $id ) ) {
			wp_die( esc_html__( 'Couldn’t save the hero.', 'terra-firma' ) );
		}
		TF_Hero::localize_poster( $id, $model );
		update_post_meta( $id, TF_Hero::META, wp_slash( wp_json_encode( $model ) ) );
		update_post_meta( $id, '_tn_source', 'revslider:' . $alias );
		wp_safe_redirect( admin_url( 'post.php?post=' . $id . '&action=edit&tf_hero_imported=1' ) );
		exit;
	}

	public static function notices() {
		// phpcs:disable WordPress.Security.NonceVerification
		if ( ! empty( $_GET['tf_hero_imported'] ) || ! empty( $_GET['tn_imported'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Imported. Compare it with the slider using the preview below, then put the hero where the slider was.', 'terra-firma' ) . '</p></div>';
		}
		if ( ! empty( $_GET['tn_json_error'] ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'The full layout (JSON) wasn’t valid, so nothing in it was changed. Your other changes were saved.', 'terra-firma' ) . '</p></div>';
		}
		// phpcs:enable
	}

	/* ------------------------------------------------------------------ */
	/* Edit screen                                                         */
	/* ------------------------------------------------------------------ */

	public static function boxes() {
		add_meta_box( 'tf_hero', __( 'Hero', 'terra-firma' ), array( __CLASS__, 'box' ), TF_Hero::CPT, 'normal', 'high' );
		add_meta_box( 'tf_hero_help', __( 'Using this hero', 'terra-firma' ), array( __CLASS__, 'help' ), TF_Hero::CPT, 'side', 'high' );
	}

	public static function help( $post ) {
		$live = 'publish' === $post->post_status;
		echo '<div class="tfh-help">';
		if ( $live ) {
			echo '<p><strong>' . esc_html__( 'Shortcode', 'terra-firma' ) . '</strong></p>';
			echo '<p class="tfh-copyrow"><code class="tfh-code">[tf_hero id="' . (int) $post->ID . '"]</code> <button type="button" class="button button-small tfh-copy" data-copy="' . esc_attr( '[tf_hero id="' . (int) $post->ID . '"]' ) . '">' . esc_html__( 'Copy', 'terra-firma' ) . '</button></p>';
		} else {
			echo '<p>' . esc_html__( 'Publish the hero to get its shortcode and a live preview.', 'terra-firma' ) . '</p>';
		}
		echo '<p><strong>' . esc_html__( 'Put it on a page', 'terra-firma' ) . '</strong></p><ul>';
		echo '<li>' . esc_html__( 'Block editor: add the “Hero” block and pick this hero.', 'terra-firma' ) . '</li>';
		echo '<li>' . esc_html__( 'WPBakery: add the “Hero” element.', 'terra-firma' ) . '</li>';
		echo '<li>' . esc_html__( 'Elementor, Divi and others: paste the shortcode into a shortcode or text element.', 'terra-firma' ) . '</li>';
		echo '<li>' . esc_html__( 'Put it first on the page, in a full-width row with no padding.', 'terra-firma' ) . '</li></ul>';
		echo '<p><strong>' . esc_html__( 'Tips', 'terra-firma' ) . '</strong></p><ul>';
		echo '<li>' . esc_html__( 'Use a still from the video as the picture, so the switch from picture to video is seamless.', 'terra-firma' ) . '</li>';
		echo '<li>' . esc_html__( 'Text and positions are set for a large screen and shrink with the hero. Fine-tune each screen size under Text and buttons.', 'terra-firma' ) . '</li>';
		echo '<li>' . esc_html__( 'If the top of the hero hides under your site header, fill in “Header to leave room for”.', 'terra-firma' ) . '</li></ul>';
		if ( $live ) {
			echo '<p><a class="button" target="_blank" rel="noopener" href="' . esc_url( add_query_arg( 'tn_hero_preview', $post->ID, home_url( '/' ) ) ) . '">' . esc_html__( 'Preview on the site', 'terra-firma' ) . '</a></p>';
		}
		echo '</div>';
	}

	/* Small field helpers -------------------------------------------------- */

	private static function input( $name, $val, $attrs = '' ) {
		return '<input type="text" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $val ) . '" ' . $attrs . ' />';
	}

	private static function select( $name, $val, $opts, $attrs = '' ) {
		$h = '<select name="' . esc_attr( $name ) . '" ' . $attrs . '>';
		foreach ( $opts as $k => $label ) {
			$h .= '<option value="' . esc_attr( $k ) . '"' . selected( (string) $val, (string) $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		return $h . '</select>';
	}

	private static function color( $name, $val, $alpha = false ) {
		return '<input type="text" class="tfh-color" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $val ) . '"' . ( $alpha ? ' data-alpha-enabled="true"' : '' ) . ' />';
	}

	private static function range( $name, $val ) {
		$v = max( 0, min( 1, (float) $val ) );
		return '<span class="tfh-range"><input type="range" min="0" max="1" step="0.05" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $v ) . '" /><output>' . (int) round( $v * 100 ) . '%</output></span>';
	}

	private static function row( $label, $html, $help = '', $for = '', $cls = '' ) {
		return '<div class="tfh-row ' . esc_attr( $cls ) . '"><div class="tfh-label">' . ( $for ? '<label for="' . esc_attr( $for ) . '">' . esc_html( $label ) . '</label>' : esc_html( $label ) ) . '</div><div class="tfh-ctl">' . $html . ( $help ? '<p class="description">' . esc_html( $help ) . '</p>' : '' ) . '</div></div>';
	}

	private static function lv( $list, $i ) {
		$list = array_values( (array) $list );
		return $list ? $list[ min( $i, count( $list ) - 1 ) ] : '';
	}

	public static function box( $post ) {
		$d    = TF_Hero::get( $post->ID );
		$live = 'publish' === $post->post_status;
		wp_nonce_field( 'tn_hero_save', 'tn_hero_nonce' );
		$v = $d['bg']['video'];

		// Preview.
		echo '<div class="tfh-preview">';
		if ( $live ) {
			echo '<div class="tfh-preview-bar"><div class="tfh-devices" role="group" aria-label="' . esc_attr__( 'Preview size', 'terra-firma' ) . '">';
			foreach ( self::sizes() as $i => $label ) {
				echo '<button type="button" class="button' . ( 0 === $i ? ' is-active' : '' ) . '" data-i="' . (int) $i . '" aria-pressed="' . ( 0 === $i ? 'true' : 'false' ) . '">' . esc_html( $label ) . '</button>';
			}
			echo '</div><span class="description">' . esc_html__( 'Update the hero to refresh the preview.', 'terra-firma' ) . '</span></div>';
			echo '<div class="tfh-stage"><iframe title="' . esc_attr__( 'Hero preview', 'terra-firma' ) . '" loading="lazy" src="' . esc_url( add_query_arg( array( 'tn_hero_preview' => $post->ID, 'tf_frame' => 1 ), home_url( '/' ) ) ) . '"></iframe></div>';
		} else {
			echo '<p class="tfh-preview-empty">' . esc_html__( 'Publish the hero to see a live preview here at desktop, notebook, tablet and phone sizes.', 'terra-firma' ) . '</p>';
		}
		echo '</div>';

		// Background.
		$filters = array( '' => __( 'None', 'terra-firma' ) );
		foreach ( array_keys( TF_Hero::filters() ) as $fk ) {
			$filters[ $fk ] = 'xpro2' === $fk ? 'X-Pro II' : ucfirst( $fk );
		}
		$video_val = 'file' === $v['type'] ? $v['url'] : $v['id'];
		echo '<div class="tfh-sec"><h3>' . esc_html__( 'Background', 'terra-firma' ) . '</h3>';
		echo self::row( // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
			__( 'Video', 'terra-firma' ),
			self::select( 'tn[video_type]', $v['type'], array( '' => __( 'No video', 'terra-firma' ), 'vimeo' => 'Vimeo', 'youtube' => 'YouTube', 'file' => __( 'Video file (MP4)', 'terra-firma' ) ), 'id="tfh-vtype"' )
				. ' ' . self::input( 'tn[video_id]', $video_val, 'id="tfh-video" class="regular-text" placeholder="' . esc_attr__( 'Paste a Vimeo or YouTube link, or an MP4 address', 'terra-firma' ) . '"' ),
			__( 'Plays muted on a loop. It starts a moment after the page has loaded and fades in only once it’s playing, so it never slows the page or flashes black.', 'terra-firma' ),
			'tfh-video'
		);
		echo self::row( __( 'On phones', 'terra-firma' ), '<label><input type="checkbox" name="tn[video_mobile]" value="1"' . checked( ! empty( $v['mobile'] ), true, false ) . ' /> ' . esc_html__( 'Play the video on phones too', 'terra-firma' ) . '</label>', __( 'When off, phones show the picture only. People who ask their phone to save data never get the video.', 'terra-firma' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
		$pa = TF_Hero::poster_attrs( $d );
		echo self::row( // phpcs:ignore WordPress.Security.EscapeOutput
			__( 'Picture', 'terra-firma' ),
			'<div class="tfh-pic"><span class="tfh-pic-thumb">' . ( $pa ? '<img src="' . esc_url( $pa['src'] ) . '" alt="" />' : '' ) . '</span><div>'
				. self::input( 'tn[poster]', $d['bg']['poster'], 'id="tfh-poster" class="large-text" placeholder="https://…"' )
				. '<p><button type="button" class="button tfh-pick">' . esc_html__( 'Choose from Media Library', 'terra-firma' ) . '</button></p></div></div>',
			__( 'Shows the moment the page opens, and stays under the video. Use a still from the video. Pictures from other sites (such as a Vimeo thumbnail) are copied to your Media Library with small WebP sizes for phones when you save.', 'terra-firma' ),
			'tfh-poster'
		);
		echo self::row( __( 'Background colour', 'terra-firma' ), self::color( 'tn[bg_color]', $d['bg']['color'] ), __( 'Shows before the picture arrives. Pick the picture’s main colour.', 'terra-firma' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo self::row( __( 'Photo filter', 'terra-firma' ), self::select( 'tn[filter]', $d['filter'], $filters, 'id="tfh-filter"' ), __( 'An Instagram-style colour treatment for the picture and video — the same set Slider Revolution offers.', 'terra-firma' ), 'tfh-filter' ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo self::row( // phpcs:ignore WordPress.Security.EscapeOutput
			__( 'Screen pattern', 'terra-firma' ),
			self::select( 'tn[pattern]', $d['pattern']['type'], array( '' => __( 'None', 'terra-firma' ), 'dots2' => __( 'Fine dots', 'terra-firma' ), 'dots3' => __( 'Dots', 'terra-firma' ), 'dots4' => __( 'Diagonal dots', 'terra-firma' ), 'lines2' => __( 'Fine lines', 'terra-firma' ), 'lines3' => __( 'Lines', 'terra-firma' ), 'grid3' => __( 'Grid', 'terra-firma' ) ), 'id="tfh-pattern"' )
				. '<span class="tfh-inline">' . self::color( 'tn[pattern_color]', $d['pattern']['color'] ) . ' ' . self::range( 'tn[pattern_opacity]', $d['pattern']['opacity'] ) . '</span>',
			__( 'A fine see-through pattern over the video. It hides compression blocks and gives a filmic look.', 'terra-firma' ),
			'tfh-pattern'
		);
		echo self::row( __( 'Colour wash', 'terra-firma' ), '<span class="tfh-inline">' . self::color( 'tn[overlay_color]', $d['overlay']['color'] ) . ' ' . self::range( 'tn[overlay_opacity]', $d['overlay']['opacity'] ) . '</span>', __( 'A tint over the picture and video that makes text easier to read. 0% = none.', 'terra-firma' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '</div>';

		// Size.
		echo '<div class="tfh-sec"><h3>' . esc_html__( 'Size and behaviour', 'terra-firma' ) . '</h3>';
		echo self::row( // phpcs:ignore WordPress.Security.EscapeOutput
			__( 'Height', 'terra-firma' ),
			self::select( 'tn[height_mode]', $d['height']['mode'], array( 'fullscreen' => __( 'Fill the screen below the site header', 'terra-firma' ), 'auto' => __( 'Keep the design’s shape (gets shorter on narrow screens)', 'terra-firma' ), 'fixed' => __( 'Fixed height', 'terra-firma' ) ), 'id="tfh-hmode"' )
				. '<span class="tfh-inline tfh-fixed"> ' . self::input( 'tn[fixed]', self::lv( $d['height']['fixed'], 0 ), 'class="small-text" inputmode="numeric"' ) . ' px</span>',
			'',
			'tfh-hmode'
		);
		$default_offset = (string) TF_Hero::$opts['offset'];
		echo self::row( // phpcs:ignore WordPress.Security.EscapeOutput
			__( 'Header to leave room for', 'terra-firma' ),
			self::input( 'tn[offset]', $d['height']['offset'], 'id="tfh-offset" class="large-text code" placeholder="' . esc_attr( $default_offset ? $default_offset : '#masthead, .site-header' ) . '"' ),
			$default_offset
				? __( 'Empty uses the site-wide header set in the Hero headers module. Only used with “Fill the screen”.', 'terra-firma' )
				: __( 'The CSS selector of your site header, so the hero fills the screen below it. Several can be separated by commas; whichever is showing counts. Only used with “Fill the screen”.', 'terra-firma' ),
			'tfh-offset',
			'tfh-for-full'
		);
		echo self::row( __( 'Full width', 'terra-firma' ), '<label><input type="checkbox" name="tn[stretch]" value="1"' . checked( ! empty( $d['stretch'] ), true, false ) . ' /> ' . esc_html__( 'Stretch to the full window width, even inside a boxed page column', 'terra-firma' ) . '</label>' ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo self::row( __( 'Animation', 'terra-firma' ), '<label><input type="checkbox" name="tn[animate]" value="1"' . checked( ! empty( $d['animate'] ), true, false ) . ' /> ' . esc_html__( 'Slide each line of text up into place as the page opens', 'terra-firma' ) . '</label>', __( 'Skipped for visitors who ask their device to reduce motion.', 'terra-firma' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '</div>';

		// Layers.
		echo '<div class="tfh-sec"><h3>' . esc_html__( 'Text and buttons', 'terra-firma' ) . '</h3>';
		echo '<p class="description">' . esc_html__( 'Each item is placed in the hero for every screen size. Sizes are set for that screen and shrink automatically as the hero gets smaller. Items lower in the list sit on top; the arrows change the order.', 'terra-firma' ) . '</p>';
		echo '<div class="tfh-layers">';
		foreach ( $d['layers'] as $n => $l ) {
			self::layer_card( $n, $l, $n );
		}
		echo '</div>';
		echo '<p class="tfh-add"><button type="button" class="button" data-add="text">+ ' . esc_html__( 'Text', 'terra-firma' ) . '</button> <button type="button" class="button" data-add="button">+ ' . esc_html__( 'Button', 'terra-firma' ) . '</button> <button type="button" class="button" data-add="shape">+ ' . esc_html__( 'Shape', 'terra-firma' ) . '</button></p>';
		foreach ( array( 'text', 'button', 'shape' ) as $t ) {
			echo '<template class="tfh-tpl" data-type="' . esc_attr( $t ) . '">';
			self::layer_card( '__i__', self::new_layer( $t ), -1 );
			echo '</template>';
		}
		echo '</div>';

		// Advanced.
		echo '<details class="tfh-sec tfh-adv"><summary>' . esc_html__( 'Advanced: the full layout as JSON', 'terra-firma' ) . '</summary>';
		echo '<p class="description">' . esc_html__( 'Every setting, including line heights, letter spacing, fade-in timing, design sizes and breakpoints. Lists hold one value per screen size (desktop, notebook, tablet, phone); a shorter list repeats its last value. If you change anything here, it replaces everything above when you save.', 'terra-firma' ) . '</p>';
		$json = wp_json_encode( $d, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		echo '<textarea name="tn_json" rows="18" class="large-text code" spellcheck="false">' . esc_textarea( $json ) . '</textarea>';
		echo '<input type="hidden" name="tn_json_hash" value="' . esc_attr( md5( $json ) ) . '" /></details>';
	}

	/** A sensible new item of each kind. */
	public static function new_layer( $type ) {
		$l = TF_Hero::layer_defaults();
		$l['type'] = $type;
		if ( 'text' === $type ) {
			$l['html'] = __( 'Your headline', 'terra-firma' );
			$l['tag']  = 'h2';
			$l['size'] = array( 64, 56, 48, 34 );
			$l['lh']   = array( 72, 64, 56, 40 );
			$l['weight'] = 700;
			$l['w']    = array( 900, 860, 640, 300 );
			$l['yo']   = array( -40 );
		} elseif ( 'button' === $type ) {
			$l['html'] = __( 'Find out more', 'terra-firma' );
			$l['yo']   = array( 80 );
		} else {
			$l['bg']   = 'rgba(0,0,0,0.35)';
			$l['w']    = array( 600, 560, 520, 300 );
			$l['h']    = array( 220, 220, 220, 180 );
			$l['radius'] = '8px';
		}
		return $l;
	}

	private static function layer_card( $n, array $l, $orig ) {
		$base  = 'tn[layers][' . $n . ']';
		$type  = in_array( $l['type'], array( 'text', 'button', 'shape' ), true ) ? $l['type'] : 'text';
		$names = array( 'text' => __( 'Text', 'terra-firma' ), 'button' => __( 'Button', 'terra-firma' ), 'shape' => __( 'Shape', 'terra-firma' ) );
		$sum   = 'shape' === $type ? (string) $l['bg'] : wp_strip_all_tags( str_replace( '<br>', ' ', (string) $l['html'] ) );
		$b     = array_merge( array( 'bg' => '#d58f76', 'bg_hover' => '#bb725e', 'color' => '#ffffff', 'color_hover' => '#ffffff' ), (array) $l['button'] );
		$hide  = array_map( 'intval', (array) $l['hide'] );
		$xs    = array( 'l' => __( 'From left', 'terra-firma' ), 'c' => __( 'Centre', 'terra-firma' ), 'r' => __( 'From right', 'terra-firma' ) );
		$ys    = array( 't' => __( 'From top', 'terra-firma' ), 'm' => __( 'Middle', 'terra-firma' ), 'b' => __( 'From bottom', 'terra-firma' ) );
		?>
		<div class="tfh-layer" data-type="<?php echo esc_attr( $type ); ?>">
			<input type="hidden" name="<?php echo esc_attr( $base ); ?>[orig]" value="<?php echo esc_attr( (string) $orig ); ?>" />
			<input type="hidden" name="<?php echo esc_attr( $base ); ?>[type]" value="<?php echo esc_attr( $type ); ?>" />
			<div class="tfh-layer-head">
				<span class="tfh-badge"><?php echo esc_html( $names[ $type ] ); ?></span>
				<span class="tfh-sum"><?php echo esc_html( wp_html_excerpt( $sum, 60, '…' ) ); ?></span>
				<button type="button" class="button-link tfh-toggle" aria-expanded="false"><?php esc_html_e( 'Edit', 'terra-firma' ); ?></button>
				<button type="button" class="button-link tfh-up" aria-label="<?php esc_attr_e( 'Move up (further back)', 'terra-firma' ); ?>">&uarr;</button>
				<button type="button" class="button-link tfh-down" aria-label="<?php esc_attr_e( 'Move down (further forward)', 'terra-firma' ); ?>">&darr;</button>
				<button type="button" class="button-link tfh-del" aria-label="<?php esc_attr_e( 'Remove', 'terra-firma' ); ?>">&times;</button>
			</div>
			<div class="tfh-layer-body" hidden>
				<?php if ( 'shape' !== $type ) : ?>
					<?php echo self::row( 'button' === $type ? __( 'Button text', 'terra-firma' ) : __( 'Text', 'terra-firma' ), '<textarea name="' . esc_attr( $base ) . '[html]" rows="2" class="large-text tfh-html">' . esc_textarea( preg_replace( '#<br\s*/?>\s*#i', "\n", (string) $l['html'] ) ) . '</textarea>', __( 'Press Enter for a new line. Bold and italic tags work.', 'terra-firma' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<?php echo self::row( __( 'Link', 'terra-firma' ), self::input( $base . '[link]', $l['link'], 'class="large-text" placeholder="https://…"' ) . ' <label><input type="checkbox" name="' . esc_attr( $base ) . '[target]" value="_blank"' . checked( '_blank', $l['target'], false ) . ' /> ' . esc_html__( 'Open in a new tab', 'terra-firma' ) . '</label>' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<?php endif; ?>
				<?php if ( 'text' === $type ) : ?>
					<?php echo self::row( __( 'Kind of text', 'terra-firma' ), self::select( $base . '[tag]', $l['tag'], array( 'h1' => __( 'Main page title (h1)', 'terra-firma' ), 'h2' => __( 'Heading (h2)', 'terra-firma' ), 'h3' => __( 'Small heading (h3)', 'terra-firma' ), 'p' => __( 'Paragraph', 'terra-firma' ), 'div' => __( 'Plain text', 'terra-firma' ) ) ), __( 'Use “Main page title” only if the page doesn’t already have one; search engines expect one per page.', 'terra-firma' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<?php endif; ?>
				<?php if ( 'button' === $type ) : ?>
					<?php echo self::row( __( 'Look', 'terra-firma' ), self::input( $base . '[class]', $l['class'], 'class="regular-text tfh-btnclass" placeholder="' . esc_attr__( 'Your theme’s button classes, e.g. button', 'terra-firma' ) . '"' ), __( 'With your theme’s button classes the button looks and hovers exactly like the rest of the site. Leave empty to set its colours here.', 'terra-firma' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<?php echo self::row( __( 'Colours', 'terra-firma' ), '<span class="tfh-inline tfh-btncolors"><span>' . esc_html__( 'Button', 'terra-firma' ) . ' ' . self::color( $base . '[button][bg]', $b['bg'] ) . '</span><span>' . esc_html__( 'Hover', 'terra-firma' ) . ' ' . self::color( $base . '[button][bg_hover]', $b['bg_hover'] ) . '</span><span>' . esc_html__( 'Text', 'terra-firma' ) . ' ' . self::color( $base . '[button][color]', $b['color'] ) . '</span><span>' . esc_html__( 'Text on hover', 'terra-firma' ) . ' ' . self::color( $base . '[button][color_hover]', $b['color_hover'] ) . '</span></span>', '', '', 'tfh-own' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<?php endif; ?>
				<?php if ( 'shape' === $type ) : ?>
					<?php echo self::row( __( 'Colour', 'terra-firma' ), self::input( $base . '[bg]', $l['bg'], 'class="regular-text code" placeholder="rgba(0,0,0,0.35)"' ), __( 'Any CSS colour or gradient. A shape sits behind text to make it stand out.', 'terra-firma' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<?php echo self::row( __( 'Corners and opacity', 'terra-firma' ), '<span class="tfh-inline">' . self::input( $base . '[radius]', $l['radius'], 'class="small-text" placeholder="8px"' ) . ' ' . self::range( $base . '[opacity]', $l['opacity'] ) . '</span>' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<?php else : ?>
					<?php echo self::row( __( 'Font', 'terra-firma' ), '<span class="tfh-inline">' . self::input( $base . '[font]', $l['font'], 'class="regular-text" placeholder="' . esc_attr__( 'The theme’s font', 'terra-firma' ) . '"' ) . ' ' . self::select( $base . '[weight]', (string) $l['weight'], array( '' => __( 'Normal weight', 'terra-firma' ), '300' => __( 'Light', 'terra-firma' ), '400' => __( 'Regular', 'terra-firma' ), '500' => __( 'Medium', 'terra-firma' ), '600' => __( 'Semibold', 'terra-firma' ), '700' => __( 'Bold', 'terra-firma' ), '800' => __( 'Extra bold', 'terra-firma' ) ) ) . ' ' . self::color( $base . '[color]', $l['color'] ) . '</span>', __( 'Name a font your site already loads, such as one from your theme. Empty uses the theme’s.', 'terra-firma' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<?php endif; ?>
				<div class="tfh-sizes">
					<table>
						<thead><tr><th></th>
							<?php foreach ( self::sizes() as $label ) : ?>
								<th scope="col"><?php echo esc_html( $label ); ?></th>
							<?php endforeach; ?>
						</tr></thead>
						<tbody>
							<?php if ( 'text' === $type ) : ?>
								<tr class="tfh-row-size"><th scope="row"><?php esc_html_e( 'Text size (px)', 'terra-firma' ); ?></th>
									<?php for ( $i = 0; $i < 4; $i++ ) : ?>
										<td><input type="number" min="4" max="400" name="<?php echo esc_attr( $base ); ?>[size][<?php echo (int) $i; ?>]" value="<?php echo esc_attr( (string) self::lv( $l['size'], $i ) ); ?>" aria-label="<?php echo esc_attr( self::sizes()[ $i ] . ' ' . __( 'text size', 'terra-firma' ) ); ?>" /></td>
									<?php endfor; ?>
								</tr>
							<?php endif; ?>
							<tr><th scope="row"><?php esc_html_e( 'Across', 'terra-firma' ); ?></th>
								<?php for ( $i = 0; $i < 4; $i++ ) : ?>
									<td><?php echo self::select( $base . '[x][' . $i . ']', self::lv( $l['x'], $i ), $xs, 'aria-label="' . esc_attr( self::sizes()[ $i ] . ' ' . __( 'across from', 'terra-firma' ) ) . '"' ); // phpcs:ignore WordPress.Security.EscapeOutput ?><input type="number" name="<?php echo esc_attr( $base ); ?>[xo][<?php echo (int) $i; ?>]" value="<?php echo esc_attr( (string) self::lv( $l['xo'], $i ) ); ?>" aria-label="<?php echo esc_attr( self::sizes()[ $i ] . ' ' . __( 'across, px', 'terra-firma' ) ); ?>" /></td>
								<?php endfor; ?>
							</tr>
							<tr><th scope="row"><?php esc_html_e( 'Down', 'terra-firma' ); ?></th>
								<?php for ( $i = 0; $i < 4; $i++ ) : ?>
									<td><?php echo self::select( $base . '[y][' . $i . ']', self::lv( $l['y'], $i ), $ys, 'aria-label="' . esc_attr( self::sizes()[ $i ] . ' ' . __( 'down from', 'terra-firma' ) ) . '"' ); // phpcs:ignore WordPress.Security.EscapeOutput ?><input type="number" name="<?php echo esc_attr( $base ); ?>[yo][<?php echo (int) $i; ?>]" value="<?php echo esc_attr( (string) self::lv( $l['yo'], $i ) ); ?>" aria-label="<?php echo esc_attr( self::sizes()[ $i ] . ' ' . __( 'down, px', 'terra-firma' ) ); ?>" /></td>
								<?php endfor; ?>
							</tr>
							<tr><th scope="row"><?php esc_html_e( 'Width (px)', 'terra-firma' ); ?></th>
								<?php for ( $i = 0; $i < 4; $i++ ) : ?>
									<?php $w = self::lv( $l['w'], $i ); ?>
									<td><input type="text" inputmode="numeric" name="<?php echo esc_attr( $base ); ?>[w][<?php echo (int) $i; ?>]" value="<?php echo esc_attr( is_numeric( $w ) ? (string) round( (float) $w ) : '' ); ?>" placeholder="<?php esc_attr_e( 'auto', 'terra-firma' ); ?>" aria-label="<?php echo esc_attr( self::sizes()[ $i ] . ' ' . __( 'width', 'terra-firma' ) ); ?>" /></td>
								<?php endfor; ?>
							</tr>
							<?php if ( 'shape' === $type ) : ?>
								<tr><th scope="row"><?php esc_html_e( 'Height (px)', 'terra-firma' ); ?></th>
									<?php for ( $i = 0; $i < 4; $i++ ) : ?>
										<?php $h = self::lv( $l['h'], $i ); ?>
										<td><input type="text" inputmode="numeric" name="<?php echo esc_attr( $base ); ?>[h][<?php echo (int) $i; ?>]" value="<?php echo esc_attr( is_numeric( $h ) ? (string) round( (float) $h ) : '' ); ?>" placeholder="<?php esc_attr_e( 'auto', 'terra-firma' ); ?>" aria-label="<?php echo esc_attr( self::sizes()[ $i ] . ' ' . __( 'height', 'terra-firma' ) ); ?>" /></td>
									<?php endfor; ?>
								</tr>
							<?php endif; ?>
							<tr><th scope="row"><?php esc_html_e( 'Show', 'terra-firma' ); ?></th>
								<?php for ( $i = 0; $i < 4; $i++ ) : ?>
									<td><input type="checkbox" name="<?php echo esc_attr( $base ); ?>[show][<?php echo (int) $i; ?>]" value="1"<?php checked( ! in_array( $i, $hide, true ) ); ?> aria-label="<?php echo esc_attr( sprintf( /* translators: %s: screen size */ __( 'Show on %s', 'terra-firma' ), self::sizes()[ $i ] ) ); ?>" /></td>
								<?php endfor; ?>
							</tr>
						</tbody>
					</table>
					<p class="description"><?php esc_html_e( '“Centre” and “Middle” count from the centre of the hero; negative numbers go left or up. Empty width means as wide as the text.', 'terra-firma' ); ?></p>
				</div>
			</div>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Saving                                                              */
	/* ------------------------------------------------------------------ */

	/** Accept a pasted Vimeo or YouTube link as well as a bare id. */
	public static function parse_video( $type, $val ) {
		$val = trim( (string) $val );
		if ( preg_match( '~vimeo\.com/(?:video/|channels/[\w-]+/|.*?/)?(\d{6,})~i', $val, $m ) ) {
			return array( 'vimeo', $m[1] );
		}
		if ( preg_match( '~(?:youtu\.be/|youtube(?:-nocookie)?\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/))([\w-]{11})~i', $val, $m ) ) {
			return array( 'youtube', $m[1] );
		}
		if ( '' !== $val && preg_match( '~^https?://.+\.(mp4|webm|mov)(\?.*)?$~i', $val ) ) {
			return array( 'file', $val );
		}
		return array( $type, $val );
	}

	private static function num_list( $vals, $allow_auto = false ) {
		$out = array();
		for ( $i = 0; $i < 4; $i++ ) {
			$v = isset( $vals[ $i ] ) ? trim( (string) $vals[ $i ] ) : '';
			if ( '' === $v || ! is_numeric( $v ) ) {
				$out[] = $allow_auto ? 'auto' : ( $out ? end( $out ) : 0 );
			} else {
				$out[] = round( (float) $v, 2 );
			}
		}
		return $out;
	}

	public static function save( $id, $post ) {
		if ( ! isset( $_POST['tn_hero_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tn_hero_nonce'] ) ), 'tn_hero_save' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $id ) ) {
			return;
		}
		$d = TF_Hero::get( $id );

		// The JSON wins when it was changed.
		$json = isset( $_POST['tn_json'] ) ? wp_unslash( $_POST['tn_json'] ) : ''; // phpcs:ignore -- decoded and normalised below.
		$json = str_replace( array( "\r\n", "\r" ), "\n", (string) $json ); // Browsers send textareas back with CRLF line ends.
		$hash = isset( $_POST['tn_json_hash'] ) ? sanitize_text_field( wp_unslash( $_POST['tn_json_hash'] ) ) : '';
		$bad  = false;
		if ( '' !== $json && md5( $json ) !== $hash ) {
			$j = json_decode( $json, true );
			if ( is_array( $j ) ) {
				self::finish( $id, TF_Hero::normalize( $j ), false );
				return;
			}
			$bad = true;
		}

		$p   = isset( $_POST['tn'] ) && is_array( $_POST['tn'] ) ? wp_unslash( $_POST['tn'] ) : array(); // phpcs:ignore -- each value sanitised below.
		$txt = function ( $k ) use ( $p ) {
			return isset( $p[ $k ] ) && ! is_array( $p[ $k ] ) ? sanitize_text_field( $p[ $k ] ) : '';
		};
		if ( isset( $p['video_type'] ) ) {
			list( $vt, $vid ) = self::parse_video( $txt( 'video_type' ), $txt( 'video_id' ) );
			$vt = in_array( $vt, array( 'vimeo', 'youtube', 'file' ), true ) ? $vt : '';
			$d['bg']['video'] = array(
				'type'   => '' === $vid ? '' : $vt,
				'id'     => 'file' === $vt ? '' : preg_replace( '/[^\w-]/', '', $vid ),
				'url'    => 'file' === $vt ? esc_url_raw( $vid ) : '',
				'mobile' => ! empty( $p['video_mobile'] ),
			);
			$poster = esc_url_raw( $txt( 'poster' ) );
			if ( $poster !== $d['bg']['poster'] ) {
				$d['bg']['poster']    = $poster;
				$d['bg']['srcset']    = '';
				$d['bg']['poster_id'] = $poster ? (int) attachment_url_to_postid( $poster ) : 0;
			}
			$d['bg']['color']        = sanitize_hex_color( $txt( 'bg_color' ) ) ? sanitize_hex_color( $txt( 'bg_color' ) ) : '#222222';
			$d['pattern']['type']    = $txt( 'pattern' );
			$d['pattern']['color']   = sanitize_hex_color( $txt( 'pattern_color' ) ) ? sanitize_hex_color( $txt( 'pattern_color' ) ) : '#000000';
			$d['pattern']['opacity'] = max( 0, min( 1, (float) $txt( 'pattern_opacity' ) ) );
			$d['overlay']['color']   = (string) sanitize_hex_color( $txt( 'overlay_color' ) );
			$d['overlay']['opacity'] = max( 0, min( 1, (float) $txt( 'overlay_opacity' ) ) );
			$d['height']['mode']     = in_array( $txt( 'height_mode' ), array( 'fullscreen', 'auto', 'fixed' ), true ) ? $txt( 'height_mode' ) : 'fullscreen';
			if ( 'fixed' === $d['height']['mode'] && (int) $txt( 'fixed' ) > 0 ) {
				$d['height']['fixed'] = array( min( 3000, (int) $txt( 'fixed' ) ) );
			}
			$d['height']['offset']   = $txt( 'offset' );
			$d['animate']            = ! empty( $p['animate'] );
			$d['stretch']            = ! empty( $p['stretch'] );
			$d['filter']             = isset( TF_Hero::filters()[ $txt( 'filter' ) ] ) ? $txt( 'filter' ) : '';

			// Text, buttons and shapes, in the order shown.
			$old    = $d['layers'];
			$layers = array();
			foreach ( (array) ( $p['layers'] ?? array() ) as $lp ) {
				if ( ! is_array( $lp ) ) {
					continue;
				}
				$type = in_array( $lp['type'] ?? '', array( 'text', 'button', 'shape' ), true ) ? $lp['type'] : 'text';
				$orig = isset( $lp['orig'] ) ? (int) $lp['orig'] : -1;
				$l    = $orig >= 0 && isset( $old[ $orig ] ) ? $old[ $orig ] : self::new_layer( $type );
				$l['type'] = $type;
				if ( 'shape' !== $type ) {
					$l['html']   = TF_Hero::kses( nl2br( str_replace( array( "\r\n", "\r" ), "\n", preg_replace( '#<br\s*/?>\s*\n?#i', "\n", (string) ( $lp['html'] ?? '' ) ) ), false ) );
					$l['link']   = esc_url_raw( (string) ( $lp['link'] ?? '' ) );
					$l['target'] = ! empty( $lp['target'] ) ? '_blank' : '';
					$l['font']   = sanitize_text_field( (string) ( $lp['font'] ?? '' ) );
					$l['weight'] = preg_replace( '/\D/', '', (string) ( $lp['weight'] ?? '' ) );
					$l['color']  = sanitize_hex_color( (string) ( $lp['color'] ?? '' ) ) ? sanitize_hex_color( (string) $lp['color'] ) : '#ffffff';
				}
				if ( 'text' === $type && isset( $lp['tag'] ) ) {
					$l['tag'] = in_array( $lp['tag'], array( 'div', 'p', 'h1', 'h2', 'h3' ), true ) ? $lp['tag'] : 'div';
				}
				if ( 'button' === $type ) {
					$l['class'] = trim( preg_replace( '/[^\w\s-]/', '', (string) ( $lp['class'] ?? '' ) ) );
					$bp         = (array) ( $lp['button'] ?? array() );
					foreach ( array( 'bg', 'bg_hover', 'color', 'color_hover' ) as $bk ) {
						if ( isset( $bp[ $bk ] ) && sanitize_hex_color( (string) $bp[ $bk ] ) ) {
							$l['button'][ $bk ] = sanitize_hex_color( (string) $bp[ $bk ] );
						}
					}
				}
				if ( 'shape' === $type ) {
					$l['bg']      = trim( preg_replace( '/[;{}<>]/', '', sanitize_text_field( (string) ( $lp['bg'] ?? '' ) ) ) );
					$l['radius']  = trim( preg_replace( '/[^\w\s.%-]/', '', (string) ( $lp['radius'] ?? '' ) ) );
					$l['opacity'] = max( 0, min( 1, (float) ( $lp['opacity'] ?? 1 ) ) );
					$l['h']       = self::num_list( (array) ( $lp['h'] ?? array() ), true );
				}
				if ( isset( $lp['size'] ) ) {
					$new_size = self::num_list( (array) $lp['size'] );
					$old_size = array();
					$old_lh   = array();
					for ( $i = 0; $i < 4; $i++ ) {
						$old_size[ $i ] = (float) self::lv( $l['size'], $i );
						$old_lh[ $i ]   = self::lv( $l['lh'], $i );
					}
					// A changed text size gets a matching line height; untouched sizes keep theirs.
					for ( $i = 0; $i < 4; $i++ ) {
						if ( abs( $new_size[ $i ] - $old_size[ $i ] ) > 0.01 ) {
							$old_lh[ $i ] = round( $new_size[ $i ] * 1.2 );
						}
					}
					$l['size'] = $new_size;
					$l['lh']   = $old_lh;
				}
				$l['x']  = array();
				$l['y']  = array();
				for ( $i = 0; $i < 4; $i++ ) {
					$l['x'][] = in_array( $lp['x'][ $i ] ?? '', array( 'l', 'c', 'r' ), true ) ? $lp['x'][ $i ] : 'c';
					$l['y'][] = in_array( $lp['y'][ $i ] ?? '', array( 't', 'm', 'b' ), true ) ? $lp['y'][ $i ] : 'm';
				}
				$l['xo'] = self::num_list( (array) ( $lp['xo'] ?? array() ) );
				$l['yo'] = self::num_list( (array) ( $lp['yo'] ?? array() ) );
				$l['w']  = self::num_list( (array) ( $lp['w'] ?? array() ), true );
				$show    = (array) ( $lp['show'] ?? array() );
				$l['hide'] = array();
				for ( $i = 0; $i < 4; $i++ ) {
					if ( empty( $show[ $i ] ) ) {
						$l['hide'][] = $i;
					}
				}
				$layers[] = $l;
			}
			$d['layers'] = $layers;
		}
		self::finish( $id, TF_Hero::normalize( $d ), $bad );
	}

	private static function finish( $id, array $d, $bad ) {
		TF_Hero::localize_poster( $id, $d ); // Pictures from other sites are copied here (with WebP sizes).
		update_post_meta( $id, TF_Hero::META, wp_slash( wp_json_encode( $d ) ) );
		if ( $bad ) {
			add_filter(
				'redirect_post_location',
				function ( $loc ) {
					return add_query_arg( 'tn_json_error', 1, $loc );
				}
			);
		}
	}
}

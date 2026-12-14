<?php
/**
 * Page passwords: lock part of a page behind a simple shared password.
 *
 * The top sections (hero) and, optionally, the last section (closing call to
 * action, footer) stay public. Everything in between is removed on the server
 * and replaced by a blurred placeholder with a password box, so the protected
 * text never reaches the browser until the right password is entered.
 *
 * Each page gets its own password in the "Page password" box on its edit
 * screen. Passwords are stored hashed; changing one signs everyone out of
 * that page.
 */

defined( 'ABSPATH' ) || exit;

class TF_Mod_Page_Passwords extends TF_Module {

	public $id       = 'page_passwords';
	public $category = 'security';
	public $also     = array( 'content' );

	const META   = '_tf_page_password';
	const COOKIE = 'wp-postpass_tf_'; // "wp-postpass" makes page caches (Terra Firma's and most others) skip cached copies.
	const ANCHOR = 'tf-pp';
	const FIELD  = 'tf_pp_password';

	private $error = '';

	public function title() {
		return __( 'Page Passwords', 'terra-firma' );
	}

	public function description() {
		return __( 'Lock part of a page with a simple shared password, for example a resources page for partners. The header, the top section and the footer stay visible; the rest is blurred out with a password box and is not sent to the browser until the password is entered. Set it in the “Page password” box when editing a page.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array(
				'key'         => 'post_types',
				'type'        => 'multicheck',
				'label'       => __( 'Show the “Page password” box on', 'terra-firma' ),
				'options'     => $this->post_type_options(),
				'default'     => array( 'page' ),
			),
			array(
				'key'         => 'keep_last',
				'type'        => 'checkbox',
				'label'       => __( 'Keep the last section public', 'terra-firma' ),
				'description' => __( 'The closing call to action or footer section of an Elementor page stays visible below the password box.', 'terra-firma' ),
				'default'     => 1,
			),
			array(
				'key'         => 'days',
				'type'        => 'number',
				'label'       => __( 'Remember visitors for (days)', 'terra-firma' ),
				'default'     => 30,
				'min'         => 1,
				'max'         => 365,
			),
			array(
				'key'         => 'tries',
				'type'        => 'number',
				'label'       => __( 'Wrong passwords allowed per 15 minutes', 'terra-firma' ),
				'default'     => 8,
				'min'         => 3,
				'max'         => 50,
			),
			array(
				'key'         => 'accent',
				'type'        => 'color',
				'label'       => __( 'Button and icon colour', 'terra-firma' ),
				'default'     => '#2f4b3c',
			),
			array(
				'key'         => 'help',
				'type'        => 'text',
				'label'       => __( 'Help line under the box', 'terra-firma' ),
				'placeholder' => __( 'Need the password? Call us.', 'terra-firma' ),
				'default'     => '',
			),
			array(
				'key'         => 'help_url',
				'type'        => 'text',
				'label'       => __( 'Help link', 'terra-firma' ),
				'description' => __( 'Optional: makes the help line a link. A web address, or tel:+15550100 / mailto:you@example.com.', 'terra-firma' ),
				'placeholder' => 'tel:+15550100',
				'default'     => '',
			),
		);
	}

	public function init() {
		add_action( 'add_meta_boxes', array( $this, 'box' ) );
		add_action( 'save_post', array( $this, 'save' ), 10, 2 );
		add_filter( 'display_post_states', array( $this, 'state' ), 10, 2 );
		add_action( 'admin_post_tf_pp_import', array( $this, 'import' ) );

		add_action( 'template_redirect', array( $this, 'handle' ), 1 );
		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ), 30 );
		add_filter( 'elementor/frontend/the_content', array( $this, 'filter' ), 99 );
		add_filter( 'the_content', array( $this, 'filter' ), 99 );
		add_filter( 'get_the_excerpt', array( $this, 'excerpt' ), 99, 2 );
		add_filter( 'the_content_feed', array( $this, 'feed' ), 99 );
		add_filter( 'the_excerpt_rss', array( $this, 'feed' ), 99 );
		foreach ( $this->types() as $type ) {
			add_filter( 'rest_prepare_' . $type, array( $this, 'rest' ), 99, 2 );
		}
	}

	private function types() {
		return array_values( array_filter( (array) $this->get( 'post_types', array( 'page' ) ) ) );
	}

	/* ---------- Per-page settings ---------- */

	private function conf( $post_id ) {
		$c = get_post_meta( (int) $post_id, self::META, true );
		return wp_parse_args(
			is_array( $c ) ? $c : array(),
			array(
				'hash'  => '',
				'ver'   => 1,
				'keep'  => 1,
				'title' => __( 'This section is password protected', 'terra-firma' ),
				'text'  => __( 'Enter the password to see the rest of this page.', 'terra-firma' ),
			)
		);
	}

	public function box( $post_type ) {
		if ( in_array( $post_type, $this->types(), true ) ) {
			add_meta_box( 'tf_page_password', __( 'Page password', 'terra-firma' ), array( $this, 'render_box' ), $post_type, 'side', 'default' );
		}
	}

	public function render_box( $post ) {
		$c = $this->conf( $post->ID );
		wp_nonce_field( 'tf_pp_save', 'tf_pp_nonce' );
		echo '<p style="margin-top:0">';
		echo $c['hash']
			? '<strong>' . esc_html__( 'A password is set.', 'terra-firma' ) . '</strong> ' . esc_html__( 'Type a new one to change it; everyone will need the new password.', 'terra-firma' )
			: esc_html__( 'No password: the whole page is public. Choose one to lock the middle of the page.', 'terra-firma' );
		echo '</p>';
		echo '<p><label for="tf-pp-pw"><strong>' . esc_html__( 'Password', 'terra-firma' ) . '</strong></label><br />';
		echo '<input type="text" class="widefat" id="tf-pp-pw" name="tf_pp[password]" value="" autocomplete="new-password" placeholder="' . esc_attr( $c['hash'] ? __( 'Leave empty to keep it', 'terra-firma' ) : __( 'Choose a password', 'terra-firma' ) ) . '" /></p>';
		if ( $c['hash'] ) {
			echo '<p><label><input type="checkbox" name="tf_pp[remove]" value="1" /> ' . esc_html__( 'Remove the password (make the page public)', 'terra-firma' ) . '</label></p>';
		}
		echo '<p><label for="tf-pp-keep"><strong>' . esc_html__( 'Public sections at the top', 'terra-firma' ) . '</strong></label><br />';
		echo '<input type="number" min="0" max="6" id="tf-pp-keep" name="tf_pp[keep]" value="' . esc_attr( (int) $c['keep'] ) . '" style="width:70px" /><br />';
		echo '<span class="description">' . esc_html__( 'Sections (or blocks, on pages without Elementor) that stay visible above the password box.', 'terra-firma' ) . '</span></p>';
		echo '<p><label for="tf-pp-title"><strong>' . esc_html__( 'Box heading', 'terra-firma' ) . '</strong></label><br />';
		echo '<input type="text" class="widefat" id="tf-pp-title" name="tf_pp[title]" value="' . esc_attr( $c['title'] ) . '" /></p>';
		echo '<p><label for="tf-pp-text"><strong>' . esc_html__( 'Box text', 'terra-firma' ) . '</strong></label><br />';
		echo '<textarea class="widefat" rows="2" id="tf-pp-text" name="tf_pp[text]">' . esc_textarea( $c['text'] ) . '</textarea></p>';
		if ( $c['hash'] ) {
			$view = add_query_arg( 'tf-pp-visitor', '1', get_permalink( $post ) );
			echo '<p><a href="' . esc_url( $view ) . '" target="_blank" rel="noopener">' . esc_html__( 'See what visitors see', 'terra-firma' ) . '</a></p>';
		}
		echo '<p class="description">' . esc_html__( 'A convenience lock, not secure storage: don’t put confidential or personal information here. Files linked from the page (PDFs) can still be opened by anyone with the direct link. You are signed in, so open the page in a private window to see what visitors see.', 'terra-firma' ) . '</p>';
	}

	public function save( $post_id, $post ) {
		if ( ! isset( $_POST['tf_pp_nonce'], $_POST['tf_pp'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['tf_pp_nonce'] ) ), 'tf_pp_save' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$in  = (array) wp_unslash( $_POST['tf_pp'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each value sanitized below.
		$old = $this->conf( $post_id );
		$new = array(
			'hash'  => $old['hash'],
			'ver'   => (int) $old['ver'],
			'keep'  => isset( $in['keep'] ) ? max( 0, min( 6, absint( $in['keep'] ) ) ) : (int) $old['keep'],
			'title' => isset( $in['title'] ) ? sanitize_text_field( $in['title'] ) : $old['title'],
			'text'  => isset( $in['text'] ) ? sanitize_textarea_field( $in['text'] ) : $old['text'],
		);
		$pw = isset( $in['password'] ) ? trim( (string) $in['password'] ) : '';
		if ( ! empty( $in['remove'] ) ) {
			$new['hash'] = '';
			$new['ver']++;
		} elseif ( '' !== $pw ) {
			$new['hash'] = wp_hash_password( $pw );
			$new['ver']++; // Everyone who unlocked with the old password has to enter the new one.
		}
		if ( '' === $new['hash'] && '' === $old['hash'] && empty( $in['remove'] ) ) {
			delete_post_meta( $post_id, self::META ); // Nothing to keep yet.
			return;
		}
		update_post_meta( $post_id, self::META, $new );
	}

	public function state( $states, $post ) {
		$c = $this->conf( $post->ID );
		if ( $c['hash'] ) {
			$states['tf_page_password'] = __( 'Password', 'terra-firma' );
		}
		return $states;
	}

	/** Protected pages, for the settings card. */
	private function protected_posts() {
		return get_posts(
			array(
				'post_type'      => $this->types() ? $this->types() : 'page',
				'post_status'    => 'any',
				'posts_per_page' => 50,
				'meta_key'       => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery
				'fields'         => 'ids',
			)
		);
	}

	public function card_extra() {
		$ids = array_filter( $this->protected_posts(), function ( $id ) {
			$c = $this->conf( $id );
			return '' !== $c['hash'];
		} );
		echo '<div class="tf-status"><strong>' . esc_html__( 'Pages with a password', 'terra-firma' ) . '</strong><br />';
		if ( ! $ids ) {
			echo esc_html__( 'None yet. Edit a page and use the “Page password” box.', 'terra-firma' );
		}
		foreach ( $ids as $id ) {
			echo '<a href="' . esc_url( (string) get_edit_post_link( $id ) ) . '">' . esc_html( get_the_title( $id ) ) . '</a><br />';
		}
		echo '</div>';

		// One-click move from the Delta Medical Menu plugin's single-page password.
		$dmm = get_option( 'dmm_gate' );
		if ( is_array( $dmm ) && ! empty( $dmm['hash'] ) && ! empty( $dmm['page'] ) && ! get_post_meta( (int) $dmm['page'], self::META, true ) ) {
			$url = wp_nonce_url( admin_url( 'admin-post.php?action=tf_pp_import' ), 'tf_pp_import' );
			echo '<p>' . esc_html( sprintf( /* translators: %s: page title */ __( 'Found a page password from Delta Medical Menu on “%s”.', 'terra-firma' ), get_the_title( (int) $dmm['page'] ) ) ) . ' <a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Copy it here', 'terra-firma' ) . '</a></p>';
			echo '<p class="description">' . esc_html__( 'The same password keeps working. Afterwards, turn off “Page password” in Delta Medical Menu so the page isn’t locked twice.', 'terra-firma' ) . '</p>';
		}
	}

	public function import() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'tf_pp_import' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'terra-firma' ) );
		}
		$dmm = get_option( 'dmm_gate' );
		if ( is_array( $dmm ) && ! empty( $dmm['hash'] ) && ! empty( $dmm['page'] ) ) {
			update_post_meta(
				(int) $dmm['page'],
				self::META,
				array(
					'hash'  => (string) $dmm['hash'],
					'ver'   => 1,
					'keep'  => isset( $dmm['keep'] ) ? max( 0, min( 6, (int) $dmm['keep'] ) ) : 1,
					'title' => isset( $dmm['title'] ) ? sanitize_text_field( $dmm['title'] ) : '',
					'text'  => isset( $dmm['text'] ) ? sanitize_textarea_field( $dmm['text'] ) : '',
				)
			);
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	/* ---------- Access ---------- */

	private function token( $post_id ) {
		$c = $this->conf( $post_id );
		return hash_hmac( 'sha256', (int) $post_id . '|' . (int) $c['ver'], wp_salt( 'auth' ) . $c['hash'] );
	}

	/** An editor previewing the page as a visitor (?tf-pp-visitor=1) gets the visitor's view. */
	private function as_visitor( $post_id ) {
		return isset( $_GET['tf-pp-visitor'] ) && current_user_can( 'edit_post', $post_id ); // phpcs:ignore WordPress.Security.NonceVerification -- read-only view switch.
	}

	private function unlocked( $post_id ) {
		if ( current_user_can( 'edit_post', $post_id ) && ! $this->as_visitor( $post_id ) ) {
			return true;
		}
		if ( isset( $_GET['elementor-preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return current_user_can( 'edit_posts' );
		}
		$name = self::COOKIE . (int) $post_id;
		return isset( $_COOKIE[ $name ] ) && hash_equals( $this->token( $post_id ), (string) wp_unslash( $_COOKIE[ $name ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	}

	/** Is this post protected and still locked for the current visitor? */
	public function locked( $post_id ) {
		$post_id = (int) $post_id;
		if ( ! $post_id || ! in_array( get_post_type( $post_id ), $this->types(), true ) ) {
			return false;
		}
		$c = $this->conf( $post_id );
		return '' !== $c['hash'] && ! $this->unlocked( $post_id );
	}

	private function current_id() {
		return is_singular( $this->types() ) ? (int) get_queried_object_id() : 0;
	}

	private function fail_key( $post_id ) {
		$ip = class_exists( 'TF_Activity' ) ? TF_Activity::ip() : ( isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '' );
		return 'tf_pp_fail_' . md5( $ip . '|' . (int) $post_id );
	}

	/** Password submissions, and no page caching on protected pages. */
	public function handle() {
		$id = $this->current_id();
		if ( ! $id ) {
			return;
		}
		$c = $this->conf( $id );
		if ( '' === $c['hash'] ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();

		if ( 'POST' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '' ) || ! isset( $_POST[ self::FIELD ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput -- logged-out password form.
			return;
		}
		$fails = (int) get_transient( $this->fail_key( $id ) );
		if ( $fails >= max( 3, (int) $this->get( 'tries', 8 ) ) ) {
			$this->error = __( 'Too many tries. Please wait a few minutes and try again.', 'terra-firma' );
			return;
		}
		$pw = trim( (string) wp_unslash( $_POST[ self::FIELD ] ) ); // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput -- compared against a hash, never stored or shown.
		if ( '' !== $pw && wp_check_password( $pw, $c['hash'] ) ) {
			delete_transient( $this->fail_key( $id ) );
			setcookie(
				self::COOKIE . $id,
				$this->token( $id ),
				array(
					'expires'  => time() + max( 1, (int) $this->get( 'days', 30 ) ) * DAY_IN_SECONDS,
					'path'     => COOKIEPATH ? COOKIEPATH : '/',
					'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
			$back = get_permalink( $id );
			if ( $this->as_visitor( $id ) ) {
				$back = add_query_arg( 'tf-pp-visitor', '1', $back );
			}
			wp_safe_redirect( $back . '#' . self::ANCHOR, 303 );
			exit;
		}
		set_transient( $this->fail_key( $id ), $fails + 1, 15 * MINUTE_IN_SECONDS );
		$this->error = __( 'That password isn’t right. Please try again.', 'terra-firma' );
	}

	public function assets() {
		$id = $this->current_id();
		if ( $id && $this->locked( $id ) ) {
			wp_enqueue_style( 'tf-page-passwords', TF_URL . 'assets/page-passwords.css', array(), TF_VERSION );
			$accent = sanitize_hex_color( (string) $this->get( 'accent', '#2f4b3c' ) );
			if ( $accent ) {
				wp_add_inline_style( 'tf-page-passwords', '.tf-pp{--tf-pp-accent:' . $accent . '}' );
			}
		}
	}

	/* ---------- Output ---------- */

	public function filter( $content ) {
		if ( is_admin() || false !== strpos( (string) $content, 'class="tf-pp"' ) ) {
			return $content;
		}
		// Which post is this content from? An Elementor document says so; plain content is the post in the loop.
		$id = 0;
		if ( preg_match( '/data-elementor-id="(\d+)"/', (string) $content, $m ) ) {
			$id = (int) $m[1];
		} elseif ( in_the_loop() ) {
			$id = (int) get_the_ID();
		}
		if ( ! $id || ! $this->locked( $id ) ) {
			return $content;
		}
		// Only show the password box on the page itself; elsewhere (archives, embeds) show nothing.
		if ( $id !== $this->current_id() ) {
			return '';
		}
		return $this->gate( (string) $content, $id );
	}

	/** Keep the top (and last) sections, swap everything in between for the password box. */
	private function gate( $content, $id ) {
		$c   = $this->conf( $id );
		$box = $this->box_html( $id, true );
		if ( ! class_exists( 'DOMDocument' ) ) {
			return $this->box_html( $id );
		}
		$prev = libxml_use_internal_errors( true );
		$dom  = new DOMDocument();
		$dom->loadHTML( '<?xml encoding="utf-8"?><div id="tf-pp-root">' . $content . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		$xp   = new DOMXPath( $dom );
		$wrap = $xp->query( '//div[@id="tf-pp-root"]' )->item( 0 );
		if ( ! $wrap ) {
			return $this->box_html( $id );
		}
		$el   = $xp->query( '//*[@data-elementor-type][@data-elementor-id="' . (int) $id . '"]' )->item( 0 );
		$root = $el ? $el : $wrap;

		$kids = array();
		foreach ( $root->childNodes as $n ) {
			if ( XML_ELEMENT_NODE === $n->nodeType ) {
				$kids[] = $n;
			} elseif ( XML_TEXT_NODE === $n->nodeType && '' !== trim( $n->nodeValue ) ) {
				$kids[] = $n; // Loose text in plain content counts as protected content.
			}
		}
		$keep  = (int) $c['keep'];
		$total = count( $kids );
		$last  = ( $el && $this->get( 'keep_last', 1 ) && $total > $keep + 1 ) ? $total - 1 : $total;
		$after = $last < $total ? $kids[ $last ] : null;
		for ( $i = $keep; $i < $last; $i++ ) {
			$root->removeChild( $kids[ $i ] );
		}
		$frag = $dom->createDocumentFragment();
		if ( ! $frag->appendXML( $box ) ) {
			return $this->box_html( $id );
		}
		if ( $after ) {
			$root->insertBefore( $frag, $after );
		} else {
			$root->appendChild( $frag );
		}
		$out = '';
		foreach ( $wrap->childNodes as $n ) {
			$out .= $dom->saveHTML( $n );
		}
		return $out;
	}

	/** The blurred placeholder and password box. $xml = well-formed, for DOM import. */
	private function box_html( $id, $xml = false ) {
		$c    = $this->conf( $id );
		$uid  = 'tf-pp-' . (int) $id;
		$help = trim( (string) $this->get( 'help', '' ) );
		$url  = trim( (string) $this->get( 'help_url', '' ) );

		$cards = '';
		for ( $i = 0; $i < 6; $i++ ) {
			$cards .= '<span class="tf-pp-fake"><span class="tf-pp-bar is-sm"></span><span class="tf-pp-bar is-lg"></span><span class="tf-pp-bar"></span><span class="tf-pp-bar is-md"></span></span>';
		}
		$h  = '<section class="tf-pp" id="' . esc_attr( self::ANCHOR ) . '" aria-labelledby="' . esc_attr( $uid ) . '-t">';
		$h .= '<div class="tf-pp-decoy" aria-hidden="true"><span class="tf-pp-bar is-head"></span><span class="tf-pp-grid">' . $cards . '</span></div>';
		$h .= '<div class="tf-pp-overlay"><form class="tf-pp-card" method="post" action="' . esc_url( ( $this->as_visitor( $id ) ? add_query_arg( 'tf-pp-visitor', '1', get_permalink( $id ) ) : get_permalink( $id ) ) . '#' . self::ANCHOR ) . '">';
		$h .= '<span class="tf-pp-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="26" height="26"><rect x="4.5" y="10.5" width="15" height="10" rx="2.5" fill="none" stroke="currentColor" stroke-width="2"/><path d="M8 10.5V7.5a4 4 0 0 1 8 0v3" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></span>';
		$h .= '<h2 class="tf-pp-title" id="' . esc_attr( $uid ) . '-t">' . esc_html( $c['title'] ) . '</h2>';
		if ( '' !== trim( $c['text'] ) ) {
			$h .= '<p class="tf-pp-text">' . esc_html( $c['text'] ) . '</p>';
		}
		if ( $this->error ) {
			$h .= '<p class="tf-pp-error" role="alert">' . esc_html( $this->error ) . '</p>';
		}
		$h .= '<label class="tf-pp-label" for="' . esc_attr( $uid ) . '">' . esc_html__( 'Password', 'terra-firma' ) . '</label>';
		$h .= '<span class="tf-pp-row"><input class="tf-pp-input" type="password" id="' . esc_attr( $uid ) . '" name="' . esc_attr( self::FIELD ) . '" autocomplete="current-password" required="required"' . ( $this->error ? ' aria-invalid="true" autofocus="autofocus"' : '' ) . '/>';
		$h .= '<button class="tf-pp-btn" type="submit">' . esc_html__( 'Unlock', 'terra-firma' ) . '</button></span>';
		if ( '' !== $help ) {
			$h .= '<p class="tf-pp-help">' . ( '' !== $url ? '<a href="' . esc_url( $url, array( 'http', 'https', 'tel', 'mailto' ) ) . '">' . esc_html( $help ) . '</a>' : esc_html( $help ) ) . '</p>';
		}
		$h .= '</form></div></section>';
		if ( $xml ) {
			$h = str_replace( '&nbsp;', '&#160;', $h );
		}
		return $h;
	}

	public function excerpt( $excerpt, $post = null ) {
		$post = get_post( $post );
		return ( $post && $this->locked( $post->ID ) ) ? '' : $excerpt;
	}

	public function feed( $content ) {
		return $this->locked( (int) get_the_ID() ) ? '' : $content;
	}

	public function rest( $response, $post ) {
		if ( $post && $this->locked( $post->ID ) ) {
			$data = $response->get_data();
			foreach ( array( 'content', 'excerpt' ) as $k ) {
				if ( isset( $data[ $k ] ) && is_array( $data[ $k ] ) ) {
					$data[ $k ]['rendered']  = '';
					$data[ $k ]['protected'] = true;
				}
			}
			$response->set_data( $data );
		}
		return $response;
	}
}

return new TF_Mod_Page_Passwords();

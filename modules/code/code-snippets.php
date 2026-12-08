<?php
defined( 'ABSPATH' ) || exit;

/**
 * Code Snippets Manager.
 *
 * Snippets are stored as a private post type (tf_snippet). Active snippets are
 * compiled into one option so running them never needs a database query.
 *
 * Safety:
 *  - Only users with manage_options AND unfiltered_html can create or edit snippets.
 *  - PHP snippets are syntax-checked on save without being run; a snippet with a
 *    syntax error is saved but left inactive.
 *  - A snippet that throws an error or causes a fatal error is switched off automatically.
 *  - define( 'TF_SNIPPETS_SAFE_MODE', true ); in wp-config.php stops every snippet from running.
 *  - When DISALLOW_FILE_EDIT is true, PHP snippets cannot be edited from the admin.
 */
class TF_Mod_Code_Snippets extends TF_Module {

	public $id       = 'code_snippets';
	public $category = 'code';

	const CPT    = 'tf_snippet';
	const CACHE  = 'tf_snippets_active';
	const ERRORS = 'tf_snippet_errors';
	const TAMPER = 'tf_snippet_tamper';

	/** Snippet currently running, for fatal-error recovery. */
	private $running = 0;

	public function title() {
		return __( 'Code Snippets Manager', 'terra-firma' );
	}

	public function description() {
		return __( 'Add PHP, CSS, JavaScript and HTML snippets without editing your theme. Snippets that crash are switched off automatically. Emergency stop: add <code>define( \'TF_SNIPPETS_SAFE_MODE\', true );</code> to wp-config.php.', 'terra-firma' );
	}

	public function card_extra() {
		if ( TF_Settings::is_enabled( $this->id ) ) {
			echo '<p><a class="button" href="' . esc_url( admin_url( 'edit.php?post_type=' . self::CPT ) ) . '">' . esc_html__( 'Manage snippets', 'terra-firma' ) . '</a></p>';
		}
	}

	/* ------------------------------------------------------------------ */
	/* Boot                                                                */
	/* ------------------------------------------------------------------ */

	public function init() {
		add_action( 'init', array( $this, 'register' ) );

		if ( is_admin() ) {
			add_action( 'add_meta_boxes_' . self::CPT, array( $this, 'meta_boxes' ) );
			add_action( 'save_post_' . self::CPT, array( $this, 'save' ), 10, 2 );
			add_action( 'trashed_post', array( $this, 'maybe_rebuild' ) );
			add_action( 'untrashed_post', array( $this, 'maybe_rebuild' ) );
			add_action( 'deleted_post', array( $this, 'maybe_rebuild' ) );
			add_filter( 'manage_' . self::CPT . '_posts_columns', array( $this, 'columns' ) );
			add_action( 'manage_' . self::CPT . '_posts_custom_column', array( $this, 'column' ), 10, 2 );
			add_action( 'admin_post_tf_snippet_toggle', array( $this, 'toggle' ) );
			add_action( 'admin_enqueue_scripts', array( $this, 'editor_assets' ) );
			add_action( 'admin_notices', array( $this, 'notices' ) );
			add_filter( 'post_updated_messages', array( $this, 'messages' ) );
			add_filter( 'post_row_actions', array( $this, 'row_actions' ), 10, 2 );
		}

		if ( defined( 'TF_SNIPPETS_SAFE_MODE' ) && TF_SNIPPETS_SAFE_MODE ) {
			return;
		}

		$snippets = get_option( self::CACHE, array() );
		if ( ! is_array( $snippets ) || ! $snippets ) {
			return;
		}

		// First request after updating: seal the existing snippets before anything runs.
		if ( ! self::sealing_done() ) {
			add_action( 'plugins_loaded', array( $this, 'seal_existing' ), 5 );
		}

		$has_php = false;
		foreach ( $snippets as $s ) {
			if ( 'php' === $s['type'] ) {
				$has_php = true;
			}
		}
		if ( $has_php ) {
			register_shutdown_function( array( $this, 'shutdown' ) );
			add_action( 'plugins_loaded', array( $this, 'run_php' ), 20 );
		}

		add_action( 'wp_head', array( $this, 'out_front_head' ), 99 );
		add_action( 'wp_body_open', array( $this, 'out_front_body' ), 1 );
		add_action( 'wp_footer', array( $this, 'out_front_footer' ), 99 );
		add_action( 'admin_head', array( $this, 'out_admin_head' ), 99 );
		add_action( 'admin_footer', array( $this, 'out_admin_footer' ), 99 );
	}

	public static function types() {
		return array(
			'php'  => 'PHP',
			'css'  => 'CSS',
			'js'   => 'JavaScript',
			'html' => 'HTML',
		);
	}

	public static function scopes() {
		return array(
			'everywhere' => __( 'Everywhere', 'terra-firma' ),
			'frontend'   => __( 'Front end only', 'terra-firma' ),
			'admin'      => __( 'Admin only', 'terra-firma' ),
		);
	}

	public static function positions() {
		return array(
			'head'   => __( 'In <head>', 'terra-firma' ),
			'body'   => __( 'After <body> opens (front end)', 'terra-firma' ),
			'footer' => __( 'Before </body>', 'terra-firma' ),
		);
	}

	private function can_manage() {
		return current_user_can( 'manage_options' ) && current_user_can( 'unfiltered_html' );
	}

	private function php_locked() {
		return defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT;
	}

	public function register() {
		$cap = 'manage_options';
		register_post_type(
			self::CPT,
			array(
				'labels'          => array(
					'name'               => __( 'Code Snippets', 'terra-firma' ),
					'singular_name'      => __( 'Code Snippet', 'terra-firma' ),
					'add_new'            => __( 'Add Snippet', 'terra-firma' ),
					'add_new_item'       => __( 'Add Code Snippet', 'terra-firma' ),
					'edit_item'          => __( 'Edit Code Snippet', 'terra-firma' ),
					'search_items'       => __( 'Search Snippets', 'terra-firma' ),
					'not_found'          => __( 'No snippets yet.', 'terra-firma' ),
					'not_found_in_trash' => __( 'No snippets in Trash.', 'terra-firma' ),
					'menu_name'          => __( 'Code Snippets', 'terra-firma' ),
					'all_items'          => __( 'Code Snippets', 'terra-firma' ),
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => 'terra-firma',
				'show_in_rest'    => false,
				'supports'        => array( 'title' ),
				'map_meta_cap'    => false,
				'capabilities'    => array(
					'edit_post'              => $cap,
					'read_post'              => $cap,
					'delete_post'            => $cap,
					'edit_posts'             => $cap,
					'edit_others_posts'      => $cap,
					'publish_posts'          => $cap,
					'read_private_posts'     => $cap,
					'create_posts'           => $cap,
					'delete_posts'           => $cap,
					'delete_others_posts'    => $cap,
					'delete_published_posts' => $cap,
					'edit_published_posts'   => $cap,
				),
				'rewrite'         => false,
				'query_var'       => false,
			)
		);
	}

	/* ------------------------------------------------------------------ */
	/* Editor                                                              */
	/* ------------------------------------------------------------------ */

	public function meta_boxes() {
		add_meta_box( 'tf_snippet_code', __( 'Code', 'terra-firma' ), array( $this, 'box_code' ), self::CPT, 'normal', 'high' );
		add_meta_box( 'tf_snippet_settings', __( 'Snippet settings', 'terra-firma' ), array( $this, 'box_settings' ), self::CPT, 'side', 'high' );
	}

	private function meta( $id, $key, $default = '' ) {
		$v = get_post_meta( $id, '_tf_' . $key, true );
		return '' === $v ? $default : $v;
	}

	public function box_code( $post ) {
		$type   = $this->meta( $post->ID, 'type', 'php' );
		$code   = $this->meta( $post->ID, 'code', '' );
		$locked = 'php' === $type && $this->php_locked() && $post->post_status !== 'auto-draft';
		wp_nonce_field( 'tf_snippet_save', 'tf_snippet_nonce' );
		?>
		<p class="description" id="tf-snippet-hint">
			<?php esc_html_e( 'PHP: write code without the opening <?php tag. CSS and JavaScript: no <style> or <script> tags needed. HTML is output as-is.', 'terra-firma' ); ?>
		</p>
		<textarea id="tf_snippet_code_field" name="tf_code" rows="20" class="large-text code" spellcheck="false" <?php disabled( $locked ); ?>><?php echo esc_textarea( $code ); ?></textarea>
		<?php if ( $locked ) : ?>
			<p class="description" style="color:#b32d2e"><?php esc_html_e( 'PHP snippets cannot be edited because DISALLOW_FILE_EDIT is set in wp-config.php.', 'terra-firma' ); ?></p>
		<?php endif; ?>
		<?php
		$err = $this->meta( $post->ID, 'error', '' );
		if ( $err ) {
			echo '<div class="notice notice-error inline tf-keep"><p><strong>' . esc_html__( 'Last error:', 'terra-firma' ) . '</strong> ' . esc_html( $err ) . '</p></div>';
		}
	}

	public function box_settings( $post ) {
		$type     = $this->meta( $post->ID, 'type', 'php' );
		$scope    = $this->meta( $post->ID, 'scope', 'everywhere' );
		$position = $this->meta( $post->ID, 'position', 'head' );
		$priority = (int) $this->meta( $post->ID, 'priority', 10 );
		$active   = (bool) $this->meta( $post->ID, 'active', '' );
		?>
		<p><label for="tf_type"><strong><?php esc_html_e( 'Type', 'terra-firma' ); ?></strong></label><br />
			<select id="tf_type" name="tf_type" class="widefat">
				<?php foreach ( self::types() as $k => $l ) : ?>
					<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $type, $k ); ?> <?php disabled( 'php' === $k && $this->php_locked() && 'php' !== $type ); ?>><?php echo esc_html( $l ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p><label for="tf_scope"><strong><?php esc_html_e( 'Run on', 'terra-firma' ); ?></strong></label><br />
			<select id="tf_scope" name="tf_scope" class="widefat">
				<?php foreach ( self::scopes() as $k => $l ) : ?>
					<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $scope, $k ); ?>><?php echo esc_html( $l ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p class="tf-snippet-position"><label for="tf_position"><strong><?php esc_html_e( 'Output position', 'terra-firma' ); ?></strong></label><br />
			<select id="tf_position" name="tf_position" class="widefat">
				<?php foreach ( self::positions() as $k => $l ) : ?>
					<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $position, $k ); ?>><?php echo esc_html( $l ); ?></option>
				<?php endforeach; ?>
			</select>
			<span class="description"><?php esc_html_e( 'Ignored for PHP.', 'terra-firma' ); ?></span>
		</p>
		<p><label for="tf_priority"><strong><?php esc_html_e( 'Priority', 'terra-firma' ); ?></strong></label><br />
			<input type="number" id="tf_priority" name="tf_priority" value="<?php echo esc_attr( (string) $priority ); ?>" min="1" max="9999" class="small-text" />
			<span class="description"><?php esc_html_e( 'Lower runs first.', 'terra-firma' ); ?></span>
		</p>
		<p><label><input type="checkbox" name="tf_active" value="1" <?php checked( $active ); ?> /> <strong><?php esc_html_e( 'Active', 'terra-firma' ); ?></strong></label></p>
		<?php
	}

	public function editor_assets( $hook ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || self::CPT !== $screen->post_type || 'post' !== $screen->base ) {
			return;
		}
		global $post;
		$type  = $post ? $this->meta( $post->ID, 'type', 'php' ) : 'php';
		$mimes = array(
			'php'  => 'text/x-php',
			'css'  => 'text/css',
			'js'   => 'text/javascript',
			'html' => 'text/html',
		);
		$settings = wp_enqueue_code_editor( array( 'type' => $mimes[ $type ] ?? 'text/x-php' ) );
		if ( false === $settings ) {
			return; // User turned off syntax highlighting.
		}
		if ( 'php' === $type ) {
			// Code is written without the opening tag.
			$settings['codemirror']['mode'] = array( 'name' => 'php', 'startOpen' => true );
		}
		wp_add_inline_script(
			'code-editor',
			sprintf( 'jQuery(function(){ if(document.getElementById("tf_snippet_code_field")){ wp.codeEditor.initialize("tf_snippet_code_field", %s); } });', wp_json_encode( $settings ) )
		);
		wp_add_inline_style( 'code-editor', '#tf_snippet_code .CodeMirror{height:480px;border:1px solid #dcdcde}' );
	}

	/* ------------------------------------------------------------------ */
	/* Saving                                                              */
	/* ------------------------------------------------------------------ */

	public function save( $post_id, $post ) {
		if ( ! isset( $_POST['tf_snippet_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tf_snippet_nonce'] ) ), 'tf_snippet_save' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! $this->can_manage() ) {
			return;
		}

		$old_type = $this->meta( $post_id, 'type', '' );
		$type     = isset( $_POST['tf_type'] ) ? sanitize_key( wp_unslash( $_POST['tf_type'] ) ) : 'php';
		$type     = isset( self::types()[ $type ] ) ? $type : 'php';
		$scope    = isset( $_POST['tf_scope'] ) ? sanitize_key( wp_unslash( $_POST['tf_scope'] ) ) : 'everywhere';
		$scope    = isset( self::scopes()[ $scope ] ) ? $scope : 'everywhere';
		$position = isset( $_POST['tf_position'] ) ? sanitize_key( wp_unslash( $_POST['tf_position'] ) ) : 'head';
		$position = isset( self::positions()[ $position ] ) ? $position : 'head';
		$priority = isset( $_POST['tf_priority'] ) ? max( 1, min( 9999, (int) $_POST['tf_priority'] ) ) : 10;
		$active   = ! empty( $_POST['tf_active'] );

		$php_locked = $this->php_locked() && ( 'php' === $type || 'php' === $old_type );

		if ( ! $php_locked ) {
			update_post_meta( $post_id, '_tf_type', $type );
			if ( isset( $_POST['tf_code'] ) ) {
				// Raw code by design; restricted to manage_options + unfiltered_html above.
				$code = wp_unslash( $_POST['tf_code'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
				update_post_meta( $post_id, '_tf_code', wp_slash( $code ) );
			}
		} else {
			$type = $old_type ? $old_type : $type;
		}

		// Seal what an administrator saved here; code changed any other way won't run.
		self::seal( $post_id, $type, (string) $this->meta( $post_id, 'code', '' ) );
		$tamper = (array) get_option( self::TAMPER, array() );
		if ( isset( $tamper[ $post_id ] ) ) {
			unset( $tamper[ $post_id ] );
			update_option( self::TAMPER, $tamper, false );
		}
		update_post_meta( $post_id, '_tf_scope', $scope );
		update_post_meta( $post_id, '_tf_position', $position );
		update_post_meta( $post_id, '_tf_priority', $priority );
		delete_post_meta( $post_id, '_tf_error' );

		if ( 'php' === $type && $active ) {
			$error = self::lint_php( (string) $this->meta( $post_id, 'code', '' ) );
			if ( $error ) {
				$active = false;
				update_post_meta( $post_id, '_tf_error', $error );
			}
		}
		update_post_meta( $post_id, '_tf_active', $active ? '1' : '' );

		$this->rebuild();
	}

	/**
	 * Parse PHP without running it.
	 *
	 * @return string Empty when valid, otherwise the error.
	 */
	public static function lint_php( $code ) {
		$code = self::strip_open_tag( $code );
		try {
			token_get_all( "<?php\n" . $code, TOKEN_PARSE );
		} catch ( \ParseError $e ) {
			/* translators: 1: message, 2: line */
			return sprintf( __( 'Syntax error: %1$s on line %2$d. The snippet was saved but not activated.', 'terra-firma' ), $e->getMessage(), max( 1, $e->getLine() - 1 ) );
		}
		return '';
	}

	private static function strip_open_tag( $code ) {
		$code = preg_replace( '/^\s*<\?(php)?/i', '', (string) $code );
		return preg_replace( '/\?>\s*$/', '', $code );
	}

	public function maybe_rebuild( $post_id ) {
		if ( self::CPT === get_post_type( $post_id ) ) {
			$this->rebuild();
		}
	}

	/* Tamper protection: each snippet's type and code are sealed with a key from wp-config.php. */

	private static function seal_data( $id, $type, $code ) {
		return (int) $id . '|' . $type . '|' . $code;
	}

	public static function seal( $id, $type, $code ) {
		update_post_meta( $id, '_tf_sig', TF_Secrets::mac( self::seal_data( $id, $type, $code ) ) );
	}

	private static function sealed( $s ) {
		return TF_Secrets::mac_ok( self::seal_data( $s['id'], $s['type'], (string) $s['code'] ), (string) ( $s['sig'] ?? '' ) );
	}

	/** Record a snippet whose code doesn't match its seal (once), for the notice, the log and an email. */
	private static function tampered( $s ) {
		$t = (array) get_option( self::TAMPER, array() );
		if ( isset( $t[ $s['id'] ] ) ) {
			return;
		}
		$t[ (int) $s['id'] ] = time();
		update_option( self::TAMPER, $t, false );
		$title = get_the_title( (int) $s['id'] );
		if ( class_exists( 'TF_Activity' ) ) {
			TF_Activity::log( 'security', sprintf( /* translators: %s: snippet */ __( 'Code snippet “%s”', 'terra-firma' ), $title ), __( 'Its code was changed outside the snippet editor, so it was blocked from running.', 'terra-firma' ), 'critical' );
		}
		TF_Activity::alert( 'tamper', sprintf( /* translators: %s: snippet */ __( 'A code snippet was blocked: “%s” may have been tampered with', 'terra-firma' ), $title ), __( 'Its code was changed without using the snippet editor – for example directly in the database – so Terra Firma stopped it from running. If you or your developer changed it on purpose, open it, check the code and click Update to approve it. If not, treat this as a sign the site may be compromised.', 'terra-firma' ) . "\n" . admin_url( 'edit.php?post_type=' . self::CPT ) );
	}

	/** The "already sealed" marker is itself keyed, so it can't simply be written into the database. */
	private static function sealing_done() {
		return TF_Secrets::mac_ok( 'tf_snippets_sealed|' . home_url(), (string) get_option( 'tf_snippets_sealed', '' ) );
	}

	/** Once, after updating: seal the snippets that already exist (trusted as they are now). */
	public function seal_existing() {
		if ( self::sealing_done() ) {
			return;
		}
		update_option( 'tf_snippets_sealed', TF_Secrets::mac( 'tf_snippets_sealed|' . home_url() ), true );
		$posts = get_posts( array( 'post_type' => self::CPT, 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids', 'no_found_rows' => true ) );
		foreach ( $posts as $id ) {
			self::seal( $id, $this->meta( $id, 'type', 'php' ), (string) $this->meta( $id, 'code', '' ) );
		}
		if ( $posts && class_exists( 'TF_Activity' ) ) {
			TF_Activity::log( 'security', __( 'Code snippets', 'terra-firma' ), sprintf( /* translators: %d: count */ __( 'Sealed %d existing snippets against tampering.', 'terra-firma' ), count( $posts ) ) );
		}
		$this->rebuild();
	}

	/** Compile active, published snippets into one option. */
	public function rebuild() {
		$posts = get_posts(
			array(
				'post_type'      => self::CPT,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'meta_key'       => '_tf_active', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery
				'no_found_rows'  => true,
			)
		);
		$out = array();
		foreach ( $posts as $p ) {
			$out[] = array(
				'id'       => $p->ID,
				'type'     => $this->meta( $p->ID, 'type', 'php' ),
				'scope'    => $this->meta( $p->ID, 'scope', 'everywhere' ),
				'position' => $this->meta( $p->ID, 'position', 'head' ),
				'priority' => (int) $this->meta( $p->ID, 'priority', 10 ),
				'code'     => (string) $this->meta( $p->ID, 'code', '' ),
				'sig'      => (string) $this->meta( $p->ID, 'sig', '' ),
			);
		}
		usort(
			$out,
			function ( $a, $b ) {
				return $a['priority'] <=> $b['priority'];
			}
		);
		update_option( self::CACHE, $out, true );
	}

	/* ------------------------------------------------------------------ */
	/* List screen                                                         */
	/* ------------------------------------------------------------------ */

	public function columns( $cols ) {
		return array(
			'cb'          => $cols['cb'],
			'title'       => __( 'Title', 'terra-firma' ),
			'tf_active'   => __( 'Status', 'terra-firma' ),
			'tf_type'     => __( 'Type', 'terra-firma' ),
			'tf_scope'    => __( 'Runs on', 'terra-firma' ),
			'tf_priority' => __( 'Priority', 'terra-firma' ),
			'date'        => $cols['date'],
		);
	}

	public function column( $col, $post_id ) {
		switch ( $col ) {
			case 'tf_active':
				$on  = (bool) $this->meta( $post_id, 'active', '' );
				$url = wp_nonce_url( admin_url( 'admin-post.php?action=tf_snippet_toggle&id=' . $post_id ), 'tf_snippet_toggle_' . $post_id );
				printf(
					'<a href="%1$s" class="button button-small">%2$s</a> %3$s',
					esc_url( $url ),
					$on ? esc_html__( 'Deactivate', 'terra-firma' ) : esc_html__( 'Activate', 'terra-firma' ),
					$on ? '<span style="color:#00a32a">●</span>' : '<span style="color:#8c8f94">○</span>'
				);
				if ( $this->meta( $post_id, 'error', '' ) ) {
					echo ' <span style="color:#b32d2e" title="' . esc_attr( $this->meta( $post_id, 'error', '' ) ) . '">' . esc_html__( 'Error', 'terra-firma' ) . '</span>';
				}
				break;
			case 'tf_type':
				echo esc_html( self::types()[ $this->meta( $post_id, 'type', 'php' ) ] ?? '' );
				break;
			case 'tf_scope':
				echo esc_html( self::scopes()[ $this->meta( $post_id, 'scope', 'everywhere' ) ] ?? '' );
				break;
			case 'tf_priority':
				echo (int) $this->meta( $post_id, 'priority', 10 );
				break;
		}
	}

	public function row_actions( $actions, $post ) {
		if ( self::CPT === $post->post_type ) {
			unset( $actions['inline hide-if-no-js'] );
		}
		return $actions;
	}

	public function toggle() {
		$id = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0;
		check_admin_referer( 'tf_snippet_toggle_' . $id );
		if ( ! $this->can_manage() || self::CPT !== get_post_type( $id ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ) );
		}
		$on = ! (bool) $this->meta( $id, 'active', '' );
		delete_post_meta( $id, '_tf_error' );
		if ( $on && 'php' === $this->meta( $id, 'type', 'php' ) ) {
			$err = self::lint_php( (string) $this->meta( $id, 'code', '' ) );
			if ( $err ) {
				$on = false;
				update_post_meta( $id, '_tf_error', $err );
			}
		}
		if ( $on && 'publish' !== get_post_status( $id ) ) {
			wp_publish_post( $id );
		}
		update_post_meta( $id, '_tf_active', $on ? '1' : '' );
		$this->rebuild();
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . self::CPT ) );
		exit;
	}

	public function messages( $messages ) {
		$messages[ self::CPT ] = array_fill( 0, 11, __( 'Snippet saved.', 'terra-firma' ) );
		$messages[ self::CPT ][0] = '';
		return $messages;
	}

	public function notices() {
		$tamper = (array) get_option( self::TAMPER, array() );
		if ( $tamper && current_user_can( 'manage_options' ) ) {
			foreach ( array_keys( $tamper ) as $id ) {
				printf(
					'<div class="notice notice-error tf-keep"><p><strong>%1$s</strong> %2$s <a href="%3$s">%4$s</a></p></div>',
					esc_html__( 'Blocked code snippet:', 'terra-firma' ),
					esc_html__( 'its code was changed outside the snippet editor (for example directly in the database), so it isn’t running. Check the code; if it’s right, click Update to approve it.', 'terra-firma' ),
					esc_url( (string) get_edit_post_link( (int) $id ) ),
					esc_html( get_the_title( (int) $id ) )
				);
			}
		}
		$errors = get_option( self::ERRORS, array() );
		if ( defined( 'TF_SNIPPETS_SAFE_MODE' ) && TF_SNIPPETS_SAFE_MODE && current_user_can( 'manage_options' ) ) {
			echo '<div class="notice notice-warning tf-keep"><p>' . esc_html__( 'Terra Firma snippets safe mode is on: no code snippets are running.', 'terra-firma' ) . '</p></div>';
		}
		if ( ! $errors || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		foreach ( $errors as $e ) {
			printf(
				'<div class="notice notice-error tf-keep"><p>%1$s <a href="%2$s">%3$s</a></p><p><code>%4$s</code></p></div>',
				esc_html__( 'A code snippet caused an error and was switched off:', 'terra-firma' ),
				esc_url( get_edit_post_link( (int) $e['id'] ) ),
				esc_html( get_the_title( (int) $e['id'] ) ),
				esc_html( $e['msg'] )
			);
		}
		delete_option( self::ERRORS );
	}

	/* ------------------------------------------------------------------ */
	/* Running                                                             */
	/* ------------------------------------------------------------------ */

	private function in_scope( $s ) {
		if ( 'admin' === $s['scope'] ) {
			return is_admin();
		}
		if ( 'frontend' === $s['scope'] ) {
			return ! is_admin();
		}
		return true;
	}

	public function run_php() {
		foreach ( get_option( self::CACHE, array() ) as $s ) {
			if ( 'php' !== $s['type'] || ! $this->in_scope( $s ) ) {
				continue;
			}
			if ( ! self::sealed( $s ) ) {
				self::tampered( $s );
				continue;
			}
			$this->running = (int) $s['id'];
			try {
				eval( self::strip_open_tag( $s['code'] ) ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- this is the snippet runner.
			} catch ( \Throwable $e ) {
				$this->disable( $this->running, $e->getMessage() . ' (line ' . $e->getLine() . ')' );
			}
			$this->running = 0;
		}
	}

	/** Catches fatal errors (e.g. redeclared functions) raised while a snippet runs. */
	public function shutdown() {
		if ( ! $this->running ) {
			return;
		}
		$err = error_get_last();
		if ( $err && in_array( $err['type'], array( E_ERROR, E_PARSE, E_COMPILE_ERROR, E_CORE_ERROR ), true ) ) {
			$this->disable( $this->running, $err['message'] );
		}
	}

	private function disable( $id, $msg ) {
		update_post_meta( $id, '_tf_active', '' );
		update_post_meta( $id, '_tf_error', $msg );
		$cache = array_values(
			array_filter(
				(array) get_option( self::CACHE, array() ),
				function ( $s ) use ( $id ) {
					return (int) $s['id'] !== (int) $id;
				}
			)
		);
		update_option( self::CACHE, $cache, true );
		$errors   = (array) get_option( self::ERRORS, array() );
		$errors[] = array( 'id' => $id, 'msg' => $msg );
		update_option( self::ERRORS, array_slice( $errors, -10 ), false );
	}

	private function output( $admin, $position ) {
		foreach ( get_option( self::CACHE, array() ) as $s ) {
			if ( 'php' === $s['type'] || $s['position'] !== $position ) {
				continue;
			}
			if ( ( $admin && 'frontend' === $s['scope'] ) || ( ! $admin && 'admin' === $s['scope'] ) ) {
				continue;
			}
			if ( ! self::sealed( $s ) ) {
				self::tampered( $s );
				continue;
			}
			$code = (string) $s['code'];
			// phpcs:disable WordPress.Security.EscapeOutput -- admin-authored snippet code.
			if ( 'css' === $s['type'] ) {
				echo "<style id=\"tf-snippet-{$s['id']}\">\n" . preg_replace( '#</?style[^>]*>#i', '', $code ) . "\n</style>\n";
			} elseif ( 'js' === $s['type'] ) {
				echo "<script id=\"tf-snippet-{$s['id']}\">\n" . preg_replace( '#</?script[^>]*>#i', '', $code ) . "\n</script>\n";
			} else {
				echo $code . "\n";
			}
			// phpcs:enable
		}
	}

	public function out_front_head() {
		$this->output( false, 'head' );
	}

	public function out_front_body() {
		$this->output( false, 'body' );
	}

	public function out_front_footer() {
		$this->output( false, 'footer' );
	}

	public function out_admin_head() {
		$this->output( true, 'head' );
	}

	public function out_admin_footer() {
		$this->output( true, 'footer' );
	}
}

return new TF_Mod_Code_Snippets();

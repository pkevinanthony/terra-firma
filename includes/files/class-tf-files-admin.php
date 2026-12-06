<?php
/**
 * Terra Firma → Files: the file manager screen, its second check (an
 * authenticator code or an emailed code) and the AJAX actions behind it.
 *
 * Every action needs: manage_options, an allowed user, a nonce, and a
 * current unlock tied to this login session. Nothing here is exposed to the
 * REST API or the MCP server.
 */

defined( 'ABSPATH' ) || exit;

class TF_Files_Admin {

	const PAGE   = 'terra-firma-files';
	const UNLOCK = 'tf_fm_unlock';
	const CODE   = 'tf_fm_code';

	private $hook = '';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ), 25 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_tf_fm_send_code', array( $this, 'send_code' ) );
		add_action( 'admin_post_tf_fm_verify', array( $this, 'verify' ) );
		add_action( 'admin_post_tf_fm_lock', array( $this, 'lock' ) );
		add_action( 'admin_post_tf_fm_download', array( $this, 'download' ) );
		add_action( 'wp_ajax_tf_fm', array( $this, 'ajax' ) );
		add_action( 'wp_ajax_tf_fm_upload', array( $this, 'ajax_upload' ) );
		add_action( 'wp_logout', array( __CLASS__, 'lock_user' ) );
	}

	public static function active() {
		return TF_Settings::is_enabled( 'file_manager' ) && ! ( defined( 'TF_DISABLE_FILE_MANAGER' ) && TF_DISABLE_FILE_MANAGER );
	}

	private static function opt( $k, $d = null ) {
		return TF_Settings::get_value( 'file_manager', $k, $d );
	}

	/** Administrators on the allow list (blank list: every administrator). */
	public static function allowed( $user = null ) {
		$user = $user ? $user : wp_get_current_user();
		if ( ! self::active() || empty( $user->ID ) || ! user_can( $user, 'manage_options' ) ) {
			return false;
		}
		$list = array_filter( array_map( 'trim', explode( ',', strtolower( (string) self::opt( 'users', '' ) ) ) ) );
		return ! $list || in_array( strtolower( $user->user_login ), $list, true );
	}

	public function menu() {
		if ( ! self::active() || ! self::allowed() ) {
			return;
		}
		$this->hook = add_submenu_page( 'terra-firma', __( 'Files ‹ Terra Firma', 'terra-firma' ), __( 'Files', 'terra-firma' ), 'manage_options', self::PAGE, array( $this, 'render' ) );
	}

	public function assets( $hook ) {
		if ( $hook !== $this->hook ) {
			return;
		}
		TF_Admin::enqueue_shell();
		wp_enqueue_style( 'tf-seo', TF_URL . 'assets/seo.css', array( 'tf-admin' ), TF_VERSION );
		if ( self::unlocked() ) {
			$cm = wp_enqueue_code_editor( array( 'type' => 'text/html', 'codemirror' => array( 'lineWrapping' => false, 'indentUnit' => 4, 'indentWithTabs' => true ) ) );
			wp_enqueue_script( 'tf-files', TF_URL . 'assets/files.js', array( 'jquery' ), TF_VERSION, true );
			wp_localize_script(
				'tf-files',
				'tfFiles',
				array(
					'ajax'     => admin_url( 'admin-ajax.php' ),
					'download' => admin_url( 'admin-post.php' ),
					'nonce'    => wp_create_nonce( 'tf_fm' ),
					'dlNonce'  => wp_create_nonce( 'tf_fm_download' ),
					'cm'       => $cm ? $cm : false,
					'readOnly' => TF_Files::read_only(),
					'canEdit'  => TF_Files::can_edit(),
					'until'    => self::unlocked_until(),
					'maxUp'    => wp_max_upload_size(),
					'i18n'     => array(
						'root'        => 'wp-content',
						'empty'       => __( 'This folder is empty.', 'terra-firma' ),
						'confirmDel'  => __( 'Move to Trash?', 'terra-firma' ),
						'critical'    => __( 'WARNING: this file keeps the site running. Removing or breaking it can take the whole site offline.', 'terra-firma' ),
						'unsaved'     => __( 'You have unsaved changes. Close anyway?', 'terra-firma' ),
						'saved'       => __( 'Saved', 'terra-firma' ),
						'newFolder'   => __( 'New folder name', 'terra-firma' ),
						'newFile'     => __( 'New file name', 'terra-firma' ),
						'renameTo'    => __( 'Rename to', 'terra-firma' ),
						'zipName'     => __( 'Zip file name', 'terra-firma' ),
						'moveTo'      => __( 'Move to which folder? (path inside wp-content, e.g. themes/my-theme)', 'terra-firma' ),
						'copyTo'      => __( 'Copy to which folder? (path inside wp-content)', 'terra-firma' ),
						'locked'      => __( 'The file manager locked itself. Reload the page to unlock it again.', 'terra-firma' ),
						'emptyTrash'  => __( 'Permanently delete everything in Trash? This can’t be undone.', 'terra-firma' ),
						'tooBig'      => __( 'is larger than this server accepts', 'terra-firma' ),
						'restoreVer'  => __( 'Load this earlier version into the editor? (It isn’t saved until you click Save.)', 'terra-firma' ),
					),
				)
			);
		}
	}

	/* ------------------------------------------------------------------ */
	/* Second check                                                        */
	/* ------------------------------------------------------------------ */

	private static function session_hash() {
		return hash_hmac( 'sha256', (string) wp_get_session_token(), wp_salt( 'auth' ) );
	}

	public static function unlocked_until() {
		$u = get_user_meta( get_current_user_id(), self::UNLOCK, true );
		if ( ! is_array( $u ) || empty( $u['sess'] ) || ! hash_equals( (string) $u['sess'], self::session_hash() ) ) {
			return 0;
		}
		return (int) $u['until'] > time() ? (int) $u['until'] : 0;
	}

	public static function unlocked() {
		if ( ! self::allowed() ) {
			return false;
		}
		return 'none' === self::method() || self::unlocked_until() > 0;
	}

	public static function lock_user( $user_id = 0 ) {
		delete_user_meta( $user_id ? $user_id : get_current_user_id(), self::UNLOCK );
	}

	/** Which check this user gets: '2fa', 'email', 'password', or '' (can't unlock). */
	public static function method( $user = null ) {
		$user  = $user ? $user : wp_get_current_user();
		$mode  = (string) self::opt( 'verify', 'auto' );
		if ( 'none' === $mode ) {
			return 'none';
		}
		if ( 'password' === $mode ) {
			return '' !== (string) self::opt( 'password', '' ) ? 'password' : '';
		}
		$has2f = TF_Settings::is_enabled( 'two_factor' ) && class_exists( 'TF_Mod_Two_Factor' ) && '' !== (string) get_user_meta( $user->ID, TF_Mod_Two_Factor::SECRET, true );
		if ( '2fa' === $mode ) {
			return $has2f ? '2fa' : '';
		}
		if ( 'email' === $mode ) {
			return 'email';
		}
		return $has2f ? '2fa' : 'email';
	}

	private function guard( $nonce ) {
		if ( ! self::allowed() ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ) );
		}
		check_admin_referer( $nonce );
	}

	private function back( $msg = '', $bad = false ) {
		wp_safe_redirect( add_query_arg( array_filter( array( 'page' => self::PAGE, 'tf_msg' => $msg, 'tf_bad' => $bad ? 1 : '' ) ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public function send_code() {
		$this->guard( 'tf_fm_send_code' );
		$user = wp_get_current_user();
		if ( 'email' !== self::method( $user ) ) {
			$this->back( __( 'Use your authenticator app code.', 'terra-firma' ), true );
		}
		$old = get_user_meta( $user->ID, self::CODE, true );
		if ( is_array( $old ) && (int) $old['sent'] > time() - 60 ) {
			$this->back( __( 'A code was sent less than a minute ago. Check your inbox (and spam folder).', 'terra-firma' ), true );
		}
		$code = str_pad( (string) random_int( 0, 999999 ), 6, '0', STR_PAD_LEFT );
		update_user_meta( $user->ID, self::CODE, array( 'hash' => hash_hmac( 'sha256', $code, wp_salt( 'auth' ) ), 'exp' => time() + 10 * MINUTE_IN_SECONDS, 'tries' => 0, 'sent' => time(), 'sess' => self::session_hash() ) );
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$ip   = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$body = sprintf(
			/* translators: 1: name 2: code 3: site 4: ip */
			__( "Hi %1\$s,\n\nYour code to open the File Manager on %3\$s is:\n\n    %2\$s\n\nIt works for 10 minutes, once. It was requested from IP address %4\$s.\n\nIf this wasn't you, someone is signed in to your account: change your password now and sign out everywhere (Users → Profile → Log Out Everywhere Else).\n\n— Terra Firma", 'terra-firma' ),
			$user->display_name,
			$code,
			$site . ' (' . home_url() . ')',
			$ip
		);
		/* translators: %s: site */
		$ok = wp_mail( $user->user_email, sprintf( __( '[%s] Your File Manager code', 'terra-firma' ), $site ), $body, array( 'X-TF-Sensitive: 1' ) );
		TF_Files::log( 'code sent', '', $ok ? __( 'by email', 'terra-firma' ) : __( 'email failed', 'terra-firma' ) );
		if ( ! $ok ) {
			delete_user_meta( $user->ID, self::CODE );
			$this->back( __( 'The code email couldn’t be sent. Check Terra Firma → Email.', 'terra-firma' ), true );
		}
		/* translators: %s: masked email */
		$this->back( sprintf( __( 'A 6-digit code was sent to %s. It works for 10 minutes.', 'terra-firma' ), self::mask( $user->user_email ) ) );
	}

	private static function mask( $email ) {
		list( $a, $d ) = array_pad( explode( '@', $email, 2 ), 2, '' );
		return substr( $a, 0, 2 ) . str_repeat( '•', max( 1, strlen( $a ) - 2 ) ) . '@' . $d;
	}

	public function verify() {
		$this->guard( 'tf_fm_verify' );
		$user   = wp_get_current_user();
		$code   = isset( $_POST['code'] ) ? preg_replace( '/\D/', '', sanitize_text_field( wp_unslash( $_POST['code'] ) ) ) : '';
		$method = self::method( $user );
		$ok     = false;
		if ( 'password' === $method ) {
			$fails = (int) get_transient( 'tf_fm_2fa_fail_' . $user->ID );
			if ( $fails >= 5 ) {
				$this->back( __( 'Too many wrong tries. Wait 15 minutes and try again.', 'terra-firma' ), true );
			}
			$pw = isset( $_POST['password'] ) ? (string) wp_unslash( $_POST['password'] ) : ''; // phpcs:ignore -- compared, never stored or shown.
			if ( '' !== $pw && wp_check_password( $pw, (string) self::opt( 'password', '' ) ) ) {
				$ok = true;
			} else {
				set_transient( 'tf_fm_2fa_fail_' . $user->ID, $fails + 1, 15 * MINUTE_IN_SECONDS );
			}
		} elseif ( '2fa' === $method ) {
			// Same rules as login: each code once, a few attempts per window.
			$fails = (int) get_transient( 'tf_fm_2fa_fail_' . $user->ID );
			if ( $fails >= 5 ) {
				$this->back( __( 'Too many wrong codes. Wait 15 minutes and try again.', 'terra-firma' ), true );
			}
			$step = TF_Mod_Two_Factor::verify_totp( (string) get_user_meta( $user->ID, TF_Mod_Two_Factor::SECRET, true ), $code );
			if ( false !== $step && $step > (int) get_user_meta( $user->ID, TF_Mod_Two_Factor::LAST, true ) ) {
				update_user_meta( $user->ID, TF_Mod_Two_Factor::LAST, $step );
				$ok = true;
			} else {
				set_transient( 'tf_fm_2fa_fail_' . $user->ID, $fails + 1, 15 * MINUTE_IN_SECONDS );
			}
		} elseif ( 'email' === $method ) {
			$c = get_user_meta( $user->ID, self::CODE, true );
			if ( ! is_array( $c ) || (int) $c['exp'] < time() || (int) $c['tries'] >= 5 || ! hash_equals( (string) $c['sess'], self::session_hash() ) ) {
				delete_user_meta( $user->ID, self::CODE );
				$this->back( __( 'That code has expired or was tried too many times. Send a new one.', 'terra-firma' ), true );
			}
			if ( hash_equals( (string) $c['hash'], hash_hmac( 'sha256', $code, wp_salt( 'auth' ) ) ) ) {
				delete_user_meta( $user->ID, self::CODE );
				$ok = true;
			} else {
				$c['tries'] = (int) $c['tries'] + 1;
				update_user_meta( $user->ID, self::CODE, $c );
			}
		}
		$labels = array( '2fa' => __( 'authenticator', 'terra-firma' ), 'email' => __( 'email code', 'terra-firma' ), 'password' => __( 'password', 'terra-firma' ) );
		if ( ! $ok ) {
			TF_Files::log( 'unlock failed', '', $labels[ $method ] ?? '' );
			$this->back( 'password' === $method ? __( 'That password isn’t right. Try again.', 'terra-firma' ) : __( 'That code isn’t right. Try again.', 'terra-firma' ), true );
		}
		$minutes = max( 5, (int) self::opt( 'minutes', 30 ) );
		update_user_meta( $user->ID, self::UNLOCK, array( 'sess' => self::session_hash(), 'until' => time() + $minutes * MINUTE_IN_SECONDS ) );
		TF_Files::log( 'unlocked', '', sprintf( /* translators: %d: minutes */ __( 'for %d minutes', 'terra-firma' ), $minutes ) );
		if ( in_array( $method, array( '2fa', 'password' ), true ) && self::opt( 'notify', true ) ) {
			$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
			$ip   = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
			/* translators: 1: site 2: user 3: ip */
			wp_mail( $user->user_email, sprintf( __( '[%s] File Manager unlocked', 'terra-firma' ), $site ), sprintf( __( "The File Manager on %1\$s was unlocked by %2\$s from IP address %3\$s.\n\nIf this wasn't you, change your password and sign out everywhere now.\n\n— Terra Firma", 'terra-firma' ), home_url(), $user->user_login, $ip ) );
		}
		$this->back();
	}

	public function lock() {
		$this->guard( 'tf_fm_lock' );
		self::lock_user();
		TF_Files::log( 'locked', '' );
		$this->back( __( 'File manager locked.', 'terra-firma' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Page                                                                */
	/* ------------------------------------------------------------------ */

	public function render() {
		if ( ! self::allowed() ) {
			return;
		}
		$admin = TF_Admin::$instance;
		if ( $admin ) {
			$admin->shell_start( self::PAGE );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$msg = isset( $_GET['tf_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['tf_msg'] ) ) : '';
		$bad = ! empty( $_GET['tf_bad'] );
		// phpcs:enable
		if ( $msg ) {
			printf( '<div class="notice notice-%1$s is-dismissible tf-keep"><p>%2$s</p></div>', $bad ? 'error' : 'success', esc_html( $msg ) );
		}
		self::unlocked() ? $this->view_manager() : $this->view_lock();
		if ( $admin ) {
			$admin->shell_end();
		}
	}

	private function view_lock() {
		$method = self::method();
		$code   = get_user_meta( get_current_user_id(), self::CODE, true );
		$sent   = 'email' === $method && is_array( $code ) && (int) $code['exp'] > time();
		?>
		<section class="tf-panel" style="max-width:560px;margin:24px auto;text-align:center;padding:32px">
			<div style="font-size:40px;line-height:1">🔒</div>
			<h2 class="tf-h2" style="margin:12px 0 6px"><?php esc_html_e( 'Unlock the file manager', 'terra-firma' ); ?></h2>
			<p class="tf-muted" style="margin:0 0 20px">
				<?php
				if ( '2fa' === $method ) {
					esc_html_e( 'Enter the 6-digit code from your authenticator app.', 'terra-firma' );
				} elseif ( 'email' === $method ) {
					esc_html_e( 'Files can be changed here, so we check it’s really you: we’ll email you a 6-digit code.', 'terra-firma' );
				} elseif ( 'password' === $method ) {
					esc_html_e( 'Enter the File Manager password.', 'terra-firma' );
				} elseif ( 'password' === (string) self::opt( 'verify', 'auto' ) ) {
					esc_html_e( 'The file manager is set to open with its own password, but none has been set yet.', 'terra-firma' );
				} else {
					esc_html_e( 'This site requires an authenticator app to open the file manager, and you haven’t set one up yet.', 'terra-firma' );
				}
				?>
			</p>
			<?php if ( '' === $method && 'password' === (string) self::opt( 'verify', 'auto' ) ) : ?>
				<a class="tf-btn tf-btn-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=terra-firma-modules#module-file_manager' ) ); ?>"><?php esc_html_e( 'Set the password', 'terra-firma' ); ?></a>
			<?php elseif ( '' === $method ) : ?>
				<a class="tf-btn tf-btn-primary" href="<?php echo esc_url( admin_url( 'profile.php#tf-2fa' ) ); ?>"><?php esc_html_e( 'Set up two-factor login', 'terra-firma' ); ?></a>
			<?php elseif ( 'password' === $method ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="tf-row" style="justify-content:center">
					<input type="hidden" name="action" value="tf_fm_verify" />
					<?php wp_nonce_field( 'tf_fm_verify' ); ?>
					<input type="text" name="username" value="<?php echo esc_attr( wp_get_current_user()->user_login ); ?>" autocomplete="username" hidden />
					<label class="screen-reader-text" for="tf-fm-pw"><?php esc_html_e( 'File Manager password', 'terra-firma' ); ?></label>
					<input id="tf-fm-pw" class="tf-input" type="password" name="password" autocomplete="current-password" required autofocus style="width:240px;min-width:0" />
					<button class="tf-btn tf-btn-primary" type="submit"><?php esc_html_e( 'Unlock', 'terra-firma' ); ?></button>
				</form>
			<?php else : ?>
				<?php if ( 'email' === $method ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0 0 14px">
						<input type="hidden" name="action" value="tf_fm_send_code" />
						<?php wp_nonce_field( 'tf_fm_send_code' ); ?>
						<button class="tf-btn <?php echo $sent ? '' : 'tf-btn-primary'; ?>" type="submit">
							<?php
							/* translators: %s: masked email */
							echo esc_html( $sent ? __( 'Send a new code', 'terra-firma' ) : sprintf( __( 'Email a code to %s', 'terra-firma' ), self::mask( wp_get_current_user()->user_email ) ) );
							?>
						</button>
					</form>
				<?php endif; ?>
				<?php if ( '2fa' === $method || $sent ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="tf-row" style="justify-content:center">
						<input type="hidden" name="action" value="tf_fm_verify" />
						<?php wp_nonce_field( 'tf_fm_verify' ); ?>
						<label class="screen-reader-text" for="tf-fm-code"><?php esc_html_e( 'Code', 'terra-firma' ); ?></label>
						<input id="tf-fm-code" class="tf-input" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" maxlength="7" required autofocus placeholder="123456" style="width:160px;min-width:0;text-align:center;font-size:20px;letter-spacing:4px" />
						<button class="tf-btn tf-btn-primary" type="submit"><?php esc_html_e( 'Unlock', 'terra-firma' ); ?></button>
					</form>
				<?php endif; ?>
			<?php endif; ?>
			<p class="tf-small tf-muted" style="margin:20px 0 0">
				<?php
				/* translators: %d: minutes */
				echo esc_html( sprintf( __( 'Once unlocked, it’s available for %d minutes.', 'terra-firma' ), (int) self::opt( 'minutes', 30 ) ) );
				?>
			</p>
		</section>
		<?php
	}

	private function view_manager() {
		?>
		<div id="tf-fm" class="tf-fm">
			<div class="tf-panel tf-flush">
				<div class="tf-panel-head tf-fm-top">
					<nav class="tf-fm-crumbs" aria-label="<?php esc_attr_e( 'Folder path', 'terra-firma' ); ?>"></nav>
					<div class="tf-fm-tools">
						<form class="tf-fm-search" role="search"><input class="tf-input" type="search" placeholder="<?php esc_attr_e( 'Search file names in this folder…', 'terra-firma' ); ?>" aria-label="<?php esc_attr_e( 'Search file names', 'terra-firma' ); ?>" /></form>
						<?php if ( 'none' !== self::method() ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0">
							<input type="hidden" name="action" value="tf_fm_lock" /><?php wp_nonce_field( 'tf_fm_lock' ); ?>
							<button class="tf-btn tf-btn-sm" type="submit">🔒 <?php esc_html_e( 'Lock', 'terra-firma' ); ?></button>
						</form>
						<?php endif; ?>
					</div>
				</div>
				<div class="tf-panel-head tf-fm-bar">
					<div class="tf-row" style="gap:6px">
						<button class="tf-btn tf-btn-sm" data-act="up" type="button">↑ <?php esc_html_e( 'Up', 'terra-firma' ); ?></button>
						<span class="tf-fm-write tf-row" style="gap:6px">
							<button class="tf-btn tf-btn-sm" data-act="newdir" type="button">＋ <?php esc_html_e( 'Folder', 'terra-firma' ); ?></button>
							<button class="tf-btn tf-btn-sm" data-act="newfile" type="button">＋ <?php esc_html_e( 'File', 'terra-firma' ); ?></button>
							<label class="tf-btn tf-btn-sm tf-btn-primary" style="cursor:pointer">⇪ <?php esc_html_e( 'Upload', 'terra-firma' ); ?><input type="file" multiple hidden class="tf-fm-upload" /></label>
						</span>
					</div>
					<div class="tf-row tf-fm-sel" style="gap:6px" hidden>
						<span class="tf-small tf-muted tf-fm-count"></span>
						<button class="tf-btn tf-btn-sm" data-act="download" type="button"><?php esc_html_e( 'Download', 'terra-firma' ); ?></button>
						<span class="tf-fm-write tf-row" style="gap:6px">
							<button class="tf-btn tf-btn-sm" data-act="zip" type="button"><?php esc_html_e( 'Zip', 'terra-firma' ); ?></button>
							<button class="tf-btn tf-btn-sm" data-act="move" type="button"><?php esc_html_e( 'Move', 'terra-firma' ); ?></button>
							<button class="tf-btn tf-btn-sm" data-act="copy" type="button"><?php esc_html_e( 'Copy', 'terra-firma' ); ?></button>
							<button class="tf-btn tf-btn-sm tf-btn-danger" data-act="delete" type="button"><?php esc_html_e( 'Delete', 'terra-firma' ); ?></button>
						</span>
					</div>
					<div class="tf-row" style="gap:6px">
						<button class="tf-btn tf-btn-sm" data-act="trash" type="button">🗑 <?php esc_html_e( 'Trash', 'terra-firma' ); ?></button>
						<button class="tf-btn tf-btn-sm" data-act="activity" type="button"><?php esc_html_e( 'Activity', 'terra-firma' ); ?></button>
					</div>
				</div>
				<div class="tf-fm-drop" hidden><?php esc_html_e( 'Drop files to upload them here', 'terra-firma' ); ?></div>
				<div class="tf-fm-status tf-small" role="status" aria-live="polite"></div>
				<div style="overflow-x:auto"><table class="tf-table tf-fm-table"><thead><tr>
					<th class="tf-fm-cb"><input type="checkbox" class="tf-fm-all" aria-label="<?php esc_attr_e( 'Select all', 'terra-firma' ); ?>" /></th>
					<th><?php esc_html_e( 'Name', 'terra-firma' ); ?></th>
					<th class="tf-fm-hide"><?php esc_html_e( 'Size', 'terra-firma' ); ?></th>
					<th class="tf-fm-hide"><?php esc_html_e( 'Modified', 'terra-firma' ); ?></th>
					<th class="tf-fm-hide"><?php esc_html_e( 'Permissions', 'terra-firma' ); ?></th>
					<th style="text-align:right"><?php esc_html_e( 'Actions', 'terra-firma' ); ?></th>
				</tr></thead><tbody></tbody></table></div>
			</div>
			<p class="tf-small tf-muted" style="margin:10px 0 0">
				<?php esc_html_e( 'Only the wp-content folder (themes, plugins, uploads) is reachable. Deleted files go to Trash; saving a file keeps its previous version; PHP with a syntax error isn’t saved.', 'terra-firma' ); ?>
				<?php if ( 'none' === self::method() ) : ?><strong style="color:#8A5A00"><?php esc_html_e( 'No extra check is set, so anyone signed in as an allowed administrator can change files.', 'terra-firma' ); ?></strong> <a href="<?php echo esc_url( admin_url( 'admin.php?page=terra-firma-modules#module-file_manager' ) ); ?>"><?php esc_html_e( 'Add one', 'terra-firma' ); ?></a><?php endif; ?>
				<?php if ( TF_Files::read_only() ) : ?><strong><?php esc_html_e( 'Read-only mode: nothing can be changed.', 'terra-firma' ); ?></strong><?php elseif ( ! TF_Files::can_edit() ) : ?><strong><?php esc_html_e( 'DISALLOW_FILE_EDIT is set: files can’t be edited here.', 'terra-firma' ); ?></strong><?php endif; ?>
			</p>
		</div>
		<div class="tf-fm-modal" id="tf-fm-modal" hidden role="dialog" aria-modal="true" aria-labelledby="tf-fm-modal-title">
			<div class="tf-fm-dialog">
				<div class="tf-fm-dialog-head">
					<div class="tf-grow"><strong id="tf-fm-modal-title"></strong><div class="tf-small tf-muted tf-fm-modal-sub"></div></div>
					<div class="tf-row tf-fm-modal-actions" style="gap:6px"></div>
					<button class="tf-btn tf-btn-sm tf-fm-close" type="button" aria-label="<?php esc_attr_e( 'Close', 'terra-firma' ); ?>">✕</button>
				</div>
				<div class="tf-fm-dialog-body"></div>
			</div>
		</div>
		<?php
		$this->styles();
	}

	private function styles() {
		?>
		<style>
			.tf-fm [hidden], .tf-fm-modal [hidden] { display: none !important; }
			.tf-fm-top { gap: 10px; }
			.tf-fm-crumbs { font-size: 15px; display: flex; flex-wrap: wrap; gap: 4px; align-items: center; min-width: 0; }
			.tf-fm-crumbs a { text-decoration: none; font-weight: 600; }
			.tf-fm-crumbs .sep { color: var(--tf-muted); }
			.tf-fm-tools { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
			.tf-fm-search .tf-input { height: 34px; width: 260px; min-width: 0; }
			.tf-fm-bar { padding-top: 10px; padding-bottom: 10px; }
			.tf-fm-table td { vertical-align: middle; padding-top: 8px; padding-bottom: 8px; }
			.tf-fm-table tr:hover td { background: #F7F9F7; }
			.tf-fm-table tr.is-sel td { background: var(--tf-accent-bg, #EAF3EE); }
			.tf-fm-name { display: flex; align-items: center; gap: 10px; min-width: 0; }
			.tf-fm-name a, .tf-fm-name button.tf-fm-open { font-weight: 600; text-decoration: none; background: none; border: 0; padding: 0; cursor: pointer; color: var(--tf-ink); font-size: 14px; text-align: left; word-break: break-all; }
			.tf-fm-name a:hover, .tf-fm-name button.tf-fm-open:hover { color: var(--tf-accent); text-decoration: underline; }
			.tf-fm-ico { width: 22px; text-align: center; flex: none; }
			.tf-fm-cb { width: 28px; padding-right: 0 !important; }
			.tf-fm-acts { white-space: nowrap; text-align: right; }
			.tf-fm-acts button { background: none; border: 0; color: var(--tf-accent); cursor: pointer; font-size: 13px; padding: 2px 6px; }
			.tf-fm-acts button:hover { text-decoration: underline; }
			.tf-fm-acts button.is-danger { color: #B3261E; }
			.tf-fm-status:not(:empty) { padding: 10px 24px; border-top: 1px solid var(--tf-line-soft); }
			.tf-fm-status.is-bad { color: #B3261E; }
			.tf-fm-drop { padding: 28px; margin: 12px 24px; border: 2px dashed var(--tf-accent); border-radius: 10px; text-align: center; font-weight: 600; color: var(--tf-accent); }
			.tf-fm-pill { font-size: 11px; padding: 1px 6px; border-radius: 6px; background: #FBEAE8; color: #5E1612; }
			.tf-fm-modal { position: fixed; inset: 0; background: rgba(20, 24, 22, .55); z-index: 100000; display: flex; align-items: center; justify-content: center; padding: 24px; }
			.tf-fm-modal[hidden] { display: none; }
			.tf-fm-dialog { background: #fff; border-radius: 12px; width: min(1200px, 100%); max-height: calc(100vh - 48px); display: flex; flex-direction: column; overflow: hidden; box-shadow: 0 20px 60px rgba(0,0,0,.3); }
			.tf-fm-dialog-head { display: flex; gap: 12px; align-items: center; padding: 14px 18px; border-bottom: 1px solid var(--tf-line-soft); }
			.tf-fm-dialog-body { overflow: auto; min-height: 200px; }
			.tf-fm-dialog-body .CodeMirror { height: calc(100vh - 190px); font-size: 13px; }
			.tf-fm-dialog-body img { max-width: 100%; display: block; margin: 20px auto; }
			.tf-fm-dialog-body .tf-table { min-width: 0; }
			.tf-fm-lint { background: #FBEAE8; color: #5E1612; padding: 10px 18px; font-size: 13px; }
			@media (max-width: 782px) { .tf-fm-hide { display: none; } .tf-fm-search .tf-input { width: 100%; } }
		</style>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* AJAX                                                                */
	/* ------------------------------------------------------------------ */

	private function ajax_guard() {
		if ( ! self::allowed() || ! check_ajax_referer( 'tf_fm', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'terra-firma' ) ), 403 );
		}
		if ( ! self::unlocked() ) {
			wp_send_json_error( array( 'message' => __( 'The file manager locked itself. Reload the page to unlock it again.', 'terra-firma' ), 'locked' => true ), 401 );
		}
	}

	private function out( $res ) {
		if ( is_wp_error( $res ) ) {
			wp_send_json_error( array( 'message' => $res->get_error_message(), 'data' => $res->get_error_data() ) );
		}
		wp_send_json_success( $res );
	}

	public function ajax() {
		$this->ajax_guard();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in ajax_guard().
		$p     = function ( $k, $d = '' ) {
			return isset( $_POST[ $k ] ) ? wp_unslash( $_POST[ $k ] ) : $d; // phpcs:ignore
		};
		$op    = sanitize_key( (string) $p( 'op' ) );
		$path  = (string) $p( 'path' );
		$paths = array_map( 'strval', (array) json_decode( (string) $p( 'paths', '[]' ), true ) );
		// phpcs:enable
		switch ( $op ) {
			case 'list':
				$this->out( TF_Files::listing( $path ) );
				break;
			case 'read':
				$r = TF_Files::read( $path );
				if ( ! is_wp_error( $r ) ) {
					TF_Files::log( 'view', $r['path'] );
					$r['versions'] = TF_Files::versions( $r['path'] );
				}
				$this->out( $r );
				break;
			case 'save':
				$this->out( TF_Files::save( $path, (string) $p( 'content' ), (int) $p( 'mtime', 0 ) ) );
				break;
			case 'version':
				$this->out( array( 'content' => TF_Files::version_content( $path, (string) $p( 'id' ) ) ) );
				break;
			case 'newdir':
			case 'newfile':
				$this->out( TF_Files::create( $path, (string) $p( 'name' ), 'newdir' === $op ? 'dir' : 'file' ) );
				break;
			case 'rename':
				$this->out( TF_Files::rename( $path, (string) $p( 'name' ) ) );
				break;
			case 'move':
			case 'copy':
				$this->out( TF_Files::transfer( $paths, (string) $p( 'dest' ), 'copy' === $op ) );
				break;
			case 'delete':
				$this->out( TF_Files::delete( $paths ) );
				break;
			case 'zip':
				$this->out( TF_Files::zip( $paths, $path, (string) $p( 'name' ) ) );
				break;
			case 'unzip':
				$this->out( TF_Files::unzip( $path ) );
				break;
			case 'search':
				$this->out( TF_Files::search( $path, (string) $p( 'q' ) ) );
				break;
			case 'trash':
				$this->out( array( 'items' => TF_Files::trash_list(), 'days' => (int) self::opt( 'trash_days', 30 ) ) );
				break;
			case 'restore':
				$this->out( TF_Files::restore( (string) $p( 'id' ) ) );
				break;
			case 'empty_trash':
				$this->out( array( 'removed' => TF_Files::empty_trash( $paths ? $paths : null ) ) );
				break;
			case 'activity':
				$this->out( array( 'items' => TF_Files::read_log( 150 ) ) );
				break;
			case 'ping':
				$this->out( array( 'until' => self::unlocked_until() ) );
				break;
			default:
				wp_send_json_error( array( 'message' => 'Unknown action.' ) );
		}
	}

	public function ajax_upload() {
		$this->ajax_guard();
		$dir = isset( $_POST['path'] ) ? (string) wp_unslash( $_POST['path'] ) : ''; // phpcs:ignore
		$ow  = ! empty( $_POST['overwrite'] ); // phpcs:ignore
		if ( empty( $_FILES['file'] ) ) { // phpcs:ignore
			wp_send_json_error( array( 'message' => __( 'No file received.', 'terra-firma' ) ) );
		}
		$this->out( TF_Files::upload( $dir, $_FILES['file'], $ow ) ); // phpcs:ignore
	}

	/** Stream a file (or a folder / several items as a zip). ?inline=1 shows images in the browser. */
	public function download() {
		if ( ! self::allowed() || ! self::unlocked() ) {
			wp_die( esc_html__( 'The file manager is locked.', 'terra-firma' ) );
		}
		check_admin_referer( 'tf_fm_download' );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$paths = isset( $_GET['paths'] ) ? array_map( 'strval', (array) json_decode( (string) wp_unslash( $_GET['paths'] ), true ) ) : array();
		if ( isset( $_GET['path'] ) ) {
			$paths = array( (string) wp_unslash( $_GET['path'] ) );
		}
		$inline = ! empty( $_GET['inline'] );
		// phpcs:enable
		$single = 1 === count( $paths ) ? TF_Files::existing( $paths[0] ) : null;
		nocache_headers();
		if ( $single && ! is_wp_error( $single ) && is_file( $single ) ) {
			$name = basename( $single );
			$type = wp_check_filetype( $name );
			$img  = $inline && preg_match( '#^image/(png|jpe?g|gif|webp|avif|x-icon|vnd\.microsoft\.icon)$#', (string) $type['type'] );
			header( 'Content-Type: ' . ( $img ? $type['type'] : 'application/octet-stream' ) );
			header( 'Content-Disposition: ' . ( $img ? 'inline' : 'attachment' ) . '; filename="' . str_replace( '"', '', $name ) . '"' );
			header( 'Content-Length: ' . filesize( $single ) );
			header( 'X-Content-Type-Options: nosniff' );
			header( "Content-Security-Policy: default-src 'none'; img-src 'self'; sandbox" );
			if ( ! $inline ) {
				TF_Files::log( 'download', TF_Files::rel( $single ) );
			}
			readfile( $single ); // phpcs:ignore
			exit;
		}
		if ( ! class_exists( 'ZipArchive' ) ) {
			wp_die( esc_html__( 'This server can’t make zip files.', 'terra-firma' ) );
		}
		$tmp = wp_tempnam( 'tf-files' );
		$zip = new ZipArchive();
		$zip->open( $tmp, ZipArchive::OVERWRITE );
		$names = array();
		foreach ( $paths as $rel ) {
			$abs = TF_Files::existing( $rel );
			if ( ! is_wp_error( $abs ) && $abs !== TF_Files::root() ) {
				TF_Files::zip_add( $zip, $abs, basename( $abs ) );
				$names[] = basename( $abs );
			}
		}
		$zip->close();
		if ( ! $names ) {
			@unlink( $tmp ); // phpcs:ignore
			wp_die( esc_html__( 'Nothing to download.', 'terra-firma' ) );
		}
		TF_Files::log( 'download', implode( ', ', $paths ), __( 'as zip', 'terra-firma' ) );
		$fname = ( 1 === count( $names ) ? $names[0] : 'files' ) . '-' . gmdate( 'Ymd' ) . '.zip';
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . str_replace( '"', '', $fname ) . '"' );
		header( 'Content-Length: ' . filesize( $tmp ) );
		readfile( $tmp ); // phpcs:ignore
		@unlink( $tmp ); // phpcs:ignore
		exit;
	}
}

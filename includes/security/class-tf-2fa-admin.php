<?php
/**
 * Terra Firma → Two-factor: the rollout wizard (who, which methods, deadline, telling the team)
 * and, once launched, the progress dashboard with reminders, 24-hour passes and resets.
 */

defined( 'ABSPATH' ) || exit;

class TF_2FA_Admin {

	const PAGE = 'terra-firma-2fa';

	private $hook = '';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ), 23 );
		add_action( 'admin_head', array( $this, 'hide_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_tf_2fa_launch', array( $this, 'launch' ) );
		add_action( 'admin_post_tf_2fa_admin', array( $this, 'action' ) );
		add_action( 'wp_ajax_tf_2fa_twilio_test', array( $this, 'ajax_test' ) );
	}

	public function menu() {
		$this->hook = add_submenu_page( 'terra-firma', __( 'Two-factor ‹ Terra Firma', 'terra-firma' ), __( 'Two-factor', 'terra-firma' ), 'manage_options', self::PAGE, array( $this, 'render' ) );
	}

	/** Only list it in the sidebar once the module is on; the module card links to it either way. */
	public function hide_menu() {
		if ( ! TF_Settings::is_on( TF_2FA::MOD ) ) {
			remove_submenu_page( 'terra-firma', self::PAGE );
		}
	}

	public function assets( $hook ) {
		if ( $hook === $this->hook ) {
			TF_Admin::enqueue_shell();
		}
	}

	private function guard( $nonce ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ) );
		}
		check_admin_referer( $nonce );
	}

	private function back( $args ) {
		wp_safe_redirect( TF_2FA::dashboard_url( $args ) );
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Actions                                                             */
	/* ------------------------------------------------------------------ */

	public function ajax_test() {
		check_ajax_referer( 'tf_2fa_launch' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'terra-firma' ) ) );
		}
		foreach ( array( 'twilio_sid', 'twilio_token', 'twilio_service' ) as $k ) {
			TF_2FA::$override[ $k ] = isset( $_POST[ $k ] ) ? sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) : '';
		}
		$r = TF_2FA::twilio_test();
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( array( 'message' => $r->get_error_message() ) );
		}
		wp_send_json_success( array( 'message' => $r ) );
	}

	public function launch() {
		$this->guard( 'tf_2fa_launch' );
		$in    = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each field is sanitized by the module's field rules below.
		$staff = array_keys( TF_2FA::staff_roles() );
		$raw   = array(
			'roles_allowed'   => $staff,
			'roles_required'  => array_values( array_intersect( (array) ( $in['roles_required'] ?? array() ), $staff ) ),
			'allow_passkey'   => ! empty( $in['allow_passkey'] ),
			'passkey_login'   => ! empty( $in['passkey_login'] ),
			'allow_sms'       => ! empty( $in['allow_sms'] ),
			'allow_email'     => ! empty( $in['allow_email'] ),
			'admins_app_only' => ! empty( $in['admins_app_only'] ),
			'twilio_sid'      => (string) ( $in['twilio_sid'] ?? '' ),
			'twilio_token'    => (string) ( $in['twilio_token'] ?? '' ),
			'twilio_service'  => (string) ( $in['twilio_service'] ?? '' ),
			'start'           => preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $in['start'] ?? '' ) ) ? $in['start'] : '',
			'grace'           => (int) ( $in['grace'] ?? 14 ),
			'remember_days'   => (int) ( $in['remember_days'] ?? 30 ),
			'reminders'       => ! empty( $in['reminders'] ),
		);
		TF_Settings::save_module( TF_2FA::MOD, $raw, true );

		$r            = TF_2FA::rollout();
		$r['launched'] = ! empty( $r['launched'] ) ? $r['launched'] : time();
		$r['subject'] = sanitize_text_field( (string) ( $in['subject'] ?? '' ) );
		$r['body']    = sanitize_textarea_field( (string) ( $in['body'] ?? '' ) );
		update_option( TF_2FA::ROLLOUT, $r, false );

		$sent = 0;
		if ( ! empty( $in['announce'] ) ) {
			foreach ( TF_2FA::required_users() as $u ) {
				if ( 'done' !== TF_2FA::status( $u ) && TF_2FA::send_announcement( $u ) ) {
					++$sent;
				}
			}
			$r['announced'] = time();
			update_option( TF_2FA::ROLLOUT, $r, false );
		}
		/* translators: %d: people emailed */
		$msg = $sent ? sprintf( _n( 'Rollout saved. %d person was emailed.', 'Rollout saved. %d people were emailed.', $sent, 'terra-firma' ), $sent ) : __( 'Rollout saved.', 'terra-firma' );
		$this->back( array( 'tf_msg' => rawurlencode( $msg ) ) );
	}

	public function action() {
		$this->guard( 'tf_2fa_admin' );
		$do  = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$uid = isset( $_POST['user'] ) ? (int) $_POST['user'] : 0;
		$u   = $uid ? get_userdata( $uid ) : null;
		$msg = '';
		switch ( $do ) {
			case 'remind':
				if ( $u ) {
					TF_2FA::send_reminder( $u );
					/* translators: %s: name */
					$msg = sprintf( __( 'Reminder sent to %s.', 'terra-firma' ), $u->display_name );
				}
				break;
			case 'remind_all':
				$n = 0;
				foreach ( TF_2FA::required_users() as $x ) {
					if ( in_array( TF_2FA::status( $x ), array( 'grace', 'upcoming', 'overdue', 'pass' ), true ) && TF_2FA::send_reminder( $x ) ) {
						++$n;
					}
				}
				/* translators: %d: count */
				$msg = sprintf( _n( 'Reminder sent to %d person.', 'Reminder sent to %d people.', $n, 'terra-firma' ), $n );
				break;
			case 'pass':
				if ( $u ) {
					TF_2FA::grant_pass( $uid );
					/* translators: %s: name */
					$msg = sprintf( __( '%s can use the dashboard for the next 24 hours, and has been emailed.', 'terra-firma' ), $u->display_name );
				}
				break;
			case 'reset':
				if ( $u ) {
					TF_2FA::reset( $uid );
					/* translators: %s: name */
					$msg = sprintf( __( 'Two-step sign-in was reset for %s.', 'terra-firma' ), $u->display_name );
				}
				break;
			case 'stop':
				TF_Settings::save_module( TF_2FA::MOD, array( 'roles_required' => array() ) );
				$msg = __( 'Nobody is required to use two-step sign-in now. People who set it up keep it.', 'terra-firma' );
				break;
		}
		$this->back( array( 'tf_msg' => rawurlencode( $msg ) ) );
	}

	/* ------------------------------------------------------------------ */
	/* Page                                                                */
	/* ------------------------------------------------------------------ */

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$admin = TF_Admin::$instance;
		if ( $admin ) {
			$admin->shell_start( self::PAGE );
		}
		$this->css();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$msg  = isset( $_GET['tf_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['tf_msg'] ) ) : '';
		$edit = ! empty( $_GET['edit'] );
		// phpcs:enable
		if ( $msg ) {
			echo '<div class="notice notice-success is-dismissible tf-keep"><p>' . esc_html( $msg ) . '</p></div>';
		}
		$launched = ! empty( TF_2FA::rollout()['launched'] ) && TF_Settings::is_on( TF_2FA::MOD );
		if ( $launched && ! $edit ) {
			$this->dashboard();
		} else {
			$this->wizard( $launched );
		}
		if ( $admin ) {
			$admin->shell_end();
		}
	}

	private function css() {
		?>
		<style>
			.tfw{max-width:980px}.tfw-head{display:flex;align-items:flex-end;justify-content:space-between;gap:16px;margin:6px 0 18px}.tfw-head h2{font-size:22px;margin:0}.tfw-head p{margin:4px 0 0;color:#50575e}
			.tfw-steps{display:flex;gap:6px;margin:0 0 18px;padding:0;list-style:none;flex-wrap:wrap}.tfw-steps li{display:flex;align-items:center;gap:8px;padding:8px 14px 8px 8px;border-radius:999px;background:#fff;border:1px solid #e2e4e7;font-weight:600;font-size:13px;color:#646970;cursor:pointer}
			.tfw-steps li b{width:24px;height:24px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;background:#f0f0f1;font-size:12px}.tfw-steps li.is-on{border-color:#1d2327;color:#1d2327}.tfw-steps li.is-on b{background:#1d2327;color:#fff}.tfw-steps li.is-done b{background:#2e7d4f;color:#fff}
			.tfw-panel{background:#fff;border:1px solid #e2e4e7;border-radius:14px;padding:26px 28px}.tfw-panel[hidden]{display:none}.tfw-panel h3{font-size:19px;margin:0 0 6px}.tfw-panel>p.tfw-sub{color:#50575e;margin:0 0 20px;font-size:14px;max-width:680px}
			.tfw-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:12px}.tfw-opt{display:flex;gap:12px;align-items:flex-start;border:1px solid #e2e4e7;border-radius:12px;padding:14px 16px;cursor:pointer}.tfw-opt:has(input:checked){border-color:#2e7d4f;box-shadow:0 0 0 1px #2e7d4f;background:#f6fbf7}
			.tfw-opt input{margin-top:3px}.tfw-opt strong{display:block;font-size:14px}.tfw-opt span{display:block;color:#646970;font-size:12.5px;margin-top:2px;line-height:1.4}.tfw-opt.is-locked{opacity:.7;cursor:default}
			.tfw-note{background:#f6f7f7;border-radius:10px;padding:12px 14px;font-size:13px;color:#3c434a;margin-top:16px}.tfw-note.is-warn{background:#fcf9e8}
			.tfw-fields{display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:14px 18px;margin-top:14px}.tfw-fields label{display:block;font-weight:600;font-size:13px;margin-bottom:4px}.tfw-fields input,.tfw-fields select,.tfw-panel textarea{width:100%;min-height:38px;border-radius:8px}
			.tfw-twilio{border:1px dashed #c3c4c7;border-radius:12px;padding:16px;margin-top:14px}.tfw-twilio[hidden]{display:none}
			.tfw-foot{display:flex;align-items:center;gap:10px;margin-top:18px}.tfw-foot [hidden]{display:none!important}.tfw-foot .tfw-next,.tfw-foot .tfw-launch{margin-left:auto}.tfw-review dt{font-weight:600;margin-top:12px}.tfw-review dd{margin:2px 0 0;color:#3c434a}
			.tfw-stats{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin-bottom:16px}.tfw-stat{background:#fff;border:1px solid #e2e4e7;border-radius:12px;padding:16px}.tfw-stat b{display:block;font-size:28px;line-height:1.1}.tfw-stat span{color:#646970;font-size:13px}
			.tfw-bar{height:8px;border-radius:999px;background:#f0f0f1;overflow:hidden;margin:4px 0 18px}.tfw-bar i{display:block;height:100%;background:#2e7d4f}
			.tfw-table{width:100%;border-collapse:collapse;background:#fff;border:1px solid #e2e4e7;border-radius:12px;overflow:hidden}.tfw-table th,.tfw-table td{text-align:left;padding:11px 14px;border-bottom:1px solid #f0f0f1;font-size:13.5px;vertical-align:middle}.tfw-table th{font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:#646970}
			.tfw-pill{display:inline-block;border-radius:999px;padding:2px 9px;font-size:12px;font-weight:600}.tfw-pill.done{background:#e7f6ec;color:#116329}.tfw-pill.grace,.tfw-pill.upcoming{background:#fcf3d6;color:#7a5a00}.tfw-pill.overdue{background:#fcebec;color:#a1232b}.tfw-pill.pass{background:#efe9fb;color:#5b3fb0}.tfw-pill.off{background:#f0f0f1;color:#50575e}
			.tfw-acts{display:flex;gap:6px;flex-wrap:wrap}.tfw-acts form{margin:0}.tfw-ask{color:#a1232b;font-weight:600;font-size:12px}
			@media(max-width:782px){.tfw-stats{grid-template-columns:repeat(2,1fr)}}
		</style>
		<?php
	}

	private function wizard( $launched ) {
		$staff    = TF_2FA::staff_roles();
		$members  = TF_2FA::member_roles();
		$required = (array) TF_2FA::opt( 'roles_required', array() );
		$counts   = count_users();
		$counts   = (array) ( $counts['avail_roles'] ?? array() );
		$r        = TF_2FA::rollout();
		$def      = TF_2FA::default_announcement();
		$has_tok  = '' !== (string) TF_2FA::opt( 'twilio_token', '' );
		$step_t   = array( __( 'Who', 'terra-firma' ), __( 'Sign-in methods', 'terra-firma' ), __( 'Deadline', 'terra-firma' ), __( 'Tell your team', 'terra-firma' ), __( 'Review', 'terra-firma' ) );
		if ( ! $launched && ! $required ) {
			$required = array_values( array_intersect( array( 'administrator', 'editor', 'shop_manager' ), array_keys( $staff ) ) );
		}
		?>
		<div class="tfw">
			<div class="tfw-head">
				<div>
					<h2><?php echo $launched ? esc_html__( 'Change the two-factor rollout', 'terra-firma' ) : esc_html__( 'Roll out two-step sign-in', 'terra-firma' ); ?></h2>
					<p><?php esc_html_e( 'Five quick steps. Nothing changes for anyone until you press Launch on the last one.', 'terra-firma' ); ?></p>
				</div>
				<?php if ( $launched ) : ?>
					<a class="tf-btn" href="<?php echo esc_url( TF_2FA::dashboard_url() ); ?>"><?php esc_html_e( 'Back to progress', 'terra-firma' ); ?></a>
				<?php endif; ?>
			</div>
			<ol class="tfw-steps">
				<?php foreach ( $step_t as $i => $t ) : ?>
					<li data-go="<?php echo (int) $i; ?>" class="<?php echo 0 === $i ? 'is-on' : ''; ?>"><b><?php echo (int) $i + 1; ?></b><?php echo esc_html( $t ); ?></li>
				<?php endforeach; ?>
			</ol>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="tfw-form">
				<?php wp_nonce_field( 'tf_2fa_launch' ); ?>
				<input type="hidden" name="action" value="tf_2fa_launch" />

				<section class="tfw-panel" data-step="0">
					<h3><?php esc_html_e( 'Who has to use it?', 'terra-firma' ); ?></h3>
					<p class="tfw-sub"><?php esc_html_e( 'Pick the roles that must turn on two-step sign-in. Only roles that work on the site are listed; anyone else can still turn it on for themselves.', 'terra-firma' ); ?></p>
					<div class="tfw-grid">
						<?php foreach ( $staff as $slug => $name ) : ?>
							<label class="tfw-opt"><input type="checkbox" name="roles_required[]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, $required, true ) ); ?> data-label="<?php echo esc_attr( $name ); ?>" />
								<div><strong><?php echo esc_html( $name ); ?></strong><span>
								<?php
								$n = (int) ( $counts[ $slug ] ?? 0 );
								/* translators: %d: users */
								echo esc_html( sprintf( _n( '%d person', '%d people', $n, 'terra-firma' ), $n ) );
								?>
								</span></div></label>
						<?php endforeach; ?>
					</div>
					<?php if ( $members ) : ?>
						<div class="tfw-note">
							<strong><?php esc_html_e( 'Members never get two-step sign-in.', 'terra-firma' ); ?></strong>
							<?php
							$list = array();
							foreach ( $members as $slug => $name ) {
								$list[] = $name . ' (' . (int) ( $counts[ $slug ] ?? 0 ) . ')';
							}
							/* translators: %s: roles */
							echo esc_html( sprintf( __( 'These roles are left out automatically: %s.', 'terra-firma' ), implode( ', ', $list ) ) );
							?>
						</div>
					<?php endif; ?>
				</section>

				<section class="tfw-panel" data-step="1" hidden>
					<h3><?php esc_html_e( 'How can people get their code?', 'terra-firma' ); ?></h3>
					<p class="tfw-sub"><?php esc_html_e( 'People can set up more than one; at sign-in they’re asked for their main one, with “use another way” links for the rest. Everyone also gets 10 one-time backup codes.', 'terra-firma' ); ?></p>
					<div class="tfw-grid">
						<label class="tfw-opt"><input type="checkbox" name="allow_passkey" value="1" <?php checked( TF_2FA::opt( 'allow_passkey', true ) ); ?> <?php disabled( ! TF_Passkey::available() ); ?> /><div><strong><?php esc_html_e( 'Passkey', 'terra-firma' ); ?></strong><span><?php echo TF_Passkey::available() ? esc_html__( 'Face ID, Touch ID, Windows Hello, a phone or a security key. Strongest and easiest: nothing to type, can’t be phished. Free.', 'terra-firma' ) : esc_html__( 'Needs the site to run on HTTPS.', 'terra-firma' ); ?></span></div></label>
						<label class="tfw-opt is-locked"><input type="checkbox" checked disabled /><div><strong><?php esc_html_e( 'Authenticator app', 'terra-firma' ); ?></strong><span><?php esc_html_e( 'Google or Microsoft Authenticator, 1Password, Authy. Free, works offline, most secure. Always on.', 'terra-firma' ); ?></span></div></label>
						<label class="tfw-opt"><input type="checkbox" name="allow_sms" value="1" class="tfw-sms" <?php checked( TF_2FA::opt( 'allow_sms', false ) ); ?> /><div><strong><?php esc_html_e( 'Text message', 'terra-firma' ); ?></strong><span><?php esc_html_e( 'Codes by SMS through your Twilio account. Easiest for non-technical staff; each text costs a little.', 'terra-firma' ); ?></span></div></label>
						<label class="tfw-opt"><input type="checkbox" name="allow_email" value="1" <?php checked( TF_2FA::opt( 'allow_email', false ) ); ?> /><div><strong><?php esc_html_e( 'Email', 'terra-firma' ); ?></strong><span><?php esc_html_e( 'Codes by email. Free, but only as safe as each person’s inbox. Allow only if your organisation is comfortable with that.', 'terra-firma' ); ?></span></div></label>
					</div>
					<label class="tfw-opt" style="margin-top:12px"><input type="checkbox" name="passkey_login" value="1" <?php checked( TF_2FA::opt( 'passkey_login', true ) ); ?> /><div><strong><?php esc_html_e( 'Let people sign in with just their passkey', 'terra-firma' ); ?></strong><span><?php esc_html_e( 'Adds “Sign in with a passkey” to the login screen and offers saved passkeys in the username box. A passkey already counts as two steps (the device plus Face ID, fingerprint or PIN), so no password is needed.', 'terra-firma' ); ?></span></div></label>
					<label class="tfw-opt" style="margin-top:12px"><input type="checkbox" name="admins_app_only" value="1" <?php checked( TF_2FA::opt( 'admins_app_only', true ) ); ?> /><div><strong><?php esc_html_e( 'Administrators must use a passkey or the authenticator app', 'terra-firma' ); ?></strong><span><?php esc_html_e( 'Recommended. Phone numbers can be hijacked (SIM swap) and inboxes can be broken into; administrator accounts can change everything.', 'terra-firma' ); ?></span></div></label>
					<div class="tfw-twilio" <?php echo TF_2FA::opt( 'allow_sms', false ) ? '' : 'hidden'; ?>>
						<strong><?php esc_html_e( 'Connect Twilio Verify', 'terra-firma' ); ?></strong>
						<p class="description" style="margin:4px 0 0"><?php esc_html_e( 'In the Twilio Console: copy the Account SID and Auth Token from the dashboard, then go to Verify → Services, create a service named after your organisation, and copy its Service SID (starts with VA). Twilio sends from its own registered numbers, so there’s no carrier registration to do.', 'terra-firma' ); ?> <a href="https://console.twilio.com/us1/develop/verify/services" target="_blank" rel="noopener"><?php esc_html_e( 'Open Twilio Verify ↗', 'terra-firma' ); ?></a></p>
						<div class="tfw-fields">
							<div><label for="tfw-sid"><?php esc_html_e( 'Account SID', 'terra-firma' ); ?></label><input id="tfw-sid" name="twilio_sid" value="<?php echo esc_attr( (string) TF_2FA::opt( 'twilio_sid', '' ) ); ?>" placeholder="AC…" autocomplete="off" /></div>
							<div><label for="tfw-tok"><?php esc_html_e( 'Auth Token', 'terra-firma' ); ?></label><input id="tfw-tok" type="password" name="twilio_token" value="" placeholder="<?php echo esc_attr( $has_tok ? __( 'Saved — leave blank to keep', 'terra-firma' ) : '' ); ?>" autocomplete="new-password" /></div>
							<div><label for="tfw-svc"><?php esc_html_e( 'Verify Service SID', 'terra-firma' ); ?></label><input id="tfw-svc" name="twilio_service" value="<?php echo esc_attr( (string) TF_2FA::opt( 'twilio_service', '' ) ); ?>" placeholder="VA…" autocomplete="off" /></div>
						</div>
						<p style="margin:12px 0 0"><button type="button" class="tf-btn tfw-test"><?php esc_html_e( 'Test connection', 'terra-firma' ); ?></button> <span class="tfw-test-out" aria-live="polite"></span></p>
						<p class="description" style="margin-top:8px"><?php esc_html_e( 'Terra Firma limits each number to 5 texts an hour to stop abuse. In Twilio, turn on Fraud Guard and allow only the countries your team is in (Verify → Settings → Geo permissions).', 'terra-firma' ); ?></p>
					</div>
				</section>

				<section class="tfw-panel" data-step="2" hidden>
					<h3><?php esc_html_e( 'When does it become required?', 'terra-firma' ); ?></h3>
					<p class="tfw-sub"><?php esc_html_e( 'From the start date, each person sees a countdown and gets reminders. When their time is up they can’t use the dashboard until it’s on. If someone gets stuck, an administrator can give them a 24-hour pass from the progress page.', 'terra-firma' ); ?></p>
					<div class="tfw-fields">
						<div><label for="tfw-start"><?php esc_html_e( 'Start date', 'terra-firma' ); ?></label><input id="tfw-start" type="date" name="start" value="<?php echo esc_attr( (string) TF_2FA::opt( 'start', '' ) ? (string) TF_2FA::opt( 'start', '' ) : wp_date( 'Y-m-d' ) ); ?>" /></div>
						<div><label for="tfw-grace"><?php esc_html_e( 'Days to set it up', 'terra-firma' ); ?></label>
							<select id="tfw-grace" name="grace">
								<?php foreach ( array( 0 => __( 'None — required right away', 'terra-firma' ), 3 => '3', 7 => '7', 14 => '14', 21 => '21', 30 => '30' ) as $v => $l ) : ?>
									<option value="<?php echo (int) $v; ?>" <?php selected( (int) TF_2FA::opt( 'grace', 14 ), $v ); ?>><?php echo esc_html( is_int( $l ) || ctype_digit( (string) $l ) ? sprintf( /* translators: %s: days */ __( '%s days', 'terra-firma' ), $l ) : $l ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
						<div><label for="tfw-rem"><?php esc_html_e( 'Remember a trusted device for', 'terra-firma' ); ?></label>
							<select id="tfw-rem" name="remember_days">
								<?php foreach ( array( 0 => __( 'Never — ask every time', 'terra-firma' ), 7 => '7', 14 => '14', 30 => '30', 60 => '60' ) as $v => $l ) : ?>
									<option value="<?php echo (int) $v; ?>" <?php selected( (int) TF_2FA::opt( 'remember_days', 30 ), $v ); ?>><?php echo esc_html( ctype_digit( (string) $l ) ? sprintf( /* translators: %s: days */ __( '%s days', 'terra-firma' ), $l ) : $l ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
					</div>
					<p class="tfw-note"><span class="tfw-deadline"></span> <?php esc_html_e( 'People added later get the same number of days from the day their account is created.', 'terra-firma' ); ?></p>
				</section>

				<section class="tfw-panel" data-step="3" hidden>
					<h3><?php esc_html_e( 'Tell your team', 'terra-firma' ); ?></h3>
					<p class="tfw-sub"><?php esc_html_e( 'An email goes to everyone who still needs to set it up. You can use {name}, {site}, {deadline} and {login_link}.', 'terra-firma' ); ?></p>
					<label class="tfw-opt" style="margin-bottom:12px"><input type="checkbox" name="announce" value="1" <?php checked( empty( $r['announced'] ) ); ?> /><div><strong><?php esc_html_e( 'Email the announcement when I launch', 'terra-firma' ); ?></strong><span><?php echo ! empty( $r['announced'] ) ? esc_html( sprintf( /* translators: %s: date */ __( 'Last sent %s.', 'terra-firma' ), wp_date( get_option( 'date_format' ), (int) $r['announced'] ) ) ) : esc_html__( 'Sent through your site’s mailer.', 'terra-firma' ); ?></span></div></label>
					<div class="tfw-fields" style="grid-template-columns:1fr">
						<div><label for="tfw-sub"><?php esc_html_e( 'Subject', 'terra-firma' ); ?></label><input id="tfw-sub" name="subject" value="<?php echo esc_attr( (string) ( $r['subject'] ?? '' ) ? $r['subject'] : $def['subject'] ); ?>" /></div>
						<div><label for="tfw-body"><?php esc_html_e( 'Message', 'terra-firma' ); ?></label><textarea id="tfw-body" name="body" rows="11"><?php echo esc_textarea( (string) ( $r['body'] ?? '' ) ? $r['body'] : $def['body'] ); ?></textarea></div>
					</div>
					<label class="tfw-opt" style="margin-top:12px"><input type="checkbox" name="reminders" value="1" <?php checked( TF_2FA::opt( 'reminders', true ) ); ?> /><div><strong><?php esc_html_e( 'Send reminders 7, 3 and 1 days before each person’s deadline', 'terra-firma' ); ?></strong><span><?php esc_html_e( 'Only to people who haven’t set it up yet.', 'terra-firma' ); ?></span></div></label>
				</section>

				<section class="tfw-panel" data-step="4" hidden>
					<h3><?php esc_html_e( 'Ready to launch', 'terra-firma' ); ?></h3>
					<dl class="tfw-review"></dl>
					<p class="tfw-note is-warn"><?php esc_html_e( 'Before launching, set it up for your own account (Users → Two-step sign-in) so you can help others.', 'terra-firma' ); ?> <a href="<?php echo esc_url( TF_2FA::setup_url() ); ?>" target="_blank"><?php esc_html_e( 'Open my setup ↗', 'terra-firma' ); ?></a></p>
				</section>

				<div class="tfw-foot">
					<button type="button" class="tf-btn tfw-prev" hidden><?php esc_html_e( '← Back', 'terra-firma' ); ?></button>
					<button type="button" class="tf-btn tf-btn-primary tfw-next"><?php esc_html_e( 'Next →', 'terra-firma' ); ?></button>
					<button type="submit" class="tf-btn tf-btn-primary tfw-launch" hidden><?php echo $launched ? esc_html__( 'Save changes', 'terra-firma' ) : esc_html__( 'Launch', 'terra-firma' ); ?></button>
				</div>
			</form>
		</div>
		<script>
		( function () {
			var form = document.querySelector( '.tfw-form' ); if ( ! form ) { return; }
			var panels = form.querySelectorAll( '.tfw-panel' ), dots = document.querySelectorAll( '.tfw-steps li' ), cur = 0;
			var fmt = new Intl.DateTimeFormat( undefined, { dateStyle: 'long' } );
			function q( n ) { return form.querySelector( '[name="' + n + '"]' ); }
			function show( i ) {
				cur = Math.max( 0, Math.min( panels.length - 1, i ) );
				panels.forEach( function ( p, k ) { p.hidden = k !== cur; } );
				dots.forEach( function ( d, k ) { d.classList.toggle( 'is-on', k === cur ); d.classList.toggle( 'is-done', k < cur ); } );
				form.querySelector( '.tfw-prev' ).hidden = cur === 0;
				form.querySelector( '.tfw-next' ).hidden = cur === panels.length - 1;
				form.querySelector( '.tfw-launch' ).hidden = cur !== panels.length - 1;
				if ( cur === panels.length - 1 ) { review(); }
				deadline();
				window.scrollTo( { top: 0, behavior: 'smooth' } );
			}
			function deadline() {
				var s = q( 'start' ).value, g = parseInt( q( 'grace' ).value, 10 ) || 0, out = form.querySelector( '.tfw-deadline' );
				if ( ! s ) { out.textContent = ''; return null; }
				var d = new Date( s + 'T00:00:00' ); d.setDate( d.getDate() + g );
				out.textContent = <?php echo wp_json_encode( __( 'Current team members must have it on by', 'terra-firma' ) ); ?> + ' ' + fmt.format( d ) + '.';
				return fmt.format( d );
			}
			function review() {
				var roles = [].map.call( form.querySelectorAll( '[name="roles_required[]"]:checked' ), function ( c ) { return c.dataset.label; } );
				var m = [];
				if ( q( 'allow_passkey' ).checked ) { m.push( <?php echo wp_json_encode( __( 'Passkey', 'terra-firma' ) ); ?> + ( q( 'passkey_login' ).checked ? ' (' + <?php echo wp_json_encode( __( 'can sign in without a password', 'terra-firma' ) ); ?> + ')' : '' ) ); }
				m.push( <?php echo wp_json_encode( __( 'Authenticator app', 'terra-firma' ) ); ?> );
				if ( q( 'allow_sms' ).checked ) { m.push( <?php echo wp_json_encode( __( 'Text message', 'terra-firma' ) ); ?> ); }
				if ( q( 'allow_email' ).checked ) { m.push( <?php echo wp_json_encode( __( 'Email', 'terra-firma' ) ); ?> ); }
				var rows = [
					[ <?php echo wp_json_encode( __( 'Required for', 'terra-firma' ) ); ?>, roles.length ? roles.join( ', ' ) : <?php echo wp_json_encode( __( 'Nobody (optional for everyone)', 'terra-firma' ) ); ?> ],
					[ <?php echo wp_json_encode( __( 'Ways to get a code', 'terra-firma' ) ); ?>, m.join( ', ' ) + ( q( 'admins_app_only' ).checked ? ' — ' + <?php echo wp_json_encode( __( 'administrators: passkey or app only', 'terra-firma' ) ); ?> : '' ) ],
					[ <?php echo wp_json_encode( __( 'Deadline', 'terra-firma' ) ); ?>, deadline() || '—' ],
					[ <?php echo wp_json_encode( __( 'After the deadline', 'terra-firma' ) ); ?>, <?php echo wp_json_encode( __( 'Locked out of the dashboard until it’s on; administrators can give a 24-hour pass.', 'terra-firma' ) ); ?> ],
					[ <?php echo wp_json_encode( __( 'Trusted devices', 'terra-firma' ) ); ?>, q( 'remember_days' ).selectedOptions[0].textContent ],
					[ <?php echo wp_json_encode( __( 'Emails', 'terra-firma' ) ); ?>, ( q( 'announce' ).checked ? <?php echo wp_json_encode( __( 'Announcement at launch', 'terra-firma' ) ); ?> : <?php echo wp_json_encode( __( 'No announcement', 'terra-firma' ) ); ?> ) + ( q( 'reminders' ).checked ? ', ' + <?php echo wp_json_encode( __( 'reminders 7, 3 and 1 days before', 'terra-firma' ) ); ?> : '' ) ]
				];
				var dl = form.querySelector( '.tfw-review' ); dl.innerHTML = '';
				rows.forEach( function ( r ) { var t = document.createElement( 'dt' ); t.textContent = r[0]; var d = document.createElement( 'dd' ); d.textContent = r[1]; dl.appendChild( t ); dl.appendChild( d ); } );
			}
			form.querySelector( '.tfw-next' ).addEventListener( 'click', function () { show( cur + 1 ); } );
			form.querySelector( '.tfw-prev' ).addEventListener( 'click', function () { show( cur - 1 ); } );
			dots.forEach( function ( d ) { d.addEventListener( 'click', function () { show( parseInt( d.dataset.go, 10 ) ); } ); } );
			q( 'allow_sms' ).addEventListener( 'change', function () { form.querySelector( '.tfw-twilio' ).hidden = ! this.checked; } );
			[ 'start', 'grace' ].forEach( function ( n ) { q( n ).addEventListener( 'change', deadline ); } );
			form.querySelector( '.tfw-test' ).addEventListener( 'click', function () {
				var out = form.querySelector( '.tfw-test-out' ), fd = new FormData();
				fd.append( 'action', 'tf_2fa_twilio_test' ); fd.append( '_wpnonce', q( '_wpnonce' ).value );
				[ 'twilio_sid', 'twilio_token', 'twilio_service' ].forEach( function ( n ) { fd.append( n, q( n ).value ); } );
				out.textContent = <?php echo wp_json_encode( __( 'Checking…', 'terra-firma' ) ); ?>; out.style.color = '';
				fetch( ajaxurl, { method: 'POST', body: fd, credentials: 'same-origin' } ).then( function ( r ) { return r.json(); } ).then( function ( r ) {
					out.textContent = ( r.success ? '✓ ' : '✗ ' ) + ( r.data && r.data.message ? r.data.message : '' ); out.style.color = r.success ? '#116329' : '#a1232b';
				} ).catch( function () { out.textContent = '✗'; } );
			} );
			form.addEventListener( 'submit', function ( e ) {
				if ( q( 'allow_sms' ).checked && ( ! q( 'twilio_sid' ).value || ! q( 'twilio_service' ).value ) ) { e.preventDefault(); show( 1 ); alert( <?php echo wp_json_encode( __( 'Add your Twilio details, or untick Text message.', 'terra-firma' ) ); ?> ); }
			} );
			show( 0 );
		} )();
		</script>
		<?php
	}

	private function dashboard() {
		$users  = TF_2FA::required_users();
		$by     = array( 'done' => 0, 'grace' => 0, 'upcoming' => 0, 'overdue' => 0, 'pass' => 0 );
		$rows   = array();
		$labels = TF_2FA::labels();
		foreach ( $users as $u ) {
			$s = TF_2FA::status( $u );
			$by[ $s ] = ( $by[ $s ] ?? 0 ) + 1;
			$rows[]   = array( $u, $s );
		}
		$order = array( 'overdue' => 0, 'pass' => 1, 'grace' => 2, 'upcoming' => 3, 'off' => 4, 'done' => 5 );
		usort(
			$rows,
			function ( $a, $b ) use ( $order ) {
				return ( $order[ $a[1] ] ?? 9 ) <=> ( $order[ $b[1] ] ?? 9 );
			}
		);
		$total   = count( $users );
		$pct     = $total ? (int) round( 100 * $by['done'] / $total ) : 0;
		$methods = TF_2FA::opt( 'allow_passkey', true ) ? array( $labels['passkey'], $labels['app'] ) : array( $labels['app'] );
		if ( TF_2FA::opt( 'allow_sms', false ) ) {
			$methods[] = $labels['sms'] . ( TF_2FA::twilio_ready() ? '' : ' (' . __( 'Twilio not connected', 'terra-firma' ) . ')' );
		}
		if ( TF_2FA::opt( 'allow_email', false ) ) {
			$methods[] = $labels['email'];
		}
		$st_l = array(
			'done'     => __( 'On', 'terra-firma' ),
			'grace'    => __( 'Pending', 'terra-firma' ),
			'upcoming' => __( 'Not started', 'terra-firma' ),
			'overdue'  => __( 'Locked out', 'terra-firma' ),
			'pass'     => __( '24-hour pass', 'terra-firma' ),
			'off'      => '—',
		);
		$act = function ( $do, $uid, $label, $primary = false, $confirm = '' ) {
			return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( $confirm ? ' onsubmit="return confirm(' . esc_attr( wp_json_encode( $confirm ) ) . ')"' : '' ) . '>' . wp_nonce_field( 'tf_2fa_admin', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="tf_2fa_admin" /><input type="hidden" name="do" value="' . esc_attr( $do ) . '" /><input type="hidden" name="user" value="' . (int) $uid . '" /><button class="tf-btn tf-btn-sm' . ( $primary ? ' tf-btn-primary' : '' ) . '">' . esc_html( $label ) . '</button></form>';
		};
		?>
		<div class="tfw">
			<div class="tfw-head">
				<div>
					<h2><?php esc_html_e( 'Two-step sign-in rollout', 'terra-firma' ); ?></h2>
					<p>
						<?php
						echo esc_html( implode( ' · ', $methods ) );
						echo esc_html( ' · ' . sprintf( /* translators: %d: days */ _n( '%d day to set up', '%d days to set up', (int) TF_2FA::opt( 'grace', 14 ), 'terra-firma' ), (int) TF_2FA::opt( 'grace', 14 ) ) );
						?>
					</p>
				</div>
				<div class="tfw-acts">
					<?php echo $act( 'remind_all', 0, __( 'Remind everyone pending', 'terra-firma' ) ); // phpcs:ignore ?>
					<a class="tf-btn tf-btn-primary" href="<?php echo esc_url( TF_2FA::dashboard_url( array( 'edit' => 1 ) ) ); ?>"><?php esc_html_e( 'Change rollout', 'terra-firma' ); ?></a>
				</div>
			</div>
			<div class="tfw-stats">
				<div class="tfw-stat"><b><?php echo (int) $by['done']; ?>/<?php echo (int) $total; ?></b><span><?php esc_html_e( 'set up', 'terra-firma' ); ?></span></div>
				<div class="tfw-stat"><b><?php echo (int) ( $by['grace'] + $by['upcoming'] ); ?></b><span><?php esc_html_e( 'still to do', 'terra-firma' ); ?></span></div>
				<div class="tfw-stat"><b style="color:#a1232b"><?php echo (int) $by['overdue']; ?></b><span><?php esc_html_e( 'locked out', 'terra-firma' ); ?></span></div>
				<div class="tfw-stat"><b style="color:#5b3fb0"><?php echo (int) $by['pass']; ?></b><span><?php esc_html_e( 'on a 24-hour pass', 'terra-firma' ); ?></span></div>
			</div>
			<div class="tfw-bar"><i style="width:<?php echo (int) $pct; ?>%"></i></div>
			<?php if ( ! $total ) : ?>
				<div class="tfw-panel"><p><?php esc_html_e( 'No roles are required to use two-step sign-in right now. Anyone in a staff role can still turn it on for themselves.', 'terra-firma' ); ?></p></div>
			<?php else : ?>
				<table class="tfw-table">
					<thead><tr><th><?php esc_html_e( 'Person', 'terra-firma' ); ?></th><th><?php esc_html_e( 'Methods', 'terra-firma' ); ?></th><th><?php esc_html_e( 'Deadline', 'terra-firma' ); ?></th><th><?php esc_html_e( 'Status', 'terra-firma' ); ?></th><th></th></tr></thead>
					<tbody>
						<?php foreach ( $rows as $row ) : ?>
							<?php
							list( $u, $s ) = $row;
							$enr           = TF_2FA::enrolled( $u->ID );
							$asked         = (int) get_user_meta( $u->ID, TF_2FA::PASS_REQ, true );
							?>
							<tr>
								<td><strong><?php echo esc_html( $u->display_name ); ?></strong><br><span class="tf-muted tf-small"><?php echo esc_html( $u->user_email ); ?></span></td>
								<td><?php echo $enr ? esc_html( implode( ', ', array_map( function ( $m ) use ( $labels ) { return $labels[ $m ]; }, $enr ) ) ) : '—'; ?></td>
								<td><?php echo 'done' === $s ? '—' : esc_html( wp_date( get_option( 'date_format' ), TF_2FA::due( $u ) ) ); ?></td>
								<td><span class="tfw-pill <?php echo esc_attr( $s ); ?>"><?php echo esc_html( $st_l[ $s ] ?? $s ); ?></span>
									<?php if ( $asked && 'overdue' === $s ) : ?><br><span class="tfw-ask"><?php esc_html_e( 'Asked for a pass', 'terra-firma' ); ?></span><?php endif; ?>
									<?php if ( 'pass' === $s ) : ?><br><span class="tf-muted tf-small"><?php echo esc_html( sprintf( /* translators: %d: hours */ __( '%dh left', 'terra-firma' ), (int) ceil( TF_2FA::pass_left( $u->ID ) / HOUR_IN_SECONDS ) ) ); ?></span><?php endif; ?>
								</td>
								<td><div class="tfw-acts">
									<?php
									if ( 'overdue' === $s ) {
										echo $act( 'pass', $u->ID, __( 'Give 24-hour pass', 'terra-firma' ), true ); // phpcs:ignore
									}
									if ( 'done' !== $s ) {
										echo $act( 'remind', $u->ID, __( 'Remind', 'terra-firma' ) ); // phpcs:ignore
									}
									if ( $enr ) {
										echo $act( 'reset', $u->ID, __( 'Reset', 'terra-firma' ), false, __( 'Remove this person’s two-step sign-in? They’ll need to set it up again.', 'terra-firma' ) ); // phpcs:ignore
									}
									?>
								</div></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
			<p style="margin-top:18px"><?php echo $act( 'stop', 0, __( 'Stop requiring two-step sign-in', 'terra-firma' ), false, __( 'Stop requiring two-step sign-in for everyone?', 'terra-firma' ) ); // phpcs:ignore ?></p>
		</div>
		<?php
	}
}

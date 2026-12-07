<?php
defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/forms/class-tf-forms-module.php';

class TF_Mod_Forms_Notify extends TF_Forms_Module {

	public $id   = 'forms_notify';
	public $wide = true;

	const CRON      = 'tf_gf_scheduled_notification';
	const BULK_CRON = 'tf_gf_bulk_email';
	const BULK_OPT  = 'tf_gf_bulk_job';
	const UNSUB_OPT = 'tf_gf_unsub';

	/** Notifications allowed through while Terra Firma sends a scheduled one. */
	private static $sending = false;

	public function title() {
		return __( 'Form Emails & Users', 'terra-firma' );
	}

	public function description() {
		return __( 'Send Gravity Forms notifications later (a delay after submitting, or before/after a date someone entered — ideal for reminders), email everyone who filled in a form with an unsubscribe link, and give User Registration sign-ups a branded activation page on your own site.', 'terra-firma' );
	}

	public function fields() {
		$pages = array( 0 => __( '— Gravity Forms’ built-in page —', 'terra-firma' ) );
		foreach ( get_pages( array( 'post_status' => array( 'publish', 'private', 'draft' ) ) ) as $p ) {
			$pages[ $p->ID ] = $p->post_title ? $p->post_title : '#' . $p->ID;
		}
		return array(
			array( 'key' => 's_act', 'type' => 'section', 'label' => __( 'Account activation (User Registration add-on)', 'terra-firma' ), 'description' => __( 'Pick a page that contains [tf_activation]. People who click their activation link land there with a message you control.', 'terra-firma' ) ),
			array( 'key' => 'act_page', 'type' => 'select', 'label' => __( 'Activation page', 'terra-firma' ), 'options' => $pages, 'default' => 0 ),
			array( 'key' => 'act_ok', 'type' => 'textarea', 'rows' => 2, 'label' => __( 'Message when the account is activated', 'terra-firma' ), 'default' => __( 'Your account is active. Welcome!', 'terra-firma' ) ),
			array( 'key' => 'act_used', 'type' => 'textarea', 'rows' => 2, 'label' => __( 'Message when it was already activated', 'terra-firma' ), 'default' => __( 'Your account is already active — you can log in.', 'terra-firma' ) ),
			array( 'key' => 'act_bad', 'type' => 'textarea', 'rows' => 2, 'label' => __( 'Message when the link is wrong or expired', 'terra-firma' ), 'default' => __( 'That activation link isn’t valid. Please check the email or contact us.', 'terra-firma' ) ),
			array( 'key' => 'act_login', 'type' => 'checkbox', 'label' => __( 'Log people in as soon as they activate (never for accounts that can edit content)', 'terra-firma' ), 'default' => true ),
			array( 'key' => 's_bulk', 'type' => 'section', 'label' => __( 'Email everyone who filled in a form', 'terra-firma' ), 'description' => __( 'Go to Forms → Email Entrants. Messages go out in batches in the background, each with an unsubscribe link.', 'terra-firma' ) ),
			array( 'key' => 'bulk_batch', 'type' => 'number', 'label' => __( 'Emails per minute', 'terra-firma' ), 'default' => 20 ),
		);
	}

	protected function card_note() {
		return __( 'Scheduling is in each notification’s settings under “Send (Terra Firma)”. Scheduled emails rely on WordPress’s scheduler, which runs when the site gets visits (or a real cron job).', 'terra-firma' );
	}

	protected function hooks() {
		add_filter( 'gform_notification_settings_fields', array( $this, 'notification_fields' ), 20, 3 );
		add_filter( 'gform_disable_notification', array( $this, 'maybe_schedule' ), 20, 5 );
		add_action( self::CRON, array( $this, 'send_scheduled' ), 10, 3 );
		add_action( self::BULK_CRON, array( $this, 'bulk_tick' ) );
		add_action( 'admin_menu', array( $this, 'menu' ), 9999 ); // After Gravity Forms builds its menu.
		add_action( 'admin_post_tf_gf_bulk', array( $this, 'bulk_start' ) );
		add_action( 'admin_post_tf_gf_bulk_cancel', array( $this, 'bulk_cancel' ) );
		add_action( 'template_redirect', array( $this, 'unsubscribe' ), 1 );
		add_action( 'wp', array( $this, 'activation' ), 1 );
		add_shortcode( 'tf_activation', array( $this, 'activation_message' ) );
	}

	/* =================== Scheduled notifications =================== */

	public function notification_fields( $fields, $notification, $form ) {
		$dates = array( array( 'label' => __( '— choose a Date field —', 'terra-firma' ), 'value' => '' ) );
		foreach ( (array) rgar( $form, 'fields' ) as $f ) {
			if ( 'date' === $f->type ) {
				$dates[] = array( 'label' => wp_strip_all_tags( $f->label ) . ' (' . $f->id . ')', 'value' => (string) $f->id );
			}
		}
		$fields[] = array(
			'title'  => __( 'Send (Terra Firma)', 'terra-firma' ),
			'fields' => array(
				array(
					'name'          => 'tfSendWhen',
					'type'          => 'select',
					'label'         => __( 'When', 'terra-firma' ),
					'default_value' => 'now',
					'choices'       => array(
						array( 'label' => __( 'Straight away', 'terra-firma' ), 'value' => 'now' ),
						array( 'label' => __( 'A while after the form is sent', 'terra-firma' ), 'value' => 'delay' ),
						array( 'label' => __( 'Before a date in the entry', 'terra-firma' ), 'value' => 'before' ),
						array( 'label' => __( 'After a date in the entry', 'terra-firma' ), 'value' => 'after' ),
					),
				),
				array( 'name' => 'tfSendAmount', 'type' => 'text', 'input_type' => 'number', 'label' => __( 'How long', 'terra-firma' ), 'default_value' => '1' ),
				array(
					'name'          => 'tfSendUnit',
					'type'          => 'select',
					'label'         => __( 'Unit', 'terra-firma' ),
					'default_value' => 'days',
					'choices'       => array(
						array( 'label' => __( 'Minutes', 'terra-firma' ), 'value' => 'minutes' ),
						array( 'label' => __( 'Hours', 'terra-firma' ), 'value' => 'hours' ),
						array( 'label' => __( 'Days', 'terra-firma' ), 'value' => 'days' ),
						array( 'label' => __( 'Weeks', 'terra-firma' ), 'value' => 'weeks' ),
					),
				),
				array( 'name' => 'tfSendDateField', 'type' => 'select', 'label' => __( 'Date field', 'terra-firma' ), 'choices' => $dates ),
				array( 'name' => 'tfSendTime', 'type' => 'text', 'label' => __( 'Time of day for date-based sends (24h, site time zone)', 'terra-firma' ), 'default_value' => '09:00' ),
			),
		);
		return $fields;
	}

	/** Timestamp to send at, or 0 to send now. */
	private function send_time( $notification, $form, $entry ) {
		$when = rgar( $notification, 'tfSendWhen', 'now' );
		if ( 'now' === $when || '' === $when ) {
			return 0;
		}
		$units  = array(
			'minutes' => MINUTE_IN_SECONDS,
			'hours'   => HOUR_IN_SECONDS,
			'days'    => DAY_IN_SECONDS,
			'weeks'   => WEEK_IN_SECONDS,
		);
		$unit   = rgar( $notification, 'tfSendUnit', 'days' );
		$offset = max( 0, (float) rgar( $notification, 'tfSendAmount', 0 ) ) * ( isset( $units[ $unit ] ) ? $units[ $unit ] : DAY_IN_SECONDS );
		if ( 'delay' === $when ) {
			return time() + (int) $offset;
		}
		$date = (string) rgar( $entry, (string) rgar( $notification, 'tfSendDateField' ) );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return -1; // No usable date: don't send.
		}
		$time = preg_match( '/^([01]?\d|2[0-3]):([0-5]\d)$/', trim( (string) rgar( $notification, 'tfSendTime', '09:00' ) ), $m ) ? sprintf( '%02d:%02d:00', $m[1], $m[2] ) : '09:00:00';
		try {
			$base = ( new DateTimeImmutable( $date . ' ' . $time, wp_timezone() ) )->getTimestamp();
		} catch ( Exception $e ) {
			return -1;
		}
		return (int) ( 'before' === $when ? $base - $offset : $base + $offset );
	}

	public function maybe_schedule( $disabled, $notification, $form, $entry, $data = array() ) {
		if ( $disabled || self::$sending || 'form_submission' !== rgar( $notification, 'event', 'form_submission' ) ) {
			return $disabled;
		}
		$at = $this->send_time( $notification, $form, $entry );
		if ( 0 === $at ) {
			return $disabled;
		}
		if ( $at < 0 || empty( $entry['id'] ) ) {
			return true;
		}
		if ( $at <= time() + 30 ) {
			return $disabled; // Already due (e.g. a reminder for a date that's close): send now.
		}
		$args = array( (int) $form['id'], (int) $entry['id'], (string) $notification['id'] );
		wp_clear_scheduled_hook( self::CRON, $args );
		wp_schedule_single_event( $at, self::CRON, $args );
		if ( class_exists( 'GFFormsModel' ) ) {
			/* translators: 1: notification name, 2: date and time */
			GFFormsModel::add_note( $entry['id'], 0, 'Terra Firma', sprintf( __( 'Notification “%1$s” scheduled for %2$s.', 'terra-firma' ), rgar( $notification, 'name' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $at ) ) );
		}
		return true;
	}

	public function send_scheduled( $form_id, $entry_id, $notification_id ) {
		if ( ! TF_GF::active() ) {
			return;
		}
		$form  = GFAPI::get_form( $form_id );
		$entry = GFAPI::get_entry( $entry_id );
		if ( ! $form || is_wp_error( $entry ) || 'active' !== rgar( $entry, 'status' ) ) {
			return; // Trashed, spam or deleted entries get nothing.
		}
		$n = rgars( $form, 'notifications/' . $notification_id );
		if ( ! $n || ( isset( $n['isActive'] ) && ! $n['isActive'] ) ) {
			return;
		}
		self::$sending = true;
		GFCommon::send_notification( $n, $form, $entry );
		self::$sending = false;
	}

	/* =================== Email everyone who filled in a form =================== */

	public function menu() {
		if ( ! class_exists( 'GFCommon' ) ) {
			return;
		}
		$cap = GFCommon::current_user_can_any( 'gform_full_access' ) ? 'gform_full_access' : 'gravityforms_edit_entries';
		add_submenu_page( 'gf_edit_forms', __( 'Email Entrants', 'terra-firma' ), __( 'Email Entrants', 'terra-firma' ), $cap, 'tf_gf_email', array( $this, 'page' ) );
	}

	private function email_fields( $form ) {
		$out = array();
		foreach ( (array) rgar( $form, 'fields' ) as $f ) {
			if ( 'email' === $f->type ) {
				$out[ $f->id ] = wp_strip_all_tags( $f->label );
			}
		}
		return $out;
	}

	/** Gravity Forms gives administrators "full access" rather than each capability. */
	private static function can() {
		return class_exists( 'GFCommon' ) ? GFCommon::current_user_can_any( 'gravityforms_edit_entries' ) : current_user_can( 'manage_options' );
	}

	public function page() {
		if ( ! self::can() ) {
			echo '<div class="wrap"><p>' . esc_html__( 'Sorry, you are not allowed to email entrants.', 'terra-firma' ) . '</p></div>';
			return;
		}
		$forms = GFAPI::get_forms();
		$fid   = isset( $_GET['form'] ) ? absint( $_GET['form'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$job   = get_option( self::BULK_OPT );
		echo '<div class="wrap"><h1>' . esc_html__( 'Email Entrants', 'terra-firma' ) . '</h1>';
		if ( isset( $_GET['tf_msg'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="notice notice-success"><p>' . esc_html( sanitize_text_field( wp_unslash( $_GET['tf_msg'] ) ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.NonceVerification
		}
		if ( is_array( $job ) && ! empty( $job['queue'] ) ) {
			/* translators: 1: sent, 2: total */
			echo '<div class="notice notice-info"><p>' . esc_html( sprintf( __( 'Sending “%3$s”: %1$d of %2$d sent so far.', 'terra-firma' ), $job['sent'], $job['total'], $job['subject'] ) ) . '</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="tf_gf_bulk_cancel">' . wp_nonce_field( 'tf_gf_bulk_cancel', '_wpnonce', true, false ) . '<p><button class="button">' . esc_html__( 'Stop sending', 'terra-firma' ) . '</button></p></form></div>';
		}
		echo '<form method="get"><input type="hidden" name="page" value="tf_gf_email"><p><label>' . esc_html__( 'Form', 'terra-firma' ) . ' <select name="form" onchange="this.form.submit()"><option value="">—</option>';
		foreach ( $forms as $f ) {
			echo '<option value="' . (int) $f['id'] . '" ' . selected( $fid, (int) $f['id'], false ) . '>' . esc_html( $f['title'] ) . '</option>';
		}
		echo '</select></label></p></form>';
		if ( ! $fid ) {
			echo '</div>';
			return;
		}
		$form   = GFAPI::get_form( $fid );
		$emails = $this->email_fields( $form );
		if ( ! $emails ) {
			echo '<p>' . esc_html__( 'This form has no Email field.', 'terra-firma' ) . '</p></div>';
			return;
		}
		$count = GFAPI::count_entries( $fid, array( 'status' => 'active' ) );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="tf_gf_bulk"><input type="hidden" name="form" value="' . (int) $fid . '">' . wp_nonce_field( 'tf_gf_bulk', '_wpnonce', true, false );
		echo '<table class="form-table"><tr><th>' . esc_html__( 'Send to', 'terra-firma' ) . '</th><td><select name="email_field">';
		foreach ( $emails as $id => $label ) {
			echo '<option value="' . (int) $id . '">' . esc_html( $label ) . '</option>';
		}
		/* translators: %d: entries */
		echo '</select><p class="description">' . esc_html( sprintf( __( '%d entries (not counting trash and spam). Each address gets one email, and people who unsubscribed are skipped.', 'terra-firma' ), $count ) ) . '</p></td></tr>';
		echo '<tr><th>' . esc_html__( 'Only entries since', 'terra-firma' ) . '</th><td><input type="date" name="since"></td></tr>';
		echo '<tr><th>' . esc_html__( 'Only entries where (optional rule)', 'terra-firma' ) . '</th><td><input type="text" name="rule" class="large-text code" placeholder=\'{3} = "Yes"\'></td></tr>';
		echo '<tr><th>' . esc_html__( 'Subject', 'terra-firma' ) . '</th><td><input type="text" name="subject" class="large-text" required></td></tr>';
		echo '<tr><th>' . esc_html__( 'Message', 'terra-firma' ) . '</th><td><textarea name="message" rows="10" class="large-text" required></textarea><p class="description">' . esc_html__( 'Merge tags from the entry work, e.g. {Name (First):1.3}. An unsubscribe link is added at the end.', 'terra-firma' ) . '</p></td></tr>';
		echo '</table><p><button class="button button-primary"' . ( is_array( $job ) && ! empty( $job['queue'] ) ? ' disabled' : '' ) . '>' . esc_html__( 'Start sending', 'terra-firma' ) . '</button></p></form></div>';
	}

	public function bulk_start() {
		if ( ! self::can() || ! check_admin_referer( 'tf_gf_bulk' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'terra-firma' ) );
		}
		$fid    = isset( $_POST['form'] ) ? absint( $_POST['form'] ) : 0;
		$efield = isset( $_POST['email_field'] ) ? absint( $_POST['email_field'] ) : 0;
		$form   = GFAPI::get_form( $fid );
		$back   = admin_url( 'admin.php?page=tf_gf_email&form=' . $fid );
		$job    = get_option( self::BULK_OPT );
		if ( ! $form || ! $efield || ( is_array( $job ) && ! empty( $job['queue'] ) ) ) {
			wp_safe_redirect( $back );
			exit;
		}
		$criteria = array( 'status' => 'active' );
		$since    = isset( $_POST['since'] ) ? sanitize_text_field( wp_unslash( $_POST['since'] ) ) : '';
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $since ) ) {
			$criteria['start_date'] = $since;
		}
		$rule  = isset( $_POST['rule'] ) ? sanitize_text_field( wp_unslash( $_POST['rule'] ) ) : '';
		$seen  = array();
		$queue = array();
		$unsub = (array) get_option( self::UNSUB_OPT, array() );
		$page  = 0;
		do {
			$entries = GFAPI::get_entries( $fid, $criteria, array( 'key' => 'id', 'direction' => 'ASC' ), array( 'offset' => $page * 200, 'page_size' => 200 ) );
			foreach ( $entries as $e ) {
				$email = strtolower( trim( (string) rgar( $e, (string) $efield ) ) );
				if ( ! is_email( $email ) || isset( $seen[ $email ] ) || isset( $unsub[ $this->hash( $email ) ] ) ) {
					continue;
				}
				if ( '' !== $rule && ! TF_GF_Expr::truthy( TF_GF_Expr::evaluate( $rule, TF_GF_Expr::entry_resolver( $form, $e ) ) ) ) {
					continue;
				}
				$seen[ $email ] = true;
				$queue[]        = (int) $e['id'];
			}
			$page++;
		} while ( count( $entries ) === 200 && $page < 500 );
		if ( ! $queue ) {
			wp_safe_redirect( add_query_arg( 'tf_msg', rawurlencode( __( 'No one to email.', 'terra-firma' ) ), $back ) );
			exit;
		}
		update_option(
			self::BULK_OPT,
			array(
				'form'    => $fid,
				'field'   => $efield,
				'subject' => sanitize_text_field( wp_unslash( isset( $_POST['subject'] ) ? $_POST['subject'] : '' ) ),
				'message' => wp_kses_post( wp_unslash( isset( $_POST['message'] ) ? $_POST['message'] : '' ) ),
				'queue'   => $queue,
				'total'   => count( $queue ),
				'sent'    => 0,
				'by'      => get_current_user_id(),
			),
			false
		);
		if ( ! wp_next_scheduled( self::BULK_CRON ) ) {
			wp_schedule_single_event( time() + 5, self::BULK_CRON );
		}
		/* translators: %d: number of people */
		wp_safe_redirect( add_query_arg( 'tf_msg', rawurlencode( sprintf( __( 'Sending to %d people in the background.', 'terra-firma' ), count( $queue ) ) ), $back ) );
		exit;
	}

	public function bulk_cancel() {
		if ( ! self::can() || ! check_admin_referer( 'tf_gf_bulk_cancel' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'terra-firma' ) );
		}
		delete_option( self::BULK_OPT );
		wp_clear_scheduled_hook( self::BULK_CRON );
		wp_safe_redirect( add_query_arg( 'tf_msg', rawurlencode( __( 'Sending stopped.', 'terra-firma' ) ), admin_url( 'admin.php?page=tf_gf_email' ) ) );
		exit;
	}

	private function hash( $email ) {
		return substr( hash_hmac( 'sha256', strtolower( trim( $email ) ), wp_salt( 'auth' ) ), 0, 20 );
	}

	public function bulk_tick() {
		$job = get_option( self::BULK_OPT );
		if ( ! is_array( $job ) || empty( $job['queue'] ) || ! TF_GF::active() ) {
			delete_option( self::BULK_OPT );
			return;
		}
		$form  = GFAPI::get_form( $job['form'] );
		$unsub = (array) get_option( self::UNSUB_OPT, array() );
		$n     = max( 1, min( 200, (int) $this->get( 'bulk_batch', 20 ) ) );
		for ( $i = 0; $i < $n && $job['queue']; $i++ ) {
			$eid   = array_shift( $job['queue'] );
			$entry = GFAPI::get_entry( $eid );
			if ( is_wp_error( $entry ) || ! $form ) {
				continue;
			}
			$email = trim( (string) rgar( $entry, (string) $job['field'] ) );
			if ( ! is_email( $email ) || isset( $unsub[ $this->hash( $email ) ] ) ) {
				continue;
			}
			$url  = add_query_arg(
				array(
					'tf_unsub' => rawurlencode( $this->hash( $email ) ),
					'tf_sig'   => substr( hash_hmac( 'sha256', 'unsub|' . $this->hash( $email ), wp_salt( 'nonce' ) ), 0, 16 ),
				),
				home_url( '/' )
			);
			$body = GFCommon::replace_variables( $job['message'], $form, $entry, false, false, true, 'html' );
			$body = wpautop( $body ) . '<p style="font-size:12px;color:#777">' . sprintf(
				/* translators: %s: link */
				esc_html__( 'Don’t want these emails? %s', 'terra-firma' ),
				'<a href="' . esc_url( $url ) . '">' . esc_html__( 'Unsubscribe', 'terra-firma' ) . '</a>'
			) . '</p>';
			$subj = GFCommon::replace_variables( $job['subject'], $form, $entry, false, false, false, 'text' );
			if ( wp_mail( $email, $subj, $body, array( 'Content-Type: text/html; charset=UTF-8', 'List-Unsubscribe: <' . esc_url_raw( $url ) . '>' ) ) ) {
				$job['sent']++;
			}
		}
		if ( $job['queue'] ) {
			update_option( self::BULK_OPT, $job, false );
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::BULK_CRON );
		} else {
			delete_option( self::BULK_OPT );
		}
	}

	public function unsubscribe() {
		if ( ! isset( $_GET['tf_unsub'], $_GET['tf_sig'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$h   = preg_replace( '/[^a-f0-9]/', '', (string) wp_unslash( $_GET['tf_unsub'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$sig = (string) wp_unslash( $_GET['tf_sig'] ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( '' === $h || ! hash_equals( substr( hash_hmac( 'sha256', 'unsub|' . $h, wp_salt( 'nonce' ) ), 0, 16 ), $sig ) ) {
			return;
		}
		$list       = (array) get_option( self::UNSUB_OPT, array() );
		$list[ $h ] = time();
		update_option( self::UNSUB_OPT, $list, false );
		wp_die( esc_html__( 'You’ve been unsubscribed and won’t get these emails again.', 'terra-firma' ), esc_html__( 'Unsubscribed', 'terra-firma' ), array( 'response' => 200 ) );
	}

	/* =================== Better activation =================== */

	public function activation() {
		$page = (int) $this->get( 'act_page', 0 );
		if ( ! $page || 'gf_activation' !== rgget( 'page' ) || '' === (string) rgget( 'key' ) || ! function_exists( 'gf_user_registration' ) ) {
			return;
		}
		$base = rtrim( gf_user_registration()->get_base_path(), '/' ) . '/includes/signups.php';
		if ( ! class_exists( 'GFUserSignups' ) && file_exists( $base ) ) {
			require_once $base;
		}
		if ( ! class_exists( 'GFUserSignups' ) || ! method_exists( 'GFUserSignups', 'activate_signup' ) ) {
			return; // Unknown add-on version: let Gravity Forms handle it.
		}
		if ( method_exists( 'GFUserSignups', 'prep_signups_functionality' ) ) {
			GFUserSignups::prep_signups_functionality();
		}
		$result = GFUserSignups::activate_signup( sanitize_text_field( wp_unslash( rgget( 'key' ) ) ) );
		$state  = 'ok';
		if ( is_wp_error( $result ) ) {
			$state = in_array( $result->get_error_code(), array( 'already_active', 'blog_taken' ), true ) ? 'used' : 'bad';
		} elseif ( $this->get( 'act_login', true ) && ! empty( $result['user_id'] ) && ! is_user_logged_in() ) {
			$user = get_userdata( $result['user_id'] );
			if ( $user && ! user_can( $user, 'edit_posts' ) ) {
				wp_set_current_user( $user->ID );
				wp_set_auth_cookie( $user->ID, false, is_ssl() );
			}
		}
		wp_safe_redirect( add_query_arg( 'tf_activation', $state, get_permalink( $page ) ) );
		exit;
	}

	public function activation_message() {
		$state = isset( $_GET['tf_activation'] ) ? sanitize_key( wp_unslash( $_GET['tf_activation'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$map   = array(
			'ok'   => 'act_ok',
			'used' => 'act_used',
			'bad'  => 'act_bad',
		);
		if ( ! isset( $map[ $state ] ) ) {
			return '';
		}
		$out = '<div class="tf-activation tf-activation--' . esc_attr( $state ) . '">' . wp_kses_post( wpautop( $this->get( $map[ $state ], '' ) ) );
		if ( 'bad' !== $state && ! is_user_logged_in() ) {
			$out .= '<p><a href="' . esc_url( wp_login_url() ) . '">' . esc_html__( 'Log in', 'terra-firma' ) . '</a></p>';
		}
		return $out . '</div>';
	}
}

return new TF_Mod_Forms_Notify();

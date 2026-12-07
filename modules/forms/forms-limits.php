<?php
defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/forms/class-tf-forms-module.php';

class TF_Mod_Forms_Limits extends TF_Forms_Module {

	public $id = 'forms_limits';

	public function title() {
		return __( 'Form Limits & Spam Protection', 'terra-firma' );
	}

	public function description() {
		return __( 'Cap how many times a form can be submitted (in total, per person, per IP or per email, by day, week, month or year), check email addresses really exist and aren’t throwaway, block spam words and addresses, and optionally don’t keep entries at all for privacy.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 's_email', 'type' => 'section', 'label' => __( 'Email checks (all forms)', 'terra-firma' ) ),
			array( 'key' => 'email_dns', 'type' => 'checkbox', 'label' => __( 'Reject email addresses whose domain can’t receive mail', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'email_disposable', 'type' => 'checkbox', 'label' => __( 'Reject throwaway (disposable) email addresses', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'email_typos', 'type' => 'checkbox', 'label' => __( 'Suggest fixes for common typos (gmial.com → gmail.com)', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'email_extra_blocked', 'type' => 'textarea', 'rows' => 2, 'label' => __( 'Also block these email domains (one per line)', 'terra-firma' ), 'default' => '' ),

			array( 'key' => 's_block', 'type' => 'section', 'label' => __( 'Blocklist (all forms)', 'terra-firma' ) ),
			array( 'key' => 'block_wp', 'type' => 'checkbox', 'label' => __( 'Use WordPress’s “Disallowed comment keys” list (Settings → Discussion)', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'block_words', 'type' => 'textarea', 'rows' => 3, 'label' => __( 'Also block submissions containing (words, emails or IPs, one per line)', 'terra-firma' ), 'default' => '' ),
			array(
				'key'     => 'block_action',
				'type'    => 'select',
				'label'   => __( 'When something matches', 'terra-firma' ),
				'options' => array(
					'spam'   => __( 'Accept it quietly but mark it as spam (no notifications)', 'terra-firma' ),
					'reject' => __( 'Refuse it with an error message', 'terra-firma' ),
				),
				'default' => 'spam',
			),
		);
	}

	protected function card_note() {
		return __( 'Per-form limits and “Don’t keep entries” are in each form’s Settings → “Limits & privacy (Terra Firma)”.', 'terra-firma' );
	}

	protected function hooks() {
		TF_GF::form_section(
			__( 'Limits & privacy (Terra Firma)', 'terra-firma' ),
			array(
				array(
					'name'        => 'tfLimitCount',
					'type'        => 'text',
					'label'       => __( 'Maximum submissions', 'terra-firma' ),
					'description' => __( 'Leave blank for no limit.', 'terra-firma' ),
					'input_type'  => 'number',
				),
				array(
					'name'          => 'tfLimitPer',
					'type'          => 'select',
					'label'         => __( 'Counted', 'terra-firma' ),
					'default_value' => 'form',
					'choices'       => array(
						array( 'label' => __( 'In total (everyone together)', 'terra-firma' ), 'value' => 'form' ),
						array( 'label' => __( 'Per logged-in user (visitors by IP)', 'terra-firma' ), 'value' => 'user' ),
						array( 'label' => __( 'Per IP address', 'terra-firma' ), 'value' => 'ip' ),
						array( 'label' => __( 'Per email address entered', 'terra-firma' ), 'value' => 'email' ),
					),
				),
				array(
					'name'          => 'tfLimitPeriod',
					'type'          => 'select',
					'label'         => __( 'Over', 'terra-firma' ),
					'default_value' => 'all',
					'choices'       => array(
						array( 'label' => __( 'All time', 'terra-firma' ), 'value' => 'all' ),
						array( 'label' => __( 'Each day', 'terra-firma' ), 'value' => 'day' ),
						array( 'label' => __( 'Each week', 'terra-firma' ), 'value' => 'week' ),
						array( 'label' => __( 'Each month', 'terra-firma' ), 'value' => 'month' ),
						array( 'label' => __( 'Each year', 'terra-firma' ), 'value' => 'year' ),
					),
				),
				array(
					'name'  => 'tfLimitMessage',
					'type'  => 'textarea',
					'label' => __( 'Message when the limit is reached', 'terra-firma' ),
				),
				array(
					'name'        => 'tfBlockFreeEmail',
					'type'        => 'toggle',
					'label'       => __( 'Business emails only (refuse Gmail, Yahoo, Outlook…)', 'terra-firma' ),
				),
				array(
					'name'        => 'tfNoEntries',
					'type'        => 'toggle',
					'label'       => __( 'Don’t keep entries', 'terra-firma' ),
					'description' => __( 'Notifications and add-on feeds still run, then the entry and its files are deleted. Don’t use on payment forms or with add-ons that process entries later.', 'terra-firma' ),
				),
			)
		);

		add_filter( 'gform_get_form_filter', array( $this, 'maybe_closed' ), 20, 2 );
		add_filter( 'gform_validation', array( $this, 'validate_limit' ), 20 );
		add_filter( 'gform_validation', array( $this, 'validate_blocklist' ), 21 );
		add_filter( 'gform_field_validation', array( $this, 'validate_email' ), 20, 4 );
		add_filter( 'gform_entry_is_spam', array( $this, 'is_spam' ), 20, 3 );
		add_action( 'gform_after_submission', array( $this, 'after_submission' ), 9999, 2 );
	}

	/* ---------------- Submission limits ---------------- */

	private function period_start( $period ) {
		$now = current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp -- local wall clock for "today".
		switch ( $period ) {
			case 'day':
				return gmdate( 'Y-m-d 00:00:00', $now );
			case 'week':
				$start = (int) get_option( 'start_of_week', 1 );
				$dow   = (int) gmdate( 'w', $now );
				return gmdate( 'Y-m-d 00:00:00', $now - ( ( $dow - $start + 7 ) % 7 ) * DAY_IN_SECONDS );
			case 'month':
				return gmdate( 'Y-m-01 00:00:00', $now );
			case 'year':
				return gmdate( 'Y-01-01 00:00:00', $now );
		}
		return '';
	}

	private function email_value( $form ) {
		foreach ( $form['fields'] as $f ) {
			if ( 'email' === $f->type ) {
				$v = rgpost( 'input_' . $f->id );
				return is_string( $v ) ? strtolower( trim( $v ) ) : '';
			}
		}
		return '';
	}

	/** Visitor key for the limit, or '' when it can't be known (email not entered yet). */
	private function visitor_key( $form, $per, $for_submit ) {
		switch ( $per ) {
			case 'user':
				return is_user_logged_in() ? 'u' . get_current_user_id() : 'ip' . GFFormsModel::get_ip();
			case 'ip':
				return 'ip' . GFFormsModel::get_ip();
			case 'email':
				return $for_submit ? 'e' . $this->email_value( $form ) : '';
		}
		return 'all';
	}

	/** How many submissions count against the limit for this visitor. */
	private function used( $form, $per, $period, $key ) {
		$search = array( 'status' => 'active' );
		$start  = $this->period_start( $period );
		if ( '' !== $start ) {
			$search['start_date'] = $start;
		}
		$filters = array();
		if ( 0 === strpos( $key, 'u' ) ) {
			$filters[] = array( 'key' => 'created_by', 'value' => (int) substr( $key, 1 ) );
		} elseif ( 0 === strpos( $key, 'ip' ) ) {
			$filters[] = array( 'key' => 'ip', 'value' => substr( $key, 2 ) );
		} elseif ( 0 === strpos( $key, 'e' ) ) {
			foreach ( $form['fields'] as $f ) {
				if ( 'email' === $f->type ) {
					$filters[] = array( 'key' => (string) $f->id, 'value' => substr( $key, 1 ) );
					break;
				}
			}
		}
		if ( $filters ) {
			$search['field_filters'] = $filters;
		}
		$count = (int) GFAPI::count_entries( $form['id'], $search );
		if ( TF_GF::form_on( $form, 'tfNoEntries' ) ) {
			$count += $this->log_count( $form['id'], $key, $start );
		}
		return $count;
	}

	/** When entries aren't kept, a small hashed log keeps the count. */
	private function log_count( $form_id, $key, $start ) {
		$log  = (array) get_option( 'tf_gf_limit_log_' . (int) $form_id, array() );
		$hash = substr( wp_hash( $key ), 0, 16 );
		$from = '' !== $start ? strtotime( $start ) : 0;
		$n    = 0;
		foreach ( $log as $row ) {
			if ( ( 'all' === $key || $row[0] === $hash ) && $row[1] >= $from ) {
				++$n;
			}
		}
		return $n;
	}

	private function limit( $form ) {
		return (int) TF_GF::form_prop( $form, 'tfLimitCount', 0 );
	}

	private function limit_message( $form ) {
		$m = trim( (string) TF_GF::form_prop( $form, 'tfLimitMessage', '' ) );
		return '' !== $m ? $m : __( 'Sorry, this form isn’t accepting more submissions right now.', 'terra-firma' );
	}

	private function reached( $form, $for_submit ) {
		$limit = $this->limit( $form );
		if ( $limit <= 0 ) {
			return false;
		}
		$per = TF_GF::form_prop( $form, 'tfLimitPer', 'form' );
		$key = $this->visitor_key( $form, $per, $for_submit );
		if ( '' === $key || 'e' === $key ) {
			return false;
		}
		return $this->used( $form, $per, TF_GF::form_prop( $form, 'tfLimitPeriod', 'all' ), $key ) >= $limit;
	}

	public function maybe_closed( $html, $form ) {
		if ( is_admin() || ! is_array( $form ) || ! $this->reached( $form, false ) ) {
			return $html;
		}
		return '<div class="gform_wrapper tf-form-closed"><div class="gform_confirmation_message">' . wp_kses_post( wpautop( $this->limit_message( $form ) ) ) . '</div></div>';
	}

	public function validate_limit( $result ) {
		$form = $result['form'];
		if ( $result['is_valid'] && $this->reached( $form, true ) ) {
			$result['is_valid'] = false;
			$msg                = $this->limit_message( $form );
			add_filter(
				'gform_validation_message_' . $form['id'],
				function () use ( $msg ) {
					return '<h2 class="gform_submission_error">' . esc_html( wp_strip_all_tags( $msg ) ) . '</h2>';
				}
			);
		}
		return $result;
	}

	/* ---------------- Email checks ---------------- */

	private static function disposable() {
		return array( 'mailinator.com', 'guerrillamail.com', 'guerrillamail.net', 'guerrillamailblock.com', 'sharklasers.com', 'grr.la', '10minutemail.com', '10minutemail.net', 'tempmail.com', 'temp-mail.org', 'temp-mail.io', 'tempmail.net', 'tempr.email', 'throwawaymail.com', 'yopmail.com', 'yopmail.net', 'getnada.com', 'nada.email', 'trashmail.com', 'trashmail.de', 'dispostable.com', 'maildrop.cc', 'mintemail.com', 'mohmal.com', 'fakeinbox.com', 'emailondeck.com', 'mailnesia.com', 'mailcatch.com', 'spamgourmet.com', 'tempinbox.com', 'burnermail.io', 'inboxkitten.com', 'moakt.com', 'mytemp.email', 'tmail.ws', 'tmpmail.org', 'tmpmail.net', 'emailfake.com', 'fakemail.net', 'mailpoof.com', 'linshiyouxiang.net', 'spambox.us', 'jetable.org', 'anonbox.net', 'mailforspam.com', 'easytrashmail.com', 'discard.email', 'harakirimail.com', 'mail.tm', 'emltmp.com', 'tempmailo.com', 'mailtemp.net', 'byom.de', 'trash-mail.com', 'wegwerfemail.de', 'einrot.com', 'spam4.me', 'incognitomail.org', 'mailinator.net', 'mailinator2.com' );
	}

	private static function free_providers() {
		return array( 'gmail.com', 'googlemail.com', 'yahoo.com', 'yahoo.co.uk', 'ymail.com', 'hotmail.com', 'hotmail.co.uk', 'outlook.com', 'live.com', 'msn.com', 'aol.com', 'icloud.com', 'me.com', 'mac.com', 'proton.me', 'protonmail.com', 'gmx.com', 'gmx.de', 'gmx.net', 'web.de', 'mail.com', 'zoho.com', 'yandex.com', 'yandex.ru', 'mail.ru', 'qq.com', '163.com', '126.com', 'tutanota.com', 'fastmail.com', 'hey.com', 'comcast.net', 'verizon.net', 'att.net', 'sbcglobal.net' );
	}

	private static function typo_fix( $domain ) {
		$map = array(
			'gmial.com'   => 'gmail.com',
			'gmai.com'    => 'gmail.com',
			'gmal.com'    => 'gmail.com',
			'gmail.co'    => 'gmail.com',
			'gmail.con'   => 'gmail.com',
			'gamil.com'   => 'gmail.com',
			'gnail.com'   => 'gmail.com',
			'yaho.com'    => 'yahoo.com',
			'yahoo.co'    => 'yahoo.com',
			'yahooo.com'  => 'yahoo.com',
			'hotmial.com' => 'hotmail.com',
			'hotmai.com'  => 'hotmail.com',
			'hotmail.co'  => 'hotmail.com',
			'outlok.com'  => 'outlook.com',
			'outlook.co'  => 'outlook.com',
			'icloud.co'   => 'icloud.com',
			'iclod.com'   => 'icloud.com',
		);
		return $map[ $domain ] ?? '';
	}

	public function validate_email( $result, $value, $form, $field ) {
		if ( 'email' !== $field->type || ! $result['is_valid'] ) {
			return $result;
		}
		$email = is_array( $value ) ? (string) reset( $value ) : (string) $value;
		$email = strtolower( trim( $email ) );
		if ( '' === $email || false === strpos( $email, '@' ) ) {
			return $result;
		}
		$domain = substr( strrchr( $email, '@' ), 1 );
		$fail   = '';
		if ( $this->get( 'email_typos', true ) ) {
			$fix = self::typo_fix( $domain );
			if ( $fix ) {
				/* translators: %s: corrected email */
				$fail = sprintf( __( 'Did you mean %s?', 'terra-firma' ), substr( $email, 0, strrpos( $email, '@' ) ) . '@' . $fix );
			}
		}
		$extra = array_filter( array_map( 'strtolower', array_map( 'trim', preg_split( '/\r\n|\r|\n|,/', (string) $this->get( 'email_extra_blocked', '' ) ) ) ) );
		if ( ! $fail && ( ( $this->get( 'email_disposable', true ) && in_array( $domain, self::disposable(), true ) ) || in_array( $domain, $extra, true ) ) ) {
			$fail = __( 'Please use a permanent email address.', 'terra-firma' );
		}
		if ( ! $fail && TF_GF::form_on( $form, 'tfBlockFreeEmail' ) && in_array( $domain, self::free_providers(), true ) ) {
			$fail = __( 'Please use your work email address.', 'terra-firma' );
		}
		if ( ! $fail && $this->get( 'email_dns', true ) && function_exists( 'checkdnsrr' ) ) {
			$cache = get_transient( 'tf_mx_' . md5( $domain ) );
			if ( false === $cache ) {
				$cache = ( checkdnsrr( $domain, 'MX' ) || checkdnsrr( $domain, 'A' ) ) ? 'y' : 'n';
				set_transient( 'tf_mx_' . md5( $domain ), $cache, DAY_IN_SECONDS );
			}
			if ( 'n' === $cache ) {
				$fail = __( 'That email address can’t receive mail. Please check it.', 'terra-firma' );
			}
		}
		if ( $fail ) {
			$result['is_valid'] = false;
			$result['message']  = $fail;
		}
		return $result;
	}

	/* ---------------- Blocklist ---------------- */

	private function blocked_terms() {
		$terms = array();
		if ( $this->get( 'block_wp', true ) ) {
			$terms = array_merge( $terms, preg_split( '/\r\n|\r|\n/', (string) get_option( 'disallowed_keys', '' ) ) );
		}
		$terms = array_merge( $terms, preg_split( '/\r\n|\r|\n/', (string) $this->get( 'block_words', '' ) ) );
		return array_values( array_filter( array_map( 'trim', $terms ), 'strlen' ) );
	}

	private function matches( $text ) {
		$text = (string) $text;
		$ip   = class_exists( 'GFFormsModel' ) ? GFFormsModel::get_ip() : '';
		foreach ( $this->blocked_terms() as $t ) {
			if ( ( '' !== $ip && $t === $ip ) || false !== stripos( $text, $t ) ) {
				return true;
			}
		}
		return false;
	}

	private function submitted_text( $form ) {
		$parts = array();
		foreach ( $_POST as $k => $v ) { // phpcs:ignore WordPress.Security.NonceVerification -- reading the submission Gravity Forms is validating.
			if ( 0 === strpos( (string) $k, 'input_' ) ) {
				$parts[] = is_array( $v ) ? implode( ' ', array_map( 'strval', $v ) ) : (string) $v;
			}
		}
		return wp_unslash( implode( "\n", $parts ) );
	}

	public function validate_blocklist( $result ) {
		if ( 'reject' !== $this->get( 'block_action', 'spam' ) || ! $result['is_valid'] || ! $this->blocked_terms() ) {
			return $result;
		}
		if ( $this->matches( $this->submitted_text( $result['form'] ) ) ) {
			$result['is_valid'] = false;
			add_filter(
				'gform_validation_message_' . $result['form']['id'],
				function () {
					return '<h2 class="gform_submission_error">' . esc_html__( 'Sorry, your submission couldn’t be accepted.', 'terra-firma' ) . '</h2>';
				}
			);
		}
		return $result;
	}

	public function is_spam( $is_spam, $form, $entry ) {
		if ( $is_spam || 'spam' !== $this->get( 'block_action', 'spam' ) || ! $this->blocked_terms() ) {
			return $is_spam;
		}
		$text = array();
		foreach ( $entry as $k => $v ) {
			if ( is_numeric( $k ) || preg_match( '/^\d+\.\d+$/', (string) $k ) ) {
				$text[] = (string) $v;
			}
		}
		return $this->matches( implode( "\n", $text ) ) ? true : $is_spam;
	}

	/* ---------------- After submission ---------------- */

	public function after_submission( $entry, $form ) {
		if ( ! TF_GF::form_on( $form, 'tfNoEntries' ) ) {
			return;
		}
		if ( $this->limit( $form ) > 0 ) {
			$per  = TF_GF::form_prop( $form, 'tfLimitPer', 'form' );
			$key  = $this->visitor_key( $form, $per, true );
			$log  = (array) get_option( 'tf_gf_limit_log_' . (int) $form['id'], array() );
			$log[] = array( substr( wp_hash( $key ), 0, 16 ), time() );
			update_option( 'tf_gf_limit_log_' . (int) $form['id'], array_slice( $log, -5000 ), false );
		}
		GFAPI::delete_entry( $entry['id'] );
	}
}

return new TF_Mod_Forms_Limits();

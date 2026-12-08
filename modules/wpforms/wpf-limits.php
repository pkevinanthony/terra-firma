<?php
/**
 * WPForms Limits & Access: cap submissions (in total, per person, per IP or per email, over a period),
 * open and close a form on set dates, and show a form only to logged-in people or behind a password.
 */

defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/forms/wpf/class-tf-wpf-module.php';

class TF_Mod_Wpf_Limits extends TF_WPF_Module {

	public $id = 'forms_wpf_limits';

	/** Why each form isn't shown on this page: form id => message. */
	private $reasons = array();

	/** Forms unlocked by a correct password in this request. */
	private $unlocked = array();

	/** Wrong-password notice for a form, this request. */
	private $wrong = array();

	public function title() {
		return __( 'WPForms Limits, Access & Spam', 'terra-firma' );
	}

	public function description() {
		return __( 'Close a WPForms form after a number of entries (in total, per person, per IP or per email address, all time or each day, week, month or year), open and close it on set dates, show it only to logged-in people or to people with a password, block spam words and addresses, and add your own question as a simple captcha.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 'login_link', 'type' => 'checkbox', 'label' => __( 'Add a “Log in” link under the logged-in-only message', 'terra-firma' ), 'default' => true ),
			array( 'key' => 's_block', 'type' => 'section', 'label' => __( 'Blocklist (all WPForms forms)', 'terra-firma' ) ),
			array( 'key' => 'block_wp', 'type' => 'checkbox', 'label' => __( 'Use WordPress’s “Disallowed comment keys” list (Settings → Discussion)', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'block_words', 'type' => 'textarea', 'rows' => 3, 'label' => __( 'Also refuse submissions containing (words, email addresses, @domains or IP addresses, one per line)', 'terra-firma' ), 'default' => '' ),
			array( 'key' => 'block_msg', 'type' => 'text', 'label' => __( 'Message when something is blocked', 'terra-firma' ), 'default' => __( 'Sorry, we couldn’t accept this submission.', 'terra-firma' ) ),
		);
	}

	protected function card_note() {
		return __( 'Set each form up in the form builder under Settings → Limits & access. Limits count submissions saved by WPForms Saved Entries; if that’s off, Terra Firma keeps a count without the answers.', 'terra-firma' );
	}

	protected function hooks() {
		TF_WPF::section( 'tf_limits', __( 'Limits & access', 'terra-firma' ), array( $this, 'builder' ) );
		add_filter( 'wpforms_frontend_load', array( $this, 'can_load' ), 20, 2 );
		add_action( 'wpforms_frontend_not_loaded', array( $this, 'not_loaded' ), 20, 2 );
		add_action( 'wpforms_process_before', array( $this, 'check_submit' ), 5, 2 );
		add_action( 'wpforms_process_before', array( $this, 'check_spam' ), 6, 2 );
		add_action( 'wpforms_display_submit_before', array( $this, 'question' ), 20, 1 );
		add_action( 'wpforms_process_complete', array( $this, 'count' ), 20, 4 );
	}

	public function builder( $form_data ) {
		TF_WPF::note( __( 'Leave blank for no limit.', 'terra-firma' ), __( 'Entry limit', 'terra-firma' ) );
		TF_WPF::field( 'text', 'tf_limit_count', $form_data, __( 'Maximum entries', 'terra-firma' ), array( 'type' => 'number' ) );
		TF_WPF::field(
			'select',
			'tf_limit_per',
			$form_data,
			__( 'Counted', 'terra-firma' ),
			array(
				'default' => 'form',
				'options' => array(
					'form'  => __( 'In total (everyone together)', 'terra-firma' ),
					'user'  => __( 'Per logged-in user (visitors by IP)', 'terra-firma' ),
					'ip'    => __( 'Per IP address', 'terra-firma' ),
					'email' => __( 'Per email address entered', 'terra-firma' ),
				),
			)
		);
		TF_WPF::field(
			'select',
			'tf_limit_period',
			$form_data,
			__( 'Over', 'terra-firma' ),
			array(
				'default' => 'all',
				'options' => array(
					'all'   => __( 'All time', 'terra-firma' ),
					'day'   => __( 'Each day', 'terra-firma' ),
					'week'  => __( 'Each week', 'terra-firma' ),
					'month' => __( 'Each month', 'terra-firma' ),
					'year'  => __( 'Each year', 'terra-firma' ),
				),
			)
		);
		TF_WPF::field( 'textarea', 'tf_limit_msg', $form_data, __( 'Message when the limit is reached', 'terra-firma' ), array( 'default' => __( 'Sorry, this form isn’t taking any more entries.', 'terra-firma' ), 'rows' => 2 ) );

		/* translators: %s: example date */
		TF_WPF::note( sprintf( __( 'Dates and times in the site’s time zone, written like %s. Leave blank to keep the form open.', 'terra-firma' ), '<code>2027-01-31 17:00</code>' ), __( 'Open and close dates', 'terra-firma' ) );
		TF_WPF::field( 'text', 'tf_open', $form_data, __( 'Opens', 'terra-firma' ), array( 'placeholder' => '2027-01-01 09:00' ) );
		TF_WPF::field( 'text', 'tf_close', $form_data, __( 'Closes', 'terra-firma' ), array( 'placeholder' => '2027-01-31 17:00' ) );
		TF_WPF::field( 'textarea', 'tf_before_msg', $form_data, __( 'Message before it opens', 'terra-firma' ), array( 'default' => __( 'This form opens on {open}.', 'terra-firma' ), 'rows' => 2 ) );
		TF_WPF::field( 'textarea', 'tf_after_msg', $form_data, __( 'Message after it closes', 'terra-firma' ), array( 'default' => __( 'This form closed on {close}.', 'terra-firma' ), 'rows' => 2 ) );

		TF_WPF::note( '', __( 'Who can use it', 'terra-firma' ) );
		TF_WPF::field( 'toggle', 'tf_login', $form_data, __( 'Only logged-in people', 'terra-firma' ) );
		TF_WPF::field( 'textarea', 'tf_login_msg', $form_data, __( 'Message for people who aren’t logged in', 'terra-firma' ), array( 'default' => __( 'Please log in to use this form.', 'terra-firma' ), 'rows' => 2 ) );
		TF_WPF::field( 'text', 'tf_password', $form_data, __( 'Password', 'terra-firma' ), array( 'tooltip' => __( 'People must type this before the form shows. Leave blank for no password.', 'terra-firma' ) ) );
		TF_WPF::field( 'textarea', 'tf_password_msg', $form_data, __( 'Message above the password box', 'terra-firma' ), array( 'default' => __( 'This form is protected. Enter the password to continue.', 'terra-firma' ), 'rows' => 2 ) );

		TF_WPF::note( __( 'A question people answer before sending, such as “What colour is the sky?”. Several accepted answers can be separated with | — case and spaces don’t matter. The blocklist for all forms is in Terra Firma’s module settings.', 'terra-firma' ), __( 'Spam question', 'terra-firma' ) );
		TF_WPF::field( 'text', 'tf_q', $form_data, __( 'Question', 'terra-firma' ), array( 'placeholder' => __( 'What is 3 + 4?', 'terra-firma' ) ) );
		TF_WPF::field( 'text', 'tf_a', $form_data, __( 'Accepted answers', 'terra-firma' ), array( 'placeholder' => '7|seven' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Spam                                                                */
	/* ------------------------------------------------------------------ */

	public function question( $form_data ) {
		$q = trim( (string) TF_WPF::setting( $form_data, 'tf_q', '' ) );
		if ( '' === $q || '' === trim( (string) TF_WPF::setting( $form_data, 'tf_a', '' ) ) ) {
			return;
		}
		$id = (int) ( $form_data['id'] ?? 0 );
		echo '<div class="wpforms-field wpforms-field-text tf-wpf-question" id="wpforms-' . (int) $id . '-field_tfq-container"><label class="wpforms-field-label" for="wpforms-' . (int) $id . '-field_tfq">' . esc_html( $q ) . ' <span class="wpforms-required-label">*</span></label><input type="text" id="wpforms-' . (int) $id . '-field_tfq" name="tf_wpf_q" class="wpforms-field-medium wpforms-field-required" required autocomplete="off"></div>';
	}

	private static function norm( $v ) {
		return strtolower( preg_replace( '/\s+/', ' ', trim( (string) $v ) ) );
	}

	/** Every scalar the visitor sent, joined, for the blocklist. */
	private static function posted_text( $entry ) {
		$bits = array();
		array_walk_recursive(
			$entry['fields'],
			function ( $v ) use ( &$bits ) {
				if ( is_scalar( $v ) ) {
					$bits[] = (string) $v;
				}
			}
		);
		return strtolower( implode( "\n", $bits ) );
	}

	private function blocked( $entry ) {
		$list = preg_split( '/\r\n|\r|\n/', (string) $this->get( 'block_words', '' ) );
		if ( $this->get( 'block_wp', true ) ) {
			$list = array_merge( $list, preg_split( '/\r\n|\r|\n/', (string) get_option( 'disallowed_keys', '' ) ) );
		}
		$list = array_filter( array_map( 'trim', $list ) );
		if ( ! $list ) {
			return false;
		}
		$text = self::posted_text( $entry );
		$ip   = TF_WPF::ip();
		foreach ( $list as $w ) {
			$w = strtolower( $w );
			if ( $w === strtolower( $ip ) ) {
				return true;
			}
			// Whole words and addresses, so "ass" doesn't block "class".
			if ( preg_match( '/(^|[^\p{L}\p{N}])' . preg_quote( $w, '/' ) . '($|[^\p{L}\p{N}])/u', $text ) ) {
				return true;
			}
		}
		return false;
	}

	public function check_spam( $entry, $form_data ) {
		$id = (int) ( $form_data['id'] ?? 0 );
		if ( ! $id ) {
			return;
		}
		$q = trim( (string) TF_WPF::setting( $form_data, 'tf_q', '' ) );
		$a = trim( (string) TF_WPF::setting( $form_data, 'tf_a', '' ) );
		if ( '' !== $q && '' !== $a ) {
			$given = isset( $_POST['tf_wpf_q'] ) ? self::norm( sanitize_text_field( wp_unslash( $_POST['tf_wpf_q'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- WPForms checks its own token.
			$ok    = array_map( array( __CLASS__, 'norm' ), explode( '|', $a ) );
			if ( '' === $given || ! in_array( $given, $ok, true ) ) {
				/* translators: %s: the question */
				TF_WPF::block( $id, sprintf( __( 'Please answer “%s” correctly.', 'terra-firma' ), $q ) );
				return;
			}
		}
		if ( $this->blocked( $entry ) ) {
			TF_WPF::block( $id, (string) $this->get( 'block_msg', __( 'Sorry, we couldn’t accept this submission.', 'terra-firma' ) ) );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Rules                                                               */
	/* ------------------------------------------------------------------ */

	private static function ts( $local ) {
		$local = trim( (string) $local );
		if ( '' === $local ) {
			return 0;
		}
		try {
			$d = new DateTime( $local, wp_timezone() );
			return $d->getTimestamp();
		} catch ( Exception $e ) {
			return 0;
		}
	}

	private static function shown_date( $ts ) {
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $ts );
	}

	private function cookie( $form_id ) {
		return 'tf_wpf_pw_' . (int) $form_id;
	}

	private function pw_ok( $form_data ) {
		$pw = (string) TF_WPF::setting( $form_data, 'tf_password', '' );
		if ( '' === $pw ) {
			return true;
		}
		$id = (int) $form_data['id'];
		if ( ! empty( $this->unlocked[ $id ] ) ) {
			return true;
		}
		$c = $this->cookie( $id );
		return isset( $_COOKIE[ $c ] ) && hash_equals( wp_hash( $id . '|' . $pw, 'nonce' ), sanitize_text_field( wp_unslash( $_COOKIE[ $c ] ) ) );
	}

	private function period_start( $period ) {
		$now = current_datetime();
		switch ( $period ) {
			case 'day':
				$s = $now->setTime( 0, 0 );
				break;
			case 'week':
				$start = (int) get_option( 'start_of_week', 1 );
				$back  = ( (int) $now->format( 'w' ) - $start + 7 ) % 7;
				$s     = $now->setTime( 0, 0 )->modify( '-' . $back . ' days' );
				break;
			case 'month':
				$s = $now->setDate( (int) $now->format( 'Y' ), (int) $now->format( 'n' ), 1 )->setTime( 0, 0 );
				break;
			case 'year':
				$s = $now->setDate( (int) $now->format( 'Y' ), 1, 1 )->setTime( 0, 0 );
				break;
			default:
				return '';
		}
		return gmdate( 'Y-m-d H:i:s', $s->getTimestamp() );
	}

	/** How many entries count against the limit. $email used only for per-email limits. */
	private function used( $form_data, $email = '' ) {
		if ( ! TF_WPF::table_exists() ) {
			return 0;
		}
		global $wpdb;
		$t   = TF_WPF::table();
		$per = (string) TF_WPF::setting( $form_data, 'tf_limit_per', 'form' );
		$w   = array( 'form_id = %d', "status IN ('active','count')" );
		$v   = array( (int) $form_data['id'] );
		$s   = $this->period_start( (string) TF_WPF::setting( $form_data, 'tf_limit_period', 'all' ) );
		if ( $s ) {
			$w[] = 'created >= %s';
			$v[] = $s;
		}
		if ( 'user' === $per && is_user_logged_in() ) {
			$w[] = 'user_id = %d';
			$v[] = get_current_user_id();
		} elseif ( 'user' === $per || 'ip' === $per ) {
			$w[] = 'ip = %s';
			$v[] = TF_WPF::ip();
		} elseif ( 'email' === $per ) {
			if ( '' === $email ) {
				return 0;
			}
			$w[] = 'email = %s';
			$v[] = $email;
		}
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE " . implode( ' AND ', $w ), $v ) ); // phpcs:ignore WordPress.DB
	}

	private function limit( $form_data ) {
		return (int) TF_WPF::setting( $form_data, 'tf_limit_count', 0 );
	}

	/**
	 * The reason this form can't be used now, or '' if it can.
	 *
	 * @param string $email   The email being submitted (per-email limits), or '' when showing the form.
	 * @param bool   $showing True when deciding whether to show the form.
	 */
	private function reason( $form_data, $email = '', $showing = true ) {
		$open  = self::ts( TF_WPF::setting( $form_data, 'tf_open', '' ) );
		$close = self::ts( TF_WPF::setting( $form_data, 'tf_close', '' ) );
		$now   = time();
		if ( $open && $now < $open ) {
			return str_replace( '{open}', self::shown_date( $open ), (string) TF_WPF::setting( $form_data, 'tf_before_msg', __( 'This form opens on {open}.', 'terra-firma' ) ) );
		}
		if ( $close && $now >= $close ) {
			return str_replace( '{close}', self::shown_date( $close ), (string) TF_WPF::setting( $form_data, 'tf_after_msg', __( 'This form closed on {close}.', 'terra-firma' ) ) );
		}
		if ( TF_WPF::setting( $form_data, 'tf_login', '' ) && ! is_user_logged_in() ) {
			return 'login';
		}
		if ( ! $this->pw_ok( $form_data ) ) {
			return 'password';
		}
		$max = $this->limit( $form_data );
		if ( $max > 0 && ( ! $showing || 'email' !== TF_WPF::setting( $form_data, 'tf_limit_per', 'form' ) ) && $this->used( $form_data, $email ) >= $max ) {
			return (string) TF_WPF::setting( $form_data, 'tf_limit_msg', __( 'Sorry, this form isn’t taking any more entries.', 'terra-firma' ) );
		}
		return '';
	}

	/* ------------------------------------------------------------------ */
	/* Showing the form                                                    */
	/* ------------------------------------------------------------------ */

	public function can_load( $load, $form_data ) {
		if ( ! $load || empty( $form_data['id'] ) ) {
			return $load;
		}
		$id = (int) $form_data['id'];
		// A password typed into our box on this page.
		if ( isset( $_POST['tf_wpf_pw_form'], $_POST['tf_wpf_pw'] ) && (int) $_POST['tf_wpf_pw_form'] === $id ) { // phpcs:ignore WordPress.Security.NonceVerification -- compared with the form's own password only.
			$pw = (string) TF_WPF::setting( $form_data, 'tf_password', '' );
			if ( '' !== $pw && hash_equals( $pw, (string) wp_unslash( $_POST['tf_wpf_pw'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
				$this->unlocked[ $id ] = true;
				if ( ! headers_sent() ) {
					setcookie( $this->cookie( $id ), wp_hash( $id . '|' . $pw, 'nonce' ), 0, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
				}
			} else {
				$this->wrong[ $id ] = true;
			}
		}
		$why = $this->reason( $form_data );
		if ( '' === $why ) {
			return $load;
		}
		$this->reasons[ $id ] = $why;
		return false;
	}

	public function not_loaded( $form_data, $form = null ) {
		$id  = isset( $form_data['id'] ) ? (int) $form_data['id'] : 0;
		$why = $this->reasons[ $id ] ?? '';
		if ( '' === $why ) {
			return;
		}
		echo '<div class="tf-wpf-closed" style="padding:16px 18px;border:1px solid rgba(0,0,0,.12);border-radius:8px;margin:0 0 20px">';
		if ( 'login' === $why ) {
			echo wp_kses_post( wpautop( (string) TF_WPF::setting( $form_data, 'tf_login_msg', __( 'Please log in to use this form.', 'terra-firma' ) ) ) );
			if ( $this->get( 'login_link', true ) ) {
				$here = ( is_ssl() ? 'https://' : 'http://' ) . ( isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '' ) . ( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '' );
				echo '<p><a href="' . esc_url( wp_login_url( $here ) ) . '">' . esc_html__( 'Log in', 'terra-firma' ) . '</a></p>';
			}
		} elseif ( 'password' === $why ) {
			echo wp_kses_post( wpautop( (string) TF_WPF::setting( $form_data, 'tf_password_msg', __( 'This form is protected. Enter the password to continue.', 'terra-firma' ) ) ) );
			if ( ! empty( $this->wrong[ $id ] ) ) {
				echo '<p style="color:#b32d2e" role="alert">' . esc_html__( 'That password isn’t right.', 'terra-firma' ) . '</p>';
			}
			echo '<form method="post" style="display:flex;gap:8px;flex-wrap:wrap"><input type="hidden" name="tf_wpf_pw_form" value="' . (int) $id . '"><label class="screen-reader-text" for="tf-wpf-pw-' . (int) $id . '">' . esc_html__( 'Password', 'terra-firma' ) . '</label><input id="tf-wpf-pw-' . (int) $id . '" type="password" name="tf_wpf_pw" autocomplete="off" required style="flex:1 1 200px"><button type="submit">' . esc_html__( 'Continue', 'terra-firma' ) . '</button></form>';
		} else {
			echo wp_kses_post( wpautop( $why ) );
		}
		echo '</div>';
	}

	/* ------------------------------------------------------------------ */
	/* Submitting                                                          */
	/* ------------------------------------------------------------------ */

	private function posted_email( $entry, $form_data ) {
		foreach ( isset( $form_data['fields'] ) ? (array) $form_data['fields'] : array() as $f ) {
			if ( isset( $f['type'] ) && 'email' === $f['type'] ) {
				$v = $entry['fields'][ $f['id'] ] ?? '';
				if ( is_array( $v ) ) {
					$v = $v['primary'] ?? reset( $v );
				}
				return strtolower( trim( (string) $v ) );
			}
		}
		return '';
	}

	public function check_submit( $entry, $form_data ) {
		if ( empty( $form_data['id'] ) ) {
			return;
		}
		$why = $this->reason( $form_data, $this->posted_email( $entry, $form_data ), false );
		if ( '' === $why ) {
			return;
		}
		if ( 'login' === $why ) {
			$why = (string) TF_WPF::setting( $form_data, 'tf_login_msg', __( 'Please log in to use this form.', 'terra-firma' ) );
		} elseif ( 'password' === $why ) {
			$why = __( 'This form needs its password. Please reload the page and enter it.', 'terra-firma' );
		}
		TF_WPF::block( (int) $form_data['id'], $why );
	}

	/** Keep a count for limits when Saved Entries didn't store this submission. */
	public function count( $fields, $entry, $form_data, $entry_id ) {
		$id = isset( $form_data['id'] ) ? (int) $form_data['id'] : 0;
		if ( ! $id || $this->limit( $form_data ) < 1 || isset( TF_WPF::$saved[ $id ] ) ) {
			return;
		}
		TF_WPF::save( $id, $fields, false );
	}
}

return new TF_Mod_Wpf_Limits();

<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Email_Verification extends TF_Module {

	public $id       = 'email_verification';
	public $category = 'login';

	const META = 'tf_email_unverified';

	public function title() {
		return __( 'Email Verification for New Accounts', 'terra-firma' );
	}

	public function description() {
		return __( 'New accounts must click a link in a welcome email before they can log in — stopping fake and mistyped sign-ups. Works with WordPress and WooCommerce registration. Existing users aren’t affected, and you can verify anyone by hand from the Users list.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 'roles', 'type' => 'multicheck', 'label' => __( 'Require it for new accounts with these roles', 'terra-firma' ), 'options' => $this->role_options(), 'default' => array( 'customer', 'subscriber' ) ),
			array( 'key' => 'at_checkout', 'type' => 'checkbox', 'label' => __( 'Also for accounts created while placing an order', 'terra-firma' ), 'default' => false, 'description' => __( 'Off: shoppers who create an account at checkout stay logged in (they’ve just paid with that email).', 'terra-firma' ) ),
			array( 'key' => 'login_after', 'type' => 'checkbox', 'label' => __( 'Log people in when they click the link', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'subject', 'type' => 'text', 'label' => __( 'Email subject', 'terra-firma' ), 'default' => __( 'Please confirm your email for {site}', 'terra-firma' ) ),
			array( 'key' => 'message', 'type' => 'textarea', 'rows' => 4, 'label' => __( 'Email message ({name}, {site}, {link})', 'terra-firma' ), 'default' => __( "Hi {name},\n\nThanks for creating an account at {site}. Please confirm your email address to finish:\n\n{link}\n\nIf you didn't sign up, you can ignore this email.", 'terra-firma' ) ),
		);
	}

	public function init() {
		add_action( 'user_register', array( $this, 'registered' ), 20 );
		add_filter( 'authenticate', array( $this, 'block' ), 90, 1 );
		add_filter( 'woocommerce_registration_auth_new_customer', array( $this, 'no_auto_login' ), 20, 2 );
		add_filter( 'woocommerce_registration_redirect', array( $this, 'after_register' ), 20 );
		add_action( 'init', array( $this, 'links' ), 5 );
		add_filter( 'user_row_actions', array( $this, 'row_action' ), 20, 2 );
		add_action( 'admin_post_tf_mark_verified', array( $this, 'mark_verified' ) );
		add_filter( 'manage_users_columns', array( $this, 'column' ) );
		add_filter( 'manage_users_custom_column', array( $this, 'cell' ), 10, 3 );
		add_action( 'woocommerce_before_customer_login_form', array( $this, 'notices' ) );
		add_filter( 'login_message', array( $this, 'login_message' ) );
	}

	/* ---------------- Registration ---------------- */

	public function registered( $user_id ) {
		// Users created by staff in the admin don't need to verify.
		if ( is_admin() && ! wp_doing_ajax() && current_user_can( 'create_users' ) ) {
			return;
		}
		$at_checkout = did_action( 'woocommerce_checkout_process' ) || doing_action( 'woocommerce_checkout_process' ) || did_action( 'woocommerce_store_api_checkout_update_customer_from_request' ) || ( defined( 'WOOCOMMERCE_CHECKOUT' ) && WOOCOMMERCE_CHECKOUT );
		if ( $at_checkout && ! $this->get( 'at_checkout', false ) ) {
			return;
		}
		$user = get_userdata( $user_id );
		if ( ! $user || ! array_intersect( (array) $user->roles, (array) $this->get( 'roles', array( 'customer', 'subscriber' ) ) ) ) {
			return;
		}
		$this->send( $user );
	}

	private function send( $user ) {
		$token = wp_generate_password( 32, false );
		update_user_meta( $user->ID, self::META, wp_hash_password( $token ) );
		$link = add_query_arg(
			array(
				'tf_verify' => $user->ID,
				'key'       => $token,
			),
			home_url( '/' )
		);
		$vars = array(
			'{name}' => $user->first_name ? $user->first_name : $user->display_name,
			'{site}' => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'{link}' => $link,
		);
		wp_mail( $user->user_email, strtr( (string) $this->get( 'subject', '' ), $vars ), strtr( (string) $this->get( 'message', '' ), $vars ) );
	}

	public function no_auto_login( $auth, $customer_id ) {
		return get_user_meta( $customer_id, self::META, true ) ? false : $auth;
	}

	public function after_register( $url ) {
		// Not logged in after registering means we held the login back for verification.
		return is_user_logged_in() ? $url : add_query_arg( 'tf_verify_sent', '1', wc_get_page_permalink( 'myaccount' ) );
	}

	/* ---------------- Login ---------------- */

	public function block( $user ) {
		if ( $user instanceof WP_User && get_user_meta( $user->ID, self::META, true ) ) {
			$resend = wp_nonce_url( add_query_arg( 'tf_verify_resend', $user->ID, home_url( '/' ) ), 'tf_verify_resend_' . $user->ID );
			return new WP_Error(
				'tf_unverified',
				sprintf(
					/* translators: %s: resend link */
					__( 'Please confirm your email address first — we sent you a link when you signed up. <a href="%s">Send it again</a>', 'terra-firma' ),
					esc_url( $resend )
				)
			);
		}
		return $user;
	}

	public function links() {
		// phpcs:disable WordPress.Security.NonceVerification -- the emailed key is the proof; resend uses its own nonce.
		if ( isset( $_GET['tf_verify'], $_GET['key'] ) ) {
			$uid  = absint( $_GET['tf_verify'] );
			$key  = sanitize_text_field( wp_unslash( $_GET['key'] ) );
			$hash = (string) get_user_meta( $uid, self::META, true );
			$dest = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : wp_login_url();
			if ( '' === $hash ) {
				wp_safe_redirect( add_query_arg( 'tf_verified', 'already', $dest ) );
				exit;
			}
			if ( ! wp_check_password( $key, $hash ) ) {
				wp_safe_redirect( add_query_arg( 'tf_verified', 'bad', $dest ) );
				exit;
			}
			delete_user_meta( $uid, self::META );
			if ( $this->get( 'login_after', true ) && ! is_user_logged_in() ) {
				wp_set_current_user( $uid );
				wp_set_auth_cookie( $uid );
			}
			wp_safe_redirect( add_query_arg( 'tf_verified', '1', $dest ) );
			exit;
		}
		if ( isset( $_GET['tf_verify_resend'], $_GET['_wpnonce'] ) ) {
			$uid = absint( $_GET['tf_verify_resend'] );
			if ( wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'tf_verify_resend_' . $uid ) && get_user_meta( $uid, self::META, true ) ) {
				// One resend every 10 minutes.
				if ( ! get_transient( 'tf_verify_resent_' . $uid ) ) {
					set_transient( 'tf_verify_resent_' . $uid, 1, 10 * MINUTE_IN_SECONDS );
					$this->send( get_userdata( $uid ) );
				}
			}
			$dest = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : wp_login_url();
			wp_safe_redirect( add_query_arg( 'tf_verify_sent', '1', $dest ) );
			exit;
		}
		// phpcs:enable
	}

	private function message_for() {
		// phpcs:disable WordPress.Security.NonceVerification -- display flags.
		if ( isset( $_GET['tf_verify_sent'] ) ) {
			return array( 'notice', __( 'Almost there — check your inbox and click the link to confirm your email.', 'terra-firma' ) );
		}
		$v = isset( $_GET['tf_verified'] ) ? sanitize_key( $_GET['tf_verified'] ) : '';
		// phpcs:enable
		if ( '1' === $v ) {
			return array( 'success', __( 'Thanks — your email is confirmed.', 'terra-firma' ) );
		}
		if ( 'already' === $v ) {
			return array( 'notice', __( 'Your email is already confirmed. Please log in.', 'terra-firma' ) );
		}
		if ( 'bad' === $v ) {
			return array( 'error', __( 'That confirmation link isn’t valid any more. Try logging in to get a new one.', 'terra-firma' ) );
		}
		return null;
	}

	public function notices() {
		$m = $this->message_for();
		if ( $m && function_exists( 'wc_print_notice' ) ) {
			wc_print_notice( esc_html( $m[1] ), $m[0] );
		}
	}

	public function login_message( $msg ) {
		$m = $this->message_for();
		return $m ? $msg . '<p class="message">' . esc_html( $m[1] ) . '</p>' : $msg;
	}

	/* ---------------- Admin ---------------- */

	public function column( $cols ) {
		$cols['tf_verified'] = __( 'Email', 'terra-firma' );
		return $cols;
	}

	public function cell( $out, $col, $user_id ) {
		if ( 'tf_verified' !== $col ) {
			return $out;
		}
		return get_user_meta( $user_id, self::META, true ) ? '<span style="color:#b32d2e">' . esc_html__( 'Not confirmed', 'terra-firma' ) . '</span>' : '<span class="tf-muted">' . esc_html__( 'OK', 'terra-firma' ) . '</span>';
	}

	public function row_action( $actions, $user ) {
		if ( current_user_can( 'edit_user', $user->ID ) && get_user_meta( $user->ID, self::META, true ) ) {
			$actions['tf_verify'] = '<a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=tf_mark_verified&user=' . $user->ID ), 'tf_mark_verified_' . $user->ID ) ) . '">' . esc_html__( 'Mark email confirmed', 'terra-firma' ) . '</a>';
		}
		return $actions;
	}

	public function mark_verified() {
		$uid = isset( $_GET['user'] ) ? absint( $_GET['user'] ) : 0;
		if ( ! $uid || ! current_user_can( 'edit_user', $uid ) || ! check_admin_referer( 'tf_mark_verified_' . $uid ) ) {
			wp_die( esc_html__( 'Sorry, you can’t do that.', 'terra-firma' ) );
		}
		delete_user_meta( $uid, self::META );
		wp_safe_redirect( admin_url( 'users.php' ) );
		exit;
	}
}

return new TF_Mod_Email_Verification();

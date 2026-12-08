<?php
/**
 * WPForms Posts & Accounts: turn an entry into a draft post or page, and create a WordPress
 * account from a form (with a role that can't edit the site).
 */

defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/forms/wpf/class-tf-wpf-module.php';

class TF_Mod_Wpf_Actions extends TF_WPF_Module {

	public $id = 'forms_wpf_actions';

	public function title() {
		return __( 'WPForms Posts & Accounts', 'terra-firma' );
	}

	public function description() {
		return __( 'Turn WPForms entries into draft posts or pages (guest posts, listings, testimonials), and create WordPress accounts from a form with a role you choose — things free WPForms can’t do.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 'notify_user', 'type' => 'checkbox', 'label' => __( 'Email new accounts WordPress’s “set your password” link', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'notify_admin', 'type' => 'checkbox', 'label' => __( 'Tell the site admin about each new account', 'terra-firma' ), 'default' => false ),
		);
	}

	protected function card_note() {
		return __( 'Set each form up in the form builder under Settings → Create a post and Settings → Create an account. Only roles that can’t edit the site can be given out.', 'terra-firma' );
	}

	protected function hooks() {
		TF_WPF::section( 'tf_post', __( 'Create a post', 'terra-firma' ), array( $this, 'builder_post' ) );
		TF_WPF::section( 'tf_user', __( 'Create an account', 'terra-firma' ), array( $this, 'builder_user' ) );
		add_action( 'wpforms_process_before', array( $this, 'check_user' ), 7, 2 );
		add_action( 'wpforms_process_complete', array( $this, 'make_post' ), 25, 4 );
		add_action( 'wpforms_process_complete', array( $this, 'make_user' ), 26, 4 );
	}

	/* ------------------------------------------------------------------ */
	/* Builder                                                             */
	/* ------------------------------------------------------------------ */

	private static function post_types() {
		$out = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $pt ) {
			if ( 'attachment' !== $pt->name ) {
				$out[ $pt->name ] = $pt->labels->singular_name;
			}
		}
		return $out;
	}

	/** Roles that can't edit content or manage anything. */
	public static function safe_roles() {
		$out = array();
		foreach ( wp_roles()->roles as $slug => $r ) {
			$caps = isset( $r['capabilities'] ) ? (array) $r['capabilities'] : array();
			if ( empty( $caps['edit_posts'] ) && empty( $caps['manage_options'] ) && empty( $caps['promote_users'] ) && empty( $caps['edit_users'] ) && empty( $caps['manage_woocommerce'] ) ) {
				$out[ $slug ] = translate_user_role( $r['name'] );
			}
		}
		return $out;
	}

	public function builder_post( $form_data ) {
		TF_WPF::note( __( 'Each entry becomes a post waiting for you to review. Title and content can use smart tags such as <code>{field_id="3"}</code> and <code>{all_fields}</code>.', 'terra-firma' ) );
		TF_WPF::note( TF_WPF::field_help( $form_data ), __( 'Fields in this form', 'terra-firma' ) );
		TF_WPF::field( 'toggle', 'tf_post_on', $form_data, __( 'Create a post from each entry', 'terra-firma' ) );
		TF_WPF::field( 'select', 'tf_post_type', $form_data, __( 'Type', 'terra-firma' ), array( 'default' => 'post', 'options' => self::post_types() ) );
		TF_WPF::field(
			'select',
			'tf_post_status',
			$form_data,
			__( 'Status', 'terra-firma' ),
			array(
				'default' => 'pending',
				'options' => array(
					'pending' => __( 'Pending review', 'terra-firma' ),
					'draft'   => __( 'Draft', 'terra-firma' ),
				),
			)
		);
		TF_WPF::field( 'text', 'tf_post_title', $form_data, __( 'Title', 'terra-firma' ), array( 'placeholder' => '{field_id="1"}' ) );
		TF_WPF::field( 'textarea', 'tf_post_content', $form_data, __( 'Content', 'terra-firma' ), array( 'default' => '{all_fields}', 'rows' => 5 ) );
		TF_WPF::field( 'text', 'tf_post_author', $form_data, __( 'Author user id when the person isn’t logged in', 'terra-firma' ), array( 'placeholder' => '1' ) );
		TF_WPF::field( 'text', 'tf_post_if', $form_data, __( 'Only when', 'terra-firma' ), array( 'placeholder' => '{3} = "Yes"' ) );
	}

	public function builder_user( $form_data ) {
		TF_WPF::note( __( 'Makes a WordPress account from each entry, unless the email address already has one (then the form asks them to log in instead). The person gets WordPress’s own “set your password” email.', 'terra-firma' ) );
		TF_WPF::note( TF_WPF::field_help( $form_data ), __( 'Fields in this form', 'terra-firma' ) );
		$roles = self::safe_roles();
		TF_WPF::field( 'toggle', 'tf_user_on', $form_data, __( 'Create an account from each entry', 'terra-firma' ) );
		TF_WPF::field( 'text', 'tf_user_email', $form_data, __( 'Email field id', 'terra-firma' ), array( 'placeholder' => '2' ) );
		TF_WPF::field( 'text', 'tf_user_name', $form_data, __( 'Name field id (optional)', 'terra-firma' ), array( 'placeholder' => '1' ) );
		TF_WPF::field( 'select', 'tf_user_role', $form_data, __( 'Role', 'terra-firma' ), array( 'default' => isset( $roles['subscriber'] ) ? 'subscriber' : (string) array_key_first( $roles ), 'options' => $roles ) );
		TF_WPF::field( 'toggle', 'tf_user_login', $form_data, __( 'Log them in straight away', 'terra-firma' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Posts                                                               */
	/* ------------------------------------------------------------------ */

	public function make_post( $fields, $entry, $form_data, $entry_id ) {
		if ( ! TF_WPF::setting( $form_data, 'tf_post_on', '' ) || ! TF_WPF::passes( TF_WPF::setting( $form_data, 'tf_post_if', '' ), $fields ) ) {
			return;
		}
		$type = (string) TF_WPF::setting( $form_data, 'tf_post_type', 'post' );
		if ( ! array_key_exists( $type, self::post_types() ) ) {
			return;
		}
		$title   = wp_strip_all_tags( TF_WPF::tags( (string) TF_WPF::setting( $form_data, 'tf_post_title', '' ), $form_data, $fields, false ) );
		$content = wp_kses_post( wpautop( TF_WPF::tags( (string) TF_WPF::setting( $form_data, 'tf_post_content', '{all_fields}' ), $form_data, $fields, true ) ) );
		$author  = get_current_user_id();
		if ( ! $author ) {
			$fixed  = absint( TF_WPF::setting( $form_data, 'tf_post_author', 0 ) );
			$author = $fixed && get_userdata( $fixed ) ? $fixed : 0;
		}
		$status = 'draft' === TF_WPF::setting( $form_data, 'tf_post_status', 'pending' ) ? 'draft' : 'pending';
		$id     = wp_insert_post(
			array(
				'post_type'    => $type,
				'post_status'  => $status,
				'post_title'   => '' !== trim( $title ) ? $title : sprintf( /* translators: %s: form */ __( 'Entry from %s', 'terra-firma' ), $form_data['settings']['form_title'] ?? '' ),
				'post_content' => $content,
				'post_author'  => $author,
			),
			true
		);
		if ( ! is_wp_error( $id ) ) {
			update_post_meta( $id, '_tf_wpf_form', (int) ( $form_data['id'] ?? 0 ) );
			if ( isset( TF_WPF::$saved[ (int) ( $form_data['id'] ?? 0 ) ] ) ) {
				update_post_meta( $id, '_tf_wpf_entry', (int) TF_WPF::$saved[ (int) $form_data['id'] ] );
			}
		}
	}

	/* ------------------------------------------------------------------ */
	/* Accounts                                                            */
	/* ------------------------------------------------------------------ */

	private static function raw( $entry, $id ) {
		$v = $entry['fields'][ $id ] ?? '';
		return is_array( $v ) ? ( $v['primary'] ?? implode( ' ', array_filter( array_map( 'strval', array_filter( $v, 'is_scalar' ) ) ) ) ) : (string) $v;
	}

	/** Stop before anything is saved if the address already has an account. */
	public function check_user( $entry, $form_data ) {
		if ( ! TF_WPF::setting( $form_data, 'tf_user_on', '' ) || is_user_logged_in() ) {
			return;
		}
		$eid   = preg_replace( '/[^0-9]/', '', (string) TF_WPF::setting( $form_data, 'tf_user_email', '' ) );
		$email = sanitize_email( self::raw( $entry, $eid ) );
		if ( $email && email_exists( $email ) ) {
			/* translators: %s: login link */
			TF_WPF::block( (int) $form_data['id'], sprintf( __( 'There’s already an account with that email address. Please <a href="%s">log in</a> first.', 'terra-firma' ), esc_url( wp_login_url() ) ) );
		}
	}

	public function make_user( $fields, $entry, $form_data, $entry_id ) {
		if ( ! TF_WPF::setting( $form_data, 'tf_user_on', '' ) || is_user_logged_in() ) {
			return;
		}
		$eid   = preg_replace( '/[^0-9]/', '', (string) TF_WPF::setting( $form_data, 'tf_user_email', '' ) );
		$email = sanitize_email( (string) ( $fields[ $eid ]['value'] ?? '' ) );
		if ( ! $email || ! is_email( $email ) || email_exists( $email ) ) {
			return;
		}
		$roles = self::safe_roles();
		$role  = (string) TF_WPF::setting( $form_data, 'tf_user_role', 'subscriber' );
		if ( ! isset( $roles[ $role ] ) ) {
			return; // Never hand out a role that can edit the site.
		}
		$base  = sanitize_user( current( explode( '@', $email ) ), true );
		$base  = '' !== $base ? $base : 'user';
		$login = $base;
		for ( $n = 2; username_exists( $login ); $n++ ) {
			$login = $base . $n;
		}
		$nid   = preg_replace( '/[^0-9]/', '', (string) TF_WPF::setting( $form_data, 'tf_user_name', '' ) );
		$first = (string) ( $fields[ $nid ]['first'] ?? '' );
		$last  = (string) ( $fields[ $nid ]['last'] ?? '' );
		$full  = trim( (string) ( $fields[ $nid ]['value'] ?? '' ) );
		if ( '' === $first && '' !== $full ) {
			$parts = explode( ' ', $full, 2 );
			$first = $parts[0];
			$last  = $parts[1] ?? '';
		}
		$uid = wp_insert_user(
			array(
				'user_login'   => $login,
				'user_email'   => $email,
				'user_pass'    => wp_generate_password( 24, true, true ),
				'first_name'   => sanitize_text_field( $first ),
				'last_name'    => sanitize_text_field( $last ),
				'display_name' => '' !== $full ? sanitize_text_field( $full ) : $login,
				'role'         => $role,
			)
		);
		if ( is_wp_error( $uid ) ) {
			return;
		}
		update_user_meta( $uid, '_tf_wpf_form', (int) ( $form_data['id'] ?? 0 ) );
		$notify = $this->get( 'notify_user', true ) ? ( $this->get( 'notify_admin', false ) ? 'both' : 'user' ) : ( $this->get( 'notify_admin', false ) ? 'admin' : '' );
		if ( '' !== $notify ) {
			wp_new_user_notification( $uid, null, $notify );
		}
		if ( TF_WPF::setting( $form_data, 'tf_user_login', '' ) && ! user_can( $uid, 'edit_posts' ) ) {
			wp_set_current_user( $uid );
			wp_set_auth_cookie( $uid, false, is_ssl() );
		}
	}
}

return new TF_Mod_Wpf_Actions();

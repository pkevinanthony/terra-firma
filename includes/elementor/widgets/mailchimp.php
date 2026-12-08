<?php
defined( 'ABSPATH' ) || exit;

class TF_El_Mailchimp extends TF_El_Widget {

	const ID = 'mailchimp';

	protected $scripts = array( 'tf-el-mailchimp' );

	public function get_icon() {
		return 'eicon-mailchimp';
	}

	public function get_keywords() {
		return array( 'mailchimp', 'newsletter', 'subscribe', 'signup', 'email', 'list' );
	}

	protected function register_controls() {
		$this->section( 'c_mc', __( 'Signup form', 'terra-firma' ) );
		$this->textarea(
			'action',
			__( 'Mailchimp form address', 'terra-firma' ),
			'',
			array(
				'rows'        => 3,
				'placeholder' => 'https://yourname.us21.list-manage.com/subscribe/post?u=…&id=…',
				'description' => __( 'In Mailchimp: Audience › Signup forms › Embedded forms. Copy the address in action="…" (or paste the whole embed code here).', 'terra-firma' ),
			)
		);
		$this->select( 'layout', __( 'Layout', 'terra-firma' ), array( 'inline' => __( 'Field and button on one line', 'terra-firma' ), 'stack' => __( 'One under the other', 'terra-firma' ) ), 'inline' );
		$this->toggle( 'names', __( 'First and last name fields', 'terra-firma' ), '' );
		$this->text( 'email_label', __( 'Email label', 'terra-firma' ), __( 'Email address', 'terra-firma' ) );
		$this->text( 'button', __( 'Button text', 'terra-firma' ), __( 'Subscribe', 'terra-firma' ) );
		$this->textarea( 'consent', __( 'Consent text (empty: no checkbox)', 'terra-firma' ), '' );
		$this->text( 'success', __( 'Thank-you message', 'terra-firma' ), __( 'Almost done: check your inbox to confirm.', 'terra-firma' ) );
		$this->end();
		$this->section( 's_mc', __( 'Form', 'terra-firma' ), 'style' );
		$this->color( 'accent', __( 'Button color', 'terra-firma' ), '{{WRAPPER}} .tf-mc', '--tf-mc-accent' );
		$this->slider( 'radius', __( 'Corner radius', 'terra-firma' ), '{{WRAPPER}} .tf-mc', '--tf-mc-r', 8, array( 'px' => array( 'min' => 0, 'max' => 30 ) ) );
		$this->typo( 'typo', '{{WRAPPER}} .tf-mc input, {{WRAPPER}} .tf-mc button' );
		$this->end();
	}

	/** The list-manage.com action address, from an address or a whole embed code. */
	public static function action( $raw ) {
		$raw = html_entity_decode( (string) $raw );
		if ( preg_match( '#https://[a-z0-9.-]+\.list-manage\.com/subscribe/post\?[^"\'\s<>]+#i', $raw, $m ) ) {
			return esc_url_raw( $m[0] );
		}
		return '';
	}

	protected function render() {
		$s   = $this->s();
		$act = self::action( $s['action'] );
		if ( '' === $act ) {
			if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
				echo '<p class="tf-el-empty">' . esc_html__( 'Paste your Mailchimp embedded form address to connect this form.', 'terra-firma' ) . '</p>';
			}
			return;
		}
		parse_str( (string) wp_parse_url( $act, PHP_URL_QUERY ), $q );
		$hp  = 'b_' . sanitize_key( $q['u'] ?? '' ) . '_' . sanitize_key( $q['id'] ?? '' );
		$uid = 'tf-mc-' . $this->get_id();
		$cfg = array(
			'ok'   => (string) $s['success'],
			'fail' => __( 'Something went wrong. Please try again.', 'terra-firma' ),
			'busy' => __( 'Sending…', 'terra-firma' ),
		);
		echo '<form class="tf-mc tf-mc-' . esc_attr( 'stack' === $s['layout'] ? 'stack' : 'inline' ) . '" action="' . esc_url( $act ) . '" method="post" target="_blank" novalidate data-tf-mailchimp="' . esc_attr( wp_json_encode( $cfg ) ) . '">';
		echo '<div class="tf-mc-fields">';
		if ( self::on( $s, 'names' ) ) {
			echo '<p class="tf-mc-f"><label for="' . esc_attr( $uid ) . '-f">' . esc_html__( 'First name', 'terra-firma' ) . '</label><input type="text" name="FNAME" id="' . esc_attr( $uid ) . '-f" autocomplete="given-name" /></p>';
			echo '<p class="tf-mc-f"><label for="' . esc_attr( $uid ) . '-l">' . esc_html__( 'Last name', 'terra-firma' ) . '</label><input type="text" name="LNAME" id="' . esc_attr( $uid ) . '-l" autocomplete="family-name" /></p>';
		}
		echo '<p class="tf-mc-f tf-mc-email"><label for="' . esc_attr( $uid ) . '-e">' . esc_html( $s['email_label'] ) . '</label><input type="email" name="EMAIL" id="' . esc_attr( $uid ) . '-e" required autocomplete="email" /></p>';
		echo '<div class="tf-mc-hp" aria-hidden="true"><input type="text" name="' . esc_attr( $hp ) . '" tabindex="-1" value="" /></div>';
		echo '<button type="submit" class="tf-mc-btn">' . esc_html( $s['button'] ) . '</button></div>';
		if ( '' !== trim( (string) $s['consent'] ) ) {
			echo '<p class="tf-mc-consent"><label><input type="checkbox" required /> <span>' . esc_html( $s['consent'] ) . '</span></label></p>';
		}
		echo '<p class="tf-mc-msg" role="status" aria-live="polite"></p></form>';
	}
}

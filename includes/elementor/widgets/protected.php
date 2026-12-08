<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;

class TF_El_Protected extends TF_El_Widget {

	const ID = 'protected';

	public function get_icon() {
		return 'eicon-lock';
	}

	public function get_keywords() {
		return array( 'protected', 'password', 'members', 'role', 'private', 'locked', 'gate' );
	}

	protected function register_controls() {
		$roles = array();
		if ( function_exists( 'wp_roles' ) ) {
			foreach ( wp_roles()->get_names() as $k => $n ) {
				$roles[ $k ] = translate_user_role( $n );
			}
		}
		$this->section( 'c_rule', __( 'Who can see it', 'terra-firma' ) );
		$this->select( 'mode', __( 'Show the content to', 'terra-firma' ), array( 'password' => __( 'Visitors who enter a password', 'terra-firma' ), 'logged_in' => __( 'Anyone signed in', 'terra-firma' ), 'role' => __( 'Signed-in users with certain roles', 'terra-firma' ) ), 'password' );
		$this->text( 'password', __( 'Password', 'terra-firma' ), '', array( 'condition' => array( 'mode' => 'password' ), 'description' => __( 'Editors of this page can read it. Use a shared password, not anyone’s account password.', 'terra-firma' ) ) );
		$this->number( 'remember_days', __( 'Remember the password for (days, 0 = until the browser closes)', 'terra-firma' ), 0, array( 'min' => 0, 'max' => 365, 'condition' => array( 'mode' => 'password' ) ) );
		$this->add_control( 'roles', array( 'label' => __( 'Roles', 'terra-firma' ), 'type' => CM::SELECT2, 'multiple' => true, 'options' => $roles, 'default' => array( 'administrator' ), 'condition' => array( 'mode' => 'role' ) ) );
		$this->toggle( 'preview', __( 'Show the protected content while editing', 'terra-firma' ) );
		$this->end();
		$this->section( 'c_content', __( 'Protected content', 'terra-firma' ) );
		foreach ( self::content_source_fields() as $f ) {
			$name = $f['name'];
			unset( $f['name'] );
			if ( 'content' === $name ) {
				$f['default'] = __( 'Only people who are allowed in see this. Replace it with your own content, or pick a saved template.', 'terra-firma' );
			}
			$this->add_control( $name, $f );
		}
		$this->end();
		$this->section( 'c_locked', __( 'What others see', 'terra-firma' ) );
		$this->text( 'locked_title', __( 'Title', 'terra-firma' ), __( 'This content is protected', 'terra-firma' ) );
		$this->textarea( 'locked_text', __( 'Message', 'terra-firma' ), __( 'Enter the password to view it.', 'terra-firma' ) );
		$this->text( 'button', __( 'Button text', 'terra-firma' ), __( 'Unlock', 'terra-firma' ), array( 'condition' => array( 'mode' => 'password' ) ) );
		$this->text( 'wrong', __( 'Wrong password message', 'terra-firma' ), __( 'That password didn’t work. Please try again.', 'terra-firma' ), array( 'condition' => array( 'mode' => 'password' ) ) );
		$this->toggle( 'login_link', __( 'Show a sign-in link', 'terra-firma' ), 'yes', array( 'condition' => array( 'mode!' => 'password' ) ) );
		$this->toggle( 'hide_locked', __( 'Show nothing at all instead', 'terra-firma' ), '' );
		$this->end();
		$this->section( 's_box', __( 'Locked box', 'terra-firma' ), 'style' );
		$this->box( 'box', '{{WRAPPER}} .tf-prot-locked' );
		$this->color( 'accent', __( 'Accent color', 'terra-firma' ), '{{WRAPPER}} .tf-prot-locked', '--tf-prot-accent' );
		$this->end();
	}

	private function allowed( $s ) {
		$mode = $s['mode'];
		if ( 'logged_in' === $mode ) {
			return is_user_logged_in();
		}
		if ( 'role' === $mode ) {
			if ( ! is_user_logged_in() ) {
				return false;
			}
			return (bool) array_intersect( (array) wp_get_current_user()->roles, (array) $s['roles'] );
		}
		$pw = (string) $s['password'];
		if ( '' === $pw ) {
			return false;
		}
		$c = 'tf_prot_' . $this->get_id();
		return isset( $_COOKIE[ $c ] ) && hash_equals( TF_El::protected_token( $this->get_id(), $pw ), (string) $_COOKIE[ $c ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	}

	protected function render() {
		$s = $this->s();
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // Each visitor sees a different version of this page.
		}
		$edit = \Elementor\Plugin::$instance->editor->is_edit_mode();
		if ( ( $edit && self::on( $s, 'preview' ) ) || ( ! $edit && $this->allowed( $s ) ) ) {
			echo '<div class="tf-prot-content">' . self::panel_content( $s['source'], $s['content'], $s['template'] ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
			return;
		}
		if ( self::on( $s, 'hide_locked' ) && ! $edit ) {
			return;
		}
		$eid = $this->get_id();
		echo '<div class="tf-prot-locked" id="tf-prot-' . esc_attr( $eid ) . '"><svg class="tf-prot-icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="10.5" width="14" height="10" rx="2" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M8 10.5V8a4 4 0 0 1 8 0v2.5" fill="none" stroke="currentColor" stroke-width="1.8"/></svg>';
		if ( '' !== (string) $s['locked_title'] ) {
			echo '<h3 class="tf-prot-title">' . esc_html( $s['locked_title'] ) . '</h3>';
		}
		if ( '' !== (string) $s['locked_text'] ) {
			echo '<p class="tf-prot-text">' . esc_html( $s['locked_text'] ) . '</p>';
		}
		if ( 'password' === $s['mode'] ) {
			$state = isset( $_GET['tf-prot'] ) ? sanitize_key( wp_unslash( $_GET['tf-prot'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
			$doc   = \Elementor\Plugin::$instance->documents->get_current();
			$doc   = $doc ? $doc->get_main_id() : get_the_ID();
			$uid   = 'tf-prot-pw-' . $eid;
			if ( 'no' === $state ) {
				echo '<p class="tf-prot-error" role="alert">' . esc_html( $s['wrong'] ) . '</p>';
			} elseif ( 'wait' === $state ) {
				echo '<p class="tf-prot-error" role="alert">' . esc_html__( 'Too many tries. Please wait 15 minutes and try again.', 'terra-firma' ) . '</p>';
			}
			echo '<form class="tf-prot-form" method="post" action=""><input type="hidden" name="tf_prot_eid" value="' . esc_attr( $eid ) . '" /><input type="hidden" name="tf_prot_doc" value="' . (int) $doc . '" />';
			echo '<label class="screen-reader-text" for="' . esc_attr( $uid ) . '">' . esc_html__( 'Password', 'terra-firma' ) . '</label><input type="password" id="' . esc_attr( $uid ) . '" name="tf_prot_pw" required autocomplete="current-password" placeholder="' . esc_attr__( 'Password', 'terra-firma' ) . '"' . ( $state ? ' aria-invalid="true"' : '' ) . ' />';
			echo '<button type="submit">' . esc_html( $s['button'] ) . '</button></form>';
		} elseif ( self::on( $s, 'login_link' ) && ! is_user_logged_in() ) {
			echo '<a class="tf-prot-login" href="' . esc_url( wp_login_url( get_permalink() ) ) . '">' . esc_html__( 'Sign in', 'terra-firma' ) . '</a>';
		}
		echo '</div>';
	}
}

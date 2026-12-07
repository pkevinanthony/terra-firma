<?php
defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/forms/class-tf-forms-module.php';

class TF_Mod_Forms_Flow extends TF_Forms_Module {

	public $id   = 'forms_flow';
	public $wide = true;

	public function title() {
		return __( 'Form Flow & Content', 'terra-firma' );
	}

	public function description() {
		return __( 'Smoother journeys for Gravity Forms: reload a form after it’s sent, let people click between pages, preview answers before submitting, lock content until a form is filled in, carry answers from one form into the next, show entry details on a thank-you page, and log new users straight in after registration.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 'gate_days', 'type' => 'number', 'label' => __( 'Unlocked content stays open for (days)', 'terra-firma' ), 'default' => 30 ),
			array( 'key' => 's_gate', 'type' => 'section', 'label' => __( 'Lock content behind a form', 'terra-firma' ), 'description' => __( 'Wrap content in [tf_gated form="1"]…[/tf_gated]. Visitors see the form until they send it, then the content.', 'terra-firma' ) ),
			array( 'key' => 's_entry', 'type' => 'section', 'label' => __( 'Entry details on a thank-you page', 'terra-firma' ), 'description' => __( 'With “Entry details on the redirect page” on, the page the form redirects to can use merge tags like {Name:1} or [tf_entry field="3"].', 'terra-firma' ) ),
			array( 'key' => 's_pass', 'type' => 'section', 'label' => __( 'Carry answers to another form', 'terra-firma' ), 'description' => __( 'Works automatically in the same browser. To continue on another device, put ?{tf_passthrough_url} on a link in a notification.', 'terra-firma' ) ),
		);
	}

	protected function card_note() {
		return __( 'Each form’s options are in its Settings → “Flow (Terra Firma)”.', 'terra-firma' );
	}

	protected function hooks() {
		TF_GF::form_section(
			__( 'Flow (Terra Firma)', 'terra-firma' ),
			array(
				array( 'name' => 'tfReloadAfter', 'type' => 'text', 'input_type' => 'number', 'label' => __( 'Reset the form this many seconds after it’s sent', 'terra-firma' ), 'description' => __( 'Blank or 0 to keep the confirmation message.', 'terra-firma' ) ),
				array( 'name' => 'tfReloadLink', 'type' => 'toggle', 'label' => __( 'Add a “Send another response” link to the confirmation', 'terra-firma' ) ),
				array( 'name' => 'tfPageNav', 'type' => 'toggle', 'label' => __( 'Let people click the page steps to jump between pages', 'terra-firma' ) ),
				array( 'name' => 'tfPreview', 'type' => 'toggle', 'label' => __( 'Fill merge tags in HTML fields on later pages (e.g. a review page using {all_fields})', 'terra-firma' ) ),
				array( 'name' => 'tfGate', 'type' => 'toggle', 'label' => __( 'Unlock [tf_gated] content when this form is sent', 'terra-firma' ) ),
				array( 'name' => 'tfPassFrom', 'type' => 'text', 'input_type' => 'number', 'label' => __( 'Fill fields from an earlier form (form ID)', 'terra-firma' ), 'description' => __( 'Fields with the same label (or admin label) are filled with the visitor’s answers from that form.', 'terra-firma' ) ),
				array( 'name' => 'tfEntryInPage', 'type' => 'toggle', 'label' => __( 'Entry details on the redirect page (merge tags and [tf_entry])', 'terra-firma' ) ),
				array( 'name' => 'tfAutoLogin', 'type' => 'toggle', 'label' => __( 'Log people in straight after this form registers them (User Registration add-on)', 'terra-firma' ) ),
			)
		);

		add_filter( 'gform_confirmation', array( $this, 'confirmation' ), 20, 4 );
		add_filter( 'gform_pre_render', array( $this, 'pre_render' ), 15 );
		add_filter( 'gform_get_form_filter', array( $this, 'form_html' ), 20, 2 );
		add_action( 'gform_after_submission', array( $this, 'after_submission' ), 20, 2 );
		add_filter( 'gform_replace_merge_tags', array( $this, 'merge_tags' ), 20, 3 );
		add_filter( 'gform_custom_merge_tags', array( $this, 'merge_tag_list' ), 20, 4 );
		add_action( 'gform_user_registered', array( $this, 'auto_login' ), 20, 4 );
		add_filter( 'the_content', array( $this, 'page_merge_tags' ), 8 );
		add_shortcode( 'tf_gated', array( $this, 'gated' ) );
		add_shortcode( 'tf_entry', array( $this, 'entry_shortcode' ) );
	}

	/* ---------------- Confirmation: reload, gate, redirect entry ---------------- */

	public function confirmation( $confirmation, $form, $entry, $ajax ) {
		if ( is_array( $confirmation ) && isset( $confirmation['redirect'] ) ) {
			if ( TF_GF::form_on( $form, 'tfEntryInPage' ) && ! empty( $entry['id'] ) ) {
				$confirmation['redirect'] = add_query_arg( 'tf_eid', rawurlencode( TF_GF::token( $entry['id'], 'eid' ) ), $confirmation['redirect'] );
			}
			return $confirmation;
		}
		if ( ! is_string( $confirmation ) ) {
			return $confirmation;
		}
		$fid    = (int) $form['id'];
		$secs   = (int) TF_GF::form_prop( $form, 'tfReloadAfter', 0 );
		$extra  = '';
		$script = '';
		if ( TF_GF::form_on( $form, 'tfReloadLink' ) ) {
			$extra .= '<p class="tf-gf-again"><a href="#" data-tf-reload="' . $fid . '">' . esc_html__( 'Send another response', 'terra-firma' ) . '</a></p>';
		}
		if ( $secs > 0 ) {
			$script .= 'setTimeout(function(){tfGfReload(' . $fid . ');},' . ( $secs * 1000 ) . ');';
		}
		if ( TF_GF::form_on( $form, 'tfGate' ) ) {
			$script .= 'var w=document.getElementById("gform_confirmation_wrapper_' . $fid . '")||document.getElementById("gform_wrapper_' . $fid . '");if(w&&w.closest&&w.closest(".tf-gate")){location.reload();}';
		}
		if ( $extra || $script ) {
			$reload  = 'window.tfGfReload=window.tfGfReload||function(id){var u=location.href.split("#")[0];location.href=u;};';
			$reload .= 'document.addEventListener("click",function(e){var a=e.target.closest&&e.target.closest("[data-tf-reload]");if(a){e.preventDefault();tfGfReload(a.getAttribute("data-tf-reload"));}});';
			// The confirmation is injected into the page after AJAX submissions, so run once it's in the DOM.
			$confirmation .= $extra . '<script>(function(){' . $reload . 'function go(){' . $script . '}if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",go);}else{setTimeout(go,50);}})();</script>';
		}
		return $confirmation;
	}

	/* ---------------- Rendering: preview + passthrough ---------------- */

	public function pre_render( $form ) {
		if ( ! is_array( $form ) || empty( $form['fields'] ) ) {
			return $form;
		}
		// Preview: fill merge tags in HTML fields from what's been entered so far.
		if ( TF_GF::form_on( $form, 'tfPreview' ) && rgpost( 'is_submit_' . $form['id'] ) && class_exists( 'GFFormsModel' ) ) {
			$lead = GFFormsModel::get_current_lead();
			if ( is_array( $lead ) ) {
				foreach ( $form['fields'] as $f ) {
					if ( 'html' === $f->type && false !== strpos( (string) $f->content, '{' ) ) {
						$f->content = GFCommon::replace_variables( $f->content, $form, $lead, false, true, false, 'html' );
					}
				}
			}
		}
		// Passthrough: fill matching fields from an earlier entry.
		$src_form_id = (int) TF_GF::form_prop( $form, 'tfPassFrom', 0 );
		if ( $src_form_id && ! rgpost( 'is_submit_' . $form['id'] ) ) {
			$entry = $this->passthrough_entry( $src_form_id );
			if ( $entry ) {
				$this->prefill( $form, $entry );
			}
		}
		return $form;
	}

	private function passthrough_entry( $src_form_id ) {
		$token = '';
		if ( isset( $_GET['tf_ep'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- signed token.
			$token = sanitize_text_field( wp_unslash( $_GET['tf_ep'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		} elseif ( isset( $_COOKIE[ 'tf_ep_' . $src_form_id ] ) ) {
			$token = sanitize_text_field( wp_unslash( $_COOKIE[ 'tf_ep_' . $src_form_id ] ) );
		}
		$id = $token ? TF_GF::verify( $token, 'ep' ) : 0;
		if ( ! $id ) {
			return null;
		}
		$entry = GFAPI::get_entry( $id );
		if ( is_wp_error( $entry ) || (int) $entry['form_id'] !== $src_form_id || 'active' !== $entry['status'] ) {
			return null;
		}
		return $entry;
	}

	private function label_key( $f ) {
		$l = '' !== (string) $f->adminLabel ? $f->adminLabel : $f->label;
		return strtolower( trim( wp_strip_all_tags( (string) $l ) ) );
	}

	private function prefill( $form, $entry ) {
		$src = GFAPI::get_form( $entry['form_id'] );
		if ( ! $src ) {
			return;
		}
		$by_label = array();
		foreach ( $src['fields'] as $sf ) {
			$k = $this->label_key( $sf );
			if ( '' !== $k && ! isset( $by_label[ $k ] ) ) {
				$by_label[ $k ] = $sf;
			}
		}
		foreach ( $form['fields'] as $f ) {
			$k = $this->label_key( $f );
			if ( '' === $k || ! isset( $by_label[ $k ] ) || in_array( $f->type, array( 'html', 'section', 'page', 'captcha', 'fileupload', 'password' ), true ) ) {
				continue;
			}
			$sf = $by_label[ $k ];
			if ( is_array( $f->choices ) && $f->choices ) {
				$vals = array();
				if ( is_array( $sf->inputs ) && $sf->inputs ) {
					foreach ( $sf->inputs as $in ) {
						$v = (string) rgar( $entry, (string) $in['id'] );
						if ( '' !== $v ) {
							$vals[] = $v;
						}
					}
				} else {
					$raw  = (string) rgar( $entry, (string) $sf->id );
					$json = json_decode( $raw, true );
					$vals = is_array( $json ) ? $json : array_map( 'trim', explode( ',', $raw ) );
				}
				$choices = $f->choices;
				foreach ( $choices as &$c ) {
					$c['isSelected'] = in_array( (string) $c['value'], $vals, true ) || in_array( (string) $c['text'], $vals, true );
				}
				unset( $c );
				$f->choices = $choices;
				continue;
			}
			if ( is_array( $f->inputs ) && $f->inputs && is_array( $sf->inputs ) && $f->type === $sf->type ) {
				$inputs = $f->inputs;
				foreach ( $inputs as $i => $in ) {
					$suffix = substr( (string) $in['id'], strlen( (string) $f->id ) );
					$v      = rgar( $entry, $sf->id . $suffix );
					if ( '' !== (string) $v ) {
						$inputs[ $i ]['defaultValue'] = $v;
					}
				}
				$f->inputs = $inputs;
				continue;
			}
			$v = rgar( $entry, (string) $sf->id );
			if ( '' !== (string) $v && ! is_array( $f->inputs ) ) {
				$f->defaultValue = $v;
			}
		}
	}

	/* ---------------- Page navigation ---------------- */

	public function form_html( $html, $form ) {
		if ( is_array( $form ) && TF_GF::form_on( $form, 'tfPageNav' ) ) {
			$fid   = (int) $form['id'];
			$html .= '<script>(function(){var fid=' . $fid . ';document.addEventListener("click",function(e){var s=e.target.closest&&e.target.closest("#gf_page_steps_"+fid+" .gf_step");if(!s||s.classList.contains("gf_step_active")){return;}var m=/gf_step_\\d+_(\\d+)/.exec(s.id);if(!m||!window.jQuery){return;}jQuery("#gform_target_page_number_"+fid).val(m[1]);jQuery("#gform_"+fid).trigger("submit",[true]);});})();</script>';
			TF_GF::asset( 'tf-gf-steps-css', '.gf_page_steps .gf_step{cursor:pointer}.gf_page_steps .gf_step_active{cursor:default}', 'css' );
		}
		return $html;
	}

	/* ---------------- After submission: gate + passthrough cookies ---------------- */

	private function set_cookie( $name, $value, $expires ) {
		if ( headers_sent() ) {
			return;
		}
		setcookie(
			$name,
			$value,
			array(
				'expires'  => $expires,
				'path'     => COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => COOKIE_DOMAIN,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
		$_COOKIE[ $name ] = $value;
	}

	public function after_submission( $entry, $form ) {
		if ( empty( $entry['id'] ) || 'spam' === rgar( $entry, 'status' ) ) {
			return;
		}
		$fid = (int) $form['id'];
		if ( TF_GF::form_on( $form, 'tfGate' ) ) {
			$days = max( 1, (int) $this->get( 'gate_days', 30 ) );
			$exp  = time() + $days * DAY_IN_SECONDS;
			$this->set_cookie( 'tf_gate_' . $fid, TF_GF::token( $fid . '.' . $exp, 'gate' ), $exp );
			if ( is_user_logged_in() ) {
				update_user_meta( get_current_user_id(), 'tf_gate_' . $fid, $exp );
			}
		}
		if ( $this->is_passthrough_source( $fid ) ) {
			$this->set_cookie( 'tf_ep_' . $fid, TF_GF::token( $entry['id'], 'ep' ), 0 ); // Session cookie: cleared when the browser closes.
		}
	}

	private function is_passthrough_source( $fid ) {
		foreach ( GFAPI::get_forms() as $f ) {
			if ( (int) TF_GF::form_prop( $f, 'tfPassFrom', 0 ) === (int) $fid ) {
				return true;
			}
		}
		return false;
	}

	/* ---------------- Merge tags ---------------- */

	public function merge_tag_list( $tags, $form_id, $fields, $element_id ) {
		$tags[] = array( 'tag' => '{tf_passthrough_url}', 'label' => __( 'Passthrough link parameter (Terra Firma)', 'terra-firma' ) );
		return $tags;
	}

	public function merge_tags( $text, $form, $entry ) {
		if ( false !== strpos( $text, '{tf_passthrough_url}' ) ) {
			$v    = ! empty( $entry['id'] ) ? 'tf_ep=' . rawurlencode( TF_GF::token( $entry['id'], 'ep' ) ) : '';
			$text = str_replace( '{tf_passthrough_url}', $v, $text );
		}
		return $text;
	}

	/* ---------------- Gated content ---------------- */

	private function has_access( $fid ) {
		$fid = (int) $fid;
		if ( is_user_logged_in() && (int) get_user_meta( get_current_user_id(), 'tf_gate_' . $fid, true ) > time() ) {
			return true;
		}
		$c = isset( $_COOKIE[ 'tf_gate_' . $fid ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ 'tf_gate_' . $fid ] ) ) : '';
		$raw = $c ? TF_GF::verify_raw( $c, 'gate' ) : '';
		if ( ! $raw ) {
			return false;
		}
		$parts = explode( '.', $raw );
		return 2 === count( $parts ) && (int) $parts[0] === $fid && (int) $parts[1] > time();
	}

	public function gated( $atts, $content = '' ) {
		$atts = shortcode_atts(
			array(
				'form'  => 0,
				'title' => 'false',
				'description' => 'true',
			),
			$atts,
			'tf_gated'
		);
		$fid = absint( $atts['form'] );
		if ( ! $fid ) {
			return '';
		}
		if ( $this->has_access( $fid ) ) {
			return do_shortcode( $content );
		}
		if ( ! function_exists( 'gravity_form' ) ) {
			return '';
		}
		$form_html = gravity_form( $fid, 'true' === $atts['title'], 'true' === $atts['description'], false, null, true, 0, false );
		return '<div class="tf-gate" data-form="' . $fid . '">' . $form_html . '</div>';
	}

	/* ---------------- Entry on the redirect page ---------------- */

	private function page_entry() {
		static $cache = null;
		if ( null !== $cache ) {
			return $cache;
		}
		$cache = false;
		$t     = isset( $_GET['tf_eid'] ) ? sanitize_text_field( wp_unslash( $_GET['tf_eid'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- signed token.
		$id    = $t ? TF_GF::verify( $t, 'eid' ) : 0;
		if ( $id ) {
			$entry = GFAPI::get_entry( $id );
			if ( ! is_wp_error( $entry ) ) {
				$form = GFAPI::get_form( $entry['form_id'] );
				if ( $form && TF_GF::form_on( $form, 'tfEntryInPage' ) ) {
					$cache = array( $form, $entry );
				}
			}
		}
		return $cache;
	}

	public function page_merge_tags( $content ) {
		if ( false === strpos( (string) $content, '{' ) || ! in_the_loop() ) {
			return $content;
		}
		$pe = $this->page_entry();
		if ( ! $pe ) {
			return $content;
		}
		return GFCommon::replace_variables( $content, $pe[0], $pe[1], false, true, false, 'html' );
	}

	public function entry_shortcode( $atts ) {
		$atts = shortcode_atts( array( 'field' => '' ), $atts, 'tf_entry' );
		$pe   = $this->page_entry();
		if ( ! $pe || '' === $atts['field'] ) {
			return '';
		}
		$key = preg_replace( '/[^0-9.]/', '', (string) $atts['field'] );
		if ( '' === $key ) {
			return esc_html( GFCommon::replace_variables( '{' . sanitize_text_field( $atts['field'] ) . '}', $pe[0], $pe[1], false, true, false, 'text' ) );
		}
		$field = GFAPI::get_field( $pe[0], (int) $key );
		$value = rgar( $pe[1], $key );
		if ( $field && false === strpos( $key, '.' ) ) {
			$value = $field->get_value_export( $pe[1], $key, true );
		}
		return esc_html( (string) $value );
	}

	/* ---------------- Auto login ---------------- */

	public function auto_login( $user_id, $feed, $entry, $password ) {
		if ( is_user_logged_in() || ! $user_id ) {
			return;
		}
		$form = GFAPI::get_form( rgar( $entry, 'form_id' ) );
		if ( ! $form || ! TF_GF::form_on( $form, 'tfAutoLogin' ) ) {
			return;
		}
		$user = get_userdata( $user_id );
		if ( ! $user || user_can( $user, 'edit_posts' ) ) {
			return; // Never auto-login accounts that can edit content.
		}
		wp_set_current_user( $user_id );
		wp_set_auth_cookie( $user_id, false, is_ssl() );
	}
}

return new TF_Mod_Forms_Flow();

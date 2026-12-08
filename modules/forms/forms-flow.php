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
			array( 'key' => 's_popup', 'type' => 'section', 'label' => __( 'Forms in a popup', 'terra-firma' ), 'description' => __( '[tf_form_popup form="1" button="Get in touch"] adds a button that opens the form in a popup. Options: delay="10" (seconds), exit="yes" (when the mouse leaves the page), scroll="50" (% scrolled), once="yes" (open automatically only once per visitor). Any link to #tf-popup-1 opens it too.', 'terra-firma' ) ),
			array( 'key' => 'draft_days', 'type' => 'number', 'label' => __( 'Keep auto-saved answers in the visitor’s browser for (days)', 'terra-firma' ), 'default' => 7 ),
			array( 'key' => 'entry_link_days', 'type' => 'number', 'label' => __( 'Thank-you page entry links work for (days)', 'terra-firma' ), 'default' => 7 ),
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
				array( 'name' => 'tfTransitions', 'type' => 'toggle', 'label' => __( 'Slide between pages instantly (checks required fields before moving on)', 'terra-firma' ) ),
				array( 'name' => 'tfAutoSave', 'type' => 'toggle', 'label' => __( 'Auto-save answers in the visitor’s browser and restore them if they come back', 'terra-firma' ), 'description' => __( 'Kept on their device only. Passwords, card numbers and uploads are never saved.', 'terra-firma' ) ),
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
		add_shortcode( 'tf_form_popup', array( $this, 'popup' ) );
	}

	/* ---------------- Confirmation: reload, gate, redirect entry ---------------- */

	public function confirmation( $confirmation, $form, $entry, $ajax ) {
		if ( is_array( $confirmation ) && isset( $confirmation['redirect'] ) ) {
			if ( TF_GF::form_on( $form, 'tfEntryInPage' ) && ! empty( $entry['id'] ) ) {
				// Signed with an expiry so a shared or bookmarked thank-you link stops showing the answers.
				$exp                      = time() + max( 1, (int) $this->get( 'entry_link_days', 7 ) ) * DAY_IN_SECONDS;
				$confirmation['redirect'] = add_query_arg( 'tf_eid', rawurlencode( TF_GF::token( $entry['id'] . '.' . $exp, 'eid' ) ), $confirmation['redirect'] );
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
		if ( TF_GF::form_on( $form, 'tfAutoSave' ) ) {
			$script .= 'try{Object.keys(localStorage).forEach(function(k){if(k.indexOf("tf_gf_draft_' . $fid . '|")===0){localStorage.removeItem(k);}});}catch(e){}';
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
		if ( ! is_array( $form ) ) {
			return $html;
		}
		$fid = (int) $form['id'];
		if ( TF_GF::form_on( $form, 'tfTransitions' ) ) {
			$html .= '<script>window.tfGfSlide=window.tfGfSlide||{};window.tfGfSlide[' . $fid . ']={nav:' . ( TF_GF::form_on( $form, 'tfPageNav' ) ? 'true' : 'false' ) . ',req:' . wp_json_encode( __( 'This field is required.', 'terra-firma' ) ) . '};</script>';
			TF_GF::asset( 'tf-gf-slide', self::slide_js() );
			TF_GF::asset( 'tf-gf-slide-css', '@keyframes tfGfIn{from{opacity:0;transform:translateX(var(--tf-dx,24px))}to{opacity:1;transform:none}}.gform_page.tf-in{animation:tfGfIn .28s ease-out}@media (prefers-reduced-motion:reduce){.gform_page.tf-in{animation:none}}', 'css' );
		}
		if ( TF_GF::form_on( $form, 'tfAutoSave' ) ) {
			$html .= '<script>window.tfGfDraft=window.tfGfDraft||{};window.tfGfDraft[' . $fid . ']={days:' . max( 1, (int) $this->get( 'draft_days', 7 ) ) . ',msg:' . wp_json_encode( __( 'We restored the answers you started earlier.', 'terra-firma' ) ) . ',clear:' . wp_json_encode( __( 'Start over', 'terra-firma' ) ) . '};</script>';
			TF_GF::asset( 'tf-gf-draft', self::draft_js() );
		}
		if ( TF_GF::form_on( $form, 'tfPageNav' ) && ! TF_GF::form_on( $form, 'tfTransitions' ) ) {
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
		$raw   = $t ? TF_GF::verify_raw( $t, 'eid' ) : '';
		$parts = explode( '.', $raw );
		$id    = 2 === count( $parts ) && (int) $parts[1] >= time() ? (int) $parts[0] : 0;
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

	/* ---------------- Popups ---------------- */

	public function popup( $atts ) {
		$a   = shortcode_atts(
			array(
				'form'        => 0,
				'button'      => __( 'Open form', 'terra-firma' ),
				'title'       => 'true',
				'description' => 'true',
				'delay'       => '',
				'exit'        => '',
				'scroll'      => '',
				'once'        => '',
				'class'       => '',
			),
			$atts,
			'tf_form_popup'
		);
		$fid = absint( $a['form'] );
		if ( ! $fid || ! function_exists( 'gravity_form' ) ) {
			return '';
		}
		static $done = array();
		$out = '';
		if ( '' !== $a['button'] ) {
			$out .= '<button type="button" class="tf-popup-open wp-element-button ' . esc_attr( $a['class'] ) . '" data-tf-popup="' . $fid . '" aria-haspopup="dialog">' . esc_html( $a['button'] ) . '</button>';
		}
		if ( isset( $done[ $fid ] ) ) {
			return $out; // One dialog per form per page; extra shortcodes just add buttons.
		}
		$done[ $fid ] = true;
		$form_html    = gravity_form( $fid, 'true' === $a['title'], 'true' === $a['description'], false, null, true, 0, false );
		$auto         = array(
			'delay'  => (int) $a['delay'],
			'exit'   => in_array( strtolower( $a['exit'] ), array( 'yes', 'true', '1' ), true ),
			'scroll' => (int) $a['scroll'],
			'once'   => in_array( strtolower( $a['once'] ), array( 'yes', 'true', '1' ), true ),
		);
		$out .= '<dialog class="tf-popup" id="tf-popup-' . $fid . '" data-auto="' . esc_attr( wp_json_encode( $auto ) ) . '" aria-label="' . esc_attr__( 'Form', 'terra-firma' ) . '"><button type="button" class="tf-popup-close" aria-label="' . esc_attr__( 'Close', 'terra-firma' ) . '">&times;</button>' . $form_html . '</dialog>';
		TF_GF::asset( 'tf-gf-popup-css', '.tf-popup{border:0;border-radius:10px;padding:28px;max-width:min(640px,94vw);width:100%;box-shadow:0 20px 60px rgba(0,0,0,.3)}.tf-popup::backdrop{background:rgba(0,0,0,.5)}.tf-popup-close{position:absolute;top:8px;right:10px;border:0;background:none;font-size:28px;line-height:1;cursor:pointer;padding:4px 8px}', 'css' );
		TF_GF::asset( 'tf-gf-popup', self::popup_js() );
		return $out;
	}

	private static function popup_js() {
		return <<<'JS'
(function(){function store(k,v){try{if(v===undefined){return localStorage.getItem(k);}localStorage.setItem(k,v);}catch(e){return null;}}
function open(d){if(!d||d.open){return;}if(typeof d.showModal==='function'){d.showModal();}else{d.setAttribute('open','');}var f=d.querySelector('input:not([type=hidden]),select,textarea');if(f){setTimeout(function(){f.focus();},30);}}
function close(d){if(typeof d.close==='function'){d.close();}else{d.removeAttribute('open');}}
document.addEventListener('click',function(e){var b=e.target.closest&&e.target.closest('[data-tf-popup]');if(b){e.preventDefault();open(document.getElementById('tf-popup-'+b.getAttribute('data-tf-popup')));return;}
var a=e.target.closest&&e.target.closest('a[href^="#tf-popup-"]');if(a){e.preventDefault();open(document.querySelector(a.getAttribute('href')));return;}
var x=e.target.closest&&e.target.closest('.tf-popup-close');if(x){close(x.closest('dialog'));return;}
if(e.target.tagName==='DIALOG'&&e.target.classList.contains('tf-popup')){var r=e.target.getBoundingClientRect();if(e.clientX<r.left||e.clientX>r.right||e.clientY<r.top||e.clientY>r.bottom){close(e.target);}}});
document.querySelectorAll('dialog.tf-popup').forEach(function(d){var a={};try{a=JSON.parse(d.getAttribute('data-auto')||'{}');}catch(e){}var key='tf_popup_seen_'+d.id,fired=false;
function auto(){if(fired||(a.once&&store(key))){return;}fired=true;if(a.once){store(key,'1');}open(d);}
if(a.delay>0){setTimeout(auto,a.delay*1000);}if(a.exit){document.addEventListener('mouseout',function(e){if(!e.relatedTarget&&e.clientY<=0){auto();}});}
if(a.scroll>0){window.addEventListener('scroll',function(){var h=document.documentElement;if((h.scrollTop+window.innerHeight)/h.scrollHeight*100>=a.scroll){auto();}},{passive:true});}});})();
JS;
	}

	/* ---------------- Page transitions ---------------- */

	private static function slide_js() {
		return <<<'JS'
(function(){
function pages(fid){return Array.prototype.slice.call(document.querySelectorAll('#gform_'+fid+' .gform_page'));}
function cur(fid){var ps=pages(fid);for(var i=0;i<ps.length;i++){if(ps[i].style.display!=='none'&&getComputedStyle(ps[i]).display!=='none'){return i;}}return 0;}
function visible(el){return !!(el.offsetWidth||el.offsetHeight||el.getClientRects().length);}
function check(fid,page){var C=window.tfGfSlide[fid],ok=true,first=null;page.querySelectorAll('.gfield').forEach(function(g){var old=g.querySelector('.tf-soft-error');if(old){old.remove();g.classList.remove('gfield_error');}});
page.querySelectorAll('.gfield.gfield_contains_required').forEach(function(g){if(!visible(g)){return;}var ins=g.querySelectorAll('input:not([type=hidden]):not([type=button]):not([type=submit]),select,textarea'),filled=false;
ins.forEach(function(i){if(i.type==='checkbox'||i.type==='radio'){if(i.checked){filled=true;}}else if(String(i.value).trim()!==''){filled=true;}});if(!ins.length){filled=true;}
if(!filled){ok=false;g.classList.add('gfield_error');var m=document.createElement('div');m.className='gfield_description validation_message gfield_validation_message tf-soft-error';m.textContent=C.req;g.appendChild(m);if(!first){first=g;}}});
page.querySelectorAll('input,select,textarea').forEach(function(i){if(ok&&visible(i)&&i.willValidate&&!i.checkValidity()){ok=false;i.reportValidity();}});
if(first){first.scrollIntoView({behavior:'smooth',block:'center'});var f=first.querySelector('input,select,textarea');if(f){f.focus();}}return ok;}
function empty(p){var gs=p.querySelectorAll('.gfield');if(!gs.length){return false;}for(var i=0;i<gs.length;i++){if(gs[i].style.display!=='none'){return false;}}return true;}
function go(fid,to,dir){var ps=pages(fid),from=cur(fid);while(to>0&&to<ps.length-1&&empty(ps[to])){to+=dir;}if(to<0||to>=ps.length||to===from){return;}
ps[from].style.display='none';ps[to].style.display='';ps[to].style.setProperty('--tf-dx',(dir>0?24:-24)+'px');ps[to].classList.remove('tf-in');void ps[to].offsetWidth;ps[to].classList.add('tf-in');
var src=document.getElementById('gform_source_page_number_'+fid),tgt=document.getElementById('gform_target_page_number_'+fid);if(src){src.value=to+1;}if(tgt){tgt.value=to+2>ps.length?0:to+2;}
var n=ps.length,pct=Math.round((to+1)/n*100),bar=document.querySelector('#gf_progressbar_wrapper_'+fid+' .gf_progressbar_percentage');if(bar){bar.style.width=pct+'%';var sp=bar.querySelector('span');if(sp){sp.textContent=pct+'%';}}
var title=document.querySelector('#gf_progressbar_wrapper_'+fid+' .gf_progressbar_title');if(title){title.textContent=title.textContent.replace(/\d+(\D+)\d+/,(to+1)+'$1'+n);}
document.querySelectorAll('#gf_page_steps_'+fid+' .gf_step').forEach(function(s,i){s.classList.toggle('gf_step_active',i===to);s.classList.toggle('gf_step_completed',i<to);s.classList.toggle('gf_step_pending',i>to);});
var w=document.getElementById('gform_wrapper_'+fid);if(w&&w.getBoundingClientRect().top<0){w.scrollIntoView({behavior:'smooth'});}var f=ps[to].querySelector('input:not([type=hidden]),select,textarea');if(f){f.focus({preventScroll:true});}
if(window.jQuery){jQuery(document).trigger('gform_page_loaded',[fid,to+1]);}}
document.addEventListener('click',function(e){var b=e.target.closest&&e.target.closest('.gform_next_button,.gform_previous_button,.gf_step');if(!b){return;}var form=b.closest('form[id^=gform_]');if(!form){return;}
var fid=form.id.replace('gform_','');var C=(window.tfGfSlide||{})[fid];if(!C){return;}var ps=pages(fid),from=cur(fid);
if(b.classList.contains('gf_step')){if(!C.nav){return;}var m=/gf_step_\d+_(\d+)/.exec(b.id);if(!m){return;}var to=+m[1]-1;e.preventDefault();e.stopImmediatePropagation();if(to>from&&!check(fid,ps[from])){return;}go(fid,to,to>from?1:-1);return;}
e.preventDefault();e.stopImmediatePropagation();if(b.classList.contains('gform_next_button')){if(check(fid,ps[from])){go(fid,from+1,1);}}else{go(fid,from-1,-1);}},true);
document.querySelectorAll('.gf_page_steps .gf_step').forEach(function(s){var f=s.closest('.gform_wrapper');if(f&&(window.tfGfSlide||{})[f.id.replace('gform_wrapper_','')]&&(window.tfGfSlide[f.id.replace('gform_wrapper_','')]||{}).nav){s.style.cursor='pointer';}});})();
JS;
	}

	/* ---------------- Auto-save drafts ---------------- */

	private static function draft_js() {
		return <<<'JS'
(function(){function ls(){try{return window.localStorage;}catch(e){return null;}}var S=ls();if(!S){return;}
function key(fid){return 'tf_gf_draft_'+fid+'|'+location.pathname;}
function skip(el){var t=(el.type||'').toLowerCase();return !el.name||/^(hidden|password|file|submit|button|image)$/.test(t)||/^(gform_|is_submit_|state_|gform_unique_id|input_\d+_cc|ak_)/.test(el.name)||el.closest('.gfield--type-creditcard,.ginput_container_creditcard,.gform_validation_container,.gfield--type-honeypot');}
function collect(form){var d={};Array.prototype.forEach.call(form.elements,function(el){if(skip(el)){return;}if(el.type==='checkbox'||el.type==='radio'){if(el.checked){(d[el.name]=d[el.name]||[]).push(el.value);}return;}
if(el.tagName==='SELECT'&&el.multiple){d[el.name]=Array.prototype.map.call(el.selectedOptions,function(o){return o.value;});return;}if(String(el.value)!==''){d[el.name]=el.value;}});return d;}
function anyFilled(form){return Array.prototype.some.call(form.elements,function(el){if(skip(el)){return false;}if(el.type==='checkbox'||el.type==='radio'){return el.checked&&!el.defaultChecked;}return el.tagName!=='SELECT'&&String(el.value)!==''&&el.value!==el.defaultValue;});}
function restore(form,d){Array.prototype.forEach.call(form.elements,function(el){if(skip(el)||!(el.name in d)){return;}var v=d[el.name];if(el.type==='checkbox'||el.type==='radio'){el.checked=[].concat(v).indexOf(el.value)>-1;}
else if(el.tagName==='SELECT'&&el.multiple){Array.prototype.forEach.call(el.options,function(o){o.selected=[].concat(v).indexOf(o.value)>-1;});}else{el.value=v;}el.dispatchEvent(new Event('change',{bubbles:true}));});}
function setup(fid){var C=window.tfGfDraft[fid],form=document.getElementById('gform_'+fid);if(!C||!form||form.tfDraft){return;}form.tfDraft=1;var k=key(fid),raw=null;try{raw=JSON.parse(S.getItem(k)||'null');}catch(e){}
if(raw&&raw.t&&Date.now()-raw.t>C.days*864e5){S.removeItem(k);raw=null;}
if(raw&&raw.d&&!anyFilled(form)){restore(form,raw.d);var n=document.createElement('div');n.className='tf-draft-note gform_validation_errors';n.style.cssText='background:#f0f6fc;border:1px solid #c5d9ed;color:#1d2327;padding:10px 12px;border-radius:4px;margin-bottom:12px';n.setAttribute('role','status');
n.textContent=C.msg+' ';var a=document.createElement('button');a.type='button';a.textContent=C.clear;a.style.cssText='all:unset;display:inline;color:inherit;text-decoration:underline;cursor:pointer;font:inherit';a.addEventListener('click',function(){S.removeItem(k);form.reset();n.remove();});n.appendChild(a);form.insertBefore(n,form.firstChild);}
var t;function save(){clearTimeout(t);t=setTimeout(function(){try{S.setItem(k,JSON.stringify({t:Date.now(),d:collect(form)}));}catch(e){}},400);}form.addEventListener('input',save);form.addEventListener('change',save);}
function scan(){Object.keys(window.tfGfDraft||{}).forEach(setup);}scan();if(window.jQuery){jQuery(document).on('gform_post_render',function(e,fid){if((window.tfGfDraft||{})[fid]){var f=document.getElementById('gform_'+fid);if(f){f.tfDraft=0;}setup(String(fid));}});}})();
JS;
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

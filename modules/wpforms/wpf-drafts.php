<?php
/**
 * WPForms Save & Resume: a "Save and finish later" button that gives people a private link back to
 * their half-finished form, and (opt-in, with a notice on the form) keeping what people typed into
 * forms they didn't send, under WPForms → Saved Entries → Partial.
 */

defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/forms/wpf/class-tf-wpf-module.php';

class TF_Mod_Wpf_Drafts extends TF_WPF_Module {

	public $id = 'forms_wpf_drafts';

	const AJAX = 'tf_wpf_draft';

	/** Forms on this page using a feature: form id => array( save, partial, resume data ). */
	private $forms = array();

	public function title() {
		return __( 'WPForms Save & Resume', 'terra-firma' );
	}

	public function description() {
		return __( 'A “Save and finish later” button that gives people a private link back to their half-finished WPForms form, and — if you switch it on for a form, with a notice shown on the form — keeping what people typed into forms they never sent, so you can follow up.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 'keep_days', 'type' => 'number', 'label' => __( 'Delete saved drafts and unsent answers after (days)', 'terra-firma' ), 'default' => 30, 'min' => 1, 'max' => 365 ),
		);
	}

	protected function card_note() {
		return __( 'Switch each form on in the form builder under Settings → Save & resume. Unsent answers appear under WPForms → Saved Entries → Partial (needs Saved Entries on to view them). Anyone with a resume link can open that draft, so it’s shown only to the person who saved it.', 'terra-firma' );
	}

	protected function hooks() {
		TF_WPF::section( 'tf_drafts', __( 'Save & resume', 'terra-firma' ), array( $this, 'builder' ) );
		add_action( 'wpforms_display_submit_after', array( $this, 'button' ), 20, 1 );
		add_action( 'wpforms_frontend_output_after', array( $this, 'collect' ), 20, 2 );
		add_action( 'wp_footer', array( $this, 'script' ), 60 );
		add_action( 'wp_ajax_' . self::AJAX, array( $this, 'ajax' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX, array( $this, 'ajax' ) );
		add_action( 'wpforms_process_complete', array( $this, 'forget' ), 50, 4 );
		add_action( 'tf_wpf_draft_prune', array( $this, 'prune' ) );
		if ( ! wp_next_scheduled( 'tf_wpf_draft_prune' ) ) {
			wp_schedule_event( time() + 2 * HOUR_IN_SECONDS, 'daily', 'tf_wpf_draft_prune' );
		}
	}

	public function builder( $form_data ) {
		TF_WPF::field( 'toggle', 'tf_save_on', $form_data, __( 'Show a “Save and finish later” button', 'terra-firma' ) );
		TF_WPF::field( 'text', 'tf_save_label', $form_data, __( 'Button text', 'terra-firma' ), array( 'default' => __( 'Save and finish later', 'terra-firma' ) ) );
		TF_WPF::field( 'textarea', 'tf_save_msg', $form_data, __( 'Message with the link', 'terra-firma' ), array( 'default' => __( 'Your answers are saved. Bookmark or copy this private link to come back and finish:', 'terra-firma' ), 'rows' => 2 ) );
		TF_WPF::note( __( 'Keeps what people type even if they never press Send, so you can follow up. Only switch this on where people would expect it, and keep the notice — it’s shown under the form.', 'terra-firma' ), __( 'Unsent answers', 'terra-firma' ) );
		TF_WPF::field( 'toggle', 'tf_partial_on', $form_data, __( 'Keep answers from forms that weren’t sent', 'terra-firma' ) );
		TF_WPF::field( 'textarea', 'tf_partial_notice', $form_data, __( 'Notice shown under the form', 'terra-firma' ), array( 'default' => __( 'We save what you type here as you go, so we can help if you don’t finish.', 'terra-firma' ), 'rows' => 2 ) );
	}

	/* ------------------------------------------------------------------ */
	/* Storage                                                             */
	/* ------------------------------------------------------------------ */

	private static function find( $token, $form_id = 0 ) {
		if ( ! preg_match( '/^[a-f0-9]{32}$/', (string) $token ) || ! TF_WPF::table_exists() ) {
			return null;
		}
		global $wpdb;
		$t   = TF_WPF::table();
		$sql = "SELECT * FROM {$t} WHERE source = %s AND status IN ('draft','partial')" . ( $form_id ? ' AND form_id = %d' : '' ) . ' LIMIT 1';
		$row = $form_id ? $wpdb->get_row( $wpdb->prepare( $sql, 'tok:' . $token, $form_id ), ARRAY_A ) : $wpdb->get_row( $wpdb->prepare( $sql, 'tok:' . $token ), ARRAY_A ); // phpcs:ignore WordPress.DB
		if ( $row ) {
			$row['fields'] = json_decode( (string) $row['fields'], true );
			$row['fields'] = is_array( $row['fields'] ) ? $row['fields'] : array();
		}
		return $row;
	}

	/** Readable answers (for Saved Entries) from the raw input map. */
	private static function readable( $raw, $form_data ) {
		$out = array();
		foreach ( isset( $form_data['fields'] ) ? (array) $form_data['fields'] : array() as $f ) {
			$id   = (string) $f['id'];
			$base = 'wpforms[fields][' . $id . ']';
			$bits = array();
			foreach ( $raw as $name => $v ) {
				if ( $name === $base || 0 === strpos( $name, $base . '[' ) ) {
					foreach ( (array) $v as $one ) {
						if ( is_scalar( $one ) && '' !== trim( (string) $one ) ) {
							$bits[] = sanitize_textarea_field( (string) $one );
						}
					}
				}
			}
			if ( $bits ) {
				$multi      = in_array( $f['type'] ?? '', array( 'checkbox' ), true );
				$out[ $id ] = array(
					'name'  => wp_strip_all_tags( (string) ( $f['label'] ?? '' ) ),
					'type'  => (string) ( $f['type'] ?? '' ),
					'value' => implode( $multi ? "\n" : ' ', $bits ),
				);
			}
		}
		return $out;
	}

	public function ajax() {
		$form_id = isset( $_POST['form_id'] ) ? absint( $_POST['form_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- public, rate-limited; the token is the key.
		$kind    = isset( $_POST['kind'] ) && 'partial' === $_POST['kind'] ? 'partial' : 'draft'; // phpcs:ignore WordPress.Security.NonceVerification
		$token   = isset( $_POST['token'] ) ? sanitize_key( wp_unslash( $_POST['token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$json    = isset( $_POST['data'] ) ? (string) wp_unslash( $_POST['data'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
		$page    = isset( $_POST['page'] ) ? esc_url_raw( wp_unslash( $_POST['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$form    = TF_WPF::form_data( $form_id );
		$key     = 'draft' === $kind ? 'tf_save_on' : 'tf_partial_on';
		if ( ! $form || ! TF_WPF::setting( $form, $key, '' ) || strlen( $json ) > 65536 ) {
			wp_send_json_error( null, 400 );
		}
		// At most 40 saves per visitor every 10 minutes.
		$rl = 'tf_wpf_dr_' . md5( TF_WPF::ip() );
		$n  = (int) get_transient( $rl );
		if ( $n >= 40 ) {
			wp_send_json_error( null, 429 );
		}
		set_transient( $rl, $n + 1, 10 * MINUTE_IN_SECONDS );

		$raw = json_decode( $json, true );
		$raw = is_array( $raw ) ? array_filter(
			$raw,
			function ( $v, $k ) {
				return is_string( $k ) && 0 === strpos( $k, 'wpforms[fields][' ) && ( is_scalar( $v ) || is_array( $v ) );
			},
			ARRAY_FILTER_USE_BOTH
		) : array();
		$fields = self::readable( $raw, $form );
		if ( 'partial' === $kind && ! $fields ) {
			wp_send_json_success( array( 'token' => $token ) );
		}
		$fields['_raw'] = $raw;
		$token          = preg_match( '/^[a-f0-9]{32}$/', $token ) ? $token : bin2hex( random_bytes( 16 ) );
		TF_WPF::install();
		global $wpdb;
		$t   = TF_WPF::table();
		$row = self::find( $token, $form_id );
		$set = array(
			'fields'  => wp_json_encode( $fields ),
			'email'   => substr( TF_WPF::email_of( $fields ), 0, 190 ),
			'updated' => current_time( 'mysql', true ),
		);
		if ( $row ) {
			$wpdb->update( $t, $set + array( 'status' => 'draft' === $kind ? 'draft' : $row['status'] ), array( 'id' => (int) $row['id'] ) ); // phpcs:ignore WordPress.DB
		} else {
			$wpdb->insert( // phpcs:ignore WordPress.DB
				$t,
				$set + array(
					'form_id' => $form_id,
					'created' => current_time( 'mysql', true ),
					'status'  => $kind,
					'user_id' => get_current_user_id(),
					'ip'      => substr( TF_WPF::ip(), 0, 64 ),
					'source'  => 'tok:' . $token,
				)
			);
		}
		$url = '';
		if ( 'draft' === $kind ) {
			$home = wp_parse_url( home_url(), PHP_URL_HOST );
			$base = $page && wp_parse_url( $page, PHP_URL_HOST ) === $home ? remove_query_arg( 'tf_resume', $page ) : home_url( '/' );
			$url  = add_query_arg( 'tf_resume', $token, $base );
		}
		wp_send_json_success(
			array(
				'token' => $token,
				'url'   => $url,
			)
		);
	}

	/** A sent form no longer needs its draft or unsent copy. */
	public function forget( $fields, $entry, $form_data, $entry_id ) {
		$token = isset( $_POST['tf_wpf_token'] ) ? sanitize_key( wp_unslash( $_POST['tf_wpf_token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$row   = $token ? self::find( $token, (int) ( $form_data['id'] ?? 0 ) ) : null;
		if ( $row ) {
			global $wpdb;
			$wpdb->delete( TF_WPF::table(), array( 'id' => (int) $row['id'] ) ); // phpcs:ignore WordPress.DB
		}
	}

	public function prune() {
		if ( ! TF_WPF::table_exists() ) {
			return;
		}
		global $wpdb;
		$t    = TF_WPF::table();
		$days = max( 1, (int) $this->get( 'keep_days', 30 ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE status IN ('draft','partial') AND COALESCE(updated, created) < %s", gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB
	}

	/* ------------------------------------------------------------------ */
	/* Front end                                                           */
	/* ------------------------------------------------------------------ */

	public function button( $form_data ) {
		$id      = (int) ( $form_data['id'] ?? 0 );
		$save    = (bool) TF_WPF::setting( $form_data, 'tf_save_on', '' );
		$partial = (bool) TF_WPF::setting( $form_data, 'tf_partial_on', '' );
		if ( $save ) {
			echo '<button type="button" class="wpforms-submit tf-wpf-save" data-form="' . (int) $id . '" style="margin-left:.5em">' . esc_html( (string) TF_WPF::setting( $form_data, 'tf_save_label', __( 'Save and finish later', 'terra-firma' ) ) ) . '</button>';
			echo '<div class="tf-wpf-saved" hidden style="margin-top:12px;padding:12px 14px;border:1px solid rgba(0,0,0,.15);border-radius:8px"><p style="margin:0 0 6px">' . esc_html( (string) TF_WPF::setting( $form_data, 'tf_save_msg', __( 'Your answers are saved. Bookmark or copy this private link to come back and finish:', 'terra-firma' ) ) ) . '</p><input type="text" readonly class="tf-wpf-link" style="width:100%"><button type="button" class="tf-wpf-copy" style="margin-top:6px">' . esc_html__( 'Copy link', 'terra-firma' ) . '</button></div>';
		}
		if ( $partial ) {
			echo '<p class="tf-wpf-partial-notice" style="font-size:.85em;opacity:.75;margin-top:10px">' . esc_html( (string) TF_WPF::setting( $form_data, 'tf_partial_notice', __( 'We save what you type here as you go, so we can help if you don’t finish.', 'terra-firma' ) ) ) . '</p>';
		}
	}

	public function collect( $form_data, $form = null ) {
		$id      = (int) ( $form_data['id'] ?? 0 );
		$save    = (bool) TF_WPF::setting( $form_data, 'tf_save_on', '' );
		$partial = (bool) TF_WPF::setting( $form_data, 'tf_partial_on', '' );
		if ( ! $save && ! $partial ) {
			return;
		}
		$resume = null;
		$token  = isset( $_GET['tf_resume'] ) ? sanitize_key( wp_unslash( $_GET['tf_resume'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( $save && $token ) {
			$row = self::find( $token, $id );
			if ( $row && 'draft' === $row['status'] ) {
				$resume = array(
					'token' => $token,
					'data'  => $row['fields']['_raw'] ?? array(),
				);
			}
		}
		$this->forms[ $id ] = array(
			'save'    => $save,
			'partial' => $partial,
			'resume'  => $resume,
		);
	}

	public function script() {
		if ( ! $this->forms ) {
			return;
		}
		$cfg = array(
			'ajax'  => admin_url( 'admin-ajax.php' ),
			'forms' => $this->forms,
		);
		echo '<script id="tf-wpf-drafts">window.tfWpfDrafts=' . wp_json_encode( $cfg ) . ';' . self::js() . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput -- JSON config and static JS.
	}

	private static function js() {
		return <<<'JS'
(function(){var C=window.tfWpfDrafts;
function tok(){var a=new Uint8Array(16);(window.crypto||window.msCrypto).getRandomValues(a);return Array.prototype.map.call(a,function(b){return('0'+b.toString(16)).slice(-2);}).join('');}
function data(form){var d={},any=false;Array.prototype.forEach.call(form.elements,function(e){if(!e.name||e.name.indexOf('wpforms[fields][')!==0||e.type==='file'||e.type==='password'){return;}
if(e.type==='checkbox'){if(e.checked){(d[e.name]=d[e.name]||[]).push(e.value);any=true;}return;}
if(e.type==='radio'){if(e.checked){d[e.name]=e.value;any=true;}return;}
if(e.tagName==='SELECT'&&e.multiple){d[e.name]=Array.prototype.map.call(e.selectedOptions,function(o){return o.value;});return;}
d[e.name]=e.value;if(e.value!==''&&e.offsetParent!==null){any=true;}});return any?d:null;}
function send(form,kind,beacon,cb){var id=form.getAttribute('data-formid'),d=data(form);if(!d){if(cb){cb(null);}return;}
var t=form.querySelector('input[name=tf_wpf_token]');var b=new FormData();b.append('action','tf_wpf_draft');b.append('form_id',id);b.append('kind',kind);b.append('token',t?t.value:'');b.append('data',JSON.stringify(d));b.append('page',location.href);
if(beacon&&navigator.sendBeacon){navigator.sendBeacon(C.ajax,b);return;}
fetch(C.ajax,{method:'POST',body:b,credentials:'same-origin'}).then(function(r){return r.json();}).then(function(j){if(j&&j.success&&cb){cb(j.data);}}).catch(function(){if(cb){cb(null);}});}
function fill(form,d){Object.keys(d).forEach(function(n){var v=d[n];form.querySelectorAll('[name="'+n.replace(/"/g,'\\"')+'"]').forEach(function(e){
if(e.type==='checkbox'){e.checked=Array.isArray(v)&&v.indexOf(e.value)>-1;}else if(e.type==='radio'){e.checked=e.value===v;}else if(e.type!=='file'){e.value=Array.isArray(v)?v.join(' '):v;}
e.dispatchEvent(new Event('change',{bubbles:true}));});});}
function init(){Object.keys(C.forms).forEach(function(id){var cfg=C.forms[id],form=document.querySelector('form.wpforms-form[data-formid="'+id+'"]');if(!form||form.dataset.tfDraft){return;}form.dataset.tfDraft='1';
var t=document.createElement('input');t.type='hidden';t.name='tf_wpf_token';t.value=cfg.resume?cfg.resume.token:(cfg.partial?tok():'');form.appendChild(t);
if(cfg.resume){fill(form,cfg.resume.data);}
var btn=form.querySelector('.tf-wpf-save');if(btn){btn.addEventListener('click',function(){btn.disabled=true;send(form,'draft',false,function(r){btn.disabled=false;if(!r||!r.url){return;}t.value=r.token;var box=form.querySelector('.tf-wpf-saved');box.hidden=false;box.querySelector('.tf-wpf-link').value=r.url;});});
var cp=form.querySelector('.tf-wpf-copy');if(cp){cp.addEventListener('click',function(){var i=form.querySelector('.tf-wpf-link');i.select();if(navigator.clipboard){navigator.clipboard.writeText(i.value);}else{document.execCommand('copy');}});}}
if(cfg.partial){var timer=null,sent=false;form.addEventListener('submit',function(){sent=true;},true);
form.addEventListener('input',function(){clearTimeout(timer);timer=setTimeout(function(){if(!sent){send(form,'partial',false);}},4000);});
window.addEventListener('pagehide',function(){if(!sent){send(form,'partial',true);}});}});}
if(document.readyState==='loading'){document.addEventListener('DOMContentLoaded',init);}else{init();}
})();
JS;
	}
}

return new TF_Mod_Wpf_Drafts();

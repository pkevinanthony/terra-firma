<?php
defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/forms/class-tf-forms-module.php';

class TF_Mod_Forms_Fields extends TF_Forms_Module {

	public $id   = 'forms_fields';
	public $wide = true;

	public function title() {
		return __( 'Form Field Extras', 'terra-firma' );
	}

	public function description() {
		return __( 'Extra powers for Gravity Forms fields, set in each field’s Advanced tab: unique reference numbers, minimum/maximum word counts, limits on ticked boxes, smarter date pickers, read-only fields, copying values between fields, scroll-to-accept terms, shuffled choices and auto-growing text boxes.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 'expand_textareas', 'type' => 'checkbox', 'label' => __( 'Let paragraph boxes grow as people type (all forms)', 'terra-firma' ), 'default' => true ),
		);
	}

	protected function card_note() {
		return __( 'Open a form, click a field, then the Advanced tab: the Terra Firma options appear for the field types they apply to.', 'terra-firma' );
	}

	protected function hooks() {
		$text_like = array( 'text', 'textarea', 'post_title', 'post_excerpt', 'post_content' );
		$all       = array( 'text', 'textarea', 'select', 'multiselect', 'number', 'checkbox', 'radio', 'name', 'date', 'time', 'phone', 'address', 'website', 'email', 'list', 'hidden', 'post_title', 'post_content', 'post_excerpt' );

		TF_GF::field_setting( 'tfUniqueId', array( 'label' => __( 'Fill with a unique ID (Terra Firma)', 'terra-firma' ), 'type' => 'select', 'types' => array( 'text', 'hidden' ), 'options' => array( '' => __( 'Off', 'terra-firma' ), 'sequential' => __( 'Sequential number (1001, 1002…)', 'terra-firma' ), 'numeric' => __( 'Random digits', 'terra-firma' ), 'alphanumeric' => __( 'Random letters and digits', 'terra-firma' ) ), 'help' => __( 'Generated when the form is submitted. The field is hidden from visitors.', 'terra-firma' ) ) );
		TF_GF::field_setting( 'tfUidPrefix', array( 'label' => __( 'ID prefix', 'terra-firma' ), 'types' => array( 'text', 'hidden' ), 'placeholder' => 'REF-' ) );
		TF_GF::field_setting( 'tfUidLength', array( 'label' => __( 'Random ID length / sequential start', 'terra-firma' ), 'type' => 'number', 'types' => array( 'text', 'hidden' ), 'placeholder' => '8 or 1000' ) );
		TF_GF::field_setting( 'tfMinWords', array( 'label' => __( 'Minimum words (Terra Firma)', 'terra-firma' ), 'type' => 'number', 'types' => $text_like ) );
		TF_GF::field_setting( 'tfMaxWords', array( 'label' => __( 'Maximum words', 'terra-firma' ), 'type' => 'number', 'types' => $text_like ) );
		TF_GF::field_setting( 'tfMinChecked', array( 'label' => __( 'Tick at least (Terra Firma)', 'terra-firma' ), 'type' => 'number', 'types' => array( 'checkbox' ) ) );
		TF_GF::field_setting( 'tfMaxChecked', array( 'label' => __( 'Tick at most', 'terra-firma' ), 'type' => 'number', 'types' => array( 'checkbox' ) ) );
		TF_GF::field_setting( 'tfMinDate', array( 'label' => __( 'Earliest date (Terra Firma)', 'terra-firma' ), 'types' => array( 'date' ), 'placeholder' => 'today, +2 days, 2027-01-31 or field:5', 'help' => __( 'Use “today”, “+3 days”, a date (YYYY-MM-DD) or “field:ID” for another date field.', 'terra-firma' ) ) );
		TF_GF::field_setting( 'tfMaxDate', array( 'label' => __( 'Latest date', 'terra-firma' ), 'types' => array( 'date' ), 'placeholder' => '+6 months' ) );
		TF_GF::field_setting( 'tfBlockDays', array( 'label' => __( 'Block these weekdays', 'terra-firma' ), 'types' => array( 'date' ), 'placeholder' => 'Sat, Sun' ) );
		TF_GF::field_setting( 'tfBlockDates', array( 'label' => __( 'Block these dates', 'terra-firma' ), 'types' => array( 'date' ), 'placeholder' => '2026-12-25, 2027-01-01' ) );
		TF_GF::field_setting( 'tfReadOnly', array( 'label' => __( 'Read-only (visitors can see but not change it) (Terra Firma)', 'terra-firma' ), 'type' => 'checkbox', 'types' => $all ) );
		TF_GF::field_setting( 'tfCopyFrom', array( 'label' => __( 'Copy the value from field ID (Terra Firma)', 'terra-firma' ), 'type' => 'number', 'types' => $all ) );
		TF_GF::field_setting( 'tfCopyWhen', array( 'label' => __( '…only while this checkbox field is ticked (field ID, optional)', 'terra-firma' ), 'type' => 'number', 'types' => $all ) );
		TF_GF::field_setting( 'tfScrollAccept', array( 'label' => __( 'Require scrolling to the end of the terms before ticking (Terra Firma)', 'terra-firma' ), 'type' => 'checkbox', 'types' => array( 'consent' ) ) );
		TF_GF::field_setting( 'tfRandomize', array( 'label' => __( 'Shuffle the choices for each visitor (Terra Firma)', 'terra-firma' ), 'type' => 'checkbox', 'types' => array( 'radio', 'checkbox', 'select', 'multiselect' ) ) );

		add_filter( 'gform_pre_render', array( $this, 'pre_render' ), 20 );
		add_filter( 'gform_field_content', array( $this, 'field_content' ), 20, 5 );
		add_filter( 'gform_field_css_class', array( $this, 'css_class' ), 20, 3 );
		add_filter( 'gform_field_validation', array( $this, 'validate' ), 20, 4 );
		add_filter( 'gform_entry_post_save', array( $this, 'unique_ids' ), 5, 2 );
		add_filter( 'gform_get_form_filter', array( $this, 'form_script' ), 20, 2 );
		if ( $this->get( 'expand_textareas', true ) ) {
			TF_GF::asset( 'tf-gf-expand', "document.addEventListener('input',function(e){var t=e.target;if(t&&t.tagName==='TEXTAREA'&&t.closest('.gform_wrapper')){t.style.height='auto';t.style.height=(t.scrollHeight+2)+'px';}});" );
		}
	}

	/* ---------------- Render ---------------- */

	public function pre_render( $form ) {
		if ( ! is_array( $form ) || empty( $form['fields'] ) ) {
			return $form;
		}
		foreach ( $form['fields'] as $field ) {
			if ( TF_GF::prop( $field, 'tfRandomize' ) && is_array( $field->choices ) && count( $field->choices ) > 1 ) {
				$choices = $field->choices;
				$keep    = array();
				foreach ( $choices as $i => $c ) {
					if ( ! empty( $c['isOtherChoice'] ) ) {
						$keep[] = $c;
						unset( $choices[ $i ] );
					}
				}
				shuffle( $choices );
				$field->choices = array_merge( $choices, $keep );
				if ( 'checkbox' === $field->type && is_array( $field->inputs ) ) {
					// Keep each input paired with its choice.
					$by_label = array();
					foreach ( $field->inputs as $in ) {
						$by_label[ $in['label'] ] = $in;
					}
					$inputs = array();
					foreach ( $field->choices as $c ) {
						if ( isset( $by_label[ $c['text'] ] ) ) {
							$inputs[] = $by_label[ $c['text'] ];
						}
					}
					if ( count( $inputs ) === count( $field->inputs ) ) {
						$field->inputs = $inputs;
					}
				}
			}
		}
		return $form;
	}

	public function css_class( $classes, $field, $form ) {
		if ( TF_GF::prop( $field, 'tfUniqueId' ) ) {
			$classes .= ' gform_hidden tf-uid-field';
		}
		if ( TF_GF::prop( $field, 'tfReadOnly' ) ) {
			$classes .= ' tf-readonly';
		}
		if ( 'consent' === $field->type && TF_GF::prop( $field, 'tfScrollAccept' ) ) {
			$classes .= ' tf-scroll-accept';
		}
		return $classes;
	}

	public function field_content( $content, $field, $value, $lead_id, $form_id ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $content;
		}
		if ( TF_GF::prop( $field, 'tfUniqueId' ) ) {
			return '';
		}
		if ( TF_GF::prop( $field, 'tfReadOnly' ) ) {
			$content = preg_replace( '/<(input)(?![^>]*type=[\'"](?:hidden|checkbox|radio)[\'"])([^>]*?)(\/?)>/i', '<$1$2 readonly="readonly" aria-readonly="true"$3>', $content );
			$content = preg_replace( '/<textarea\b/i', '<textarea readonly="readonly" aria-readonly="true"', $content );
		}
		$min = (int) TF_GF::prop( $field, 'tfMinWords', 0 );
		$max = (int) TF_GF::prop( $field, 'tfMaxWords', 0 );
		if ( $min || $max ) {
			$content = preg_replace( '/<(input|textarea)\b/i', '<$1 data-tf-words="' . $min . ',' . $max . '"', $content, 1 );
		}
		$cmax = (int) TF_GF::prop( $field, 'tfMaxChecked', 0 );
		if ( 'checkbox' === $field->type && $cmax ) {
			$content = '<div data-tf-max-checked="' . $cmax . '">' . $content . '</div>';
		}
		return $content;
	}

	/** Per-form script config (dates, copy rules) plus the shared scripts. */
	public function form_script( $html, $form ) {
		if ( ! is_array( $form ) || empty( $form['fields'] ) ) {
			return $html;
		}
		$dates = array();
		$copy  = array();
		$need  = array();
		foreach ( $form['fields'] as $f ) {
			if ( 'date' === $f->type && ( TF_GF::prop( $f, 'tfMinDate' ) || TF_GF::prop( $f, 'tfMaxDate' ) || TF_GF::prop( $f, 'tfBlockDays' ) || TF_GF::prop( $f, 'tfBlockDates' ) ) ) {
				$dates[ $f->id ] = array(
					'min'   => $this->date_rule( TF_GF::prop( $f, 'tfMinDate' ) ),
					'max'   => $this->date_rule( TF_GF::prop( $f, 'tfMaxDate' ) ),
					'days'  => $this->weekdays( TF_GF::prop( $f, 'tfBlockDays' ) ),
					'dates' => $this->date_list( TF_GF::prop( $f, 'tfBlockDates' ) ),
				);
			}
			if ( (int) TF_GF::prop( $f, 'tfCopyFrom', 0 ) ) {
				$copy[] = array(
					'from' => (int) TF_GF::prop( $f, 'tfCopyFrom' ),
					'to'   => (int) $f->id,
					'when' => (int) TF_GF::prop( $f, 'tfCopyWhen', 0 ),
				);
			}
			if ( TF_GF::prop( $f, 'tfMinWords' ) || TF_GF::prop( $f, 'tfMaxWords' ) ) {
				$need['words'] = true;
			}
			if ( TF_GF::prop( $f, 'tfMaxChecked' ) ) {
				$need['checks'] = true;
			}
			if ( TF_GF::prop( $f, 'tfReadOnly' ) || TF_GF::prop( $f, 'tfScrollAccept' ) ) {
				$need['css'] = true;
			}
			if ( TF_GF::prop( $f, 'tfScrollAccept' ) ) {
				$need['terms'] = true;
			}
		}
		$fid = (int) $form['id'];
		if ( $dates ) {
			$html .= '<script>window.tfGfDates=window.tfGfDates||{};window.tfGfDates[' . $fid . ']=' . wp_json_encode( $dates ) . ';</script>';
			$html .= '<script>' . self::dates_js() . '</script>'; // Must run before Gravity Forms builds the date pickers.
		}
		if ( $copy ) {
			$html .= '<script>window.tfGfCopy=window.tfGfCopy||{};window.tfGfCopy[' . $fid . ']=' . wp_json_encode( $copy ) . ';</script>';
			TF_GF::asset( 'tf-gf-copy', self::copy_js() );
		}
		if ( ! empty( $need['words'] ) ) {
			TF_GF::asset( 'tf-gf-words', self::words_js() );
		}
		if ( ! empty( $need['checks'] ) ) {
			TF_GF::asset( 'tf-gf-checks', "document.addEventListener('change',function(e){var b=e.target.closest&&e.target.closest('[data-tf-max-checked]');if(!b){return;}var m=+b.getAttribute('data-tf-max-checked'),c=b.querySelectorAll('input[type=checkbox]'),n=0;c.forEach(function(x){if(x.checked){n++;}});c.forEach(function(x){if(!x.checked){x.disabled=n>=m;}});});" );
		}
		if ( ! empty( $need['css'] ) ) {
			TF_GF::asset( 'tf-gf-fields-css', '.tf-readonly select,.tf-readonly .ginput_container_radio,.tf-readonly .ginput_container_checkbox,.tf-readonly .ginput_container_date{pointer-events:none}.tf-readonly input[readonly],.tf-readonly textarea[readonly],.tf-readonly select{opacity:.75}.tf-scroll-accept .tf-terms-hint{font-size:.85em;opacity:.7;margin:.3em 0 0}', 'css' );
		}
		if ( ! empty( $need['terms'] ) ) {
			TF_GF::asset( 'tf-gf-terms', self::terms_js() );
		}
		return $html;
	}

	/* ---------------- Dates ---------------- */

	/** Normalise a date rule to Y-m-d, "+N" days, or "field:ID". */
	private function date_rule( $raw ) {
		$raw = strtolower( trim( (string) $raw ) );
		if ( '' === $raw ) {
			return '';
		}
		if ( preg_match( '/^field:\s*(\d+)$/', $raw, $m ) ) {
			return 'field:' . $m[1];
		}
		if ( 'today' === $raw ) {
			return wp_date( 'Y-m-d' );
		}
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw ) ) {
			return $raw;
		}
		$ts = strtotime( $raw, current_time( 'timestamp' ) ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp
		return $ts ? gmdate( 'Y-m-d', $ts ) : '';
	}

	private function weekdays( $raw ) {
		$map = array( 'sun' => 0, 'mon' => 1, 'tue' => 2, 'wed' => 3, 'thu' => 4, 'fri' => 5, 'sat' => 6 );
		$out = array();
		foreach ( explode( ',', strtolower( (string) $raw ) ) as $d ) {
			$k = substr( trim( $d ), 0, 3 );
			if ( isset( $map[ $k ] ) ) {
				$out[] = $map[ $k ];
			}
		}
		return array_values( array_unique( $out ) );
	}

	private function date_list( $raw ) {
		$out = array();
		foreach ( explode( ',', (string) $raw ) as $d ) {
			$d = trim( $d );
			if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) ) {
				$out[] = $d;
			}
		}
		return $out;
	}

	private static function dates_js() {
		// Supports the jQuery UI datepicker (Gravity Forms 2.x) and the new datepicker in Gravity Forms 3.x.
		return "(function(){if(window.tfGfDatesInit){return;}window.tfGfDatesInit=1;
function ymd(d){return d.getFullYear()+'-'+('0'+(d.getMonth()+1)).slice(-2)+'-'+('0'+d.getDate()).slice(-2);}
function parse(s){var p=s.split('-');return new Date(+p[0],+p[1]-1,+p[2]);}
function fromInput(el){if(!el||!el.value){return null;}var n=el.value.match(/\\d+/g);if(!n||n.length<3){return null;}var c=el.className,y,m,d;
if(/ymd/.test(c)){y=n[0];m=n[1];d=n[2];}else if(/dmy/.test(c)){d=n[0];m=n[1];y=n[2];}else{m=n[0];d=n[1];y=n[2];}var r=new Date(+y,+m-1,+d);return isNaN(r)?null:r;}
function resolve(rule,formId){if(!rule){return null;}var m=/^field:(\\d+)$/.exec(rule);if(m){return fromInput(document.getElementById('input_'+formId+'_'+m[1]));}return parse(rule);}
function cfg(formId,fieldId){var c=(window.tfGfDates||{})[formId];return c&&c[fieldId];}
function legacy(){if(!window.gform||!gform.addFilter){return;}gform.addFilter('gform_datepicker_options_pre_init',function(o,formId,fieldId){var c=cfg(formId,fieldId);if(!c){return o;}
var mn=resolve(c.min,formId),mx=resolve(c.max,formId);if(mn){o.minDate=mn;}if(mx){o.maxDate=mx;}
var prev=o.beforeShowDay;o.beforeShowDay=function(d){if(c.days.indexOf(d.getDay())>-1||c.dates.indexOf(ymd(d))>-1){return[false,''];}return prev?prev(d):[true,''];};
['min','max'].forEach(function(k){var m=/^field:(\\d+)$/.exec(c[k]||'');if(m&&window.jQuery){jQuery(document).on('change','#input_'+formId+'_'+m[1],function(){var d=fromInput(this);try{jQuery('#input_'+formId+'_'+fieldId).datepicker('option',k+'Date',d);}catch(e){}});}});
return o;});}
function modern(){if(!window.gform||!gform.utils||!gform.utils.addFilter||window.tfGfDatesModern){return;}window.tfGfDatesModern=1;
gform.utils.addFilter('gform/datepicker/pre_init',function(data){var m=/^input_(\\d+)_(\\d+)$/.exec((data&&data.input&&data.input.id)||'');if(!m){return data;}var c=cfg(m[1],m[2]);if(!c){return data;}
var o=data.options=data.options||{},mn=resolve(c.min,m[1]),mx=resolve(c.max,m[1]);if(mn){o.minDate=mn;}if(mx){o.maxDate=mx;}
var prev=o.configure;o.configure=function(dc){if(prev){prev(dc);}if(dc&&dc.range){if(c.days.length){dc.range.disabledWDays=c.days.slice();}
c.dates.forEach(function(s){var d=parse(s),r=dc.range[d.getMonth()];if(r){r.disabled=r.disabled||{};r.disabled[d.getFullYear()]=r.disabled[d.getFullYear()]||[];if(r.disabled[d.getFullYear()].indexOf(d.getDate())<0){r.disabled[d.getFullYear()].push(d.getDate());}}});}return true;};
return data;});}
legacy();modern();document.addEventListener('gform/theme/scripts_loaded',modern);})();";
	}

	/* ---------------- Words, copy, terms ---------------- */

	private static function words_js() {
		return "(function(){function count(v){v=v.trim();return v?v.split(/\\s+/).length:0;}
function setup(el){if(el.tfw){return;}el.tfw=1;var r=el.getAttribute('data-tf-words').split(','),mn=+r[0],mx=+r[1],out=document.createElement('div');out.className='tf-word-count';out.style.cssText='font-size:.85em;opacity:.75;margin-top:.25em';out.setAttribute('aria-live','polite');el.parentNode.appendChild(out);
function upd(){var n=count(el.value);out.textContent=n+(mx?' / '+mx:'')+' words'+(mn&&n<mn?' (minimum '+mn+')':'');out.style.color=(mx&&n>mx)||(mn&&n<mn&&n>0)?'#b32d2e':'';}el.addEventListener('input',upd);upd();}
function scan(){document.querySelectorAll('[data-tf-words]').forEach(setup);}scan();if(window.jQuery){jQuery(document).on('gform_post_render',scan);}})();";
	}

	private static function copy_js() {
		return "(function(){function vals(fid,id){var out={};document.querySelectorAll('[name^=\"input_'+id+'\"], [name^=\"input_'+id+'.\"]').forEach(function(el){var f=el.closest('form');if(!f||f.id!=='gform_'+fid){return;}if((el.type==='checkbox'||el.type==='radio')&&!el.checked){return;}var k=el.name.replace('input_'+id,'').replace('[]','');out[k]=el.value;});return out;}
function put(fid,id,v,clear){var f=document.getElementById('gform_'+fid);if(!f){return;}f.querySelectorAll('[name^=\"input_'+id+'\"]').forEach(function(el){var k=el.name.replace('input_'+id,'').replace('[]','');if(!(k in v)&&!clear){return;}if(el.type==='checkbox'||el.type==='radio'){el.checked=!clear&&v[k]===el.value;}else{el.value=clear?'':v[k];}el.dispatchEvent(new Event('change',{bubbles:true}));});}
function run(fid){(window.tfGfCopy[fid]||[]).forEach(function(r){var on=true;if(r.when){on=Object.keys(vals(fid,r.when)).length>0;}if(on){put(fid,r.to,vals(fid,r.from),false);}else if(r.when){put(fid,r.to,{},true);}});}
document.addEventListener('change',function(e){var f=e.target.closest&&e.target.closest('form[id^=gform_]');if(!f){return;}var fid=f.id.replace('gform_','');if(window.tfGfCopy&&window.tfGfCopy[fid]){run(fid);}});
document.addEventListener('input',function(e){var f=e.target.closest&&e.target.closest('form[id^=gform_]');if(!f){return;}var fid=f.id.replace('gform_','');var rules=(window.tfGfCopy||{})[fid];if(!rules){return;}var m=/^input_(\\d+)/.exec(e.target.name||'');if(m&&rules.some(function(r){return r.from===+m[1];})){run(fid);}});})();";
	}

	private static function terms_js() {
		return "(function(){function setup(box){if(box.tfs){return;}box.tfs=1;var d=box.querySelector('.gfield_consent_description'),c=box.querySelector('input[type=checkbox]');if(!d||!c){return;}
if(d.scrollHeight<=d.clientHeight+4){return;}c.disabled=true;var h=document.createElement('p');h.className='tf-terms-hint';h.textContent='Scroll to the end of the terms to accept.';d.parentNode.insertBefore(h,d.nextSibling);
d.addEventListener('scroll',function(){if(d.scrollTop+d.clientHeight>=d.scrollHeight-8){c.disabled=false;h.remove();}});}
function scan(){document.querySelectorAll('.tf-scroll-accept').forEach(setup);}scan();if(window.jQuery){jQuery(document).on('gform_post_render',scan);}})();";
	}

	/* ---------------- Validation ---------------- */

	public function validate( $result, $value, $form, $field ) {
		if ( TF_GF::prop( $field, 'tfUniqueId' ) ) {
			$result['is_valid'] = true; // Filled in after submission.
			return $result;
		}
		if ( ! $result['is_valid'] ) {
			return $result;
		}
		$min = (int) TF_GF::prop( $field, 'tfMinWords', 0 );
		$max = (int) TF_GF::prop( $field, 'tfMaxWords', 0 );
		if ( ( $min || $max ) && is_string( $value ) && '' !== trim( $value ) ) {
			$n = count( preg_split( '/\s+/u', trim( wp_strip_all_tags( $value ) ) ) );
			if ( $min && $n < $min ) {
				/* translators: %d: number of words */
				return array( 'is_valid' => false, 'message' => sprintf( __( 'Please write at least %d words.', 'terra-firma' ), $min ) );
			}
			if ( $max && $n > $max ) {
				/* translators: %d: number of words */
				return array( 'is_valid' => false, 'message' => sprintf( __( 'Please keep it to %d words or fewer.', 'terra-firma' ), $max ) );
			}
		}
		if ( 'checkbox' === $field->type ) {
			$n    = is_array( $value ) ? count( array_filter( $value, 'strlen' ) ) : 0;
			$cmin = (int) TF_GF::prop( $field, 'tfMinChecked', 0 );
			$cmax = (int) TF_GF::prop( $field, 'tfMaxChecked', 0 );
			if ( $cmin && $n < $cmin && ( $n > 0 || $field->isRequired ) ) {
				/* translators: %d: number */
				return array( 'is_valid' => false, 'message' => sprintf( _n( 'Please choose at least %d option.', 'Please choose at least %d options.', $cmin, 'terra-firma' ), $cmin ) );
			}
			if ( $cmax && $n > $cmax ) {
				/* translators: %d: number */
				return array( 'is_valid' => false, 'message' => sprintf( _n( 'Please choose no more than %d option.', 'Please choose no more than %d options.', $cmax, 'terra-firma' ), $cmax ) );
			}
		}
		if ( 'date' === $field->type && '' !== $value && ! is_array( $value ) ) {
			$d = GFCommon::parse_date( $value, $field->dateFormat ? $field->dateFormat : 'mdy' );
			if ( ! empty( $d['year'] ) ) {
				$ymd = sprintf( '%04d-%02d-%02d', $d['year'], $d['month'], $d['day'] );
				$min = $this->resolve_server( $this->date_rule( TF_GF::prop( $field, 'tfMinDate' ) ), $form );
				$max = $this->resolve_server( $this->date_rule( TF_GF::prop( $field, 'tfMaxDate' ) ), $form );
				$dow = (int) gmdate( 'w', strtotime( $ymd . ' 12:00:00' ) );
				if ( ( $min && $ymd < $min ) || ( $max && $ymd > $max ) || in_array( $dow, $this->weekdays( TF_GF::prop( $field, 'tfBlockDays' ) ), true ) || in_array( $ymd, $this->date_list( TF_GF::prop( $field, 'tfBlockDates' ) ), true ) ) {
					return array( 'is_valid' => false, 'message' => __( 'That date isn’t available. Please choose another.', 'terra-firma' ) );
				}
			}
		}
		return $result;
	}

	private function resolve_server( $rule, $form ) {
		if ( preg_match( '/^field:(\d+)$/', (string) $rule, $m ) ) {
			foreach ( $form['fields'] as $f ) {
				if ( (int) $f->id === (int) $m[1] && 'date' === $f->type ) {
					$v = rgpost( 'input_' . $f->id );
					$d = is_string( $v ) && '' !== $v ? GFCommon::parse_date( $v, $f->dateFormat ? $f->dateFormat : 'mdy' ) : array();
					return ! empty( $d['year'] ) ? sprintf( '%04d-%02d-%02d', $d['year'], $d['month'], $d['day'] ) : '';
				}
			}
			return '';
		}
		return (string) $rule;
	}

	/* ---------------- Unique IDs ---------------- */

	private function next_sequence( $form_id, $field_id, $start ) {
		global $wpdb;
		$opt = 'tf_gf_uid_' . (int) $form_id . '_' . (int) $field_id;
		if ( false === get_option( $opt, false ) ) {
			add_option( $opt, max( 0, $start - 1 ), '', false );
		}
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = GREATEST( CAST( option_value AS UNSIGNED ), %d ) + 1 WHERE option_name = %s", max( 0, $start - 1 ), $opt ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$n = (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $opt ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_cache_delete( $opt, 'options' );
		return $n;
	}

	public function unique_ids( $entry, $form ) {
		if ( ! is_array( $entry ) || empty( $entry['id'] ) ) {
			return $entry;
		}
		foreach ( $form['fields'] as $f ) {
			$mode = TF_GF::prop( $f, 'tfUniqueId' );
			if ( ! $mode || '' !== (string) rgar( $entry, (string) $f->id ) ) {
				continue;
			}
			$prefix = (string) TF_GF::prop( $f, 'tfUidPrefix', '' );
			$len    = (int) TF_GF::prop( $f, 'tfUidLength', 0 );
			if ( 'sequential' === $mode ) {
				$value = $prefix . $this->next_sequence( $form['id'], $f->id, $len > 0 ? $len : 1 );
			} else {
				$len   = $len >= 4 && $len <= 32 ? $len : 8;
				$chars = 'numeric' === $mode ? '0123456789' : 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
				for ( $try = 0; $try < 10; $try++ ) {
					$value = $prefix;
					for ( $i = 0; $i < $len; $i++ ) {
						$value .= $chars[ random_int( 0, strlen( $chars ) - 1 ) ];
					}
					$dupe = GFAPI::count_entries(
						$form['id'],
						array(
							'field_filters' => array(
								array(
									'key'   => (string) $f->id,
									'value' => $value,
								),
							),
						)
					);
					if ( ! $dupe ) {
						break;
					}
				}
			}
			GFAPI::update_entry_field( $entry['id'], $f->id, $value );
			$entry[ (string) $f->id ] = $value;
		}
		return $entry;
	}
}

return new TF_Mod_Forms_Fields();

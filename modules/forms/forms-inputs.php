<?php
defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/forms/class-tf-forms-module.php';

class TF_Mod_Forms_Inputs extends TF_Forms_Module {

	public $id   = 'forms_inputs';
	public $wide = true;

	public function title() {
		return __( 'Smarter Form Inputs', 'terra-firma' );
	}

	public function description() {
		return __( 'Friendlier Gravity Forms fields: international phone numbers with a country picker, address suggestions as people type, searchable dropdowns, sliders for numbers, List fields whose rows follow another answer, and show/hide rules with AND/OR groups and formulas.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 's_phone', 'type' => 'section', 'label' => __( 'International phone', 'terra-firma' ) ),
			array( 'key' => 'phone_country', 'type' => 'text', 'label' => __( 'Default country (two-letter code, e.g. US, GB)', 'terra-firma' ), 'default' => 'US' ),
			array( 'key' => 'phone_preferred', 'type' => 'text', 'label' => __( 'Countries at the top of the list', 'terra-firma' ), 'default' => 'US, CA, GB', 'placeholder' => 'US, CA, GB' ),
			array(
				'key'         => 's_addr',
				'type'        => 'section',
				'label'       => __( 'Address suggestions', 'terra-firma' ),
				'description' => __( 'What visitors type into the street line is sent to the provider you choose to look up matching addresses.', 'terra-firma' ),
			),
			array(
				'key'     => 'addr_provider',
				'type'    => 'select',
				'label'   => __( 'Provider', 'terra-firma' ),
				'options' => array(
					'photon' => __( 'OpenStreetMap (Photon by Komoot, free, no key)', 'terra-firma' ),
					'google' => __( 'Google Places (needs a browser API key)', 'terra-firma' ),
				),
				'default' => 'photon',
			),
			array( 'key' => 'addr_google_key', 'type' => 'text', 'label' => __( 'Google Maps JavaScript API key (restrict it to your domain)', 'terra-firma' ), 'default' => '' ),
			array( 'key' => 'addr_countries', 'type' => 'text', 'label' => __( 'Only suggest addresses in (two-letter codes, optional)', 'terra-firma' ), 'default' => '', 'placeholder' => 'US, CA' ),
		);
	}

	protected function card_note() {
		return __( 'Switch each feature on per field in its Advanced tab (Phone, Address, Drop Down/Multi Select, Number, List, and any field for show/hide rules).', 'terra-firma' );
	}

	protected function hooks() {
		$all = array( 'text', 'textarea', 'select', 'multiselect', 'number', 'checkbox', 'radio', 'name', 'date', 'time', 'phone', 'address', 'website', 'email', 'list', 'html', 'section', 'page', 'fileupload', 'consent', 'hidden', 'singleproduct', 'hiddenproduct', 'price', 'calculation', 'quantity', 'shipping', 'total', 'post_title', 'post_content', 'post_excerpt', 'post_tags', 'post_category', 'post_image', 'post_custom_field' );
		TF_GF::field_setting( 'tfIntlPhone', array( 'label' => __( 'International number with country picker (Terra Firma)', 'terra-firma' ), 'type' => 'checkbox', 'types' => array( 'phone' ) ) );
		TF_GF::field_setting( 'tfAddrSuggest', array( 'label' => __( 'Suggest addresses as people type (Terra Firma)', 'terra-firma' ), 'type' => 'checkbox', 'types' => array( 'address' ) ) );
		TF_GF::field_setting( 'tfSearchable', array( 'label' => __( 'Searchable list (Terra Firma)', 'terra-firma' ), 'type' => 'checkbox', 'types' => array( 'select', 'multiselect' ) ) );
		TF_GF::field_setting( 'tfSlider', array( 'label' => __( 'Show as a slider (uses the field’s range) (Terra Firma)', 'terra-firma' ), 'type' => 'checkbox', 'types' => array( 'number', 'quantity' ) ) );
		TF_GF::field_setting( 'tfStep', array( 'label' => __( 'Slider step', 'terra-firma' ), 'type' => 'number', 'types' => array( 'number', 'quantity' ), 'placeholder' => '1' ) );
		TF_GF::field_setting( 'tfQrScan', array( 'label' => __( 'Add a “Scan” button for QR codes and barcodes (Terra Firma)', 'terra-firma' ), 'type' => 'checkbox', 'types' => array( 'text', 'number', 'textarea' ), 'help' => __( 'Uses the phone or laptop camera. Works in Chrome, Edge and Android browsers; the button stays hidden where the browser can’t read codes.', 'terra-firma' ) ) );
		TF_GF::field_setting( 'tfListRowsFrom', array( 'label' => __( 'Number of rows follows field ID (Terra Firma)', 'terra-firma' ), 'type' => 'number', 'types' => array( 'list' ) ) );
		TF_GF::field_setting(
			'tfShowWhen',
			array(
				'label'       => __( 'Show only when (Terra Firma rule)', 'terra-firma' ),
				'type'        => 'textarea',
				'types'       => $all,
				'placeholder' => '({3} = "Yes" AND {5} > 10) OR {7} contains "VIP"',
				'help'        => __( 'Replaces the field’s own conditional logic. Use field IDs in braces, = != > < >= <= contains starts ends, AND / OR / NOT, brackets and formulas like days({6}, today()) > 30.', 'terra-firma' ),
			)
		);

		add_filter( 'gform_pre_render', array( $this, 'prepare' ), 5 );
		add_filter( 'gform_pre_validation', array( $this, 'prepare' ), 5 );
		add_filter( 'gform_pre_submission_filter', array( $this, 'prepare' ), 5 );
		add_filter( 'gform_admin_pre_render', array( $this, 'prepare_admin' ), 5 );
		add_filter( 'gform_is_value_match', array( $this, 'value_match' ), 10, 6 );
		add_filter( 'gform_field_content', array( $this, 'field_content' ), 30, 5 );
		add_filter( 'gform_field_validation', array( $this, 'validate' ), 30, 4 );
		add_filter( 'gform_save_field_value', array( $this, 'save_phone' ), 10, 5 );
		add_filter( 'gform_get_form_filter', array( $this, 'form_script' ), 30, 2 );
	}

	/* ---------------- Show/hide rules through Gravity Forms' own logic ---------------- */

	const MARK = '__tf_expr__:';

	/** Turn each Terra Firma rule into a Gravity Forms rule our value-match filter answers. */
	public function prepare( $form ) {
		if ( ! is_array( $form ) || empty( $form['fields'] ) ) {
			return $form;
		}
		foreach ( $form['fields'] as $f ) {
			if ( 'phone' === $f->type && TF_GF::prop( $f, 'tfIntlPhone' ) ) {
				$f->phoneFormat = 'international';
			}
			$expr = trim( (string) TF_GF::prop( $f, 'tfShowWhen' ) );
			if ( '' === $expr ) {
				continue;
			}
			$source = 0;
			foreach ( $form['fields'] as $o ) {
				if ( (int) $o->id !== (int) $f->id && ! in_array( $o->type, array( 'page', 'section', 'html', 'captcha' ), true ) ) {
					$source = (int) $o->id;
					break;
				}
			}
			if ( ! $source ) {
				continue;
			}
			$f->conditionalLogic = array(
				'actionType' => 'show',
				'logicType'  => 'all',
				'rules'      => array(
					array(
						'fieldId'  => (string) $source,
						'operator' => 'is',
						'value'    => self::MARK . $f->id,
					),
				),
			);
		}
		return $form;
	}

	public function prepare_admin( $form ) {
		return $form; // The editor keeps the field's own logic; Terra Firma rules apply on the front end.
	}

	public function value_match( $is_match, $field_value, $target_value, $operation, $source_field, $rule ) {
		if ( ! is_string( $target_value ) || 0 !== strpos( $target_value, self::MARK ) ) {
			return $is_match;
		}
		$fid  = (int) substr( $target_value, strlen( self::MARK ) );
		$form = $source_field ? GFAPI::get_form( $source_field->formId ) : null;
		if ( ! $form ) {
			return true;
		}
		$field = GFAPI::get_field( $form, $fid );
		$expr  = $field ? TF_GF::prop( $field, 'tfShowWhen' ) : '';
		if ( ! $expr ) {
			return true;
		}
		$entry = $this->current_entry();
		$get   = $entry ? TF_GF_Expr::entry_resolver( $form, $entry ) : TF_GF_Expr::post_resolver( $form );
		$v     = TF_GF_Expr::evaluate( $expr, $get );
		return null === $v ? true : TF_GF_Expr::truthy( $v ); // A broken rule never hides the field.
	}

	/** While a submission is processed, Gravity Forms passes field values; outside one (e.g. resending notifications) use the entry being viewed. */
	private function current_entry() {
		if ( ! empty( $_POST ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return null;
		}
		$lid = isset( $_GET['lid'] ) ? absint( $_GET['lid'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		if ( $lid && is_admin() && GFCommon::current_user_can_any( 'gravityforms_view_entries' ) ) {
			$e = GFAPI::get_entry( $lid );
			return is_wp_error( $e ) ? null : $e;
		}
		return null;
	}

	/* ---------------- Markup ---------------- */

	public function field_content( $content, $field, $value, $lead_id, $form_id ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $content;
		}
		if ( 'phone' === $field->type && TF_GF::prop( $field, 'tfIntlPhone' ) ) {
			$content = preg_replace( '/<input\b(?=[^>]*type=[\'"]tel)/i', '<input data-tf-intl="1"', $content, 1 );
		}
		if ( 'address' === $field->type && TF_GF::prop( $field, 'tfAddrSuggest' ) ) {
			$content = preg_replace( '/<input\b(?=[^>]*id=[\'"]input_\d+_\d+_1[\'"])/i', '<input data-tf-addr="1" autocomplete="off"', $content, 1 );
		}
		if ( in_array( $field->type, array( 'select', 'multiselect' ), true ) && TF_GF::prop( $field, 'tfSearchable' ) ) {
			$content = preg_replace( '/<select\b/i', '<select data-tf-search="1"', $content, 1 );
		}
		if ( in_array( $field->type, array( 'text', 'number', 'textarea' ), true ) && TF_GF::prop( $field, 'tfQrScan' ) ) {
			$content = preg_replace( '/<(input|textarea)\b(?![^>]*type=[\'"]hidden)/i', '<$1 data-tf-qr="1"', $content, 1 );
		}
		if ( in_array( $field->type, array( 'number', 'quantity' ), true ) && TF_GF::prop( $field, 'tfSlider' ) ) {
			$min  = is_numeric( $field->rangeMin ) ? (float) $field->rangeMin : 0;
			$max  = is_numeric( $field->rangeMax ) ? (float) $field->rangeMax : 100;
			$step = (float) TF_GF::prop( $field, 'tfStep', 1 );
			$step = $step > 0 ? $step : 1;
			$content = preg_replace_callback(
				'/<input\b(?![^>]*type=[\'"]hidden)[^>]*>/i',
				function ( $m ) use ( $min, $max, $step ) {
					$tag = preg_replace( '/\s(type|min|max|step)=([\'"]).*?\2/i', '', $m[0] );
					if ( preg_match( '/\svalue=([\'"])\1/', $tag ) || ! preg_match( '/\svalue=/', $tag ) ) {
						$tag = preg_replace( '/\svalue=([\'"])\1/', '', $tag );
						$tag = preg_replace( '/^<input\b/i', '<input value="' . esc_attr( $min ) . '"', $tag );
					}
					return preg_replace( '/^<input\b/i', '<input type="range" min="' . esc_attr( $min ) . '" max="' . esc_attr( $max ) . '" step="' . esc_attr( $step ) . '" data-tf-slider="1"', $tag ) . '<output class="tf-slider-out" aria-hidden="true"></output>';
				},
				$content,
				1
			);
		}
		return $content;
	}

	public function form_script( $html, $form ) {
		if ( ! is_array( $form ) || empty( $form['fields'] ) ) {
			return $html;
		}
		$fid  = (int) $form['id'];
		$cfg  = array(
			'rules' => array(),
			'lists' => array(),
		);
		$need = array();
		foreach ( $form['fields'] as $f ) {
			if ( TF_GF::prop( $f, 'tfShowWhen' ) ) {
				$cfg['rules'][ $f->id ] = (string) TF_GF::prop( $f, 'tfShowWhen' );
			}
			if ( 'list' === $f->type && (int) TF_GF::prop( $f, 'tfListRowsFrom', 0 ) ) {
				$cfg['lists'][] = array(
					'id'   => (int) $f->id,
					'from' => (int) TF_GF::prop( $f, 'tfListRowsFrom' ),
					'max'  => (int) $f->maxRows,
				);
			}
			if ( 'phone' === $f->type && TF_GF::prop( $f, 'tfIntlPhone' ) ) {
				$need['phone'] = true;
			}
			if ( 'address' === $f->type && TF_GF::prop( $f, 'tfAddrSuggest' ) ) {
				$need['addr'] = true;
			}
			if ( in_array( $f->type, array( 'select', 'multiselect' ), true ) && TF_GF::prop( $f, 'tfSearchable' ) ) {
				$need['search'] = true;
			}
			if ( TF_GF::prop( $f, 'tfSlider' ) ) {
				$need['slider'] = true;
			}
			if ( TF_GF::prop( $f, 'tfQrScan' ) ) {
				$need['qr'] = true;
			}
		}
		if ( $cfg['rules'] || $cfg['lists'] ) {
			TF_GF::expr_asset();
			TF_GF::asset( 'tf-gf-logic', self::logic_js() );
			$html .= '<script>window.tfGfLogic=window.tfGfLogic||{};window.tfGfLogic[' . $fid . ']=' . wp_json_encode( $cfg ) . ';</script>';
			// Gravity Forms evaluates conditional logic as the form loads, so the filter must be in place first.
			$html .= '<script>' . TF_GF_Expr::js() . self::logic_filter_js() . '</script>';
		}
		if ( ! empty( $need['phone'] ) ) {
			$cc = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $this->get( 'phone_country', 'US' ) ) );
			$pr = array_values( array_filter( array_map( 'strtoupper', array_map( 'trim', explode( ',', (string) $this->get( 'phone_preferred', 'US, CA, GB' ) ) ) ) ) );
			TF_GF::asset( 'tf-gf-phone-cfg', 'window.tfGfPhone=' . wp_json_encode( array( 'def' => $cc ? $cc : 'US', 'top' => $pr, 'codes' => self::dial_codes(), 'lang' => get_locale() ) ) . ';' );
			TF_GF::asset( 'tf-gf-phone', self::phone_js() );
		}
		if ( ! empty( $need['addr'] ) ) {
			$prov = $this->get( 'addr_provider', 'photon' );
			$key  = (string) $this->get( 'addr_google_key', '' );
			if ( 'google' === $prov && '' === $key ) {
				$prov = 'photon';
			}
			$countries = array_values( array_filter( array_map( 'strtolower', array_map( 'trim', explode( ',', (string) $this->get( 'addr_countries', '' ) ) ) ) ) );
			TF_GF::asset( 'tf-gf-addr-cfg', 'window.tfGfAddr=' . wp_json_encode( array( 'provider' => $prov, 'key' => 'google' === $prov ? $key : '', 'countries' => $countries, 'lang' => substr( get_locale(), 0, 2 ) ) ) . ';' );
			TF_GF::asset( 'tf-gf-addr', self::addr_js() );
		}
		if ( ! empty( $need['search'] ) ) {
			TF_GF::asset( 'tf-gf-search', self::search_js() );
		}
		if ( ! empty( $need['slider'] ) ) {
			TF_GF::asset( 'tf-gf-slider', "(function(){function upd(r){var o=r.nextElementSibling;if(o&&o.classList.contains('tf-slider-out')){o.textContent=r.value;}}function scan(){document.querySelectorAll('[data-tf-slider]').forEach(upd);}document.addEventListener('input',function(e){if(e.target.hasAttribute&&e.target.hasAttribute('data-tf-slider')){upd(e.target);}});scan();if(window.jQuery){jQuery(document).on('gform_post_render',scan);}})();" );
		}
		if ( ! empty( $need['qr'] ) ) {
			TF_GF::asset( 'tf-gf-qr-cfg', 'window.tfGfQr=' . wp_json_encode( array( 'scan' => __( 'Scan', 'terra-firma' ), 'close' => __( 'Close', 'terra-firma' ), 'aim' => __( 'Point the camera at the code', 'terra-firma' ), 'denied' => __( 'The camera couldn’t be opened. Check the browser’s camera permission.', 'terra-firma' ) ) ) . ';' );
			TF_GF::asset( 'tf-gf-qr', self::qr_js() );
		}
		if ( $need ) {
			TF_GF::asset( 'tf-gf-inputs-css', self::css(), 'css' );
		}
		return $html;
	}

	/* ---------------- Validation and saving ---------------- */

	public function validate( $result, $value, $form, $field ) {
		if ( 'phone' !== $field->type || ! TF_GF::prop( $field, 'tfIntlPhone' ) || ! is_string( $value ) || '' === trim( $value ) ) {
			return $result;
		}
		$digits = preg_replace( '/\D/', '', $value );
		if ( 0 !== strpos( trim( $value ), '+' ) || strlen( $digits ) < 7 || strlen( $digits ) > 15 ) {
			return array( 'is_valid' => false, 'message' => __( 'Please enter a valid phone number, including the country.', 'terra-firma' ) );
		}
		return array( 'is_valid' => true, 'message' => '' );
	}

	public function save_phone( $value, $entry, $field, $form, $input_id ) {
		if ( $field && 'phone' === $field->type && TF_GF::prop( $field, 'tfIntlPhone' ) && is_string( $value ) && '' !== $value ) {
			$value = '+' . preg_replace( '/\s+/', ' ', trim( preg_replace( '/[^\d\s]/', ' ', $value ) ) );
		}
		return $value;
	}

	/* ---------------- Scripts ---------------- */

	private static function logic_filter_js() {
		return "(function(){if(window.tfGfLogicFilter||!window.gform||!gform.addFilter){return;}window.tfGfLogicFilter=1;
gform.addFilter('gform_is_value_match',function(isMatch,formId,rule){var v=rule&&rule.value;if(typeof v!=='string'||v.indexOf('" . self::MARK . "')!==0){return isMatch;}
var c=(window.tfGfLogic||{})[formId],id=v.slice(" . strlen( self::MARK ) . ");if(!c||!c.rules[id]||!window.tfExpr){return true;}var r=tfExpr.evaluate(c.rules[id],tfExpr.formResolver(formId));return r===null?true:tfExpr.truthy(r);});})();";
	}

	private static function logic_js() {
		return <<<'JS'
(function(){
function apply(fid){var c=(window.tfGfLogic||{})[fid];if(!c){return;}var ids=Object.keys(c.rules).map(Number);if(ids.length&&typeof gf_apply_rules==='function'){gf_apply_rules(fid,ids);}
c.lists.forEach(function(l){var src=tfExpr.formResolver(fid)(String(l.from)),n=Math.max(1,Math.floor(tfExpr.num(src))||1);if(l.max){n=Math.min(n,l.max);}
var box=document.getElementById('field_'+fid+'_'+l.id);if(!box){return;}var rows=function(){return box.querySelectorAll('.gfield_list_group');},guard=0;
while(rows().length<n&&guard++<200){var r=rows(),add=r[r.length-1].querySelector('.add_list_item');if(!add||add.style.visibility==='hidden'){break;}add.click();}
while(rows().length>n&&guard++<400){var r2=rows(),del=r2[r2.length-1].querySelector('.delete_list_item');if(!del){break;}del.click();}});}
var t={};function soon(fid){clearTimeout(t[fid]);t[fid]=setTimeout(function(){apply(fid);},60);}
function onEv(e){var f=e.target.closest&&e.target.closest('form[id^=gform_]');if(f){var id=f.id.replace('gform_','');if((window.tfGfLogic||{})[id]){soon(id);}}}
document.addEventListener('input',onEv);document.addEventListener('change',onEv);
if(window.jQuery){jQuery(document).on('gform_post_render',function(e,fid){soon(String(fid));});}
Object.keys(window.tfGfLogic||{}).forEach(soon);})();
JS;
	}

	private static function phone_js() {
		return <<<'JS'
(function(){var C=window.tfGfPhone;if(!C){return;}var names=null;try{names=new Intl.DisplayNames([String(C.lang||'en').replace('_','-'),'en'],{type:'region'});}catch(e){}
function flag(cc){return cc.replace(/./g,function(ch){return String.fromCodePoint(127397+ch.charCodeAt(0));});}
var list=Object.keys(C.codes).map(function(cc){return {cc:cc,dial:C.codes[cc],name:names?names.of(cc):cc};}).sort(function(a,b){return a.name.localeCompare(b.name);});
var top=(C.top||[]).filter(function(cc){return C.codes[cc];});
function setup(inp){if(inp.tfPhone){return;}inp.tfPhone=1;var sel=document.createElement('select');sel.className='tf-phone-cc';sel.setAttribute('aria-label','Country code');
function opt(o){var x=document.createElement('option');x.value=o.cc;x.textContent=flag(o.cc)+' '+o.name+' +'+o.dial;return x;}
top.forEach(function(cc){sel.appendChild(opt({cc:cc,dial:C.codes[cc],name:names?names.of(cc):cc}));});if(top.length){var sep=document.createElement('option');sep.disabled=true;sep.textContent='──────────';sel.appendChild(sep);}
list.forEach(function(o){sel.appendChild(opt(o));});
var v=String(inp.value||'').trim(),cc=C.def;if(v.charAt(0)==='+'){var d=v.replace(/\D/g,''),best='';Object.keys(C.codes).forEach(function(k){var c=C.codes[k];if(d.indexOf(c)===0&&c.length>best.length){best=c;cc=(best===C.codes[C.def])?C.def:k;}});
if(best){inp.value=v.replace(/^\+\s*/,'').replace(new RegExp('^'+best.split('').join('\\D*')),'').trim();}}
sel.value=C.codes[cc]?cc:C.def;var wrap=document.createElement('div');wrap.className='tf-phone';inp.parentNode.insertBefore(wrap,inp);wrap.appendChild(sel);wrap.appendChild(inp);
// Gravity Forms may submit with form.submit() (no submit event), so keep a hidden input with the full number up to date instead.
var real=document.createElement('input');real.type='hidden';real.name=inp.name;inp.removeAttribute('name');inp.setAttribute('autocomplete','tel-national');wrap.appendChild(real);
function sync(){var v=String(inp.value||'').trim();real.value=!v?'':(v.charAt(0)==='+'?v:'+'+C.codes[sel.value]+' '+v.replace(/^0+/,''));}
inp.addEventListener('input',sync);inp.addEventListener('change',sync);sel.addEventListener('change',sync);sync();}
function scan(){document.querySelectorAll('input[data-tf-intl]').forEach(setup);}scan();if(window.jQuery){jQuery(document).on('gform_post_render',scan);}})();
JS;
	}

	private static function addr_js() {
		return <<<'JS'
(function(){var C=window.tfGfAddr;if(!C){return;}
function fill(street,parts){var base=street.id.replace(/_1$/,''),set=function(n,v){var el=document.getElementById(base+'_'+n);if(!el||v==null){return;}
if(el.tagName==='SELECT'){var ok=false;Array.prototype.forEach.call(el.options,function(o){if(!ok&&(o.value.toLowerCase()===String(v).toLowerCase()||o.text.toLowerCase()===String(v).toLowerCase())){el.value=o.value;ok=true;}});if(!ok){return;}}else{el.value=v;}
el.dispatchEvent(new Event('change',{bubbles:true}));};set(1,parts.street);set(3,parts.city);set(4,parts.state);set(5,parts.zip);set(6,parts.country);}
function google(inp){if(!window.google||!google.maps||!google.maps.places){return;}var ac=new google.maps.places.Autocomplete(inp,{types:['address'],fields:['address_components'],componentRestrictions:C.countries.length?{country:C.countries}:undefined});
ac.addListener('place_changed',function(){var p=ac.getPlace(),g={};(p.address_components||[]).forEach(function(c){c.types.forEach(function(t){g[t]=c;});});var L=function(t,s){return g[t]?(s?g[t].short_name:g[t].long_name):'';};
fill(inp,{street:[L('street_number'),L('route')].filter(Boolean).join(' '),city:L('locality')||L('postal_town')||L('sublocality'),state:L('administrative_area_level_1'),zip:L('postal_code'),country:L('country')});});}
function loadGoogle(cb){if(window.google&&google.maps&&google.maps.places){cb();return;}window.tfGfAddrCb=(window.tfGfAddrCb||[]);window.tfGfAddrCb.push(cb);if(window.tfGfAddrLoading){return;}window.tfGfAddrLoading=1;
window.tfGfAddrReady=function(){(window.tfGfAddrCb||[]).forEach(function(f){f();});};var s=document.createElement('script');s.async=true;s.src='https://maps.googleapis.com/maps/api/js?libraries=places&callback=tfGfAddrReady&key='+encodeURIComponent(C.key);document.head.appendChild(s);}
function photon(inp){var box=document.createElement('ul'),timer,items=[],active=-1,lid=inp.id+'_tfsug';box.className='tf-addr-list';box.id=lid;box.setAttribute('role','listbox');box.hidden=true;inp.parentNode.style.position='relative';inp.parentNode.appendChild(box);
inp.setAttribute('role','combobox');inp.setAttribute('aria-autocomplete','list');inp.setAttribute('aria-controls',lid);inp.setAttribute('aria-expanded','false');
function close(){box.hidden=true;inp.setAttribute('aria-expanded','false');active=-1;}
function label(p){return [[p.housenumber,p.street||p.name].filter(Boolean).join(' '),p.city||p.town||p.village,p.state,p.postcode,p.country].filter(Boolean).join(', ');}
function pick(i){var p=items[i];if(!p){return;}fill(inp,{street:[p.housenumber,p.street||p.name].filter(Boolean).join(' '),city:p.city||p.town||p.village||p.district,state:p.state,zip:p.postcode,country:p.country});close();inp.focus();}
function render(){box.innerHTML='';items.forEach(function(p,i){var li=document.createElement('li');li.id=lid+'_'+i;li.setAttribute('role','option');li.textContent=label(p);if(i===active){li.className='is-active';li.setAttribute('aria-selected','true');}
li.addEventListener('mousedown',function(e){e.preventDefault();pick(i);});box.appendChild(li);});box.hidden=!items.length;inp.setAttribute('aria-expanded',items.length?'true':'false');inp.setAttribute('aria-activedescendant',active>-1?lid+'_'+active:'');}
inp.addEventListener('input',function(){clearTimeout(timer);var q=inp.value.trim();if(q.length<4){items=[];render();return;}timer=setTimeout(function(){
fetch('https://photon.komoot.io/api/?limit=6&layer=house&layer=street&lang='+encodeURIComponent(C.lang==='de'||C.lang==='fr'?C.lang:'en')+'&q='+encodeURIComponent(q)).then(function(r){return r.json();}).then(function(j){
items=(j.features||[]).map(function(f){return f.properties||{};}).filter(function(p){return !C.countries.length||C.countries.indexOf(String(p.countrycode||'').toLowerCase())>-1;});active=-1;render();}).catch(function(){});},300);});
inp.addEventListener('keydown',function(e){if(box.hidden){return;}if(e.key==='ArrowDown'){active=Math.min(items.length-1,active+1);render();e.preventDefault();}else if(e.key==='ArrowUp'){active=Math.max(0,active-1);render();e.preventDefault();}
else if(e.key==='Enter'&&active>-1){pick(active);e.preventDefault();}else if(e.key==='Escape'){close();}});inp.addEventListener('blur',function(){setTimeout(close,150);});}
function setup(inp){if(inp.tfAddr){return;}inp.tfAddr=1;if(C.provider==='google'&&C.key){loadGoogle(function(){google(inp);});}else{photon(inp);}}
function scan(){document.querySelectorAll('input[data-tf-addr]').forEach(setup);}scan();if(window.jQuery){jQuery(document).on('gform_post_render',scan);}})();
JS;
	}

	private static function search_js() {
		return <<<'JS'
(function(){var n=0;
function setup(sel){if(sel.tfSearch){return;}sel.tfSearch=1;var multi=sel.multiple,uid='tfs'+(++n),wrap=document.createElement('div'),chips=document.createElement('div'),inp=document.createElement('input'),list=document.createElement('ul'),active=-1,shown=[];
wrap.className='tf-search'+(multi?' tf-search--multi':'');chips.className='tf-search-chips';inp.type='text';inp.className='tf-search-input';inp.setAttribute('role','combobox');inp.setAttribute('aria-autocomplete','list');inp.setAttribute('aria-expanded','false');inp.setAttribute('aria-controls',uid);
var lab=sel.id&&document.querySelector('label[for="'+sel.id+'"]');if(lab){lab.htmlFor=uid+'i';inp.id=uid+'i';}list.id=uid;list.className='tf-search-list';list.setAttribute('role','listbox');list.hidden=true;if(multi){list.setAttribute('aria-multiselectable','true');}
sel.parentNode.insertBefore(wrap,sel);wrap.appendChild(chips);wrap.appendChild(inp);wrap.appendChild(list);wrap.appendChild(sel);sel.classList.add('tf-search-native');sel.setAttribute('tabindex','-1');sel.setAttribute('aria-hidden','true');
function opts(){return Array.prototype.filter.call(sel.options,function(o){return o.value!==''||o.text.trim()!=='';});}
function sync(){chips.innerHTML='';if(multi){Array.prototype.forEach.call(sel.selectedOptions,function(o){var c=document.createElement('button');c.type='button';c.className='tf-chip';c.textContent=o.text+' ×';c.setAttribute('aria-label','Remove '+o.text);c.addEventListener('click',function(){o.selected=false;changed();});chips.appendChild(c);});inp.placeholder=sel.selectedOptions.length?'':(sel.getAttribute('data-placeholder')||'Search…');}
else{var o=sel.options[sel.selectedIndex];inp.placeholder=o&&o.value!==''?o.text:'Search…';inp.value='';}}
function changed(){sync();sel.dispatchEvent(new Event('change',{bubbles:true}));if(window.jQuery){jQuery(sel).trigger('chosen:updated');}}
function render(){var q=inp.value.trim().toLowerCase();shown=opts().filter(function(o){return !o.disabled&&o.value!==''&&(!q||o.text.toLowerCase().indexOf(q)>-1);}).slice(0,200);list.innerHTML='';
shown.forEach(function(o,i){var li=document.createElement('li');li.id=uid+'_'+i;li.setAttribute('role','option');li.textContent=o.text;li.setAttribute('aria-selected',o.selected?'true':'false');if(o.selected){li.classList.add('is-selected');}if(i===active){li.classList.add('is-active');}
li.addEventListener('mousedown',function(e){e.preventDefault();choose(i);});list.appendChild(li);});if(!shown.length){var none=document.createElement('li');none.className='tf-search-none';none.textContent='No matches';list.appendChild(none);}
list.hidden=false;inp.setAttribute('aria-expanded','true');inp.setAttribute('aria-activedescendant',active>-1?uid+'_'+active:'');}
function choose(i){var o=shown[i];if(!o){return;}if(multi){o.selected=!o.selected;inp.value='';changed();render();}else{sel.value=o.value;changed();close();}}
function close(){list.hidden=true;inp.setAttribute('aria-expanded','false');active=-1;if(!multi){sync();}}
inp.addEventListener('focus',render);inp.addEventListener('input',function(){active=0;render();});inp.addEventListener('blur',function(){setTimeout(close,150);});
inp.addEventListener('keydown',function(e){if(e.key==='ArrowDown'){active=Math.min(shown.length-1,active+1);render();e.preventDefault();}else if(e.key==='ArrowUp'){active=Math.max(0,active-1);render();e.preventDefault();}
else if(e.key==='Enter'){if(!list.hidden&&active>-1){choose(active);}e.preventDefault();}else if(e.key==='Escape'){close();}else if(e.key==='Backspace'&&multi&&!inp.value&&sel.selectedOptions.length){sel.selectedOptions[sel.selectedOptions.length-1].selected=false;changed();}});
sync();}
function scan(){document.querySelectorAll('select[data-tf-search]').forEach(setup);}scan();if(window.jQuery){jQuery(document).on('gform_post_render',scan);}})();
JS;
	}

	private static function qr_js() {
		return <<<'JS'
(function(){var T=window.tfGfQr||{};if(!('BarcodeDetector' in window)||!navigator.mediaDevices||!navigator.mediaDevices.getUserMedia){return;}
var det=null;try{det=new BarcodeDetector();}catch(e){return;}
function scan(inp){var d=document.createElement('dialog');d.className='tf-qr';d.innerHTML='<p class="tf-qr__aim"></p><video playsinline muted></video><p class="tf-qr__err" hidden></p><button type="button" class="tf-qr__close"></button>';
d.querySelector('.tf-qr__aim').textContent=T.aim;d.querySelector('.tf-qr__close').textContent=T.close;document.body.appendChild(d);d.showModal();var v=d.querySelector('video'),stream=null,done=false,timer;
function stop(){done=true;clearTimeout(timer);if(stream){stream.getTracks().forEach(function(t){t.stop();});}if(d.open){d.close();}d.remove();}
d.querySelector('.tf-qr__close').addEventListener('click',stop);d.addEventListener('cancel',stop);
navigator.mediaDevices.getUserMedia({video:{facingMode:'environment'}}).then(function(s){stream=s;v.srcObject=s;return v.play();}).then(function(){(function tick(){if(done){return;}
det.detect(v).then(function(codes){if(codes&&codes.length&&codes[0].rawValue){inp.value=codes[0].rawValue;inp.dispatchEvent(new Event('input',{bubbles:true}));inp.dispatchEvent(new Event('change',{bubbles:true}));stop();inp.focus();}else{timer=setTimeout(tick,250);}}).catch(function(){timer=setTimeout(tick,400);});})();})
.catch(function(){var e=d.querySelector('.tf-qr__err');e.textContent=T.denied;e.hidden=false;});}
function setup(inp){if(inp.tfQr){return;}inp.tfQr=1;var b=document.createElement('button');b.type='button';b.className='tf-qr-btn';b.textContent=T.scan;b.addEventListener('click',function(){scan(inp);});inp.insertAdjacentElement('afterend',b);}
function scanAll(){document.querySelectorAll('[data-tf-qr]').forEach(setup);}scanAll();if(window.jQuery){jQuery(document).on('gform_post_render',scanAll);}})();
JS;
	}

	private static function css() {
		return '.tf-phone{display:flex;gap:6px}.tf-phone .tf-phone-cc{max-width:42%;flex:0 0 auto}.tf-phone input{flex:1 1 auto;min-width:0}'
			. '.tf-addr-list,.tf-search-list{position:absolute;z-index:50;top:100%;left:0;right:0;margin:2px 0 0;padding:4px 0;list-style:none;background:#fff;border:1px solid #c3c4c7;border-radius:4px;box-shadow:0 4px 12px rgba(0,0,0,.12);max-height:260px;overflow:auto}'
			. '.tf-addr-list li,.tf-search-list li{padding:6px 10px;cursor:pointer;margin:0}.tf-addr-list li.is-active,.tf-search-list li.is-active,.tf-addr-list li:hover,.tf-search-list li:hover{background:#f0f4ff}.tf-search-list li.is-selected{font-weight:600}.tf-search-none{opacity:.6;cursor:default}'
			. '.tf-search{position:relative;display:flex;flex-wrap:wrap;gap:4px;align-items:center;border:1px solid #c3c4c7;border-radius:4px;padding:3px 6px;background:#fff}.tf-search .tf-search-input{flex:1 1 120px;border:0!important;box-shadow:none!important;outline:0;padding:4px!important;min-width:80px;background:transparent}'
			. '.tf-search-chips{display:contents}.tf-chip{border:0;background:#eef2f7;border-radius:12px;padding:2px 8px;font-size:.9em;cursor:pointer}.tf-search-native{position:absolute!important;opacity:0!important;pointer-events:none!important;width:1px!important;height:1px!important}'
			. '.tf-qr-btn{margin-top:6px;padding:6px 12px;border:1px solid #c3c4c7;border-radius:4px;background:#fff;cursor:pointer}.tf-qr{border:0;border-radius:10px;padding:16px;max-width:min(520px,94vw)}.tf-qr video{width:100%;border-radius:6px;background:#000}.tf-qr__close{margin-top:10px;padding:6px 14px;cursor:pointer}.tf-qr__err{color:#b32d2e}'
			. 'input[data-tf-slider]{width:100%}.tf-slider-out{display:inline-block;margin-top:4px;font-weight:600}';
	}

	/** Country calling codes (ISO 3166-1 alpha-2 => code). Country names come from the browser. */
	private static function dial_codes() {
		$s = 'AF93,AL355,DZ213,AS1684,AD376,AO244,AI1264,AG1268,AR54,AM374,AW297,AU61,AT43,AZ994,BS1242,BH973,BD880,BB1246,BY375,BE32,BZ501,BJ229,BM1441,BT975,BO591,BA387,BW267,BR55,IO246,VG1284,BN673,BG359,BF226,BI257,KH855,CM237,CA1,CV238,KY1345,CF236,TD235,CL56,CN86,CO57,KM269,CG242,CD243,CK682,CR506,CI225,HR385,CU53,CW599,CY357,CZ420,DK45,DJ253,DM1767,DO1,EC593,EG20,SV503,GQ240,ER291,EE372,SZ268,ET251,FK500,FO298,FJ679,FI358,FR33,GF594,PF689,GA241,GM220,GE995,DE49,GH233,GI350,GR30,GL299,GD1473,GP590,GU1671,GT502,GG44,GN224,GW245,GY592,HT509,HN504,HK852,HU36,IS354,IN91,ID62,IR98,IQ964,IE353,IM44,IL972,IT39,JM1876,JP81,JE44,JO962,KZ7,KE254,KI686,XK383,KW965,KG996,LA856,LV371,LB961,LS266,LR231,LY218,LI423,LT370,LU352,MO853,MG261,MW265,MY60,MV960,ML223,MT356,MH692,MQ596,MR222,MU230,YT262,MX52,FM691,MD373,MC377,MN976,ME382,MS1664,MA212,MZ258,MM95,NA264,NR674,NP977,NL31,NC687,NZ64,NI505,NE227,NG234,NU683,NF672,KP850,MK389,MP1670,NO47,OM968,PK92,PW680,PS970,PA507,PG675,PY595,PE51,PH63,PL48,PT351,PR1,QA974,RE262,RO40,RU7,RW250,BL590,SH290,KN1869,LC1758,MF590,PM508,VC1784,WS685,SM378,ST239,SA966,SN221,RS381,SC248,SL232,SG65,SX1721,SK421,SI386,SB677,SO252,ZA27,KR82,SS211,ES34,LK94,SD249,SR597,SE46,CH41,SY963,TW886,TJ992,TZ255,TH66,TL670,TG228,TK690,TO676,TT1868,TN216,TR90,TM993,TC1649,TV688,UG256,UA380,AE971,GB44,US1,UY598,VI1340,UZ998,VU678,VA39,VE58,VN84,WF681,EH212,YE967,ZM260,ZW263';
		$out = array();
		foreach ( explode( ',', $s ) as $pair ) {
			$out[ substr( $pair, 0, 2 ) ] = substr( $pair, 2 );
		}
		return $out;
	}
}

return new TF_Mod_Forms_Inputs();

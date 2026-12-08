<?php
/**
 * WPForms Fields: show or hide fields based on earlier answers (free WPForms has no conditional logic),
 * fill fields from the link, the logged-in user or a cookie, and hide fields that only carry data.
 */

defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/forms/wpf/class-tf-wpf-module.php';

class TF_Mod_Wpf_Fields extends TF_WPF_Module {

	public $id = 'forms_wpf_fields';

	/** Rules for forms printed on this page: form id => field id => expression. */
	private $rules = array();

	/** Calculations for forms printed on this page: form id => field id => expression. */
	private $calcs = array();

	public function title() {
		return __( 'WPForms Logic, Calculations & Fields', 'terra-firma' );
	}

	public function description() {
		return __( 'Show or hide WPForms fields based on earlier answers, calculate totals as people type, fill fields from the page link (?source=…), the logged-in person or a cookie, hide fields that only carry data, and add Date, Phone, HTML block and File upload fields — things free WPForms can’t do.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 'extra_fields', 'type' => 'checkbox', 'label' => __( 'Add Date, Phone, HTML block and File upload fields to the form builder', 'terra-firma' ), 'default' => true, 'description' => __( 'Uploaded files are kept in a private folder and downloaded from WPForms → Saved Entries; emails show the file name only.', 'terra-firma' ) ),
		);
	}

	protected function card_note() {
		return __( 'In the form builder, open a field’s Advanced tab: “Show only when”, “Calculate”, “Fill with” and “Hide this field”. Hidden fields still send their value.', 'terra-firma' );
	}

	protected function hooks() {
		if ( $this->get( 'extra_fields', true ) ) {
			add_action( 'init', array( __CLASS__, 'field_types' ), 999 );
			add_action( 'wp_loaded', array( __CLASS__, 'field_types' ), 1 );
			// WPForms may load its field classes later when a form is sent in the background.
			add_action( 'wpforms_ajax_submit_before_processing', array( __CLASS__, 'field_types' ), 1 );
			add_filter( 'wpforms_process_before_form_data', array( __CLASS__, 'field_types_filter' ), 1 );
		}
		add_action( 'wpforms_field_options_bottom_advanced-options', array( $this, 'field_options' ), 20, 2 );
		add_filter( 'wpforms_field_properties', array( $this, 'properties' ), 20, 3 );
		add_action( 'wpforms_frontend_output_after', array( $this, 'collect' ), 20, 2 );
		add_action( 'wp_footer', array( $this, 'script' ), 50 );
		add_filter( 'wpforms_process_before_form_data', array( $this, 'skip_hidden_required' ), 20, 2 );
		add_filter( 'wpforms_process_filter', array( $this, 'clear_hidden' ), 20, 3 );
		add_filter( 'wpforms_process_filter', array( $this, 'recalculate' ), 15, 3 );
	}

	public static function field_types_filter( $form_data ) {
		self::field_types();
		return $form_data;
	}

	public static function field_types() {
		if ( class_exists( 'WPForms_Field' ) && ! class_exists( 'TF_WPF_Field' ) ) {
			require_once TF_DIR . 'includes/forms/wpf/class-tf-wpf-field-types.php';
		}
	}

	/* ------------------------------------------------------------------ */
	/* Builder                                                             */
	/* ------------------------------------------------------------------ */

	public function field_options( $field, $obj ) {
		if ( ! is_object( $obj ) || ! method_exists( $obj, 'field_element' ) || in_array( $field['type'] ?? '', array( 'pagebreak', 'divider' ), true ) ) {
			return;
		}
		$label = $obj->field_element( 'label', $field, array( 'slug' => 'tf_show_if', 'value' => __( 'Show only when (Terra Firma)', 'terra-firma' ), 'tooltip' => __( 'An expression with field ids, e.g. {3} = "Yes" or {5} > 10 AND {2} contains "@". Leave blank to always show.', 'terra-firma' ) ), false );
		$input = $obj->field_element( 'text', $field, array( 'slug' => 'tf_show_if', 'value' => $field['tf_show_if'] ?? '', 'placeholder' => '{3} = "Yes"' ), false );
		$obj->field_element( 'row', $field, array( 'slug' => 'tf_show_if', 'content' => $label . $input ) );

		if ( in_array( $field['type'] ?? '', array( 'text', 'number' ), true ) ) {
			$label = $obj->field_element( 'label', $field, array( 'slug' => 'tf_calc', 'value' => __( 'Calculate (Terra Firma)', 'terra-firma' ), 'tooltip' => __( 'Fills this field with a formula and makes it read-only, e.g. {4} * 12.5 or round({4} * 1.2, 2) or if({3} = "Member", 20, 35). Worked out again on the server when the form is sent.', 'terra-firma' ) ), false );
			$input = $obj->field_element( 'text', $field, array( 'slug' => 'tf_calc', 'value' => $field['tf_calc'] ?? '', 'placeholder' => '{4} * 12.5' ), false );
			$obj->field_element( 'row', $field, array( 'slug' => 'tf_calc', 'content' => $label . $input ) );
		}
		if ( in_array( $field['type'] ?? '', array( 'text', 'textarea', 'email', 'number', 'name', 'select', 'radio', 'checkbox', 'number-slider', 'tf-date', 'tf-phone' ), true ) ) {
			$label = $obj->field_element( 'label', $field, array( 'slug' => 'tf_fill', 'value' => __( 'Fill with (Terra Firma)', 'terra-firma' ), 'tooltip' => __( 'query:source fills from ?source= in the link. user:user_email, user:display_name, user:first_name or user:last_name fill from the logged-in person. cookie:name fills from a cookie. Only fills an empty field.', 'terra-firma' ) ), false );
			$input = $obj->field_element( 'text', $field, array( 'slug' => 'tf_fill', 'value' => $field['tf_fill'] ?? '', 'placeholder' => 'query:source' ), false );
			$obj->field_element( 'row', $field, array( 'slug' => 'tf_fill', 'content' => $label . $input ) );
		}
		$toggle = $obj->field_element(
			'toggle',
			$field,
			array(
				'slug'    => 'tf_hide',
				'value'   => ! empty( $field['tf_hide'] ) ? '1' : '0',
				'desc'    => __( 'Hide this field (Terra Firma)', 'terra-firma' ),
				'tooltip' => __( 'Visitors don’t see it, but its value is still sent and saved — useful with “Fill with”.', 'terra-firma' ),
			),
			false
		);
		$obj->field_element( 'row', $field, array( 'slug' => 'tf_hide', 'content' => $toggle ) );
	}

	/* ------------------------------------------------------------------ */
	/* Front end                                                           */
	/* ------------------------------------------------------------------ */

	/** The value a "Fill with" source gives, or ''. */
	private static function fill_value( $src ) {
		$src = trim( (string) $src );
		if ( ! preg_match( '/^(query|user|cookie):([A-Za-z0-9_\-]+)$/', $src, $m ) ) {
			return '';
		}
		switch ( $m[1] ) {
			case 'query':
				return isset( $_GET[ $m[2] ] ) && is_scalar( $_GET[ $m[2] ] ) ? sanitize_text_field( wp_unslash( $_GET[ $m[2] ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
			case 'cookie':
				return isset( $_COOKIE[ $m[2] ] ) && is_scalar( $_COOKIE[ $m[2] ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ $m[2] ] ) ) : '';
			case 'user':
				$u = wp_get_current_user();
				if ( ! $u || ! $u->ID ) {
					return '';
				}
				$ok = array( 'user_email', 'display_name', 'first_name', 'last_name', 'user_login', 'user_url', 'nickname' );
				return in_array( $m[2], $ok, true ) ? (string) $u->get( $m[2] ) : '';
		}
		return '';
	}

	public function properties( $props, $field, $form_data ) {
		if ( '' !== trim( (string) ( $field['tf_calc'] ?? '' ) ) && isset( $props['inputs']['primary'] ) ) {
			$props['inputs']['primary']['attr']['readonly'] = 'readonly';
			$props['inputs']['primary']['data']['tf-calc']  = (string) $field['tf_calc'];
		}
		if ( ! empty( $field['tf_hide'] ) ) {
			$props['container']['class'][] = 'tf-wpf-hidden';
			$props['container']['attr']['style'] = 'display:none';
			$props['container']['attr']['aria-hidden'] = 'true';
		}
		$fill = (string) ( $field['tf_fill'] ?? '' );
		if ( '' === $fill ) {
			return $props;
		}
		$v = self::fill_value( $fill );
		if ( '' === $v ) {
			return $props;
		}
		$type = $field['type'] ?? '';
		if ( in_array( $type, array( 'select', 'radio', 'checkbox' ), true ) ) {
			foreach ( isset( $props['inputs'] ) ? $props['inputs'] : array() as $k => $in ) {
				$label = isset( $field['choices'][ $k ]['label'] ) ? (string) $field['choices'][ $k ]['label'] : '';
				$value = isset( $field['choices'][ $k ]['value'] ) && '' !== $field['choices'][ $k ]['value'] ? (string) $field['choices'][ $k ]['value'] : $label;
				if ( 0 === strcasecmp( $label, $v ) || 0 === strcasecmp( $value, $v ) ) {
					$props['inputs'][ $k ]['default'] = true;
				}
			}
			return $props;
		}
		$key = 'name' === $type ? ( isset( $props['inputs']['first'] ) ? 'first' : 'primary' ) : 'primary';
		if ( isset( $props['inputs'][ $key ] ) && '' === (string) ( $props['inputs'][ $key ]['attr']['value'] ?? '' ) ) {
			$props['inputs'][ $key ]['attr']['value'] = $v;
		}
		return $props;
	}

	public function collect( $form_data, $form = null ) {
		$id = (int) ( $form_data['id'] ?? 0 );
		foreach ( isset( $form_data['fields'] ) ? (array) $form_data['fields'] : array() as $f ) {
			$rule = trim( (string) ( $f['tf_show_if'] ?? '' ) );
			if ( '' !== $rule ) {
				$this->rules[ $id ][ (string) $f['id'] ] = $rule;
			}
			$calc = trim( (string) ( $f['tf_calc'] ?? '' ) );
			if ( '' !== $calc ) {
				$this->calcs[ $id ][ (string) $f['id'] ] = $calc;
			}
		}
	}

	public function script() {
		if ( ! $this->rules && ! $this->calcs ) {
			return;
		}
		echo '<script id="tf-wpf-expr">' . TF_GF_Expr::js() . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput -- static JS from Terra Firma.
		echo '<script id="tf-wpf-logic">window.tfWpfRules=' . wp_json_encode( (object) $this->rules ) . ';window.tfWpfCalcs=' . wp_json_encode( (object) $this->calcs ) . ';' . self::runner() . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput -- JSON-encoded settings and static JS.
	}

	private static function runner() {
		return <<<'JS'
(function(){
function values(form,id){var p=String(id).split('.'),base='wpforms[fields]['+p[0]+']',out=[],seen=false;
form.querySelectorAll('[name^="'+base+'"]').forEach(function(e){if(p[1]&&e.name!==base+'['+p[1]+']'){return;}
if(!p[1]&&e.name!==base&&e.name!==base+'[]'&&!/\[(first|middle|last)\]$/.test(e.name)){return;}seen=true;
if(e.type==='checkbox'||e.type==='radio'){if(e.checked){out.push(e.value);}return;}
if(e.tagName==='SELECT'&&e.multiple){Array.prototype.forEach.call(e.selectedOptions,function(o){out.push(o.value);});return;}
if(e.value!==''){out.push(e.value);}});
if(!seen){return '';}
var multi=form.querySelector('[name="'+base+'[]"]');return multi?out:out.join(' ');}
function fmt(v){var n=window.tfExpr.num(v);if(n===null||!isFinite(n)){return window.tfExpr.str(v);}return String(Math.round(n*100)/100);}
function calc(form){var id=form.getAttribute('data-formid'),cs=window.tfWpfCalcs[id];if(!cs){return;}
for(var pass=0;pass<2;pass++){Object.keys(cs).forEach(function(fid){var el=form.querySelector('[name="wpforms[fields]['+fid+']"]');if(!el){return;}
var v=window.tfExpr.evaluate(cs[fid],function(x){return values(form,x);});var out=v===null?'':fmt(v);if(el.value!==out){el.value=out;}});}}
function run(form){calc(form);var id=form.getAttribute('data-formid'),rules=window.tfWpfRules[id];if(!rules){return;}
Object.keys(rules).forEach(function(fid){var box=document.getElementById('wpforms-'+id+'-field_'+fid+'-container');if(!box){return;}
var v=window.tfExpr.evaluate(rules[fid],function(x){return values(form,x);});var show=window.tfExpr.truthy(v);
box.style.display=show?'':'none';box.classList.toggle('wpforms-conditional-hide',!show);box.classList.toggle('wpforms-conditional-show',show);
box.querySelectorAll('input,select,textarea').forEach(function(i){if(show){if(i.dataset.tfReq){i.setAttribute('required','required');delete i.dataset.tfReq;}}else if(i.hasAttribute('required')){i.dataset.tfReq='1';i.removeAttribute('required');}});});}
function init(){document.querySelectorAll('form.wpforms-form[data-formid]').forEach(function(f){var fid=f.getAttribute('data-formid');if((!window.tfWpfRules[fid]&&!window.tfWpfCalcs[fid])||f.dataset.tfLogic){return;}f.dataset.tfLogic='1';run(f);
['input','change'].forEach(function(ev){f.addEventListener(ev,function(){run(f);});});});}
if(document.readyState==='loading'){document.addEventListener('DOMContentLoaded',init);}else{init();}
})();
JS;
	}

	/* ------------------------------------------------------------------ */
	/* Submitting                                                          */
	/* ------------------------------------------------------------------ */

	/** Resolver over the raw posted entry. */
	private static function raw_resolver( $entry, $form_data ) {
		return function ( $id ) use ( $entry, $form_data ) {
			$p = explode( '.', (string) $id, 2 );
			$v = $entry['fields'][ $p[0] ] ?? '';
			if ( isset( $p[1] ) ) {
				return is_array( $v ) ? (string) ( $v[ $p[1] ] ?? '' ) : '';
			}
			if ( is_array( $v ) ) {
				$type = $form_data['fields'][ $p[0] ]['type'] ?? '';
				if ( in_array( $type, array( 'checkbox', 'select', 'payment-checkbox' ), true ) ) {
					return array_values( array_map( 'strval', array_filter( $v, 'is_scalar' ) ) );
				}
				return trim( implode( ' ', array_map( 'strval', array_filter( $v, 'is_scalar' ) ) ) );
			}
			return (string) $v;
		};
	}

	/** Field ids hidden by their rule for this submission. */
	private function hidden_ids( $entry, $form_data ) {
		$out = array();
		$get = self::raw_resolver( $entry, $form_data );
		foreach ( isset( $form_data['fields'] ) ? (array) $form_data['fields'] : array() as $f ) {
			$rule = trim( (string) ( $f['tf_show_if'] ?? '' ) );
			if ( '' !== $rule && ! TF_GF_Expr::truthy( TF_GF_Expr::evaluate( $rule, $get ) ) ) {
				$out[] = (string) $f['id'];
			}
		}
		return $out;
	}

	/** A field hidden by its rule isn't required. */
	public function skip_hidden_required( $form_data, $entry ) {
		foreach ( $this->hidden_ids( $entry, $form_data ) as $id ) {
			if ( isset( $form_data['fields'][ $id ] ) ) {
				$form_data['fields'][ $id ]['required'] = '';
			}
		}
		return $form_data;
	}

	/** Calculated fields are worked out again from the submitted answers, so a typed-in value can't be sent. */
	public function recalculate( $fields, $entry, $form_data ) {
		$calcs = array();
		foreach ( isset( $form_data['fields'] ) ? (array) $form_data['fields'] : array() as $f ) {
			$c = trim( (string) ( $f['tf_calc'] ?? '' ) );
			if ( '' !== $c && isset( $fields[ $f['id'] ] ) ) {
				$calcs[ (string) $f['id'] ] = $c;
			}
		}
		for ( $pass = 0; $pass < 2 && $calcs; $pass++ ) {
			foreach ( $calcs as $id => $c ) {
				$v = TF_GF_Expr::evaluate( $c, TF_WPF::resolver( $fields ) );
				if ( null === $v ) {
					$fields[ $id ]['value'] = '';
				} elseif ( is_numeric( $v ) ) {
					$fields[ $id ]['value'] = (string) ( round( (float) $v, 2 ) + 0 );
				} else {
					$fields[ $id ]['value'] = sanitize_text_field( is_array( $v ) ? implode( ', ', $v ) : (string) $v );
				}
			}
		}
		return $fields;
	}

	/** And its answer isn't kept or emailed. */
	public function clear_hidden( $fields, $entry, $form_data ) {
		foreach ( $this->hidden_ids( $entry, $form_data ) as $id ) {
			if ( isset( $fields[ $id ] ) ) {
				$fields[ $id ]['value'] = '';
				if ( isset( $fields[ $id ]['value_raw'] ) ) {
					$fields[ $id ]['value_raw'] = '';
				}
			}
		}
		return $fields;
	}
}

return new TF_Mod_Wpf_Fields();

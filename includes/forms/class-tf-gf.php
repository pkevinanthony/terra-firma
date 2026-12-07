<?php
/**
 * Shared Gravity Forms plumbing for Terra Firma's form modules:
 * field settings in the form editor (Advanced tab), form settings sections,
 * a front-end script/style collector and signed tokens.
 */

defined( 'ABSPATH' ) || exit;

class TF_GF {

	/** key => array( label, type, types[], options, help, placeholder ). */
	private static $field_settings = array();

	/** Form settings sections: list of array( title, fields[] ). */
	private static $form_sections = array();

	/** Front-end JS/CSS chunks to print once, keyed by id. */
	private static $assets = array();

	private static $booted = false;

	public static function active() {
		return class_exists( 'GFForms' ) && class_exists( 'GFAPI' );
	}

	public static function boot() {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;
		add_action( 'gform_field_advanced_settings', array( __CLASS__, 'render_field_settings' ), 10, 2 );
		add_action( 'gform_editor_js', array( __CLASS__, 'editor_js' ) );
		add_filter( 'gform_form_settings_fields', array( __CLASS__, 'form_settings' ), 20, 2 );
		add_action( 'wp_footer', array( __CLASS__, 'print_assets' ), 50 );
		add_action( 'gform_preview_footer', array( __CLASS__, 'print_assets' ) );
	}

	/* ---------------- Field settings (form editor) ---------------- */

	/**
	 * Register a setting shown in the field's Advanced tab.
	 *
	 * @param string $key  Field property name, e.g. tfMinWords.
	 * @param array  $args label, type (text|number|checkbox|select), types (field types), options (select), help, placeholder.
	 */
	public static function field_setting( $key, $args ) {
		self::$field_settings[ $key ] = wp_parse_args(
			$args,
			array(
				'label'       => $key,
				'type'        => 'text',
				'types'       => array(),
				'options'     => array(),
				'help'        => '',
				'placeholder' => '',
			)
		);
	}

	public static function render_field_settings( $position, $form_id ) {
		if ( 50 !== (int) $position || ! self::$field_settings ) {
			return;
		}
		foreach ( self::$field_settings as $key => $s ) {
			$id = 'tf_' . sanitize_key( $key );
			echo '<li class="' . esc_attr( $id ) . '_setting field_setting tf-gf-setting">';
			if ( 'checkbox' === $s['type'] ) {
				echo '<input type="checkbox" id="' . esc_attr( $id ) . '" onclick="SetFieldProperty(\'' . esc_js( $key ) . '\', this.checked);" /> ';
				echo '<label for="' . esc_attr( $id ) . '" class="inline">' . esc_html( $s['label'] ) . '</label>';
			} else {
				echo '<label for="' . esc_attr( $id ) . '" class="section_label">' . esc_html( $s['label'] ) . '</label>';
				if ( 'select' === $s['type'] ) {
					echo '<select id="' . esc_attr( $id ) . '" onchange="SetFieldProperty(\'' . esc_js( $key ) . '\', this.value);">';
					foreach ( $s['options'] as $v => $l ) {
						echo '<option value="' . esc_attr( $v ) . '">' . esc_html( $l ) . '</option>';
					}
					echo '</select>';
				} elseif ( 'textarea' === $s['type'] ) {
					echo '<textarea id="' . esc_attr( $id ) . '" class="fieldwidth-3" rows="3" style="font-family:monospace;font-size:12px" placeholder="' . esc_attr( $s['placeholder'] ) . '" oninput="SetFieldProperty(\'' . esc_js( $key ) . '\', this.value);"></textarea>';
				} else {
					echo '<input type="' . ( 'number' === $s['type'] ? 'number' : 'text' ) . '" id="' . esc_attr( $id ) . '" class="fieldwidth-3" placeholder="' . esc_attr( $s['placeholder'] ) . '" oninput="SetFieldProperty(\'' . esc_js( $key ) . '\', this.value);" />';
				}
			}
			if ( '' !== $s['help'] ) {
				echo '<p class="description" style="margin:4px 0 0;font-size:12px">' . esc_html( $s['help'] ) . '</p>';
			}
			echo '</li>';
		}
	}

	public static function editor_js() {
		if ( ! self::$field_settings ) {
			return;
		}
		$map = array();
		foreach ( self::$field_settings as $key => $s ) {
			$map[] = array(
				'key'   => $key,
				'id'    => 'tf_' . sanitize_key( $key ),
				'type'  => $s['type'],
				'types' => array_values( $s['types'] ),
			);
		}
		?>
		<script>
		(function($){
			var tfSettings=<?php echo wp_json_encode( $map ); ?>;
			tfSettings.forEach(function(s){
				s.types.forEach(function(t){
					if(typeof fieldSettings[t]==='string'){fieldSettings[t]+=', .'+s.id+'_setting';}
				});
			});
			$(document).on('gform_load_field_settings',function(e,field){
				tfSettings.forEach(function(s){
					var el=document.getElementById(s.id);if(!el){return;}
					var v=field[s.key];
					if(s.type==='checkbox'){el.checked=!!v&&v!=='0';}else{el.value=(v===undefined||v===null)?'':v;}
				});
			});
		})(jQuery);
		</script>
		<?php
	}

	/** Read a Terra Firma property from a GF field (object or array). */
	public static function prop( $field, $key, $default = '' ) {
		if ( is_object( $field ) ) {
			return isset( $field->$key ) && '' !== $field->$key && null !== $field->$key ? $field->$key : $default;
		}
		return isset( $field[ $key ] ) && '' !== $field[ $key ] ? $field[ $key ] : $default;
	}

	/* ---------------- Form settings ---------------- */

	/**
	 * Add a section to Form Settings.
	 *
	 * @param string $title  Section title.
	 * @param array  $fields GF settings-framework field arrays (name, type, label, …).
	 */
	public static function form_section( $title, $fields ) {
		self::$form_sections[] = array(
			'title'  => $title,
			'fields' => $fields,
		);
	}

	public static function form_settings( $fields, $form ) {
		foreach ( self::$form_sections as $i => $section ) {
			$fields[ 'tf_section_' . $i ] = array(
				'title'  => $section['title'],
				'fields' => $section['fields'],
			);
		}
		return $fields;
	}

	public static function form_prop( $form, $key, $default = '' ) {
		$v = is_array( $form ) && isset( $form[ $key ] ) ? $form[ $key ] : $default;
		return ( '' === $v || null === $v ) ? $default : $v;
	}

	public static function form_on( $form, $key ) {
		$v = self::form_prop( $form, $key, false );
		return true === $v || '1' === $v || 1 === $v || 'true' === $v;
	}

	/* ---------------- Front-end assets ---------------- */

	/** Queue a JS or CSS chunk (printed once, in the footer). */
	public static function asset( $id, $code, $kind = 'js' ) {
		self::$assets[ $id ] = array( $kind, $code );
	}

	/** Queue the shared expression engine (window.tfExpr), ahead of scripts that use it. */
	public static function expr_asset() {
		require_once __DIR__ . '/class-tf-gf-expr.php';
		if ( ! isset( self::$assets['tf-gf-expr'] ) ) {
			self::$assets = array( 'tf-gf-expr' => array( 'js', TF_GF_Expr::js() ) ) + self::$assets;
		}
	}

	public static function print_assets() {
		foreach ( self::$assets as $id => $a ) {
			if ( 'css' === $a[0] ) {
				echo '<style id="' . esc_attr( $id ) . '">' . $a[1] . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput -- static CSS from Terra Firma.
			} else {
				echo '<script id="' . esc_attr( $id ) . '">' . $a[1] . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput -- static JS from Terra Firma.
			}
		}
		self::$assets = array();
	}

	/* ---------------- Tokens ---------------- */

	/** Signed token for an ID (e.g. an entry), so links and cookies can't be forged. */
	public static function token( $id, $purpose ) {
		$id = (string) $id;
		return $id . '-' . substr( hash_hmac( 'sha256', $purpose . '|' . $id, wp_salt( 'auth' ) ), 0, 24 );
	}

	/** The ID in a valid token, or 0. */
	public static function verify( $token, $purpose ) {
		return (int) self::verify_raw( $token, $purpose );
	}

	/** The signed string in a valid token, or ''. */
	public static function verify_raw( $token, $purpose ) {
		$token = (string) $token;
		$pos   = strrpos( $token, '-' );
		if ( false === $pos ) {
			return '';
		}
		$id = substr( $token, 0, $pos );
		return hash_equals( self::token( $id, $purpose ), $token ) ? $id : '';
	}
}

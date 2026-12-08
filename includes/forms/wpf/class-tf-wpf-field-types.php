<?php
/**
 * Extra WPForms field types for the free version: Date, Phone, HTML block and File upload.
 * Their type names start with "tf-" so they never clash with WPForms Pro's own fields.
 * Loaded only when WPForms' field base class exists.
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WPForms_Field' ) ) {
	return;
}

/** Shared bits for the Terra Firma fields. */
abstract class TF_WPF_Field extends WPForms_Field {

	protected function basic_options( $field ) {
		$this->field_option( 'basic-options', $field, array( 'markup' => 'open' ) );
		$this->field_option( 'label', $field );
		$this->field_option( 'description', $field );
		$this->field_option( 'required', $field );
		$this->extra_basic( $field );
		$this->field_option( 'basic-options', $field, array( 'markup' => 'close' ) );
		$this->field_option( 'advanced-options', $field, array( 'markup' => 'open' ) );
		$this->field_option( 'size', $field );
		$this->field_option( 'css', $field );
		$this->field_option( 'label_hide', $field );
		$this->field_option( 'advanced-options', $field, array( 'markup' => 'close' ) );
	}

	protected function extra_basic( $field ) {}

	public function field_options( $field ) {
		$this->basic_options( $field );
	}

	protected function preview_input( $type ) {
		echo '<input type="' . esc_attr( $type ) . '" class="primary-input" readonly>';
	}

	protected function form_id( $form_data ) {
		return (int) ( $form_data['id'] ?? 0 );
	}

	protected function error( $form_data, $field_id, $msg ) {
		$p = wpforms()->obj( 'process' );
		if ( $p ) {
			$p->errors[ $this->form_id( $form_data ) ][ $field_id ] = $msg;
		}
	}

	protected function required_empty( $field_id, $value, $form_data ) {
		if ( ! empty( $form_data['fields'][ $field_id ]['required'] ) && '' === trim( (string) $value ) ) {
			$this->error( $form_data, $field_id, function_exists( 'wpforms_get_required_label' ) ? wpforms_get_required_label() : __( 'This field is required.', 'terra-firma' ) );
			return true;
		}
		return false;
	}

	protected function store( $field_id, $value, $form_data, $extra = array() ) {
		$p = wpforms()->obj( 'process' );
		if ( ! $p ) {
			return;
		}
		$name                    = (string) ( $form_data['fields'][ $field_id ]['label'] ?? '' );
		$p->fields[ $field_id ] = array_merge(
			array(
				'name'  => sanitize_text_field( $name ),
				'value' => $value,
				'id'    => absint( $field_id ),
				'type'  => $this->type,
			),
			$extra
		);
	}

	public function field_display( $field, $deprecated, $form_data ) {
		$p = $field['properties']['inputs']['primary'];
		printf(
			'<input type="%s" %s %s>',
			esc_attr( $this->input_type() ),
			wpforms_html_attributes( $p['id'], $p['class'], $p['data'], $p['attr'] ),
			! empty( $p['required'] ) ? 'required' : ''
		);
	}

	protected function input_type() {
		return 'text';
	}
}

class TF_WPF_Field_Date extends TF_WPF_Field {

	public function init() {
		$this->name  = __( 'Date', 'terra-firma' );
		$this->type  = 'tf-date';
		$this->icon  = 'fa-calendar';
		$this->order = 135;
		$this->group = 'standard';
	}

	protected function input_type() {
		return 'date';
	}

	public function field_preview( $field ) {
		$this->field_preview_option( 'label', $field );
		$this->preview_input( 'date' );
		$this->field_preview_option( 'description', $field );
	}

	public function validate( $field_id, $field_submit, $form_data ) {
		$v = is_scalar( $field_submit ) ? trim( (string) $field_submit ) : '';
		if ( $this->required_empty( $field_id, $v, $form_data ) || '' === $v ) {
			return;
		}
		$d = DateTime::createFromFormat( 'Y-m-d', $v );
		if ( ! $d || $d->format( 'Y-m-d' ) !== $v ) {
			$this->error( $form_data, $field_id, __( 'Please enter a valid date.', 'terra-firma' ) );
		}
	}

	public function format( $field_id, $field_submit, $form_data ) {
		$v = is_scalar( $field_submit ) ? sanitize_text_field( (string) $field_submit ) : '';
		$this->store( $field_id, preg_match( '/^\d{4}-\d{2}-\d{2}$/', $v ) ? $v : '', $form_data );
	}
}

class TF_WPF_Field_Phone extends TF_WPF_Field {

	public function init() {
		$this->name  = __( 'Phone', 'terra-firma' );
		$this->type  = 'tf-phone';
		$this->icon  = 'fa-phone';
		$this->order = 136;
		$this->group = 'standard';
	}

	protected function input_type() {
		return 'tel';
	}

	public function field_preview( $field ) {
		$this->field_preview_option( 'label', $field );
		$this->preview_input( 'tel' );
		$this->field_preview_option( 'description', $field );
	}

	public function validate( $field_id, $field_submit, $form_data ) {
		$v = is_scalar( $field_submit ) ? trim( (string) $field_submit ) : '';
		if ( $this->required_empty( $field_id, $v, $form_data ) || '' === $v ) {
			return;
		}
		if ( ! preg_match( '/^\+?[0-9 ().\-]{6,24}$/', $v ) || strlen( preg_replace( '/\D/', '', $v ) ) < 6 ) {
			$this->error( $form_data, $field_id, __( 'Please enter a valid phone number.', 'terra-firma' ) );
		}
	}

	public function format( $field_id, $field_submit, $form_data ) {
		$this->store( $field_id, is_scalar( $field_submit ) ? sanitize_text_field( (string) $field_submit ) : '', $form_data );
	}
}

class TF_WPF_Field_Html extends TF_WPF_Field {

	public function init() {
		$this->name  = __( 'HTML block', 'terra-firma' );
		$this->type  = 'tf-html';
		$this->icon  = 'fa-code';
		$this->order = 137;
		$this->group = 'fancy';
	}

	public function field_options( $field ) {
		$this->field_option( 'basic-options', $field, array( 'markup' => 'open' ) );
		$this->field_option( 'label', $field );
		$lbl = $this->field_element( 'label', $field, array( 'slug' => 'tf_html', 'value' => __( 'Content', 'terra-firma' ), 'tooltip' => __( 'Text or simple HTML shown in the form. Nothing is submitted.', 'terra-firma' ) ), false );
		$fld = $this->field_element( 'textarea', $field, array( 'slug' => 'tf_html', 'value' => $field['tf_html'] ?? '', 'rows' => 6 ), false );
		$this->field_element( 'row', $field, array( 'slug' => 'tf_html', 'content' => $lbl . $fld ) );
		$this->field_option( 'basic-options', $field, array( 'markup' => 'close' ) );
		$this->field_option( 'advanced-options', $field, array( 'markup' => 'open' ) );
		$this->field_option( 'css', $field );
		$this->field_option( 'label_hide', $field );
		$this->field_option( 'advanced-options', $field, array( 'markup' => 'close' ) );
	}

	public function field_preview( $field ) {
		$this->field_preview_option( 'label', $field );
		echo '<div class="tf-wpf-html-preview" style="padding:8px;border:1px dashed #ccc;border-radius:4px;color:#666">' . ( '' !== trim( (string) ( $field['tf_html'] ?? '' ) ) ? wp_kses_post( wpautop( $field['tf_html'] ) ) : esc_html__( 'HTML block — add content in the field options.', 'terra-firma' ) ) . '</div>';
	}

	public function field_display( $field, $deprecated, $form_data ) {
		echo '<div class="tf-wpf-html">' . wp_kses_post( wpautop( (string) ( $field['tf_html'] ?? '' ) ) ) . '</div>';
	}

	public function validate( $field_id, $field_submit, $form_data ) {}

	public function format( $field_id, $field_submit, $form_data ) {}
}

class TF_WPF_Field_File extends TF_WPF_Field {

	const DEFAULT_EXT = 'jpg,jpeg,png,gif,webp,pdf,doc,docx,xls,xlsx,ppt,pptx,txt,csv';

	public function init() {
		$this->name  = __( 'File upload', 'terra-firma' );
		$this->type  = 'tf-file';
		$this->icon  = 'fa-upload';
		$this->order = 138;
		$this->group = 'fancy';
	}

	protected function extra_basic( $field ) {
		$lbl = $this->field_element( 'label', $field, array( 'slug' => 'tf_ext', 'value' => __( 'Allowed file types', 'terra-firma' ), 'tooltip' => __( 'Extensions separated by commas. Blank allows common documents and images.', 'terra-firma' ) ), false );
		$fld = $this->field_element( 'text', $field, array( 'slug' => 'tf_ext', 'value' => $field['tf_ext'] ?? '', 'placeholder' => self::DEFAULT_EXT ), false );
		$this->field_element( 'row', $field, array( 'slug' => 'tf_ext', 'content' => $lbl . $fld ) );
		$lbl = $this->field_element( 'label', $field, array( 'slug' => 'tf_max_mb', 'value' => __( 'Largest file (MB)', 'terra-firma' ) ), false );
		$fld = $this->field_element( 'text', $field, array( 'slug' => 'tf_max_mb', 'value' => $field['tf_max_mb'] ?? '', 'placeholder' => '5' ), false );
		$this->field_element( 'row', $field, array( 'slug' => 'tf_max_mb', 'content' => $lbl . $fld ) );
	}

	public function field_preview( $field ) {
		$this->field_preview_option( 'label', $field );
		echo '<input type="file" class="primary-input" disabled>';
		$this->field_preview_option( 'description', $field );
	}

	private static function input_name( $form_id, $field_id ) {
		return 'tf_wpf_file_' . (int) $form_id . '_' . (int) $field_id;
	}

	private static function exts( $field ) {
		$list = trim( (string) ( $field['tf_ext'] ?? '' ) );
		$list = '' !== $list ? $list : self::DEFAULT_EXT;
		$out  = array_filter( array_map( 'sanitize_key', array_map( 'trim', explode( ',', strtolower( $list ) ) ) ) );
		// Never anything a server might run.
		return array_values( array_diff( $out, array( 'php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'phar', 'cgi', 'pl', 'py', 'sh', 'exe', 'js', 'html', 'htm', 'svg', 'shtml', 'htaccess' ) ) );
	}

	public function field_display( $field, $deprecated, $form_data ) {
		$p                    = $field['properties']['inputs']['primary'];
		$p['attr']['name']    = self::input_name( $form_data['id'] ?? 0, $field['id'] );
		$p['attr']['accept']  = implode( ',', array_map( function ( $e ) { return '.' . $e; }, self::exts( $field ) ) );
		unset( $p['attr']['value'] );
		printf( '<input type="file" %s %s>', wpforms_html_attributes( $p['id'], $p['class'], $p['data'], $p['attr'] ), ! empty( $p['required'] ) ? 'required' : '' );
	}

	/** In background (AJAX) sends, WPForms finds the field for an error message by its input name. */
	public function ajax_error_field_name( $name, $field = array(), $props = array(), $error = '' ) {
		if ( ( $field['type'] ?? '' ) !== $this->type ) {
			return $name;
		}
		$form_id = isset( $_POST['wpforms']['id'] ) ? absint( $_POST['wpforms']['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		return self::input_name( $form_id, $field['id'] ?? 0 );
	}

	protected function error( $form_data, $field_id, $msg ) {
		parent::error( $form_data, $field_id, $msg );
		$p = wpforms()->obj( 'process' );
		if ( $p && empty( $p->errors[ $this->form_id( $form_data ) ]['header'] ) ) {
			$p->errors[ $this->form_id( $form_data ) ]['header'] = esc_html( $msg );
		}
	}

	/** The uploaded file for this field, or null. */
	private static function upload( $form_id, $field_id ) {
		$k = self::input_name( $form_id, $field_id );
		// phpcs:ignore WordPress.Security.NonceVerification -- WPForms checks its own token before processing.
		return isset( $_FILES[ $k ] ) && is_array( $_FILES[ $k ] ) && UPLOAD_ERR_NO_FILE !== (int) ( $_FILES[ $k ]['error'] ?? UPLOAD_ERR_NO_FILE ) ? $_FILES[ $k ] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	}

	public function validate( $field_id, $field_submit, $form_data ) {
		$field = $form_data['fields'][ $field_id ] ?? array();
		$f     = self::upload( $form_data['id'] ?? 0, $field_id );
		if ( ! $f ) {
			$this->required_empty( $field_id, '', $form_data );
			return;
		}
		if ( UPLOAD_ERR_OK !== (int) $f['error'] || ! is_uploaded_file( $f['tmp_name'] ) ) {
			$this->error( $form_data, $field_id, __( 'The file didn’t upload. Please try again.', 'terra-firma' ) );
			return;
		}
		$max = max( 1, (float) ( $field['tf_max_mb'] ?? 5 ) ) * MB_IN_BYTES;
		$max = min( $max, wp_max_upload_size() );
		if ( (int) $f['size'] > $max ) {
			/* translators: %s: size */
			$this->error( $form_data, $field_id, sprintf( __( 'That file is too large. The largest allowed is %s.', 'terra-firma' ), size_format( $max ) ) );
			return;
		}
		$ext   = strtolower( pathinfo( (string) $f['name'], PATHINFO_EXTENSION ) );
		$check = wp_check_filetype_and_ext( $f['tmp_name'], (string) $f['name'] );
		if ( ! in_array( $ext, self::exts( $field ), true ) || empty( $check['ext'] ) || strtolower( $check['ext'] ) !== $ext ) {
			/* translators: %s: list of extensions */
			$this->error( $form_data, $field_id, sprintf( __( 'That type of file isn’t allowed. Allowed: %s.', 'terra-firma' ), implode( ', ', self::exts( $field ) ) ) );
		}
	}

	public function format( $field_id, $field_submit, $form_data ) {
		$f = self::upload( $form_data['id'] ?? 0, $field_id );
		if ( ! $f || UPLOAD_ERR_OK !== (int) $f['error'] ) {
			$this->store( $field_id, '', $form_data );
			return;
		}
		$p = wpforms()->obj( 'process' );
		if ( $p && ! empty( $p->errors[ (int) ( $form_data['id'] ?? 0 ) ] ) ) {
			return; // The submission won't be saved; don't keep the file.
		}
		$name   = sanitize_file_name( (string) $f['name'] );
		$folder = md5( wp_generate_password( 32, true, true ) . microtime() );
		$dir    = TF_WPF::upload_dir() . '/' . $folder;
		wp_mkdir_p( $dir );
		file_put_contents( $dir . '/index.php', "<?php\n// Silence.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$stored = preg_replace( '/[^A-Za-z0-9._\-]/', '-', $name );
		if ( ! move_uploaded_file( $f['tmp_name'], $dir . '/' . $stored ) ) {
			$this->store( $field_id, '', $form_data );
			return;
		}
		$this->store( $field_id, $name, $form_data, array( 'tf_file' => $folder . '/' . $stored ) );
	}
}

/** Forms with a file field send as multipart. */
add_filter(
	'wpforms_frontend_form_atts',
	function ( $atts, $form_data ) {
		foreach ( isset( $form_data['fields'] ) ? (array) $form_data['fields'] : array() as $f ) {
			if ( 'tf-file' === ( $f['type'] ?? '' ) ) {
				$atts['atts']['enctype'] = 'multipart/form-data';
				break;
			}
		}
		return $atts;
	},
	20,
	2
);

new TF_WPF_Field_Date();
new TF_WPF_Field_Phone();
new TF_WPF_Field_Html();
new TF_WPF_Field_File();

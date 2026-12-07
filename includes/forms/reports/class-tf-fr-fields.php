<?php
defined( 'ABSPATH' ) || exit;

/**
 * Describes a form's reportable columns and turns entry values into
 * display text plus sortable keys.
 */
class TF_FR_Fields {

	/** Field types that never hold a submitted value. */
	const SKIP_TYPES = array( 'section', 'page', 'html', 'captcha', 'honeypot', 'submit' );

	/** Field types whose value is a number. */
	const NUMERIC_TYPES = array( 'number', 'total', 'quantity', 'price', 'calculation', 'singleproduct', 'product' );

	/**
	 * Entry properties exposed as columns. Keys match columns in tf_fr_rows.
	 */
	public static function meta_columns() {
		return array(
			'entry_id'       => array( 'label' => __( 'Entry ID', 'terra-firma' ), 'kind' => 'number' ),
			'date_created'   => array( 'label' => __( 'Submitted', 'terra-firma' ), 'kind' => 'datetime' ),
			'date_updated'   => array( 'label' => __( 'Last updated', 'terra-firma' ), 'kind' => 'datetime' ),
			'status'         => array( 'label' => __( 'Status', 'terra-firma' ), 'kind' => 'text' ),
			'is_starred'     => array( 'label' => __( 'Starred', 'terra-firma' ), 'kind' => 'bool' ),
			'is_read'        => array( 'label' => __( 'Read', 'terra-firma' ), 'kind' => 'bool' ),
			'created_by'     => array( 'label' => __( 'Submitted by', 'terra-firma' ), 'kind' => 'text' ),
			'ip'             => array( 'label' => __( 'IP address', 'terra-firma' ), 'kind' => 'text' ),
			'source_url'     => array( 'label' => __( 'Source page', 'terra-firma' ), 'kind' => 'url' ),
			'payment_status' => array( 'label' => __( 'Payment status', 'terra-firma' ), 'kind' => 'text' ),
			'payment_amount' => array( 'label' => __( 'Payment amount', 'terra-firma' ), 'kind' => 'number' ),
		);
	}

	/**
	 * All columns for a form: entry properties followed by form fields.
	 *
	 * @return array[] each: key, label, kind, group, type, choices
	 */
	public static function columns( $form ) {
		$cols = array();
		foreach ( self::meta_columns() as $key => $def ) {
			$cols[] = array(
				'key'     => $key,
				'label'   => $def['label'],
				'kind'    => $def['kind'],
				'group'   => 'entry',
				'type'    => $key,
				'choices' => array(),
			);
		}

		foreach ( self::reportable_fields( $form ) as $field ) {
			$choices = array();
			if ( ! empty( $field->choices ) && is_array( $field->choices ) ) {
				foreach ( $field->choices as $c ) {
					$choices[] = isset( $c['text'] ) ? (string) $c['text'] : '';
				}
			}
			$label = self::field_label( $field );
			$cols[] = array(
				'key'     => 'f' . $field->id,
				'label'   => $label,
				'kind'    => self::field_kind( $field ),
				'group'   => 'field',
				'type'    => $field->type,
				'choices' => array_values( array_filter( $choices, 'strlen' ) ),
			);
		}

		return apply_filters( 'tf_fr_columns', $cols, $form );
	}

	public static function reportable_fields( $form ) {
		$out = array();
		if ( empty( $form['fields'] ) ) {
			return $out;
		}
		foreach ( $form['fields'] as $field ) {
			$type = self::field_type( $field );
			if ( in_array( $type, self::SKIP_TYPES, true ) || ! empty( $field->displayOnly ) ) {
				continue;
			}
			$out[] = $field;
		}
		return $out;
	}

	public static function field_label( $field ) {
		$label = ! empty( $field->adminLabel ) ? $field->adminLabel : $field->label;
		$label = trim( wp_strip_all_tags( (string) $label ) );
		return '' !== $label ? $label : sprintf( __( 'Field %d', 'terra-firma' ), $field->id );
	}

	public static function field_type( $field ) {
		return is_callable( array( $field, 'get_input_type' ) ) ? $field->get_input_type() : $field->type;
	}

	public static function field_kind( $field ) {
		$type = self::field_type( $field );
		if ( in_array( $type, self::NUMERIC_TYPES, true ) || in_array( $field->type, self::NUMERIC_TYPES, true ) ) {
			return 'number';
		}
		if ( 'date' === $type ) {
			return 'date';
		}
		if ( in_array( $type, array( 'website', 'fileupload', 'post_image' ), true ) ) {
			return 'url';
		}
		if ( 'email' === $type ) {
			return 'email';
		}
		if ( in_array( $type, array( 'select', 'radio', 'checkbox', 'multiselect', 'option', 'consent' ), true ) ) {
			return 'choice';
		}
		return 'text';
	}

	/**
	 * Extract one field's value from an entry.
	 *
	 * @return array{text:string, sort:?string, num:?float}
	 */
	public static function field_value( $field, $entry ) {
		$id   = (string) $field->id;
		$type = self::field_type( $field );
		$text = '';

		// Gravity Forms' own export formatter handles name, address, checkbox, list, file uploads, dates...
		if ( is_callable( array( $field, 'get_value_export' ) ) ) {
			try {
				$text = $field->get_value_export( $entry, $id, true, true );
			} catch ( \Throwable $e ) {
				$text = '';
			}
		}

		// Multi-input fields that the formatter didn't combine: join the parts.
		if ( ( '' === $text || null === $text ) && ! empty( $field->inputs ) && is_array( $field->inputs ) ) {
			$parts = array();
			foreach ( $field->inputs as $input ) {
				$v = isset( $entry[ (string) $input['id'] ] ) ? $entry[ (string) $input['id'] ] : '';
				if ( '' !== $v && null !== $v ) {
					$parts[] = $v;
				}
			}
			$glue = in_array( $type, array( 'name' ), true ) ? ' ' : ', ';
			$text = implode( $glue, $parts );
		}

		if ( ( '' === $text || null === $text ) && isset( $entry[ $id ] ) ) {
			$text = $entry[ $id ];
		}

		if ( is_array( $text ) ) {
			$text = implode( ', ', array_filter( array_map( 'strval', $text ), 'strlen' ) );
		}

		$text = self::clean( (string) $text );
		$text = (string) apply_filters( 'tf_fr_field_display_value', $text, $field, $entry );

		// Numeric value.
		$num = null;
		if ( 'number' === self::field_kind( $field ) && '' !== $text ) {
			$candidate = class_exists( 'GFCommon' ) ? GFCommon::to_number( $text ) : preg_replace( '/[^0-9.\-]/', '', $text );
			if ( is_numeric( $candidate ) ) {
				$num = (float) $candidate;
			}
		} elseif ( '' !== $text && is_numeric( $text ) ) {
			$num = (float) $text;
		}

		// Sort key: dates sort by their stored Y-m-d value, not the displayed format.
		$sort = null;
		if ( 'date' === $type && ! empty( $entry[ $id ] ) ) {
			$sort = substr( (string) $entry[ $id ], 0, 191 );
		} elseif ( '' !== $text ) {
			$sort = self::sort_key( $text );
		}

		return array(
			'text' => $text,
			'sort' => $sort,
			'num'  => $num,
		);
	}

	public static function clean( $value ) {
		$value = wp_strip_all_tags( $value );
		$value = html_entity_decode( $value, ENT_QUOTES, 'UTF-8' );
		return trim( preg_replace( "/[ \t]+/", ' ', $value ) );
	}

	public static function sort_key( $text ) {
		$key = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
		return function_exists( 'mb_substr' ) ? mb_substr( $key, 0, 191, 'UTF-8' ) : substr( $key, 0, 191 );
	}
}

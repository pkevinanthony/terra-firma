<?php
/**
 * Settings storage and sanitization.
 *
 * Everything lives in one option (TF_OPTION):
 *   array( 'modules' => array( '<module_id>' => array( 'enabled' => bool, '<field>' => value ) ) )
 */

defined( 'ABSPATH' ) || exit;

class TF_Settings {

	/** @var array|null */
	private static $cache = null;

	public static function all() {
		if ( null === self::$cache ) {
			$opt         = get_option( TF_OPTION, array() );
			// Secrets are stored encrypted; everything reading settings gets them decrypted.
			self::$cache = is_array( $opt ) ? ( class_exists( 'TF_Secrets' ) ? TF_Secrets::open_deep( $opt ) : $opt ) : array();
			if ( empty( self::$cache['modules'] ) || ! is_array( self::$cache['modules'] ) ) {
				self::$cache['modules'] = array();
			}
		}
		return self::$cache;
	}

	public static function flush() {
		self::$cache = null;
	}

	/**
	 * Drop the cached copy the moment the option changes, before anything that
	 * reacts to the change (page cache, firewall) reads it. Without this they
	 * rebuilt their config from the old settings and ran one save behind.
	 */
	public static function init() {
		add_action( 'update_option_' . TF_OPTION, array( __CLASS__, 'flush' ), 0 );
		add_action( 'add_option_' . TF_OPTION, array( __CLASS__, 'flush' ), 0 );
		add_action( 'delete_option_' . TF_OPTION, array( __CLASS__, 'flush' ), 0 );
	}

	public static function module( $id ) {
		$all = self::all();
		return isset( $all['modules'][ $id ] ) && is_array( $all['modules'][ $id ] ) ? $all['modules'][ $id ] : array();
	}

	/** Is the module running? Off for every module while Terra Firma is unlicensed. */
	public static function is_enabled( $id ) {
		if ( class_exists( 'TF_License' ) && TF_License::locked() ) {
			return false;
		}
		return self::is_on( $id );
	}

	/** The module's saved switch, whatever the license says (for settings screens). */
	public static function is_on( $id ) {
		$m = self::module( $id );
		return ! empty( $m['enabled'] );
	}

	public static function get_value( $id, $key, $default = null ) {
		$m = self::module( $id );
		return array_key_exists( $key, $m ) ? $m[ $key ] : $default;
	}

	/**
	 * Sanitize the whole option. Must be idempotent: WordPress may run it twice
	 * when the option is first created.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$old   = get_option( TF_OPTION, array() );
		$old   = is_array( $old ) ? $old : array();
		$input = is_array( $input ) ? $input : array();
		$raw   = isset( $input['modules'] ) && is_array( $input['modules'] ) ? $input['modules'] : array();

		$clean = array( 'modules' => array() );

		foreach ( TF_Plugin::instance()->modules() as $id => $module ) {
			// A module that has never been saved stays absent, so its field defaults keep applying.
			if ( ! isset( $raw[ $id ] ) || ! is_array( $raw[ $id ] ) ) {
				continue;
			}
			$in      = $raw[ $id ];
			$old_mod = isset( $old['modules'][ $id ] ) && is_array( $old['modules'][ $id ] ) ? $old['modules'][ $id ] : array();
			$out     = array( 'enabled' => ! empty( $in['enabled'] ) );

			foreach ( $module->fields() as $field ) {
				$key       = $field['key'];
				$old_value = array_key_exists( $key, $old_mod ) ? $old_mod[ $key ] : ( isset( $field['default'] ) ? $field['default'] : '' );
				// A setting that wasn't sent (e.g. one added in a newer version) keeps its saved value or default,
				// instead of being read as "off". Forms send a hidden empty value for checkboxes, so unticking still works.
				if ( ! array_key_exists( $key, $in ) ) {
					if ( 'section' !== ( $field['type'] ?? '' ) ) {
						$out[ $key ] = $old_value;
					}
					continue;
				}
				$out[ $key ] = self::sanitize_field( $field, $in[ $key ], $old_value, $module );
			}

			$clean['modules'][ $id ] = $out;
		}

		self::flush();
		return $clean;
	}

	/**
	 * Field defaults for a module, used the first time it is saved.
	 */
	public static function defaults( TF_Module $module ) {
		$out = array();
		foreach ( $module->fields() as $f ) {
			$out[ $f['key'] ] = isset( $f['default'] ) ? $f['default'] : '';
		}
		return $out;
	}

	/**
	 * Save one module. $raw = submitted field values (null = keep current settings).
	 * $enabled = true/false to switch, null to keep.
	 *
	 * @return array The module's stored settings.
	 */
	public static function save_module( $id, $raw = null, $enabled = null ) {
		$module = TF_Plugin::instance()->module( $id );
		if ( ! $module ) {
			return array();
		}
		$all = get_option( TF_OPTION, array() );
		$all = is_array( $all ) ? $all : array();
		if ( empty( $all['modules'] ) || ! is_array( $all['modules'] ) ) {
			$all['modules'] = array();
		}
		$old = isset( $all['modules'][ $id ] ) && is_array( $all['modules'][ $id ] )
			? $all['modules'][ $id ]
			: array_merge( array( 'enabled' => false ), self::defaults( $module ) );

		$out            = $old;
		$out['enabled'] = null === $enabled ? ! empty( $old['enabled'] ) : (bool) $enabled;

		if ( is_array( $raw ) ) {
			foreach ( $module->fields() as $field ) {
				$key = $field['key'];
				// Partial saves keep fields that weren't sent. Forms send a hidden
				// empty value for checkboxes and lists so unticking still registers.
				if ( ! array_key_exists( $key, $raw ) ) {
					continue;
				}
				$old_value   = array_key_exists( $key, $old ) ? $old[ $key ] : ( isset( $field['default'] ) ? $field['default'] : '' );
				$out[ $key ] = self::sanitize_field( $field, $raw[ $key ], $old_value, $module );
			}
		}

		$all['modules'][ $id ] = $out;
		update_option( TF_OPTION, $all );
		self::flush();
		return $out;
	}

	/**
	 * Apply several module changes in one write (presets, quick fixes).
	 *
	 * @param array $changes id => array( 'enabled' => bool, '<field>' => value ) with clean values.
	 */
	public static function apply_changes( $changes ) {
		$all = get_option( TF_OPTION, array() );
		$all = is_array( $all ) ? $all : array();
		if ( empty( $all['modules'] ) || ! is_array( $all['modules'] ) ) {
			$all['modules'] = array();
		}
		foreach ( $changes as $id => $vals ) {
			$module = TF_Plugin::instance()->module( $id );
			if ( ! $module ) {
				continue;
			}
			$base                  = isset( $all['modules'][ $id ] ) ? $all['modules'][ $id ] : array_merge( array( 'enabled' => false ), self::defaults( $module ) );
			$all['modules'][ $id ] = array_merge( $base, $vals );
		}
		update_option( TF_OPTION, $all );
		self::flush();
	}

	public static function sanitize_field( $field, $value, $old_value, $module = null ) {
		$type = isset( $field['type'] ) ? $field['type'] : 'text';

		switch ( $type ) {
			case 'section':
				return '';

			case 'custom':
				return $module ? $module->sanitize_custom( $field, $value, $old_value ) : $old_value;

			case 'repeater':
				$rows = array();
				$subs = isset( $field['fields'] ) ? $field['fields'] : array();
				foreach ( is_array( $value ) ? $value : array() as $row ) {
					if ( ! is_array( $row ) ) {
						continue;
					}
					$clean = array();
					$empty = true;
					foreach ( $subs as $sub ) {
						$v                     = isset( $row[ $sub['key'] ] ) ? $row[ $sub['key'] ] : null;
						$clean[ $sub['key'] ] = self::sanitize_field( $sub, $v, isset( $sub['default'] ) ? $sub['default'] : '', $module );
						if ( 'select' !== ( isset( $sub['type'] ) ? $sub['type'] : 'text' ) && '' !== (string) $clean[ $sub['key'] ] ) {
							$empty = false;
						}
					}
					if ( ! $empty ) {
						$rows[] = $clean;
					}
				}
				return $rows;

			case 'checkbox':
				return ! empty( $value );

			case 'number':
				$num = is_numeric( $value ) ? (int) $value : ( isset( $field['default'] ) ? (int) $field['default'] : 0 );
				if ( isset( $field['min'] ) ) {
					$num = max( (int) $field['min'], $num );
				}
				if ( isset( $field['max'] ) ) {
					$num = min( (int) $field['max'], $num );
				}
				return $num;

			case 'select':
				$value = is_scalar( $value ) ? (string) $value : '';
				$opts  = isset( $field['options'] ) ? $field['options'] : array();
				if ( array_key_exists( $value, $opts ) ) {
					return $value;
				}
				return isset( $field['default'] ) ? $field['default'] : '';

			case 'multicheck':
				$opts  = isset( $field['options'] ) ? $field['options'] : array();
				$value = is_array( $value ) ? array_map( 'strval', $value ) : array();
				return array_values( array_intersect( $value, array_map( 'strval', array_keys( $opts ) ) ) );

			case 'email':
				return sanitize_email( is_scalar( $value ) ? $value : '' );

			case 'url':
			case 'image':
				return esc_url_raw( is_scalar( $value ) ? trim( $value ) : '' );

			case 'color':
				$c = sanitize_hex_color( is_scalar( $value ) ? $value : '' );
				return $c ? $c : ( isset( $field['default'] ) ? $field['default'] : '' );

			case 'password':
				// Blank submission keeps the stored secret.
				$value = is_scalar( $value ) ? (string) $value : '';
				return '' === $value ? (string) $old_value : $value;

			case 'key':
				return substr( sanitize_key( is_scalar( $value ) ? $value : '' ), 0, 32 );

			case 'slug':
				return sanitize_title( is_scalar( $value ) ? $value : '' );

			case 'html':
				return wp_kses_post( is_scalar( $value ) ? $value : '' );

			case 'textarea':
				return sanitize_textarea_field( is_scalar( $value ) ? $value : '' );

			case 'code':
				// Raw code (scripts, CSS) is only accepted from users allowed to post unfiltered HTML.
				if ( ! current_user_can( 'unfiltered_html' ) ) {
					return (string) $old_value;
				}
				return is_scalar( $value ) ? (string) $value : '';

			case 'datetime':
				$value = is_scalar( $value ) ? trim( (string) $value ) : '';
				return preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?$/', $value ) ? substr( $value, 0, 16 ) : '';

			case 'text':
			default:
				return sanitize_text_field( is_scalar( $value ) ? $value : '' );
		}
	}
}

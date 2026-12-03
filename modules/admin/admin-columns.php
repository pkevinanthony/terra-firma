<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Admin_Columns extends TF_Module {

	public $id       = 'admin_columns';
	public $category = 'admin';
	public $wide     = true;

	const SEEN = 'tf_columns_seen';

	public function title() {
		return __( 'Admin Columns Manager', 'terra-firma' );
	}

	public function description() {
		return __( 'Reorder, rename and hide the columns in each post type’s list screen, and add columns that show custom field values. Open a list screen (Posts, Pages…) once so its columns appear here.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array(
				'key'     => 'config',
				'type'    => 'custom',
				'label'   => '',
				'default' => array(),
			),
		);
	}

	public function init() {
		add_action( 'admin_init', array( $this, 'hooks' ) );
	}

	public function hooks() {
		foreach ( get_post_types( array( 'show_ui' => true ) ) as $type ) {
			$hook = 'attachment' === $type ? 'manage_media_columns' : "manage_{$type}_posts_columns";
			add_filter( $hook, array( $this, 'capture' ), PHP_INT_MAX - 1 );
			add_filter( $hook, array( $this, 'apply' ), PHP_INT_MAX );
			$cell = 'attachment' === $type ? 'manage_media_custom_column' : "manage_{$type}_posts_custom_column";
			add_action( $cell, array( $this, 'meta_cell' ), 10, 2 );
		}
	}

	private function current_type() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && $screen->post_type ? $screen->post_type : '';
	}

	/** Remember each list's real columns so the settings screen can show them. */
	public function capture( $cols ) {
		$type = $this->current_type();
		if ( ! $type ) {
			return $cols;
		}
		$seen  = (array) get_option( self::SEEN, array() );
		$clean = array();
		foreach ( $cols as $k => $label ) {
			if ( 0 === strpos( $k, 'tfmeta_' ) ) {
				continue;
			}
			$text        = trim( wp_strip_all_tags( (string) $label ) );
			$clean[ $k ] = '' !== $text ? $text : ( 'cb' === $k ? __( 'Checkbox', 'terra-firma' ) : $k );
		}
		if ( ! isset( $seen[ $type ] ) || $seen[ $type ] !== $clean ) {
			$seen[ $type ] = $clean;
			update_option( self::SEEN, $seen, false );
		}
		return $cols;
	}

	private function type_config( $type ) {
		$cfg = (array) $this->get( 'config', array() );
		return isset( $cfg[ $type ] ) && is_array( $cfg[ $type ] ) ? $cfg[ $type ] : array( 'cols' => array(), 'meta' => '' );
	}

	private static function parse_meta( $text ) {
		$out = array();
		foreach ( preg_split( '/\r?\n/', (string) $text ) as $line ) {
			$parts = array_map( 'trim', explode( '|', $line, 2 ) );
			if ( '' !== $parts[0] ) {
				$out[ 'tfmeta_' . sanitize_key( $parts[0] ) ] = array( $parts[0], isset( $parts[1] ) && '' !== $parts[1] ? $parts[1] : $parts[0] );
			}
		}
		return $out;
	}

	public function apply( $cols ) {
		$type = $this->current_type();
		if ( ! $type ) {
			return $cols;
		}
		$cfg = $this->type_config( $type );
		foreach ( self::parse_meta( $cfg['meta'] ?? '' ) as $k => $m ) {
			$cols[ $k ] = esc_html( $m[1] );
		}
		if ( empty( $cfg['cols'] ) ) {
			return $cols;
		}
		$new = array();
		foreach ( $cfg['cols'] as $row ) {
			$k = $row['key'];
			if ( ! isset( $cols[ $k ] ) ) {
				continue;
			}
			if ( ! empty( $row['hidden'] ) && 'cb' !== $k && 'title' !== $k ) {
				unset( $cols[ $k ] );
				continue;
			}
			$new[ $k ] = '' !== $row['title'] && 'cb' !== $k ? esc_html( $row['title'] ) : $cols[ $k ];
			unset( $cols[ $k ] );
		}
		// Columns not in the saved layout (new plugins, new meta columns) go at the end.
		return $new + $cols;
	}

	public function meta_cell( $col, $post_id ) {
		if ( 0 !== strpos( $col, 'tfmeta_' ) ) {
			return;
		}
		$cfg  = $this->type_config( (string) get_post_type( $post_id ) );
		$meta = self::parse_meta( $cfg['meta'] ?? '' );
		if ( ! isset( $meta[ $col ] ) ) {
			return;
		}
		$value = get_post_meta( $post_id, $meta[ $col ][0], true );
		if ( is_array( $value ) || is_object( $value ) ) {
			$value = wp_json_encode( $value );
		}
		$value = (string) $value;
		echo '' === $value ? '<span aria-hidden="true">—</span>' : esc_html( mb_strimwidth( $value, 0, 120, '…' ) );
	}

	public function render_custom( $field, $name, $value ) {
		$seen = (array) get_option( self::SEEN, array() );
		if ( ! $seen ) {
			echo '<p class="description">' . esc_html__( 'No list screens seen yet. Turn this module on, save, then open Posts or Pages once.', 'terra-firma' ) . '</p>';
			return;
		}
		$value = is_array( $value ) ? $value : array();
		foreach ( $seen as $type => $cols ) {
			$obj = get_post_type_object( $type );
			if ( ! $obj ) {
				continue;
			}
			$cfg  = isset( $value[ $type ] ) ? $value[ $type ] : array( 'cols' => array(), 'meta' => '' );
			$rows = array();
			foreach ( (array) $cfg['cols'] as $r ) {
				if ( isset( $cols[ $r['key'] ] ) ) {
					$rows[ $r['key'] ] = $r;
				}
			}
			foreach ( $cols as $k => $label ) {
				if ( ! isset( $rows[ $k ] ) ) {
					$rows[ $k ] = array( 'key' => $k, 'title' => '', 'hidden' => false );
				}
			}
			$base = $name . '[' . $type . ']';
			echo '<details style="margin:0 0 8px"><summary style="cursor:pointer;font-weight:600">' . esc_html( $obj->labels->name ) . '</summary>';
			echo '<ul class="tf-sortable">';
			$i = 0;
			foreach ( $rows as $k => $r ) {
				$n = $base . '[cols][' . $i . ']';
				echo '<li><span class="tf-handle dashicons dashicons-menu" aria-hidden="true"></span>';
				echo '<input type="hidden" name="' . esc_attr( $n . '[key]' ) . '" value="' . esc_attr( $k ) . '" />';
				echo '<span class="tf-mi-orig">' . esc_html( $cols[ $k ] ) . '</span>';
				if ( 'cb' === $k ) {
					echo '<span class="tf-mi-title"></span><input type="hidden" name="' . esc_attr( $n . '[title]' ) . '" value="" />';
				} else {
					echo '<input type="text" class="tf-mi-title" name="' . esc_attr( $n . '[title]' ) . '" value="' . esc_attr( $r['title'] ) . '" placeholder="' . esc_attr__( 'Rename…', 'terra-firma' ) . '" />';
				}
				if ( ! in_array( $k, array( 'cb', 'title' ), true ) ) {
					echo '<label><input type="checkbox" name="' . esc_attr( $n . '[hidden]' ) . '" value="1"' . checked( ! empty( $r['hidden'] ), true, false ) . ' /> ' . esc_html__( 'Hide', 'terra-firma' ) . '</label>';
				}
				echo '</li>';
				$i++;
			}
			echo '</ul>';
			echo '<p><label>' . esc_html__( 'Custom field columns (one per line: meta_key|Column label)', 'terra-firma' ) . '<br /><textarea name="' . esc_attr( $base . '[meta]' ) . '" rows="3" class="large-text code" placeholder="price|Price">' . esc_textarea( (string) ( $cfg['meta'] ?? '' ) ) . '</textarea></label></p>';
			echo '</details>';
		}
	}

	public function sanitize_custom( $field, $value, $old ) {
		$out = array();
		foreach ( is_array( $value ) ? $value : array() as $type => $cfg ) {
			$type = sanitize_key( $type );
			$cols = array();
			foreach ( (array) ( $cfg['cols'] ?? array() ) as $row ) {
				if ( empty( $row['key'] ) ) {
					continue;
				}
				$cols[] = array(
					'key'    => sanitize_text_field( $row['key'] ),
					'title'  => sanitize_text_field( $row['title'] ?? '' ),
					'hidden' => ! empty( $row['hidden'] ),
				);
			}
			$out[ $type ] = array(
				'cols' => $cols,
				'meta' => sanitize_textarea_field( (string) ( $cfg['meta'] ?? '' ) ),
			);
		}
		return $out;
	}
}

return new TF_Mod_Admin_Columns();

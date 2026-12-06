<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Enhance_List_Tables extends TF_Module {

	public $id       = 'enhance_list_tables';
	public $category = 'admin';

	public function title() {
		return __( 'Enhance List Tables', 'terra-firma' );
	}

	public function description() {
		return __( 'Make the Posts, Pages and other admin lists more useful: ID and featured image columns, taxonomy filter dropdowns, and fewer clutter columns.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array(
				'key'     => 'features',
				'type'    => 'multicheck',
				'label'   => __( 'Add', 'terra-firma' ),
				'options' => array(
					'id'          => __( 'ID column (posts, pages, media, users, terms)', 'terra-firma' ),
					'thumb'       => __( 'Featured image column', 'terra-firma' ),
					'tax_filters' => __( 'Filter dropdowns for custom taxonomies', 'terra-firma' ),
					'no_comments' => __( 'Remove the comments column', 'terra-firma' ),
					'media_infinite' => __( 'Infinite scrolling in the Media Library grid', 'terra-firma' ),
					'plugins_active_first' => __( 'List active plugins first', 'terra-firma' ),
				),
				'default' => array( 'id', 'thumb', 'tax_filters' ),
			),
		);
	}

	private function on( $f ) {
		return in_array( $f, (array) $this->get( 'features', array() ), true );
	}

	public function init() {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_init', array( $this, 'columns_setup' ) );
		if ( $this->on( 'tax_filters' ) ) {
			add_action( 'restrict_manage_posts', array( $this, 'tax_filters' ), 10, 2 );
		}
		if ( $this->on( 'media_infinite' ) ) {
			add_filter( 'media_library_infinite_scrolling', '__return_true' );
		}
		if ( $this->on( 'plugins_active_first' ) ) {
			add_action( 'pre_current_active_plugins', array( $this, 'active_first' ) );
		}
		add_action( 'admin_head', array( $this, 'css' ) );
	}

	public function columns_setup() {
		$types = get_post_types( array( 'show_ui' => true ) );
		foreach ( $types as $type ) {
			add_filter( "manage_{$type}_posts_columns", array( $this, 'post_columns' ), 99 );
			add_action( "manage_{$type}_posts_custom_column", array( $this, 'post_cell' ), 10, 2 );
		}
		add_filter( 'manage_media_columns', array( $this, 'post_columns' ), 99 );
		add_action( 'manage_media_custom_column', array( $this, 'post_cell' ), 10, 2 );

		if ( $this->on( 'id' ) ) {
			add_filter( 'manage_users_columns', array( $this, 'id_col' ) );
			add_filter( 'manage_users_custom_column', array( $this, 'user_cell' ), 10, 3 );
			foreach ( get_taxonomies( array( 'show_ui' => true ) ) as $tax ) {
				add_filter( "manage_edit-{$tax}_columns", array( $this, 'id_col' ) );
				add_filter( "manage_{$tax}_custom_column", array( $this, 'term_cell' ), 10, 3 );
			}
		}
	}

	public function id_col( $cols ) {
		$cols['tf_id'] = 'ID';
		return $cols;
	}

	public function post_columns( $cols ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$type   = $screen ? $screen->post_type : '';

		if ( $this->on( 'no_comments' ) ) {
			unset( $cols['comments'] );
		}
		if ( $this->on( 'thumb' ) && $type && 'attachment' !== $type && post_type_supports( $type, 'thumbnail' ) ) {
			$new = array();
			foreach ( $cols as $k => $v ) {
				if ( 'title' === $k ) {
					$new['tf_thumb'] = '<span class="dashicons dashicons-format-image" title="' . esc_attr__( 'Featured image', 'terra-firma' ) . '"></span>';
				}
				$new[ $k ] = $v;
			}
			$cols = $new;
		}
		if ( $this->on( 'id' ) ) {
			$cols['tf_id'] = 'ID';
		}
		return $cols;
	}

	public function post_cell( $col, $post_id ) {
		if ( 'tf_id' === $col ) {
			echo (int) $post_id;
		} elseif ( 'tf_thumb' === $col ) {
			$thumb = get_the_post_thumbnail( $post_id, array( 48, 48 ) );
			echo $thumb ? wp_kses_post( $thumb ) : '<span class="tf-nothumb">—</span>';
		}
	}

	public function user_cell( $out, $col, $user_id ) {
		return 'tf_id' === $col ? (string) (int) $user_id : $out;
	}

	public function term_cell( $out, $col, $term_id ) {
		return 'tf_id' === $col ? (string) (int) $term_id : $out;
	}

	public function tax_filters( $post_type, $which = 'top' ) {
		if ( 'top' !== $which ) {
			return;
		}
		foreach ( get_object_taxonomies( $post_type, 'objects' ) as $tax ) {
			if ( in_array( $tax->name, array( 'category', 'post_format' ), true ) || ! $tax->show_ui || ! $tax->query_var ) {
				continue;
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$selected = isset( $_GET[ $tax->query_var ] ) ? sanitize_title( wp_unslash( $_GET[ $tax->query_var ] ) ) : '';
			wp_dropdown_categories(
				array(
					/* translators: %s: taxonomy name */
					'show_option_all' => sprintf( __( 'All %s', 'terra-firma' ), $tax->labels->name ),
					'taxonomy'        => $tax->name,
					'name'            => $tax->query_var,
					'value_field'     => 'slug',
					'selected'        => $selected,
					'hierarchical'    => $tax->hierarchical,
					'hide_empty'      => true,
					'hide_if_empty'   => true, // No terms in use: print nothing, not an empty box.
					'show_count'      => true,
					'orderby'         => 'name',
				)
			);
		}
	}

	public function active_first() {
		global $wp_list_table;
		if ( ! $wp_list_table || empty( $wp_list_table->items ) ) {
			return;
		}
		$active   = array();
		$inactive = array();
		foreach ( $wp_list_table->items as $file => $data ) {
			if ( is_plugin_active( $file ) ) {
				$active[ $file ] = $data;
			} else {
				$inactive[ $file ] = $data;
			}
		}
		$wp_list_table->items = $active + $inactive;
	}

	public function css() {
		echo '<style>.column-tf_id{width:60px}.column-tf_thumb{width:56px}.column-tf_thumb img{width:48px;height:48px;object-fit:cover;border-radius:3px}.tf-nothumb{color:#c3c4c7}</style>';
	}
}

return new TF_Mod_Enhance_List_Tables();

<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Media_Categories extends TF_Module {

	public $id       = 'media_categories';
	public $category = 'content';

	const TAX = 'tf_media_category';

	public function title() {
		return __( 'Media Categories', 'terra-firma' );
	}

	public function description() {
		return __( 'Organize the Media Library into categories. Assign them in each file’s details, filter by category in both grid and list view, and manage them under Media → Categories.', 'terra-firma' );
	}

	public function init() {
		add_action( 'init', array( $this, 'register' ) );
		add_filter( 'attachment_fields_to_edit', array( $this, 'field' ), 10, 2 );
		add_filter( 'attachment_fields_to_save', array( $this, 'save' ), 10, 2 );
		add_filter( 'ajax_query_attachments_args', array( $this, 'ajax_filter' ) );
		add_action( 'restrict_manage_posts', array( $this, 'list_filter' ) );
		add_action( 'wp_enqueue_media', array( $this, 'grid_filter' ) );
	}

	public function register() {
		register_taxonomy(
			self::TAX,
			'attachment',
			array(
				'labels'                => array(
					'name'          => __( 'Media Categories', 'terra-firma' ),
					'singular_name' => __( 'Media Category', 'terra-firma' ),
					'menu_name'     => __( 'Categories', 'terra-firma' ),
					'all_items'     => __( 'All categories', 'terra-firma' ),
					'add_new_item'  => __( 'Add New Media Category', 'terra-firma' ),
					'edit_item'     => __( 'Edit Media Category', 'terra-firma' ),
				),
				'public'                => false,
				'show_ui'               => true,
				'show_admin_column'     => true,
				'show_in_rest'          => true,
				'hierarchical'          => true,
				'query_var'             => self::TAX,
				'rewrite'               => false,
				'update_count_callback' => '_update_generic_term_count',
			)
		);
	}

	private function terms() {
		$terms = get_terms(
			array(
				'taxonomy'   => self::TAX,
				'hide_empty' => false,
			)
		);
		return is_wp_error( $terms ) ? array() : $terms;
	}

	public function field( $fields, $post ) {
		unset( $fields[ self::TAX ] );
		$terms = $this->terms();
		if ( ! $terms ) {
			$fields['tf_media_cats'] = array(
				'label' => __( 'Categories', 'terra-firma' ),
				'input' => 'html',
				'html'  => '<a href="' . esc_url( admin_url( 'edit-tags.php?taxonomy=' . self::TAX . '&post_type=attachment' ) ) . '">' . esc_html__( 'Create categories', 'terra-firma' ) . '</a>',
			);
			return $fields;
		}
		$current = wp_get_object_terms( $post->ID, self::TAX, array( 'fields' => 'ids' ) );
		$current = is_wp_error( $current ) ? array() : $current;
		$html    = '<input type="hidden" name="attachments[' . (int) $post->ID . '][tf_media_cats][]" value="0" />';
		$html   .= '<div style="max-height:140px;overflow:auto">';
		foreach ( $terms as $t ) {
			$html .= '<label style="display:block"><input type="checkbox" name="attachments[' . (int) $post->ID . '][tf_media_cats][]" value="' . (int) $t->term_id . '" ' . checked( in_array( $t->term_id, $current, true ), true, false ) . ' /> ' . esc_html( $t->name ) . '</label>';
		}
		$html .= '</div>';
		$fields['tf_media_cats'] = array(
			'label' => __( 'Categories', 'terra-firma' ),
			'input' => 'html',
			'html'  => $html,
		);
		return $fields;
	}

	public function save( $post, $attachment ) {
		if ( isset( $attachment['tf_media_cats'] ) && current_user_can( 'edit_post', $post['ID'] ) ) {
			$ids = array_values( array_filter( array_map( 'intval', (array) $attachment['tf_media_cats'] ) ) );
			wp_set_object_terms( (int) $post['ID'], $ids, self::TAX );
		}
		return $post;
	}

	public function ajax_filter( $args ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- core verified this ajax request.
		$q = isset( $_REQUEST['query'] ) && is_array( $_REQUEST['query'] ) ? wp_unslash( $_REQUEST['query'] ) : array();
		if ( ! empty( $q[ self::TAX ] ) ) {
			$val = sanitize_key( $q[ self::TAX ] );
			$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
				'_none' === $val
					? array( 'taxonomy' => self::TAX, 'operator' => 'NOT EXISTS' )
					: array( 'taxonomy' => self::TAX, 'field' => 'slug', 'terms' => $val ),
			);
		}
		return $args;
	}

	public function list_filter( $post_type ) {
		if ( 'attachment' !== $post_type ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$sel = isset( $_GET[ self::TAX ] ) ? sanitize_key( wp_unslash( $_GET[ self::TAX ] ) ) : '';
		wp_dropdown_categories(
			array(
				'show_option_all' => __( 'All categories', 'terra-firma' ),
				'taxonomy'        => self::TAX,
				'name'            => self::TAX,
				'value_field'     => 'slug',
				'selected'        => $sel,
				'hierarchical'    => true,
				'hide_empty'      => false,
			)
		);
	}

	public function grid_filter() {
		$terms = array();
		foreach ( $this->terms() as $t ) {
			$terms[] = array( 'slug' => $t->slug, 'name' => $t->name );
		}
		if ( ! $terms ) {
			return;
		}
		$data = array(
			'tax'   => self::TAX,
			'terms' => $terms,
			'all'   => __( 'All categories', 'terra-firma' ),
			'none'  => __( 'Uncategorized', 'terra-firma' ),
		);
		wp_add_inline_script(
			'media-views',
			'(function(d){ if(!window.wp||!wp.media||!wp.media.view||!wp.media.view.AttachmentFilters){return;}
			var F = wp.media.view.AttachmentFilters.extend({ id:"tf-media-cat-filter", className:"attachment-filters",
				createFilters:function(){ var f={}; f.all={text:d.all,props:{}, priority:10}; f.all.props[d.tax]="";
					f.none={text:d.none,props:{},priority:20}; f.none.props[d.tax]="_none";
					d.terms.forEach(function(t,i){ var p={}; p[d.tax]=t.slug; f["t"+i]={text:t.name,props:p,priority:30+i}; });
					this.filters=f; } });
			var B = wp.media.view.AttachmentsBrowser;
			wp.media.view.AttachmentsBrowser = B.extend({ createToolbar:function(){ B.prototype.createToolbar.apply(this,arguments);
				this.toolbar.set("tfMediaCat", new F({controller:this.controller, model:this.collection.props, priority:-75}).render()); } });
			})(' . wp_json_encode( $data ) . ');',
			'after'
		);
	}
}

return new TF_Mod_Media_Categories();

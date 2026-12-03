<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Custom_Content_Types extends TF_Module {

	public $id       = 'custom_content_types';
	public $category = 'content';
	public $wide     = true;

	private static $reserved = array(
		'post', 'page', 'attachment', 'revision', 'nav_menu_item', 'custom_css', 'customize_changeset', 'oembed_cache',
		'user_request', 'wp_block', 'wp_template', 'wp_template_part', 'wp_global_styles', 'wp_navigation', 'wp_font_family',
		'wp_font_face', 'action', 'author', 'order', 'theme', 'category', 'post_tag', 'nav_menu', 'link_category',
		'post_format', 'wp_theme', 'wp_template_part_area', 'type', 'name', 'year', 'day', 'month', 'feed', 'page_id',
		'term', 'taxonomy', 'tag', 'search', 's', 'p', 'm', 'w', 'tf_snippet',
	);

	public function title() {
		return __( 'Custom Post Types & Taxonomies', 'terra-firma' );
	}

	public function description() {
		return __( 'Create your own content types (Events, Team Members, Projects…) and taxonomies (Genres, Locations…) without code. “Key” is the internal name: lowercase letters, numbers and underscores, 20 characters max, and don’t change it once you have content. Supports: comma list from title, editor, thumbnail, excerpt, author, revisions, page-attributes, custom-fields, comments.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array(
				'key'     => 'post_types',
				'type'    => 'repeater',
				'label'   => __( 'Post types', 'terra-firma' ),
				'default' => array(),
				'fields'  => array(
					array( 'key' => 'key', 'type' => 'key', 'label' => __( 'Key', 'terra-firma' ), 'placeholder' => 'event' ),
					array( 'key' => 'singular', 'type' => 'text', 'label' => __( 'Singular', 'terra-firma' ), 'placeholder' => 'Event' ),
					array( 'key' => 'plural', 'type' => 'text', 'label' => __( 'Plural', 'terra-firma' ), 'placeholder' => 'Events' ),
					array( 'key' => 'slug', 'type' => 'slug', 'label' => __( 'URL slug', 'terra-firma' ), 'placeholder' => 'events' ),
					array( 'key' => 'icon', 'type' => 'text', 'label' => __( 'Dashicon', 'terra-firma' ), 'placeholder' => 'dashicons-calendar' ),
					array( 'key' => 'supports', 'type' => 'text', 'label' => __( 'Supports', 'terra-firma' ), 'placeholder' => 'title, editor, thumbnail' ),
					array( 'key' => 'public', 'type' => 'checkbox', 'label' => __( 'Public', 'terra-firma' ), 'default' => true ),
					array( 'key' => 'archive', 'type' => 'checkbox', 'label' => __( 'Archive', 'terra-firma' ), 'default' => true ),
					array( 'key' => 'hierarchical', 'type' => 'checkbox', 'label' => __( 'Parent/child', 'terra-firma' ), 'default' => false ),
					array( 'key' => 'rest', 'type' => 'checkbox', 'label' => __( 'Block editor', 'terra-firma' ), 'default' => true ),
				),
			),
			array(
				'key'     => 'taxonomies',
				'type'    => 'repeater',
				'label'   => __( 'Taxonomies', 'terra-firma' ),
				'default' => array(),
				'fields'  => array(
					array( 'key' => 'key', 'type' => 'key', 'label' => __( 'Key', 'terra-firma' ), 'placeholder' => 'genre' ),
					array( 'key' => 'singular', 'type' => 'text', 'label' => __( 'Singular', 'terra-firma' ), 'placeholder' => 'Genre' ),
					array( 'key' => 'plural', 'type' => 'text', 'label' => __( 'Plural', 'terra-firma' ), 'placeholder' => 'Genres' ),
					array( 'key' => 'slug', 'type' => 'slug', 'label' => __( 'URL slug', 'terra-firma' ), 'placeholder' => 'genre' ),
					array( 'key' => 'objects', 'type' => 'text', 'label' => __( 'For post types', 'terra-firma' ), 'placeholder' => 'post, event' ),
					array( 'key' => 'public', 'type' => 'checkbox', 'label' => __( 'Public', 'terra-firma' ), 'default' => true ),
					array( 'key' => 'hierarchical', 'type' => 'checkbox', 'label' => __( 'Categories-style', 'terra-firma' ), 'default' => true ),
					array( 'key' => 'column', 'type' => 'checkbox', 'label' => __( 'Admin column', 'terra-firma' ), 'default' => true ),
				),
			),
		);
	}

	public function card_extra() {
		foreach ( (array) $this->get( 'post_types', array() ) as $pt ) {
			$problem = $this->invalid_key( $pt['key'] ?? '' );
			if ( $problem ) {
				echo '<p class="description tf-warn">' . esc_html( $problem ) . '</p>';
			}
		}
	}

	private function invalid_key( $key ) {
		if ( '' === $key ) {
			return '';
		}
		if ( strlen( $key ) > 20 ) {
			/* translators: %s: key */
			return sprintf( __( '“%s” is longer than 20 characters and was skipped.', 'terra-firma' ), $key );
		}
		if ( in_array( $key, self::$reserved, true ) ) {
			/* translators: %s: key */
			return sprintf( __( '“%s” is reserved by WordPress and was skipped.', 'terra-firma' ), $key );
		}
		return '';
	}

	public function init() {
		add_action( 'init', array( $this, 'register' ), 5 );
	}

	private static function csv( $s ) {
		return array_values( array_filter( array_map( 'trim', explode( ',', (string) $s ) ) ) );
	}

	public function register() {
		$allowed_supports = array( 'title', 'editor', 'thumbnail', 'excerpt', 'author', 'revisions', 'page-attributes', 'custom-fields', 'comments', 'trackbacks' );

		foreach ( (array) $this->get( 'post_types', array() ) as $pt ) {
			$key = $pt['key'] ?? '';
			if ( '' === $key || $this->invalid_key( $key ) || post_type_exists( $key ) ) {
				continue;
			}
			$singular = '' !== $pt['singular'] ? $pt['singular'] : ucfirst( $key );
			$plural   = '' !== $pt['plural'] ? $pt['plural'] : $singular . 's';
			$supports = array_values( array_intersect( self::csv( $pt['supports'] ), $allowed_supports ) );
			if ( ! $supports ) {
				$supports = array( 'title', 'editor', 'thumbnail', 'excerpt', 'revisions' );
			}
			if ( ! empty( $pt['hierarchical'] ) && ! in_array( 'page-attributes', $supports, true ) ) {
				$supports[] = 'page-attributes';
			}
			$icon = (string) $pt['icon'];
			register_post_type(
				$key,
				array(
					'labels'       => $this->pt_labels( $singular, $plural ),
					'public'       => ! empty( $pt['public'] ),
					'show_ui'      => true,
					'show_in_menu' => true,
					'has_archive'  => ! empty( $pt['public'] ) && ! empty( $pt['archive'] ),
					'hierarchical' => ! empty( $pt['hierarchical'] ),
					'show_in_rest' => ! empty( $pt['rest'] ),
					'supports'     => $supports,
					'menu_icon'    => 0 === strpos( $icon, 'dashicons-' ) ? $icon : 'dashicons-admin-post',
					'rewrite'      => array( 'slug' => '' !== $pt['slug'] ? $pt['slug'] : $key, 'with_front' => false ),
					'menu_position' => 25,
				)
			);
		}

		foreach ( (array) $this->get( 'taxonomies', array() ) as $tx ) {
			$key = $tx['key'] ?? '';
			if ( '' === $key || $this->invalid_key( $key ) || taxonomy_exists( $key ) ) {
				continue;
			}
			$singular = '' !== $tx['singular'] ? $tx['singular'] : ucfirst( $key );
			$plural   = '' !== $tx['plural'] ? $tx['plural'] : $singular . 's';
			$objects  = array_map( 'sanitize_key', self::csv( $tx['objects'] ) );
			register_taxonomy(
				$key,
				$objects ? $objects : array( 'post' ),
				array(
					'labels'            => $this->tax_labels( $singular, $plural ),
					'public'            => ! empty( $tx['public'] ),
					'show_ui'           => true,
					'show_in_rest'      => true,
					'hierarchical'      => ! empty( $tx['hierarchical'] ),
					'show_admin_column' => ! empty( $tx['column'] ),
					'rewrite'           => array( 'slug' => '' !== $tx['slug'] ? $tx['slug'] : $key, 'with_front' => false, 'hierarchical' => ! empty( $tx['hierarchical'] ) ),
				)
			);
		}
	}

	private function pt_labels( $s, $p ) {
		/* translators: Labels for user-defined content. %s is the user's own singular/plural name. */
		return array(
			'name'               => $p,
			'singular_name'      => $s,
			'menu_name'          => $p,
			'all_items'          => sprintf( __( 'All %s', 'terra-firma' ), $p ),
			'add_new'            => __( 'Add New', 'terra-firma' ),
			'add_new_item'       => sprintf( __( 'Add New %s', 'terra-firma' ), $s ),
			'edit_item'          => sprintf( __( 'Edit %s', 'terra-firma' ), $s ),
			'new_item'           => sprintf( __( 'New %s', 'terra-firma' ), $s ),
			'view_item'          => sprintf( __( 'View %s', 'terra-firma' ), $s ),
			'view_items'         => sprintf( __( 'View %s', 'terra-firma' ), $p ),
			'search_items'       => sprintf( __( 'Search %s', 'terra-firma' ), $p ),
			'not_found'          => sprintf( __( 'No %s found.', 'terra-firma' ), $p ),
			'not_found_in_trash' => sprintf( __( 'No %s found in Trash.', 'terra-firma' ), $p ),
			'parent_item_colon'  => sprintf( __( 'Parent %s:', 'terra-firma' ), $s ),
			'archives'           => sprintf( __( '%s Archives', 'terra-firma' ), $s ),
			'item_published'     => sprintf( __( '%s published.', 'terra-firma' ), $s ),
			'item_updated'       => sprintf( __( '%s updated.', 'terra-firma' ), $s ),
		);
	}

	private function tax_labels( $s, $p ) {
		return array(
			'name'          => $p,
			'singular_name' => $s,
			'menu_name'     => $p,
			'all_items'     => sprintf( __( 'All %s', 'terra-firma' ), $p ),
			'edit_item'     => sprintf( __( 'Edit %s', 'terra-firma' ), $s ),
			'view_item'     => sprintf( __( 'View %s', 'terra-firma' ), $s ),
			'update_item'   => sprintf( __( 'Update %s', 'terra-firma' ), $s ),
			'add_new_item'  => sprintf( __( 'Add New %s', 'terra-firma' ), $s ),
			'new_item_name' => sprintf( __( 'New %s Name', 'terra-firma' ), $s ),
			'search_items'  => sprintf( __( 'Search %s', 'terra-firma' ), $p ),
			'not_found'     => sprintf( __( 'No %s found.', 'terra-firma' ), $p ),
			'parent_item'   => sprintf( __( 'Parent %s', 'terra-firma' ), $s ),
			'back_to_items' => sprintf( __( '← Back to %s', 'terra-firma' ), $p ),
		);
	}
}

return new TF_Mod_Custom_Content_Types();

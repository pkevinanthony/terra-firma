<?php
/**
 * Tools for the native MCP server: WordPress itself (content, media,
 * comments, users, settings, plugins, themes, menus, any REST route, any
 * registered Ability) and Terra Firma (modules, security, backups,
 * performance, history).
 *
 * Each tool: title, description, group, schema, mode (read|write|destructive),
 * cap (capability needed) and run (callable).
 */

defined( 'ABSPATH' ) || exit;

class TF_MCP_Tools {

	/** @var array|null */
	private static $tools = null;

	public static function groups() {
		return array(
			'perf'      => __( 'Performance: speed tests, suggestions, tweaks with approval, measured impact', 'terra-firma' ),
			'seo'       => __( 'SEO: page scores, live scoring, improvements with approval', 'terra-firma' ),
			'content'   => __( 'Posts, pages & custom content', 'terra-firma' ),
			'media'     => __( 'Media library', 'terra-firma' ),
			'comments'  => __( 'Comments', 'terra-firma' ),
			'users'     => __( 'Users', 'terra-firma' ),
			'site'      => __( 'Site settings, menus & health', 'terra-firma' ),
			'plugins'   => __( 'Plugins & themes', 'terra-firma' ),
			'rest'      => __( 'Any REST API route & Abilities (WooCommerce, forms, page builders…)', 'terra-firma' ),
			'tf'        => __( 'Terra Firma modules & history', 'terra-firma' ),
			'security'  => __( 'Security (firewall & scanner)', 'terra-firma' ),
			'backups'   => __( 'Backups', 'terra-firma' ),
		);
	}

	/** Tools this key may see. */
	public static function available( $key ) {
		$scope   = $key['scope'] ?? 'read';
		$groups  = (array) TF_Settings::get_value( 'mcp_server', 'groups', array_keys( self::groups() ) );
		$destroy = (bool) TF_Settings::get_value( 'mcp_server', 'destructive', false );
		$out     = array();
		foreach ( self::all() as $name => $t ) {
			if ( ! in_array( $t['group'], $groups, true ) ) {
				continue;
			}
			if ( 'read' === $scope && 'read' !== $t['mode'] ) {
				continue;
			}
			if ( 'destructive' === $t['mode'] && ( 'full' !== $scope || ! $destroy ) ) {
				continue;
			}
			if ( ! empty( $t['needs'] ) && ! call_user_func( $t['needs'] ) ) {
				continue;
			}
			if ( ! current_user_can( $t['cap'] ) ) {
				continue;
			}
			$out[ $name ] = $t;
		}
		return $out;
	}

	public static function get( $name, $key ) {
		$a = self::available( $key );
		return $a[ $name ] ?? null;
	}

	public static function listing( $key ) {
		$out = array();
		foreach ( self::available( $key ) as $name => $t ) {
			$out[] = array(
				'name'        => $name,
				'title'       => $t['title'],
				'description' => $t['description'],
				'inputSchema' => self::schema( 'read' === $t['mode'] ? $t['schema'] : $t['schema'] + array( 'approval_id' => array( 'type' => 'string', 'description' => 'Only when a previous call said the site owner must approve: the request id they approved.' ) ) ),
				'annotations' => array(
					'title'           => $t['title'],
					'readOnlyHint'    => 'read' === $t['mode'],
					'destructiveHint' => 'destructive' === $t['mode'],
					'idempotentHint'  => 'read' === $t['mode'],
					'openWorldHint'   => ! empty( $t['open'] ),
				),
			);
		}
		return $out;
	}

	private static function schema( $props, $required = null ) {
		$req = array();
		foreach ( $props as $k => $p ) {
			if ( ! empty( $p['required'] ) ) {
				$req[] = $k;
			}
			unset( $props[ $k ]['required'] );
		}
		$s = array( 'type' => 'object', 'properties' => $props ? $props : new stdClass() );
		if ( $req ) {
			$s['required'] = $req;
		}
		return $s;
	}

	private static function t( $title, $description, $group, $mode, $cap, $schema, $run, $extra = array() ) {
		return array_merge( compact( 'title', 'description', 'group', 'mode', 'cap', 'schema', 'run' ), $extra );
	}

	/* ------------------------------------------------------------------ */
	/* Helpers                                                             */
	/* ------------------------------------------------------------------ */

	private static function int( $a, $k, $d, $min = 1, $max = 100 ) {
		return max( $min, min( $max, (int) ( $a[ $k ] ?? $d ) ) );
	}

	private static function post_out( $p, $full = false ) {
		$o = array(
			'id'       => $p->ID,
			'type'     => $p->post_type,
			'status'   => $p->post_status,
			'title'    => get_the_title( $p ),
			'slug'     => $p->post_name,
			'date'     => $p->post_date,
			'modified' => $p->post_modified,
			'author'   => (int) $p->post_author,
			'link'     => get_permalink( $p ),
			'parent'   => (int) $p->post_parent,
		);
		if ( $full ) {
			$o['content']        = $p->post_content;
			$o['excerpt']        = $p->post_excerpt;
			$o['featured_media'] = (int) get_post_thumbnail_id( $p );
			$o['template']       = get_page_template_slug( $p );
			$o['edit_link']      = get_edit_post_link( $p->ID, 'raw' );
			$o['terms']          = array();
			foreach ( get_object_taxonomies( $p->post_type ) as $tax ) {
				$terms = get_the_terms( $p, $tax );
				if ( is_array( $terms ) ) {
					$o['terms'][ $tax ] = wp_list_pluck( $terms, 'name', 'term_id' );
				}
			}
			$meta = array();
			foreach ( get_post_meta( $p->ID ) as $k => $v ) {
				if ( ! is_protected_meta( $k, 'post' ) || 0 === strpos( $k, '_tf_seo_' ) ) {
					$meta[ $k ] = maybe_unserialize( $v[0] );
				}
			}
			$o['meta'] = $meta;
		} else {
			$o['excerpt'] = wp_trim_words( $p->post_excerpt ? $p->post_excerpt : wp_strip_all_tags( strip_shortcodes( $p->post_content ) ), 30 );
		}
		return $o;
	}

	private static function check_type_cap( $type, $what, $post_id = 0 ) {
		$pto = get_post_type_object( $type );
		if ( ! $pto ) {
			return new WP_Error( 'tf_mcp', 'Unknown post type: ' . $type );
		}
		$cap = 'publish' === $what ? $pto->cap->publish_posts : ( $post_id ? 'edit_post' : $pto->cap->edit_posts );
		if ( ! ( $post_id ? current_user_can( $cap, $post_id ) : current_user_can( $cap ) ) ) {
			return new WP_Error( 'tf_mcp', 'Your account can’t do that with ' . $pto->labels->name . '.' );
		}
		return true;
	}

	private static function post_fields( $a, $type ) {
		$d = array();
		foreach ( array( 'title' => 'post_title', 'content' => 'post_content', 'excerpt' => 'post_excerpt', 'slug' => 'post_name', 'status' => 'post_status', 'date' => 'post_date', 'parent' => 'post_parent', 'menu_order' => 'menu_order', 'author' => 'post_author', 'password' => 'post_password' ) as $in => $wp ) {
			if ( array_key_exists( $in, $a ) ) {
				$d[ $wp ] = $a[ $in ];
			}
		}
		if ( isset( $d['post_status'] ) && ! in_array( $d['post_status'], array( 'draft', 'publish', 'pending', 'private', 'future' ), true ) ) {
			$d['post_status'] = 'draft';
		}
		if ( isset( $d['post_content'] ) && ! current_user_can( 'unfiltered_html' ) ) {
			$d['post_content'] = wp_kses_post( $d['post_content'] );
		}
		return $d;
	}

	private static function apply_extras( $id, $a ) {
		if ( isset( $a['categories'] ) ) {
			wp_set_post_terms( $id, self::term_ids( (array) $a['categories'], 'category' ), 'category' );
		}
		if ( isset( $a['tags'] ) ) {
			wp_set_post_terms( $id, array_map( 'strval', (array) $a['tags'] ), 'post_tag' );
		}
		if ( isset( $a['terms'] ) && is_array( $a['terms'] ) ) {
			foreach ( $a['terms'] as $tax => $list ) {
				if ( taxonomy_exists( $tax ) ) {
					wp_set_post_terms( $id, is_taxonomy_hierarchical( $tax ) ? self::term_ids( (array) $list, $tax ) : (array) $list, $tax );
				}
			}
		}
		if ( isset( $a['featured_media'] ) ) {
			(int) $a['featured_media'] ? set_post_thumbnail( $id, (int) $a['featured_media'] ) : delete_post_thumbnail( $id );
		}
		if ( isset( $a['meta'] ) && is_array( $a['meta'] ) ) {
			foreach ( $a['meta'] as $k => $v ) {
				$k = (string) $k;
				if ( is_protected_meta( $k, 'post' ) && 0 !== strpos( $k, '_tf_seo_' ) ) {
					continue;
				}
				update_post_meta( $id, $k, $v );
			}
		}
		if ( isset( $a['template'] ) ) {
			update_post_meta( $id, '_wp_page_template', sanitize_text_field( $a['template'] ) );
		}
	}

	/** Names or IDs → term IDs, creating missing names. */
	private static function term_ids( $list, $tax ) {
		$ids = array();
		foreach ( $list as $t ) {
			if ( is_numeric( $t ) ) {
				$ids[] = (int) $t;
				continue;
			}
			$term = get_term_by( 'name', (string) $t, $tax );
			if ( ! $term && current_user_can( get_taxonomy( $tax )->cap->manage_terms ) ) {
				$new  = wp_insert_term( (string) $t, $tax );
				$term = is_wp_error( $new ) ? null : get_term( $new['term_id'], $tax );
			}
			if ( $term ) {
				$ids[] = (int) $term->term_id;
			}
		}
		return $ids;
	}

	private static function admin_includes() {
		foreach ( array( 'plugin.php', 'file.php', 'misc.php', 'theme.php', 'update.php', 'class-wp-upgrader.php', 'media.php', 'image.php', 'plugin-install.php', 'theme-install.php', 'user.php' ) as $f ) {
			if ( is_file( ABSPATH . 'wp-admin/includes/' . $f ) ) {
				require_once ABSPATH . 'wp-admin/includes/' . $f;
			}
		}
	}

	/** Settings tools may read and change. Secrets and core internals are left out. */
	public static function setting_names() {
		return apply_filters(
			'terra_firma_mcp_settings',
			array( 'blogname', 'blogdescription', 'admin_email', 'timezone_string', 'gmt_offset', 'date_format', 'time_format', 'start_of_week', 'WPLANG', 'posts_per_page', 'posts_per_rss', 'rss_use_excerpt', 'show_on_front', 'page_on_front', 'page_for_posts', 'blog_public', 'default_comment_status', 'default_ping_status', 'comment_moderation', 'comment_registration', 'close_comments_for_old_posts', 'close_comments_days_old', 'thread_comments', 'page_comments', 'comments_per_page', 'require_name_email', 'comment_previously_approved', 'permalink_structure', 'category_base', 'tag_base', 'users_can_register', 'default_role', 'thumbnail_size_w', 'thumbnail_size_h', 'medium_size_w', 'medium_size_h', 'large_size_w', 'large_size_h', 'uploads_use_yearmonth_folders', 'default_category', 'site_icon' )
		);
	}

	/* ------------------------------------------------------------------ */
	/* The catalogue                                                       */
	/* ------------------------------------------------------------------ */

	public static function all() {
		if ( null !== self::$tools ) {
			return self::$tools;
		}
		$S    = array( 'type' => 'string' );
		$I    = array( 'type' => 'integer' );
		$B    = array( 'type' => 'boolean' );
		$OBJ  = array( 'type' => 'object' );
		$ARR  = array( 'type' => 'array', 'items' => array( 'type' => 'string' ) );
		$T    = array();

		/* ---------- Content ---------- */

		$T['wp_search'] = self::t( 'Search the site', 'Full-text search across posts, pages and other public content types. Returns IDs, titles, types and links.', 'content', 'read', 'edit_posts',
			array( 'query' => $S + array( 'required' => true ), 'post_type' => $S + array( 'description' => 'Limit to one type, e.g. page.' ), 'per_page' => $I ),
			function ( $a ) {
				$q = new WP_Query( array( 's' => (string) $a['query'], 'post_type' => $a['post_type'] ?? 'any', 'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ), 'posts_per_page' => self::int( $a, 'per_page', 20 ), 'no_found_rows' => false ) );
				return array( 'total' => (int) $q->found_posts, 'items' => array_map( array( __CLASS__, 'post_out' ), $q->posts ) );
			}
		);

		$T['wp_list_posts'] = self::t( 'List posts or pages', 'Lists items of any post type with filters. Use post_type=page for pages or any custom type (e.g. product).', 'content', 'read', 'edit_posts',
			array(
				'post_type' => $S + array( 'default' => 'post' ),
				'status'    => $S + array( 'description' => 'publish, draft, pending, private, future, trash or any', 'default' => 'any' ),
				'search'    => $S,
				'author'    => $I,
				'category'  => $S + array( 'description' => 'Category slug' ),
				'orderby'   => $S + array( 'enum' => array( 'date', 'modified', 'title', 'menu_order', 'ID' ), 'default' => 'date' ),
				'order'     => $S + array( 'enum' => array( 'ASC', 'DESC' ), 'default' => 'DESC' ),
				'per_page'  => $I + array( 'default' => 20, 'maximum' => 100 ),
				'page'      => $I + array( 'default' => 1 ),
			),
			function ( $a ) {
				$args = array(
					'post_type'      => sanitize_key( $a['post_type'] ?? 'post' ),
					'post_status'    => 'any' === ( $a['status'] ?? 'any' ) ? array( 'publish', 'draft', 'pending', 'private', 'future' ) : sanitize_key( $a['status'] ),
					'posts_per_page' => self::int( $a, 'per_page', 20 ),
					'paged'          => self::int( $a, 'page', 1, 1, 100000 ),
					'orderby'        => sanitize_key( $a['orderby'] ?? 'date' ),
					'order'          => 'ASC' === ( $a['order'] ?? '' ) ? 'ASC' : 'DESC',
				);
				if ( ! empty( $a['search'] ) ) {
					$args['s'] = (string) $a['search'];
				}
				if ( ! empty( $a['author'] ) ) {
					$args['author'] = (int) $a['author'];
				}
				if ( ! empty( $a['category'] ) ) {
					$args['category_name'] = sanitize_title( $a['category'] );
				}
				$q = new WP_Query( $args );
				return array( 'total' => (int) $q->found_posts, 'pages' => (int) $q->max_num_pages, 'items' => array_map( array( __CLASS__, 'post_out' ), $q->posts ) );
			}
		);

		$T['wp_get_post'] = self::t( 'Get a post or page', 'Full details of one item: content (HTML/blocks), excerpt, terms, featured image, template, custom fields and SEO fields.', 'content', 'read', 'edit_posts',
			array( 'id' => $I + array( 'required' => true ) ),
			function ( $a ) {
				$p = get_post( (int) $a['id'] );
				if ( ! $p || ! current_user_can( 'read_post', $p->ID ) ) {
					return new WP_Error( 'tf_mcp', 'Not found.' );
				}
				return self::post_out( $p, true );
			}
		);

		$post_props = array(
			'title'          => $S,
			'content'        => $S + array( 'description' => 'HTML or block markup (<!-- wp:paragraph -->…).' ),
			'excerpt'        => $S,
			'status'         => $S + array( 'enum' => array( 'draft', 'publish', 'pending', 'private', 'future' ) ),
			'slug'           => $S,
			'date'           => $S + array( 'description' => 'Y-m-d H:i:s (site time). Future date + status future schedules it.' ),
			'parent'         => $I,
			'menu_order'     => $I,
			'author'         => $I,
			'categories'     => array( 'type' => 'array', 'items' => array( 'type' => array( 'string', 'integer' ) ), 'description' => 'Names or IDs; missing names are created.' ),
			'tags'           => $ARR,
			'terms'          => $OBJ + array( 'description' => 'taxonomy => list of names/IDs, for custom taxonomies.' ),
			'featured_media' => $I + array( 'description' => 'Attachment ID; 0 removes it.' ),
			'meta'           => $OBJ + array( 'description' => 'Custom fields (non-protected keys, plus _tf_seo_* SEO fields).' ),
			'template'       => $S,
		);

		$T['wp_create_post'] = self::t( 'Create a post or page', 'Creates any post type. Defaults to a draft — only publish when the user asked.', 'content', 'write', 'edit_posts',
			array_merge( array( 'post_type' => $S + array( 'default' => 'post' ) ), $post_props, array( 'title' => $S + array( 'required' => true ) ) ),
			function ( $a ) {
				$type = sanitize_key( $a['post_type'] ?? 'post' );
				$ok   = self::check_type_cap( $type, ( $a['status'] ?? 'draft' ) === 'publish' ? 'publish' : 'edit' );
				if ( is_wp_error( $ok ) ) {
					return $ok;
				}
				$d              = self::post_fields( $a, $type );
				$d['post_type'] = $type;
				$d['post_status'] = $d['post_status'] ?? 'draft';
				$id = wp_insert_post( wp_slash( $d ), true );
				if ( is_wp_error( $id ) ) {
					return $id;
				}
				self::apply_extras( $id, $a );
				return self::post_out( get_post( $id ) ) + array( 'edit_link' => get_edit_post_link( $id, 'raw' ) );
			}
		);

		$T['wp_update_post'] = self::t( 'Update a post or page', 'Changes only the fields you send. Revisions keep the old version.', 'content', 'write', 'edit_posts',
			array_merge( array( 'id' => $I + array( 'required' => true ) ), $post_props ),
			function ( $a ) {
				$p = get_post( (int) $a['id'] );
				if ( ! $p ) {
					return new WP_Error( 'tf_mcp', 'Not found.' );
				}
				$ok = self::check_type_cap( $p->post_type, 'edit', $p->ID );
				if ( ! is_wp_error( $ok ) && 'publish' === ( $a['status'] ?? '' ) && 'publish' !== $p->post_status ) {
					$ok = self::check_type_cap( $p->post_type, 'publish' );
				}
				if ( is_wp_error( $ok ) ) {
					return $ok;
				}
				$d       = self::post_fields( $a, $p->post_type );
				$d['ID'] = $p->ID;
				$r       = wp_update_post( wp_slash( $d ), true );
				if ( is_wp_error( $r ) ) {
					return $r;
				}
				self::apply_extras( $p->ID, $a );
				return self::post_out( get_post( $p->ID ) );
			}
		);

		$T['wp_trash_post'] = self::t( 'Move to trash', 'Moves a post, page or other item to the trash (it can be restored for 30 days).', 'content', 'write', 'delete_posts',
			array( 'id' => $I + array( 'required' => true ) ),
			function ( $a ) {
				if ( ! current_user_can( 'delete_post', (int) $a['id'] ) ) {
					return new WP_Error( 'tf_mcp', 'Not allowed.' );
				}
				$r = wp_trash_post( (int) $a['id'] );
				return $r ? array( 'trashed' => (int) $a['id'] ) : new WP_Error( 'tf_mcp', 'Could not trash it.' );
			}
		);

		$T['wp_delete_post'] = self::t( 'Delete permanently', 'Permanently deletes an item, skipping the trash. Cannot be undone.', 'content', 'destructive', 'delete_posts',
			array( 'id' => $I + array( 'required' => true ) ),
			function ( $a ) {
				if ( ! current_user_can( 'delete_post', (int) $a['id'] ) ) {
					return new WP_Error( 'tf_mcp', 'Not allowed.' );
				}
				return wp_delete_post( (int) $a['id'], true ) ? array( 'deleted' => (int) $a['id'] ) : new WP_Error( 'tf_mcp', 'Could not delete it.' );
			}
		);

		$T['wp_list_types'] = self::t( 'List content types and taxonomies', 'Post types and taxonomies registered on this site, with labels.', 'content', 'read', 'edit_posts', array(),
			function () {
				$types = array();
				foreach ( get_post_types( array( 'show_ui' => true ), 'objects' ) as $pt ) {
					$types[] = array( 'name' => $pt->name, 'label' => $pt->labels->name, 'hierarchical' => $pt->hierarchical, 'taxonomies' => get_object_taxonomies( $pt->name ), 'rest_base' => $pt->rest_base ? $pt->rest_base : $pt->name, 'count' => (int) ( wp_count_posts( $pt->name )->publish ?? 0 ) );
				}
				$tax = array();
				foreach ( get_taxonomies( array( 'show_ui' => true ), 'objects' ) as $t ) {
					$tax[] = array( 'name' => $t->name, 'label' => $t->labels->name, 'hierarchical' => $t->hierarchical, 'types' => $t->object_type );
				}
				return array( 'post_types' => $types, 'taxonomies' => $tax );
			}
		);

		$T['wp_list_terms'] = self::t( 'List categories, tags or terms', 'Terms of a taxonomy (category, post_tag, product_cat…).', 'content', 'read', 'edit_posts',
			array( 'taxonomy' => $S + array( 'default' => 'category' ), 'search' => $S, 'per_page' => $I ),
			function ( $a ) {
				$terms = get_terms( array( 'taxonomy' => sanitize_key( $a['taxonomy'] ?? 'category' ), 'hide_empty' => false, 'search' => (string) ( $a['search'] ?? '' ), 'number' => self::int( $a, 'per_page', 100, 1, 500 ) ) );
				if ( is_wp_error( $terms ) ) {
					return $terms;
				}
				return array_map( function ( $t ) { return array( 'id' => $t->term_id, 'name' => $t->name, 'slug' => $t->slug, 'parent' => $t->parent, 'count' => $t->count, 'description' => $t->description ); }, $terms );
			}
		);

		$T['wp_save_term'] = self::t( 'Create or update a term', 'Creates a category/tag/term, or updates it when id is given.', 'content', 'write', 'manage_categories',
			array( 'taxonomy' => $S + array( 'required' => true ), 'id' => $I, 'name' => $S, 'slug' => $S, 'parent' => $I, 'description' => $S ),
			function ( $a ) {
				$tax = sanitize_key( $a['taxonomy'] );
				if ( ! taxonomy_exists( $tax ) || ! current_user_can( get_taxonomy( $tax )->cap->manage_terms ) ) {
					return new WP_Error( 'tf_mcp', 'Unknown taxonomy or not allowed.' );
				}
				$args = array_intersect_key( $a, array_flip( array( 'slug', 'parent', 'description' ) ) );
				if ( ! empty( $a['id'] ) ) {
					if ( isset( $a['name'] ) ) {
						$args['name'] = $a['name'];
					}
					$r = wp_update_term( (int) $a['id'], $tax, $args );
				} else {
					$r = wp_insert_term( (string) ( $a['name'] ?? '' ), $tax, $args );
				}
				return is_wp_error( $r ) ? $r : array( 'id' => (int) $r['term_id'] );
			}
		);

		/* ---------- Media ---------- */

		$T['wp_list_media'] = self::t( 'List media', 'Images and files in the media library, with URLs, sizes and alt text.', 'media', 'read', 'upload_files',
			array( 'search' => $S, 'mime_type' => $S + array( 'description' => 'e.g. image, image/png, application/pdf' ), 'per_page' => $I, 'page' => $I, 'missing_alt' => $B + array( 'description' => 'Only images without alt text' ) ),
			function ( $a ) {
				$args = array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'posts_per_page' => self::int( $a, 'per_page', 20 ), 'paged' => self::int( $a, 'page', 1, 1, 100000 ) );
				if ( ! empty( $a['search'] ) ) {
					$args['s'] = (string) $a['search'];
				}
				if ( ! empty( $a['mime_type'] ) ) {
					$args['post_mime_type'] = (string) $a['mime_type'];
				}
				if ( ! empty( $a['missing_alt'] ) ) {
					$args['post_mime_type'] = 'image';
					$args['meta_query']     = array( 'relation' => 'OR', array( 'key' => '_wp_attachment_image_alt', 'compare' => 'NOT EXISTS' ), array( 'key' => '_wp_attachment_image_alt', 'value' => '' ) ); // phpcs:ignore
				}
				$q = new WP_Query( $args );
				return array(
					'total' => (int) $q->found_posts,
					'items' => array_map(
						function ( $p ) {
							$meta = wp_get_attachment_metadata( $p->ID );
							return array( 'id' => $p->ID, 'title' => $p->post_title, 'url' => wp_get_attachment_url( $p->ID ), 'mime' => $p->post_mime_type, 'alt' => get_post_meta( $p->ID, '_wp_attachment_image_alt', true ), 'caption' => $p->post_excerpt, 'width' => $meta['width'] ?? null, 'height' => $meta['height'] ?? null, 'attached_to' => (int) $p->post_parent, 'date' => $p->post_date );
						},
						$q->posts
					),
				);
			}
		);

		$T['wp_upload_media'] = self::t( 'Upload media from a URL', 'Downloads a file from a public URL into the media library (and optionally attaches it to a post).', 'media', 'write', 'upload_files',
			array( 'url' => $S + array( 'required' => true ), 'title' => $S, 'alt' => $S, 'caption' => $S, 'attach_to' => $I, 'set_featured' => $B ),
			function ( $a ) {
				self::admin_includes();
				$url = esc_url_raw( (string) $a['url'] );
				if ( ! wp_http_validate_url( $url ) ) {
					return new WP_Error( 'tf_mcp', 'That URL isn’t allowed.' );
				}
				$tmp = download_url( $url, 60 );
				if ( is_wp_error( $tmp ) ) {
					return $tmp;
				}
				$name = sanitize_file_name( basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) );
				$file = array( 'name' => $name ? $name : 'upload', 'tmp_name' => $tmp );
				$id   = media_handle_sideload( $file, (int) ( $a['attach_to'] ?? 0 ), $a['title'] ?? null );
				if ( is_wp_error( $id ) ) {
					@unlink( $tmp ); // phpcs:ignore
					return $id;
				}
				if ( isset( $a['alt'] ) ) {
					update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( $a['alt'] ) );
				}
				if ( isset( $a['caption'] ) ) {
					wp_update_post( array( 'ID' => $id, 'post_excerpt' => sanitize_text_field( $a['caption'] ) ) );
				}
				if ( ! empty( $a['set_featured'] ) && ! empty( $a['attach_to'] ) ) {
					set_post_thumbnail( (int) $a['attach_to'], $id );
				}
				return array( 'id' => $id, 'url' => wp_get_attachment_url( $id ) );
			},
			array( 'open' => true )
		);

		$T['wp_update_media'] = self::t( 'Update media details', 'Sets title, alt text, caption or description of an attachment.', 'media', 'write', 'upload_files',
			array( 'id' => $I + array( 'required' => true ), 'title' => $S, 'alt' => $S, 'caption' => $S, 'description' => $S ),
			function ( $a ) {
				$id = (int) $a['id'];
				if ( 'attachment' !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
					return new WP_Error( 'tf_mcp', 'Not found or not allowed.' );
				}
				$d = array( 'ID' => $id );
				foreach ( array( 'title' => 'post_title', 'caption' => 'post_excerpt', 'description' => 'post_content' ) as $k => $f ) {
					if ( isset( $a[ $k ] ) ) {
						$d[ $f ] = sanitize_textarea_field( $a[ $k ] );
					}
				}
				wp_update_post( $d );
				if ( isset( $a['alt'] ) ) {
					update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( $a['alt'] ) );
				}
				return array( 'updated' => $id );
			}
		);

		/* ---------- Comments ---------- */

		$T['wp_list_comments'] = self::t( 'List comments', 'Comments by status (hold = waiting for approval, approve, spam, trash, all).', 'comments', 'read', 'moderate_comments',
			array( 'status' => $S + array( 'enum' => array( 'hold', 'approve', 'spam', 'trash', 'all' ), 'default' => 'hold' ), 'post_id' => $I, 'search' => $S, 'per_page' => $I ),
			function ( $a ) {
				$c = get_comments( array( 'status' => $a['status'] ?? 'hold', 'post_id' => (int) ( $a['post_id'] ?? 0 ), 'search' => (string) ( $a['search'] ?? '' ), 'number' => self::int( $a, 'per_page', 30 ) ) );
				return array_map( function ( $c ) { return array( 'id' => (int) $c->comment_ID, 'post_id' => (int) $c->comment_post_ID, 'post_title' => get_the_title( $c->comment_post_ID ), 'author' => $c->comment_author, 'email' => $c->comment_author_email, 'date' => $c->comment_date, 'status' => wp_get_comment_status( $c ), 'content' => $c->comment_content, 'parent' => (int) $c->comment_parent ); }, $c );
			}
		);

		$T['wp_moderate_comment'] = self::t( 'Moderate a comment', 'Approve, unapprove, mark as spam, or trash a comment.', 'comments', 'write', 'moderate_comments',
			array( 'id' => $I + array( 'required' => true ), 'action' => $S + array( 'enum' => array( 'approve', 'unapprove', 'spam', 'trash' ), 'required' => true ) ),
			function ( $a ) {
				$map = array( 'approve' => 'approve', 'unapprove' => 'hold', 'spam' => 'spam', 'trash' => 'trash' );
				$r   = wp_set_comment_status( (int) $a['id'], $map[ $a['action'] ] ?? 'hold' );
				return is_wp_error( $r ) ? $r : array( 'id' => (int) $a['id'], 'status' => $a['action'] );
			}
		);

		$T['wp_reply_comment'] = self::t( 'Reply to a comment', 'Posts an approved reply as the signed-in user.', 'comments', 'write', 'moderate_comments',
			array( 'id' => $I + array( 'required' => true ), 'content' => $S + array( 'required' => true ) ),
			function ( $a ) {
				$parent = get_comment( (int) $a['id'] );
				if ( ! $parent ) {
					return new WP_Error( 'tf_mcp', 'Comment not found.' );
				}
				$u  = wp_get_current_user();
				$id = wp_insert_comment( array( 'comment_post_ID' => $parent->comment_post_ID, 'comment_parent' => $parent->comment_ID, 'comment_content' => wp_kses_post( $a['content'] ), 'user_id' => $u->ID, 'comment_author' => $u->display_name, 'comment_author_email' => $u->user_email, 'comment_approved' => 1 ) );
				return $id ? array( 'id' => $id ) : new WP_Error( 'tf_mcp', 'Could not reply.' );
			}
		);

		/* ---------- Users ---------- */

		$T['wp_list_users'] = self::t( 'List users', 'Users with roles, registration date and post counts.', 'users', 'read', 'list_users',
			array( 'role' => $S, 'search' => $S, 'per_page' => $I, 'page' => $I ),
			function ( $a ) {
				$args = array( 'number' => self::int( $a, 'per_page', 50 ), 'paged' => self::int( $a, 'page', 1, 1, 100000 ), 'count_total' => true );
				if ( ! empty( $a['role'] ) ) {
					$args['role'] = sanitize_key( $a['role'] );
				}
				if ( ! empty( $a['search'] ) ) {
					$args['search'] = '*' . sanitize_text_field( $a['search'] ) . '*';
				}
				$q = new WP_User_Query( $args );
				return array( 'total' => (int) $q->get_total(), 'items' => array_map( function ( $u ) { return array( 'id' => $u->ID, 'login' => $u->user_login, 'name' => $u->display_name, 'email' => $u->user_email, 'roles' => $u->roles, 'registered' => $u->user_registered, 'posts' => (int) count_user_posts( $u->ID ) ); }, $q->get_results() ) );
			}
		);

		$T['wp_create_user'] = self::t( 'Create a user', 'Adds a user and emails them a link to set their password. Administrators can only be created with a full-access key.', 'users', 'write', 'create_users',
			array( 'username' => $S + array( 'required' => true ), 'email' => $S + array( 'required' => true ), 'role' => $S + array( 'default' => 'subscriber' ), 'first_name' => $S, 'last_name' => $S, 'send_email' => $B + array( 'default' => true ) ),
			function ( $a ) {
				$role = sanitize_key( $a['role'] ?? get_option( 'default_role', 'subscriber' ) );
				if ( 'administrator' === $role && 'full' !== ( TF_MCP::current_key()['scope'] ?? '' ) ) {
					return new WP_Error( 'tf_mcp', 'Creating administrators needs a full-access key.' );
				}
				if ( ! get_role( $role ) || ( ! current_user_can( 'promote_users' ) && get_option( 'default_role' ) !== $role ) ) {
					return new WP_Error( 'tf_mcp', 'That role isn’t available.' );
				}
				$id = wp_insert_user( array( 'user_login' => sanitize_user( $a['username'] ), 'user_email' => sanitize_email( $a['email'] ), 'user_pass' => wp_generate_password( 24 ), 'role' => $role, 'first_name' => sanitize_text_field( $a['first_name'] ?? '' ), 'last_name' => sanitize_text_field( $a['last_name'] ?? '' ) ) );
				if ( is_wp_error( $id ) ) {
					return $id;
				}
				if ( ! isset( $a['send_email'] ) || $a['send_email'] ) {
					wp_new_user_notification( $id, null, 'user' );
				}
				return array( 'id' => $id, 'role' => $role );
			}
		);

		$T['wp_update_user'] = self::t( 'Update a user', 'Changes display name, email, first/last name, or role.', 'users', 'write', 'edit_users',
			array( 'id' => $I + array( 'required' => true ), 'display_name' => $S, 'email' => $S, 'first_name' => $S, 'last_name' => $S, 'role' => $S ),
			function ( $a ) {
				$id = (int) $a['id'];
				if ( ! current_user_can( 'edit_user', $id ) ) {
					return new WP_Error( 'tf_mcp', 'Not allowed.' );
				}
				$d = array( 'ID' => $id );
				foreach ( array( 'display_name', 'first_name', 'last_name' ) as $k ) {
					if ( isset( $a[ $k ] ) ) {
						$d[ $k ] = sanitize_text_field( $a[ $k ] );
					}
				}
				if ( isset( $a['email'] ) ) {
					$d['user_email'] = sanitize_email( $a['email'] );
				}
				if ( isset( $a['role'] ) ) {
					$role = sanitize_key( $a['role'] );
					if ( ! current_user_can( 'promote_users' ) || ! get_role( $role ) || ( 'administrator' === $role && 'full' !== ( TF_MCP::current_key()['scope'] ?? '' ) ) || ( get_current_user_id() === $id ) ) {
						return new WP_Error( 'tf_mcp', 'That role change isn’t allowed.' );
					}
					$d['role'] = $role;
				}
				$r = wp_update_user( $d );
				return is_wp_error( $r ) ? $r : array( 'updated' => $id );
			}
		);

		/* ---------- Site ---------- */

		$T['wp_site_info'] = self::t( 'Site overview', 'Name, address, versions, theme, plugin and content counts, language, time zone and what Terra Firma modules are on. Call this first.', 'site', 'read', 'read', array(),
			function () {
				global $wp_version;
				self::admin_includes();
				$counts = array();
				foreach ( get_post_types( array( 'public' => true ) ) as $pt ) {
					$counts[ $pt ] = (int) ( wp_count_posts( $pt )->publish ?? 0 );
				}
				$on = array();
				foreach ( TF_Plugin::instance()->modules() as $id => $m ) {
					if ( TF_Settings::is_enabled( $id ) ) {
						$on[] = $id;
					}
				}
				$u = wp_get_current_user();
				return array(
					'name'        => get_bloginfo( 'name' ),
					'tagline'     => get_bloginfo( 'description' ),
					'url'         => home_url(),
					'admin_url'   => admin_url(),
					'wordpress'   => $wp_version,
					'php'         => PHP_VERSION,
					'server'      => class_exists( 'TF_Cache' ) ? TF_Cache::server() : '',
					'theme'       => wp_get_theme()->get( 'Name' ) . ' ' . wp_get_theme()->get( 'Version' ),
					'plugins'     => count( (array) get_option( 'active_plugins', array() ) ),
					'language'    => get_locale(),
					'timezone'    => wp_timezone_string(),
					'multisite'   => is_multisite(),
					'search_engines_allowed' => (bool) get_option( 'blog_public' ),
					'content'     => $counts,
					'users'       => (int) count_users()['total_users'],
					'pending_comments' => (int) wp_count_comments()->moderated,
					'you'         => array( 'id' => $u->ID, 'login' => $u->user_login, 'roles' => $u->roles ),
					'terra_firma' => array( 'version' => TF_VERSION, 'modules_on' => $on ),
				);
			}
		);

		$T['wp_get_settings'] = self::t( 'Read site settings', 'General, reading, discussion, media and permalink settings.', 'site', 'read', 'manage_options', array(),
			function () {
				$o = array();
				foreach ( self::setting_names() as $n ) {
					$o[ $n ] = get_option( $n );
				}
				return $o;
			}
		);

		$T['wp_update_settings'] = self::t( 'Change site settings', 'Updates allowed settings (see wp_get_settings for names), e.g. blogname, blogdescription, timezone_string, show_on_front, page_on_front, permalink_structure, blog_public.', 'site', 'write', 'manage_options',
			array( 'settings' => $OBJ + array( 'required' => true ) ),
			function ( $a ) {
				$done = array();
				foreach ( (array) $a['settings'] as $k => $v ) {
					if ( ! in_array( $k, self::setting_names(), true ) ) {
						return new WP_Error( 'tf_mcp', 'Not an allowed setting: ' . $k );
					}
					$v = sanitize_option( $k, $v );
					update_option( $k, $v );
					$done[ $k ] = get_option( $k );
				}
				if ( isset( $done['permalink_structure'] ) || isset( $done['category_base'] ) || isset( $done['tag_base'] ) ) {
					flush_rewrite_rules();
				}
				return array( 'updated' => $done );
			}
		);

		$T['wp_list_menus'] = self::t( 'List navigation menus', 'Menus, where they are shown, and their items.', 'site', 'read', 'edit_theme_options', array(),
			function () {
				$locs = get_nav_menu_locations();
				$out  = array();
				foreach ( wp_get_nav_menus() as $m ) {
					$items = wp_get_nav_menu_items( $m->term_id );
					$out[] = array( 'id' => $m->term_id, 'name' => $m->name, 'locations' => array_keys( array_filter( $locs, function ( $id ) use ( $m ) { return (int) $id === (int) $m->term_id; } ) ), 'items' => array_map( function ( $i ) { return array( 'id' => $i->ID, 'title' => $i->title, 'url' => $i->url, 'parent' => (int) $i->menu_item_parent, 'object' => $i->object, 'object_id' => (int) $i->object_id ); }, (array) $items ) );
				}
				return array( 'menus' => $out, 'locations' => get_registered_nav_menus() );
			}
		);

		$T['wp_add_menu_item'] = self::t( 'Add a menu item', 'Adds a link to a page/post (object_id) or a custom URL to a menu.', 'site', 'write', 'edit_theme_options',
			array( 'menu_id' => $I + array( 'required' => true ), 'title' => $S, 'post_id' => $I, 'url' => $S, 'parent_item' => $I, 'position' => $I ),
			function ( $a ) {
				$d = array( 'menu-item-title' => (string) ( $a['title'] ?? '' ), 'menu-item-status' => 'publish', 'menu-item-parent-id' => (int) ( $a['parent_item'] ?? 0 ), 'menu-item-position' => (int) ( $a['position'] ?? 0 ) );
				if ( ! empty( $a['post_id'] ) && get_post( (int) $a['post_id'] ) ) {
					$d['menu-item-object-id'] = (int) $a['post_id'];
					$d['menu-item-object']    = get_post_type( (int) $a['post_id'] );
					$d['menu-item-type']      = 'post_type';
				} else {
					$d['menu-item-url']  = esc_url_raw( (string) ( $a['url'] ?? '' ) );
					$d['menu-item-type'] = 'custom';
				}
				$id = wp_update_nav_menu_item( (int) $a['menu_id'], 0, $d );
				return is_wp_error( $id ) ? $id : array( 'id' => $id );
			}
		);

		$T['wp_clear_caches'] = self::t( 'Clear caches', 'Flushes the object cache, rewrite rules and Terra Firma’s page cache (and Cloudflare, if connected).', 'site', 'write', 'manage_options', array(),
			function () {
				wp_cache_flush();
				flush_rewrite_rules( false );
				if ( class_exists( 'TF_Cache' ) && TF_Settings::is_enabled( 'page_cache' ) ) {
					TF_Cache::purge_all( 'AI agent' );
				}
				return array( 'cleared' => true );
			}
		);

		$T['wp_read_error_log'] = self::t( 'Read the PHP error log', 'The newest lines of the WordPress debug log (needs WP_DEBUG_LOG on). Useful to diagnose broken pages.', 'site', 'read', 'manage_options',
			array( 'lines' => $I + array( 'default' => 50, 'maximum' => 300 ), 'contains' => $S ),
			function ( $a ) {
				$file = WP_CONTENT_DIR . '/debug.log';
				if ( defined( 'WP_DEBUG_LOG' ) && is_string( WP_DEBUG_LOG ) ) {
					$file = WP_DEBUG_LOG;
				}
				$ini = (string) ini_get( 'error_log' );
				if ( ! is_file( $file ) && $ini && is_file( $ini ) && is_readable( $ini ) ) {
					$file = $ini;
				}
				if ( ! is_file( $file ) ) {
					return array( 'log' => '', 'note' => 'No log file. Add define( \'WP_DEBUG\', true ); define( \'WP_DEBUG_LOG\', true ); define( \'WP_DEBUG_DISPLAY\', false ); to wp-config.php.' );
				}
				$n    = self::int( $a, 'lines', 50, 1, 300 );
				$h    = fopen( $file, 'rb' );
				fseek( $h, max( 0, filesize( $file ) - 262144 ) );
				$tail = explode( "\n", trim( (string) stream_get_contents( $h ) ) );
				fclose( $h );
				if ( ! empty( $a['contains'] ) ) {
					$tail = array_values( array_filter( $tail, function ( $l ) use ( $a ) { return false !== stripos( $l, (string) $a['contains'] ); } ) );
				}
				return array( 'file' => basename( $file ), 'size' => filesize( $file ), 'lines' => array_slice( $tail, -$n ) );
			}
		);

		/* ---------- Plugins & themes ---------- */

		$T['wp_list_plugins'] = self::t( 'List plugins', 'Installed plugins with version, active status and available updates.', 'plugins', 'read', 'activate_plugins', array(),
			function () {
				self::admin_includes();
				$upd = get_site_transient( 'update_plugins' );
				$act = (array) get_option( 'active_plugins', array() );
				$out = array();
				foreach ( get_plugins() as $file => $p ) {
					$out[] = array( 'plugin' => $file, 'name' => $p['Name'], 'version' => $p['Version'], 'active' => in_array( $file, $act, true ), 'update' => $upd->response[ $file ]->new_version ?? null, 'author' => wp_strip_all_tags( $p['Author'] ) );
				}
				return $out;
			}
		);

		$T['wp_manage_plugin'] = self::t( 'Activate, deactivate or update a plugin', 'Use the plugin file from wp_list_plugins, e.g. akismet/akismet.php.', 'plugins', 'write', 'activate_plugins',
			array( 'plugin' => $S + array( 'required' => true ), 'action' => $S + array( 'enum' => array( 'activate', 'deactivate', 'update' ), 'required' => true ) ),
			function ( $a ) {
				self::admin_includes();
				$file = (string) $a['plugin'];
				if ( ! isset( get_plugins()[ $file ] ) ) {
					return new WP_Error( 'tf_mcp', 'Plugin not found.' );
				}
				if ( plugin_basename( TF_FILE ) === $file && 'update' !== $a['action'] ) {
					return new WP_Error( 'tf_mcp', 'Terra Firma can’t switch itself off from here.' );
				}
				if ( 'activate' === $a['action'] ) {
					$r = activate_plugin( $file );
					return is_wp_error( $r ) ? $r : array( 'active' => true );
				}
				if ( 'deactivate' === $a['action'] ) {
					deactivate_plugins( $file );
					return array( 'active' => false );
				}
				if ( ! current_user_can( 'update_plugins' ) ) {
					return new WP_Error( 'tf_mcp', 'Not allowed to update plugins.' );
				}
				// Ask for fresh update information instead of a check that may be hours old.
				if ( plugin_basename( TF_FILE ) === $file && class_exists( 'TF_Updater' ) ) {
					TF_Updater::clear();
				}
				delete_site_transient( 'update_plugins' );
				wp_update_plugins();
				$up = new Plugin_Upgrader( new Automatic_Upgrader_Skin() );
				$r  = $up->upgrade( $file );
				return is_wp_error( $r ) ? $r : array( 'updated' => (bool) $r, 'version' => get_plugins()[ $file ]['Version'] ?? '' );
			}
		);

		$T['wp_install_plugin'] = self::t( 'Install a plugin from WordPress.org', 'Installs a plugin by its WordPress.org slug (e.g. contact-form-7), optionally activating it.', 'plugins', 'write', 'install_plugins',
			array( 'slug' => $S + array( 'required' => true ), 'activate' => $B ),
			function ( $a ) {
				self::admin_includes();
				$api = plugins_api( 'plugin_information', array( 'slug' => sanitize_key( $a['slug'] ), 'fields' => array( 'sections' => false ) ) );
				if ( is_wp_error( $api ) ) {
					return $api;
				}
				$up = new Plugin_Upgrader( new Automatic_Upgrader_Skin() );
				$r  = $up->install( $api->download_link );
				if ( is_wp_error( $r ) || ! $r ) {
					return is_wp_error( $r ) ? $r : new WP_Error( 'tf_mcp', 'Install failed.' );
				}
				$file = $up->plugin_info();
				if ( ! empty( $a['activate'] ) && $file ) {
					activate_plugin( $file );
				}
				return array( 'installed' => $file, 'name' => $api->name, 'version' => $api->version, 'active' => ! empty( $a['activate'] ) );
			},
			array( 'open' => true )
		);

		$T['wp_delete_plugin'] = self::t( 'Delete a plugin', 'Deactivates and deletes a plugin’s files. Cannot be undone.', 'plugins', 'destructive', 'delete_plugins',
			array( 'plugin' => $S + array( 'required' => true ) ),
			function ( $a ) {
				self::admin_includes();
				$file = (string) $a['plugin'];
				if ( plugin_basename( TF_FILE ) === $file ) {
					return new WP_Error( 'tf_mcp', 'Terra Firma can’t delete itself.' );
				}
				deactivate_plugins( $file );
				$r = delete_plugins( array( $file ) );
				return is_wp_error( $r ) ? $r : array( 'deleted' => $file );
			}
		);

		$T['wp_list_themes'] = self::t( 'List themes', 'Installed themes, which one is active, and updates.', 'plugins', 'read', 'switch_themes', array(),
			function () {
				$upd = get_site_transient( 'update_themes' );
				$out = array();
				foreach ( wp_get_themes() as $slug => $t ) {
					$out[] = array( 'stylesheet' => $slug, 'name' => $t->get( 'Name' ), 'version' => $t->get( 'Version' ), 'active' => get_stylesheet() === $slug, 'parent' => $t->parent() ? $t->parent()->get_stylesheet() : null, 'block_theme' => $t->is_block_theme(), 'update' => $upd->response[ $slug ]['new_version'] ?? null );
				}
				return $out;
			}
		);

		$T['wp_switch_theme'] = self::t( 'Activate a theme', 'Switches the site to an installed theme.', 'plugins', 'write', 'switch_themes',
			array( 'stylesheet' => $S + array( 'required' => true ) ),
			function ( $a ) {
				$t = wp_get_theme( (string) $a['stylesheet'] );
				if ( ! $t->exists() ) {
					return new WP_Error( 'tf_mcp', 'Theme not found.' );
				}
				switch_theme( $t->get_stylesheet() );
				return array( 'active' => $t->get_stylesheet() );
			}
		);

		$T['wp_list_updates'] = self::t( 'Available updates', 'WordPress, plugin and theme updates waiting to be installed.', 'plugins', 'read', 'update_plugins', array(),
			function () {
				self::admin_includes();
				wp_version_check();
				wp_update_plugins();
				wp_update_themes();
				$core = get_site_transient( 'update_core' );
				$p    = get_site_transient( 'update_plugins' );
				$t    = get_site_transient( 'update_themes' );
				return array(
					'core'    => isset( $core->updates[0] ) && 'upgrade' === $core->updates[0]->response ? $core->updates[0]->current : null,
					'plugins' => array_map( function ( $u ) { return array( 'slug' => $u->slug, 'new_version' => $u->new_version ); }, (array) ( $p->response ?? array() ) ),
					'themes'  => array_map( function ( $u ) { return array( 'new_version' => $u['new_version'] ); }, (array) ( $t->response ?? array() ) ),
				);
			}
		);

		/* ---------- REST API & Abilities ---------- */

		$T['wp_rest_request'] = self::t( 'Call any WordPress REST API route', 'Runs a REST API request inside WordPress as you — covers everything plugins expose (WooCommerce /wc/v3/orders, forms, page builders, /wp/v2/blocks…). path starts after /wp-json, e.g. /wp/v2/pages?per_page=5. GET is read-only; POST/PUT/PATCH change data; DELETE needs a full-access key.', 'rest', 'write', 'edit_posts',
			array( 'method' => $S + array( 'enum' => array( 'GET', 'POST', 'PUT', 'PATCH', 'DELETE' ), 'default' => 'GET' ), 'path' => $S + array( 'required' => true ), 'body' => $OBJ + array( 'description' => 'JSON body for POST/PUT/PATCH' ) ),
			function ( $a ) {
				$method = strtoupper( (string) ( $a['method'] ?? 'GET' ) );
				if ( 'DELETE' === $method && ( 'full' !== ( TF_MCP::current_key()['scope'] ?? '' ) || ! TF_Settings::get_value( 'mcp_server', 'destructive', false ) ) ) {
					return new WP_Error( 'tf_mcp', 'DELETE requests need a full-access key and “Allow permanent deletions” in the MCP settings.' );
				}
				$path  = '/' . ltrim( (string) $a['path'], '/' );
				if ( 0 === strpos( $path, '/terra-firma/v1/mcp' ) ) {
					return new WP_Error( 'tf_mcp', 'Not that one.' );
				}
				$query = array();
				if ( false !== strpos( $path, '?' ) ) {
					list( $path, $qs ) = explode( '?', $path, 2 );
					parse_str( $qs, $query );
				}
				$req = new WP_REST_Request( $method, $path );
				$req->set_query_params( $query );
				if ( ! empty( $a['body'] ) ) {
					$req->set_header( 'content-type', 'application/json' );
					$req->set_body( wp_json_encode( $a['body'] ) );
					$req->set_body_params( (array) $a['body'] );
				}
				$res  = rest_do_request( $req );
				$data = rest_get_server()->response_to_data( $res, false );
				return array( 'status' => $res->get_status(), 'total' => $res->get_headers()['X-WP-Total'] ?? null, 'data' => $data );
			}
		);

		$T['wp_rest_get'] = self::t( 'Read from any WordPress REST API route', 'GET request to any REST route as you, e.g. /wc/v3/orders?status=processing or /wp/v2/block-types. Read-only.', 'rest', 'read', 'edit_posts',
			array( 'path' => $S + array( 'required' => true ) ),
			function ( $a ) {
				return call_user_func( TF_MCP_Tools::all()['wp_rest_request']['run'], array( 'method' => 'GET', 'path' => $a['path'] ) );
			}
		);

		$T['wp_list_abilities'] = self::t( 'List abilities', 'Actions other plugins register with the WordPress Abilities API (WordPress 6.9+), with their input schemas. Run one with wp_run_ability.', 'rest', 'read', 'read', array(),
			function () {
				$out = array();
				foreach ( wp_get_abilities() as $ab ) {
					$out[] = array( 'name' => $ab->get_name(), 'label' => $ab->get_label(), 'description' => $ab->get_description(), 'input_schema' => $ab->get_input_schema(), 'readonly' => (bool) ( $ab->get_meta()['annotations']['readonly'] ?? false ) );
				}
				return $out;
			},
			array( 'needs' => function () { return function_exists( 'wp_get_abilities' ); } )
		);

		$T['wp_run_ability'] = self::t( 'Run an ability', 'Runs a registered ability by name with its input. The ability checks your permissions itself.', 'rest', 'write', 'read',
			array( 'name' => $S + array( 'required' => true ), 'input' => $OBJ ),
			function ( $a ) {
				$ab = wp_get_ability( (string) $a['name'] );
				if ( ! $ab ) {
					return new WP_Error( 'tf_mcp', 'Unknown ability.' );
				}
				$readonly = (bool) ( $ab->get_meta()['annotations']['readonly'] ?? false );
				if ( ! $readonly && 'read' === ( TF_MCP::current_key()['scope'] ?? 'read' ) ) {
					return new WP_Error( 'tf_mcp', 'Read-only key.' );
				}
				return $ab->execute( isset( $a['input'] ) ? $a['input'] : null );
			},
			array( 'needs' => function () { return function_exists( 'wp_get_ability' ); } )
		);

		/* ---------- Terra Firma ---------- */

		$T['tf_list_modules'] = self::t( 'List Terra Firma modules', 'Every module with category, on/off state and a one-line description.', 'tf', 'read', 'manage_options',
			array( 'category' => $S, 'enabled' => $B ),
			function ( $a ) {
				$out = array();
				foreach ( TF_Plugin::instance()->modules() as $id => $m ) {
					$on = TF_Settings::is_enabled( $id );
					if ( ( ! empty( $a['category'] ) && $a['category'] !== $m->category && ! in_array( $a['category'], (array) $m->also, true ) ) || ( isset( $a['enabled'] ) && (bool) $a['enabled'] !== $on ) ) {
						continue;
					}
					$out[] = array( 'id' => $id, 'title' => $m->title(), 'category' => $m->category, 'enabled' => $on, 'description' => wp_strip_all_tags( $m->description() ) );
				}
				return $out;
			}
		);

		$T['tf_get_module'] = self::t( 'Get a module’s settings', 'Field names, types, options and current values (secrets are hidden).', 'tf', 'read', 'manage_options',
			array( 'id' => $S + array( 'required' => true ) ),
			function ( $a ) {
				$m = TF_Plugin::instance()->module( sanitize_key( $a['id'] ) );
				if ( ! $m ) {
					return new WP_Error( 'tf_mcp', 'Unknown module.' );
				}
				$fields = array();
				foreach ( $m->fields() as $f ) {
					$secret         = 'password' === $f['type'] || ! empty( $f['secret'] );
					$v              = TF_Settings::get_value( $m->id, $f['key'], $f['default'] ?? null );
					$fields[ $f['key'] ] = array( 'label' => wp_strip_all_tags( (string) ( $f['label'] ?? '' ) ), 'type' => $f['type'], 'value' => $secret ? ( $v ? '(set)' : '' ) : $v ) + ( isset( $f['options'] ) && is_array( $f['options'] ) ? array( 'options' => array_keys( $f['options'] ) ) : array() );
				}
				$risk = TF_Meta::risk( $m->id );
				return array( 'id' => $m->id, 'title' => $m->title(), 'enabled' => TF_Settings::is_enabled( $m->id ), 'risk' => $risk ? $risk['text'] : null, 'fields' => $fields );
			}
		);

		$T['tf_update_module'] = self::t( 'Change a Terra Firma module', 'Turns a module on/off and/or changes its settings. Only send fields you want to change. Changes are recorded in History and can be undone with tf_restore_history.', 'tf', 'write', 'manage_options',
			array( 'id' => $S + array( 'required' => true ), 'enabled' => $B, 'settings' => $OBJ ),
			function ( $a ) {
				$m = TF_Plugin::instance()->module( sanitize_key( $a['id'] ) );
				if ( ! $m ) {
					return new WP_Error( 'tf_mcp', 'Unknown module.' );
				}
				if ( in_array( $m->id, array( 'mcp_server' ), true ) ) {
					return new WP_Error( 'tf_mcp', 'The MCP server settings can only be changed in the dashboard.' );
				}
				$risk = TF_Meta::risk( $m->id );
				if ( $risk && ! empty( $a['enabled'] ) && ! TF_Settings::is_enabled( $m->id ) && 'full' !== ( TF_MCP::current_key()['scope'] ?? '' ) ) {
					return new WP_Error( 'tf_mcp', 'This module is marked risky (' . $risk['label'] . '). Turning it on needs a full-access key.' );
				}
				$raw = array();
				foreach ( (array) ( $a['settings'] ?? array() ) as $k => $v ) {
					foreach ( $m->fields() as $f ) {
						if ( $f['key'] === $k && 'password' !== $f['type'] && empty( $f['secret'] ) ) {
							$raw[ $k ] = is_bool( $v ) ? ( $v ? '1' : '' ) : $v;
						}
					}
				}
				TF_History::$context = sprintf( 'AI agent changed %s', $m->title() );
				$out = TF_Settings::save_module( $m->id, $raw ? $raw : null, isset( $a['enabled'] ) ? (bool) $a['enabled'] : null );
				return array( 'id' => $m->id, 'enabled' => ! empty( $out['enabled'] ), 'changed' => array_keys( $raw ) );
			}
		);

		$T['tf_history'] = self::t( 'Terra Firma change history', 'Recent settings changes (who, what, when), each restorable.', 'tf', 'read', 'manage_options',
			array( 'limit' => $I ),
			function ( $a ) {
				return array_map( function ( $e ) { return array( 'id' => $e['id'], 'time' => gmdate( 'c', (int) $e['time'] ), 'summary' => $e['summary'], 'user' => $e['user'] ?? 0 ); }, array_slice( TF_History::all(), 0, self::int( $a, 'limit', 20 ) ) );
			}
		);

		$T['tf_restore_history'] = self::t( 'Undo Terra Firma changes', 'Restores all Terra Firma settings to how they were before a History entry.', 'tf', 'write', 'manage_options',
			array( 'id' => $S + array( 'required' => true ) ),
			function ( $a ) {
				$r = TF_History::restore( (string) $a['id'] );
				return is_wp_error( $r ) ? $r : array( 'restored' => (bool) $r );
			}
		);

		$T['tf_health'] = self::t( 'Security health score', 'Terra Firma’s security checklist with a score and what to fix.', 'tf', 'read', 'manage_options', array(),
			function () {
				if ( ! class_exists( 'TF_Health' ) ) {
					require_once TF_DIR . 'includes/class-tf-health.php';
				}
				$c = TF_Health::checks();
				return array( 'score' => TF_Health::score( $c ), 'checks' => $c );
			}
		);

		/* ---------- Security ---------- */

		$T['tf_security_status'] = self::t( 'Security status', 'Firewall state, attacks blocked (7 days, by type and top IPs), temporary blocks and the latest scan summary.', 'security', 'read', 'manage_options', array(),
			function () {
				$st = TF_Firewall::enabled() ? TF_Firewall::stats( 7 ) : null;
				if ( $st ) {
					$st['by_ip'] = array_slice( $st['by_ip'], 0, 10, true );
				}
				return array( 'firewall' => array( 'status' => TF_Firewall::status(), 'mode' => TF_Settings::get_value( 'firewall', 'mode', 'protect' ), 'stats' => $st, 'temp_blocks' => TF_Firewall::temp_blocks() ), 'scan' => TF_Scanner::summary(), 'scan_running' => TF_Scanner::running() );
			}
		);

		$T['tf_security_scan'] = self::t( 'Run a security scan', 'Starts (or continues) the malware/integrity/vulnerability scan and works for up to wait_seconds. Call again with the same tool until done is true, then read tf_security_issues.', 'security', 'write', 'manage_options',
			array( 'wait_seconds' => $I + array( 'default' => 50, 'maximum' => 110 ), 'restart' => $B ),
			function ( $a ) {
				if ( ! empty( $a['restart'] ) || ! TF_Scanner::running() ) {
					TF_Scanner::start( 'agent' );
				}
				$s = TF_Scanner::run_all( self::int( $a, 'wait_seconds', 50, 5, 110 ) );
				return array( 'done' => empty( $s['running'] ), 'stage' => $s['stage'] ?? 'finished', 'summary' => empty( $s['running'] ) ? TF_Scanner::summary() : null );
			}
		);

		$T['tf_security_issues'] = self::t( 'Security scan results', 'Open issues from the last scan with severity, file and suggested fix.', 'security', 'read', 'manage_options',
			array( 'min_severity' => $S + array( 'enum' => array( 'low', 'medium', 'high', 'critical' ), 'default' => 'low' ) ),
			function ( $a ) {
				$min = TF_Scanner::sev_rank( (string) ( $a['min_severity'] ?? 'low' ) );
				return array_values( array_filter( TF_Scanner::open_issues(), function ( $i ) use ( $min ) { return empty( $i['fixed'] ) && TF_Scanner::sev_rank( $i['sev'] ) >= $min; } ) );
			}
		);

		$T['tf_security_fix'] = self::t( 'Fix or ignore a scan issue', 'ignore (hide it), restore_core (put back the official WordPress file) or delete_file (quarantine and delete — full-access key only).', 'security', 'write', 'manage_options',
			array( 'id' => $S + array( 'required' => true ), 'action' => $S + array( 'enum' => array( 'ignore', 'restore_core', 'delete_file' ), 'required' => true ) ),
			function ( $a ) {
				switch ( $a['action'] ) {
					case 'ignore':
						TF_Scanner::ignore( sanitize_key( $a['id'] ) );
						return array( 'ignored' => true );
					case 'restore_core':
						$r = TF_Scanner::restore_core( sanitize_key( $a['id'] ) );
						return is_wp_error( $r ) ? $r : array( 'restored' => true );
					case 'delete_file':
						if ( 'full' !== ( TF_MCP::current_key()['scope'] ?? '' ) ) {
							return new WP_Error( 'tf_mcp', 'Deleting files needs a full-access key.' );
						}
						$r = TF_Scanner::delete_file( sanitize_key( $a['id'] ) );
						return is_wp_error( $r ) ? $r : array( 'deleted' => true );
				}
				return new WP_Error( 'tf_mcp', 'Unknown action.' );
			}
		);

		$T['tf_firewall_log'] = self::t( 'Firewall log', 'Most recent blocked (or, in learning mode, logged) requests.', 'security', 'read', 'manage_options',
			array( 'limit' => $I + array( 'default' => 50, 'maximum' => 200 ) ),
			function ( $a ) {
				return TF_Firewall::read_log( 'blocked.log', self::int( $a, 'limit', 50, 1, 200 ) );
			}
		);

		$T['tf_firewall_ip'] = self::t( 'Block or unblock an IP', 'block adds an IP or CIDR range to the permanent block list; unblock removes it (and any temporary block).', 'security', 'write', 'manage_options',
			array( 'ip' => $S + array( 'required' => true ), 'action' => $S + array( 'enum' => array( 'block', 'unblock' ), 'required' => true ) ),
			function ( $a ) {
				$ip = trim( (string) $a['ip'] );
				if ( 'unblock' === $a['action'] ) {
					TF_Firewall::unblock( $ip );
					return array( 'unblocked' => $ip );
				}
				$mine = function_exists( 'tf_waf_ip' ) ? tf_waf_ip() : '';
				if ( $ip === $mine ) {
					return new WP_Error( 'tf_mcp', 'That’s the IP this request comes from — refusing to lock you out.' );
				}
				return TF_Firewall::block_permanently( $ip ) ? array( 'blocked' => $ip ) : new WP_Error( 'tf_mcp', 'Not a valid IP or range.' );
			}
		);

		/* ---------- Backups ---------- */

		$T['tf_list_backups'] = self::t( 'List backups', 'Stored site backups (.wpress) with size and date.', 'backups', 'read', 'manage_options', array(),
			function () {
				return array_map( function ( $b ) { return array( 'name' => $b['name'], 'size_mb' => round( $b['size'] / 1048576, 1 ), 'created' => gmdate( 'c', $b['time'] ), 'cloud_copies' => array_keys( TF_Remote::where( $b['name'] ) ) ); }, TF_Backup::backups() );
			}
		);

		$T['tf_create_backup'] = self::t( 'Create a backup', 'Starts a full-site backup and works on it for up to wait_seconds. If done is false, call tf_backup_status with the job_id until it finishes.', 'backups', 'write', 'manage_options',
			array( 'no_media' => $B, 'no_plugins' => $B, 'no_themes' => $B, 'database_only' => $B, 'label' => $S, 'wait_seconds' => $I + array( 'default' => 50, 'maximum' => 110 ) ),
			function ( $a ) {
				$p = array( 'label' => sanitize_text_field( $a['label'] ?? 'AI agent' ) );
				foreach ( array( 'no_media', 'no_plugins', 'no_themes' ) as $k ) {
					if ( ! empty( $a[ $k ] ) ) {
						$p[ $k ] = 1;
					}
				}
				if ( ! empty( $a['database_only'] ) ) {
					$p['no_files'] = 1;
				}
				$job = TF_Backup::start_export( $p );
				$job = TF_Backup::run( $job['id'], self::int( $a, 'wait_seconds', 50, 5, 110 ) );
				return array( 'job_id' => $job['id'], 'done' => 'done' === $job['status'], 'status' => $job['status'], 'progress' => $job['progress'], 'message' => $job['message'], 'backup' => $job['result']['name'] ?? null );
			}
		);

		$T['tf_backup_status'] = self::t( 'Continue a backup', 'Keeps working on a backup job for up to wait_seconds and reports progress.', 'backups', 'write', 'manage_options',
			array( 'job_id' => $S + array( 'required' => true ), 'wait_seconds' => $I + array( 'default' => 50, 'maximum' => 110 ) ),
			function ( $a ) {
				$job = TF_Backup::job( (string) $a['job_id'] );
				if ( ! $job || 'export' !== $job['type'] ) {
					return new WP_Error( 'tf_mcp', 'Unknown backup job.' );
				}
				$job = TF_Backup::run( $job['id'], self::int( $a, 'wait_seconds', 50, 5, 110 ) );
				return array( 'job_id' => $job['id'], 'done' => 'done' === $job['status'], 'status' => $job['status'], 'progress' => $job['progress'], 'message' => $job['message'], 'backup' => $job['result']['name'] ?? null );
			}
		);

		/* ---------- Email ---------- */

		$email_on = function () {
			return TF_Settings::is_enabled( 'email_smtp' );
		};
		$T['tf_email_log'] = self::t( 'Email log', 'Emails the site sent, newest first, each marked sent or failed with the mailer, source plugin and error. Filter by status (sent|failed), search (to, from or subject) and dates (from/to as YYYY-MM-DD). Pass id for one email with its content. Also returns totals.', 'site', 'read', 'manage_options',
			array( 'status' => $S + array( 'enum' => array( '', 'sent', 'failed' ) ), 'search' => $S, 'from' => $S, 'to' => $S, 'id' => $I, 'limit' => $I + array( 'default' => 20, 'maximum' => 100 ), 'page' => $I ),
			function ( $a ) {
				if ( ! TF_Mail_Log::enabled() ) {
					return new WP_Error( 'tf_mcp', 'The email log is off. The site owner can turn on "Keep a log of every email" in Email Delivery settings.' );
				}
				if ( ! empty( $a['id'] ) ) {
					$r = TF_Mail_Log::get( (int) $a['id'] );
					if ( ! $r ) {
						return new WP_Error( 'tf_mcp', 'No email with that id.' );
					}
					$r['created'] = gmdate( 'c', strtotime( $r['created'] . ' UTC' ) );
					$r['mailer']  = TF_Mail::name( $r['via'] );
					$r['body']    = mb_substr( (string) $r['body'], 0, 20000 );
					return $r;
				}
				$res = TF_Mail_Log::query( array( 'status' => (string) ( $a['status'] ?? '' ), 'search' => (string) ( $a['search'] ?? '' ), 'from' => (string) ( $a['from'] ?? '' ), 'to' => (string) ( $a['to'] ?? '' ), 'per_page' => self::int( $a, 'limit', 20, 1, 100 ), 'page' => self::int( $a, 'page', 1, 1, 100000 ) ) );
				return array(
					'totals' => TF_Mail_Log::counts(),
					'found'  => $res['total'],
					'emails' => array_map(
						function ( $r ) {
							return array( 'id' => (int) $r['id'], 'date' => gmdate( 'c', strtotime( $r['created'] . ' UTC' ) ), 'status' => $r['status'], 'subject' => $r['subject'], 'to' => $r['to_email'], 'from' => $r['from_email'], 'source' => $r['source'], 'mailer' => TF_Mail::name( $r['via'] ), 'backup_used' => (bool) $r['failover'], 'error' => $r['error'] );
						},
						$res['items']
					),
				);
			},
			array( 'needs' => $email_on )
		);

		$T['tf_email_check'] = self::t( 'Check the email connection', 'Signs in to the main (or backup) mail service with the saved settings, without sending anything, and explains any problem.', 'site', 'read', 'manage_options',
			array( 'connection' => $S + array( 'enum' => array( 'primary', 'backup' ), 'default' => 'primary' ) ),
			function ( $a ) {
				$id = 'backup' === ( $a['connection'] ?? '' ) ? TF_Mail::backup() : TF_Mail::primary();
				if ( '' === $id && 'backup' !== ( $a['connection'] ?? '' ) ) {
					$id = 'default'; // No mailer chosen: WordPress sends with PHP mail.
				}
				return array( 'mailer' => $id ? TF_Mail::name( $id ) : null ) + TF_Mail::check_connection( $id );
			},
			array( 'needs' => $email_on )
		);

		$T['tf_send_test_email'] = self::t( 'Send a test email', 'Sends a short test email to an address (default: the key owner) through the main mailer, the backup, or "auto" (exactly as WordPress sends: main, then backup). The attempt appears in the email log.', 'site', 'write', 'manage_options',
			array( 'to' => $S, 'connection' => $S + array( 'enum' => array( 'primary', 'backup', 'auto' ), 'default' => 'primary' ), 'html' => $B + array( 'default' => true ) ),
			function ( $a ) {
				$to  = ! empty( $a['to'] ) ? sanitize_email( (string) $a['to'] ) : wp_get_current_user()->user_email;
				$via = in_array( $a['connection'] ?? '', array( 'primary', 'backup', 'auto' ), true ) ? $a['connection'] : 'primary';
				if ( 'primary' === $via && ! TF_Mail::primary() ) {
					$via = 'auto';
				}
				return TF_Mail_Admin::send_test_email( $to, $via, ! isset( $a['html'] ) || (bool) $a['html'] );
			},
			array( 'needs' => $email_on )
		);

		$T['tf_cloud_backups'] = self::t( 'Cloud backup status', 'Which cloud destinations (Google Drive, Dropbox, FTP/SFTP) are connected, the result of the last copy to each, and the backups stored there. Connecting a destination is done by a person on the Backups page.', 'backups', 'read', 'manage_options', array(),
			function () {
				$last = (array) get_option( TF_Remote::LAST, array() );
				$out  = array( 'auto_copy' => (bool) TF_Remote::settings()['auto'], 'keep_per_destination' => (int) TF_Remote::settings()['keep'], 'destinations' => array() );
				foreach ( TF_Remote::dests() as $d => $label ) {
					$on    = in_array( $d, TF_Remote::connected(), true );
					$files = $on ? TF_Remote::files( $d ) : array();
					$out['destinations'][ $d ] = array(
						'label'     => $label,
						'connected' => $on,
						'last_copy' => isset( $last[ $d ] ) ? array( 'time' => gmdate( 'c', (int) $last[ $d ]['time'] ), 'ok' => (bool) $last[ $d ]['ok'], 'error' => $last[ $d ]['error'] ) : null,
						'backups'   => is_wp_error( $files ) ? array( 'error' => $files->get_error_message() ) : array_map( function ( $f ) { return array( 'name' => $f['name'], 'size_mb' => round( $f['size'] / 1048576, 1 ), 'created' => $f['time'] ? gmdate( 'c', $f['time'] ) : null ); }, $files ),
					);
				}
				return $out;
			}
		);

		$T['tf_copy_backup_to_cloud'] = self::t( 'Copy a backup to the cloud', 'Uploads a stored backup to the connected cloud destinations (all of them unless destinations is given) and works on it for up to wait_seconds. Call again with job_id to continue.', 'backups', 'write', 'manage_options',
			array( 'name' => $S, 'destinations' => array( 'type' => 'array', 'items' => array( 'type' => 'string', 'enum' => array( 'gdrive', 'dropbox', 'ftp' ) ) ), 'job_id' => $S, 'wait_seconds' => $I + array( 'default' => 50, 'maximum' => 110 ) ),
			function ( $a ) {
				if ( ! empty( $a['job_id'] ) ) {
					$job = TF_Backup::job( (string) $a['job_id'] );
					if ( ! $job || 'push' !== $job['type'] ) {
						return new WP_Error( 'tf_mcp', 'Unknown copy job.' );
					}
				} else {
					$job = TF_Remote::start_push( (string) ( $a['name'] ?? '' ), isset( $a['destinations'] ) ? (array) $a['destinations'] : null );
					if ( ! $job ) {
						return new WP_Error( 'tf_mcp', 'Backup not found, or no cloud destination is connected.' );
					}
				}
				$job = TF_Backup::run( $job['id'], self::int( $a, 'wait_seconds', 50, 5, 110 ) );
				return array( 'job_id' => $job['id'], 'done' => 'running' !== $job['status'], 'status' => $job['status'], 'progress' => $job['progress'], 'message' => $job['message'] );
			}
		);

		$T['tf_delete_backup'] = self::t( 'Delete a backup', 'Permanently deletes a stored backup file.', 'backups', 'destructive', 'manage_options',
			array( 'name' => $S + array( 'required' => true ) ),
			function ( $a ) {
				return TF_Backup::delete( (string) $a['name'] ) ? array( 'deleted' => $a['name'] ) : new WP_Error( 'tf_mcp', 'Backup not found.' );
			}
		);

		/* ---------- Performance (first: the most important group) ---------- */

		$pi = function () {
			return TF_Plugin::instance()->module( 'performance_insights' );
		};
		$P  = array();

		$P['tf_analytics_report'] = self::t( 'Visitor analytics (Google Analytics 4)', 'Visitors, page views, engagement and key events for the last 7, 28 or 90 days compared with the period before, plus visitors per day, the top 10 pages, traffic channels and devices. Use it to decide which pages matter most before testing speed or improving SEO. Needs the Google Analytics module with reports connected.', 'perf', 'read', 'manage_options',
			array( 'days' => $I + array( 'enum' => array( 7, 28, 90 ), 'default' => 28 ), 'fresh' => $B ),
			function ( $a ) {
				if ( ! TF_Settings::is_enabled( 'google_analytics' ) || ! TF_GA::reports_ready() ) {
					return new WP_Error( 'tf_mcp', 'Google Analytics reports aren’t connected. The site owner adds a GA4 property ID and a service-account key in Terra Firma → Modules → Google Analytics.' );
				}
				$r = TF_GA::report( (int) ( $a['days'] ?? 28 ), ! empty( $a['fresh'] ) );
				if ( is_wp_error( $r ) ) {
					return $r;
				}
				$chg = array();
				foreach ( $r['totals'] as $k => $v ) {
					$chg[ $k ] = TF_GA::change( $v, $r['previous'][ $k ] );
				}
				$r['change_pct'] = $chg;
				$r['fetched']    = gmdate( 'c', (int) $r['fetched'] );
				$r['note']       = 'engagementRate is a fraction (0.62 = 62%). averageSessionDuration is in seconds. Data runs to yesterday.';
				return $r;
			}
		);

		$P['tf_perf_overview'] = self::t( 'Performance overview', 'START HERE. Speed scores and Core Web Vitals for the watched pages, cache state, the top suggestions (each with a ready-to-propose changes object), changes waiting for approval, and the measured before/after impact of recent changes.', 'perf', 'read', 'manage_options', array(),
			function () use ( $pi ) {
				$latest = array();
				foreach ( TF_PSI::latest() as $r ) {
					$prev     = TF_PSI::previous( $r );
					$latest[] = array( 'url' => $r['url'], 'device' => $r['strategy'], 'tested' => gmdate( 'c', (int) $r['time'] ), 'score' => $r['score'], 'previous_score' => $prev ? $prev['score'] : null, 'lab' => $r['lab'], 'real_visitors' => $r['field'] );
				}
				$st = $pi()->ab_status();
				return array(
					'scores'      => $latest,
					'cache'       => $st['cache'],
					'environment' => $st['environment'],
					'suggestions' => array_slice( TF_Perf_Impact::suggestions(), 0, 8 ),
					'pending'     => array_map( array( 'TF_SEO_Proposals', 'export' ), TF_SEO_Proposals::list_by_status( 'pending', array( 'settings' ) ) ),
					'recent_impact' => array_map( array( 'TF_Perf_Impact', 'export' ), array_slice( TF_Perf_Impact::all(), 0, 5 ) ),
					'how_to'      => 'To change settings: call tf_perf_propose with a changes object (e.g. from a suggestion) and a reason. The site owner approves it in WordPress → AI Site Tuneup → Performance. About 4 minutes after approval the pages are re-tested; read the result with tf_perf_impact (or call tf_perf_measure to test immediately).',
				);
			}
		);

		$P['tf_perf_test'] = self::t( 'Run a PageSpeed test', 'Tests a page of this site with Google PageSpeed Insights (10–40 seconds): score, Core Web Vitals (lab and real visitors), failing audits and which Terra Firma settings fix them.', 'perf', 'read', 'manage_options',
			array( 'url' => $S + array( 'description' => 'Full URL or path; defaults to the home page' ), 'strategy' => $S + array( 'enum' => array( 'mobile', 'desktop' ) ) ),
			function ( $a ) use ( $pi ) {
				return $pi()->ab_test( $a );
			},
			array( 'open' => true )
		);

		$P['tf_perf_suggestions'] = self::t( 'Performance suggestions', 'Prioritised list of what would make the site faster. Items with a changes object can be sent straight to tf_perf_propose; items without one need hosting, image or theme work (explain those to the user).', 'perf', 'read', 'manage_options', array(),
			function () {
				return TF_Perf_Impact::suggestions();
			}
		);

		$P['tf_perf_settings'] = self::t( 'Current performance settings', 'Every performance module (page_cache, cache_preload, file_optimization, media_optimization, cdn_cloudflare, database_cleanup) with field names, allowed options and current values — use these names in tf_perf_propose.', 'perf', 'read', 'manage_options', array(),
			function () use ( $pi ) {
				return $pi()->ab_status()['settings'];
			}
		);

		$P['tf_perf_propose'] = self::t( 'Propose a performance tweak', 'Queues a settings change for the site owner to approve (nothing changes until they do). Captures a “before” speed measurement now (runs a test if none from the last 24 h, ~30 s) so the real effect can be shown after approval. changes = { module_id: { field: value, enabled: true } }.', 'perf', 'write', 'manage_options',
			array(
				'changes'  => $OBJ + array( 'required' => true, 'description' => 'e.g. {"file_optimization":{"enabled":true,"delay_js":true}}' ),
				'reason'   => $S + array( 'required' => true, 'description' => 'What problem this fixes, in plain words for the site owner.' ),
				'expected' => $S + array( 'description' => 'Expected effect, e.g. "LCP −0.8 s, score +10". Shown next to the approve button and compared with the measured result later.' ),
			),
			function ( $a ) {
				$base = TF_Perf_Impact::ensure_baseline();
				$p    = TF_SEO_Proposals::propose_settings( (array) $a['changes'], (string) $a['reason'], 'agent', array( 'baseline' => $base, 'expected' => sanitize_text_field( (string) ( $a['expected'] ?? '' ) ) ) );
				if ( is_wp_error( $p ) ) {
					return $p;
				}
				return array( 'proposal_id' => $p['id'], 'status' => 'pending', 'changes' => $p['changes'], 'before_values' => $p['before'], 'baseline' => $base, 'review_url' => admin_url( 'admin.php?page=terra-firma-mcp' ), 'next' => 'Tell the user it is waiting for approval in WordPress → AI Site Tuneup → Performance. After approval, check tf_perf_impact.' );
			}
		);

		$P['tf_perf_proposals'] = self::t( 'Performance proposals', 'Settings changes proposed by AI agents and their status (pending, approved, rejected, reverted).', 'perf', 'read', 'manage_options',
			array( 'status' => $S + array( 'enum' => array( 'pending', 'approved', 'rejected', 'reverted', '' ) ) ),
			function ( $a ) {
				return array_map( array( 'TF_SEO_Proposals', 'export' ), array_slice( TF_SEO_Proposals::list_by_status( (string) ( $a['status'] ?? '' ), array( 'settings' ) ), 0, 30 ) );
			}
		);

		$P['tf_perf_impact'] = self::t( 'Measured impact of changes', 'Every applied performance change (approved AI proposals and one-click fixes) with before → after score, LCP, TBT, CLS and server time, plus a verdict per metric (better / worse / same within normal variation).', 'perf', 'read', 'manage_options',
			array( 'limit' => $I ),
			function ( $a ) {
				return array_map( array( 'TF_Perf_Impact', 'export' ), array_slice( TF_Perf_Impact::all(), 0, self::int( $a, 'limit', 10 ) ) );
			}
		);

		$P['tf_perf_measure'] = self::t( 'Measure a change now', 'Re-tests the pages of an applied change immediately (instead of waiting for the scheduled test) and returns the before/after impact. 30–90 seconds.', 'perf', 'read', 'manage_options',
			array( 'change_id' => $S + array( 'required' => true ) ),
			function ( $a ) {
				$c = TF_Perf_Impact::measure( (string) $a['change_id'] );
				return $c ? TF_Perf_Impact::export( $c ) : new WP_Error( 'tf_mcp', 'Unknown change.' );
			},
			array( 'open' => true )
		);

		$P['tf_perf_clear_cache'] = self::t( 'Clear the page cache', 'Clears the whole page cache (and Cloudflare) or specific URLs; preload re-warms them.', 'perf', 'write', 'manage_options',
			array( 'urls' => $ARR ),
			function ( $a ) use ( $pi ) {
				return $pi()->ab_clear( $a );
			}
		);

		/* ---------- SEO ---------- */

		$seo = function () {
			return TF_Settings::is_enabled( 'seo_core' );
		};
		$P['tf_seo_overview'] = self::t( 'SEO overview', 'Site-wide SEO audit: average score, site checks (sitemap, robots, indexing), issue counts with example pages, the lowest-scoring pages and pending SEO proposals.', 'seo', 'read', 'edit_others_posts', array(),
			function () {
				$m   = TF_Plugin::instance()->module( 'seo_ai' );
				$out = $m->ab_audit( array() );
				$q   = new WP_Query( array( 'post_type' => array_keys( TF_SEO::post_types() ), 'post_status' => 'publish', 'posts_per_page' => 10, 'meta_key' => '_tf_seo_score', 'orderby' => 'meta_value_num', 'order' => 'ASC', 'no_found_rows' => true ) ); // phpcs:ignore
				$out['lowest_scores'] = array_map( function ( $p ) { return array( 'post_id' => $p->ID, 'title' => get_the_title( $p ), 'url' => get_permalink( $p ), 'score' => (int) get_post_meta( $p->ID, '_tf_seo_score', true ), 'keyword' => TF_SEO::get( $p->ID, 'focus_keyword' ) ); }, $q->posts );
				$out['pending']       = array_map( array( 'TF_SEO_Proposals', 'export' ), TF_SEO_Proposals::list_by_status( 'pending', array( 'post', 'redirect' ) ) );
				return $out;
			},
			array( 'needs' => $seo )
		);

		$P['tf_seo_page'] = self::t( 'SEO details for a page', 'Score, every check (pass/warn/fail), current SEO fields, effective title/description, headings and the text of the page.', 'seo', 'read', 'edit_others_posts',
			array( 'post_id' => $I + array( 'required' => true ) ),
			function ( $a ) {
				return TF_Plugin::instance()->module( 'seo_ai' )->ab_get_page( $a );
			},
			array( 'needs' => $seo )
		);

		$P['tf_seo_check'] = self::t( 'Score SEO values live', 'Scores draft values instantly without saving anything — use it to iterate on a title, description, focus keyword or slug until the score is high. With post_id it compares against the page as it is now (before → after, checks fixed/broken).', 'seo', 'read', 'edit_posts',
			array( 'post_id' => $I, 'title' => $S, 'description' => $S, 'focus_keyword' => $S, 'slug' => $S, 'content' => $S + array( 'description' => 'Only when scoring text that is not a saved page.' ) ),
			function ( $a ) {
				return TF_SEO_Live::check( $a );
			},
			array( 'needs' => $seo )
		);

		$P['tf_seo_propose'] = self::t( 'Propose SEO changes', 'Queues SEO field changes for a page (title, description, focus_keyword — up to 5 comma-separated, the first is the focus —, canonical, noindex, nofollow, og_title, og_description, og_image, schema_type: Article|BlogPosting|NewsArticle|WebPage|AboutPage|ContactPage|FAQPage|Service|Product|SoftwareApplication|Event|Course|VideoObject|none, schema_data: object with price, currency, area, category, os, start, end, location, provider, brand, sku, video_url, video_date, faq_show, faq: array of {q, a}). Returns the score before → after. Low-risk fields may auto-apply if the owner allowed it; otherwise they wait for approval.', 'seo', 'write', 'edit_posts',
			array( 'post_id' => $I + array( 'required' => true ), 'changes' => $OBJ + array( 'required' => true ), 'reason' => $S + array( 'required' => true ) ),
			function ( $a ) {
				return TF_Plugin::instance()->module( 'seo_ai' )->ab_propose( $a );
			},
			array( 'needs' => $seo )
		);

		$P['tf_seo_redirect'] = self::t( 'Propose a redirect', 'Queues a 301/302 redirect (e.g. for a broken or changed URL) for approval.', 'seo', 'write', 'manage_options',
			array( 'from' => $S + array( 'required' => true ), 'to' => $S + array( 'required' => true ), 'code' => $S + array( 'enum' => array( '301', '302', '307', '308' ) ), 'reason' => $S ),
			function ( $a ) {
				return TF_Plugin::instance()->module( 'seo_ai' )->ab_propose_redirect( $a );
			},
			array( 'needs' => $seo )
		);

		$P['tf_seo_proposals'] = self::t( 'SEO proposals and results', 'SEO proposals with status and score before → after (and the page’s current score once approved).', 'seo', 'read', 'edit_posts',
			array( 'status' => $S + array( 'enum' => array( 'pending', 'approved', 'rejected', 'reverted', '' ) ) ),
			function ( $a ) {
				return array_map(
					function ( $p ) {
						$o = TF_SEO_Proposals::export( $p );
						if ( 'post' === $p['type'] ) {
							$o['score_now'] = (int) get_post_meta( (int) $p['post_id'], '_tf_seo_score', true );
						}
						return $o;
					},
					array_slice( TF_SEO_Proposals::list_by_status( (string) ( $a['status'] ?? '' ), array( 'post', 'redirect' ) ), 0, 30 )
				);
			},
			array( 'needs' => $seo )
		);

		$P['tf_seo_404_log'] = self::t( '404 log', 'Missing pages visitors and crawlers hit: address, hit count, first/last seen, referrer and a suggested redirect target. Fix them with tf_seo_redirect.', 'seo', 'read', 'edit_others_posts',
			array( 'orderby' => $S + array( 'enum' => array( 'hits', 'last_seen' ) ), 'search' => $S, 'limit' => $I ),
			function ( $a ) {
				TF_SEO_404::maybe_install();
				$d = TF_SEO_404::rows( array( 'orderby' => (string) ( $a['orderby'] ?? 'hits' ), 'search' => (string) ( $a['search'] ?? '' ), 'limit' => self::int( $a, 'limit', 50, 1, 200 ) ) );
				$d['rows'] = array_map(
					function ( $r ) {
						$r['suggested_target'] = TF_SEO_404::suggest( $r['url'] );
						unset( $r['agent'] );
						return $r;
					},
					$d['rows']
				);
				$d['stats'] = TF_SEO_404::stats();
				return $d;
			},
			array(
				'needs' => function () {
					return TF_Settings::is_enabled( 'seo_404_monitor' ) && class_exists( 'TF_SEO_404' );
				},
			)
		);

		$P['tf_search_console'] = self::t( 'Google Search Console data', 'Clicks, impressions, click rate and average position from Google Search Console. Without url: site totals vs the previous period, top searches, top pages and page-2 "quick win" searches. With url: that page\'s totals and the searches it ranks for. With inspect=true and url: Google\'s index status for the page (indexed?, last crawl, Google\'s canonical, rich results).', 'seo', 'read', 'edit_others_posts',
			array( 'days' => $I + array( 'description' => '7–90, default 28' ), 'url' => $S, 'inspect' => $B ),
			function ( $a ) {
				try {
					if ( ! empty( $a['url'] ) && ! empty( $a['inspect'] ) ) {
						return TF_GSC::inspect( (string) $a['url'] );
					}
					if ( ! empty( $a['url'] ) ) {
						return TF_GSC::page( (string) $a['url'], (int) ( $a['days'] ?? 28 ) );
					}
					return TF_GSC::report( (int) ( $a['days'] ?? 28 ) );
				} catch ( Exception $e ) {
					return new WP_Error( 'tf_gsc', $e->getMessage() );
				}
			},
			array(
				'needs' => function () use ( $seo ) {
					return $seo() && class_exists( 'TF_GSC' ) && TF_GSC::ready();
				},
			)
		);

		$P['tf_indexnow_submit'] = self::t( 'Submit pages to IndexNow', 'Tells Bing, Yandex and other IndexNow engines that these URLs changed (new, updated or deleted pages). Published pages are already submitted automatically.', 'seo', 'write', 'manage_options',
			array( 'urls' => $ARR + array( 'required' => true ) ),
			function ( $a ) {
				$home = (string) wp_parse_url( home_url(), PHP_URL_HOST );
				$urls = array_values(
					array_filter(
						(array) $a['urls'],
						function ( $u ) use ( $home ) {
							return strtolower( (string) wp_parse_url( $u, PHP_URL_HOST ) ) === strtolower( $home );
						}
					)
				);
				return TF_IndexNow::submit( $urls, true );
			},
			array(
				'needs' => function () use ( $seo ) {
					return $seo() && class_exists( 'TF_IndexNow' ) && TF_SEO::setting( 'indexnow', true );
				},
			)
		);

		$P['tf_seo_import'] = self::t( 'Import SEO data from another plugin', 'Without source: what Yoast SEO, Rank Math, All in One SEO, SEOPress and Redirection have stored on this site. With source: copies titles, descriptions, keywords, canonicals, robots settings, social fields, term SEO and redirects into Terra Firma (the source data is only read).', 'seo', 'write', 'manage_options',
			array( 'source' => $S + array( 'enum' => array( 'yoast', 'rankmath', 'aioseo', 'seopress', 'redirection' ) ), 'overwrite' => $B ),
			function ( $a ) {
				require_once TF_DIR . 'includes/seo/class-tf-seo-import.php';
				if ( empty( $a['source'] ) ) {
					return TF_SEO_Import::detect();
				}
				$sum    = array( 'posts' => 0, 'terms' => 0, 'redirects' => 0, 'skipped' => 0 );
				$offset = 0;
				for ( $i = 0; $i < 200; $i++ ) {
					$r = TF_SEO_Import::run( (string) $a['source'], $offset, ! empty( $a['overwrite'] ) );
					foreach ( $sum as $k => $v ) {
						$sum[ $k ] += (int) ( $r[ $k ] ?? 0 );
					}
					$offset = $r['offset'];
					if ( $r['done'] ) {
						break;
					}
				}
				return $sum + array( 'done' => true );
			},
			array( 'needs' => $seo )
		);

		$T = $P + $T; // Performance and SEO tools are listed first.

		self::$tools = apply_filters( 'terra_firma_mcp_tools', $T );
		return self::$tools;
	}
}

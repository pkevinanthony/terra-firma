<?php
defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/forms/class-tf-forms-module.php';

class TF_Mod_Forms_Populate extends TF_Forms_Module {

	public $id   = 'forms_populate';
	public $wide = true;

	const AJAX = 'tf_gf_populate';

	/** Meta keys never shown, whatever a template asks for. */
	const SECRET = '/(pass|token|secret|session|auth|key|hash|nonce|capabilities|user_level)/i';

	public function title() {
		return __( 'Dynamic Choices & Values', 'terra-firma' );
	}

	public function description() {
		return __( 'Fill Gravity Forms choices and values from your site: posts or products, categories and other terms, users, or entries from another form. Filter them by what the visitor has already answered (pick a category, then see only its products) and they update live.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 'users_public', 'type' => 'checkbox', 'label' => __( 'Allow user lists in forms that logged-out visitors can see', 'terra-firma' ), 'default' => false, 'description' => __( 'Off: user-based choices only fill in for logged-in visitors. Email addresses and logins are never shown either way.', 'terra-firma' ) ),
			array( 'key' => 'entries_public', 'type' => 'checkbox', 'label' => __( 'Allow “Everyone’s entries” in forms that logged-out visitors can open', 'terra-firma' ), 'default' => false, 'description' => __( 'Off: on forms that don’t require login, “Everyone’s entries” only fills in for logged-in visitors, so strangers never see other people’s answers.', 'terra-firma' ) ),
			array( 'key' => 'max', 'type' => 'number', 'label' => __( 'Most choices a field can load', 'terra-firma' ), 'default' => 200 ),
			array(
				'key'         => 's_help',
				'type'        => 'section',
				'label'       => __( 'How to write filters and labels', 'terra-firma' ),
				'description' => __( 'Filters, one per line: property operator value, e.g. “tax:product_cat = {3}”, “meta:colour = Red”, “author = {user:ID}”, “4 = {2}” for entries (4 is a field in the source form). Operators: = != > < >= <= contains in. Labels and values are templates such as {post_title}, {meta:price}, {name}, {display_name} or {3} for an entry field.', 'terra-firma' ),
			),
		);
	}

	protected function card_note() {
		return __( 'Set it per field in the Advanced tab (Drop Down, Radio, Checkboxes, Multi Select, or Single Line/Hidden/Number/Paragraph for a value).', 'terra-firma' );
	}

	private static $choice_types = array( 'select', 'radio', 'checkbox', 'multiselect' );
	private static $value_types  = array( 'text', 'hidden', 'number', 'textarea', 'email', 'website', 'phone' );

	protected function hooks() {
		$types = array_merge( self::$choice_types, self::$value_types );
		TF_GF::field_setting(
			'tfPopSource',
			array(
				'label'   => __( 'Fill from (Terra Firma)', 'terra-firma' ),
				'type'    => 'select',
				'types'   => $types,
				'options' => array(
					''      => __( 'Nothing (normal field)', 'terra-firma' ),
					'post'  => __( 'Posts, pages or products', 'terra-firma' ),
					'term'  => __( 'Categories, tags or other terms', 'terra-firma' ),
					'user'  => __( 'Users', 'terra-firma' ),
					'entry' => __( 'Entries from a form', 'terra-firma' ),
				),
			)
		);
		TF_GF::field_setting( 'tfPopType', array( 'label' => __( 'Post type / taxonomy / role / form ID', 'terra-firma' ), 'types' => $types, 'placeholder' => 'product, product_cat, subscriber or 3' ) );
		TF_GF::field_setting( 'tfPopFilters', array( 'label' => __( 'Only where (one filter per line)', 'terra-firma' ), 'type' => 'textarea', 'types' => $types, 'placeholder' => "tax:product_cat = {3}\nmeta:in_stock = yes" ) );
		TF_GF::field_setting( 'tfPopLabel', array( 'label' => __( 'Choice label (or field value)', 'terra-firma' ), 'types' => $types, 'placeholder' => '{post_title}' ) );
		TF_GF::field_setting( 'tfPopValue', array( 'label' => __( 'Choice value', 'terra-firma' ), 'types' => self::$choice_types, 'placeholder' => '{ID}' ) );
		TF_GF::field_setting( 'tfPopOrder', array( 'label' => __( 'Order by', 'terra-firma' ), 'types' => $types, 'placeholder' => 'post_title asc' ) );
		TF_GF::field_setting(
			'tfPopScope',
			array(
				'label'   => __( 'Entries to use', 'terra-firma' ),
				'type'    => 'select',
				'types'   => $types,
				'options' => array(
					'mine' => __( 'Only the visitor’s own (logged-in) entries', 'terra-firma' ),
					'all'  => __( 'Everyone’s entries — only for data that’s fine to show publicly', 'terra-firma' ),
				),
				'help'    => __( 'Everyone’s entries shows other people’s answers to whoever fills in this form. On forms that don’t require login it only works for logged-in visitors unless you allow it in the module settings.', 'terra-firma' ),
			)
		);

		add_filter( 'gform_pre_render', array( $this, 'populate_form' ), 8 );
		add_filter( 'gform_pre_validation', array( $this, 'populate_form' ), 8 );
		add_filter( 'gform_pre_submission_filter', array( $this, 'populate_form' ), 8 );
		add_filter( 'gform_admin_pre_render', array( $this, 'populate_admin' ), 8 );
		add_filter( 'gform_get_form_filter', array( $this, 'form_script' ), 30, 2 );
		add_action( 'wp_ajax_' . self::AJAX, array( $this, 'ajax' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX, array( $this, 'ajax' ) );
	}

	/* ---------------- Rules ---------------- */

	private function filters( $field ) {
		$out = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) TF_GF::prop( $field, 'tfPopFilters' ) ) as $line ) {
			if ( preg_match( '/^\s*([A-Za-z0-9_:.\-]+)\s*(>=|<=|!=|=|>|<|contains|in)\s*(.*?)\s*$/i', $line, $m ) ) {
				$out[] = array( $m[1], strtolower( $m[2] ), $m[3] );
			}
		}
		return $out;
	}

	/** Form field IDs a field's filters depend on. */
	private function depends( $field ) {
		$ids = array();
		foreach ( $this->filters( $field ) as $f ) {
			preg_match_all( '/\{(\d+(?:\.\d+)?)\}/', $f[2], $m );
			$ids = array_merge( $ids, $m[1] );
		}
		return array_values( array_unique( $ids ) );
	}

	/** Swap {N} and {user:…} in a filter value. */
	private function fill( $value, $vals ) {
		return preg_replace_callback(
			'/\{(\d+(?:\.\d+)?|user:[a-z_]+)\}/',
			function ( $m ) use ( $vals ) {
				if ( 0 === strpos( $m[1], 'user:' ) ) {
					$u = wp_get_current_user();
					$p = substr( $m[1], 5 );
					return $u && $u->ID && in_array( $p, array( 'ID', 'display_name', 'first_name', 'last_name' ), true ) ? (string) $u->$p : '';
				}
				return isset( $vals[ $m[1] ] ) ? (string) $vals[ $m[1] ] : '';
			},
			(string) $value
		);
	}

	/** True when a filter value depends on an answer that isn't given yet. */
	private function waiting( $field, $vals ) {
		foreach ( $this->depends( $field ) as $id ) {
			if ( ! isset( $vals[ $id ] ) || '' === trim( (string) $vals[ $id ] ) ) {
				return true;
			}
		}
		return false;
	}

	/* ---------------- Fetching ---------------- */

	/** array( array( 'text' => …, 'value' => … ), … ) for a field and the answers so far. */
	public function items( $field, $form, $vals ) {
		$src = TF_GF::prop( $field, 'tfPopSource' );
		if ( ! $src || $this->waiting( $field, $vals ) ) {
			return array();
		}
		$limit = max( 1, min( 1000, (int) $this->get( 'max', 200 ) ) );
		$order = preg_split( '/\s+/', trim( (string) TF_GF::prop( $field, 'tfPopOrder', '' ) ) );
		$by    = isset( $order[0] ) ? sanitize_key( str_replace( ':', '__', $order[0] ) ) : '';
		$dir   = isset( $order[1] ) && 'desc' === strtolower( $order[1] ) ? 'DESC' : 'ASC';
		$type  = trim( (string) TF_GF::prop( $field, 'tfPopType', '' ) );
		$objs  = array();
		$filt  = array();
		foreach ( $this->filters( $field ) as $f ) {
			$filt[] = array( $f[0], $f[1], $this->fill( $f[2], $vals ) );
		}

		switch ( $src ) {
			case 'post':
				$objs = $this->posts( $type ? $type : 'post', $filt, $by, $dir, $limit );
				break;
			case 'term':
				$objs = $this->terms( $type ? $type : 'category', $filt, $by, $dir, $limit );
				break;
			case 'user':
				if ( is_user_logged_in() || $this->get( 'users_public', false ) ) {
					$objs = $this->users( $type, $filt, $by, $dir, $limit );
				}
				break;
			case 'entry':
				$scope = TF_GF::prop( $field, 'tfPopScope', 'mine' );
				if ( 'all' === $scope && empty( $form['requireLogin'] ) && ! is_user_logged_in() && ! $this->get( 'entries_public', false ) ) {
					break; // Public form, logged-out visitor: don't show other people's answers.
				}
				$objs = $this->entries( (int) $type, $filt, $by, $dir, $limit, $scope );
				break;
		}
		$defaults = array(
			'post'  => array( '{post_title}', '{ID}' ),
			'term'  => array( '{name}', '{term_id}' ),
			'user'  => array( '{display_name}', '{ID}' ),
			'entry' => array( '{id}', '{id}' ),
		);
		$ltpl = (string) TF_GF::prop( $field, 'tfPopLabel', $defaults[ $src ][0] );
		$vtpl = (string) TF_GF::prop( $field, 'tfPopValue', $defaults[ $src ][1] );
		$out  = array();
		$seen = array();
		foreach ( $objs as $o ) {
			$text  = trim( $this->render( $ltpl, $src, $o ) );
			$value = trim( $this->render( $vtpl, $src, $o ) );
			if ( '' === $text || isset( $seen[ $value . '|' . $text ] ) ) {
				continue;
			}
			$seen[ $value . '|' . $text ] = true;
			$out[]                        = array(
				'text'  => $text,
				'value' => '' === $value ? $text : $value,
			);
		}
		return $out;
	}

	private function compare_meta( $op ) {
		$map = array(
			'='        => '=',
			'!='       => '!=',
			'>'        => '>',
			'<'        => '<',
			'>='       => '>=',
			'<='       => '<=',
			'contains' => 'LIKE',
			'in'       => 'IN',
		);
		return isset( $map[ $op ] ) ? $map[ $op ] : '=';
	}

	private function list_value( $op, $v ) {
		return 'in' === $op ? array_filter( array_map( 'trim', explode( ',', $v ) ), 'strlen' ) : $v;
	}

	private function posts( $type, $filters, $by, $dir, $limit ) {
		$types = array_filter( array_map( 'sanitize_key', explode( ',', $type ) ) );
		foreach ( $types as $t ) {
			$o = get_post_type_object( $t );
			if ( ! $o || ! $o->public ) {
				return array(); // Only public content.
			}
		}
		$args = array(
			'post_type'           => $types,
			'post_status'         => 'publish',
			'posts_per_page'      => $limit,
			'no_found_rows'       => true,
			'ignore_sticky_posts' => true,
			'suppress_filters'    => false,
			'has_password'        => false,
			'meta_query'          => array(), // phpcs:ignore WordPress.DB.SlowDBQuery
			'tax_query'           => array(), // phpcs:ignore WordPress.DB.SlowDBQuery
		);
		foreach ( $filters as $f ) {
			list( $prop, $op, $v ) = $f;
			if ( 0 === strpos( $prop, 'meta:' ) ) {
				$key = substr( $prop, 5 );
				if ( '_' === substr( $key, 0, 1 ) && ! in_array( $key, array( '_price', '_sku', '_stock_status', '_regular_price', '_sale_price' ), true ) ) {
					continue;
				}
				$args['meta_query'][] = array(
					'key'     => $key,
					'value'   => $this->list_value( $op, $v ),
					'compare' => $this->compare_meta( $op ),
					'type'    => is_numeric( $v ) && in_array( $op, array( '>', '<', '>=', '<=' ), true ) ? 'NUMERIC' : 'CHAR',
				);
			} elseif ( 0 === strpos( $prop, 'tax:' ) ) {
				$terms                = $this->list_value( 'in', $v );
				$args['tax_query'][] = array(
					'taxonomy' => sanitize_key( substr( $prop, 4 ) ),
					'field'    => count( array_filter( (array) $terms, 'is_numeric' ) ) === count( (array) $terms ) ? 'term_id' : 'slug',
					'terms'    => $terms,
					'operator' => '!=' === $op ? 'NOT IN' : 'IN',
				);
			} elseif ( in_array( $prop, array( 'ID', 'id' ), true ) ) {
				$args[ '!=' === $op ? 'post__not_in' : 'post__in' ] = array_map( 'intval', (array) $this->list_value( 'in', $v ) );
			} elseif ( in_array( $prop, array( 'author', 'post_author' ), true ) ) {
				$args[ '!=' === $op ? 'author__not_in' : 'author__in' ] = array_map( 'intval', (array) $this->list_value( 'in', $v ) );
			} elseif ( in_array( $prop, array( 'parent', 'post_parent' ), true ) ) {
				$args['post_parent'] = (int) $v;
			} elseif ( in_array( $prop, array( 'post_title', 'title' ), true ) && 'contains' === $op ) {
				$args['s'] = $v;
			} elseif ( in_array( $prop, array( 'post_name', 'slug' ), true ) ) {
				$args['post_name__in'] = (array) $this->list_value( 'in', $v );
			}
		}
		if ( $by ) {
			if ( 0 === strpos( $by, 'meta__' ) ) {
				$args['meta_key'] = substr( $by, 6 ); // phpcs:ignore WordPress.DB.SlowDBQuery
				$args['orderby']  = 'meta_value';
			} else {
				$args['orderby'] = 'id' === $by ? 'ID' : str_replace( 'post_', '', $by );
			}
			$args['order'] = $dir;
		} else {
			$args['orderby'] = 'title';
			$args['order']   = 'ASC';
		}
		return ( new WP_Query( $args ) )->posts;
	}

	private function terms( $tax, $filters, $by, $dir, $limit ) {
		$t = get_taxonomy( sanitize_key( $tax ) );
		if ( ! $t || ! $t->public ) {
			return array();
		}
		$args = array(
			'taxonomy'   => $t->name,
			'hide_empty' => false,
			'number'     => $limit,
			'orderby'    => $by ? $by : 'name',
			'order'      => $dir,
			'meta_query' => array(), // phpcs:ignore WordPress.DB.SlowDBQuery
		);
		foreach ( $filters as $f ) {
			list( $prop, $op, $v ) = $f;
			if ( 'parent' === $prop ) {
				$args['parent'] = is_numeric( $v ) ? (int) $v : ( ( $p = get_term_by( 'slug', $v, $t->name ) ) ? $p->term_id : -1 ); // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition
			} elseif ( 'hide_empty' === $prop ) {
				$args['hide_empty'] = TF_GF_Expr::truthy( $v );
			} elseif ( in_array( $prop, array( 'name', 'slug' ), true ) && 'contains' === $op ) {
				$args['name__like'] = $v;
			} elseif ( in_array( $prop, array( 'slug' ), true ) ) {
				$args['slug'] = (array) $this->list_value( 'in', $v );
			} elseif ( in_array( $prop, array( 'term_id', 'ID', 'id' ), true ) ) {
				$args[ '!=' === $op ? 'exclude' : 'include' ] = array_map( 'intval', (array) $this->list_value( 'in', $v ) );
			} elseif ( 0 === strpos( $prop, 'meta:' ) && '_' !== substr( $prop, 5, 1 ) ) {
				$args['meta_query'][] = array(
					'key'     => substr( $prop, 5 ),
					'value'   => $this->list_value( $op, $v ),
					'compare' => $this->compare_meta( $op ),
				);
			}
		}
		$terms = get_terms( $args );
		return is_wp_error( $terms ) ? array() : $terms;
	}

	private function users( $role, $filters, $by, $dir, $limit ) {
		$args = array(
			'number'     => $limit,
			'orderby'    => $by ? $by : 'display_name',
			'order'      => $dir,
			'fields'     => 'all',
			'meta_query' => array(), // phpcs:ignore WordPress.DB.SlowDBQuery
		);
		if ( '' !== $role ) {
			$args['role__in'] = array_map( 'sanitize_key', explode( ',', $role ) );
		}
		foreach ( $filters as $f ) {
			list( $prop, $op, $v ) = $f;
			if ( 'role' === $prop ) {
				$args['role__in'] = array_map( 'sanitize_key', (array) $this->list_value( 'in', $v ) );
			} elseif ( in_array( $prop, array( 'ID', 'id' ), true ) ) {
				$args[ '!=' === $op ? 'exclude' : 'include' ] = array_map( 'intval', (array) $this->list_value( 'in', $v ) );
			} elseif ( 0 === strpos( $prop, 'meta:' ) && ! preg_match( self::SECRET, $prop ) && '_' !== substr( $prop, 5, 1 ) ) {
				$args['meta_query'][] = array(
					'key'     => substr( $prop, 5 ),
					'value'   => $this->list_value( $op, $v ),
					'compare' => $this->compare_meta( $op ),
				);
			}
		}
		return get_users( $args );
	}

	private function entries( $form_id, $filters, $by, $dir, $limit, $scope ) {
		if ( ! $form_id || ! GFAPI::form_id_exists( $form_id ) ) {
			return array();
		}
		$criteria = array(
			'status'        => 'active',
			'field_filters' => array( 'mode' => 'all' ),
		);
		if ( 'all' !== $scope ) {
			if ( ! is_user_logged_in() ) {
				return array();
			}
			$criteria['field_filters'][] = array(
				'key'   => 'created_by',
				'value' => get_current_user_id(),
			);
		}
		$ops = array(
			'='        => 'is',
			'!='       => 'isnot',
			'>'        => '>',
			'<'        => '<',
			'contains' => 'contains',
			'in'       => 'in',
		);
		foreach ( $filters as $f ) {
			list( $prop, $op, $v ) = $f;
			if ( preg_match( '/^\d+(\.\d+)?$/', $prop ) || in_array( $prop, array( 'id', 'date_created', 'is_starred', 'is_read' ), true ) ) {
				$criteria['field_filters'][] = array(
					'key'      => $prop,
					'operator' => isset( $ops[ $op ] ) ? $ops[ $op ] : 'is',
					'value'    => $this->list_value( $op, $v ),
				);
			}
		}
		$sorting = array(
			'key'        => $by ? str_replace( '__', '.', $by ) : 'id',
			'direction'  => $dir,
			'is_numeric' => true,
		);
		$entries = GFAPI::get_entries( $form_id, $criteria, $sorting, array( 'offset' => 0, 'page_size' => $limit ) );
		return is_wp_error( $entries ) ? array() : $entries;
	}

	/* ---------------- Templates ---------------- */

	private function render( $tpl, $src, $o ) {
		return preg_replace_callback(
			'/\{([A-Za-z0-9_:.\-]+)\}/',
			function ( $m ) use ( $src, $o ) {
				return wp_strip_all_tags( (string) $this->prop( $src, $o, $m[1] ) );
			},
			$tpl
		);
	}

	private function prop( $src, $o, $p ) {
		switch ( $src ) {
			case 'post':
				if ( 0 === strpos( $p, 'meta:' ) ) {
					$k = substr( $p, 5 );
					if ( preg_match( self::SECRET, $k ) || ( '_' === $k[0] && ! in_array( $k, array( '_price', '_sku', '_stock_status', '_regular_price', '_sale_price' ), true ) ) ) {
						return '';
					}
					$v = get_post_meta( $o->ID, $k, true );
					return is_scalar( $v ) ? $v : '';
				}
				if ( 0 === strpos( $p, 'tax:' ) ) {
					$t = get_the_terms( $o, sanitize_key( substr( $p, 4 ) ) );
					return is_array( $t ) ? implode( ', ', wp_list_pluck( $t, 'name' ) ) : '';
				}
				if ( 'permalink' === $p ) {
					return get_permalink( $o );
				}
				if ( 'price' === $p && function_exists( 'wc_get_product' ) ) {
					$pr = wc_get_product( $o->ID );
					return $pr ? $pr->get_price() : '';
				}
				if ( in_array( $p, array( 'ID', 'post_title', 'post_name', 'post_excerpt', 'post_date', 'post_type', 'post_parent', 'menu_order' ), true ) ) {
					return $o->$p;
				}
				return '';
			case 'term':
				if ( 0 === strpos( $p, 'meta:' ) ) {
					$k = substr( $p, 5 );
					if ( preg_match( self::SECRET, $k ) || '_' === $k[0] ) {
						return '';
					}
					$v = get_term_meta( $o->term_id, $k, true );
					return is_scalar( $v ) ? $v : '';
				}
				return in_array( $p, array( 'term_id', 'name', 'slug', 'description', 'count', 'parent', 'taxonomy' ), true ) ? $o->$p : '';
			case 'user':
				if ( 0 === strpos( $p, 'meta:' ) ) {
					$k = substr( $p, 5 );
					if ( preg_match( self::SECRET, $k ) || '_' === $k[0] || false !== strpos( $k, 'email' ) ) {
						return '';
					}
					$v = get_user_meta( $o->ID, $k, true );
					return is_scalar( $v ) ? $v : '';
				}
				// Never: user_email, user_login, user_pass, activation keys.
				return in_array( $p, array( 'ID', 'display_name', 'first_name', 'last_name', 'nickname', 'user_nicename' ), true ) ? $o->$p : '';
			case 'entry':
				if ( 'id' === $p || 'date_created' === $p ) {
					return rgar( $o, $p );
				}
				if ( preg_match( '/^\d+(\.\d+)?$/', $p ) ) {
					return TF_GF_Expr::clean( rgar( $o, $p ) );
				}
				return '';
		}
		return '';
	}

	/* ---------------- Applying to the form ---------------- */

	private function current_values( $form ) {
		$vals = array();
		foreach ( $form['fields'] as $f ) {
			foreach ( $this->depends( $f ) as $id ) {
				$v = rgpost( 'input_' . str_replace( '.', '_', $id ) );
				if ( null === $v ) {
					$fld = GFAPI::get_field( $form, (int) $id );
					$v   = $fld ? $fld->get_value_default_if_empty( '' ) : '';
				}
				$vals[ $id ] = is_array( $v ) ? implode( ',', array_map( array( 'TF_GF_Expr', 'clean' ), $v ) ) : TF_GF_Expr::clean( $v );
			}
		}
		return $vals;
	}

	private function apply( $field, $items ) {
		if ( in_array( $field->type, self::$choice_types, true ) ) {
			$choices = array();
			foreach ( $items as $it ) {
				$choices[] = array(
					'text'       => $it['text'],
					'value'      => $it['value'],
					'isSelected' => false,
					'price'      => '',
				);
			}
			$field->choices          = $choices;
			$field->enableChoiceValue = true;
			if ( 'checkbox' === $field->type ) {
				$inputs = array();
				$n      = 0;
				foreach ( $choices as $c ) {
					$n++;
					if ( 0 === $n % 10 ) {
						$n++; // Gravity Forms skips input IDs ending in 0.
					}
					$inputs[] = array(
						'id'    => $field->id . '.' . $n,
						'label' => $c['text'],
						'name'  => '',
					);
				}
				$field->inputs = $inputs;
			}
		} elseif ( $items ) {
			$field->defaultValue = $items[0]['text'];
		}
	}

	public function populate_form( $form ) {
		if ( ! is_array( $form ) || empty( $form['fields'] ) ) {
			return $form;
		}
		$vals = null;
		foreach ( $form['fields'] as $f ) {
			if ( ! TF_GF::prop( $f, 'tfPopSource' ) ) {
				continue;
			}
			if ( null === $vals ) {
				$vals = $this->current_values( $form );
			}
			$this->apply( $f, $this->items( $f, $form, $vals ) );
		}
		return $form;
	}

	public function populate_admin( $form ) {
		return $form; // The editor and entry screens keep the field's own choices.
	}

	/* ---------------- Live updates ---------------- */

	public function form_script( $html, $form ) {
		if ( ! is_array( $form ) || empty( $form['fields'] ) ) {
			return $html;
		}
		$deps = array();
		foreach ( $form['fields'] as $f ) {
			if ( TF_GF::prop( $f, 'tfPopSource' ) && $this->depends( $f ) ) {
				$deps[ $f->id ] = $this->depends( $f );
			}
		}
		if ( ! $deps ) {
			return $html;
		}
		TF_GF::asset( 'tf-gf-populate', self::js() );
		return $html . '<script>window.tfGfPop=window.tfGfPop||{url:' . wp_json_encode( admin_url( 'admin-ajax.php' ) ) . ',forms:{}};window.tfGfPop.forms[' . (int) $form['id'] . ']=' . wp_json_encode( $deps ) . ';</script>';
	}

	public function ajax() {
		$fid   = isset( $_POST['form_id'] ) ? absint( $_POST['form_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- public, read-only lookup driven by the form's own settings.
		$field = isset( $_POST['field_id'] ) ? absint( $_POST['field_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$raw   = isset( $_POST['values'] ) && is_array( $_POST['values'] ) ? wp_unslash( $_POST['values'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
		$form  = $fid ? GFAPI::get_form( $fid ) : null;
		if ( ! $form || empty( $form['is_active'] ) || ! empty( $form['is_trash'] ) ) {
			wp_send_json_error( null, 404 );
		}
		$f = GFAPI::get_field( $form, $field );
		if ( ! $f || ! TF_GF::prop( $f, 'tfPopSource' ) ) {
			wp_send_json_error( null, 404 );
		}
		if ( ! empty( $form['requireLogin'] ) && ! is_user_logged_in() ) {
			wp_send_json_error( null, 403 );
		}
		$vals = array();
		foreach ( $this->depends( $f ) as $id ) {
			$vals[ $id ] = isset( $raw[ $id ] ) ? sanitize_text_field( is_array( $raw[ $id ] ) ? implode( ',', $raw[ $id ] ) : $raw[ $id ] ) : '';
		}
		$items = $this->items( $f, $form, $vals );
		$this->apply( $f, $items );
		$value = in_array( $f->type, self::$value_types, true ) ? ( $items ? $items[0]['text'] : '' ) : '';
		$html  = GFCommon::get_field_input( $f, $value, 0, $fid, $form );
		wp_send_json_success(
			array(
				'html'  => $html,
				'value' => $value,
				'count' => count( $items ),
			)
		);
	}

	private static function js() {
		return <<<'JS'
(function(){var P=window.tfGfPop;if(!P){return;}var timers={};
function val(form,id){var out=[];form.querySelectorAll('[name="input_'+id+'"],[name="input_'+id+'[]"],[name^="input_'+id+'."]').forEach(function(el){if((el.type==='checkbox'||el.type==='radio')&&!el.checked){return;}
if(el.tagName==='SELECT'&&el.multiple){Array.prototype.forEach.call(el.selectedOptions,function(o){out.push(o.value);});return;}if(String(el.value)!==''){out.push(el.value);}});return out.join(',');}
function refresh(fid,target){var form=document.getElementById('gform_'+fid),box=document.getElementById('field_'+fid+'_'+target);if(!form||!box){return;}
var body=new URLSearchParams();body.set('action','tf_gf_populate');body.set('form_id',fid);body.set('field_id',target);(P.forms[fid][target]||[]).forEach(function(id){body.set('values['+id+']',val(form,id));});
box.classList.add('tf-pop-loading');fetch(P.url,{method:'POST',body:body,credentials:'same-origin'}).then(function(r){return r.json();}).then(function(j){box.classList.remove('tf-pop-loading');if(!j||!j.success){return;}
var cont=box.querySelector('.ginput_container');if(!cont){return;}var tmp=document.createElement('div');tmp.innerHTML=j.data.html;var fresh=tmp.querySelector('.ginput_container')||tmp.firstElementChild;if(fresh){cont.replaceWith(fresh);}
var first=box.querySelector('input,select,textarea');if(first){first.dispatchEvent(new Event('change',{bubbles:true}));}if(window.jQuery){jQuery(document).trigger('tf_gf_populated',[fid,target]);}}).catch(function(){box.classList.remove('tf-pop-loading');});}
function onChange(e){var form=e.target.closest&&e.target.closest('form[id^=gform_]');if(!form){return;}var fid=form.id.replace('gform_',''),deps=P.forms[fid];if(!deps){return;}var m=/^input_(\d+)/.exec(e.target.name||'');if(!m){return;}
Object.keys(deps).forEach(function(target){if(deps[target].some(function(d){return d.split('.')[0]===m[1];})){clearTimeout(timers[fid+'_'+target]);timers[fid+'_'+target]=setTimeout(function(){refresh(fid,target);},e.type==='input'?400:50);}});}
document.addEventListener('change',onChange);document.addEventListener('input',function(e){if(e.target.tagName!=='SELECT'&&e.target.type!=='checkbox'&&e.target.type!=='radio'){onChange(e);}});})();
JS;
	}
}

return new TF_Mod_Forms_Populate();

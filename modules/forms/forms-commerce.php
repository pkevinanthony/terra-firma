<?php
defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/forms/class-tf-forms-module.php';

class TF_Mod_Forms_Commerce extends TF_Forms_Module {

	public $id   = 'forms_commerce';
	public $wide = true;

	public function title() {
		return __( 'Form Pricing & Payments', 'terra-firma' );
	}

	public function description() {
		return __( 'More power for Gravity Forms product forms: prices that change with other answers or quantities (including price per word), formulas with if/min/max/round and dates, limited stock with “X left” and sold-out choices, minimum/maximum for name-your-price fields, and tax and discount lines with live subtotals.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 'left_text', 'type' => 'text', 'label' => __( 'Stock label (%d = number left)', 'terra-firma' ), 'default' => __( '%d left', 'terra-firma' ) ),
			array( 'key' => 'sold_text', 'type' => 'text', 'label' => __( 'Sold-out label', 'terra-firma' ), 'default' => __( 'Sold out', 'terra-firma' ) ),
			array(
				'key'         => 's_help',
				'type'        => 'section',
				'label'       => __( 'Writing rules and formulas', 'terra-firma' ),
				'description' => __( 'Refer to answers by field ID in braces, e.g. {3} or {4.3}. Compare with = != > >= < <= contains, join with AND / OR / NOT, and use if(), min(), max(), round(), ceil(), floor(), words(), days(), today(). In price rules, {quantity} is the product’s quantity and {base} its normal price.', 'terra-firma' ),
			),
		);
	}

	protected function card_note() {
		return __( 'Price rules, formulas, stock and price limits are in each field’s Advanced tab; tax and discount are in the form’s Settings → “Tax & discount (Terra Firma)”. Put {tf_subtotal}, {tf_discount}, {tf_tax} in an HTML field to show live amounts.', 'terra-firma' );
	}

	protected function hooks() {
		// The form editor keys product settings by input type (singleproduct, select…), not by "product".
		$product_types = array( 'singleproduct', 'hiddenproduct' );
		$choice_types  = array( 'radio', 'select', 'checkbox', 'multiselect' );

		TF_GF::field_setting(
			'tfPriceRules',
			array(
				'label'       => __( 'Price rules (Terra Firma)', 'terra-firma' ),
				'type'        => 'textarea',
				'types'       => $product_types,
				'placeholder' => "{3} = \"Student\" => 25\n{quantity} >= 10 => {base} * 0.9\n{base} + max(0, words({5}) - 100) * 0.10",
				'help'        => __( 'For single and hidden products. One rule per line, “condition => price”, first match wins; a line without “=>” is the price otherwise.', 'terra-firma' ),
			)
		);
		TF_GF::field_setting(
			'tfFormula',
			array(
				'label'       => __( 'Advanced formula (Terra Firma)', 'terra-firma' ),
				'type'        => 'textarea',
				'types'       => array( 'number' ),
				'placeholder' => 'if({3} > 100, round({3} * 0.95, 2), {3})',
				'help'        => __( 'Calculates this field from other answers. Visitors can’t edit it.', 'terra-firma' ),
			)
		);
		TF_GF::field_setting( 'tfPriceMin', array( 'label' => __( 'Lowest price allowed (Terra Firma)', 'terra-firma' ), 'type' => 'number', 'types' => array( 'price' ) ) );
		TF_GF::field_setting( 'tfPriceMax', array( 'label' => __( 'Highest price allowed', 'terra-firma' ), 'type' => 'number', 'types' => array( 'price' ) ) );
		TF_GF::field_setting(
			'tfStock',
			array(
				'label'       => __( 'Stock (Terra Firma)', 'terra-firma' ),
				'type'        => 'textarea',
				'types'       => array_merge( $choice_types, $product_types ),
				'placeholder' => "20\nor per choice:\nMorning = 12\nAfternoon = 8",
				'help'        => __( 'A single number limits the product (or each choice). Lines “Choice = number” set each choice. Counted from entries that aren’t trashed or spam; on forms that take payment, only paid entries count (pending ones hold stock for an hour).', 'terra-firma' ),
			)
		);
		TF_GF::field_setting( 'tfStockShow', array( 'label' => __( 'Show how many are left', 'terra-firma' ), 'type' => 'checkbox', 'types' => array_merge( $choice_types, $product_types ) ) );

		TF_GF::form_section(
			__( 'Tax & discount (Terra Firma)', 'terra-firma' ),
			array(
				array( 'name' => 'tfTaxRate', 'type' => 'text', 'label' => __( 'Tax rate (%)', 'terra-firma' ), 'description' => __( 'Added to the products after any discount. Shipping isn’t taxed.', 'terra-firma' ) ),
				array( 'name' => 'tfTaxLabel', 'type' => 'text', 'label' => __( 'Tax line name', 'terra-firma' ), 'default_value' => __( 'Tax', 'terra-firma' ) ),
				array( 'name' => 'tfDiscount', 'type' => 'text', 'label' => __( 'Discount', 'terra-firma' ), 'description' => __( 'An amount (10) or a percentage (15%).', 'terra-firma' ) ),
				array( 'name' => 'tfDiscountLabel', 'type' => 'text', 'label' => __( 'Discount line name', 'terra-firma' ), 'default_value' => __( 'Discount', 'terra-firma' ) ),
				array( 'name' => 'tfDiscountWhen', 'type' => 'text', 'label' => __( 'Only when (optional rule)', 'terra-firma' ), 'description' => __( 'e.g. {quantity_total} >= 5 or {4} = "Member"', 'terra-firma' ) ),
			)
		);

		add_filter( 'gform_pre_render', array( $this, 'pre_render' ), 25 );
		add_filter( 'gform_pre_validation', array( $this, 'apply_server' ), 5 );
		add_filter( 'gform_pre_submission_filter', array( $this, 'apply_server' ), 5 );
		add_filter( 'gform_field_validation', array( $this, 'validate' ), 25, 4 );
		add_filter( 'gform_field_choice_markup_pre_render', array( $this, 'choice_markup' ), 20, 4 );
		add_filter( 'gform_field_content', array( $this, 'field_content' ), 25, 5 );
		add_filter( 'gform_product_info', array( $this, 'product_info' ), 20, 3 );
		add_filter( 'gform_get_form_filter', array( $this, 'form_script' ), 25, 2 );
		add_filter( 'gform_replace_merge_tags', array( $this, 'merge_tags' ), 20, 3 );
	}

	/* ---------------- Helpers ---------------- */

	private function rules( $raw ) {
		$out = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $raw ) as $line ) {
			$line = trim( $line );
			if ( '' === $line || 0 === strpos( $line, '#' ) ) {
				continue;
			}
			$parts = explode( '=>', $line, 2 );
			$out[] = 2 === count( $parts ) ? array( trim( $parts[0] ), trim( $parts[1] ) ) : array( null, $line );
		}
		return $out;
	}

	private function base_price( $field ) {
		return GFCommon::to_number( $field->basePrice );
	}

	private function quantity_of( $form, $field ) {
		foreach ( $form['fields'] as $f ) {
			if ( 'quantity' === $f->type && (int) $f->productField === (int) $field->id ) {
				return (float) GFCommon::to_number( rgpost( 'input_' . $f->id ) );
			}
		}
		if ( $field->disableQuantity ) {
			return 1.0;
		}
		$q = rgpost( 'input_' . $field->id . '_3' );
		return null === $q ? 1.0 : (float) GFCommon::to_number( $q );
	}

	private function rule_price( $form, $field ) {
		$rules = $this->rules( TF_GF::prop( $field, 'tfPriceRules' ) );
		if ( ! $rules ) {
			return null;
		}
		$get = TF_GF_Expr::post_resolver(
			$form,
			array(
				'quantity' => $this->quantity_of( $form, $field ),
				'base'     => $this->base_price( $field ),
			)
		);
		foreach ( $rules as $r ) {
			if ( null === $r[0] || TF_GF_Expr::truthy( TF_GF_Expr::evaluate( $r[0], $get ) ) ) {
				$v = TF_GF_Expr::evaluate( $r[1], $get );
				return null === $v ? null : max( 0, round( TF_GF_Expr::num( $v ), 2 ) );
			}
		}
		return null;
	}

	private function money( $n ) {
		return GFCommon::to_money( $n );
	}

	/* ---------------- Server: prices and formulas ---------------- */

	public function apply_server( $form ) {
		if ( ! is_array( $form ) || empty( $form['fields'] ) || ! rgpost( 'is_submit_' . $form['id'] ) ) {
			return $form;
		}
		// Formulas first (prices may use them). Run twice so formulas can use other formulas.
		for ( $pass = 0; $pass < 2; $pass++ ) {
			foreach ( $form['fields'] as $f ) {
				$src = TF_GF::prop( $f, 'tfFormula' );
				if ( $src && 'number' === $f->type ) {
					$v = TF_GF_Expr::evaluate( $src, TF_GF_Expr::post_resolver( $form ) );
					if ( null !== $v ) {
						$_POST[ 'input_' . $f->id ] = (string) round( TF_GF_Expr::num( $v ), 6 ); // phpcs:ignore WordPress.Security.NonceVerification
					}
				}
			}
		}
		foreach ( $form['fields'] as $f ) {
			if ( 'product' !== $f->type || ! in_array( $f->inputType, array( 'singleproduct', 'hiddenproduct' ), true ) ) {
				continue;
			}
			$price = $this->rule_price( $form, $f );
			if ( null !== $price ) {
				$f->basePrice                       = $this->money( $price );
				$_POST[ 'input_' . $f->id . '_2' ] = $this->money( $price ); // phpcs:ignore WordPress.Security.NonceVerification
			}
		}
		return $form;
	}

	public function product_info( $info, $form, $entry ) {
		if ( ! is_array( $info ) || empty( $info['products'] ) ) {
			return $info;
		}
		// Prices from rules, worked out from the saved entry (the posted price can't be trusted).
		$get_entry = TF_GF_Expr::entry_resolver( $form, $entry );
		foreach ( $form['fields'] as $f ) {
			if ( 'product' !== $f->type || ! isset( $info['products'][ $f->id ] ) || ! TF_GF::prop( $f, 'tfPriceRules' ) ) {
				continue;
			}
			$qty = (float) GFCommon::to_number( $info['products'][ $f->id ]['quantity'] );
			$get = function ( $id ) use ( $get_entry, $qty, $f ) {
				if ( 'quantity' === $id ) {
					return $qty;
				}
				if ( 'base' === $id ) {
					return $this->base_price( $f );
				}
				return $get_entry( $id );
			};
			foreach ( $this->rules( TF_GF::prop( $f, 'tfPriceRules' ) ) as $r ) {
				if ( null === $r[0] || TF_GF_Expr::truthy( TF_GF_Expr::evaluate( $r[0], $get ) ) ) {
					$v = TF_GF_Expr::evaluate( $r[1], $get );
					if ( null !== $v ) {
						$info['products'][ $f->id ]['price'] = $this->money( max( 0, round( TF_GF_Expr::num( $v ), 2 ) ) );
					}
					break;
				}
			}
		}
		// Tax and discount lines.
		unset( $info['products']['tf_discount'], $info['products']['tf_tax'] );
		$sub = 0.0;
		$qty = 0.0;
		foreach ( $info['products'] as $p ) {
			$line = GFCommon::to_number( $p['price'] );
			foreach ( (array) rgar( $p, 'options' ) as $o ) {
				$line += GFCommon::to_number( rgar( $o, 'price' ) );
			}
			$sub += $line * (float) GFCommon::to_number( $p['quantity'] );
			$qty += (float) GFCommon::to_number( $p['quantity'] );
		}
		list( $discount, $tax ) = $this->adjustments( $form, $sub, $qty, $get_entry );
		if ( $discount > 0 ) {
			$info['products']['tf_discount'] = array(
				'name'     => TF_GF::form_prop( $form, 'tfDiscountLabel', __( 'Discount', 'terra-firma' ) ),
				'price'    => $this->money( -$discount ),
				'quantity' => 1,
				'options'  => array(),
			);
		}
		if ( $tax > 0 ) {
			$info['products']['tf_tax'] = array(
				'name'     => TF_GF::form_prop( $form, 'tfTaxLabel', __( 'Tax', 'terra-firma' ) ),
				'price'    => $this->money( $tax ),
				'quantity' => 1,
				'options'  => array(),
			);
		}
		return $info;
	}

	/** array( discount, tax ) for a products subtotal. */
	private function adjustments( $form, $sub, $qty, $get ) {
		$discount = 0.0;
		$d        = trim( (string) TF_GF::form_prop( $form, 'tfDiscount', '' ) );
		$when     = trim( (string) TF_GF::form_prop( $form, 'tfDiscountWhen', '' ) );
		$getq     = function ( $id ) use ( $get, $qty, $sub ) {
			if ( 'quantity_total' === $id ) {
				return $qty;
			}
			if ( 'subtotal' === $id ) {
				return $sub;
			}
			return $get( $id );
		};
		if ( '' !== $d && ( '' === $when || TF_GF_Expr::truthy( TF_GF_Expr::evaluate( $when, $getq ) ) ) ) {
			$n        = (float) GFCommon::to_number( rtrim( $d, '% ' ) );
			$discount = '%' === substr( $d, -1 ) ? $sub * $n / 100 : $n;
			$discount = round( min( max( 0, $discount ), $sub ), 2 );
		}
		$rate = (float) GFCommon::to_number( TF_GF::form_prop( $form, 'tfTaxRate', 0 ) );
		$tax  = $rate > 0 ? round( ( $sub - $discount ) * $rate / 100, 2 ) : 0.0;
		return array( $discount, $tax );
	}

	/* ---------------- Stock ---------------- */

	private function stock_map( $field ) {
		$raw = trim( (string) TF_GF::prop( $field, 'tfStock', '' ) );
		if ( '' === $raw ) {
			return null;
		}
		if ( is_numeric( $raw ) ) {
			return array( '*' => (int) $raw );
		}
		$map = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $raw ) as $line ) {
			if ( preg_match( '/^(.+?)\s*=\s*(\d+)\s*$/', trim( $line ), $m ) ) {
				$map[ strtolower( trim( $m[1] ) ) ] = (int) $m[2];
			} elseif ( is_numeric( trim( $line ) ) ) {
				$map['*'] = (int) trim( $line );
			}
		}
		return $map ? $map : null;
	}

	/** How many of each choice (lowercased value or text) have been taken; '*' = the whole field. */
	private function used( $form, $field ) {
		static $cache = array();
		$key = $form['id'] . ':' . $field->id;
		if ( isset( $cache[ $key ] ) ) {
			return $cache[ $key ];
		}
		global $wpdb;
		$meta  = GFFormsModel::get_entry_meta_table_name();
		$table = GFFormsModel::get_entry_table_name();
		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				// Entries without a payment always count. Paid ones count. Pending ones count for an hour (the visitor
				// may still be paying), then stop holding stock. Failed, cancelled, refunded or voided ones never count.
				"SELECT m.entry_id, m.meta_key, m.meta_value FROM {$meta} m INNER JOIN {$table} e ON e.id = m.entry_id WHERE e.form_id = %d AND e.status = 'active' AND ( e.payment_status IS NULL OR e.payment_status = '' OR e.payment_status IN ('Paid','Active','Authorized','Approved','Completed') OR ( e.payment_status IN ('Pending','Processing') AND e.date_created > %s ) ) AND ( m.meta_key = %s OR m.meta_key LIKE %s )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$form['id'],
				gmdate( 'Y-m-d H:i:s', time() - (int) apply_filters( 'tf_gf_stock_pending_hold', HOUR_IN_SECONDS ) ),
				(string) $field->id,
				$wpdb->esc_like( $field->id . '.' ) . '%'
			),
			ARRAY_A
		);
		$by_entry = array();
		foreach ( (array) $rows as $r ) {
			$by_entry[ $r['entry_id'] ][ $r['meta_key'] ] = $r['meta_value'];
		}
		$used = array( '*' => 0 );
		foreach ( $by_entry as $vals ) {
			$q = isset( $vals[ $field->id . '.3' ] ) && 'product' === $field->type ? (float) GFCommon::to_number( $vals[ $field->id . '.3' ] ) : 1;
			if ( 'product' === $field->type && in_array( $field->inputType, array( 'singleproduct', 'hiddenproduct', 'calculation', 'price' ), true ) ) {
				$used['*'] += isset( $vals[ $field->id . '.3' ] ) ? $q : ( isset( $vals[ $field->id . '.1' ] ) ? 1 : 0 );
				continue;
			}
			foreach ( $vals as $k => $v ) {
				if ( '' === (string) $v || ( (string) $k === $field->id . '.3' ) ) {
					continue;
				}
				$values = 'multiselect' === $field->type ? (array) json_decode( $v, true ) : array( $v );
				foreach ( $values as $one ) {
					$one = strtolower( TF_GF_Expr::clean( $one ) );
					if ( ! isset( $used[ $one ] ) ) {
						$used[ $one ] = 0;
					}
					$used[ $one ] += $q;
					$used['*']    += $q;
				}
			}
		}
		$cache[ $key ] = $used;
		return $used;
	}

	/** Remaining for a choice (or the field), or null when unlimited. */
	private function left( $form, $field, $choice = null ) {
		$map = $this->stock_map( $field );
		if ( ! $map ) {
			return null;
		}
		$used = $this->used( $form, $field );
		if ( null === $choice ) {
			return isset( $map['*'] ) ? max( 0, $map['*'] - $used['*'] ) : null;
		}
		$v = strtolower( TF_GF_Expr::clean( $choice['value'] ) );
		$t = strtolower( trim( (string) $choice['text'] ) );
		$n = isset( $map[ $t ] ) ? $map[ $t ] : ( isset( $map[ $v ] ) ? $map[ $v ] : ( isset( $map['*'] ) ? $map['*'] : null ) );
		if ( null === $n ) {
			return null;
		}
		$u = isset( $used[ $v ] ) ? $used[ $v ] : ( isset( $used[ $t ] ) ? $used[ $t ] : 0 );
		return max( 0, $n - $u );
	}

	private function is_choice_field( $field ) {
		return is_array( $field->choices ) && $field->choices && ! ( 'product' === $field->type && in_array( $field->inputType, array( 'singleproduct', 'hiddenproduct', 'calculation', 'price' ), true ) );
	}

	public function choice_markup( $markup, $choice, $field, $value ) {
		$form = GFAPI::get_form( $field->formId );
		$left = $form ? $this->left( $form, $field, $choice ) : null;
		if ( null === $left ) {
			return $markup;
		}
		if ( $left <= 0 ) {
			$label  = ' <span class="tf-stock tf-stock--out">(' . esc_html( $this->get( 'sold_text', __( 'Sold out', 'terra-firma' ) ) ) . ')</span>';
			$markup = preg_replace( '/<(input|option)\b/i', '<$1 disabled="disabled"', $markup, 1 );
			$markup = preg_replace( '/\s(checked|selected)=([\'"])\1\2/i', '', $markup );
		} elseif ( TF_GF::prop( $field, 'tfStockShow' ) ) {
			$label = ' <span class="tf-stock">(' . esc_html( sprintf( $this->get( 'left_text', __( '%d left', 'terra-firma' ) ), $left ) ) . ')</span>';
		} else {
			return $markup;
		}
		if ( false !== stripos( $markup, '</option>' ) ) {
			return str_ireplace( '</option>', ' ' . trim( wp_strip_all_tags( $label ) ) . '</option>', $markup );
		}
		return preg_replace( '#</label>#i', $label . '</label>', $markup, 1 );
	}

	public function field_content( $content, $field, $value, $lead_id, $form_id ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $content;
		}
		if ( 'number' === $field->type && TF_GF::prop( $field, 'tfFormula' ) ) {
			$content = preg_replace( '/<input\b(?![^>]*type=[\'"]hidden)/i', '<input readonly="readonly" data-tf-formula="1"', $content, 1 );
		}
		if ( 'product' === $field->type && ! $this->is_choice_field( $field ) && $this->stock_map( $field ) ) {
			$form = GFAPI::get_form( $form_id );
			$left = $form ? $this->left( $form, $field ) : null;
			if ( null !== $left ) {
				if ( $left <= 0 ) {
					$content .= '<div class="tf-stock tf-stock--out">' . esc_html( $this->get( 'sold_text', __( 'Sold out', 'terra-firma' ) ) ) . '</div>';
					$content  = preg_replace( '/(<input[^>]*ginput_quantity[^>]*?)(\/?>)/i', '$1 disabled="disabled" value="0"$2', $content );
				} elseif ( TF_GF::prop( $field, 'tfStockShow' ) ) {
					$content .= '<div class="tf-stock">' . esc_html( sprintf( $this->get( 'left_text', __( '%d left', 'terra-firma' ) ), $left ) ) . '</div>';
				}
			}
		}
		return $content;
	}

	/* ---------------- Validation ---------------- */

	public function validate( $result, $value, $form, $field ) {
		// Gravity Forms rejects a single product whose price differs from the one it rendered. When our rules set the
		// price (and the posted price is exactly what the rules give), that's expected: accept it.
		if ( ! $result['is_valid'] && 'product' === $field->type && in_array( $field->inputType, array( 'singleproduct', 'hiddenproduct' ), true ) && TF_GF::prop( $field, 'tfPriceRules' ) ) {
			$price = $this->rule_price( $form, $field );
			$qty   = rgpost( 'input_' . $field->id . '_3' );
			if ( null !== $price && GFCommon::to_number( rgpost( 'input_' . $field->id . '_2' ) ) === GFCommon::to_number( $this->money( $price ) ) && ( null === $qty || '' === $qty || ( is_numeric( GFCommon::to_number( $qty ) ) && GFCommon::to_number( $qty ) >= 0 ) ) ) {
				$result = array( 'is_valid' => true, 'message' => '' );
			}
		}
		if ( ! $result['is_valid'] ) {
			return $result;
		}
		// Name-your-price limits.
		if ( 'product' === $field->type && 'price' === $field->inputType ) {
			$p   = (float) GFCommon::to_number( is_array( $value ) ? reset( $value ) : $value );
			$min = TF_GF::prop( $field, 'tfPriceMin', '' );
			$max = TF_GF::prop( $field, 'tfPriceMax', '' );
			if ( '' !== $min && $p < (float) $min ) {
				/* translators: %s: amount */
				return array( 'is_valid' => false, 'message' => sprintf( __( 'Please enter at least %s.', 'terra-firma' ), $this->money( $min ) ) );
			}
			if ( '' !== $max && $p > (float) $max ) {
				/* translators: %s: amount */
				return array( 'is_valid' => false, 'message' => sprintf( __( 'Please enter no more than %s.', 'terra-firma' ), $this->money( $max ) ) );
			}
		}
		// Stock.
		if ( ! $this->stock_map( $field ) ) {
			return $result;
		}
		if ( $this->is_choice_field( $field ) ) {
			$picked = array();
			foreach ( (array) $value as $v ) {
				if ( '' !== (string) $v ) {
					$picked[] = strtolower( TF_GF_Expr::clean( $v ) );
				}
			}
			if ( 'multiselect' === $field->type && is_string( $value ) ) {
				$picked = array_map( 'strtolower', array_map( 'trim', explode( ',', $value ) ) );
			}
			$need = 'product' === $field->type ? max( 1, $this->quantity_of( $form, $field ) ) : 1;
			foreach ( $field->choices as $c ) {
				if ( in_array( strtolower( TF_GF_Expr::clean( $c['value'] ) ), $picked, true ) ) {
					$left = $this->left( $form, $field, $c );
					if ( null !== $left && $left < $need ) {
						/* translators: 1: choice, 2: number left */
						return array( 'is_valid' => false, 'message' => $left > 0 ? sprintf( __( 'Only %2$d of “%1$s” left.', 'terra-firma' ), $c['text'], $left ) : sprintf( __( '“%s” is sold out.', 'terra-firma' ), $c['text'] ) );
					}
				}
			}
		} else {
			$left = $this->left( $form, $field );
			$need = $this->quantity_of( $form, $field );
			if ( null !== $left && $need > 0 && $need > $left ) {
				/* translators: %d: number left */
				return array( 'is_valid' => false, 'message' => $left > 0 ? sprintf( __( 'Only %d left.', 'terra-firma' ), $left ) : $this->get( 'sold_text', __( 'Sold out', 'terra-firma' ) ) );
			}
		}
		return $result;
	}

	/* ---------------- Front end ---------------- */

	public function pre_render( $form ) {
		if ( ! is_array( $form ) || empty( $form['fields'] ) ) {
			return $form;
		}
		$tags = array(
			'{tf_subtotal}' => '<span class="tf-ec" data-tf-ec="subtotal"></span>',
			'{tf_discount}' => '<span class="tf-ec" data-tf-ec="discount"></span>',
			'{tf_tax}'      => '<span class="tf-ec" data-tf-ec="tax"></span>',
		);
		foreach ( $form['fields'] as $f ) {
			if ( 'html' === $f->type && false !== strpos( (string) $f->content, '{tf_' ) ) {
				$f->content = strtr( $f->content, $tags );
			}
		}
		return $form;
	}

	public function form_script( $html, $form ) {
		if ( ! is_array( $form ) || empty( $form['fields'] ) ) {
			return $html;
		}
		$cfg = array(
			'prices'   => array(),
			'formulas' => array(),
		);
		foreach ( $form['fields'] as $f ) {
			if ( 'product' === $f->type && in_array( $f->inputType, array( 'singleproduct', 'hiddenproduct' ), true ) && TF_GF::prop( $f, 'tfPriceRules' ) ) {
				$cfg['prices'][] = array(
					'id'    => (int) $f->id,
					'base'  => $this->base_price( $f ),
					'rules' => $this->rules( TF_GF::prop( $f, 'tfPriceRules' ) ),
				);
			}
			if ( 'number' === $f->type && TF_GF::prop( $f, 'tfFormula' ) ) {
				$cfg['formulas'][] = array(
					'id'   => (int) $f->id,
					'expr' => (string) TF_GF::prop( $f, 'tfFormula' ),
				);
			}
		}
		$tax  = (float) GFCommon::to_number( TF_GF::form_prop( $form, 'tfTaxRate', 0 ) );
		$disc = trim( (string) TF_GF::form_prop( $form, 'tfDiscount', '' ) );
		if ( $tax > 0 || '' !== $disc ) {
			$cfg['tax']      = $tax;
			$cfg['discount'] = $disc;
			$cfg['when']     = (string) TF_GF::form_prop( $form, 'tfDiscountWhen', '' );
		}
		if ( ! $cfg['prices'] && ! $cfg['formulas'] && ! isset( $cfg['tax'] ) ) {
			return $html;
		}
		TF_GF::expr_asset();
		TF_GF::asset( 'tf-gf-commerce', self::js() );
		return $html . '<script>window.tfGfCommerce=window.tfGfCommerce||{};window.tfGfCommerce[' . (int) $form['id'] . ']=' . wp_json_encode( $cfg ) . ';</script>';
	}

	private static function js() {
		return <<<'JS'
(function(){
function money(n){return typeof gformFormatMoney==='function'?gformFormatMoney(n,true):n.toFixed(2);}
function qtyOf(fid,id){if(typeof gformGetProductQuantity==='function'){try{return gformGetProductQuantity(fid,id);}catch(e){}}var q=document.querySelector('#gform_'+fid+' [name="input_'+id+'.3"]');return q?(parseFloat(q.value)||0):1;}
function run(fid){var c=(window.tfGfCommerce||{})[fid];if(!c||!window.tfExpr){return;}var base=tfExpr.formResolver(fid),changed=false;
for(var pass=0;pass<2;pass++){c.formulas.forEach(function(f){var v=tfExpr.evaluate(f.expr,base);if(v===null){return;}var el=document.getElementById('input_'+fid+'_'+f.id);if(!el){return;}var s=String(Math.round(tfExpr.num(v)*1e6)/1e6);if(el.value!==s){el.value=s;changed=true;if(window.jQuery){jQuery(el).trigger('change');}}});}
c.prices.forEach(function(p){var get=function(id){if(id==='quantity'){return qtyOf(fid,p.id);}if(id==='base'){return p.base;}return base(id);};var price=null;
for(var i=0;i<p.rules.length;i++){var r=p.rules[i];if(r[0]===null||tfExpr.truthy(tfExpr.evaluate(r[0],get))){var v=tfExpr.evaluate(r[1],get);if(v!==null){price=Math.max(0,Math.round(tfExpr.num(v)*100)/100);}break;}}
if(price===null){price=p.base;}var hid=document.getElementById('ginput_base_price_'+fid+'_'+p.id),shown=document.getElementById('input_'+fid+'_'+p.id),m=money(price);
if(hid&&hid.value!==m){hid.value=m;changed=true;}if(shown&&shown.classList.contains('ginput_product_price')){shown.textContent=m;}});
if(changed&&typeof gformCalculateTotalPrice==='function'){gformCalculateTotalPrice(fid);}}
function adjust(total,fid){var c=(window.tfGfCommerce||{})[fid];if(!c||c.tax===undefined){return total;}var ship=typeof gformGetShippingPrice==='function'?(gformGetShippingPrice(fid)||0):0,sub=Math.max(0,total-ship),qty=0;
document.querySelectorAll('#gform_'+fid+' .ginput_quantity, #gform_'+fid+' .ginput_container_singleproduct input[name$=".3"]').forEach(function(q){qty+=parseFloat(q.value)||0;});
var get=function(id){if(id==='quantity_total'){return qty;}if(id==='subtotal'){return sub;}return tfExpr.formResolver(fid)(id);},disc=0,d=String(c.discount||'').trim();
if(d&&(!c.when||tfExpr.truthy(tfExpr.evaluate(c.when,get)))){var n=parseFloat(d.replace(/[^0-9.]/g,''))||0;disc=/%\s*$/.test(d)?sub*n/100:n;disc=Math.round(Math.min(Math.max(0,disc),sub)*100)/100;}
var tax=c.tax>0?Math.round((sub-disc)*c.tax)/100:0;var vals={subtotal:sub,discount:disc,tax:tax};
document.querySelectorAll('#gform_wrapper_'+fid+' [data-tf-ec]').forEach(function(s){s.textContent=money(vals[s.getAttribute('data-tf-ec')]||0);});return sub-disc+tax+ship;}
if(window.gform&&gform.addFilter){gform.addFilter('gform_product_total',function(total,fid){return adjust(total,fid);});}
function bind(){Object.keys(window.tfGfCommerce||{}).forEach(function(fid){run(fid);});}
document.addEventListener('input',function(e){var f=e.target.closest&&e.target.closest('form[id^=gform_]');if(f){run(f.id.replace('gform_',''));}});
document.addEventListener('change',function(e){var f=e.target.closest&&e.target.closest('form[id^=gform_]');if(f&&!e.target.hasAttribute('data-tf-formula')){run(f.id.replace('gform_',''));}});
if(window.jQuery){jQuery(document).on('gform_post_render',function(ev,fid){run(String(fid));if(typeof gformCalculateTotalPrice==='function'){gformCalculateTotalPrice(fid);}});}
if(document.readyState==='loading'){document.addEventListener('DOMContentLoaded',bind);}else{bind();}
})();
JS;
	}

	/* ---------------- Merge tags for notifications ---------------- */

	public function merge_tags( $text, $form, $entry ) {
		if ( false === strpos( (string) $text, '{tf_' ) || ! is_array( $entry ) || empty( $entry['id'] ) ) {
			return $text;
		}
		$info = GFCommon::get_product_fields( $form, $entry );
		$vals = array(
			'{tf_discount}' => isset( $info['products']['tf_discount'] ) ? $this->money( -GFCommon::to_number( $info['products']['tf_discount']['price'] ) ) : $this->money( 0 ),
			'{tf_tax}'      => isset( $info['products']['tf_tax'] ) ? $this->money( GFCommon::to_number( $info['products']['tf_tax']['price'] ) ) : $this->money( 0 ),
		);
		$sub = 0.0;
		foreach ( $info['products'] as $k => $p ) {
			if ( 'tf_discount' === $k || 'tf_tax' === $k ) {
				continue;
			}
			$line = GFCommon::to_number( $p['price'] );
			foreach ( (array) rgar( $p, 'options' ) as $o ) {
				$line += GFCommon::to_number( rgar( $o, 'price' ) );
			}
			$sub += $line * (float) GFCommon::to_number( $p['quantity'] );
		}
		$vals['{tf_subtotal}'] = $this->money( $sub );
		return strtr( $text, $vals );
	}
}

return new TF_Mod_Forms_Commerce();

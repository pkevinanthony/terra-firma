<?php
defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/store/class-tf-store-module.php';

class TF_Mod_Store_Product_Addons extends TF_Store_Module {

	public $id   = 'store_product_addons';
	public $wide = true;

	const META = '_tf_addons';

	/** Cart products we've priced: object => array( base, last_set ). */
	private $priced;

	public function title() {
		return __( 'Product Add-ons & Input Fields', 'terra-firma' );
	}

	public function description() {
		return __( 'Extra choices on products, free or paid: gift wrap, engraving or personalisation text, a dropdown of upgrades, a notes box. Set them for every product (or a category) here, or per product under Product data → Add-ons. Choices show in the cart, on the order and in emails.', 'terra-firma' );
	}

	private function types() {
		return array(
			'checkbox' => __( 'Tick box', 'terra-firma' ),
			'select'   => __( 'Dropdown', 'terra-firma' ),
			'text'     => __( 'Text (one line)', 'terra-firma' ),
			'textarea' => __( 'Text (several lines)', 'terra-firma' ),
		);
	}

	public function fields() {
		return array(
			array(
				'key'         => 'global',
				'type'        => 'repeater',
				'label'       => __( 'Add-ons for every product', 'terra-firma' ),
				'description' => __( 'Dropdown choices: “Name=price” separated by commas, e.g. “Standard=0, Gift box=4.50”. Price is added once per item.', 'terra-firma' ),
				'default'     => array(),
				'fields'      => array(
					array( 'key' => 'label', 'type' => 'text', 'label' => __( 'Label', 'terra-firma' ), 'placeholder' => __( 'Gift wrap', 'terra-firma' ) ),
					array( 'key' => 'type', 'type' => 'select', 'label' => __( 'Type', 'terra-firma' ), 'options' => $this->types(), 'default' => 'checkbox' ),
					array( 'key' => 'price', 'type' => 'text', 'label' => __( 'Price', 'terra-firma' ), 'placeholder' => '0' ),
					array( 'key' => 'options', 'type' => 'text', 'label' => __( 'Dropdown choices', 'terra-firma' ) ),
					array( 'key' => 'required', 'type' => 'checkbox', 'label' => __( 'Required', 'terra-firma' ) ),
					array( 'key' => 'cats', 'type' => 'text', 'label' => __( 'Only categories (slugs)', 'terra-firma' ) ),
				),
			),
			array( 'key' => 'show_total', 'type' => 'checkbox', 'label' => __( 'Show a running “Options total” under the fields', 'terra-firma' ), 'default' => true ),
		);
	}

	protected function hooks() {
		$this->priced = new SplObjectStorage();
		add_filter( 'woocommerce_product_data_tabs', array( $this, 'data_tab' ) );
		add_action( 'woocommerce_product_data_panels', array( $this, 'data_panel' ) );
		add_action( 'woocommerce_admin_process_product_object', array( $this, 'save' ) );

		add_action( 'woocommerce_before_add_to_cart_button', array( $this, 'render' ), 5 );
		add_filter( 'woocommerce_add_to_cart_validation', array( $this, 'validate' ), 25, 3 );
		add_filter( 'woocommerce_add_cart_item_data', array( $this, 'cart_item_data' ), 25, 2 );
		add_filter( 'woocommerce_get_item_data', array( $this, 'item_data' ), 20, 2 );
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'prices' ), 40 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'order_meta' ), 20, 4 );

		add_filter( 'woocommerce_product_supports', array( $this, 'supports' ), 40, 3 );
		add_filter( 'woocommerce_product_add_to_cart_url', array( $this, 'loop_url' ), 40, 2 );
		add_filter( 'woocommerce_product_add_to_cart_text', array( $this, 'loop_text' ), 40, 2 );
	}

	/* ---------------- Definitions ---------------- */

	private static function parse_choices( $raw ) {
		$out = array();
		foreach ( explode( ',', (string) $raw ) as $i => $part ) {
			$part = trim( $part );
			if ( '' === $part ) {
				continue;
			}
			$bits  = explode( '=', $part, 2 );
			$label = trim( $bits[0] );
			$price = isset( $bits[1] ) ? (float) wc_format_decimal( trim( $bits[1] ) ) : 0;
			if ( '' !== $label ) {
				$out[ 'c' . $i ] = array(
					'label' => $label,
					'price' => $price,
				);
			}
		}
		return $out;
	}

	private static function normalise( $row ) {
		return array(
			'label'    => trim( (string) ( $row['label'] ?? '' ) ),
			'type'     => in_array( $row['type'] ?? '', array( 'checkbox', 'select', 'text', 'textarea' ), true ) ? $row['type'] : 'checkbox',
			'price'    => (float) wc_format_decimal( (string) ( $row['price'] ?? '0' ) ),
			'choices'  => self::parse_choices( $row['options'] ?? '' ),
			'options'  => (string) ( $row['options'] ?? '' ),
			'required' => ! empty( $row['required'] ),
			'cats'     => (string) ( $row['cats'] ?? '' ),
		);
	}

	/** Add-ons that apply to a product, keyed g0, g1… (global) and p0, p1… (its own). */
	private function addons_for( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return array();
		}
		$id  = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
		$out = array();
		foreach ( (array) $this->get( 'global', array() ) as $i => $row ) {
			$a = self::normalise( $row );
			if ( '' === $a['label'] ) {
				continue;
			}
			$cats = array_filter( array_map( 'sanitize_title', array_map( 'trim', explode( ',', $a['cats'] ) ) ) );
			if ( $cats && ! has_term( $cats, 'product_cat', $id ) ) {
				continue;
			}
			$out[ 'g' . $i ] = $a;
		}
		$own = get_post_meta( $id, self::META, true );
		foreach ( is_array( $own ) ? $own : array() as $i => $row ) {
			$a = self::normalise( $row );
			if ( '' !== $a['label'] ) {
				$out[ 'p' . $i ] = $a;
			}
		}
		foreach ( $out as $k => $a ) {
			if ( 'select' === $a['type'] && ! $a['choices'] ) {
				unset( $out[ $k ] ); // A dropdown with no choices can't be filled in.
			}
		}
		return $out;
	}

	private function has_required( $product ) {
		foreach ( $this->addons_for( $product ) as $a ) {
			if ( $a['required'] ) {
				return true;
			}
		}
		return false;
	}

	/* ---------------- Product screen ---------------- */

	public function data_tab( $tabs ) {
		$tabs['tf_addons'] = array(
			'label'    => __( 'Add-ons', 'terra-firma' ),
			'target'   => 'tf_addons_panel',
			'class'    => array(),
			'priority' => 86,
		);
		return $tabs;
	}

	public function data_panel() {
		global $post;
		$rows = get_post_meta( $post->ID, self::META, true );
		$rows = is_array( $rows ) ? $rows : array();
		$tpl  = function ( $i, $r ) {
			$h  = '<tr>';
			$h .= '<td><input type="text" name="tf_addons[' . $i . '][label]" value="' . esc_attr( $r['label'] ?? '' ) . '" placeholder="' . esc_attr__( 'Engraving', 'terra-firma' ) . '" /></td>';
			$h .= '<td><select name="tf_addons[' . $i . '][type]">';
			foreach ( $this->types() as $k => $v ) {
				$h .= '<option value="' . esc_attr( $k ) . '"' . selected( $r['type'] ?? 'checkbox', $k, false ) . '>' . esc_html( $v ) . '</option>';
			}
			$h .= '</select></td>';
			$h .= '<td><input type="text" class="short wc_input_price" name="tf_addons[' . $i . '][price]" value="' . esc_attr( $r['price'] ?? '' ) . '" placeholder="0" style="width:70px" /></td>';
			$h .= '<td><input type="text" name="tf_addons[' . $i . '][options]" value="' . esc_attr( $r['options'] ?? '' ) . '" placeholder="' . esc_attr__( 'Silver=0, Gold=10', 'terra-firma' ) . '" /></td>';
			$h .= '<td style="text-align:center"><input type="checkbox" name="tf_addons[' . $i . '][required]" value="1"' . checked( ! empty( $r['required'] ), true, false ) . ' /></td>';
			$h .= '<td><button type="button" class="button-link tf-addon-del" aria-label="' . esc_attr__( 'Remove', 'terra-firma' ) . '">&times;</button></td></tr>';
			return $h;
		};
		echo '<div id="tf_addons_panel" class="panel woocommerce_options_panel hidden"><div class="options_group" style="padding:12px">';
		echo '<p class="description" style="margin:0 0 8px">' . esc_html__( 'Choices shoppers make on this product. Price is added once per item. Dropdown choices: “Name=price” separated by commas.', 'terra-firma' ) . '</p>';
		echo '<input type="hidden" name="tf_addons_present" value="1" />';
		echo '<table class="widefat tf-addons-table"><thead><tr><th>' . esc_html__( 'Label', 'terra-firma' ) . '</th><th>' . esc_html__( 'Type', 'terra-firma' ) . '</th><th>' . esc_html__( 'Price', 'terra-firma' ) . '</th><th>' . esc_html__( 'Dropdown choices', 'terra-firma' ) . '</th><th>' . esc_html__( 'Required', 'terra-firma' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( array_values( $rows ) as $i => $r ) {
			echo $tpl( $i, $r ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in $tpl.
		}
		echo '</tbody></table><template id="tf-addon-tpl">' . $tpl( '__i__', array() ) . '</template>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in $tpl.
		echo '<p><button type="button" class="button tf-addon-add" data-next="' . esc_attr( (string) count( $rows ) ) . '">' . esc_html__( '+ Add a field', 'terra-firma' ) . '</button></p></div></div>';
		?>
		<script>
		(function(){
			var p=document.getElementById('tf_addons_panel');if(!p){return;}
			p.addEventListener('click',function(e){
				if(e.target.classList.contains('tf-addon-add')){var b=e.target,n=+b.dataset.next;b.dataset.next=n+1;p.querySelector('.tf-addons-table tbody').insertAdjacentHTML('beforeend',document.getElementById('tf-addon-tpl').innerHTML.replace(/__i__/g,n));}
				if(e.target.classList.contains('tf-addon-del')){e.target.closest('tr').remove();}
			});
		})();
		</script>
		<?php
	}

	public function save( $product ) {
		// phpcs:disable WordPress.Security.NonceVerification -- WooCommerce checks the product form nonce.
		if ( empty( $_POST['tf_addons_present'] ) ) {
			return;
		}
		$rows = array();
		foreach ( (array) wp_unslash( $_POST['tf_addons'] ?? array() ) as $r ) {
			$label = sanitize_text_field( $r['label'] ?? '' );
			if ( '' === $label ) {
				continue;
			}
			$rows[] = array(
				'label'    => $label,
				'type'     => sanitize_key( $r['type'] ?? 'checkbox' ),
				'price'    => wc_format_decimal( sanitize_text_field( $r['price'] ?? '' ) ),
				'options'  => sanitize_text_field( $r['options'] ?? '' ),
				'required' => ! empty( $r['required'] ),
			);
		}
		// phpcs:enable
		if ( $rows ) {
			$product->update_meta_data( self::META, $rows );
		} else {
			$product->delete_meta_data( self::META );
		}
	}

	/* ---------------- Front end ---------------- */

	/** Plain-text money, e.g. "$5.00" (no HTML or entities). */
	private static function money_text( $amount, $currency = '' ) {
		$html = wc_price( $amount, $currency ? array( 'currency' => $currency ) : array() );
		return html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
	}

	private function price_note( $price ) {
		return $price > 0 ? ' (+' . self::money_text( $price ) . ')' : '';
	}

	public function render() {
		global $product;
		$addons = $this->addons_for( $product );
		if ( ! $addons ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification -- re-showing what the shopper typed after a failed add.
		$posted = isset( $_POST['tf_addon'] ) ? (array) wp_unslash( $_POST['tf_addon'] ) : array();
		echo '<div class="tf-addons" style="margin:0 0 1.2em">';
		foreach ( $addons as $key => $a ) {
			$id    = 'tf-addon-' . $key;
			$name  = 'tf_addon[' . $key . ']';
			$req   = $a['required'] ? ' <abbr class="required" title="' . esc_attr__( 'required', 'terra-firma' ) . '">*</abbr>' : '';
			$value = isset( $posted[ $key ] ) ? sanitize_textarea_field( (string) $posted[ $key ] ) : '';
			echo '<p class="tf-addon tf-addon-' . esc_attr( $a['type'] ) . '" style="margin:0 0 .8em">';
			switch ( $a['type'] ) {
				case 'checkbox':
					echo '<label><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1" data-price="' . esc_attr( (string) $a['price'] ) . '"' . checked( '' !== $value, true, false ) . ' /> ' . esc_html( $a['label'] . $this->price_note( $a['price'] ) ) . $req . '</label>'; // phpcs:ignore WordPress.Security.EscapeOutput -- $req is static markup.
					break;
				case 'select':
					echo '<label for="' . esc_attr( $id ) . '" style="display:block;font-weight:600">' . esc_html( $a['label'] ) . $req . '</label><select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '"' . ( $a['required'] ? ' required' : '' ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput
					echo '<option value="" data-price="0">' . esc_html__( 'Choose…', 'terra-firma' ) . '</option>';
					foreach ( $a['choices'] as $ck => $c ) {
						echo '<option value="' . esc_attr( $ck ) . '" data-price="' . esc_attr( (string) $c['price'] ) . '"' . selected( $value, $ck, false ) . '>' . esc_html( $c['label'] . $this->price_note( $c['price'] ) ) . '</option>';
					}
					echo '</select>';
					break;
				case 'textarea':
					echo '<label for="' . esc_attr( $id ) . '" style="display:block;font-weight:600">' . esc_html( $a['label'] . $this->price_note( $a['price'] ) ) . $req . '</label><textarea id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" rows="3" maxlength="500" data-price="' . esc_attr( (string) $a['price'] ) . '" style="width:100%"' . ( $a['required'] ? ' required' : '' ) . '>' . esc_textarea( $value ) . '</textarea>'; // phpcs:ignore WordPress.Security.EscapeOutput
					break;
				default:
					echo '<label for="' . esc_attr( $id ) . '" style="display:block;font-weight:600">' . esc_html( $a['label'] . $this->price_note( $a['price'] ) ) . $req . '</label><input type="text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" maxlength="200" value="' . esc_attr( $value ) . '" data-price="' . esc_attr( (string) $a['price'] ) . '" style="width:100%"' . ( $a['required'] ? ' required' : '' ) . ' />'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '</p>';
		}
		if ( $this->get( 'show_total', true ) ) {
			$fmt = wc_price( 0 );
			echo '<p class="tf-addons-total" style="margin:.2em 0 0;font-weight:600" hidden>' . esc_html__( 'Options total:', 'terra-firma' ) . ' <span></span></p>';
			?>
			<script>
			(function(){
				var box=document.currentScript.previousElementSibling.closest('.tf-addons'),out=box.querySelector('.tf-addons-total'),
					dec=<?php echo (int) wc_get_price_decimals(); ?>,tpl=<?php echo wp_json_encode( wp_strip_all_tags( $fmt ) ); ?>,zero=(0).toFixed(dec);
				function calc(){var t=0;box.querySelectorAll('[data-price]').forEach(function(el){var p=parseFloat(el.dataset.price)||0;
					if(el.tagName==='OPTION'){if(el.selected){t+=p;}}else if(el.type==='checkbox'){if(el.checked){t+=p;}}else if(el.value.trim()!==''){t+=p;}});
					out.hidden=t<=0;out.querySelector('span').textContent=tpl.replace(zero,t.toFixed(dec));}
				box.addEventListener('change',calc);box.addEventListener('input',calc);calc();
			})();
			</script>
			<?php
		}
		echo '</div>';
	}

	/** Clean chosen add-ons from the request: list of array( label, value, price ). */
	private function chosen( $product, &$errors = array() ) {
		// phpcs:ignore WordPress.Security.NonceVerification -- add-to-cart form.
		$posted = isset( $_REQUEST['tf_addon'] ) ? (array) wp_unslash( $_REQUEST['tf_addon'] ) : array();
		$out    = array();
		foreach ( $this->addons_for( $product ) as $key => $a ) {
			$raw = isset( $posted[ $key ] ) ? (string) $posted[ $key ] : '';
			switch ( $a['type'] ) {
				case 'checkbox':
					if ( '' !== $raw ) {
						$out[] = array( $a['label'], __( 'Yes', 'terra-firma' ), $a['price'] );
					} elseif ( $a['required'] ) {
						/* translators: %s: field label */
						$errors[] = sprintf( __( 'Please tick “%s”.', 'terra-firma' ), $a['label'] );
					}
					break;
				case 'select':
					if ( '' !== $raw && isset( $a['choices'][ $raw ] ) ) {
						$out[] = array( $a['label'], $a['choices'][ $raw ]['label'], $a['choices'][ $raw ]['price'] );
					} elseif ( $a['required'] ) {
						/* translators: %s: field label */
						$errors[] = sprintf( __( 'Please choose “%s”.', 'terra-firma' ), $a['label'] );
					}
					break;
				default:
					$val = 'textarea' === $a['type'] ? sanitize_textarea_field( $raw ) : sanitize_text_field( $raw );
					$val = mb_substr( trim( $val ), 0, 'textarea' === $a['type'] ? 500 : 200 );
					if ( '' !== $val ) {
						$out[] = array( $a['label'], $val, $a['price'] );
					} elseif ( $a['required'] ) {
						/* translators: %s: field label */
						$errors[] = sprintf( __( 'Please fill in “%s”.', 'terra-firma' ), $a['label'] );
					}
			}
		}
		return $out;
	}

	public function validate( $passed, $product_id, $qty = 1 ) {
		$product = wc_get_product( $product_id );
		if ( ! $passed || ! $this->addons_for( $product ) ) {
			return $passed;
		}
		$errors = array();
		$this->chosen( $product, $errors );
		foreach ( $errors as $e ) {
			wc_add_notice( esc_html( $e ), 'error' );
		}
		return $errors ? false : $passed;
	}

	public function cart_item_data( $data, $product_id ) {
		$product = wc_get_product( $product_id );
		$chosen  = $this->chosen( $product );
		if ( $chosen ) {
			$data['tf_addons'] = $chosen;
		}
		return $data;
	}

	public function item_data( $data, $item ) {
		foreach ( (array) ( $item['tf_addons'] ?? array() ) as $a ) {
			$data[] = array(
				'key'   => $a[0],
				'value' => $a[1] . ( (float) $a[2] > 0 ? ' (+' . self::money_text( (float) $a[2] ) . ')' : '' ),
			);
		}
		return $data;
	}

	public function prices( $cart ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		foreach ( $cart->get_cart() as $item ) {
			if ( empty( $item['tf_addons'] ) || ! $item['data'] instanceof WC_Product ) {
				continue;
			}
			$p     = $item['data'];
			$extra = 0;
			foreach ( $item['tf_addons'] as $a ) {
				$extra += (float) $a[2];
			}
			if ( $extra <= 0 ) {
				continue;
			}
			$cur = (float) $p->get_price( 'edit' );
			if ( $this->priced->contains( $p ) ) {
				list( $base, $last ) = $this->priced[ $p ];
				// If nobody changed the price since our last pass, start from the same base.
				$cur = abs( $cur - $last ) < 0.00001 ? $base : $cur;
			}
			$new                = $cur + $extra;
			$this->priced[ $p ] = array( $cur, $new );
			$p->set_price( $new );
		}
	}

	public function order_meta( $item, $cart_item_key, $values, $order ) {
		foreach ( (array) ( $values['tf_addons'] ?? array() ) as $a ) {
			$item->add_meta_data( $a[0], $a[1] . ( (float) $a[2] > 0 ? ' (+' . self::money_text( (float) $a[2], $order->get_currency() ) . ')' : '' ) );
		}
	}

	/* ---------------- Shop buttons ---------------- */

	public function supports( $supports, $feature, $product ) {
		return 'ajax_add_to_cart' === $feature && $this->has_required( $product ) ? false : $supports;
	}

	public function loop_url( $url, $product = null ) {
		return $product && $product->is_type( 'simple' ) && $this->has_required( $product ) ? $product->get_permalink() : $url;
	}

	public function loop_text( $text, $product = null ) {
		return $product && $product->is_type( 'simple' ) && $product->is_purchasable() && $product->is_in_stock() && $this->has_required( $product ) ? __( 'Select options', 'terra-firma' ) : $text;
	}
}

return new TF_Mod_Store_Product_Addons();

<?php
defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/store/class-tf-store-module.php';

class TF_Mod_Store_Product_Display extends TF_Store_Module {

	public $id   = 'store_product_display';
	public $wide = true;

	const MSRP_META = '_tf_msrp';
	const TAB_META  = '_tf_extra_tab';

	public function title() {
		return __( 'Product Display', 'terra-firma' );
	}

	public function description() {
		return __( 'Fine-tune product pages: sale badges that show the % off, a “Was / RRP” price with the saving, your own wording for stock, “X sold” counts, extra product tabs (for all products or one), renamed or hidden tabs, and how many related products and upsells show.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 's_sale', 'type' => 'section', 'label' => __( 'Sale badge', 'terra-firma' ) ),
			array(
				'key'     => 'sale_badge',
				'type'    => 'select',
				'label'   => __( 'Sale badge', 'terra-firma' ),
				'options' => array(
					'keep'   => __( 'Keep WooCommerce’s badge', 'terra-firma' ),
					'custom' => __( 'Use my wording', 'terra-firma' ),
					'hide'   => __( 'Hide it', 'terra-firma' ),
				),
				'default' => 'keep',
			),
			array( 'key' => 'sale_text', 'type' => 'text', 'label' => __( 'Badge wording ({percent} = % off, {amount} = money off)', 'terra-firma' ), 'default' => __( 'Save {percent}%', 'terra-firma' ) ),

			array( 'key' => 's_msrp', 'type' => 'section', 'label' => __( 'RRP / “Was” price', 'terra-firma' ), 'description' => __( 'Adds an “RRP” box next to the price fields when you edit a product (and each variation). It only shows when it’s higher than your price.', 'terra-firma' ) ),
			array( 'key' => 'msrp', 'type' => 'checkbox', 'label' => __( 'Show the RRP on product pages', 'terra-firma' ), 'default' => false ),
			array( 'key' => 'msrp_loop', 'type' => 'checkbox', 'label' => __( 'Also show it in the shop', 'terra-firma' ), 'default' => false ),
			array( 'key' => 'msrp_label', 'type' => 'text', 'label' => __( 'Label', 'terra-firma' ), 'default' => __( 'RRP:', 'terra-firma' ) ),
			array( 'key' => 'msrp_saving', 'type' => 'text', 'label' => __( 'Saving line ({amount}, {percent}; blank = hide)', 'terra-firma' ), 'default' => __( 'You save {amount} ({percent}%)', 'terra-firma' ) ),

			array( 'key' => 's_stock', 'type' => 'section', 'label' => __( 'Stock wording', 'terra-firma' ), 'description' => __( 'Blank keeps WooCommerce’s wording. {qty} = how many are left.', 'terra-firma' ) ),
			array( 'key' => 'stock_in', 'type' => 'text', 'label' => __( 'In stock', 'terra-firma' ), 'default' => '', 'placeholder' => __( 'e.g. In stock — ships today', 'terra-firma' ) ),
			array( 'key' => 'stock_out', 'type' => 'text', 'label' => __( 'Out of stock', 'terra-firma' ), 'default' => '', 'placeholder' => __( 'e.g. Sold out — back soon', 'terra-firma' ) ),
			array( 'key' => 'stock_backorder', 'type' => 'text', 'label' => __( 'On backorder', 'terra-firma' ), 'default' => '', 'placeholder' => __( 'e.g. Ships in 2–3 weeks', 'terra-firma' ) ),

			array( 'key' => 's_sold', 'type' => 'section', 'label' => __( 'Units sold', 'terra-firma' ) ),
			array( 'key' => 'sold', 'type' => 'checkbox', 'label' => __( 'Show how many have sold on product pages', 'terra-firma' ), 'default' => false ),
			array( 'key' => 'sold_loop', 'type' => 'checkbox', 'label' => __( 'Also show it in the shop', 'terra-firma' ), 'default' => false ),
			array( 'key' => 'sold_text', 'type' => 'text', 'label' => __( 'Wording ({count} = units sold)', 'terra-firma' ), 'default' => __( '{count} sold', 'terra-firma' ) ),
			array( 'key' => 'sold_min', 'type' => 'number', 'label' => __( 'Only show once at least this many have sold', 'terra-firma' ), 'default' => 5, 'min' => 1, 'max' => 100000 ),

			array( 'key' => 's_tabs', 'type' => 'section', 'label' => __( 'Product tabs', 'terra-firma' ) ),
			array(
				'key'     => 'tabs_hide',
				'type'    => 'multicheck',
				'label'   => __( 'Hide these tabs', 'terra-firma' ),
				'options' => array(
					'description'            => __( 'Description', 'terra-firma' ),
					'additional_information' => __( 'Additional information', 'terra-firma' ),
					'reviews'                => __( 'Reviews', 'terra-firma' ),
				),
				'default' => array(),
			),
			array( 'key' => 'tab_description', 'type' => 'text', 'label' => __( 'Rename “Description”', 'terra-firma' ), 'default' => '' ),
			array( 'key' => 'tab_additional', 'type' => 'text', 'label' => __( 'Rename “Additional information”', 'terra-firma' ), 'default' => '' ),
			array( 'key' => 'tab_reviews', 'type' => 'text', 'label' => __( 'Rename “Reviews” ({count} = number of reviews)', 'terra-firma' ), 'default' => '' ),
			array(
				'key'     => 'tabs_global',
				'type'    => 'repeater',
				'label'   => __( 'Extra tabs on every product', 'terra-firma' ),
				'default' => array(),
				'fields'  => array(
					array( 'key' => 'title', 'type' => 'text', 'label' => __( 'Tab title', 'terra-firma' ), 'placeholder' => __( 'Shipping', 'terra-firma' ) ),
					array( 'key' => 'content', 'type' => 'html', 'label' => __( 'Content (HTML allowed)', 'terra-firma' ) ),
					array( 'key' => 'category', 'type' => 'text', 'label' => __( 'Only in category (slug, optional)', 'terra-firma' ) ),
					array( 'key' => 'priority', 'type' => 'text', 'label' => __( 'Order (e.g. 50)', 'terra-firma' ), 'placeholder' => '50' ),
				),
			),
			array( 'key' => 'tab_per_product', 'type' => 'checkbox', 'label' => __( 'Let each product have its own extra tab (set on the product’s edit screen)', 'terra-firma' ), 'default' => false ),

			array( 'key' => 's_related', 'type' => 'section', 'label' => __( 'Related products and upsells', 'terra-firma' ) ),
			array( 'key' => 'related_hide', 'type' => 'checkbox', 'label' => __( 'Hide related products', 'terra-firma' ), 'default' => false ),
			array( 'key' => 'related_count', 'type' => 'number', 'label' => __( 'Related products to show (0 = theme default)', 'terra-firma' ), 'default' => 0, 'min' => 0, 'max' => 24 ),
			array( 'key' => 'related_columns', 'type' => 'number', 'label' => __( 'Related products per row (0 = theme default)', 'terra-firma' ), 'default' => 0, 'min' => 0, 'max' => 6 ),
			array( 'key' => 'upsells_hide', 'type' => 'checkbox', 'label' => __( 'Hide upsells (“You may also like…”)', 'terra-firma' ), 'default' => false ),
			array( 'key' => 'upsells_count', 'type' => 'number', 'label' => __( 'Upsells to show (0 = all)', 'terra-firma' ), 'default' => 0, 'min' => 0, 'max' => 24 ),
			array( 'key' => 'upsells_columns', 'type' => 'number', 'label' => __( 'Upsells per row (0 = theme default)', 'terra-firma' ), 'default' => 0, 'min' => 0, 'max' => 6 ),
		);
	}

	protected function hooks() {
		if ( 'keep' !== $this->get( 'sale_badge', 'keep' ) ) {
			add_filter( 'woocommerce_sale_flash', array( $this, 'sale_flash' ), 20, 3 );
		}
		if ( $this->stock_texts_set() ) {
			add_filter( 'woocommerce_get_availability_text', array( $this, 'availability' ), 20, 2 );
		}

		// RRP fields are always editable while the module is on, so values survive toggling the display.
		add_action( 'woocommerce_product_options_pricing', array( $this, 'msrp_field' ) );
		add_action( 'woocommerce_variation_options_pricing', array( $this, 'msrp_variation_field' ), 10, 3 );
		add_action( 'woocommerce_admin_process_product_object', array( $this, 'save_product' ) );
		add_action( 'woocommerce_save_product_variation', array( $this, 'save_variation' ), 10, 2 );
		if ( $this->get( 'msrp', false ) ) {
			add_action( 'woocommerce_single_product_summary', array( $this, 'msrp_single' ), 11 );
			add_filter( 'woocommerce_available_variation', array( $this, 'msrp_variation' ), 20, 3 );
			if ( $this->get( 'msrp_loop', false ) ) {
				add_action( 'woocommerce_after_shop_loop_item_title', array( $this, 'msrp_loop' ), 11 );
			}
		}

		if ( $this->get( 'sold', false ) ) {
			add_action( 'woocommerce_single_product_summary', array( $this, 'sold_single' ), 12 );
		}
		if ( $this->get( 'sold_loop', false ) ) {
			add_action( 'woocommerce_after_shop_loop_item_title', array( $this, 'sold_loop' ), 12 );
		}

		add_filter( 'woocommerce_product_tabs', array( $this, 'tabs' ), 98 );
		if ( $this->get( 'tab_per_product', false ) ) {
			add_filter( 'woocommerce_product_data_tabs', array( $this, 'data_tab' ) );
			add_action( 'woocommerce_product_data_panels', array( $this, 'data_panel' ) );
		}

		add_filter( 'woocommerce_output_related_products_args', array( $this, 'related_args' ), 20 );
		add_filter( 'woocommerce_upsell_display_args', array( $this, 'upsell_args' ), 20 );
		add_action( 'wp', array( $this, 'remove_sections' ) );

		add_action( 'wp_head', array( $this, 'css' ) );
	}

	/* ---------------- Sale badge ---------------- */

	/** Biggest discount on a product as array( percent, amount ), or null. */
	private function discount( $product ) {
		if ( ! $product ) {
			return null;
		}
		$best = null;
		if ( $product->is_type( 'variable' ) ) {
			$prices = $product->get_variation_prices( true );
			foreach ( $prices['regular_price'] as $vid => $reg ) {
				$now = isset( $prices['price'][ $vid ] ) ? (float) $prices['price'][ $vid ] : (float) $reg;
				$off = (float) $reg - $now;
				if ( $reg > 0 && $off > 0 && ( ! $best || $off / $reg > $best[0] / 100 ) ) {
					$best = array( round( $off / $reg * 100 ), $off );
				}
			}
			return $best;
		}
		$reg = (float) $product->get_regular_price();
		$now = (float) $product->get_price();
		if ( $reg > 0 && $now < $reg ) {
			return array( round( ( $reg - $now ) / $reg * 100 ), $reg - $now );
		}
		return null;
	}

	public function sale_flash( $html, $post = null, $product = null ) {
		if ( 'hide' === $this->get( 'sale_badge', 'keep' ) ) {
			return '';
		}
		$d    = $this->discount( $product );
		$text = (string) $this->get( 'sale_text', '' );
		if ( '' === $text ) {
			return $html;
		}
		if ( ! $d && ( false !== strpos( $text, '{percent}' ) || false !== strpos( $text, '{amount}' ) ) ) {
			return $html; // Nothing to fill in (e.g. a grouped product).
		}
		$text = strtr(
			$text,
			array(
				'{percent}' => $d ? (string) $d[0] : '',
				'{amount}'  => $d ? wp_strip_all_tags( wc_price( $d[1] ) ) : '',
			)
		);
		return '<span class="onsale">' . esc_html( $text ) . '</span>';
	}

	/* ---------------- Stock ---------------- */

	private function stock_texts_set() {
		foreach ( array( 'stock_in', 'stock_out', 'stock_backorder' ) as $k ) {
			if ( '' !== (string) $this->get( $k, '' ) ) {
				return true;
			}
		}
		return false;
	}

	public function availability( $text, $product ) {
		if ( ! $product ) {
			return $text;
		}
		$map    = array(
			'instock'     => 'stock_in',
			'outofstock'  => 'stock_out',
			'onbackorder' => 'stock_backorder',
		);
		$status = $product->get_stock_status();
		if ( empty( $map[ $status ] ) ) {
			return $text;
		}
		$custom = (string) $this->get( $map[ $status ], '' );
		if ( '' === $custom ) {
			return $text;
		}
		// Keep WooCommerce's "Only X left" style messages when stock is managed and {qty} isn't used.
		$qty = $product->managing_stock() ? (int) $product->get_stock_quantity() : '';
		return str_replace( '{qty}', (string) $qty, $custom );
	}

	/* ---------------- RRP ---------------- */

	public function msrp_field() {
		woocommerce_wp_text_input(
			array(
				'id'          => self::MSRP_META,
				'label'       => __( 'RRP', 'terra-firma' ) . ' (' . get_woocommerce_currency_symbol() . ')',
				'data_type'   => 'price',
				'desc_tip'    => true,
				'description' => __( 'Recommended retail price, shown crossed out next to your price when it’s higher (Terra Firma).', 'terra-firma' ),
			)
		);
	}

	public function msrp_variation_field( $loop, $variation_data, $variation ) {
		woocommerce_wp_text_input(
			array(
				'id'            => self::MSRP_META . '_' . $loop,
				'name'          => 'tf_msrp[' . $loop . ']',
				'value'         => wc_format_localized_price( get_post_meta( $variation->ID, self::MSRP_META, true ) ),
				'label'         => __( 'RRP', 'terra-firma' ) . ' (' . get_woocommerce_currency_symbol() . ')',
				'data_type'     => 'price',
				'wrapper_class' => 'form-row form-row-full',
			)
		);
	}

	public function save_product( $product ) {
		// phpcs:disable WordPress.Security.NonceVerification -- WooCommerce verifies the product form nonce before this action.
		if ( isset( $_POST[ self::MSRP_META ] ) ) {
			$product->update_meta_data( self::MSRP_META, wc_format_decimal( sanitize_text_field( wp_unslash( $_POST[ self::MSRP_META ] ) ) ) );
		}
		if ( isset( $_POST['tf_extra_tab_title'] ) ) {
			$title   = sanitize_text_field( wp_unslash( $_POST['tf_extra_tab_title'] ) );
			$content = isset( $_POST['tf_extra_tab_content'] ) ? wp_kses_post( wp_unslash( $_POST['tf_extra_tab_content'] ) ) : '';
			if ( '' === $title && '' === trim( $content ) ) {
				$product->delete_meta_data( self::TAB_META );
			} else {
				$product->update_meta_data( self::TAB_META, array( 'title' => $title, 'content' => $content ) );
			}
		}
		// phpcs:enable
	}

	public function save_variation( $variation_id, $i ) {
		// phpcs:ignore WordPress.Security.NonceVerification -- WooCommerce checks the save-variations nonce.
		if ( isset( $_POST['tf_msrp'][ $i ] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification
			update_post_meta( $variation_id, self::MSRP_META, wc_format_decimal( sanitize_text_field( wp_unslash( $_POST['tf_msrp'][ $i ] ) ) ) );
		}
	}

	private function msrp_html( $product ) {
		$msrp = (float) $product->get_meta( self::MSRP_META );
		$now  = (float) wc_get_price_to_display( $product );
		if ( $msrp <= 0 || '' === (string) $product->get_price() ) {
			return '';
		}
		$shown = (float) wc_get_price_to_display( $product, array( 'price' => $msrp ) );
		if ( $shown <= $now ) {
			return '';
		}
		$out    = '<p class="tf-msrp"><span class="tf-msrp-label">' . esc_html( (string) $this->get( 'msrp_label', '' ) ) . '</span> <del>' . wc_price( $shown ) . '</del>';
		$saving = (string) $this->get( 'msrp_saving', '' );
		if ( '' !== $saving ) {
			$line = strtr(
				esc_html( $saving ),
				array(
					'{amount}'  => wc_price( $shown - $now ),
					'{percent}' => (string) round( ( $shown - $now ) / $shown * 100 ),
				)
			);
			$out .= ' <span class="tf-msrp-saving">' . $line . '</span>';
		}
		return $out . '</p>';
	}

	public function msrp_single() {
		global $product;
		if ( $product instanceof WC_Product && ! $product->is_type( 'variable' ) && ! $product->is_type( 'grouped' ) ) {
			echo $this->msrp_html( $product ); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
		}
	}

	public function msrp_loop() {
		global $product;
		if ( $product instanceof WC_Product && ! $product->is_type( 'variable' ) && ! $product->is_type( 'grouped' ) ) {
			echo $this->msrp_html( $product ); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
		}
	}

	public function msrp_variation( $data, $parent, $variation ) {
		$html = $this->msrp_html( $variation );
		if ( '' !== $html ) {
			$data['price_html'] = ( isset( $data['price_html'] ) && '' !== $data['price_html'] ? $data['price_html'] : '<span class="price">' . $variation->get_price_html() . '</span>' ) . $html;
		}
		return $data;
	}

	/* ---------------- Units sold ---------------- */

	private function sold_html( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return '';
		}
		$count = (int) $product->get_total_sales();
		if ( $count < max( 1, (int) $this->get( 'sold_min', 5 ) ) ) {
			return '';
		}
		$text = str_replace( '{count}', number_format_i18n( $count ), (string) $this->get( 'sold_text', '{count} sold' ) );
		return '<p class="tf-sold">' . esc_html( $text ) . '</p>';
	}

	public function sold_single() {
		global $product;
		echo $this->sold_html( $product ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in sold_html().
	}

	public function sold_loop() {
		global $product;
		echo $this->sold_html( $product ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in sold_html().
	}

	/* ---------------- Tabs ---------------- */

	public function tabs( $tabs ) {
		global $product;
		foreach ( (array) $this->get( 'tabs_hide', array() ) as $key ) {
			unset( $tabs[ $key ] );
		}
		$renames = array(
			'description'            => 'tab_description',
			'additional_information' => 'tab_additional',
			'reviews'                => 'tab_reviews',
		);
		foreach ( $renames as $key => $setting ) {
			$name = (string) $this->get( $setting, '' );
			if ( '' !== $name && isset( $tabs[ $key ] ) ) {
				$count                  = $product instanceof WC_Product ? $product->get_review_count() : 0;
				$tabs[ $key ]['title'] = str_replace( '{count}', (string) $count, $name );
			}
		}

		$i = 0;
		foreach ( (array) $this->get( 'tabs_global', array() ) as $row ) {
			++$i;
			if ( empty( $row['title'] ) ) {
				continue;
			}
			if ( ! empty( $row['category'] ) && ( ! $product instanceof WC_Product || ! has_term( sanitize_title( $row['category'] ), 'product_cat', $product->get_id() ) ) ) {
				continue;
			}
			$content                   = isset( $row['content'] ) ? (string) $row['content'] : '';
			$tabs[ 'tf_tab_' . $i ] = array(
				'title'    => $row['title'],
				'priority' => is_numeric( $row['priority'] ?? '' ) ? (int) $row['priority'] : 50 + $i,
				'callback' => function () use ( $content ) {
					echo '<div class="tf-product-tab">' . wpautop( wp_kses_post( $content ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- kses'd.
				},
			);
		}

		if ( $this->get( 'tab_per_product', false ) && $product instanceof WC_Product ) {
			$own = $product->get_meta( self::TAB_META );
			if ( is_array( $own ) && ! empty( $own['title'] ) ) {
				$content                = (string) ( $own['content'] ?? '' );
				$tabs['tf_tab_product'] = array(
					'title'    => $own['title'],
					'priority' => 45,
					'callback' => function () use ( $content ) {
						echo '<div class="tf-product-tab">' . wpautop( wp_kses_post( $content ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- kses'd.
					},
				);
			}
		}
		return $tabs;
	}

	public function data_tab( $tabs ) {
		$tabs['tf_extra_tab'] = array(
			'label'    => __( 'Extra tab', 'terra-firma' ),
			'target'   => 'tf_extra_tab_panel',
			'class'    => array(),
			'priority' => 85,
		);
		return $tabs;
	}

	public function data_panel() {
		global $post;
		$own = get_post_meta( $post->ID, self::TAB_META, true );
		$own = is_array( $own ) ? $own : array( 'title' => '', 'content' => '' );
		echo '<div id="tf_extra_tab_panel" class="panel woocommerce_options_panel hidden"><div class="options_group">';
		woocommerce_wp_text_input(
			array(
				'id'          => 'tf_extra_tab_title',
				'label'       => __( 'Tab title', 'terra-firma' ),
				'value'       => $own['title'],
				'description' => __( 'Leave blank for no extra tab.', 'terra-firma' ),
				'desc_tip'    => true,
			)
		);
		woocommerce_wp_textarea_input(
			array(
				'id'    => 'tf_extra_tab_content',
				'label' => __( 'Tab content', 'terra-firma' ),
				'value' => $own['content'],
				'rows'  => 8,
				'style' => 'height:10em',
			)
		);
		echo '</div></div>';
	}

	/* ---------------- Related and upsells ---------------- */

	public function related_args( $args ) {
		$n = (int) $this->get( 'related_count', 0 );
		$c = (int) $this->get( 'related_columns', 0 );
		if ( $n > 0 ) {
			$args['posts_per_page'] = $n;
		}
		if ( $c > 0 ) {
			$args['columns'] = $c;
		}
		return $args;
	}

	public function upsell_args( $args ) {
		$n = (int) $this->get( 'upsells_count', 0 );
		$c = (int) $this->get( 'upsells_columns', 0 );
		if ( $n > 0 ) {
			$args['posts_per_page'] = $n;
			$args['limit']          = $n;
		}
		if ( $c > 0 ) {
			$args['columns'] = $c;
		}
		return $args;
	}

	public function remove_sections() {
		if ( $this->get( 'related_hide', false ) ) {
			remove_action( 'woocommerce_after_single_product_summary', 'woocommerce_output_related_products', 20 );
			add_filter( 'woocommerce_related_products', '__return_empty_array', 99 );
		}
		if ( $this->get( 'upsells_hide', false ) ) {
			remove_action( 'woocommerce_after_single_product_summary', 'woocommerce_upsell_display', 15 );
		}
	}

	public function css() {
		echo '<style id="tf-store-display">.tf-msrp{margin:.25em 0 .75em;font-size:.9em;opacity:.85}.tf-msrp del{margin-left:.25em}.tf-msrp-saving{font-weight:600}.tf-sold{margin:.25em 0;font-size:.85em;opacity:.75}</style>';
	}
}

return new TF_Mod_Store_Product_Display();

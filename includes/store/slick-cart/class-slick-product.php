<?php
defined( 'ABSPATH' ) || exit;

/**
 * Shopify-style product page building blocks. Used by the Elementor widgets
 * and by the optional "replace product layout" mode.
 */
class Slick_Product {

	/** CSS colour names we'll turn into swatches automatically when no colour is set on the term. */
	private static $css_colors = array( 'black', 'white', 'red', 'blue', 'green', 'navy', 'gray', 'grey', 'beige', 'brown', 'pink', 'purple', 'yellow', 'orange', 'tan', 'olive', 'maroon', 'teal', 'silver', 'gold', 'ivory', 'khaki', 'coral', 'salmon', 'lavender', 'mint', 'turquoise', 'burgundy', 'charcoal', 'cream', 'sand', 'sage', 'rust', 'mustard', 'camel', 'indigo', 'violet', 'plum', 'aqua', 'lime', 'cyan', 'magenta', 'skyblue', 'lightblue', 'darkgreen', 'darkblue', 'lightgray', 'lightgrey', 'darkgray', 'darkgrey', 'forestgreen', 'royalblue', 'hotpink', 'chocolate', 'crimson', 'wheat', 'linen' );

	/** Non-CSS names mapped to a hex. */
	private static $color_aliases = array( 'charcoal' => '#36454f', 'cream' => '#f3ecd8', 'sand' => '#d8c7a5', 'sage' => '#9caf88', 'rust' => '#b7472a', 'mustard' => '#d8a31a', 'camel' => '#c19a6b', 'burgundy' => '#800020', 'mint' => '#98d8c8', 'navy' => '#1f2a44' );

	/* ------------------------------------------------------------------ */
	/* Helpers                                                              */
	/* ------------------------------------------------------------------ */

	/** Resolve the product to render: explicit ID → current product → newest product (editor preview). */
	public static function product( $id = 0 ) {
		if ( $id ) {
			$p = wc_get_product( absint( $id ) );
			if ( $p ) {
				return $p;
			}
		}
		global $product;
		if ( $product instanceof WC_Product ) {
			return $product;
		}
		if ( is_singular( 'product' ) ) {
			$p = wc_get_product( get_the_ID() );
			if ( $p ) {
				return $p;
			}
		}
		if ( self::is_editor() ) {
			$ids = wc_get_products( array( 'limit' => 1, 'status' => 'publish', 'return' => 'ids', 'orderby' => 'date' ) );
			return $ids ? wc_get_product( $ids[0] ) : null;
		}
		return null;
	}

	public static function is_editor() {
		return did_action( 'elementor/loaded' ) && class_exists( '\Elementor\Plugin' )
			&& ( \Elementor\Plugin::$instance->editor->is_edit_mode() || \Elementor\Plugin::$instance->preview->is_preview_mode() );
	}

	private static function opt( $key ) {
		return Slick_Cart_Settings::get( $key );
	}

	private static function placeholder( $msg ) {
		return self::is_editor() ? '<div class="sp-placeholder">' . esc_html( $msg ) . '</div>' : '';
	}

	/* ------------------------------------------------------------------ */
	/* Full page                                                            */
	/* ------------------------------------------------------------------ */

	public static function page( $product = null, $args = array() ) {
		$product = $product ?: self::product();
		if ( ! $product ) {
			return self::placeholder( __( 'No product found. Add a product or set a Product ID.', 'terra-firma' ) );
		}
		$args = wp_parse_args( $args, array(
			'gallery' => array(),
			'buybox'  => array(),
			'details' => array(),
			'pairs'   => array(),
			'show_pairs' => true,
		) );
		ob_start();
		?>
		<div class="sp-page">
			<div class="sp-page__grid">
				<div class="sp-page__media"><?php echo self::gallery( $product, $args['gallery'] ); // phpcs:ignore ?></div>
				<div class="sp-page__info">
					<div class="sp-page__sticky">
						<?php echo self::buybox( $product, $args['buybox'] ); // phpcs:ignore ?>
						<?php echo self::details( $product, $args['details'] ); // phpcs:ignore ?>
					</div>
				</div>
			</div>
			<?php if ( $args['show_pairs'] ) {
				echo self::pairs( $product, $args['pairs'] ); // phpcs:ignore
			} ?>
		</div>
		<?php
		return ob_get_clean();
	}

	/* ------------------------------------------------------------------ */
	/* Gallery                                                              */
	/* ------------------------------------------------------------------ */

	public static function gallery( $product = null, $args = array() ) {
		$product = $product ?: self::product();
		if ( ! $product ) {
			return self::placeholder( __( 'Product gallery', 'terra-firma' ) );
		}
		$args = wp_parse_args( $args, array( 'thumbs' => 'bottom', 'zoom' => true ) );

		$ids = array_filter( array_merge( array( $product->get_image_id() ), $product->get_gallery_image_ids() ) );
		$ids = array_values( array_unique( $ids ) );

		ob_start();
		?>
		<div class="sp-gallery sp-gallery--thumbs-<?php echo esc_attr( $args['thumbs'] ); ?>" data-sp-gallery data-zoom="<?php echo $args['zoom'] ? '1' : '0'; ?>">
			<div class="sp-gallery__main">
				<?php if ( $product->is_on_sale() ) : ?>
					<span class="sp-badge"><?php echo esc_html( self::sale_label( $product ) ); ?></span>
				<?php endif; ?>
				<div class="sp-gallery__track" data-sp-track>
					<?php if ( ! $ids ) : ?>
						<div class="sp-gallery__slide"><?php echo wc_placeholder_img( 'woocommerce_single' ); // phpcs:ignore ?></div>
					<?php endif; ?>
					<?php foreach ( $ids as $i => $id ) :
						$full = wp_get_attachment_image_src( $id, 'full' );
						?>
						<div class="sp-gallery__slide" data-index="<?php echo esc_attr( $i ); ?>">
							<?php echo wp_get_attachment_image( $id, 'woocommerce_single', false, array(
								'class'        => 'sp-gallery__img',
								'data-full'    => $full ? $full[0] : '',
								'loading'      => 0 === $i ? 'eager' : 'lazy',
								'fetchpriority'=> 0 === $i ? 'high' : 'auto',
							) ); ?>
						</div>
					<?php endforeach; ?>
				</div>
				<?php if ( count( $ids ) > 1 ) : ?>
					<button type="button" class="sp-gallery__nav sp-gallery__nav--prev" data-sp-prev aria-label="<?php esc_attr_e( 'Previous image', 'terra-firma' ); ?>"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="m15 6-6 6 6 6"/></svg></button>
					<button type="button" class="sp-gallery__nav sp-gallery__nav--next" data-sp-next aria-label="<?php esc_attr_e( 'Next image', 'terra-firma' ); ?>"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="m9 6 6 6-6 6"/></svg></button>
					<div class="sp-gallery__dots"><?php foreach ( $ids as $i => $id ) : ?><span class="<?php echo 0 === $i ? 'is-active' : ''; ?>"></span><?php endforeach; ?></div>
				<?php endif; ?>
			</div>
			<?php if ( count( $ids ) > 1 ) : ?>
				<div class="sp-gallery__thumbs">
					<?php foreach ( $ids as $i => $id ) : ?>
						<button type="button" class="sp-gallery__thumb<?php echo 0 === $i ? ' is-active' : ''; ?>" data-sp-goto="<?php echo esc_attr( $i ); ?>" aria-label="<?php /* translators: %d: image number */ echo esc_attr( sprintf( __( 'Show image %d', 'terra-firma' ), $i + 1 ) ); ?>">
							<?php echo wp_get_attachment_image( $id, 'woocommerce_gallery_thumbnail' ); ?>
						</button>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}

	public static function sale_label( $product ) {
		$max = 0;
		$items = $product->is_type( 'variable' ) ? array_map( 'wc_get_product', $product->get_visible_children() ) : array( $product );
		foreach ( array_filter( $items ) as $p ) {
			$r = (float) $p->get_regular_price();
			$s = (float) $p->get_sale_price();
			if ( $r > 0 && $s > 0 && $s < $r ) {
				$max = max( $max, round( ( ( $r - $s ) / $r ) * 100 ) );
			}
		}
		if ( ! $max ) {
			return __( 'Sale', 'terra-firma' );
		}
		/* translators: %d percent */
		return $product->is_type( 'variable' ) ? sprintf( __( 'Save up to %d%%', 'terra-firma' ), $max ) : sprintf( __( 'Save %d%%', 'terra-firma' ), $max );
	}

	/* ------------------------------------------------------------------ */
	/* Buy box                                                              */
	/* ------------------------------------------------------------------ */

	public static function buybox( $product = null, $args = array() ) {
		$product = $product ?: self::product();
		if ( ! $product ) {
			return self::placeholder( __( 'Product buy box', 'terra-firma' ) );
		}
		$args = wp_parse_args( $args, array(
			'title'       => true,
			'title_tag'   => 'h1',
			'rating'      => true,
			'excerpt'     => true,
			'buy_now'     => Slick_Cart_Settings::is( 'buy_now' ),
			'atc_text'    => __( 'Add to cart', 'terra-firma' ),
			'buy_text'    => self::opt( 'buy_now_text' ),
			'stock'       => true,
			'delivery'    => true,
			'trust'       => true,
		) );
		$tag = in_array( $args['title_tag'], array( 'h1', 'h2', 'h3', 'div' ), true ) ? $args['title_tag'] : 'h1';

		ob_start();
		?>
		<div class="sp-buybox" data-sp-buybox data-product-id="<?php echo esc_attr( $product->get_id() ); ?>">
			<?php if ( $args['title'] ) : ?>
				<<?php echo $tag; // phpcs:ignore ?> class="sp-title"><?php echo esc_html( $product->get_name() ); ?></<?php echo $tag; // phpcs:ignore ?>>
			<?php endif; ?>

			<?php if ( $args['rating'] && wc_review_ratings_enabled() && $product->get_review_count() ) : ?>
				<a class="sp-rating" href="#sp-reviews" data-sp-open-reviews>
					<?php echo self::stars( $product->get_average_rating() ); // phpcs:ignore ?>
					<span><?php echo esc_html( number_format_i18n( $product->get_average_rating(), 1 ) ); ?></span>
					<span class="sp-rating__count">(<?php echo esc_html( sprintf( _n( '%s review', '%s reviews', $product->get_review_count(), 'terra-firma' ), number_format_i18n( $product->get_review_count() ) ) ); ?>)</span>
				</a>
			<?php endif; ?>

			<div class="sp-price-row">
				<div class="sp-price" data-sp-price data-default="<?php echo esc_attr( $product->get_price_html() ); ?>"><?php echo wp_kses_post( $product->get_price_html() ); ?></div>
				<?php if ( $product->is_on_sale() ) : ?><span class="sp-badge sp-badge--inline"><?php echo esc_html( self::sale_label( $product ) ); ?></span><?php endif; ?>
			</div>

			<?php if ( $args['excerpt'] && $product->get_short_description() ) : ?>
				<div class="sp-excerpt"><?php echo wp_kses_post( wpautop( $product->get_short_description() ) ); ?></div>
			<?php endif; ?>

			<?php
			if ( ! $product->is_purchasable() || ( $product->is_type( 'external' ) ) ) {
				self::external_or_unavailable( $product );
			} elseif ( $product->is_type( 'variable' ) ) {
				self::variable_form( $product, $args );
			} elseif ( $product->is_type( 'simple' ) ) {
				self::simple_form( $product, $args );
			} else {
				// Grouped / bundles / custom types: fall back to WooCommerce's own template.
				echo '<div class="sp-native-form">';
				woocommerce_template_single_add_to_cart();
				echo '</div>';
			}
			?>

			<?php if ( $args['delivery'] ) {
				echo self::delivery(); // phpcs:ignore
			} ?>
			<?php if ( $args['trust'] ) {
				echo self::trust(); // phpcs:ignore
			} ?>
		</div>
		<?php
		return ob_get_clean();
	}

	private static function stars( $rating ) {
		/* translators: %s: average rating */
		$out = '<span class="sp-stars" role="img" style="--sp-rating:' . esc_attr( (float) $rating / 5 * 100 ) . '%" aria-label="' . esc_attr( sprintf( __( 'Rated %s out of 5', 'terra-firma' ), number_format_i18n( (float) $rating, 1 ) ) ) . '"></span>';
		return $out;
	}

	private static function stock_note( $product ) {
		$threshold = (int) self::opt( 'low_stock_threshold' );
		if ( ! $product->is_in_stock() ) {
			return '<p class="sp-stock sp-stock--out" data-sp-stock>' . esc_html__( 'Sold out', 'terra-firma' ) . '</p>';
		}
		if ( $threshold && $product->managing_stock() && null !== $product->get_stock_quantity() && $product->get_stock_quantity() <= $threshold ) {
			return '<p class="sp-stock sp-stock--low" data-sp-stock><span class="sp-dot"></span>' . esc_html( sprintf( __( 'Only %d left — order soon', 'terra-firma' ), $product->get_stock_quantity() ) ) . '</p>';
		}
		return '<p class="sp-stock sp-stock--in" data-sp-stock><span class="sp-dot"></span>' . esc_html__( 'In stock, ready to ship', 'terra-firma' ) . '</p>';
	}

	private static function qty( $product ) {
		if ( $product->is_sold_individually() ) {
			return '<input type="hidden" name="quantity" value="1" />';
		}
		$max = $product->get_max_purchase_quantity();
		$min = max( 1, $product->get_min_purchase_quantity() );
		return '<div class="sp-qty" data-sp-qty>'
			. '<button type="button" data-sp-step="-1" aria-label="' . esc_attr__( 'Decrease quantity', 'terra-firma' ) . '">&minus;</button>'
			. '<input type="number" name="quantity" value="' . esc_attr( $min ) . '" min="' . esc_attr( $min ) . '"' . ( $max > 0 ? ' max="' . esc_attr( $max ) . '"' : '' ) . ' step="1" inputmode="numeric" aria-label="' . esc_attr__( 'Quantity', 'terra-firma' ) . '" />'
			. '<button type="button" data-sp-step="1" aria-label="' . esc_attr__( 'Increase quantity', 'terra-firma' ) . '">+</button>'
			. '</div>';
	}

	private static function buttons( $product, $args, $variable = false ) {
		$btn_class = 'single_add_to_cart_button button alt sp-atc';
		ob_start();
		?>
		<div class="sp-actions<?php echo $variable ? ' woocommerce-variation-add-to-cart variations_button' : ''; ?>">
			<div class="sp-actions__row">
				<?php echo self::qty( $product ); // phpcs:ignore ?>
				<button type="submit" class="<?php echo esc_attr( $btn_class ); ?>"><?php echo esc_html( $args['atc_text'] ); ?></button>
			</div>
			<?php if ( $args['buy_now'] ) : ?>
				<button type="submit" name="slick_buy_now" value="1" class="sp-buynow<?php echo $variable ? ' single_add_to_cart_button' : ''; ?>"><?php echo esc_html( $args['buy_text'] ); ?></button>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}

	private static function simple_form( $product, $args ) {
		if ( $args['stock'] ) {
			echo self::stock_note( $product ); // phpcs:ignore
		}
		if ( ! $product->is_in_stock() ) {
			echo '<button type="button" class="sp-atc sp-atc--disabled" disabled>' . esc_html__( 'Sold out', 'terra-firma' ) . '</button>';
			return;
		}
		?>
		<form class="cart sp-form" action="<?php echo esc_url( apply_filters( 'woocommerce_add_to_cart_form_action', $product->get_permalink() ) ); ?>" method="post" enctype="multipart/form-data">
			<?php do_action( 'woocommerce_before_add_to_cart_button' ); ?>
			<input type="hidden" name="add-to-cart" value="<?php echo esc_attr( $product->get_id() ); ?>" />
			<?php echo self::buttons( $product, $args ); // phpcs:ignore ?>
			<?php do_action( 'woocommerce_after_add_to_cart_button' ); ?>
		</form>
		<?php
	}

	private static function variable_form( $product, $args ) {
		$attributes = $product->get_variation_attributes();
		$available  = $product->get_available_variations();
		$json       = wp_json_encode( $available );
		$defaults   = $product->get_default_attributes();
		?>
		<form class="variations_form cart sp-form" action="<?php echo esc_url( apply_filters( 'woocommerce_add_to_cart_form_action', $product->get_permalink() ) ); ?>" method="post" enctype="multipart/form-data" data-product_id="<?php echo absint( $product->get_id() ); ?>" data-product_variations="<?php echo function_exists( 'wc_esc_json' ) ? wc_esc_json( $json ) : esc_attr( $json ); // phpcs:ignore ?>">
			<?php do_action( 'woocommerce_before_variations_form' ); ?>
			<div class="variations sp-options">
				<?php foreach ( $attributes as $attr => $options ) :
					$label    = wc_attribute_label( $attr, $product );
					$is_color = (bool) preg_match( '/colou?r|shade/i', $attr . ' ' . $label );
					$selected = isset( $defaults[ sanitize_title( $attr ) ] ) ? $defaults[ sanitize_title( $attr ) ] : '';
					?>
					<div class="sp-option" data-sp-option>
						<div class="sp-option__label"><?php echo esc_html( $label ); ?>: <span data-sp-option-value></span></div>
						<div class="sp-swatches<?php echo $is_color ? ' sp-swatches--color' : ''; ?>" role="radiogroup" aria-label="<?php echo esc_attr( $label ); ?>">
							<?php foreach ( self::option_terms( $product, $attr, $options ) as $o ) :
								$color = $is_color ? self::swatch_color( $o ) : '';
								?>
								<button type="button" class="sp-swatch<?php echo $color ? ' sp-swatch--color' : ''; ?>" role="radio" aria-checked="false" data-value="<?php echo esc_attr( $o['value'] ); ?>" data-label="<?php echo esc_attr( $o['name'] ); ?>"<?php echo $color ? ' style="--sw:' . esc_attr( $color ) . '"' : ''; ?> title="<?php echo esc_attr( $o['name'] ); ?>">
									<?php if ( $color ) : ?><span class="screen-reader-text"><?php echo esc_html( $o['name'] ); ?></span><?php else : ?><?php echo esc_html( $o['name'] ); ?><?php endif; ?>
								</button>
							<?php endforeach; ?>
						</div>
						<div class="sp-option__select">
							<?php wc_dropdown_variation_attribute_options( array( 'options' => $options, 'attribute' => $attr, 'product' => $product, 'selected' => $selected ) ); ?>
						</div>
					</div>
				<?php endforeach; ?>
				<a class="reset_variations" href="#" style="display:none"><?php esc_html_e( 'Clear', 'terra-firma' ); ?></a>
			</div>
			<?php if ( $args['stock'] ) : ?>
				<p class="sp-stock sp-stock--hint" data-sp-stock><?php esc_html_e( 'Select options to see availability', 'terra-firma' ); ?></p>
			<?php endif; ?>
			<div class="single_variation_wrap">
				<div class="woocommerce-variation single_variation"></div>
				<?php do_action( 'woocommerce_before_add_to_cart_button' ); ?>
				<?php echo self::buttons( $product, $args, true ); // phpcs:ignore ?>
				<input type="hidden" name="add-to-cart" value="<?php echo absint( $product->get_id() ); ?>" />
				<input type="hidden" name="product_id" value="<?php echo absint( $product->get_id() ); ?>" />
				<input type="hidden" name="variation_id" class="variation_id" value="0" />
				<?php do_action( 'woocommerce_after_add_to_cart_button' ); ?>
			</div>
			<?php do_action( 'woocommerce_after_variations_form' ); ?>
		</form>
		<?php
	}

	/** Attribute options with display names, in the product's term order. */
	private static function option_terms( $product, $attr, $options ) {
		$out = array();
		if ( taxonomy_exists( $attr ) ) {
			$terms = wc_get_product_terms( $product->get_id(), $attr, array( 'fields' => 'all' ) );
			foreach ( $terms as $t ) {
				if ( in_array( $t->slug, $options, true ) ) {
					$out[] = array( 'value' => $t->slug, 'name' => $t->name, 'term_id' => $t->term_id );
				}
			}
		} else {
			foreach ( $options as $o ) {
				$out[] = array( 'value' => $o, 'name' => $o, 'term_id' => 0 );
			}
		}
		return $out;
	}

	private static function swatch_color( $o ) {
		if ( $o['term_id'] ) {
			$c = get_term_meta( $o['term_id'], 'slick_swatch_color', true );
			if ( $c ) {
				return sanitize_hex_color( $c );
			}
		}
		$key = strtolower( preg_replace( '/[^a-z]/i', '', $o['name'] ) );
		if ( isset( self::$color_aliases[ $key ] ) ) {
			return self::$color_aliases[ $key ];
		}
		return in_array( $key, self::$css_colors, true ) ? $key : '';
	}

	private static function external_or_unavailable( $product ) {
		if ( $product->is_type( 'external' ) ) {
			echo '<a class="sp-atc" href="' . esc_url( $product->get_product_url() ) . '" rel="nofollow">' . esc_html( $product->single_add_to_cart_text() ) . '</a>';
			return;
		}
		echo '<button type="button" class="sp-atc sp-atc--disabled" disabled>' . esc_html__( 'Unavailable', 'terra-firma' ) . '</button>';
	}

	/* ------------------------------------------------------------------ */
	/* Delivery + trust                                                     */
	/* ------------------------------------------------------------------ */

	private static function add_business_days( $days ) {
		$d = new DateTime( 'now', wp_timezone() );
		while ( $days > 0 ) {
			$d->modify( '+1 day' );
			if ( (int) $d->format( 'N' ) < 6 ) {
				--$days;
			}
		}
		return $d->getTimestamp();
	}

	public static function delivery() {
		$min = self::opt( 'delivery_min' );
		$max = self::opt( 'delivery_max' );
		if ( '' === $min || '' === $max ) {
			return '';
		}
		$from = wp_date( 'M j', self::add_business_days( (int) $min ) );
		$to   = wp_date( 'M j', self::add_business_days( max( (int) $min, (int) $max ) ) );
		return '<div class="sp-delivery"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7h11v9H3zM14 10h4l3 3v3h-7z"/><circle cx="7" cy="17.5" r="1.8"/><circle cx="17.5" cy="17.5" r="1.8"/></svg>'
			/* translators: 1: start date 2: end date */
			. '<span>' . wp_kses_post( sprintf( __( 'Estimated delivery <strong>%1$s – %2$s</strong>', 'terra-firma' ), esc_html( $from ), esc_html( $to ) ) ) . '</span></div>';
	}

	public static function trust() {
		$lines = array_filter( array_map( 'trim', explode( '|', (string) self::opt( 'trust_lines' ) ) ) );
		if ( ! $lines ) {
			return '';
		}
		$icons = array(
			'<path d="M12 3 5 6v6c0 4.5 3 7.5 7 9 4-1.5 7-4.5 7-9V6l-7-3Z"/><path d="m9 12 2 2 4-4"/>',
			'<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/>',
			'<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
			'<path d="M3 7h11v9H3zM14 10h4l3 3v3h-7z"/>',
		);
		$out = '<ul class="sp-trust">';
		foreach ( array_values( $lines ) as $i => $l ) {
			$out .= '<li><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">' . $icons[ $i % count( $icons ) ] . '</svg><span>' . esc_html( $l ) . '</span></li>';
		}
		return $out . '</ul>';
	}

	/* ------------------------------------------------------------------ */
	/* Details accordion                                                    */
	/* ------------------------------------------------------------------ */

	public static function details( $product = null, $args = array() ) {
		$product = $product ?: self::product();
		if ( ! $product ) {
			return self::placeholder( __( 'Product details', 'terra-firma' ) );
		}
		$args = wp_parse_args( $args, array(
			'description' => true,
			'additional'  => true,
			'shipping'    => true,
			'reviews'     => true,
			'open_first'  => true,
			'extra'       => array(), // [ [ 'title' => '', 'content' => '' ], ... ]
		) );

		$sections = array();
		if ( $args['description'] && $product->get_description() ) {
			$sections[] = array( 'id' => 'sp-description', 'title' => __( 'Description', 'terra-firma' ), 'html' => wpautop( do_shortcode( $product->get_description() ) ) );
		}
		if ( $args['additional'] && ( $product->has_attributes() || $product->has_weight() || $product->has_dimensions() ) ) {
			ob_start();
			wc_display_product_attributes( $product );
			$sections[] = array( 'id' => 'sp-specs', 'title' => __( 'Details & specs', 'terra-firma' ), 'html' => ob_get_clean() );
		}
		foreach ( (array) $args['extra'] as $i => $x ) {
			if ( ! empty( $x['title'] ) ) {
				$sections[] = array( 'id' => 'sp-extra-' . $i, 'title' => $x['title'], 'html' => wpautop( do_shortcode( $x['content'] ) ) );
			}
		}
		if ( $args['shipping'] && self::opt( 'shipping_returns' ) ) {
			$sections[] = array( 'id' => 'sp-shipping', 'title' => __( 'Shipping & returns', 'terra-firma' ), 'html' => wpautop( esc_html( self::opt( 'shipping_returns' ) ) ) );
		}
		if ( $args['reviews'] && wc_review_ratings_enabled() && ( comments_open( $product->get_id() ) || $product->get_review_count() ) && is_singular( 'product' ) ) {
			ob_start();
			comments_template();
			$count      = $product->get_review_count();
			$sections[] = array( 'id' => 'sp-reviews', 'title' => sprintf( __( 'Reviews (%d)', 'terra-firma' ), $count ), 'html' => ob_get_clean() );
		}
		if ( ! $sections ) {
			return '';
		}
		ob_start();
		echo '<div class="sp-accordion">';
		foreach ( $sections as $i => $s ) {
			printf(
				'<details class="sp-acc" id="%1$s"%2$s><summary>%3$s<span class="sp-acc__icon" aria-hidden="true"></span></summary><div class="sp-acc__body">%4$s</div></details>',
				esc_attr( $s['id'] ),
				( 0 === $i && $args['open_first'] ) ? ' open' : '',
				esc_html( $s['title'] ),
				$s['html'] // phpcs:ignore -- built from escaped/kses'd WooCommerce output above.
			);
		}
		echo '</div>';
		return ob_get_clean();
	}

	/* ------------------------------------------------------------------ */
	/* Pairs well with                                                      */
	/* ------------------------------------------------------------------ */

	public static function pairs( $product = null, $args = array() ) {
		$product = $product ?: self::product();
		if ( ! $product ) {
			return self::placeholder( __( 'Pairs well with', 'terra-firma' ) );
		}
		$args = wp_parse_args( $args, array( 'title' => __( 'Pairs well with', 'terra-firma' ), 'limit' => 4, 'source' => 'auto' ) );
		$limit = max( 1, (int) $args['limit'] );

		switch ( $args['source'] ) {
			case 'upsells':
				$ids = $product->get_upsell_ids();
				break;
			case 'cross':
				$ids = $product->get_cross_sell_ids();
				break;
			case 'related':
				$ids = wc_get_related_products( $product->get_id(), $limit );
				break;
			default:
				$ids = array_merge( $product->get_upsell_ids(), $product->get_cross_sell_ids() );
				if ( count( $ids ) < $limit ) {
					$ids = array_merge( $ids, wc_get_related_products( $product->get_id(), $limit * 2, $ids ) );
				}
		}
		$items = array();
		foreach ( array_unique( array_map( 'intval', $ids ) ) as $id ) {
			$p = wc_get_product( $id );
			if ( $p && $p->get_id() !== $product->get_id() && $p->is_visible() ) {
				$items[] = $p;
			}
			if ( count( $items ) >= $limit ) {
				break;
			}
		}
		if ( ! $items ) {
			return self::placeholder( __( 'Pairs well with: add upsells, cross-sells or categories to this product to see suggestions here.', 'terra-firma' ) );
		}
		ob_start();
		?>
		<section class="sp-pairs">
			<?php if ( $args['title'] ) : ?><h2 class="sp-pairs__title"><?php echo esc_html( $args['title'] ); ?></h2><?php endif; ?>
			<div class="sp-pairs__grid" style="--sp-cols:<?php echo esc_attr( min( 4, $limit ) ); ?>">
				<?php foreach ( $items as $p ) :
					$hover = $p->get_gallery_image_ids();
					?>
					<article class="sp-card">
						<a class="sp-card__media" href="<?php echo esc_url( $p->get_permalink() ); ?>">
							<?php echo $p->get_image( 'woocommerce_thumbnail', array( 'class' => 'sp-card__img' ) ); // phpcs:ignore ?>
							<?php if ( $hover ) {
								echo wp_get_attachment_image( $hover[0], 'woocommerce_thumbnail', false, array( 'class' => 'sp-card__img sp-card__img--hover', 'loading' => 'lazy' ) );
							} ?>
							<?php if ( $p->is_on_sale() ) : ?><span class="sp-badge"><?php echo esc_html( self::sale_label( $p ) ); ?></span><?php endif; ?>
						</a>
						<a class="sp-card__name" href="<?php echo esc_url( $p->get_permalink() ); ?>"><?php echo esc_html( $p->get_name() ); ?></a>
						<div class="sp-card__price"><?php echo wp_kses_post( $p->get_price_html() ); ?></div>
						<?php if ( $p->is_type( 'simple' ) && $p->is_purchasable() && $p->is_in_stock() ) : ?>
							<button type="button" class="sp-card__btn" data-sc-add="<?php echo esc_attr( $p->get_id() ); ?>"><?php esc_html_e( 'Quick add', 'terra-firma' ); ?></button>
						<?php else : ?>
							<a class="sp-card__btn" href="<?php echo esc_url( $p->get_permalink() ); ?>"><?php esc_html_e( 'Choose options', 'terra-firma' ); ?></a>
						<?php endif; ?>
					</article>
				<?php endforeach; ?>
			</div>
		</section>
		<?php
		return ob_get_clean();
	}

	/* ------------------------------------------------------------------ */
	/* Sticky add-to-cart bar                                               */
	/* ------------------------------------------------------------------ */

	public static function sticky_bar() {
		if ( ! is_singular( 'product' ) || ! Slick_Cart_Settings::is( 'sticky_atc' ) ) {
			return;
		}
		$product = wc_get_product( get_the_ID() );
		if ( ! $product || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
			return;
		}
		?>
		<div class="sp-sticky" data-sp-sticky aria-hidden="true" inert>
			<div class="sp-sticky__inner">
				<div class="sp-sticky__img"><?php echo $product->get_image( 'woocommerce_gallery_thumbnail' ); // phpcs:ignore ?></div>
				<div class="sp-sticky__text">
					<div class="sp-sticky__name"><?php echo esc_html( $product->get_name() ); ?></div>
					<div class="sp-sticky__price" data-sp-sticky-price><?php echo wp_kses_post( $product->get_price_html() ); ?></div>
				</div>
				<button type="button" class="sp-sticky__btn" data-sp-sticky-btn data-choose="<?php esc_attr_e( 'Choose options', 'terra-firma' ); ?>" data-add="<?php esc_attr_e( 'Add to cart', 'terra-firma' ); ?>">
					<?php echo $product->is_type( 'variable' ) ? esc_html__( 'Choose options', 'terra-firma' ) : esc_html__( 'Add to cart', 'terra-firma' ); ?>
				</button>
			</div>
		</div>
		<?php
	}
}

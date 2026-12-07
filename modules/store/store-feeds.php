<?php
defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/store/class-tf-store-module.php';

class TF_Mod_Store_Feeds extends TF_Store_Module {

	public $id = 'store_feeds';

	const QV = 'tf_feed';

	public function title() {
		return __( 'Product Feeds (Google Shopping & Facebook)', 'terra-firma' );
	}

	public function description() {
		return __( 'A product feed that Google Merchant Center, Facebook & Instagram Shops, Pinterest and Bing can read: prices, sale prices, stock, images, brand, GTIN, categories and variations — kept up to date automatically.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 'brand', 'type' => 'text', 'label' => __( 'Brand to use when a product has none', 'terra-firma' ), 'default' => '', 'placeholder' => get_bloginfo( 'name' ) ),
			array( 'key' => 'google_category', 'type' => 'text', 'label' => __( 'Google product category (ID or path, optional)', 'terra-firma' ), 'default' => '', 'placeholder' => 'Software > Computer Software' ),
			array(
				'key'     => 'condition',
				'type'    => 'select',
				'label'   => __( 'Condition', 'terra-firma' ),
				'options' => array(
					'new'         => __( 'New', 'terra-firma' ),
					'refurbished' => __( 'Refurbished', 'terra-firma' ),
					'used'        => __( 'Used', 'terra-firma' ),
				),
				'default' => 'new',
			),
			array( 'key' => 'variations', 'type' => 'checkbox', 'label' => __( 'List each variation as its own item (recommended)', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'out_of_stock', 'type' => 'checkbox', 'label' => __( 'Include out-of-stock products', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'exclude_cats', 'type' => 'text', 'label' => __( 'Leave out these categories (slugs, comma-separated)', 'terra-firma' ), 'default' => '' ),
			array( 'key' => 'refresh', 'type' => 'number', 'label' => __( 'Rebuild at least every (hours)', 'terra-firma' ), 'default' => 6, 'min' => 1, 'max' => 168 ),
		);
	}

	public static function feed_url() {
		return get_option( 'permalink_structure' ) ? home_url( '/tf-feed/products.xml' ) : add_query_arg( self::QV, 'products', home_url( '/' ) );
	}

	public function card_extra() {
		parent::card_extra();
		if ( TF_Settings::is_enabled( $this->id ) ) {
			echo '<p class="tf-small"><strong>' . esc_html__( 'Feed address:', 'terra-firma' ) . '</strong> <code>' . esc_html( self::feed_url() ) . '</code> <button type="button" class="tf-btn tf-btn-xs tf-copy" data-copy="' . esc_attr( self::feed_url() ) . '">' . esc_html__( 'Copy', 'terra-firma' ) . '</button></p>';
			echo '<p class="tf-muted tf-small">' . esc_html__( 'In Google Merchant Center: Products → Feeds → Add → Scheduled fetch, and paste this address. Facebook: Commerce Manager → Catalog → Data sources → Data feed.', 'terra-firma' ) . '</p>';
		}
	}

	protected function hooks() {
		add_action( 'init', array( $this, 'rewrite' ) );
		add_filter( 'query_vars', array( $this, 'query_vars' ) );
		add_action( 'template_redirect', array( $this, 'serve' ), 1 );
		add_action( 'woocommerce_update_product', array( $this, 'stale' ) );
		add_action( 'woocommerce_new_product', array( $this, 'stale' ) );
		add_action( 'woocommerce_product_set_stock_status', array( $this, 'stale' ) );
		add_action( 'update_option_' . TF_OPTION, array( $this, 'stale' ) );
	}

	public function rewrite() {
		add_rewrite_rule( '^tf-feed/([a-z0-9-]+)\.xml$', 'index.php?' . self::QV . '=$matches[1]', 'top' );
	}

	public function query_vars( $vars ) {
		$vars[] = self::QV;
		return $vars;
	}

	private function file() {
		$up = wp_upload_dir( null, false );
		return trailingslashit( $up['basedir'] ) . 'tf-feeds/products-' . substr( wp_hash( 'tf-feed' ), 0, 10 ) . '.xml';
	}

	public function stale() {
		$f = $this->file();
		if ( is_file( $f ) ) {
			wp_delete_file( $f );
		}
	}

	public function serve() {
		$feed = get_query_var( self::QV );
		if ( 'products' !== $feed ) {
			return;
		}
		$file = $this->file();
		$max  = max( 1, (int) $this->get( 'refresh', 6 ) ) * HOUR_IN_SECONDS;
		if ( ! is_file( $file ) || filemtime( $file ) < time() - $max ) {
			wp_mkdir_p( dirname( $file ) );
			if ( ! is_file( dirname( $file ) . '/index.html' ) ) {
				file_put_contents( dirname( $file ) . '/index.html', '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			}
			file_put_contents( $file, $this->build() ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		status_header( 200 );
		header( 'Content-Type: application/xml; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex' );
		header( 'Cache-Control: public, max-age=900' );
		readfile( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	/* ---------------- Building ---------------- */

	private static function x( $s ) {
		$s = preg_replace( '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', (string) $s );
		return htmlspecialchars( (string) $s, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
	}

	private static function clean_text( $html, $max = 4900 ) {
		$t = html_entity_decode( wp_strip_all_tags( strip_shortcodes( (string) $html ) ), ENT_QUOTES, 'UTF-8' );
		$t = trim( preg_replace( '/\s+/', ' ', $t ) );
		return mb_substr( $t, 0, $max );
	}

	private function brand( $product ) {
		$parent_id = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
		foreach ( array( 'product_brand', 'pwb-brand', 'yith_product_brand', 'pa_brand' ) as $tax ) {
			if ( taxonomy_exists( $tax ) ) {
				$terms = get_the_terms( $parent_id, $tax );
				if ( $terms && ! is_wp_error( $terms ) ) {
					return $terms[0]->name;
				}
			}
		}
		$attr = $product->get_attribute( 'brand' );
		if ( $attr ) {
			return $attr;
		}
		$b = trim( (string) $this->get( 'brand', '' ) );
		return '' !== $b ? $b : get_bloginfo( 'name' );
	}

	private function product_type( $id ) {
		$terms = get_the_terms( $id, 'product_cat' );
		if ( ! $terms || is_wp_error( $terms ) ) {
			return '';
		}
		$term  = $terms[0];
		$chain = array( $term->name );
		while ( $term->parent ) {
			$term = get_term( $term->parent, 'product_cat' );
			if ( ! $term || is_wp_error( $term ) ) {
				break;
			}
			array_unshift( $chain, $term->name );
		}
		return implode( ' > ', $chain );
	}

	private function money( $amount ) {
		return wc_format_decimal( $amount, wc_get_price_decimals() ) . ' ' . get_woocommerce_currency();
	}

	private function item( $p, $parent = null ) {
		$base = $parent ? $parent : $p;
		if ( '' === (string) $p->get_price() ) {
			return '';
		}
		if ( ! $p->is_in_stock() && ! $this->get( 'out_of_stock', true ) ) {
			return '';
		}
		$status       = $p->get_stock_status();
		$availability = 'instock' === $status ? 'in_stock' : ( 'onbackorder' === $status ? 'backorder' : 'out_of_stock' );
		if ( 'yes' === get_post_meta( $base->get_id(), '_tf_preorder', true ) ) {
			$availability = 'preorder';
		}
		$title = $p->get_name();
		$desc  = self::clean_text( $base->get_description() ? $base->get_description() : $base->get_short_description() );
		if ( $parent && $p->get_description() ) {
			$desc = self::clean_text( $p->get_description() );
		}
		$desc  = '' !== $desc ? $desc : $title;
		$img   = wp_get_attachment_image_url( $p->get_image_id() ? $p->get_image_id() : $base->get_image_id(), 'full' );
		$extra = array_slice( array_filter( array_map( 'wp_get_attachment_url', $base->get_gallery_image_ids() ) ), 0, 10 );
		$reg   = (float) wc_get_price_to_display( $p, array( 'price' => $p->get_regular_price() ) );
		$now   = (float) wc_get_price_to_display( $p );
		$gtin  = method_exists( $p, 'get_global_unique_id' ) ? (string) $p->get_global_unique_id() : '';
		$sku   = (string) $p->get_sku();
		$brand = $this->brand( $p );

		$o  = "<item>\n";
		$o .= '<g:id>' . self::x( '' !== $sku ? $sku : 'tf-' . $p->get_id() ) . "</g:id>\n";
		$o .= '<title>' . self::x( mb_substr( $title, 0, 150 ) ) . "</title>\n";
		$o .= '<description>' . self::x( $desc ) . "</description>\n";
		$o .= '<link>' . self::x( $p->get_permalink() ) . "</link>\n";
		if ( $img ) {
			$o .= '<g:image_link>' . self::x( $img ) . "</g:image_link>\n";
		}
		foreach ( $extra as $e ) {
			$o .= '<g:additional_image_link>' . self::x( $e ) . "</g:additional_image_link>\n";
		}
		$o .= '<g:availability>' . $availability . "</g:availability>\n";
		$o .= '<g:price>' . self::x( $this->money( $reg > 0 ? $reg : $now ) ) . "</g:price>\n";
		if ( $p->is_on_sale() && $reg > 0 && $now < $reg ) {
			$o .= '<g:sale_price>' . self::x( $this->money( $now ) ) . "</g:sale_price>\n";
			$from = $p->get_date_on_sale_from();
			$to   = $p->get_date_on_sale_to();
			if ( $from && $to ) {
				$o .= '<g:sale_price_effective_date>' . self::x( $from->format( 'c' ) . '/' . $to->format( 'c' ) ) . "</g:sale_price_effective_date>\n";
			}
		}
		$o .= '<g:brand>' . self::x( $brand ) . "</g:brand>\n";
		if ( '' !== $gtin ) {
			$o .= '<g:gtin>' . self::x( $gtin ) . "</g:gtin>\n";
		}
		if ( '' !== $sku ) {
			$o .= '<g:mpn>' . self::x( $sku ) . "</g:mpn>\n";
		}
		if ( '' === $gtin && '' === $sku ) {
			$o .= "<g:identifier_exists>no</g:identifier_exists>\n";
		}
		$o .= '<g:condition>' . self::x( $this->get( 'condition', 'new' ) ) . "</g:condition>\n";
		$type = $this->product_type( $base->get_id() );
		if ( '' !== $type ) {
			$o .= '<g:product_type>' . self::x( $type ) . "</g:product_type>\n";
		}
		$gcat = trim( (string) $this->get( 'google_category', '' ) );
		if ( '' !== $gcat ) {
			$o .= '<g:google_product_category>' . self::x( $gcat ) . "</g:google_product_category>\n";
		}
		if ( $parent ) {
			$o .= '<g:item_group_id>' . self::x( $parent->get_sku() ? $parent->get_sku() : 'tf-' . $parent->get_id() ) . "</g:item_group_id>\n";
			foreach ( $p->get_variation_attributes( false ) as $attr => $value ) {
				$label = strtolower( wc_attribute_label( $attr, $parent ) );
				if ( taxonomy_exists( $attr ) ) {
					$term  = get_term_by( 'slug', $value, $attr );
					$value = $term ? $term->name : $value;
				}
				if ( '' === (string) $value ) {
					continue;
				}
				if ( in_array( $label, array( 'color', 'colour' ), true ) ) {
					$o .= '<g:color>' . self::x( $value ) . "</g:color>\n";
				} elseif ( 'size' === $label ) {
					$o .= '<g:size>' . self::x( $value ) . "</g:size>\n";
				} elseif ( in_array( $label, array( 'material', 'pattern', 'gender' ), true ) ) {
					$o .= '<g:' . $label . '>' . self::x( $value ) . '</g:' . $label . ">\n";
				}
			}
		}
		if ( $p->get_weight() ) {
			$o .= '<g:shipping_weight>' . self::x( $p->get_weight() . ' ' . get_option( 'woocommerce_weight_unit', 'kg' ) ) . "</g:shipping_weight>\n";
		}
		return $o . "</item>\n";
	}

	public function build() {
		$exclude = array_filter( array_map( 'sanitize_title', array_map( 'trim', explode( ',', (string) $this->get( 'exclude_cats', '' ) ) ) ) );
		$out     = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<rss version="2.0" xmlns:g="http://base.google.com/ns/1.0">' . "\n<channel>\n";
		$out    .= '<title>' . self::x( get_bloginfo( 'name' ) ) . "</title>\n<link>" . self::x( home_url( '/' ) ) . "</link>\n<description>" . self::x( get_bloginfo( 'description' ) ) . "</description>\n";
		$page    = 1;
		do {
			$args = array(
				'status'     => 'publish',
				'visibility' => 'catalog',
				'limit'      => 200,
				'page'       => $page,
				'type'       => array( 'simple', 'variable', 'external' ),
			);
			$ids  = wc_get_products( $args + array( 'return' => 'ids' ) );
			foreach ( $ids as $id ) {
				$p = wc_get_product( $id );
				if ( ! $p || ( $exclude && has_term( $exclude, 'product_cat', $id ) ) ) {
					continue;
				}
				if ( 'yes' === get_post_meta( $id, '_tf_restricted', true ) ) {
					continue; // Members-only products stay out of public feeds.
				}
				if ( $p->is_type( 'variable' ) && $this->get( 'variations', true ) ) {
					foreach ( $p->get_children() as $cid ) {
						$v = wc_get_product( $cid );
						if ( $v && $v->exists() && 'publish' === $v->get_status() ) {
							$out .= $this->item( $v, $p );
						}
					}
				} else {
					$out .= $this->item( $p );
				}
			}
			++$page;
		} while ( count( $ids ) === 200 && $page < 200 );
		return $out . "</channel>\n</rss>\n";
	}
}

return new TF_Mod_Store_Feeds();

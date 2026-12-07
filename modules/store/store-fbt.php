<?php
defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/store/class-tf-store-module.php';

class TF_Mod_Store_FBT extends TF_Store_Module {

	public $id = 'store_fbt';

	const META = '_tf_fbt';
	const CRON = 'tf_fbt_rebuild';

	public function title() {
		return __( 'Frequently Bought Together', 'terra-firma' );
	}

	public function description() {
		return __( 'An Amazon-style “Frequently bought together” box on product pages: the product plus a few that go with it, ticked, with the combined price and one button to add them all. Suggestions come from your cross-sells and from what customers actually bought together.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 'title', 'type' => 'text', 'label' => __( 'Heading', 'terra-firma' ), 'default' => __( 'Frequently bought together', 'terra-firma' ) ),
			array(
				'key'     => 'source',
				'type'    => 'select',
				'label'   => __( 'Suggest', 'terra-firma' ),
				'options' => array(
					'both'    => __( 'Cross-sells first, then what customers bought together', 'terra-firma' ),
					'cross'   => __( 'Only the product’s cross-sells', 'terra-firma' ),
					'history' => __( 'Only what customers bought together', 'terra-firma' ),
				),
				'default' => 'both',
			),
			array( 'key' => 'count', 'type' => 'number', 'label' => __( 'Products to suggest', 'terra-firma' ), 'default' => 2, 'min' => 1, 'max' => 4 ),
			array( 'key' => 'button', 'type' => 'text', 'label' => __( 'Button text', 'terra-firma' ), 'default' => __( 'Add selected to cart', 'terra-firma' ) ),
		);
	}

	protected function card_note() {
		return __( 'Only simple products that are in stock are suggested. “Bought together” data is rebuilt nightly from your last 1,000 orders.', 'terra-firma' );
	}

	public function init() {
		parent::init();
		add_action( self::CRON, array( $this, 'rebuild' ) );
	}

	protected function hooks() {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + 900, 'daily', self::CRON );
		}
		add_action( 'woocommerce_after_single_product_summary', array( $this, 'render' ), 12 );
		add_action( 'wp_loaded', array( $this, 'handle' ), 25 );
	}

	/** Nightly: count which products appear in the same orders. */
	public function rebuild() {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return;
		}
		$pairs = array();
		$page  = 1;
		do {
			$orders = wc_get_orders(
				array(
					'status' => array( 'wc-processing', 'wc-completed' ),
					'limit'  => 200,
					'page'   => $page,
					'type'   => 'shop_order',
				)
			);
			foreach ( $orders as $o ) {
				$ids = array();
				foreach ( $o->get_items() as $item ) {
					$ids[] = (int) $item->get_product_id();
				}
				$ids = array_values( array_unique( array_filter( $ids ) ) );
				foreach ( $ids as $a ) {
					foreach ( $ids as $b ) {
						if ( $a !== $b ) {
							$pairs[ $a ][ $b ] = ( $pairs[ $a ][ $b ] ?? 0 ) + 1;
						}
					}
				}
			}
			++$page;
		} while ( count( $orders ) === 200 && $page <= 5 );
		foreach ( $pairs as $id => $others ) {
			arsort( $others );
			update_post_meta( $id, self::META, array_slice( array_keys( $others ), 0, 8 ) );
		}
	}

	private function eligible( $p, $exclude ) {
		return $p instanceof WC_Product && $p->is_type( 'simple' ) && $p->is_purchasable() && $p->is_in_stock() && 'publish' === $p->get_status() && $p->is_visible() && ! in_array( $p->get_id(), $exclude, true );
	}

	private function suggestions( $product ) {
		$source = $this->get( 'source', 'both' );
		$ids    = array();
		if ( 'history' !== $source ) {
			$ids = array_merge( $ids, $product->get_cross_sell_ids() );
		}
		if ( 'cross' !== $source ) {
			$ids = array_merge( $ids, (array) get_post_meta( $product->get_id(), self::META, true ) );
		}
		$out = array();
		$max = max( 1, min( 4, (int) $this->get( 'count', 2 ) ) );
		foreach ( array_unique( array_map( 'intval', $ids ) ) as $id ) {
			$p = wc_get_product( $id );
			if ( $this->eligible( $p, array( $product->get_id() ) ) ) {
				$out[] = $p;
			}
			if ( count( $out ) >= $max ) {
				break;
			}
		}
		return $out;
	}

	public function render() {
		global $product;
		if ( ! $product instanceof WC_Product || ! $product->is_type( 'simple' ) || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
			return;
		}
		$more = $this->suggestions( $product );
		if ( ! $more ) {
			return;
		}
		$all   = array_merge( array( $product ), $more );
		$total = 0;
		echo '<section class="tf-fbt" style="margin:2em 0;padding:1.2em;border:1px solid rgba(0,0,0,.1);border-radius:8px">';
		echo '<h2 style="font-size:1.25em;margin:0 0 .8em">' . esc_html( (string) $this->get( 'title', __( 'Frequently bought together', 'terra-firma' ) ) ) . '</h2>';
		echo '<div class="tf-fbt-images" style="display:flex;align-items:center;gap:.6em;flex-wrap:wrap;margin-bottom:1em">';
		foreach ( $all as $i => $p ) {
			if ( $i ) {
				echo '<span aria-hidden="true" style="font-size:1.4em;opacity:.5">+</span>';
			}
			echo '<a href="' . esc_url( $p->get_permalink() ) . '" style="width:90px;display:block">' . wp_kses_post( $p->get_image( 'woocommerce_thumbnail', array( 'style' => 'width:90px;height:auto;border-radius:6px' ) ) ) . '</a>';
		}
		echo '</div><form method="post" class="tf-fbt-form">';
		foreach ( $all as $i => $p ) {
			$price  = (float) wc_get_price_to_display( $p );
			$total += $price;
			echo '<p style="margin:.3em 0"><label><input type="checkbox" name="tf_fbt[]" value="' . esc_attr( (string) $p->get_id() ) . '" data-price="' . esc_attr( (string) $price ) . '" checked' . ( 0 === $i ? ' disabled' : '' ) . ' /> ';
			echo ( 0 === $i ? '<strong>' . esc_html__( 'This item:', 'terra-firma' ) . '</strong> ' : '' ) . esc_html( $p->get_name() ) . ' — ' . wp_kses_post( $p->get_price_html() ) . '</label></p>';
			if ( 0 === $i ) {
				echo '<input type="hidden" name="tf_fbt[]" value="' . esc_attr( (string) $p->get_id() ) . '" />';
			}
		}
		$tpl = html_entity_decode( wp_strip_all_tags( wc_price( 0 ) ), ENT_QUOTES, 'UTF-8' );
		echo '<p style="margin:1em 0 .6em;font-weight:600">' . esc_html__( 'Total:', 'terra-firma' ) . ' <span class="tf-fbt-total">' . esc_html( html_entity_decode( wp_strip_all_tags( wc_price( $total ) ), ENT_QUOTES, 'UTF-8' ) ) . '</span></p>';
		echo '<button type="submit" class="button alt">' . esc_html( (string) $this->get( 'button', __( 'Add selected to cart', 'terra-firma' ) ) ) . '</button></form>';
		?>
		<script>
		(function(){var f=document.currentScript.previousElementSibling,dec=<?php echo (int) wc_get_price_decimals(); ?>,tpl=<?php echo wp_json_encode( $tpl ); ?>,zero=(0).toFixed(dec);
		f.addEventListener('change',function(){var t=0;f.querySelectorAll('input[type=checkbox]').forEach(function(c){if(c.checked){t+=parseFloat(c.dataset.price)||0;}});f.querySelector('.tf-fbt-total').textContent=tpl.replace(zero,t.toFixed(dec));});})();
		</script>
		<?php
		echo '</section>';
	}

	public function handle() {
		// phpcs:ignore WordPress.Security.NonceVerification -- adding to one's own cart, like WooCommerce's ?add-to-cart links.
		if ( empty( $_POST['tf_fbt'] ) || ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}
		$ids   = array_slice( array_unique( array_map( 'absint', (array) wp_unslash( $_POST['tf_fbt'] ) ) ), 0, 5 ); // phpcs:ignore WordPress.Security.NonceVerification
		$added = array();
		foreach ( $ids as $id ) {
			$p = wc_get_product( $id );
			if ( ! $this->eligible( $p, array() ) ) {
				continue;
			}
			if ( apply_filters( 'woocommerce_add_to_cart_validation', true, $id, 1 ) && WC()->cart->add_to_cart( $id, 1 ) ) {
				$added[ $id ] = 1;
			}
		}
		if ( $added ) {
			wc_add_to_cart_message( $added, true );
		}
		wp_safe_redirect( 'yes' === get_option( 'woocommerce_cart_redirect_after_add' ) ? wc_get_cart_url() : remove_query_arg( 'added' ) );
		exit;
	}
}

return new TF_Mod_Store_FBT();

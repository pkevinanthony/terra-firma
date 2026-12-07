<?php
defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/store/class-tf-store-module.php';

class TF_Mod_Store_Wishlist extends TF_Store_Module {

	public $id = 'store_wishlist';

	const USER_META = '_tf_wishlist';
	const COOKIE    = 'tf_wishlist';
	const ENDPOINT  = 'wishlist';
	const MAX       = 200;

	public function title() {
		return __( 'Wishlist', 'terra-firma' );
	}

	public function description() {
		return __( 'A heart on products lets shoppers save favourites. Visitors’ lists are kept in their browser and merged into their account when they log in. The list appears under My Account → Wishlist, or anywhere with the [tf_wishlist] shortcode.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 'in_loop', 'type' => 'checkbox', 'label' => __( 'Show the heart in the shop', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'on_single', 'type' => 'checkbox', 'label' => __( 'Show the heart on product pages', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'add_text', 'type' => 'text', 'label' => __( 'Button text', 'terra-firma' ), 'default' => __( 'Add to wishlist', 'terra-firma' ) ),
			array( 'key' => 'added_text', 'type' => 'text', 'label' => __( 'Button text once saved', 'terra-firma' ), 'default' => __( 'Saved to wishlist', 'terra-firma' ) ),
			array( 'key' => 'account_tab', 'type' => 'checkbox', 'label' => __( 'Add a “Wishlist” tab to My Account', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'tab_title', 'type' => 'text', 'label' => __( 'Tab and page title', 'terra-firma' ), 'default' => __( 'Wishlist', 'terra-firma' ) ),
			array( 'key' => 'color', 'type' => 'color', 'label' => __( 'Heart colour', 'terra-firma' ), 'default' => '#d23c3c' ),
		);
	}

	protected function card_note() {
		return __( 'Shortcode for any page: [tf_wishlist]. The Products list gets a “Wishlisted” column counting customers (with accounts) who saved each product.', 'terra-firma' );
	}

	protected function hooks() {
		if ( $this->get( 'in_loop', true ) ) {
			add_action( 'woocommerce_after_shop_loop_item', array( $this, 'loop_button' ), 15 );
		}
		if ( $this->get( 'on_single', true ) ) {
			add_action( 'woocommerce_after_add_to_cart_form', array( $this, 'single_button' ) );
		}
		add_shortcode( 'tf_wishlist', array( $this, 'shortcode' ) );
		add_action( 'wp_ajax_tf_wishlist', array( $this, 'ajax' ) );
		add_action( 'wp_ajax_nopriv_tf_wishlist', array( $this, 'ajax' ) );
		add_action( 'wp_login', array( $this, 'merge_on_login' ), 20, 2 );
		add_action( 'wp_footer', array( $this, 'assets' ) );

		if ( $this->get( 'account_tab', true ) ) {
			add_action( 'init', array( $this, 'endpoint' ) );
			add_filter( 'woocommerce_get_query_vars', array( $this, 'query_vars' ) );
			add_filter( 'woocommerce_account_menu_items', array( $this, 'menu_item' ), 20 );
			add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', array( $this, 'account_page' ) );
			add_filter( 'woocommerce_endpoint_' . self::ENDPOINT . '_title', array( $this, 'endpoint_title' ) );
		}
		add_filter( 'manage_edit-product_columns', array( $this, 'admin_column' ), 40 );
		add_action( 'manage_product_posts_custom_column', array( $this, 'admin_column_value' ), 10, 2 );
	}

	/* ---------------- Storage ---------------- */

	private function clean_ids( $ids ) {
		$ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $ids ) ) ) );
		return array_slice( $ids, 0, self::MAX );
	}

	private function cookie_ids() {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- absint'd below.
		$raw = isset( $_COOKIE[ self::COOKIE ] ) ? wp_unslash( $_COOKIE[ self::COOKIE ] ) : '';
		return $this->clean_ids( explode( '.', (string) $raw ) );
	}

	private function ids() {
		if ( is_user_logged_in() ) {
			return $this->clean_ids( get_user_meta( get_current_user_id(), self::USER_META, true ) );
		}
		return $this->cookie_ids();
	}

	private function save_ids( $ids ) {
		$ids = $this->clean_ids( $ids );
		if ( is_user_logged_in() ) {
			update_user_meta( get_current_user_id(), self::USER_META, $ids );
			return;
		}
		$secure = is_ssl();
		setcookie( self::COOKIE, implode( '.', $ids ), time() + YEAR_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, $secure, false );
		$_COOKIE[ self::COOKIE ] = implode( '.', $ids );
	}

	public function merge_on_login( $login, $user ) {
		$guest = $this->cookie_ids();
		if ( ! $guest || ! $user instanceof WP_User ) {
			return;
		}
		$mine = $this->clean_ids( get_user_meta( $user->ID, self::USER_META, true ) );
		update_user_meta( $user->ID, self::USER_META, $this->clean_ids( array_merge( $mine, $guest ) ) );
		setcookie( self::COOKIE, '', time() - HOUR_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), false );
	}

	public function ajax() {
		$id = isset( $_POST['product'] ) ? absint( $_POST['product'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- checked below for logged-in users.
		// Logged-in lists are protected by a nonce; a visitor's list lives in their own cookie, so there is nothing to forge.
		if ( is_user_logged_in() && ! check_ajax_referer( 'tf_wishlist', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Please reload the page and try again.', 'terra-firma' ) ), 403 );
		}
		$product = $id ? wc_get_product( $id ) : null;
		if ( ! $product || 'publish' !== $product->get_status() ) {
			wp_send_json_error( array( 'message' => __( 'That product isn’t available.', 'terra-firma' ) ), 400 );
		}
		$ids = $this->ids();
		$on  = in_array( $id, $ids, true );
		$ids = $on ? array_diff( $ids, array( $id ) ) : array_merge( $ids, array( $id ) );
		$this->save_ids( $ids );
		if ( is_user_logged_in() ) {
			$this->bump_count( $id, $on ? -1 : 1 ); // Counted for accounts only, so visitors can't inflate it.
		}
		wp_send_json_success(
			array(
				'saved' => ! $on,
				'count' => count( $this->clean_ids( $ids ) ),
			)
		);
	}

	private function bump_count( $product_id, $delta ) {
		$n = (int) get_post_meta( $product_id, '_tf_wishlist_count', true );
		update_post_meta( $product_id, '_tf_wishlist_count', max( 0, $n + $delta ) );
	}

	/* ---------------- Buttons ---------------- */

	private function button( $product, $context ) {
		if ( ! $product instanceof WC_Product ) {
			return '';
		}
		$id    = $product->get_id();
		$saved = is_user_logged_in() && in_array( $id, $this->ids(), true );
		$add   = (string) $this->get( 'add_text', __( 'Add to wishlist', 'terra-firma' ) );
		$done  = (string) $this->get( 'added_text', __( 'Saved to wishlist', 'terra-firma' ) );
		return sprintf(
			'<button type="button" class="tf-wish tf-wish-%1$s%2$s" data-product="%3$d" data-add="%4$s" data-added="%5$s" aria-pressed="%6$s" aria-label="%7$s"><svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M12 21s-7.5-4.6-9.6-9.2C.9 8.4 3 4.5 6.7 4.5c2.1 0 3.6 1.1 4.3 2.4.7-1.3 2.2-2.4 4.3-2.4 3.7 0 5.8 3.9 4.3 7.3C19.5 16.4 12 21 12 21z"/></svg><span class="tf-wish-text">%8$s</span></button>',
			esc_attr( $context ),
			$saved ? ' is-saved' : '',
			$id,
			esc_attr( $add ),
			esc_attr( $done ),
			$saved ? 'true' : 'false',
			esc_attr( $saved ? $done : $add ),
			esc_html( $saved ? $done : $add )
		);
	}

	public function loop_button() {
		global $product;
		echo $this->button( $product, 'loop' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in button().
	}

	public function single_button() {
		global $product;
		echo $this->button( $product, 'single' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in button().
	}

	public function assets() {
		$color = (string) $this->get( 'color', '#d23c3c' );
		$color = sanitize_hex_color( $color ) ? $color : '#d23c3c';
		?>
		<style id="tf-wishlist-css">
		.tf-wish{display:inline-flex;align-items:center;gap:.4em;background:none!important;border:0!important;box-shadow:none!important;padding:.35em 0!important;margin:.25em 0;color:inherit!important;font:inherit;font-size:.9em;cursor:pointer;line-height:1.2}
		.tf-wish svg{fill:none;stroke:<?php echo esc_html( $color ); ?>;stroke-width:2;transition:transform .15s}
		.tf-wish.is-saved svg{fill:<?php echo esc_html( $color ); ?>}
		.tf-wish:hover svg{transform:scale(1.12)}
		.tf-wish-loop .tf-wish-text{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)}
		.tf-wishlist-table{width:100%}.tf-wishlist-table img{width:64px;height:auto}.tf-wishlist-empty{opacity:.75}
		</style>
		<script id="tf-wishlist-js">
		(function(){
			var ajax=<?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>,nonce=<?php echo wp_json_encode( is_user_logged_in() ? wp_create_nonce( 'tf_wishlist' ) : '' ); ?>,guest=<?php echo is_user_logged_in() ? 'false' : 'true'; ?>;
			function set(b,on){b.classList.toggle('is-saved',on);b.setAttribute('aria-pressed',on?'true':'false');var t=on?b.dataset.added:b.dataset.add;b.setAttribute('aria-label',t);var s=b.querySelector('.tf-wish-text');if(s){s.textContent=t;}}
			if(guest){var m=document.cookie.match(/(?:^|; )tf_wishlist=([^;]*)/),ids=m?decodeURIComponent(m[1]).split('.'):[];document.querySelectorAll('.tf-wish').forEach(function(b){set(b,ids.indexOf(b.dataset.product)>-1);});}
			document.addEventListener('click',function(e){
				var b=e.target.closest&&e.target.closest('.tf-wish');if(!b){return;}
				e.preventDefault();e.stopPropagation();
				var fd=new FormData();fd.append('action','tf_wishlist');fd.append('product',b.dataset.product);fd.append('nonce',nonce);
				b.disabled=true;
				fetch(ajax,{method:'POST',body:fd,credentials:'same-origin'}).then(function(r){return r.json();}).then(function(j){
					if(j&&j.success){document.querySelectorAll('.tf-wish[data-product="'+b.dataset.product+'"]').forEach(function(x){set(x,j.data.saved);});
						var row=b.closest('.tf-wishlist-row');if(row&&!j.data.saved){row.remove();}}
				}).finally(function(){b.disabled=false;});
			},true);
		})();
		</script>
		<?php
	}

	/* ---------------- List ---------------- */

	public function shortcode() {
		$ids = $this->ids();
		if ( ! $ids ) {
			return '<p class="tf-wishlist-empty">' . esc_html__( 'Your wishlist is empty. Tap the heart on any product to save it here.', 'terra-firma' ) . '</p>';
		}
		$html = '<table class="shop_table tf-wishlist-table"><thead><tr><th></th><th>' . esc_html__( 'Product', 'terra-firma' ) . '</th><th>' . esc_html__( 'Price', 'terra-firma' ) . '</th><th>' . esc_html__( 'Stock', 'terra-firma' ) . '</th><th></th><th></th></tr></thead><tbody>';
		$shown = 0;
		foreach ( $ids as $id ) {
			$p = wc_get_product( $id );
			if ( ! $p || 'publish' !== $p->get_status() ) {
				continue;
			}
			++$shown;
			$stock = $p->is_in_stock() ? __( 'In stock', 'terra-firma' ) : __( 'Out of stock', 'terra-firma' );
			$cart  = '';
			if ( $p->is_purchasable() && $p->is_in_stock() ) {
				$cart = sprintf(
					'<a href="%s" class="button %s" data-product_id="%d" data-quantity="1" rel="nofollow">%s</a>',
					esc_url( $p->add_to_cart_url() ),
					$p->supports( 'ajax_add_to_cart' ) && $p->is_type( 'simple' ) ? 'add_to_cart_button ajax_add_to_cart' : '',
					$p->get_id(),
					esc_html( $p->add_to_cart_text() )
				);
			}
			$html .= '<tr class="tf-wishlist-row"><td>' . wp_kses_post( $p->get_image( 'woocommerce_gallery_thumbnail' ) ) . '</td><td><a href="' . esc_url( $p->get_permalink() ) . '">' . esc_html( $p->get_name() ) . '</a></td><td>' . wp_kses_post( $p->get_price_html() ) . '</td><td>' . esc_html( $stock ) . '</td><td>' . $cart . '</td><td>' . $this->button( $p, 'list' ) . '</td></tr>';
		}
		$html .= '</tbody></table>';
		if ( ! $shown ) {
			return '<p class="tf-wishlist-empty">' . esc_html__( 'Your wishlist is empty. Tap the heart on any product to save it here.', 'terra-firma' ) . '</p>';
		}
		if ( ! is_user_logged_in() ) {
			$html .= '<p class="tf-muted"><a href="' . esc_url( wc_get_page_permalink( 'myaccount' ) ) . '">' . esc_html__( 'Log in to keep your wishlist on every device.', 'terra-firma' ) . '</a></p>';
		}
		return $html;
	}

	/* ---------------- My Account ---------------- */

	public function endpoint() {
		add_rewrite_endpoint( self::ENDPOINT, EP_ROOT | EP_PAGES );
	}

	public function query_vars( $vars ) {
		$vars[ self::ENDPOINT ] = self::ENDPOINT;
		return $vars;
	}

	public function menu_item( $items ) {
		$out = array();
		foreach ( $items as $k => $v ) {
			if ( 'customer-logout' === $k ) {
				$out[ self::ENDPOINT ] = (string) $this->get( 'tab_title', __( 'Wishlist', 'terra-firma' ) );
			}
			$out[ $k ] = $v;
		}
		if ( ! isset( $out[ self::ENDPOINT ] ) ) {
			$out[ self::ENDPOINT ] = (string) $this->get( 'tab_title', __( 'Wishlist', 'terra-firma' ) );
		}
		return $out;
	}

	public function account_page() {
		echo $this->shortcode(); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in shortcode().
	}

	public function endpoint_title() {
		return (string) $this->get( 'tab_title', __( 'Wishlist', 'terra-firma' ) );
	}

	/* ---------------- Admin ---------------- */

	public function admin_column( $cols ) {
		$cols['tf_saved'] = __( 'Wishlisted', 'terra-firma' );
		return $cols;
	}

	public function admin_column_value( $col, $post_id ) {
		if ( 'tf_saved' === $col ) {
			echo esc_html( (string) (int) get_post_meta( $post_id, '_tf_wishlist_count', true ) );
		}
	}
}

return new TF_Mod_Store_Wishlist();

<?php
defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/store/class-tf-store-module.php';

class TF_Mod_Store_Currency extends TF_Store_Module {

	public $id   = 'store_currency';
	public $wide = true;

	const COOKIE = 'tf_currency';
	const RATES  = 'tf_currency_rates';
	const CRON   = 'tf_currency_rates_update';

	/** Resolved shopper currency for this request. */
	private $active = null;

	public function title() {
		return __( 'Multi-currency', 'terra-firma' );
	}

	public function description() {
		return __( 'Let shoppers see and pay in their own currency. Prices, shipping, coupons and fees convert automatically using daily European Central Bank rates (or your own), with nice rounding like 19.99, a currency switcher, and automatic currency by country.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array(
				'key'         => 'currencies',
				'type'        => 'repeater',
				'label'       => __( 'Extra currencies', 'terra-firma' ),
				'description' => __( 'Your store currency is always included. Leave the rate blank to use the daily rate. Countries: two-letter codes (e.g. DE, FR, IT) for automatic selection.', 'terra-firma' ),
				'default'     => array(),
				'fields'      => array(
					array( 'key' => 'code', 'type' => 'text', 'label' => __( 'Currency code', 'terra-firma' ), 'placeholder' => 'EUR' ),
					array( 'key' => 'rate', 'type' => 'text', 'label' => __( 'Fixed rate (optional)', 'terra-firma' ), 'placeholder' => __( 'automatic', 'terra-firma' ) ),
					array(
						'key'     => 'round',
						'type'    => 'select',
						'label'   => __( 'Round prices', 'terra-firma' ),
						'options' => array(
							''      => __( 'To the cent', 'terra-firma' ),
							'whole' => __( 'To whole numbers', 'terra-firma' ),
							'99'    => __( 'To .99', 'terra-firma' ),
							'95'    => __( 'To .95', 'terra-firma' ),
						),
						'default' => '',
					),
					array( 'key' => 'countries', 'type' => 'text', 'label' => __( 'Countries', 'terra-firma' ), 'placeholder' => 'DE, FR, IT' ),
				),
			),
			array( 'key' => 'markup', 'type' => 'text', 'label' => __( 'Add to automatic rates (%) to cover conversion fees', 'terra-firma' ), 'default' => '0' ),
			array( 'key' => 'by_country', 'type' => 'checkbox', 'label' => __( 'Pick the currency automatically from the visitor’s country', 'terra-firma' ), 'default' => true, 'description' => __( 'Uses WooCommerce’s geolocation (or Cloudflare’s country header). Shoppers can still switch.', 'terra-firma' ) ),
			array( 'key' => 'floating', 'type' => 'checkbox', 'label' => __( 'Show a small currency switcher in the corner of every page', 'terra-firma' ), 'default' => true ),
			array(
				'key'     => 'floating_pos',
				'type'    => 'select',
				'label'   => __( 'Switcher position', 'terra-firma' ),
				'options' => array(
					'left'  => __( 'Bottom left', 'terra-firma' ),
					'right' => __( 'Bottom right', 'terra-firma' ),
				),
				'default' => 'left',
			),
		);
	}

	protected function card_note() {
		return __( 'Shortcode for menus or headers: [tf_currency_switcher]. Check your payment gateways accept each currency (Stripe and PayPal accept most). WooCommerce Analytics adds up orders in different currencies as if they were one.', 'terra-firma' );
	}

	public function card_extra() {
		parent::card_extra();
		if ( ! TF_Settings::is_enabled( $this->id ) || ! function_exists( 'get_woocommerce_currency' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification -- display flag only.
		if ( isset( $_GET['tf_rates'] ) ) {
			echo '<p class="tf-alert tf-alert-' . ( 'ok' === $_GET['tf_rates'] ? 'ok' : 'warn' ) . '">' . esc_html( 'ok' === $_GET['tf_rates'] ? __( 'Rates updated.', 'terra-firma' ) : __( 'Couldn’t reach the European Central Bank. Try again later or enter fixed rates.', 'terra-firma' ) ) . '</p>'; // phpcs:ignore WordPress.Security.NonceVerification
		}
		$base  = get_option( 'woocommerce_currency' );
		$store = (array) get_option( self::RATES, array() );
		$rows  = array();
		foreach ( $this->currencies() as $code => $c ) {
			if ( $code === $base ) {
				continue;
			}
			$rows[] = sprintf( '1 %s = %s %s%s', $base, rtrim( rtrim( number_format( $this->rate( $code ), 6, '.', '' ), '0' ), '.' ), $code, '' !== $c['fixed'] ? ' (' . __( 'fixed', 'terra-firma' ) . ')' : '' );
		}
		if ( $rows ) {
			echo '<p class="tf-small">' . esc_html( implode( ' · ', $rows ) ) . '</p>';
		}
		$when = isset( $store['_time'] ) ? sprintf( /* translators: %s: time */ __( 'Daily rates last fetched %s ago.', 'terra-firma' ), human_time_diff( (int) $store['_time'] ) ) : __( 'Daily rates not fetched yet.', 'terra-firma' );
		echo '<p class="tf-muted tf-small">' . esc_html( $when ) . ' <a class="button button-small" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=tf_currency_rates' ), 'tf_currency_rates' ) ) . '">' . esc_html__( 'Update now', 'terra-firma' ) . '</a></p>';
	}

	public function init() {
		parent::init();
		add_action( self::CRON, array( $this, 'fetch_rates' ) );
		add_action( 'admin_post_tf_currency_rates', array( $this, 'admin_fetch' ) );
	}

	protected function hooks() {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + 120, 'daily', self::CRON );
		}
		add_action( 'wp_loaded', array( $this, 'switch_from_url' ), 5 );
		add_shortcode( 'tf_currency_switcher', array( $this, 'switcher' ) );
		if ( $this->get( 'floating', true ) ) {
			add_action( 'wp_footer', array( $this, 'floating' ) );
		}

		add_filter( 'woocommerce_currency', array( $this, 'currency' ), 999 );
		foreach ( array( 'price', 'regular_price', 'sale_price' ) as $k ) {
			add_filter( 'woocommerce_product_get_' . $k, array( $this, 'product_price' ), 999, 2 );
			add_filter( 'woocommerce_product_variation_get_' . $k, array( $this, 'product_price' ), 999, 2 );
			add_filter( 'woocommerce_variation_prices_' . $k, array( $this, 'variation_price' ), 999, 3 );
		}
		add_filter( 'woocommerce_get_variation_prices_hash', array( $this, 'hash' ), 999 );
		add_filter( 'woocommerce_package_rates', array( $this, 'shipping' ), 999 );
		add_filter( 'woocommerce_shipping_free_shipping_instance_option', array( $this, 'free_shipping_min' ), 20, 3 );
		add_filter( 'woocommerce_coupon_get_amount', array( $this, 'coupon_amount' ), 20, 2 );
		add_filter( 'woocommerce_coupon_get_minimum_amount', array( $this, 'money' ), 20 );
		add_filter( 'woocommerce_coupon_get_maximum_amount', array( $this, 'money' ), 20 );
		add_filter( 'tf_currency_convert', array( $this, 'money' ) );
		add_filter( 'woocommerce_cart_hash', array( $this, 'cart_hash' ) );
		add_filter( 'wc_get_price_decimals', array( $this, 'decimals' ), 20 );
	}

	/* ---------------- Currencies and rates ---------------- */

	/** code => array( fixed, round, countries[] ), base currency first. */
	private function currencies() {
		static $list = null;
		if ( null !== $list ) {
			return $list;
		}
		$base = get_option( 'woocommerce_currency' );
		$list = array(
			$base => array(
				'fixed'     => '1',
				'round'     => '',
				'countries' => array(),
			),
		);
		$all  = function_exists( 'get_woocommerce_currencies' ) ? get_woocommerce_currencies() : array();
		foreach ( (array) $this->get( 'currencies', array() ) as $row ) {
			$code = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) ( $row['code'] ?? '' ) ) );
			if ( 3 !== strlen( $code ) || isset( $list[ $code ] ) || ( $all && ! isset( $all[ $code ] ) ) ) {
				continue;
			}
			$fixed         = trim( (string) ( $row['rate'] ?? '' ) );
			$list[ $code ] = array(
				'fixed'     => is_numeric( wc_format_decimal( $fixed ) ) && (float) wc_format_decimal( $fixed ) > 0 ? wc_format_decimal( $fixed ) : '',
				'round'     => (string) ( $row['round'] ?? '' ),
				'countries' => array_filter( array_map( 'strtoupper', array_map( 'trim', explode( ',', (string) ( $row['countries'] ?? '' ) ) ) ) ),
			);
		}
		return $list;
	}

	public function rate( $code ) {
		$list = $this->currencies();
		if ( ! isset( $list[ $code ] ) || get_option( 'woocommerce_currency' ) === $code ) {
			return 1.0;
		}
		if ( '' !== $list[ $code ]['fixed'] ) {
			return (float) $list[ $code ]['fixed'];
		}
		$rates = (array) get_option( self::RATES, array() );
		if ( empty( $rates[ $code ] ) ) {
			return 1.0; // No rate yet: show base prices rather than wrong ones.
		}
		$markup = (float) wc_format_decimal( (string) $this->get( 'markup', '0' ) );
		return (float) $rates[ $code ] * ( 1 + max( 0, $markup ) / 100 );
	}

	/** Fetch daily rates from the ECB (euro reference rates), rebased on the store currency. */
	public function fetch_rates() {
		$res = wp_safe_remote_get( 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml', array( 'timeout' => 15 ) );
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return false;
		}
		preg_match_all( "/currency=['\"]([A-Z]{3})['\"]\s+rate=['\"]([0-9.]+)['\"]/", (string) wp_remote_retrieve_body( $res ), $m, PREG_SET_ORDER );
		if ( ! $m ) {
			return false;
		}
		$eur = array( 'EUR' => 1.0 );
		foreach ( $m as $r ) {
			$eur[ $r[1] ] = (float) $r[2];
		}
		$base = get_option( 'woocommerce_currency' );
		if ( empty( $eur[ $base ] ) ) {
			return false;
		}
		$out = array( '_time' => time() );
		foreach ( $eur as $code => $v ) {
			$out[ $code ] = $v / $eur[ $base ];
		}
		update_option( self::RATES, $out, true );
		if ( class_exists( 'WC_Cache_Helper' ) ) {
			WC_Cache_Helper::get_transient_version( 'product', true );
		}
		return true;
	}

	public function admin_fetch() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! check_admin_referer( 'tf_currency_rates' ) ) {
			wp_die( esc_html__( 'Sorry, you can’t do that.', 'terra-firma' ) );
		}
		$ok = $this->fetch_rates();
		wp_safe_redirect( add_query_arg( 'tf_rates', $ok ? 'ok' : 'fail', admin_url( 'admin.php?page=terra-firma-modules#module-' . $this->id ) ) );
		exit;
	}

	/* ---------------- Which currency ---------------- */

	private function in_shop_context() {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return false;
		}
		// AJAX calls made from admin screens (e.g. editing an order) stay in the store currency.
		if ( wp_doing_ajax() && false !== strpos( (string) wp_get_referer(), '/wp-admin/' ) ) {
			return false;
		}
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		return false === strpos( $uri, '/wc/v' ) && false === strpos( $uri, 'rest_route=/wc/v' ) && ! wp_doing_cron();
	}

	private function country() {
		if ( ! empty( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ) {
			return strtoupper( substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ), 0, 2 ) );
		}
		if ( class_exists( 'WC_Geolocation' ) ) {
			$geo = WC_Geolocation::geolocate_ip( '', true, false ); // Local database only: no visitor IPs sent to third parties.
			return strtoupper( (string) ( $geo['country'] ?? '' ) );
		}
		return '';
	}

	public function active() {
		if ( null !== $this->active ) {
			return $this->active;
		}
		$base = get_option( 'woocommerce_currency' );
		$list = $this->currencies();
		if ( ! $this->in_shop_context() ) {
			return $base; // Don't cache: the context check is cheap.
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$cookie = isset( $_COOKIE[ self::COOKIE ] ) ? strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) wp_unslash( $_COOKIE[ self::COOKIE ] ) ) ) : '';
		if ( '' !== $cookie && isset( $list[ $cookie ] ) ) {
			$this->active = $cookie;
			return $this->active;
		}
		$this->active = $base;
		if ( $this->get( 'by_country', true ) && '' === $cookie && count( $list ) > 1 && ! headers_sent() ) {
			$cc = $this->country();
			foreach ( $list as $code => $c ) {
				if ( $cc && in_array( $cc, $c['countries'], true ) ) {
					$this->active = $code;
					break;
				}
			}
			$this->remember( $this->active );
		}
		return $this->active;
	}

	private function remember( $code ) {
		if ( headers_sent() ) {
			return;
		}
		setcookie( self::COOKIE, $code, time() + 30 * DAY_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
		$_COOKIE[ self::COOKIE ] = $code;
	}

	public function switch_from_url() {
		// phpcs:disable WordPress.Security.NonceVerification -- a display preference, like a language switcher.
		if ( empty( $_GET['currency'] ) || is_admin() ) {
			return;
		}
		$code = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) wp_unslash( $_GET['currency'] ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		// phpcs:enable
		if ( isset( $this->currencies()[ $code ] ) ) {
			$this->remember( $code );
			$this->active = $code;
			if ( function_exists( 'WC' ) && WC()->cart ) {
				WC()->cart->calculate_totals();
			}
		}
		wp_safe_redirect( remove_query_arg( 'currency' ) );
		exit;
	}

	/* ---------------- Conversion ---------------- */

	private function converting() {
		return $this->active() !== get_option( 'woocommerce_currency' );
	}

	/** Convert a plain money amount (shipping, fees, coupons). */
	public function money( $amount ) {
		if ( '' === $amount || null === $amount || ! is_numeric( $amount ) || ! $this->converting() ) {
			return $amount;
		}
		return round( (float) $amount * $this->rate( $this->active() ), $this->decimals( 2 ) + 2 );
	}

	/** Convert a product price, with the currency's rounding. */
	private function price( $amount ) {
		if ( '' === $amount || null === $amount || ! is_numeric( $amount ) || ! $this->converting() ) {
			return $amount;
		}
		$code  = $this->active();
		$v     = (float) $amount * $this->rate( $code );
		$round = $this->currencies()[ $code ]['round'] ?? '';
		if ( $v > 0 && 'whole' === $round ) {
			$v = round( $v );
		} elseif ( $v > 1 && ( '99' === $round || '95' === $round ) ) {
			$v = ceil( $v ) - ( '99' === $round ? 0.01 : 0.05 );
		} else {
			$v = round( $v, $this->decimals( 2 ) );
		}
		return (string) $v;
	}

	public function currency( $code ) {
		return $this->in_shop_context() ? $this->active() : $code;
	}

	public function product_price( $price, $product ) {
		return $this->price( $price );
	}

	public function variation_price( $price, $variation, $product ) {
		return $this->price( $price );
	}

	public function hash( $hash ) {
		$hash[] = 'tfcur-' . $this->active() . '-' . $this->rate( $this->active() );
		return $hash;
	}

	public function shipping( $rates ) {
		if ( ! $this->converting() ) {
			return $rates;
		}
		foreach ( $rates as $rate ) {
			$rate->set_cost( $this->money( $rate->get_cost() ) );
			$taxes = array();
			foreach ( (array) $rate->get_taxes() as $k => $t ) {
				$taxes[ $k ] = $this->money( $t );
			}
			$rate->set_taxes( $taxes );
		}
		return $rates;
	}

	public function free_shipping_min( $value, $key, $method = null ) {
		return 'min_amount' === $key ? $this->money( $value ) : $value;
	}

	public function coupon_amount( $amount, $coupon ) {
		return $coupon->is_type( array( 'fixed_cart', 'fixed_product' ) ) ? $this->money( $amount ) : $amount;
	}

	public function cart_hash( $hash ) {
		return $this->converting() ? md5( $hash . $this->active() ) : $hash;
	}

	public function decimals( $d ) {
		if ( ! $this->in_shop_context() ) {
			return $d;
		}
		$zero = array( 'JPY', 'KRW', 'VND', 'CLP', 'ISK', 'HUF', 'TWD', 'UGX', 'XAF', 'XOF', 'PYG', 'RWF', 'KMF', 'GNF', 'MGA', 'BIF', 'DJF', 'VUV', 'XPF' );
		return in_array( $this->active(), $zero, true ) ? 0 : $d;
	}

	/* ---------------- Switcher ---------------- */

	public function switcher( $atts = array() ) {
		$list = $this->currencies();
		if ( count( $list ) < 2 ) {
			return '';
		}
		$cur  = $this->active();
		$html = '<form class="tf-currency-switcher" method="get" style="display:inline-block;margin:0"><label><span class="screen-reader-text">' . esc_html__( 'Currency', 'terra-firma' ) . '</span><select name="currency" onchange="this.form.submit()" style="width:auto">';
		foreach ( array_keys( $list ) as $code ) {
			$html .= '<option value="' . esc_attr( $code ) . '"' . selected( $cur, $code, false ) . '>' . esc_html( $code . ' ' . html_entity_decode( get_woocommerce_currency_symbol( $code ), ENT_QUOTES, 'UTF-8' ) ) . '</option>';
		}
		return $html . '</select></label><noscript><button type="submit">' . esc_html__( 'Go', 'terra-firma' ) . '</button></noscript></form>';
	}

	public function floating() {
		if ( is_admin() || count( $this->currencies() ) < 2 ) {
			return;
		}
		$side = 'right' === $this->get( 'floating_pos', 'left' ) ? 'right' : 'left';
		echo '<div class="tf-currency-float" style="position:fixed;bottom:16px;' . esc_attr( $side ) . ':16px;z-index:9990;background:#fff;border:1px solid rgba(0,0,0,.12);border-radius:999px;padding:4px 10px;box-shadow:0 2px 10px rgba(0,0,0,.08);font-size:13px">' . $this->switcher() . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in switcher().
	}
}

return new TF_Mod_Store_Currency();

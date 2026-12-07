<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Google_Analytics extends TF_Module {

	public $id       = 'google_analytics';
	public $category = 'seo';

	/** EEA, UK and Switzerland: where consent is required before analytics cookies. */
	const CONSENT_REGIONS = array( 'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IS', 'IE', 'IT', 'LV', 'LI', 'LT', 'LU', 'MT', 'NL', 'NO', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE', 'GB', 'CH' );

	public function title() {
		return __( 'Google Analytics', 'terra-firma' );
	}

	public function description() {
		return __( 'Adds Google Analytics 4 (or Google Tag Manager) to every page, skips your own visits, supports Consent Mode, and tracks phone and email clicks, missing pages and WooCommerce sales. Connect a service account to see visitors, top pages and traffic sources right in WordPress, and to let your AI agent use them.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 'mode', 'type' => 'select', 'label' => __( 'How to add it', 'terra-firma' ), 'options' => array( 'gtag' => __( 'Google Analytics 4 tag (recommended)', 'terra-firma' ), 'gtm' => __( 'Google Tag Manager container', 'terra-firma' ) ), 'default' => 'gtag' ),
			array( 'key' => 'measurement_id', 'type' => 'text', 'label' => __( 'Measurement ID', 'terra-firma' ), 'default' => '', 'placeholder' => 'G-XXXXXXXXXX', 'description' => __( 'GA4 → Admin → Data streams → your website. Starts with G-.', 'terra-firma' ) ),
			array( 'key' => 'gtm_id', 'type' => 'text', 'label' => __( 'Tag Manager container ID (only for Tag Manager)', 'terra-firma' ), 'default' => '', 'placeholder' => 'GTM-XXXXXXX' ),
			array( 'key' => 'exclude_roles', 'type' => 'multicheck', 'label' => __( 'Don’t count visits from these logged-in roles', 'terra-firma' ), 'options' => $this->role_options(), 'default' => array( 'administrator', 'editor' ) ),
			array(
				'key'         => 'consent',
				'type'        => 'select',
				'label'       => __( 'Consent Mode', 'terra-firma' ),
				'options'     => array(
					'off'    => __( 'Off: measure every visitor', 'terra-firma' ),
					'region' => __( 'Wait for consent in the EU, UK and Switzerland only', 'terra-firma' ),
					'all'    => __( 'Wait for consent everywhere', 'terra-firma' ),
				),
				'default'     => 'off',
				'description' => __( 'Needs a cookie banner that supports Google Consent Mode (Complianz, CookieYes, Cookiebot and others). Until a visitor accepts, Google only receives cookieless pings.', 'terra-firma' ),
			),
			array(
				'key'     => 'events',
				'type'    => 'multicheck',
				'label'   => __( 'Also track', 'terra-firma' ),
				'options' => array(
					'contact'     => __( 'Clicks on phone numbers and email addresses', 'terra-firma' ),
					'not_found'   => __( 'Visits to missing pages (404), with the page that linked to them', 'terra-firma' ),
					'woocommerce' => __( 'WooCommerce: product views, add to cart, checkout and purchases', 'terra-firma' ),
				),
				'default' => array( 'contact', 'not_found', 'woocommerce' ),
			),
			array( 'key' => 'delay', 'type' => 'checkbox', 'label' => __( 'Load Google’s script after the first scroll, tap or click (faster pages, but visitors who leave without interacting aren’t counted)', 'terra-firma' ), 'default' => false ),
			array( 'key' => 'debug', 'type' => 'checkbox', 'label' => __( 'Debug mode: show hits in GA4 → Admin → DebugView', 'terra-firma' ), 'default' => false ),
			array( 'key' => 'property_id', 'type' => 'text', 'label' => __( 'Reports: GA4 property ID (optional)', 'terra-firma' ), 'default' => '', 'placeholder' => '123456789', 'description' => __( 'GA4 → Admin → Property details. A number, not the G- ID.', 'terra-firma' ) ),
			array(
				'key'         => 'service_account',
				'type'        => 'password',
				'secret'      => true,
				'label'       => __( 'Reports: service-account key (JSON)', 'terra-firma' ),
				'default'     => '',
				'description' => __( 'In Google Cloud: enable the “Google Analytics Data API”, create a service account, add a JSON key and paste it here. Then in GA4 → Admin → Property access management, add the service account’s email as a Viewer. Can also live in wp-config.php as <code>TF_GA_SERVICE_ACCOUNT</code>.', 'terra-firma' ),
			),
			array( 'key' => 'widget', 'type' => 'checkbox', 'label' => __( 'Show a visitors summary on the WordPress Dashboard', 'terra-firma' ), 'default' => true ),
		);
	}

	/* ------------------------------------------------------------------ */
	/* Settings card                                                       */
	/* ------------------------------------------------------------------ */

	private function tag_id() {
		$mode = (string) $this->get( 'mode', 'gtag' );
		$id   = strtoupper( trim( (string) $this->get( 'gtm' === $mode ? 'gtm_id' : 'measurement_id', '' ) ) );
		$re   = 'gtm' === $mode ? '/^GTM-[A-Z0-9]{4,12}$/' : '/^G-[A-Z0-9]{4,15}$/';
		return preg_match( $re, $id ) ? $id : '';
	}

	public function card_extra() {
		if ( ! TF_Settings::is_enabled( $this->id ) ) {
			return;
		}
		$id    = $this->tag_id();
		$mode  = (string) $this->get( 'mode', 'gtag' );
		$typed = trim( (string) $this->get( 'gtm' === $mode ? 'gtm_id' : 'measurement_id', '' ) );
		if ( $id ) {
			/* translators: %s: tag ID */
			echo '<p class="tf-small"><span class="tf-pill is-approved">' . esc_html__( 'Measuring', 'terra-firma' ) . '</span> ' . esc_html( sprintf( __( 'Every page sends visits to %s.', 'terra-firma' ), $id ) ) . '</p>';
		} elseif ( '' !== $typed ) {
			echo '<p class="tf-small tf-perf-poor">' . esc_html( 'gtm' === $mode ? __( 'That doesn’t look like a Tag Manager ID (GTM-XXXXXXX), so nothing is added yet.', 'terra-firma' ) : __( 'That doesn’t look like a GA4 Measurement ID (G-XXXXXXXXXX), so nothing is added yet. Universal Analytics IDs (UA-) stopped working in 2024.', 'terra-firma' ) ) . '</p>';
		} else {
			echo '<p class="tf-small tf-muted">' . esc_html__( 'Add your Measurement ID to start.', 'terra-firma' ) . '</p>';
		}
		foreach ( $this->duplicates() as $d ) {
			echo '<p class="tf-small tf-perf-poor">' . esc_html( $d ) . '</p>';
		}
		echo '<p class="tf-row" style="gap:6px">';
		if ( $id ) {
			echo '<a class="tf-btn tf-btn-sm" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=tf_ga_check' ), 'tf_ga_check' ) ) . '">' . esc_html__( 'Check my home page for the tag', 'terra-firma' ) . '</a>';
		}
		if ( TF_GA::reports_ready() ) {
			echo '<a class="tf-btn tf-btn-sm" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=tf_ga_test' ), 'tf_ga_test' ) ) . '">' . esc_html__( 'Test reports', 'terra-firma' ) . '</a>';
		}
		echo '</p>';
	}

	/** Other places that already add Google Analytics. */
	private function duplicates() {
		$out  = array();
		$head = (string) TF_Settings::get_value( 'insert_code', 'head', '' ) . (string) TF_Settings::get_value( 'insert_code', 'body', '' ) . (string) TF_Settings::get_value( 'insert_code', 'footer', '' );
		if ( TF_Settings::is_enabled( 'insert_code' ) && preg_match( '/googletagmanager\.com|gtag\(/i', $head ) ) {
			$out[] = __( 'Insert Head, Body and Footer Code also contains a Google tag. Remove it there, or visits will be counted twice.', 'terra-firma' );
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* Front end                                                           */
	/* ------------------------------------------------------------------ */

	public function init() {
		add_action( 'admin_post_tf_ga_check', array( $this, 'check' ) );
		add_action( 'admin_post_tf_ga_test', array( $this, 'test' ) );
		add_action( 'terra_firma_settings_notices', array( $this, 'notice' ) );
		if ( $this->get( 'widget', true ) ) {
			add_action( 'wp_dashboard_setup', array( $this, 'dashboard' ) );
		}
		if ( is_admin() || ! $this->tag_id() ) {
			return;
		}
		add_action( 'wp_head', array( $this, 'head' ), 1 );
		add_action( 'wp_body_open', array( $this, 'body' ), 1 );
		add_action( 'wp_footer', array( $this, 'footer' ), 99 );
		$ev = (array) $this->get( 'events', array() );
		if ( in_array( 'woocommerce', $ev, true ) ) {
			add_action( 'woocommerce_add_to_cart', array( $this, 'queue_add_to_cart' ), 10, 6 );
			add_action( 'woocommerce_thankyou', array( $this, 'purchase' ), 5 );
		}
	}

	/** Staff, previews and feeds aren't measured. */
	private function skip() {
		if ( is_feed() || is_robots() || is_customize_preview() || ( function_exists( 'is_embed' ) && is_embed() ) ) {
			return true;
		}
		return is_user_logged_in() && $this->user_has_role( (array) $this->get( 'exclude_roles', array() ) );
	}

	private function gtm() {
		return 'gtm' === (string) $this->get( 'mode', 'gtag' );
	}

	/** Attributes that keep Terra Firma's JavaScript optimiser away from the tag. */
	private function keep() {
		return $this->get( 'delay', false ) ? ' data-no-defer' : ' data-no-delay data-no-defer data-no-optimize';
	}

	public function head() {
		if ( $this->skip() ) {
			return;
		}
		$id      = $this->tag_id();
		$consent = (string) $this->get( 'consent', 'off' );
		$js      = 'window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}';
		if ( 'off' !== $consent ) {
			$def = array( 'ad_storage' => 'denied', 'ad_user_data' => 'denied', 'ad_personalization' => 'denied', 'analytics_storage' => 'denied', 'wait_for_update' => 500 );
			if ( 'region' === $consent ) {
				$def['region'] = self::CONSENT_REGIONS;
			}
			$js .= 'gtag("consent","default",' . wp_json_encode( $def ) . ');';
			if ( 'region' === $consent ) {
				$js .= 'gtag("consent","default",{"ad_storage":"granted","ad_user_data":"granted","ad_personalization":"granted","analytics_storage":"granted"});';
			}
			$js .= 'gtag("set","ads_data_redaction",true);';
		}
		$js .= 'window.tfTrack=function(n,p){p=p||{};' . ( $this->gtm()
			? 'if(p.items){dataLayer.push({ecommerce:null});dataLayer.push({event:n,ecommerce:p});}else{var o={event:n};for(var k in p){o[k]=p[k];}dataLayer.push(o);}'
			: 'gtag("event",n,p);' ) . '};';
		echo "<!-- Google Analytics by Terra Firma -->\n";
		if ( $this->gtm() ) {
			echo '<script' . $this->keep() . '>' . $js . '(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({"gtm.start":new Date().getTime(),event:"gtm.js"});var f=d.getElementsByTagName(s)[0],j=d.createElement(s);j.async=true;j.src="https://www.googletagmanager.com/gtm.js?id="+i;f.parentNode.insertBefore(j,f);})(window,document,"script","dataLayer",' . wp_json_encode( $id ) . ');</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- built from validated IDs and JSON.
			return;
		}
		$cfg = $this->get( 'debug', false ) ? array( 'debug_mode' => true ) : new stdClass();
		echo '<script async src="' . esc_url( 'https://www.googletagmanager.com/gtag/js?id=' . $id ) . '"' . $this->keep() . '></script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<script' . $this->keep() . '>' . $js . 'gtag("js",new Date());gtag("config",' . wp_json_encode( $id ) . ',' . wp_json_encode( $cfg ) . ');</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	public function body() {
		if ( $this->gtm() && ! $this->skip() ) {
			echo '<noscript><iframe src="' . esc_url( 'https://www.googletagmanager.com/ns.html?id=' . $this->tag_id() ) . '" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>' . "\n";
		}
	}

	public function footer() {
		if ( $this->skip() ) {
			return;
		}
		$ev  = (array) $this->get( 'events', array() );
		$out = array();
		if ( in_array( 'contact', $ev, true ) ) {
			// The number or address itself isn't sent: only that a contact link was used, and where.
			$out[] = 'document.addEventListener("click",function(e){var a=e.target&&e.target.closest&&e.target.closest("a[href^=\'tel:\'],a[href^=\'mailto:\'],a[href^=\'sms:\']");if(!a)return;var h=a.getAttribute("href");tfTrack(h.indexOf("mailto:")===0?"email_click":"phone_click",{link_text:(a.textContent||"").trim().slice(0,80),page_path:location.pathname});},true);';
		}
		if ( in_array( 'not_found', $ev, true ) && is_404() ) {
			$out[] = 'tfTrack("page_not_found",{page_path:location.pathname+location.search,page_referrer:document.referrer||"(direct)"});';
		}
		if ( in_array( 'woocommerce', $ev, true ) && function_exists( 'WC' ) ) {
			foreach ( $this->woo_events() as $e ) {
				$out[] = 'tfTrack(' . wp_json_encode( $e[0] ) . ',' . wp_json_encode( $e[1] ) . ');';
			}
		}
		if ( $out ) {
			echo '<script' . $this->keep() . '>(function(){if(!window.tfTrack)return;' . implode( '', $out ) . '})();</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- JSON-encoded data.
		}
	}

	/* ------------------------------------------------------------------ */
	/* WooCommerce                                                         */
	/* ------------------------------------------------------------------ */

	private function item( $product, $qty = 1, $price = null ) {
		if ( ! $product || ! is_object( $product ) ) {
			return null;
		}
		$cats = function_exists( 'wc_get_product_terms' ) ? wc_get_product_terms( $product->get_parent_id() ? $product->get_parent_id() : $product->get_id(), 'product_cat', array( 'fields' => 'names' ) ) : array();
		$item = array(
			'item_id'   => (string) ( $product->get_sku() ? $product->get_sku() : $product->get_id() ),
			'item_name' => wp_strip_all_tags( $product->get_name() ),
			'price'     => round( (float) ( null === $price ? $product->get_price() : $price ), 2 ),
			'quantity'  => (int) $qty,
		);
		if ( $cats ) {
			$item['item_category'] = (string) $cats[0];
		}
		if ( $product->is_type( 'variation' ) ) {
			$item['item_variant'] = wp_strip_all_tags( implode( ', ', array_filter( (array) $product->get_variation_attributes() ) ) );
		}
		return $item;
	}

	/** Remember add-to-cart (including AJAX ones) and report it on the next page view. */
	public function queue_add_to_cart( $key, $product_id, $qty, $variation_id = 0, $variation = array(), $data = array() ) {
		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return;
		}
		$p    = wc_get_product( $variation_id ? $variation_id : $product_id );
		$item = $this->item( $p, $qty );
		if ( ! $item ) {
			return;
		}
		$q   = (array) WC()->session->get( 'tf_ga_events', array() );
		$q[] = array( 'add_to_cart', array( 'currency' => get_woocommerce_currency(), 'value' => round( $item['price'] * $item['quantity'], 2 ), 'items' => array( $item ) ) );
		WC()->session->set( 'tf_ga_events', array_slice( $q, -10 ) );
	}

	private function woo_events() {
		$out = array();
		if ( WC()->session ) {
			$out = (array) WC()->session->get( 'tf_ga_events', array() );
			if ( $out ) {
				WC()->session->set( 'tf_ga_events', array() );
			}
		}
		if ( function_exists( 'is_product' ) && is_product() ) {
			$item = $this->item( wc_get_product( get_queried_object_id() ) );
			if ( $item ) {
				$out[] = array( 'view_item', array( 'currency' => get_woocommerce_currency(), 'value' => $item['price'], 'items' => array( $item ) ) );
			}
		}
		if ( function_exists( 'is_checkout' ) && is_checkout() && ! is_order_received_page() && WC()->cart && ! WC()->cart->is_empty() ) {
			$items = array();
			foreach ( WC()->cart->get_cart() as $ci ) {
				$i = $this->item( $ci['data'], $ci['quantity'] );
				if ( $i ) {
					$items[] = $i;
				}
			}
			$out[] = array( 'begin_checkout', array( 'currency' => get_woocommerce_currency(), 'value' => round( (float) WC()->cart->get_total( 'edit' ), 2 ), 'items' => $items ) );
		}
		return $out;
	}

	/** Purchase, sent once per order from the thank-you page. */
	public function purchase( $order_id ) {
		$order = $order_id ? wc_get_order( $order_id ) : null;
		if ( ! $order || $order->get_meta( '_tf_ga_sent' ) || $this->skip() || $order->has_status( array( 'failed', 'cancelled' ) ) ) {
			return;
		}
		$items = array();
		foreach ( $order->get_items() as $li ) {
			$q = max( 1, (int) $li->get_quantity() );
			$i = $this->item( $li->get_product(), $q, (float) $li->get_total() / $q );
			if ( $i ) {
				$items[] = $i;
			}
		}
		$data = array(
			'transaction_id' => (string) $order->get_order_number(),
			'currency'       => $order->get_currency(),
			'value'          => round( (float) $order->get_total(), 2 ),
			'tax'            => round( (float) $order->get_total_tax(), 2 ),
			'shipping'       => round( (float) $order->get_shipping_total(), 2 ),
			'items'          => $items,
		);
		$coupons = $order->get_coupon_codes();
		if ( $coupons ) {
			$data['coupon'] = implode( ',', $coupons );
		}
		$order->update_meta_data( '_tf_ga_sent', time() );
		$order->save();
		echo '<script' . $this->keep() . '>window.tfTrack&&tfTrack("purchase",' . wp_json_encode( $data ) . ');</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- JSON-encoded data.
	}

	/* ------------------------------------------------------------------ */
	/* Admin: checks, reports and the Dashboard widget                      */
	/* ------------------------------------------------------------------ */

	/** Load the home page as a visitor would and look for the tag. */
	public function check() {
		check_admin_referer( 'tf_ga_check' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ) );
		}
		$id = $this->tag_id();
		$r  = wp_remote_get( add_query_arg( 'tf_ga_check', time(), home_url( '/' ) ), array( 'timeout' => 20, 'redirection' => 3, 'sslverify' => false, 'cookies' => array(), 'headers' => array( 'Cache-Control' => 'no-cache' ) ) );
		if ( is_wp_error( $r ) ) {
			$msg = array( 'error', sprintf( /* translators: %s: error */ __( 'Couldn’t load your home page: %s', 'terra-firma' ), $r->get_error_message() ) );
		} else {
			$html  = (string) wp_remote_retrieve_body( $r );
			$ours  = substr_count( $html, 'Google Analytics by Terra Firma' );
			$tags  = preg_match_all( '#googletagmanager\.com/(?:gtag/js|gtm\.js)#i', $html );
			$found = false !== stripos( $html, $id );
			if ( $ours && $found && $tags <= 1 ) {
				$msg = array( 'ok', sprintf( /* translators: %s: ID */ __( 'Found it: your home page sends visits to %s. In GA4, open Reports → Realtime and visit your site in a private window to see yourself arrive.', 'terra-firma' ), $id ) );
			} elseif ( $tags > 1 ) {
				$msg = array( 'error', sprintf( /* translators: %d: count */ __( 'Your home page loads Google’s tag %d times. Another plugin, your theme or header code also adds it, so visits may be counted twice.', 'terra-firma' ), $tags ) );
			} else {
				$msg = array( 'error', __( 'The tag isn’t on your home page yet. If you use a page cache or CDN, clear it and check again.', 'terra-firma' ) );
			}
		}
		set_transient( 'tf_ga_msg_' . get_current_user_id(), $msg, 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=terra-firma-modules#module-google_analytics' ) );
		exit;
	}

	public function test() {
		check_admin_referer( 'tf_ga_test' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ) );
		}
		$rep = TF_GA::report( 28, true );
		$msg = is_wp_error( $rep )
			? array( 'error', sprintf( /* translators: %s: error */ __( 'Reports aren’t working: %s', 'terra-firma' ), $rep->get_error_message() ) )
			: array( 'ok', sprintf( /* translators: 1: users 2: views */ __( 'Reports work: %1$s visitors and %2$s page views in the last 28 days.', 'terra-firma' ), number_format_i18n( $rep['totals']['activeUsers'] ), number_format_i18n( $rep['totals']['screenPageViews'] ) ) );
		set_transient( 'tf_ga_msg_' . get_current_user_id(), $msg, 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=terra-firma-modules#module-google_analytics' ) );
		exit;
	}

	public function notice() {
		$k = 'tf_ga_msg_' . get_current_user_id();
		$m = get_transient( $k );
		if ( ! is_array( $m ) ) {
			return;
		}
		delete_transient( $k );
		echo '<div class="notice notice-' . ( 'ok' === $m[0] ? 'success' : 'error' ) . ' is-dismissible tf-keep"><p>' . esc_html( $m[1] ) . '</p></div>';
	}

	public function dashboard() {
		if ( current_user_can( 'manage_options' ) || current_user_can( 'edit_others_posts' ) ) {
			wp_add_dashboard_widget( 'tf_ga_widget', __( 'Visitors (Google Analytics)', 'terra-firma' ), array( $this, 'widget' ) );
		}
	}

	public function widget() {
		if ( ! TF_GA::reports_ready() ) {
			echo '<p>' . esc_html__( 'Add a GA4 property ID and a service-account key in the Google Analytics module to see visitors here.', 'terra-firma' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=terra-firma-modules#module-google_analytics' ) ) . '">' . esc_html__( 'Set up', 'terra-firma' ) . '</a></p>';
			return;
		}
		$rep = TF_GA::report( 28 );
		if ( is_wp_error( $rep ) ) {
			echo '<p style="color:#b32d2e">' . esc_html( $rep->get_error_message() ) . '</p>';
			return;
		}
		$t     = $rep['totals'];
		$p     = $rep['previous'];
		$stats = array(
			array( __( 'Visitors', 'terra-firma' ), number_format_i18n( $t['activeUsers'] ), TF_GA::change( $t['activeUsers'], $p['activeUsers'] ) ),
			array( __( 'Page views', 'terra-firma' ), number_format_i18n( $t['screenPageViews'] ), TF_GA::change( $t['screenPageViews'], $p['screenPageViews'] ) ),
			array( __( 'Engaged', 'terra-firma' ), round( $t['engagementRate'] * 100 ) . '%', TF_GA::change( $t['engagementRate'], $p['engagementRate'] ) ),
		);
		$max = max( 1, max( wp_list_pluck( $rep['trend'], 'users' ) ? wp_list_pluck( $rep['trend'], 'users' ) : array( 1 ) ) );
		?>
		<style>
		.tf-ga-stats{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin:0 0 12px}.tf-ga-stats div{background:#f6f7f7;border-radius:8px;padding:8px 10px}.tf-ga-stats b{display:block;font-size:20px;line-height:1.3}.tf-ga-stats small{color:#646970}.tf-ga-up{color:#1F7A4D}.tf-ga-down{color:#b32d2e}
		.tf-ga-spark{display:flex;align-items:flex-end;gap:2px;height:44px;margin:0 0 12px}.tf-ga-spark i{flex:1;background:#2F7470;opacity:.75;border-radius:2px 2px 0 0;min-height:2px}
		.tf-ga-list{width:100%;border-collapse:collapse}.tf-ga-list td{padding:4px 0;border-top:1px solid #f0f0f1}.tf-ga-list td:last-child{text-align:right;color:#646970}
		</style>
		<div class="tf-ga-stats">
			<?php foreach ( $stats as $s ) : ?>
				<div><small><?php echo esc_html( $s[0] ); ?></small><b><?php echo esc_html( $s[1] ); ?></b><?php if ( null !== $s[2] ) : ?><small class="<?php echo $s[2] >= 0 ? 'tf-ga-up' : 'tf-ga-down'; ?>"><?php echo esc_html( ( $s[2] >= 0 ? '▲ ' : '▼ ' ) . abs( $s[2] ) . '%' ); ?></small><?php endif; ?></div>
			<?php endforeach; ?>
		</div>
		<div class="tf-ga-spark" aria-label="<?php esc_attr_e( 'Visitors per day', 'terra-firma' ); ?>">
			<?php foreach ( $rep['trend'] as $d ) : ?>
				<i style="height:<?php echo (int) round( $d['users'] / $max * 100 ); ?>%" title="<?php echo esc_attr( $d['date'] . ': ' . $d['users'] ); ?>"></i>
			<?php endforeach; ?>
		</div>
		<strong><?php esc_html_e( 'Top pages', 'terra-firma' ); ?></strong>
		<table class="tf-ga-list">
			<?php foreach ( array_slice( $rep['pages'], 0, 5 ) as $pg ) : ?>
				<tr><td><a href="<?php echo esc_url( home_url( $pg['path'] ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $pg['path'] ); ?></a></td><td><?php echo esc_html( number_format_i18n( $pg['views'] ) ); ?></td></tr>
			<?php endforeach; ?>
		</table>
		<?php if ( $rep['channels'] ) : ?>
			<p style="margin:12px 0 0"><strong><?php esc_html_e( 'Where visitors come from:', 'terra-firma' ); ?></strong> <?php echo esc_html( implode( ' · ', array_map( function ( $c ) { return $c['channel'] . ' ' . number_format_i18n( $c['sessions'] ); }, array_slice( $rep['channels'], 0, 4 ) ) ) ); ?></p>
		<?php endif; ?>
		<p class="description" style="margin-top:10px"><?php esc_html_e( 'Last 28 days compared with the 28 before, updated hourly.', 'terra-firma' ); ?></p>
		<?php
	}
}

return new TF_Mod_Google_Analytics();

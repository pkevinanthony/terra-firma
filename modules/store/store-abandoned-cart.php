<?php
defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/store/class-tf-store-module.php';

class TF_Mod_Store_Abandoned_Cart extends TF_Store_Module {

	public $id   = 'store_abandoned_cart';
	public $wide = true;

	const DB_OPTION    = 'tf_carts_db';
	const DB_VERSION   = 1;
	const CRON         = 'tf_abandoned_cart_cron';
	const UNSUB_OPTION = 'tf_cart_unsub';
	const STEPS        = 3;

	/** True while a reminder link is rebuilding the cart. */
	private $restoring = false;

	public function title() {
		return __( 'Abandoned Cart Reminders', 'terra-firma' );
	}

	public function description() {
		return __( 'When a shopper leaves without checking out, send up to three friendly reminder emails with a one-click link that restores their cart — optionally with a single-use discount code. See how many carts were recovered and what they were worth.', 'terra-firma' );
	}

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'tf_carts';
	}

	private function step_defaults( $n ) {
		$d = array(
			1 => array( 1, __( 'You left something in your cart', 'terra-firma' ), __( 'Still thinking it over?', 'terra-firma' ), __( "Hi {first_name},\n\nYou left these in your cart at {site}:\n\n{cart}\n\n{button}\n\nAny questions? Just reply to this email.", 'terra-firma' ), 0 ),
			2 => array( 24, __( 'Your cart is waiting', 'terra-firma' ), __( 'We saved your cart', 'terra-firma' ), __( "Hi {first_name},\n\nYour cart is still here whenever you’re ready:\n\n{cart}\n\n{button}", 'terra-firma' ), 0 ),
			3 => array( 72, __( 'A little something to help you decide', 'terra-firma' ), __( '{discount}% off your cart', 'terra-firma' ), __( "Hi {first_name},\n\nHere’s {discount}% off to finish your order. Use code {coupon} before {expires} — or just click below and it’s applied for you.\n\n{cart}\n\n{button}", 'terra-firma' ), 10 ),
		);
		return $d[ $n ];
	}

	public function fields() {
		$f = array(
			array( 'key' => 's_capture', 'type' => 'section', 'label' => __( 'Which carts', 'terra-firma' ) ),
			array( 'key' => 'guests', 'type' => 'checkbox', 'label' => __( 'Include visitors who typed their email at checkout (not just logged-in customers)', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'notice', 'type' => 'text', 'label' => __( 'Note under the checkout email field (blank = none)', 'terra-firma' ), 'default' => __( 'We’ll save your cart and may email you a reminder. You can unsubscribe any time.', 'terra-firma' ) ),
			array( 'key' => 'min_total', 'type' => 'text', 'label' => __( 'Only carts worth at least (blank = any)', 'terra-firma' ), 'default' => '' ),
			array( 'key' => 'return_to', 'type' => 'select', 'label' => __( 'Reminder links take shoppers to', 'terra-firma' ), 'options' => array( 'checkout' => __( 'Checkout', 'terra-firma' ), 'cart' => __( 'Cart', 'terra-firma' ) ), 'default' => 'checkout' ),
			array( 'key' => 'keep_days', 'type' => 'number', 'label' => __( 'Delete cart records after (days)', 'terra-firma' ), 'default' => 90, 'min' => 7, 'max' => 730 ),
		);
		for ( $n = 1; $n <= self::STEPS; $n++ ) {
			$d = $this->step_defaults( $n );
			/* translators: %d: email number */
			$f[] = array( 'key' => 's_step' . $n, 'type' => 'section', 'label' => sprintf( __( 'Reminder %d', 'terra-firma' ), $n ), 'description' => 1 === $n ? __( 'Placeholders: {first_name} {site} {cart} {button} {link} {coupon} {discount} {expires}. An unsubscribe link is added automatically.', 'terra-firma' ) : '' );
			$f[] = array( 'key' => 'on' . $n, 'type' => 'checkbox', 'label' => __( 'Send this reminder', 'terra-firma' ), 'default' => 3 !== $n );
			$f[] = array( 'key' => 'delay' . $n, 'type' => 'number', 'label' => __( 'Hours after the cart was last changed', 'terra-firma' ), 'default' => $d[0], 'min' => 1, 'max' => 720 );
			$f[] = array( 'key' => 'subject' . $n, 'type' => 'text', 'label' => __( 'Subject', 'terra-firma' ), 'default' => $d[1] );
			$f[] = array( 'key' => 'heading' . $n, 'type' => 'text', 'label' => __( 'Heading', 'terra-firma' ), 'default' => $d[2] );
			$f[] = array( 'key' => 'body' . $n, 'type' => 'textarea', 'rows' => 6, 'label' => __( 'Message', 'terra-firma' ), 'default' => $d[3] );
			$f[] = array( 'key' => 'coupon' . $n, 'type' => 'number', 'label' => __( 'Include a single-use discount code of this % (0 = none)', 'terra-firma' ), 'default' => $d[4], 'min' => 0, 'max' => 90 );
		}
		$f[] = array( 'key' => 'coupon_days', 'type' => 'number', 'label' => __( 'Discount codes expire after (days)', 'terra-firma' ), 'default' => 7, 'min' => 1, 'max' => 90 );
		return $f;
	}

	protected function card_note() {
		return __( 'Reminders go out from WordPress’s scheduler, checked every 15 minutes. Carts are saved once we know the shopper’s email; placing an order stops the reminders.', 'terra-firma' );
	}

	public function card_extra() {
		parent::card_extra();
		if ( ! TF_Settings::is_enabled( $this->id ) || (int) get_option( self::DB_OPTION, 0 ) < self::DB_VERSION ) {
			return;
		}
		global $wpdb;
		$t     = self::table();
		$since = gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$stats = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS carts, SUM(sent > 0) AS reminded, SUM(status = 'recovered') AS recovered, SUM(CASE WHEN status = 'recovered' THEN total ELSE 0 END) AS value, SUM(status = 'open') AS open_now FROM {$t} WHERE created >= %s", $since ) );
		$rows  = $wpdb->get_results( "SELECT email, total, currency, sent, status, updated FROM {$t} ORDER BY updated DESC LIMIT 8" );
		// phpcs:enable
		echo '<p class="tf-small"><strong>' . esc_html__( 'Last 30 days', 'terra-firma' ) . '</strong> — ';
		printf(
			/* translators: 1: carts, 2: reminded, 3: recovered, 4: value */
			esc_html__( '%1$d carts saved · %2$d reminded · %3$d recovered worth %4$s', 'terra-firma' ),
			(int) ( $stats->carts ?? 0 ),
			(int) ( $stats->reminded ?? 0 ),
			(int) ( $stats->recovered ?? 0 ),
			esc_html( wp_strip_all_tags( wc_price( (float) ( $stats->value ?? 0 ) ) ) )
		);
		echo '</p>';
		echo '<p>';
		for ( $n = 1; $n <= self::STEPS; $n++ ) {
			/* translators: %d: reminder number */
			echo '<a class="button button-small" target="_blank" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=tf_cart_preview&step=' . $n ), 'tf_cart_preview' ) ) . '">' . esc_html( sprintf( __( 'Preview reminder %d', 'terra-firma' ), $n ) ) . '</a> ';
		}
		echo '</p>';
		if ( $rows ) {
			$labels = array(
				'open'         => __( 'Waiting', 'terra-firma' ),
				'ordered'      => __( 'Ordered', 'terra-firma' ),
				'recovered'    => __( 'Recovered', 'terra-firma' ),
				'unsubscribed' => __( 'Unsubscribed', 'terra-firma' ),
				'lost'         => __( 'Gave up', 'terra-firma' ),
			);
			echo '<table class="widefat striped tf-small"><thead><tr><th>' . esc_html__( 'Email', 'terra-firma' ) . '</th><th>' . esc_html__( 'Cart', 'terra-firma' ) . '</th><th>' . esc_html__( 'Reminders', 'terra-firma' ) . '</th><th>' . esc_html__( 'Status', 'terra-firma' ) . '</th><th>' . esc_html__( 'Last change', 'terra-firma' ) . '</th></tr></thead><tbody>';
			foreach ( $rows as $r ) {
				echo '<tr><td>' . esc_html( $r->email ) . '</td><td>' . esc_html( wp_strip_all_tags( wc_price( (float) $r->total, array( 'currency' => $r->currency ) ) ) ) . '</td><td>' . esc_html( (string) (int) $r->sent ) . '</td><td>' . esc_html( $labels[ $r->status ] ?? $r->status ) . '</td><td>' . esc_html( sprintf( /* translators: %s: time */ __( '%s ago', 'terra-firma' ), human_time_diff( strtotime( $r->updated . ' UTC' ) ) ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
	}

	public function init() {
		parent::init();
		add_filter( 'cron_schedules', array( $this, 'schedules' ) );
		add_action( self::CRON, array( $this, 'run' ) );
		add_action( 'admin_post_tf_cart_preview', array( $this, 'preview' ) );
	}

	/** Show a reminder in the browser with sample products (nothing is sent or created). */
	public function preview() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! check_admin_referer( 'tf_cart_preview' ) || ! class_exists( 'WooCommerce' ) ) {
			wp_die( esc_html__( 'Sorry, you can’t do that.', 'terra-firma' ) );
		}
		$n     = isset( $_GET['step'] ) ? min( self::STEPS, max( 1, absint( $_GET['step'] ) ) ) : 1;
		$items = array();
		foreach ( wc_get_products( array( 'limit' => 2, 'status' => 'publish', 'type' => array( 'simple' ) ) ) as $p ) {
			$items[] = array(
				'product_id'   => $p->get_id(),
				'variation_id' => 0,
				'quantity'     => 1,
			);
		}
		$user = wp_get_current_user();
		$row  = (object) array(
			'id'         => 0,
			'token'      => str_repeat( '0', 32 ),
			'email'      => $user->user_email,
			'first_name' => $user->first_name ? $user->first_name : $user->display_name,
			'cart'       => wp_json_encode( $items ),
			'currency'   => get_woocommerce_currency(),
			'coupon'     => 'BACK-SAMPLE1',
		);
		list( $subject, $html ) = $this->build_reminder( $row, $n );
		echo '<div style="font:14px sans-serif;padding:10px 16px;background:#fff8e5;border-bottom:1px solid #e5d9b6">' . esc_html__( 'Preview only — nothing was sent.', 'terra-firma' ) . ' <strong>' . esc_html__( 'Subject:', 'terra-firma' ) . '</strong> ' . esc_html( $subject ) . '</div>';
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
		exit;
	}

	public function schedules( $s ) {
		$s['tf_15min'] = array(
			'interval' => 15 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every 15 minutes', 'terra-firma' ),
		);
		return $s;
	}

	protected function hooks() {
		$this->maybe_install();
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + 300, 'tf_15min', self::CRON );
		}
		add_action( 'woocommerce_cart_updated', array( $this, 'sync' ), 50 );
		add_action( 'wp_ajax_tf_cart_email', array( $this, 'ajax_email' ) );
		add_action( 'wp_ajax_nopriv_tf_cart_email', array( $this, 'ajax_email' ) );
		add_action( 'wp_footer', array( $this, 'capture_script' ) );
		add_filter( 'woocommerce_billing_fields', array( $this, 'email_notice' ), 20 );
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'ordered' ), 20 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'ordered' ), 20 );
		add_action( 'wp_loaded', array( $this, 'links' ), 25 );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_eraser' ) );
	}

	public function maybe_install() {
		if ( (int) get_option( self::DB_OPTION, 0 ) >= self::DB_VERSION ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$t = self::table();
		dbDelta(
			"CREATE TABLE {$t} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			token char(32) NOT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			email varchar(190) NOT NULL DEFAULT '',
			first_name varchar(100) NOT NULL DEFAULT '',
			cart longtext NOT NULL,
			total decimal(18,4) NOT NULL DEFAULT 0,
			currency char(3) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'open',
			sent tinyint(3) unsigned NOT NULL DEFAULT 0,
			coupon varchar(60) NOT NULL DEFAULT '',
			order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			clicked datetime NULL DEFAULT NULL,
			created datetime NOT NULL,
			updated datetime NOT NULL,
			last_sent datetime NULL DEFAULT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY token (token),
			KEY email (email),
			KEY status_updated (status,updated)
			) {$wpdb->get_charset_collate()};"
		);
		update_option( self::DB_OPTION, self::DB_VERSION, false );
	}

	/* ---------------- Capture ---------------- */

	private function session_email() {
		if ( is_user_logged_in() ) {
			$u = wp_get_current_user();
			return array( $u->user_email, $u->first_name );
		}
		if ( ! $this->get( 'guests', true ) || ! WC()->session ) {
			return array( '', '' );
		}
		return array( (string) WC()->session->get( 'tf_cart_email' ), (string) WC()->session->get( 'tf_cart_name' ) );
	}

	private function unsubscribed( $email ) {
		$list = (array) get_option( self::UNSUB_OPTION, array() );
		return in_array( wp_hash( strtolower( $email ) ), $list, true );
	}

	/** Save or update this shopper's cart. */
	public function sync() {
		if ( $this->restoring || ( is_admin() && ! wp_doing_ajax() ) || ! function_exists( 'WC' ) || ! WC()->cart || ! WC()->session ) {
			return;
		}
		list( $email, $name ) = $this->session_email();
		if ( '' === $email || ! is_email( $email ) || $this->unsubscribed( $email ) ) {
			return;
		}
		global $wpdb;
		$t   = self::table();
		$id  = (int) WC()->session->get( 'tf_cart_id' );
		$now = current_time( 'mysql', true );

		if ( WC()->cart->is_empty() ) {
			if ( $id ) {
				$wpdb->delete( $t, array( 'id' => $id, 'status' => 'open' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				WC()->session->set( 'tf_cart_id', null );
				WC()->session->set( 'tf_cart_hash', null );
			}
			return;
		}
		$items = array();
		foreach ( WC()->cart->get_cart() as $item ) {
			$items[] = array(
				'product_id'   => (int) $item['product_id'],
				'variation_id' => (int) $item['variation_id'],
				'quantity'     => (int) $item['quantity'],
				'variation'    => isset( $item['variation'] ) ? (array) $item['variation'] : array(),
			);
		}
		$total = (float) WC()->cart->get_cart_contents_total() + (float) WC()->cart->get_cart_contents_tax();
		$min   = $this->amount( 'min_total' );
		if ( null !== $min && $total < $min ) {
			return;
		}
		$json = wp_json_encode( $items );
		$hash = md5( $json . $email );
		if ( $id && WC()->session->get( 'tf_cart_hash' ) === $hash ) {
			return;
		}
		$data = array(
			'user_id'    => get_current_user_id(),
			'email'      => $email,
			'first_name' => mb_substr( $name, 0, 100 ),
			'cart'       => $json,
			'total'      => $total,
			'currency'   => get_woocommerce_currency(),
			'updated'    => $now,
		);
		$row = $id ? $wpdb->get_row( $wpdb->prepare( "SELECT id, status FROM {$t} WHERE id = %d", $id ) ) : null; // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $row && 'open' === $row->status ) {
			$wpdb->update( $t, $data, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			// Close any older open cart for this email, then start a fresh one.
			$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET status = 'lost' WHERE email = %s AND status = 'open'", $email ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$data['token']   = wp_generate_password( 32, false );
			$data['created'] = $now;
			$data['status']  = 'open';
			$wpdb->insert( $t, $data ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			WC()->session->set( 'tf_cart_id', (int) $wpdb->insert_id );
		}
		WC()->session->set( 'tf_cart_hash', $hash );
	}

	public function ajax_email() {
		check_ajax_referer( 'tf_cart_email', 'nonce' );
		if ( ! $this->get( 'guests', true ) || ! WC()->session ) {
			wp_send_json_success();
		}
		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$name  = isset( $_POST['first_name'] ) ? sanitize_text_field( wp_unslash( $_POST['first_name'] ) ) : '';
		if ( ! is_email( $email ) ) {
			wp_send_json_success();
		}
		if ( ! WC()->session->has_session() ) {
			WC()->session->set_customer_session_cookie( true );
		}
		WC()->session->set( 'tf_cart_email', $email );
		if ( '' !== $name ) {
			WC()->session->set( 'tf_cart_name', $name );
		}
		WC()->session->set( 'tf_cart_hash', null );
		$this->sync();
		wp_send_json_success();
	}

	public function capture_script() {
		if ( is_user_logged_in() || ! $this->get( 'guests', true ) || ! function_exists( 'is_checkout' ) || ! is_checkout() || is_wc_endpoint_url( 'order-received' ) ) {
			return;
		}
		$notice = (string) $this->get( 'notice', '' );
		?>
		<script id="tf-cart-capture">
		(function(){
			var url=<?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>,nonce=<?php echo wp_json_encode( wp_create_nonce( 'tf_cart_email' ) ); ?>,notice=<?php echo wp_json_encode( $notice ); ?>,last='';
			function val(sel){var e=document.querySelector(sel);return e?e.value.trim():'';}
			function send(){
				var email=val('#billing_email')||val('.wc-block-checkout input[type=email]')||val('#email');
				if(!email||email===last||!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)){return;}
				last=email;var fd=new FormData();fd.append('action','tf_cart_email');fd.append('nonce',nonce);fd.append('email',email);
				fd.append('first_name',val('#billing_first_name')||val('#billing-first_name')||val('#shipping-first_name'));
				navigator.sendBeacon?navigator.sendBeacon(url,fd):fetch(url,{method:'POST',body:fd,credentials:'same-origin'});
			}
			document.addEventListener('change',function(e){if(e.target&&e.target.type==='email'){send();}},true);
			document.addEventListener('blur',function(e){if(e.target&&e.target.type==='email'){send();}},true);
			// Block checkout: add the note under its email field once it renders.
			if(notice){var tries=0,t=setInterval(function(){var f=document.querySelector('.wc-block-checkout input[type=email]');if(f&&!document.getElementById('tf-cart-notice')){var p=document.createElement('p');p.id='tf-cart-notice';p.style.cssText='font-size:.8em;opacity:.75;margin:.4em 0 0';p.textContent=notice;(f.closest('.wc-block-components-text-input')||f.parentNode).appendChild(p);}if(f||++tries>40){clearInterval(t);}},250);}
		})();
		</script>
		<?php
	}

	public function email_notice( $fields ) {
		$notice = (string) $this->get( 'notice', '' );
		if ( '' !== $notice && isset( $fields['billing_email'] ) && ! is_user_logged_in() && $this->get( 'guests', true ) ) {
			$fields['billing_email']['description'] = $notice;
		}
		return $fields;
	}

	public function ordered( $order ) {
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order );
		if ( ! $order ) {
			return;
		}
		global $wpdb;
		$t   = self::table();
		$ids = array();
		if ( WC()->session && WC()->session->get( 'tf_cart_id' ) ) {
			$ids[] = (int) WC()->session->get( 'tf_cart_id' );
		}
		$email = $order->get_billing_email();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $email ) {
			$ids = array_merge( $ids, array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$t} WHERE email = %s AND status = 'open'", $email ) ) ) );
		}
		foreach ( array_unique( array_filter( $ids ) ) as $id ) {
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT sent, clicked, status FROM {$t} WHERE id = %d", $id ) );
			if ( ! $row || 'open' !== $row->status ) {
				continue;
			}
			$wpdb->update(
				$t,
				array(
					'status'   => ( (int) $row->sent > 0 || $row->clicked ) ? 'recovered' : 'ordered',
					'order_id' => $order->get_id(),
					'total'    => (float) $order->get_total(),
					'updated'  => current_time( 'mysql', true ),
				),
				array( 'id' => $id )
			);
		}
		// phpcs:enable
		if ( WC()->session ) {
			WC()->session->set( 'tf_cart_id', null );
			WC()->session->set( 'tf_cart_hash', null );
		}
	}

	/* ---------------- Recovery and unsubscribe links ---------------- */

	public function links() {
		// phpcs:disable WordPress.Security.NonceVerification -- tokens in emailed links are the proof.
		if ( is_admin() || ( empty( $_GET['tf_cart'] ) && empty( $_GET['tf_cart_unsub'] ) ) ) {
			return;
		}
		global $wpdb;
		$t     = self::table();
		$unsub = ! empty( $_GET['tf_cart_unsub'] );
		$token = preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $unsub ? $_GET['tf_cart_unsub'] : $_GET['tf_cart'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		// phpcs:enable
		$row = 32 === strlen( $token ) ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE token = %s", $token ) ) : null; // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		if ( $unsub ) {
			if ( $row ) {
				$list   = (array) get_option( self::UNSUB_OPTION, array() );
				$list[] = wp_hash( strtolower( $row->email ) );
				update_option( self::UNSUB_OPTION, array_values( array_unique( $list ) ), false );
				$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET status = 'unsubscribed' WHERE email = %s AND status = 'open'", $row->email ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}
			wp_die(
				esc_html__( 'You won’t get any more cart reminders from us.', 'terra-firma' ) . ' <a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'Back to the shop', 'terra-firma' ) . '</a>',
				esc_html__( 'Unsubscribed', 'terra-firma' ),
				array( 'response' => 200 )
			);
		}

		$dest = 'cart' === $this->get( 'return_to', 'checkout' ) ? wc_get_cart_url() : wc_get_checkout_url();
		if ( ! $row || ! WC()->cart || ! WC()->session ) {
			wp_safe_redirect( $dest );
			exit;
		}
		if ( ! WC()->session->has_session() ) {
			WC()->session->set_customer_session_cookie( true );
		}
		if ( 'open' === $row->status ) {
			$this->restoring = true;
			WC()->cart->empty_cart( false );
			foreach ( (array) json_decode( $row->cart, true ) as $it ) {
				try {
					WC()->cart->add_to_cart( (int) $it['product_id'], max( 1, (int) $it['quantity'] ), (int) $it['variation_id'], (array) ( $it['variation'] ?? array() ) );
				} catch ( Exception $e ) {
					continue;
				}
			}
			if ( $row->coupon && ! WC()->cart->has_discount( $row->coupon ) ) {
				WC()->cart->apply_coupon( $row->coupon );
			}
			WC()->session->set( 'tf_cart_id', (int) $row->id );
			WC()->session->set( 'tf_cart_email', $row->email );
			WC()->session->set( 'tf_cart_name', $row->first_name );
			WC()->session->set( 'tf_cart_hash', md5( (string) $row->cart . $row->email ) );
			$this->restoring = false;
			$wpdb->update( $t, array( 'clicked' => current_time( 'mysql', true ) ), array( 'id' => $row->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( WC()->customer && ! WC()->customer->get_billing_email() ) {
				WC()->customer->set_billing_email( $row->email );
				if ( $row->first_name ) {
					WC()->customer->set_billing_first_name( $row->first_name );
				}
			}
		}
		wp_safe_redirect( $dest );
		exit;
	}

	/* ---------------- Sending ---------------- */

	public function run() {
		if ( ! class_exists( 'WooCommerce' ) || (int) get_option( self::DB_OPTION, 0 ) < self::DB_VERSION ) {
			return;
		}
		global $wpdb;
		$t    = self::table();
		$now  = time();
		$sent = 0;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		for ( $n = 1; $n <= self::STEPS; $n++ ) {
			if ( ! $this->get( 'on' . $n, 3 !== $n ) ) {
				continue;
			}
			$delay  = max( 1, (int) $this->get( 'delay' . $n, $this->step_defaults( $n )[0] ) );
			$cutoff = gmdate( 'Y-m-d H:i:s', $now - $delay * HOUR_IN_SECONDS );
			// Earlier steps that are switched off count as sent, so later ones still go out.
			$prev = 0;
			for ( $k = $n - 1; $k >= 1; $k-- ) {
				if ( $this->get( 'on' . $k, 3 !== $k ) ) {
					$prev = $k;
					break;
				}
			}
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE status = 'open' AND sent = %d AND updated <= %s AND email <> '' ORDER BY updated ASC LIMIT 40", $prev, $cutoff ) );
			foreach ( $rows as $row ) {
				if ( $this->unsubscribed( $row->email ) ) {
					$wpdb->update( $t, array( 'status' => 'unsubscribed' ), array( 'id' => $row->id ) );
					continue;
				}
				if ( $this->send_reminder( $row, $n ) ) {
					++$sent;
				}
				$wpdb->update(
					$t,
					array(
						'sent'      => $n,
						'last_sent' => current_time( 'mysql', true ),
					),
					array( 'id' => $row->id )
				);
			}
		}
		// Give up on carts untouched for 30 days; purge old records.
		$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET status = 'lost' WHERE status = 'open' AND updated < %s", gmdate( 'Y-m-d H:i:s', $now - 30 * DAY_IN_SECONDS ) ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE updated < %s", gmdate( 'Y-m-d H:i:s', $now - max( 7, (int) $this->get( 'keep_days', 90 ) ) * DAY_IN_SECONDS ) ) );
		// phpcs:enable
		return $sent;
	}

	private function cart_html( $row ) {
		$items = (array) json_decode( $row->cart, true );
		$html  = '<table cellspacing="0" cellpadding="6" style="width:100%;border-collapse:collapse;margin:0 0 16px">';
		foreach ( $items as $it ) {
			$p = wc_get_product( $it['variation_id'] ? $it['variation_id'] : $it['product_id'] );
			if ( ! $p ) {
				continue;
			}
			$img   = wp_get_attachment_image_url( $p->get_image_id() ? $p->get_image_id() : get_post_thumbnail_id( $it['product_id'] ), 'thumbnail' );
			$html .= '<tr style="border-bottom:1px solid #eee"><td style="width:64px">' . ( $img ? '<img src="' . esc_url( $img ) . '" width="56" height="56" alt="" style="border-radius:4px">' : '' ) . '</td><td>' . esc_html( $p->get_name() ) . ' &times; ' . (int) $it['quantity'] . '</td><td style="text-align:right">' . wp_kses_post( wc_price( (float) wc_get_price_to_display( $p ) * (int) $it['quantity'], array( 'currency' => $row->currency ) ) ) . '</td></tr>';
		}
		return $html . '</table>';
	}

	private function make_coupon( $row, $pct ) {
		if ( $row->coupon ) {
			return $row->coupon;
		}
		$code   = strtoupper( 'BACK-' . wp_generate_password( 8, false ) );
		$coupon = new WC_Coupon();
		$coupon->set_code( $code );
		$coupon->set_discount_type( 'percent' );
		$coupon->set_amount( $pct );
		$coupon->set_usage_limit( 1 );
		$coupon->set_usage_limit_per_user( 1 );
		$coupon->set_email_restrictions( array( $row->email ) );
		$coupon->set_date_expires( time() + max( 1, (int) $this->get( 'coupon_days', 7 ) ) * DAY_IN_SECONDS );
		$coupon->set_description( __( 'Created by Terra Firma for an abandoned-cart reminder.', 'terra-firma' ) );
		$coupon->save();
		global $wpdb;
		$wpdb->update( self::table(), array( 'coupon' => $code ), array( 'id' => $row->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$row->coupon = $code;
		return $code;
	}

	public function send_reminder( $row, $n ) {
		list( $subject, $html, $headers ) = $this->build_reminder( $row, $n );
		return (bool) WC()->mailer()->send( $row->email, $subject, $html, $headers );
	}

	/** array( subject, html, headers ) for reminder $n. */
	private function build_reminder( $row, $n ) {
		$d       = $this->step_defaults( $n );
		$pct     = (int) $this->get( 'coupon' . $n, $d[4] );
		$coupon  = $pct > 0 ? $this->make_coupon( $row, $pct ) : '';
		$link    = add_query_arg( 'tf_cart', $row->token, home_url( '/' ) );
		$unsub   = add_query_arg( 'tf_cart_unsub', $row->token, home_url( '/' ) );
		$expires = $coupon ? wp_date( get_option( 'date_format' ), time() + max( 1, (int) $this->get( 'coupon_days', 7 ) ) * DAY_IN_SECONDS ) : '';
		$button  = '<p style="margin:20px 0"><a href="' . esc_url( $link ) . '" style="display:inline-block;background:#111;color:#fff;padding:12px 22px;border-radius:6px;text-decoration:none;font-weight:600">' . esc_html__( 'Return to your cart', 'terra-firma' ) . '</a></p>';
		$vars    = array(
			'{first_name}' => esc_html( $row->first_name ? $row->first_name : __( 'there', 'terra-firma' ) ),
			'{site}'       => esc_html( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ),
			'{link}'       => esc_url( $link ),
			'{coupon}'     => '<strong>' . esc_html( $coupon ) . '</strong>',
			'{discount}'   => (string) $pct,
			'{expires}'    => esc_html( $expires ),
		);
		$plain   = array_map( 'wp_strip_all_tags', $vars );
		$subject = strtr( (string) $this->get( 'subject' . $n, $d[1] ), $plain );
		$heading = strtr( (string) $this->get( 'heading' . $n, $d[2] ), $plain );
		$body    = wpautop( esc_html( (string) $this->get( 'body' . $n, $d[3] ) ) );
		$body    = strtr(
			$body,
			array(
				'<p>{cart}</p>'   => $this->cart_html( $row ),
				'<p>{button}</p>' => $button,
				'{cart}'          => $this->cart_html( $row ),
				'{button}'        => $button,
			) + $vars
		);
		$body   .= '<p style="font-size:12px;color:#888;margin-top:24px">' . esc_html__( 'You’re getting this because you started an order with us.', 'terra-firma' ) . ' <a href="' . esc_url( $unsub ) . '" style="color:#888">' . esc_html__( 'Unsubscribe from cart reminders', 'terra-firma' ) . '</a></p>';
		$mailer  = WC()->mailer();
		$html    = $mailer->wrap_message( $heading, $body );
		$email   = new WC_Email();
		$html    = $email->style_inline( $html );
		$headers = array( 'Content-Type: text/html; charset=UTF-8', 'List-Unsubscribe: <' . esc_url_raw( $unsub ) . '>' );
		return array( $subject, $html, $headers );
	}

	/* ---------------- Privacy ---------------- */

	public function register_eraser( $erasers ) {
		$erasers['terra-firma-carts'] = array(
			'eraser_friendly_name' => __( 'Saved carts (Terra Firma)', 'terra-firma' ),
			'callback'             => array( $this, 'erase' ),
		);
		return $erasers;
	}

	public function erase( $email ) {
		global $wpdb;
		$n = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table() . ' WHERE email = %s', $email ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared
		return array(
			'items_removed'  => $n > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}
}

return new TF_Mod_Store_Abandoned_Cart();

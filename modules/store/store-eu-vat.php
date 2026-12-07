<?php
defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/store/class-tf-store-module.php';

class TF_Mod_Store_EU_VAT extends TF_Store_Module {

	public $id = 'store_eu_vat';

	const BLOCK_FIELD = 'terra-firma/vat-number';
	const META        = '_billing_vat_number';

	public function title() {
		return __( 'EU VAT Number', 'terra-firma' );
	}

	public function description() {
		return __( 'Ask EU business customers for their VAT number at checkout, check it live with the EU’s VIES service, and remove VAT automatically for valid cross-border B2B sales (reverse charge). The number is saved on the order, shown in the admin and emails, and printed on Terra Firma invoices.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 'label', 'type' => 'text', 'label' => __( 'Field label', 'terra-firma' ), 'default' => __( 'EU VAT number', 'terra-firma' ) ),
			array( 'key' => 'exempt', 'type' => 'checkbox', 'label' => __( 'Remove VAT for valid numbers from another EU country', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'exempt_home', 'type' => 'checkbox', 'label' => __( 'Also remove VAT for valid numbers from my own country', 'terra-firma' ), 'default' => false, 'description' => __( 'Usually wrong — domestic B2B sales normally keep VAT.', 'terra-firma' ) ),
			array(
				'key'     => 'when_down',
				'type'    => 'select',
				'label'   => __( 'If the VIES service can’t be reached', 'terra-firma' ),
				'options' => array(
					'accept' => __( 'Accept numbers that look right (and note it on the order)', 'terra-firma' ),
					'reject' => __( 'Charge VAT and ask the customer to try again later', 'terra-firma' ),
				),
				'default' => 'accept',
			),
			array( 'key' => 'note', 'type' => 'text', 'label' => __( 'Line added to orders and invoices when VAT is removed', 'terra-firma' ), 'default' => __( 'VAT reverse charge — Article 196, Council Directive 2006/112/EC', 'terra-firma' ) ),
		);
	}

	protected function card_note() {
		return __( 'Works in the classic and block checkouts. In the block checkout the VAT is removed when the order is placed; the classic checkout updates the totals as soon as the number is entered.', 'terra-firma' );
	}

	private static function eu() {
		return array( 'AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'GR', 'ES', 'FI', 'FR', 'HR', 'HU', 'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK' );
	}

	protected function hooks() {
		add_filter( 'woocommerce_billing_fields', array( $this, 'classic_field' ), 30 );
		add_action( 'woocommerce_checkout_update_order_review', array( $this, 'review_update' ) );
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'classic_validate' ), 20, 2 );
		add_action( 'woocommerce_checkout_create_order', array( $this, 'classic_save' ), 20, 2 );
		add_action( 'wp_footer', array( $this, 'classic_js' ) );

		add_action( 'woocommerce_init', array( $this, 'block_field' ) );
		add_action( 'woocommerce_validate_additional_field', array( $this, 'block_validate' ), 10, 3 );
		add_action( 'woocommerce_set_additional_field_value', array( $this, 'block_set' ), 10, 4 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'block_order' ), 20, 2 );

		add_action( 'woocommerce_admin_order_data_after_billing_address', array( $this, 'admin_show' ) );
		add_filter( 'woocommerce_email_order_meta_fields', array( $this, 'email_fields' ), 20, 3 );
		add_filter( 'woocommerce_get_order_item_totals', array( $this, 'totals_note' ), 20, 3 );
	}

	/* ---------------- Checking numbers ---------------- */

	/** array( prefix, digits ) or null. Prefix uses VIES codes (EL for Greece). */
	public static function parse( $raw, $country = '' ) {
		$n = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $raw ) );
		if ( '' === $n ) {
			return null;
		}
		if ( preg_match( '/^([A-Z]{2})([0-9A-Z]{2,13})$/', $n, $m ) ) {
			$prefix = $m[1];
			$num    = $m[2];
		} else {
			$prefix = 'GR' === $country ? 'EL' : strtoupper( (string) $country );
			$num    = $n;
		}
		$valid = array_merge( array_diff( self::eu(), array( 'GR' ) ), array( 'EL', 'XI' ) );
		return in_array( $prefix, $valid, true ) && strlen( $num ) >= 2 ? array( $prefix, $num ) : null;
	}

	/** 'valid' | 'invalid' | 'unknown' (service down) for a parsed number. */
	public function check( $parsed ) {
		$key    = 'tf_vies_' . md5( implode( '', $parsed ) );
		$cached = get_transient( $key );
		if ( false !== $cached ) {
			return $cached;
		}
		$res = wp_safe_remote_get( 'https://ec.europa.eu/taxation_customs/vies/rest-api/ms/' . rawurlencode( $parsed[0] ) . '/vat/' . rawurlencode( $parsed[1] ), array( 'timeout' => 8 ) );
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return 'unknown';
		}
		$j = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $j ) || ! array_key_exists( 'isValid', $j ) ) {
			return 'unknown';
		}
		if ( empty( $j['isValid'] ) && ! empty( $j['userError'] ) && 'INVALID' !== $j['userError'] && 'VALID' !== $j['userError'] ) {
			return 'unknown'; // e.g. MS_UNAVAILABLE, TIMEOUT.
		}
		$status = ! empty( $j['isValid'] ) ? 'valid' : 'invalid';
		set_transient( $key, $status, 'valid' === $status ? DAY_IN_SECONDS : HOUR_IN_SECONDS );
		return $status;
	}

	/**
	 * Decide what a number means for this order.
	 *
	 * @return array( ok bool, exempt bool, message string, status string )
	 */
	public function evaluate( $raw, $country ) {
		if ( '' === trim( (string) $raw ) ) {
			return array( true, false, '', '' );
		}
		$p = self::parse( $raw, $country );
		if ( ! $p ) {
			return array( false, false, __( 'Please enter a valid EU VAT number, including the country code (e.g. DE123456789).', 'terra-firma' ), 'invalid' );
		}
		$status = $this->check( $p );
		if ( 'invalid' === $status ) {
			return array( false, false, __( 'That VAT number isn’t registered in the EU’s VIES system. Please check it.', 'terra-firma' ), 'invalid' );
		}
		if ( 'unknown' === $status && 'reject' === $this->get( 'when_down', 'accept' ) ) {
			return array( false, false, __( 'We couldn’t check your VAT number right now. Please try again in a few minutes, or remove it to pay with VAT.', 'terra-firma' ), 'unknown' );
		}
		$home   = WC()->countries->get_base_country();
		$vat_cc = 'EL' === $p[0] ? 'GR' : ( 'XI' === $p[0] ? 'GB' : $p[0] );
		$exempt = $this->get( 'exempt', true )
			&& in_array( strtoupper( (string) $country ), array_merge( self::eu(), array( 'GB' ) ), true )
			&& ( $vat_cc !== $home || $this->get( 'exempt_home', false ) );
		return array( true, $exempt, '', $status );
	}

	/* ---------------- Classic checkout ---------------- */

	public function classic_field( $fields ) {
		$fields['billing_vat_number'] = array(
			'label'    => trim( preg_replace( '/\s*\(optional\)\s*$/i', '', (string) $this->get( 'label', __( 'EU VAT number', 'terra-firma' ) ) ) ),
			'required' => false,
			'class'    => array( 'form-row-wide', 'update_totals_on_change' ),
			'priority' => 35,
		);
		return $fields;
	}

	public function review_update( $post_data ) {
		parse_str( (string) $post_data, $d );
		$country = sanitize_text_field( $d['billing_country'] ?? '' );
		$res     = $this->evaluate( sanitize_text_field( $d['billing_vat_number'] ?? '' ), $country );
		WC()->customer->set_is_vat_exempt( $res[0] && $res[1] );
	}

	public function classic_validate( $data, $errors ) {
		$res = $this->evaluate( $data['billing_vat_number'] ?? '', $data['billing_country'] ?? '' );
		if ( ! $res[0] ) {
			$errors->add( 'tf_vat', $res[2] );
			WC()->customer->set_is_vat_exempt( false );
			return;
		}
		WC()->customer->set_is_vat_exempt( $res[1] );
		WC()->cart->calculate_totals();
	}

	public function classic_save( $order, $data ) {
		$raw = (string) ( $data['billing_vat_number'] ?? '' );
		if ( '' === trim( $raw ) ) {
			return;
		}
		$this->stamp( $order, $raw, $order->get_billing_country() );
	}

	public function classic_js() {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_wc_endpoint_url() ) {
			return;
		}
		echo '<script>jQuery(function($){var t;$(document.body).on("input","#billing_vat_number",function(){clearTimeout(t);t=setTimeout(function(){$(document.body).trigger("update_checkout");},700);});});</script>';
	}

	/** Record the number, its check result and the exemption on the order. */
	private function stamp( $order, $raw, $country ) {
		$p   = self::parse( $raw, $country );
		$res = $this->evaluate( $raw, $country );
		$order->update_meta_data( self::META, $p ? $p[0] . $p[1] : sanitize_text_field( $raw ) );
		$order->update_meta_data( '_tf_vat_check', $res[3] . '|' . time() );
		if ( $res[0] && $res[1] ) {
			$order->update_meta_data( '_tf_vat_reverse_charge', 'yes' );
		}
		if ( 'unknown' === $res[3] ) {
			$order->add_order_note( __( 'The VAT number couldn’t be checked with VIES at checkout (service unavailable). Please verify it.', 'terra-firma' ) );
		}
	}

	/* ---------------- Block checkout ---------------- */

	public function block_field() {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			return;
		}
		woocommerce_register_additional_checkout_field(
			array(
				'id'       => self::BLOCK_FIELD,
				// WooCommerce adds "(optional)" itself.
				'label'    => trim( preg_replace( '/\s*\(optional\)\s*$/i', '', (string) $this->get( 'label', __( 'EU VAT number', 'terra-firma' ) ) ) ),
				'location' => 'contact',
				'type'     => 'text',
				'required' => false,
			)
		);
	}

	private function block_country() {
		return WC()->customer ? ( WC()->customer->get_billing_country() ? WC()->customer->get_billing_country() : WC()->customer->get_shipping_country() ) : '';
	}

	public function block_validate( $errors, $key, $value ) {
		if ( self::BLOCK_FIELD !== $key ) {
			return;
		}
		$res = $this->evaluate( (string) $value, $this->block_country() );
		if ( ! $res[0] ) {
			$errors->add( 'tf_vat', $res[2] );
		}
	}

	public function block_set( $key, $value, $group, $object ) {
		if ( self::BLOCK_FIELD !== $key || ! $object instanceof WC_Customer ) {
			return;
		}
		$res = $this->evaluate( (string) $value, $object->get_billing_country() ? $object->get_billing_country() : $object->get_shipping_country() );
		$object->set_is_vat_exempt( $res[0] && $res[1] );
		if ( WC()->customer && WC()->customer->get_id() === $object->get_id() ) {
			WC()->customer->set_is_vat_exempt( $res[0] && $res[1] );
		}
	}

	public function block_order( $order, $request ) {
		$raw = (string) $order->get_meta( '_wc_other/' . self::BLOCK_FIELD );
		if ( '' !== trim( $raw ) ) {
			$this->stamp( $order, $raw, $order->get_billing_country() );
		}
	}

	/* ---------------- Display ---------------- */

	public static function number_for( $order ) {
		$n = (string) $order->get_meta( self::META );
		return '' !== $n ? $n : (string) $order->get_meta( '_wc_other/' . self::BLOCK_FIELD );
	}

	public function admin_show( $order ) {
		$n = self::number_for( $order );
		if ( '' === $n ) {
			return;
		}
		$check  = explode( '|', (string) $order->get_meta( '_tf_vat_check' ) );
		$labels = array(
			'valid'   => __( 'checked with VIES: valid', 'terra-firma' ),
			'unknown' => __( 'couldn’t be checked — please verify', 'terra-firma' ),
		);
		echo '<p><strong>' . esc_html__( 'VAT number:', 'terra-firma' ) . '</strong> ' . esc_html( $n );
		if ( isset( $labels[ $check[0] ] ) ) {
			echo ' <span class="description">(' . esc_html( $labels[ $check[0] ] ) . ')</span>';
		}
		if ( 'yes' === $order->get_meta( '_tf_vat_reverse_charge' ) ) {
			echo '<br>' . esc_html__( 'VAT removed (reverse charge).', 'terra-firma' );
		}
		echo '</p>';
	}

	public function email_fields( $fields, $sent_to_admin, $order ) {
		$n = self::number_for( $order );
		if ( '' !== $n ) {
			$fields['tf_vat'] = array(
				'label' => __( 'VAT number', 'terra-firma' ),
				'value' => $n,
			);
		}
		return $fields;
	}

	public function totals_note( $rows, $order, $tax_display = '' ) {
		if ( 'yes' === $order->get_meta( '_tf_vat_reverse_charge' ) && '' !== (string) $this->get( 'note', '' ) ) {
			$rows['tf_reverse_charge'] = array(
				'label' => __( 'VAT', 'terra-firma' ) . ':',
				'value' => esc_html( (string) $this->get( 'note', '' ) ),
			);
		}
		return $rows;
	}
}

return new TF_Mod_Store_EU_VAT();

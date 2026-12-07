<?php
/**
 * Shared base for the WooCommerce ("store") modules.
 *
 * Module init() runs before WooCommerce has loaded, so each store module
 * registers its hooks in hooks(), which runs on plugins_loaded once
 * WooCommerce is known to be active.
 */

defined( 'ABSPATH' ) || exit;

abstract class TF_Store_Module extends TF_Module {

	public $category = 'store';

	/** Register WooCommerce hooks. Only runs when WooCommerce is active. */
	abstract protected function hooks();

	public function init() {
		add_action( 'plugins_loaded', array( $this, 'boot' ), 20 );
	}

	public function boot() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		$this->hooks();
	}

	public function card_extra() {
		if ( ! class_exists( 'WooCommerce' ) && ! isset( TF_Meta::active_plugins()['woocommerce/woocommerce.php'] ) ) {
			echo '<p class="tf-alert tf-alert-warn">' . esc_html__( 'Needs WooCommerce, which isn’t active on this site.', 'terra-firma' ) . '</p>';
		}
		$note = $this->card_note();
		if ( $note ) {
			echo '<p class="tf-muted tf-small">' . esc_html( $note ) . '</p>';
		}
	}

	/** Optional one-line note shown on the card. */
	protected function card_note() {
		return '';
	}

	/** True on the shop front end (not the admin, not REST), AJAX included. */
	protected function front() {
		return ! is_admin() || wp_doing_ajax();
	}

	/** Read a money-like setting ("12.50") as a float, or null when blank. */
	protected function amount( $key ) {
		$v = trim( (string) $this->get( $key, '' ) );
		if ( '' === $v ) {
			return null;
		}
		$v = function_exists( 'wc_format_decimal' ) ? wc_format_decimal( $v ) : $v;
		// Thresholds are entered in the store currency; compare them in the shopper's.
		return is_numeric( $v ) ? (float) apply_filters( 'tf_currency_convert', (float) $v ) : null;
	}
}

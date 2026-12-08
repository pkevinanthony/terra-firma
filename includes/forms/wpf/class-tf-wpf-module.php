<?php
/**
 * Shared base for the WPForms modules.
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-tf-wpf.php';

abstract class TF_WPF_Module extends TF_Module {

	public $category = 'wpforms';

	/** Register WPForms hooks. Only runs when WPForms is active. */
	abstract protected function hooks();

	public function init() {
		add_action( 'plugins_loaded', array( $this, 'boot' ), 20 );
	}

	public function boot() {
		if ( ! TF_WPF::active() ) {
			return;
		}
		$this->hooks();
	}

	public function card_extra() {
		if ( ! function_exists( 'wpforms' ) && ! isset( TF_Meta::active_plugins()['wpforms-lite/wpforms.php'] ) && ! isset( TF_Meta::active_plugins()['wpforms/wpforms.php'] ) ) {
			echo '<p class="tf-alert tf-alert-warn">' . esc_html__( 'Needs WPForms, which isn’t active on this site.', 'terra-firma' ) . '</p>';
		}
		$note = $this->card_note();
		if ( $note ) {
			echo '<p class="tf-muted tf-small">' . esc_html( $note ) . '</p>';
		}
	}

	protected function card_note() {
		return '';
	}
}

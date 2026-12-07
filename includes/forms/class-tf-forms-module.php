<?php
/**
 * Shared base for the Gravity Forms ("forms") modules.
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-tf-gf.php';
require_once __DIR__ . '/class-tf-gf-expr.php';

abstract class TF_Forms_Module extends TF_Module {

	public $category = 'forms';

	/** Register Gravity Forms hooks. Only runs when Gravity Forms is active. */
	abstract protected function hooks();

	public function init() {
		add_action( 'plugins_loaded', array( $this, 'boot' ), 20 );
	}

	public function boot() {
		if ( ! TF_GF::active() ) {
			return;
		}
		TF_GF::boot();
		$this->hooks();
	}

	public function card_extra() {
		if ( ! class_exists( 'GFForms' ) && ! isset( TF_Meta::active_plugins()['gravityforms/gravityforms.php'] ) ) {
			echo '<p class="tf-alert tf-alert-warn">' . esc_html__( 'Needs Gravity Forms, which isn’t active on this site.', 'terra-firma' ) . '</p>';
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

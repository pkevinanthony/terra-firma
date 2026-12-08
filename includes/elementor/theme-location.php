<?php
/**
 * Loaded only when Elementor Pro isn't active: answers themes that ask whether something else
 * draws their header or footer (Terra Firma's Header & Footer setting).
 *
 * @package TerraFirma
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'elementor_theme_do_location' ) ) {
	function elementor_theme_do_location( $location ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- The name themes call.
		return TF_El_Ext::do_location( $location );
	}
}

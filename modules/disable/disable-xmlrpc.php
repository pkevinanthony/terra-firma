<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Disable_XMLRPC extends TF_Module {

	public $id       = 'disable_xmlrpc';
	public $category = 'disable';

	public function title() {
		return __( 'Disable XML-RPC', 'terra-firma' );
	}

	public function description() {
		return __( 'Blocks xmlrpc.php, a common target for brute-force and pingback attacks. Leave off if you use the Jetpack plugin or an old mobile/desktop publishing app that needs it.', 'terra-firma' );
	}

	public function init() {
		if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
			status_header( 403 );
			header( 'Content-Type: text/plain; charset=utf-8' );
			echo 'XML-RPC is disabled on this site.';
			exit;
		}
		add_filter( 'xmlrpc_enabled', '__return_false' );
		add_filter( 'xmlrpc_methods', '__return_empty_array' );
		add_filter( 'wp_headers', array( $this, 'headers' ) );
		remove_action( 'wp_head', 'rsd_link' );
	}

	public function headers( $headers ) {
		unset( $headers['X-Pingback'] );
		return $headers;
	}
}

return new TF_Mod_Disable_XMLRPC();

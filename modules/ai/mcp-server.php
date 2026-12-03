<?php
defined( 'ABSPATH' ) || exit;

/**
 * Settings for the native MCP server (TF_MCP). The REST route is always
 * registered so it can answer “turned off” cleanly.
 */
class TF_Mod_MCP_Server extends TF_Module {

	public $id       = 'mcp_server';
	public $category = 'ai';

	public function title() {
		return __( 'MCP Server (control WordPress with AI)', 'terra-firma' );
	}

	public function description() {
		return __( 'Lets Claude, ChatGPT, Cursor and other AI apps manage this site through the Model Context Protocol — posts and pages, media, comments, users, settings, menus, plugins and themes, any REST API route, and every Terra Firma feature. Each connection gets its own key with read, write or full access, and every action is logged. No extra plugins needed.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 'groups', 'type' => 'multicheck', 'label' => __( 'AI apps may use', 'terra-firma' ), 'options' => TF_MCP_Tools::groups(), 'default' => array_keys( TF_MCP_Tools::groups() ) ),
			array( 'key' => 'destructive', 'type' => 'checkbox', 'label' => __( 'Allow permanent deletions (posts, plugins, backups) with full-access keys', 'terra-firma' ), 'default' => false, 'description' => __( 'Off: agents can still move things to the trash, which can be undone.', 'terra-firma' ) ),
			array( 'key' => 'app_passwords', 'type' => 'checkbox', 'label' => __( 'Also accept WordPress Application Passwords (treated as write access)', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'log', 'type' => 'checkbox', 'label' => __( 'Keep an activity log of every AI action (last 300)', 'terra-firma' ), 'default' => true ),
		);
	}

	public function card_extra() {
		if ( TF_Settings::is_enabled( $this->id ) ) {
			echo '<p><a class="tf-btn tf-btn-sm" href="' . esc_url( admin_url( 'admin.php?page=terra-firma-mcp' ) ) . '">' . esc_html__( 'Keys & connection guide', 'terra-firma' ) . '</a></p>';
		}
	}

	public function init() {}
}

return new TF_Mod_MCP_Server();

<?php
defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/seo/class-tf-ai-client.php';

/**
 * One place for the AI provider and key used by every built-in AI button
 * (SEO suggestions, Performance “Explain with AI”). Agents that connect over
 * MCP bring their own model and don't need this.
 */
class TF_Mod_AI_Connection extends TF_Module {

	public $id       = 'ai_connection';
	public $category = 'ai';

	public function title() {
		return __( 'AI Connection', 'terra-firma' );
	}

	public function description() {
		return __( 'Your AI provider and key for Terra Firma’s built-in AI buttons — SEO suggestions and Performance explanations. Works with Anthropic (Claude), OpenAI, or any OpenAI-compatible endpoint. Agents that connect through MCP don’t need this.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 'provider', 'type' => 'select', 'label' => __( 'Provider', 'terra-firma' ), 'options' => TF_AI_Client::providers(), 'default' => 'anthropic' ),
			array(
				'key'         => 'api_key',
				'type'        => 'password',
				'label'       => __( 'API key', 'terra-firma' ),
				'default'     => '',
				'description' => defined( 'TF_AI_API_KEY' ) ? __( 'Using TF_AI_API_KEY from wp-config.php.', 'terra-firma' ) : __( 'Stored in the database. For better security, define TF_AI_API_KEY in wp-config.php instead.', 'terra-firma' ),
			),
			array( 'key' => 'model', 'type' => 'text', 'label' => __( 'Model', 'terra-firma' ), 'default' => '', 'placeholder' => 'claude-haiku-5-5', 'description' => __( 'Blank uses claude-haiku-5-5 for Anthropic. OpenAI and compatible endpoints need a model name from your provider.', 'terra-firma' ) ),
			array( 'key' => 'base_url', 'type' => 'url', 'label' => __( 'Endpoint base URL (OpenAI-compatible only)', 'terra-firma' ), 'default' => '', 'placeholder' => 'https://openrouter.ai/api/v1' ),
		);
	}

	public function card_extra() {
		if ( ! TF_Settings::is_enabled( $this->id ) ) {
			return;
		}
		if ( TF_AI_Client::configured() ) {
			echo '<p><a class="tf-btn tf-btn-sm" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=tf_ai_test' ), 'tf_ai_test' ) ) . '">' . esc_html__( 'Test connection', 'terra-firma' ) . '</a></p>';
		} else {
			echo '<p class="tf-alert tf-alert-warn">' . esc_html__( 'Add an API key to switch on the AI buttons.', 'terra-firma' ) . '</p>';
		}
	}

	public function init() {
		add_action( 'admin_post_tf_ai_test', array( $this, 'test' ) );
		add_action( 'terra_firma_settings_notices', array( $this, 'notice' ) );
	}

	public function test() {
		check_admin_referer( 'tf_ai_test' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ) );
		}
		$r = TF_AI_Client::complete( 'Reply with the single word OK.', 'Connection test.', 20 );
		set_transient( 'tf_ai_test_' . get_current_user_id(), is_wp_error( $r ) ? $r->get_error_message() : 'ok', 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=terra-firma-modules#module-ai_connection' ) );
		exit;
	}

	public function notice() {
		$k = 'tf_ai_test_' . get_current_user_id();
		$r = get_transient( $k );
		if ( false === $r ) {
			return;
		}
		delete_transient( $k );
		if ( 'ok' === $r ) {
			echo '<div class="notice notice-success is-dismissible tf-keep"><p>' . esc_html__( 'AI connection works.', 'terra-firma' ) . '</p></div>';
		} else {
			echo '<div class="notice notice-error is-dismissible tf-keep"><p>' . esc_html( $r ) . '</p></div>';
		}
	}

	/** Move keys saved on the AI SEO Assistant in 0.5.x over to this module, once. */
	public static function migrate() {
		if ( get_option( 'tf_ai_migrated' ) ) {
			return;
		}
		update_option( 'tf_ai_migrated', 1, false );
		$old = TF_Settings::module( 'seo_ai' );
		if ( empty( $old['api_key'] ) && empty( $old['base_url'] ) ) {
			return;
		}
		$vals = array( 'enabled' => true );
		foreach ( array( 'provider', 'api_key', 'model', 'base_url' ) as $k ) {
			if ( isset( $old[ $k ] ) ) {
				$vals[ $k ] = $old[ $k ];
			}
		}
		TF_Settings::apply_changes( array( 'ai_connection' => $vals ) );
	}
}

add_action( 'admin_init', array( 'TF_Mod_AI_Connection', 'migrate' ) );

return new TF_Mod_AI_Connection();

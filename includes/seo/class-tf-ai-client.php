<?php
/**
 * Minimal client for the built-in AI buttons: Anthropic (Claude), OpenAI and
 * any OpenAI-compatible endpoint (OpenRouter, Ollama, LM Studio…).
 */

defined( 'ABSPATH' ) || exit;

class TF_AI_Client {

	public static function providers() {
		return array(
			'anthropic'  => 'Anthropic (Claude)',
			'openai'     => 'OpenAI',
			'compatible' => __( 'OpenAI-compatible endpoint (OpenRouter, Ollama…)', 'terra-firma' ),
		);
	}

	public static function default_model( $provider ) {
		return 'anthropic' === $provider ? 'claude-haiku-5-5' : '';
	}

	/**
	 * Connection settings live in the AI Connection module. Sites upgraded
	 * from 0.5 may still have them on the AI SEO Assistant, so fall back.
	 */
	public static function setting( $key, $default = '' ) {
		$v = TF_Settings::get_value( 'ai_connection', $key, null );
		if ( null === $v || '' === $v ) {
			$legacy = TF_Settings::get_value( 'seo_ai', $key, null );
			if ( null !== $legacy && '' !== $legacy ) {
				return $legacy;
			}
		}
		return null === $v ? $default : $v;
	}

	public static function provider() {
		$p = (string) self::setting( 'provider', 'anthropic' );
		return isset( self::providers()[ $p ] ) ? $p : 'anthropic';
	}

	public static function api_key() {
		if ( defined( 'TF_AI_API_KEY' ) && TF_AI_API_KEY ) {
			return (string) TF_AI_API_KEY;
		}
		return (string) self::setting( 'api_key', '' );
	}

	/** True when a built-in AI button can make a request. */
	public static function configured() {
		$p = self::provider();
		if ( 'compatible' === $p ) {
			return '' !== (string) self::setting( 'base_url', '' ) && '' !== trim( (string) self::setting( 'model', '' ) );
		}
		return '' !== self::api_key();
	}

	/**
	 * @return string|WP_Error The model's text reply.
	 */
	public static function complete( $system, $prompt, $max_tokens = 900 ) {
		$provider = self::provider();
		$key      = self::api_key();
		$model    = trim( (string) self::setting( 'model', '' ) );
		$model    = '' !== $model ? $model : self::default_model( $provider );

		if ( '' === $key && 'compatible' !== $provider ) {
			return new WP_Error( 'tf_ai_key', __( 'Add an API key in Terra Firma → Modules → AI Connection.', 'terra-firma' ) );
		}
		if ( '' === $model ) {
			return new WP_Error( 'tf_ai_model', __( 'Choose a model name in the AI Connection settings.', 'terra-firma' ) );
		}

		if ( 'anthropic' === $provider ) {
			$url     = 'https://api.anthropic.com/v1/messages';
			$headers = array(
				'x-api-key'         => $key,
				'anthropic-version' => '2023-06-01',
				'content-type'      => 'application/json',
			);
			$body = array(
				'model'      => $model,
				'max_tokens' => (int) $max_tokens,
				'system'     => $system,
				'messages'   => array( array( 'role' => 'user', 'content' => $prompt ) ),
			);
		} else {
			$base = 'openai' === $provider ? 'https://api.openai.com/v1' : untrailingslashit( (string) self::setting( 'base_url', '' ) );
			if ( '' === $base ) {
				return new WP_Error( 'tf_ai_base', __( 'Enter the endpoint base URL (for example https://openrouter.ai/api/v1).', 'terra-firma' ) );
			}
			$url     = $base . '/chat/completions';
			$headers = array( 'content-type' => 'application/json' );
			if ( '' !== $key ) {
				$headers['authorization'] = 'Bearer ' . $key;
			}
			$body = array(
				'model'    => $model,
				'messages' => array(
					array( 'role' => 'system', 'content' => $system ),
					array( 'role' => 'user', 'content' => $prompt ),
				),
			);
			$body[ 'openai' === $provider ? 'max_completion_tokens' : 'max_tokens' ] = (int) $max_tokens;
		}

		$res = wp_remote_post(
			$url,
			array(
				'timeout' => 45,
				'headers' => $headers,
				'body'    => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( $code < 200 || $code >= 300 ) {
			$msg = '';
			if ( is_array( $data ) ) {
				$msg = $data['error']['message'] ?? ( is_string( $data['error'] ?? null ) ? $data['error'] : '' );
			}
			/* translators: 1: HTTP status 2: provider message */
			return new WP_Error( 'tf_ai_http', sprintf( __( 'The AI service answered with an error (%1$d). %2$s', 'terra-firma' ), $code, $msg ) );
		}
		if ( 'anthropic' === $provider ) {
			foreach ( (array) ( $data['content'] ?? array() ) as $block ) {
				if ( 'text' === ( $block['type'] ?? '' ) ) {
					return (string) $block['text'];
				}
			}
			return new WP_Error( 'tf_ai_empty', __( 'The AI returned no text.', 'terra-firma' ) );
		}
		$text = $data['choices'][0]['message']['content'] ?? '';
		return '' !== $text ? (string) $text : new WP_Error( 'tf_ai_empty', __( 'The AI returned no text.', 'terra-firma' ) );
	}

	/** Pull the first JSON object out of a model reply. */
	public static function json( $text ) {
		$text  = (string) $text;
		$start = strpos( $text, '{' );
		$end   = strrpos( $text, '}' );
		if ( false === $start || false === $end || $end < $start ) {
			return null;
		}
		$data = json_decode( substr( $text, $start, $end - $start + 1 ), true );
		return is_array( $data ) ? $data : null;
	}
}

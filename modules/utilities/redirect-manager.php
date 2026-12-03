<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Redirect_Manager extends TF_Module {

	public $id       = 'redirect_manager';
	public $category = 'utilities';
	public $wide     = true;

	public function title() {
		return __( 'Redirect Manager', 'terra-firma' );
	}

	public function description() {
		return __( 'Create 301, 302, 307 and 410 rules. “From” is a path on this site, such as <code>/old-page</code>. End it with <code>*</code> to match everything below it; a <code>*</code> in “To” is replaced with the matched remainder.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array(
				'key'     => 'rules',
				'type'    => 'repeater',
				'label'   => __( 'Rules (checked top to bottom)', 'terra-firma' ),
				'default' => array(),
				'fields'  => array(
					array( 'key' => 'from', 'type' => 'text', 'label' => __( 'From', 'terra-firma' ), 'placeholder' => '/old-page' ),
					array( 'key' => 'to', 'type' => 'text', 'label' => __( 'To', 'terra-firma' ), 'placeholder' => '/new-page or https://…' ),
					array(
						'key'     => 'code',
						'type'    => 'select',
						'label'   => __( 'Type', 'terra-firma' ),
						'default' => '301',
						'options' => array(
							'301' => '301 Permanent',
							'302' => '302 Temporary',
							'307' => '307 Temporary (keep method)',
							'410' => '410 Gone',
						),
					),
					array( 'key' => 'enabled', 'type' => 'checkbox', 'label' => __( 'On', 'terra-firma' ), 'default' => true ),
				),
			),
			array(
				'key'     => 'ignore_case',
				'type'    => 'checkbox',
				'label'   => __( 'Ignore upper/lower case when matching', 'terra-firma' ),
				'default' => true,
			),
		);
	}

	public function init() {
		add_action( 'template_redirect', array( $this, 'match' ), 0 );
	}

	private function normalize( $path ) {
		$path = '/' . ltrim( (string) $path, '/' );
		return '/' === $path ? $path : untrailingslashit( $path );
	}

	public function match() {
		$rules = (array) $this->get( 'rules', array() );
		if ( ! $rules ) {
			return;
		}
		$uri   = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore
		$path  = rawurldecode( (string) wp_parse_url( $uri, PHP_URL_PATH ) );
		$query = (string) wp_parse_url( $uri, PHP_URL_QUERY );
		$home  = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
		if ( $home && 0 === strpos( $path, $home ) ) {
			$path = substr( $path, strlen( $home ) );
		}
		$path   = $this->normalize( $path );
		$icase  = (bool) $this->get( 'ignore_case', true );
		$cmp    = function ( $s ) use ( $icase ) {
			return $icase ? strtolower( $s ) : $s;
		};

		foreach ( $rules as $rule ) {
			if ( empty( $rule['enabled'] ) || '' === trim( (string) $rule['from'] ) ) {
				continue;
			}
			$from      = trim( (string) $rule['from'] );
			$remainder = null;

			// Allow full URLs in "from" by keeping only the path part.
			if ( preg_match( '#^https?://#i', $from ) ) {
				$from = (string) wp_parse_url( $from, PHP_URL_PATH );
			}

			$has_query = false !== strpos( $from, '?' );
			$subject   = $has_query && '' !== $query ? $path . '?' . $query : $path;

			if ( '*' === substr( $from, -1 ) ) {
				$prefix = $this->normalize( rtrim( substr( $from, 0, -1 ), '/' ) );
				$prefix = '/' === $prefix ? '/' : $prefix . '/';
				if ( 0 === strpos( $cmp( $subject . '/' ), $cmp( $prefix ) ) ) {
					$remainder = (string) substr( $subject, strlen( $prefix ) - 1 );
					$remainder = ltrim( $remainder, '/' );
				} else {
					continue;
				}
			} elseif ( $cmp( $this->normalize( $from ) ) !== $cmp( $subject ) ) {
				continue;
			}

			$code = (int) $rule['code'];
			if ( 410 === $code ) {
				status_header( 410 );
				nocache_headers();
				wp_die( esc_html__( 'This content has been permanently removed.', 'terra-firma' ), esc_html__( 'Gone', 'terra-firma' ), array( 'response' => 410 ) );
			}

			$to = trim( (string) $rule['to'] );
			if ( null !== $remainder ) {
				$to = str_replace( '*', $remainder, $to );
			}
			if ( ! preg_match( '#^https?://#i', $to ) ) {
				$to = home_url( '/' . ltrim( $to, '/' ) );
			}
			if ( ! $has_query && '' !== $query && false === strpos( $to, '?' ) ) {
				$to .= '?' . $query; // Pass query strings (UTM tags etc.) through.
			}
			// Loop guard.
			if ( untrailingslashit( $to ) === untrailingslashit( home_url( $path ) ) ) {
				return;
			}
			// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- admin-defined external targets are intended.
			wp_redirect( esc_url_raw( $to ), in_array( $code, array( 301, 302, 307 ), true ) ? $code : 301, 'Terra Firma' );
			exit;
		}
	}
}

return new TF_Mod_Redirect_Manager();

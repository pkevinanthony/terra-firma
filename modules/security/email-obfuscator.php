<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Email_Obfuscator extends TF_Module {

	public $id       = 'email_obfuscator';
	public $category = 'security';

	public function title() {
		return __( 'Email Address Obfuscator', 'terra-firma' );
	}

	public function description() {
		return __( 'Hide email addresses from spam harvesters. Use the shortcode <code>[tf_email]you@example.com[/tf_email]</code>, or turn on automatic protection below.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array(
				'key'     => 'auto',
				'type'    => 'checkbox',
				'label'   => __( 'Automatically protect plain email addresses in post content', 'terra-firma' ),
				'default' => false,
			),
		);
	}

	public function init() {
		add_shortcode( 'tf_email', array( $this, 'shortcode' ) );
		if ( $this->get( 'auto', false ) ) {
			add_filter( 'the_content', array( $this, 'auto' ), 20 );
		}
	}

	public function shortcode( $atts, $content = '' ) {
		$atts  = shortcode_atts( array( 'link' => 'yes', 'text' => '' ), $atts, 'tf_email' );
		$email = sanitize_email( (string) $content );
		if ( ! is_email( $email ) ) {
			return '';
		}
		$text = '' !== $atts['text'] ? esc_html( $atts['text'] ) : antispambot( $email );
		if ( 'no' === $atts['link'] ) {
			return $text;
		}
		return '<a href="' . esc_attr( 'mailto:' . antispambot( $email ) ) . '">' . $text . '</a>';
	}

	public function auto( $content ) {
		if ( false === strpos( $content, '@' ) ) {
			return $content;
		}
		// Encode mailto: hrefs and bare addresses in text, leaving other attributes alone.
		$content = preg_replace_callback(
			'/mailto:([A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,})/i',
			function ( $m ) {
				return 'mailto:' . antispambot( $m[1] );
			},
			$content
		);
		$parts = preg_split( '/(<[^>]+>)/', $content, -1, PREG_SPLIT_DELIM_CAPTURE );
		foreach ( $parts as $i => $part ) {
			if ( '' === $part || '<' === $part[0] ) {
				continue;
			}
			$parts[ $i ] = preg_replace_callback(
				'/\b[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}\b/i',
				function ( $m ) {
					return antispambot( $m[0] );
				},
				$part
			);
		}
		return implode( '', $parts );
	}
}

return new TF_Mod_Email_Obfuscator();

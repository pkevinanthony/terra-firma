<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_SVG_Upload extends TF_Module {

	public $id       = 'svg_upload';
	public $category = 'content';

	private static $allowed_elements = array(
		'svg', 'g', 'a', 'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon', 'text', 'tspan', 'textpath',
		'defs', 'lineargradient', 'radialgradient', 'stop', 'clippath', 'mask', 'pattern', 'symbol', 'use', 'title',
		'desc', 'style', 'image', 'marker', 'metadata', 'switch', 'filter', 'feblend', 'fecolormatrix', 'fecomponenttransfer',
		'fecomposite', 'feconvolvematrix', 'fediffuselighting', 'fedisplacementmap', 'fedistantlight', 'fedropshadow',
		'feflood', 'fefunca', 'fefuncb', 'fefuncg', 'fefuncr', 'fegaussianblur', 'feimage', 'femerge', 'femergenode',
		'femorphology', 'feoffset', 'fepointlight', 'fespecularlighting', 'fespotlight', 'fetile', 'feturbulence',
	);

	public function title() {
		return __( 'SVG Upload', 'terra-firma' );
	}

	public function description() {
		return __( 'Allow selected roles to upload SVG files. Every upload is sanitized: scripts, event handlers, external references and unknown elements are stripped.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array(
				'key'     => 'roles',
				'type'    => 'multicheck',
				'label'   => __( 'Roles allowed to upload SVG', 'terra-firma' ),
				'options' => $this->role_options(),
				'default' => array( 'administrator' ),
			),
		);
	}

	public function init() {
		add_filter( 'upload_mimes', array( $this, 'mimes' ) );
		add_filter( 'wp_check_filetype_and_ext', array( $this, 'filetype' ), 10, 4 );
		add_filter( 'wp_handle_upload_prefilter', array( $this, 'sanitize_upload' ) );
		add_filter( 'wp_prepare_attachment_for_js', array( $this, 'media_js' ), 10, 2 );
		add_action( 'admin_head', array( $this, 'admin_css' ) );
	}

	private function allowed() {
		return is_user_logged_in() && $this->user_has_role( $this->get( 'roles', array( 'administrator' ) ) );
	}

	public function mimes( $mimes ) {
		if ( $this->allowed() ) {
			$mimes['svg'] = 'image/svg+xml';
		}
		return $mimes;
	}

	public function filetype( $data, $file, $filename, $mimes ) {
		if ( $this->allowed() && 'svg' === strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) ) ) {
			$data['ext']  = 'svg';
			$data['type'] = 'image/svg+xml';
		}
		return $data;
	}

	public function sanitize_upload( $file ) {
		$is_svg = isset( $file['name'] ) && 'svg' === strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) );
		if ( ! $is_svg ) {
			return $file;
		}
		if ( ! $this->allowed() ) {
			$file['error'] = __( 'You are not allowed to upload SVG files.', 'terra-firma' );
			return $file;
		}
		$clean = self::sanitize_svg( (string) file_get_contents( $file['tmp_name'] ) ); // phpcs:ignore
		if ( false === $clean ) {
			$file['error'] = __( 'This SVG could not be safely processed and was rejected.', 'terra-firma' );
			return $file;
		}
		file_put_contents( $file['tmp_name'], $clean ); // phpcs:ignore
		return $file;
	}

	/**
	 * Allowlist-based SVG sanitizer.
	 *
	 * @param string $svg Raw markup.
	 * @return string|false Clean markup or false when unsafe/unparseable.
	 */
	public static function sanitize_svg( $svg ) {
		if ( '' === trim( $svg ) || ! class_exists( 'DOMDocument' ) ) {
			return false;
		}
		// Decompress svgz content.
		if ( 0 === strpos( $svg, "\x1f\x8b" ) && function_exists( 'gzdecode' ) ) {
			$svg = (string) gzdecode( $svg );
		}
		// No DTDs or entities: blocks XXE and billion-laughs.
		if ( preg_match( '/<!(DOCTYPE|ENTITY)/i', $svg ) ) {
			return false;
		}

		$prev = libxml_use_internal_errors( true );
		$dom  = new DOMDocument();
		$ok   = $dom->loadXML( $svg, LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );

		if ( ! $ok || ! $dom->documentElement || 'svg' !== strtolower( $dom->documentElement->localName ) ) {
			return false;
		}

		$remove = array();
		$all    = $dom->getElementsByTagName( '*' );
		foreach ( $all as $el ) {
			if ( ! in_array( strtolower( $el->localName ), self::$allowed_elements, true ) ) {
				$remove[] = $el;
				continue;
			}
			$attrs = array();
			foreach ( $el->attributes as $attr ) {
				$attrs[] = $attr;
			}
			foreach ( $attrs as $attr ) {
				$name  = strtolower( $attr->localName );
				$value = strtolower( preg_replace( '/[\s\x00-\x1f]+/', '', (string) $attr->value ) );

				$bad = 0 === strpos( $name, 'on' )
					|| false !== strpos( $value, 'javascript:' )
					|| false !== strpos( $value, 'vbscript:' )
					|| false !== strpos( $value, 'data:text' );

				if ( ! $bad && 'href' === $name ) {
					$is_local = 0 === strpos( $value, '#' );
					$is_img   = 'image' === strtolower( $el->localName ) && preg_match( '#^data:image/(png|jpe?g|gif|webp);base64,#', $value );
					$bad      = ! $is_local && ! $is_img;
				}
				if ( ! $bad && false !== strpos( $value, 'url(' ) && ! preg_match( '/^url\(["\']?#/', $value ) && 'style' !== $name ) {
					$bad = true;
				}
				if ( ! $bad && 'style' === $name && preg_match( '/url\(\s*["\']?(?!#)|expression\(|@import/i', $attr->value ) ) {
					$bad = true;
				}
				if ( $bad ) {
					$el->removeAttributeNode( $attr );
				}
			}
			if ( 'style' === strtolower( $el->localName ) && preg_match( '/@import|javascript:|expression\(|url\(\s*["\']?(?!#)/i', $el->textContent ) ) {
				$remove[] = $el;
			}
		}
		foreach ( $remove as $el ) {
			if ( $el->parentNode ) {
				$el->parentNode->removeChild( $el );
			}
		}

		// Strip processing instructions and comments.
		$xpath = new DOMXPath( $dom );
		foreach ( iterator_to_array( $xpath->query( '//processing-instruction()|//comment()' ) ) as $node ) {
			$node->parentNode->removeChild( $node );
		}

		return $dom->saveXML( $dom->documentElement );
	}

	public function media_js( $response, $attachment ) {
		if ( 'image/svg+xml' === $response['mime'] && empty( $response['sizes'] ) ) {
			$url               = wp_get_attachment_url( $attachment->ID );
			$response['image'] = array( 'src' => $url );
			$response['sizes'] = array(
				'full' => array(
					'url'         => $url,
					'width'       => 300,
					'height'      => 300,
					'orientation' => 'landscape',
				),
			);
		}
		return $response;
	}

	public function admin_css() {
		echo '<style>.attachment-266x266[src$=".svg"],.media-icon img[src$=".svg"],img.attachment-post-thumbnail[src$=".svg"]{width:100%;height:auto}</style>';
	}
}

return new TF_Mod_SVG_Upload();

<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_File_Optimization extends TF_Module {

	public $id       = 'file_optimization';
	public $category = 'optimize';

	public function title() {
		return __( 'CSS & JavaScript Optimization', 'terra-firma' );
	}

	public function description() {
		return __( 'Minify HTML and CSS, load JavaScript without blocking the page, or delay it until the visitor interacts — the biggest single boost to PageSpeed scores. Test any page untouched by adding <code>?tf_nooptimize=1</code> to its URL.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 'minify_html', 'type' => 'checkbox', 'label' => __( 'Minify HTML', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'minify_css', 'type' => 'checkbox', 'label' => __( 'Minify CSS files', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'prune_css', 'type' => 'checkbox', 'label' => __( 'Skip stylesheets a page doesn’t use (unused icon packs, duplicate Font Awesome copies, form and media-player styles)', 'terra-firma' ), 'default' => false, 'description' => __( 'Checked page by page: a stylesheet is only left out when nothing on that page uses its classes or fonts.', 'terra-firma' ) ),
			array( 'key' => 'css_keep', 'type' => 'textarea', 'rows' => 2, 'label' => __( 'Always keep stylesheets whose URL contains', 'terra-firma' ), 'default' => '', 'placeholder' => "dashicons\nfontawesome", 'description' => __( 'Add one here if an icon or form loses its styling after a click or popup.', 'terra-firma' ) ),
			array( 'key' => 'defer_js', 'type' => 'checkbox', 'label' => __( 'Load JavaScript deferred (don’t block rendering)', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'defer_exclude', 'type' => 'textarea', 'rows' => 3, 'label' => __( 'Don’t defer scripts whose URL contains', 'terra-firma' ), 'default' => "/jquery.min.js\n/jquery-migrate" , 'description' => __( 'jQuery is excluded by default because many inline scripts expect it immediately.', 'terra-firma' ) ),
			array( 'key' => 'delay_js', 'type' => 'checkbox', 'label' => __( 'Delay JavaScript until the visitor interacts (scroll, tap, key, mouse)', 'terra-firma' ), 'default' => false ),
			array( 'key' => 'delay_exclude', 'type' => 'textarea', 'rows' => 4, 'label' => __( 'Never delay scripts containing (URL or inline text)', 'terra-firma' ), 'default' => '', 'placeholder' => "slider\nconsent\nnav-menu", 'description' => __( 'Add anything that must work before the first interaction: sliders above the fold, cookie banners, menus.', 'terra-firma' ) ),
			array( 'key' => 'delay_timeout', 'type' => 'number', 'label' => __( 'Load delayed scripts anyway after (seconds, 0 = only on interaction)', 'terra-firma' ), 'default' => 0, 'min' => 0, 'max' => 30 ),
			array( 'key' => 'exclude_urls', 'type' => 'textarea', 'rows' => 3, 'label' => __( 'Don’t optimize these pages (one URL path per line, * as wildcard)', 'terra-firma' ), 'default' => '' ),
		);
	}

	public function init() {
		add_filter( 'terra_firma_optimize_html', array( $this, 'optimize' ), 20 );
	}

	private function lines( $key ) {
		return array_values( array_filter( array_map( 'trim', preg_split( '/\r?\n/', (string) $this->get( $key, '' ) ) ) ) );
	}

	private static function contains_any( $haystack, $needles ) {
		foreach ( $needles as $n ) {
			if ( '' !== $n && false !== stripos( $haystack, $n ) ) {
				return true;
			}
		}
		return false;
	}

	public function optimize( $html ) {
		if ( $this->get( 'prune_css', false ) && class_exists( 'TF_CSS_Prune' ) ) {
			$html = TF_CSS_Prune::run( $html, $this->lines( 'css_keep' ) );
		}
		if ( $this->get( 'minify_css', true ) ) {
			$html = $this->minify_css_links( $html );
		}
		if ( $this->get( 'delay_js', false ) ) {
			$html = $this->delay_scripts( $html );
		}
		if ( $this->get( 'defer_js', true ) ) {
			$html = $this->defer_scripts( $html );
		}
		if ( $this->get( 'minify_html', true ) ) {
			$html = self::minify_html( $html );
		}
		return $html;
	}

	/* ------------------------------------------------------------------ */
	/* JavaScript                                                          */
	/* ------------------------------------------------------------------ */

	private static function is_js_type( $tag ) {
		if ( ! preg_match( '/\stype\s*=\s*["\']?([^"\'\s>]+)/i', $tag, $m ) ) {
			return true;
		}
		return in_array( strtolower( $m[1] ), array( 'text/javascript', 'application/javascript', 'module', 'text/ecmascript' ), true );
	}

	public function defer_scripts( $html ) {
		$exclude = $this->lines( 'defer_exclude' );
		return preg_replace_callback(
			'#<script\b([^>]*)\ssrc=(["\'])([^"\']+)\2([^>]*)>\s*</script>#i',
			function ( $m ) use ( $exclude ) {
				$tag = $m[0];
				if ( preg_match( '/\s(defer|async)(\s|=|>)/i', $tag ) || preg_match( '/\stype=["\']?tf-delay/i', $tag ) || ! self::is_js_type( $tag ) || preg_match( '/\sdata-no-(defer|optimize)/i', $tag ) ) {
					return $tag;
				}
				if ( self::contains_any( $m[3], $exclude ) ) {
					return $tag;
				}
				return preg_replace( '#<script\b#i', '<script defer', $tag, 1 );
			},
			$html
		);
	}

	public function delay_scripts( $html ) {
		$exclude = array_merge( $this->lines( 'delay_exclude' ), array( 'tf-delay-loader', 'data-no-delay', 'data-no-optimize' ) );
		$count   = 0;
		$html    = preg_replace_callback(
			'#<script\b([^>]*)>(.*?)</script>#is',
			function ( $m ) use ( $exclude, &$count ) {
				$attrs = $m[1];
				$body  = $m[2];
				if ( ! self::is_js_type( '<script' . $attrs . '>' ) || self::contains_any( $attrs, $exclude ) || ( '' !== trim( $body ) && self::contains_any( $body, $exclude ) ) ) {
					return $m[0];
				}
				// Keep tiny config objects (e.g. wp_localize_script data) running immediately.
				if ( '' !== trim( $body ) && ! preg_match( '/\ssrc=/i', $attrs ) && preg_match( '/^\s*(\/\*.*?\*\/\s*)?var\s+[\w$]+\s*=\s*\{.*\}\s*;?\s*(\/\*.*?\*\/)?\s*$/s', $body ) ) {
					return $m[0];
				}
				$type = '';
				if ( preg_match( '/\stype=(["\']?)([^"\'\s>]+)\1/i', $attrs, $tm ) ) {
					$type  = $tm[2];
					$attrs = str_replace( $tm[0], '', $attrs );
				}
				$attrs = preg_replace( '/\ssrc=(["\'])/i', ' data-tf-src=$1', $attrs );
				$count++;
				return '<script type="tf-delay"' . ( $type ? ' data-tf-type="' . esc_attr( $type ) . '"' : '' ) . $attrs . '>' . $body . '</script>';
			},
			$html
		);
		if ( ! $count ) {
			return $html;
		}
		$timeout = (int) $this->get( 'delay_timeout', 0 ) * 1000;
		$loader  = '<script id="tf-delay-loader">(function(){var ev=["mouseover","keydown","touchstart","touchmove","wheel","scroll","mousedown"],done=false,T=' . $timeout . ';'
			. 'function go(){if(done)return;done=true;ev.forEach(function(e){window.removeEventListener(e,go,{passive:true})});'
			. 'var list=[].slice.call(document.querySelectorAll(\'script[type="tf-delay"]\')),held=false;'
			// jQuery runs its "ready" code as soon as it loads (the page is long since ready), before the
			// scripts after it exist. Hold it until the last delayed script has run, as on a normal page load.
			. 'function hold(){if(!held&&window.jQuery&&jQuery.holdReady){jQuery.holdReady(true);held=true;}}'
			. '(function next(i){hold();if(i>=list.length){try{if(held){jQuery.holdReady(false);}document.dispatchEvent(new Event("DOMContentLoaded",{bubbles:true,cancelable:true}));window.dispatchEvent(new Event("load"));if(window.jQuery){jQuery(window).trigger("load");}}catch(e){}return;}'
			. 'var o=list[i],n=document.createElement("script");for(var a=0;a<o.attributes.length;a++){var at=o.attributes[a];if(["type","data-tf-src","data-tf-type"].indexOf(at.name)<0){n.setAttribute(at.name,at.value);}}'
			. 'if(o.getAttribute("data-tf-type")){n.type=o.getAttribute("data-tf-type");}'
			. 'var src=o.getAttribute("data-tf-src");if(src){n.async=false;n.onload=n.onerror=function(){next(i+1)};n.src=src;o.parentNode.replaceChild(n,o);}'
			. 'else{n.text=o.text;o.parentNode.replaceChild(n,o);next(i+1);}})(0);}'
			. 'ev.forEach(function(e){window.addEventListener(e,go,{passive:true})});if(T>0){setTimeout(go,T);}})();</script>';
		return preg_replace( '#</body>#i', $loader . '</body>', $html, 1 );
	}

	/* ------------------------------------------------------------------ */
	/* CSS                                                                 */
	/* ------------------------------------------------------------------ */

	public static function minify_css( $css ) {
		$css = preg_replace( '#/\*(?!!).*?\*/#s', '', $css );
		$css = preg_replace( '/\s+/', ' ', $css );
		$css = preg_replace( '/\s*([{};,])\s*/', '$1', $css );
		$css = preg_replace( '/;}/', '}', $css );
		return trim( $css );
	}

	/** Turn relative url(...) and @import paths absolute, relative to the original file. */
	private static function absolutize( $css, $base_url ) {
		$base = trailingslashit( dirname( $base_url ) );
		return preg_replace_callback(
			'#url\(\s*(["\']?)([^"\')]+)\1\s*\)#i',
			function ( $m ) use ( $base ) {
				$u = trim( $m[2] );
				if ( preg_match( '#^(data:|https?:|//|/|\#)#i', $u ) ) {
					return $m[0];
				}
				return 'url("' . $base . $u . '")';
			},
			$css
		);
	}

	private function minify_css_links( $html ) {
		$content_url = content_url();
		$site_url    = site_url();
		$dir         = TF_Cache::dir() . '/min';
		return preg_replace_callback(
			'#<link\b[^>]*\brel=(["\'])stylesheet\1[^>]*>#i',
			function ( $m ) use ( $content_url, $site_url, $dir ) {
				$tag = $m[0];
				if ( ! preg_match( '/\shref=(["\'])([^"\']+)\1/i', $tag, $hm ) ) {
					return $tag;
				}
				$href = html_entity_decode( $hm[2] );
				$url  = strtok( $href, '?' );
				if ( preg_match( '/\.min\.css$/i', $url ) || 0 !== strpos( set_url_scheme( $url, 'http' ), set_url_scheme( $site_url, 'http' ) ) ) {
					return $tag; // Already minified, or not ours to rewrite.
				}
				$rel  = substr( set_url_scheme( $url, 'http' ), strlen( set_url_scheme( $site_url, 'http' ) ) );
				$path = wp_normalize_path( ABSPATH . ltrim( $rel, '/' ) );
				if ( false !== strpos( $rel, '..' ) || ! is_file( $path ) || '.css' !== strtolower( substr( $path, -4 ) ) ) {
					return $tag;
				}
				$key  = md5( $path . filemtime( $path ) );
				$file = $dir . '/' . $key . '.css';
				if ( ! is_file( $file ) ) {
					if ( ! is_dir( $dir ) ) {
						wp_mkdir_p( $dir );
					}
					$css = self::minify_css( self::absolutize( (string) file_get_contents( $path ), $url ) ); // phpcs:ignore
					if ( false === @file_put_contents( $file, $css ) ) { // phpcs:ignore
						return $tag;
					}
				}
				$min = content_url( str_replace( wp_normalize_path( WP_CONTENT_DIR ), '', wp_normalize_path( $file ) ) );
				return str_replace( $hm[0], ' href="' . esc_url( $min ) . '"', $tag );
			},
			$html
		);
	}

	/* ------------------------------------------------------------------ */
	/* HTML                                                                */
	/* ------------------------------------------------------------------ */

	public static function minify_html( $html ) {
		$keep = array();
		$html = preg_replace_callback(
			'#<(pre|textarea|script|style|code)\b.*?</\1>#is',
			function ( $m ) use ( &$keep ) {
				$k          = '%%TFKEEP' . count( $keep ) . '%%';
				$keep[ $k ] = $m[0];
				return $k;
			},
			$html
		);
		// Drop comments, but keep IE conditionals and markers other tools rely on.
		$html = preg_replace( '/<!--(?!\s*(?:\[if|<!|noindex|\/noindex|googleoff|googleon|esi|wp:))(?!>).*?-->/s', '', $html );
		$html = preg_replace( '/>\s+</', '> <', $html );
		$html = preg_replace( '/\s{2,}/', ' ', $html );
		return strtr( $html, $keep );
	}
}

return new TF_Mod_File_Optimization();

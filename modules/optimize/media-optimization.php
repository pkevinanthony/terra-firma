<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Media_Optimization extends TF_Module {

	public $id       = 'media_optimization';
	public $category = 'optimize';

	const FONTS = 'tf_fonts_map';

	public function title() {
		return __( 'Media & Fonts Optimization', 'terra-firma' );
	}

	public function description() {
		return __( 'Lazy-load images, iframes and videos; load the main image first; swap YouTube embeds for a lightweight preview; fix missing image sizes; and speed up Google Fonts or host them yourself.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 'lazy_images', 'type' => 'checkbox', 'label' => __( 'Lazy-load images below the fold', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'eager', 'type' => 'number', 'label' => __( 'Load this many images at the top of the page right away', 'terra-firma' ), 'default' => 2, 'min' => 0, 'max' => 10, 'description' => __( 'Usually the logo and the main (hero) image.', 'terra-firma' ) ),
			array( 'key' => 'lcp', 'type' => 'checkbox', 'label' => __( 'Give the first large image top download priority (helps LCP)', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'dimensions', 'type' => 'checkbox', 'label' => __( 'Add missing width and height to images (prevents layout shift)', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'lazy_iframes', 'type' => 'checkbox', 'label' => __( 'Lazy-load iframes (maps, embeds)', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'youtube', 'type' => 'checkbox', 'label' => __( 'Replace YouTube embeds with a preview image until clicked', 'terra-firma' ), 'default' => true ),
			array(
				'key'     => 'fonts',
				'type'    => 'select',
				'label'   => __( 'Google Fonts', 'terra-firma' ),
				'options' => array(
					'none'     => __( 'Leave as is', 'terra-firma' ),
					'swap'     => __( 'Show text immediately (font-display: swap) and preconnect', 'terra-firma' ),
					'selfhost' => __( 'Host the fonts on this site (faster, more private)', 'terra-firma' ),
				),
				'default' => 'swap',
			),
			array( 'key' => 'preconnect', 'type' => 'textarea', 'rows' => 3, 'label' => __( 'Preconnect to these outside domains', 'terra-firma' ), 'default' => '', 'placeholder' => 'https://www.googletagmanager.com' ),
		);
	}

	public function init() {
		add_filter( 'terra_firma_optimize_html', array( $this, 'optimize' ), 10 );
		add_filter( 'wp_resource_hints', array( $this, 'hints' ), 10, 2 );
	}

	public function hints( $urls, $type ) {
		if ( 'preconnect' !== $type ) {
			return $urls;
		}
		foreach ( preg_split( '/\r?\n/', (string) $this->get( 'preconnect', '' ) ) as $u ) {
			$u = esc_url_raw( trim( $u ) );
			if ( $u ) {
				$urls[] = array( 'href' => $u, 'crossorigin' => 'anonymous' );
			}
		}
		return $urls;
	}

	public function optimize( $html ) {
		$fonts = (string) $this->get( 'fonts', 'swap' );
		if ( 'none' !== $fonts ) {
			$html = $this->google_fonts( $html, $fonts );
		}
		if ( $this->get( 'youtube', true ) ) {
			$html = $this->youtube( $html );
		}
		if ( $this->get( 'lazy_iframes', true ) ) {
			$html = preg_replace_callback(
				'#<iframe\b[^>]*>#i',
				function ( $m ) {
					return preg_match( '/\sloading=/i', $m[0] ) ? $m[0] : preg_replace( '#<iframe\b#i', '<iframe loading="lazy"', $m[0], 1 );
				},
				$html
			);
		}
		return $this->images( $html );
	}

	/* ------------------------------------------------------------------ */
	/* Images                                                              */
	/* ------------------------------------------------------------------ */

	private function local_path( $src ) {
		$src  = strtok( html_entity_decode( $src ), '?' );
		$up   = wp_get_upload_dir();
		$base = set_url_scheme( $up['baseurl'], 'http' );
		$s    = set_url_scheme( $src, 'http' );
		if ( 0 === strpos( $s, '//' ) ) {
			$s = 'http:' . $s;
		}
		if ( 0 !== strpos( $s, $base ) ) {
			return '';
		}
		$rel = rawurldecode( substr( $s, strlen( $base ) ) );
		return false !== strpos( $rel, '..' ) ? '' : $up['basedir'] . $rel;
	}

	private function images( $html ) {
		$body_at = stripos( $html, '<body' );
		if ( false === $body_at ) {
			return $html;
		}
		$head  = substr( $html, 0, $body_at );
		$body  = substr( $html, $body_at );
		$eager = (int) $this->get( 'eager', 2 );
		$lazy  = (bool) $this->get( 'lazy_images', true );
		$lcp   = (bool) $this->get( 'lcp', true );
		$dims  = (bool) $this->get( 'dimensions', true );
		$n     = 0;
		$lcp_done = (bool) preg_match( '/fetchpriority=["\']high/i', $body );
		$sizes_looked = 0;

		// Skip images inside <noscript>.
		$keep = array();
		$body = preg_replace_callback(
			'#<noscript\b.*?</noscript>#is',
			function ( $m ) use ( &$keep ) {
				$k          = '%%TFNS' . count( $keep ) . '%%';
				$keep[ $k ] = $m[0];
				return $k;
			},
			$body
		);

		$body = preg_replace_callback(
			'#<img\b[^>]*>#i',
			function ( $m ) use ( &$n, $eager, $lazy, $lcp, &$lcp_done, $dims, &$sizes_looked ) {
				$tag = $m[0];
				$n++;
				if ( preg_match( '/\sdata-no-lazy|\sdata-skip-lazy|skip-lazy/i', $tag ) ) {
					return $tag;
				}
				// Missing dimensions.
				if ( $dims && $sizes_looked < 30 && ( ! preg_match( '/\swidth=/i', $tag ) || ! preg_match( '/\sheight=/i', $tag ) ) && preg_match( '/\ssrc=(["\'])([^"\']+)\1/i', $tag, $sm ) ) {
					$sizes_looked++;
					$path = $this->local_path( $sm[2] );
					if ( $path && is_file( $path ) && ! preg_match( '/\.svg$/i', $path ) ) {
						$size = @getimagesize( $path ); // phpcs:ignore
						if ( $size && $size[0] && $size[1] ) {
							$tag = preg_replace( '/\s(width|height)=(["\'])[^"\']*\2/i', '', $tag );
							$tag = preg_replace( '#<img\b#i', '<img width="' . (int) $size[0] . '" height="' . (int) $size[1] . '"', $tag, 1 );
						}
					}
				}
				if ( $n <= $eager ) {
					$tag = preg_replace( '/\sloading=(["\'])lazy\1/i', '', $tag );
					if ( $lcp && ! $lcp_done && ! preg_match( '/logo|avatar|icon|emoji/i', $tag ) ) {
						$lcp_done = true;
						if ( ! preg_match( '/\sfetchpriority=/i', $tag ) ) {
							$tag = preg_replace( '#<img\b#i', '<img fetchpriority="high"', $tag, 1 );
						}
					}
					return $tag;
				}
				if ( $lazy && ! preg_match( '/\sloading=/i', $tag ) ) {
					$tag = preg_replace( '#<img\b#i', '<img loading="lazy"', $tag, 1 );
				}
				if ( ! preg_match( '/\sdecoding=/i', $tag ) ) {
					$tag = preg_replace( '#<img\b#i', '<img decoding="async"', $tag, 1 );
				}
				return $tag;
			},
			$body
		);
		return $head . strtr( $body, $keep );
	}

	/* ------------------------------------------------------------------ */
	/* YouTube                                                             */
	/* ------------------------------------------------------------------ */

	private function youtube( $html ) {
		$count = 0;
		$html  = preg_replace_callback(
			'#<iframe\b[^>]*\ssrc=(["\'])((?:https?:)?//(?:www\.)?youtube(?:-nocookie)?\.com/embed/([A-Za-z0-9_-]{6,})[^"\']*)\1[^>]*>\s*</iframe>#i',
			function ( $m ) use ( &$count ) {
				$count++;
				$src   = html_entity_decode( $m[2] );
				$src  .= ( false === strpos( $src, '?' ) ? '?' : '&' ) . 'autoplay=1';
				$title = preg_match( '/\stitle=(["\'])([^"\']*)\1/i', $m[0], $tm ) ? $tm[2] : __( 'YouTube video', 'terra-firma' );
				$w     = preg_match( '/\swidth=["\']?(\d+)/i', $m[0], $wm ) ? (int) $wm[1] : 16;
				$h     = preg_match( '/\sheight=["\']?(\d+)/i', $m[0], $hm ) ? (int) $hm[1] : 9;
				return '<div class="tf-yt" style="aspect-ratio:' . $w . '/' . $h . '" data-src="' . esc_url( $src ) . '" data-title="' . esc_attr( $title ) . '">'
					. '<img src="https://i.ytimg.com/vi/' . esc_attr( $m[3] ) . '/hqdefault.jpg" alt="' . esc_attr( $title ) . '" loading="lazy" decoding="async" width="480" height="360" />'
					. '<button type="button" aria-label="' . esc_attr( sprintf( /* translators: %s: title */ __( 'Play video: %s', 'terra-firma' ), $title ) ) . '"><svg viewBox="0 0 68 48" width="68" height="48" aria-hidden="true"><path d="M66.5 7.7a8.5 8.5 0 0 0-6-6C55.3.3 34 .3 34 .3s-21.3 0-26.5 1.4a8.5 8.5 0 0 0-6 6C0 13 0 24 0 24s0 11 1.5 16.3a8.5 8.5 0 0 0 6 6C12.7 47.7 34 47.7 34 47.7s21.3 0 26.5-1.4a8.5 8.5 0 0 0 6-6C68 35 68 24 68 24s0-11-1.5-16.3z" fill="#f00"/><path d="M45 24 27 14v20" fill="#fff"/></svg></button></div>';
			},
			$html
		);
		if ( ! $count ) {
			return $html;
		}
		$assets = '<style id="tf-yt-css">.tf-yt{position:relative;width:100%;max-width:100%;background:#000;cursor:pointer;overflow:hidden}.tf-yt img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}.tf-yt button{position:absolute;inset:0;margin:auto;width:68px;height:48px;border:0;padding:0;background:none;cursor:pointer}.tf-yt iframe{position:absolute;inset:0;width:100%;height:100%;border:0}</style>'
			. '<script id="tf-yt-js" data-no-delay>document.addEventListener("click",function(e){var d=e.target.closest&&e.target.closest(".tf-yt");if(!d)return;var f=document.createElement("iframe");f.src=d.getAttribute("data-src");f.title=d.getAttribute("data-title");f.allow="accelerometer;autoplay;clipboard-write;encrypted-media;gyroscope;picture-in-picture;web-share";f.allowFullscreen=true;d.innerHTML="";d.appendChild(f);});</script>';
		return preg_replace( '#</body>#i', $assets . '</body>', $html, 1 );
	}

	/* ------------------------------------------------------------------ */
	/* Google Fonts                                                        */
	/* ------------------------------------------------------------------ */

	private function google_fonts( $html, $mode ) {
		$found = false;
		$html  = preg_replace_callback(
			'#<link\b[^>]*href=(["\'])((?:https?:)?//fonts\.googleapis\.com/css2?\?[^"\']+)\1[^>]*>#i',
			function ( $m ) use ( $mode, &$found ) {
				$found = true;
				$href  = html_entity_decode( $m[2] );
				if ( 'selfhost' === $mode ) {
					$local = $this->selfhost( $href );
					if ( $local ) {
						return '<link rel="stylesheet" id="tf-local-fonts-' . esc_attr( substr( md5( $href ), 0, 8 ) ) . '" href="' . esc_url( $local ) . '" media="all" />';
					}
				}
				if ( false === strpos( $href, 'display=' ) ) {
					return str_replace( $m[2], esc_url( $href . '&display=swap' ), $m[0] );
				}
				if ( preg_match( '/display=(auto|block)\b/', $href ) ) {
					return str_replace( $m[2], esc_url( preg_replace( '/display=(auto|block)\b/', 'display=swap', $href ) ), $m[0] );
				}
				return $m[0];
			},
			$html
		);
		if ( $found && 'swap' === $mode && false === stripos( $html, 'fonts.gstatic.com' ) ) {
			$html = preg_replace( '#<head([^>]*)>#i', '<head$1><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />', $html, 1 );
		}
		return $html;
	}

	/** Download a Google Fonts stylesheet and its files once; return the local CSS URL. */
	private function selfhost( $href ) {
		$map = get_option( self::FONTS, array() );
		$key = md5( $href );
		if ( isset( $map[ $key ] ) ) {
			if ( 'fail' !== $map[ $key ]['url'] ) {
				return $map[ $key ]['url'];
			}
			if ( $map[ $key ]['time'] > time() - DAY_IN_SECONDS ) {
				return '';
			}
		}
		$href = 0 === strpos( $href, '//' ) ? 'https:' . $href : $href;
		$dir  = TF_Cache::dir() . '/fonts/' . $key;
		$res  = wp_remote_get( $href, array( 'timeout' => 10, 'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36' ) );
		$css  = is_wp_error( $res ) ? '' : (string) wp_remote_retrieve_body( $res );
		if ( '' === $css || false === strpos( $css, '@font-face' ) || ! wp_mkdir_p( $dir ) ) {
			$map[ $key ] = array( 'url' => 'fail', 'time' => time() );
			update_option( self::FONTS, $map, false );
			return '';
		}
		$ok  = true;
		$css = preg_replace_callback(
			'#url\((https://fonts\.gstatic\.com/[^)]+)\)#',
			function ( $m ) use ( $dir, &$ok ) {
				$name = md5( $m[1] ) . '.' . ( pathinfo( wp_parse_url( $m[1], PHP_URL_PATH ), PATHINFO_EXTENSION ) ?: 'woff2' );
				$file = $dir . '/' . $name;
				if ( ! is_file( $file ) ) {
					$r = wp_remote_get( $m[1], array( 'timeout' => 10 ) );
					if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) || false === @file_put_contents( $file, wp_remote_retrieve_body( $r ) ) ) { // phpcs:ignore
						$ok = false;
						return $m[0];
					}
				}
				return 'url(' . $name . ')';
			},
			$css
		);
		if ( ! $ok ) {
			$map[ $key ] = array( 'url' => 'fail', 'time' => time() );
			update_option( self::FONTS, $map, false );
			return '';
		}
		$css = preg_replace( '/font-display\s*:\s*[a-z]+;?/i', '', $css );
		$css = str_replace( '@font-face {', '@font-face {font-display:swap;', $css );
		@file_put_contents( $dir . '/fonts.css', $css ); // phpcs:ignore
		$url         = content_url( str_replace( wp_normalize_path( WP_CONTENT_DIR ), '', wp_normalize_path( $dir . '/fonts.css' ) ) );
		$map[ $key ] = array( 'url' => $url, 'time' => time() );
		update_option( self::FONTS, $map, false );
		return $url;
	}
}

return new TF_Mod_Media_Optimization();

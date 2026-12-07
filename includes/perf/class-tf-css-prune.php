<?php
/**
 * Leaves out stylesheets a page doesn't use.
 *
 * Two kinds are safe to judge from the finished HTML:
 * - Icon fonts (Font Awesome, Ionicons, Dashicons…): recognised by their
 *   shape (an @font-face plus mostly "content:" glyph rules). Kept when the
 *   page mentions any of their icon classes anywhere (markup or inline
 *   scripts), or when other CSS on the page uses their font by name (menus
 *   often draw arrows that way).
 * - Feature styles that only matter when the feature is on the page:
 *   Gravity Forms, Select2 dropdowns, the WordPress media player, Material
 *   Icons.
 *
 * Everything else is left alone. Results per stylesheet are cached on disk
 * (keyed by file and modification time).
 */

defined( 'ABSPATH' ) || exit;

class TF_CSS_Prune {

	/** @var string[] Removed stylesheet URLs from the last run (for reports and tests). */
	public static $removed = array();

	/** Feature stylesheets: URL fragment => tokens that mean the feature is on the page. */
	private static function features() {
		return array(
			'/plugins/gravityforms/'        => array( 'gform_wrapper', 'gform_fields', 'gform-theme', 'gform_' ),
			'/select2'                      => array( 'select2' ),
			'/js/mediaelement/'             => array( 'wp-video', 'wp-audio', 'mejs-', 'wp-playlist', 'wp-embedded-video' ),
			'fonts.googleapis.com/icon'     => array( 'material-icons', 'material-symbols' ),
		);
	}

	/**
	 * @param string   $html Finished page HTML.
	 * @param string[] $keep URL fragments that must never be removed.
	 */
	public static function run( $html, array $keep = array() ) {
		self::$removed = array();
		if ( ! preg_match_all( '#<link\b[^>]*\brel=(["\'])stylesheet\1[^>]*>#i', $html, $links ) ) {
			return $html;
		}

		// Everything the page mentions, without the stylesheet links themselves.
		$text   = str_replace( $links[0], ' ', $html );
		$tokens = array();
		if ( preg_match_all( '/[A-Za-z_][\w-]*/', $text, $tm ) ) {
			$tokens = array_flip( array_map( 'strtolower', $tm[0] ) );
		}
		$lower_text = strtolower( $text );

		// Fonts used by inline <style> blocks and style="" attributes.
		$families = self::families_used( $text );

		$sheets = array();
		foreach ( $links[0] as $tag ) {
			if ( ! preg_match( '/\shref=(["\'])([^"\']+)\1/i', $tag, $hm ) ) {
				continue;
			}
			$url   = html_entity_decode( $hm[2] );
			$info  = self::info( $url );
			$sheets[] = array( 'tag' => $tag, 'url' => $url, 'info' => $info );
			if ( $info && empty( $info['icon'] ) ) {
				foreach ( $info['uses'] as $f ) {
					$families[ $f ] = true; // Fonts that ordinary stylesheets rely on.
				}
			}
		}

		$kept = array();
		foreach ( $sheets as $s ) {
			$url = $s['url'];
			if ( self::kept_on_purpose( $url, $keep ) ) {
				$kept[] = $s;
				continue;
			}
			$drop = false;

			foreach ( self::features() as $frag => $needles ) {
				if ( false !== stripos( $url, $frag ) ) {
					$drop = true;
					foreach ( $needles as $n ) {
						if ( false !== strpos( $lower_text, $n ) ) {
							$drop = false;
							break;
						}
					}
					break;
				}
			}

			$info = $s['info'];
			if ( ! $drop && $info && ! empty( $info['icon'] ) ) {
				$drop = true;
				foreach ( $info['fonts'] as $f ) {
					if ( isset( $families[ $f ] ) ) {
						$drop = false; // Other CSS draws with this font.
						break;
					}
				}
				if ( $drop ) {
					foreach ( $info['glyphs'] as $g ) {
						if ( isset( $tokens[ $g ] ) ) {
							$drop = false; // The page uses one of its icons.
							break;
						}
					}
				}
			}

			if ( $drop ) {
				self::$removed[] = $url;
				$html = str_replace( $s['tag'], '', $html );
			} else {
				$kept[] = $s;
			}
		}

		// Duplicate icon fonts (e.g. Font Awesome loaded by three plugins): the browser uses the copy
		// loaded last, so an earlier copy can go when later ones cover every icon class the page uses
		// and every font the page's CSS asks for.
		$n = count( $kept );
		for ( $i = 0; $i < $n; $i++ ) {
			$si = $kept[ $i ];
			if ( empty( $si['info']['icon'] ) || self::kept_on_purpose( $si['url'], $keep ) ) {
				continue;
			}
			$later_glyphs = array();
			$later_fonts  = array();
			for ( $j = $i + 1; $j < $n; $j++ ) {
				$sj = $kept[ $j ];
				if ( ! empty( $sj['info']['icon'] ) && empty( $sj['dropped'] ) ) {
					$later_glyphs += array_flip( $sj['info']['glyphs'] );
					$later_fonts  += array_flip( $sj['info']['fonts'] );
				}
			}
			if ( ! $later_glyphs ) {
				continue;
			}
			$covered = true;
			foreach ( $si['info']['glyphs'] as $g ) {
				if ( isset( $tokens[ $g ] ) && ! isset( $later_glyphs[ $g ] ) ) {
					$covered = false;
					break;
				}
			}
			if ( $covered ) {
				foreach ( $si['info']['fonts'] as $f ) {
					if ( isset( $families[ $f ] ) && ! isset( $later_fonts[ $f ] ) ) {
						$covered = false;
						break;
					}
				}
			}
			if ( $covered ) {
				$kept[ $i ]['dropped'] = true;
				self::$removed[]       = $si['url'];
				$html                  = str_replace( $si['tag'], '', $html );
			}
		}
		return $html;
	}

	private static function kept_on_purpose( $url, array $keep ) {
		foreach ( $keep as $k ) {
			if ( '' !== $k && false !== stripos( $url, $k ) ) {
				return true;
			}
		}
		return false;
	}

	/** Font family names in CSS text: font-family declarations and the font shorthand. */
	private static function families_used( $css ) {
		$css  = html_entity_decode( (string) $css, ENT_QUOTES );
		$out  = array();
		$vals = array();
		if ( preg_match_all( '/font-family\s*:\s*([^;}<>]+)/i', $css, $m ) ) {
			$vals = $m[1];
		}
		if ( preg_match_all( '/(?<![\w-])font\s*:\s*([^;}<>]+)/i', $css, $m ) ) {
			foreach ( $m[1] as $v ) {
				if ( preg_match( '/\d[\w.%\/]*\s+(.+)$/', trim( $v ), $sm ) ) {
					$vals[] = $sm[1]; // The families come after the size.
				}
			}
		}
		foreach ( $vals as $v ) {
			foreach ( explode( ',', str_ireplace( '!important', '', $v ) ) as $f ) {
				$f = strtolower( trim( $f, " \t\r\n\"'" ) );
				if ( '' !== $f && ! preg_match( '/^(inherit|initial|unset|revert|serif|sans-serif|monospace|cursive|fantasy|system-ui|-apple-system|var\(.*)$/', $f ) ) {
					$out[ $f ] = true;
				}
			}
		}
		return $out;
	}

	/** Map a stylesheet URL on this site to its file. */
	private static function path( $url ) {
		$url  = strtok( (string) $url, '?' );
		$home = set_url_scheme( site_url(), 'http' );
		$u    = set_url_scheme( 0 === strpos( $url, '//' ) ? 'http:' . $url : $url, 'http' );
		if ( 0 === strpos( $u, '/' ) ) {
			$u = $home . $u;
		}
		if ( 0 !== strpos( $u, $home ) ) {
			return '';
		}
		$rel = substr( $u, strlen( $home ) );
		if ( false !== strpos( $rel, '..' ) ) {
			return '';
		}
		$p = wp_normalize_path( ABSPATH . ltrim( $rel, '/' ) );
		if ( ! is_file( $p ) && 0 === strpos( $u, set_url_scheme( content_url(), 'http' ) ) ) {
			$p = wp_normalize_path( WP_CONTENT_DIR . substr( $u, strlen( set_url_scheme( content_url(), 'http' ) ) ) );
		}
		return is_file( $p ) && '.css' === strtolower( substr( $p, -4 ) ) ? $p : '';
	}

	/**
	 * What a stylesheet is: icon font or not, its icon classes, the fonts it
	 * declares and the fonts it uses. Cached per file version.
	 *
	 * @return array|null
	 */
	public static function info( $url ) {
		$path = self::path( $url );
		if ( '' === $path ) {
			return null;
		}
		$key  = md5( $path . '|' . filemtime( $path ) . '|2' );
		$dir  = TF_Cache::dir() . '/css-map';
		$file = $dir . '/' . $key . '.json';
		if ( is_file( $file ) ) {
			$c = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore
			if ( is_array( $c ) ) {
				return $c;
			}
		}
		$css   = (string) file_get_contents( $path ); // phpcs:ignore
		$css   = preg_replace( '#/\*.*?\*/#s', '', $css );
		$fonts = array();
		if ( preg_match_all( '/@font-face\s*\{([^}]*)\}/i', $css, $ff ) ) {
			foreach ( $ff[1] as $body ) {
				if ( preg_match( '/font-family\s*:\s*["\']?([^;"\']+)/i', $body, $fm ) ) {
					$fonts[ strtolower( trim( $fm[1] ) ) ] = true;
				}
			}
		}
		$no_ff  = preg_replace( '/@font-face\s*\{[^}]*\}/i', '', $css );
		$rules  = 0;
		$glyph  = 0;
		$glyphs = array();
		if ( preg_match_all( '/([^{}]+)\{([^{}]*)\}/', $no_ff, $rm, PREG_SET_ORDER ) ) {
			foreach ( $rm as $r ) {
				++$rules;
				if ( preg_match( '/(^|;)\s*content\s*:\s*["\'](\\\\[0-9a-f]{2,6}|[^"\']{1})["\']/i', $r[2] ) ) {
					++$glyph;
					if ( preg_match_all( '/\.([A-Za-z_][\w-]*)/', $r[1], $cm ) ) {
						foreach ( $cm[1] as $c ) {
							$glyphs[ strtolower( $c ) ] = true;
						}
					}
				}
			}
		}
		$uses = self::families_used( $no_ff );
		foreach ( array_keys( $fonts ) as $f ) {
			unset( $uses[ $f ] ); // Using its own font doesn't count.
		}
		$info = array(
			'icon'   => $fonts && $glyph >= 40 && $glyph >= 0.4 * max( 1, $rules ),
			'fonts'  => array_keys( $fonts ),
			'glyphs' => array_keys( $glyphs ),
			'uses'   => array_keys( $uses ),
			'bytes'  => strlen( $css ),
		);
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		@file_put_contents( $file, wp_json_encode( $info ) ); // phpcs:ignore
		return $info;
	}
}

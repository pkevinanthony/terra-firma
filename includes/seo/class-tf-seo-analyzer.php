<?php
/**
 * Content score: the same checks the editor runs live, done on the server so
 * the list column, site audit and AI agents all see the same numbers.
 * assets/seo-editor.js mirrors these rules — keep them in step.
 */

defined( 'ABSPATH' ) || exit;

class TF_SEO_Analyzer {

	/**
	 * @param array $d keys: title (SEO title as shown), description, keyword, slug, content (HTML), site_host.
	 * @return array{score:int, checks:array}
	 */
	public static function analyze( $d ) {
		$d = array_merge(
			array( 'title' => '', 'description' => '', 'keyword' => '', 'slug' => '', 'content' => '', 'site_host' => '' ),
			$d
		);
		$html  = (string) $d['content'];
		$text  = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $html ) ) );
		$words = '' === $text ? array() : preg_split( '/\s+/u', $text );
		$wc    = count( $words );
		$kw    = mb_strtolower( trim( explode( ',', (string) $d['keyword'] )[0] ) );
		$lower = mb_strtolower( $text );
		$title = (string) $d['title'];
		$desc  = (string) $d['description'];
		$tl    = mb_strlen( $title );
		$dl    = mb_strlen( $desc );

		$checks = array();
		$add    = function ( $id, $group, $weight, $status, $msg ) use ( &$checks ) {
			$checks[] = array( 'id' => $id, 'group' => $group, 'weight' => $weight, 'status' => $status, 'message' => $msg );
		};

		// --- Keyword ---
		if ( '' === $kw ) {
			$add( 'kw_set', 'keyword', 10, 'fail', __( 'Set a focus keyword to get keyword checks.', 'terra-firma' ) );
		} else {
			$in_title = false !== mb_stripos( $title, $kw );
			$add( 'kw_title', 'keyword', 10, $in_title ? 'pass' : 'fail', $in_title ? __( 'Focus keyword is in the SEO title.', 'terra-firma' ) : __( 'Add the focus keyword to the SEO title.', 'terra-firma' ) );
			if ( $in_title ) {
				$early = mb_stripos( $title, $kw ) <= max( 10, (int) ( $tl * 0.5 ) );
				$add( 'kw_title_start', 'keyword', 3, $early ? 'pass' : 'warn', $early ? __( 'Focus keyword appears early in the title.', 'terra-firma' ) : __( 'Move the focus keyword closer to the start of the title.', 'terra-firma' ) );
			}
			$in_desc = false !== mb_stripos( $desc, $kw );
			$add( 'kw_desc', 'keyword', 6, $in_desc ? 'pass' : 'fail', $in_desc ? __( 'Focus keyword is in the meta description.', 'terra-firma' ) : __( 'Use the focus keyword in the meta description.', 'terra-firma' ) );

			$slug_kw = sanitize_title( $kw );
			$in_slug = '' !== $slug_kw && false !== strpos( (string) $d['slug'], $slug_kw );
			$add( 'kw_slug', 'keyword', 5, $in_slug ? 'pass' : 'warn', $in_slug ? __( 'Focus keyword is in the URL.', 'terra-firma' ) : __( 'Include the focus keyword in the URL slug.', 'terra-firma' ) );

			$intro    = mb_substr( $lower, 0, max( 300, (int) ( mb_strlen( $lower ) * 0.1 ) ) );
			$in_intro = false !== mb_strpos( $intro, $kw );
			$add( 'kw_intro', 'keyword', 6, $in_intro ? 'pass' : 'warn', $in_intro ? __( 'Focus keyword appears in the introduction.', 'terra-firma' ) : __( 'Mention the focus keyword in the first paragraph.', 'terra-firma' ) );

			preg_match_all( '#<h[2-4][^>]*>(.*?)</h[2-4]>#is', $html, $hm );
			$in_sub = false;
			foreach ( $hm[1] as $h ) {
				if ( false !== mb_stripos( wp_strip_all_tags( $h ), $kw ) ) {
					$in_sub = true;
					break;
				}
			}
			$add( 'kw_subheading', 'keyword', 5, $in_sub ? 'pass' : 'warn', $in_sub ? __( 'Focus keyword is used in a subheading.', 'terra-firma' ) : __( 'Use the focus keyword in at least one subheading (H2–H4).', 'terra-firma' ) );

			$count   = $wc ? mb_substr_count( $lower, $kw ) : 0;
			$kwwords = max( 1, count( preg_split( '/\s+/u', $kw ) ) );
			$density = $wc ? round( $count * $kwwords / $wc * 100, 2 ) : 0;
			if ( $density < 0.5 ) {
				/* translators: %s: percentage */
				$add( 'kw_density', 'keyword', 5, 'warn', sprintf( __( 'Keyword density is %s%% — aim for 0.5–2.5%%.', 'terra-firma' ), $density ) );
			} elseif ( $density > 2.5 ) {
				/* translators: %s: percentage */
				$add( 'kw_density', 'keyword', 5, 'fail', sprintf( __( 'Keyword density is %s%% — that reads as stuffing. Aim for 0.5–2.5%%.', 'terra-firma' ), $density ) );
			} else {
				/* translators: %s: percentage */
				$add( 'kw_density', 'keyword', 5, 'pass', sprintf( __( 'Keyword density is %s%%.', 'terra-firma' ), $density ) );
			}

			$more = array_slice( array_values( array_filter( array_map( 'trim', explode( ',', mb_strtolower( (string) $d['keyword'] ) ) ), 'strlen' ) ), 1, 4 );
			if ( $more ) {
				$missing = array_values(
					array_filter(
						$more,
						function ( $k ) use ( $lower, $title, $desc ) {
							return false === mb_strpos( $lower, $k ) && false === mb_stripos( $title . ' ' . $desc, $k );
						}
					)
				);
				$add(
					'kw_related',
					'keyword',
					3,
					$missing ? 'warn' : 'pass',
					$missing
						/* translators: %s: keywords */
						? sprintf( __( 'Related keywords not used yet: %s.', 'terra-firma' ), implode( ', ', $missing ) )
						: __( 'All related keywords are used.', 'terra-firma' )
				);
			}
		}

		// --- Meta ---
		if ( $tl < 30 ) {
			/* translators: %d: characters */
			$add( 'title_len', 'meta', 8, $tl ? 'warn' : 'fail', sprintf( __( 'SEO title is %d characters — aim for 30–60.', 'terra-firma' ), $tl ) );
		} elseif ( $tl > 60 ) {
			/* translators: %d: characters */
			$add( 'title_len', 'meta', 8, 'warn', sprintf( __( 'SEO title is %d characters and may be cut off in search results.', 'terra-firma' ), $tl ) );
		} else {
			/* translators: %d: characters */
			$add( 'title_len', 'meta', 8, 'pass', sprintf( __( 'SEO title length is good (%d characters).', 'terra-firma' ), $tl ) );
		}
		if ( 0 === $dl ) {
			$add( 'desc_len', 'meta', 8, 'fail', __( 'Write a meta description (120–158 characters).', 'terra-firma' ) );
		} elseif ( $dl < 120 || $dl > 158 ) {
			/* translators: %d: characters */
			$add( 'desc_len', 'meta', 8, 'warn', sprintf( __( 'Meta description is %d characters — aim for 120–158.', 'terra-firma' ), $dl ) );
		} else {
			/* translators: %d: characters */
			$add( 'desc_len', 'meta', 8, 'pass', sprintf( __( 'Meta description length is good (%d characters).', 'terra-firma' ), $dl ) );
		}

		// --- Content ---
		if ( $wc < 300 ) {
			/* translators: %d: words */
			$add( 'length', 'content', 8, 'fail', sprintf( __( 'Only %d words. Pages under 300 words rarely rank.', 'terra-firma' ), $wc ) );
		} elseif ( $wc < 600 ) {
			/* translators: %d: words */
			$add( 'length', 'content', 8, 'warn', sprintf( __( '%d words. 600+ words tends to do better for competitive topics.', 'terra-firma' ), $wc ) );
		} else {
			/* translators: %d: words */
			$add( 'length', 'content', 8, 'pass', sprintf( __( '%d words — good length.', 'terra-firma' ), $wc ) );
		}

		preg_match_all( '#<a\s[^>]*href=["\']([^"\']+)["\']#i', $html, $lm );
		$internal = 0;
		$external = 0;
		foreach ( $lm[1] as $href ) {
			if ( preg_match( '#^(https?:)?//#i', $href ) ) {
				$host = wp_parse_url( ( 0 === strpos( $href, '//' ) ? 'http:' : '' ) . $href, PHP_URL_HOST );
				if ( $host && $d['site_host'] && strtolower( $host ) === strtolower( $d['site_host'] ) ) {
					$internal++;
				} else {
					$external++;
				}
			} elseif ( '' !== $href && '#' !== $href[0] && 0 !== stripos( $href, 'mailto:' ) && 0 !== stripos( $href, 'tel:' ) ) {
				$internal++;
			}
		}
		$add( 'internal_links', 'content', 5, $internal ? 'pass' : 'warn', $internal ? sprintf( /* translators: %d: count */ _n( '%d internal link.', '%d internal links.', $internal, 'terra-firma' ), $internal ) : __( 'Add a link to another page on your site.', 'terra-firma' ) );
		$add( 'external_links', 'content', 3, $external ? 'pass' : 'warn', $external ? sprintf( /* translators: %d: count */ _n( '%d outbound link.', '%d outbound links.', $external, 'terra-firma' ), $external ) : __( 'Link to a helpful outside source.', 'terra-firma' ) );

		preg_match_all( '#<img\s[^>]*>#i', $html, $im );
		$imgs   = count( $im[0] );
		$no_alt = 0;
		foreach ( $im[0] as $tag ) {
			if ( ! preg_match( '#\salt=["\'][^"\']+["\']#i', $tag ) ) {
				$no_alt++;
			}
		}
		if ( ! $imgs ) {
			$add( 'images', 'content', 4, 'warn', __( 'Add at least one image.', 'terra-firma' ) );
		} elseif ( $no_alt ) {
			/* translators: %d: count */
			$add( 'images', 'content', 4, 'fail', sprintf( _n( '%d image is missing alt text.', '%d images are missing alt text.', $no_alt, 'terra-firma' ), $no_alt ) );
		} else {
			$add( 'images', 'content', 4, 'pass', __( 'All images have alt text.', 'terra-firma' ) );
		}

		$subs = isset( $hm ) ? count( $hm[1] ) : preg_match_all( '#<h[2-4][^>]*>#i', $html );
		if ( $wc >= 300 && $subs < max( 1, (int) floor( $wc / 300 ) ) ) {
			$add( 'subheadings', 'readability', 4, 'warn', __( 'Break the text up with more subheadings (about one every 300 words).', 'terra-firma' ) );
		} else {
			$add( 'subheadings', 'readability', 4, 'pass', __( 'Good use of subheadings.', 'terra-firma' ) );
		}

		// --- Readability ---
		preg_match_all( '#<p[^>]*>(.*?)</p>#is', $html, $pm );
		$paras = $pm[1] ? $pm[1] : preg_split( '/\n\s*\n/', $html );
		$long  = 0;
		foreach ( $paras as $p ) {
			if ( str_word_count( wp_strip_all_tags( $p ) ) > 150 ) {
				$long++;
			}
		}
		$add( 'paragraphs', 'readability', 3, $long ? 'warn' : 'pass', $long ? sprintf( /* translators: %d: count */ _n( '%d paragraph is over 150 words.', '%d paragraphs are over 150 words.', $long, 'terra-firma' ), $long ) : __( 'Paragraphs are a comfortable length.', 'terra-firma' ) );

		$sentences = array_filter( preg_split( '/(?<=[.!?])\s+/u', $text ) );
		$long_s    = 0;
		foreach ( $sentences as $s ) {
			if ( count( preg_split( '/\s+/u', trim( $s ) ) ) > 20 ) {
				$long_s++;
			}
		}
		$ratio = $sentences ? $long_s / count( $sentences ) : 0;
		/* translators: %d: percent */
		$add( 'sentences', 'readability', 3, $ratio > 0.25 ? 'warn' : 'pass', $ratio > 0.25 ? sprintf( __( '%d%% of sentences are over 20 words. Try to keep it under 25%%.', 'terra-firma' ), (int) round( $ratio * 100 ) ) : __( 'Sentence length is easy to read.', 'terra-firma' ) );

		// Score.
		$total = 0;
		$got   = 0;
		foreach ( $checks as $c ) {
			$total += $c['weight'];
			$got   += 'pass' === $c['status'] ? $c['weight'] : ( 'warn' === $c['status'] ? $c['weight'] * 0.5 : 0 );
		}
		return array(
			'score'  => $total ? (int) round( $got / $total * 100 ) : 0,
			'checks' => $checks,
			'stats'  => array( 'words' => $wc, 'internal_links' => $internal, 'external_links' => $external, 'images' => $imgs, 'images_missing_alt' => $no_alt ),
		);
	}

	public static function for_post( $post ) {
		$post = get_post( $post );
		if ( ! $post ) {
			return array( 'score' => 0, 'checks' => array(), 'stats' => array() );
		}
		$res = self::analyze(
			array(
				'title'       => TF_SEO::title_for_post( $post ),
				'description' => TF_SEO::description_for_post( $post, false ),
				'keyword'     => TF_SEO::get( $post->ID, 'focus_keyword' ),
				'slug'        => $post->post_name,
				'content'     => $post->post_content,
				'site_host'   => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
			)
		);
		update_post_meta( $post->ID, '_tf_seo_score', $res['score'] );
		return $res;
	}

	public static function grade( $score ) {
		if ( $score >= 80 ) {
			return 'good';
		}
		return $score >= 50 ? 'ok' : 'bad';
	}
}

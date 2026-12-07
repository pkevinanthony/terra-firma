<?php
/**
 * Import SEO data from Yoast SEO, Rank Math, All in One SEO and SEOPress
 * (plus redirects from those and the Redirection plugin). The source data is
 * only read, never changed, so the old plugin keeps working until removed.
 */

defined( 'ABSPATH' ) || exit;

class TF_SEO_Import {

	const BATCH  = 150;
	const STATE  = 'tf_seo_import_state';

	public static function sources() {
		return array(
			'yoast'       => 'Yoast SEO',
			'rankmath'    => 'Rank Math',
			'aioseo'      => 'All in One SEO',
			'seopress'    => 'SEOPress',
			'redirection' => __( 'Redirection (redirects only)', 'terra-firma' ),
		);
	}

	/** Post meta keys per meta-based source. */
	private static function keys( $source ) {
		$k = array(
			'yoast'    => array(
				'title'          => '_yoast_wpseo_title',
				'description'    => '_yoast_wpseo_metadesc',
				'focus_keyword'  => '_yoast_wpseo_focuskw',
				'canonical'      => '_yoast_wpseo_canonical',
				'noindex'        => '_yoast_wpseo_meta-robots-noindex',
				'nofollow'       => '_yoast_wpseo_meta-robots-nofollow',
				'og_title'       => '_yoast_wpseo_opengraph-title',
				'og_description' => '_yoast_wpseo_opengraph-description',
				'og_image'       => '_yoast_wpseo_opengraph-image',
				'schema_type'    => '_yoast_wpseo_schema_page_type',
			),
			'rankmath' => array(
				'title'          => 'rank_math_title',
				'description'    => 'rank_math_description',
				'focus_keyword'  => 'rank_math_focus_keyword',
				'canonical'      => 'rank_math_canonical_url',
				'robots'         => 'rank_math_robots',
				'og_title'       => 'rank_math_facebook_title',
				'og_description' => 'rank_math_facebook_description',
				'og_image'       => 'rank_math_facebook_image',
				'schema_type'    => 'rank_math_rich_snippet',
			),
			'seopress' => array(
				'title'          => '_seopress_titles_title',
				'description'    => '_seopress_titles_desc',
				'focus_keyword'  => '_seopress_analysis_target_kw',
				'canonical'      => '_seopress_robots_canonical',
				'noindex'        => '_seopress_robots_index',
				'nofollow'       => '_seopress_robots_follow',
				'og_title'       => '_seopress_social_fb_title',
				'og_description' => '_seopress_social_fb_desc',
				'og_image'       => '_seopress_social_fb_img',
			),
		);
		return $k[ $source ] ?? array();
	}

	private static function table_exists( $table ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * What each source has on this site.
	 *
	 * @return array source => array( posts, terms, redirects, active )
	 */
	public static function detect() {
		global $wpdb;
		$active = TF_Meta::active_plugins();
		$out    = array();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( array( 'yoast', 'rankmath', 'seopress' ) as $s ) {
			$keys = array_values( self::keys( $s ) );
			$in   = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
			$out[ $s ] = array(
				'posts'     => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key IN ({$in}) AND meta_value <> ''", $keys ) ),
				'terms'     => 0,
				'redirects' => 0,
			);
		}
		$tax = get_option( 'wpseo_taxonomy_meta' );
		if ( is_array( $tax ) ) {
			foreach ( $tax as $terms ) {
				$out['yoast']['terms'] += is_array( $terms ) ? count( $terms ) : 0;
			}
		}
		$yr = get_option( 'wpseo-premium-redirects-base' );
		$out['yoast']['redirects'] = is_array( $yr ) ? count( $yr ) : 0;
		$out['rankmath']['terms']  = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT term_id) FROM {$wpdb->termmeta} WHERE meta_key IN ('rank_math_title','rank_math_description','rank_math_robots') AND meta_value <> ''" );
		$out['seopress']['terms']  = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT term_id) FROM {$wpdb->termmeta} WHERE meta_key IN ('_seopress_titles_title','_seopress_titles_desc','_seopress_robots_index') AND meta_value <> ''" );
		$rm = $wpdb->prefix . 'rank_math_redirections';
		if ( self::table_exists( $rm ) ) {
			$out['rankmath']['redirects'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$rm} WHERE status = 'active'" );
		}
		$ap = $wpdb->prefix . 'aioseo_posts';
		$out['aioseo'] = array( 'posts' => 0, 'terms' => 0, 'redirects' => 0 );
		if ( self::table_exists( $ap ) ) {
			$out['aioseo']['posts'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$ap} WHERE (title IS NOT NULL AND title <> '') OR (description IS NOT NULL AND description <> '') OR (keyphrases IS NOT NULL AND keyphrases LIKE '%keyphrase\":\"_%') OR robots_noindex = 1 OR (canonical_url IS NOT NULL AND canonical_url <> '')" );
		}
		$ar = $wpdb->prefix . 'aioseo_redirects';
		if ( self::table_exists( $ar ) ) {
			$out['aioseo']['redirects'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$ar} WHERE enabled = 1 AND regex = 0" );
		}
		$ri = $wpdb->prefix . 'redirection_items';
		$out['redirection'] = array( 'posts' => 0, 'terms' => 0, 'redirects' => 0 );
		if ( self::table_exists( $ri ) ) {
			$out['redirection']['redirects'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$ri} WHERE status = 'enabled' AND regex = 0 AND action_type = 'url'" );
		}
		// phpcs:enable
		$files = array(
			'yoast'       => array( 'wordpress-seo/wp-seo.php', 'wordpress-seo-premium/wp-seo-premium.php' ),
			'rankmath'    => array( 'seo-by-rank-math/rank-math.php' ),
			'aioseo'      => array( 'all-in-one-seo-pack/all_in_one_seo_pack.php', 'all-in-one-seo-pack-pro/all_in_one_seo_pack.php' ),
			'seopress'    => array( 'wp-seopress/seopress.php' ),
			'redirection' => array( 'redirection/redirection.php' ),
		);
		foreach ( $out as $s => &$row ) {
			$row['active'] = (bool) array_intersect( $files[ $s ], array_keys( $active ) );
			$row['total']  = $row['posts'] + $row['terms'] + $row['redirects'];
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* Variables                                                           */
	/* ------------------------------------------------------------------ */

	public static function convert_vars( $text, $source ) {
		$text = (string) $text;
		if ( '' === trim( $text ) ) {
			return '';
		}
		switch ( $source ) {
			case 'yoast':
			case 'seopress':
				$map = array(
					'title' => '%title%', 'post_title' => '%title%', 'sitename' => '%sitename%', 'sitetitle' => '%sitename%', 'sep' => '%sep%',
					'sitedesc' => '%tagline%', 'tagline' => '%tagline%', 'page' => '%page%', 'category' => '%category%', 'primary_category' => '%category%',
					'_category_title' => '%term%', 'term_title' => '%term%', 'name' => '%author%', 'post_author' => '%author%', 'currentyear' => '%year%',
				);
				return self::tidy( preg_replace_callback( '/%%([a-z_]+)%%/i', function ( $m ) use ( $map ) { return $map[ strtolower( $m[1] ) ] ?? ''; }, $text ) );
			case 'rankmath':
				$map = array(
					'title' => '%title%', 'sitename' => '%sitename%', 'sep' => '%sep%', 'sitedesc' => '%tagline%', 'page' => '%page%',
					'category' => '%category%', 'primary_category' => '%category%', 'term' => '%term%', 'name' => '%author%', 'currentyear' => '%year%', 'search_query' => '%search%',
				);
				return self::tidy( preg_replace_callback( '/%([a-z_]+)(?:\([^)]*\))?%/i', function ( $m ) use ( $map ) { return $map[ strtolower( $m[1] ) ] ?? ''; }, $text ) );
			case 'aioseo':
				$map = array(
					'post_title' => '%title%', 'site_title' => '%sitename%', 'separator_sa' => '%sep%', 'tagline' => '%tagline%', 'taxonomy_title' => '%term%',
					'author_name' => '%author%', 'author_first_name' => '%author%', 'current_year' => '%year%', 'categories' => '%category%', 'page_number' => '%page%',
				);
				return self::tidy( preg_replace_callback( '/#([a-z_]+)/i', function ( $m ) use ( $map ) { return $map[ strtolower( $m[1] ) ] ?? ''; }, $text ) );
		}
		return $text;
	}

	private static function tidy( $s ) {
		return trim( preg_replace( '/\s{2,}/', ' ', (string) $s ) );
	}

	/* ------------------------------------------------------------------ */
	/* Run                                                                 */
	/* ------------------------------------------------------------------ */

	/**
	 * Import one batch.
	 *
	 * @param string $source    Source key.
	 * @param int    $offset    Posts already handled.
	 * @param bool   $overwrite Replace Terra Firma values that are already set.
	 * @return array{done:bool,offset:int,posts:int,terms:int,redirects:int,skipped:int}
	 */
	public static function run( $source, $offset = 0, $overwrite = false ) {
		if ( ! array_key_exists( $source, self::sources() ) ) {
			return array( 'done' => true, 'offset' => 0, 'posts' => 0, 'terms' => 0, 'redirects' => 0, 'skipped' => 0, 'error' => 'unknown source' );
		}
		$res = array( 'done' => false, 'offset' => $offset, 'posts' => 0, 'terms' => 0, 'redirects' => 0, 'skipped' => 0 );
		if ( 0 === (int) $offset ) {
			$res['terms']     = self::terms( $source, $overwrite );
			$res['redirects'] = self::redirects( $source );
		}
		$rows = 'redirection' === $source ? array() : self::post_rows( $source, $offset );
		foreach ( $rows as $post_id => $vals ) {
			$changed = self::apply_post( (int) $post_id, $vals, $overwrite );
			$changed ? ++$res['posts'] : ++$res['skipped'];
		}
		$res['offset'] = $offset + count( $rows );
		$res['done']   = count( $rows ) < self::BATCH;
		if ( $res['done'] ) {
			$state            = (array) get_option( self::STATE, array() );
			$state[ $source ] = array( 'time' => time(), 'user' => get_current_user_id() );
			update_option( self::STATE, $state, false );
		}
		return $res;
	}

	/** @return array post_id => normalised values */
	private static function post_rows( $source, $offset ) {
		global $wpdb;
		$out = array();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( 'aioseo' === $source ) {
			$t = $wpdb->prefix . 'aioseo_posts';
			if ( ! self::table_exists( $t ) ) {
				return array();
			}
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} ORDER BY post_id LIMIT %d OFFSET %d", self::BATCH, $offset ), ARRAY_A );
			foreach ( (array) $rows as $r ) {
				$kp  = json_decode( (string) ( $r['keyphrases'] ?? '' ), true );
				$kws = array();
				if ( ! empty( $kp['focus']['keyphrase'] ) ) {
					$kws[] = $kp['focus']['keyphrase'];
				}
				foreach ( (array) ( $kp['additional'] ?? array() ) as $a ) {
					if ( ! empty( $a['keyphrase'] ) ) {
						$kws[] = $a['keyphrase'];
					}
				}
				$out[ (int) $r['post_id'] ] = array(
					'title'          => self::convert_vars( $r['title'] ?? '', 'aioseo' ),
					'description'    => self::convert_vars( $r['description'] ?? '', 'aioseo' ),
					'focus_keyword'  => implode( ', ', $kws ),
					'canonical'      => (string) ( $r['canonical_url'] ?? '' ),
					'noindex'        => empty( $r['robots_default'] ) && ! empty( $r['robots_noindex'] ),
					'nofollow'       => empty( $r['robots_default'] ) && ! empty( $r['robots_nofollow'] ),
					'og_title'       => self::convert_vars( $r['og_title'] ?? '', 'aioseo' ),
					'og_description' => self::convert_vars( $r['og_description'] ?? '', 'aioseo' ),
					'og_image'       => (string) ( $r['og_image_custom_url'] ?? '' ),
				);
			}
			return $out;
		}
		$keys = self::keys( $source );
		$in   = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		$ids  = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ({$in}) AND meta_value <> '' ORDER BY post_id LIMIT %d OFFSET %d", array_merge( array_values( $keys ), array( self::BATCH, $offset ) ) ) );
		// phpcs:enable
		foreach ( $ids as $id ) {
			$m = array();
			foreach ( $keys as $field => $key ) {
				$m[ $field ] = get_post_meta( (int) $id, $key, true );
			}
			$v = array(
				'title'          => self::convert_vars( $m['title'], $source ),
				'description'    => self::convert_vars( $m['description'], $source ),
				'focus_keyword'  => (string) $m['focus_keyword'],
				'canonical'      => (string) $m['canonical'],
				'og_title'       => self::convert_vars( $m['og_title'], $source ),
				'og_description' => self::convert_vars( $m['og_description'], $source ),
				'og_image'       => (string) $m['og_image'],
			);
			if ( 'rankmath' === $source ) {
				$robots        = is_array( $m['robots'] ) ? $m['robots'] : (array) maybe_unserialize( $m['robots'] );
				$v['noindex']  = in_array( 'noindex', $robots, true );
				$v['nofollow'] = in_array( 'nofollow', $robots, true );
				$map           = array( 'service' => 'Service', 'event' => 'Event', 'video' => 'VideoObject', 'product' => 'Product', 'software' => 'SoftwareApplication', 'course' => 'Course', 'off' => 'none' );
				$v['schema_type'] = $map[ (string) $m['schema_type'] ] ?? '';
			} elseif ( 'yoast' === $source ) {
				$v['noindex']     = '1' === (string) $m['noindex'];
				$v['nofollow']    = '1' === (string) $m['nofollow'];
				$v['schema_type'] = in_array( (string) $m['schema_type'], array( 'AboutPage', 'ContactPage', 'FAQPage', 'WebPage' ), true ) ? (string) $m['schema_type'] : '';
			} else {
				$v['noindex']  = 'yes' === (string) $m['noindex'];
				$v['nofollow'] = 'yes' === (string) $m['nofollow'];
			}
			$out[ (int) $id ] = $v;
		}
		return $out;
	}

	/** Write values onto a post. @return bool Something changed. */
	private static function apply_post( $post_id, $vals, $overwrite ) {
		$post = get_post( $post_id );
		if ( ! $post || 'revision' === $post->post_type ) {
			return false;
		}
		$changed = false;
		foreach ( $vals as $field => $value ) {
			if ( in_array( $field, array( 'noindex', 'nofollow' ), true ) ) {
				if ( ! $value || TF_SEO::get( $post_id, $field ) ) {
					continue;
				}
				TF_SEO::set( $post_id, $field, true );
				$changed = true;
				continue;
			}
			$value = trim( (string) $value );
			if ( '' === $value ) {
				continue;
			}
			// A title that is just the template adds nothing.
			if ( 'title' === $field && $value === TF_SEO::title_template_for( $post->post_type ) ) {
				continue;
			}
			if ( ! $overwrite && '' !== TF_SEO::get( $post_id, $field ) ) {
				continue;
			}
			TF_SEO::set( $post_id, $field, $value );
			$changed = true;
		}
		return $changed;
	}

	/** Category, tag and custom taxonomy titles, descriptions and noindex. */
	private static function terms( $source, $overwrite ) {
		global $wpdb;
		$rows = array();
		if ( 'yoast' === $source ) {
			foreach ( (array) get_option( 'wpseo_taxonomy_meta', array() ) as $terms ) {
				foreach ( (array) $terms as $term_id => $m ) {
					$rows[ (int) $term_id ] = array(
						'title'       => self::convert_vars( $m['wpseo_title'] ?? '', 'yoast' ),
						'description' => self::convert_vars( $m['wpseo_desc'] ?? '', 'yoast' ),
						'noindex'     => 'noindex' === ( $m['wpseo_noindex'] ?? '' ),
					);
				}
			}
		} elseif ( 'rankmath' === $source || 'seopress' === $source ) {
			$k   = 'rankmath' === $source ? array( 'rank_math_title', 'rank_math_description', 'rank_math_robots' ) : array( '_seopress_titles_title', '_seopress_titles_desc', '_seopress_robots_index' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT term_id FROM {$wpdb->termmeta} WHERE meta_key IN (%s,%s,%s) AND meta_value <> ''", $k ) );
			foreach ( $ids as $id ) {
				$robots = get_term_meta( (int) $id, $k[2], true );
				$rows[ (int) $id ] = array(
					'title'       => self::convert_vars( get_term_meta( (int) $id, $k[0], true ), $source ),
					'description' => self::convert_vars( get_term_meta( (int) $id, $k[1], true ), $source ),
					'noindex'     => 'rankmath' === $source ? in_array( 'noindex', (array) $robots, true ) : 'yes' === $robots,
				);
			}
		}
		$n = 0;
		foreach ( $rows as $term_id => $v ) {
			if ( ! get_term( $term_id ) ) {
				continue;
			}
			$did = false;
			foreach ( array( 'title' => '_tf_seo_title', 'description' => '_tf_seo_desc' ) as $f => $meta ) {
				if ( '' !== $v[ $f ] && ( $overwrite || '' === (string) get_term_meta( $term_id, $meta, true ) ) ) {
					update_term_meta( $term_id, $meta, sanitize_text_field( $v[ $f ] ) );
					$did = true;
				}
			}
			if ( $v['noindex'] && ! get_term_meta( $term_id, '_tf_seo_noindex', true ) ) {
				update_term_meta( $term_id, '_tf_seo_noindex', '1' );
				$did = true;
			}
			$n += $did ? 1 : 0;
		}
		return $n;
	}

	/** Redirects into the Redirect Manager (exact and prefix rules; regex rules are skipped). */
	private static function redirects( $source ) {
		global $wpdb;
		$new = array();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( 'rankmath' === $source ) {
			$t = $wpdb->prefix . 'rank_math_redirections';
			if ( self::table_exists( $t ) ) {
				foreach ( (array) $wpdb->get_results( "SELECT sources, url_to, header_code FROM {$t} WHERE status = 'active'", ARRAY_A ) as $r ) {
					foreach ( (array) maybe_unserialize( $r['sources'] ) as $src ) {
						$cmp = $src['comparison'] ?? 'exact';
						if ( 'exact' === $cmp ) {
							$new[] = array( $src['pattern'], $r['url_to'], $r['header_code'] );
						} elseif ( 'start' === $cmp ) {
							$new[] = array( rtrim( $src['pattern'], '*' ) . '*', $r['url_to'], $r['header_code'] );
						}
					}
				}
			}
		} elseif ( 'redirection' === $source ) {
			$t = $wpdb->prefix . 'redirection_items';
			if ( self::table_exists( $t ) ) {
				foreach ( (array) $wpdb->get_results( "SELECT url, action_data, action_code FROM {$t} WHERE status = 'enabled' AND regex = 0 AND action_type = 'url' ORDER BY position", ARRAY_A ) as $r ) {
					$to = maybe_unserialize( $r['action_data'] );
					$to = is_array( $to ) ? (string) ( $to['url'] ?? '' ) : (string) $to;
					$new[] = array( $r['url'], $to, $r['action_code'] );
				}
			}
		} elseif ( 'aioseo' === $source ) {
			$t = $wpdb->prefix . 'aioseo_redirects';
			if ( self::table_exists( $t ) ) {
				foreach ( (array) $wpdb->get_results( "SELECT source_url, target_url, type FROM {$t} WHERE enabled = 1 AND regex = 0", ARRAY_A ) as $r ) {
					$new[] = array( $r['source_url'], $r['target_url'], $r['type'] );
				}
			}
		} elseif ( 'yoast' === $source ) {
			foreach ( (array) get_option( 'wpseo-premium-redirects-base', array() ) as $r ) {
				if ( 'plain' === ( $r['format'] ?? 'plain' ) ) {
					$new[] = array( $r['origin'] ?? '', $r['url'] ?? '', $r['type'] ?? 301 );
				}
			}
		}
		// phpcs:enable
		if ( ! $new ) {
			return 0;
		}
		$rules = (array) TF_Settings::get_value( 'redirect_manager', 'rules', array() );
		$have  = array();
		foreach ( $rules as $r ) {
			$have[ strtolower( untrailingslashit( '/' . ltrim( (string) ( $r['from'] ?? '' ), '/' ) ) ) ] = true;
		}
		$added = 0;
		foreach ( $new as $n ) {
			list( $from, $to, $code ) = $n;
			$from = '/' . ltrim( (string) ( preg_match( '#^https?://#i', (string) $from ) ? wp_parse_url( $from, PHP_URL_PATH ) : $from ), '/' );
			$key  = strtolower( untrailingslashit( $from ) );
			$code = (string) (int) $code;
			if ( '/' === $from || isset( $have[ $key ] ) || ( '' === trim( (string) $to ) && '410' !== $code ) ) {
				continue;
			}
			$rules[]      = array( 'from' => $from, 'to' => (string) $to, 'code' => in_array( $code, array( '301', '302', '307', '410' ), true ) ? $code : '301', 'enabled' => '1' );
			$have[ $key ] = true;
			++$added;
		}
		if ( $added ) {
			/* translators: 1: count 2: plugin */
			TF_History::$context = sprintf( __( 'Imported %1$d redirects from %2$s', 'terra-firma' ), $added, self::sources()[ $source ] );
			TF_Settings::save_module( 'redirect_manager', array( 'rules' => $rules, 'ignore_case' => TF_Settings::get_value( 'redirect_manager', 'ignore_case', true ) ), true );
		}
		return $added;
	}
}

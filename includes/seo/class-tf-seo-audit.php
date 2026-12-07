<?php
/**
 * Sitewide SEO audit. Results are cached in the tf_seo_audit option and
 * shared by the dashboard, the bulk editor filters and AI agents.
 */

defined( 'ABSPATH' ) || exit;

class TF_SEO_Audit {

	const OPTION = 'tf_seo_audit';
	const LIMIT  = 3000;

	/** Issue key => [label, severity, short help]. */
	public static function labels() {
		return array(
			'missing_description'   => array( __( 'Missing meta description', 'terra-firma' ), 'bad', __( 'Search engines will invent one from your page text.', 'terra-firma' ) ),
			'desc_length'           => array( __( 'Description too short or long', 'terra-firma' ), 'ok', __( 'Aim for 120–158 characters.', 'terra-firma' ) ),
			'title_length'          => array( __( 'Title too short or long', 'terra-firma' ), 'ok', __( 'Aim for 30–60 characters so it isn’t cut off.', 'terra-firma' ) ),
			'duplicate_title'       => array( __( 'Duplicate titles', 'terra-firma' ), 'bad', __( 'Pages compete with each other for the same search.', 'terra-firma' ) ),
			'duplicate_description' => array( __( 'Duplicate descriptions', 'terra-firma' ), 'ok', __( 'Each page should pitch itself differently.', 'terra-firma' ) ),
			'missing_keyword'       => array( __( 'No focus keyword', 'terra-firma' ), 'ok', __( 'Needed for keyword checks and AI suggestions.', 'terra-firma' ) ),
			'low_score'             => array( __( 'Low content score (under 50)', 'terra-firma' ), 'bad', __( 'Open the page to see which checks fail.', 'terra-firma' ) ),
			'thin_content'          => array( __( 'Thin content (under 300 words)', 'terra-firma' ), 'ok', __( 'Short pages rarely rank unless they’re meant to.', 'terra-firma' ) ),
			'missing_alt'           => array( __( 'Images missing alt text', 'terra-firma' ), 'ok', __( 'Alt text helps image search and accessibility.', 'terra-firma' ) ),
			'orphan'                => array( __( 'Orphan pages (no internal links point here)', 'terra-firma' ), 'ok', __( 'No link in another page’s content points here (menus don’t count). Link to them from related pages.', 'terra-firma' ) ),
			'no_internal_links'     => array( __( 'Pages that link to no other page', 'terra-firma' ), 'ok', __( 'Point readers to related pages on your site.', 'terra-firma' ) ),
			'noindex'               => array( __( 'Hidden from search (noindex)', 'terra-firma' ), 'info', __( 'Check these are meant to be hidden.', 'terra-firma' ) ),
		);
	}

	/** Sitewide checks: [label, ok(bool), help]. */
	public static function site_checks() {
		$out   = array();
		$out[] = array( __( 'Search engines are allowed to index the site', 'terra-firma' ), '1' === (string) get_option( 'blog_public' ), __( 'Settings → Reading → uncheck “Discourage search engines”.', 'terra-firma' ) );
		$out[] = array( __( 'Readable permalinks', 'terra-firma' ), '' !== (string) get_option( 'permalink_structure' ), __( 'Settings → Permalinks → choose “Post name”.', 'terra-firma' ) );
		$out[] = array( __( 'Site uses HTTPS', 'terra-firma' ), 0 === strpos( home_url(), 'https://' ), __( 'Ask your host to enable SSL, then update the site address.', 'terra-firma' ) );
		$out[] = array( __( 'Theme lets WordPress manage the title tag', 'terra-firma' ), current_theme_supports( 'title-tag' ), __( 'Without it, custom SEO titles can’t be applied. Ask your theme developer.', 'terra-firma' ) );
		$other = TF_SEO::other_seo_plugin();
		/* translators: %s: plugin */
		$out[] = array( __( 'No other SEO plugin competing', 'terra-firma' ), '' === $other, $other ? sprintf( __( '%s is active. Keep one SEO plugin.', 'terra-firma' ), $other ) : '' );
		$sitemaps = function_exists( 'wp_sitemaps_get_server' ) && wp_sitemaps_get_server()->sitemaps_enabled();
		$out[] = array( __( 'XML sitemap is on', 'terra-firma' ), $sitemaps, __( 'Something has turned off WordPress’s built-in sitemap.', 'terra-firma' ) );
		$out[] = array( __( 'Home page has a meta description', 'terra-firma' ), '' !== (string) TF_SEO::setting( 'home_description', '' ) || ( 'page' === get_option( 'show_on_front' ) && '' !== TF_SEO::get( (int) get_option( 'page_on_front' ), 'description' ) ), __( 'Add one in the SEO module settings.', 'terra-firma' ) );
		$out[] = array( __( 'Default social image set', 'terra-firma' ), '' !== (string) TF_SEO::setting( 'default_image', '' ), __( 'Pages without a featured image share with no picture.', 'terra-firma' ) );
		$out[] = array( __( 'Logo set for Google’s knowledge panel', 'terra-firma' ), '' !== (string) TF_SEO::setting( 'entity_logo', '' ), __( 'Add a logo URL in the SEO module settings.', 'terra-firma' ) );
		return $out;
	}

	public static function run() {
		$types  = array_keys( TF_SEO::post_types() );
		$ids    = get_posts(
			array(
				'post_type'      => $types,
				'post_status'    => 'publish',
				'posts_per_page' => self::LIMIT,
				'fields'         => 'ids',
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			)
		);
		$issues = array_fill_keys( array_keys( self::labels() ), array() );
		$titles = array();
		$descs  = array();
		$sum    = 0;
		$indexed = array();

		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( ! $post ) {
				continue;
			}
			$res   = TF_SEO_Analyzer::for_post( $post );
			$lnk   = class_exists( 'TF_SEO_Links' ) ? TF_SEO_Links::update( $post ) : null;
			$sum  += $res['score'];
			$title = TF_SEO::title_for_post( $post );
			$desc  = TF_SEO::get( $id, 'description' );
			$noidx = TF_SEO::is_noindex( $post );

			if ( $noidx ) {
				$issues['noindex'][] = $id;
				continue; // Hidden pages don't need the rest.
			}
			if ( '' === $desc ) {
				$issues['missing_description'][] = $id;
			} elseif ( mb_strlen( $desc ) < 120 || mb_strlen( $desc ) > 158 ) {
				$issues['desc_length'][] = $id;
			}
			$tl = mb_strlen( $title );
			if ( $tl < 30 || $tl > 60 ) {
				$issues['title_length'][] = $id;
			}
			if ( '' === TF_SEO::get( $id, 'focus_keyword' ) ) {
				$issues['missing_keyword'][] = $id;
			}
			if ( $res['score'] < 50 ) {
				$issues['low_score'][] = $id;
			}
			if ( ( $res['stats']['words'] ?? 0 ) < 300 ) {
				$issues['thin_content'][] = $id;
			}
			if ( ( $res['stats']['images_missing_alt'] ?? 0 ) > 0 ) {
				$issues['missing_alt'][] = $id;
			}
			if ( $lnk && empty( $lnk['to'] ) ) {
				$issues['no_internal_links'][] = $id;
			}
			$indexed[] = $id;
			$titles[ mb_strtolower( $title ) ][] = $id;
			if ( '' !== $desc ) {
				$descs[ mb_strtolower( $desc ) ][] = $id;
			}
		}
		if ( class_exists( 'TF_SEO_Links' ) ) {
			$in    = TF_SEO_Links::rebuild_incoming( $ids );
			$front = (int) get_option( 'page_on_front' );
			foreach ( $indexed as $id ) {
				if ( empty( $in[ $id ] ) && $id !== $front ) {
					$issues['orphan'][] = $id;
				}
			}
		}
		foreach ( $titles as $group ) {
			if ( count( $group ) > 1 ) {
				$issues['duplicate_title'] = array_merge( $issues['duplicate_title'], $group );
			}
		}
		foreach ( $descs as $group ) {
			if ( count( $group ) > 1 ) {
				$issues['duplicate_description'] = array_merge( $issues['duplicate_description'], $group );
			}
		}

		$audit = array(
			'time'    => time(),
			'pages'   => count( $ids ),
			'average' => $ids ? (int) round( $sum / count( $ids ) ) : 0,
			'issues'  => $issues,
			'site'    => array_map(
				function ( $c ) {
					return array( 'check' => $c[0], 'ok' => (bool) $c[1], 'fix' => $c[2] );
				},
				self::site_checks()
			),
		);
		update_option( self::OPTION, $audit, false );
		return $audit;
	}
}

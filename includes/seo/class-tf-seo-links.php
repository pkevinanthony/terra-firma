<?php
/**
 * Link counter: internal and external links per page, which pages each page
 * links to, and how many pages link in (found during the SEO audit).
 */

defined( 'ABSPATH' ) || exit;

class TF_SEO_Links {

	const META   = '_tf_seo_links';
	const INLINK = 'tf_seo_inlinks';

	/** @return array{internal:int,external:int,to:int[]} */
	public static function extract( $post ) {
		$post = get_post( $post );
		$out  = array( 'internal' => 0, 'external' => 0, 'to' => array() );
		if ( ! $post || false === stripos( (string) $post->post_content, '<a' ) ) {
			return $out;
		}
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$seen = array();
		if ( ! preg_match_all( '/<a\s[^>]*href\s*=\s*(["\'])(.*?)\1/is', (string) $post->post_content, $m ) ) {
			return $out;
		}
		foreach ( $m[2] as $href ) {
			$href = trim( html_entity_decode( $href ) );
			if ( '' === $href || '#' === $href[0] || preg_match( '/^(mailto|tel|javascript|sms|data):/i', $href ) ) {
				continue;
			}
			if ( preg_match( '#^(https?:)?//#i', $href ) ) {
				$h = strtolower( (string) wp_parse_url( ( 0 === strpos( $href, '//' ) ? 'https:' : '' ) . $href, PHP_URL_HOST ) );
				if ( $h && $h !== $host && 'www.' . $h !== $host && $h !== 'www.' . $host ) {
					++$out['external'];
					continue;
				}
			}
			++$out['internal'];
			$abs = preg_match( '#^https?://#i', $href ) ? $href : home_url( '/' . ltrim( $href, '/' ) );
			$abs = strtok( $abs, '#' );
			if ( isset( $seen[ $abs ] ) ) {
				continue;
			}
			$seen[ $abs ] = true;
			$id           = url_to_postid( $abs );
			if ( $id && (int) $id !== (int) $post->ID ) {
				$out['to'][] = (int) $id;
			}
		}
		$out['to'] = array_values( array_unique( $out['to'] ) );
		return $out;
	}

	public static function update( $post ) {
		$post = get_post( $post );
		if ( ! $post ) {
			return null;
		}
		$c = self::extract( $post );
		update_post_meta( $post->ID, self::META, wp_slash( wp_json_encode( $c ) ) );
		return $c;
	}

	public static function get( $post_id ) {
		$v = json_decode( (string) get_post_meta( $post_id, self::META, true ), true );
		return is_array( $v ) ? $v : null;
	}

	/** Pages linking to this one, as found by the last audit (null = not counted yet). */
	public static function incoming( $post_id ) {
		$map = get_option( self::INLINK, null );
		if ( ! is_array( $map ) ) {
			return null;
		}
		return (int) ( $map[ $post_id ] ?? 0 );
	}

	/** Rebuild the incoming map from stored counts. @param int[] $ids */
	public static function rebuild_incoming( $ids ) {
		$map = array();
		foreach ( $ids as $id ) {
			$c = self::get( $id );
			foreach ( (array) ( $c['to'] ?? array() ) as $to ) {
				$map[ $to ] = ( $map[ $to ] ?? 0 ) + 1;
			}
		}
		update_option( self::INLINK, $map, false );
		return $map;
	}
}
